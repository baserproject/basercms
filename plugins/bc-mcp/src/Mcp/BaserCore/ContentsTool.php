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

use BaserCore\Service\ContentsServiceInterface;
use BcMcp\Mcp\BaseMcpTool;
use BcMcp\Mcp\SortTrait;
use Cake\Core\Plugin;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;

/**
 * コンテンツツールクラス
 *
 * 固定ページ、フォルダ、ブログなどの種類を問わず、コンテンツ一覧での並び順を扱う。
 */
class ContentsTool extends BaseMcpTool
{

    use SortTrait;

    /**
     * コンテンツのツールをサーバーに登録する
     *
     * @param \Mcp\Server\McpServer $server SDK のサーバー
     * @return \Mcp\Server\McpServer
     */
    public function registerTools(\Mcp\Server\McpServer $server): \Mcp\Server\McpServer
    {
        return $server
            ->tool(
                name: 'getContents',
                description: 'フォルダの直下にあるコンテンツ（固定ページ、フォルダ、ブログ、メールフォームなど）を、種類を問わず、今の並び順で取得します。'
                    . 'id はコンテンツIDで、固定ページIDなど種類ごとのIDは entityId です。並び順を変えるには sortContents を使います',
                callback: [$this, 'getContents'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_READ,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'parentId' => ['type' => 'number', 'description' => 'フォルダのコンテンツID（content.id）（省略時はメインサイトのサイトルート）'],
                        'limit' => ['type' => 'number', 'description' => '取得件数（省略時は100件、最大100件）'],
                        'page' => ['type' => 'number', 'description' => 'ページ番号（省略時は1ページ目）'],
                    ]
                ]
            )
            ->tool(
                name: 'sortContents',
                description: '同じフォルダの中で、コンテンツ（固定ページ、フォルダ、ブログ、メールフォームなど）の並び順を変えます。ナビゲーションメニューの順番も変わります。URLは変わりません。'
                    . 'IDは getContents で確認してください。変更前（before）と変更後（after）の並びを返し、変更前の ID をすべて ids に指定すると元に戻せます。'
                    . '別のフォルダへ移すには、editPage や editContentFolder などの parentId を使います',
                callback: [$this, 'sortContents'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_UPDATE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => self::getSortProperties('コンテンツ', 'コンテンツID'),
                    'required' => ['ids']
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
            'getContents' => ['GET' => '/baser-core/contents/index.json'],
            'sortContents' => ['POST' => '/baser-core/contents/move.json'],
            default => false
        };
    }

