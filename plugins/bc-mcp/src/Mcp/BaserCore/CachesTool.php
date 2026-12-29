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

/**
 * キャッシュツールクラス
 *
 * 管理画面の「サーバーキャッシュを削除する」と同じ処理を行う。
 */
class CachesTool extends BaseMcpTool
{

    /**
     * キャッシュのツールをサーバーに登録する
     *
     * @param \Mcp\Server\McpServer $server SDK のサーバー
     * @return \Mcp\Server\McpServer
     */
    public function registerTools(\Mcp\Server\McpServer $server): \Mcp\Server\McpServer
    {
        return $server->tool(
            name: 'clearServerCache',
            description: 'baserCMS のサーバーキャッシュ（データベースの構造やプラグインの一覧などの控え）を削除します。管理画面の「サーバーキャッシュを削除する」と同じです。'
                . 'ページや記事、設定、画像は消えません。キャッシュは、次に必要になったときに自動で作り直されます。'
                . 'ページの本文はキャッシュしていないため、更新したページが古いまま見える場合は、これで直らないことがあります。返り値の nextSteps を利用者に案内し、確かめる前に直ったと伝えないでください',
            callback: [$this, 'clearServerCache'],
            outputSchema: self::OUTPUT_SCHEMA,
            annotations: self::ANNOTATION_UPDATE,
            inputSchema: [
                'type' => 'object',
            ]
        );
    }

    /**
     * 権限チェック用のURLを取得する
     *
     * @param string $action アクション名
     * @param array $args 引数
     * @return array|false
     */
    public static function getPermissionUrl($action, $args = [])
    {
        return match ($action) {
            'clearServerCache' => ['POST' => '/baser-core/utilities/clear_cache.json'],
            default => false
        };
    }

    /**
     * サーバーキャッシュを削除する
     *
     * @return array
     */
    public function clearServerCache(): array
    {
        return $this->executeWithErrorHandling(function() {
            BcUtil::clearAllCache();
            return $this->createSuccessResponse([
                'message' => 'サーバーキャッシュを削除しました。',
                'nextSteps' => [
                    'ブラウザで再読み込み（スーパーリロード）をして、表示を確かめる',
                    '変わらない場合は、対象が公開中か、公開期間の中かを確かめる',
                    'CDN など、配信を速くする外部のサービスを使っている場合は、そちらのキャッシュも削除する（baserCMS からは削除できない）',
                ],
            ], [], 'サーバーキャッシュを削除しました。', McpContext::getLoginUserId());
        });
    }

}
