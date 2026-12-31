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
 * ツールの実行中の状態を確かめるための、テスト用のツール
 *
 * 権限は、固定ページの一覧と同じ URL で判定する
 */
class StdioTestTool extends BaseMcpTool
{

    /**
     * ツールの中で実行する処理
     * @var \Closure
     */
    public static \Closure $callback;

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
        return $server->tool(
            name: 'getStdioTest',
            description: 'テスト用',
            callback: [$this, 'getStdioTest'],
            annotations: self::ANNOTATION_READ,
            outputSchema: ['type' => 'object'],
            inputSchema: ['type' => 'object', 'properties' => ['step' => ['type' => 'string']]]
        );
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
        return $action === 'getStdioTest'? ['GET' => '/baser-core/pages/index.json'] : false;
    }

    /**
     * テストで指定した処理を実行する
     *
     * @param string $step
     * @return array
     */
    public function getStdioTest(string $step = ''): array
    {
        return $this->executeWithErrorHandling(fn() => (self::$callback)($step));
    }

}
