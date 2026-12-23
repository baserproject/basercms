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

use BaserCore\Service\BcDatabaseServiceInterface;
use BaserCore\Service\ContentsServiceInterface;
use BaserCore\Test\Factory\PermissionFactory;
use BaserCore\Test\Factory\SiteFactory;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\Test\Scenario\RootContentScenario;
use BaserCore\TestSuite\BcTestCase;
use BcMcp\Mcp\McpContext;
use BcMcp\Mcp\PermissionManager;
use BcMcp\Test\TestSuite\McpTestTrait;
use Cake\Database\Connection;
use Cake\Database\Driver\Mysql;
use Cake\Database\ValueBinder;
use Cake\Datasource\ConnectionManager;
use Cake\Event\EventManager;
use Cake\ORM\TableRegistry;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * ContentFoldersToolTest
 */
class ContentFoldersToolTest extends BcTestCase
{

    use ScenarioAwareTrait;
    use McpTestTrait;

    /**
     * Set up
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
        $this->loadFixtureScenario(RootContentScenario::class, 1, 1, null, null, '/');
        TableRegistry::getTableLocator()->get('BaserCore.Contents')->recover();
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
     * ツールを実行し、成功した結果を返す
     *
     * @param string $name ツール名
     * @param array $arguments 引数
     * @return array
     */
    private function callOk(string $name, array $arguments): array
    {
        [$result, $isError] = $this->callMcpTool($name, $arguments);
        $dump = is_string($result)? $result : json_encode($result, JSON_UNESCAPED_UNICODE);
        $this->assertFalse($isError, $dump);
        $this->assertIsArray($result, $dump);
        $this->assertTrue(!is_string($result['content'] ?? null), $dump);
        return $result;
    }

    /**
     * ツールを実行し、エラーメッセージを返す
     *
     * @param string $name ツール名
     * @param array $arguments 引数
     * @return string
     */
    private function callNg(string $name, array $arguments): string
    {
        [$result, $isError] = $this->callMcpTool($name, $arguments);
        if ($isError) return is_string($result)? $result : json_encode($result, JSON_UNESCAPED_UNICODE);
        $this->assertIsString($result['content'] ?? null, json_encode($result, JSON_UNESCAPED_UNICODE));
        return $result['content'];
    }

    /**
     * アクセスルールで制限されたユーザーに切り替える
     *
     * @param array $urls 許可する管理 API の URL
     */
    private function loginAsOperator(array $urls): void
    {
        UserGroupFactory::make([
            'id' => 2,
            'name' => 'operators',
            'title' => 'operators',
            'auth_prefix' => 'Admin,Api/Admin',
            'auth_prefix_settings' => json_encode(['Admin' => ['type' => '2'], 'Api/Admin' => ['type' => '2']]),
        ])->persist();
        UserFactory::make(['id' => 2, 'name' => 'operator', 'email' => 'operator@example.com', 'status' => true])->persist();
        UsersUserGroupFactory::make(['user_id' => 2, 'user_group_id' => 2])->persist();
        foreach($urls as $url) {
            PermissionFactory::make([
                'user_group_id' => 2, 'url' => $url, 'method' => 'POST', 'auth' => true, 'status' => true,
            ])->persist();
        }
        McpContext::setLoginUserId(2);
    }

    /**
     * コンテンツをデータベースから取得する
     *
     * @param int $contentId コンテンツID
     * @param bool $withDeleted ゴミ箱も対象にするかどうか
     * @return \Cake\Datasource\EntityInterface|null
     */
    private function findContent(int $contentId, bool $withDeleted = false)
    {
        $query = TableRegistry::getTableLocator()->get('BaserCore.Contents')->find();
        if ($withDeleted) $query->applyOptions(['withDeleted']);
        return $query->where(['Contents.id' => $contentId])->first();
    }

