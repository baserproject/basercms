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
use BaserCore\Test\Factory\ContentFactory;
use BaserCore\Test\Factory\PageFactory;
use BaserCore\Test\Factory\PermissionFactory;
use BaserCore\Test\Factory\SiteFactory;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcContainerTrait;
use BcBlog\Test\Factory\BlogPostFactory;
use BcCustomContent\Service\CustomTablesServiceInterface;
use BcCustomContent\Test\Factory\CustomContentFactory;
use BcMcp\Mcp\BaserCore\PreviewsTool;
use BcMcp\Mcp\McpContext;
use BcMcp\Mcp\ToolAuthorizer;
use BcMcp\Test\TestSuite\McpTestTrait;
use Cake\ORM\TableRegistry;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * PreviewsToolTest
 */
class PreviewsToolTest extends BcTestCase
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
            'contents', 'pages', 'blog_posts', 'custom_tables', 'custom_contents',
        ] as $table) {
            $this->truncateTable($table);
        }
        $this->loadFixtureScenario(InitAppScenario::class);

        // 対象のIDはすべて 5 とし、取り違えを見つけられるよう、コンテンツIDは別の値にする
        $contentId = 11;
        foreach([
            ['BaserCore', 'ContentFolder', '/folder/'], ['BaserCore', 'Page', '/' . rawurlencode('会社')], ['BcBlog', 'BlogContent', '/blog/'],
            ['BcMail', 'MailContent', '/mail/'], ['BcCustomContent', 'CustomContent', '/custom/'],
        ] as [$plugin, $type, $url]) {
            ContentFactory::make([
                'id' => $contentId++, 'plugin' => $plugin, 'type' => $type, 'entity_id' => 5, 'site_id' => 1, 'title' => $type, 'url' => $url, 'status' => false,
            ])->persist();
        }
        // エイリアスは、元の固定ページと同じ entity_id を持つ
        ContentFactory::make([
            'id' => 10, 'plugin' => 'BaserCore', 'type' => 'Page', 'entity_id' => 5, 'site_id' => 1, 'title' => 'エイリアス', 'url' => '/alias', 'alias_id' => 12, 'status' => true,
        ])->persist();
        PageFactory::make(['id' => 5, 'contents' => '本文', 'draft' => ''])->persist();
        BlogPostFactory::make(['id' => 5, 'no' => 3, 'blog_content_id' => 5, 'title' => 'BlogPost', 'status' => false, 'detail_draft' => null])->persist();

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
     * ツールを実行する
     */
    private function call(array $arguments): array
    {
        return $this->callMcpTool('getPreviewLink', $arguments)[0];
    }

    /**
     * プレビューのリンクが指すURLと、プレビューの種類を取得する
     */
    private function parsePreviewUrl(array $result): array
    {
        $this->assertArrayHasKey('previewUrl', $result, json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertMatchesRegularExpression('#^https?://[^/]+/baser/admin/baser-core/preview/view\?[\x21-\x7e]+$#', $result['previewUrl']);
        parse_str(parse_url($result['previewUrl'], PHP_URL_QUERY), $query);
        return [preg_replace('#^https?://[^/]+#', '', $query['url']), $query['preview']];
    }

    /**
     * test 種類ごとに、非公開の対象のリンクを取得できる
     */
    #[DataProvider('typeDataProvider')]
    public function testGetPreviewLink(string $type, string $title, string $url)
    {
        $result = $this->call(['type' => $type, 'id' => 5]);
        $this->assertSame([$url, 'publish'], $this->parsePreviewUrl($result));
        $this->assertSame([$type, 5, $title, false], [$result['type'], $result['id'], $result['title'], $result['published']]);
        $this->assertArrayNotHasKey('publicUrl', $result);
    }

    public static function typeDataProvider(): array
    {
        return [
            'フォルダ' => ['contentFolder', 'ContentFolder', '/folder/'],
            '固定ページ' => ['page', 'Page', '/会社'],
            'ブログ' => ['blogContent', 'BlogContent', '/blog/'],
            'ブログ記事' => ['blogPost', 'BlogPost', '/blog/archives/3'],
            'メールフォーム' => ['mailContent', 'MailContent', '/mail/'],
            'カスタムコンテンツ' => ['customContent', 'CustomContent', '/custom/'],
        ];
    }

    /**
     * test カスタムエントリーは、カスタムコンテンツのURLから組み立てる
     */
    public function testCustomEntry()
    {
        $tableId = $this->getService(CustomTablesServiceInterface::class)
            ->create(['type' => 'contents', 'name' => 'preview_a', 'title' => 'A', 'display_field' => 'title'])->id;
        try {
            $entries = TableRegistry::getTableLocator()->get('BcCustomContent.CustomEntries');
            $entries->setUp($tableId);
            $entries->getConnection()->insert($entries->getTable(), ['id' => 7, 'custom_table_id' => $tableId, 'title' => 'エントリー', 'status' => 0]);

            $arguments = ['type' => 'customEntry', 'id' => 7, 'customTableId' => $tableId];
            $this->assertStringContainsString('使われていない', $this->call($arguments)['content']);

            CustomContentFactory::make(['id' => 5, 'custom_table_id' => $tableId])->persist();
            $result = $this->call($arguments);
            $this->assertSame(['/custom/view/7', 'publish'], $this->parsePreviewUrl($result));
            $this->assertSame(['エントリー', false], [$result['title'], $result['published']]);

            $this->assertStringContainsString('customTableId', $this->call(['type' => 'customEntry', 'id' => 7])['content']);
        } finally {
            $this->getService(BcDatabaseServiceInterface::class)->dropTable('custom_entry_' . $tableId . '_preview_a');
        }
    }

    /**
     * test 公開中の場合だけ、公開ページのURLを返す
     */
    public function testPublished()
    {
        $contents = TableRegistry::getTableLocator()->get('BaserCore.Contents');
        $contents->updateAll(['status' => true], ['id IN' => [12, 13]]);
        $result = $this->call(['type' => 'page', 'id' => 5]);
        $this->assertTrue($result['published']);
        $this->assertStringEndsWith('/' . rawurlencode('会社'), $result['publicUrl']);

        // ブログが公開中でも、記事が非公開なら公開中ではない
        $this->assertFalse($this->call(['type' => 'blogPost', 'id' => 5])['published']);
        $posts = TableRegistry::getTableLocator()->get('BcBlog.BlogPosts');
        $posts->updateAll(['status' => true, 'publish_begin' => null, 'publish_end' => null], ['id' => 5]);
        $result = $this->call(['type' => 'blogPost', 'id' => 5]);
        $this->assertTrue($result['published']);
        $this->assertStringEndsWith('/blog/archives/3', $result['publicUrl']);

        // 公開期間の前は、公開中ではない
        $posts->updateAll(['publish_begin' => '2099-01-01 00:00:00'], ['id' => 5]);
        $this->assertFalse($this->call(['type' => 'blogPost', 'id' => 5])['published']);
    }

    /**
     * test 草稿
     */
    public function testDraft()
    {
        foreach(['page', 'blogPost'] as $type) {
            $this->assertStringContainsString('草稿が保存されていません', $this->call(['type' => $type, 'id' => 5, 'draft' => true])['content']);
        }
        TableRegistry::getTableLocator()->get('BaserCore.Pages')->updateAll(['draft' => '草稿'], ['id' => 5]);
        TableRegistry::getTableLocator()->get('BcBlog.BlogPosts')->updateAll(['detail_draft' => '草稿'], ['id' => 5]);
        $this->assertSame(['/会社', 'draft'], $this->parsePreviewUrl($this->call(['type' => 'page', 'id' => 5, 'draft' => true])));
        $this->assertSame(['/blog/archives/3', 'draft'], $this->parsePreviewUrl($this->call(['type' => 'blogPost', 'id' => 5, 'draft' => true])));
        $this->assertStringContainsString('だけです', $this->call(['type' => 'mailContent', 'id' => 5, 'draft' => true])['content']);
    }

    /**
     * test サブサイト
     */
    public function testSubSite()
    {
        SiteFactory::make(['id' => 2, 'name' => 'en', 'alias' => 'en', 'display_name' => '英語', 'status' => false, 'main_site_id' => 1])->persist();
        ContentFactory::make([
            'id' => 30, 'plugin' => 'BaserCore', 'type' => 'Page', 'entity_id' => 6, 'site_id' => 2, 'title' => 'EN', 'url' => '/en/about', 'status' => false,
        ])->persist();
        $this->assertStringContainsString('サイト「英語」が非公開', $this->call(['type' => 'page', 'id' => 6])['content']);

        TableRegistry::getTableLocator()->get('BaserCore.Sites')->updateAll(['status' => true], ['id' => 2]);
        $this->assertSame(['/en/about', 'publish'], $this->parsePreviewUrl($this->call(['type' => 'page', 'id' => 6])));
    }

    /**
     * test 対象がない場合と、ゴミ箱にある場合
     */
    public function testNotFound()
    {
        $this->assertStringContainsString('ありません', $this->call(['type' => 'page', 'id' => 99])['content']);
        TableRegistry::getTableLocator()->get('BaserCore.Contents')->updateAll(['deleted_date' => '2026-01-01 00:00:00'], ['id IN' => [12, 13]]);
        $this->assertStringContainsString('ありません', $this->call(['type' => 'page', 'id' => 5])['content']);
        $this->assertStringContainsString('ありません', $this->call(['type' => 'blogPost', 'id' => 5])['content']);
        $this->assertStringContainsString('type', (new PreviewsTool())->getPreviewLink('site', 1)['content']);
    }

    /**
     * test 対象を閲覧する権限がなければ使えない
     */
    public function testPermission()
    {
        $this->assertSame(['GET' => '/baser-core/pages/view/5.json'], PreviewsTool::getPermissionUrl('getPreviewLink', ['type' => 'page', 'id' => 5]));
        $this->assertFalse(PreviewsTool::getPermissionUrl('getPreviewLink', ['type' => 'site', 'id' => 1]));
        $this->assertFalse(PreviewsTool::getPermissionUrl('getPreviewLink', ['type' => 'page']));

        UserGroupFactory::make([
            'id' => 5, 'name' => 'editors', 'title' => 'editors', 'auth_prefix' => 'Admin,Api/Admin',
            'auth_prefix_settings' => json_encode(['Admin' => ['type' => '2'], 'Api/Admin' => ['type' => '2']]),
        ])->persist();
        UserFactory::make(['id' => 5, 'name' => 'editor', 'email' => 'editor@example.com', 'status' => true])->persist();
        UsersUserGroupFactory::make(['user_id' => 5, 'user_group_id' => 5])->persist();
        PermissionFactory::make([
            'user_group_id' => 5, 'url' => '/baser/api/admin/baser-core/pages/view/5.json',
            'method' => 'GET', 'auth' => true, 'status' => true,
        ])->persist();
        $env = $_ENV['USE_CORE_ADMIN_API'] ?? null;
        $_ENV['USE_CORE_ADMIN_API'] = 'true';
        try {
            $authorizer = new ToolAuthorizer();
            $this->assertTrue($authorizer->isAuthorized(5, 'getPreviewLink', ['type' => 'page', 'id' => 5], 'mcp:read'));
            $this->assertFalse($authorizer->isAuthorized(5, 'getPreviewLink', ['type' => 'page', 'id' => 6], 'mcp:read'));
            $this->assertFalse($authorizer->isAuthorized(5, 'getPreviewLink', ['type' => 'blogPost', 'id' => 5], 'mcp:read'));
        } finally {
            if ($env === null) {
                unset($_ENV['USE_CORE_ADMIN_API']);
            } else {
                $_ENV['USE_CORE_ADMIN_API'] = $env;
            }
        }
    }

}
