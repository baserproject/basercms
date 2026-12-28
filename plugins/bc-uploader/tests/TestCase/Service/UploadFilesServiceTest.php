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

namespace BcUploader\Test\TestCase\Service;

use BaserCore\Error\BcException;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcContainerTrait;
use BaserCore\Utility\BcFile;
use BcUploader\Model\Table\UploaderFilesTable;
use BcUploader\Service\UploaderConfigsServiceInterface;
use BcUploader\Service\UploaderFilesService;
use BcUploader\Service\UploaderFilesServiceInterface;
use BcUploader\Test\Factory\UploaderConfigFactory;
use BcUploader\Test\Scenario\UploaderFilesScenario;
use Cake\ORM\TableRegistry;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use BcUploader\Test\Factory\UploaderCategoryFactory;
use BcUploader\Test\Factory\UploaderFileFactory;
use Laminas\Diactoros\UploadedFile;

/**
 * UploadFilesServiceTest
 * @property UploaderFilesService $UploaderFilesService
 */
class UploadFilesServiceTest extends BcTestCase
{

    /**
     * Trait
     */
    use ScenarioAwareTrait;
    use BcContainerTrait;

    /**
     * set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->UploaderFilesService = $this->getService(UploaderFilesServiceInterface::class);
    }

    /**
     * tear down
     */
    public function tearDown(): void
    {
        parent::tearDown();
        $this->truncateTable('uploader_categories');
        $this->truncateTable('uploader_files');
    }

    /**
     * test construct
     */
    public function test_construct()
    {
        $this->UploaderFilesService->__construct();
        $this->assertInstanceOf(UploaderFilesTable::class, $this->UploaderFilesService->UploaderFiles);
        $this->assertInstanceOf(UploaderConfigsServiceInterface::class, $this->UploaderFilesService->uploaderConfigsService);

    }

    /**
     * test getIndex
     */
    public function test_getIndex()
    {
        //準備
        $this->loadFixtureScenario(UploaderFilesScenario::class);

        //正常系実行: パラメータなしで
        $result = $this->UploaderFilesService->getIndex([])->all();
        $this->assertCount(6, $result);
        //正常系実行: numパラメータを入れる
        $result = $this->UploaderFilesService->getIndex(['num' => 2])->all();
        $this->assertCount(2, $result);
        //正常系実行: nameパラメータを入れる
        $result = $this->UploaderFilesService->getIndex(['name' => 'a'])->all();
        $this->assertCount(1, $result);
        //正常系実行: uploader_typeパラメータを入れる
        $result = $this->UploaderFilesService->getIndex(['uploader_type' => 'img'])->all();
        $this->assertCount(6, $result);

    }

    /**
     * test createAdminIndexConditions
     */
    public function test_createAdminIndexConditions()
    {
        $this->loadFixtureScenario(UploaderFilesScenario::class);
        //正常系実行
        $param = [
            'conditions' => [
                'alt' => 'a'
            ],
            'uploader_category_id' => 1,
            'uploader_type' => 'img',
            'name' => 'a',
        ];
        $result = $this->execPrivateMethod($this->UploaderFilesService, 'createAdminIndexConditions', [$param]);
        $this->assertIsArray($result);
        $this->assertEquals('a', $result['alt']);
        $this->assertEquals(1, $result['UploaderFiles.uploader_category_id']);
        $this->assertEquals([
            ['UploaderFiles.name LIKE' => '%.png'],
            ['UploaderFiles.name LIKE' => '%.jpg'],
            ['UploaderFiles.name LIKE' => '%.jpeg'],
            ['UploaderFiles.name LIKE' => '%.gif']
        ], $result['or']);
        $this->assertEquals([
            'or' => [
                ['UploaderFiles.name LIKE' => '%a%'],
                ['UploaderFiles.alt LIKE' => '%a%'],
            ]
        ], $result['and']);
        //uploader_typeを変えるケース
        $param = [
            'uploader_type' => 'etc',
        ];
        $result = $this->execPrivateMethod($this->UploaderFilesService, 'createAdminIndexConditions', [$param]);
        $this->assertEquals([
            ['UploaderFiles.name NOT LIKE' => '%.png'],
            ['UploaderFiles.name NOT LIKE' => '%.jpg'],
            ['UploaderFiles.name NOT LIKE' => '%.jpeg'],
            ['UploaderFiles.name NOT LIKE' => '%.gif']
        ], $result['and']);

    }

