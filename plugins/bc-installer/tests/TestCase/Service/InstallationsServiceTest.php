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

namespace BcInstaller\Test\TestCase\Service;

use BaserCore\Error\BcException;
use BaserCore\Service\BcDatabaseServiceInterface;
use BaserCore\Service\PermissionGroupsServiceInterface;
use BaserCore\Test\Factory\ContentFactory;
use BaserCore\Test\Factory\ContentFolderFactory;
use BaserCore\Test\Factory\SiteConfigFactory;
use BaserCore\Test\Factory\SiteFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcContainerTrait;
use BaserCore\Utility\BcFile;
use BcInstaller\Service\InstallationsService;
use BcInstaller\Service\InstallationsServiceInterface;
use BcMail\Test\Factory\MailContentFactory;
use BcMail\Test\Factory\MailFieldsFactory;
use BcSearchIndex\Test\Scenario\Service\SearchIndexesServiceScenario;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\Exception\PersistenceFailedException;
use Cake\TestSuite\EmailTrait;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * InstallationsServiceTest
 * @property InstallationsService $Installations
 */
class InstallationsServiceTest extends BcTestCase
{

    /**
     * Trait
     */
    use BcContainerTrait;
    use ScenarioAwareTrait;
    use EmailTrait;

    /**
     * setup
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->Installations = $this->getService(InstallationsServiceInterface::class);
    }

    /**
     * tear down
     */
    public function tearDown(): void
    {
        parent::tearDown();
        unset($this->Installations);
    }

    /**
     * test constructor
     */
    public function test__construct()
    {
        $this->assertNotEmpty($this->Installations->BcDatabase);
    }

    /**
     * 環境チェック
     * test checkEnv
     *
     */
    public function testCheckEnv()
    {
        Configure::write([
                'BcRequire' => [
                    'phpVersion' => "8.0.0",
                    'phpMemory' => "128",
                ]
            ]
        );
        $result = $this->Installations->checkEnv();
        $this->assertEquals('/var/www/html/config',$result['configDir']);
        $this->assertEquals('/var/www/html/webroot/files',$result['filesDir']);
        $this->assertEquals('/var/www/html/plugins',$result['pluginDir']);
        $this->assertEquals('/var/www/html/tmp/',$result['tmpDir']);
        $this->assertEquals('/var/www/html/db',$result['dbDir']);
        $this->assertEquals('8.0.0',$result['requirePhpVersion']);
        $this->assertEquals('128',$result['requirePhpMemory']);
        $this->assertEquals('UTF-8',$result['encoding']);
        $this->assertEquals(phpversion(),$result['phpVersion']);
        $this->assertEquals('-1',$result['phpMemory']);
        $this->assertTrue($result['safeModeOff']);
        $this->assertTrue($result['configDirWritable']);
        $this->assertTrue($result['pluginDirWritable']);
        $this->assertTrue($result['filesDirWritable']);
        $this->assertTrue($result['tmpDirWritable']);
        $this->assertTrue($result['dbDirWritable']);
        $this->assertEquals(preg_replace('/[a-z-]/', '', phpversion()),$result['phpActualVersion']);
        $this->assertTrue($result['phpGd']);
        $this->assertTrue($result['phpPdo']);
        $this->assertTrue($result['phpXml']);
        $this->assertTrue($result['phpZip']);
        $this->assertEquals('-1',$result['apacheRewrite']);
        $this->assertTrue($result['encodingOk']);
        $this->assertTrue($result['gdOk']);
        $this->assertTrue($result['pdoOk']);
        $this->assertTrue($result['xmlOk']);
        $this->assertTrue($result['zipOk']);
        $this->assertTrue($result['phpVersionOk']);
        $this->assertTrue($result['phpMemoryOk']);
        $this->assertTrue($result['blRequirementsMet']);
    }

