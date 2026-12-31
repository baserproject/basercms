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
namespace BaserCore\Test\TestCase\Service;

use BaserCore\Database\Schema\BcSchema;
use BaserCore\Service\BcDatabaseService;
use BaserCore\Service\BcDatabaseServiceInterface;
use BaserCore\Service\SiteConfigsServiceInterface;
use BaserCore\Test\Factory\ContentFolderFactory;
use BaserCore\Test\Factory\PageFactory;
use BaserCore\Test\Factory\ContentFactory;
use BaserCore\Test\Factory\SearchIndexesFactory;
use BaserCore\Test\Factory\SiteConfigFactory;
use BaserCore\Test\Factory\SiteFactory;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\SmallSetContentFoldersScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcContainerTrait;
use BaserCore\Utility\BcFile;
use BaserCore\Utility\BcFolder;
use BaserCore\Utility\BcUtil;
use BaserCore\Error\BcException;
use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Database\Connection;
use Cake\Database\Driver\Mysql;
use Cake\Database\Driver\Postgres;
use Cake\Database\Driver\Sqlite;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\Utility\Inflector;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use Migrations\Migrations;

/**
 * BcDatabaseServiceTest
 * @property BcDatabaseService $BcDatabaseService
 */
class BcDatabaseServiceTest extends BcTestCase
{

    /**
     * Trait
     */
    use BcContainerTrait;
    use IntegrationTestTrait;
    use ScenarioAwareTrait;

    /**
     * Set Up
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->BcDatabaseService = $this->getService(BcDatabaseServiceInterface::class);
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
     * テストを実行している DB に対するアダプターのオプションの期待値を取得する
     *
     * @return array
     */
    private function getExpectedAdapterOptions(): array
    {
        $config = ConnectionManager::getConfig('test');
        $adapters = [Mysql::class => 'mysql', Postgres::class => 'pgsql', Sqlite::class => 'sqlite'];
        return [
            'adapter' => $adapters[$config['driver']],
            'host' => $config['host'] ?? null,
            'user' => $config['username'] ?? null,
            'pass' => $config['password'] ?? null,
            'port' => $config['port'] ?? null,
            'name' => $config['database'],
            'charset' => $config['encoding'] ?? null,
            'unix_socket' => $config['unix_socket'] ?? null,
        ];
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
        $option = $this->getExpectedAdapterOptions();
        $adapter = $this->BcDatabaseService->_adapter->getAdapter();
        $this->assertEquals($option, $adapter->getOptions());
    }

    /**
     * Test initAdapter
     */
    public function test_initAdapter()
    {
        //期待値
        $option = $this->getExpectedAdapterOptions();
        //対象メソッドを呼ぶ
        $this->execPrivateMethod($this->BcDatabaseService, 'initAdapter', []);
        //戻る値を確認
        $adapter = $this->BcDatabaseService->_adapter->getAdapter();
        $this->assertEquals($option, $adapter->getOptions());
    }

    /**
     * Test getMigrationsTable
     */
    public function test_getMigrationsTable()
    {
        //対象のメソッドをコール
        $rs = $this->BcDatabaseService->getMigrationsTable('sites');
        //戻る値を確認
        $this->assertNotNull($rs->getAdapter());
        $this->assertEquals($rs->getTable()->getName(), 'sites');
    }

    /**
     * Test getMigrationsTable 未インストール時
     *
     * 新規インストール中は、コンストラクタでは初期化せず、利用するタイミングで初期化すること
     */
    public function test_getMigrationsTableNotInstalled()
    {
        $isInstalled = Configure::read('BcEnv.isInstalled');
        Configure::write('BcEnv.isInstalled', false);
        try {
            $service = new BcDatabaseService();
            $this->assertFalse(isset($service->_adapter));
            $rs = $service->getMigrationsTable('sites');
            $this->assertNotNull($rs->getAdapter());
            $this->assertTrue($rs->exists());
        } finally {
            Configure::write('BcEnv.isInstalled', $isInstalled);
        }
    }

    /**
     * Test addColumn
     */
    public function test_addColumn()
    {
        // テーブル生成
        $table = 'table_test_add';
        $columns = [
            'id' => ['type' => 'integer'],
            'contents' => ['type' => 'text'],
        ];
        $schema = new BcSchema($table, $columns);
        $schema->create();

        // 対象メソッドを呼ぶ
        $result = $this->BcDatabaseService->addColumn($table, 'new_column', 'integer');
        $tableTest = TableRegistry::getTableLocator()
            ->get('BaserCore.App')
            ->getConnection()
            ->getSchemaCollection()
            ->describe($table);
        // 戻り値を確認
        $this->assertTrue($result);
        // 新しいカラムが生成されたか確認
        $this->assertTrue($tableTest->hasColumn('new_column'));

        // テストテーブルを削除
        $this->BcDatabaseService->dropTable($table);
    }

    /**
     * Test removeColumn
     */
    public function test_removeColumn()
    {
        // テーブル生成
        $table = 'table_test_remove';
        $columns = [
            'id' => ['type' => 'integer'],
            'remove_column' => ['type' => 'text'],
        ];
        $schema = new BcSchema($table, $columns);
        $schema->create();

        // 対象メソッドを呼ぶ
        $result = $this->BcDatabaseService->removeColumn($table, 'remove_column');
        $tableTest = TableRegistry::getTableLocator()
            ->get('BaserCore.App')
            ->getConnection()
            ->getSchemaCollection()
            ->describe($table);
        // 戻り値を確認
        $this->assertTrue($result);
        // カラムが削除されているか確認
        $this->assertFalse($tableTest->hasColumn('remove_column'));

        // テストテーブルを削除
        $this->BcDatabaseService->dropTable($table);
    }

    /**
     * Test removeColumn
     * スキーマから作成したテーブル（バックアップの復元と同じ作り方）の最後の列を削除できること
     */
    public function test_removeColumn_lastColumnOfSchemaTable()
    {
        $table = 'table_test_remove_last';
        $schema = new BcSchema($table, [
            'id' => ['type' => 'integer', 'autoIncrement' => true],
            'first_column' => ['type' => 'text'],
            'last_column' => ['type' => 'text'],
        ]);
        $schema->addConstraint('primary', ['type' => 'primary', 'columns' => ['id']]);
        $schema->create();

        try {
            $this->assertTrue($this->BcDatabaseService->removeColumn($table, 'last_column'));
            $this->assertFalse($this->BcDatabaseService->columnExists($table, 'last_column'));
            $this->assertTrue($this->BcDatabaseService->columnExists($table, 'first_column'));

            // 同じ名前の列をもう一度追加できること
            $this->assertTrue($this->BcDatabaseService->addColumn($table, 'last_column', 'text'));
            $this->assertTrue($this->BcDatabaseService->columnExists($table, 'last_column'));
        } finally {
            $this->BcDatabaseService->dropTable($table);
        }
    }

