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

namespace BaserCore\Test\TestCase\Utility;

use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcComposer;
use BaserCore\Utility\BcFile;
use BaserCore\Utility\BcFolder;

/**
 * BcComposer Test
 */
class BcComposerTest extends BcTestCase
{

    /**
     * tear down
     *
     * @return void
     */
    public function tearDown(): void
    {
        parent::tearDown();
        if(file_exists(ROOT . DS . 'composer.json.bak')) {
            rename(ROOT . DS . 'composer.json.bak', ROOT . DS . 'composer.json');
        }
        if(file_exists(ROOT . DS . 'composer.lock.bak')) {
            rename(ROOT . DS . 'composer.lock.bak', ROOT . DS . 'composer.lock');
        }
    }

    /**
     * test setup
     */
    public function testSetup()
    {
        BcComposer::setup();
        $this->assertEquals("cd '/var/www/html/';", BcComposer::$cd);
        $this->assertEquals('/var/www/html/composer/', BcComposer::$composerDir);
        $this->assertEquals('export HOME=/var/www/html/composer/; export COMPOSER_CACHE_DIR=/var/www/html/composer/.composer/cache;', BcComposer::$export);
        $this->assertEquals('php', BcComposer::$php);

        // 環境を変更
        BcComposer::setup('/usr/local/bin/php', '/var/www/html/tmp/update');
        $this->assertEquals("cd '/var/www/html/tmp/update/';", BcComposer::$cd);
        $this->assertEquals('/usr/local/bin/php', BcComposer::$php);
    }

    /**
     * test checkEnv
     */
    public function testCheckEnv()
    {
        $this->assertNull(BcComposer::checkEnv());
    }

    /**
     * installComposer
     */
    public function test_installComposer()
    {
        if(file_exists(ROOT . DS . 'composer' . DS . 'composer.phar')) {
            unlink(ROOT . DS . 'composer' . DS . 'composer.phar');
        }

        BcComposer::$composerDir = '/sys/';
        BcComposer::$export = '';
        BcComposer::installComposer();
        $this->assertFileDoesNotExist(BcComposer::$composerDir . 'composer.phar');

        BcComposer::setup();
        $result = BcComposer::installComposer();
        $this->assertEquals(0, $result['code']);
        $this->assertFileExists(BcComposer::$composerDir . 'composer.phar');
    }

    /**
     * test checkComposer
     */
    public function testCheckComposer()
    {
        BcComposer::$composerDir = '';

        BcComposer::setup();
        BcComposer::checkComposer();
        //実行問題なし場合、composer.pharが生成された
        $this->assertFileExists(BcComposer::$composerDir . 'composer.phar');
    }

    /**
     * test checkComposer エラーを発生した場合
     */
    public function testCheckComposerError()
    {
        BcComposer::$composerDir = '/sys/';

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('composer がインストールできません。All settings correct for using Composer');
        BcComposer::checkComposer();
    }

