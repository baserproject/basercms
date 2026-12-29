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

namespace BcMcp\Test\TestCase\Mcp\BcThemeConfig;

use BaserCore\Service\DblogsServiceInterface;
use BaserCore\Test\Factory\PermissionFactory;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcContainerTrait;
use BcMcp\Mcp\BcThemeConfig\BcThemeConfigServer;
use BcMcp\Mcp\BcThemeConfig\ThemeConfigsTool;
use BcMcp\Mcp\McpContext;
use BcMcp\Service\TemporaryImageService;
use BcMcp\Test\TestSuite\McpTestTrait;
use BcThemeConfig\Test\Factory\ThemeConfigFactory;
use Cake\Core\Plugin;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use Laminas\Diactoros\Stream;
use Laminas\Diactoros\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * ThemeConfigsToolTest
 */
class ThemeConfigsToolTest extends BcTestCase
{

    use BcContainerTrait;
    use McpTestTrait;
    use ScenarioAwareTrait;

    /**
     * 画像と色の設定ファイルの保存先
     */
    private const DIR = WWW_ROOT . 'files' . DS . 'theme_configs' . DS;

    /**
     * はじめに入れておく設定
     */
    private const INITIAL = [
        'color_main' => '001800', 'color_sub' => '002800', 'color_link' => '2B7BB9', 'color_hover' => '',
        'logo' => '', 'logo_alt' => '会社名', 'logo_link' => '/', 'main_image_1' => '', 'main_image_alt_1' => 'メイン1',
    ];

    /**
     * 作成したアップロード用リンクのトークン
     *
     * @var string[]
     */
    private $tokens = [];