    /**
     * test _getMemoryLimit
     */
    public function test_getMemoryLimit()
    {
        $size = ini_get('memory_limit');
        ini_set('memory_limit', '1024M');
        $this->assertEquals(1024, $this->execPrivateMethod($this->Installations, '_getMemoryLimit'));

        ini_set('memory_limit', '1024m');
        $this->assertEquals(1024, $this->execPrivateMethod($this->Installations, '_getMemoryLimit'));

        ini_set('memory_limit', '1g');
        $this->assertEquals(1024, $this->execPrivateMethod($this->Installations, '_getMemoryLimit'));

        ini_set('memory_limit', '1G');
        $this->assertEquals(1024, $this->execPrivateMethod($this->Installations, '_getMemoryLimit'));

        //元に戻る
        ini_set('memory_limit', $size);
    }

    /**
     * test constructionDb
     */
    public function testConstructionDb()
    {
        $this->markTestIncomplete('このテストは、まだ実装されていません。');
    }

    /**
     * test reconstructMailMessageTables
     *
     * 新規インストール中（未インストールの状態）に、初期データのメールフォームに合わせて
     * 受信用テーブルが再構築されること
     */
    public function testReconstructMailMessageTables()
    {
        // 標準のマイグレーションでは作成されない ID を利用する
        MailContentFactory::make(['id' => 99])->persist();
        MailFieldsFactory::make(['id' => 991, 'mail_content_id' => 99, 'field_name' => 'name_1'])->persist();
        MailFieldsFactory::make(['id' => 992, 'mail_content_id' => 99, 'field_name' => 'tel_1'])->persist();

        $dbService = $this->getService(BcDatabaseServiceInterface::class);
        $isInstalled = Configure::read('BcEnv.isInstalled');
        Configure::write('BcEnv.isInstalled', false);
        try {
            $this->assertTrue($this->execPrivateMethod($this->Installations, 'reconstructMailMessageTables'));
            $this->assertTrue($dbService->tableExists('mail_message_99'));
            $this->assertTrue($dbService->columnExists('mail_message_99', 'name_1'));
            $this->assertTrue($dbService->columnExists('mail_message_99', 'tel_1'));
        } finally {
            Configure::write('BcEnv.isInstalled', $isInstalled);
            if ($dbService->tableExists('mail_message_99')) $dbService->dropTable('mail_message_99');
        }
    }

    /**
     * test getRealDbName
     * @param string $type
     * @param string $dbName
     * @param string $expected
     * @dataProvider getRealDbNameDataProvider
     */
    public function testGetRealDbName($type, $dbName, $expected)
    {
        $result = $this->Installations->getRealDbName($type, $dbName);
        $this->assertEquals($expected, $result);
    }

    public static function getRealDbNameDataProvider()
    {
        $path = ROOT . DS . 'db' . DS . 'sqlite' . DS;
        return [
            ['mysql', '/var/db/mydatabase', '/var/db/mydatabase'],
            ['sqlite', 'mydatabase', $path . 'mydatabase.db'],
            ['mysql', 'mydatabase', 'mydatabase'],
            ['sqlite', '', ''],
            ['', 'mydatabase', 'mydatabase'],
            ['sqlite', $path . 'mydatabase.db', $path . 'mydatabase.db'],
        ];
    }

    /**
     * test getRealDbName - SQLite の DB 名に任意のパスや記号を指定できないこと
     * @param string $dbName
     * @dataProvider getRealDbNameInvalidDataProvider
     */
    public function testGetRealDbNameInvalid($dbName)
    {
        $this->expectException(BcException::class);
        $this->Installations->getRealDbName('sqlite', $dbName);
    }

    public static function getRealDbNameInvalidDataProvider()
    {
        return [
            ['/var/www/html/webroot/shell.php'],
            [ROOT . DS . 'db' . DS . 'sqlite' . DS . '..' . DS . 'shell.php'],
            [ROOT . DS . 'db' . DS . 'sqlite' . DS . 'shell.php'],
            ['../../webroot/shell'],
            ['my database'],
            ['name.php'],
        ];
    }

