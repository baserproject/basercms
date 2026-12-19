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

use BaserCore\Service\PluginsService;
use BaserCore\Service\SiteConfigsServiceInterface;
use BaserCore\Test\Factory\PluginFactory;
use BaserCore\Test\Factory\SiteConfigFactory;
use BaserCore\Test\Scenario\PluginsScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcComposer;
use BaserCore\Utility\BcContainer;
use BaserCore\Utility\BcZip;
use BaserCore\Utility\BcFile;
use BaserCore\Utility\BcFolder;
use BaserCore\Utility\BcUtil;
use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Core\Plugin;
use Cake\Log\Log;
use Cake\Core\App;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use Composer\Package\Archiver\ZipArchiver;
use Laminas\Diactoros\UploadedFile;

/**
 * Class PluginsServiceTest
 * @property PluginsService $Plugins
 */
class PluginsServiceTest extends BcTestCase
{

    /**
     * ScenarioAwareTrait
     */
    use ScenarioAwareTrait;

    /**
     * @var PluginsService|null
     */
    public $Plugins = null;

    /**
     * Set Up
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->loadFixtureScenario(PluginsScenario::class);
        $this->Plugins = new PluginsService();
    }

    /**
     * Tear Down
     *
     * @return void
     */
    public function tearDown(): void
    {
        unset($this->Plugins);
        parent::tearDown();
    }

    /**
     * test __construct
     */
    public function test__construct()
    {
        $this->assertTrue(isset($this->Plugins->Plugins));
    }

    /**
     * sortModeが1の時、DBに登録されてるプラグインのみ取得
     * sortModeが0の時、DBに登録されてるプラグインとプラグインファイル全て取得
     * @param string $sortMode ソートモードかどうか ｜ DBに登録されてるデータかファイルも含めるか
     * @param string $expectedPlugin 期待されるプラグイン
     * @param string $expectedCount 期待される取得数
     * @return void
     * Test getIndex
     * @dataProvider indexDataprovider
     */
    public function testGetIndex($sortMode, $expectedPlugin): void
    {
        // テスト用のプラグインフォルダ作成
        $pluginPath = App::path('plugins')[0] . DS . 'BcTest';
        $folder = new BcFolder($pluginPath);
        $folder->create();
        $file = new BcFile($pluginPath . DS . 'config.php');
        $file->write("<?php return ['type' => 'Plugin'];");

        $plugins = $this->Plugins->getIndex($sortMode);
        $pluginNames = [];
        foreach($plugins as $plugin) {
            $pluginNames[] = $plugin->name;
        }
        //期待されるプラグインを含むか
        $this->assertContains($expectedPlugin, $pluginNames);
        (new BcFolder($pluginPath))->delete();
        if ($sortMode) {
            // フォルダ内プラグインが含まれてないか
            $this->assertNotContains('BcTest', $pluginNames);
        }
    }
    public static function indexDataprovider()
    {
        return [
            // 普通の場合 | DBに登録されてるプラグインとプラグインファイル全て
            ["0", 'BcTest'],
            // ソートモードの場合 | DBに登録されてるプラグインのみ
            ["1", 'BcBlog'],
        ];
    }

    /**
     * test install
     */
    public function testInstall()
    {
        $this->markTestIncomplete('このメソッドを利用すると全体のテストが失敗してしまうためスキップ。対応方法検討要');
        // データが初期化されなくなってしまう。dropTableでトリガーが削除されるのが原因の様子

        // 正常な場合
        $this->assertTrue($this->Plugins->install('BcUploader', true, 'test'));
        // プラグインがない場合
        try {
            $this->Plugins->install('UnKnown', true, 'test');
        } catch (\Exception $e) {
            $this->assertEquals("Plugin UnKnown could not be found.", $e->getMessage());
        }
        // フォルダはあるがインストールできない場合
        $pluginPath = App::path('plugins')[0] . DS . 'BcTest';
        $folder = new BcFolder($pluginPath);
        $folder->create();
        try {
            $this->assertNull($this->Plugins->install('BcTest', true, 'test'));
        } catch (\Exception $e) {
            $this->assertEquals("プラグインに Plugin クラスが存在しません。src ディレクトリ配下に作成してください。", $e->getMessage());
        }
        (new BcFolder($pluginPath))->delete();
    }

    /**
     * test getByName
     */
    public function testGetByName()
    {
        $this->assertEquals('BcBlog', $this->Plugins->getByName('BcBlog')->name);
        $this->assertNull($this->Plugins->getByName('Test'));
    }

