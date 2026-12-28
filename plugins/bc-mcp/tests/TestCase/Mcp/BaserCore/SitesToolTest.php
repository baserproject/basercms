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
use BaserCore\Test\Factory\PageFactory;
use BaserCore\Test\Factory\PermissionFactory;
use BaserCore\Test\Factory\SiteFactory;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\Test\Scenario\RootContentScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcContainer;
use BaserCore\Utility\BcContainerTrait;
use BcMcp\Mcp\McpContext;
use BcMcp\Mcp\ToolAuthorizer;
use BcMcp\Test\TestSuite\McpTestTrait;
use BcSeo\Test\Factory\SeoMetaFactory;
use Cake\Core\Container;
use Cake\Core\Plugin;
use Cake\Event\EventManager;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * SitesToolTest
 */
class SitesToolTest extends BcTestCase
{

    use BcContainerTrait;
    use McpTestTrait;
    use ScenarioAwareTrait;

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        foreach([
            'sites', 'users', 'user_groups', 'users_user_groups', 'permissions', 'permission_groups',
            'contents', 'content_folders', 'pages', 'search_indexes', 'seo_metas', 'dblogs',
        ] as $table) {
            $this->truncateTable($table);
        }
        $this->loadFixtureScenario(InitAppScenario::class);
        SiteFactory::make([
            'id' => 2, 'main_site_id' => 1, 'name' => 'en', 'alias' => 'en', 'display_name' => '英語サイト',
            'title' => 'English', 'lang' => 'english', 'theme' => '', 'status' => false,
        ])->persist();
        $sites = TableRegistry::getTableLocator()->get('BaserCore.Sites');
        $sites->updateAll(['title' => '会社サイト', 'alias' => ''], ['id' => 1]);

        // メインサイト > 会社概要、英語サイト > about
        $this->loadFixtureScenario(RootContentScenario::class, 1, 1, null, '', '/');
        $this->loadFixtureScenario(RootContentScenario::class, 2, 2, 1, 'en', '/en/');
        foreach([[3, 1, 1, 'about', '/about'], [4, 2, 2, 'about', '/en/about']] as [$id, $siteId, $parentId, $name, $url]) {
            ContentFactory::make(['plugin' => 'BaserCore', 'type' => 'Page'])
                ->treeNode($id, $siteId, $parentId, $name, $url, $id)->persist();
            PageFactory::make(['id' => $id])->persist();
        }
        $contents = TableRegistry::getTableLocator()->get('BaserCore.Contents');
        $contents->recover();
        foreach([2 => 1, 4 => 3] as $id => $mainId) {
            $contents->updateAll(['main_site_content_id' => $mainId], ['id' => $id]);
        }

        SeoMetaFactory::make([
            'id' => 1, 'table_alias' => 'Sites', 'entity_id' => 1, 'description' => '元の説明文', 'keywords' => '会社,福岡',
            'og_description' => 'OGの説明', 'og_image' => '2026/00000001_og_image.png',
        ])->persist();
        // 同じIDの、サイト以外の SEO設定
        SeoMetaFactory::make(['id' => 2, 'table_alias' => 'Contents', 'entity_id' => 1, 'description' => 'コンテンツ1'])->persist();
        SeoMetaFactory::make(['id' => 3, 'table_alias' => 'Contents', 'entity_id' => 2, 'description' => 'コンテンツ2'])->persist();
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
     * ツールを、リクエストごとに新しいテーブルとサービスで実行する
     *
     * @param string $name ツール名
     * @param array $arguments 引数
     * @return array
     */
    private function call(string $name, array $arguments = []): array
    {
        $this->resetServices();
        Router::setRequest($this->getRequest('/bc-mcp'));
        return $this->callMcpTool($name, $arguments)[0];
    }

    /**
     * テーブルとサービスを作り直す
     */
    private function resetServices(): void
    {
        TableRegistry::getTableLocator()->clear();
        $container = new Container();
        foreach(Plugin::getCollection()->with('services') as $plugin) {
            $plugin->services($container);
        }
        BcContainer::set($container);
    }

