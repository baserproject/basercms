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

namespace BcMcp\Mcp\BcContentLink;

use BaserCore\Error\BcException;
use BaserCore\Service\ContentsServiceInterface;
use BcContentLink\Service\ContentLinksServiceInterface;
use BcMcp\Mcp\BaseMcpTool;
use BcMcp\Mcp\ContentPlacementTrait;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;

/**
 * リンクツールクラス
 *
 * コンテンツ一覧に置く「リンク」のCRUD操作を提供する。
 *
 * リンクは content_links テーブルと contents テーブルの複合構造であり、URLが2種類ある点に注意する。
 * - content_links.url … リンク先のURL（url）
 * - contents.url … リンク自体のURL（content.url）。開くとリンク先へ移る
 */
class ContentLinksTool extends BaseMcpTool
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
        'blankLink' => 'blank_link',
        'excludeMenu' => 'exclude_menu',
    ];

    /**
     * リンク関連のツールをサーバーに登録する
     *
     * @param \Mcp\Server\McpServer $server SDK のサーバー
     * @return \Mcp\Server\McpServer
     */
    public function registerTools(\Mcp\Server\McpServer $server): \Mcp\Server\McpServer
    {
        $urlDescription = 'リンク先のURL。https:// か http:// で始まるURL、または / で始まるサイト内のURL。255文字以内';
        return $server
            ->tool(
                name: 'getContentLinks',
                description: 'コンテンツ一覧に置かれた「リンク」の一覧を、サイト内の並び順で取得します。url はリンク先のURL、content.url はリンク自体のURLです',
                callback: [$this, 'getContentLinks'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_READ,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'keyword' => ['type' => 'string', 'description' => '検索キーワード（タイトルとリンク先のURLを対象に検索）'],
                        'siteId' => ['type' => 'number', 'description' => 'サイトID（省略時は全て）'],
                        'parentId' => ['type' => 'number', 'description' => '親フォルダのコンテンツID（content.id）。直下のリンクだけを取得（省略時は全て）'],
                        'status' => ['type' => 'number', 'description' => '公開ステータス（1: 公開のみ）（省略時は全て）'],
                        'limit' => ['type' => 'number', 'description' => '取得件数（省略時は20件、最大100件）'],
                        'page' => ['type' => 'number', 'description' => 'ページ番号（省略時は1ページ目）'],
                    ]
                ]
            )
            ->tool(
                name: 'getContentLink',
                description: '指定されたIDのリンクを取得します。url はリンク先のURL、content.url はリンク自体のURLです',
                callback: [$this, 'getContentLink'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_READ,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => 'リンクID（必須）'],
                    ],
                    'required' => ['id']
                ]
            )
            ->tool(
                name: 'addContentLink',
                description: 'コンテンツ一覧に「リンク」を追加します。メニューに外部サイトなどへのリンクを出すときに使います。本文の中のリンクには使いません。'
                    . '並び順は、追加したあとに sortContents で変えられます',
                callback: [$this, 'addContentLink'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_CREATE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'title' => ['type' => 'string', 'description' => 'タイトル（必須）。メニューなどに出る名前'],
                        'url' => ['type' => 'string', 'description' => $urlDescription . '（必須）'],
                        'name' => ['type' => 'string', 'description' => 'URLのスラッグ。リンク自体のURLに使う名前（省略時はタイトルから自動生成）。同じ階層で重なるときは _2 などの連番が付く'],
                        'parentId' => ['type' => 'number', 'description' => '親フォルダのコンテンツID（content.id）（省略時はサイトルート）。メニューの一番上の階層に出すときは省略する'],
                        'siteId' => ['type' => 'number', 'description' => 'サイトID（省略時は親フォルダのサイト。親フォルダも省略した場合はメインサイト）'],
                        'status' => ['type' => 'number', 'description' => '公開ステータス（0: 非公開, 1: 公開）（省略時は0）'],
                        'publishBegin' => ['type' => 'string', 'format' => 'date-time', 'description' => '公開開始日時（省略時はなし）'],
                        'publishEnd' => ['type' => 'string', 'format' => 'date-time', 'description' => '公開終了日時（省略時はなし）'],
                        'blankLink' => ['type' => 'boolean', 'description' => 'メニューのリンクを別ウィンドウで開くかどうか（省略時は false）'],
                        'excludeMenu' => ['type' => 'boolean', 'description' => 'メニューに出さないかどうか（省略時は false）'],
                    ],
                    'required' => ['title', 'url']
                ]
            )
            ->tool(
                name: 'editContentLink',
                description: 'コンテンツ一覧の「リンク」を編集します。指定した項目だけを変更します',
                callback: [$this, 'editContentLink'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_UPDATE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => 'リンクID（必須）'],
                        'title' => ['type' => 'string', 'description' => 'タイトル'],
                        'url' => ['type' => 'string', 'description' => $urlDescription],
                        'name' => ['type' => 'string', 'description' => 'URLのスラッグ。リンク自体のURLに使う名前。同じ階層で重なるときは _2 などの連番が付く'],
                        'parentId' => ['type' => 'number', 'description' => '親フォルダのコンテンツID（content.id）。同じサイトのフォルダに限る'],
                        'status' => ['type' => 'number', 'description' => '公開ステータス（0: 非公開, 1: 公開）'],
                        'publishBegin' => ['type' => 'string', 'format' => 'date-time', 'description' => '公開開始日時（空文字でなし）'],
                        'publishEnd' => ['type' => 'string', 'format' => 'date-time', 'description' => '公開終了日時（空文字でなし）'],
                        'blankLink' => ['type' => 'boolean', 'description' => 'メニューのリンクを別ウィンドウで開くかどうか'],
                        'excludeMenu' => ['type' => 'boolean', 'description' => 'メニューに出さないかどうか'],
                    ],
                    'required' => ['id']
                ]
            )
            ->tool(
                name: 'deleteContentLink',
                description: 'コンテンツ一覧の「リンク」をゴミ箱へ移します。リンク先のページは削除しません',
                callback: [$this, 'deleteContentLink'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_DELETE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => 'リンクID（必須）'],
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
            // リンクだけの一覧の API はないため、コンテンツ一覧の API に合わせる
            case 'getContentLinks':
                return ['GET' => '/baser-core/contents/index.json'];
            case 'addContentLink':
                return ['POST' => '/bc-content-link/content_links/add.json'];
            case 'getContentLink':
                if (empty($args['id'])) return false;
                return ['GET' => "/bc-content-link/content_links/view/{$args['id']}.json"];
            case 'editContentLink':
                if (empty($args['id'])) return false;
                return ['POST' => "/bc-content-link/content_links/edit/{$args['id']}.json"];
            case 'deleteContentLink':
                if (empty($args['id'])) return false;
                return ['POST' => "/bc-content-link/content_links/delete/{$args['id']}.json"];
            default:
                return false;
        }
    }

    /**
     * リンクの一覧を取得する
     *
     * @param string|null $keyword 検索キーワード
     * @param int|null $siteId サイトID
     * @param int|null $parentId 親フォルダのコンテンツID
     * @param int|null $status 公開ステータス
     * @param int|null $limit 取得件数
     * @param int|null $page ページ番号
     * @return array
     */
    public function getContentLinks(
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

            $table = TableRegistry::getTableLocator()->get('BcContentLink.ContentLinks');
            $query = $table->find()
                ->contain(['Contents'])
                ->orderBy(['Contents.lft' => 'ASC'])
                ->limit($limit)
                ->offset(($page - 1) * $limit);
            if ($status === 1) $query->where($table->Contents->getConditionAllowPublish());
            if ($keyword !== null) {
                $query->where(['OR' => [
                    'Contents.title LIKE' => '%' . $keyword . '%',
                    'ContentLinks.url LIKE' => '%' . $keyword . '%',
                ]]);
            }
            if ($siteId !== null) $query->where(['Contents.site_id' => $siteId]);
            if ($parentId !== null) $query->where(['Contents.parent_id' => $parentId]);

            $contentLinks = [];
            foreach($query->all() as $entity) {
                $contentLinks[] = $entity->toArray();
            }
            return $this->createSuccessResponse([
                'data' => $contentLinks,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'count' => count($contentLinks),
                ]
            ]);
        });
    }

    /**
     * 指定されたIDのリンクを取得する
     *
     * @param int $id リンクID
     * @return array
     */
    public function getContentLink(int $id): array
    {
        return $this->executeWithErrorHandling(fn() => $this->createSuccessResponse($this->getEntity($id)->toArray()));
    }

    /**
     * リンクを追加する
     *
     * @param string $title タイトル
     * @param string $url リンク先のURL
     * @param string|null $name URLのスラッグ
     * @param int|null $parentId 親フォルダのコンテンツID
     * @param int|null $siteId サイトID
     * @param int|null $status 公開ステータス
     * @param string|null $publishBegin 公開開始日時
     * @param string|null $publishEnd 公開終了日時
     * @param bool|null $blankLink 別ウィンドウで開くかどうか
     * @param bool|null $excludeMenu メニューに出さないかどうか
     * @param int|null $loginUserId ログインユーザーID
     * @return array
     */
    public function addContentLink(
        string $title,
        string $url,
        ?string $name = null,
        ?int $parentId = null,
        ?int $siteId = null,
        ?int $status = null,
        ?string $publishBegin = null,
        ?string $publishEnd = null,
        ?bool $blankLink = null,
        ?bool $excludeMenu = null,
        ?int $loginUserId = null
    ): array
    {
        // 認証済みの操作者はリクエストのコンテキストから解決する
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        $args = compact(array_keys(self::CONTENT_COLUMNS));
        return $this->executeWithErrorHandling(function() use ($args, $url, $siteId, $loginUserId) {
            $this->assertUrl($url);
            [$args['parentId'], $siteId] = $this->resolvePlacement($args['parentId'], $siteId);
            $contentLink = $this->getService(ContentLinksServiceInterface::class)->create([
                'url' => $url,
                'content' => $this->toContentData($args) + [
                    // plugin と type は固定値のためツール側で補う
                    'plugin' => 'BcContentLink',
                    'type' => 'ContentLink',
                    'site_id' => $siteId,
                    'self_status' => false,
                    'blank_link' => false,
                    'exclude_menu' => false,
                    'author_id' => $loginUserId,
                ]
            ]);
            $contentLink = $this->getEntity($contentLink->id);
            return $this->createSuccessResponse(
                $contentLink->toArray(),
                [],
                sprintf('リンク「%s」を追加しました。', $contentLink->content->title),
                $loginUserId
            );
        });
    }

    /**
     * リンクを編集する
     *
     * 指定された項目のみを更新する。
     *
     * @param int $id リンクID
     * @param string|null $title タイトル
     * @param string|null $url リンク先のURL
     * @param string|null $name URLのスラッグ
     * @param int|null $parentId 親フォルダのコンテンツID
     * @param int|null $status 公開ステータス
     * @param string|null $publishBegin 公開開始日時
     * @param string|null $publishEnd 公開終了日時
     * @param bool|null $blankLink 別ウィンドウで開くかどうか
     * @param bool|null $excludeMenu メニューに出さないかどうか
     * @param int|null $loginUserId ログインユーザーID
     * @return array
     */
    public function editContentLink(
        int $id,
        ?string $title = null,
        ?string $url = null,
        ?string $name = null,
        ?int $parentId = null,
        ?int $status = null,
        ?string $publishBegin = null,
        ?string $publishEnd = null,
        ?bool $blankLink = null,
        ?bool $excludeMenu = null,
        ?int $loginUserId = null
    ): array
    {
        // 認証済みの操作者はリクエストのコンテキストから解決する
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        $args = compact(array_keys(self::CONTENT_COLUMNS));
        return $this->executeWithErrorHandling(function() use ($id, $args, $url, $loginUserId) {
            $target = $this->getEntity($id);
            $content = $target->content;
            $contentData = $this->toContentData($args);
            if (!$contentData && $url === null) throw new BcException('変更する項目を1つ以上指定してください。');
            if ($url !== null) $this->assertUrl($url);
            if ($args['parentId'] !== null) $this->assertMovable($content, $args['parentId']);

            $postData = ['id' => $id];
            if ($url !== null) $postData['url'] = $url;
            if ($contentData) {
                $postData['content'] = $this->complementContentData($contentData, $content) + ['id' => $content->id];
            }
            $this->getService(ContentLinksServiceInterface::class)->update($target, $postData);
            $contentLink = $this->getEntity($id);
            return $this->createSuccessResponse(
                $contentLink->toArray(),
                [],
                sprintf('リンク「%s」を編集しました。', $contentLink->content->title),
                $loginUserId
            );
        });
    }

    /**
     * リンクをゴミ箱へ移す
     *
     * ContentLinksService::delete() はゴミ箱に残らないため、管理画面と同じ ContentsService::delete() を使う。
     *
     * @param int $id リンクID
     * @param int|null $loginUserId ログインユーザーID
     * @return array
     */
    public function deleteContentLink(int $id, ?int $loginUserId = null): array
    {
        // 認証済みの操作者はリクエストのコンテキストから解決する
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        return $this->executeWithErrorHandling(function() use ($id, $loginUserId) {
            $content = $this->getEntity($id)->content;
            $title = $content->title;
            /** @var \BaserCore\Service\ContentsService $contentsService */
            $contentsService = $this->getService(ContentsServiceInterface::class);
            if (!$contentsService->delete($content->id)) {
                return $this->createErrorResponse('リンクの削除に失敗しました。');
            }
            return $this->createSuccessResponse(
                ['id' => $id, 'title' => $title],
                [],
                sprintf('リンク「%s」を削除しました。', $title),
                $loginUserId
            );
        });
    }

    /**
     * リンクのエンティティを取得する
     *
     * @param int $id リンクID
     * @return \Cake\Datasource\EntityInterface
     * @throws \BaserCore\Error\BcException
     */
    private function getEntity(int $id): EntityInterface
    {
        $contentLink = TableRegistry::getTableLocator()->get('BcContentLink.ContentLinks')->find()
            ->contain(['Contents'])
            ->where(['ContentLinks.id' => $id])
            ->first();
        if (!$contentLink) throw new BcException('指定されたIDのリンクがありません。');
        return $contentLink;
    }

    /**
     * リンク先のURLを確かめる
     *
     * 新規登録の入力チェックは空の値を許すため、編集と同じ条件で確かめる。
     *
     * @param string $url リンク先のURL
     * @return void
     * @throws \BaserCore\Error\BcException
     */
    private function assertUrl(string $url): void
    {
        $errors = TableRegistry::getTableLocator()->get('BcContentLink.ContentLinks')->getValidator()
            ->validate(['id' => 1, 'url' => $url], false);
        if (!empty($errors['url'])) throw new BcException('url: ' . implode(' ', $errors['url']));
    }

    /**
     * 引数を contents の保存データに変換する
     *
     * 指定のない項目は含めない。
     *
     * @param array $args 引数
     * @return array
     */
    private function toContentData(array $args): array
    {
        $data = [];
        foreach(self::CONTENT_COLUMNS as $key => $column) {
            if (isset($args[$key])) $data[$column] = $args[$key];
        }
        if (isset($data['self_status'])) $data['self_status'] = (bool)$data['self_status'];
        return $data;
    }

}