    /**
     * test resetDb
     * @throws \Exception
     */
    public function testResetDb()
    {
        $this->markTestIncomplete('このメソッドを利用すると全体のテストが失敗してしまうためスキップ。対応方法検討要');
        // データが初期化されなくなってしまう。dropTableでトリガーが削除されるのが原因の様子

        $this->Plugins->install('BcBlog', true, 'test');
        $blogPosts = $this->getTableLocator()->get('BcBlog.plugins');

        $rs = $blogPosts->find()->where(['name' => 'BcBlog'])->first();
        $this->assertTrue($rs->db_init);

        $this->Plugins->resetDb('BcBlog', 'test');

        $rs = $blogPosts->find()->where(['name' => 'BcBlog'])->first();
        $this->assertFalse($rs->db_init);
    }

    /**
     * test uninstall
     */
    public function testUninstall()
    {
        // TODO インストールの処理とまとめる予定
        $this->markTestIncomplete('テストが未実装です');
    }

    /**
     * test get
     */
    public function testGet()
    {
        $plugin = $this->Plugins->get(1);
        $this->assertEquals('BcBlog', $plugin->name);
    }

    /**
     * test getInstallStatusMessage
     */
    public function testGetInstallStatusMessage()
    {
        $this->assertEquals('既にインストール済のプラグインです。', $this->Plugins->getInstallStatusMessage('BcBlog'));
        $this->assertEquals('インストールしようとしているプラグインのフォルダが存在しません。', $this->Plugins->getInstallStatusMessage('BcTest'));
        $pluginPath = App::path('plugins')[0] . DS . 'BcTest';
        $folder = new BcFolder($pluginPath);
        $folder->create();
        $this->assertEquals('', $this->Plugins->getInstallStatusMessage('BcTest'));
        $folder->delete();
    }

    /**
     * test getVersion
     */
    public function test_getVersion()
    {
        $this->assertEquals('', $this->Plugins->getVersion('Hoge'));
        PluginFactory::make(['name' => 'Hoge', 'version' => '2.0.0'])->persist();
        $this->assertEquals('2.0.0', $this->Plugins->getVersion('Hoge'));
    }

    /**
     * test update
     * @throws \Exception
     */
    public function test_update()
    {
        // プラグイン
        $this->Plugins->install('BcPluginSample', true, 'test');
        $pluginPath = Plugin::path('BcPluginSample');
        rename($pluginPath . 'VERSION.txt', $pluginPath . 'VERSION.bak.txt');
        $file = new BcFile($pluginPath . 'VERSION.txt');
        $file->write('10.0.0');
        $this->Plugins->update('BcPluginSample', 'test');
        $this->assertEquals('10.0.0', $this->Plugins->getVersion('BcPluginSample'));
        rename($pluginPath . 'VERSION.bak.txt', $pluginPath . 'VERSION.txt');

        $siteConfig = BcContainer::get()->get(SiteConfigsServiceInterface::class);
        $siteConfig->setValue('version', '5.1.0');

        // コア
        rename(BASER . 'VERSION.txt', BASER . 'VERSION.bak.txt');
        $file = new BcFile(BASER . 'VERSION.txt');
        $file->write('10.0.0');
        $this->Plugins->update('BaserCore', 'test');
        $plugins = array_merge(['BaserCore'], Configure::read('BcApp.corePlugins'));
        foreach($plugins as $plugin) {
            $this->assertEquals('10.0.0', BcUtil::getVersion($plugin));
        }
        rename(BASER . 'VERSION.bak.txt', BASER . 'VERSION.txt');
    }

    /**
     * test_canUpdateDbOnly
     * @dataProvider canUpdateDbOnlyDataProvider
     */
    public function test_canUpdateDbOnly(string $programVersion, ?string $dbVersion, bool $isDev, bool $expected)
    {
        $this->assertSame($expected, $this->Plugins->canUpdateDbOnly($programVersion, $dbVersion, $isDev));
    }

    public static function canUpdateDbOnlyDataProvider(): array
    {
        return [
            'パッチが新しい' => ['5.4.4', '5.4.3', false, true],
            'マイナーが新しい' => ['5.5.0', '5.4.3', false, true],
            '同じ' => ['5.4.3', '5.4.3', false, false],
            'プログラムが古い' => ['5.4.2', '5.4.3', false, false],
            '開発版' => ['5.4.4', '5.4.3', true, false],
            'DBバージョンなし' => ['5.4.4', null, false, false],
            '解析不能なバージョン' => ['dev', '5.4.3', false, false],
            'DBバージョンが解析不能' => ['5.4.4', 'dev', false, false],
            'パッチが2桁' => ['5.4.10', '5.4.9', false, true],
        ];
    }

