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

namespace BcMcp\Test\TestCase\Mcp\BcContentLink;

use BaserCore\TestSuite\BcTestCase;
use BcMcp\Mcp\BcContentLink\BcContentLinkServer;
use BcMcp\Mcp\BcContentLink\ContentLinksTool;
use BcMcp\Mcp\McpContext;
use BcMcp\Test\TestSuite\McpContentTestTrait;
use Cake\Core\Plugin;
use Cake\ORM\TableRegistry;

/**
 * ContentLinksToolTest
 */
class ContentLinksToolTest extends BcTestCase
{

    use McpContentTestTrait;

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->setUpContents(['content_links']);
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
     * test addContentLink の省略時の値
     */
    public function testAddContentLink()
    {
        $result = $this->callOk('addContentLink', ['title' => '採用サイト', 'url' => 'https://example.com/recruit?a=1#top']);
        $this->assertEquals('https://example.com/recruit?a=1#top', $result['url']);
        $content = $result['content'];
        $this->assertEquals('BcContentLink', $content['plugin']);
        $this->assertEquals('ContentLink', $content['type']);
        $this->assertEquals(1, $content['parent_id']);
        $this->assertEquals(1, $content['site_id']);
        $this->assertEquals(1, $content['author_id']);
        $this->assertNotEmpty($content['name']);
        $this->assertFalse($content['self_status']);
        $this->assertFalse($content['blank_link']);
        $this->assertFalse($content['exclude_menu']);
        $dblog = TableRegistry::getTableLocator()->get('BaserCore.Dblogs')->find()->orderBy(['id' => 'DESC'])->first();
        $this->assertStringContainsString('リンク「採用サイト」を追加しました。', $dblog->message);
        $this->assertEquals(1, $dblog->user_id);
    }

    /**
     * test addContentLink で指定した値の保存
     */
    public function testAddContentLinkValues()
    {
        $folder = $this->callOk('addContentFolder', ['title' => '会社案内', 'name' => 'company', 'status' => 1]);
        $result = $this->callOk('addContentLink', [
            'title' => 'お問い合わせ', 'url' => '/contact/', 'name' => 'to-contact', 'parentId' => $folder['content']['id'],
            'status' => 1, 'publishBegin' => '2026-01-01 00:00:00', 'publishEnd' => '2040-01-01 00:00:00',
            'blankLink' => true, 'excludeMenu' => true,
        ]);
        $this->assertEquals('/contact/', $result['url']);
        $content = $this->findContent($result['content']['id']);
        $this->assertEquals('/company/to-contact', $content->url);
        $this->assertTrue($content->status);
        $this->assertTrue($content->blank_link);
        $this->assertTrue($content->exclude_menu);
        $this->assertEquals('2026-01-01', $content->self_publish_begin->format('Y-m-d'));
        $this->assertEquals('2040-01-01', $content->self_publish_end->format('Y-m-d'));
    }

    /**
     * test addContentLink は不正な指定を拒否し、何も作らない
     */
    public function testAddContentLinkInvalid()
    {
        $this->addOtherSite();
        $contents = TableRegistry::getTableLocator()->get('BaserCore.Contents');
        $links = TableRegistry::getTableLocator()->get('BcContentLink.ContentLinks');
        $counts = [$contents->find()->count(), $links->find()->count()];

        foreach([
            '', 'javascript:alert(1)', 'data:text/html,a', 'example.com', 'https://example.com/"onclick=', 'https://example.com/a b',
            'https://example.com/' . str_repeat('a', 255),
        ] as $url) {
            $this->assertStringContainsString('url', $this->callNg('addContentLink', ['title' => 'a', 'url' => $url]), $url);
        }
        $this->callNg('addContentLink', ['title' => '', 'url' => '/a']);
        $this->callNg('addContentLink', [
            'title' => 'b', 'url' => '/b', 'publishBegin' => '2030-01-01 00:00:00', 'publishEnd' => '2026-01-01 00:00:00',
        ]);
        $this->assertStringContainsString('親フォルダが見つかりません', $this->callNg('addContentLink', ['title' => 'b', 'url' => '/b', 'parentId' => 999]));
        $this->assertStringContainsString('同じサイト', $this->callNg('addContentLink', ['title' => 'b', 'url' => '/b', 'parentId' => 1, 'siteId' => 2]));
        $this->assertStringContainsString('ルートフォルダを特定できません', $this->callNg('addContentLink', ['title' => 'b', 'url' => '/b', 'siteId' => 999]));

        $this->assertEquals($counts, [$contents->find()->count(), $links->find()->count()]);
    }