    /**
     * test setVersion
     */
    public function test_require()
    {
        $orgPath = ROOT . DS . 'composer.json';
        $backupPath = ROOT . DS . 'composer.json.bak';
        $orgLockPath = ROOT . DS . 'composer.lock';
        $backupLockPath = ROOT . DS . 'composer.lock.bak';

        // バックアップ作成
        copy($orgPath, $backupPath);
        copy($orgLockPath, $backupLockPath);

        // replace を削除
        // baserCMS5.1系が、CakePHP5.0.10 に依存するため、一旦、CakePHP5.0.10 に戻す
        $file = new BcFile($orgPath);
        $data = $file->read();
        $regex = '/("replace": {.+?},)/s';
        $data = str_replace('"cakephp/cakephp": "~5.2.0"', '"cakephp/cakephp": "5.0.10"', $data);
        $data = str_replace('"firebase/php-jwt": "~7.0.2"', '"firebase/php-jwt": "6.1.0"', $data);
        // CakePHP5.0.10 とは互換性がないため、require-dev のバージョン制約も一旦緩和する
        $data = str_replace('"cakephp/bake": "~3.7.1"', '"cakephp/bake": "^3.0.0"', $data);
        $data = str_replace('"cakephp/debug_kit": "~5.2.4"', '"cakephp/debug_kit": "^5.0.0"', $data);
        $data = str_replace('"cakephp/migrations": "~4.9.7"', '"cakephp/migrations": "^4.0.0"', $data);
        // CakePHP5.0.10 と共存できる cakephp/bake（3.0.1〜3.1.1）は nikic/php-parser 4系を要求するため緩和する
        $data = str_replace('"nikic/php-parser": "~5.8.0"', '"nikic/php-parser": "^4.13.2 || ^5.0"', $data);
        // baserCMS5.1系は mobiledetect/mobiledetectlib 3系を要求するため緩和する
        $data = str_replace('"mobiledetect/mobiledetectlib": "~4.8.03"', '"mobiledetect/mobiledetectlib": "^3.74 || ^4.8"', $data);
        $data = preg_replace($regex, '', $data);
        $file->write($data);
        BcComposer::setup('php');
        BcComposer::deleteReplace();
        BcComposer::disableBlockInsecure();
        BcComposer::update();

        // インストール
        BcComposer::setup();
        $result = BcComposer::require('baser-core', '5.1.1');
        $this->assertEquals(0, $result['code']);
        $file = new BcFile($orgPath);
        $data = $file->read();
        $this->assertNotFalse(strpos($data, '"baserproject/baser-core": "5.1.1"'));

        // アップデート
        BcComposer::setup();
        $result = BcComposer::require('baser-core', '5.1.2');
        $this->assertEquals(0, $result['code']);
        $file = new BcFile($orgPath);
        $data = $file->read();
        $this->assertNotFalse(strpos($data, '"baserproject/baser-core": "5.1.2"'));

        // ダウングレード
        BcComposer::setup();
        $result = BcComposer::require('baser-core', '5.1.1');
        $this->assertEquals(0, $result['code']);
        $file = new BcFile($orgPath);
        $data = $file->read();
        $this->assertNotFalse(strpos($data, '"baserproject/baser-core": "5.1.1"'));

        // エラー
        $result = BcComposer::require('bc-content-link', '100.0.0');
        $this->assertEquals(2, $result['code']);

        // バックアップ復元
        rename($backupPath, $orgPath);
        rename($backupLockPath, $orgLockPath);
        $folder = new BcFolder(ROOT . DS . 'vendor' . DS . 'baserproject');
        $folder->delete();
        BcComposer::install();
    }

    /**
     * test update
     */
    public function testUpdate()
    {
        $orgPath = ROOT . DS . 'composer.json';
        $backupPath = ROOT . DS . 'composer.json.bak';
        $orgLockPath = ROOT . DS . 'composer.lock';
        $backupLockPath = ROOT . DS . 'composer.lock.bak';

        // バックアップ作成
        copy($orgPath, $backupPath);
        copy($orgLockPath, $backupLockPath);

        // replace を削除
        // baserCMS5.0.0が、CakePHP5.0.10 に依存するため、一旦、CakePHP5.0.10 に戻す
        $file = new BcFile($orgPath);
        $data = $file->read();
        $regex = '/("replace": {.+?},)/s';
        $data = str_replace('"cakephp/cakephp": "~5.2.0"', '"cakephp/cakephp": "5.0.10"', $data);
        $data = str_replace('"firebase/php-jwt": "~7.0.2"', '"firebase/php-jwt": "6.1.0"', $data);
        // CakePHP5.0.10 とは互換性がないため、require-dev のバージョン制約も一旦緩和する
        $data = str_replace('"cakephp/bake": "~3.7.1"', '"cakephp/bake": "^3.0.0"', $data);
        $data = str_replace('"cakephp/debug_kit": "~5.2.4"', '"cakephp/debug_kit": "^5.0.0"', $data);
        $data = str_replace('"cakephp/migrations": "~4.9.7"', '"cakephp/migrations": "^4.0.0"', $data);
        // CakePHP5.0.10 と共存できる cakephp/bake（3.0.1〜3.1.1）は nikic/php-parser 4系を要求するため緩和する
        $data = str_replace('"nikic/php-parser": "~5.8.0"', '"nikic/php-parser": "^4.13.2 || ^5.0"', $data);
        // baserCMS5.1系は mobiledetect/mobiledetectlib 3系を要求するため緩和する
        $data = str_replace('"mobiledetect/mobiledetectlib": "~4.8.03"', '"mobiledetect/mobiledetectlib": "^3.74 || ^4.8"', $data);
        $data = preg_replace($regex, '', $data);
        $file->write($data);
        BcComposer::setup('php');
        BcComposer::disableBlockInsecure();
        $rs = BcComposer::update();
        //戻り値を確認
        $this->assertEquals(0, $rs['code']);

        // バックアップ復元
        rename($backupPath, $orgPath);
        rename($backupLockPath, $orgLockPath);
        $folder = new BcFolder(ROOT . DS . 'vendor' . DS . 'baserproject');
        $folder->delete();
        BcComposer::install();
    }