    /**
     * test_isDbOnlyUpdatable
     * テスト環境は開発版のため false になる
     */
    public function test_isDbOnlyUpdatable()
    {
        $this->assertFalse($this->Plugins->isDbOnlyUpdatable());
    }

    /**
     * test_createAssetsSymlinkSafely
     */
    public function test_createAssetsSymlinkSafely()
    {
        \BaserCore\Utility\BcUpdateLog::clear();
        $stub = new class {
            public function createAssetsSymlink()
            {
                throw new \RuntimeException('failed');
            }
        };
        $this->execPrivateMethod($this->Plugins, 'createAssetsSymlinkSafely', [$stub]);
        $this->assertStringContainsString(
            'アセットのシンボリックリンクを作成できませんでした',
            implode("\n", \BaserCore\Utility\BcUpdateLog::get())
        );
        \BaserCore\Utility\BcUpdateLog::clear();
    }

    /**
     * test Update Core Fail
     *
     * @return void
     */
    public function test_updateCoreFails()
    {
        rename(BASER . 'VERSION.txt', BASER . 'VERSION.bak.txt');
        $file = new BcFile(BASER . 'VERSION.txt');
        $file->write('10.0.0');

        // 失敗用のマイグレーションファイルを作成
        $path = $this->createFailMigration();

        // 失敗を確認
        $this->assertFalse($this->Plugins->update('BaserCore', 'test'));

        // 無効化されたプラグインの有効化を確認
        $this->assertEquals(5, $this->getTableLocator()->get('BaserCore.Plugins')->find()->where(['status' => true])->count());

        rename(BASER . 'VERSION.bak.txt', BASER . 'VERSION.txt');
        unlink($path);
    }

    /**
     * コアのアップデートを失敗させるためのマイグレーションファイルを作成する
     *
     * test_updateCoreFail にて利用
     *
     * 既に存在するIDを利用することで失敗させる
     *
     * @return string
     */
    protected function createFailMigration()
    {
        $path = Plugin::path('BaserCore') . 'config' . DS . 'Migrations' . DS . '20230328000000_TestMigration.php';
        $file = new BcFile($path);
        $data = <<< EOF
<?php
use BaserCore\Database\Migration\BcMigration;
class TestMigration extends BcMigration
{
    public function up(){}
}
EOF;
        $file->write($data);
        return $path;
    }

    /**
     * test detachAll
     */
    public function test_detachAll()
    {
        $result = $this->Plugins->detachAll();
        $this->assertEquals(5, count($result));
    }

    /**
     * test attachAllFromIds
     * @return void
     */
    public function test_attachAllFromIds()
    {
        $plugins = $this->Plugins->getIndex(false);
        $this->assertTrue($plugins[1]->status);

        $ids = [1, 2];

        $this->Plugins->detachAll();

        $this->Plugins->attachAllFromIds($ids);
        $plugin = $this->Plugins->get(1);
        $this->assertTrue($plugin->status);

        $plugin = $this->Plugins->get(2);
        $this->assertTrue($plugin->status);
    }

    /**
     * test attachAllFromIds with 配列：null
     * @return void
     */
    public function test_attachAllFromIds_false()
    {
        $ids = null;
        $rs = $this->Plugins->attachAllFromIds($ids);

        $this->assertNull($rs);
    }

    /**
     * test getMarketPlugins
     * @return void
     */
    public function testGetMarketPlugins()
    {
        $this->markTestIncomplete('TODO 直接外部ではなく Mockのテストに切り替える');
        $rs = $this->Plugins->getMarketPlugins();
        $this->assertNotEmpty($rs, 'baserマーケットのデータが読み込めませんでした。テストを再実行してください。');
        $caches = Cache::read('baserMarketPlugins', '_bc_env_');
        $this->assertIsArray($caches);
    }

    /**
     * test getNamesById
     * @return void
     */
    public function testGetNamesById()
    {
        $rs = $this->Plugins->getNamesById([1, 2, 3]);

        $this->assertEquals('ブログ', $rs[1]);
        $this->assertEquals('メール', $rs[2]);
        $this->assertEquals('アップローダー', $rs[3]);
    }

    /**
     * test batch
     * @return void
     */
    public function testBatch()
    {
        PluginFactory::make(['id' => 10, 'name' => 'plugin 1', 'status' => 1])->persist();
        PluginFactory::make(['id' => 11, 'name' => 'plugin 2', 'status' => 1])->persist();
        PluginFactory::make(['id' => 12, 'name' => 'plugin 3', 'status' => 1])->persist();

        $this->Plugins->batch('detach', [10, 11, 12]);

        $this->assertFalse($this->Plugins->get(10)->status);
        $this->assertFalse($this->Plugins->get(11)->status);
        $this->assertFalse($this->Plugins->get(12)->status);
    }

