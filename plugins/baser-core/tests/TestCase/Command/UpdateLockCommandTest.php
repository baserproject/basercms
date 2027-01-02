<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.4.4
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BaserCore\Test\TestCase\Command;

use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcReleaseLock;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;

/**
 * UpdateLockCommandTest
 */
class UpdateLockCommandTest extends BcTestCase
{

    /**
     * Trait
     */
    use ConsoleIntegrationTestTrait;

    /**
     * test buildOptionParser
     */
    public function testBuildOptionParser()
    {
        $this->exec('update_lock --help');
        $this->assertExitSuccess();
        $this->assertOutputContains(BcReleaseLock::LOCK_PHP82);
    }

}
