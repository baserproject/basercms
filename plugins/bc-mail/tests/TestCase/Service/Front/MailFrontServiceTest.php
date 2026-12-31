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

namespace BcMail\Test\TestCase\Service\Front;

use BaserCore\Test\Factory\ContentFactory;
use BaserCore\Test\Factory\SiteConfigFactory;
use BaserCore\Test\Factory\SiteFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcFile;
use BcMail\Controller\MailFrontAppController;
use BcMail\Model\Entity\MailConfig;
use BcMail\Model\Entity\MailMessage;
use BcMail\Service\Front\MailFrontService;
use BcMail\Service\Front\MailFrontServiceInterface;
use BcMail\Service\MailContentsServiceInterface;
use BcMail\Service\MailFieldsServiceInterface;
use BcMail\Service\MailMessagesServiceInterface;
use BcMail\Test\Factory\MailFieldsFactory;
use BcMail\Test\Factory\MailMessagesFactory;
use BcMail\Test\Factory\MailContentFactory;
use BcMail\Test\Scenario\MailContentsScenario;
use BcMail\Test\Scenario\MailFieldsScenario;
use Cake\ORM\Entity;
use Cake\ORM\Exception\PersistenceFailedException;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\Http\Exception\ForbiddenException;
use Cake\ORM\TableRegistry;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use InvalidArgumentException;
use Laminas\Diactoros\UploadedFile;

/**
 * MailContentsServiceTest
 *
 * @property MailFrontService $MailFrontService
 */
class MailFrontServiceTest extends BcTestCase
{

    /**
     * ScenarioAwareTrait
     */
    use ScenarioAwareTrait;
    use IntegrationTestTrait;
    use EmailTrait;

    /**
     * set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->MailFrontService = $this->getService(MailFrontServiceInterface::class);
    }

    /**
     * tear down
     */
    public function tearDown(): void
    {
        parent::tearDown();
        unset($this->MailFrontService);
    }

    /**
     * test getAttachments
     */
    public function test_getAttachments()
    {
        // prepare
        $this->loadFixtureScenario(MailContentsScenario::class);
        $this->loadFixtureScenario(MailFieldsScenario::class);
        $mailMessagesService = $this->getService(MailMessagesServiceInterface::class);
        $settings = $mailMessagesService->MailMessages->getFileUploader()->settings;
        MailFieldsFactory::make([
            'id' => 99,
            'mail_content_id' => 1,
            'field_name' => 'file_99',
            'type' => 'file',
            'use_field' => 1,
        ])->persist();
        $MailFieldsService = $this->getService(MailFieldsServiceInterface::class);
        // normal case
        $mailMessage = new Entity([
            'name_1' => 'a',
            'name_2' => 'b',
            'file_99' => 'file.txt',
        ]);
        // get mail field list
        $mailFields = $MailFieldsService->getIndex(1)->all();
        // normal case
        $result = $this->MailFrontService->getAttachments($mailFields, $mailMessage);
        $expect = WWW_ROOT . 'files' . DS . $settings['saveDir'] . DS . 'file.txt';
        $this->assertEquals($expect, $result[0]);

        // abnormal case
        $mailMessage = new Entity([
            'name_1' => 'a',
            'name_2' => 'b'
        ]);
        $result = $this->MailFrontService->getAttachments($mailFields, $mailMessage);
        $this->assertEquals([], $result);
    }


    /**
     * test getThanksTemplate
     */
    public function test_getThanksTemplate()
    {
        // prepare
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(MailContentsScenario::class);
        $MailContentsService = $this->getService(MailContentsServiceInterface::class);
        $mailContent = $MailContentsService->get(1);
        $result = $this->MailFrontService->getThanksTemplate($mailContent);
        // normal case
        $this->assertEquals('Mail/default/submit', $result);
    }