    /**
     * test getControlSource
     */
    public function test_getControlSource()
    {
        //準備
        //フィクチャーからデーターを生成: UploaderCategory
        UploaderCategoryFactory::make(['id' => 1, 'name' => 'blog'])->persist();
        UploaderCategoryFactory::make(['id' => 2, 'name' => 'contact'])->persist();
        UploaderCategoryFactory::make(['id' => 3, 'name' => 'service'])->persist();
        //フィクチャーからデーターを生成: User
        UserFactory::make(['id' => 1, 'name' => 'test user1', 'nickname' => 'Nghiem1'])->persist();
        UserFactory::make(['id' => 2, 'name' => 'test user2', 'nickname' => 'Nghiem2'])->persist();
        UserFactory::make(['id' => 3, 'name' => 'test user3', 'nickname' => 'Nghiem3'])->persist();

        //正常系実行: user_idパラメータを入れる
        $result = $this->UploaderFilesService->getControlSource('user_id');
        $this->assertIsArray($result);
        $this->assertCount(3, $result);
        $this->assertEquals('Nghiem1', $result[1]);
        //正常系実行: uploader_category_idパラメータを入れる
        $result = $this->UploaderFilesService->getControlSource('uploader_category_id');
        $this->assertCount(3, $result);
        $this->assertEquals('contact', $result[2]);
        //正常系実行: パラメータなし
        $result = $this->UploaderFilesService->getControlSource();
        $this->assertFalse($result);

        //異常系実行
        $result = $this->UploaderFilesService->getControlSource('test');
        $this->assertFalse($result);

    }

    /**
     * test get
     */
    public function test_get()
    {
        //準備
        //フィクチャーからデーターを生成: UploaderCategory
        UploaderFileFactory::make(['id' => 1, 'name' => 'social_new.jpg', 'atl' => 'social_new.jpg', 'uploader_category_id' => 1, 'user_id' => 1])->persist();
        UploaderFileFactory::make(['id' => 2, 'name' => 'widget-hero.jpg', 'atl' => 'widget-hero.jpg', 'uploader_category_id' => 1, 'user_id' => 1])->persist();
        //正常系実行
        $result = $this->UploaderFilesService->get(1);
        $this->assertEquals('social_new.jpg', $result->name);
        //異常系実行
        $this->expectException('Cake\Datasource\Exception\RecordNotFoundException');
        $this->UploaderFilesService->get(100);

    }

    /**
     * test delete
     */
    public function test_delete()
    {
        //準備
        //フィクチャーからデーターを生成: UploaderCategory
        $this->loadFixtureScenario(UploaderFilesScenario::class);
        //正常系実行
        $this->assertTrue($this->UploaderFilesService->delete(1));
        $this->expectException('Cake\Datasource\Exception\RecordNotFoundException');
        $this->UploaderFilesService->get(1);

    }

    /**
     * test delete not found
     */
    public function test_delete_not_found()
    {
        //準備
        //フィクチャーからデーターを生成: UploaderCategory
        UploaderFileFactory::make(['id' => 10, 'name' => 'social_new.jpg', 'atl' => 'social_new.jpg', 'uploader_category_id' => 1, 'user_id' => 1])->persist();
        UploaderFileFactory::make(['id' => 20, 'name' => 'widget-hero.jpg', 'atl' => 'widget-hero.jpg', 'uploader_category_id' => 1, 'user_id' => 1])->persist();
        //正常系実行
        $this->expectException('Cake\Datasource\Exception\RecordNotFoundException');
        $this->UploaderFilesService->delete(100);
    }

