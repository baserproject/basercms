<?php
declare(strict_types=1);
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.0.7
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcMcp\Test\TestCase\Mcp\BcBlog;

use BaserCore\Test\Factory\ContentFactory;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcFolder;
use BcBlog\Test\Factory\BlogCategoryFactory;
use BcBlog\Test\Factory\BlogCommentFactory;
use BcBlog\Test\Factory\BlogContentFactory;
use BcBlog\Test\Factory\BlogPostFactory;
use BcBlog\Test\Scenario\BlogContentScenario;
use BcBlog\Test\Scenario\BlogPostsAdminServiceScenario;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use BcMcp\Mcp\BcBlog\BlogPostsTool;
use BcMcp\Mcp\McpContext;

/**
 * BlogPostsToolTest
 */
class BlogPostsToolTest extends BcTestCase
{
    use ScenarioAwareTrait;

    /**
     * Test subject
     *
     * @var \BcMcp\Mcp\BcBlog\BlogPostsTool
     */
    protected $BlogPostsTool;

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->BlogPostsTool = new BlogPostsTool();
    }

    /**
     * Tear down
     */
    public function tearDown(): void
    {
        unset($this->BlogPostsTool);
        parent::tearDown();
    }

    /**
     * test BlogPostsTool instantiation
     */
    public function testInstantiation()
    {
        $this->assertInstanceOf(BlogPostsTool::class, $this->BlogPostsTool);
    }

    /**
     * test addBlogPost
     */
    public function testAddBlogPost()
    {
        // テストデータが無い環境でも、メソッドが存在することを確認
        $this->assertTrue(method_exists($this->BlogPostsTool, 'addBlogPost'));

        // エラーの場合でも結果が配列で返されることを確認
        $result = $this->BlogPostsTool->addBlogPost(
            'テストブログ記事',
            'これはテスト用のブログ記事です。',
            'news',
            null,
            'test@example.com'
        );

        $this->assertIsArray($result);
        // ブログ記事が追加されたかどうかの確認
        // エラーが発生した場合はcontentキーにエラーメッセージが含まれる
        if (isset($result['content']) && is_string($result['content'])) {
            // エラーケース
            $this->assertIsString($result['content']);
        } else {
            // 成功ケース
            $this->assertArrayHasKey('id', $result);
        }
    }

    /**
     * test getBlogPosts
     */
    public function testGetBlogPosts()
    {
        BlogPostFactory::make([
            'id' => 1,
        ])->persist();
        $result = $this->BlogPostsTool->getBlogPosts(1);

        $this->assertArrayHasKey('pagination', $result);
        $this->assertArrayHasKey('data', $result);
        $this->assertIsArray($result['data']);
    }

    /**
     * test getBlogPosts with keyword search
     */
    public function testGetBlogPostsWithKeyword()
    {
        // テスト用のブログ記事を作成
        BlogPostFactory::make([
            'id' => 1,
            'title' => 'テストブログ記事',
            'detail' => 'これはテスト用の詳細です。',
            'content' => 'テスト用の概要内容です。',
            'blog_content_id' => 1,
            'status' => 1,
            'posted' => '2023-01-01 00:00:00'
        ])->persist();

        BlogPostFactory::make([
            'id' => 2,
            'title' => '別の記事',
            'detail' => '別の内容です。',
            'content' => '別の概要です。',
            'blog_content_id' => 1,
            'status' => 1,
            'posted' => '2023-01-02 00:00:00'
        ])->persist();

        BlogPostFactory::make([
            'id' => 3,
            'title' => 'サンプル記事',
            'detail' => 'テストという単語が含まれる詳細です。',
            'content' => 'サンプル概要です。',
            'blog_content_id' => 1,
            'status' => 1,
            'posted' => '2023-01-03 00:00:00'
        ])->persist();

        // キーワード検索のテスト（"テスト"で検索）
        $result = $this->BlogPostsTool->getBlogPosts(1, 'テスト');

        $this->assertArrayHasKey('data', $result);
        $this->assertArrayHasKey('pagination', $result);

        // キーワードに一致する記事が取得されることを確認
        // "テスト"という単語がタイトルまたは詳細に含まれる記事が検索される
        $this->assertGreaterThan(0, count($result['data']));

        // 検索結果の構造を確認
        if (count($result['data']) > 0) {
            $firstPost = $result['data'][0];
            $this->assertArrayHasKey('id', $firstPost);
            $this->assertArrayHasKey('title', $firstPost);
            $this->assertArrayHasKey('detail', $firstPost);
        }
    }

    /**
     * test getBlogPosts with keyword search no results
     */
    public function testGetBlogPostsWithKeywordNoResults()
    {
        // テスト用のブログ記事を作成
        BlogPostFactory::make([
            'id' => 1,
            'title' => 'サンプル記事',
            'detail' => 'サンプルの詳細です。',
            'content' => 'サンプル概要です。',
            'blog_content_id' => 1,
            'status' => 1,
            'posted' => '2023-01-01 00:00:00'
        ])->persist();

        // 存在しないキーワードで検索
        $result = $this->BlogPostsTool->getBlogPosts(1, '存在しないキーワード');

        $this->assertArrayHasKey('data', $result);
        $this->assertArrayHasKey('pagination', $result);

        // 検索結果が0件であることを確認
        $this->assertEquals(0, count($result['data']));
    }

    /**
     * test getBlogPosts with empty keyword
     */
    public function testGetBlogPostsWithEmptyKeyword()
    {
        // テスト用のブログ記事を作成
        BlogPostFactory::make([
            'id' => 1,
            'title' => 'テスト記事',
            'detail' => 'テストの詳細です。',
            'blog_content_id' => 1,
            'status' => 1,
            'posted' => '2023-01-01 00:00:00'
        ])->persist();

        // 空のキーワードで検索（すべての記事が取得される）
        $result = $this->BlogPostsTool->getBlogPosts(1, '');

        $this->assertArrayHasKey('data', $result);
        $this->assertArrayHasKey('pagination', $result);
        $this->assertArrayHasKey('data', $result);

        // 記事が取得されることを確認
        $this->assertGreaterThan(0, count($result['data']));
    }

    /**
     * test getBlogPosts with limit parameter
     */
    public function testGetBlogPostsWithLimit()
    {
        // 5つのテスト記事を作成
        for($i = 1; $i <= 5; $i++) {
            BlogPostFactory::make([
                'id' => $i,
                'title' => "テスト記事 {$i}",
                'detail' => "テスト記事 {$i} の詳細です。",
                'content' => "テスト記事 {$i} の概要です。",
                'blog_content_id' => 1,
                'status' => 1,
                'posted' => "2023-01-0{$i} 00:00:00"
            ])->persist();
        }

        // limit = 3 でテスト
        $result = $this->BlogPostsTool->getBlogPosts(1, null, null, 3, 1);

        $this->assertArrayHasKey('data', $result);
        $this->assertArrayHasKey('pagination', $result);

        // limitが正しく適用されていることを確認
        $this->assertLessThanOrEqual(3, count($result['data']));
        $this->assertEquals(3, $result['pagination']['limit']);
    }

    /**
     * test getBlogPosts with page parameter
     */
    public function testGetBlogPostsWithPage()
    {
        // 10個のテスト記事を作成
        for($i = 1; $i <= 10; $i++) {
            BlogPostFactory::make([
                'id' => $i,
                'title' => "ページテスト記事 {$i}",
                'detail' => "ページテスト記事 {$i} の詳細です。",
                'content' => "ページテスト記事 {$i} の概要です。",
                'blog_content_id' => 1,
                'status' => 1,
                'posted' => sprintf("2023-01-%02d 00:00:00", $i)
            ])->persist();
        }

        // 1ページ目（limit=3）
        $result1 = $this->BlogPostsTool->getBlogPosts(1, null, null, 3, 1);

        $this->assertArrayHasKey('data', $result1);
        $this->assertArrayHasKey('pagination', $result1);
        $this->assertArrayHasKey('data', $result1);
        $this->assertArrayHasKey('pagination', $result1);

        $this->assertEquals(1, $result1['pagination']['page']);
        $this->assertEquals(3, $result1['pagination']['limit']);
        $this->assertLessThanOrEqual(3, count($result1['data']));

        // 2ページ目（limit=3）
        $result2 = $this->BlogPostsTool->getBlogPosts(1, null, null, 3, 2);

        $this->assertArrayHasKey('data', $result2);
        $this->assertArrayHasKey('pagination', $result2);
        $this->assertArrayHasKey('data', $result2);
        $this->assertArrayHasKey('pagination', $result2);

        $this->assertEquals(2, $result2['pagination']['page']);
        $this->assertEquals(3, $result2['pagination']['limit']);
        $this->assertLessThanOrEqual(3, count($result2['data']));

        // 1ページ目と2ページ目で異なる記事が取得されることを確認
        if (count($result1['data']) > 0 && count($result2['data']) > 0) {
            $firstPageIds = array_column($result1['data'], 'id');
            $secondPageIds = array_column($result2['data'], 'id');

            // 1ページ目と2ページ目のIDに重複がないことを確認
            $intersection = array_intersect($firstPageIds, $secondPageIds);
            $this->assertEmpty($intersection, '1ページ目と2ページ目で同じ記事が重複して取得されています');
        }
    }

    /**
     * test getBlogPosts with limit and page combination
     */
    public function testGetBlogPostsWithLimitAndPage()
    {
        // 8個のテスト記事を作成
        for($i = 1; $i <= 8; $i++) {
            BlogPostFactory::make([
                'id' => $i,
                'title' => "組み合わせテスト記事 {$i}",
                'detail' => "組み合わせテスト記事 {$i} の詳細です。",
                'content' => "組み合わせテスト記事 {$i} の概要です。",
                'blog_content_id' => 1,
                'status' => 1,
                'posted' => sprintf("2023-01-%02d 00:00:00", $i)
            ])->persist();
        }

        // limit=2, page=3 のテスト（5〜6番目の記事が取得される想定）
        $result = $this->BlogPostsTool->getBlogPosts(1, null, null, 2, 3);

        $this->assertArrayHasKey('data', $result);
        $this->assertArrayHasKey('pagination', $result);
        $this->assertArrayHasKey('data', $result);
        $this->assertArrayHasKey('pagination', $result);

        // パラメータが正しく設定されていることを確認
        $this->assertEquals(3, $result['pagination']['page']);
        $this->assertEquals(2, $result['pagination']['limit']);
        $this->assertLessThanOrEqual(2, count($result['data']));
    }

    /**
     * test getBlogPosts with invalid page number
     */
    public function testGetBlogPostsWithInvalidPageNumber()
    {
        // 2個のテスト記事を作成
        BlogPostFactory::make([
            'id' => 1,
            'title' => '無効ページテスト記事1',
            'detail' => '無効ページテスト記事1の詳細です。',
            'blog_content_id' => 1,
            'status' => 1,
            'posted' => '2023-01-01 00:00:00'
        ])->persist();

        BlogPostFactory::make([
            'id' => 2,
            'title' => '無効ページテスト記事2',
            'detail' => '無効ページテスト記事2の詳細です。',
            'blog_content_id' => 1,
            'status' => 1,
            'posted' => '2023-01-02 00:00:00'
        ])->persist();

        // 存在しないページ番号（page=10）でテスト
        $result = $this->BlogPostsTool->getBlogPosts(1, null, null, 10, 10);

        $this->assertArrayHasKey('data', $result);
        $this->assertArrayHasKey('pagination', $result);
        $this->assertArrayHasKey('data', $result);

        // 存在しないページの場合、データが空であることを確認
        $this->assertEquals(0, count($result['data']));
    }

    /**
     * test getBlogPost
     */
    public function testGetBlogPost()
    {
        $this->loadFixtureScenario(BlogPostsAdminServiceScenario::class);
        $result = $this->BlogPostsTool->getBlogPost(1);

        $this->assertArrayHasKey('id', $result);
        $this->assertEquals(1, $result['id']);
    }

    /**
     * test editBlogPost
     */
    public function testEditBlogPost()
    {
        $this->loadFixtureScenario(BlogPostsAdminServiceScenario::class);
        $result = $this->BlogPostsTool->editBlogPost(
            1,
            '更新されたタイトル',
            '更新された詳細',
            null,
            null,
            null,
            null
        );

        $this->assertArrayHasKey('title', $result);
        $this->assertEquals('更新されたタイトル', $result['title']);
        $this->assertEquals('更新された詳細', $result['detail']);
    }

    /**
     * test editBlogPost - システム管理者以外は他のユーザーを投稿者に変更できないこと
     */
    public function testEditBlogPostCannotChangeAuthorToOtherUser()
    {
        $this->loadFixtureScenario(BlogPostsAdminServiceScenario::class);
        UserFactory::make(['id' => 2, 'name' => 'operator', 'email' => 'operator@example.com', 'status' => true])->persist();
        UsersUserGroupFactory::make(['user_id' => 2, 'user_group_id' => 2])->persist();
        UserFactory::make(['id' => 3, 'name' => 'other', 'email' => 'other@example.com', 'status' => true])->persist();
        // 元の投稿者は乱数で決まり、変更先と同じ ID になることがあるため固定する
        TableRegistry::getTableLocator()->get('BcBlog.BlogPosts')->updateAll(['user_id' => 1], ['id' => 1]);
        McpContext::setLoginUserId(2);
        try {
            $result = $this->BlogPostsTool->editBlogPost(1, email: 'other@example.com');
            $this->assertArrayNotHasKey('id', $result);
            $this->assertEquals(1, BlogPostFactory::get(1)->user_id);
        } finally {
            McpContext::clear();
        }
    }

    /**
     * test deleteBlogPost
     */
    public function testDeleteBlogPost()
    {
        $this->loadFixtureScenario(BlogPostsAdminServiceScenario::class);
        $result = $this->BlogPostsTool->deleteBlogPost(1);

        $this->assertArrayHasKey('message', $result);
    }

    /**
     * test getBlogCategoryId
     */
    public function testGetBlogCategoryId()
    {
        BlogCategoryFactory::make([
            'name' => 'プログラム',
            'blog_content_id' => 1,
        ])->persist();
        $categoryId = $this->execPrivateMethod($this->BlogPostsTool, 'getBlogCategoryId', ['プログラム', 1]);

        $this->assertIsInt($categoryId);
        $this->assertGreaterThan(0, $categoryId);
    }

    /**
     * test getBlogContentId
     */
    public function testGetBlogContentId()
    {
        $this->loadFixtureScenario(BlogContentScenario::class,
            1, // id
            1,
            null,
            'test-blog',
            'test-blog-url',
        );
        $contentId = $this->execPrivateMethod($this->BlogPostsTool, 'getBlogContentId', ['test-blog']);

        $this->assertIsInt($contentId);
        $this->assertGreaterThan(0, $contentId);
    }

    /**
     * test processFileUpload with base64 data
     */
    public function testProcessFileUploadWithBase64()
    {
        // 小さなPNG画像のbase64データ（2x2ピクセルの赤いPNG）
        $base64Data = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAYAAABytg0kAAAAFElEQVQIHWP8//8/AzYwOjr6PxQAAP//DyGg5r8AAAAASUVORK5CYII=';

        $result = $this->execPrivateMethod($this->BlogPostsTool, 'processFileUpload', [$base64Data]);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('name', $result);
        $this->assertArrayHasKey('type', $result);
        $this->assertArrayHasKey('tmp_name', $result);
        $this->assertArrayHasKey('error', $result);
        $this->assertArrayHasKey('size', $result);
        $this->assertArrayHasKey('ext', $result);

        $this->assertEquals('image/png', $result['type']);
        $this->assertEquals('png', $result['ext']);
        $this->assertEquals(UPLOAD_ERR_OK, $result['error']);

        // 一時ファイルがちゃんと作成されているかチェック
        $this->assertTrue(file_exists($result['tmp_name']));

        // クリーンアップ
        if (file_exists($result['tmp_name'])) {
            unlink($result['tmp_name']);
        }
    }

    /**
     * test processFileUpload with URL
     */
    public function testProcessFileUploadWithUrl()
    {
        $url = 'https://example.com/image.jpg';

        $result = $this->execPrivateMethod($this->BlogPostsTool, 'processFileUpload', [$url]);

        // URLの場合はダウンロードに失敗してfalseが返される（example.comは存在しない画像）
        $this->assertFalse($result);
    }

    /**
     * test processFileUpload with invalid base64 data
     */
    public function testProcessFileUploadWithInvalidBase64()
    {
        // より確実に無効になるbase64データ
        $invalidBase64 = 'invalid_format_data';
        $result = $this->execPrivateMethod($this->BlogPostsTool, 'processFileUpload', [$invalidBase64]);
        // 無効なフォーマットの場合はfalseが返される
        $this->assertFalse($result);
    }

    /**
     * test processUrlFile with invalid URL
     */
    public function testProcessUrlFileWithInvalidUrl()
    {
        $invalidUrl = 'not_a_url';

        try {
            $this->execPrivateMethod($this->BlogPostsTool, 'processUrlFile', [$invalidUrl]);
            $this->fail('例外が投げられるべきです');
        } catch (\Exception $e) {
            $this->assertStringContainsString('不正なURL形式です', $e->getMessage());
        }
    }

    /**
     * test processUrlFile with non-HTTP URL
     */
    public function testProcessUrlFileWithNonHttpUrl()
    {
        $ftpUrl = 'ftp://example.com/file.jpg';

        try {
            $this->execPrivateMethod($this->BlogPostsTool, 'processUrlFile', [$ftpUrl]);
            $this->fail('例外が投げられるべきです');
        } catch (\Exception $e) {
            $this->assertStringContainsString('HTTPまたはHTTPSのURLのみサポートされています', $e->getMessage());
        }
    }

    /**
     * test processBase64File with invalid base64 format
     */
    public function testProcessBase64FileWithInvalidFormat()
    {
        // 正しくないdata:URLフォーマット
        $invalidBase64 = 'data:image/png;base64,not_valid_base64!!!';

        try {
            $this->execPrivateMethod($this->BlogPostsTool, 'processBase64File', [$invalidBase64]);
            $this->fail('例外が投げられるべきです');
        } catch (\Exception $e) {
            $this->assertStringContainsString('base64デコードに失敗しました', $e->getMessage());
        }
    }

    /**
     * test addBlogPost with base64 eyeCatch
     */
    public function testAddBlogPostWithBase64EyeCatch()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        ContentFactory::make([
            'name' => 'news',
            'type' => 'BlogContent',
            'plugin' => 'BcBlog',
            'site_id' => 1,
            'entity_id' => 1000,
        ])->persist();
        // BlogContentのテストデータを作成
        BlogContentFactory::make([
            'id' => 1000,
            'description' => 'ニュースブログ',
            'template' => 'default',
            'list_count' => 10,
            'list_direction' => 'DESC',
            'feed_count' => 10,
            'tag_use' => false,
            'comment_use' => false,
            'comment_approve' => false,
            'widget_area' => null,
            'eye_catch_size_thumb_width' => 150,
            'eye_catch_size_thumb_height' => 150,
            'eye_catch_size_mobile_thumb_width' => 100,
            'eye_catch_size_mobile_thumb_height' => 100,
            'use_content' => true,
        ])->persist();

        // 2x2ピクセルの小さなPNG画像のbase64データ（テスト済み）
        $base64Data = $this->eyeCatchBase64();

        $result = $this->BlogPostsTool->addBlogPost(
            'テストブログ記事（アイキャッチ付き）',
            'これはアイキャッチ画像付きのテスト記事です。',
            'news', // blogContent
            null, // name
            'これは概要です。', // content
            null, // category
            null, // email
            0,    // status
            '2025/01/01 00:00:00', // posted
            null, // publishBegin
            null, // publishEnd
            $base64Data, // eyeCatch,
            1
        );

        $this->assertIsArray($result);

        // エラーが発生しないことを明確にテスト

        // 成功時のレスポンス内容をテスト
        $this->assertArrayHasKey('title', $result);
        $this->assertEquals('テストブログ記事（アイキャッチ付き）', $result['title']);
        $filePath = WWW_ROOT . 'files' . DS . 'blog' . DS . '1000' . DS . 'blog_posts' . DS . $result['eye_catch'];
        $this->assertFileExists($filePath);
        (new BcFolder())->delete(WWW_ROOT . 'files' . DS . 'blog' . DS . '1000');
    }

    public function testAddBlogPostWithUrlEyeCatch()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        ContentFactory::make([
            'name' => 'news',
            'type' => 'BlogContent',
            'plugin' => 'BcBlog',
            'site_id' => 1,
            'entity_id' => 1000,
        ])->persist();
        // BlogContentのテストデータを作成
        BlogContentFactory::make([
            'id' => 1000,
            'description' => 'ニュースブログ',
            'template' => 'default',
            'list_count' => 10,
            'list_direction' => 'DESC',
            'feed_count' => 10,
            'tag_use' => false,
            'comment_use' => false,
            'comment_approve' => false,
            'widget_area' => null,
            'eye_catch_size_thumb_width' => 150,
            'eye_catch_size_thumb_height' => 150,
            'eye_catch_size_mobile_thumb_width' => 100,
            'eye_catch_size_mobile_thumb_height' => 100,
            'use_content' => true,
        ])->persist();

        $result = $this->BlogPostsTool->addBlogPost(
            'テストブログ記事（アイキャッチ付き）',
            'これはアイキャッチ画像付きのテスト記事です。',
            'news', // blogContent
            null, // name
            'これは概要です。', // content
            null, // category
            null, // email
            0,    // status
            null, // posted
            null, // publishBegin
            null, // publishEnd
            'https://basercms.net/img/basercms_logo.png', // eyeCatch,
            1
        );

        $this->assertIsArray($result);

        // エラーが発生しないことを明確にテスト

        // 成功時のレスポンス内容をテスト
        $this->assertArrayHasKey('title', $result);
        $this->assertEquals('テストブログ記事（アイキャッチ付き）', $result['title']);
        $this->assertTrue(isset($result['eye_catch']));
        $filePath = WWW_ROOT . 'files' . DS . 'blog' . DS . '1000' . DS . 'blog_posts' . DS . $result['eye_catch'];
        $this->assertFileExists($filePath);
        (new BcFolder())->delete(WWW_ROOT . 'files' . DS . 'blog' . DS . '1000');
    }

    /**
     * テスト用のアイキャッチ画像（PNG）を data: URI で返す
     *
     * @return string
     */
    private function eyeCatchBase64(): string
    {
        return 'data:image/png;base64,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';
    }

    /**
     * eye_catch を明示的に設定したブログ記事（ID:1）を用意する
     *
     * BlogPostsAdminServiceScenario と同等の前提データを、eye_catch 付きで
     * 直接構築する（同シナリオはeye_catchを指定できないため）。
     *
     * @param string $eyeCatch 既存のアイキャッチファイル名
     */
    private function makeBlogPostWithEyeCatch(string $eyeCatch): void
    {
        ContentFactory::make([
            'id' => 100,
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
            'eye_catch' => $eyeCatch
        ])->persist();
        BlogContentFactory::make(['id' => 1])->persist();
    }

    /**
     * editBlogPost に不正な形式（素のファイル名）の eyeCatch を渡した場合、
     * 既存のアイキャッチ画像を黙って削除せず、エラー応答を返すことを確認するテスト
     *
     * 変更前は isFileUploadable() が拡張子付き文字列も許容していたが、
     * チャンクアップロード廃止に伴い false を返すようになった結果、
     * else 分岐（空文字列＝削除）に落ちて既存画像が消えてしまう回帰があった。
     */
    public function testEditBlogPostWithInvalidEyeCatchDoesNotDeleteExisting()
    {
        $this->makeBlogPostWithEyeCatch('existing.jpg');

        $result = $this->BlogPostsTool->editBlogPost(
            1,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            'photo.jpg' // eyeCatch（素のファイル名。アップロード可能な形式ではない）
        );

        // エラー応答であることを確認（成功レスポンスにはtitleキーが含まれる）
        $this->assertArrayHasKey('content', $result);
        $this->assertArrayNotHasKey('title', $result);

        // 既存のアイキャッチが削除されずに残っていることをDB側で確認
        $entity = $this->BlogPostsTool->getBlogPost(1);
        $this->assertEquals('existing.jpg', $entity['eye_catch']);
    }

    /**
     * editBlogPost に空文字列の eyeCatch を渡した場合は、
     * 従来どおりアイキャッチが削除されることを確認するテスト
     */
    public function testEditBlogPostWithEmptyEyeCatchRemovesExisting()
    {
        $this->makeBlogPostWithEyeCatch('existing.jpg');

        $result = $this->BlogPostsTool->editBlogPost(
            1,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            '' // eyeCatch（空文字列）
        );

        $this->assertArrayHasKey('title', $result);
        $this->assertNull($result['eye_catch']);
    }

    /**
     * editBlogPost に正当な data: URI を渡した場合、アイキャッチが差し替わることを
     * 確認するテスト
     *
     * eyeCatch の分岐は「未指定＝変更しない」「空文字列＝削除」「不正値＝エラー」
     * 「アップロード失敗＝エラー」と成功の5経路がある。異常系にテストを足した際、
     * 主経路である成功だけが未検証だったため、条件を書き換えて正当な値まで
     * 弾いてしまっても気づけない状態だった。
     */
    public function testEditBlogPostWithValidEyeCatchReplacesExisting()
    {
        $this->makeBlogPostWithEyeCatch('existing.jpg');

        $result = $this->BlogPostsTool->editBlogPost(
            1,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            $this->eyeCatchBase64() // eyeCatch（正当な data: URI）
        );

        // 成功レスポンスであることを確認（エラー応答には title が含まれない）
        $this->assertArrayHasKey('title', $result);

        // 元のファイル名から差し替わっていることを確認
        $this->assertNotEmpty($result['eye_catch']);
        $this->assertNotEquals('existing.jpg', $result['eye_catch']);

        // 実ファイルが生成されていることを確認
        $filePath = WWW_ROOT . 'files' . DS . 'blog' . DS . '1' . DS . 'blog_posts' . DS . $result['eye_catch'];
        $this->assertFileExists($filePath);
        (new BcFolder())->delete(WWW_ROOT . 'files' . DS . 'blog' . DS . '1');
    }

    /**
     * editBlogPost に、形式は正しいがダウンロードに失敗するURLを渡した場合、
     * 無言で「編集成功」にはならず、エラー応答が返ることを確認するテスト
     *
     * processFileUpload() が false を返すケース（到達不能なURL等）で、
     * $data['eye_catch'] が未設定のまま処理が継続していた回帰の再発防止。
     */
    public function testEditBlogPostWithUnreachableEyeCatchUrlReturnsError()
    {
        $this->makeBlogPostWithEyeCatch('existing.jpg');

        $result = $this->BlogPostsTool->editBlogPost(
            1,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            'https://example.com/image.jpg' // 到達不能（ダウンロード失敗）なURL
        );

        $this->assertArrayHasKey('content', $result);
        $this->assertArrayNotHasKey('title', $result);

        // 既存のアイキャッチも変更されていないことを確認
        $entity = $this->BlogPostsTool->getBlogPost(1);
        $this->assertEquals('existing.jpg', $entity['eye_catch']);
    }

    /**
     * addBlogPost に、形式は正しいがダウンロードに失敗するURLを渡した場合、
     * 無言で「登録成功」にはならず、エラー応答が返ることを確認するテスト
     */
    public function testAddBlogPostWithUnreachableEyeCatchUrlReturnsError()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        ContentFactory::make([
            'name' => 'news',
            'type' => 'BlogContent',
            'plugin' => 'BcBlog',
            'site_id' => 1,
            'entity_id' => 1000,
        ])->persist();
        BlogContentFactory::make(['id' => 1000, 'name' => 'news'])->persist();

        $result = $this->BlogPostsTool->addBlogPost(
            'アイキャッチURLダウンロード失敗テスト',
            '詳細',
            'news',
            null,
            null,
            null,
            null,
            0,
            null,
            null,
            null,
            'https://example.com/image.jpg', // 到達不能（ダウンロード失敗）なURL
            1
        );

        $this->assertArrayHasKey('content', $result);
        $this->assertArrayNotHasKey('title', $result);
        $this->assertStringContainsString('アイキャッチ画像', $result['content']);
    }

    /**
     * test addBlogPost カテゴリの指定
     */
    public function testAddBlogPostCategory()
    {
        $this->loadCategories();
        $add = fn(?string $category) => $this->BlogPostsTool->addBlogPost(
            title: 'カテゴリテスト', detail: '詳細', blogContent: 'news', category: $category, loginUserId: 1
        );

        // 省略した場合と空文字の場合は、カテゴリなし
        $this->assertNull($add(null)['blog_category_id']);
        $this->assertNull($add('')['blog_category_id']);
        // 識別名でも表示名でも、完全に一致するカテゴリだけが対象
        $this->assertEquals(102, $add('release')['blog_category_id']);
        $this->assertEquals(101, $add('プレスリリース')['blog_category_id']);

        // 見つからない場合と、1つに決まらない場合は、記事を追加しない
        $blogPosts = $this->getTableLocator()->get('BcBlog.BlogPosts');
        $count = $blogPosts->find()->count();
        // rel は部分一致、other は別のブログのカテゴリ
        foreach(['rel', 'other', '%'] as $category) {
            $this->assertStringContainsString('見つかりません', $add($category)['content']);
        }
        $this->assertStringContainsString('複数あります', $add('重複')['content']);
        $this->assertEquals($count, $blogPosts->find()->count());
    }

    /**
     * test editBlogPost カテゴリの指定
     */
    public function testEditBlogPostCategory()
    {
        $this->loadCategories();
        BlogPostFactory::make(['id' => 1, 'blog_content_id' => 1000, 'blog_category_id' => 102, 'user_id' => 1])->persist();
        $edit = fn(?string $category) => $this->BlogPostsTool->editBlogPost(
            id: 1, title: '変更後', category: $category, loginUserId: 1
        );
        $getCategoryId = fn() => $this->getTableLocator()->get('BcBlog.BlogPosts')->get(1)->blog_category_id;

        // 省略した場合は変更しない
        $edit(null);
        $this->assertEquals(102, $getCategoryId());
        // 見つからない場合はエラーになり、付いているカテゴリを外さない
        $this->assertStringContainsString('見つかりません', $edit('nothing')['content']);
        $this->assertEquals(102, $getCategoryId());
        $edit('press-release');
        $this->assertEquals(101, $getCategoryId());
        // 空文字でカテゴリなしにする
        $edit('');
        $this->assertNull($getCategoryId());
    }

    /**
     * test getAuthorId メールアドレスが完全に一致するユーザーだけを投稿者にする
     */
    public function testGetAuthorIdMatchesExactEmail()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        UserFactory::make(['id' => 50, 'email' => 'xtaro@example.com'])->persist();
        UserFactory::make(['id' => 51, 'email' => 'taro@example.com'])->persist();

        $this->assertEquals(51, $this->BlogPostsTool->getAuthorId('taro@example.com', 1));
        $this->expectExceptionMessage('投稿者を指定できませんでした。');
        $this->BlogPostsTool->getAuthorId('example.com', 1);
    }

    /**
     * カテゴリの指定のテストに使うデータを読み込む
     *
     * @return void
     */
    private function loadCategories(): void
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(BlogContentScenario::class, 1000, 1, null, 'news', '/news/');
        BlogCategoryFactory::make(['id' => 101, 'name' => 'press-release', 'title' => 'プレスリリース', 'blog_content_id' => 1000])->persist();
        BlogCategoryFactory::make(['id' => 102, 'name' => 'release', 'title' => 'リリース', 'blog_content_id' => 1000])->persist();
        BlogCategoryFactory::make(['id' => 103, 'name' => 'dup1', 'title' => '重複', 'blog_content_id' => 1000])->persist();
        BlogCategoryFactory::make(['id' => 104, 'name' => 'dup2', 'title' => '重複', 'blog_content_id' => 1000])->persist();
        BlogCategoryFactory::make(['id' => 105, 'name' => 'other', 'title' => '別のブログ', 'blog_content_id' => 1001])->persist();
    }

    /**
     * test getBlogPosts 投稿者とコメントの情報は、記事の内容に必要な項目だけを返す
     */
    public function testGetBlogPostsRelatedFields()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(BlogContentScenario::class, 1000, 1, null, 'news', '/news/');
        UserFactory::make([
            'id' => 50, 'name' => 'author-account', 'email' => 'author@example.com',
            'real_name_1' => '山田', 'real_name_2' => '太郎', 'nickname' => 'やまだ',
        ])->persist();
        BlogPostFactory::make(['id' => 1, 'blog_content_id' => 1000, 'user_id' => 50, 'status' => true])->persist();
        BlogPostFactory::make(['id' => 2, 'blog_content_id' => 1000, 'user_id' => null, 'status' => true])->persist();

        BlogCommentFactory::make([
            'id' => 1, 'blog_content_id' => 1000, 'blog_post_id' => 1, 'no' => 1, 'status' => true,
            'name' => 'コメントした人', 'email' => 'visitor@example.com', 'message' => 'コメントの本文',
        ])->persist();

        $result = $this->BlogPostsTool->getBlogPosts(blogContentId: 1000);

        // AI へ渡る JSON で確認する
        $json = json_encode($result, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('author@example.com', $json);
        $this->assertStringNotContainsString('author-account', $json);
        $posts = array_column(json_decode($json, true)['data'], null, 'id');
        $this->assertEquals(
            ['id' => 50, 'real_name_1' => '山田', 'real_name_2' => '太郎', 'nickname' => 'やまだ'],
            $posts[1]['user']
        );
        $this->assertStringNotContainsString('visitor@example.com', $json);
        $this->assertCount(1, $posts[1]['blog_comments']);
        $this->assertArrayNotHasKey('email', $posts[1]['blog_comments'][0]);
        $this->assertEquals('コメントした人', $posts[1]['blog_comments'][0]['name']);
        $this->assertEquals('コメントの本文', $posts[1]['blog_comments'][0]['message']);
        // 投稿者がいない記事も、これまでどおり返す
        $this->assertNull($posts[2]['user']);
    }

    /**
     * test copyBlogPost
     */
    public function testCopyBlogPost()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        ContentFactory::make(['name' => 'news', 'type' => 'BlogContent', 'plugin' => 'BcBlog', 'site_id' => 1, 'entity_id' => 1000])->persist();
        BlogContentFactory::make([
            'id' => 1000, 'eye_catch_size_thumb_width' => 150, 'eye_catch_size_thumb_height' => 150,
            'eye_catch_size_mobile_thumb_width' => 100, 'eye_catch_size_mobile_thumb_height' => 100,
        ])->persist();
        Router::setRequest($this->getRequest());
        McpContext::setLoginUserId(1);
        $files = [];
        try {
            $post = $this->BlogPostsTool->addBlogPost('元の記事', '本文', 'news', status: 1, eyeCatch: $this->eyeCatchBase64(), loginUserId: 1);
            $this->assertArrayHasKey('id', $post, json_encode($post, JSON_UNESCAPED_UNICODE));
            foreach([[null, '元の記事_copy'], ['新しい記事', '新しい記事']] as [$title, $expected]) {
                $copied = $this->BlogPostsTool->copyBlogPost($post['id'], $title);
                $this->assertArrayHasKey('id', $copied, json_encode($copied, JSON_UNESCAPED_UNICODE));
                $this->assertNotEquals($post['id'], $copied['id']);
                $this->assertEquals($expected, $copied['title']);
                $this->assertEquals('本文', $copied['detail']);
                $this->assertEquals(1000, $copied['blog_content_id']);
                $this->assertFalse($copied['status']);
                $this->assertNotEmpty($copied['eye_catch']);
                $files[] = $copied['eye_catch'];
            }
            $files[] = $post['eye_catch'];
            $this->assertCount(3, array_unique($files));
            foreach($files as $file) $this->assertFileExists(WWW_ROOT . 'files' . DS . 'blog' . DS . '1000' . DS . 'blog_posts' . DS . $file);

            $source = TableRegistry::getTableLocator()->get('BcBlog.BlogPosts')->get($post['id']);
            $this->assertEquals('元の記事', $source->title);
            $this->assertTrue($source->status);
            $this->assertStringContainsString('見つかりません', $this->BlogPostsTool->copyBlogPost(999)['content']);
            $this->assertStringContainsString('title には', $this->BlogPostsTool->copyBlogPost($post['id'], '')['content']);
            $this->assertEquals(['POST' => '/bc-blog/blog_posts/copy/3.json'], BlogPostsTool::getPermissionUrl('copyBlogPost', ['id' => 3]));
        } finally {
            McpContext::clear();
            (new BcFolder(WWW_ROOT . 'files' . DS . 'blog' . DS . '1000'))->delete();
        }
    }

}
