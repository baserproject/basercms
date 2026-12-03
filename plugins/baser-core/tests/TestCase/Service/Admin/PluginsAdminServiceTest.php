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

use BaserCore\Service\Admin\PluginsAdminService;
use BaserCore\Service\Admin\PluginsAdminServiceInterface;
use BaserCore\Test\Scenario\PluginsScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcContainerTrait;
use Cake\Cache\Cache;
use Cake\Log\Log;
use Cake\ORM\TableRegistry;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use Psr\Log\LogLevel;

/**
 * PluginsAdminServiceTest
 */
class PluginsAdminServiceTest extends BcTestCase
{

    /**
     * Trait
     */
    use BcContainerTrait;
    /**
     * ScenarioAwareTrait
     */
    use ScenarioAwareTrait;

    /**
     * PluginsAdminService
     * @var PluginsAdminService
     */
    public $PluginsAdmin;

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->PluginsAdmin = $this->getService(PluginsAdminServiceInterface::class);
    }

    /**
     * Tear down
     */
    public function tearDown(): void
    {
        parent::tearDown();
        unset($this->PluginsAdmin);
    }

    /**
     * test getViewVarsForInstall
     */
    public function test_getViewVarsForInstall()
    {
        $this->loadFixtureScenario(PluginsScenario::class);
        $vars = $this->PluginsAdmin->getViewVarsForInstall($this->PluginsAdmin->get(1));
        $this->assertTrue(isset($vars['plugin']));
        $this->assertTrue(isset($vars['installStatusMessage']));
        $this->assertArrayHasKey('hasPermissionDefinition', $vars);
        $this->assertTrue($this->PluginsAdmin->getViewVarsForInstall($this->PluginsAdmin->get(1))['hasPermissionDefinition']);
        $sample = $this->PluginsAdmin->getViewVarsForInstall(
            TableRegistry::getTableLocator()->get('BaserCore.Plugins')->getPluginConfig('BcPluginSample')
        );
        $this->assertFalse($sample['hasPermissionDefinition']);
    }

    /**
     * test getViewVarsForUpdate
     */
    public function test_getViewVarsForUpdate()
    {
        $this->loadFixtureScenario(PluginsScenario::class);
        $vars = $this->PluginsAdmin->getViewVarsForUpdate($this->PluginsAdmin->get(1));
        $this->assertArrayHasKey('plugin', $vars);
        $this->assertArrayHasKey('scriptNum', $vars);
        $this->assertArrayHasKey('scriptMessages', $vars);
        $this->assertArrayHasKey('dbVersion', $vars);
        $this->assertArrayHasKey('programVersion', $vars);
        $this->assertArrayHasKey('dbVerPoint', $vars);
        $this->assertArrayHasKey('programVerPoint', $vars);
        $this->assertArrayHasKey('availableVersion', $vars);
        $this->assertArrayHasKey('log', $vars);
        $this->assertArrayHasKey('coreDownloaded', $vars);
        $this->assertArrayHasKey('php', $vars);
        $this->assertArrayHasKey('isCore', $vars);
        $this->assertArrayHasKey('isWritableVendor', $vars);
        $this->assertArrayHasKey('isWritableComposerJson', $vars);
        $this->assertArrayHasKey('isWritableComposerLock', $vars);
        $this->assertArrayHasKey('isUpdatable', $vars);
        // BaserCore の場合は isDbOnlyUpdatable を返す（テスト環境は開発版のため false）
        $this->assertArrayHasKey('isDbOnlyUpdatable', $vars);
        $this->assertFalse($vars['isDbOnlyUpdatable']);
        $vars = $this->PluginsAdmin->getViewVarsForUpdate($this->getTableLocator()->get('BaserCore.Plugins')->getPluginConfig('BaserCore'));
        $this->assertArrayHasKey('isDbOnlyUpdatable', $vars);
        $this->assertFalse($vars['isDbOnlyUpdatable']);
    }

    /**
     * test getViewVarsForUpdate
     * データベースのみアップデートができる状態では、キャッシュ coreDownloaded による上書きをしない
     */
    public function test_getViewVarsForUpdate_dbOnlyIgnoresCoreDownloaded()
    {
        $this->loadFixtureScenario(PluginsScenario::class);
        $service = $this->getMockBuilder(PluginsAdminService::class)
            ->onlyMethods(['isDbOnlyUpdatable', 'getAvailableCoreVersion'])
            ->getMock();
        $service->method('isDbOnlyUpdatable')->willReturn(true);
        $service->method('getAvailableCoreVersion')->willReturn('9.9.9');
        Cache::write('coreDownloaded', true, '_bc_update_');
        try {
            $vars = $service->getViewVarsForUpdate($this->getTableLocator()->get('BaserCore.Plugins')->getPluginConfig('BaserCore'));
        } finally {
            Cache::delete('coreDownloaded', '_bc_update_');
        }
        $this->assertTrue($vars['isDbOnlyUpdatable']);
        // coreDownloaded による上書き（ダウンロード済みの最新版のバージョンの取得）が行われていない
        $this->assertSame('9.9.9', $vars['availableVersion']);
    }

    /**
     * test getUpdateLog
     */
    public function test_getUpdateLog()
    {
        if (file_exists(LOGS . 'update.log')) {
            rename(LOGS . 'update.log', LOGS . 'update.backup.log');
        }
        Log::write(LogLevel::INFO, 'test', 'update');
        $this->assertMatchesRegularExpression('/test\n$/', $this->PluginsAdmin->getUpdateLog());
        if (file_exists(LOGS . 'update.backup.log')) {
            rename(LOGS . 'update.backup.log', LOGS . 'update.log');
        }
    }

    /**
     * test isRequireUpdate
     * @param string $programVersion
     * @param string|null $dbVersion
     * @param string|null $availableVersion
     * @param bool $expected
     * @dataProvider isRequireUpdateDataProvider
     */
    public function test_isRequireUpdate(string $programVersion, ?string $dbVersion, ?string $availableVersion, bool $expected)
    {
        $result = $this->PluginsAdmin->isRequireUpdate($programVersion, $dbVersion, $availableVersion);
        $this->assertEquals($expected, $result);
    }

    public static function isRequireUpdateDataProvider()
    {
        return [
            ['1.0.0', '1.0.0', '1.1.0', true],
            ['1.0.0', '1.0.0', '0.9.0', false],
            ['1.0.0', '1.0.0', '1.0.0', false],
            ['1.1.0', '1.0.0', '1.1.0', false],
            ['1.0.0', '1.0.0', null, false],
            ['invalid_version', '1.0.0', '1.1.0', false],
            ['1.0.0', 'invalid_version', '1.1.0', false],
            ['1.0.0', '1.0.0', 'invalid_version', false],
        ];
    }

    /**
     * test getViewVarsForAdd
     */
    public function test_getViewVarsForAdd()
    {
        $vars = $this->PluginsAdmin->getViewVarsForAdd();
        $this->assertTrue(isset($vars['isPluginsDirWritable']));
    }

    /**
     * test isPluginsDirWritable
     */
    public function test_isPluginsDirWritable()
    {
        $result = $this->PluginsAdmin->isPluginsDirWritable();
        $this->assertTrue($result);
    }

    /**
     *test whichPhp
     */
    public function testWhichPhp()
    {
        $this->assertEquals('/usr/local/bin/php', $this->PluginsAdmin->whichPhp());
    }

}