    /**
     * テスト前からあるファイル
     *
     * @var array<string, string>
     */
    private $backup = [];

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        foreach(['sites', 'users', 'user_groups', 'users_user_groups', 'permissions', 'permission_groups', 'theme_configs', 'dblogs'] as $table) {
            $this->truncateTable($table);
        }
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->setTheme('BcThemeSample');
        foreach(self::INITIAL as $name => $value) ThemeConfigFactory::make(['name' => $name, 'value' => $value])->persist();
        foreach($this->getFiles() as $file) {
            $this->backup[$file] = file_get_contents(self::DIR . $file);
            unlink(self::DIR . $file);
        }
        Router::setRequest($this->getRequest('/bc-mcp'));
        McpContext::setLoginUserId(1);
    }

    /**
     * Tear down
     */
    public function tearDown(): void
    {
        McpContext::clear();
        foreach($this->tokens as $token) (new TemporaryImageService())->delete($token);
        foreach($this->getFiles() as $file) unlink(self::DIR . $file);
        foreach($this->backup as $file => $content) file_put_contents(self::DIR . $file, $content);
        parent::tearDown();
    }

    /**
     * メインサイトのテーマを切り替える
     */
    private function setTheme(string $theme): void
    {
        TableRegistry::getTableLocator()->get('BaserCore.Sites')->updateAll(['theme' => $theme], ['id' => 1]);
        Router::setRequest($this->getRequest('/bc-mcp'));
    }

    /**
     * 保存先にあるファイルを取得する
     *
     * @return string[]
     */
    private function getFiles(): array
    {
        return array_values(array_filter(
            is_dir(self::DIR)? scandir(self::DIR) : [],
            fn($file) => is_file(self::DIR . $file) && !str_starts_with($file, '.')
        ));
    }

    /**
     * 保存されている設定を、はじめに入れておく設定の順で取得する
     */
    private function getStored(): array
    {
        $stored = TableRegistry::getTableLocator()->get('BcThemeConfig.ThemeConfigs')->getKeyValue();
        return array_replace(array_intersect_key(self::INITIAL, $stored), $stored);
    }

    /**
     * ツールを実行する
     */
    private function call(string $name, array $arguments = []): array
    {
        return $this->callMcpTool($name, $arguments)[0];
    }

    /**
     * 専用ページから画像を上げ、画像の項目に指定する値を返す
     */
    private function uploadImage(string $ext = 'png'): string
    {
        $service = new TemporaryImageService();
        $token = $this->tokens[] = $service->create(1)['token'];
        $path = tempnam(sys_get_temp_dir(), 'bcmcp');
        $image = imagecreatetruecolor(120, 63);
        ($ext === 'png')? imagepng($image, $path) : imagejpeg($image, $path);
        $type = 'image/' . ($ext === 'png'? 'png' : 'jpeg');
        $service->store($token, 1, new UploadedFile($path, filesize($path), UPLOAD_ERR_OK, 'photo.' . $ext, $type));
        return TemporaryImageService::VALUE_PREFIX . $token;
    }

    /**
     * test 設定を取得できる
     */
    public function testGet()
    {
        $result = $this->call('getThemeConfigs');
        $this->assertSame('001800', $result['colorMain']);
        $this->assertSame('', $result['colorHover']);
        $this->assertTrue($result['colorSupported']);
        $this->assertFalse($result['colorApplied']);
        $this->assertSame('', $result['logo']);
        $this->assertSame('会社名', $result['logoAlt']);
        $this->assertCount(5, $result['mainImages']);
        $this->assertSame(['number' => 1, 'image' => '', 'alt' => 'メイン1', 'link' => ''], $result['mainImages'][0]);
    }

    /**
     * test 指定した色だけが変わり、ほかの色は残る。空文字で標準に戻る
     */
    public function testEditColor()
    {
        $result = $this->call('editThemeConfigs', ['colorMain' => '#ff0000']);
        $this->assertSame(['colorMain' => ['before' => '001800', 'after' => 'ff0000']], $result['changed']);
        $this->assertTrue($result['current']['colorApplied']);
        $this->assertSame(['color_main' => 'ff0000'] + self::INITIAL, array_intersect_key($this->getStored(), self::INITIAL));
        $css = file_get_contents(self::DIR . 'config.css');
        foreach(['#ff0000', '#002800', '#2B7BB9'] as $color) $this->assertStringContainsString($color, $css);
        $this->assertStringContainsString(
            'メインの色「001800」→「ff0000」',
            $this->getService(DblogsServiceInterface::class)->getIndex([])->first()->message
        );

        // 色を指定しない変更では、色はそのまま
        $this->call('editThemeConfigs', ['logoAlt' => '新しい会社名']);
        $this->assertStringEqualsFile(self::DIR . 'config.css', $css);

        $this->call('editThemeConfigs', ['colorMain' => '']);
        $css = file_get_contents(self::DIR . 'config.css');
        $this->assertStringNotContainsString('#ff0000', $css);
        $this->assertStringContainsString('#002800', $css);

        $result = $this->call('editThemeConfigs', ['colorSub' => '', 'colorLink' => '']);
        $this->assertFalse($result['current']['colorApplied']);
        $this->assertFileDoesNotExist(self::DIR . 'config.css');
    }

    /**
     * test 画像の設定、差し替え、削除ができる
     */
    public function testEditImages()
    {
        $result = $this->call('editThemeConfigs', [
            'logo' => $this->uploadImage(),
            'logoLink' => '/about',
            'mainImages' => [
                ['number' => 1, 'image' => $this->uploadImage('jpg')],
                ['number' => 3, 'image' => $this->uploadImage(), 'alt' => 'メイン3', 'link' => '/service/'],
            ]
        ]);
        $this->assertStringEndsWith('/files/theme_configs/logo.png', $result['current']['logo']);
        $stored = $this->getStored();
        $this->assertSame('logo.png', $stored['logo']);
        $this->assertSame('/about', $stored['logo_link']);
        $this->assertSame('会社名', $stored['logo_alt']);
        $this->assertSame('main_image_1.jpg', $stored['main_image_1']);
        $this->assertSame('メイン1', $stored['main_image_alt_1']);
        $this->assertSame('main_image_3.png', $stored['main_image_3']);
        $this->assertSame('/service/', $stored['main_image_link_3']);
        $files = ['logo.png', 'logo_thumb.png', 'main_image_1.jpg', 'main_image_1_thumb.jpg', 'main_image_3.png', 'main_image_3_thumb.png'];
        $this->assertSame($files, $this->getFiles());

        // 差し替えると、前の画像は残らない
        $result = $this->call('editThemeConfigs', ['logo' => $this->uploadImage('jpg')]);
        $this->assertSame(['logo'], array_keys($result['changed']));
        $this->assertSame(['logo.jpg', 'logo_thumb.jpg', ...array_slice($files, 2)], $this->getFiles());

        // 空文字で外す
        $result = $this->call('editThemeConfigs', ['logo' => '', 'mainImages' => [['number' => 1, 'image' => ''], ['number' => 2, 'image' => '']]]);
        $this->assertSame(['logo', 'mainImage1'], array_keys($result['changed']));
        $this->assertSame(array_slice($files, 4), $this->getFiles());
        $stored = $this->getStored();
        $this->assertSame('', $stored['logo']);
        $this->assertSame('会社名', $stored['logo_alt']);
        $this->assertSame([], preg_grep('/_delete\z/', array_keys($stored)));
    }

    /**
     * test 誤った値は、何も変更せずに断る
     */
    #[DataProvider('invalidDataProvider')]
    public function testInvalid(array $arguments, string $message)
    {
        $result = $this->call('editThemeConfigs', $arguments);
        $this->assertSame(['content'], array_keys($result));
        $this->assertStringContainsString($message, $result['content']);
        $this->assertSame(self::INITIAL, $this->getStored());
        $this->assertSame([], $this->getFiles());
    }

    /**
     * testInvalid 用のデータ
     */
    public static function invalidDataProvider(): array
    {
        return [
            '指定なし' => [[], '1つ以上'],
            '番号だけ' => [['mainImages' => [['number' => 1]]], '1つ以上'],
            '色の名前' => [['colorMain' => 'red', 'logoAlt' => '変更'], 'colorMain:'],
            '色に余分な文字' => [['colorSub' => '000;}a{'], 'colorSub:'],
            '外部のリンク' => [['logoLink' => 'https://example.com/'], 'logoLink:'],
            'プロトコル相対のリンク' => [['logoLink' => '//example.com/'], 'logoLink:'],
            'スクリプトのリンク' => [['mainImages' => [['number' => 2, 'link' => 'javascript:alert(1)']]], 'mainImageLink2:'],
            '長すぎる説明文' => [['logoAlt' => str_repeat('あ', 256)], 'logoAlt:'],
            '範囲外の番号' => [['mainImages' => [['number' => 6, 'alt' => 'a']]], '1から5'],
            '番号の重複' => [['mainImages' => [['number' => 1, 'alt' => 'a'], ['number' => 1, 'alt' => 'b']]], '同じ番号'],
            '画像ではない値' => [['logo' => 'logo.png'], 'ロゴの画像'],
        ];
    }

    /**
     * test 1枚でも使えない画像があれば、ほかの項目も含めて何も変更しない
     */
    public function testUnusableImage()
    {
        $result = $this->call('editThemeConfigs', [
            'colorMain' => 'ff0000',
            'logo' => $this->uploadImage(),
            'mainImages' => [['number' => 1, 'image' => TemporaryImageService::VALUE_PREFIX . str_repeat('a', 32)]],
        ]);
        $this->assertSame(['content'], array_keys($result));
        $this->assertSame(self::INITIAL, $this->getStored());
        $this->assertSame([], $this->getFiles());
    }

    /**
     * test 画像の中身が、使える形式で、名乗っている種類と同じかを確かめる
     */
    public function testValidateImage()
    {
        $tool = new ThemeConfigsTool();
        $gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
        $webp = base64_decode('UklGRiIAAABXRUJQVlA4IBYAAAAwAQCdASoBAAEADsD+JaQAA3AAAAAA');
        foreach([
            [$gif, 'image/gif', true], [$gif, 'image/png', false], [$webp, 'image/webp', false],
            ['<svg xmlns="http://www.w3.org/2000/svg"/>', 'image/svg+xml', false], ['text', 'image/png', false],
        ] as [$content, $type, $expected]) {
            $stream = new Stream('php://temp', 'wb+');
            $stream->write($content);
            $error = null;
            try {
                $this->execPrivateMethod($tool, 'validateImage', [new UploadedFile($stream, strlen($content), UPLOAD_ERR_OK, 'a', $type), 'ロゴ']);
            } catch (\Exception $e) {
                $error = $e->getMessage();
            }
            $this->assertSame($expected? null : 'ロゴの画像には、JPEG・PNG・GIF を指定してください。', $error);
        }
    }

    /**
     * test 色の変更に対応していないテーマでは、色だけを断る
     */
    public function testColorNotSupported()
    {
        $path = Plugin::path('BcThemeSample') . 'webroot' . DS . 'css' . DS . 'config.css';
        rename($path, $path . '.bak');
        try {
            $this->assertFalse($this->call('getThemeConfigs')['colorSupported']);
            $result = $this->call('editThemeConfigs', ['colorMain' => 'ff0000', 'logoAlt' => '変更']);
            $this->assertStringContainsString('色の変更に対応していません', $result['content']);
            $this->assertSame(self::INITIAL, $this->getStored());
            $this->assertArrayHasKey('changed', $this->call('editThemeConfigs', ['logoAlt' => '変更']));
        } finally {
            rename($path . '.bak', $path);
        }
    }

    /**
     * test ほかのグループは、アクセスルールで許可していても使えない
     */
    public function testNotAdmin()
    {
        UserGroupFactory::make([
            'id' => 2, 'name' => 'operators', 'title' => 'operators', 'auth_prefix' => 'Admin,Api/Admin',
            'auth_prefix_settings' => json_encode(['Admin' => ['type' => '2'], 'Api/Admin' => ['type' => '2']]),
        ])->persist();
        UserFactory::make(['id' => 2, 'name' => 'operator', 'email' => 'operator@example.com', 'status' => true])->persist();
        UsersUserGroupFactory::make(['user_id' => 2, 'user_group_id' => 2])->persist();
        foreach(['view' => 'GET', 'edit' => 'POST'] as $action => $method) {
            PermissionFactory::make([
                'user_group_id' => 2, 'url' => "/baser/api/admin/bc-theme-config/theme_configs/{$action}.json",
                'method' => $method, 'auth' => true, 'status' => true
            ])->persist();
        }
        foreach([2, null] as $userId) {
            McpContext::setLoginUserId($userId);
            $this->assertStringContainsString('システム管理グループ', $this->call('getThemeConfigs')['content']);
            $this->assertStringContainsString('システム管理グループ', $this->call('editThemeConfigs', ['colorMain' => 'ff0000'])['content']);
        }
        $this->assertSame(self::INITIAL, $this->getStored());
    }

    /**
     * test BcThemeConfig が無効なときは、ツールを登録しない
     */
    public function testNotLoaded()
    {
        $this->assertSame([ThemeConfigsTool::class], BcThemeConfigServer::getToolClasses());
        $plugin = Plugin::getCollection()->get('BcThemeConfig');
        Plugin::getCollection()->remove('BcThemeConfig');
        try {
            $this->assertSame([], BcThemeConfigServer::getToolClasses());
        } finally {
            Plugin::getCollection()->add($plugin);
        }
    }

}
