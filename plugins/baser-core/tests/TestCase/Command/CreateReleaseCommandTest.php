<?php

namespace BaserCore\Test\TestCase\Command;

use BaserCore\Error\BcException;
use BaserCore\Command\CreateReleaseCommand;
use BaserCore\TestSuite\BcTestCase;
use Cake\Command\Command;
use Cake\Console\ConsoleOptionParser;
use BaserCore\Utility\BcFolder;
use Cake\Core\Configure;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;

class CreateReleaseCommandTest extends BcTestCase
{
    /**
     * Trait
     */
    use ConsoleIntegrationTestTrait;

    private $packagePath;
    private $zipFile;
    public function setUp(): void
    {
        parent::setUp();
        $this->CreateReleaseCommand = new CreateReleaseCommand();
    }

    public function tearDown(): void
    {
        parent::tearDown();
    }

    /**
     * Test createZip
     *
     */
    public function test_createZip()
    {
        $this->packagePath = '/var/www/html/plugins/bc-widget-area/';
        $this->zipFile = TMP . 'basercms-5.1.0.zip';

        //create TMP folder if not exist
        if (!is_dir(TMP)) {
            mkdir(TMP, 0777, true);
        }
        $this->CreateReleaseCommand->createZip($this->packagePath, '5.1.0');

        $this->assertFileExists($this->zipFile);

        //delete the zip file
        if (file_exists($this->zipFile)) {
            unlink($this->zipFile);
        }
    }

    /**
     * test buildOptionParser
     * @return void
     */
    public function testBuildOptionParser()
    {
        $parser = new ConsoleOptionParser('create_release');
        $result = $this->execPrivateMethod($this->CreateReleaseCommand, 'buildOptionParser', [$parser]);

        $this->assertInstanceOf(ConsoleOptionParser::class, $result);

        $arguments = $parser->arguments();
        $this->assertEquals('version', $arguments[0]->name());
        $this->assertStringContainsString('リリースバージョン', $arguments[0]->help());
        $this->assertTrue($arguments[0]->isRequired());

        $options = $parser->options();
        $this->assertArrayHasKey('branch', $options);
        $this->assertStringContainsString('クローン対象ブランチ', $options['branch']->help());
        $this->assertEquals('master', $options['branch']->defaultValue());
    }

    /**
     * test execute
     */
    public function testExecute()
    {
        //異常テスト
        $this->exec('create release');
        $this->assertExitCode(Command::CODE_ERROR);

        //正常テスト
        $this->exec('create release 5.2.3');
        $this->assertExitCode(Command::CODE_SUCCESS);
        $this->assertOutputContains('リリースパッケージの作成が完了しました。/tmp/basercms.zip を確認してください。');
        $this->assertTrue(file_exists(TMP . 'basercms-5.2.3.zip'));
        unlink(TMP . 'basercms-5.2.3.zip');

        // アップデート用のパッケージの一覧
        $lockPath = TMP . 'basercms-5.2.3-lock.json';
        $this->assertOutputContains($lockPath);
        $release = json_decode(file_get_contents($lockPath), true);
        unlink($lockPath);
        $this->assertSame('5.2.3', $release['version']);
        foreach(Configure::read('BcApp.coreReleaseLockPhpVersions') as $php) {
            $this->assertContains('baserproject/baser-core', array_column($release['sets'][$php]['lock']['packages'], 'name'));
        }
    }

    /**
     * Test excludeReleasePackage setting
     *
     * 開発用のファイルが除外リストに含まれ、各要素が連結されずに独立していることを確認する
     */
    public function test_excludeReleasePackageSetting()
    {
        $setting = require ROOT . DS . 'plugins' . DS . 'baser-core' . DS . 'config' . DS . 'setting.php';
        $excludeFiles = $setting['BcApp']['excludeReleasePackage'];
        foreach([
            '.git',
            '.github',
            'tests',
            'phpdoc.dist.xml',
            'phpstan.neon',
            'phpunit.xml.dist',
            '.claude',
            '.agents',
            'CLAUDE.md',
            'AGENTS.md',
            'skills-lock.json'
        ] as $file) {
            $this->assertContains($file, $excludeFiles);
        }
        $this->assertSame(count($excludeFiles), count(array_unique($excludeFiles)));
    }