    /**
     * 会社案内 > 採用 > 募集要項 と、会社案内 > 会社概要 を作成する
     *
     * @return array
     */
    private function addTree(): array
    {
        $company = $this->callOk('addContentFolder', ['title' => '会社案内', 'name' => 'company', 'status' => 1]);
        $recruit = $this->callOk('addContentFolder', [
            'title' => '採用', 'name' => 'recruit', 'status' => 1, 'parentId' => $company['content']['id'],
        ]);
        $about = $this->callOk('addPage', [
            'title' => '会社概要', 'name' => 'about', 'status' => 1, 'parentId' => $company['content']['id'],
        ]);
        $job = $this->callOk('addPage', [
            'title' => '募集要項', 'name' => 'job', 'status' => 1, 'parentId' => $recruit['content']['id'],
        ]);
        return compact('company', 'recruit', 'about', 'job');
    }

    /**
     * test addContentFolder で作ったフォルダの中にコンテンツを作成できる
     */
    public function testAddContentFolder()
    {
        $tree = $this->addTree();
        $content = $tree['company']['content'];
        $this->assertEquals('BaserCore', $content['plugin']);
        $this->assertEquals('ContentFolder', $content['type']);
        $this->assertEquals(1, $content['parent_id']);
        $this->assertEquals(1, $content['author_id']);
        $this->assertFalse($content['site_root']);
        $this->assertEquals('/company/', $content['url']);
        $this->assertEquals('/company/recruit/job', $this->findContent($tree['job']['content']['id'])->url);
        $this->assertTrue($this->findContent($tree['job']['content']['id'])->status);
    }

    /**
     * test addContentFolder の省略時の値と、指定した値の保存
     */
    public function testAddContentFolderValues()
    {
        $result = $this->callOk('addContentFolder', ['title' => '会社案内']);
        $this->assertFalse($result['content']['self_status']);
        $this->assertEquals(1, $result['content']['site_id']);
        $this->assertSame('', $result['folder_template']);
        $this->assertSame('', $result['page_template']);

        $result = $this->callOk('addContentFolder', [
            'title' => 'お知らせ', 'name' => 'news', 'folderTemplate' => 'eyecatch', 'pageTemplate' => 'default',
            'publishBegin' => '2026-01-01 00:00:00', 'publishEnd' => '2030-01-01 00:00:00',
        ]);
        $this->assertEquals('eyecatch', $result['folder_template']);
        $this->assertEquals('default', $result['page_template']);
        $this->assertStringStartsWith('2026-01-01', $result['content']['self_publish_begin']);
        $this->assertStringStartsWith('2030-01-01', $result['content']['self_publish_end']);
    }

    /**
     * test addContentFolder は不正な指定を拒否する
     */
    public function testAddContentFolderInvalid()
    {
        $page = $this->callOk('addPage', ['title' => 'ページ', 'name' => 'page']);
        SiteFactory::make(['id' => 2, 'name' => 'sub', 'alias' => 'sub', 'title' => 'sub', 'status' => true, 'theme' => 'BcFront', 'main_site_id' => 1])->persist();
        $folders = TableRegistry::getTableLocator()->get('BaserCore.ContentFolders');
        $before = $folders->find()->count();

        $this->assertStringContainsString('親フォルダが見つかりません', $this->callNg('addContentFolder', ['title' => 'a', 'parentId' => 999]));
        $this->assertStringContainsString('親フォルダが見つかりません', $this->callNg('addContentFolder', ['title' => 'a', 'parentId' => $page['content']['id']]));
        $this->assertStringContainsString('同じサイト', $this->callNg('addContentFolder', ['title' => 'a', 'parentId' => 1, 'siteId' => 2]));
        $this->assertStringContainsString('eyecatch', $this->callNg('addContentFolder', ['title' => 'a', 'folderTemplate' => 'none']));
        $this->assertStringContainsString('pageTemplate', $this->callNg('addContentFolder', ['title' => 'a', 'pageTemplate' => '../default']));
        $this->callNg('addContentFolder', ['title' => 'a', 'publishBegin' => '2030-01-01 00:00:00', 'publishEnd' => '2026-01-01 00:00:00']);
        $this->assertEquals($before, $folders->find()->count());
    }

