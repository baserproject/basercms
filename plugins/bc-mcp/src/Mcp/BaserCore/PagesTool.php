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

use BaserCore\Service\PagesService;
use BaserCore\Service\PagesServiceInterface;
use BcMcp\Mcp\BaseMcpTool;
use BcMcp\Mcp\UploadedImageTrait;

/**
 * 固定ページツールクラス
 *
 * 固定ページのCRUD操作を提供する。
 *
 * 固定ページは pages テーブルと contents テーブルの複合構造であり、名前が
 * 紛らわしい点に注意する。
 * - pages.contents … ページ本文（HTML）
 * - pages.content（Contents アソシエーション）… タイトル・URL・公開状態・親フォルダ
 *
 * 公開期間は contents.self_publish_begin / self_publish_end に保存する。
 * publish_begin / publish_end は、保存時に親フォルダの公開期間も踏まえて計算し直される。
 */
class PagesTool extends BaseMcpTool
{

    use UploadedImageTrait;

    /**
     * 固定ページ関連のツールをサーバーに登録する
     *
     * @param \Mcp\Server\McpServer $server SDK のサーバー
     * @return \Mcp\Server\McpServer
     */
    public function registerTools(\Mcp\Server\McpServer $server): \Mcp\Server\McpServer
    {
        return $server
            ->tool(
                name: 'getPages',
                description: '固定ページの一覧を取得します',
                callback: [$this, 'getPages'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_READ,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'keyword' => ['type' => 'string', 'description' => '検索キーワード（ページ本文を対象に検索）'],
                        'siteId' => ['type' => 'number', 'description' => 'サイトID（省略時は全て）'],
                        'status' => ['type' => 'number', 'description' => '公開ステータス（1: 公開のみ）（省略時は全て）'],
                        'limit' => ['type' => 'number', 'description' => '取得件数（省略時は10件、最大100件）'],
                        'page' => ['type' => 'number', 'description' => 'ページ番号（省略時は1ページ目）'],
                    ]
                ]
            )
            ->tool(
                name: 'getPage',
                description: '指定されたIDの固定ページを取得します',
                callback: [$this, 'getPage'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_READ,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => '固定ページID（必須）'],
                    ],
                    'required' => ['id']
                ]
            )
            ->tool(
                name: 'addPage',
                description: '固定ページを追加します',
                callback: [$this, 'addPage'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_CREATE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'title' => ['type' => 'string', 'description' => 'ページタイトル（必須）'],
                        'content' => ['type' => 'string', 'description' => 'ページ本文、マークダウン不可、HTML推奨'],
                        'name' => ['type' => 'string', 'description' => 'URLのスラッグ。URLにおけるページを特定する識別子（省略時は自動採番）'],
                        'parentId' => ['type' => 'number', 'description' => '親フォルダのコンテンツID（省略時はサイトルート）'],
                        'siteId' => ['type' => 'number', 'description' => 'どのサイトに作成するかを指定するサイトID（省略時はメインサイト）'],
                        'status' => ['type' => 'number', 'description' => '公開ステータス（0: 非公開, 1: 公開）（省略時は0）'],
                        'publishBegin' => ['type' => 'string', 'format' => 'date-time', 'description' => '公開開始日時（省略時はなし）'],
                        'publishEnd' => ['type' => 'string', 'format' => 'date-time', 'description' => '公開終了日時（省略時はなし）'],
                        'pageTemplate' => ['type' => 'string', 'description' => 'ページテンプレート名（省略時はデフォルト）'],
                        'eyeCatch' => ['type' => 'string', 'description' => 'アイキャッチ画像。公開されている画像のURL、または addImageUploadLink が返した image の値（upload:…）'],
                    ],
                    'required' => ['title']
                ]
            )
            ->tool(
                name: 'editPage',
                description: '固定ページを編集します',
                callback: [$this, 'editPage'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_UPDATE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => '固定ページID（必須）'],
                        'title' => ['type' => 'string', 'description' => 'ページタイトル'],
                        'content' => ['type' => 'string', 'description' => 'ページ本文、マークダウン不可、HTML推奨'],
                        'name' => ['type' => 'string', 'description' => 'URLのスラッグ。URLにおけるページを特定する識別子'],
                        'parentId' => ['type' => 'number', 'description' => '親フォルダのコンテンツID'],
                        'status' => ['type' => 'number', 'description' => '公開ステータス（0: 非公開, 1: 公開）'],
                        'publishBegin' => ['type' => 'string', 'format' => 'date-time', 'description' => '公開開始日時'],
                        'publishEnd' => ['type' => 'string', 'format' => 'date-time', 'description' => '公開終了日時'],
                        'pageTemplate' => ['type' => 'string', 'description' => 'ページテンプレート名'],
                        'eyeCatch' => ['type' => 'string', 'description' => 'アイキャッチ画像。公開されている画像のURL、または addImageUploadLink が返した image の値（upload:…）。空文字を指定すると外します'],
                    ],
                    'required' => ['id']
                ]
            )
            ->tool(
                name: 'deletePage',
                description: '指定されたIDの固定ページを削除します。ゴミ箱には残らず完全に削除されます',
                callback: [$this, 'deletePage'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_DELETE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => '固定ページID（必須）'],
                    ],
                    'required' => ['id']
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
        switch ($action) {
            case 'addPage':
                return ['POST' => '/baser-core/pages/add.json'];
            case 'editPage':
                if (empty($args['id'])) return false;
                return ['POST' => "/baser-core/pages/edit/{$args['id']}.json"];
            case 'deletePage':
                if (empty($args['id'])) return false;
                return ['POST' => "/baser-core/pages/delete/{$args['id']}.json"];
            case 'getPages':
                return ['GET' => '/baser-core/pages/index.json'];
            case 'getPage':
                if (empty($args['id'])) return false;
                return ['GET' => "/baser-core/pages/view/{$args['id']}.json"];
            default:
                return false;
        }
    }

    /**
     * 固定ページの一覧を取得する
     *
     * @param string|null $keyword 検索キーワード
     * @param int|null $siteId サイトID
     * @param int|null $status 公開ステータス
     * @param int|null $limit 取得件数
     * @param int|null $page ページ番号
     * @return array
     */
    public function getPages(
        ?string $keyword = null,
        ?int $siteId = null,
        ?int $status = null,
        ?int $limit = 10,
        ?int $page = 1
    ): array
    {
        return $this->executeWithErrorHandling(function() use ($keyword, $siteId, $status, $limit, $page) {
            /** @var PagesService $pagesService */
            $pagesService = $this->getService(PagesServiceInterface::class);

            $limit = $this->clampLimit($limit, 10);
            $params = ['limit' => $limit];
            // getIndex は contents（ページ本文）に対する LIKE 検索に対応する
            if ($keyword !== null) $params['contents'] = $keyword;
            if ($status === 1) $params['status'] = 'publish';

            $query = $pagesService->getIndex($params);
            if ($siteId !== null) {
                $query->where(['Contents.site_id' => $siteId]);
            }
            $page = $page ?? 1;
            if ($page > 1) {
                $query->offset(($page - 1) * $limit);
            }

            $pages = [];
            foreach($query->all() as $entity) {
                $pages[] = $entity->toArray();
            }

            // 他の一覧系ツールと同じ形式（data / pagination）で返す。
            // 素の配列を返すと outputSchema で宣言している object 型と矛盾する
            return $this->createSuccessResponse([
                'data' => $pages,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'count' => count($pages),
                ]
            ]);
        });
    }

    /**
     * 指定されたIDの固定ページを取得する
     *
     * @param int $id 固定ページID
     * @return array
     */
    public function getPage(int $id): array
    {
        return $this->executeWithErrorHandling(function() use ($id) {
            /** @var PagesService $pagesService */
            $pagesService = $this->getService(PagesServiceInterface::class);
            $page = $pagesService->get($id);
            return $this->createSuccessResponse($page->toArray());
        });
    }

    /**
     * 固定ページを追加する
     *
     * 引数の $content（ページ本文）は pages.contents へ、タイトルや URL などは
     * content キー（Contents アソシエーション）へ格納する。
     *
     * @param string $title ページタイトル
     * @param string|null $content ページ本文
     * @param string|null $name URLのスラッグ
     * @param int|null $parentId 親フォルダのコンテンツID
     * @param int|null $siteId サイトID
     * @param int|null $status 公開ステータス
     * @param string|null $publishBegin 公開開始日時
     * @param string|null $publishEnd 公開終了日時
     * @param string|null $pageTemplate ページテンプレート
     * @param string|null $eyeCatch アイキャッチ画像
     * @param int|null $loginUserId ログインユーザーID
     * @return array
     */
    public function addPage(
        string $title,
        ?string $content = null,
        ?string $name = null,
        ?int $parentId = null,
        ?int $siteId = null,
        ?int $status = 0,
        ?string $publishBegin = null,
        ?string $publishEnd = null,
        ?string $pageTemplate = null,
        ?string $eyeCatch = null,
        ?int $loginUserId = null
    ): array
    {
        // 認証済みの操作者はリクエストのコンテキストから解決する
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        return $this->executeWithErrorHandling(function() use (
            $title, $content, $name, $parentId, $siteId, $status,
            $publishBegin, $publishEnd, $pageTemplate, $eyeCatch, $loginUserId
        ) {
            if (empty($title)) {
                return $this->createErrorResponse('タイトルは必須です');
            }

            /** @var PagesService $pagesService */
            $pagesService = $this->getService(PagesServiceInterface::class);

            // 固定ページは Content が必須で、Content にはサイトの指定が必須である。
            // つまり「どのサイトに作るのか」という情報が必ず必要になるため、
            // 省略された場合はメインサイトを解決する（ID の決め打ちはしない）。
            $siteId = $siteId ?? $this->getMainSiteId();
            if (!$siteId) {
                return $this->createErrorResponse(
                    'サイトを特定できませんでした。siteId を指定してください。'
                );
            }

            // 固定ページはサイト内のいずれかのフォルダに属する必要がある。
            // 省略された場合は指定されたサイトのルートに配置する。
            $parentId = $parentId ?? $this->getSiteRootContentId($siteId);
            if (!$parentId) {
                return $this->createErrorResponse(
                    sprintf('サイトID %s のルートフォルダを特定できませんでした。parentId を指定してください。', $siteId)
                );
            }

            $contentData = [
                'title' => $title,
                // plugin と type は固定値のためツール側で補う
                'plugin' => 'BaserCore',
                'type' => 'Page',
                'site_id' => $siteId,
                'parent_id' => $parentId,
                'self_status' => (bool)$status,
                'author_id' => $loginUserId,
            ];
            if ($name !== null) $contentData['name'] = $name;
            if ($publishBegin !== null) $contentData['self_publish_begin'] = $publishBegin;
            if ($publishEnd !== null) $contentData['self_publish_end'] = $publishEnd;

            $postData = [
                // ページ本文は pages.contents に保存する
                'contents' => $content ?? '',
                'content' => $contentData,
            ];
            if ($pageTemplate !== null) $postData['page_template'] = $pageTemplate;

            if ($eyeCatch !== null && $eyeCatch !== '') {
                $page = $this->saveUploadedImage($eyeCatch, $loginUserId, function($file) use ($pagesService, $postData) {
                    $postData['content']['eyecatch'] = $file;
                    return $pagesService->create($postData);
                }, 'アイキャッチ画像');
            } else {
                $page = $pagesService->create($postData);
            }

            return $this->createSuccessResponse(
                $page->toArray(),
                [],
                sprintf('固定ページ「%s」を追加しました。', $title),
                $loginUserId
            );
        });
    }

    /**
     * 固定ページを編集する
     *
     * 指定された項目のみを更新する。
     *
     * @param int $id 固定ページID
     * @param string|null $title ページタイトル
     * @param string|null $content ページ本文
     * @param string|null $name URLのスラッグ
     * @param int|null $parentId 親フォルダのコンテンツID
     * @param int|null $status 公開ステータス
     * @param string|null $publishBegin 公開開始日時
     * @param string|null $publishEnd 公開終了日時
     * @param string|null $pageTemplate ページテンプレート
     * @param string|null $eyeCatch アイキャッチ画像
     * @param int|null $loginUserId ログインユーザーID
     * @return array
     */
    public function editPage(
        int $id,
        ?string $title = null,
        ?string $content = null,
        ?string $name = null,
        ?int $parentId = null,
        ?int $status = null,
        ?string $publishBegin = null,
        ?string $publishEnd = null,
        ?string $pageTemplate = null,
        ?string $eyeCatch = null,
        ?int $loginUserId = null
    ): array
    {
        // 認証済みの操作者はリクエストのコンテキストから解決する
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        return $this->executeWithErrorHandling(function() use (
            $id, $title, $content, $name, $parentId, $status,
            $publishBegin, $publishEnd, $pageTemplate, $eyeCatch, $loginUserId
        ) {
            /** @var PagesService $pagesService */
            $pagesService = $this->getService(PagesServiceInterface::class);
            $target = $pagesService->get($id);

            $contentData = ['id' => $target->content->id];
            if ($title !== null) $contentData['title'] = $title;
            if ($name !== null) $contentData['name'] = $name;
            if ($parentId !== null) $contentData['parent_id'] = $parentId;
            if ($status !== null) $contentData['self_status'] = (bool)$status;
            // 終了日時の前後関係の確認には、開始日時も必要になる。
            // 片方だけ指定された場合は、もう片方を現在の値で補う
            if ($publishBegin !== null || $publishEnd !== null) {
                $contentData['self_publish_begin'] = $publishBegin
                    ?? $target->content->self_publish_begin?->format('Y-m-d H:i:s');
                $contentData['self_publish_end'] = $publishEnd
                    ?? $target->content->self_publish_end?->format('Y-m-d H:i:s');
            }
            // アイキャッチ画像は、空文字の場合は管理画面の「削除する」と同じ扱いでファイルごと外し、省略した場合は変更しない
            if ($eyeCatch === '') $contentData['eyecatch_delete'] = 1;

            $postData = ['id' => $id];
            // ページ本文は pages.contents に保存する
            if ($content !== null) $postData['contents'] = $content;
            if ($pageTemplate !== null) $postData['page_template'] = $pageTemplate;

            if ($eyeCatch !== null && $eyeCatch !== '') {
                $page = $this->saveUploadedImage($eyeCatch, $loginUserId, function($file) use ($pagesService, $target, $postData, $contentData) {
                    $postData['content'] = $contentData + ['eyecatch' => $file];
                    return $pagesService->update($target, $postData);
                }, 'アイキャッチ画像');
            } else {
                if (count($contentData) > 1) $postData['content'] = $contentData;
                $page = $pagesService->update($target, $postData);
            }

            return $this->createSuccessResponse(
                $page->toArray(),
                [],
                sprintf('固定ページ「%s」を編集しました。', $page->content->title),
                $loginUserId
            );
        });
    }

    /**
     * 固定ページを削除する
     *
     * PagesService::delete() は完全削除であり、pages のレコードと
     * 紐づく contents のレコードがいずれも削除される。ゴミ箱にも残らないため
     * 復元できない点に注意する。
     *
     * @param int $id 固定ページID
     * @param int|null $loginUserId ログインユーザーID
     * @return array
     */
    public function deletePage(int $id, ?int $loginUserId = null): array
    {
        // 認証済みの操作者はリクエストのコンテキストから解決する
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        return $this->executeWithErrorHandling(function() use ($id, $loginUserId) {
            /** @var PagesService $pagesService */
            $pagesService = $this->getService(PagesServiceInterface::class);
            $page = $pagesService->get($id);
            $title = $page->content->title;

            if (!$pagesService->delete($id)) {
                return $this->createErrorResponse('固定ページの削除に失敗しました');
            }

            return $this->createSuccessResponse(
                ['id' => $id, 'title' => $title],
                [],
                sprintf('固定ページ「%s」を削除しました。', $title),
                $loginUserId
            );
        });
    }

}
