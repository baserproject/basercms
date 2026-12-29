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

use Cake\Core\Configure;
use Mcp\Server\McpServer as SdkMcpServer;

/**
 * 公開するツールの一覧
 *
 * 設定 BcMcp.availableServers に登録されたサーバーから、ツールを集める。
 * プラグインは、自分の config/setting.php でこの設定にサーバーを追加すると、ツールを提供できる。
 *
 * - 同じ名前のツールは、先に集めたものだけを公開する。BcMcp のツールを必ず先に集める
 * - 集める途中で失敗したサーバーは、そのツールをすべて外し、ほかのサーバーのツールは公開する
 * - 設定 BcMcp.disabledServers に書かれたサーバーのツールは公開しない
 *
 * 一覧の表示と権限の判定が食い違わないように、どちらもこのクラスを使う。
 */
class McpToolRegistry
{

    /**
     * MCP の仕様で、ツール名に使える文字と長さ
     */
    private const NAME_PATTERN = '/\A[A-Za-z0-9_.-]{1,128}\z/';

    /**
     * ツール名をキーとした、公開するツール
     *
     * - `server`: 提供元（BcMcp.availableServers のキー）
     * - `class`: ツールのクラス名
     * - `definition`: SDK の tool() に渡す引数
     *
     * @var array<string, array{server: string, class: string, definition: array}>
     */
    private array $tools = [];

    /**
     * 公開しなかったツールやサーバーの説明
     * @var array<array{message: string, exception: \Throwable|null}>
     */
    private array $problems = [];

    /**
     * コンストラクタ
     */
    public function __construct()
    {
        foreach($this->getServers() as $key => $serverClass) {
            try {
                $tools = $this->collect((string)$key, $serverClass);
            } catch (\Throwable $e) {
                $this->problems[] = [
                    'message' => sprintf('%s のツールを読み込めないため、公開しません。', $key),
                    'exception' => $e,
                ];
                continue;
            }
            foreach($tools as $tool) {
                $name = $tool['definition']['name'];
                if (isset($this->tools[$name])) {
                    $this->problems[] = [
                        'message' => sprintf(
                            '%s のツール %s は、%s に同じ名前のツールがあるため、公開しません。',
                            $key, $name, $this->tools[$name]['server']
                        ),
                        'exception' => null,
                    ];
                    continue;
                }
                $this->tools[$name] = $tool;
            }
        }
    }

    /**
     * ツールを集めるサーバーを、集める順に取得する
     *
     * @return array<string, string> サーバーのクラス名
     */
    private function getServers(): array
    {
        $servers = array_diff_key(
            (array)Configure::read('BcMcp.availableServers', []),
            array_flip((array)Configure::read('BcMcp.disabledServers', []))
        );
        // プラグインの設定が先に読み込まれることもあるため、設定の順番には頼らない
        $isStandard = fn($serverClass) => is_string($serverClass) && str_starts_with(ltrim($serverClass, '\\'), __NAMESPACE__ . '\\');
        return array_filter($servers, $isStandard) + $servers;
    }

    /**
     * サーバーのツールを集める
     *
     * @param string $key 提供元
     * @param string $serverClass サーバーのクラス名
     * @return array<array{server: string, class: string, definition: array}>
     */
    private function collect(string $key, string $serverClass): array
    {
        $tools = [];
        foreach($serverClass::getToolClasses() as $toolClass) {
            // 権限を判定できないツールは公開しない
            if (!method_exists($toolClass, 'getPermissionUrl')) {
                throw new \LogicException(sprintf('Tool class %s must implement getPermissionUrl method.', $toolClass));
            }
            $collector = new ToolCollector();
            (new $toolClass())->registerTools($collector);
            foreach($collector->getDefinitions() as $definition) {
                if (!preg_match(self::NAME_PATTERN, $definition['name'])) {
                    throw new \LogicException(sprintf('Invalid tool name: %s', $definition['name']));
                }
                $tools[] = ['server' => $key, 'class' => $toolClass, 'definition' => $definition];
            }
        }
        return $tools;
    }

    /**
     * ツールを SDK のサーバーに登録する
     *
     * @param \Mcp\Server\McpServer $server
     * @return void
     */
    public function registerTo(SdkMcpServer $server): void
    {
        foreach($this->tools as $tool) {
            $server->tool(...$tool['definition']);
        }
    }

    /**
     * ツールのクラス名を取得する
     *
     * @param string $toolName ツール名
     * @return string|null 公開していないツールの場合は null
     */
    public function getToolClass(string $toolName): ?string
    {
        return $this->tools[$toolName]['class'] ?? null;
    }

    /**
     * ツールの提供元を取得する
     *
     * @param string $toolName ツール名
     * @return string|null 公開していないツールの場合は null
     */
    public function getServerName(string $toolName): ?string
    {
        return $this->tools[$toolName]['server'] ?? null;
    }

    /**
     * 公開しなかったツールやサーバーの説明を取得する
     *
     * @return array<array{message: string, exception: \Throwable|null}>
     */
    public function getProblems(): array
    {
        return $this->problems;
    }

}