    /**
     * test create
     */
    public function test_create()
    {
        $this->markTestIncomplete('このテストは未確認です。');
        //準備
        $uploaderFilesTable = TableRegistry::getTableLocator()->get('BcUploader.UploaderFiles');
        $settings = $uploaderFilesTable->getSettings();
        $savePath = WWW_ROOT . 'files' . DS . $settings['saveDir'] . DS . 'test.txt';
        $tmpPath = TMP . 'tmp.txt';
        $File = new BcFile($tmpPath);
        $File->create();
        $File->write("hello");
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loginAdmin($this->getRequest());
        $postData = [
            'file' => [
                'name' => 'test.txt',
                'tmp_name' => $tmpPath,
                'type' => 'etc',
                'size' => 100,
            ],
            'publish_begin' => \Cake\I18n\DateTime::yesterday(),
            'publish_end' => \Cake\I18n\DateTime::tomorrow(),
        ];
        //正常系実行
        $result = $this->UploaderFilesService->create($postData);
        $this->assertEquals(1, $result->id);
        $this->assertEquals('test.txt', $result->file['name']);
        //レコードは保存されたのを確認
        $rs = $this->UploaderFilesService->get(1);
        $this->assertEquals(1, $rs->id);
        //フィルは作成されたのを確認
        $this->assertFileExists($savePath);
        //ファイル削除
        unlink($savePath);
        //異常系実行
        $this->expectException(BcException::class);
        $this->UploaderFilesService->create([]);


    }

    /**
     * test update
     */
    public function test_update()
    {
        //準備
        //フィクチャーからデーターを生成
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(UploaderFilesScenario::class);
        $entity = $this->UploaderFilesService->get(1);
        $postData = [
            'name' => 'test.jpg',
        ];
        //正常系実行
        $entity = $this->UploaderFilesService->update($entity, $postData);
        $this->assertEquals('test.jpg', $entity->name);
    }

    /**
     * test update - 上書きでは、NFD のまま保存したファイルの名前を変えない
     */
    public function test_update_overwriteKeepsStoredName()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loginAdmin($this->getRequest());
        $dir = WWW_ROOT . 'files' . DS . 'uploads' . DS;
        if (!is_dir($dir)) mkdir($dir, 0777, true);
        $nfd = "\u{30CF}\u{309A}overwrite_test.txt"; // 「パ」を「ハ」＋「゜」で書いた名前
        file_put_contents($dir . $nfd, 'old');
        UploaderFileFactory::make(['id' => 10, 'name' => $nfd, 'user_id' => 1])->persist();
        $tmp = TMP . 'overwrite_test_src.txt';
        file_put_contents($tmp, 'new');

        $entity = $this->UploaderFilesService->getByName($nfd);
        $entity = $this->UploaderFilesService->update($entity, [
            'overwrite' => 1,
            'file' => new UploadedFile($tmp, 3, UPLOAD_ERR_OK, $nfd, 'text/plain')
        ]);
        $this->assertSame($nfd, $entity->name);
        $this->assertSame($nfd, $this->UploaderFilesService->get(10)->name);