    /**
     * test createMailData
     */
    public function test_createMailData()
    {
        // prepare
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(MailContentsScenario::class);
        $MailMessagesService = $this->getService(MailMessagesServiceInterface::class);
        MailMessagesFactory::make(
            [
                'id' => 1,
            ]
        )->persist();
        $mailMessages = $MailMessagesService->get(1);
        $mailConfig = new MailConfig([
            'name' => 'test_name',
            'value' => 'test value',
        ]);
        $MailContentsService = $this->getService(MailContentsServiceInterface::class);
        $mailContent = $MailContentsService->get(1);
        $MailFieldsService = $this->getService(MailFieldsServiceInterface::class);
        $mailFields = $MailFieldsService->getIndex(1)->all();
        // normal case
        $result = $this->MailFrontService->createMailData($mailConfig, $mailContent, $mailFields, $mailMessages, []);
        $this->assertEquals(1, $result['message']->id);
        $this->assertEquals('name_test', $result['content']->name);
        $this->assertEquals('description test', $result['mailContent']->description);
        $this->assertEquals('test_name', $result['mailConfig']->name);
        // clientIp が渡された場合、other['ip'] に設定される
        $result = $this->MailFrontService->createMailData($mailConfig, $mailContent, $mailFields, $mailMessages, ['clientIp' => '192.168.1.1']);
        $this->assertEquals('192.168.1.1', $result['other']['ip']);
        // clientIp が渡されない場合、other['ip'] は空文字
        $result = $this->MailFrontService->createMailData($mailConfig, $mailContent, $mailFields, $mailMessages, []);
        $this->assertEquals('', $result['other']['ip']);
    }
    /**
     * test getAdminMail
     */
    public function test_getAdminMail()
    {
        // prepare
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(MailContentsScenario::class);
        MailContentFactory::make([
            'id' => 111,
            'description' => 'description test',
            'sender_1' => 'sender_1',
            'sender_name' => 'name 111',
            'subject_user' => 'subject_user 111',
            'subject_admin' => 'subject_admin 111',
            'form_template' => 'default',
            'mail_template' => 'mail_default',
            'redirect_url' => '/',
            'ssl_on' => 0,
            'save_info' => 1,
        ])->persist();
        ContentFactory::make([
            'id' => 111,
            'name' => 'name_test',
            'plugin' => 'BcMail',
            'type' => 'MailContent',
            'url' => '/contact/',
            'site_id' => 1,
            'title' => 'title111',
            'entity_id' => 111,
            'parent_id' => 1,
            'rght' => 1,
            'lft' => 2,
            'status' => true,
            'created_date' => '2023-02-16 16:41:37',
        ])->persist();
        $MailContentsService = $this->getService(MailContentsServiceInterface::class);
        $mailContent = $MailContentsService->get(111);

        // normal case
        $result = $this->MailFrontService->getAdminMail($mailContent);
        $this->assertEquals('sender_1', $result);

        // abnormal case
        $mailContent = $MailContentsService->get(1);
        $this->expectException('TypeError');
        $result = $this->MailFrontService->getAdminMail($mailContent);
    }

    /**
     * test __construct
     */
    public function test_construct()
    {
        $this->MailFrontService->__construct();
        $this->assertInstanceOf(MailContentsServiceInterface::class, $this->MailFrontService->MailContentsService);
    }

