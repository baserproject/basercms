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

use BaserCore\TestSuite\BcTestCase;
use BcMcp\Mcp\BaserCore\ContentTrashTool;
use BcMcp\Mcp\McpContext;
use BcMcp\Test\TestSuite\McpContentTestTrait;
use Cake\ORM\TableRegistry;

/**
 * ContentTrashToolTest
 */
class ContentTrashToolTest extends BcTestCase
{

    use McpContentTestTrait;

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->setUpContents(['pages']);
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
     * test 削除したコンテンツがゴミ箱に出て、元に戻せる
     */
    public function testRestoreContent()
    {
        $folder = $this->callOk('addContentFolder', ['title' => '会社案内', 'name' => 'company', 'status' => 1]);
        $page = $this->callOk('addPage', [
            'title' => '会社概要', 'name' => 'about', 'content' => '<p>本文</p>', 'status' => 1, 'parentId' => $folder['content']['id'],
        ]);
        $id = $page['content']['id'];
        $this->assertSame([], $this->callOk('getTrashContents', [])['data']);
        $this->callOk('deletePage', ['id' => $page['id']]);

        $result = $this->callOk('getTrashContents', []);
        $this->assertSame(1, $result['pagination']['total']);
        $this->assertSame([$id, '会社概要', 'about', 'Page', $page['id'], 1], array_values(array_intersect_key(
            $result['data'][0], array_flip(['id', 'title', 'name', 'type', 'entityId', 'siteId'])
        )));
        $this->assertNotEmpty($result['data'][0]['deletedDate']);
        $this->assertSame('/company/', $result['data'][0]['trashedPlace']);

        // 元のフォルダに、非公開で戻る
        $restored = $this->callOk('restoreContent', ['id' => $id]);
        $this->assertSame($id, $restored['id']);
        $this->assertSame([], $restored['notices']);
        $content = $this->findContent($id);
        $this->assertEquals($folder['content']['id'], $content->parent_id);
        $this->assertEquals('/company/about', $content->url);
        $this->assertFalse($content->status);
        $this->assertFalse($content->self_status);
        $this->assertSame([], $this->callOk('getTrashContents', [])['data']);
        $dblog = TableRegistry::getTableLocator()->get('BaserCore.Dblogs')->find()->orderBy(['id' => 'DESC'])->first();
        $this->assertStringContainsString('ゴミ箱から「会社概要」を元に戻しました。', $dblog->message);

        // 案内のとおり、公開できる
        $this->callOk('editPage', ['id' => $page['id'], 'status' => 1]);
        $content = $this->findContent($id);
        $this->assertEquals('/company/about', $content->url);
        $this->assertTrue($content->status);
        $this->assertStringContainsString('本文', $this->callOk('getPage', ['id' => $page['id']])['contents']);
        $this->assertTreeIsValid();
    }

    /**
     * test ブログとカスタムコンテンツは、削除するとゴミ箱に入り、中身ごと戻せる
     */
    public function testRestoreBlogAndCustomContent()
    {
        $blog = $this->callOk('addBlogContent', ['title' => 'お知らせ', 'name' => 'news']);
        $post = $this->callOk('addBlogPost', ['title' => '記事1', 'detail' => '本文1', 'blogContentId' => $blog['id']]);
        $custom = $this->callOk('addCustomContent', ['title' => '実績', 'name' => 'works', 'customTableId' => 1]);
        foreach([
            ['BlogContent', $blog],
            ['CustomContent', $custom],
        ] as [$type, $added]) {
            $this->callOk('delete' . $type, ['id' => $added['id']]);
            $trash = $this->callOk('getTrashContents', [])['data'];
            $this->assertSame([$added['content']['id']], array_column($trash, 'id'), $type);
            // 削除済みのものは、もう一度削除できない
            $this->callNg('delete' . $type, ['id' => $added['id']]);
            $this->callOk('restoreContent', ['id' => $added['content']['id']]);
            $this->assertEquals($added['content']['title'], $this->callOk('get' . $type, ['id' => $added['id']])['content']['title']);
        }
        $this->assertEquals('本文1', $this->callOk('getBlogPost', ['id' => $post['id']])['detail']);
        $this->assertTreeIsValid();
    }

