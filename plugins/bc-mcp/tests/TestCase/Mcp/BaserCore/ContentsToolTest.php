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


namespace BcMcp\Test\TestCase\Mcp\BaserCore;

use BaserCore\Service\DblogsServiceInterface;
use BaserCore\Test\Factory\ContentFactory;
use BaserCore\Test\Factory\ContentFolderFactory;
use BaserCore\Test\Factory\PageFactory;
use BaserCore\Test\Factory\SiteFactory;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\Test\Scenario\RootContentScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcContainerTrait;
use BcMcp\Mcp\McpContext;
use BcMcp\Mcp\ToolAuthorizer;
use BcMcp\Test\TestSuite\McpTestTrait;
use BcSearchIndex\Test\Factory\SearchIndexFactory;
use Cake\Event\EventManager;
use Cake\ORM\TableRegistry;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * ContentsToolTest
 */
class ContentsToolTest extends BcTestCase
{

    use BcContainerTrait;
    use McpTestTrait;
    use ScenarioAwareTrait;

    /**
     * Set up
     *
     * メインサイト（1）: 11 a / 12 b / 13 folder（14 child1、15 child2） / 16 d
     * 連携するサブサイト（2）: 21 a / 22 b / 23 folder（24 child1、25 child2） / 27 独自のページ
     * 連携しないサブサイト（3）: 31 a / 32 b
     */
    public function setUp(): void
    {
        parent::setUp();
        foreach([
            'sites', 'users', 'user_groups', 'users_user_groups', 'permissions', 'permission_groups',
            'contents', 'content_folders', 'pages', 'search_indexes', 'dblogs',
        ] as $table) {
            $this->truncateTable($table);
        }
        $this->loadFixtureScenario(InitAppScenario::class);
        SiteFactory::make(['id' => 2, 'main_site_id' => 1, 'name' => 'en', 'alias' => 'en', 'relate_main_site' => true, 'status' => true])->persist();
        SiteFactory::make(['id' => 3, 'main_site_id' => 1, 'name' => 'zh', 'alias' => 'zh', 'relate_main_site' => false, 'status' => true])->persist();

        $this->loadFixtureScenario(RootContentScenario::class, 1, 1, null, '', '/');
        $this->loadFixtureScenario(RootContentScenario::class, 2, 2, 1, 'en', '/en/');
        $this->loadFixtureScenario(RootContentScenario::class, 3, 3, 1, 'zh', '/zh/');
        $this->addContents([
            [11, 1, 1, 'a', '/a'], [12, 1, 1, 'b', '/b'], [13, 1, 1, 'folder', '/folder/'],
            [14, 1, 13, 'child1', '/folder/child1'], [15, 1, 13, 'child2', '/folder/child2'], [16, 1, 1, 'd', '/d'],
            [21, 2, 2, 'a', '/en/a', 11], [22, 2, 2, 'b', '/en/b', 12], [27, 2, 2, 'own', '/en/own'], [23, 2, 2, 'folder', '/en/folder/', 13],
            [24, 2, 23, 'child1', '/en/folder/child1', 14], [25, 2, 23, 'child2', '/en/folder/child2', 15],
            [31, 3, 3, 'a', '/zh/a', 11], [32, 3, 3, 'b', '/zh/b', 12],
        ]);
        TableRegistry::getTableLocator()->get('BaserCore.Contents')->recover();
        foreach($this->getTree() as $id => $content) {
            SearchIndexFactory::make(['id' => $id, 'content_id' => $id, 'lft' => $content['lft'], 'rght' => $content['rght']])->persist();
        }
        McpContext::setLoginUserId(1);
    }

    /**
     * Tear down
     */
    public function tearDown(): void
    {
        McpContext::clear();
        parent::tearDown();
    }

    /**
     * コンテンツを作成する
     *
     * @param array $rows [ID, サイトID, 親ID, スラッグ, URL, メインサイトのコンテンツID]
     * @return void
     */
    private function addContents(array $rows): void
    {
        foreach($rows as $row) {
            [$id, $siteId, $parentId, $name, $url] = $row;
            $isFolder = $name === 'folder';
            ContentFactory::make([
                'plugin' => 'BaserCore', 'type' => $isFolder? 'ContentFolder' : 'Page', 'main_site_content_id' => $row[5] ?? null,
            ])->treeNode($id, $siteId, $parentId, $name, $url, $id, false, $name)->persist();
            if ($isFolder) {
                ContentFolderFactory::make(['id' => $id])->persist();
            } else {
                PageFactory::make(['id' => $id])->persist();
            }
        }
    }

    /**
     * 階層の情報を取得する
     *
     * @return array
     */
    private function getTree(): array
    {
        return TableRegistry::getTableLocator()->get('BaserCore.Contents')->find()
            ->select(['id', 'parent_id', 'url', 'lft', 'rght'])
            ->orderBy('lft')->disableHydration()->all()->indexBy('id')->toArray();
    }

