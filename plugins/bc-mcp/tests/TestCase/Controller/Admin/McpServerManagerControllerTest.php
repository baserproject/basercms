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

namespace BcMcp\Test\TestCase\Controller\Admin;

use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BcMcp\Controller\Admin\McpServerManagerController;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use Cake\Http\ServerRequest;

/**
 * McpServerManagerControllerTest
 */
class McpServerManagerControllerTest extends BcTestCase
{

    use ScenarioAwareTrait;

    /**
     * test getRegisteredTools が登録済みツールを名前と説明付きで返す
     *
     * 移植前は「利用可能な機能」がテンプレートに手書きされており実態とずれていた
     */
    public function testGetRegisteredTools()
    {
        $controller = new McpServerManagerController(new ServerRequest());

        $tools = $controller->getRegisteredTools();

        $this->assertNotEmpty($tools);
        $names = array_column($tools, 'name');
        $this->assertContains('addBlogPost', $names);
        $this->assertContains('addCustomEntry', $names);
        $this->assertContains('serverInfo', $names);

        // 名前だけでなく説明も表示するため、説明が空でない事を確認する
        foreach($tools as $tool) {
            $this->assertNotEmpty($tool['name']);
            $this->assertNotEmpty($tool['description'], "ツール {$tool['name']} の説明が空です");
        }
        // 提供元のプラグイン名も表示する
        $servers = array_column($tools, 'server', 'name');
        $this->assertSame('BcBlog', $servers['addBlogPost']);
        $this->assertSame('BaserCore', $servers['serverInfo']);
    }

    /**
     * test 管理画面が表示される
     */
    public function testIndex()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loginAdmin($this->getRequest('/baser/admin/bc-mcp/mcp-server-manager'));

        $this->get('/baser/admin/bc-mcp/mcp-server-manager');