    /**
     * test editContentFolder は指定した項目だけを変更する
     */
    public function testEditContentFolderKeepsOtherValues()
    {
        $added = $this->callOk('addContentFolder', [
            'title' => '会社案内', 'name' => 'company', 'status' => 1,
            'folderTemplate' => 'eyecatch', 'pageTemplate' => 'default', 'publishBegin' => '2026-01-01 00:00:00',
        ]);
        $result = $this->callOk('editContentFolder', ['id' => $added['id'], 'title' => '企業情報']);
        $this->assertEquals('企業情報', $result['content']['title']);
        foreach(['name', 'parent_id', 'url', 'self_status', 'self_publish_begin', 'self_publish_end', 'site_id'] as $column) {
            $this->assertEquals($added['content'][$column], $result['content'][$column], $column);
        }
        $this->assertEquals('eyecatch', $result['folder_template']);

        // テンプレートだけを変更しても、コンテンツ側の値は変わらない
        $result = $this->callOk('editContentFolder', ['id' => $added['id'], 'folderTemplate' => '']);
        $this->assertSame('', $result['folder_template']);
        $this->assertEquals('default', $result['page_template']);
        $this->assertEquals('企業情報', $result['content']['title']);
        $this->assertTrue($result['content']['self_status']);

        // 終了日時だけの変更でも前後関係を確認する
        $this->callNg('editContentFolder', ['id' => $added['id'], 'publishEnd' => '2025-01-01 00:00:00']);
        $this->assertNull($this->findContent($added['content']['id'])->self_publish_end);
        // 空文字で公開期間を消せる
        $result = $this->callOk('editContentFolder', ['id' => $added['id'], 'publishBegin' => '']);
        $this->assertNull($result['content']['self_publish_begin']);
    }

    /**
     * test editContentFolder の変更が中のコンテンツにも及ぶ
     */
    public function testEditContentFolderAffectsChildren()
    {
        $tree = $this->addTree();
        $jobId = $tree['job']['content']['id'];

        $this->callOk('editContentFolder', ['id' => $tree['company']['id'], 'name' => 'corporate']);
        $this->assertEquals('/corporate/recruit/job', $this->findContent($jobId)->url);

        $this->callOk('editContentFolder', ['id' => $tree['company']['id'], 'status' => 0]);
        $this->assertFalse($this->findContent($jobId)->status);
        $this->assertTrue($this->findContent($jobId)->self_status);
        $this->callOk('editContentFolder', ['id' => $tree['company']['id'], 'status' => 1]);
        $this->assertTrue($this->findContent($jobId)->status);

        // サイトルートの直下へ移動する
        $result = $this->callOk('editContentFolder', ['id' => $tree['recruit']['id'], 'parentId' => 1]);
        $this->assertEquals('/recruit/', $result['content']['url']);
        $this->assertEquals('/recruit/job', $this->findContent($jobId)->url);
        $this->assertEquals(1, $this->callOk('getContentFolder', ['id' => $tree['company']['id']])['children_count']);
        $this->assertEquals(1, $this->callOk('getContentFolder', ['id' => $tree['recruit']['id']])['children_count']);
    }

    /**
     * test editContentFolder は同じ階層のスラッグの重複を避ける
     */
    public function testEditContentFolderUniqueName()
    {
        $tree = $this->addTree();
        $this->callOk('addContentFolder', ['title' => '採用', 'name' => 'recruit']);
        $result = $this->callOk('editContentFolder', ['id' => $tree['recruit']['id'], 'parentId' => 1]);
        $this->assertEquals('recruit_2', $result['content']['name']);
    }