    /**
     * test getContentLinks / getContentLink
     */
    public function testGetContentLinks()
    {
        $this->addOtherSite();
        $folder = $this->callOk('addContentFolder', ['title' => '会社案内', 'name' => 'company', 'status' => 1]);
        $a = $this->callOk('addContentLink', ['title' => '採用サイト', 'url' => 'https://example.com/recruit', 'status' => 1]);
        $b = $this->callOk('addContentLink', ['title' => '地図', 'url' => '/map', 'parentId' => $folder['content']['id']]);
        $c = $this->callOk('addContentLink', ['title' => 'Recruit', 'url' => '/en/jobs', 'siteId' => 2, 'status' => 1]);
        $this->assertEquals(100, $c['content']['parent_id']);

        $ids = fn(array $args) => array_column($this->callOk('getContentLinks', $args)['data'], 'id');
        // サイト内の並び順になる
        $this->assertSame([$b['id'], $a['id'], $c['id']], $ids([]));
        $this->assertSame([$c['id']], $ids(['siteId' => 2]));
        $this->assertSame([$b['id']], $ids(['parentId' => $folder['content']['id']]));
        $this->assertSame([$a['id'], $c['id']], $ids(['status' => 1]));
        $this->assertSame([$b['id']], $ids(['keyword' => '地図']));
        $this->assertSame([$a['id']], $ids(['keyword' => 'example.com']));
        $this->assertSame([$a['id']], $ids(['limit' => 1, 'page' => 2]));

        $result = $this->callOk('getContentLink', ['id' => $b['id']]);
        $this->assertEquals('/map', $result['url']);
        $this->assertEquals('地図', $result['content']['title']);
        $this->assertStringContainsString('リンクがありません', $this->callNg('getContentLink', ['id' => 999]));
    }

    /**
     * test editContentLink は指定した項目だけを変更する
     */
    public function testEditContentLink()
    {
        $folder = $this->callOk('addContentFolder', ['title' => '会社案内', 'name' => 'company', 'status' => 1]);
        $link = $this->callOk('addContentLink', [
            'title' => '採用サイト', 'url' => 'https://example.com/', 'name' => 'recruit', 'status' => 1,
            'publishBegin' => '2026-01-01 00:00:00', 'publishEnd' => '2040-01-01 00:00:00', 'blankLink' => true,
        ]);
        $id = $link['id'];

        $result = $this->callOk('editContentLink', ['id' => $id, 'url' => '/recruit-new/']);
        $this->assertEquals('/recruit-new/', $result['url']);
        foreach(['title', 'name', 'parent_id', 'self_status', 'self_publish_begin', 'self_publish_end', 'blank_link', 'exclude_menu', 'url'] as $column) {
            $this->assertEquals($link['content'][$column], $result['content'][$column], $column);
        }

        $result = $this->callOk('editContentLink', [
            'id' => $id, 'title' => '求人', 'parentId' => $folder['content']['id'], 'publishEnd' => '', 'blankLink' => false, 'excludeMenu' => true,
        ]);
        $this->assertEquals('/recruit-new/', $result['url']);
        $this->assertEquals('求人', $result['content']['title']);
        $this->assertEquals('/company/recruit', $result['content']['url']);
        $this->assertNull($result['content']['self_publish_end']);
        $this->assertStringStartsWith('2026-01-01', $result['content']['self_publish_begin']);
        $this->assertFalse($result['content']['blank_link']);
        $this->assertTrue($result['content']['exclude_menu']);
        $this->assertTrue($result['content']['self_status']);

        $result = $this->callOk('editContentLink', ['id' => $id, 'status' => 0]);
        $this->assertFalse($result['content']['self_status']);
        $this->assertFalse($this->findContent($link['content']['id'])->status);
    }