    /**
     * test setupPreviewForIndex
     */
    public function test_setupPreviewForIndex()
    {
        // prepare
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(MailContentsScenario::class);
        $MailContentsService = $this->getService(MailContentsServiceInterface::class);
        $mailContent = $MailContentsService->get(1)->toArray();
        $controller = new MailFrontAppController(
            $this->getRequest('/contact/')
                ->withParam('entityId', 2)
                ->withParsedBody($mailContent)
        );
        // normal case
        $this->MailFrontService->setupPreviewForIndex($controller);
        $this->assertEquals('Mail/default/index', $controller->viewBuilder()->getTemplate());
        $vars = $controller->viewBuilder()->getVars();
        $this->assertArrayHasKey('mailContent', $vars);
        $this->assertArrayHasKey('title', $vars);
        $this->assertArrayHasKey('freezed', $vars);
        $this->assertArrayHasKey('mailFields', $vars);
        $this->assertArrayHasKey('mailMessage', $vars);
        $this->assertArrayHasKey('editLink', $vars);
        $this->assertArrayHasKey('currentWidgetAreaId', $vars);
        $this->assertEquals(1, $vars['mailContent']->id);
        $this->assertEquals('お問い合わせ', $vars['title']);

        // リンクから開いた場合（POSTデータなし）は、保存されている内容を表示する
        $controller = new MailFrontAppController($this->getRequest('/contact/')->withParam('entityId', 1));
        $this->MailFrontService->setupPreviewForIndex($controller);
        $this->assertEquals('Mail/default/index', $controller->viewBuilder()->getTemplate());
        $this->assertEquals('お問い合わせ', $controller->viewBuilder()->getVar('title'));
        $this->assertEquals(1, $controller->viewBuilder()->getVar('mailContent')->id);

        // 公開していない場合は、編集画面を使えなければ表示しない
        $controller = new MailFrontAppController($this->getRequest('/contact/')->withParam('entityId', 1)->withParsedBody($mailContent));
        TableRegistry::getTableLocator()->get('BaserCore.Contents')->updateAll(['status' => false], ['type' => 'MailContent']);
        $this->expectException(ForbiddenException::class);
        $this->MailFrontService->setupPreviewForIndex($controller);
    }

    /**
     * test getViewVarsForIndex
     */
    public function test_getViewVarsForIndex()
    {
        // prepare
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(MailContentsScenario::class);
        $this->loadFixtureScenario(MailFieldsScenario::class);
        $MailContentsService = $this->getService(MailContentsServiceInterface::class);
        $mailContent = $MailContentsService->get(1);
        $MailMessagesService = $this->getService(MailMessagesServiceInterface::class);
        MailMessagesFactory::make(
            [
                'id' => 1,
            ]
        )->persist();
        $mailMessage = $MailMessagesService->get(1);
        // normal case
        $result = $this->MailFrontService->getViewVarsForIndex($mailContent, $mailMessage);
        $this->assertEquals(false, $result['freezed']);
        $this->assertEquals(1, $result['mailContent']->id);
        $this->assertCount(3, $result['mailFields']);
        $this->assertEquals(1, $result['mailMessage']->id);
        $this->assertEquals(null, $result['editLink']);
    }

    /**
     * test getViewVarsForConfirm
     */
    public function test_getViewVarsForConfirm()
    {
        // prepare
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(MailContentsScenario::class);
        $this->loadFixtureScenario(MailFieldsScenario::class);
        $MailContentsService = $this->getService(MailContentsServiceInterface::class);
        $mailContent = $MailContentsService->get(1);
        $MailMessagesService = $this->getService(MailMessagesServiceInterface::class);
        MailMessagesFactory::make(
            [
                'id' => 1,
            ]
        )->persist();
        $mailMessage = $MailMessagesService->get(1);
        // normal case
        $result = $this->MailFrontService->getViewVarsForConfirm($mailContent, $mailMessage);
        $this->assertEquals(false, $result['error']);
        $this->assertEquals(true, $result['freezed']);
        $this->assertEquals(1, $result['mailContent']->id);
        $this->assertCount(3, $result['mailFields']);
        $this->assertEquals(1, $result['mailMessage']->id);
        $this->assertEquals(null, $result['editLink']);
    }