    /**
     * test editContentFolder は移動できない場所への移動を拒否する
     */
    public function testEditContentFolderInvalidParent()
    {
        $tree = $this->addTree();
        SiteFactory::make(['id' => 2, 'name' => 'sub', 'alias' => 'sub', 'title' => 'sub', 'status' => true, 'theme' => 'BcFront', 'main_site_id' => 1])->persist();
        $this->loadFixtureScenario(RootContentScenario::class, 100, 2, 1, 'sub', '/sub/');
        TableRegistry::getTableLocator()->get('BaserCore.Contents')->recover();

        $id = $tree['company']['id'];
        $this->assertStringContainsString('自分自身', $this->callNg('editContentFolder', ['id' => $id, 'parentId' => $tree['company']['content']['id']]));
        $this->assertStringContainsString('自分の中', $this->callNg('editContentFolder', ['id' => $id, 'parentId' => $tree['recruit']['content']['id']]));
        $this->assertStringContainsString('別のサイト', $this->callNg('editContentFolder', ['id' => $id, 'parentId' => 100]));
        $this->assertStringContainsString('親フォルダが見つかりません', $this->callNg('editContentFolder', ['id' => $id, 'parentId' => $tree['about']['content']['id']]));
        $this->assertEquals('/company/', $this->findContent($tree['company']['content']['id'])->url);
    }

    /**
     * test サイトルートのフォルダは削除できず、テンプレートだけを編集できる
     */
    public function testSiteRoot()
    {
        $this->assertStringContainsString('サイトルート', $this->callNg('deleteContentFolder', ['id' => 1, 'includeChildren' => true]));
        foreach([['title' => 'a'], ['name' => 'a'], ['status' => 0], ['parentId' => 1], ['publishEnd' => '2020-01-01 00:00:00']] as $args) {
            $this->assertStringContainsString('サイトルート', $this->callNg('editContentFolder', ['id' => 1] + $args));
        }
        $before = $this->findContent(1);
        $result = $this->callOk('editContentFolder', ['id' => 1, 'folderTemplate' => 'eyecatch']);
        $this->assertEquals('eyecatch', $result['folder_template']);
        foreach(['title', 'name', 'url', 'parent_id', 'status', 'site_root', 'lft', 'rght'] as $column) {
            $this->assertEquals($before->{$column}, $result['content'][$column], $column);
        }
    }

    /**
     * test getContentFolders と getContentFolder
     */
    public function testGetContentFolders()
    {
        $tree = $this->addTree();
        $news = $this->callOk('addContentFolder', ['title' => 'お知らせ', 'name' => 'news']);
        [$company, $recruit] = [$tree['company']['id'], $tree['recruit']['id']];

        $ids = fn(array $args) => array_column($this->callOk('getContentFolders', $args)['data'], 'id');
        // ページは含まず、サイト内の並び順になる
        $this->assertEquals([1, $company, $recruit, $news['id']], $ids([]));
        $this->assertEquals([$company, $news['id']], $ids(['parentId' => 1]));
        $this->assertNotContains($news['id'], $ids(['status' => 1]));
        $this->assertContains($recruit, $ids(['status' => 1]));
        $this->assertEquals([$recruit], $ids(['keyword' => '採用']));
        $this->assertEquals([$recruit], $ids(['limit' => 1, 'page' => 3]));
        $this->assertEquals([], $ids(['siteId' => 99]));

        $single = $this->callOk('getContentFolder', ['id' => $company]);
        $this->assertEquals('会社案内', $single['content']['title']);
        $this->assertEquals(3, $single['children_count']);
    }

    /**
     * test deleteContentFolder は中身がなければゴミ箱へ移す
     */
    public function testDeleteContentFolder()
    {
        $added = $this->callOk('addContentFolder', ['title' => '会社案内']);
        $result = $this->callOk('deleteContentFolder', ['id' => $added['id']]);
        $this->assertEquals('会社案内', $result['title']);
        $this->assertEquals(0, $result['deleted_children_count']);
        $this->assertNull($this->findContent($added['content']['id']));
        $this->assertNotNull($this->findContent($added['content']['id'], true)->deleted_date);
        $this->callNg('getContentFolder', ['id' => $added['id']]);
    }

