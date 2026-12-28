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

use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BcMcp\Service\TemporaryFileService;
use Cake\TestSuite\IntegrationTestTrait;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use Laminas\Diactoros\UploadedFile;

/**
 * FileUploadsControllerTest
 *
 * 画像用のリンクと違う点だけを確認する
 */
class FileUploadsControllerTest extends BcTestCase
{
    use IntegrationTestTrait;
    use ScenarioAwareTrait;

    /**
     * test ファイルを上げる
     */
    public function testUpload()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->enableSecurityToken();
        $this->setUnlockedFields(['images', 'remove']);
        $this->enableCsrfToken();
        $service = new TemporaryFileService();
        $token = $service->create(1)['token'];
        $url = '/baser/admin/bc-mcp/file_uploads/' . $token;
        try {
            $this->get($url);
            $this->assertRedirectContains('/baser/admin/baser-core/users/login');

            $this->loginAdmin($this->getRequest('/baser/admin'));
            $this->get($url);
            $this->assertResponseOk();
            $this->assertResponseContains('ファイルのアップロード');
            $this->assertResponseContains('data-label="ファイル" data-unit="個"');
            $this->assertResponseContains('.pdf');

            $post = function(string $name, string $content) use ($url) {
                $path = tempnam(sys_get_temp_dir(), 'bcmcp');
                file_put_contents($path, $content);
                $file = new UploadedFile($path, strlen($content), UPLOAD_ERR_OK, $name);
                $this->configRequest(['files' => ['images' => [$file]], 'headers' => ['Accept' => 'application/json']]);
                $this->post($url);
                unset($this->_request['files'], $this->_request['headers']);
            };
            $post('会社案内.pdf', '%PDF-1.7');
            $this->assertResponseOk();
            $post('会社案内.pdf', 'pdf');
            $this->assertResponseCode(422);
            $this->assertSame(['会社案内.pdf'], array_column($service->find($token, 1)['images'], 'name'));

            // 画像用の画面では使えない
            $this->get('/baser/admin/bc-mcp/image_uploads/' . $token);
            $this->assertResponseCode(404);
            $this->get('/baser/admin/bc-mcp/file_uploads/' . str_repeat('0', 64));
            $this->assertResponseCode(404);
            $this->assertResponseContains('このリンクは使えません');
        } finally {
            $service->delete($token);
        }
    }

}
