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

namespace BcMcp\Mcp\BaserCore;

use BaserCore\Utility\BcUtil;
use BcMcp\Lib\PageDiagnoser;
use BcMcp\Mcp\AdminOnlyTrait;
use BcMcp\Mcp\BaseMcpTool;
use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use Cake\Routing\Router;

/**
 * 画面の診断ツールクラス
 *
 * 公開ページを表示して、使われたテンプレートや CSS、起きた警告を返す。
 */
class PageDiagnosisTool extends BaseMcpTool
{

    use AdminOnlyTrait;

    /**
     * 画面の診断のツールをサーバーに登録する
     *
     * @param \Mcp\Server\McpServer $server SDK のサーバー
     * @return \Mcp\Server\McpServer
     */
    public function registerTools(\Mcp\Server\McpServer $server): \Mcp\Server\McpServer
    {
        return $server->tool(
            name: 'diagnosePage',
            description: '公開ページを表示して、画面の裏側で起きていることを返します。テーマを作るときに、表示が思ったとおりにならない原因を調べられます。'
                . '返すのは、ステータス、PHP の警告とエラー、使われたテンプレート（使われた順）、読み込んでいる CSS と JavaScript（読み込む順）、それぞれを提供しているテーマやプラグイン、見つからないファイル、見出し、現在のコンテンツです。'
                . 'ステータスが 200 でも、phpErrors や missingFiles があれば直す必要があります。CSS は、あとから読み込むものほど優先されます。'
                . 'ログインしていない訪問者と同じ表示です。見た目の確認や、フォームの送信、JavaScript の実行はできません。'
                . '使えるのは、システム管理グループのユーザーが許可した連携だけです',
            callback: [$this, 'diagnosePage'],
            outputSchema: self::OUTPUT_SCHEMA,
            annotations: self::ANNOTATION_READ,
            inputSchema: [
                'type' => 'object',
                'properties' => [
                    'url' => ['type' => 'string', 'description' => '調べるページのURL。サイト内のURLを / から指定する（例: /news/archives/1）'],
                    'debug' => ['type' => 'boolean', 'description' => 'デバッグモードで表示するかどうか（省略時は、サイトの設定のまま）。404 などのテーマのエラー画面は、false にすると調べられる'],
                    'includeHtml' => ['type' => 'boolean', 'description' => 'true の場合、表示した HTML も返す（省略時は false）'],
                ],
                'required' => ['url']
            ]
        );
    }

    /**
     * 権限チェック用のURLを取得する
     *
     * 画面を調べる管理 API はないため、テーマの閲覧で判定する。
     * アクセスルールで許可していても、システム管理グループ以外は executeForAdmin() で断る。
     *
     * @param string $action アクション名
     * @param array $args 引数
     * @return array|false
     */
    public static function getPermissionUrl($action, $args = [])
    {
        return match ($action) {
            'diagnosePage' => ['GET' => '/baser-core/themes/index.json'],
            default => false
        };
    }

    /**
     * 公開ページを調べる
     *
     * @param string $url ページの URL
     * @param bool|null $debug デバッグモードで表示するかどうか
     * @param bool|null $includeHtml HTML を返すかどうか
     * @return array
     */
    public function diagnosePage(string $url, ?bool $debug = null, ?bool $includeHtml = false): array
    {
        return $this->executeForAdmin(fn() => $this->createSuccessResponse(
            (new PageDiagnoser())->diagnose($this->normalizeUrl($url), $debug ?? (bool)Configure::read('debug'), (bool)$includeHtml)
        ));
    }

    /**
     * 公開ページの URL かどうかを確かめて、サイト内の URL にする
     *
     * @param string $url
     * @return string
     * @throws \Exception
     */
    private function normalizeUrl(string $url): string
    {
        $url = trim($url);
        $request = Router::getRequest();
        if (preg_match('#^https?://#i', $url)) {
            $parts = parse_url($url);
            $host = ($parts['host'] ?? '') . (isset($parts['port'])? ':' . $parts['port'] : '');
            if (!$parts || strcasecmp($host, (string)$request?->host()) !== 0) throw new \Exception('調べられるのは、このサイトのページだけです。');
            $url = ($parts['path'] ?? '/') . (isset($parts['query'])? '?' . $parts['query'] : '');
            $base = (string)$request?->getAttribute('base');
            if ($base !== '' && str_starts_with($url, $base . '/')) $url = substr($url, strlen($base));
        }
        $url = strtok($url, '#') ?: '';
        if (!str_starts_with($url, '/') || str_starts_with($url, '//')) throw new \Exception('url には、サイト内のURLを / から指定してください。');

        $path = rawurldecode((string)strtok($url, '?'));
        $corePrefix = '/' . trim((string)Configure::read('BcApp.baserCorePrefix'), '/');
        $isAdmin = BcUtil::isAdminSystem($path) || ($corePrefix !== '/' && str_starts_with($path . '/', $corePrefix . '/'));
        try {
            $params = Router::parseRequest(new ServerRequest(['url' => $url]));
        } catch (\Throwable) {
            // 存在しないページの表示も調べられる
            $params = [];
        }
        if ($isAdmin || !empty($params['prefix']) || ($params['plugin'] ?? null) === 'BcMcp') {
            throw new \Exception('調べられるのは、公開ページだけです。管理画面と API は調べられません。');
        }
        return $url;
    }

}