    /**
     * 関連するテーブルのデータを取得する
     *
     * @return array
     */
    private function snapshot(): array
    {
        $data = [];
        foreach(['BaserCore.Sites', 'BaserCore.Contents', 'BcSeo.SeoMetas'] as $table) {
            foreach(TableRegistry::getTableLocator()->get($table)->find()->orderBy('id')->disableHydration()->all() as $row) {
                unset($row['modified'], $row['modified_date'], $row['created']);
                $data[$table][$row['id']] = $row;
            }
        }
        return $data;
    }

    /**
     * test getSites
     */
    public function testGetSites()
    {
        $result = $this->call('getSites');
        $this->assertSame([1, 2], array_column($result['data'], 'id'));
        $en = $result['data'][1];
        $this->assertStringEndsWith('/en/', $en['url']);
        $this->assertStringStartsWith('http', $en['url']);
        unset($en['url']);
        $this->assertSame([
            'id' => 2, 'mainSiteId' => 1, 'name' => 'en', 'displayName' => '英語サイト', 'title' => 'English', 'description' => '',
            'status' => false, 'lang' => 'english', 'device' => null, 'theme' => null,
        ], $en);
    }

    /**
     * test getSite
     */
    public function testGetSite()
    {
        $main = $this->call('getSite');
        $this->assertSame(1, $main['id']);
        $this->assertSame('メインサイト', $main['displayName']);
        $this->assertSame('会社サイト', $main['title']);
        $this->assertSame('元の説明文', $main['description']);
        $this->assertTrue($main['status']);
        $this->assertSame('英語サイト', $this->call('getSite', ['id' => 2])['displayName']);
        $this->assertStringContainsString('サイトがありません', $this->call('getSite', ['id' => 99])['content']);
    }

    /**
     * test 3項目を変更し、返された変更前の値で元に戻せる
     *
     * 変更した項目以外（キーワード、OG、コンテンツのURLと階層など）は変わらない
     */
    public function testEditAndRestore()
    {
        $before = $this->snapshot();
        $values = ['displayName' => '新しいサイト', 'title' => '新しい "タイトル" & <b>', 'description' => '新しい説明文'];
        $result = $this->call('editSite', ['id' => 1] + $values);
        $this->assertSame([
            'displayName' => ['before' => 'メインサイト', 'after' => $values['displayName']],
            'title' => ['before' => '会社サイト', 'after' => $values['title']],
            'description' => ['before' => '元の説明文', 'after' => $values['description']],
        ], $result['changed']);

        $expected = $before;
        $expected['BaserCore.Sites'][1]['display_name'] = $values['displayName'];
        $expected['BaserCore.Sites'][1]['title'] = $values['title'];
        // サイトルートのフォルダのタイトルは、本体がサイト名に合わせる
        $expected['BaserCore.Contents'][1]['title'] = $values['displayName'];
        $expected['BcSeo.SeoMetas'][1]['description'] = $values['description'];
        $this->assertEquals($expected, $this->snapshot());

        $log = $this->getService(DblogsServiceInterface::class)->getIndex([])->orderBy(['Dblogs.id' => 'DESC'])->first();
        $this->assertStringContainsString('サイト名「メインサイト」→「新しいサイト」', $log->message);

        $this->call('editSite', ['id' => 1] + array_map(fn($change) => $change['before'], $result['changed']));
        $expected = $before;
        $expected['BaserCore.Contents'][1]['title'] = 'メインサイト';
        $this->assertEquals($expected, $this->snapshot());
    }