    /**
     * test add
     */
    public function test_add()
    {
        $path = BASER_PLUGINS . 'BcThemeSample';
        $zipSrcPath = TMP . 'zip' . DS;
        $folder = new BcFolder($zipSrcPath);
        $folder->create();
        //copy
        $folder = new BcFolder($path);
        $folder->copy( $zipSrcPath. 'BcThemeSample2');
        $plugin = 'BcThemeSample2';
        $zip = new ZipArchiver();
        $testFile = $zipSrcPath . $plugin . '.zip';
        $zip->archive($zipSrcPath, $testFile, true);
        $size = filesize($path);
        $type = BcUtil::getContentType($testFile);

        $this->setUploadFileToRequest('file', $testFile);

        $files = new UploadedFile(
            $testFile,
            $size,
            UPLOAD_ERR_OK,
            $plugin . '.zip',
            $type
        );

        //成功
        $rs = $this->Plugins->add(["file" => $files]);
        $this->assertEquals('BcThemeSample2', $rs);
        //plugins/ 内に、Zipファイルを展開して配置する。
        $this->assertTrue(is_dir(ROOT . DS . 'plugins' . DS . $plugin));

        //  既に /plugins/ 内に同名のプラグインが存在する場合には、数字付きのディレクトリ名（PluginName2）にリネームする。
        $folder = new BcFolder($zipSrcPath);
        $folder->create();
        //copy
        $folder = new BcFolder($path);
        $folder->copy($zipSrcPath . 'BcThemeSample2');
        $zip = new ZipArchiver();
        $zip->archive($zipSrcPath, $testFile, true);
        $this->setUploadFileToRequest('file', $testFile);
        $files = new UploadedFile(
            $testFile,
            $size,
            UPLOAD_ERR_OK,
            $plugin . '.zip',
            $type
        );

        $rs = $this->Plugins->add(["file" => $files]);
        $this->assertEquals('BcThemeSample3', $rs);

        //テスト実行後不要ファイルを削除
        $folder = new BcFolder(ROOT . DS . 'plugins' . DS . $plugin);
        $folder->delete();
        $folder = new BcFolder(ROOT . DS . 'plugins' . DS . 'BcThemeSample3');
        $folder->delete();
        $folder = new BcFolder($zipSrcPath);
        $folder->delete();

        // TODO ローカルでは成功するが、GitHubActions上でうまくいかないためコメントアウト（原因不明）
        // post_max_size　を超えた場合、サーバーに設定されているサイズ制限を超えた場合、
//        $this->setUploadFileToRequest('file', 'test.zip');
//        $postMaxSizeMega = preg_replace('/M\z/', '', ini_get('post_max_size'));
//        $postMaxSizeByte = $postMaxSizeMega * 1024 * 1024;
//        $_SERVER['CONTENT_LENGTH'] = $postMaxSizeByte + 1;
//        $_SERVER['REQUEST_METHOD'] = 'POST';
//        $files = new UploadedFile(
//            'test.zip',
//            1,
//            UPLOAD_ERR_OK,
//            'test.zip',
//            'zip'
//        );
//        $this->expectException("BaserCore\Error\BcException");
//        $this->expectExceptionMessage("送信できるデータ量を超えています。合計で " . ini_get('post_max_size') . " 以内のデータを送信してください。");
//        $this->Plugins->add(["file" => $files]);
    }

    /**
     * test getAvailableCoreVersionInfo
     * @return void
     * @dataProvider getAvailableCoreVersionInfoDataProvider
     */
    public function test_getAvailableCoreVersionInfo(
        string $currentVersion,
        array $releaseVersions,
        string $expectLatest,
        array $expectAvailable
    )
    {
        $versionPath = Plugin::path('BaserCore') . 'VERSION.txt';
        $versionBakPath = Plugin::path('BaserCore') . 'VERSION.bak.txt';
        $rssPath = WWW_ROOT . 'baser-core.rss';

        // バックアップを取得する
        copy($versionPath, $versionBakPath);
        // オートアップデートを有効化
        SiteConfigFactory::make(['name' => 'use_update_notice', 'value' => true])->persist();
        // BcApp.coreReleaseUrl を書き換える
        Configure::write('BcApp.coreReleaseUrl', $rssPath);
        // バージョンを書き換える
        $file = new BcFile($versionPath);
        $file->write($currentVersion);
        // RSSを生成
        $this->createReleaseRss($releaseVersions);
        // キャッシュを削除
        Cache::delete('coreReleaseInfo', '_bc_update_');

        // 実行
        $versionInfo = $this->Plugins->getAvailableCoreVersionInfo();
        $this->assertEquals($expectLatest, $versionInfo['latest']);
        $this->assertEquals($expectAvailable, $versionInfo['versions']);

        // 初期化
        rename($versionBakPath, $versionPath);
        unlink($rssPath);
    }

