<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) baserCMS Users Community <https://basercms.net/community/>
 *
 * @copyright       Copyright (c) baserCMS Users Community
 * @link            https://basercms.net baserCMS Project
 * @since           baserCMS v 4.0.9
 * @license         https://basercms.net/license/index.html
 */

namespace BcBlog\Test\TestCase\Controller;

use BaserCore\Test\Factory\ContentFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\Test\Factory\SiteConfigFactory;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcFile;
use BaserCore\Utility\BcFolder;
use BcBlog\Controller\BlogController;
use BcBlog\Service\BlogContentsServiceInterface;
use BcBlog\Service\BlogPostsServiceInterface;
use BcBlog\Service\Front\BlogFrontServiceInterface;
use BcBlog\Test\Factory\BlogCategoryFactory;
use BcBlog\Test\Factory\BlogCommentFactory;
use BcBlog\Test\Factory\BlogContentFactory;
use BcBlog\Test\Factory\BlogPostBlogTagFactory;
use BcBlog\Test\Factory\BlogPostFactory;
use BcBlog\Test\Factory\BlogTagFactory;
use BcBlog\Test\Scenario\MultiSiteBlogPostScenario;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Event\Event;
use Cake\TestSuite\IntegrationTestTrait;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * Class BlogControllerTest
 *
 * @property  BlogController $BlogController
 */
class BlogControllerTest extends BcTestCase
{

    /**
     * IntegrationTestTrait
     */
    use IntegrationTestTrait;
    use ScenarioAwareTrait;

    /**
     * set up
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
    }

    /**
     * tearDown
     *
     * @return void
     */
    public function tearDown(): void
    {
        parent::tearDown();
    }

    /**
     * test initialize
     */
    public function testInitialize()
    {
        $this->BlogController = new BlogController($this->getRequest());
        // コンポーネント設定を確認するテスト
        $this->assertNotEmpty($this->BlogController->BcFrontContents);
        // configを確認するテスト
        $this->assertTrue($this->BlogController->BcFrontContents->getConfig('viewContentCrumb'));
    }

    /**
     * test beforeFilter
     */
    public function test_beforeFilter()
    {
        $this->BlogController = new BlogController($this->getRequest());
        $event = new Event('Controller.beforeFilter', $this->BlogController);
        $this->BlogController->beforeFilter($event);
        $config = $this->BlogController->FormProtection->getConfig('validate');
        $this->assertFalse($config);

    }

    /**
     * test index
     */
    public function test_index()
    {
        //準備
        $this->loadFixtureScenario(InitAppScenario::class);
        BlogContentFactory::make(['id' => 1,
            'template' => 'default',
            'description' => 'description test 1'])->persist();
        BlogPostFactory::make(['id' => '1', 'blog_content_id' => '1', 'title' => 'blog post'])->persist();
        ContentFactory::make(['plugin' => 'BcBlog',
            'entity_id' => 1,
            'status' => true,
            'lft' => 1,
            'rght' => 2,
            'type' => 'BlogContent'])
            ->treeNode(1, 1, null, 'test', '/test/', 1, true)->persist();
        $fullPath = BASER_PLUGINS . 'bc-front/templates/Blog/Blog/default';
        if (!file_exists($fullPath)) {
            mkdir($fullPath, recursive: true);
        }
        $file = new BcFile($fullPath . DS . 'index.php');
        $file->write('html');
        //正常系実行
        $request = $this->getRequest()->withAttribute('currentContent', ContentFactory::get(1));
        $controller = new BlogController($request);
        $blogFrontService = $this->getService(BlogFrontServiceInterface::class);
        $blogContentsService = $this->getService(BlogContentsServiceInterface::class);
        $blogPostsService = $this->getService(BlogPostsServiceInterface::class);

        $controller->index($blogFrontService, $blogContentsService, $blogPostsService);
        $vars = $controller->viewBuilder()->getVars();
        unlink($fullPath . DS . 'index.php');
        $this->assertEquals('description test 1', $vars['blogContent']->description);

        //不要フォルダを削除
        (new BcFolder(BASER_PLUGINS . 'bc-front/templates/Blog'))->delete();

        //異常系実行
        $request = $this->getRequest()->withAttribute('currentContent', null);
        $controller = new BlogController($request);
        $this->expectException(RecordNotFoundException::class);
        $controller->index($blogFrontService, $blogContentsService, $blogPostsService);
    }