        foreach(glob($dir . '*overwrite_test*') as $file) unlink($file);
        if (file_exists($tmp)) unlink($tmp);
    }

    /**
     * test create - 公開期間を付けて登録したファイルは、はじめから limited フォルダに保存する
     */
    public function test_create_limitedFile()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loginAdmin($this->getRequest());
        $dir = WWW_ROOT . 'files' . DS . 'uploads' . DS;
        $tmp = TMP . 'limited_create_src.txt';
        foreach([true, false] as $limited) {
            file_put_contents($tmp, 'new');
            $entity = $this->UploaderFilesService->create([
                'file' => new UploadedFile($tmp, 3, UPLOAD_ERR_OK, 'limited_create.txt', 'text/plain'),
                'publish_begin' => $limited? '2040-01-01 00:00:00' : '',
                'publish_end' => '',
            ]);
            $this->assertSame($limited, file_exists($dir . 'limited' . DS . $entity->name));
            $this->assertSame(!$limited, file_exists($dir . $entity->name));
            $this->UploaderFilesService->delete($entity->id);
        }
        $this->assertFileExists($dir . 'limited' . DS . '.htaccess');
        $this->assertSame([], array_merge(glob($dir . 'limited_create*'), glob($dir . 'limited' . DS . 'limited_create*')));
        if (file_exists($tmp)) unlink($tmp);
    }

    /**
     * test update - 公開期間を付けたファイルを上書きしても、名前を変えず、公開フォルダに出さない
     */
    public function test_update_overwriteLimitedFile()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loginAdmin($this->getRequest());
        $dir = WWW_ROOT . 'files' . DS . 'uploads' . DS;
        if (!is_dir($dir . 'limited')) mkdir($dir . 'limited', 0777, true);
        foreach([10, 11] as $id) {
            file_put_contents($dir . 'limited' . DS . $id . '_limited_test.txt', 'old');
            UploaderFileFactory::make(['id' => $id, 'name' => $id . '_limited_test.txt', 'user_id' => 1, 'publish_end' => '2021-01-01 00:00:00'])->persist();
        }
        $tmp = TMP . 'limited_test_src.txt';
        file_put_contents($tmp, 'new');

        $entity = $this->UploaderFilesService->update($this->UploaderFilesService->get(10), [
            'overwrite' => 1,
            'file' => new UploadedFile($tmp, 3, UPLOAD_ERR_OK, 'a.txt', 'text/plain')
        ]);
        $this->assertSame('10_limited_test.txt', $entity->name);
        $this->assertStringEqualsFile($dir . 'limited' . DS . '10_limited_test.txt', 'new');
        $this->assertFileDoesNotExist($dir . '10_limited_test.txt');

        // 更新に続けて削除しても、実体が残らない
        $this->UploaderFilesService->delete(11);
        $this->assertFileDoesNotExist($dir . 'limited' . DS . '11_limited_test.txt');

        // 公開期間を外すと、公開フォルダに戻る
        $this->UploaderFilesService->update($this->UploaderFilesService->get(10), ['publish_begin' => '', 'publish_end' => '']);
        $this->assertNull($this->UploaderFilesService->get(10)->publish_end);
        $this->assertStringEqualsFile($dir . '10_limited_test.txt', 'new');

        $this->UploaderFilesService->delete(10);
        $this->assertSame([], array_merge(glob($dir . '*_limited_test*'), glob($dir . 'limited' . DS . '*_limited_test*')));
        if (file_exists($tmp)) unlink($tmp);
    }

    /**
     * test update - 他レコードのファイル名・不正なファイル名への変更、所有者の変更を拒否すること
     *
     * 任意の name を保存できると、beforeSave のリネームや削除時の unlink で他ユーザーの
     * 実ファイルを操作できる。
     */
    public function test_update_rejectsHijack()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(UploaderFilesScenario::class);
        $entity = $this->UploaderFilesService->get(1);
        $other = $this->UploaderFilesService->get(2);
        $originalUserId = $entity->user_id;

        // 他レコードのファイル名
        try {
            $this->UploaderFilesService->update($entity, ['name' => $other->name]);
            $this->fail('他レコードのファイル名への変更が拒否されていません');
        } catch (\BaserCore\Error\BcException $e) {
            $this->assertEquals('同じ名前のファイルが既に存在します。', $e->getMessage());
        }
        // 不正なファイル名
        foreach(['../../config/app.php', 'dir/file.jpg', 'a.jpg" onerror="alert(1)'] as $name) {
            try {
                $this->UploaderFilesService->update($entity, ['name' => $name]);
                $this->fail($name . ' が拒否されていません');
            } catch (\BaserCore\Error\BcException $e) {
                $this->assertEquals('ファイル名が不正です。', $e->getMessage());
            }
        }
        // 所有者はリクエストから変更できない
        $entity = $this->UploaderFilesService->update($this->UploaderFilesService->get(1), ['user_id' => 99, 'alt' => 'alt']);
        $this->assertEquals($originalUserId, $entity->user_id);
    }

    /**
     * 異常系実行
     */
