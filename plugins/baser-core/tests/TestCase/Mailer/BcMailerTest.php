<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.0.0
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BaserCore\Test\TestCase\Mailer;

use BaserCore\Mailer\BcMailer;
use BaserCore\Service\SiteConfigsServiceInterface;
use BaserCore\Test\Factory\ContentFactory;
use BaserCore\Test\Factory\SiteConfigFactory;
use BaserCore\Test\Factory\SiteFactory;
use BaserCore\TestSuite\BcTestCase;
use Cake\Routing\Router;

/**
 * Class BcMailerTest
 */
class BcMailerTest extends BcTestCase
{

    /**
     * @var BcMailer
     */
    public $BcMailer;

    /**
     * Set Up
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        SiteConfigFactory::make(['name' => 'email', 'value' => 'basertest@example.com'])->persist();
        SiteConfigFactory::make(['name' => 'admin-theme', 'value' => 'test theme'])->persist();
        SiteConfigFactory::make(['name' => 'smtp_host', 'value' => '3306'])->persist();
        SiteConfigFactory::make(['name' => 'smtp_user', 'value' => 'gmail.com'])->persist();
        SiteConfigFactory::make(['name' => 'smtp_password', 'value' => '123456'])->persist();
        SiteFactory::make(['id' => '1', 'theme' => 'BcFront', 'status' => true, 'title' => 'テストサイト'])->persist();
        ContentFactory::make(['id' => 1, 'plugin' => 'BcMail', 'type' => 'MailContent', 'entity_id' => 1, 'url' => '/contact/', 'site_id' => 1, 'lft' => 1, 'rght' => 2])->persist();
        Router::setRequest($this->getRequest('/contact/'));
        $this->BcMailer = new BcMailer();
    }

    /**
     * Tear Down
     *
     * @return void
     */
    public function tearDown(): void
    {
        parent::tearDown();
    }

    /**
     * test __construct
     */
    public function test__construct()
    {
        $this->assertEquals('BcFront', $this->BcMailer->viewBuilder()->getTheme());
        // 差出人の名前は、現在のサイトのタイトル
        $this->assertEquals(['basertest@example.com' => 'テストサイト'], $this->BcMailer->getFrom());
        // formal_name があればそちらを使う（4系から移したサイト）
        SiteConfigFactory::make(['name' => 'formal_name', 'value' => '正式名称'])->persist();
        $this->getService(SiteConfigsServiceInterface::class)->clearCache();
        $this->assertEquals(['basertest@example.com' => '正式名称'], (new BcMailer())->getFrom());
    }

    /**
     * test setEmailTransport
     */
    public function testSetEmailTransport()
    {
        $this->BcMailer->setEmailTransport();
        $this->assertEquals('Smtp', $this->BcMailer->getTransport()->getConfig('className'));
    }

    /**
     * test getPlugin
     */
    public function testGetPlugin()
    {
        $this->assertEquals('BaserCore', $this->BcMailer->getPlugin());
    }

    /**
     * test deliver
     */
    public function testDeliver()
    {
        $siteConfigsService = $this->getService(SiteConfigsServiceInterface::class);
        $siteConfigsService->sendTestMail(['email' => 'aa@ff.ccc'], 'test@test.com', 'メール送信テスト', 'メール送信テスト');
        $this->assertNotNull($this->BcMailer->getMessage());
    }


    /**
     * test isValidAdditionalParameters
     *
     * mail() の追加パラメータは sendmail のコマンドラインへ渡されるため、
     * エンベロープ送信者の指定（-f メールアドレス）以外は許可しない
     * @dataProvider isValidAdditionalParametersDataProvider
     */
    public function testIsValidAdditionalParameters($params, $expected)
    {
        $this->assertEquals($expected, BcMailer::isValidAdditionalParameters($params));
    }

    public static function isValidAdditionalParametersDataProvider()
    {
        return [
            ['-f admin@example.com', true],
            ['-fadmin@example.com', true],
            [' -f admin@example.com ', true],
            ['-f admin@example.com -X /var/www/html/webroot/shell.php', false],
            ['-X /tmp/log', false],
            ['-C /etc/passwd', false],
            ['-f admin@example.com;id', false],
            ['admin@example.com', false],
            ['', false],
        ];
    }
}