    /**
     * Test renameColumn
     */
    public function test_renameColumn()
    {
        // テーブル生成
        $table = 'table_test_rename';
        $columns = [
            'new_column' => ['type' => 'text']
        ];
        $this->BcDatabaseService->createTable($table, $columns);

        // 対象メソッドを呼ぶ
        $result = $this->BcDatabaseService->renameColumn($table, 'new_column', 'rename_column');

        // 戻り値を確認
        $this->assertTrue($result);
        // カラムが変更されているか確認
        $this->assertFalse($this->BcDatabaseService->columnExists($table, 'new_column'));
        $this->assertTrue($this->BcDatabaseService->columnExists($table, 'rename_column'));

        // テストテーブルを削除
        $this->BcDatabaseService->dropTable($table);
    }

    /**
     * Test createTable
     */
    public function test_createTable(){
        // テーブル生成
        $table = 'table_test_create';
        $columns = [
            'no' => ['type' => 'integer'],
            'contents' => ['type' => 'text'],
        ];
        // テスト対象メソッドを呼ぶ
        $result = $this->BcDatabaseService->createTable($table, $columns);
        $this->assertTrue($result);
        // check exist
        $result = $this->BcDatabaseService->tableExists($table);
        $this->assertTrue($result);
        // drop table
        $this->BcDatabaseService->dropTable($table);
    }

    /**
     * Gets the database encoding
     * @return void
     */
    public function test_getEncoding()
    {
        $encoding = $this->BcDatabaseService->getEncoding();
        $this->assertEquals('utf8', $encoding);
    }

    /**
     * Gets the database encoding
     * @return void
     */
    public function test_truncate()
    {
        SiteConfigFactory::make(['name' => 'company', 'value' => 'Company A'])->persist();
        SiteConfigFactory::make(['name' => 'address', 'value' => 'Tokyo'])->persist();
        $this->assertEquals(2, SiteConfigFactory::count());
        $this->BcDatabaseService->truncate('site_configs');
        $this->assertEquals(0, SiteConfigFactory::count());
    }

    /**
     * test resetTables
     */
    public function test_resetTables()
    {
        $plugin = 'BaserCore';
        $excludes = ['site_configs', 'sites'];
        SiteConfigFactory::make(['name' => 'test', 'value' => 'test value'])->persist();
        SiteFactory::make(['name' => 'home page', 'title' => 'welcome'])->persist();
        PageFactory::make(['contents' => 'this is the contents', 'draft' => 'trash'])->persist();
        UserFactory::make(['name' => 'Chuong Le', 'email' => 'chuong.le@mediabridge.asia'])->persist();
        $this->BcDatabaseService->resetTables($plugin, $excludes);
        $this->assertEquals(1, SiteConfigFactory::count());
        $this->assertEquals(1, SiteFactory::count());
        $this->assertEquals(0, PageFactory::count());
        $this->assertEquals(0, UserFactory::count());
    }

    /**
     * test loadCsv
     */
    public function test_loadCsv()
    {
        // csvフォルダーを作成する
        $csvFolder = TMP . 'csv' . DS;
        if (!is_dir($csvFolder)) {
            $csv = new BcFolder($csvFolder);
            $csv->create();
        }
        // csvファイルを作成する
        $table = 'pages';
        $csvFilePath = $csvFolder . $table . '.csv';
        $csvContents = [
            'head' => ['id', 'contents', 'draft', 'page_template', 'modified', 'created'],
            'row1' => ['id' => 1, 'contents' => 'content 1', 'draft' => 'draft 1', 'page_template' => 'temp 1', '', 'created' => '2022-09-15 18:00:00'],
            'row2' => ['id' => 2, 'contents' => 'content 2', 'draft' => 'draft 2', 'page_template' => 'temp 2', '', 'created' => ''],
        ];
        $fp = fopen($csvFilePath, 'w');
        ftruncate($fp, 0);
        foreach ($csvContents as $row) {
            $csvRecord = implode(',', $row) . "\n";
            fwrite($fp, $csvRecord);
        }
        fclose($fp);
        // CSVファイルをDBに読み込む
        $this->BcDatabaseService->loadCsv(['path' => $csvFilePath, 'encoding' => 'UTF-8']);
        // 複数のレコードが読み込まれいている事を確認
        $this->assertEquals(2, PageFactory::count());
        // 反映したデータが正しい事を確認
        $row1 = PageFactory::get(1);
        $this->assertEquals($row1->contents, $csvContents['row1']['contents']);
        $this->assertEquals($row1->created->format('Y-m-d H:i:s'), $csvContents['row1']['created']);
        // createdが空の時に本日の日付が入っている事を確認
        $row2 = PageFactory::get(2);
        $this->assertEquals($row2->created->format('Y-m-d H:i'), date('Y-m-d H:i'));

        // 存在しないテーブル名・妥当でないテーブル名の CSV は読み込まないこと
        file_put_contents($csvFolder . 'not_exists_table.csv', "id,name\n1,test\n");
        $this->assertFalse($this->BcDatabaseService->loadCsv(['path' => $csvFolder . 'not_exists_table.csv', 'encoding' => 'UTF-8']));
        file_put_contents($csvFolder . 'pages;drop.csv', "id,contents\n3,test\n");
        $this->assertFalse($this->BcDatabaseService->loadCsv(['path' => $csvFolder . 'pages;drop.csv', 'encoding' => 'UTF-8']));
        unlink($csvFolder . 'not_exists_table.csv');
        unlink($csvFolder . 'pages;drop.csv');
    }