//    public function test_update_error()
//    {
//        //準備
//        UploaderFileFactory::make(['id' => 1, 'name' => 'social_new.jpg', 'atl' => 'social_new.jpg', 'uploader_category_id' => 1, 'user_id' => 1, 'publish_begin' => '2017-07-09 03:38:07', 'publish_end' => '2017-07-09 03:38:07'])->persist();
//        UploaderConfigFactory::make(['name' => 'use_permission', 'value' => true])->persist();
//        $entity = $this->UploaderFilesService->get(1);
//        $postData = [
//            'user_id' => 99,
//        ];
//        $this->expectException(BcException::class);
//        $this->UploaderFilesService->update($entity, $postData);
//    }

    /**
     * test isEditable
     */
    public function test_isEditable()
    {
        $this->markTestIncomplete('こちらのテストはまだ未確認です');
        //準備
        UploaderConfigFactory::make(['name' => 'use_permission', 'value' => true])->persist();
        // ログインしている状態、アップローダーファイルにuser_id が設定されていない
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loginAdmin($this->getRequest('/baser/admin'));
        $result = $this->UploaderFilesService->isEditable([]);
        $this->assertFalse($result);

        // ログインしていない状態
        $result = $this->UploaderFilesService->isEditable([]);
        $this->assertFalse($result);

        // ログインしている状態、アップローダーファイルにuser_id が設定されている
        $result = $this->UploaderFilesService->isEditable(['user_id' => 1]);
        $this->assertTrue($result);

        //異常系実行
        $postData = [
            'user_id' => 99
        ];
        $result = $this->UploaderFilesService->isEditable($postData);
        $this->assertFalse($result);
    }

    /**
     * test getByName
     */
    public function test_getByName()
    {
        //準備
        UploaderFileFactory::make(['id' => 1, 'name' => 'social_new.jpg', 'user_id' => 1])->persist();
        UploaderFileFactory::make(['id' => 2, 'name' => 'a_b.jpg', 'user_id' => 1])->persist();
        UploaderFileFactory::make(['id' => 3, 'name' => 'Social_New.jpg', 'user_id' => 1])->persist();

        //正常系実行: 完全一致で取得できる
        $result = $this->UploaderFilesService->getByName('social_new.jpg');
        $this->assertEquals(1, $result->id);

        //正常系実行: 大文字・小文字を識別して取得できる
        $result = $this->UploaderFilesService->getByName('Social_New.jpg');
        $this->assertEquals(3, $result->id);

        //正常系実行: 保存時の正規化と同じルール（'/' → '_'）でファイル名が変換されてマッチする
        $result = $this->UploaderFilesService->getByName('a/b.jpg');
        $this->assertEquals(2, $result->id);

        //正常系実行: NFD の名前で探しても、NFC で保存したファイルを取得できる
        $nfc = "\u{30D1}.jpg"; // パ
        $nfd = "\u{30CF}\u{309A}.jpg"; // ハ＋半濁点
        UploaderFileFactory::make(['id' => 4, 'name' => $nfc, 'user_id' => 1])->persist();
        $result = $this->UploaderFilesService->getByName($nfd);
        $this->assertEquals(4, $result->id);

        //正常系実行: NFC にそろえる前に NFD のまま保存したファイルも、NFD の名前で取得できる
        $nfdOnly = "\u{30D2}\u{309A}.jpg"; // ヒ＋半濁点
        UploaderFileFactory::make(['id' => 5, 'name' => $nfdOnly, 'user_id' => 1])->persist();
        $result = $this->UploaderFilesService->getByName($nfdOnly);
        $this->assertEquals(5, $result->id);

        //異常系実行: 該当なしは RecordNotFoundException
        $this->expectException('Cake\Datasource\Exception\RecordNotFoundException');
        $this->UploaderFilesService->getByName('not_found.jpg');
    }

    /**
     * test filesExistsByName
     */
    public function test_filesExistsByName()
    {
        //準備
        UploaderFileFactory::make(['id' => 1, 'name' => 'social_new.jpg', 'user_id' => 1])->persist();

        //異常系実行: 該当なしは false
        $this->assertFalse($this->UploaderFilesService->filesExistsByName('not_found.jpg'));

        //正常系実行: エンティティは取得できるが、実ファイルが無いので filesExists() は空配列を返す
        $result = $this->UploaderFilesService->filesExistsByName('social_new.jpg');
        $this->assertIsArray($result);
    }

    /**
     * test getNew
     */
    public function test_getNew()
    {
        //準備
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loginAdmin($this->getRequest());
        //正常系実行
        $result = $this->UploaderFilesService->getNew();
        $this->assertEquals(1, $result->user_id);

    }

    /**
     * test createAdminIndexConditions
     * 数字以外のカテゴリIDは条件にしない
     */
    public function test_createAdminIndexConditions_non_numeric_category_id()
    {
        $result = $this->execPrivateMethod($this->UploaderFilesService, 'createAdminIndexConditions', [['uploader_category_id' => "1'"]]);
        $this->assertArrayNotHasKey('UploaderFiles.uploader_category_id', $result);
    }

}