    /**
     * test clearCache
     */
    public function testClearCache()
    {
        // キャッシュを作成
        BcComposer::setup();
        (new BcFile(ROOT . DS . 'composer' . DS . '.composer' . DS . 'cache' . DS . 'test'))->create();
        BcComposer::clearCache();
        $this->assertFileDoesNotExist(ROOT . DS . 'composer' . DS . '.composer' . DS . 'cache' . DS . 'test');
    }

    /**
     * test install
     */
    public function testInstall()
    {
        BcComposer::setup('php');
        $rs = BcComposer::install();
        //戻り値を確認
        $this->assertEquals(0, $rs['code']);
    }

    /**
     * test selfUpdate
     */
    public function testSelfUpdate()
    {
        /**
         * 次のエラーが発生するため、テストをスキップ
         * The repository at "/var/www/html" does not have the correct ownership and git refuses to use it:
         * 次のコマンドを実行するように調整しても解決しなかった
         * git config --global --add safe.directory /var/www/html/
         */
        $this->markTestIncomplete('このメソッドを利用すると全体のテストが失敗してしまうためスキップ。対応方法検討要');
        BcComposer::setup();
        $rs = BcComposer::selfUpdate();

        $this->assertEquals(0, $rs['code']);
        $this->assertEquals("A script named install would override a Composer command and has been skipped", $rs['out'][0]);
        $this->assertMatchesRegularExpression("/(You are already using the latest available Composer version|Upgrading to version)/", $rs['out'][1]);
    }

    /**
     * test setupComposerForDistribution
     */
    public function testSetupComposerForDistribution()
    {
        // composer.json をバックアップ
        $srcComposerJsonPath = __DIR__ . DS . 'assets' . DS . 'composer-5.2.0.json';
        $srcComposerLockPath = __DIR__ . DS . 'assets' . DS . 'composer-5.2.0.lock';
        $composerJson = TMP_TESTS . 'composer.json';
        $composerLock = TMP_TESTS . 'composer.lock';
        copy($srcComposerJsonPath, $composerJson);
        copy($srcComposerLockPath, $composerLock);

        // git clone 直後を想定し、baser-core 自身の composer.json (cakephp/cakephp を含む) を配置
        // ルート composer.json 側の重複pinが relaxFrameworkConstraints() で除去されることを確認するため
        $pluginBaserCoreDir = TMP_TESTS . 'plugins' . DS . 'baser-core';
        (new BcFolder($pluginBaserCoreDir))->create();
        (new BcFile($pluginBaserCoreDir . DS . 'composer.json'))->write(json_encode([
            'require' => ['php' => '>=8.1', 'cakephp/cakephp' => '5.0.*']
        ], JSON_PRETTY_PRINT));

        // 実行
        BcComposer::setup('', TMP_TESTS);
        BcComposer::disableBlockInsecure();
        BcComposer::setupComposerForDistribution('5.2.0');
        $file = new BcFile($composerJson);
        $data = $file->read();
        $this->assertNotFalse(strpos($data, '"baserproject/baser-core": '));
        $this->assertFalse(strpos($data, '"replace": {'));
        $jsonData = json_decode($data, true);
        $this->assertArrayNotHasKey('cakephp/cakephp', $jsonData['require'], 'baser-core と重複する cakephp/cakephp の明示pinは除去されるべき');
        $file = new BcFile($composerLock);
        $data = $file->read();
        $this->assertNotFalse(strpos($data, '"baserproject/baser-core"'));

        // バックアップをリストア
        unlink($composerJson);
        unlink($composerLock);
        (new BcFolder(TMP_TESTS . 'plugins'))->delete();
        (new BcFolder(TMP_TESTS . 'vendor'))->delete();
    }

