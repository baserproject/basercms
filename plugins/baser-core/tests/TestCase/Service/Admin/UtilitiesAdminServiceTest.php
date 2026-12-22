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

namespace BaserCore\Test\TestCase\Service\Admin;

use BaserCore\Service\Admin\UtilitiesAdminService;
use BaserCore\TestSuite\BcTestCase;
use Cake\Database\Driver\Mysql;
use Cake\Database\Driver\Postgres;
use Cake\Database\Driver\Sqlite;
use Cake\Datasource\ConnectionManager;

/**
 * Class UtilitiesAdminServiceTest
 * @property UtilitiesAdminService $UtilitiesAdminService
 */
class UtilitiesAdminServiceTest extends BcTestCase
{

    /**
     * Set Up
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->UtilitiesAdminService = new UtilitiesAdminService();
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
     * test getViewVarsForInfo
     */
    public function test_getViewVarsForInfo()
    {
        $info = $this->UtilitiesAdminService->getViewVarsForInfo();
        $this->assertArrayHasKey('datasource', $info);
        $this->assertArrayHasKey('cakeVersion', $info);
        $this->assertArrayHasKey('baserVersion', $info);
    }

    /**
     * test _getDriver
     */
    public function test_getDriver()
    {
        $result = $this->execPrivateMethod($this->UtilitiesAdminService, '_getDriver');
        $names = [Mysql::class => 'MySQL', Postgres::class => 'PostgreSQL', Sqlite::class => 'SQLite'];
        $this->assertEquals($names[ConnectionManager::getConfig('test')['driver']], $result);
    }

    /**
     * test getViewVarsForLogMaintenance
     */
    public function test_getViewVarsForLogMaintenance()
    {
        $info = $this->UtilitiesAdminService->getViewVarsForLogMaintenance();
        $this->assertArrayHasKey('fileSize', $info);
    }

}