    /**
     * test index - RSS の item に RSS に無い要素（convertEntities）を出力しない
     */
    public function test_index_rss()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        ContentFactory::make([
            'id' => 1,
            'url' => '/news/',
            'name' => 'news',
            'site_id' => 1,
            'status' => true,
            'entity_id' => 1,
            'plugin' => 'BcBlog',
            'type' => 'BlogContent',
            'lft' => '1',
            'rght' => '2',
            'layout_template' => 'default',
        ])->persist();
        BlogContentFactory::make(['id' => 1, 'list_direction' => 'DESC', 'template' => 'default'])->persist();
        BlogPostFactory::make([
            'id' => 1,
            'blog_content_id' => 1,
            'no' => 1,
            'user_id' => 1,
            'name' => 'post1',
            'title' => 'post1',
            'posted' => '2023-01-11 12:57:59',
            'status' => true])->persist();

        $this->get('/news/index.rss');
        $this->assertResponseOk();
        $this->assertResponseContains('<item>');
        $this->assertResponseNotContains('convertEntities');
    }

    /**
     * 先頭固定テスト用のデータを準備する
     *
     * @param bool $pinnedPostEnabled
     * @param int $listCount
     * @param array $posts 記事の配列（id, posted, pinned）
     */
    private function setupPinnedData(bool $pinnedPostEnabled, int $listCount, array $posts): void
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        ContentFactory::make([
            'id' => 1,
            'url' => '/news/',
            'name' => 'news',
            'site_id' => 1,
            'status' => true,
            'entity_id' => 1,
            'plugin' => 'BcBlog',
            'type' => 'BlogContent',
            'lft' => '1',
            'rght' => '2',
            'layout_template' => 'default',
        ])->persist();
        BlogContentFactory::make([
            'id' => 1,
            'list_direction' => 'DESC',
            'list_count' => $listCount,
            'feed_count' => 10,
            'template' => 'default',
            'pinned_post_enabled' => $pinnedPostEnabled,
        ])->persist();
        BlogCategoryFactory::make([
            'id' => 1,
            'blog_content_id' => 1,
            'no' => 1,
            'name' => 'release',
            'title' => 'release',
            'status' => 1,
            'lft' => 1,
            'rght' => 2,
        ])->persist();
        foreach ($posts as $post) {
            BlogPostFactory::make([
                'id' => $post['id'],
                'blog_content_id' => 1,
                'blog_category_id' => 1,
                'no' => $post['id'],
                'user_id' => 1,
                'name' => 'post' . $post['id'],
                'title' => 'post' . $post['id'],
                'posted' => $post['posted'],
                'pinned' => $post['pinned'],
                'status' => true,
            ])->persist();
        }
    }

    /**
     * test index - 先頭固定
     */
    public function test_index_usePinned()
    {
        $posts = [
            ['id' => 1, 'posted' => '2023-03-02 00:00:00', 'pinned' => false],
            ['id' => 2, 'posted' => '2023-03-01 00:00:00', 'pinned' => true],
        ];
        $this->setupPinnedData(true, 10, $posts);
        $this->get('/news/');
        $this->assertResponseOk();
        $this->assertEquals([2, 1], array_column($this->_controller->viewBuilder()->getVar('posts')->toArray(), 'id'));

        // RSS
        $this->get('/news/index.rss');
        $this->assertResponseOk();
        $this->assertEquals([2, 1], array_column($this->_controller->viewBuilder()->getVar('posts')->toArray(), 'id'));

        // 機能が無効の場合は固定しない
        $this->getTableLocator()->get('BcBlog.BlogContents')->updateAll(['pinned_post_enabled' => false], ['id' => 1]);
        $this->get('/news/');
        $this->assertEquals([1, 2], array_column($this->_controller->viewBuilder()->getVar('posts')->toArray(), 'id'));
    }

    /**
     * test index - 先頭固定（2ページ目）
     */
    public function test_index_usePinned_page2()
    {
        $posts = [
            ['id' => 1, 'posted' => '2023-03-01 00:00:00', 'pinned' => true],
            ['id' => 2, 'posted' => '2023-03-02 00:00:00', 'pinned' => false],
            ['id' => 3, 'posted' => '2023-03-03 00:00:00', 'pinned' => false],
            ['id' => 4, 'posted' => '2023-03-04 00:00:00', 'pinned' => false],
        ];
        $this->setupPinnedData(true, 2, $posts);
        $this->get('/news/');
        $this->assertResponseOk();
        $page1 = array_column($this->_controller->viewBuilder()->getVar('posts')->toArray(), 'id');
        $this->assertEquals([1, 4], $page1);
        $this->get('/news/?page=2');
        $this->assertResponseOk();
        $page2 = array_column($this->_controller->viewBuilder()->getVar('posts')->toArray(), 'id');
        $this->assertEquals([3, 2], $page2);
        $all = array_merge($page1, $page2);
        sort($all);
        $this->assertEquals([1, 2, 3, 4], $all);
    }

    /**
     * test archives - 先頭固定（category / author / tag / date の各分岐）
     *
     * @dataProvider archivesUsePinnedDataProvider
     */
    public function test_archives_usePinned(string $url)
    {
        $posts = [
            ['id' => 1, 'posted' => '2023-03-02 00:00:00', 'pinned' => false],
            ['id' => 2, 'posted' => '2023-03-01 00:00:00', 'pinned' => true],
        ];
        $this->setupPinnedData(true, 10, $posts);
        // tag 分岐用: 両記事に共通のタグを付ける
        BlogTagFactory::make(['id' => 1, 'name' => 'tag1'])->persist();
        BlogPostBlogTagFactory::make(['id' => 1, 'blog_post_id' => 1, 'blog_tag_id' => 1])->persist();
        BlogPostBlogTagFactory::make(['id' => 2, 'blog_post_id' => 2, 'blog_tag_id' => 1])->persist();

        $this->get($url);
        $this->assertResponseOk();
        $this->assertEquals([2, 1], array_column($this->_controller->viewBuilder()->getVar('posts')->toArray(), 'id'));
        // クエリで上書きできない
        $this->get($url . '?usePinned=0');
        $this->assertResponseOk();
        $this->assertEquals([2, 1], array_column($this->_controller->viewBuilder()->getVar('posts')->toArray(), 'id'));
    }

    public static function archivesUsePinnedDataProvider(): array
    {
        return [
            'category' => ['/news/archives/category/release'],
            'author' => ['/news/archives/author/1'],
            'tag' => ['/news/archives/tag/tag1'],
            'date' => ['/news/archives/date/2023/3'],
        ];
    }

    /**
     * test archives
     */
    public function test_archives()
    {
        //準備
        $this->enableSecurityToken();
        $this->enableCsrfToken();
        $this->loadFixtureScenario(InitAppScenario::class);
        BlogTagFactory::make([[
            'id' => 1,
            'name' => 'tag1',
            'created' => '2022-08-10 18:57:47',
            'modified' => NULL,
        ]])->persist();
        ContentFactory::make([
            'id' => 1,
            'url' => '/news/',
            'site_id' => 1,
            'status' => true,
            'tag_use' => true,
            'entity_id' => 1,
            'plugin' => 'BcBlog',
            'type' => 'BlogContent',
            'lft' => '1',
            'rght' => '2',
            'publish_begin' => '2020-01-27 12:00:00',
            'layout_template' => 'default',
            'publish_end' => '9000-01-27 12:00:00'
        ])->persist();
        BlogPostFactory::make([
            'id' => 1,
            'blog_content_id' => 1,
            'blog_category_id' => 1,
            'no' => 1,
            'user_id' => 1,
            'name' => 'post1',
            'posted' => '2023-01-11 12:57:59',
            'status' => true])->persist();
        BlogContentFactory::make(['id' => 1,
            'tag_use' => true,
            'list_direction' => 'DESC',
            'template' => 'default'
        ])->persist();
        BlogCategoryFactory::make([
            'id' => 1,
            'blog_content_id' => 1,
            'no' => 1,
            'name' => 'release',
            'title' => 'プレスリリース',
            'status' => 1,
            'lft' => 1,
            'rght' => 2,
        ])->persist();
        BlogPostBlogTagFactory::make(['id' => 1, 'blog_post_id' => 1, 'blog_tag_id' => 1])->persist();
        //正常系実行
        //type = 'category'
        $this->get('/news/archives/category/release');
        $this->assertResponseOk();
        $vars = $this->_controller->viewBuilder()->getVars();
        $this->assertEquals('category', $vars['blogArchiveType']);
        $this->assertEquals('release', $vars['blogCategory']->name);
        $this->assertEquals('post1', $vars['posts']->toArray()[0]->name);
        //type = 'author'
        $this->get('/news/archives/author/1');
        $this->assertResponseOk();
        $vars = $this->_controller->viewBuilder()->getVars();
        $this->assertEquals('author', $vars['blogArchiveType']);
        $this->assertEquals('name', $vars['author']->name);
        $this->assertEquals('post1', $vars['posts']->toArray()[0]->name);
        //type = 'tag'
        $this->get('/news/archives/tag/tag1');
        $this->assertResponseOk();
        $vars = $this->_controller->viewBuilder()->getVars();
        $this->assertEquals('tag', $vars['blogArchiveType']);
        $this->assertEquals('tag1', $vars['blogTag']->name);
        $this->assertEquals('post1', $vars['posts']->toArray()[0]->name);
        //type = 'date'
        $this->get('/news/archives/date/2023');
        $vars = $this->_controller->viewBuilder()->getVars();
        $this->assertEquals('yearly', $vars['blogArchiveType']);
        $this->assertEquals('post1', $vars['posts']->toArray()[0]->name);
        // 年月日として解釈できない値は 404
        $this->get('/news/archives/date/2023/' . urlencode("1'"));
        $this->assertResponseCode(404);
        $this->get('/news/archives/date/2023/1/' . urlencode("1'"));
        $this->assertResponseCode(404);
    }

    /**
     * 未認証のフロントアクセスで preview / status により非公開記事が閲覧できないことを検証する
     * （JVN未報告・preview/status 情報漏洩対策）
     */
    public function test_preview_status_disclosure_unauthenticated()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        ContentFactory::make([
            'id' => 1,
            'url' => '/news/',
            'site_id' => 1,
            'status' => true,
            'entity_id' => 1,
            'plugin' => 'BcBlog',
            'type' => 'BlogContent',
            'lft' => 1,
            'rght' => 2,
            'publish_begin' => '2020-01-27 12:00:00',
            'layout_template' => 'default',
            'publish_end' => '9000-01-27 12:00:00'
        ])->persist();
        BlogContentFactory::make(['id' => 1, 'list_direction' => 'DESC', 'template' => 'default'])->persist();
        // 公開記事（no=1）
        BlogPostFactory::make([
            'id' => 1, 'blog_content_id' => 1, 'no' => 1, 'user_id' => 1,
            'name' => 'public-post', 'title' => '公開記事',
            'posted' => '2023-01-11 12:57:59', 'status' => true
        ])->persist();
        // 非公開記事（no=2）
        BlogPostFactory::make([
            'id' => 2, 'blog_content_id' => 1, 'no' => 2, 'user_id' => 1,
            'name' => 'secret-post', 'title' => '非公開記事',
            'posted' => '2023-01-12 12:57:59', 'status' => false
        ])->persist();

        // 未認証で非公開記事を preview 指定しても閲覧できない（404）
        $this->get('/news/archives/2?preview=1');
        $this->assertResponseCode(404);

        // amp; プレフィックスによる正規化（__cleanupQueryParams）を悪用したバイパスも塞ぐ（404）
        $this->get('/news/archives/2?amp;preview=1');
        $this->assertResponseCode(404);

        // 未認証で status=0（非公開のみ列挙）を指定しても非公開記事は返らない
        $this->get('/news/archives/date/2023?status=0');
        $vars = $this->_controller->viewBuilder()->getVars();
        $names = array_map(fn($post) => $post->name, $vars['posts']->toArray());
        $this->assertNotContains('secret-post', $names);
        $this->assertContains('public-post', $names);
    }

    /**
     * test posts
     */
    public function test_posts()
    {
        $this->loadFixtureScenario(MultiSiteBlogPostScenario::class);

        // スラッグが設定されている記事
        $this->get('/news/archives/release');
        $this->assertResponseOk();
        $this->get('/news/archives/3');
        $this->assertRedirect('/news/archives/release');

        // 日本語のスラッグが設定されている記事
        $this->get('/news/archives/' . rawurlencode('日本語スラッグ'));
        $this->assertResponseOk();
        $this->get('/news/archives/4');
        $this->assertRedirect('/news/archives/' . rawurlencode('日本語スラッグ'));

        // スラッグが設定されていない記事
        $this->get('/news/archives/5');
        $this->assertResponseOk();

        // 404
        $this->get('/news/archives/9999');
        $this->assertResponseCode(404);


    }

    /**
     * test tags
     */
    public function test_tags()
    {
        //準備
        $this->enableSecurityToken();
        $this->enableCsrfToken();
        BlogTagFactory::make([[
            'id' => 1,
            'name' => 'tag1',
            'created' => '2022-08-10 18:57:47',
            'modified' => NULL,
        ]])->persist();
        BlogTagFactory::make([[
            'id' => 2,
            'name' => 'tag2',
            'created' => '2022-08-10 18:57:47',
            'modified' => NULL,
        ]])->persist();
        BlogTagFactory::make([[
            'id' => 3,
            'name' => 'tag3',
            'created' => '2022-08-10 18:57:47',
            'modified' => NULL,
        ]])->persist();
        ContentFactory::make([
            'id' => 1,
            'url' => '/index',
            'site_id' => 1,
            'status' => true,
            'entity_id' => 1,
            'plugin' => 'BcBlog',
            'type' => 'BlogContent',
            'lft' => '1',
            'rght' => '2',
            'publish_begin' => '2020-01-27 12:00:00',
            'publish_end' => '9000-01-27 12:00:00'
        ])->persist();
        BlogPostFactory::make([
            'id' => 1,
            'blog_content_id' => 1,
            'no' => 1,
            'status' => true,
            'posted' => '2024-01-03 00:00:00'
        ])->persist();
        BlogContentFactory::make(['id' => 1])->persist();
        ContentFactory::make([
            'id' => 2,
            'url' => '/index',
            'site_id' => 1,
            'status' => true,
            'entity_id' => 2,
            'plugin' => 'BcBlog',
            'type' => 'BlogContent',
            'lft' => '3',
            'rght' => '4',
            'publish_begin' => '2020-01-27 12:00:00',
            'publish_end' => '9000-01-27 12:00:00'
        ])->persist();
        BlogPostFactory::make([
            'id' => 2,
            'blog_content_id' => 2,
            'no' => 2,
            'status' => true,
            'posted' => '2024-01-02 00:00:00'
        ])->persist();
        BlogContentFactory::make(['id' => 2])->persist();
        ContentFactory::make([
            'id' => 3,
            'url' => '/index',
            'site_id' => 1,
            'status' => true,
            'entity_id' => 3,
            'plugin' => 'BcBlog',
            'type' => 'BlogContent',
            'lft' => '5',
            'rght' => '6',
            'publish_begin' => '2020-01-27 12:00:00',
            'publish_end' => '9000-01-27 12:00:00'
        ])->persist();
        BlogPostFactory::make([
            'id' => 3,
            'blog_content_id' => 3,
            'no' => 3,
            'status' => true,
            'posted' => '2024-01-01 00:00:00'
        ])->persist();
        BlogContentFactory::make(['id' => 3])->persist();
        BlogPostBlogTagFactory::make(['id' => 1, 'blog_post_id' => 1, 'blog_tag_id' => 1])->persist();
        BlogPostBlogTagFactory::make(['id' => 2, 'blog_post_id' => 2, 'blog_tag_id' => 1])->persist();
        BlogPostBlogTagFactory::make(['id' => 3, 'blog_post_id' => 3, 'blog_tag_id' => 2])->persist();
        //正常系実行
        $this->get('/bc-blog/blog/tags/tag1');
        $this->assertResponseSuccess();
        $vars = $this->_controller->viewBuilder()->getVars();
        $this->assertEquals('tag1', $vars['tag']);
        $postIds = array_map(fn($post) => $post->id, $vars['posts']->toArray());
        sort($postIds);
        $this->assertSame([1, 2], $postIds);
    }

    /**
     * test ajax_add_comment
     */
    public function test_ajax_add_comment()
    {
        //準備
        $this->enableSecurityToken();
        $this->enableCsrfToken();
        $this->loadFixtureScenario(InitAppScenario::class);
        SiteConfigFactory::make(['name' => 'email', 'value' => 'foo@example.com'])->persist();
        SiteConfigFactory::make(['name' => 'formal_name', 'value' => 'test'])->persist();
        BlogContentFactory::make(['id' => 1,
            'template' => 'default',
            'auth_captcha' => false,
            'description' => 'description test 1'])->persist();
        BlogPostFactory::make(['id' => '1', 'blog_content_id' => '1', 'title' => 'blog post'])->persist();
        ContentFactory::make(['plugin' => 'BcBlog',
            'status' => true,
            'lft' => 1,
            'rght' => 2,
            'type' => 'BlogContent'])
            ->treeNode(1, 1, null, 'test', '/test/', 1, true)->persist();
        //正常系実行
        $this->post('/bc-blog/blog/ajax_add_comment',
            [
                'blog_content_id' => 1,
                'blog_post_id' => 1,
                'name'=>'name test',
                'email'=>'test@gmail.com',
                'auth_captcha' => '1',
                'message'=>'message test'
            ]);
        $this->assertResponseOk();
        $blogComment = BlogCommentFactory::get(1);
        $this->assertEquals('name test', $blogComment->name);
        $this->assertEquals('message test', $blogComment->message);
        //異常系実行
        $this->post('/bc-blog/blog/ajax_add_comment',
            [
                'blog_content_id' => 111,
                'blog_post_id' => 111,
                'name'=>'name test',
                'email'=>'test@gmail.com',
                'auth_captcha' => '1',
                'message'=>'message test'
            ]);
        $this->assertResponseCode(404);
        // 未指定・数字以外の ID は 400
        foreach ([['blog_post_id' => 1], ['blog_content_id' => "1'", 'blog_post_id' => 1], ['blog_content_id' => 1, 'blog_post_id' => 'abc']] as $data) {
            $this->post('/bc-blog/blog/ajax_add_comment', array_merge($data, [
                'name' => 'name test',
                'email' => 'test@gmail.com',
                'message' => 'message test'
            ]));
            $this->assertResponseCode(400);
        }

        // 画像認証ありのブログで、画像認証の値が未指定や文字列以外の場合は 500 ではなく 400
        $this->getTableLocator()->get('BcBlog.BlogContents')->updateAll(['auth_captcha' => true], ['id' => 1]);
        foreach ([[], ['captcha_id' => 'abc'], ['captcha_id' => ['abc'], 'auth_captcha' => 'abc']] as $data) {
            $this->post('/bc-blog/blog/ajax_add_comment', array_merge($data, [
                'blog_content_id' => 1,
                'blog_post_id' => 1,
                'name' => 'name test',
                'email' => 'test@gmail.com',
                'message' => 'message test'
            ]));
            $this->assertResponseCode(400);
            $this->assertResponseContains(json_encode('画像の文字が間違っています。再度入力してください。'));
        }
    }

    /**
     * test captcha
     */
    public function test_captcha()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        ContentFactory::make(['url' => '/news/', 'site_id' => 1, 'entity_id' => 1, 'plugin' => 'BcBlog', 'type' => 'BlogContent',])->persist();

        ob_start();
        $this->get('/news/captcha/abc');
        $this->assertNotNull(ob_get_clean());
    }


    /**
     * test archives / tags - 未認証の nested contain によるSQLインジェクションが中和される
     * (GHSA-ch8f-q957-r9xm)
     *
     * 公開フロントルートで contain[BlogTags][conditions][] に生SQLを注入しても、
     * ORM内部構造キーが除去されるため注入が効かず、通常どおり公開記事一覧が
     * 返る（500やDBエラーにならない）ことを検証する。
     *
     * @return void
     */
    public function test_front_routes_neutralize_contain_injection()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        BlogTagFactory::make(['id' => 1, 'name' => 'tag1', 'created' => '2022-08-10 18:57:47', 'modified' => null])->persist();
        ContentFactory::make(['id' => 1, 'url' => '/news/', 'site_id' => 1, 'status' => true,
            'tag_use' => true, 'entity_id' => 1, 'plugin' => 'BcBlog', 'type' => 'BlogContent',
            'lft' => 1, 'rght' => 2, 'publish_begin' => '2020-01-27 12:00:00',
            'layout_template' => 'default', 'publish_end' => '9000-01-27 12:00:00'])->persist();
        BlogContentFactory::make(['id' => 1, 'tag_use' => true, 'list_direction' => 'DESC', 'template' => 'default'])->persist();
        BlogCategoryFactory::make(['id' => 1, 'blog_content_id' => 1, 'no' => 1, 'name' => 'release',
            'title' => 'PR', 'status' => 1, 'lft' => 1, 'rght' => 2])->persist();
        BlogPostFactory::make(['id' => 1, 'blog_content_id' => 1, 'blog_category_id' => 1, 'no' => 1,
            'user_id' => 1, 'name' => 'public-post', 'title' => 'PUBLIC-POST',
            'posted' => '2023-01-11 12:57:59', 'status' => true])->persist();
        BlogPostBlogTagFactory::make(['id' => 1, 'blog_post_id' => 1, 'blog_tag_id' => 1])->persist();

        // 注入が WHERE 句に到達すると未知の識別子で SQL エラー(1054)となり 500 になる payload。
        // ORM構造キーが除去されれば無視され、通常どおり 200 で描画される。
        $inject = 'contain[BlogTags][conditions][]=' . rawurlencode('bc_sqli_probe_zzz = 1');

        // archives type=tag
        $this->get('/news/archives/tag/tag1?' . $inject);
        $this->assertResponseOk();
        $vars = $this->_controller->viewBuilder()->getVars();
        $this->assertArrayHasKey('posts', $vars);

        // archives type=category
        $this->get('/news/archives/category/release?' . $inject);
        $this->assertResponseOk();

        // tags アクション
        $this->get('/bc-blog/blog/tags/tag1?' . $inject);
        $this->assertResponseOk();
    }

}