    /**
     * test _checkDirectoryRraversal
     */
    public function test_checkDirectoryRraversal()
    {
        // prepare
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(MailContentsScenario::class);
        $this->loadFixtureScenario(MailFieldsScenario::class);
        MailFieldsFactory::make(
            [
                'id' => '99',
                'mail_content_id' => 1,
                'no' => '19',
                'name' => 'ルートその他',
                'field_name' => 'file_1',
                'type' => 'file',
                'before_attachment' => '',
                'after_attachment' => '',
                'options' => 'maxFileSize|1|fileExt|jpg',
                'class' => '',
                'default_value' => '',
                'description' => '',
                'group_field' => 'root',
                'valid_ex' => 'VALID_MAX_FILE_SIZE,VALID_FILE_EXT',
                'auto_convert' => '',
                'not_empty' => 0,
                'use_field' => 1,
                'no_send' => 0,
            ],
        )->persist();
        $pathTest = TMP . 'test' . DS;
        //テストファイルを作成
        (new BcFile($pathTest . 'test.txt'))->create();
        $testFile = $pathTest . 'test.txt';

        // normal case
        $postData = [
            'name_1' => '1',
            'name_2' => '2',
            'file_1' => $testFile
        ];
        $result = $this->execPrivateMethod($this->MailFrontService, '_checkDirectoryRraversal', [1, $postData]);
        $this->assertTrue($result);

        // 使う項目が 0 件のフォームは、検証するファイルが無いため通す
        $result = $this->execPrivateMethod($this->MailFrontService, '_checkDirectoryRraversal', [999, ['name_1' => '1']]);
        $this->assertTrue($result);
    }

    /**
     * test confirm
     */
    public function test_confirm()
    {
        // prepare
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(MailContentsScenario::class);
        $this->loadFixtureScenario(MailFieldsScenario::class);
        $MailContentsService = $this->getService(MailContentsServiceInterface::class);
        $mailContent = $MailContentsService->get(1);

        // normal case
        $postData = [
            'name_1' => 'Nghiem 1',
            'name_2' => 'Nghiem 2',
        ];
        $result = $this->MailFrontService->confirm($mailContent, $postData);
        $this->assertInstanceOf(MailMessage::class, $result);
        $this->assertEquals('Nghiem 1', $result['name_1']);
    }

    /**
     * test confirm keeps tmp field on validation error
     */
    public function test_confirmKeepsTmpFieldOnValidationError()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(MailContentsScenario::class);
        $this->loadFixtureScenario(MailFieldsScenario::class);

        MailFieldsFactory::make([
            'id' => 98,
            'mail_content_id' => 1,
            'name' => '添付',
            'field_name' => 'file_1',
            'type' => 'file',
            'use_field' => 1,
            'valid' => 0,
            'options' => 'fileExt|jpg',
            'valid_ex' => 'VALID_FILE_EXT',
        ])->persist();
        MailFieldsFactory::make([
            'id' => 99,
            'mail_content_id' => 1,
            'name' => '必須項目',
            'field_name' => 'required_name',
            'type' => 'text',
            'use_field' => 1,
            'valid' => 1,
        ])->persist();

        $tmpFile = tempnam('/tmp', 'mail_front_service_');
        $jpgFile = $tmpFile . '.jpg';
        rename($tmpFile, $jpgFile);
        file_put_contents($jpgFile, 'dummy');
        $jpgFileSize = filesize($jpgFile);
        $upload = new UploadedFile(
            $jpgFile,
            $jpgFileSize,
            UPLOAD_ERR_OK,
            'dummy.jpg',
            'image/jpeg'
        );

