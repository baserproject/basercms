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

namespace BcMcp\Test\TestCase\Command;

use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BcMcp\Command\ServerCommand;
use BcMcp\Mcp\McpStdioRunner;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Log\Log;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * ServerCommandTest
 */
class ServerCommandTest extends BcTestCase
{

    use ConsoleIntegrationTestTrait;
    use ScenarioAwareTrait;

    /**
     * test 有効なユーザーを指定しないと起動しない
     */
    public function testInvalidUser()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        UserFactory::make(['id' => 9, 'name' => 'disabled', 'email' => 'disabled@example.com', 'status' => false])->persist();
        foreach(['', ' --user 9', ' --user 999', ' --user abc', ' --user 1abc', ' --user -1'] as $option) {
            $this->exec('bc_mcp.server' . $option);
            $this->assertExitError($option);
            $this->assertOutputEmpty($option);
        }
    }

    /**
     * test 動いている間は、echo とログが標準出力に出ない
     */
    public function testOutput()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $command = new class extends ServerCommand {
            public ?int $userId = null;

            protected function createRunner(int $userId): McpStdioRunner
            {
                $this->userId = $userId;
                return new class($userId) extends McpStdioRunner {
                    public function run(): void
                    {
                        echo '[echo]';
                    }
                };
            }
        };
        $displayErrors = ini_get('display_errors');
        $io = new ConsoleIo();
        $io->setLoggers(true);
        try {
            $level = ob_get_level();
            $this->assertSame(0, $command->execute(new Arguments([], ['user' => '1'], []), $io));
            $this->assertSame($level, ob_get_level());
            // 標準エラーに回るため、標準出力には残らない
            $this->assertStringNotContainsString('[echo]', (string)ob_get_contents());
            $this->assertSame('stderr', ini_get('display_errors'));
        } finally {
            ini_set('display_errors', $displayErrors);
        }
        $this->assertSame(1, $command->userId);
        $this->assertNotContains('stdout', Log::configured());
    }

}
