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

namespace BcMcp\Test\TestCase\Mcp;

use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BcMcp\Mcp\ToolAuthorizer;
use Cake\ORM\TableRegistry;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * ToolAuthorizerTest
 */
class ToolAuthorizerTest extends BcTestCase
{

    use ScenarioAwareTrait;

    /**
     * test hasRequiredScope - 読み取り専用でないツールには mcp:write が必要
     */
    public function testHasRequiredScope()
    {
        $authorizer = new ToolAuthorizer();
        $this->assertTrue($authorizer->hasRequiredScope('GET', ['mcp:read']));
        $this->assertTrue($authorizer->hasRequiredScope('GET', ['mcp:write']));
        $this->assertFalse($authorizer->hasRequiredScope('GET', []));
        $this->assertFalse($authorizer->hasRequiredScope('POST', ['mcp:read']));
        $this->assertTrue($authorizer->hasRequiredScope('POST', ['mcp:read', 'mcp:write']));
        $this->assertFalse($authorizer->hasRequiredScope('POST', []));
        // JWT の claim は空白区切りの文字列
        $this->assertTrue($authorizer->hasRequiredScope('POST', 'mcp:read mcp:write'));
        $this->assertFalse($authorizer->hasRequiredScope('POST', 'mcp:read'));
        $this->assertFalse($authorizer->hasRequiredScope('GET', ''));
        $this->assertFalse($authorizer->hasRequiredScope('GET', null));
    }

    /**
     * test hasApiAdminPrefix - グループの auth_prefix に Api/Admin が必要
     */
    public function testHasApiAdminPrefix()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        UserGroupFactory::make(['id' => 2, 'name' => 'admin_only', 'title' => 'admin only', 'auth_prefix' => 'Admin'])->persist();
        UserFactory::make(['id' => 2, 'name' => 'adminonly', 'email' => 'adminonly@example.com', 'status' => true])->persist();
        UsersUserGroupFactory::make(['user_id' => 2, 'user_group_id' => 2])->persist();
        UserGroupFactory::make(['id' => 3, 'name' => 'api_ok', 'title' => 'api ok', 'auth_prefix' => 'Admin,Api/Admin'])->persist();
        UserFactory::make(['id' => 3, 'name' => 'apiok', 'email' => 'apiok@example.com', 'status' => true])->persist();
        UsersUserGroupFactory::make(['user_id' => 3, 'user_group_id' => 3])->persist();

        $authorizer = new ToolAuthorizer();
        $users = TableRegistry::getTableLocator()->get('BaserCore.Users');
        $this->assertTrue($authorizer->hasApiAdminPrefix($users->get(1, contain: ['UserGroups'])));
        $this->assertFalse($authorizer->hasApiAdminPrefix($users->get(2, contain: ['UserGroups'])));
        $this->assertTrue($authorizer->hasApiAdminPrefix($users->get(3, contain: ['UserGroups'])));
    }

}