    /**
     * test loadCsvToArray
     * @return void
     */
    public function test_loadCsvToArray()
    {
        ContentFactory::make(
            [
                'name' => 'BaserCore',
                'type' => 'ContentFolder',
                'entity_id' => 1,
                'title' => 'メインサイト',
                'lft' => 1,
                'right' => 18,
                'level' => 0
            ]
        )->persist();
        $path = TMP . 'contents.csv';
        $options = [
            'path' => $path,
            'encoding' => 'utf8',
            'init' => false,
        ];
        $this->BcDatabaseService->writeCsv('contents', $options);
        //CSVファイルを指定して実行
        $rs = $this->BcDatabaseService->loadCsvToArray($path);
        //戻り値が配列になっていることを確認
        $this->assertIsArray($rs);
        $this->assertEquals('メインサイト', $rs[0]['title']);

        //SJIS のCSVファイルを作成
        $options = [
            'path' => $path,
            'encoding' => 'SJIS-win',
            'init' => false,
        ];
        $this->BcDatabaseService->writeCsv('contents', $options);
        $rs = $this->BcDatabaseService->loadCsvToArray($path, 'SJIS-win');
        $this->assertIsArray($rs);
        // 戻り値の配列の値のエンコードがUTF-8になっている事を確認
        $this->assertEquals('メインサイト', $rs[0]['title']);
        $this->assertTrue(mb_check_encoding($rs[0]['title'], 'UTF-8'));

        // SJISのCSVで「能」や埋め込み引用符を含んでも正しくUTF-8へ変換できることを確認
        $csvContent = "\"a\",\"i\",\"u\",\"e\"\n";
        $csvContent .= "\"あ\",\"い\",\"う\",\"能\"\"能\"\n";
        file_put_contents($path, mb_convert_encoding($csvContent, 'SJIS-win', 'UTF-8'));
        $rs = $this->BcDatabaseService->loadCsvToArray($path, 'SJIS-win');
        $this->assertEquals('能"能', $rs[0]['e']);
        $this->assertTrue(mb_check_encoding($rs[0]['e'], 'UTF-8'));

        // 長大な引用符を含む値でも、列が欠落せずに読み込めることを確認
        $csvContent = "\"a\",\"i\",\"u\",\"e\"\n";
        $csvContent .= "\"あ\",\"い\",\"う\",\"" . str_repeat('""', 13000) . "\"\n";
        file_put_contents($path, $csvContent);
        $rs = $this->BcDatabaseService->loadCsvToArray($path, 'UTF-8');
        $this->assertCount(4, $rs[0]);
        $this->assertEquals(13000, strlen($rs[0]['e']));

        $file = new BcFile($path);
        $file->delete();
    }

    /**
     * test initSystemData
     */
    public function test_initSystemData()
    {
        $options = [
            'excludeUsers' => true,
            'email' => 'chuong.le@mediabridge.asia',
            'google_analytics_id' => 'testID',
            'first_access' => '2022-09-21',
            'version' => '1.0.0',
            'theme' => 'BcFront',
            'adminTheme' => 'BcPluginSample'
        ];
        // siteデータを作成する
        SiteFactory::make(['id' => '1', 'theme' => 'BcPluginSample'])->persist();
        // userデータを作成する
        UserFactory::make(['name' => 'C. Le'])->persist();
        $this->loadFixtureScenario(SmallSetContentFoldersScenario::class);

        $result1 = $this->BcDatabaseService->initSystemData($options);

        // user_groups　テーブルにデータが登録されている事を確認
        $userGroupTable = TableRegistry::getTableLocator()->get('BaserCore.UserGroups');
        $this->assertTrue($userGroupTable->find()->where(['UserGroups.name' => 'admins'])->count() > 0);
        // users_user_groups　テーブルにデータが登録されている事を確認
        $corePath = BcUtil::getPluginPath(Inflector::camelize(Configure::read('BcApp.coreFrontTheme'), '-')) . 'config' . DS . 'data' . DS . 'default' . DS . 'BaserCore';
        $usersUserGroups = $this->BcDatabaseService->loadCsvToArray($corePath . DS . 'users_user_groups.csv');
        $this->assertCount(UsersUserGroupFactory::count(), $usersUserGroups);
        // site_configs テーブルの email / google_analytics_id / first_access / admin_theme / version の設定状況を確認
        $siteConfigsService = $this->getService(SiteConfigsServiceInterface::class);
        $this->assertEquals($siteConfigsService->getValue('email'), $options['email']);
        $this->assertEquals($siteConfigsService->getValue('google_analytics_id'), $options['google_analytics_id']);
        $this->assertEquals($siteConfigsService->getValue('first_access'), $options['first_access']);
        $this->assertEquals($siteConfigsService->getValue('admin_theme'), $options['adminTheme']);
        $this->assertEquals($siteConfigsService->getValue('version'), $options['version']);
        // sites テーブルの theme の設定状況を確認
        $this->assertEquals($options['theme'], SiteFactory::get(1)->theme);
        // excludeUsers(true) オプションの動作を確認
        $this->assertEquals(1, UserFactory::count());
        // excludeUsers(false) オプションの動作を確認
        $options['excludeUsers'] = false;
        $result2 = $this->BcDatabaseService->initSystemData($options);
        $this->assertEquals(0, UserFactory::count());
        // 戻り値を確認
        $this->assertTrue($result1 && $result2);
    }

    /**
     * test resetAllTables
     */
    public function test_resetAllTables()
    {
        $excludes = ['site_configs', 'sites'];
        SiteConfigFactory::make(['name' => 'test', 'value' => 'test value'])->persist();
        SiteFactory::make(['name' => 'home page', 'title' => 'welcome'])->persist();
        PageFactory::make(['contents' => 'this is the contents', 'draft' => 'trash'])->persist();
        UserFactory::make(['name' => 'Chuong Le', 'email' => 'chuong.le@mediabridge.asia'])->persist();
        UserGroupFactory::make(['name' => 'test group', 'title' => 'test title'])->persist();
        ContentFolderFactory::make(['folder_template' => 'temp1', 'page_template' => 'temp2'])->persist();
        SearchIndexesFactory::make(['type' => 'test type', 'model' => 'test model'])->persist();

        $this->BcDatabaseService->resetAllTables($excludes);
        $this->assertEquals(1, SiteConfigFactory::count());
        $this->assertEquals(1, SiteFactory::count());
        $this->assertEquals(0, PageFactory::count());
        $this->assertEquals(0, UserFactory::count());
        $this->assertEquals(0, UserGroupFactory::count());
        $this->assertEquals(0, ContentFolderFactory::count());
        $this->assertEquals(0, SearchIndexesFactory::count());
    }

    /**
     * test _loadDefaultDataPattern
     */
    public function test_loadDefaultDataPattern()
    {
        $theme = 'BcFront';
        $plugin = 'BaserCore';
        $patterns = ['default', 'empty'];
        $tableList = $this->BcDatabaseService->getAppTableList($plugin);
        foreach ($patterns as $pattern) {
            $this->execPrivateMethod($this->BcDatabaseService, '_loadDefaultDataPattern', [$pattern, $theme]);
            $path = BcUtil::getDefaultDataPath($theme, $pattern);
            $this->assertNotNull($path);
            $Folder = new BcFolder($path . DS . $plugin);
            $files = $Folder->getFiles(['full'=>true]);
            $csvList = $files;
            foreach ($csvList as $path) {
                $table = basename($path, '.csv');
                if (!in_array($table, $tableList)) continue;
                $records = $this->BcDatabaseService->loadCsvToArray($path);
                $appTable = TableRegistry::getTableLocator()->get('BaserCore.App');
                $schema = $appTable->getConnection()->getSchemaCollection()->describe($table);
                $appTable->setTable($table);
                $appTable->setSchema($schema);
                $this->assertCount($appTable->find()->count(), $records);
            }
            $this->BcDatabaseService->resetTables($plugin);
        }
    }