    /**
     * test サブサイトの1項目だけを変更する
     */
    public function testEditSubSite()
    {
        $before = $this->snapshot();
        $this->assertSame(['title'], array_keys($this->call('editSite', ['id' => 2, 'title' => 'New'])['changed']));
        $after = $this->snapshot();
        $this->assertSame('New', $after['BaserCore.Sites'][2]['title']);
        $this->assertSame('英語サイト', $after['BaserCore.Sites'][2]['display_name']);
        $this->assertEquals($before['BaserCore.Sites'][1], $after['BaserCore.Sites'][1]);
        $this->assertEquals($before['BcSeo.SeoMetas'], $after['BcSeo.SeoMetas']);
        foreach($before['BaserCore.Contents'] as $id => $content) {
            foreach(['url', 'parent_id', 'lft', 'rght', 'level'] as $column) {
                $this->assertSame($content[$column], $after['BaserCore.Contents'][$id][$column], $id . $column);
            }
        }
    }

    /**
     * test 説明文が未登録のサイトへの追加と、空文字での消去
     */
    public function testEditDescription()
    {
        $this->assertSame([], $this->call('editSite', ['id' => 2, 'description' => ''])['changed']);
        $seoMetas = TableRegistry::getTableLocator()->get('BcSeo.SeoMetas');
        $this->assertCount(3, $seoMetas->find()->all());

        $this->assertSame(
            ['description' => ['before' => '', 'after' => 'About us']],
            $this->call('editSite', ['id' => 2, 'description' => 'About us'])['changed']
        );
        $this->call('editSite', ['id' => 2, 'description' => 'About']);
        $rows = TableRegistry::getTableLocator()->get('BcSeo.SeoMetas')->find()
            ->where(['table_alias' => 'Sites', 'table_id' => 0, 'entity_id' => 2])->all()->toList();
        $this->assertCount(1, $rows);
        $this->assertSame('About', $rows[0]->description);

        $this->call('editSite', ['id' => 1, 'description' => '']);
        $this->assertSame('', $this->call('getSite', ['id' => 1])['description']);
        $row = $this->snapshot()['BcSeo.SeoMetas'][1];
        $this->assertSame('会社,福岡', $row['keywords']);
        $this->assertSame('2026/00000001_og_image.png', $row['og_image']);
    }

    /**
     * test 入力エラーがあると、正しい項目も変更しない
     */
    #[DataProvider('invalidDataProvider')]
    public function testEditInvalid(array $arguments, string $message)
    {
        $before = $this->snapshot();
        $result = $this->call('editSite', $arguments + ['id' => 1, 'displayName' => '変更', 'title' => '変更', 'description' => '変更']);
        $this->assertStringContainsString($message, $result['content']);
        $this->assertEquals($before, $this->snapshot());
    }

    public static function invalidDataProvider(): array
    {
        return [
            'サイト名が空' => [['displayName' => ''], 'displayName:'],
            'サイト名が空白だけ' => [['displayName' => ' 　'], 'displayName:'],
            'サイト名に改行' => [['displayName' => "変更\n"], 'displayName:'],
            'サイト名が長い' => [['displayName' => str_repeat('あ', 51)], 'displayName:'],
            'タイトルが空' => [['title' => ''], 'title:'],
            'タイトルが長い' => [['title' => str_repeat('あ', 256)], 'title:'],
            '説明文が長い' => [['description' => str_repeat('あ', 256)], 'description:'],
            '存在しないサイト' => [['id' => 99], 'サイトがありません'],
        ];
    }

    /**
     * test 上限の文字数は保存できる
     */
    public function testEditMaxLength()
    {
        $values = ['displayName' => str_repeat('あ', 50), 'title' => str_repeat('あ', 255), 'description' => str_repeat('あ', 255)];
        $this->call('editSite', ['id' => 1] + $values);
        $this->assertSame($values, array_intersect_key($this->call('getSite'), $values));
        $this->assertCount(1, $this->getService(DblogsServiceInterface::class)->getIndex([])->all());
    }