        $this->assertResponseSuccess();
        // 接続情報と対応プロトコルバージョンが表示される
        $this->assertResponseContains('/bc-mcp');
        $this->assertResponseContains('2026-07-28');
        // 登録済みツールが表示される
        $this->assertResponseContains('addBlogPost');
        // 起動・停止の操作は無くなっている
        $this->assertResponseNotContains('mcp_server_manager/start');
        $this->assertResponseNotContains('mcp_server_manager/stop');
        // 一覧は折りたたみ、初期状態では閉じる
        foreach(['mcpUserGroupsBody', 'mcpNegotiationsBody', 'mcpToolsBody'] as $id) {
            $this->assertResponseContains('data-bca-target="#' . $id . '"');
            $this->assertResponseContains('<div class="bca-collapse" id="' . $id . '" data-bca-state="">');
        }
    }

    /**
     * 暗号化キー未設定なら管理画面に警告が出る
     *
     * @return void
     */
    public function testIndexShowsWarningWhenEncryptionKeyIsMissing(): void
    {
        $original = env('OAUTH2_ENC_KEY');
        putenv('OAUTH2_ENC_KEY');
        unset($_ENV['OAUTH2_ENC_KEY'], $_SERVER['OAUTH2_ENC_KEY']);
        try {
            $this->loadFixtureScenario(InitAppScenario::class);
            $this->loginAdmin($this->getRequest());
            $this->get('/baser/admin/bc-mcp/mcp-server-manager');
            $this->assertResponseOk();
            $this->assertResponseContains('OAUTH2_ENC_KEY');
            $this->assertResponseContains('停止しています');
        } finally {
            if ($original !== null) {
                putenv('OAUTH2_ENC_KEY=' . $original);
                $_ENV['OAUTH2_ENC_KEY'] = $original;
            }
        }
    }

    /**
     * test getUserGroups ユーザーグループごとに、MCP を利用できるかどうかと操作できる範囲を返す
     */
    public function testGetUserGroups()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        // 初期データの「サイト運営」と同じ設定
        $this->makeUserGroup(2, 'Admin', 2);
        $this->makeUserGroup(3, 'Admin,Api/Admin', 2);
        $this->makeUserGroup(4, 'Admin,Api/Admin', 1);
        // 管理画面にログインできないと、連携を許可できない
        $this->makeUserGroup(5, 'Api/Admin', 1);

        $controller = new McpServerManagerController(new ServerRequest());
        $userGroups = array_column($controller->getUserGroups(), null, 'id');

        $this->assertTrue($userGroups[1]['available']);
        $this->assertSame('admin', $userGroups[1]['scope']);
        $this->assertFalse($userGroups[2]['available']);
        $this->assertTrue($userGroups[3]['available']);
        $this->assertSame('limited', $userGroups[3]['scope']);
        $this->assertTrue($userGroups[4]['available']);
        $this->assertSame('full', $userGroups[4]['scope']);
        $this->assertFalse($userGroups[5]['available']);
    }

    /**
     * test 利用できるユーザーグループと設定の案内が表示される
     */
    public function testIndexShowsUserGroups()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->makeUserGroup(2, 'Admin', 2, '<b>運営</b>');
        $this->loginAdmin($this->getRequest('/baser/admin/bc-mcp/mcp-server-manager'));

        $this->get('/baser/admin/bc-mcp/mcp-server-manager');

        $this->assertResponseOk();
        $this->assertResponseContains('利用できるユーザーグループ');
        $this->assertResponseContains('&lt;b&gt;運営&lt;/b&gt;');
        $this->assertResponseNotContains('<b>運営</b>');
        $this->assertResponseContains('/baser/admin/baser-core/user_groups/edit/2');
        $this->assertResponseContains('/baser/admin/baser-core/permission_groups/index/2');
        $this->assertResponseContains('https://baserproject.github.io/5/operation/application/ai_agent');
        $this->assertResponseContains('ローカル環境で使う場合');
        $this->assertResponseContains('https://baserproject.github.io/5/functions/bc-mcp/#');
    }

    /**
     * test Admin Web API が無効な場合は警告が表示される
     */
    public function testIndexShowsWarningWhenAdminApiIsDisabled()
    {
        $original = $_ENV['USE_CORE_ADMIN_API'] ?? null;
        $server = $_SERVER['USE_CORE_ADMIN_API'] ?? null;
        try {
            $this->loadFixtureScenario(InitAppScenario::class);
            $this->loginAdmin($this->getRequest());
            $_ENV['USE_CORE_ADMIN_API'] = $_SERVER['USE_CORE_ADMIN_API'] = 'false';
            $this->get('/baser/admin/bc-mcp/mcp-server-manager');
            $this->assertResponseOk();
            $this->assertResponseContains('USE_CORE_ADMIN_API');

            $_ENV['USE_CORE_ADMIN_API'] = $_SERVER['USE_CORE_ADMIN_API'] = 'true';
            $this->get('/baser/admin/bc-mcp/mcp-server-manager');
            $this->assertResponseNotContains('USE_CORE_ADMIN_API');
        } finally {
            unset($_ENV['USE_CORE_ADMIN_API'], $_SERVER['USE_CORE_ADMIN_API']);
            if ($original !== null) $_ENV['USE_CORE_ADMIN_API'] = $original;
            if ($server !== null) $_SERVER['USE_CORE_ADMIN_API'] = $server;
        }
    }

    /**
     * ユーザーグループを作成する
     *
     * @param int $id
     * @param string $authPrefix 認証プレフィックス（カンマ区切り）
     * @param int $type 1: フルアクセス / 2: 限定アクセス
     * @param string $title
     * @return void
     */
    private function makeUserGroup(int $id, string $authPrefix, int $type, string $title = 'グループ'): void
    {
        UserGroupFactory::make([
            'id' => $id,
            'name' => 'group' . $id,
            'title' => $title,
            'auth_prefix' => $authPrefix,
            'auth_prefix_settings' => json_encode([
                'Admin' => ['type' => (string)$type],
                'Api/Admin' => ['type' => (string)$type],
            ]),
        ])->persist();
    }

}
