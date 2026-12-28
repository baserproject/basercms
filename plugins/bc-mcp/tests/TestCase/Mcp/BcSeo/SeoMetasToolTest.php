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

namespace BcMcp\Test\TestCase\Mcp\BcSeo;

use BaserCore\Service\BcDatabaseServiceInterface;
use BaserCore\Service\DblogsServiceInterface;
use BaserCore\Test\Factory\ContentFactory;
use BaserCore\Test\Factory\PermissionFactory;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcContainerTrait;
use BcBlog\Test\Factory\BlogCategoryFactory;
use BcBlog\Test\Factory\BlogPostFactory;
use BcCustomContent\Service\CustomTablesServiceInterface;
use BcMcp\Mcp\BcSeo\BcSeoServer;
use BcMcp\Mcp\BcSeo\SeoMetasTool;
use BcMcp\Mcp\McpContext;
use BcMcp\Mcp\ToolAuthorizer;
use BcMcp\Service\TemporaryImageService;
use BcMcp\Test\TestSuite\McpTestTrait;
use BcSeo\Test\Factory\SeoMetaFactory;
use Cake\Core\Plugin;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use Laminas\Diactoros\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * SeoMetasToolTest
 */
class SeoMetasToolTest extends BcTestCase
{

    use BcContainerTrait;
    use McpTestTrait;
    use ScenarioAwareTrait;

    /**
     * 作成したアップロード用リンクのトークン
     *
     * @var string[]
     */
    private $tokens = [];

    /**
     * テスト前からある画像のファイル
     *
     * @var string[]
     */
    private $existingFiles = [];

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        foreach([
            'sites', 'users', 'user_groups', 'users_user_groups', 'permissions', 'permission_groups',
            'contents', 'blog_categories', 'blog_posts', 'custom_tables', 'seo_metas', 'dblogs',
        ] as $table) {
            $this->truncateTable($table);
        }
        $this->loadFixtureScenario(InitAppScenario::class);

        // 対象のIDはすべて 5 とし、取り違えを見つけられるよう、コンテンツIDは別の値にする
        $contentId = 11;
        foreach([
            ['BaserCore', 'ContentFolder'], ['BaserCore', 'Page'], ['BcBlog', 'BlogContent'],
            ['BcMail', 'MailContent'], ['BcCustomContent', 'CustomContent'],
        ] as [$plugin, $type]) {
            ContentFactory::make([
                'id' => $contentId++, 'plugin' => $plugin, 'type' => $type, 'entity_id' => 5, 'site_id' => 1, 'title' => $type,
            ])->persist();
        }
        // エイリアスは、元の固定ページと同じ entity_id を持つ
        ContentFactory::make([
            'id' => 10, 'plugin' => 'BaserCore', 'type' => 'Page', 'entity_id' => 5, 'site_id' => 1, 'title' => 'エイリアス', 'alias_id' => 12,
        ])->persist();
        BlogCategoryFactory::make(['id' => 5, 'blog_content_id' => 5, 'title' => 'BlogCategory'])->persist();
        BlogPostFactory::make(['id' => 5, 'blog_content_id' => 5, 'title' => 'BlogPost'])->persist();