    /**
     * test getAvailableCoreVersionInfo
     * 取得に失敗したら控え、一定時間は再取得しない
     * @return void
     */
    public function test_getAvailableCoreVersionInfoRetryAfterFailure()
    {
        $rssPath = WWW_ROOT . 'baser-core.rss';
        SiteConfigFactory::make(['name' => 'use_update_notice', 'value' => true])->persist();
        Cache::delete('coreReleaseInfo', '_bc_update_');
        Cache::delete('coreReleaseInfo.failed', '_bc_update_');

        // RSS でないものが返ると失敗として控え、空を返す
        file_put_contents($rssPath, '<html><body>Service Unavailable');
        Configure::write('BcApp.coreReleaseUrl', $rssPath);
        $this->assertEquals([], $this->Plugins->getAvailableCoreVersionInfo());
        $this->assertNotEmpty(Cache::read('coreReleaseInfo.failed', '_bc_update_'));

        // 控えがある間は、取得できる状態になっても再取得しない
        $this->createReleaseRss(['5.0.2', '5.0.1', '5.0.0']);
        $this->assertEquals([], $this->Plugins->getAvailableCoreVersionInfo());

        // 一定時間が過ぎたら再取得し、控えを消す
        Cache::write('coreReleaseInfo.failed', time() - PluginsService::CORE_RELEASE_FAILURE_RETRY_INTERVAL, '_bc_update_');
        $versionInfo = $this->Plugins->getAvailableCoreVersionInfo();
        $this->assertEquals('5.0.2', $versionInfo['latest']);
        $this->assertNull(Cache::read('coreReleaseInfo.failed', '_bc_update_'));

        // 初期化
        unlink($rssPath);
        Cache::delete('coreReleaseInfo', '_bc_update_');
    }

    public static function getAvailableCoreVersionInfoDataProvider()
    {
        return [
            // 通常
            ['5.0.0', ['5.0.2', '5.0.1', '5.0.0'], '5.0.2', ['5.0.2', '5.0.1']],
            // リリースに dev が含まれている場合
            ['5.0.0', ['5.0.2-dev', '5.0.1-dev', '5.0.0'], '5.0.0', []],
            // マイナーアップデートの場合
            ['5.0.0', ['5.1.0', '5.0.0'], '5.1.0', ['5.1.0']],
            // メジャーアップデートの場合
            ['5.0.0', ['6.0.0', '5.5.0'], '5.5.0', ['5.5.0']],
            // アップデート対象が古いものしかない場合
            ['5.0.0', ['5.0.0', '4.9.0'], '5.0.0', []],
            // アップデート対象が全く取れない場合
            ['5.0.0', [], '', []],
        ];
    }

    /**
     * リリース情報のRSSを作成する
     * @param array $versions
     * @return void
     */
    public function createReleaseRss(array $versions)
    {
        $url = WWW_ROOT . 'baser-core.rss';
        $rss = <<< EOF
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0" xmlns:slash="http://purl.org/rss/1.0/modules/slash/">
  <channel>
    <title>baserproject/baser-core releases</title>
    <description>Latest releases on Packagist of baserproject/baser-core.</description>
    <pubDate>Wed, 19 Apr 2023 07:17:04 +0000</pubDate>
    <generator>Packagist</generator>
    <link>https://packagist.org/packages/baserproject/baser-core</link>
EOF;
        foreach($versions as $version) {
            $rss .= <<< EOF
    <item>
      <title>baserproject/baser-core ({$version})</title>
      <description><![CDATA[baserCMS plugin for CakePHP]]></description>
      <pubDate>Wed, 19 Apr 2023 07:17:04 +0000</pubDate>
      <link>https://packagist.org/packages/baserproject/baser-core</link>
      <guid isPermaLink="false">baserproject/baser-core {$version}</guid>
      <slash:comments>0</slash:comments>
    </item>
EOF;
        }
        $rss .= <<< EOF
  </channel>
</rss>
EOF;
        $file = new BcFile($url);
        $file->write($rss);
    }

    /**
     * test getCoreUpdate targetVersion バリデーション
     * @dataProvider provideGetCoreUpdateInvalidTargetVersion
     */
    public function testGetCoreUpdateWithInvalidTargetVersion(string $targetVersion): void
    {
        $this->expectException("BaserCore\Error\BcException");
        $this->Plugins->getCoreUpdate($targetVersion, 'php');
    }