    /**
     * test 同じスラッグのコンテンツがある場所へ戻すと、連番が付く
     */
    public function testRestoreContentDuplicateName()
    {
        $page = $this->callOk('addPage', ['title' => 'a', 'name' => 'about']);
        $this->callOk('deletePage', ['id' => $page['id']]);
        $this->callOk('addPage', ['title' => 'b', 'name' => 'about']);
        $restored = $this->callOk('restoreContent', ['id' => $page['content']['id']]);
        $this->assertEquals('about_2', $restored['name']);
        $this->assertStringContainsString('/about_2', $restored['notices'][0]);
    }

    /**
     * test 中身ごと削除したフォルダは、1件ずつ戻せる
     */
    public function testRestoreContentFolder()
    {
        $folder = $this->callOk('addContentFolder', ['title' => '会社案内', 'name' => 'company']);
        $page = $this->callOk('addPage', ['title' => '会社概要', 'name' => 'about', 'parentId' => $folder['content']['id']]);
        $this->callOk('deleteContentFolder', ['id' => $folder['id'], 'includeChildren' => true]);
        $this->assertSame(2, $this->callOk('getTrashContents', [])['pagination']['total']);
        // フォルダを戻すと、中身も一緒に戻る
        $this->callOk('restoreContent', ['id' => $folder['content']['id']]);
        $this->assertSame(0, $this->callOk('getTrashContents', [])['pagination']['total']);
        $this->assertEquals('/company/', $this->findContent($folder['content']['id'])->url);
        $this->assertEquals('/company/about', $this->findContent($page['content']['id'])->url);
        $this->assertTreeIsValid();
    }

    /**
     * test getTrashContents の絞り込みとページ送り
     */
    public function testGetTrashContents()
    {
        $ids = [];
        foreach(['会社概要' => 'about', '沿革' => 'history', '採用' => 'recruit'] as $title => $name) {
            $page = $this->callOk('addPage', ['title' => $title, 'name' => $name]);
            $this->callOk('deletePage', ['id' => $page['id']]);
            $ids[] = $page['content']['id'];
        }
        TableRegistry::getTableLocator()->get('BaserCore.Contents')->updateAll(['deleted_date' => '2020-01-01 00:00:00'], ['id' => $ids[2]]);
        $get = fn(array $args) => array_column($this->callOk('getTrashContents', $args)['data'], 'id');
        $this->assertSame([$ids[1], $ids[0], $ids[2]], $get([]));
        $this->assertSame([$ids[1]], $get(['keyword' => '沿革']));
        $this->assertSame([$ids[2]], $get(['keyword' => 'recruit']));
        $this->assertSame([$ids[0]], $get(['limit' => 1, 'page' => 2]));
        $this->assertSame([], $get(['siteId' => 2]));
    }

    /**
     * test 戻せないものは断り、何も変えない
     */
    public function testRestoreContentInvalid()
    {
        $page = $this->callOk('addPage', ['title' => 'a', 'name' => 'a']);
        $id = $page['content']['id'];
        foreach([$id, 999] as $target) {
            $this->assertStringContainsString('ゴミ箱の中に', $this->callNg('restoreContent', ['id' => $target]));
        }
        $this->callOk('deletePage', ['id' => $page['id']]);
        TableRegistry::getTableLocator()->get('BaserCore.Contents')->updateAll(['site_id' => 99], ['id' => $id]);
        $this->assertStringContainsString('すでに削除されている', $this->callNg('restoreContent', ['id' => $id]));
        $this->assertNull($this->findContent($id));
    }

    /**
     * test 権限
     */
    public function testPermission()
    {
        $this->assertToolPermissions(
            [['getTrashContents', []]],
            [['restoreContent', ['id' => 1]], ['deletePage', ['id' => 1]]],
            '/baser/api/admin/baser-core/contents/trash_return/*.json',
            'restoreContent'
        );
        $this->assertFalse(ContentTrashTool::getPermissionUrl('restoreContent'));
    }

}
