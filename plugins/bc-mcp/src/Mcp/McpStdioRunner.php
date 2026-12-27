<?php
declare(strict_types=1);
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcMcp\Mcp;

use BaserCore\Utility\BcContainer;
use BaserCore\Utility\BcUtil;
use BcMcp\OAuth2\Repository\OAuth2UserRepository;
use Cake\Core\Configure;
use Cake\Core\Container;
use Cake\Core\Plugin;
use Cake\Http\Exception\ForbiddenException;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use Mcp\Server\ServerSession;
use Mcp\Server\Transport\StdioServerTransport;
use Mcp\Types\CallToolResult;
use Mcp\Types\TextContent;

/**
 * 標準入出力で MCP サーバーを動かす
 *
 * AI アプリがコマンドとして起動し、接続を閉じるまで1つのプロセスで動き続ける。
 * HTTP（McpRequestHandler）と違ってリクエストごとに作り直されないため、
 * ツールの実行ごとに、操作者・リクエスト・権限の判定をやり直す。
 */
class McpStdioRunner
{

    /**
     * コマンドの操作者に認めるスコープ
     *
     * OAuth の同意がないため、操作者に許可されたことはすべてできる
     */
    private const SCOPES = ['mcp:read', 'mcp:write'];

    /**
     * 起動時のサービスコンテナ
     *
     * @var \Cake\Core\Container|null
     */
    private ?Container $container = null;

    /**
     * コンストラクタ
     *
     * @param int $userId 操作者のユーザーID
     * @param resource|null $stdin 入力（省略時は標準入力）
     * @param resource|null $stdout 出力（省略時は標準出力）
     */
    public function __construct(private int $userId, private $stdin = null, private $stdout = null)
    {
    }

    /**
     * 接続が閉じられるまで、MCP のメッセージを処理する
     *
     * @return void
     */
    public function run(): void
    {
        $this->applySiteUrl();

        $server = (new McpServer())->getServer()->getServer();
        $callTool = $server->getHandlers()['tools/call'];
        $server->registerHandler('tools/call', fn($params) => $this->callTool($callTool, $params));

        $transport = new StdioServerTransport($this->stdin, $this->stdout);
        $session = new ServerSession(
            $transport,
            $server->createInitializationOptions(),
            new McpLogger(LOGS . 'bc_mcp_error.log')
        );
        $server->setSession($session);
        $session->registerHandlers($server->getHandlers());
        $session->registerNotificationHandlers($server->getNotificationHandlers());
        try {
            // 接続が閉じられるまで戻らない
            $session->start();
        } finally {
            $session->stop();
            $transport->stop();
        }
    }

    /**
     * 権限を確かめてからツールを実行する
     *
     * @param callable $callTool SDK のツール実行処理
     * @param object $params tools/call のパラメーター
     * @return mixed
     */
    private function callTool(callable $callTool, object $params): mixed
    {
        $this->resetServices();
        $this->applyRequest();
        McpContext::setLoginUserId($this->userId);
        try {
            if (!OAuth2UserRepository::isActiveUser($this->userId)) {
                return $this->createError('起動時に指定したユーザーは、削除されたか無効になっています。');
            }
            $arguments = json_decode((string)json_encode($params->arguments ?? []), true) ?: [];
            if (!(new ToolAuthorizer())->isAuthorized($this->userId, (string)$params->name, $arguments, self::SCOPES)) {
                return $this->createError('起動時に指定したユーザーには、この操作の権限がありません。');
            }
            return $callTool($params);
        } catch (ForbiddenException $e) {
            return $this->createError($e->getMessage());
        } finally {
            McpContext::clear();
        }
    }

    /**
     * 本体のサービスとテーブルを、実行ごとに作り直す
     *
     * どちらもプロセスの中で使い回され、アクセスルールの判定結果などを控えている。
     * URL での接続と同じく、前の実行の状態を引き継がず、起動中の変更を反映するために捨てる
     *
     * @return void
     */
    private function resetServices(): void
    {
        TableRegistry::getTableLocator()->clear();
        $this->container ??= BcContainer::get();
        $container = new Container();
        foreach(Plugin::getCollection()->with('services') as $plugin) {
            $plugin->services($container);
        }
        // プラグイン以外（App\Application など）が登録したサービスは、起動時のものを使う
        $container->delegate($this->container);
        BcContainer::set($container);
    }

    /**
     * SITE_URL を、作成する URL の元にする
     *
     * コマンドでは本体が https://localhost に固定するため、
     * そのままではアップロード用リンクなどが実際のサイトの URL にならない
     *
     * @return void
     */
    private function applySiteUrl(): void
    {
        $parts = $this->getSiteUrlParts();
        Router::fullBaseUrl($parts['scheme'] . '://' . $parts['host']);
        Configure::write('BcEnv.host', $parts['host']);
    }

    /**
     * URL で接続したときと同じ形のリクエストを、現在のリクエストにする
     *
     * コマンドにはリクエストがなく、そのままでは BaseMcpTool が操作者を
     * 本体のログインユーザーとして扱えないため、本体側の制限が効かない
     *
     * @return void
     */
    private function applyRequest(): void
    {
        $parts = $this->getSiteUrlParts();
        $https = $parts['scheme'] === 'https'? 'on' : '';
        $request = BcUtil::createRequest('/bc-mcp', [], 'POST', [
            'base' => $parts['base'],
            'webroot' => $parts['base'] . '/',
            'environment' => [
                'REQUEST_METHOD' => 'POST',
                'HTTP_HOST' => $parts['host'],
                'HTTPS' => $https,
            ],
        ]);
        Router::setRequest($request->withEnv('HTTPS', $https));
    }

    /**
     * SITE_URL を、スキーム・ホスト（ポートを含む）・設置フォルダに分ける
     *
     * @return array{scheme: string, host: string, base: string}
     */
    private function getSiteUrlParts(): array
    {
        $parts = parse_url((string)env('SITE_URL', 'https://localhost/')) ?: [];
        return [
            'scheme' => $parts['scheme'] ?? 'https',
            'host' => ($parts['host'] ?? 'localhost') . (isset($parts['port'])? ':' . $parts['port'] : ''),
            'base' => rtrim($parts['path'] ?? '', '/'),
        ];
    }

    /**
     * AI に理由が伝わるエラーの結果を作成する
     *
     * @param string $message エラーメッセージ
     * @return \Mcp\Types\CallToolResult
     */
    private function createError(string $message): CallToolResult
    {
        return new CallToolResult(content: [new TextContent(text: $message)], isError: true);
    }

}
