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

use BaserCore\Error\BcException;
use BaserCore\Service\ContentsServiceInterface;
use BcMcp\Mcp\BaseMcpTool;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\ORM\TableRegistry;

/**
 * ゴミ箱ツールクラス
 *
 * ゴミ箱の中の取得と、ゴミ箱からの復元を提供する。
 * ゴミ箱を空にする操作は、元に戻せないため提供しない。
 */
class ContentTrashTool extends BaseMcpTool
{

    /**
     * ゴミ箱のツールをサーバーに登録する
     *
     * @param \Mcp\Server\McpServer $server SDK のサーバー
     * @return \Mcp\Server\McpServer
     */
    public function registerTools(\Mcp\Server\McpServer $server): \Mcp\Server\McpServer
    {
        return $server
            ->tool(
                name: 'getTrashContents',
                description: 'ゴミ箱の中のコンテンツ（固定ページ、フォルダ、ブログ、メールフォームなど）を、削除した日時の新しい順に取得します。'
                    . 'id はコンテンツIDで、restoreContent に指定すると元に戻せます。ブログ記事は、削除するとゴミ箱に入らずに消えるため、ここには出ません',
                callback: [$this, 'getTrashContents'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_READ,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'keyword' => ['type' => 'string', 'description' => '検索キーワード（タイトルとスラッグを対象に検索）'],
                        'siteId' => ['type' => 'number', 'description' => 'サイトID（省略時は全て）'],
                        'limit' => ['type' => 'number', 'description' => '取得件数（省略時は20件、最大100件）'],
                        'page' => ['type' => 'number', 'description' => 'ページ番号（省略時は1ページ目）'],
                    ]
                ]
            )
            ->tool(
                name: 'restoreContent',
                description: 'ゴミ箱の中のコンテンツを1件、元に戻します。サイトルートの直下に、非公開で戻ることがあります。戻った場所と公開状態は、結果の url と self_status で確認してください。'
                    . '元の場所と違う場合は、editPage や editContentFolder など種類ごとの編集ツールで、parentId に元のフォルダ、status に 1 を指定すると、移動と公開ができます。'
                    . 'フォルダを中身ごと削除した場合は、フォルダも中身も1件ずつ戻してください',
                callback: [$this, 'restoreContent'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_CREATE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => 'コンテンツID（必須）。getTrashContents の id'],
                    ],
                    'required' => ['id']
                ]
            );
    }

    /**
     * 権限チェック用のURLを取得する
     *
     * @param string $action ツール名
     * @param array $args 引数
     * @return array|false
     */
    public static function getPermissionUrl($action, $args = [])
    {
        switch ($action) {
            case 'getTrashContents':
                return ['GET' => '/baser-core/contents/index_trash.json'];
            case 'restoreContent':
                if (empty($args['id'])) return false;
                return ['POST' => "/baser-core/contents/trash_return/{$args['id']}.json"];
            default:
                return false;
        }
    }

    /**
     * ゴミ箱の中のコンテンツを取得する
     *
     * @param string|null $keyword 検索キーワード
     * @param int|null $siteId サイトID
     * @param int|null $limit 取得件数
     * @param int|null $page ページ番号
     * @return array
     */
    public function getTrashContents(?string $keyword = null, ?int $siteId = null, ?int $limit = 20, ?int $page = 1): array
    {
        return $this->executeWithErrorHandling(function() use ($keyword, $siteId, $limit, $page) {
            $limit = $this->clampLimit($limit, 20);
            $page = max(1, $page ?? 1);
            /** @var \BaserCore\Service\ContentsService $contentsService */
            $contentsService = $this->getService(ContentsServiceInterface::class);
            $query = $contentsService->getTrashIndex(['name' => $keyword, 'site_id' => $siteId])
                ->orderBy(['Contents.deleted_date' => 'DESC', 'Contents.id' => 'DESC']);
            $total = $query->count();
            $data = [];
            foreach($query->limit($limit)->offset(($page - 1) * $limit)->all() as $content) {
                $data[] = [
                    'id' => $content->id,
                    'title' => $content->title,
                    'name' => rawurldecode((string)$content->name),
                    'plugin' => $content->plugin,
                    'type' => $content->type,
                    'entityId' => $content->entity_id,
                    'siteId' => $content->site_id,
                    'deletedDate' => $content->deleted_date?->format('Y-m-d H:i:s'),
                ];
            }
            return $this->createSuccessResponse([
                'data' => $data,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'count' => count($data),
                    'total' => $total,
                ]
            ]);
        });
    }

    /**
     * ゴミ箱の中のコンテンツを元に戻す
     *
     * @param int $id コンテンツID
     * @param int|null $loginUserId ログインユーザーID
     * @return array
     */
    public function restoreContent(int $id, ?int $loginUserId = null): array
    {
        // 認証済みの操作者はリクエストのコンテキストから解決する
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        return $this->executeWithErrorHandling(function() use ($id, $loginUserId) {
            /** @var \BaserCore\Service\ContentsService $contentsService */
            $contentsService = $this->getService(ContentsServiceInterface::class);
            try {
                $trash = $contentsService->getTrash($id);
            } catch (RecordNotFoundException) {
                throw new BcException('ゴミ箱の中に、指定されたIDのコンテンツがありません。getTrashContents の id を指定してください。');
            }
            // 戻す先のサイトがないと、途中まで戻した状態で失敗する
            if (!$this->getSiteRootContentId((int)$trash->site_id)) {
                throw new BcException('このコンテンツがあったサイトが、すでに削除されているため戻せません。');
            }

            $contents = TableRegistry::getTableLocator()->get('BaserCore.Contents');
            $contents->getConnection()->transactional(function() use ($contentsService, $id) {
                if (!$contentsService->restore($id)) throw new BcException('ゴミ箱から戻せませんでした。');
            });
            $content = $contents->get($id);
            return $this->createSuccessResponse(
                $content->toArray(),
                [],
                sprintf('ゴミ箱から「%s」を元に戻しました。', $content->title),
                $loginUserId
            );
        });
    }

}
