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
use BaserCore\Utility\BcUtil;
use BcMcp\Mcp\BaseMcpTool;
use BcMcp\Mcp\ContentPlacementTrait;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;

/**
 * エイリアスツールクラス
 *
 * エイリアスは、元のコンテンツと同じ内容を別の URL で表示する。
 * contents テーブルだけにデータを持ち、alias_id で元のコンテンツを指す。
 */
class ContentAliasesTool extends BaseMcpTool
{

    use ContentPlacementTrait;

    /**
     * 引数名と contents の列名の対応
     */
    private const CONTENT_COLUMNS = [
        'title' => 'title',
        'name' => 'name',
        'parentId' => 'parent_id',
        'status' => 'self_status',
        'publishBegin' => 'self_publish_begin',
        'publishEnd' => 'self_publish_end',
    ];

    /**
     * エイリアスのツールをサーバーに登録する
     *
     * @param \Mcp\Server\McpServer $server SDK のサーバー
     * @return \Mcp\Server\McpServer
     */
    public function registerTools(\Mcp\Server\McpServer $server): \Mcp\Server\McpServer
    {
        return $server
            ->tool(
                name: 'addContentAlias',
                description: 'コンテンツのエイリアスを追加します。元のコンテンツと同じ内容を、別の場所（別のURL）にも表示できます。'
                    . '元の内容を直すと、エイリアスで表示する内容も変わります。元のコンテンツが非公開の間は、エイリアスも表示されません。'
                    . '内容を分けて直したい場合は、copyContent で複製してください',
                callback: [$this, 'addContentAlias'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_CREATE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'aliasId' => ['type' => 'number', 'description' => '元のコンテンツID（必須）。getContents などで確認できる content.id'],
                        'title' => ['type' => 'string', 'description' => 'タイトル（省略時は「元のタイトル のエイリアス」）'],
                        'name' => ['type' => 'string', 'description' => 'URLのスラッグ（省略時はタイトルから自動生成）。同じ階層で重なるときは _2 などの連番が付く'],
                        'parentId' => ['type' => 'number', 'description' => '親フォルダのコンテンツID（content.id）（省略時は元と同じフォルダ）。元と同じサイトのフォルダに限る'],
                        'status' => ['type' => 'number', 'description' => '公開ステータス（0: 非公開, 1: 公開）（省略時は0）'],
                        'publishBegin' => ['type' => 'string', 'format' => 'date-time', 'description' => '公開開始日時（省略時はなし）'],
                        'publishEnd' => ['type' => 'string', 'format' => 'date-time', 'description' => '公開終了日時（省略時はなし）'],
                    ],
                    'required' => ['aliasId']
                ]
            )
            ->tool(
                name: 'editContentAlias',
                description: 'エイリアスを編集します。指定した項目だけを変更します。エイリアスは getContents の結果で aliasId があるものです。'
                    . '表示する内容を直すには、元のコンテンツを編集してください',
                callback: [$this, 'editContentAlias'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_UPDATE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => 'エイリアスのコンテンツID（必須）'],
                        'title' => ['type' => 'string', 'description' => 'タイトル'],
                        'name' => ['type' => 'string', 'description' => 'URLのスラッグ。同じ階層で重なるときは _2 などの連番が付く'],
                        'parentId' => ['type' => 'number', 'description' => '親フォルダのコンテンツID（content.id）。同じサイトのフォルダに限る'],
                        'status' => ['type' => 'number', 'description' => '公開ステータス（0: 非公開, 1: 公開）'],
                        'publishBegin' => ['type' => 'string', 'format' => 'date-time', 'description' => '公開開始日時（空文字でなし）'],
                        'publishEnd' => ['type' => 'string', 'format' => 'date-time', 'description' => '公開終了日時（空文字でなし）'],
                    ],
                    'required' => ['id']
                ]
            )
            ->tool(
                name: 'deleteContentAlias',
                description: 'エイリアスを削除します。ゴミ箱には入らず、すぐに消えます。元のコンテンツは残ります。エイリアス以外は削除できません',
                callback: [$this, 'deleteContentAlias'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_DELETE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => 'エイリアスのコンテンツID（必須）'],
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
            case 'addContentAlias':
                return ['POST' => '/baser-core/contents/add_alias.json'];
            case 'editContentAlias':
                if (empty($args['id'])) return false;
                return ['POST' => "/baser-core/contents/edit/{$args['id']}.json"];
            case 'deleteContentAlias':
                if (empty($args['id'])) return false;
                return ['POST' => "/baser-core/contents/delete/{$args['id']}.json"];
            default:
                return false;
        }
    }

    /**
     * エイリアスを追加する
     *
     * @param int $aliasId 元のコンテンツID
     * @param string|null $title タイトル
     * @param string|null $name URLのスラッグ
     * @param int|null $parentId 親フォルダのコンテンツID
     * @param int|null $status 公開ステータス
     * @param string|null $publishBegin 公開開始日時
     * @param string|null $publishEnd 公開終了日時
     * @param int|null $loginUserId ログインユーザーID
     * @return array
     */
    public function addContentAlias(
        int $aliasId,
        ?string $title = null,
        ?string $name = null,
        ?int $parentId = null,
        ?int $status = null,
        ?string $publishBegin = null,
        ?string $publishEnd = null,
        ?int $loginUserId = null
    ): array
    {
        // 認証済みの操作者はリクエストのコンテキストから解決する
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        $args = compact(array_keys(self::CONTENT_COLUMNS));
        return $this->executeWithErrorHandling(function() use ($aliasId, $args, $loginUserId) {
            $source = $this->getContentEntity($aliasId);
            if ($source->alias_id) {
                throw new BcException(sprintf('エイリアスのエイリアスは作れません。元のコンテンツ（ID: %s）を指定してください。', $source->alias_id));
            }
            if ($source->site_root) throw new BcException('サイトルートのフォルダのエイリアスは作れません。');
            $args['title'] = $args['title'] ?? sprintf('%s のエイリアス', $source->title);
            $args['parentId'] = $args['parentId'] ?? $source->parent_id;
            if ($this->getParentFolder($args['parentId'])->site_id !== $source->site_id) {
                throw new BcException('別のサイトのフォルダには、エイリアスを作れません。');
            }

            $contents = TableRegistry::getTableLocator()->get('BaserCore.Contents');
            // ContentsService::alias() はスラッグの重複を調整しないため、先に調整する
            $name = trim((string)$args['name']) !== ''? $args['name'] : $args['title'];
            $args['name'] = $contents->getUniqueName(
                BcUtil::urlencode(mb_substr($name, 0, 230, 'UTF-8')),
                $args['parentId']
            );
            $alias = $contents->getConnection()->transactional(function() use ($contents, $source, $args) {
                /** @var \BaserCore\Service\ContentsService $contentsService */
                $contentsService = $this->getService(ContentsServiceInterface::class);
                $alias = $contentsService->alias($this->toContentData($args, self::CONTENT_COLUMNS) + [
                    'alias_id' => $source->id,
                    'site_id' => $source->site_id,
                    'self_status' => false,
                    // 元のコンテンツの公開期間を引き継がない
                    'self_publish_begin' => null,
                    'self_publish_end' => null,
                ]);
                // 元と同じ画像ファイルを使い続けると、エイリアスの削除で元の画像が消えるため、ファイルを分ける
                return $contents->copyEyecatchFile($contents->get($alias->id));
            });
            $alias = $this->getContentEntity($alias->id);
            return $this->createSuccessResponse(
                $alias->toArray(),
                [],
                sprintf('「%s」のエイリアス「%s」を追加しました。', $source->title, $alias->title),
                $loginUserId
            );
        });
    }

    /**
     * エイリアスを編集する
     *
     * 指定された項目のみを更新する。
     *
     * @param int $id エイリアスのコンテンツID
     * @param string|null $title タイトル
     * @param string|null $name URLのスラッグ
     * @param int|null $parentId 親フォルダのコンテンツID
     * @param int|null $status 公開ステータス
     * @param string|null $publishBegin 公開開始日時
     * @param string|null $publishEnd 公開終了日時
     * @param int|null $loginUserId ログインユーザーID
     * @return array
     */
    public function editContentAlias(
        int $id,
        ?string $title = null,
        ?string $name = null,
        ?int $parentId = null,
        ?int $status = null,
        ?string $publishBegin = null,
        ?string $publishEnd = null,
        ?int $loginUserId = null
    ): array
    {
        // 認証済みの操作者はリクエストのコンテキストから解決する
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        $args = compact(array_keys(self::CONTENT_COLUMNS));
        return $this->executeWithErrorHandling(function() use ($id, $args, $loginUserId) {
            $alias = $this->getAlias($id);
            $data = $this->toContentData($args, self::CONTENT_COLUMNS);
            if (!$data) throw new BcException('変更する項目を1つ以上指定してください。');
            if ($args['parentId'] !== null) $this->assertMovable($alias, $args['parentId']);
            $this->getService(ContentsServiceInterface::class)
                ->update($alias, $this->complementContentData($data, $alias) + ['id' => $id]);
            $alias = $this->getAlias($id);
            return $this->createSuccessResponse(
                $alias->toArray(),
                [],
                sprintf('エイリアス「%s」を編集しました。', $alias->title),
                $loginUserId
            );
        });
    }

    /**
     * エイリアスを削除する
     *
     * @param int $id エイリアスのコンテンツID
     * @param int|null $loginUserId ログインユーザーID
     * @return array
     */
    public function deleteContentAlias(int $id, ?int $loginUserId = null): array
    {
        // 認証済みの操作者はリクエストのコンテキストから解決する
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        return $this->executeWithErrorHandling(function() use ($id, $loginUserId) {
            $alias = $this->getAlias($id);
            $title = $alias->title;
            $contents = TableRegistry::getTableLocator()->get('BaserCore.Contents');
            $contents->getConnection()->transactional(function() use ($contents, $alias) {
                // 管理画面や自動連携で作ったエイリアスは、元と同じ画像ファイルを使っている。
                // そのまま削除するとファイルも消えるため、先に画像の指定を外す
                if ($alias->eyecatch && $contents->find()->applyOptions(['withDeleted'])
                        ->where(['Contents.eyecatch' => $alias->eyecatch, 'Contents.id <>' => $alias->id])->count()) {
                    $contents->updateAll(['eyecatch' => ''], ['id' => $alias->id]);
                }
                if (!$this->getService(ContentsServiceInterface::class)->delete($alias->id)) {
                    throw new BcException('エイリアスの削除に失敗しました。');
                }
            });
            return $this->createSuccessResponse(
                ['id' => $id, 'title' => $title],
                [],
                sprintf('エイリアス「%s」を削除しました。', $title),
                $loginUserId
            );
        });
    }

    /**
     * エイリアスを取得する
     *
     * @param int $id コンテンツID
     * @return \Cake\Datasource\EntityInterface
     * @throws \BaserCore\Error\BcException
     */
    private function getAlias(int $id): EntityInterface
    {
        $content = $this->getContentEntity($id);
        if (!$content->alias_id) {
            throw new BcException('指定されたコンテンツはエイリアスではありません。getContents の結果で aliasId があるものを指定してください。');
        }
        return $content;
    }

}