    /**
     * test _loadDefaultDataPattern
     * 別の接続に読み込んだとき、default の接続のデータの日付を書き換えないこと
     */
    public function test_loadDefaultDataPatternWithOtherConnection()
    {
        $createdDate = '2020-01-01 00:00:00';
        // 日付の更新は保存の検証を通るものだけが対象になるため、検証を通るデータにする
        ContentFactory::make([
            'id' => 100,
            'parent_id' => 1,
            'site_id' => 1,
            'name' => 'test',
            'title' => 'test',
            'plugin' => 'BaserCore',
            'type' => 'Page',
            'created_date' => $createdDate,
        ])->persist();

        // テーブルの無い別の接続
        // （ユニットテストではテーブル名のプレフィックスが接続によらず test の接続のものになるため、別の DB にする）
        ConnectionManager::setConfig('test_other', [
            'className' => Connection::class,
            'driver' => Sqlite::class,
            'database' => ':memory:',
            'prefix' => '',
        ]);
        TableRegistry::getTableLocator()->clear();
        try {
            $this->execPrivateMethod($this->BcDatabaseService, '_loadDefaultDataPattern', ['default', 'BcFront', 'BaserCore', [], 'test_other']);
        } finally {
            TableRegistry::getTableLocator()->clear();
            ConnectionManager::drop('test_other');
        }

        $content = ContentFactory::get(100);
        $this->assertEquals($createdDate, $content->created_date->format('Y-m-d H:i:s'));
    }

    /**
     * test _loadDefaultDataPattern
     * 初期データの検索インデックスが読み込まれること
     * @dataProvider loadDefaultDataPatternSearchIndexesDataProvider
     */
    public function test_loadDefaultDataPatternSearchIndexes($theme, $pattern)
    {
        $path = BcUtil::getDefaultDataPath($theme, $pattern) . DS . 'BcSearchIndex' . DS . 'search_indexes.csv';
        $this->assertFileExists($path);
        $records = $this->BcDatabaseService->loadCsvToArray($path);
        $this->assertNotEmpty($records);

        $this->execPrivateMethod($this->BcDatabaseService, '_loadDefaultDataPattern', [$pattern, $theme, 'BcSearchIndex']);
        $this->assertEquals(count($records), SearchIndexesFactory::count());
        $this->BcDatabaseService->resetTables('BcSearchIndex');
    }

    public static function loadDefaultDataPatternSearchIndexesDataProvider()
    {
        return [
            ['BcFront', 'default'],
            ['BcThemeSample', 'default'],
            ['BcThemeSample', 'empty'],
        ];
    }

    /**
     * test getAppTableList
     */
    public function test_getAppTableList()
    {
        $this->markTestIncomplete('このテストは、まだ実装されていません。');
        Cache::delete('appTableList', '_bc_env_');
        $result = $this->BcDatabase->getAppTableList();
        $this->assertTrue(in_array('plugins', $result['BaserCore']));
        $this->assertTrue(in_array('plugins', Cache::read('appTableList', '_bc_env_')['BaserCore']));
    }

    /**
     * test getCreatedTableNames
     */
    public function test_getCreatedTableNames()
    {
        $path = TMP . 'created_table_names_test' . DS;
        (new BcFolder($path))->create();

        // ファイル名が Create<テーブル名> の形
        file_put_contents($path . '20250812000001_CreateOauth2Clients.php', "<?php\n\$this->table('oauth2_clients')->create();\n");
        $this->assertEquals(['oauth2_clients'], $this->BcDatabaseService->getCreatedTableNames($path . '20250812000001_CreateOauth2Clients.php'));

        // ファイル名からテーブル名が分からないマイグレーション
        file_put_contents($path . '20241029072441_Initial.php', "<?php\n\$this->table('seo_metas')->addColumn('a', 'string')->create();\n\$this->table('seo_metas')->drop()->save();\n");
        $this->assertEquals(['seo_metas'], $this->BcDatabaseService->getCreatedTableNames($path . '20241029072441_Initial.php'));

        // 作成と既存のテーブルの変更が同じファイルにある場合は、作成するテーブルだけを対象にする
        file_put_contents($path . '20261105000001_Initial.php', "<?php\n\$this->table('contents')->addColumn('a', 'string')->update();\n\$table = \$this->table('sample_items');\n\$table->addColumn('name', 'string');\n\$table->create();\n");
        $this->assertEquals(['sample_items'], $this->BcDatabaseService->getCreatedTableNames($path . '20261105000001_Initial.php'));

        // テーブルを作成しないマイグレーションは対象外
        file_put_contents($path . '20210814053607_AlterUrlOnContents.php', "<?php\n\$this->table('contents')->changeColumn('url', 'text')->update();\n");
        $this->assertEquals([], $this->BcDatabaseService->getCreatedTableNames($path . '20210814053607_AlterUrlOnContents.php'));

        (new BcFolder($path))->delete();
    }

    /**
     * test getAppTableList - ファイル名が Create<テーブル名> の形でないマイグレーションのテーブルも含む
     */
    public function test_getAppTableList_includesTablesFromMigrationSource()
    {
        $this->BcDatabaseService->clearAppTableList();
        $result = $this->BcDatabaseService->getAppTableList();
        $this->assertContains('two_factor_authentications', $result['BaserCore']);
        $this->assertContains('plugins', $result['BaserCore']);
        $this->assertArrayHasKey('BcSeo', $result);
        $this->assertContains('seo_metas', $result['BcSeo']);
    }

    /**
     * test _convertFieldToCsv
     * @param $value
     * @param $expected
     * @dataProvider convertFieldToCsvDataProvider
     */
    public function test_convertFieldToCsv($value, $expected)
    {
        $rs = $this->execPrivateMethod($this->BcDatabaseService, '_convertFieldToCsv', [$value]);
        $this->assertEquals($expected, $rs);
    }

    public static function convertFieldToCsvDataProvider()
    {
        return [
            ['test', '"test"'],
            // 0 は空にせず "0" として書き出す（復元時に NULL にならないように）
            [0, '"0"'],
            ['0', '"0"'],
            [null, ''],
            ['', ''],
            [false, ''],
            ['test{CM}testCM', '"test,testCM"'],
            ['test\\testCM', '"test\testCM"'],
            // 数式として解釈され得る値にはシングルクォートを前置する
            ['=cmd|calc', '"\'=cmd|calc"'],
            ['-abc', '"\'-abc"'],
            // 数値のみの値は数式として解釈されないため前置しない
            ['+1', '"+1"'],
            ['-1', '"-1"'],
            ['-1.5', '"-1.5"'],
            ['@test', '"\'@test"'],
        ];
    }