    /**
     * フォルダの直下にあるコンテンツを、並び順で取得する
     *
     * @param int|null $parentId フォルダのコンテンツID
     * @param int|null $limit 取得件数
     * @param int|null $page ページ番号
     * @return array
     */
    public function getContents(?int $parentId = null, ?int $limit = 100, ?int $page = 1): array
    {
        return $this->executeWithErrorHandling(function() use ($parentId, $limit, $page) {
            $limit = $this->clampLimit($limit, 100);
            $page = max(1, $page ?? 1);
            $parent = $this->getContent($parentId ?? (int)$this->getSiteRootContentId((int)$this->getMainSiteId()));
            if ($parent->type !== 'ContentFolder') throw new \Exception('parentId には、フォルダのコンテンツIDを指定してください。');

            $children = array_values($this->excludeSiteRoots($this->getChildren($parent->id)));
            /** @var \BaserCore\Service\ContentsService $contentsService */
            $contentsService = $this->getService(ContentsServiceInterface::class);
            $data = [];
            foreach(array_slice($children, ($page - 1) * $limit, $limit) as $content) {
                $data[] = [
                    'id' => $content->id,
                    'title' => $content->title,
                    'name' => rawurldecode((string)$content->name),
                    'plugin' => $content->plugin,
                    'type' => $content->type,
                    'entityId' => $content->entity_id,
                    'aliasId' => $content->alias_id,
                    'url' => $contentsService->getUrl($content->url, true, $content->site->use_subdomain),
                    'status' => (bool)$content->status,
                ];
            }
            return $this->createSuccessResponse([
                'parent' => ['id' => $parent->id, 'title' => $parent->title, 'siteId' => $parent->site_id],
                'data' => $data,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'count' => count($data),
                    'total' => count($children),
                ]
            ]);
        });
    }

    /**
     * 同じフォルダの中で、コンテンツの並び順を変える
     *
     * @param array $ids 動かすコンテンツのID
     * @param int|null $afterId このコンテンツのすぐ後ろへ移す
     * @return array
     */
    public function sortContents(array $ids, ?int $afterId = null): array
    {
        return $this->executeWithErrorHandling(function() use ($ids, $afterId) {
            $ids = $this->normalizeSortIds($ids);
            $first = $this->getContent($ids[0]);
            if ($first->site_root) throw new \Exception('サイト自体は並べ替えられません。何も変更していません。');
            $parent = $this->getContent($first->parent_id);

            $children = $this->getChildren($parent->id);
            $visible = $this->excludeSiteRoots($children);
            $names = array_map(fn($content) => $content->title, $visible);
            $before = array_keys($visible);
            // 対象が同じフォルダにあることも、ここで確かめる
            $after = $this->calculateOrder($before, $ids, $afterId);
            $result = [
                'parentId' => $parent->id,
                'before' => $this->toOrderResult($before, $names),
                'after' => $this->toOrderResult($after, $names),
            ];
            if ($before === $after) return $this->createSuccessResponse($result);

            $contentsTable = TableRegistry::getTableLocator()->get('BaserCore.Contents');
            $contentsTable->getConnection()->transactional(function() use ($parent, $children, $ids, $afterId, $after) {
                $this->sortChildren($parent, array_keys($children), $ids, $afterId);
                $this->sortRelatedSites($parent, $ids, $after);
            });
            return $this->createSuccessResponse(
                $result,
                [],
                $this->createSortLog(sprintf('フォルダ「%s」', $parent->title), $before, $after, $names)
            );
        });
    }

    /**
     * コンテンツを取得する
     *
     * @param int $id コンテンツID
     * @return EntityInterface
     * @throws \Exception
     */
    private function getContent(int $id): EntityInterface
    {
        $content = TableRegistry::getTableLocator()->get('BaserCore.Contents')->find()->where(['Contents.id' => $id])->first();
        if (!$content) throw new \Exception(sprintf('コンテンツID %d のコンテンツがありません。', $id));
        return $content;
    }

    /**
     * フォルダの直下にあるコンテンツを、並び順で取得する
     *
     * @param int $parentId フォルダのコンテンツID
     * @return array<\Cake\Datasource\EntityInterface> コンテンツIDをキーとした配列
     */
    private function getChildren(int $parentId): array
    {
        return TableRegistry::getTableLocator()->get('BaserCore.Contents')->find()
            ->contain(['Sites'])
            ->where(['Contents.parent_id' => $parentId])
            ->orderBy(['Contents.lft' => 'ASC'])
            ->all()->indexBy('id')->toArray();
    }

    /**
     * サブサイトのサイトルートを除く
     *
     * サブサイトのサイトルートも、データの上ではメインサイトの直下にある。
     *
     * @param array<\Cake\Datasource\EntityInterface> $contents
     * @return array<\Cake\Datasource\EntityInterface>
     */
    private function excludeSiteRoots(array $contents): array
    {
        return array_filter($contents, fn($content) => !$content->site_root);
    }

    /**
     * フォルダの直下を並べ替える
     *
     * ContentsService::move() は、対象の前へ1件ずつ移す作りで、連携するサブサイトに対応する
     * コンテンツがない場合や最後へ移す場合に失敗するため、ここで順番を決めて移動する。
     *
     * @param EntityInterface $parent フォルダ
     * @param array<int> $order 今の順番（サイトルートも含む）
     * @param array<int> $ids 動かすコンテンツのID
     * @param int|null $afterId このコンテンツのすぐ後ろへ移す
     * @return void
     * @throws \Exception
     */
    private function sortChildren(EntityInterface $parent, array $order, array $ids, ?int $afterId): void
    {
        $contentsTable = TableRegistry::getTableLocator()->get('BaserCore.Contents');
        foreach($ids as $id) {
            $next = $this->calculateOrder($order, [$id], $afterId);
            $offset = array_search($id, $next, true) - array_search($id, $order, true);
            if ($offset !== 0 && !$contentsTable->moveOffset($id, $offset)) {
                throw new \Exception('並べ替えに失敗しました。何も変更していません。');
            }
            $order = $next;
            $afterId = $id;
        }
        $this->updateSearchIndexTree($parent->id);
    }

    /**
     * メインサイトと連携しているサブサイトも、同じ順番に並べ替える
     *
     * @param EntityInterface $parent 並べ替えたフォルダ
     * @param array<int> $ids 動かしたコンテンツのID
     * @param array<int> $order 並べ替えた後の順番
     * @return void
     */
    private function sortRelatedSites(EntityInterface $parent, array $ids, array $order): void
    {
        $contentsTable = TableRegistry::getTableLocator()->get('BaserCore.Contents');
        $sites = TableRegistry::getTableLocator()->get('BaserCore.Sites')->find()
            ->where(['main_site_id' => $parent->site_id, 'relate_main_site' => true])->all();
        foreach($sites as $site) {
            $relatedParent = $contentsTable->find()
                ->where(['Contents.site_id' => $site->id, 'Contents.main_site_content_id' => $parent->id])->first();
            // サイトルートは、連携するコンテンツの指定を持たないことがある
            if (!$relatedParent && $parent->site_root) {
                $relatedParent = $contentsTable->find()
                    ->where(['Contents.site_id' => $site->id, 'Contents.site_root' => true])->first();
            }
            if (!$relatedParent) continue;

            // メインサイトのコンテンツID => サブサイトのコンテンツID
            $relatedIds = [];
            $children = $this->getChildren($relatedParent->id);
            foreach($children as $child) {
                if ($child->main_site_content_id) $relatedIds[$child->main_site_content_id] = $child->id;
            }
            // 動かしたものを、メインサイトで直前にあるもののすぐ後ろへ移す
            $previousId = null;
            foreach($order as $mainId) {
                if (!isset($relatedIds[$mainId])) continue;
                if (in_array($mainId, $ids, true)) {
                    $this->sortChildren($relatedParent, array_keys($this->getChildren($relatedParent->id)), [$relatedIds[$mainId]], $previousId);
                }
                $previousId = $relatedIds[$mainId];
            }
            $movedIds = array_values(array_filter(array_map(fn($id) => $relatedIds[$id] ?? null, $ids)));
            if ($movedIds) {
                $this->sortRelatedSites($relatedParent, $movedIds, array_keys($this->getChildren($relatedParent->id)));
            }
        }
    }

    /**
     * 検索インデックスが持つ階層の情報を、フォルダの中の現在の並びに合わせる
     *
     * サイト内検索でフォルダを絞り込むときに使われるため、動かしていないコンテンツの分も合わせる。
     *
     * @param int $parentId フォルダのコンテンツID
     * @return void
     */
    private function updateSearchIndexTree(int $parentId): void
    {
        if (!Plugin::isLoaded('BcSearchIndex')) return;
        $searchIndexes = TableRegistry::getTableLocator()->get('BcSearchIndex.SearchIndexes');
        $contents = TableRegistry::getTableLocator()->get('BaserCore.Contents')
            ->find('children', for: $parentId)->select(['id', 'lft', 'rght'])->disableHydration()->all();
        foreach($contents as $content) {
            $searchIndexes->updateAll(
                ['lft' => $content['lft'], 'rght' => $content['rght']],
                ['content_id' => $content['id'], 'OR' => ['lft IS NOT' => $content['lft'], 'rght IS NOT' => $content['rght']]]
            );
        }
    }

}