    /**
     * test deleteContentFolder は指定がなければ中身のあるフォルダを削除しない
     */
    public function testDeleteContentFolderWithChildren()
    {
        $tree = $this->addTree();
        $other = $this->callOk('addPage', ['title' => 'アクセス', 'name' => 'access', 'status' => 1]);
        $contentIds = array_map(fn($entity) => $entity['content']['id'], array_values($tree));

        $message = $this->callNg('deleteContentFolder', ['id' => $tree['company']['id']]);
        $this->assertStringContainsString('3 件', $message);
        foreach(['採用', '会社概要', '募集要項'] as $title) {
            $this->assertStringContainsString($title, $message);
        }
        foreach($contentIds as $contentId) $this->assertNotNull($this->findContent($contentId));

        // 指定があれば、中身もゴミ箱へ移す
        $result = $this->callOk('deleteContentFolder', ['id' => $tree['company']['id'], 'includeChildren' => true]);
        $this->assertEquals(3, $result['deleted_children_count']);
        foreach($contentIds as $contentId) {
            $this->assertNull($this->findContent($contentId));
            $this->assertNotNull($this->findContent($contentId, true)->deleted_date);
        }
        // ほかのコンテンツには影響しない
        $this->assertEquals('/access', $this->findContent($other['content']['id'])->url);
        $this->assertTrue($this->findContent($other['content']['id'])->status);
    }

    /**
     * test 削除を中止したときのタイトルは上限件数まで返す
     */
    public function testDeleteContentFolderLimitsTitles()
    {
        $folder = $this->callOk('addContentFolder', ['title' => '会社案内']);
        for($i = 1; $i <= 21; $i++) {
            $this->callOk('addContentFolder', ['title' => "子{$i}番", 'name' => "child{$i}", 'parentId' => $folder['content']['id']]);
        }
        $message = $this->callNg('deleteContentFolder', ['id' => $folder['id']]);
        $this->assertStringContainsString('子20番', $message);
        $this->assertStringNotContainsString('子21番', $message);
        $this->assertStringContainsString('ほか 1 件', $message);
    }

    /**
     * test 途中で失敗したら何も削除しない
     */
    public function testDeleteContentFolderRollback()
    {
        $tree = $this->addTree();
        // 中のコンテンツのあとに処理される、フォルダ自身の保存で失敗させる
        $listener = function($event, $entity) {
            if ($entity->getSource() === 'BaserCore.Contents' && $entity->title === '会社案内') {
                throw new \RuntimeException('failed');
            }
        };
        EventManager::instance()->on('Model.beforeSave', $listener);
        try {
            $this->callNg('deleteContentFolder', ['id' => $tree['company']['id'], 'includeChildren' => true]);
        } finally {
            EventManager::instance()->off('Model.beforeSave', $listener);
        }
        foreach($tree as $entity) {
            $content = $this->findContent($entity['content']['id']);
            $this->assertNotNull($content, $entity['content']['title']);
            $this->assertEquals($entity['content']['parent_id'], $content->parent_id);
            $this->assertTrue($content->status);
        }
    }

    /**
     * test 中のコンテンツを削除する権限がなければ、まとめて削除できない
     */
    public function testDeleteContentFolderRequiresChildrenPermission()
    {
        $tree = $this->addTree();
        $empty = $this->callOk('addContentFolder', ['title' => '空']);
        $base = '/baser/api/admin/baser-core';
        $args = ['id' => $tree['company']['id'], 'includeChildren' => true];

        // フォルダの削除と、中身の一部の削除だけを許可する
        $this->loginAsOperator([
            "$base/content_folders/delete/*.json",
            "$base/contents/delete/{$tree['about']['content']['id']}.json",
        ]);
        $this->assertTrue((new PermissionManager())->checkPermission('deleteContentFolder', [2], $args));
        $this->assertStringContainsString('権限のないコンテンツ', $this->callNg('deleteContentFolder', $args));
        foreach($tree as $entity) $this->assertNotNull($this->findContent($entity['content']['id']));

        // 空のフォルダは削除できる
        $this->callOk('deleteContentFolder', ['id' => $empty['id']]);
    }

    /**
     * test 中のコンテンツもすべて削除できる権限があれば、まとめて削除できる
     */
    public function testDeleteContentFolderAllowed()
    {
        $tree = $this->addTree();
        $base = '/baser/api/admin/baser-core';
        $this->loginAsOperator(["$base/content_folders/delete/*.json", "$base/contents/delete/*.json"]);
        $this->callOk('deleteContentFolder', ['id' => $tree['company']['id'], 'includeChildren' => true]);
        $this->assertNull($this->findContent($tree['job']['content']['id']));
    }