    /**
     * test 対象外の項目は変更できない
     */
    public function testEditIgnoresOtherFields()
    {
        $before = $this->snapshot();
        $others = ['name' => 'evil', 'alias' => 'evil', 'status' => false, 'theme' => 'Evil', 'main_site_id' => 2, 'keywords' => 'evil'];
        $this->call('editSite', ['id' => 1] + $others);
        $this->assertEquals($before, $this->snapshot());
        $this->assertStringContainsString('1つ以上', $this->call('editSite', ['id' => 1])['content']);

        $this->call('editSite', ['id' => 1, 'title' => '変更'] + $others);
        $before['BaserCore.Sites'][1]['title'] = '変更';
        $before['BaserCore.Contents'][1]['title'] = 'メインサイト';
        $this->assertEquals($before, $this->snapshot());
    }

    /**
     * test 説明文の保存に失敗すると、サイト名も元に戻る
     */
    public function testEditRollback()
    {
        $before = $this->snapshot();
        $listener = function($event) {
            if ($event->getSubject()->getAlias() === 'SeoMetas') throw new \Exception('保存に失敗');
        };
        EventManager::instance()->on('Model.beforeSave', $listener);
        try {
            $result = $this->call('editSite', ['id' => 1, 'displayName' => '変更', 'description' => '変更']);
        } finally {
            EventManager::instance()->off('Model.beforeSave', $listener);
        }
        $this->assertStringContainsString('保存に失敗', $result['content']);
        $this->assertEquals($before, $this->snapshot());
    }

    /**
     * test BcSeo が無効な場合は、説明文だけを扱えない
     */
    public function testWithoutBcSeo()
    {
        $before = $this->snapshot();
        $plugin = Plugin::getCollection()->get('BcSeo');
        Plugin::getCollection()->remove('BcSeo');
        try {
            $this->assertNull($this->call('getSite')['description']);
            $result = $this->call('editSite', ['id' => 1, 'title' => '変更', 'description' => '変更']);
            $this->assertStringContainsString('BcSeo', $result['content']);
            $this->assertSame('会社サイト', $this->call('getSite')['title']);
            $this->assertSame(['title'], array_keys($this->call('editSite', ['id' => 1, 'title' => '変更'])['changed']));
        } finally {
            Plugin::getCollection()->add($plugin);
        }
        $this->assertEquals($before['BcSeo.SeoMetas'], $this->snapshot()['BcSeo.SeoMetas']);
    }

    /**
     * test 許可の範囲は、管理画面のサイト管理と同じアクセスルールに従う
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
            foreach([['getSites', []], ['getSite', []], ['getSite', ['id' => 2]]] as [$tool, $args]) {
                $this->assertTrue($authorizer->isAuthorized(1, $tool, $args, 'mcp:read'));
                $this->assertFalse($authorizer->isAuthorized(2, $tool, $args, 'mcp:write'));
            }
            $this->assertFalse($authorizer->isAuthorized(1, 'editSite', ['id' => 1], 'mcp:read'));
            $this->assertTrue($authorizer->isAuthorized(1, 'editSite', ['id' => 1], 'mcp:write'));
            $this->assertFalse($authorizer->isAuthorized(1, 'editSite', [], 'mcp:write'));
            $this->assertFalse($authorizer->isAuthorized(2, 'editSite', ['id' => 1], 'mcp:write'));

            // サブサイトの編集だけを許可した場合
            PermissionFactory::make([
                'user_group_id' => 2, 'url' => '/baser/api/admin/baser-core/sites/edit/2.json',
                'method' => 'POST', 'auth' => true, 'status' => true,
            ])->persist();
            $this->resetServices();
            $authorizer = new ToolAuthorizer();
            $this->assertTrue($authorizer->isAuthorized(2, 'editSite', ['id' => 2], 'mcp:write'));
            $this->assertFalse($authorizer->isAuthorized(2, 'editSite', ['id' => 1], 'mcp:write'));
        } finally {
            if ($env === null) {
                unset($_ENV['USE_CORE_ADMIN_API']);
            } else {
                $_ENV['USE_CORE_ADMIN_API'] = $env;
            }
        }
    }

}