    public static function provideGetCoreUpdateInvalidTargetVersion(): array
    {
        return [
            'セミコロン付き' => ['5.2.2; curl http://evil.com'],
            'パイプ付き' => ['5.2.2|id'],
            'ワイルドカード' => ['5.2.x'],
            '空文字' => [''],
            '文字列のみ' => ['invalid'],
        ];
    }

    /**
     * test getCoreUpdate php バリデーション
     * @dataProvider provideGetCoreUpdateInvalidPhp
     */
    public function testGetCoreUpdateWithInvalidPhp(string $php): void
    {
        $this->expectException("BaserCore\Error\BcException");
        $this->Plugins->getCoreUpdate('5.2.2', $php);
    }

    public static function provideGetCoreUpdateInvalidPhp(): array
    {
        return [
            'セミコロン付き' => ['curl http://evil.com;'],
            'パイプ付き' => ['/usr/local/bin/php|id'],
            'スペース付き' => ['/usr/local/bin/php -r "system(\'id\')"'],
            'アンパサンド付き' => ['/usr/bin/php & curl evil.com'],
            'バッククォート付き' => ['`id`'],
            // 文字種は妥当だが php 以外の実行ファイル（basename 検証）
            'php 以外の実行ファイル' => ['/usr/bin/curl'],
            '相対パスの別コマンド' => ['bin/cake'],
            'php で始まらないファイル名' => ['/usr/local/bin/myphp'],
            'php の後に不正な文字' => ['/usr/bin/php-evil'],
        ];
    }

    /**
     * test getCoreUpdate
     * @return void
     */
    public function testGetCoreUpdateAndUpdateCoreFiles()
    {
        // このテストは、monorepo自体(replaceでbaserproject/*を自己解決しており、
        // vendor/plugins配下のいずれにもbaser-core自身のcomposer.jsonが存在しない)を
        // ソースにして「cakephp 5.2系pin → cakephp 4.4系を要求する旧baser-core 5.0.15への
        // ダウングレード」を試みるため、relaxFrameworkConstraints() が対象を検出できず、
        // 別の要因で失敗する(ComposerCommandTest::testExecuteOnUpdateTmp と同根)。
        // 実際の配布サイト(replaceを使わずbaser-coreが実インストールされる)を模した形に
        // 調整してから再実装する
        $this->markTestIncomplete('monorepo特有のreplace構成により、ダウングレード方向のシナリオ再現には別途テスト環境の調整が必要');
        // composer.json をバックアップ
        copy(ROOT . DS . 'composer.json', ROOT . DS . 'composer.bak.json');
        copy(ROOT . DS . 'composer.lock', ROOT . DS . 'composer.bak.lock');

        // composer.json を配布用に更新
        BcComposer::setup('', ROOT . DS);
        BcComposer::setupComposerForDistribution('5.0.15');

        // getCoreUpdate 実行
        $this->Plugins->getCoreUpdate('5.0.15', 'php');

        // バージョンを確認
        $this->assertEquals('5.0.15', BcUtil::getVersion('BaserCore', true));

        // coreDownloaded を確認
        $this->assertTrue(Cache::read('coreDownloaded', '_bc_update_'));

        // updateCoreFiles 実行
        $this->Plugins->updateCoreFiles();
        // バージョンを確認
        $file = new BcFile(ROOT . DS . 'vendor' . DS . 'baserproject' . DS . 'baser-core' . DS . 'VERSION.txt');
        $versionData = $file->read();
        $aryVersionData = explode("\n", $versionData);
        $this->assertEquals('5.0.15', $aryVersionData[0]);

        // vendor を元に戻す
        (new BcFolder(ROOT . DS . 'vendor'))->delete();
        $zip = new BcZip();
        $zip->extract(TMP . 'update' . DS . 'vendor.zip', ROOT . DS . 'vendor');

        // 一時ファイルを削除
        (new BcFolder(TMP . 'update'))->delete();

        // composer.json を元に戻す
        rename(ROOT . DS . 'composer.bak.json', ROOT . DS . 'composer.json');
        rename(ROOT . DS . 'composer.bak.lock', ROOT . DS . 'composer.lock');
    }

