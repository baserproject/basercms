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

namespace BcMcp\Test\TestSuite;

use BcMcp\Mcp\BaseMcpTool;
use Mcp\Server\McpServer;

/**
 * プラグインが追加するサーバーとツールを再現する、テスト用のクラス
 *
 * サーバーとツールを1つのクラスで兼ねる。
 */
class PluginTestTool extends BaseMcpTool
{

    /**
     * 登録するツール名
     * @var array<string>
     */
    public static array $names = ['myPluginGetItems'];

    /**
     * ツールを登録したあとに実行する処理
     * @var \Closure|null
     */
    public static ?\Closure $afterRegister = null;

    /**
     * ツールクラス名の配列を返却
     *
     * @return array<string>
     */
    public static function getToolClasses(): array
    {
        return [self::class];
    }

    /**
     * ツールを登録する
     *
     * @param \Mcp\Server\McpServer $server
     * @return \Mcp\Server\McpServer
     */
    public function registerTools(McpServer $server): McpServer
    {
        foreach(self::$names as $name) {
            $server->tool(
                name: $name,
                description: 'プラグインのツール',
                callback: [$this, 'getItems'],
                annotations: self::ANNOTATION_READ,
                outputSchema: ['type' => 'object'],
                inputSchema: ['type' => 'object', 'properties' => ['keyword' => ['type' => 'string']]]
            );
        }
        if (self::$afterRegister) (self::$afterRegister)($server);
        return $server;
    }

    /**
     * 権限チェック用のURLを取得する
     *
     * @param string $action
     * @param array $args
     * @return array|false
     */
    public static function getPermissionUrl($action, $args = [])
    {
        return ['GET' => '/baser-core/pages/index.json'];
    }

    /**
     * ツールの処理
     *
     * @param string $keyword
     * @return array
     */
    public function getItems(string $keyword = ''): array
    {
        return $this->executeWithErrorHandling(fn() => $this->createSuccessResponse(['plugin' => $keyword]));
    }

}
