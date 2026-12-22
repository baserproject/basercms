<?php

namespace BaserCore\Test\TestCase\Command;

use BaserCore\TestSuite\BcTestCase;
use Cake\Command\Command;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;

class SetupInstallCommandTest extends BcTestCase
{
    /**
     * Trait
     */
    use ConsoleIntegrationTestTrait;

    /**
     * setUp
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
    }

    /**
     * tearDown
     *
     * @return void
     */
    public function tearDown(): void
    {
        parent::tearDown();
    }

    /**
     * test execute
     */
    public function testExecute()
    {
        $installFile = ROOT . DS . 'config' . DS . 'install.php';
        $sqliteDir = ROOT . DS . 'db' . DS . 'sqlite';
        $hasSqliteDir = is_dir($sqliteDir);
        //backup file
        copy($installFile, $installFile . '.bak');
        // SQLite でテストを実行している場合、使用中の DB が削除されてしまうため、フォルダごと退避しておく
        if ($hasSqliteDir) rename($sqliteDir, $sqliteDir . '.bak');
        mkdir($sqliteDir);
        touch($sqliteDir . DS . 'dummy.db');

        try {
            //test
            $this->exec('setup install');
            $this->assertExitCode(Command::CODE_SUCCESS);
            $this->assertOutputContains('インストールの準備ができました。');
            $this->assertFileDoesNotExist($installFile);
            $this->assertDirectoryDoesNotExist($sqliteDir);
        } finally {
            //restore
            rename($installFile . '.bak', $installFile);
            if ($hasSqliteDir) rename($sqliteDir . '.bak', $sqliteDir);
        }
    }
}