    /**
     * test rollbackCore
     * @return void
     */
    public function testRollbackCore()
    {
        $this->markTestIncomplete('CakePHPのバージョンの問題があるので、baserCMS 5.1.0 をリリースしてから再実装する');
        // composer.json をバックアップ
        copy(ROOT . DS . 'composer.json', ROOT . DS . 'composer.bak.json');
        // composer.json を配布用に更新
        BcComposer::setup('', ROOT . DS);
        BcComposer::setupComposerForDistribution('5.1.1');

        // ロールバック
        $this->Plugins->rollbackCore('5.0.15', 'php');

        // バージョンを確認
        $file = new BcFile(ROOT . DS . 'vendor' . DS . 'baserproject' . DS . 'baser-core' . DS . 'VERSION.txt');
        $versionData = $file->read();
        $aryVersionData = explode("\n", $versionData);
        $this->assertEquals('5.0.15', $aryVersionData[0]);

        // composer.json を元に戻す
        rename(ROOT . DS . 'composer.bak.json', ROOT . DS . 'composer.json');
        // vendor 内の baserproject を削除
        (new BcFolder(ROOT . DS . 'vendor' . DS . 'baserproject'))->delete();
    }

    /**
     * test isAvailableCoreUpdates
     */
    public function testIsAvailableCoreUpdates()
    {
        $versionPath = Plugin::path('BaserCore') . 'VERSION.txt';
        $versionBakPath = Plugin::path('BaserCore') . 'VERSION.bak.txt';
        $rssPath = WWW_ROOT . 'baser-core.rss';

        // バックアップを取得する
        copy($versionPath, $versionBakPath);
        // オートアップデートを有効化
        SiteConfigFactory::make(['name' => 'use_update_notice', 'value' => true])->persist();
        // BcApp.coreReleaseUrl を書き換える
        Configure::write('BcApp.coreReleaseUrl', $rssPath);
        // バージョンを書き換える
        $file = new BcFile($versionPath);
        $file->write('5.0.0');
        // RSSを生成
        $this->createReleaseRss(['5.0.2', '5.0.1', '5.0.0']);
        // キャッシュを削除
        Cache::delete('coreReleaseInfo', '_bc_update_');

        // 実行
        $rs = $this->Plugins->isAvailableCoreUpdates();
        $this->assertEquals(['5.0.2', '5.0.1'], $rs);

        // 初期化
        rename($versionBakPath, $versionPath);
        unlink($rssPath);
    }

    /**
     * test getAvailableCoreVersion
     * @param bool $useUpdateNotice
     * @param string $expectedVersion
     * @dataProvider availableCoreVersionDataProvider
     */
    public function testGetAvailableCoreVersion($useUpdateNotice, $expectedVersion)
    {
        $versionPath = Plugin::path('BaserCore') . 'VERSION.txt';
        $versionBakPath = Plugin::path('BaserCore') . 'VERSION.bak.txt';
        $rssPath = WWW_ROOT . 'baser-core.rss';

        // Backup the current version file
        copy($versionPath, $versionBakPath);
        // Set the update notice configuration
        SiteConfigFactory::make(['name' => 'use_update_notice', 'value' => $useUpdateNotice])->persist();
        // Update the core release URL
        Configure::write('BcApp.coreReleaseUrl', $rssPath);
        // Write the version to the version file
        $file = new BcFile($versionPath);
        $file->write('5.0.0');
        // Generate the RSS feed
        $this->createReleaseRss(['5.0.0', '5.0.1', '5.0.2']);
        // Clear the cache
        Cache::delete('coreReleaseInfo', '_bc_update_');

        $rs = $this->Plugins->getAvailableCoreVersion();
        $this->assertEquals($expectedVersion, $rs);

        // Restore the files and clean up
        rename($versionBakPath, $versionPath);
        unlink($rssPath);
    }

    public static function availableCoreVersionDataProvider()
    {
        return [
            //use_update_notice enabled
            [true, '5.0.2'],
            //use_update_notice disabled
            [false, '5.0.0'],
        ];
    }

    /**
     * test updateCore の脆弱性回避
     */
    public function test_updateCore_vulnerability()
    {
        // updateCoreFiles() は環境（vendorディレクトリなど）を破壊するため、モック化してスキップします
        $pluginsService = $this->getMockBuilder(PluginsService::class)
            ->onlyMethods(['updateCoreFiles'])
            ->getMock();

        $rceFile = TMP . 'rce_test';
        $rceFilePhp = TMP . 'rce_test_php';
        if (file_exists($rceFile)) unlink($rceFile);
        if (file_exists($rceFilePhp)) unlink($rceFilePhp);

        $maliciousConnection = 'default; touch ' . $rceFile;
        $maliciousPhp = 'php; touch ' . $rceFilePhp;

        Log::drop('update');
        ob_start();
        try {
            $pluginsService->updateCore($maliciousPhp, $maliciousConnection);
        } catch (\Throwable $e) {
            // 例外が発生するのは正常（接続先が無効なため）
        }
        ob_get_clean();
        // ログ設定の復元については、通常他のテストに影響しない（または setup テスト等で再設定される）ため
        // このテスト内では Drop のみに留めるか、必要に応じて再設定を検討します。
        // ※BaserCore のテストスイートでは BcTestCase がある程度面倒を見てくれます。

        $this->assertFalse(file_exists($rceFile), 'OSコマンドインジェクション（connection）が実行されてしまいました');
        $this->assertFalse(file_exists($rceFilePhp), 'OSコマンドインジェクション（php）が実行されてしまいました');
    }