    /**
     * test 権限の判定に使う URL が、アクセスルールの初期値と一致する
     */
    public function testGetPermissionUrl()
    {
        $manager = new PermissionManager();
        $base = '/baser/api/admin/baser-core/content_folders';
        $this->assertEquals(['GET' => "$base/index.json"], $manager->getPermissionUrl('getContentFolders', []));
        $this->assertEquals(['GET' => "$base/view/1.json"], $manager->getPermissionUrl('getContentFolder', ['id' => 1]));
        $this->assertEquals(['POST' => "$base/add.json"], $manager->getPermissionUrl('addContentFolder', []));
        $this->assertEquals(['POST' => "$base/edit/1.json"], $manager->getPermissionUrl('editContentFolder', ['id' => 1]));
        $this->assertEquals(['POST' => "$base/delete/1.json"], $manager->getPermissionUrl('deleteContentFolder', ['id' => 1]));
        $this->assertFalse($manager->getPermissionUrl('deleteContentFolder', []));

        // 許可のないユーザーは、編集も削除もできない
        $this->loginAsOperator(["$base/add.json"]);
        $this->assertTrue($manager->checkPermission('addContentFolder', [2], []));
        $this->assertFalse($manager->checkPermission('editContentFolder', [2], ['id' => 1]));
        $this->assertFalse($manager->checkPermission('deleteContentFolder', [2], ['id' => 1]));
    }

    /**
     * test editContentFolder の変更が、中のコンテンツの検索インデックスにも及ぶ
     */
    public function testEditContentFolderUpdatesSearchIndexes()
    {
        $tree = $this->addTree();
        $private = $this->callOk('addPage', [
            'title' => '準備中', 'name' => 'draft', 'status' => 0, 'parentId' => $tree['company']['content']['id'],
        ]);
        $table = TableRegistry::getTableLocator()->get('BcSearchIndex.SearchIndexes');
        $find = fn($entity) => $table->find()->where(['content_id' => $entity['content']['id']])->first();
        $this->assertTrue($find($tree['job'])->status);

        $this->callOk('editContentFolder', ['id' => $tree['company']['id'], 'status' => 0]);
        $this->assertFalse($find($tree['job'])->status);
        $this->assertFalse($find($tree['about'])->status);

        $this->callOk('editContentFolder', ['id' => $tree['company']['id'], 'status' => 1, 'name' => 'corporate']);
        $this->assertTrue($find($tree['job'])->status);
        $this->assertEquals('/corporate/recruit/job', $find($tree['job'])->url);
        // 中のコンテンツ自身が非公開なら、フォルダを公開しても検索されない
        $this->assertFalse((bool)$find($private)?->status);
        $this->assertFalse($this->findContent($private['content']['id'])->status);

        $this->callOk('editContentFolder', ['id' => $tree['company']['id'], 'publishEnd' => '2020-01-01 00:00:00']);
        $this->assertStringStartsWith('2020-01-01', $find($tree['job'])->publish_end->format('Y-m-d H:i:s'));
    }