    /**
     * フォルダの直下の並びを取得する
     *
     * @param int $parentId
     * @return array
     */
    private function getOrder(int $parentId): array
    {
        return array_keys(array_filter($this->getTree(), fn($content) => $content['parent_id'] === $parentId));
    }

    /**
     * 階層が壊れておらず、URL と親が変わっていないことを確かめる
     *
     * @param array $before 変更前の階層
     * @return void
     */
    private function assertTree(array $before): void
    {
        $tree = $this->getTree();
        $numbers = array_merge(array_column($tree, 'lft'), array_column($tree, 'rght'));
        sort($numbers);
        $this->assertSame(range(1, count($tree) * 2), $numbers);
        foreach($tree as $id => $content) {
            $this->assertSame($before[$id]['parent_id'], $content['parent_id']);
            $this->assertSame($before[$id]['url'], $content['url']);
            if (!$content['parent_id']) continue;
            $this->assertGreaterThan($tree[$content['parent_id']]['lft'], $content['lft']);
            $this->assertLessThan($tree[$content['parent_id']]['rght'], $content['rght']);
        }
        // 検索インデックスの階層も一致している
        foreach(TableRegistry::getTableLocator()->get('BcSearchIndex.SearchIndexes')->find()->all() as $index) {
            $this->assertSame([$tree[$index->content_id]['lft'], $tree[$index->content_id]['rght']], [$index->lft, $index->rght]);
        }
    }

    /**
     * ツールを実行する
     *
     * @param string $name ツール名
     * @param array $arguments 引数
     * @return array
     */
    private function call(string $name, array $arguments = []): array
    {
        $result = $this->callMcpTool($name, $arguments)[0];
        return is_array($result)? $result : ['content' => $result];
    }

    /**
     * test getContents
     */
    public function testGetContents()
    {
        $result = $this->call('getContents');
        $this->assertSame(1, $result['parent']['id']);
        // サブサイトのサイトルートは含めない
        $this->assertSame([11, 12, 13, 16], array_column($result['data'], 'id'));
        $this->assertSame(['Page', 'Page', 'ContentFolder', 'Page'], array_column($result['data'], 'type'));
        $this->assertStringEndsWith('/folder/', $result['data'][2]['url']);
        $this->assertSame(4, $result['pagination']['total']);

        $this->assertSame([14, 15], array_column($this->call('getContents', ['parentId' => 13])['data'], 'id'));
        $this->assertSame([13, 16], array_column($this->call('getContents', ['limit' => 2, 'page' => 2])['data'], 'id'));
        $this->assertStringContainsString('フォルダ', $this->call('getContents', ['parentId' => 11])['content']);
        $this->assertStringContainsString('ありません', $this->call('getContents', ['parentId' => 99])['content']);
    }