    /**
     * test relaxFrameworkConstraints
     * @return void
     */
    public function testRelaxFrameworkConstraints()
    {
        // ルート composer.json (更新対象) を用意
        // cakephp/cakephp・cakephp/authentication は baser-core 自身と重複するpin、
        // baserproject/bc-blog は公式プラグイン、some-vendor/custom-plugin はユーザー独自追加を想定
        // require-dev も、composer require が --with-all-dependencies でも解決対象にするため同様に検証する
        $composerJson = TMP_TESTS . 'composer.json';
        $rootData = [
            'require' => [
                'php' => '>=8.1',
                'ext-json' => '*',
                'cakephp/cakephp' => '5.0.*',
                'cakephp/authentication' => '^3.0',
                'baserproject/bc-blog' => '5.2.8',
                'some-vendor/custom-plugin' => '^1.0',
            ],
            'require-dev' => [
                'cakephp/debug_kit' => '^5.0.0',
                'some-vendor/dev-plugin' => '^1.0',
            ],
        ];
        (new BcFile($composerJson))->write(json_encode($rootData, JSON_PRETTY_PRINT));

        // baser-core 自身の composer.json (更新時に vendor にコピーされている想定)
        $baserCoreDir = TMP_TESTS . 'vendor' . DS . 'baserproject' . DS . 'baser-core';
        (new BcFolder($baserCoreDir))->create();
        $baserCoreData = [
            'require' => [
                'php' => '>=8.1',
                'cakephp/cakephp' => '5.2.*',
                'cakephp/authentication' => '^3.0',
            ],
            'require-dev' => [
                'cakephp/debug_kit' => '^5.2.4',
            ],
        ];
        (new BcFile($baserCoreDir . DS . 'composer.json'))->write(json_encode($baserCoreData, JSON_PRETTY_PRINT));

        BcComposer::setup('', TMP_TESTS);
        BcComposer::relaxFrameworkConstraints();

        $data = json_decode((new BcFile($composerJson))->read(), true);
        $this->assertArrayNotHasKey('cakephp/cakephp', $data['require'], 'baser-core と重複する cakephp/cakephp は削除されるべき');
        $this->assertArrayNotHasKey('cakephp/authentication', $data['require'], 'baser-core と重複する cakephp/authentication は削除されるべき');
        $this->assertArrayHasKey('php', $data['require'], 'php のプラットフォーム要件は残るべき');
        $this->assertArrayHasKey('ext-json', $data['require'], 'ext-* のプラットフォーム要件は残るべき');
        $this->assertArrayHasKey('baserproject/bc-blog', $data['require'], 'baserproject/* の公式プラグインは対象外として残るべき');
        $this->assertArrayHasKey('some-vendor/custom-plugin', $data['require'], 'baser-core が管理しないユーザー独自パッケージは残るべき');
        $this->assertArrayNotHasKey('cakephp/debug_kit', $data['require-dev'], 'baser-core と重複する require-dev の cakephp/debug_kit は削除されるべき');
        $this->assertArrayHasKey('some-vendor/dev-plugin', $data['require-dev'], 'baser-core が管理しないユーザー独自の require-dev パッケージは残るべき');

        // クリーンアップ
        (new BcFolder(TMP_TESTS . 'vendor'))->delete();
        unlink($composerJson);
    }

