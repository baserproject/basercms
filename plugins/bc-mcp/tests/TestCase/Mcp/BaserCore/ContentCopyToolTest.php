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
use BaserCore\Utility\BcContainerTrait;
use BcMail\Service\MailMessagesServiceInterface;
use BcMcp\Mcp\McpContext;
use BcMcp\Mcp\PermissionManager;
use BcMcp\Test\TestSuite\McpContentTestTrait;
use Cake\ORM\TableRegistry;

/**
 * ContentCopyToolTest
 */
class ContentCopyToolTest extends BcTestCase
{

    use McpContentTestTrait;
    use BcContainerTrait;

    /**
     * テストで作ったアイキャッチのファイル
     *
     * @var string[]
     */
    private array $files = [];

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->setUpContents(['pages', 'blog_contents', 'blog_posts', 'mail_contents', 'mail_fields', 'content_links']);
    }

    /**
     * Tear down
     */
    public function tearDown(): void
    {
        McpContext::clear();
        foreach($this->files as $file) {
            $info = pathinfo($file);
            foreach(glob($info['dirname'] . DS . $info['filename'] . '*') ?: [] as $path) unlink($path);
        }
        parent::tearDown();
    }

    /**
     * 1x1 ピクセルの PNG を、eyeCatch に指定できる形式で返す
     *
     * @return string
     */
    private function getImage(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bcmcp');
        imagepng(imagecreatetruecolor(20, 20), $path);
        $image = 'data:image/png;base64,' . base64_encode(file_get_contents($path));
        unlink($path);
        return $image;
    }

    /**
     * アイキャッチのファイルのパスを取得する
     *
     * @param int $contentId コンテンツID
     * @return string
     */
    private function getEyeCatchPath(int $contentId): string
    {
        $eyecatch = $this->findContent($contentId)->eyecatch;
        $this->assertNotEmpty($eyecatch);
        return $this->files[] = WWW_ROOT . 'files' . DS . 'contents' . DS . $eyecatch;
    }

    /**
     * test 固定ページを複製する
     */
    public function testCopyContentPage()
    {
        $folder = $this->callOk('addContentFolder', ['title' => '会社案内', 'name' => 'company', 'status' => 1]);
        $page = $this->callOk('addPage', [
            'title' => '会社概要', 'name' => 'about', 'content' => '<p>本文</p>', 'status' => 1, 'eyeCatch' => $this->getImage(),
        ]);
        $id = $page['content']['id'];
        $before = $this->callOk('getPage', ['id' => $page['id']]);

        $copied = $this->callOk('copyContent', ['id' => $id]);
        $this->assertNotEquals($page['id'], $copied['id']);
        $this->assertEquals('会社概要_copy', $copied['content']['title']);
        $this->assertEquals('about_2', $copied['content']['name']);
        $this->assertEquals(1, $copied['content']['parent_id']);
        $this->assertFalse($copied['content']['self_status']);
        $this->assertEquals('<p>本文</p>', $this->callOk('getPage', ['id' => $copied['id']])['contents']);
        // 画像は別々のファイルになる
        $path = $this->getEyeCatchPath($id);
        $copiedPath = $this->getEyeCatchPath($copied['content']['id']);
        $this->assertNotSame($path, $copiedPath);
        $this->assertFileExists($path);
        $this->assertFileExists($copiedPath);

        $moved = $this->callOk('copyContent', ['id' => $id, 'title' => '新しいページ', 'parentId' => $folder['content']['id']]);
        $this->getEyeCatchPath($moved['content']['id']);
        $this->assertEquals('新しいページ', $moved['content']['title']);
        $this->assertEquals('/company/about', $moved['content']['url']);

        // 元のページは変わらない
        $after = $this->callOk('getPage', ['id' => $page['id']]);
        // 並びの番号は、フォルダの中に複製した分だけずれる
        unset($before['content']['lft'], $before['content']['rght'], $after['content']['lft'], $after['content']['rght']);
        $this->assertEquals($before, $after);
        $this->assertTreeIsValid();
    }

    /**
     * test ブログを記事ごと複製する
     */
    public function testCopyContentBlog()
    {
        $blog = $this->callOk('addBlogContent', ['title' => 'お知らせ', 'name' => 'news', 'status' => true]);
        $this->callOk('addBlogPost', ['title' => '記事1', 'detail' => '本文1', 'blogContent' => 'news', 'status' => 1]);
        $content = TableRegistry::getTableLocator()->get('BaserCore.Contents')->find()->where(['type' => 'BlogContent'])->first();
        $copied = $this->callOk('copyContent', ['id' => $content->id, 'title' => 'お知らせ2']);
        $this->assertEquals('お知らせ2', $copied['content']['title']);
        $this->assertEquals('BlogContent', $copied['content']['type']);
        $posts = TableRegistry::getTableLocator()->get('BcBlog.BlogPosts')->find()->where(['blog_content_id' => $copied['id']])->all()->toList();
        $this->assertCount(1, $posts);
        $this->assertFalse($posts[0]->status);
        $this->assertEquals('本文1', $posts[0]->detail);
    }

    /**
     * test メールフォームを入力項目ごと複製する
     */
    public function testCopyContentMail()
    {
        $mail = $this->callOk('addMailContent', ['title' => 'お問い合わせ', 'name' => 'contact']);
        $this->callOk('addMailField', ['mailContentId' => $mail['id'], 'name' => 'お名前', 'fieldName' => 'name_1', 'type' => 'text']);
        try {
            $copied = $this->callOk('copyContent', ['id' => $mail['content']['id']]);
            $fields = TableRegistry::getTableLocator()->get('BcMail.MailFields')->find()->where(['mail_content_id' => $copied['id']])->all()->toList();
            $this->assertCount(1, $fields);
            $this->assertEquals('name_1', $fields[0]->field_name);
        } finally {
            // 受信データのテーブルはフィクスチャの対象外のため、作成した分を削除する
            $messages = $this->getService(MailMessagesServiceInterface::class);
            foreach(array_filter([$mail['id'], $copied['id'] ?? null]) as $id) $messages->dropTable($id);
        }
    }

    /**
     * test 複製できないものは断り、何も作らない
     */
    public function testCopyContentInvalid()
    {
        $this->addOtherSite();
        $page = $this->callOk('addPage', ['title' => 'a', 'name' => 'a']);
        $folder = $this->callOk('addContentFolder', ['title' => 'b', 'name' => 'b']);
        $link = $this->callOk('addContentLink', ['title' => 'c', 'url' => '/c']);
        $alias = $this->callOk('addContentAlias', ['aliasId' => $page['content']['id']]);
        $contents = TableRegistry::getTableLocator()->get('BaserCore.Contents');
        $count = $contents->find()->count();
        $id = $page['content']['id'];
        foreach([
            [['id' => 999], 'コンテンツが見つかりません'],
            [['id' => $folder['content']['id']], '複製できるのは'],
            [['id' => $link['content']['id']], '複製できるのは'],
            [['id' => $alias['id']], 'エイリアスは複製できません'],
            [['id' => $id, 'title' => ' '], 'title には'],
            [['id' => $id, 'parentId' => 100], '別のサイト'],
            [['id' => $id, 'parentId' => $id], '親フォルダが見つかりません'],
        ] as [$args, $message]) {
            $this->assertStringContainsString($message, $this->callNg('copyContent', $args));
        }
        $this->assertSame($count, $contents->find()->count());
    }

    /**
     * test 権限は、種類ごとの管理 API に合わせる
     */
    public function testPermission()
    {
        $page = $this->callOk('addPage', ['title' => 'a', 'name' => 'a']);
        $blog = $this->callOk('addBlogContent', ['title' => 'お知らせ', 'name' => 'news']);
        $manager = new PermissionManager();
        $blogContent = TableRegistry::getTableLocator()->get('BaserCore.Contents')->find()->where(['type' => 'BlogContent'])->first();
        $this->assertEquals(['POST' => '/baser/api/admin/bc-blog/blog_contents/copy.json'], $manager->getPermissionUrl('copyContent', ['id' => $blogContent->id]));
        $this->assertFalse($manager->getPermissionUrl('copyContent', []));
        $this->assertToolPermissions(
            [],
            [['copyContent', ['id' => $page['content']['id']]], ['copyBlogPost', ['id' => 1]]],
            '/baser/api/admin/baser-core/pages/copy.json',
            'copyContent'
        );
    }

}