        $mailMessagesService = $this->getService(MailMessagesServiceInterface::class);
        $mailMessagesService->createTable(1);
        try {
            $postData = [
                'name_1' => '姓',
                'name_2' => '名',
                'required_name' => '',
                'file_1' => $upload,
            ];
            $mailMessagesService->setup(1, $postData);

            $MailContentsService = $this->getService(MailContentsServiceInterface::class);
            $mailContent = $MailContentsService->get(1);

            $this->expectException(PersistenceFailedException::class);
            $this->MailFrontService->confirm($mailContent, $postData);
        } catch (PersistenceFailedException $e) {
            $entity = $e->getEntity();
            $this->assertNotEmpty($entity->get('file_1_tmp'));
            $this->assertStringEndsWith('.jpg', $entity->get('file_1_tmp'));
            throw $e;
        } finally {
            if (is_file($jpgFile)) {
                unlink($jpgFile);
            }
            $mailMessagesService->dropTable(1);
        }
    }

    /**
     * test confirm keeps tmp field on success
     */
    public function test_confirmKeepsTmpFieldOnSuccess()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(MailContentsScenario::class);
        $this->loadFixtureScenario(MailFieldsScenario::class);

        MailFieldsFactory::make([
            'id' => 97,
            'mail_content_id' => 1,
            'name' => '添付',
            'field_name' => 'file_1',
            'type' => 'file',
            'use_field' => 1,
            'valid' => 0,
            'options' => 'fileExt|jpg',
            'valid_ex' => 'VALID_FILE_EXT',
        ])->persist();

        $tmpFile = tempnam('/tmp', 'mail_front_service_success_');
        $jpgFile = $tmpFile . '.jpg';
        rename($tmpFile, $jpgFile);
        file_put_contents($jpgFile, 'dummy');
        $jpgFileSize = filesize($jpgFile);
        $upload = new UploadedFile(
            $jpgFile,
            $jpgFileSize,
            UPLOAD_ERR_OK,
            'dummy.jpg',
            'image/jpeg'
        );

        $mailMessagesService = $this->getService(MailMessagesServiceInterface::class);
        $mailMessagesService->createTable(1);
        try {
            $postData = [
                'name_1' => '姓',
                'name_2' => '名',
                'file_1' => $upload,
            ];
            $mailMessagesService->setup(1, $postData);

            $MailContentsService = $this->getService(MailContentsServiceInterface::class);
            $mailContent = $MailContentsService->get(1);

            $result = $this->MailFrontService->confirm($mailContent, $postData);

            $this->assertInstanceOf(MailMessage::class, $result);
            $this->assertNotEmpty($result->get('file_1_tmp'));
            $this->assertNotEmpty($result->get('file_1'));
        } finally {
            if (is_file($jpgFile)) {
                unlink($jpgFile);
            }
            $mailMessagesService->dropTable(1);
        }
    }

    /**
     * test confirm keeps existing tmp field without re-upload
     */
    public function test_confirmKeepsExistingTmpFieldWithoutReupload()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(MailContentsScenario::class);
        $this->loadFixtureScenario(MailFieldsScenario::class);

        MailFieldsFactory::make([
            'id' => 96,
            'mail_content_id' => 1,
            'name' => '添付',
            'field_name' => 'file_1',
            'type' => 'file',
            'use_field' => 1,
            'valid' => 0,
            'options' => 'fileExt|jpg',
            'valid_ex' => 'VALID_FILE_EXT',
        ])->persist();

        $mailMessagesService = $this->getService(MailMessagesServiceInterface::class);
        $mailMessagesService->createTable(1);
        $postData = [
            'name_1' => '姓',
            'name_2' => '名',
            'file_1_tmp' => '1_file_1234567890.jpg',
        ];
        $mailMessagesService->setup(1, $postData);

        // rollback 後に再送される hidden 値だけの状態を再現
        $entity = $mailMessagesService->MailMessages->newEntity($postData);
        $this->assertEquals('1_file_1234567890.jpg', $entity->get('file_1_tmp'));

        $MailContentsService = $this->getService(MailContentsServiceInterface::class);
        $mailContent = $MailContentsService->get(1);

        $result = $this->MailFrontService->confirm($mailContent, $postData);

        $this->assertEquals('1_file_1234567890.jpg', $result->get('file_1_tmp'));
    }

    /**
     * test getUserMail
     */
    public function test_getUserMail()
    {
        // prepare
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(MailContentsScenario::class);
        $this->loadFixtureScenario(MailFieldsScenario::class);
        // add mail field with type = email
        MailFieldsFactory::make([
            'id' => 99,
            'mail_content_id' => 1,
            'name' => 'email',
            'field_name' => 'email_1',
            'type' => 'email',
            'use_field' => 1,
        ])->persist();
        $MailFieldsService = $this->getService(MailFieldsServiceInterface::class);
        // get mail field list
        $mailFields = $MailFieldsService->getIndex(1)->all();
        // create mail message
        MailMessagesFactory::make(
            [
                'id' => 1,
            ]
        )->persist();
        $MailMessagesService = $this->getService(MailMessagesServiceInterface::class);
        $MailMessagesService->construction(1);
        $MailContentsService = $this->getService(MailContentsServiceInterface::class);
        $mailContent = $MailContentsService->get(1);
        $postData = [
            'id' => 2,
            'test' => 'Nghiem1',
            'name_1' => 'Nghiem2',
            'name_2' => 'Nghiem3',
            'sex' => 'Nghiem4',
            'email_1' => 'nghiem@example.com',
        ];
        $mailMessage = $MailMessagesService->create($mailContent, $postData);

        // normal case
        $result = $this->MailFrontService->getUserMail($mailFields, $mailMessage);
        $this->assertEquals('nghiem@example.com', $result);

        // abnormal case
        $mailMessage = $MailMessagesService->get(1);
        $result = $this->MailFrontService->getUserMail($mailFields, $mailMessage);
        $this->assertEquals('', $result);
    }

    /**
     * test getUserMail - タイプ「Eメール」以外の値・複数宛先を採用しないこと（GHSA-w47c-4g8m-gjv9 関連）
     *
     * 自動返信メールの宛先は投稿者入力に由来するため、
     * - タイプ「Eメール」の項目の値のみ採用する（email / email_1 へのフォールバックは行わない）
     * - カンマ区切りの複数アドレス、改行を含む値は採用しない（第三者へのメール中継防止）
     * - 正しいメールアドレス形式でない値は採用しない
     */
    public function test_getUserMail_rejectsMultipleAndFallback()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(MailContentsScenario::class);
        $this->loadFixtureScenario(MailFieldsScenario::class);
        $MailFieldsService = $this->getService(MailFieldsServiceInterface::class);
        // MailFieldsScenario には type=email の項目も email / email_1 という項目も無い
        $mailFields = $MailFieldsService->getIndex(1)->all();
        foreach($mailFields as $mailField) {
            $this->assertNotEquals('email', $mailField->type);
            $this->assertNotContains($mailField->field_name, ['email', 'email_1']);
        }

        // 未定義の email / email_1 が POST されてもフォールバックしない
        $mailMessage = new MailMessage(['name_1' => 'test', 'email' => 'attacker@example.com', 'email_1' => 'attacker2@example.com']);
        $this->assertEquals('', $this->MailFrontService->getUserMail($mailFields, $mailMessage));

        // タイプ「テキスト」の email 項目が定義されていても採用しない
        MailFieldsFactory::make([
            'id' => 98,
            'mail_content_id' => 1,
            'name' => 'email',
            'field_name' => 'email',
            'type' => 'text',
            'use_field' => 1,
        ])->persist();
        $mailFields = $MailFieldsService->getIndex(1)->all();
        $mailMessage = new MailMessage(['email' => 'user@example.com']);
        $this->assertEquals('', $this->MailFrontService->getUserMail($mailFields, $mailMessage));

        // type=email の項目を追加
        MailFieldsFactory::make([
            'id' => 99,
            'mail_content_id' => 1,
            'name' => 'email',
            'field_name' => 'user_email',
            'type' => 'email',
            'use_field' => 1,
        ])->persist();
        $mailFields = $MailFieldsService->getIndex(1)->all();

        // 単一の正しいアドレスは採用する（前後の空白は除去）
        $mailMessage = new MailMessage(['user_email' => ' user@example.com ']);
        $this->assertEquals('user@example.com', $this->MailFrontService->getUserMail($mailFields, $mailMessage));

        // 複数アドレス・改行・不正な形式は採用しない
        foreach([
            'user@example.com,other@example.com',
            'user@example.com, other@example.com',
            "user@example.com\nBcc: other@example.com",
            'not-an-email',
        ] as $value) {
            $mailMessage = new MailMessage(['user_email' => $value]);
            $this->assertEquals('', $this->MailFrontService->getUserMail($mailFields, $mailMessage), $value);
        }
    }

    /**
     * test getEditLink
     */
    public function test_getEditLink()
    {
        // prepare
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(MailContentsScenario::class);
        $result = $this->MailFrontService->getEditLink(1);

        // normal case
        $this->assertEquals(
            [
                'prefix' => 'Admin',
                'plugin' => 'BcMail',
                'controller' => 'MailContents',
                'action' => 'edit',
                1
            ], $result
        );
    }

    /**
     * test getUnpublishTemplate
     */
    public function test_getUnpublishTemplate()
    {
        // prepare
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(MailContentsScenario::class);
        $MailContentsService = $this->getService(MailContentsServiceInterface::class);
        $mailContent = $MailContentsService->get(1);
        $result = $this->MailFrontService->getUnpublishTemplate($mailContent);

        // normal case
        $this->assertEquals('Mail/default/unpublish', $result);
    }

    /**
     * test getConfirmTemplate
     */
    public function test_getConfirmTemplate()
    {
        // 準備
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(MailContentsScenario::class);
        $MailContentsService = $this->getService(MailContentsServiceInterface::class);
        $mailContent = $MailContentsService->get(1);
        $result = $this->MailFrontService->getConfirmTemplate($mailContent);
        // 正常系実行
        $this->assertEquals('Mail/default/confirm', $result);
    }

    /**
     * test getIndexTemplate
     */
    public function test_getIndexTemplate()
    {
        // 準備
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(MailContentsScenario::class);
        $MailContentsService = $this->getService(MailContentsServiceInterface::class);
        $mailContent = $MailContentsService->get(1);
        $result = $this->MailFrontService->getIndexTemplate($mailContent);
        // 正常系実行
        $this->assertEquals('Mail/default/index', $result);
    }

    /**
     * test sendMail
     */
    /**
     * test getMailMessageMailer
     *
     * 公開API から送るとリクエストのサイトがメインサイトになるため、
     * メールフォームのサイトのテーマでメールを組み立てること
     */
    public function test_getMailMessageMailer()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        SiteConfigFactory::make(['name' => 'email', 'value' => 'basertest@example.com'])->persist();
        SiteFactory::make(['id' => 2, 'name' => 'sub', 'alias' => 'sub', 'theme' => 'BcPluginSample', 'status' => true])->persist();
        MailContentFactory::make(['id' => 99, 'form_template' => 'default', 'mail_template' => 'mail_default'])->persist();
        ContentFactory::make([
            'plugin' => 'BcMail',
            'type' => 'MailContent',
            'url' => '/sub/form/',
            'site_id' => 2,
            'entity_id' => 99,
            'status' => true,
        ])->persist();
        $mailContent = $this->getService(MailContentsServiceInterface::class)->get(99);

        $mailer = $this->execPrivateMethod($this->MailFrontService, 'getMailMessageMailer', [$mailContent]);
        $this->assertEquals('BcPluginSample', $mailer->viewBuilder()->getTheme());
        $this->assertEquals('BaserCore.BcFrontEmail', $mailer->viewBuilder()->getClassName());

        // メールフォームのサイトにテーマが無いときは、リクエストのサイトのテーマのまま
        $mailContent->content->site->theme = '';
        $mailer = $this->execPrivateMethod($this->MailFrontService, 'getMailMessageMailer', [$mailContent]);
        $this->assertNotEquals('BcPluginSample', $mailer->viewBuilder()->getTheme());
    }

    public function test_sendMail()
    {
        // prepare
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(MailContentsScenario::class);
        $this->loadFixtureScenario(MailFieldsScenario::class);
        SiteConfigFactory::make(['name' => 'email', 'value' => 'basertest@example.com'])->persist();
        $MailContentsService = $this->getService(MailContentsServiceInterface::class);
        $MailMessagesService = $this->getService(MailMessagesServiceInterface::class);
        MailMessagesFactory::make(
            [
                'id' => 1,
            ]
        )->persist();
        $mailMessage = $MailMessagesService->get(1);
        MailContentFactory::make([
            'id' => 99,
            'description' => 'description test 99',
            'sender_name' => '送信先名を入力してください99',
            'subject_user' => 'お問い合わせ頂きありがとうございます99',
            'subject_admin' => 'お問い合わせを頂きました99',
            'form_template' => 'default',
            'mail_template' => 'mail_default',
            'sender_1' => 't@gm.com',
            'redirect_url' => '/',
        ])->persist();
        ContentFactory::make([
            'name' => 'name_test',
            'plugin' => 'BcMail',
            'type' => 'MailContent',
            'url' => '/form/',
            'site_id' => 1,
            'title' => 'テスト',
            'entity_id' => 99,
            'rght' => 1,
            'lft' => 2,
            'status' => true,
            'created_date' => '2023-02-16 16:41:37',
        ])->persist();
        // normal case
        $mailContent = $MailContentsService->get(99);
        $this->MailFrontService->sendMail($mailContent, $mailMessage, ['clientIp' => '192.168.1.1']);
        $this->assertMailSentTo('t@gm.com');
        $this->assertMailSubjectContains('お問い合わせを頂きました99');
        // 管理者宛メールにIPアドレスが含まれていること
        $this->assertMailContainsText('192.168.1.1');
    }

    /**
     * test isAccepting
     */
    public function test_isAccepting()
    {
        // 準備
        $this->loadFixtureScenario(InitAppScenario::class);
        MailContentFactory::make([
            'id' => 99,
            'description' => 'description test 99',
            'sender_name' => '送信先名を入力してください',
            'subject_user' => 'お問い合わせ頂きありがとうございます',
            'subject_admin' => 'お問い合わせを頂きました',
            'form_template' => 'default',
            'mail_template' => 'mail_default',
            'redirect_url' => '/',
            'publish_begin' => strtotime(date('Y-m-d H:i:s') . "-1 week"),
            'publish_end' => strtotime(date('Y-m-d H:i:s') . "+1 week"),
        ])->persist();
        ContentFactory::make([
            'name' => 'name_test',
            'plugin' => 'BcMail',
            'type' => 'MailContent',
            'url' => '/form/',
            'title' => 'テスト',
            'entity_id' => 99,
            'rght' => 1,
            'lft' => 2,
            'status' => true,
            'created_date' => '2023-02-16 16:41:37',
        ])->persist();
        $MailContentsService = $this->getService(MailContentsServiceInterface::class);
        $mailContent = $MailContentsService->get(99);
        // 正常系実行
        $result = $this->MailFrontService->isAccepting($mailContent);
        $this->assertTrue($result);
        // 非常系実行
        MailContentFactory::make([
            'id' => 999,
            'description' => 'description test 999',
            'sender_name' => '送信先名を入力してください',
            'subject_user' => 'お問い合わせ頂きありがとうございます',
            'subject_admin' => 'お問い合わせを頂きました',
            'form_template' => 'default',
            'mail_template' => 'mail_default',
            'redirect_url' => '/',
            'publish_begin' => strtotime(date('Y-m-d H:i:s') . "+1 week"),
            'publish_end' => strtotime(date('Y-m-d H:i:s') . "-1 week"),
        ])->persist();
        ContentFactory::make([
            'name' => 'name_test',
            'plugin' => 'BcMail',
            'type' => 'MailContent',
            'url' => '/form/',
            'title' => 'テスト',
            'entity_id' => 999,
            'rght' => 1,
            'lft' => 2,
            'status' => true,
            'created_date' => '2023-02-16 16:41:37',
        ])->persist();
        $mailContent = $MailContentsService->get(999);
        $result = $this->MailFrontService->isAccepting($mailContent);
        $this->assertFalse($result);
    }

}