    /**
     * test relaxFrameworkConstraints baser-core の composer.json が見つからない場合
     * @return void
     */
    public function testRelaxFrameworkConstraintsWithoutBaserCoreComposerJson()
    {
        $composerJson = TMP_TESTS . 'composer.json';
        $rootData = [
            'require' => [
                'php' => '>=8.1',
                'cakephp/cakephp' => '5.0.*',
            ],
        ];
        (new BcFile($composerJson))->write(json_encode($rootData, JSON_PRETTY_PRINT));

        BcComposer::setup('', TMP_TESTS);
        BcComposer::relaxFrameworkConstraints();

        $data = json_decode((new BcFile($composerJson))->read(), true);
        $this->assertArrayHasKey('cakephp/cakephp', $data['require'], 'baser-core の composer.json が見つからない場合は何もしない');

        unlink($composerJson);
    }

    /**
     * test createCommand
     * @param $inputCommand
     * @param $expectedCommand
     * @dataProvider createCommandDataProvider
     */
    public function testCreateCommand($inputCommand, $expectedCommand)
    {
        BcComposer::$cd = 'cd /var/www/html/;';
        BcComposer::$export = 'export HOME=/var/www/html/composer/;';
        BcComposer::$php = 'php';
        BcComposer::$composerDir = '/var/www/html/composer/';

        $result = BcComposer::createCommand($inputCommand);
        $this->assertEquals($expectedCommand, $result);
    }

    public static function createCommandDataProvider()
    {
        return [
            [
                'self-update',
                "cd /var/www/html/; export HOME=/var/www/html/composer/; echo y | 'php' '/var/www/html/composer/composer.phar' self-update 2>&1"
            ],
            [
                'install',
                "cd /var/www/html/; export HOME=/var/www/html/composer/; echo y | 'php' '/var/www/html/composer/composer.phar' install 2>&1"
            ],
            [
                'require vendor/package',
                "cd /var/www/html/; export HOME=/var/www/html/composer/; echo y | 'php' '/var/www/html/composer/composer.phar' require vendor/package 2>&1"
            ],
            [
                'require "baserproject/baser-core:5.0.0; touch /tmp/rce_test;"',
                "cd /var/www/html/; export HOME=/var/www/html/composer/; echo y | 'php' '/var/www/html/composer/composer.phar' require \"baserproject/baser-core:5.0.0; touch /tmp/rce_test;\" 2>&1"
            ],
        ];
    }

    /**
     * test require の脆弱性回避
     */
    public function test_require_vulnerability()
    {
        $rceFile = TMP . 'rce_test_require';
        if (file_exists($rceFile)) unlink($rceFile);

        BcComposer::setup();
        // 実際には実行されない（バージョン管理などが失敗するため）が、コマンドラインがエスケープされていることを間接的に確認
        ob_start();
        BcComposer::require('baser-core', '5.0.0; touch ' . $rceFile);
        ob_get_clean();

        $this->assertFalse(file_exists($rceFile), 'BcComposer::require でOSコマンドインジェクションが発生しました');
    }

    /**
     * test installComposer の脆弱性回避
     */
    public function test_installComposer_vulnerability()
    {
        $rceFile = TMP . 'rce_test_installComposer';
        if (file_exists($rceFile)) unlink($rceFile);

        BcComposer::setup('php; touch ' . $rceFile);
        ob_start();
        BcComposer::installComposer();
        ob_get_clean();

        $this->assertFalse(file_exists($rceFile), 'BcComposer::installComposer でOSコマンドインジェクションが発生しました');
    }