    /**
     * テストを実行している DB の接続情報を、インストーラーから渡される形で取得する
     *
     * @return array
     */
    private function getTestDbConfig(): array
    {
        $config = ConnectionManager::getConfig('test');
        return [
            'datasource' => strtolower(str_replace('Cake\\Database\\Driver\\', '', $config['driver'])),
            'database' => $config['database'],
            'host' => $config['host'] ?? '',
            'port' => $config['port'] ?? '',
            'username' => $config['username'] ?? '',
            'password' => $config['password'] ?? '',
            'schema' => $config['schema'] ?? '',
            'prefix' => '',
            'encoding' => $config['encoding'] ?? 'utf8'
        ];
    }

    /**
     * test testConnectDb
     */
    public function testTestConnectDb()
    {
        $this->loadPlugins(['BcInstaller']);
        // 接続情報を設定（テストを実行している DB）
        $config = $this->getTestDbConfig();
        //接続できる場合、エラを返さない
        $this->Installations->testConnectDb($config);

        // 接続できない場合、エラーを返す
        switch ($config['datasource']) {
            case 'mysql':
                $config['host'] = 'test';
                $this->expectException("PDOException");
                $this->expectExceptionMessage('データベースへの接続でエラーが発生しました。データベース設定を見直してください。
サーバー上に指定されたデータベースが存在しない可能性が高いです。
SQLSTATE[HY000] [2002] php_network_getaddresses: getaddrinfo for test failed: ');
                break;
            case 'postgres':
                $config['host'] = 'test';
                $this->expectException("PDOException");
                $this->expectExceptionMessage('could not translate host name "test" to address');
                break;
            case 'sqlite':
                $config['database'] = TMP . 'not_exists' . DS . 'test.db';
                $this->expectException(BcException::class);
                $this->expectExceptionMessage('データベースへの接続でエラーが発生しました。データベース設定を見直してください。');
                break;
        }

        $this->Installations->testConnectDb($config);
    }

    /**
     * test sendCompleteMail
     */
    public function testSendCompleteMail()
    {
        //データを生成
        SiteConfigFactory::make(['name' => 'email', 'value' => 'basertest@example.com'])->persist();

        //正常テスト
        $this->Installations->sendCompleteMail(['admin_email' => 'abc@example.example']);
        $this->assertMailSentTo('abc@example.example');
        $this->assertMailSentFrom('basertest@example.com');
        $this->assertMailContains('baserCMSのインストールが完了しました');

        //エラーを発生
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The email set for `to` is empty.');
        $this->Installations->sendCompleteMail(['admin_email' => '']);
    }

    /**
     * test setAdminEmail
     */
    public function testSetAdminEmailAndVersion()
    {
        $this->markTestIncomplete('このテストは、まだ実装されていません。');
    }

    /**
     * test addDefaultUser
     */
    public function testAddDefaultUser()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loginAdmin($this->getRequest('/'));

        //data
        $userData = [
            'name' => 'testuser',
            'email' => 'testuser@example.com',
            'password_1' => 'Password1234',
            'password_2' => 'Password1234'
        ];

        $result = $this->Installations->addDefaultUser($userData);
        $this->assertEquals('testuser', $result['name']);
        $this->assertEquals('testuser@example.com', $result['email']);
        $this->assertEquals('testuser', $result['real_name_1']);
        $this->assertCount(1, $result['user_groups']);
    }

    public function testAddDefaultUserThrowsException()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loginAdmin($this->getRequest('/'));

        $userData = [
            'email' => 'testuser@example.com',
            'password_1' => 'password123',
            'password_2' => 'differentpassword'
        ];

