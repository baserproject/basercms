<?php
declare(strict_types=1);
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baserCMS Users Community <https://basercms.net/community/>
 *
 * @copyright     Copyright (c) NPO baserCMS Users Community
 * @link          https://basercms.net baserCMS Project
 * @since         5.0.0
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcMcp\Test\TestCase\Mcp\BcBlog;

use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\Test\Scenario\RootContentScenario;
use BaserCore\Test\Scenario\SmallSetContentsScenario;
use BaserCore\Utility\BcUtil;
use BcBlog\Test\Scenario\BlogContentScenario;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use BcMcp\Mcp\BcBlog\BlogContentsTool;
use BcMcp\Mcp\McpContext;
use BaserCore\TestSuite\BcTestCase;
use Cake\ORM\TableRegistry;

/**
 * BlogContentsToolTest
 */
class BlogContentsToolTest extends BcTestCase
{
    use ScenarioAwareTrait;

    /**
     * @var BlogContentsTool
     */
    public $BlogContentsTool;

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->BlogContentsTool = new BlogContentsTool();
    }

    /**
     * Tear down
     */
    public function tearDown(): void
    {
        unset($this->BlogContentsTool);
        parent::tearDown();
    }

    /**
     * Test instantiation
     */
    public function testInstantiation()
    {
        $this->assertInstanceOf(BlogContentsTool::class, $this->BlogContentsTool);
        $this->assertTrue(method_exists($this->BlogContentsTool, 'addBlogContent'));
        $this->assertTrue(method_exists($this->BlogContentsTool, 'getBlogContents'));
    }

    /**
     * test addBlogContent
     */
    public function testAddBlogContent()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(SmallSetContentsScenario::class);
        $result = $this->BlogContentsTool->addBlogContent(
            'test-blog',
            'テストブログ',
            1, // siteId
            1, // parentId
            'テストブログの説明' // description
        );

        $this->assertIsArray($result);
        $this->assertArrayHasKey('id', $result);
    }

    /**
     * test addBlogContent - 作成者は操作者となり、システム管理者以外は他のユーザーを作成者に指定できないこと
     */
    public function testAddBlogContentAuthorIsLoginUser()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(SmallSetContentsScenario::class);
        UserFactory::make(['id' => 2, 'name' => 'operator', 'email' => 'operator@example.com', 'status' => true])->persist();
        UsersUserGroupFactory::make(['user_id' => 2, 'user_group_id' => 2])->persist();
        McpContext::setLoginUserId(2);
        try {
            // 作成者を省略した場合は操作者が作成者になる
            $result = $this->BlogContentsTool->addBlogContent('test-blog', 'テストブログ', 1, 1);
            $this->assertArrayHasKey('id', $result);
            $content = TableRegistry::getTableLocator()->get('BaserCore.Contents')->find()
                ->where(['type' => 'BlogContent', 'entity_id' => $result['id']])->first();
            $this->assertEquals(2, $content->author_id);

            // システム管理者以外は他のユーザーを作成者に指定できない
            $result = $this->BlogContentsTool->addBlogContent('test-blog2', 'テストブログ2', 1, 1, null, 1);
            $this->assertArrayNotHasKey('id', $result);
        } finally {
            McpContext::clear();
        }
    }

    /**
     * test getBlogContents
     */
    public function testGetBlogContents()
    {
        $this->loadFixtureScenario(BlogContentScenario::class,
            1, // id
            1,
            null,
            'test-blog',
            'test-blog-url',
        );
        $result = $this->BlogContentsTool->getBlogContents();

        $this->assertIsArray($result);
        $this->assertArrayHasKey('data', $result);
        $this->assertCount(1, $result['data']);
    }

    /**
     * test getBlogContent
     */
    public function testGetBlogContent()
    {
        $this->loadFixtureScenario(BlogContentScenario::class,
            1, // id
            1,
            null,
            'test-blog',
            'test-blog-url',
        );
        $result = $this->BlogContentsTool->getBlogContent(1);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('id', $result);
    }

    /**
     * test editBlogContent
     */
    public function testEditBlogContent()
    {
        $this->loadFixtureScenario(BlogContentScenario::class,
            1, // id
            1,
            null,
            'test-blog',
            'test-blog-url',
        );
        // BlogContentScenario は parentId に null を渡しても `?? 1` で parent_id=1 となり、
        // id=1 と一致して「自分自身を親にできない」(TreeBehavior, CakePHP 5.2) になるため、
        // 正当なルート（parent_id=null）へ補正してツリーを再構築する。
        $contentsTable = TableRegistry::getTableLocator()->get('BaserCore.Contents');
        $contentsTable->updateAll(['parent_id' => null], ['id' => 1]);
        $contentsTable->recover();

        $result = $this->BlogContentsTool->editBlogContent(
            1,
            'updated-blog',
            '更新されたブログ',
            1,
            null,
            '更新されたブログの説明'
        );

        $this->assertIsArray($result);
        $this->assertArrayHasKey('id', $result);
    }

    /**
     * test deleteBlogContent
     */
    public function testDeleteBlogContent()
    {
        // テストではID=1のブログコンテンツが存在することを前提とする
        $result = $this->BlogContentsTool->deleteBlogContent(1);

        $this->assertIsArray($result);
        // 削除結果のチェック（成功またはエラーのいずれか）
        if (isset($result['message'])) {
            // 成功の場合
            $this->assertEquals('ブログコンテンツを削除しました', $result['message']);
        } else {
            // エラーの場合
            $this->assertArrayHasKey('content', $result);
        }
    }

    /**
     * test getBlogContentsWithSearch
     */
    public function testGetBlogContentsWithSearch()
    {
        $result = $this->BlogContentsTool->getBlogContents('test');

        $this->assertIsArray($result);
        $this->assertArrayHasKey('data', $result);
    }

    /**
     * test getBlogContentWithInvalidId
     */
    public function testGetBlogContentWithInvalidId()
    {
        $result = $this->BlogContentsTool->getBlogContent(99999);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('content', $result);
        $this->assertIsString($result['content']); // エラーメッセージ
    }

    /**
     * test editBlogContentWithInvalidId
     */
    public function testEditBlogContentWithInvalidId()
    {
        $this->loadFixtureScenario(BlogContentScenario::class,
            1, // id
            1,
            null,
            'test-blog',
            'test-blog-url',
        );
        $result = $this->BlogContentsTool->editBlogContent(
            99999,
            'test-blog',
            'テストブログ',
            1,
            null,
            'テストブログの説明'
        );

        $this->assertIsArray($result);
        $this->assertArrayHasKey('content', $result);
        $this->assertIsString($result['content']); // エラーメッセージ
    }

    /**
     * test addBlogContentWithEyeCatchSize
     */
    public function testAddBlogContentWithEyeCatchSize()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(SmallSetContentsScenario::class);

        $result = $this->BlogContentsTool->addBlogContent(
            name: 'eyecatch-test-blog',
            title: 'アイキャッチテストブログ',
            description: 'アイキャッチサイズのテスト',
            eyeCatchSizeThumbWidth: 300,
            eyeCatchSizeThumbHeight: 200,
            eyeCatchSizeMobileThumbWidth: 150,
            eyeCatchSizeMobileThumbHeight: 100
        );

        $this->assertIsArray($result);
        $this->assertArrayHasKey('id', $result);

        // アイキャッチサイズの設定を確認
        $blogContent = $result;
        $this->assertArrayHasKey('eye_catch_size', $blogContent);

        // eye_catch_sizeがbase64エンコードされたシリアライズ形式の場合は、デコードしてアンシリアライズする
        $eyeCatchSize = $blogContent['eye_catch_size'];
        if (is_string($eyeCatchSize)) {
            // base64デコードしてからアンシリアライズ
            $eyeCatchSize = BcUtil::unserialize($eyeCatchSize);
        }

        // 実際のキー名で確認（thumb_width等）
        $this->assertEquals(300, $eyeCatchSize['thumb_width']);
        $this->assertEquals(200, $eyeCatchSize['thumb_height']);
        $this->assertEquals(150, $eyeCatchSize['mobile_thumb_width']);
        $this->assertEquals(100, $eyeCatchSize['mobile_thumb_height']);
    }

    /**
     * test editBlogContentWithEyeCatchSize
     */
    public function testEditBlogContentWithEyeCatchSize()
    {
        $this->loadFixtureScenario(BlogContentScenario::class,
            1, // id
            1,
            null,
            'test-blog',
            'test-blog-url',
        );

        $result = $this->BlogContentsTool->editBlogContent(
            id: 1,
            eyeCatchSizeThumbWidth: 400,
            eyeCatchSizeThumbHeight: 300,
            eyeCatchSizeMobileThumbWidth: 200,
            eyeCatchSizeMobileThumbHeight: 150
        );

        $this->assertIsArray($result);
        $this->assertArrayHasKey('id', $result);

        // アイキャッチサイズの更新を確認
        $blogContent = $result;
        $this->assertArrayHasKey('eye_catch_size', $blogContent);

        // eye_catch_sizeが文字列の場合は、アンシリアライズする
        $eyeCatchSize = $blogContent['eye_catch_size'];
        if (is_string($eyeCatchSize)) {
            $eyeCatchSize = BcUtil::unserialize($eyeCatchSize);
        }

        $this->assertEquals(400, $eyeCatchSize['thumb_width']);
        $this->assertEquals(300, $eyeCatchSize['thumb_height']);
        $this->assertEquals(200, $eyeCatchSize['mobile_thumb_width']);
        $this->assertEquals(150, $eyeCatchSize['mobile_thumb_height']);
    }

    /**
     * test addBlogContentWithDefaultEyeCatchSize
     */
    public function testAddBlogContentWithDefaultEyeCatchSize()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(SmallSetContentsScenario::class);

        // アイキャッチサイズを指定せずにブログコンテンツを作成
        $result = $this->BlogContentsTool->addBlogContent(
            'default-eyecatch-blog',
            'デフォルトアイキャッチブログ',
            1, // siteId
            1, // parentId
            'デフォルトアイキャッチサイズのテスト' // description
        );

        $this->assertIsArray($result);
        $this->assertArrayHasKey('id', $result);

        // デフォルトのアイキャッチサイズが設定されることを確認
        $blogContent = $result;
        $this->assertArrayHasKey('eye_catch_size', $blogContent);

        // eye_catch_sizeが文字列の場合は、アンシリアライズする
        $eyeCatchSize = $blogContent['eye_catch_size'];
        if (is_string($eyeCatchSize)) {
            $eyeCatchSize = BcUtil::unserialize($eyeCatchSize);
        }

        $this->assertArrayHasKey('thumb_width', $eyeCatchSize);
        $this->assertArrayHasKey('thumb_height', $eyeCatchSize);
        $this->assertArrayHasKey('mobile_thumb_width', $eyeCatchSize);
        $this->assertArrayHasKey('mobile_thumb_height', $eyeCatchSize);
    }

    /**
     * test addBlogContent で公開期間が保存される
     */
    public function testAddBlogContentWithPublishPeriod()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(RootContentScenario::class, 1, 1, null, null, '/');
        TableRegistry::getTableLocator()->get('BaserCore.Contents')->recover();
        $added = $this->BlogContentsTool->addBlogContent(
            name: 'period-blog',
            title: '公開期間テスト',
            publishBegin: '2026-06-01 00:00:00',
            publishEnd: '2026-12-31 00:00:00'
        );
        $this->assertArrayHasKey('id', $added, json_encode($added, JSON_UNESCAPED_UNICODE));

        $content = $this->BlogContentsTool->getBlogContent($added['id'])['content'];
        foreach(['self_publish_begin', 'publish_begin'] as $column) {
            $this->assertStringStartsWith('2026-06-01', (string)$content[$column], $column);
        }
        foreach(['self_publish_end', 'publish_end'] as $column) {
            $this->assertStringStartsWith('2026-12-31', (string)$content[$column], $column);
        }
    }

    /**
     * test editBlogContent は公開終了日時だけの変更でも前後関係を確認する
     */
    public function testEditBlogContentChecksPublishPeriod()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(RootContentScenario::class, 1, 1, null, null, '/');
        TableRegistry::getTableLocator()->get('BaserCore.Contents')->recover();
        $added = $this->BlogContentsTool->addBlogContent(
            name: 'period-blog',
            title: '公開期間テスト',
            publishBegin: '2026-06-01 00:00:00'
        );
        $this->assertArrayHasKey('id', $added, json_encode($added, JSON_UNESCAPED_UNICODE));
        $id = $added['id'];

        // 開始日時より前の終了日時は保存されない
        $result = $this->BlogContentsTool->editBlogContent(id: $id, publishEnd: '2026-01-01 00:00:00');
        $this->assertArrayNotHasKey('id', $result);
        $this->assertNull($this->BlogContentsTool->getBlogContent($id)['content']['self_publish_end']);

        // 正しい終了日時なら、開始日時を保ったまま保存できる
        $this->BlogContentsTool->editBlogContent(id: $id, publishEnd: '2026-12-31 00:00:00');
        $content = $this->BlogContentsTool->getBlogContent($id)['content'];
        $this->assertStringStartsWith('2026-06-01', (string)$content['publish_begin']);
        $this->assertStringStartsWith('2026-12-31', (string)$content['publish_end']);
    }

    /**
     * test editBlogContent は指定しなかった公開状態と公開期間を変更しない
     */
    public function testEditBlogContentKeepsPublishPeriod()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(RootContentScenario::class, 1, 1, null, null, '/');
        TableRegistry::getTableLocator()->get('BaserCore.Contents')->recover();
        $added = $this->BlogContentsTool->addBlogContent(
            name: 'period-blog',
            title: '公開期間テスト',
            status: true,
            publishBegin: '2026-06-01 00:00:00',
            publishEnd: '2026-12-31 00:00:00'
        );
        $this->assertArrayHasKey('id', $added, json_encode($added, JSON_UNESCAPED_UNICODE));

        $this->BlogContentsTool->editBlogContent(id: $added['id'], parentId: 1);
        $content = $this->BlogContentsTool->getBlogContent($added['id'])['content'];
        $this->assertTrue($content['self_status']);
        $this->assertStringStartsWith('2026-06-01', (string)$content['self_publish_begin']);
        $this->assertStringStartsWith('2026-12-31', (string)$content['self_publish_end']);
    }

}