    /**
     * test rollbackCore の脆弱性回避
     */
    public function test_rollbackCore_vulnerability()
    {
        $rceFile = TMP . 'rce_test_rollback';
        if (file_exists($rceFile)) unlink($rceFile);

        $maliciousVersion = '1.0.0; touch ' . $rceFile;
        $maliciousPhp = 'php; touch ' . $rceFile . '_php';

        Log::drop('update');
        ob_start();
        try {
            $this->Plugins->rollbackCore($maliciousVersion, $maliciousPhp);
        } catch (\Throwable $e) {
            // 失敗するのは正常
        }
        ob_get_clean();

        $this->assertFalse(file_exists($rceFile), 'rollbackCore でOSコマンドインジェクションが発生しました');
    }

    /**
     * updateCore は PHP 以外の任意バイナリパスを拒否する（任意バイナリ実行対策）
     * @dataProvider provideNonPhpBinaryPath
     */
    public function test_updateCore_rejectsNonPhpBinary(string $php): void
    {
        $pluginsService = $this->getMockBuilder(PluginsService::class)
            ->onlyMethods(['updateCoreFiles'])
            ->getMock();
        // updateCoreFiles が呼ばれる前に検証で弾かれること
        $pluginsService->expects($this->never())->method('updateCoreFiles');
        $this->expectException('BaserCore\Error\BcException');
        $pluginsService->updateCore($php);
    }

    /**
     * rollbackCore は PHP 以外の任意バイナリパスを拒否する（任意バイナリ実行対策）
     * @dataProvider provideNonPhpBinaryPath
     */
    public function test_rollbackCore_rejectsNonPhpBinary(string $php): void
    {
        $this->expectException('BaserCore\Error\BcException');
        $this->Plugins->rollbackCore('5.0.15', $php);
    }

    public static function provideNonPhpBinaryPath(): array
    {
        return [
            'curlバイナリ' => ['/usr/bin/curl'],
            'pythonバイナリ' => ['/usr/bin/python3'],
            'bashバイナリ' => ['bash'],
            'php偽装ディレクトリ配下の他バイナリ' => ['/usr/bin/php/../sh'],
        ];
    }

    /**
     * test getCoreUpdate の脆弱性回避
     */
    public function test_getCoreUpdate_vulnerability()
    {
        $rceFile = TMP . 'rce_test_getCoreUpdate';
        if (file_exists($rceFile)) unlink($rceFile);

        $maliciousVersion = '5.0.0; touch ' . $rceFile;
        $maliciousPhp = 'php; touch ' . $rceFile . '_php';

        Log::drop('update');
        ob_start();
        try {
            $this->Plugins->getCoreUpdate($maliciousVersion, $maliciousPhp);
        } catch (\Throwable $e) {
            // 失敗するのは正常
        }
        ob_get_clean();

        $this->assertFalse(file_exists($rceFile), 'getCoreUpdate でOSコマンドインジェクションが発生しました');
    }

    /**
     * test add ZIP以外のファイルをアップロードした場合
     * @return void
     */
    public function test_addRejectsNonZipFile()
    {
        $zipSrcPath = TMP . 'zip' . DS;
        $folder = new BcFolder($zipSrcPath);
        $folder->create();
        //架空のプラグイン名を指定して、ZIP以外のファイルを作成
        $plugin = 'NotZipPlugin';
        $testFile = $zipSrcPath . $plugin . '.zip';
        file_put_contents($testFile, 'This is not a zip file.');
        $size = filesize($testFile);

        $this->setUploadFileToRequest('file', $testFile);
        $files = new UploadedFile(
            $testFile,
            $size,
            UPLOAD_ERR_OK,
            $plugin . '.zip',
            'text/plain'
        );

        $this->expectException("BaserCore\Error\BcException");
        $this->expectExceptionMessage("ZIPファイルをアップロードしてください。");
        try {
            $this->Plugins->add(["file" => $files]);
        } finally {
            // アップロードされた一時ファイルが削除されていること
            $this->assertFileDoesNotExist(TMP . $plugin . '.zip');
            $folder->delete();
        }
    }
}
