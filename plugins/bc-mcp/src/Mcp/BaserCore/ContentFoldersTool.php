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
use BaserCore\Service\ContentFoldersServiceInterface;
use BaserCore\Service\ContentsServiceInterface;
use BaserCore\Service\PermissionsServiceInterface;
use BaserCore\Service\SitesServiceInterface;
use BaserCore\Service\UsersServiceInterface;
use BaserCore\Utility\BcUtil;
use BcMcp\Mcp\BaseMcpTool;
use Cake\Core\Configure;
use Cake\Core\Plugin;
use Cake\Database\Driver\Sqlite;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;
use Cake\Utility\Hash;
use Cake\Utility\Inflector;

/**
 * コンテンツフォルダツールクラス
 *
 * コンテンツフォルダのCRUD操作を提供する。
 *
 * コンテンツフォルダは content_folders テーブルと contents テーブルの複合構造であり、
 * IDが2種類ある点に注意する。
 * - content_folders.id … フォルダ自身の取得・編集・削除に使う（id）
 * - contents.id … 他のコンテンツの親フォルダとして指定する（parentId）
 */
class ContentFoldersTool extends BaseMcpTool
{

    /**
     * 引数名と content_folders の列名の対応
     */
    private const COLUMNS = [
        'folderTemplate' => 'folder_template',
        'pageTemplate' => 'page_template',
    ];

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
     * サイトルートのフォルダでも編集できる引数名
     *
     * タイトルや公開状態などは、サイトの設定から決まるため編集させない
     */
    private const SITE_ROOT_EDITABLE = ['folderTemplate', 'pageTemplate'];

    /**
     * 削除を中止したときに返すタイトルの上限件数
     */
    private const MAX_CHILD_TITLES = 20;