    /**
     * test 並べ替え。連携するサブサイトも同じ順番になり、連携しないサブサイトは変わらない
     */
    #[DataProvider('sortDataProvider')]
    public function testSortContents(array $arguments, array $expected, array $expectedRelated)
    {
        $before = $this->getTree();
        $result = $this->call('sortContents', $arguments);
        $this->assertSame([11, 12, 13, 16], array_column($result['before'], 'id'), json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertSame($expected, array_column($result['after'], 'id'));
        $this->assertSame($expected, array_values(array_diff($this->getOrder(1), [2, 3])));
        $this->assertSame($expectedRelated, $this->getOrder(2));
        $this->assertSame([31, 32], $this->getOrder(3));
        $this->assertTree($before);

        // 変更前の並びを渡すと、元に戻る
        $this->call('sortContents', ['ids' => array_column($result['before'], 'id')]);
        $this->assertSame([11, 12, 13, 16], array_values(array_diff($this->getOrder(1), [2, 3])));
        $this->assertSame([21, 22, 23], array_values(array_diff($this->getOrder(2), [27])));
        $this->assertTree($before);
    }

    public static function sortDataProvider(): array
    {
        return [
            '先頭へ' => [['ids' => [13]], [13, 11, 12, 16], [23, 21, 22, 27]],
            '途中へ' => [['ids' => [13], 'afterId' => 11], [11, 13, 12, 16], [21, 23, 22, 27]],
            '最後へ（サブサイトに対応するものがない）' => [['ids' => [11], 'afterId' => 16], [12, 13, 16, 11], [22, 23, 21, 27]],
            'サブサイトにないものを移す' => [['ids' => [16]], [16, 11, 12, 13], [21, 22, 23, 27]],
            '複数件' => [['ids' => [13, 11], 'afterId' => 12], [12, 13, 11, 16], [22, 23, 21, 27]],
            '全件' => [['ids' => [16, 13, 12, 11]], [16, 13, 12, 11], [23, 22, 21, 27]],
        ];
    }

    /**
     * test フォルダの中の並べ替えと、操作ログ
     */
    public function testSortInFolder()
    {
        $before = $this->getTree();
        $this->call('sortContents', ['ids' => [15]]);
        $this->assertSame([15, 14], $this->getOrder(13));
        $this->assertSame([25, 24], $this->getOrder(23));
        $this->assertTree($before);
        $log = $this->getService(DblogsServiceInterface::class)->getIndex([])->orderBy(['Dblogs.id' => 'DESC'])->first();
        $this->assertSame('フォルダ「folder」の並び順を変更しました。「child1、child2」→「child2、child1」', $log->message);

        // 順番が変わらない場合は、記録しない
        $this->call('sortContents', ['ids' => [15]]);
        $this->assertCount(1, $this->getService(DblogsServiceInterface::class)->getIndex([])->all());
    }

    /**
     * test サブサイトだけの並べ替えは、メインサイトに影響しない
     */
    public function testSortSubSite()
    {
        $this->call('sortContents', ['ids' => [27]]);
        $this->assertSame([27, 21, 22, 23], $this->getOrder(2));
        $this->assertSame([11, 12, 13, 16], array_values(array_diff($this->getOrder(1), [2, 3])));
    }

    /**
     * test 誤った指定では、何も変更しない
     */
    #[DataProvider('invalidDataProvider')]
    public function testSortInvalid(array $arguments, string $message)
    {
        TableRegistry::getTableLocator()->get('BaserCore.Contents')->updateAll(
            ['deleted_date' => '2026-01-01 00:00:00', 'lft' => null, 'rght' => null], ['id' => 16]
        );
        $before = $this->getTree();
        $this->assertStringContainsString($message, $this->call('sortContents', $arguments)['content']);
        $this->assertSame($before, $this->getTree());
    }

    public static function invalidDataProvider(): array
    {
        return [
            '空' => [['ids' => []], '1件以上'],
            '重複' => [['ids' => [12, 12]], '重なって'],
            '整数以外' => [['ids' => ['b']], '整数'],
            '存在しない' => [['ids' => [12, 99]], '99'],
            '別のフォルダ' => [['ids' => [12, 14]], '14'],
            '別のフォルダの後ろ' => [['ids' => [12], 'afterId' => 14], '14'],
            '別のサイト' => [['ids' => [12, 21]], '21'],
            '自分の後ろ' => [['ids' => [12], 'afterId' => 12], 'afterId'],
            'サイトルート' => [['ids' => [1]], 'サイト自体'],
            'サブサイトのサイトルート' => [['ids' => [12, 2]], '2'],
            'ゴミ箱の中' => [['ids' => [16]], 'ありません'],
        ];
    }

    /**
     * test 途中で失敗すると、すべて元に戻る
     */
    public function testSortRollback()
    {
        $before = $this->getTree();
        // 連携するサブサイトの処理に入ったところで失敗させる
        $count = 0;
        $listener = function($event) use (&$count) {
            if ($event->getSubject()->getAlias() === 'Sites' && $this->getOrder(1)[0] === 13 && !$count++) {
                throw new \Exception('途中で失敗');
            }
        };
        EventManager::instance()->on('Model.beforeFind', $listener);
        try {
            $result = $this->call('sortContents', ['ids' => [13]]);
        } finally {
            EventManager::instance()->off('Model.beforeFind', $listener);
        }
        $this->assertStringContainsString('途中で失敗', $result['content']);
        $this->assertSame($before, $this->getTree());
    }

    /**
     * test 許可の範囲
     */
    public function testPermission()
    {
        UserGroupFactory::make([
            'id' => 2, 'name' => 'operators', 'title' => 'operators', 'auth_prefix' => 'Admin,Api/Admin',
            'auth_prefix_settings' => json_encode(['Admin' => ['type' => '2'], 'Api/Admin' => ['type' => '2']]),
        ])->persist();
        UserFactory::make(['id' => 2, 'name' => 'operator', 'email' => 'operator@example.com', 'status' => true])->persist();
        UsersUserGroupFactory::make(['user_id' => 2, 'user_group_id' => 2])->persist();
        $env = $_ENV['USE_CORE_ADMIN_API'] ?? null;
        $_ENV['USE_CORE_ADMIN_API'] = 'true';
        try {
            $authorizer = new ToolAuthorizer();
            $this->assertTrue($authorizer->isAuthorized(1, 'getContents', [], 'mcp:read'));
            $this->assertFalse($authorizer->isAuthorized(1, 'sortContents', ['ids' => [12]], 'mcp:read'));
            $this->assertTrue($authorizer->isAuthorized(1, 'sortContents', ['ids' => [12]], 'mcp:write'));
            $this->assertFalse($authorizer->isAuthorized(2, 'getContents', [], 'mcp:write'));
            $this->assertFalse($authorizer->isAuthorized(2, 'sortContents', ['ids' => [12]], 'mcp:write'));
        } finally {
            if ($env === null) {
                unset($_ENV['USE_CORE_ADMIN_API']);
            } else {
                $_ENV['USE_CORE_ADMIN_API'] = $env;
            }
        }
    }

}