    /**
     * Test deleteExcludeFiles
     *
     */
    public function test_deleteExcludeFiles()
    {
        //create folder tmp
        $packagePath = TMP . 'exclude_files_test' . DS;

        Configure::write('BcApp.excludeReleasePackage', [
            'folder1',
            'file1.txt',
            'folder2',
            'file2.txt'
        ]);

        $folder = new BcFolder($packagePath);
        $folder->create($packagePath . 'folder1');
        $folder->create($packagePath . 'folder2');
        touch($packagePath . 'file1.txt');
        touch($packagePath . 'file2.txt');

        //check folder and file created
        $this->assertDirectoryExists($packagePath . 'folder1');
        $this->assertDirectoryExists($packagePath . 'folder2');
        $this->assertFileExists($packagePath . 'file1.txt');
        $this->assertFileExists($packagePath . 'file2.txt');

        $this->CreateReleaseCommand->deleteExcludeFiles($packagePath);

        //check folder and file delete
        $this->assertDirectoryDoesNotExist($packagePath . 'folder1');
        $this->assertDirectoryDoesNotExist($packagePath . 'folder2');
        $this->assertFileDoesNotExist($packagePath . 'file1.txt');
        $this->assertFileDoesNotExist($packagePath . 'file2.txt');

        //clear up
        $folder->delete();
    }

    /**
     * Test deletePlugins
     *
     */
    public function test_deletePlugins()
    {
        //create TMP folder if not exist
        $pluginsPath = TMP . 'plugins_test' . DS;

        $folder = new BcFolder($pluginsPath . 'plugins');
        $folder->create($pluginsPath . 'plugins' . DS . 'BcThemeSample');
        $folder->create($pluginsPath . 'plugins' . DS . 'BcPluginSample');
        $folder->create($pluginsPath . 'plugins' . DS . 'BcColumn');
        $folder->create($pluginsPath . 'plugins' . DS . 'BcNewPlugin1');
        $folder->create($pluginsPath . 'plugins' . DS . 'BcNewPlugin2');

        //check the directories that has been created
        $this->assertDirectoryExists($pluginsPath . 'plugins' . DS . 'BcThemeSample');
        $this->assertDirectoryExists($pluginsPath . 'plugins' . DS . 'BcPluginSample');
        $this->assertDirectoryExists($pluginsPath . 'plugins' . DS . 'BcColumn');
        $this->assertDirectoryExists($pluginsPath . 'plugins' . DS . 'BcNewPlugin1');
        $this->assertDirectoryExists($pluginsPath . 'plugins' . DS . 'BcNewPlugin2');

        $this->CreateReleaseCommand->deletePlugins($pluginsPath);

        //Plugins be deleted
        $this->assertDirectoryDoesNotExist($pluginsPath . 'plugins' . DS . 'BcNewPlugin1');
        $this->assertDirectoryDoesNotExist($pluginsPath . 'plugins' . DS . 'BcNewPlugin2');

        //Plugins be not deleted
        $this->assertDirectoryExists($pluginsPath . 'plugins' . DS . 'BcThemeSample');
        $this->assertDirectoryExists($pluginsPath . 'plugins' . DS . 'BcPluginSample');
        $this->assertDirectoryExists($pluginsPath . 'plugins' . DS . 'BcColumn');

        //clean up
        (new BcFolder($pluginsPath))->delete();
    }

    /**
     * test clonePackage - 不正なブランチ名を拒否すること
     */
    public function testClonePackageInvalidBranch()
    {
        $this->expectException(BcException::class);
        $this->CreateReleaseCommand->clonePackage('/var/www/html/tmp/basercms/', 'master; touch /tmp/pwned');
    }

    /**
     * test clonePackage
     */
    public function testClonePackage()
    {
        //テストを実行
        $this->CreateReleaseCommand->clonePackage('/var/www/html/tmp/basercms/', 'master');

        //パッケージを GitHub よりクローンできるか確認
        $this->assertTrue(is_dir(TMP . 'basercms'));
        $this->assertTrue(file_exists(TMP . 'basercms'));

        //不要フォルダを削除
        (new BcFolder(TMP . 'basercms'))->delete();
    }
}