    /**
     * コンテンツフォルダ関連のツールをサーバーに登録する
     *
     * @param \Mcp\Server\McpServer $server SDK のサーバー
     * @return \Mcp\Server\McpServer
     */
    public function registerTools(\Mcp\Server\McpServer $server): \Mcp\Server\McpServer
    {
        return $server
            ->tool(
                name: 'getContentFolders',
                description: 'コンテンツフォルダの一覧を、サイト内の並び順で取得します。サイトルートのフォルダも含みます。フォルダの中にページなどを作るときの parentId には、id ではなく content.id を使います',
                callback: [$this, 'getContentFolders'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_READ,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'keyword' => ['type' => 'string', 'description' => '検索キーワード（フォルダのタイトルを対象に検索）'],
                        'siteId' => ['type' => 'number', 'description' => 'サイトID（省略時は全て）'],
                        'parentId' => ['type' => 'number', 'description' => '親フォルダのコンテンツID（content.id）。直下のフォルダだけを取得（省略時は全て）'],
                        'status' => ['type' => 'number', 'description' => '公開ステータス（1: 公開のみ）（省略時は全て）'],
                        'limit' => ['type' => 'number', 'description' => '取得件数（省略時は20件、最大100件）'],
                        'page' => ['type' => 'number', 'description' => 'ページ番号（省略時は1ページ目）'],
                    ]
                ]
            )
            ->tool(
                name: 'getContentFolder',
                description: '指定されたIDのコンテンツフォルダを取得します。children_count は、下の階層も含めた中のコンテンツの件数です',
                callback: [$this, 'getContentFolder'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_READ,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => 'コンテンツフォルダID（必須）'],
                    ],
                    'required' => ['id']
                ]
            )
            ->tool(
                name: 'addContentFolder',
                description: 'コンテンツフォルダを追加します。フォルダの中にページなどを作るときの parentId には、戻り値の content.id を使います。フォルダが非公開の間は、中のコンテンツも公開されません',
                callback: [$this, 'addContentFolder'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_CREATE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'title' => ['type' => 'string', 'description' => 'フォルダのタイトル（必須）'],
                        'name' => ['type' => 'string', 'description' => 'URLのスラッグ。URLにおけるフォルダを特定する識別子（省略時はタイトルから自動生成）'],
                        'parentId' => ['type' => 'number', 'description' => '親フォルダのコンテンツID（content.id）（省略時はサイトルート）'],
                        'status' => ['type' => 'number', 'description' => '公開ステータス（0: 非公開, 1: 公開）（省略時は0）'],
                        'publishBegin' => ['type' => 'string', 'format' => 'date-time', 'description' => '公開開始日時（省略時はなし）'],
                        'publishEnd' => ['type' => 'string', 'format' => 'date-time', 'description' => '公開終了日時（省略時はなし）'],
                        'folderTemplate' => ['type' => 'string', 'description' => 'フォルダのテンプレート名（省略時は親フォルダの設定に従う）'],
                        'pageTemplate' => ['type' => 'string', 'description' => 'フォルダ内の固定ページに使うテンプレート名（省略時は親フォルダの設定に従う）'],
                        'siteId' => ['type' => 'number', 'description' => 'どのサイトに作成するかを指定するサイトID（省略時は親フォルダのサイト。親フォルダも省略した場合はメインサイト）'],
                    ],
                    'required' => ['title']
                ]
            )
            ->tool(
                name: 'editContentFolder',
                description: 'コンテンツフォルダを編集します。指定した項目だけを変更します。name または parentId を変えると、中のコンテンツのURLも変わります。非公開にすると、中のコンテンツも公開されなくなります。サイトルートのフォルダは、テンプレートだけを編集できます',
                callback: [$this, 'editContentFolder'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_UPDATE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => 'コンテンツフォルダID（必須）'],
                        'title' => ['type' => 'string', 'description' => 'フォルダのタイトル'],
                        'name' => ['type' => 'string', 'description' => 'URLのスラッグ。URLにおけるフォルダを特定する識別子'],
                        'parentId' => ['type' => 'number', 'description' => '親フォルダのコンテンツID（content.id）。同じサイトのフォルダに限る'],
                        'status' => ['type' => 'number', 'description' => '公開ステータス（0: 非公開, 1: 公開）'],
                        'publishBegin' => ['type' => 'string', 'format' => 'date-time', 'description' => '公開開始日時（空文字でなし）'],
                        'publishEnd' => ['type' => 'string', 'format' => 'date-time', 'description' => '公開終了日時（空文字でなし）'],
                        'folderTemplate' => ['type' => 'string', 'description' => 'フォルダのテンプレート名（空文字で親フォルダの設定に従う）'],
                        'pageTemplate' => ['type' => 'string', 'description' => 'フォルダ内の固定ページに使うテンプレート名（空文字で親フォルダの設定に従う）'],
                    ],
                    'required' => ['id']
                ]
            )
            ->tool(
                name: 'deleteContentFolder',
                description: 'コンテンツフォルダをゴミ箱へ移します。中にコンテンツがある場合は削除せず、件数とタイトルを返します。中身ごと削除するには、利用者に中身を伝えて了解を得てから includeChildren を指定してください。ゴミ箱から戻すと、1件ずつサイトルートの直下に戻り、元の階層には戻りません。中にあるエイリアスはゴミ箱に入らず、すぐに削除されます',
                callback: [$this, 'deleteContentFolder'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_DELETE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => 'コンテンツフォルダID（必須）'],
                        'includeChildren' => ['type' => 'boolean', 'description' => '中のコンテンツもすべてゴミ箱へ移すかどうか（省略時は false）。利用者の了解を得た場合だけ true にする'],
                    ],
                    'required' => ['id']
                ]
            );
    }

    /**
     * パーミッションチェック用のURLを取得する
     *
     * @param string $action ツール名
     * @param array $args 引数
     * @return array|false
     */
    public static function getPermissionUrl($action, $args = [])
    {
        switch ($action) {
            case 'addContentFolder':
                return ['POST' => '/baser-core/content_folders/add.json'];
            case 'editContentFolder':
                if (empty($args['id'])) return false;
                return ['POST' => "/baser-core/content_folders/edit/{$args['id']}.json"];
            case 'deleteContentFolder':
                if (empty($args['id'])) return false;
                return ['POST' => "/baser-core/content_folders/delete/{$args['id']}.json"];
            case 'getContentFolders':
                return ['GET' => '/baser-core/content_folders/index.json'];
            case 'getContentFolder':
                if (empty($args['id'])) return false;
                return ['GET' => "/baser-core/content_folders/view/{$args['id']}.json"];
            default:
                return false;
        }
    }

    /**
     * コンテンツフォルダの一覧を取得する
     *
     * @param string|null $keyword 検索キーワード
     * @param int|null $siteId サイトID
     * @param int|null $parentId 親フォルダのコンテンツID
     * @param int|null $status 公開ステータス
     * @param int|null $limit 取得件数
     * @param int|null $page ページ番号
     * @return array
     */
    public function getContentFolders(
        ?string $keyword = null,
        ?int $siteId = null,
        ?int $parentId = null,
        ?int $status = null,
        ?int $limit = 20,
        ?int $page = 1
    ): array
    {
        return $this->executeWithErrorHandling(function() use ($keyword, $siteId, $parentId, $status, $limit, $page) {
            $limit = $this->clampLimit($limit, 20);
            $page = max(1, $page ?? 1);

            /** @var \BaserCore\Service\ContentFoldersService $contentFoldersService */
            $contentFoldersService = $this->getService(ContentFoldersServiceInterface::class);
            $query = $contentFoldersService->getIndex(['limit' => $limit])
                ->orderBy(['Contents.lft' => 'ASC'])
                ->offset(($page - 1) * $limit);
            if ($status === 1) {
                $query->where(TableRegistry::getTableLocator()->get('BaserCore.Contents')->getConditionAllowPublish());
            }
            if ($keyword !== null) $query->where(['Contents.title LIKE' => '%' . $keyword . '%']);
            if ($siteId !== null) $query->where(['Contents.site_id' => $siteId]);
            if ($parentId !== null) $query->where(['Contents.parent_id' => $parentId]);

            $contentFolders = [];
            foreach($query->all() as $entity) {
                $contentFolders[] = $entity->toArray();
            }
            return $this->createSuccessResponse([
                'data' => $contentFolders,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'count' => count($contentFolders),
                ]
            ]);
        });
    }

    /**
     * 指定されたIDのコンテンツフォルダを取得する
     *
     * @param int $id コンテンツフォルダID
     * @return array
     */
    public function getContentFolder(int $id): array
    {
        return $this->executeWithErrorHandling(function() use ($id) {
            $contentFolder = $this->getEntity($id);
            $children = $this->getService(ContentsServiceInterface::class)->getChildren($contentFolder->content->id);
            return $this->createSuccessResponse(
                $contentFolder->toArray(),
                ['children_count' => $children? $children->count() : 0]
            );
        });
    }

    /**
     * コンテンツフォルダを追加する
     *
     * @param string $title フォルダのタイトル
     * @param string|null $name URLのスラッグ
     * @param int|null $parentId 親フォルダのコンテンツID
     * @param int|null $status 公開ステータス
     * @param string|null $publishBegin 公開開始日時
     * @param string|null $publishEnd 公開終了日時
     * @param string|null $folderTemplate フォルダのテンプレート名
     * @param string|null $pageTemplate フォルダ内の固定ページに使うテンプレート名
     * @param int|null $siteId サイトID
     * @param int|null $loginUserId ログインユーザーID
     * @return array
     */
    public function addContentFolder(
        string $title,
        ?string $name = null,
        ?int $parentId = null,
        ?int $status = null,
        ?string $publishBegin = null,
        ?string $publishEnd = null,
        ?string $folderTemplate = null,
        ?string $pageTemplate = null,
        ?int $siteId = null,
        ?int $loginUserId = null
    ): array
    {
        // 認証済みの操作者はリクエストのコンテキストから解決する
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        $args = compact(
            'title', 'name', 'parentId', 'status', 'publishBegin',
            'publishEnd', 'folderTemplate', 'pageTemplate'
        );
        return $this->executeWithErrorHandling(function() use ($args, $siteId, $loginUserId) {
            if ($args['parentId'] !== null) {
                $parent = $this->getParentFolder($args['parentId']);
                $siteId = $siteId ?? $parent->site_id;
                if ($parent->site_id !== $siteId) {
                    return $this->createErrorResponse('親フォルダには、siteId と同じサイトのフォルダを指定してください。');
                }
            } else {
                $siteId = $siteId ?? $this->getMainSiteId();
                if (!$siteId) {
                    return $this->createErrorResponse('サイトを特定できませんでした。siteId を指定してください。');
                }
                $args['parentId'] = $this->getSiteRootContentId($siteId);
                if (!$args['parentId']) {
                    return $this->createErrorResponse(
                        sprintf('サイトID %s のルートフォルダを特定できませんでした。parentId を指定してください。', $siteId)
                    );
                }
            }
            $error = $this->validateTemplates($args, $siteId);
            if ($error) return $this->createErrorResponse($error);

            // テンプレートの省略時は、管理画面と同じく親フォルダの設定に従う
            $postData = $this->toPostData($args) + ['folder_template' => '', 'page_template' => ''];
            $postData['content'] += [
                // plugin と type は固定値のためツール側で補う
                'plugin' => 'BaserCore',
                'type' => 'ContentFolder',
                'site_id' => $siteId,
                'self_status' => false,
                'author_id' => $loginUserId,
            ];
            /** @var \BaserCore\Service\ContentFoldersService $contentFoldersService */
            $contentFoldersService = $this->getService(ContentFoldersServiceInterface::class);
            $contentFolder = $this->getEntity($contentFoldersService->create($postData)->id);
            return $this->createSuccessResponse(
                $contentFolder->toArray(),
                [],
                sprintf('コンテンツフォルダ「%s」を追加しました。', $contentFolder->content->title),
                $loginUserId
            );
        });
    }

    /**
     * コンテンツフォルダを編集する
     *
     * 指定された項目のみを更新する。
     *
     * @param int $id コンテンツフォルダID
     * @param string|null $title フォルダのタイトル
     * @param string|null $name URLのスラッグ
     * @param int|null $parentId 親フォルダのコンテンツID
     * @param int|null $status 公開ステータス
     * @param string|null $publishBegin 公開開始日時
     * @param string|null $publishEnd 公開終了日時
     * @param string|null $folderTemplate フォルダのテンプレート名
     * @param string|null $pageTemplate フォルダ内の固定ページに使うテンプレート名
     * @param int|null $loginUserId ログインユーザーID
     * @return array
     */
    public function editContentFolder(
        int $id,
        ?string $title = null,
        ?string $name = null,
        ?int $parentId = null,
        ?int $status = null,
        ?string $publishBegin = null,
        ?string $publishEnd = null,
        ?string $folderTemplate = null,
        ?string $pageTemplate = null,
        ?int $loginUserId = null
    ): array
    {
        // 認証済みの操作者はリクエストのコンテキストから解決する
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        $args = compact(
            'title', 'name', 'parentId', 'status', 'publishBegin',
            'publishEnd', 'folderTemplate', 'pageTemplate'
        );
        return $this->executeWithErrorHandling(function() use ($id, $args, $loginUserId) {
            $target = $this->getEntity($id);
            $content = $target->content;
            if ($content->site_root) {
                $specified = array_keys(array_filter($args, fn($value) => $value !== null));
                if (array_diff($specified, self::SITE_ROOT_EDITABLE)) {
                    return $this->createErrorResponse('サイトルートのフォルダで編集できるのは、テンプレートだけです。');
                }
            }
            if ($args['parentId'] !== null) {
                $parent = $this->getParentFolder($args['parentId']);
                if ($parent->site_id !== $content->site_id) {
                    return $this->createErrorResponse('別のサイトのフォルダへは移動できません。');
                }
                if ($parent->lft >= $content->lft && $parent->rght <= $content->rght) {
                    return $this->createErrorResponse('自分自身や、自分の中にあるフォルダへは移動できません。');
                }
            }
            $error = $this->validateTemplates($args, $content->site_id);
            if ($error) return $this->createErrorResponse($error);

            $postData = $this->toPostData($args);
            // 同じ階層でのスラッグの重複は、親フォルダとスラッグの両方がないと確認できない
            if ($args['name'] !== null || $args['parentId'] !== null) {
                $postData['content'] += ['name' => $content->name, 'parent_id' => $content->parent_id];
            }
            // 終了日時の前後関係の確認には、開始日時も必要になる
            if ($args['publishBegin'] !== null || $args['publishEnd'] !== null) {
                foreach(['self_publish_begin', 'self_publish_end'] as $column) {
                    $postData['content'][$column] = $postData['content'][$column]
                        ?? $content->{$column}?->format('Y-m-d H:i:s');
                }
            }
            if ($postData['content']) {
                $postData['content']['id'] = $content->id;
            } else {
                unset($postData['content']);
            }

            /** @var \BaserCore\Service\ContentFoldersService $contentFoldersService */
            $contentFoldersService = $this->getService(ContentFoldersServiceInterface::class);
            $contentFoldersService->update($target, $postData);
            // URL と公開状態は中のコンテンツにも及ぶため、検索インデックスも合わせて更新する
            if (isset($postData['content'])) {
                $this->updateChildrenSearchIndexes($target);
            }
            $contentFolder = $this->getEntity($id);
            return $this->createSuccessResponse(
                $contentFolder->toArray(),
                [],
                sprintf('コンテンツフォルダ「%s」を編集しました。', $contentFolder->content->title),
                $loginUserId
            );
        });
    }

    /**
     * コンテンツフォルダをゴミ箱へ移す
     *
     * ContentFoldersService::delete() はゴミ箱に残らず中のコンテンツの扱いも
     * 定まらないため、管理画面と同じ ContentsService::delete() を1件ずつ使う。
     *
     * @param int $id コンテンツフォルダID
     * @param bool|null $includeChildren 中のコンテンツもすべてゴミ箱へ移すかどうか
     * @param int|null $loginUserId ログインユーザーID
     * @return array
     */
    public function deleteContentFolder(int $id, ?bool $includeChildren = null, ?int $loginUserId = null): array
    {
        // 認証済みの操作者はリクエストのコンテキストから解決する
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        return $this->executeWithErrorHandling(function() use ($id, $includeChildren, $loginUserId) {
            $contentFolder = $this->getEntity($id);
            $content = $contentFolder->content;
            if ($content->site_root) {
                return $this->createErrorResponse('サイトルートのフォルダは削除できません。');
            }
            $contentsTable = TableRegistry::getTableLocator()->get('BaserCore.Contents');
            return $contentsTable->getConnection()->transactional(function() use ($id, $content, $includeChildren, $loginUserId) {
                // 確認していないコンテンツが途中で加わらないよう、中身の取得から削除までフォルダをロックする
                $this->lockContent($content->id);
                $contentFolder = $this->getEntity($id);
                $children = $this->getChildren($contentFolder);
                if ($children && !$includeChildren) {
                    return $this->createErrorResponse($this->getChildrenMessage($children));
                }
                // 中のコンテンツの削除は、フォルダの削除とは別のアクセスルールで守られている。
                // まとめて削除することで制限を回避できないよう、1件ずつ確認する。
                if ($children && !$this->canDeleteContents(array_column($children, 'id'), $loginUserId)) {
                    return $this->createErrorResponse('フォルダの中に、削除する権限のないコンテンツがあります。何も削除していません。');
                }
                $this->deleteContents(array_merge([$contentFolder->content], $children));
                return $this->createSuccessResponse(
                    ['id' => $id, 'title' => $content->title, 'deleted_children_count' => count($children)],
                    [],
                    sprintf('コンテンツフォルダ「%s」と中のコンテンツ %d 件を削除しました。', $content->title, count($children)),
                    $loginUserId
                );
            });
        });
    }

    /**
     * コンテンツフォルダのエンティティを取得する
     *
     * @param int $id コンテンツフォルダID
     * @return \Cake\Datasource\EntityInterface
     */
    private function getEntity(int $id): EntityInterface
    {
        return $this->getService(ContentFoldersServiceInterface::class)->get($id);
    }

    /**
     * フォルダの中のコンテンツを、下の階層も含めて取得する
     *
     * @param \Cake\Datasource\EntityInterface $contentFolder コンテンツフォルダ
     * @return array<\Cake\Datasource\EntityInterface>
     */
    private function getChildren(EntityInterface $contentFolder): array
    {
        $children = $this->getService(ContentsServiceInterface::class)->getChildren($contentFolder->content->id);
        return $children? $children->all()->toList() : [];
    }

    /**
     * 親フォルダに指定できるコンテンツを取得する
     *
     * @param int $contentId コンテンツID
     * @return \Cake\Datasource\EntityInterface
     * @throws \BaserCore\Error\BcException
     */
    private function getParentFolder(int $contentId): EntityInterface
    {
        $parent = TableRegistry::getTableLocator()->get('BaserCore.Contents')->find()
            ->where(['Contents.id' => $contentId, 'Contents.type' => 'ContentFolder', 'Contents.alias_id IS' => null])
            ->first();
        if (!$parent) {
            throw new BcException('親フォルダが見つかりません。parentId には、フォルダの id ではなく content.id を指定してください。');
        }
        return $parent;
    }

    /**
     * テンプレートがサイトで選べるものかどうかを確認する
     *
     * @param array $args 引数
     * @param int $siteId サイトID
     * @return string|null エラーメッセージ
     */
    private function validateTemplates(array $args, int $siteId): ?string
    {
        // 管理画面の選択肢（ContentFoldersAdminService::getViewVarsForEdit()）と同じ範囲にする
        $themes = [Inflector::camelize(Configure::read('BcApp.coreFrontTheme'), '-')];
        try {
            $themes[] = $this->getService(SitesServiceInterface::class)->get($siteId)->getAppliedTheme();
        } catch (BcException) {
        }
        foreach(['folderTemplate' => 'ContentFolders', 'pageTemplate' => 'Pages'] as $key => $path) {
            // 空文字は「親フォルダの設定に従う」を表す
            if ($args[$key] === null || $args[$key] === '') continue;
            $templates = array_values(BcUtil::getTemplateList($path, array_unique($themes)));
            if (!in_array($args[$key], $templates, true)) {
                return sprintf('%s には次のいずれかを指定してください: %s', $key, implode(', ', $templates));
            }
        }
        return null;
    }

    /**
     * 中のコンテンツをすべて削除できるユーザーかどうかを判定する
     *
     * @param array<int> $contentIds コンテンツID
     * @param int|null $loginUserId 操作者のユーザーID
     * @return bool
     */
    private function canDeleteContents(array $contentIds, ?int $loginUserId): bool
    {
        if (!$loginUserId) return false;
        $user = $this->getService(UsersServiceInterface::class)->get($loginUserId);
        if (BcUtil::isAdminUser($user)) return true;
        $groupIds = Hash::extract($user->toArray(), 'user_groups.{n}.id');
        $baseUrl = '/' . BcUtil::getBaserCorePrefix() . Configure::read('BcPrefixAuth.Api/Admin.alias');
        /** @var \BaserCore\Service\PermissionsService $permissionsService */
        $permissionsService = $this->getService(PermissionsServiceInterface::class);
        foreach($contentIds as $contentId) {
            if (!$permissionsService->check("{$baseUrl}/baser-core/contents/delete/{$contentId}.json", $groupIds, 'POST')) {
                return false;
            }
        }
        return true;
    }

    /**
     * 中のコンテンツが理由で削除を中止したときのメッセージを取得する
     *
     * @param array<\Cake\Datasource\EntityInterface> $children 中のコンテンツ
     * @return string
     */
    private function getChildrenMessage(array $children): string
    {
        $titles = array_map(
            fn($child) => sprintf('- %s（%s）', $child->title, $child->alias_id? 'エイリアス' : $child->type),
            array_slice($children, 0, self::MAX_CHILD_TITLES)
        );
        $rest = count($children) - count($titles);
        if ($rest > 0) $titles[] = sprintf('- ほか %d 件', $rest);
        return sprintf("フォルダの中にコンテンツが %d 件あるため、削除していません。\n", count($children))
            . implode("\n", $titles)
            . "\n中身ごと削除する場合は、利用者の了解を得てから includeChildren に true を指定してください。";
    }

    /**
     * 引数を保存データに変換する
     *
     * 指定のない項目は含めない。
     *
     * @param array $args 引数
     * @return array
     */
    private function toPostData(array $args): array
    {
        $postData = ['content' => []];
        foreach(self::COLUMNS as $key => $column) {
            if (isset($args[$key])) $postData[$column] = $args[$key];
        }
        foreach(self::CONTENT_COLUMNS as $key => $column) {
            if (isset($args[$key])) $postData['content'][$column] = $args[$key];
        }
        if (isset($postData['content']['self_status'])) {
            $postData['content']['self_status'] = (bool)$postData['content']['self_status'];
        }
        return $postData;
    }

    /**
     * コンテンツをロックする
     *
     * フォルダの中への追加や移動は、TreeBehavior がフォルダの rght を更新するため、
     * フォルダの行をロックすると、トランザクションが終わるまで待たされる。
     *
     * @param int $contentId コンテンツID
     * @return void
     */
    private function lockContent(int $contentId): void
    {
        $contentsTable = TableRegistry::getTableLocator()->get('BaserCore.Contents');
        // SQLite は行のロックに対応していない
        if ($contentsTable->getConnection()->getDriver() instanceof Sqlite) return;
        $contentsTable->find()
            ->select(['Contents.id'])
            ->where(['Contents.id' => $contentId])
            ->epilog('FOR UPDATE')
            ->all()
            ->toList();
    }

    /**
     * 渡されたコンテンツだけをゴミ箱へ移す
     *
     * @param array<\Cake\Datasource\EntityInterface> $contents 親から順に並んだコンテンツ
     * @return void
     * @throws \BaserCore\Error\BcException
     */
    private function deleteContents(array $contents): void
    {
        /** @var \BaserCore\Service\ContentsService $contentsService */
        $contentsService = $this->getService(ContentsServiceInterface::class);
        // 参照元を削除するとエイリアスも消えるため、エイリアスを先に削除する。
        // 残りは、親を先に削除すると階層が壊れるため、子から順に削除する。
        $aliases = array_filter($contents, fn($content) => $content->alias_id);
        $others = array_filter($contents, fn($content) => !$content->alias_id);
        foreach(array_merge($aliases, array_reverse($others)) as $content) {
            if (!$contentsService->delete($content->id)) {
                throw new BcException('コンテンツフォルダの削除に失敗しました。何も削除していません。');
            }
        }
    }

    /**
     * 中のコンテンツの検索インデックスを、現在の公開状態とURLに合わせて作り直す
     *
     * コンテンツ自体は保存せず、検索インデックスだけを更新する。
     *
     * @param \Cake\Datasource\EntityInterface $contentFolder コンテンツフォルダ
     * @return void
     */
    private function updateChildrenSearchIndexes(EntityInterface $contentFolder): void
    {
        if (!Plugin::isLoaded('BcSearchIndex')) return;
        foreach($this->getChildren($contentFolder) as $child) {
            // エイリアスは検索インデックスを持たない
            if ($child->alias_id || !Plugin::isLoaded($child->plugin)) continue;
            $table = TableRegistry::getTableLocator()->get($child->plugin . '.' . Inflector::pluralize($child->type));
            if (!$table->hasBehavior('BcSearchIndexManager')) continue;
            $entity = $table->get($child->entity_id, contain: ['Contents']);
            if ($entity->content->exclude_search) {
                $table->deleteSearchIndex($entity->id);
            } else {
                $table->saveSearchIndex($table->createSearchIndex($entity));
            }
            // コンテンツに属するデータの検索インデックスも更新する
            if ($child->type === 'CustomContent') {
                $this->updateCustomEntriesSearchIndexes($entity);
            } elseif (method_exists($table, 'createRelatedSearchIndexes')) {
                $table->createRelatedSearchIndexes($entity);
            }
        }
    }

    /**
     * カスタムエントリーの検索インデックスを作り直す
     *
     * CustomContentsTable::createRelatedSearchIndexes() はエントリー自体を保存し直し、
     * 更新日時などが変わるため使わない。
     *
     * @param \Cake\Datasource\EntityInterface $customContent カスタムコンテンツ
     * @return void
     */
    private function updateCustomEntriesSearchIndexes(EntityInterface $customContent): void
    {
        if (!$customContent->custom_table_id) return;
        $customEntriesTable = TableRegistry::getTableLocator()->get('BcCustomContent.CustomEntries');
        $customEntriesTable->setUp($customContent->custom_table_id);
        foreach($customEntriesTable->find()->all() as $entry) {
            $customEntriesTable->saveSearchIndex($customEntriesTable->createSearchIndex($entry));
        }
    }

}