        McpContext::setLoginUserId(1);
        $this->existingFiles = $this->getFiles();
    }

    /**
     * Tear down
     */
    public function tearDown(): void
    {
        McpContext::clear();
        foreach($this->tokens as $token) (new TemporaryImageService())->delete($token);
        foreach($this->getNewFiles() as $file) unlink($file);
        parent::tearDown();
    }

    /**
     * ツールを実行する
     */
    private function call(string $name, array $arguments): array
    {
        return $this->callMcpTool($name, $arguments)[0];
    }

    /**
     * 画像の保存先にあるファイルを取得する
     */
    private function getFiles(): array
    {
        return glob(WWW_ROOT . 'files' . DS . 'seo_metas' . DS . '*' . DS . '*.*') ?: [];
    }

    /**
     * テストで増えた画像のファイルを取得する
     */
    private function getNewFiles(): array
    {
        return array_values(array_diff($this->getFiles(), $this->existingFiles));
    }

    /**
     * 保存されているSEO設定を取得する
     */
    private function getSeoMeta(string $alias, int $entityId, int $tableId = 0): ?EntityInterface
    {
        return TableRegistry::getTableLocator()->get('BcSeo.SeoMetas')->find()
            ->where(['table_alias' => $alias, 'table_id' => $tableId, 'entity_id' => $entityId])->first();
    }

    /**
     * 専用ページから画像を上げ、ogImage に指定する値を返す
     */
    private function uploadImage(string $ext = 'png'): string
    {
        $service = new TemporaryImageService();
        $token = $this->tokens[] = $service->create(1)['token'];
        $path = tempnam(sys_get_temp_dir(), 'bcmcp');
        $image = imagecreatetruecolor(120, 63);
        ($ext === 'png')? imagepng($image, $path) : imagejpeg($image, $path);
        $service->store($token, 1, new UploadedFile($path, filesize($path), UPLOAD_ERR_OK, 'photo.' . $ext, ($ext === 'png')? 'image/png' : 'image/jpeg'));
        return TemporaryImageService::VALUE_PREFIX . $token;
    }

    /**
     * test 種類ごとに、正しいデータへ保存して取得できる
     */
    #[DataProvider('typeDataProvider')]
    public function testEditAndGet(string $type, int $id, string $title, string $alias, int $entityId, array $unavailable)
    {
        $values = [
            'description' => '説明', 'keywords' => 'A,B', 'canonicalUrl' => '/canonical', 'ogTitle' => 'OG "見出し"',
            'ogDescription' => "OGの\n説明", 'ogType' => 'article', 'ogUrl' => 'https://example.com/og',
        ];
        foreach($unavailable as $name) {
            $before = TableRegistry::getTableLocator()->get('BcSeo.SeoMetas')->find()->count();
            $error = $this->call('editSeoMeta', ['type' => $type, 'id' => $id, 'description' => '説明', $name => $values[$name]]);
            $this->assertStringContainsString($name . ': ', $error['content']);
            $this->assertSame($before, TableRegistry::getTableLocator()->get('BcSeo.SeoMetas')->find()->count());
            unset($values[$name]);
        }

        $result = $this->call('editSeoMeta', ['type' => $type, 'id' => $id] + $values);
        $this->assertSame($title, $result['title'] ?? json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertSame(array_map(fn($value) => ['before' => '', 'after' => $value], $values), $result['changed']);

        $rows = TableRegistry::getTableLocator()->get('BcSeo.SeoMetas')->find()->all()->toList();
        $this->assertCount(1, $rows);
        $this->assertSame([$alias, 0, $entityId, '説明'], [$rows[0]->table_alias, $rows[0]->table_id, $rows[0]->entity_id, $rows[0]->description]);

        $expected = ['type' => $type, 'id' => $id, 'title' => $title, 'ogImage' => ''] + $values;
        $actual = $this->call('getSeoMeta', ['type' => $type, 'id' => $id]);
        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
    }

    public static function typeDataProvider(): array
    {
        $urls = ['canonicalUrl', 'ogUrl'];
        return [
            'サイト' => ['site', 1, 'メインサイト', 'Sites', 1, ['ogTitle', ...$urls]],
            'フォルダ' => ['contentFolder', 5, 'ContentFolder', 'Contents', 11, []],
            '固定ページ' => ['page', 5, 'Page', 'Contents', 12, []],
            'ブログ' => ['blogContent', 5, 'BlogContent', 'Contents', 13, $urls],
            'メールフォーム' => ['mailContent', 5, 'MailContent', 'Contents', 14, []],
            'カスタムコンテンツ' => ['customContent', 5, 'CustomContent', 'Contents', 15, $urls],
            'ブログカテゴリ' => ['blogCategory', 5, 'BlogCategory', 'BlogCategories', 5, $urls],
            'ブログ記事' => ['blogPost', 5, 'BlogPost', 'BlogPosts', 5, []],
        ];
    }

    /**
     * test カスタムエントリーは、カスタムテーブルごとに区別する
     */
    public function testCustomEntry()
    {
        $service = $this->getService(CustomTablesServiceInterface::class);
        $ids = [];
        foreach(['seo_a', 'seo_b'] as $name) {
            $ids[$name] = $service->create(['type' => 'contents', 'name' => $name, 'title' => $name, 'display_field' => 'title'])->id;
        }
        try {
            $entries = TableRegistry::getTableLocator()->get('BcCustomContent.CustomEntries');
            foreach($ids as $name => $tableId) {
                $entries->setUp($tableId);
                $entries->getConnection()->insert($entries->getTable(), ['id' => 5, 'custom_table_id' => $tableId, 'title' => $name]);
            }

            $this->call('editSeoMeta', ['type' => 'customEntry', 'id' => 5, 'customTableId' => $ids['seo_a'], 'description' => 'A']);
            $this->call('editSeoMeta', ['type' => 'customEntry', 'id' => 5, 'customTableId' => $ids['seo_b'], 'description' => 'B']);
            $this->assertSame('A', $this->getSeoMeta('CustomEntries', 5, $ids['seo_a'])->description);
            $result = $this->call('getSeoMeta', ['type' => 'customEntry', 'id' => 5, 'customTableId' => $ids['seo_b']]);
            $this->assertSame(['seo_b', 'B'], [$result['title'], $result['description']]);

            $this->assertStringContainsString('customTableId', $this->call('getSeoMeta', ['type' => 'customEntry', 'id' => 5])['content']);
            $this->assertStringContainsString('ありません', $this->call('getSeoMeta', ['type' => 'customEntry', 'id' => 6, 'customTableId' => $ids['seo_a']])['content']);
        } finally {
            foreach($ids as $name => $tableId) {
                $this->getService(BcDatabaseServiceInterface::class)->dropTable('custom_entry_' . $tableId . '_' . $name);
            }
        }
    }

    /**
     * test 指定した項目だけを変更し、空文字で消去する
     */
    public function testEditOnlySpecified()
    {
        SeoMetaFactory::make([
            'id' => 1, 'table_alias' => 'Contents', 'entity_id' => 12, 'description' => '元', 'keywords' => 'A', 'og_image' => '2026/x.png',
        ])->persist();
        SeoMetaFactory::make(['id' => 2, 'table_alias' => 'BlogPosts', 'entity_id' => 12, 'description' => '別'])->persist();

        $result = $this->call('editSeoMeta', ['type' => 'page', 'id' => 5, 'description' => '', 'keywords' => 'A', 'ogType' => 'article']);
        $this->assertSame([
            'description' => ['before' => '元', 'after' => ''],
            'ogType' => ['before' => '', 'after' => 'article'],
        ], $result['changed']);
        $seoMeta = $this->getSeoMeta('Contents', 12);
        $this->assertSame([1, '', 'A', 'article', '2026/x.png'], [
            $seoMeta->id, (string)$seoMeta->description, $seoMeta->keywords, $seoMeta->og_type, $seoMeta->og_image
        ]);
        $this->assertSame('別', $this->getSeoMeta('BlogPosts', 12)->description);

        $log = $this->getService(DblogsServiceInterface::class)->getIndex([])->orderBy(['Dblogs.id' => 'DESC'])->first();
        $this->assertStringContainsString('固定ページ「Page」のSEO設定を変更しました。ディスクリプション「元」→「」', $log->message);

        // 変わらない場合は、保存も記録もしない
        $this->assertSame([], $this->call('editSeoMeta', ['type' => 'page', 'id' => 5, 'keywords' => 'A'])['changed']);
        $this->assertCount(1, $this->getService(DblogsServiceInterface::class)->getIndex([])->all());
    }

    /**
     * test 画像を設定、差し替え、削除する
     */
    public function testEditImage()
    {
        $result = $this->call('editSeoMeta', ['type' => 'page', 'id' => 5, 'ogImage' => $this->uploadImage(), 'ogTitle' => '見出し']);
        $this->assertSame(['ogTitle', 'ogImage'], array_keys($result['changed']), json_encode($result, JSON_UNESCAPED_UNICODE));
        $seoMeta = $this->getSeoMeta('Contents', 12);
        $this->assertSame('見出し', $seoMeta->og_title);
        $this->assertSame([WWW_ROOT . 'files' . DS . 'seo_metas' . DS . $seoMeta->og_image], $this->getNewFiles());
        $this->assertMatchesRegularExpression('#^https?://.+/files/seo_metas/\d{4}/.+\.png$#', $result['changed']['ogImage']['after']);

        // ほかの項目だけを変えても、画像は残る
        $this->call('editSeoMeta', ['type' => 'page', 'id' => 5, 'ogTitle' => '変更']);
        $this->assertSame($seoMeta->og_image, $this->getSeoMeta('Contents', 12)->og_image);
        $this->assertCount(1, $this->getNewFiles());

        // 差し替えると、前の画像は残らない
        $this->call('editSeoMeta', ['type' => 'page', 'id' => 5, 'ogImage' => $this->uploadImage('jpg')]);
        $seoMeta = $this->getSeoMeta('Contents', 12);
        $this->assertStringEndsWith('.jpg', $seoMeta->og_image);
        $this->assertSame([WWW_ROOT . 'files' . DS . 'seo_metas' . DS . $seoMeta->og_image], $this->getNewFiles());

        // 使えない画像では、ほかの項目も変わらない
        $error = $this->call('editSeoMeta', ['type' => 'page', 'id' => 5, 'ogTitle' => '失敗', 'ogImage' => 'photo.png']);
        $this->assertStringContainsString('OGイメージ', $error['content']);
        $this->assertSame(['変更', $seoMeta->og_image], [$this->getSeoMeta('Contents', 12)->og_title, $this->getSeoMeta('Contents', 12)->og_image]);

        $result = $this->call('editSeoMeta', ['type' => 'page', 'id' => 5, 'ogImage' => '']);
        $this->assertSame('', $result['changed']['ogImage']['after']);
        $this->assertSame([], $this->getNewFiles());
        $this->assertSame('変更', $this->getSeoMeta('Contents', 12)->og_title);
    }

    /**
     * test 入力エラーがあると、正しい項目も変更しない
     */
    #[DataProvider('invalidDataProvider')]
    public function testEditInvalid(array $arguments, string $message)
    {
        $result = $this->call('editSeoMeta', $arguments + ['type' => 'page', 'id' => 5, 'keywords' => '変更']);
        $this->assertStringContainsString($message, json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertCount(0, TableRegistry::getTableLocator()->get('BcSeo.SeoMetas')->find()->all());
    }

    public static function invalidDataProvider(): array
    {
        return [
            '長い' => [['description' => str_repeat('あ', 256)], 'description: '],
            '空白だけ' => [['ogTitle' => ' 　'], 'ogTitle: '],
            '制御文字' => [['ogTitle' => "a\0b"], 'ogTitle: '],
            'URLではない' => [['canonicalUrl' => 'about'], 'canonicalUrl: '],
            'スクリプト' => [['ogUrl' => 'javascript:alert(1)'], 'ogUrl: '],
            '存在しない' => [['id' => 99], '固定ページがありません'],
        ];
    }

    /**
     * test 項目を指定しない場合と、種類が正しくない場合
     */
    public function testEditWithoutValues()
    {
        $this->assertStringContainsString('1つ以上', $this->call('editSeoMeta', ['type' => 'page', 'id' => 5])['content']);
        $this->assertStringContainsString('type', (new SeoMetasTool())->getSeoMeta('user', 1)['content']);
    }

    /**
     * test 権限は、対象を閲覧・編集する管理 API のアクセスルールに従う
     */
    public function testPermission()
    {
        $this->assertSame(['GET' => '/baser-core/pages/view/5.json'], SeoMetasTool::getPermissionUrl('getSeoMeta', ['type' => 'page', 'id' => 5]));
        $this->assertSame(['POST' => '/bc-blog/blog_posts/edit/5.json'], SeoMetasTool::getPermissionUrl('editSeoMeta', ['type' => 'blogPost', 'id' => 5]));
        foreach([['id' => 5], ['type' => 'page'], ['type' => 'user', 'id' => 5], ['type' => ['page'], 'id' => 5]] as $args) {
            $this->assertFalse(SeoMetasTool::getPermissionUrl('editSeoMeta', $args));
        }

        UserGroupFactory::make([
            'id' => 5, 'name' => 'editors', 'title' => 'editors', 'auth_prefix' => 'Admin,Api/Admin',
            'auth_prefix_settings' => json_encode(['Admin' => ['type' => '2'], 'Api/Admin' => ['type' => '2']]),
        ])->persist();
        UserFactory::make(['id' => 5, 'name' => 'editor', 'email' => 'editor@example.com', 'status' => true])->persist();
        UsersUserGroupFactory::make(['user_id' => 5, 'user_group_id' => 5])->persist();
        PermissionFactory::make([
            'user_group_id' => 5, 'url' => '/baser/api/admin/baser-core/pages/edit/5.json',
            'method' => 'POST', 'auth' => true, 'status' => true,
        ])->persist();
        $env = $_ENV['USE_CORE_ADMIN_API'] ?? null;
        $_ENV['USE_CORE_ADMIN_API'] = 'true';
        try {
            $authorizer = new ToolAuthorizer();
            $args = ['type' => 'page', 'id' => 5];
            $this->assertTrue($authorizer->isAuthorized(5, 'editSeoMeta', $args, 'mcp:write'));
            $this->assertFalse($authorizer->isAuthorized(5, 'editSeoMeta', $args, 'mcp:read'));
            $this->assertFalse($authorizer->isAuthorized(5, 'editSeoMeta', ['id' => 6] + $args, 'mcp:write'));
            $this->assertFalse($authorizer->isAuthorized(5, 'editSeoMeta', ['type' => 'site'] + $args, 'mcp:write'));
            $this->assertFalse($authorizer->isAuthorized(5, 'getSeoMeta', $args, 'mcp:read'));
        } finally {
            if ($env === null) {
                unset($_ENV['USE_CORE_ADMIN_API']);
            } else {
                $_ENV['USE_CORE_ADMIN_API'] = $env;
            }
        }
    }

    /**
     * test BcSeo が無効なサイトではツールを提供しない
     */
    public function testWithoutBcSeo()
    {
        $plugin = Plugin::getCollection()->get('BcSeo');
        Plugin::getCollection()->remove('BcSeo');
        try {
            $this->assertSame([], BcSeoServer::getToolClasses());
        } finally {
            Plugin::getCollection()->add($plugin);
        }
        $this->assertSame([SeoMetasTool::class], BcSeoServer::getToolClasses());
    }

}
