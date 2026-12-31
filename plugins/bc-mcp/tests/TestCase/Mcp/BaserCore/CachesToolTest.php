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

namespace BcMcp\Test\TestCase\Mcp\BaserCore;

use BaserCore\Test\Factory\PermissionFactory;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BcMcp\Mcp\BaserCore\CachesTool;
use BcMcp\Mcp\McpContext;
use BcMcp\Mcp\ToolAuthorizer;
use BcMcp\Service\RegistrationRateLimiter;
use BcMcp\Test\TestSuite\McpTestTrait;
use Cake\Cache\Cache;
use Cake\ORM\TableRegistry;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * CachesToolTest
 */
class CachesToolTest extends BcTestCase
{

    use McpTestTrait;
    use ScenarioAwareTrait;

    /**
     * 差し替える前のキャッシュの設定
     *
     * @var array
     */
    private $configs = [];

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        foreach(['sites', 'users', 'user_groups', 'users_user_groups', 'permissions', 'permission_groups', 'dblogs'] as $table) {
            $this->truncateTable($table);
        }
        $this->loadFixtureScenario(InitAppScenario::class);
        // テストでは、ほかの処理のキャッシュに影響しないよう、メモリ上のキャッシュに差し替える
        foreach(['_cake_translations_', '_cake_model_', '_bc_env_', '_bc_update_', '_bc_gmaps_', RegistrationRateLimiter::CACHE_CONFIG] as $name) {
            $this->configs[$name] = Cache::getConfig($name);
            Cache::drop($name);
            Cache::setConfig($name, ['className' => 'Array']);
        }
        McpContext::setLoginUserId(1);
    }

    /**
     * Tear down
     */
    public function tearDown(): void
    {
        McpContext::clear();
        foreach($this->configs as $name => $config) {
            Cache::drop($name);
            if ($config) Cache::setConfig($name, $config);
        }
        parent::tearDown();
    }

    /**
     * test 管理画面と同じサーバーキャッシュだけを削除し、記録に残す
     */
    public function testClearServerCache()
    {
        foreach(array_keys($this->configs) as $name) Cache::write('mcp_test', 'value', $name);

        [$result, $isError] = $this->callMcpTool('clearServerCache', []);
        $this->assertFalse($isError);
        $this->assertSame('サーバーキャッシュを削除しました。', $result['message'] ?? json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertCount(3, $result['nextSteps']);
        foreach(array_keys($this->configs) as $name) {
            // 登録回数の制限の記録は、削除しない
            $expected = ($name === RegistrationRateLimiter::CACHE_CONFIG)? 'value' : null;
            $this->assertSame($expected, Cache::read('mcp_test', $name), $name);
        }

        $logs = TableRegistry::getTableLocator()->get('BaserCore.Dblogs')->find()->all()->toList();
        $this->assertCount(1, $logs);
        $this->assertSame([1, 'サーバーキャッシュを削除しました。'], [$logs[0]->user_id, $logs[0]->message]);
    }

    /**
     * test キャッシュクリアの権限と、書き込みのスコープがなければ使えない
     */
    public function testPermission()
    {
        $this->assertSame(['POST' => '/baser-core/utilities/clear_cache.json'], CachesTool::getPermissionUrl('clearServerCache'));
        $this->assertFalse(CachesTool::getPermissionUrl('other'));

        foreach([5, 6] as $id) {
            UserGroupFactory::make([
                'id' => $id, 'name' => 'group' . $id, 'title' => 'group' . $id, 'auth_prefix' => 'Admin,Api/Admin',
                'auth_prefix_settings' => json_encode(['Admin' => ['type' => '2'], 'Api/Admin' => ['type' => '2']]),
            ])->persist();
            UserFactory::make(['id' => $id, 'name' => 'user' . $id, 'email' => "user{$id}@example.com", 'status' => true])->persist();
            UsersUserGroupFactory::make(['user_id' => $id, 'user_group_id' => $id])->persist();
        }
        // アクセスルールがあるのは、ID 5 のグループだけ
        PermissionFactory::make([
            'user_group_id' => 5, 'url' => '/baser/api/admin/baser-core/utilities/clear_cache.json',
            'method' => 'POST', 'auth' => true, 'status' => true,
        ])->persist();
        $env = $_ENV['USE_CORE_ADMIN_API'] ?? null;
        $_ENV['USE_CORE_ADMIN_API'] = 'true';
        try {
            $authorizer = new ToolAuthorizer();
            $this->assertTrue($authorizer->isAuthorized(5, 'clearServerCache', [], 'mcp:write'));
            $this->assertFalse($authorizer->isAuthorized(5, 'clearServerCache', [], 'mcp:read'));
            $this->assertFalse($authorizer->isAuthorized(6, 'clearServerCache', [], 'mcp:write'));
        } finally {
            if ($env === null) {
                unset($_ENV['USE_CORE_ADMIN_API']);
            } else {
                $_ENV['USE_CORE_ADMIN_API'] = $env;
            }
        }
    }

}
