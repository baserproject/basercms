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
use BcMcp\Mcp\BaseMcpTool;
use BcMcp\Mcp\McpContext;
use Cake\Core\Configure;

/**
 * サーバー情報ツールクラス
 *
 * バージョンなど、管理画面の「環境情報」にあたる内容を返すため、
 * 利用できるのは、システム管理グループに所属する操作者だけ。
 */
class ServerInfoTool extends BaseMcpTool
{

    /**
     * サーバー情報のツールをサーバーに登録する
     *
     * @param \Mcp\Server\McpServer $server SDK のサーバー
     * @return \Mcp\Server\McpServer
     */
    public function registerTools(\Mcp\Server\McpServer $server): \Mcp\Server\McpServer
    {
        return $server
            ->tool(
                name: 'serverInfo',
                description: 'サーバーのバージョンや環境情報を返します。使えるのは、システム管理グループのユーザーが許可した連携だけです',
                callback: [$this, 'serverInfo'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_READ,
                inputSchema: [
                    'type' => 'object',
                ]
            );
    }

    /**
     * 権限チェック用のURLを取得する
     *
     * 環境情報の管理 API はないため、サイトの設定の閲覧で判定する。
     * アクセスルールで許可していても、システム管理グループ以外は serverInfo() で断る。
     *
     * @param string $action アクション名
     * @param array $args 引数
     * @return array|false
     */
    public static function getPermissionUrl($action, $args = [])
    {
        return match ($action) {
            'serverInfo' => ['GET' => '/baser-core/site_configs/view.json'],
            default => false
        };
    }

    /**
     * サーバー情報を取得する
     *
     * @return array
     */
    public function serverInfo(): array
    {
        return $this->executeWithErrorHandling(function() {
            if (!$this->isAdminLoginUser(McpContext::getLoginUserId())) {
                throw new \Exception('サーバー情報を取得できるのは、システム管理グループのユーザーだけです。');
            }
            return $this->createSuccessResponse([
                'php_version' => PHP_VERSION,
                'basercms_version' => BcUtil::getVersion(),
                'cakephp_version' => Configure::version(),
                'server_time' => date('Y-m-d H:i:s'),
                'timezone' => date_default_timezone_get(),
                'available_transports' => ['http', 'stdio'],
            ]);
        });
    }

}