    /**
     * test editContentLink は不正な指定を拒否し、何も変えない
     */
    public function testEditContentLinkInvalid()
    {
        $this->addOtherSite();
        $link = $this->callOk('addContentLink', [
            'title' => 'b', 'url' => '/b', 'name' => 'b', 'publishBegin' => '2030-01-01 00:00:00',
        ]);
        $id = $link['id'];
        $this->assertStringContainsString('変更する項目', $this->callNg('editContentLink', ['id' => $id]));
        $this->assertStringContainsString('リンクがありません', $this->callNg('editContentLink', ['id' => 999, 'title' => 'c']));
        foreach(['', 'javascript:alert(1)'] as $url) {
            $this->assertStringContainsString('url', $this->callNg('editContentLink', ['id' => $id, 'title' => 'c', 'url' => $url]));
        }
        $this->callNg('editContentLink', ['id' => $id, 'url' => '/c', 'title' => '']);
        $this->callNg('editContentLink', ['id' => $id, 'url' => '/c', 'publishEnd' => '2026-01-01 00:00:00']);
        $this->assertStringContainsString('別のサイト', $this->callNg('editContentLink', ['id' => $id, 'parentId' => 100]));
        $this->assertStringContainsString('親フォルダが見つかりません', $this->callNg('editContentLink', ['id' => $id, 'parentId' => $link['content']['id']]));

        $result = $this->callOk('getContentLink', ['id' => $id]);
        unset($link['content']['modified'], $result['content']['modified'], $link['modified'], $result['modified']);
        $this->assertEquals($link, $result);
    }

    /**
     * test deleteContentLink はゴミ箱へ移す
     */
    public function testDeleteContentLink()
    {
        $link = $this->callOk('addContentLink', ['title' => '採用サイト', 'url' => '/a', 'status' => 1]);
        $result = $this->callOk('deleteContentLink', ['id' => $link['id']]);
        $this->assertEquals('採用サイト', $result['title']);
        $this->assertNull($this->findContent($link['content']['id']));
        $this->assertNotNull($this->findContent($link['content']['id'], true)->deleted_date);
        // 戻せるように、リンク先は残る
        $this->assertEquals('/a', TableRegistry::getTableLocator()->get('BcContentLink.ContentLinks')->get($link['id'])->url);

        foreach(['getContentLink', 'deleteContentLink'] as $name) {
            $this->assertStringContainsString('リンクがありません', $this->callNg($name, ['id' => $link['id']]));
        }
        $this->assertSame([], $this->callOk('getContentLinks', [])['data']);
    }

    /**
     * test 同じ階層でスラッグが重なるときは、管理画面と同じく連番を付ける
     */
    public function testDuplicateName()
    {
        $this->callOk('addContentLink', ['title' => 'a', 'url' => '/a', 'name' => 'dup']);
        $added = $this->callOk('addContentLink', ['title' => 'b', 'url' => '/b', 'name' => 'dup']);
        $this->assertEquals('dup_2', $added['content']['name']);
        $other = $this->callOk('addContentLink', ['title' => 'c', 'url' => '/c', 'name' => 'other']);
        $edited = $this->callOk('editContentLink', ['id' => $other['id'], 'name' => 'dup']);
        $this->assertEquals('dup_3', $edited['content']['name']);
        $this->assertEquals('/dup_3', $edited['content']['url']);
    }

    /**
     * test 書き込みの許可と、アクセスルールに従う
     */
    public function testPermission()
    {
        $this->assertToolPermissions(
            [['getContentLinks', []], ['getContentLink', ['id' => 1]]],
            [['addContentLink', []], ['editContentLink', ['id' => 1]], ['deleteContentLink', ['id' => 1]]],
            '/baser/api/admin/bc-content-link/content_links/edit/*',
            'editContentLink'
        );
    }

    /**
     * test BcContentLink が有効でないサイトでは、ツールを提供しない
     */
    public function testNotProvidedWithoutPlugin()
    {
        $this->assertSame([ContentLinksTool::class], BcContentLinkServer::getToolClasses());
        $plugins = Plugin::getCollection();
        $plugin = $plugins->get('BcContentLink');
        $plugins->remove('BcContentLink');
        try {
            $this->assertSame([], BcContentLinkServer::getToolClasses());
        } finally {
            $plugins->add($plugin);
        }
    }

    /**
     * test getPermissionUrl
     */
    public function testGetPermissionUrl()
    {
        $this->assertEquals(['GET' => '/baser-core/contents/index.json'], ContentLinksTool::getPermissionUrl('getContentLinks'));
        $this->assertEquals(['POST' => '/bc-content-link/content_links/add.json'], ContentLinksTool::getPermissionUrl('addContentLink'));
        foreach(['getContentLink' => ['GET', 'view'], 'editContentLink' => ['POST', 'edit'], 'deleteContentLink' => ['POST', 'delete']] as $name => [$method, $action]) {
            $this->assertEquals([$method => "/bc-content-link/content_links/{$action}/3.json"], ContentLinksTool::getPermissionUrl($name, ['id' => 3]));
            $this->assertFalse(ContentLinksTool::getPermissionUrl($name));
        }
    }

}
