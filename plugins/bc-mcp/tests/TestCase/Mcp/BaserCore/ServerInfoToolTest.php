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
use BaserCore\Utility\BcUtil;
use BcMcp\Controller\McpProxyController;
use BcMcp\Mcp\McpContext;
use BcMcp\Test\TestSuite\McpTestTrait;
use Cake\Routing\Router;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * ServerInfoToolTest
 */
class ServerInfoToolTest extends BcTestCase
{

    use McpTestTrait;
    use ScenarioAwareTrait;

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        foreach(['users', 'user_groups', 'users_user_groups', 'permissions', 'permission_groups'] as $table) {
            $this->truncateTable($table);
        }
        $this->loadFixtureScenario(InitAppScenario::class);
        UserGroupFactory::make([
            'id' => 2, 'name' => 'operators', 'title' => 'operators', 'auth_prefix' => 'Admin,Api/Admin',
            'auth_prefix_settings' => json_encode(['Admin' => ['type' => '2'], 'Api/Admin' => ['type' => '2']]),
        ])->persist();
        UserFactory::make(['id' => 2, 'name' => 'operator', 'email' => 'operator@example.com', 'status' => true])->persist();
        UsersUserGroupFactory::make(['user_id' => 2, 'user_group_id' => 2])->persist();
        Router::setRequest($this->getRequest('/bc-mcp'));
    }

    /**
     * Tear down
     */
    public function tearDown(): void
    {
        McpContext::clear();
        parent::tearDown();
    }

    /**
     * URL で接続したときの権限の判定を取得する
     *
     * @param int $userId
     * @param string $scope
     * @return bool
     */
    private function checkPermission(int $userId, string $scope): bool
    {
        $env = $_ENV['USE_CORE_ADMIN_API'] ?? null;
        $_ENV['USE_CORE_ADMIN_API'] = 'true';
        try {
            McpContext::setLoginUserId($userId);
            $request = $this->getRequest('/bc-mcp')->withAttribute('oauth_scopes', $scope);
            return (new McpProxyController($request))->checkPermission([
                'method' => 'tools/call',
                'params' => ['name' => 'serverInfo', 'arguments' => []],
            ]);
        } finally {
            if ($env === null) {
                unset($_ENV['USE_CORE_ADMIN_API']);
            } else {
                $_ENV['USE_CORE_ADMIN_API'] = $env;
            }
        }
    }

    /**
     * test システム管理グループのユーザーは、読み取りの許可だけで使える
     */
    public function testAdmin()
    {
        $this->assertTrue($this->checkPermission(1, 'mcp:read'));
        [$result, $isError] = $this->callMcpTool('serverInfo', []);
        $this->assertFalse($isError);
        $this->assertSame(
            ['php_version', 'basercms_version', 'cakephp_version', 'server_time', 'timezone', 'available_transports'],
            array_keys($result)
        );
        $this->assertSame(['http', 'stdio'], $result['available_transports']);
        $this->assertSame(PHP_VERSION, $result['php_version']);
        $this->assertSame(BcUtil::getVersion(), $result['basercms_version']);
    }

    /**
     * test ほかのグループは、アクセスルールで許可していても使えない
     */
    public function testNotAdmin()
    {
        $this->assertFalse($this->checkPermission(2, 'mcp:write'));

        PermissionFactory::make([
            'user_group_id' => 2, 'url' => '/baser/api/admin/baser-core/site_configs/view.json',
            'method' => 'GET', 'auth' => true, 'status' => true
        ])->persist();
        foreach([2, null] as $userId) {
            McpContext::setLoginUserId($userId);
            [$result, ] = $this->callMcpTool('serverInfo', []);
            $this->assertStringContainsString('システム管理グループ', $result['content']);
            $this->assertArrayNotHasKey('php_version', $result);
        }
    }

}