    /**
     * test deleteReplace
     * @return void
     */
    public function testDeleteReplace()
    {
        $orgPath = ROOT . DS . 'composer.json';
        $backupPath = ROOT . DS . 'composer.json.bak';

        // バックアップ作成
        copy($orgPath, $backupPath);
        BcComposer::setup();
        BcComposer::deleteReplace();
        $file = new BcFile($orgPath);
        $data = $file->read();
        $this->assertFalse(strpos($data, '"replace": {'));

        // バックアップ復元
        rename($backupPath, $orgPath);
    }

    /**
     * test relaxPhpPlatform
     * @param int $phpVersionId
     * @param array $config
     * @param array $expected
     * @return void
     * @dataProvider relaxPhpPlatformDataProvider
     */
    public function testRelaxPhpPlatform(int $phpVersionId, array $config, array $expected)
    {
        $path = TMP_TESTS . 'composer.json';
        (new BcFile($path))->write(json_encode(['config' => $config]));

        BcComposer::setup('', TMP_TESTS);
        BcComposer::relaxPhpPlatform($phpVersionId);

        $data = json_decode((new BcFile($path))->read(), true);
        unlink($path);
        $this->assertSame($expected, $data['config']);
    }

    public static function relaxPhpPlatformDataProvider(): array
    {
        $pinned = ['sort-packages' => true, 'platform' => ['php' => '8.1']];
        return [
            'PHP 8.1 では固定を変えない' => [80134, $pinned, $pinned],
            'PHP 8.2 では 8.2 にする' => [80200, $pinned, ['sort-packages' => true, 'platform' => ['php' => '8.2']]],
            'PHP 8.5 でも 8.2 にする' => [80512, $pinned, ['sort-packages' => true, 'platform' => ['php' => '8.2']]],
            '8.2 以上の固定は変えない' => [80512, ['platform' => ['php' => '8.3.0']], ['platform' => ['php' => '8.3.0']]],
            '固定がなければ追加しない' => [80512, ['sort-packages' => true], ['sort-packages' => true]],
        ];
    }

    /**
     * test limitPhpPlatform
     * @dataProvider limitPhpPlatformDataProvider
     */
    public function testLimitPhpPlatform(string $php, string $cliPhp, ?string $platform, ?string $expected)
    {
        $path = TMP_TESTS . 'composer.json';
        (new BcFile($path))->write(json_encode(['config' => $platform ? ['platform' => ['php' => $platform]] : ['sort-packages' => true]]));
        BcComposer::setup('', TMP_TESTS);
        BcComposer::limitPhpPlatform($php, $cliPhp);
        $data = json_decode((new BcFile($path))->read(), true);
        unlink($path);
        $this->assertSame($expected, $data['config']['platform']['php'] ?? null);
    }

    public static function limitPhpPlatformDataProvider(): array
    {
        return [
            '固定がない場合は基準にする' => ['8.1.34', '8.5.12', null, '8.1'],
            '固定が基準より高い場合は下げる' => ['8.1.34', '8.5.12', '8.2', '8.1'],
            '固定が基準以下なら変えない' => ['8.3.1', '8.5.12', '8.2', '8.2'],
            '実行中の PHP が基準なら変えない' => ['8.5.12', '8.5.12', null, null],
        ];
    }

    /**
     * test skipBlockingForPhp81
     * @return void
     */
    public function testSkipBlockingForPhp81()
    {
        BcComposer::setup();
        $default = BcComposer::$export;

        BcComposer::skipBlockingForPhp81(80200);
        $this->assertSame($default, BcComposer::$export);

        BcComposer::skipBlockingForPhp81(80134);
        $this->assertStringContainsString('export COMPOSER_NO_SECURITY_BLOCKING=1;', BcComposer::createCommand('update'));

        // setup() で元に戻る
        BcComposer::setup();
        $this->assertSame($default, BcComposer::$export);

        BcComposer::skipBlocking();
        $this->assertStringContainsString('export COMPOSER_NO_SECURITY_BLOCKING=1;', BcComposer::createCommand('update'));
        BcComposer::setup();
    }