    /**
     * test editContentFolder の変更が、ブログ記事とカスタムエントリーの検索インデックスにも及ぶ
     */
    public function testEditContentFolderUpdatesRelatedSearchIndexes()
    {
        foreach(['blog_contents', 'blog_posts', 'custom_tables', 'custom_contents', 'custom_links'] as $table) $this->truncateTable($table);
        $folder = $this->callOk('addContentFolder', ['title' => '情報', 'name' => 'info', 'status' => 1]);
        $parentId = $folder['content']['id'];
        $this->callOk('addBlogContent', ['title' => 'ブログ', 'name' => 'blog', 'status' => true, 'parentId' => $parentId]);
        $this->callOk('addBlogPost', ['title' => '記事', 'detail' => '本文', 'blogContent' => 'blog', 'status' => 1]);
        $table = $this->callOk('addCustomTable', ['title' => '製品', 'name' => 'product']);
        try {
            $this->callOk('addCustomContent', [
                'title' => '製品', 'name' => 'product', 'customTableId' => $table['id'], 'status' => true, 'parentId' => $parentId,
            ]);
            $entry = $this->callOk('addCustomEntry', ['title' => '製品A', 'name' => 'a', 'customTableId' => $table['id'], 'status' => true]);
            $find = fn($title) => TableRegistry::getTableLocator()->get('BcSearchIndex.SearchIndexes')->find()->where(['title' => $title])->first();
            $this->assertTrue($find('記事')->status);
            $this->assertTrue($find('製品A')->status);

            $this->callOk('editContentFolder', ['id' => $folder['id'], 'name' => 'data', 'status' => 0]);
            foreach(['記事' => '/data/blog/archives/1', '製品A' => '/data/product/view/a'] as $title => $url) {
                $this->assertFalse($find($title)->status, $title);
                $this->assertEquals($url, $find($title)->url);
            }
            $after = $this->callOk('getCustomEntry', ['customTableId' => $table['id'], 'id' => $entry['id']]);
            $this->assertEquals($entry['modified'], $after['modified']);
        } finally {
            $this->getService(BcDatabaseServiceInterface::class)->dropTable('custom_entry_' . $table['id'] . '_product');
        }
    }

    /**
     * test 参照元より前にエイリアスが並んでいても、中身ごと削除できる
     */
    public function testDeleteContentFolderWithAlias()
    {
        $tree = $this->addTree();
        $contentsTable = TableRegistry::getTableLocator()->get('BaserCore.Contents');
        $alias = $this->getService(ContentsServiceInterface::class)->alias([
            'title' => 'エイリアス', 'name' => 'alias', 'plugin' => 'BaserCore', 'type' => 'Page', 'site_id' => 1,
            'parent_id' => $tree['company']['content']['id'], 'alias_id' => $tree['job']['content']['id'],
            'entity_id' => $tree['job']['id'], 'self_status' => true, 'author_id' => 1,
        ]);
        $contentsTable->moveUp($contentsTable->get($alias->id), true);
        $this->assertLessThan($this->findContent($tree['job']['content']['id'])->lft, $this->findContent($alias->id)->lft);

        $result = $this->callOk('deleteContentFolder', ['id' => $tree['company']['id'], 'includeChildren' => true]);
        $this->assertEquals(4, $result['deleted_children_count']);
        $this->assertNull($this->findContent($alias->id, true));
        foreach($tree as $entity) {
            $this->assertNotNull($this->findContent($entity['content']['id'], true)->deleted_date);
        }
    }

    /**
     * test 中身の確認から削除までの間、ほかの処理がフォルダの中にコンテンツを追加できない
     */
    public function testDeleteContentFolderLocksFolder()
    {
        $folder = $this->callOk('addContentFolder', ['title' => '会社案内']);
        $connection = ConnectionManager::get('test');
        if (!$connection->getDriver() instanceof Mysql) $this->markTestSkipped('MySQL でのみ確認する');
        $other = new Connection(['name' => 'other'] + $connection->config());
        $other->execute('SET SESSION innodb_lock_wait_timeout = 1');

        // コンテンツを追加すると、TreeBehavior が親フォルダの rght を更新する。中身の取得時に、それが待たされることを確かめる
        $locked = null;
        $listener = function($event, $query) use (&$locked, $other, $folder) {
            if ($locked !== null || $query->getRepository()->getTable() !== 'contents') return;
            if (!str_contains((string)$query->clause('where')?->sql(new ValueBinder()), 'lft')) return;
            try {
                $other->execute('UPDATE contents SET rght = rght WHERE id = ?', [$folder['content']['id']]);
                $locked = false;
            } catch (\Throwable $e) {
                $locked = str_contains($e->getMessage(), 'Lock wait timeout');
            }
        };
        EventManager::instance()->on('Model.beforeFind', $listener);
        try {
            $this->callOk('deleteContentFolder', ['id' => $folder['id']]);
        } finally {
            EventManager::instance()->off('Model.beforeFind', $listener);
        }
        $this->assertTrue($locked);
    }

}