        $this->expectException(PersistenceFailedException::class);
        $this->expectExceptionMessage('Entity save failure. Found the following errors (password.minLength: "パスワードは12文字以上で入力してください。", password.passwordConfirm: "パスワードが同じものではありません。", password.passwordRequiredCharacterType: "パスワード');
        $this->Installations->addDefaultUser($userData);
    }

    /**
     * test setSiteName
     */
    public function testSetSiteName()
    {
        SiteFactory::make(['id' => '1'])->persist();
        ContentFactory::make([
                'id' => 1,
                'type' => 'ContentFolder',
                'entity_id' => 1,
                'parent_id' => 0,
                'lft' => 1,
                'rght' => 48,
                'site_root' => true
            ])->persist();
        ContentFolderFactory::make(['id' => '1'])->persist();

        $siteName = 'testSiteName';
        $result = $this->Installations->setSiteName($siteName);

        $this->assertEquals($siteName, $result['title']);
        $this->assertEquals('testSiteName', $result['display_name']);

        // case error
        $this->expectException(PersistenceFailedException::class);
        $this->expectExceptionMessage('Entity save failure. Found the following errors (display_name._empty: "サイト名を入力してください。", title._empty: "サイトタイトルを入力してください。")');
        $this->Installations->setSiteName('');

    }

    public function test_deployAdminAssets()
    {
        $this->markTestIncomplete('このテストは未実装です。');
    }

    /**
     * データベースのデータに初期更新を行う
     */
    public function testExecuteDefaultUpdates()
    {
        //準備
        $this->loadFixtureScenario(SearchIndexesServiceScenario::class);
        $searchIndexesTable = $this->getTableLocator()->get('SearchIndexes');
        //テスト前、search_indexes テーブルにデータを確認
        $this->assertEquals(1, $searchIndexesTable->find()->count());
        //テストを実行
        $this->assertTrue($this->Installations->executeDefaultUpdates());
        //テスト後、search_indexes テーブルにデータを確認
        $this->assertEquals(3, $searchIndexesTable->find()->count());
    }

    /**
     * test installCorePlugin
     */
    public function testInstallCorePlugin()
    {
        $this->markTestIncomplete('このテストは、まだ実装されていません。');
    }

    /**
     * test installPlugin
     */
    public function testInstallPlugin()
    {
        $this->markTestIncomplete('このテストは、まだ実装されていません。');
    }

    /**
     * データベース設定ファイル[database.php]を保存する
     *
     * @param array $options
     * @return boolean
     */
    public function testCreateDatabaseConfig()
    {
        $this->markTestIncomplete('このテストは未実装です。BcManagerComponentから移植中です。');
        // database.phpをバックアップ
        $configPath = APP . 'Config' . DS;
        $copy = copy($configPath . 'database.php', $configPath . 'database.php.copy');

        if ($copy) {
            $options = [
                'datasource' => 'mysql',
                'host' => 'hoge',
                'port' => '0000',
            ];
            $this->BcManager->createDatabaseConfig($options);

            $File = new BcFile($configPath . 'database.php');
            $result = $File->read();

            // 生成されたファイルを削除し、バックアップしたファイルに置き換える
            $File->delete();
            $File->close();
            rename($configPath . 'database.php.copy', $configPath . 'database.php');

            $this->assertMatchesRegularExpression("/\\\$default.*'datasource' => 'Database\/BcMysql'.*'host' => 'hoge'.*'port' => '0000'/s", $result, 'データベース設定ファイル[database.php]を正しく保存できません');

        } else {
            $this->markTestIncomplete('database.phpのバックアップに失敗したため、このテストをスキップします。');
        }
    }

    /**
     * インストール設定ファイルを生成する
     */
    public function testCreateInstallFile()
    {
        // install.phpをバックアップ
        $configPath = ROOT . DS . 'config' . DS;
        copy($configPath . 'install.php', $configPath . 'install.php.copy');

        $dbConfig = [
            'username' => 'hogeName',
            'password' => 'hogePassword',
            'database' => 'hogeDB'
        ];

        try {
            $this->Installations->createInstallFile($dbConfig);

            $file = new BcFile($configPath . 'install.php');
            $result = $file->read();
            $this->assertMatchesRegularExpression("/'username' => 'hogeName'.*'password' => 'hogePassword'.*'database' => 'hogeDB'/s", $result);
            // スキーマメタデータのキャッシュが default / test の両方で有効になっていること
            $this->assertSame(2, substr_count($result, "'cacheMetadata' => true"), 'install.php に cacheMetadata が出力されていません');
        } finally {
            // アサーションに失敗しても、生成されたファイルを削除しバックアップしたファイルに置き換える
            unlink($configPath . 'install.php');
            rename($configPath . 'install.php.copy', $configPath . 'install.php');
        }
    }

    /**
     * エディタテンプレート用のアイコン画像をデプロイ
     * test deployEditorTemplateImage
     */
    public function testDeployEditorTemplateImage()
    {
        // editor フォルダを削除
        $targetPath = WWW_ROOT . 'files' . DS . 'editor' . DS;
        $Folder = new \BaserCore\Utility\BcFolder($targetPath);
        $Folder->delete();

        $this->Installations->deployEditorTemplateImage();

        $this->assertFileExists($targetPath, 'エディタテンプレート用のアイコン画像をデプロイできません');

        //check file exists in editor folder
        $this->assertFileExists($targetPath . 'template1.gif');
        $this->assertFileExists($targetPath . 'template2.gif');
        $this->assertFileExists($targetPath . 'template3.gif');
    }

    /**
     * test _getDbSource
     */
    public function test_getDbSource()
    {
        //準備
        Configure::write('BcRequire.winSQLiteVersion', '0.0.1');
        //テストを実行
        $rs = $this->execPrivateMethod($this->Installations, '_getDbSource');
        //戻り値を確認
        $this->assertEquals('MySQL', $rs["mysql"]);
        $this->assertEquals('PostgreSQL', $rs["postgres"]);
        $this->assertEquals('SQLite', $rs["sqlite"]);
    }

    /**
     * test getAllDefaultDataPatterns
     */
    public function testGetAllDefaultDataPatterns()
    {
        $rs = $this->Installations->getAllDefaultDataPatterns();
        //戻り値を確認
        $this->assertEquals('BcColumn ( default )', $rs['BcColumn.default']);
        $this->assertEquals('サンプルテーマ ( default )', $rs['BcThemeSample.default']);
        $this->assertEquals('サンプルテーマ ( empty )', $rs['BcThemeSample.empty']);
    }

    /**
     * test buildPermissions
     */
    public function testBuildPermissions()
    {
        //準備
        $PermissionGroupsService = $this->getService(PermissionGroupsServiceInterface::class);

        //テスト前にアクセスルールをチェック
        $this->assertCount(0, $PermissionGroupsService->getList());
        //テストを実行
        $this->Installations->buildPermissions();
        //テスト後にアクセスルールをチェック
        $this->assertCount(4, $PermissionGroupsService->getList());
    }

    /**
     * アップロード用初期フォルダを作成する
     * test createDefaultFiles
     */
    public function testCreateDefaultFiles()
    {
        //create backup folder
        $backupPath = WWW_ROOT . 'files_backup' . DS;
        if (!is_dir($backupPath)) {
            mkdir($backupPath, 0777, true);
        }

        $dirs = ['blog', 'editor', 'theme_configs'];
        foreach ($dirs as $dir) {
            $path = WWW_ROOT . 'files' . DS . $dir;
            if (is_dir($path)) {
                // Backup folder if exists
                rename($path, $backupPath . $dir);
            }
        }

        $result = $this->Installations->createDefaultFiles();
        $this->assertTrue($result);

        //check folder is created
        foreach ($dirs as $dir) {
            $this->assertTrue(is_dir(WWW_ROOT . 'files' . DS . $dir));
        }

        //delete created folders
        foreach ($dirs as $dir) {
            $newDir = WWW_ROOT . 'files' . DS . $dir;
            if (is_dir($newDir) && !is_dir($backupPath . $dir)) {
                rmdir($newDir);
            }
        }

        // Restore backup folder
        foreach ($dirs as $dir) {
            $backupDir = $backupPath . $dir;
            if (is_dir($backupDir)) {
                rename($backupDir, WWW_ROOT . 'files' . DS . $dir);
            }
        }
        //delete backup folder
        rmdir($backupPath);
    }

}