    /**
     * test updateLock / updatePackages
     * @return void
     */
    public function testUpdateLockAndUpdatePackages()
    {
        $dir = TMP_TESTS . 'update_lock' . DS;
        $folder = new BcFolder($dir . 'package');
        $folder->create();
        (new BcFile($dir . 'package' . DS . 'composer.json'))->write(json_encode(['name' => 'acme/package', 'version' => '1.0.0']));
        (new BcFile($dir . 'composer.json'))->write(json_encode([
            'repositories' => [['type' => 'path', 'url' => './package'], ['packagist.org' => false]],
            'require' => ['acme/package' => '^1.0']
        ]));
        BcComposer::setup('', $dir);

        // composer.lock だけを更新する
        $this->assertSame(0, BcComposer::updateLock()['code']);
        $this->assertFileExists($dir . 'composer.lock');
        $this->assertDirectoryDoesNotExist($dir . 'vendor' . DS . 'acme');

        // 指定したパッケージをインストールする
        $this->assertSame(0, BcComposer::updatePackages(['acme/package'])['code']);
        $this->assertFileExists($dir . 'vendor' . DS . 'acme' . DS . 'package' . DS . 'composer.json');

        (new BcFolder($dir))->delete();
        BcComposer::setup();
    }

    /**
     * test getTargetPhpVersion
     * @dataProvider getTargetPhpVersionDataProvider
     */
    public function testGetTargetPhpVersion(string $webPhp, string $cliPhp, string $expected)
    {
        $this->assertSame($expected, BcComposer::getTargetPhpVersion($webPhp, $cliPhp));
    }

    public static function getTargetPhpVersionDataProvider(): array
    {
        return [
            'Web が低い' => ['8.1.34', '8.5.12', '8.1.34'],
            'CLI が低い' => ['8.5.12', '8.1.34', '8.1.34'],
            '同じ' => ['8.2.1', '8.2.1', '8.2.1'],
            '2桁のマイナーバージョン' => ['8.10.0', '8.9.0', '8.9.0'],
            '形式が不正' => ['invalid', '8.2.1', '8.2.1'],
        ];
    }

    /**
     * test disableBlockInsecure
     * @return void
     */
    public function testDisableBlockInsecure()
    {
        $orgPath = ROOT . DS . 'composer.json';
        $backupPath = ROOT . DS . 'composer.json.bak';

        // バックアップ作成
        copy($orgPath, $backupPath);

        BcComposer::setup();
        BcComposer::disableBlockInsecure();

        $file = new BcFile($orgPath);
        $data = json_decode($file->read(), true);

        $this->assertFalse($data['config']['audit']['block-insecure']);

        // バックアップ復元
        rename($backupPath, $orgPath);
    }

    /**
     * test execCommand
     */
    public function testExecCommand()
    {
        /**
         * 次のエラーが発生するため、テストをスキップ
         * The repository at "/var/www/html" does not have the correct ownership and git refuses to use it:
         * 次のコマンドを実行するように調整しても解決しなかった
         * git config --global --add safe.directory /var/www/html/
         */
        $this->markTestIncomplete('このメソッドを利用すると全体のテストが失敗してしまうためスキップ。対応方法検討要');
        BcComposer::setup();
        $rs = BcComposer::execCommand('update --with-all-dependencies --ignore-platform-req=ext-xdebug');

        $this->assertEquals(0, $rs['code']);
        $this->assertEquals("A script named install would override a Composer command and has been skipped", $rs['out'][0]);
    }

    /**
     * test execCommand の脆弱性回避
     */
    public function test_execCommand_vulnerability()
    {
        $rceFile = TMP . 'rce_test_execCommand';
        if (file_exists($rceFile)) unlink($rceFile);

        BcComposer::setup();
        // BcComposer::require のように、内部でエスケープされて渡されるケースを想定
        ob_start();
        BcComposer::execCommand('require ' . escapeshellarg("baserproject/baser-core:5.0.0; touch {$rceFile};"));
        ob_get_clean();

        $this->assertFalse(file_exists($rceFile), 'BcComposer::execCommand でOSコマンドインジェクションが発生しました');
    }
}
