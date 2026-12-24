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

namespace BcMcp\Test\TestCase\Controller\Admin;

use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BcMcp\Service\TemporaryImageService;
use Cake\TestSuite\IntegrationTestTrait;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * ImageUploadsControllerTest
 */
class ImageUploadsControllerTest extends BcTestCase
{
    use IntegrationTestTrait;
    use ScenarioAwareTrait;

    /**
     * @var TemporaryImageService
     */
    private $service;

    /**
     * @var string[]
     */
    private $tokens = [];

    /**
     * set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->loadFixtureScenario(InitAppScenario::class);
        // アクセスルールを持たないグループのユーザー
        UserGroupFactory::make([
            'id' => 2, 'name' => 'operators', 'title' => 'operators', 'auth_prefix' => 'Admin',
            'auth_prefix_settings' => json_encode(['Admin' => ['type' => '2']]),
        ])->persist();
        UserFactory::make(['id' => 2, 'name' => 'operator', 'email' => 'operator@example.com', 'status' => true])->persist();
        UsersUserGroupFactory::make(['user_id' => 2, 'user_group_id' => 2])->persist();
        $this->service = new TemporaryImageService();
        $this->enableSecurityToken();
        $this->enableCsrfToken();
    }

    /**
     * tear down
     */
    public function tearDown(): void
    {
        foreach($this->tokens as $token) $this->service->delete($token);
        parent::tearDown();
    }

    /**
     * リンクを作り、その URL を取得する
     */
    private function createUrl(int $userId): string
    {
        $this->tokens[] = $token = $this->service->create($userId)['token'];
        return '/baser/admin/bc-mcp/image_uploads/' . $token;
    }

    /**
     * 画像を送る
     */
    private function postImage(string $url, string $content): void
    {
        $path = TMP . 'mcp_upload_test.png';
        file_put_contents($path, $content);
        $this->setUploadFileToRequest('image', $path);
        $this->post($url, ['image' => '']);
        if (is_file($path)) unlink($path);
        $this->clearFiles();
    }

    /**
     * 送信するファイルの指定を取り消す（取り消さないと次のリクエストにも付く）
     */
    private function clearFiles(): void
    {
        $_FILES = [];
        unset($this->_request['files']);
    }

    /**
     * PNG 画像
     */
    private function png(): string
    {
        ob_start();
        imagepng(imagecreatetruecolor(4, 3));
        return ob_get_clean();
    }

    /**
     * test 未ログインの場合はログイン画面へ移動し、元の URL を引き継ぐ
     */
    public function testRequiresLogin()
    {
        $url = $this->createUrl(1);
        $this->get($url);
        $this->assertRedirectContains('/baser/admin/baser-core/users/login');
        $this->assertRedirectContains(rawurlencode($url));
    }

    /**
     * test アクセスルールを持たないユーザーでも、自分のリンクなら画像を上げられる
     */
    public function testUpload()
    {
        $url = $this->createUrl(2);
        $this->loginAdmin($this->getRequest('/baser/admin'), 2);
        $this->get($url);
        $this->assertResponseOk();
        $this->assertResponseContains('type="file"');
        $this->assertResponseNotContains('アップロードしました');
        // 入力欄が改ざん検知の対象に残っていると、ブラウザからの送信が拒否される
        $this->assertMatchesRegularExpression('/name="_Token\[unlocked\]"[^>]*value="[^"]*image/', (string)$this->_response->getBody());

        $this->postImage($url, $this->png());
        $this->assertRedirectContains($url);
        $record = $this->service->find($this->tokens[0], 2);
        $this->assertSame(IMAGETYPE_PNG, $record['image_type']);

        $this->get($url);
        $this->assertResponseContains('アップロードしました');
    }

    /**
     * test 受け付けられないファイルは預からない
     */
    public function testUploadInvalidFile()
    {
        $url = $this->createUrl(1);
        $this->loginAdmin($this->getRequest('/baser/admin'));
        $this->postImage($url, '<?php phpinfo();');
        $this->assertRedirectContains($url);
        $this->assertNull($this->service->find($this->tokens[0], 1)['image_type']);
        $this->assertStringContainsString('対応していない形式', json_encode($_SESSION['Flash'] ?? '', JSON_UNESCAPED_UNICODE));

        // ファイルを選ばずに送信した場合
        $this->post($url, ['image' => '']);
        $this->assertRedirectContains($url);
        $this->assertNull($this->service->find($this->tokens[0], 1)['image_type']);
    }

    /**
     * test 他人のリンクと存在しないリンクは、同じ表示で断る
     */
    public function testUnavailable()
    {
        $url = $this->createUrl(1);
        $this->loginAdmin($this->getRequest('/baser/admin'), 2);
        foreach([$url, '/baser/admin/bc-mcp/image_uploads/' . str_repeat('0', 64), '/baser/admin/bc-mcp/image_uploads/abc'] as $target) {
            $this->get($target);
            $this->assertResponseCode(404);
            $this->assertResponseContains('このリンクは使えません');
            $this->postImage($target, $this->png());
            $this->assertResponseCode(404);
        }
        $this->assertNull($this->service->find($this->tokens[0], 1)['image_type']);
    }

}
