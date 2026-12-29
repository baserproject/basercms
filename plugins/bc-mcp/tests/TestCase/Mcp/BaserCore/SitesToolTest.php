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
use BaserCore\Service\PagesServiceInterface;
use BaserCore\Service\SiteConfigsServiceInterface;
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
        $sites->updateAll(['title' => '会社サイト', 'alias' => '', 'theme' => 'BcColumn'], ['id' => 1]);
        $this->setRelationSetting('1');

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
     * システム基本設定の、言語とデバイスの機能を切り替える
     *
     * @param string $value
     */
    private function setRelationSetting(string $value): void
    {
        foreach(['use_site_lang_setting', 'use_site_device_setting'] as $name) {
            $this->getService(SiteConfigsServiceInterface::class)->setValue($name, $value);
        }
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
            'relateMainSite' => false, 'sameMainUrl' => false, 'autoRedirect' => false, 'autoLink' => false,
        ], $en);
        $this->assertContains('BcThemeSample', $result['selectableThemes']);
        // 管理画面と同じく、本体の標準テーマは選べない
        $this->assertNotContains('BcFront', $result['selectableThemes']);
        $this->assertNotContains('BcAdminThird', $result['selectableThemes']);
        $this->assertSame($result['selectableThemes'], $this->call('getSite')['selectableThemes']);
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
            'メインサイトの非公開' => [['status' => false], 'status:'],
            'メインサイトの言語' => [['lang' => 'english'], 'lang:'],
            'メインサイトの自動連携' => [['relateMainSite' => true], 'relateMainSite:'],
            'メインサイトのテーマが空' => [['theme' => ''], 'theme:'],
            '存在しないテーマ' => [['theme' => 'Evil'], 'BcThemeSample'],
            'パスを含むテーマ' => [['theme' => '../BcThemeSample'], 'theme:'],
            '本体の標準テーマ' => [['theme' => 'BcFront'], 'theme:'],
            '管理画面のテーマ' => [['theme' => 'BcAdminThird'], 'theme:'],
            'サブサイトにメインサイトと同じテーマ' => [['id' => 2, 'theme' => 'BcColumn'], 'メインサイトと同じテーマ'],
            '存在しない言語' => [['id' => 2, 'lang' => 'klingon'], 'english'],
            '条件を満たさないリンクの変換' => [['id' => 2, 'autoLink' => true], 'autoLink:'],
            '同時に使えないアクセス設定' => [['id' => 2, 'sameMainUrl' => true, 'autoRedirect' => true], 'autoRedirect:'],
            '言語もデバイスもないアクセス設定' => [['id' => 2, 'lang' => '', 'sameMainUrl' => true], 'sameMainUrl:'],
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
     * test サブサイトの公開状態、テーマ、連携を変更し、返された変更前の値で元に戻せる
     */
    public function testEditRelationAndRestore()
    {
        $before = $this->snapshot();
        $values = ['status' => true, 'theme' => 'BcThemeSample', 'device' => 'smartphone', 'relateMainSite' => true, 'autoRedirect' => true, 'autoLink' => true];
        $result = $this->call('editSite', ['id' => 2] + $values);
        $this->assertEquals($values, array_map(fn($change) => $change['after'], $result['changed']));
        $this->assertSame($values, array_intersect_key(array_replace($values, $this->call('getSite', ['id' => 2])), $values));

        $after = $this->snapshot();
        // 公開状態は、サイトルートのフォルダと中のページにも反映される
        $this->assertTrue($after['BaserCore.Contents'][2]['self_status']);
        $this->assertTrue($after['BaserCore.Contents'][2]['status']);
        $this->assertEquals($before['BaserCore.Sites'][1], $after['BaserCore.Sites'][1]);
        $log = $this->getService(DblogsServiceInterface::class)->getIndex([])->orderBy(['Dblogs.id' => 'DESC'])->first();
        $this->assertStringContainsString('公開状態「非公開」→「公開」', $log->message);

        $this->call('editSite', ['id' => 2] + array_map(fn($change) => $change['before'], $result['changed']));
        $restored = $this->snapshot();
        foreach(['status', 'theme', 'lang', 'relate_main_site', 'same_main_url', 'auto_redirect', 'auto_link'] as $column) {
            $this->assertEquals($before['BaserCore.Sites'][2][$column], $restored['BaserCore.Sites'][2][$column], $column);
        }
        $this->assertSame('', $restored['BaserCore.Sites'][2]['device']);
        $this->assertFalse($restored['BaserCore.Contents'][2]['status']);
    }

    /**
     * test 使えなくなるアクセス設定は、管理画面と同じく一緒にオフになる
     */
    public function testEditTurnsOffUnavailableAccessSettings()
    {
        $this->call('editSite', ['id' => 2, 'device' => 'smartphone', 'autoRedirect' => true, 'autoLink' => true]);
        $this->assertSame(['device', 'autoLink'], array_keys($this->call('editSite', ['id' => 2, 'device' => ''])['changed']));
        $changed = $this->call('editSite', ['id' => 2, 'sameMainUrl' => true])['changed'];
        $this->assertSame(['before' => true, 'after' => false], $changed['autoRedirect']);
        $this->assertEqualsCanonicalizing(['lang', 'sameMainUrl'], array_keys($this->call('editSite', ['id' => 2, 'lang' => ''])['changed']));
    }

    /**
     * test メインサイトのテーマを切り替え、元に戻せる
     */
    public function testEditMainSiteTheme()
    {
        $before = $this->snapshot();
        $result = $this->call('editSite', ['id' => 1, 'theme' => 'BcThemeSample']);
        $this->assertSame(['theme' => ['before' => 'BcColumn', 'after' => 'BcThemeSample']], $result['changed']);
        $expected = $before['BaserCore.Sites'];
        $expected[1]['theme'] = 'BcThemeSample';
        $this->assertEquals($expected, $this->snapshot()['BaserCore.Sites']);
        $this->call('editSite', ['id' => 1, 'theme' => $result['changed']['theme']['before']]);
        $this->assertEquals($before['BaserCore.Sites'], $this->snapshot()['BaserCore.Sites']);
    }

    /**
     * test メインサイトのテーマを切り替えると、テーマ設定の色のCSSが消える
     */
    public function testEditThemeRemovesColor()
    {
        $path = WWW_ROOT . 'files' . DS . 'theme_configs' . DS . 'config.css';
        $backup = file_exists($path)? file_get_contents($path) : null;
        if (!is_dir(dirname($path))) mkdir(dirname($path), 0777, true);
        try {
            file_put_contents($path, 'a{}');
            // テーマが変わらない変更と、サブサイトのテーマの変更では残る
            $this->call('editSite', ['id' => 1, 'title' => '新しい会社サイト', 'theme' => 'BcColumn']);
            $this->call('editSite', ['id' => 2, 'theme' => 'BcThemeSample']);
            $this->assertFileExists($path);
            $this->call('editSite', ['id' => 1, 'theme' => 'BcThemeSample']);
            $this->assertFileDoesNotExist($path);
        } finally {
            if (file_exists($path)) unlink($path);
            if ($backup !== null) file_put_contents($path, $backup);
        }
    }

    /**
     * test サブサイトを最小の指定で追加する
     */
    public function testAdd()
    {
        $before = $this->snapshot();
        $result = $this->call('addSite', ['name' => 'zh', 'displayName' => '中国語サイト', 'title' => 'Chinese']);
        $id = $result['id'];
        $this->assertStringEndsWith('/zh/', $result['url']);
        unset($result['url'], $result['id']);
        $this->assertSame([
            'mainSiteId' => 1, 'name' => 'zh', 'displayName' => '中国語サイト', 'title' => 'Chinese', 'description' => '',
            'status' => false, 'lang' => null, 'device' => null, 'theme' => null,
            'relateMainSite' => false, 'sameMainUrl' => false, 'autoRedirect' => false, 'autoLink' => false,
        ], $result);

        $after = $this->snapshot();
        $this->assertSame('zh', $after['BaserCore.Sites'][$id]['alias']);
        $this->assertEquals($before['BaserCore.Sites'], array_diff_key($after['BaserCore.Sites'], [$id => true]));
        $this->assertEquals($before['BcSeo.SeoMetas'], $after['BcSeo.SeoMetas']);
        $roots = array_values(array_filter($after['BaserCore.Contents'], fn($content) => $content['site_id'] === $id));
        $this->assertCount(1, $roots);
        $this->assertSame([true, 1, '中国語サイト', '/zh/', 1, false], [
            $roots[0]['site_root'], $roots[0]['parent_id'], $roots[0]['title'], $roots[0]['url'], $roots[0]['author_id'], $roots[0]['status'],
        ]);
        foreach([1, 2, 3, 4] as $contentId) {
            $this->assertSame($before['BaserCore.Contents'][$contentId]['url'], $after['BaserCore.Contents'][$contentId]['url']);
        }
        $log = $this->getService(DblogsServiceInterface::class)->getIndex([])->orderBy(['Dblogs.id' => 'DESC'])->first();
        $this->assertStringContainsString('中国語サイト', $log->message);
    }

    /**
     * test すべての項目を指定してサブサイトを追加する
     */
    public function testAddWithAllFields()
    {
        $values = [
            'mainSiteId' => 2, 'name' => 'en_sp', 'displayName' => '英語スマホ', 'title' => 'English SP', 'description' => 'About us',
            'status' => true, 'lang' => 'chinese', 'device' => 'smartphone', 'theme' => 'BcThemeSample',
            'relateMainSite' => true, 'sameMainUrl' => false, 'autoRedirect' => true, 'autoLink' => true,
        ];
        $result = $this->call('addSite', $values + ['alias' => 'sp']);
        $this->assertStringEndsWith('/en/sp/', $result['url']);
        $this->assertSame($values, array_intersect_key($result, $values));
    }

    /**
     * test 自動連携のサブサイトには、メインサイトに追加したページが出る
     */
    public function testAddRelatedSite()
    {
        $id = $this->call('addSite', ['name' => 'sp', 'displayName' => 'スマホ', 'title' => 'SP', 'status' => true, 'relateMainSite' => true])['id'];
        $this->resetServices();
        $page = $this->getService(PagesServiceInterface::class)->create([
            'contents' => '本文',
            'content' => ['name' => 'news', 'title' => 'お知らせ', 'parent_id' => 1, 'site_id' => 1, 'plugin' => 'BaserCore', 'type' => 'Page', 'self_status' => true],
        ]);
        $alias = TableRegistry::getTableLocator()->get('BaserCore.Contents')->find()->where(['site_id' => $id, 'site_root' => false])->first();
        $this->assertSame('/sp/news', $alias->url);
        $this->assertSame($page->content->id, $alias->alias_id);
    }

    /**
     * test 追加の入力エラーでは、何も追加しない
     */
    #[DataProvider('invalidAddDataProvider')]
    public function testAddInvalid(array $arguments, string $message)
    {
        $before = $this->snapshot();
        $result = $this->call('addSite', $arguments + ['name' => 'zh', 'displayName' => '中国語', 'title' => 'Chinese']);
        $this->assertArrayNotHasKey('id', $result);
        $this->assertStringContainsString($message, $result['content']);
        $this->assertEquals($before, $this->snapshot());
    }

    public static function invalidAddDataProvider(): array
    {
        return [
            '識別名称が空' => [['name' => ''], 'name:'],
            '識別名称が重複' => [['name' => 'en'], 'name:'],
            '識別名称に使えない文字' => [['name' => '英語'], 'name:'],
            '識別名称がプラグイン名' => [['name' => 'bc-blog'], 'name:'],
            'エイリアスが重複' => [['alias' => 'en'], 'alias:'],
            'エイリアスに使えない文字' => [['alias' => 'z h'], 'alias:'],
            'エイリアスの先頭にスラッシュ' => [['alias' => '/zh'], 'alias:'],
            '同じURLのページがある' => [['name' => 'about'], 'alias:'],
            'サイト名が空白だけ' => [['displayName' => ' '], 'displayName:'],
            'タイトルが空' => [['title' => ''], 'title:'],
            '説明文が長い' => [['description' => str_repeat('あ', 256)], 'description:'],
            '存在しないメインサイト' => [['mainSiteId' => 99], 'mainSiteId:'],
            '存在しないテーマ' => [['theme' => 'Evil'], 'theme:'],
            '使われている言語' => [['lang' => 'english'], '別のサイトで使われています'],
            '存在しないデバイス' => [['device' => 'tv'], 'smartphone'],
            '言語もデバイスもないアクセス設定' => [['autoRedirect' => true], 'autoRedirect:'],
        ];
    }

    /**
     * test 言語とデバイスの機能が無効な場合は、指定を断る
     */
    public function testRelationSettingDisabled()
    {
        $this->setRelationSetting('0');
        $before = $this->snapshot();
        foreach(['lang' => 'chinese', 'device' => 'smartphone'] as $name => $value) {
            $result = $this->call('addSite', ['name' => 'zh', 'displayName' => '中国語', 'title' => 'Chinese', $name => $value]);
            $this->assertStringContainsString('システム基本設定で無効', $result['content']);
            $this->assertStringContainsString('システム基本設定で無効', $this->call('editSite', ['id' => 2, $name => $value])['content']);
        }
        $this->assertEquals($before, $this->snapshot());
    }

    /**
     * test 説明文の保存に失敗すると、サイトの追加も取り消す
     */
    public function testAddRollback()
    {
        $before = $this->snapshot();
        $listener = function($event) {
            if ($event->getSubject()->getAlias() === 'SeoMetas') throw new \Exception('保存に失敗');
        };
        EventManager::instance()->on('Model.beforeSave', $listener);
        try {
            $result = $this->call('addSite', ['name' => 'zh', 'displayName' => '中国語', 'title' => 'Chinese', 'description' => '説明']);
        } finally {
            EventManager::instance()->off('Model.beforeSave', $listener);
        }
        $this->assertStringContainsString('保存に失敗', $result['content']);
        $this->assertEquals($before, $this->snapshot());
    }

    /**
     * test 対象外の項目は変更できない
     */
    public function testEditIgnoresOtherFields()
    {
        $before = $this->snapshot();
        $others = ['name' => 'evil', 'alias' => 'evil', 'mainSiteId' => 2, 'main_site_id' => 2, 'use_subdomain' => 1, 'keywords' => 'evil'];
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

            $this->assertFalse($authorizer->isAuthorized(1, 'addSite', [], 'mcp:read'));
            $this->assertTrue($authorizer->isAuthorized(1, 'addSite', [], 'mcp:write'));
            $this->assertFalse($authorizer->isAuthorized(2, 'addSite', [], 'mcp:write'));

            // サブサイトの編集だけを許可した場合
            PermissionFactory::make([
                'user_group_id' => 2, 'url' => '/baser/api/admin/baser-core/sites/edit/2.json',
                'method' => 'POST', 'auth' => true, 'status' => true,
            ])->persist();
            $this->resetServices();
            $authorizer = new ToolAuthorizer();
            $this->assertTrue($authorizer->isAuthorized(2, 'editSite', ['id' => 2], 'mcp:write'));
            $this->assertFalse($authorizer->isAuthorized(2, 'editSite', ['id' => 1], 'mcp:write'));
            $this->assertFalse($authorizer->isAuthorized(2, 'addSite', [], 'mcp:write'));
        } finally {
            if ($env === null) {
                unset($_ENV['USE_CORE_ADMIN_API']);
            } else {
                $_ENV['USE_CORE_ADMIN_API'] = $env;
            }
        }
    }

}