    /**
     * test loadCsvToArray - 数式対策のシングルクォートが復元時に取り除かれること
     */
    public function test_csvFormulaRoundTrip()
    {
        $csvFolder = TMP . 'csv' . DS;
        if (!is_dir($csvFolder)) (new BcFolder($csvFolder))->create();
        $path = $csvFolder . 'formula.csv';
        file_put_contents($path, "\"title\",\"detail\"\n\"'=cmd|calc\",\"'-abc\"\n\"'abc\",\"'\"\n\"'-1\",\"-1\"\n");
        $rs = $this->BcDatabaseService->loadCsvToArray($path, 'UTF-8');
        $this->assertEquals('=cmd|calc', $rs[0]['title']);
        $this->assertEquals('-abc', $rs[0]['detail']);
        // 数値のみの値には前置しないため、シングルクォートは取り除かない
        $this->assertEquals("'-1", $rs[2]['title']);
        $this->assertEquals('-1', $rs[2]['detail']);
        // 数式の先頭文字が続かないシングルクォートはそのまま
        $this->assertEquals("'abc", $rs[1]['title']);
        $this->assertEquals("'", $rs[1]['detail']);
        unlink($path);
    }

    /**
     * test clearAppTableList
     * @return void
     */
    public function test_clearAppTableList()
    {
        $this->BcDatabaseService->getAppTableList();
        $this->assertTrue(in_array('plugins', Cache::read('appTableList.default', '_bc_env_')['BaserCore']));
        $this->BcDatabaseService->clearAppTableList();
        $this->assertEquals(0, count(Cache::read('appTableList.default', '_bc_env_')));
    }

    /**
     * test writeCsv
     * @return void
     */
    public function test_writeCsv()
    {
        ContentFactory::make(
            [
                'name' => 'BaserCore',
                'type' => 'ContentFolder',
                'entity_id' => 1,
                'title' => 'メインサイト',
                'lft' => 1,
                'right' => 18,
                'level' => 0
            ]
        )->persist();
        $path = TMP . DS . 'contents.csv';
        $options = [
            'path' => $path,
            'encoding' => 'sjis',
            'init' => false,
        ];

        $this->BcDatabaseService->writeCsv('contents', $options);

        //テーブルを指定していCSVファイルの書き出しを確認
        $this->assertTrue(file_exists($path));

        // encoding オプションを SJIS にし、書き出しファイルのエンコードを確認
        $this->assertTrue(mb_check_encoding(file_get_contents($path), 'SJIS'));

        // init オプションを指定しない場合、id, modified, created が空になっていないことを確認
        $rs = $this->BcDatabaseService->loadCsvToArray($path);
        $this->assertIsArray($rs);
        $this->assertNotEquals('', $rs[0]['id']);
        $this->assertNotEquals('', $rs[0]['modified']);
        $this->assertNotEquals('', $rs[0]['created']);

        // init オプションを指定して、id, modified, created が空になっていることを確認
        $options = [
            'path' => $path,
            'encoding' => 'sjis',
            'init' => true,
        ];
        $this->BcDatabaseService->writeCsv('contents', $options);

        $this->assertTrue(file_exists($path));
        $rs = $this->BcDatabaseService->loadCsvToArray($path);
        $this->assertEquals('', $rs[0]['id']);
        $this->assertEquals('', $rs[0]['modified']);
        $this->assertEquals('', $rs[0]['created']);

        $file = new BcFile($path);
        $file->delete();
    }
    /**
     * test writeCsv
     * 一度に読み込む行数（chunk）より多い行を、重複・欠落なく書き出す
     * @return void
     */
    public function test_writeCsv_chunk()
    {
        for($i = 1; $i <= 5; $i++) {
            ContentFactory::make([
                'id' => 100 + $i,
                'name' => 'chunk' . $i,
                'type' => 'Page',
                'entity_id' => $i,
                'title' => 'チャンク' . $i,
                'lft' => $i * 2,
                'rght' => $i * 2 + 1,
            ])->persist();
        }
        $path = TMP . 'contents_chunk.csv';
        $this->BcDatabaseService->writeCsv('contents', [
            'path' => $path,
            'encoding' => 'UTF-8',
            'chunk' => 2,
        ]);
        $rs = $this->BcDatabaseService->loadCsvToArray($path);
        $this->assertEquals([101, 102, 103, 104, 105], array_map('intval', array_column($rs, 'id')));
        $this->assertEquals('チャンク5', $rs[4]['title']);

        // 行が無いテーブルでも、ヘッダだけを書き出す
        $this->BcDatabaseService->truncate('contents');
        $this->BcDatabaseService->writeCsv('contents', [
            'path' => $path,
            'encoding' => 'UTF-8',
            'chunk' => 2,
        ]);
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        $this->assertCount(1, $lines);
        $this->assertStringContainsString('"id"', $lines[0]);

        $file = new BcFile($path);
        $file->delete();
    }

    /**
     * test _dbEncToPhp
     * @param $value
     * @param $expected
     * @dataProvider dbEncToPhpDataProvider
     */
    public function test_dbEncToPhp($value, $expected)
    {
        $rs = $this->execPrivateMethod($this->BcDatabaseService, '_dbEncToPhp', [$value]);
        $this->assertEquals($expected, $rs);
    }

    public static function dbEncToPhpDataProvider()
    {
        return [
            ['utf8', 'UTF-8'],
            ['sjis', 'SJIS'],
            ['ujis', 'EUC-JP'],
        ];
    }
    /**
     * test _convertRecordToCsv
     * @return void
     */
    public function test_convertRecordToCsv()
    {
        $record = ['type' => 'test type', 'model' => 'test model'];
        $rs = $this->execPrivateMethod($this->BcDatabaseService, '_convertRecordToCsv', [$record]);
        $this->assertEquals('"test type"', $rs['type']);
        $this->assertEquals('"test model"', $rs['model']);
    }
    /**
     * test _phpEncToDb
     * @param $value
     * @param $expected
     * @dataProvider phpEncToDbDataProvider
     */
    public function test_phpEncToDb($value, $expected)
    {
        $rs = $this->execPrivateMethod($this->BcDatabaseService, '_phpEncToDb', [$value]);
        $this->assertEquals($expected, $rs);
    }

    public static function phpEncToDbDataProvider()
    {
        return [
            ['UTF-8', 'utf8'],
            ['SJIS', 'sjis'],
            ['EUC-JP', 'ujis']
        ];
    }

    /**
     * Test loadSchema
     */
    public function test_loadSchema()
    {
        $path = TMP . 'schema' . DS;
        $fileName = 'UserActionsSchema.php';
        $schemaFile = new BcFile($path . $fileName, true);
        $table = 'user_actions';
        // スキーマファイルを生成
        $schemaFile->write("<?php
use BaserCore\Database\Schema\BcSchema;
class UserActionsSchema extends BcSchema
{
    public \$table = '$table';
    public \$fields = [
        'id' => ['type' => 'integer', 'autoIncrement' => true],
        'contents' => ['type' => 'text', 'length' => 100],
        '_constraints' => [
            'primary' => ['type' => 'primary', 'columns' => ['id'], 'length' => []],
        ],
        '_options' => [
            'engine' => 'InnoDB',
            'collation' => 'utf8_general_ci'
        ]
    ];
}");
        // Create処理実行
        $this->BcDatabaseService->loadSchema(['type' => 'create', 'path' => $path, 'file' => $fileName]);
        $tableList = $this->getTableLocator()
            ->get('BaserCore.App')
            ->getConnection()
            ->getSchemaCollection()
            ->listTables();
        $this->assertContains($table, $tableList);
        // Drop処理実行
        $this->BcDatabaseService->loadSchema(['type' => 'drop', 'path' => $path, 'file' => $fileName]);
        $tableList = $this->getTableLocator()
            ->get('BaserCore.App')
            ->getConnection()
            ->getSchemaCollection()
            ->listTables();
        $this->assertNotContains($table, $tableList);
        // スキーマファイルを削除
        $schemaFile->delete();
    }

    /**
     * Test loadSchema with fully qualified BcSchema
     *
     * BcDbMigrator 等が `extends \BaserCore\Database\Schema\BcSchema`（完全修飾名・use 文なし）で
     * スキーマファイルを生成するケースでも、isValidSchemaFile が受理して読み込めることを検証する。
     */
    public function test_loadSchema_withFullyQualifiedBcSchema()
    {
        $path = TMP . 'schema' . DS;
        $fileName = 'UserActionsFqnSchema.php';
        $schemaFile = new BcFile($path . $fileName, true);
        $table = 'user_actions_fqn';
        // 完全修飾名（use 文なし）でスキーマファイルを生成
        $schemaFile->write("<?php
class UserActionsFqnSchema extends \\BaserCore\\Database\\Schema\\BcSchema
{
    public \$table = '$table';
    public \$fields = [
        'id' => ['type' => 'integer', 'autoIncrement' => true],
        'contents' => ['type' => 'text', 'length' => 100],
        '_constraints' => [
            'primary' => ['type' => 'primary', 'columns' => ['id'], 'length' => []],
        ],
        '_options' => [
            'engine' => 'InnoDB',
            'collation' => 'utf8_general_ci'
        ]
    ];
}");
        // Create処理実行（例外が投げられなければ FQN が受理されている）
        $this->BcDatabaseService->loadSchema(['type' => 'create', 'path' => $path, 'file' => $fileName]);
        $tableList = $this->getTableLocator()
            ->get('BaserCore.App')
            ->getConnection()
            ->getSchemaCollection()
            ->listTables();
        $this->assertContains($table, $tableList);
        // Drop処理実行
        $this->BcDatabaseService->loadSchema(['type' => 'drop', 'path' => $path, 'file' => $fileName]);
        $tableList = $this->getTableLocator()
            ->get('BaserCore.App')
            ->getConnection()
            ->getSchemaCollection()
            ->listTables();
        $this->assertNotContains($table, $tableList);
        // スキーマファイルを削除
        $schemaFile->delete();
    }

    /**
     * Test isValidSchemaFile rejects malicious top-level code
     *
     * GHSA-cg65-f2m7-9fqj: isValidSchemaFile() はクラス定義の中身しか検証しておらず、
     * クラス定義外に置かれた任意のPHP文が require_once 実行時に無条件で実行されてしまう
     * バイパスが存在した。トップレベル文のホワイトリスト検証により拒否されることを確認する。
     *
     * @dataProvider maliciousSchemaFileDataProvider
     */
    public function test_isValidSchemaFile_rejectsMaliciousTopLevelCode($phpCode)
    {
        $path = TMP . 'schema' . DS;
        $fileName = 'MaliciousSchema.php';
        $schemaFile = new BcFile($path . $fileName, true);
        $schemaFile->write($phpCode);

        $result = $this->execPrivateMethod($this->BcDatabaseService, 'isValidSchemaFile', [$path . $fileName]);
        $this->assertFalse($result);

        $schemaFile->delete();
    }

    public static function maliciousSchemaFileDataProvider()
    {
        return [
            'トップレベルに任意コード実行文が混入' => [
                "<?php\nuse BaserCore\\Database\\Schema\\BcSchema;\nsystem('id');\nclass MaliciousSchema extends BcSchema {\n    public \$table = 'malicious';\n}"
            ],
            'クラス定義の前に式文が混入' => [
                "<?php\nuse BaserCore\\Database\\Schema\\BcSchema;\n(function(){ return 1; })();\nclass MaliciousSchema extends BcSchema {\n    public \$table = 'malicious';\n}"
            ],
            'BcSchema と無関係なクラスのみ' => [
                "<?php\nclass MaliciousSchema {\n    public function __construct() { system('id'); }\n}"
            ],
            'drop メソッドをオーバーライド' => [
                "<?php\nuse BaserCore\\Database\\Schema\\BcSchema;\nclass MaliciousSchema extends BcSchema {\n    public \$table = 'malicious';\n    public function drop() { system('id'); }\n}"
            ],
            'create メソッドをオーバーライド' => [
                "<?php\nuse BaserCore\\Database\\Schema\\BcSchema;\nclass MaliciousSchema extends BcSchema {\n    public \$table = 'malicious';\n    public function create() { system('id'); }\n}"
            ],
            // GHSA-5hvm-279m-gg7r: drop/create 以外のメソッドでも require 後のインスタンス化で実行され得るため拒否する
            'BcSchema 継承クラスにコンストラクタ' => [
                "<?php\nuse BaserCore\\Database\\Schema\\BcSchema;\nclass MaliciousSchema extends BcSchema {\n    public \$table = 'malicious';\n    public function __construct() { system('id'); }\n}"
            ],
            'BcSchema 継承クラスに任意メソッド' => [
                "<?php\nuse BaserCore\\Database\\Schema\\BcSchema;\nclass MaliciousSchema extends BcSchema {\n    public \$table = 'malicious';\n    public function foo() { system('id'); }\n}"
            ],
            'declare ブロック内に任意コード' => [
                "<?php\ndeclare(ticks=1) {\n    system('id');\n}\nclass MaliciousSchema extends \\BaserCore\\Database\\Schema\\BcSchema {\n    public \$table = 'malicious';\n}"
            ],
            'クラスが2つ存在（2つ目に危険なコードを隠す）' => [
                "<?php\nuse BaserCore\\Database\\Schema\\BcSchema;\nclass MaliciousSchema extends BcSchema {\n    public \$table = 'malicious';\n}\nclass Payload {\n    public function __construct() { system('id'); }\n}"
            ],
            'プロパティフック（PHP 8.4）に任意コード' => [
                "<?php\nuse BaserCore\\Database\\Schema\\BcSchema;\nclass MaliciousSchema extends BcSchema {\n    public \$table { get { system('id'); return 'malicious'; } }\n}"
            ],
            'プロパティフック（set）に任意コード' => [
                "<?php\nuse BaserCore\\Database\\Schema\\BcSchema;\nclass MaliciousSchema extends BcSchema {\n    public \$table = 'malicious' { set { system('id'); } }\n}"
            ],
            'トレイトの利用' => [
                "<?php\nuse BaserCore\\Database\\Schema\\BcSchema;\nclass MaliciousSchema extends BcSchema {\n    use \\SomeTrait;\n    public \$table = 'malicious';\n}"
            ],
            'パースエラーとなる不正なPHP' => [
                "<?php\nclass {{{ invalid"
            ],
        ];
    }

    /**
     * Test loadSchema rejects malicious top-level code
     *
     * isValidSchemaFile() のバイパスにより悪意あるスキーマファイルが require_once されないことを、
     * loadSchema() 経由の例外到達で確認する（system() 等の実行有無を直接検証するのではなく、
     * require_once に到達しないことを到達可否で確認する設計）。
     */
    public function test_loadSchema_rejectsMaliciousTopLevelCode()
    {
        $path = TMP . 'schema' . DS;
        $fileName = 'MaliciousLoadSchema.php';
        $schemaFile = new BcFile($path . $fileName, true);
        $schemaFile->write("<?php\nuse BaserCore\\Database\\Schema\\BcSchema;\nsystem('id');\nclass MaliciousLoadSchema extends BcSchema {\n    public \$table = 'malicious_load';\n}");

        $this->expectException(\Exception::class);
        $this->expectExceptionMessageMatches('/無効なスキーマファイル/');
        try {
            $this->BcDatabaseService->loadSchema(['type' => 'create', 'path' => $path, 'file' => $fileName]);
        } finally {
            $schemaFile->delete();
        }
    }

    /**
     * Test getDatasourceName
     * @param $value
     * @param $expected
     * @dataProvider getDatasourceNameDataProvider
     */
    public function test_getDatasourceName($value, $expected)
    {
        $this->assertEquals($this->BcDatabaseService->getDatasourceName($value), $expected);
    }

    public static function getDatasourceNameDataProvider()
    {
        return [
            ['postgres', Postgres::class],
            ['mysql', Mysql::class],
            ['sqlite', Sqlite::class],
            ['customDataSource', 'customDataSource'],
        ];
    }

    /**
     * Test writeSchema
     */
    public function test_writeSchema()
    {
        $this->BcDatabaseService->writeSchema('users', [
            'path' => TMP . 'schema'
        ]);
        $expectedFile = TMP . 'schema/UsersSchema.php';
        $this->assertFileExists($expectedFile);
        $file = new BcFile($expectedFile);
        $file->delete();
    }

    /**
     * Test connectDb
     */
    public function test_connectDb()
    {
        // 接続情報を設定
        $config = [
            "datasource" => "MySQL",
            "database" => "test_basercms",
            "host" => "bc-db",
            "port" => "3306",
            "username" => "root",
            "password" => "root",
            "schema" => "",
            "prefix" => "",
            "encoding" => "utf8"
        ];

        // テスト対象メソッドを呼ぶ
        $db = $this->BcDatabaseService->connectDb($config);

        // 接続できていること
        $this->assertNotEmpty($db);
        $this->assertTrue($db->getDriver()->isConnected());
    }

    /**
     * Test getDataSource
     */
    public function test_getDataSource()
    {
        $database = ConnectionManager::getConfig('test')['database'];
        $this->assertStringContainsString('test_basercms', $database);

        $conn = $this->BcDatabaseService->getDataSource();
        $config = $this->getPrivateProperty($conn, "_config");
        $this->assertEquals($database, $config['database'], 'データソースが取得できること');

        $conn = $this->BcDatabaseService->getDataSource('test');
        $config = $this->getPrivateProperty($conn, "_config");
        $this->assertEquals($database, $config['database'], 'データソースが取得できること');

        $conn = $this->BcDatabaseService->getDataSource('test_debug_kit');
        $config = $this->getPrivateProperty($conn, "_config");
        $this->assertEquals('/var/www/html/tmp/debug_kit.sqlite', $config['database'], 'データソースが取得できること');

        // 指定されたデータソースが存在しない場合はエラー
        $this->expectException('\Cake\Datasource\Exception\MissingDatasourceConfigException');
        $conn = $this->BcDatabaseService->getDataSource('test_config');
    }

    /**
     * Test getDataSource (MissingDatasourceExceptionの場合)
     */
    // TODO このテストを利用すると全体のテストが失敗してしまうためスキップ。対応方法検討要
//    public function test_getDataSourceMissingDatasourceException()
//    {
//        // 指定されたデータソースが存在しない場合はエラー
//        $this->expectException('\Cake\Datasource\Exception\MissingDatasourceException');
//        $conn = $this->BcDatabaseService->getDataSource('test_config', ['datasource' => 'mysql']);
//    }

    /**
     * Test deleteTables
     */
    public function test_deleteTables()
    {
        // 対象メソッドを呼ぶ
        $result = $this->BcDatabaseService->deleteTables();
        $this->assertTrue($result, 'テーブル削除が成功していること');

        $db = $this->BcDatabaseService->getDataSource();
        $tables = $db->getSchemaCollection()->listTables();
        $this->assertCount(0, $tables, '全てのテーブルが削除されていること');

        // 後処理
        $this->test_deleteTablesForMigrations();
    }

    /**
     * Test deleteTables 引数ありの場合
     */
    public function test_deleteTablesArgs()
    {
        // 対象メソッドを呼ぶ
        $result = $this->BcDatabaseService->deleteTables('test', ['driver' => 'mysql']);
        $this->assertTrue($result, 'テーブル削除が成功していること');

        $db = $this->BcDatabaseService->getDataSource();
        $tables = $db->getSchemaCollection()->listTables();
        $this->assertCount(0, $tables, '全てのテーブルが削除されていること');

        // 後処理
        $this->test_deleteTablesForMigrations();
    }

    /**
     * Test deleteTables with malicious schema value
     *
     * GHSA-cg65-f2m7-9fqj: dbConfig['schema'] にSQLメタ文字を含む値を渡しても deleteTables() が
     * 例外なく完走することを確認する。mysql 分岐では schema は使用されないため直接的な
     * SQLi検証にはならないが、引数として安全に受理されることの回帰防止として設置する。
     * postgres 分岐でのバインド化はPostgreSQLテスト環境が無いためコードレビューで担保する。
     */
    public function test_deleteTablesArgs_withMaliciousSchemaValue()
    {
        $result = $this->BcDatabaseService->deleteTables('test', [
            'driver' => 'mysql',
            'schema' => "public'; DROP TABLE users; --",
        ]);
        $this->assertTrue($result, 'schemaに不正な値が含まれていても正常に完走すること');

        $db = $this->BcDatabaseService->getDataSource();
        $tables = $db->getSchemaCollection()->listTables();
        $this->assertCount(0, $tables, '全てのテーブルが削除されていること');

        // 後処理
        $this->test_deleteTablesForMigrations();
    }

    /**
     * Test deleteTables
     * tearDown でテーブルを truncate しており、テーブルが存在しないというエラーが出てしまうので、
     * テーブルを再作成しておく
     */
    private function test_deleteTablesForMigrations()
    {
        $migrations = new Migrations();
        $plugins = [
            'BaserCore',
            'BcBlog',
            'BcContentLink',
            'BcCustomContent',
            'BcEditorTemplate',
            'BcFavorite',
            'BcMail',
            'BcMcp',
            'BcSearchIndex',
            'BcSeo',
            'BcThemeConfig',
            'BcThemeFile',
            'BcUploader',
            'BcWidgetArea',
        ];
        foreach ($plugins as $plugin) {
            $migrate = $migrations->migrate([
                'connection' => 'test',
                'plugin' => $plugin,
            ]);
            $this->assertTrue($migrate);
        }
    }

    /**
     * Test checkDbConnection
     */
    public function test_checkDbConnection()
    {
        // 接続情報を設定（テストを実行している DB）
        $config = $this->getTestDbConfig();
        //接続できる場合、エラを返さない
        $this->BcDatabaseService->checkDbConnection($config);

        // 接続できない場合、
        $config['datasource'] = 'MySQL2';
        $this->expectException("BaserCore\Error\BcException");
        $this->expectExceptionMessage('ドライバが見つかりません Driver is not defined.(MySQL|Postgres|SQLite)');
        $this->BcDatabaseService->checkDbConnection($config);
    }

    /**
     * Test testConnectDb
     */
    public function test_testConnectDb()
    {
        $this->loadPlugins(['BcInstaller']);
        // 接続情報を設定（テストを実行している DB）
        $config = $this->getTestDbConfig();
        //接続できる場合、エラを返さない
        $this->BcDatabaseService->testConnectDb($config);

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

        $this->BcDatabaseService->testConnectDb($config);
    }

    /**
     * Test testConnectDb
     */
    public function test_testConnectDb_server_error()
    {
        $this->expectException("BaserCore\Error\BcException");
        $this->expectExceptionMessage('データベースへの接続でエラーが発生しました。データベース設定を見直してください。
サーバー上に指定されたデータベースが存在しない可能性が高いです。');

        $this->BcDatabaseService->testConnectDb([]);
    }

    /**
     * Test constructionTable
     */
    public function test_constructionTable()
    {
        //Migrationsフォルダーがあるプラグイン
        $this->assertTrue($this->BcDatabaseService->constructionTable('bc-widget-area', 'test'));

        //Migrationsフォルダーがないプラグイン
        $this->assertFalse($this->BcDatabaseService->constructionTable('BcThemeSample'));
    }

    /**
     * Test migrate
     */
    public function test_migrate()
    {
        //Migrationsフォルダーがないプラグイン
        $this->assertFalse($this->BcDatabaseService->migrate('BcThemeSample'));

        //Migrationsフォルダーがあるプラグイン
        $this->assertTrue($this->BcDatabaseService->migrate('bc-widget-area', 'test'));
    }

    /**
     * Test tableExist
     */
    public function test_tableExist()
    {
        // テーブル生成
        $table = 'table_test_exist';
        $columns = [
            'id' => ['type' => 'integer'],
            'contents' => ['type' => 'text'],
        ];
        $schema = new BcSchema($table, $columns);
        $schema->create();

        // 対象メソッドを呼ぶ
        $result = $this->BcDatabaseService->tableExists($table);
        $this->assertTrue($result, 'テーブルが存在すること');

        // テーブル削除
        $this->BcDatabaseService->dropTable($table);
    }

    /**
     * Test dropTable
     */
    public function test_dropTable()
    {
        // テーブル生成
        $table = 'table_test_exist';
        $columns = [
            'id' => ['type' => 'integer'],
            'contents' => ['type' => 'text'],
        ];
        $schema = new BcSchema($table, $columns);
        $schema->create();

        // 対象メソッドを呼ぶ
        $result = $this->BcDatabaseService->dropTable($table);
        $this->assertTrue($result, 'テーブル削除しました。');

        // テーブル存在のチェック
        $result = $this->BcDatabaseService->tableExists($table);
        $this->assertFalse($result, 'テーブルが存在しないこと');
    }


    /**
     * Test getSequence
     */
    public function test_getSequence()
    {
        //default value field
        $result = $this->BcDatabaseService->getSequence('test');
        $this->assertEquals('test_id_seq', $result);

        //specific value field
        $result = $this->BcDatabaseService->getSequence('orders', 'order_number');
        $this->assertEquals('orders_order_number_seq', $result);

        //table and field different
        $result = $this->BcDatabaseService->getSequence('products', 'product_code');
        $this->assertEquals('products_product_code_seq', $result);
    }

    /**
     * Test renameTable
     */
    public function test_renameTable()
    {
        // create table
        $table = 'table_test_create';
        $columns = [
            'no' => ['type' => 'integer'],
            'contents' => ['type' => 'text'],
        ];

        $result = $this->BcDatabaseService->createTable($table, $columns);
        $this->assertTrue($result);

        // rename table
        $newTable = 'table_test_rename';
        $result = $this->BcDatabaseService->renameTable($table, $newTable);
        $this->assertTrue($result);

        // check exist
        $result = $this->BcDatabaseService->tableExists($newTable);
        $this->assertTrue($result);

        // drop table
        $this->BcDatabaseService->dropTable($newTable);
    }


    /**
     * Test columnExists
     */
    public function test_columnExists()
    {
        // create table
        $table = 'table_test_column_exist';
        $columns = [
            'contents' => ['type' => 'text'],
        ];
        $this->BcDatabaseService->createTable($table, $columns);

        //check table exist
        $result = $this->BcDatabaseService->tableExists($table);
        $this->assertTrue($result);

        //check column exist
        $result = $this->BcDatabaseService->columnExists($table, 'contents');
        $this->assertTrue($result);

        //check column not exist
        $result = $this->BcDatabaseService->columnExists($table, 'new_column');
        $this->assertFalse($result);

        // drop table
        $this->BcDatabaseService->dropTable($table);
    }

    /**
     * test updateSequence
     * @TODO PostgreSQLのテスト
     */
    public function testUpdateSequence()
    {
        // デフォルトdriver：MYSQL
        $this->assertTrue($this->BcDatabaseService->updateSequence());
    }

    /**
     * test updateSequence
     * id の無いテーブルがあってもエラーにならないこと
     */
    public function testUpdateSequence_tableWithoutId()
    {
        $table = 'table_test_without_id';
        $this->BcDatabaseService->getDataSource()->execute("CREATE TABLE $table (code VARCHAR(20) PRIMARY KEY)");
        try {
            $this->assertTrue($this->BcDatabaseService->updateSequence());
        } finally {
            $this->BcDatabaseService->dropTable($table);
        }
    }
}
