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

namespace BcMcp\Test\TestSuite;

use BaserCore\Test\Factory\ContentFactory;
use BaserCore\Test\Factory\PageFactory;
use BaserCore\Test\Factory\PermissionFactory;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\Utility\BcFolder;
use BcMcp\Mcp\McpContext;
use BcMcp\Mcp\ToolAuthorizer;

/**
 * テーマ作り用のツールのテストの共通処理
 *
 * ScenarioAwareTrait と McpTestTrait と合わせて使う。
 */
trait ThemeToolTestTrait
{

    /**
     * テスト用のテーマを作成し、トップページと固定ページだけのサイトを用意する
     *
     * @return void
     */
    protected function setUpTheme(): void
    {
        foreach(['sites', 'users', 'user_groups', 'users_user_groups', 'permissions', 'permission_groups', 'contents', 'content_folders', 'pages'] as $table) {
            $this->truncateTable($table);
        }
        $this->loadFixtureScenario(InitAppScenario::class);
        ContentFactory::make(['id' => 1, 'plugin' => 'BaserCore', 'type' => 'ContentFolder', 'entity_id' => 1, 'site_id' => 1, 'url' => '/', 'name' => '', 'title' => 'サイト', 'site_root' => true, 'status' => true, 'self_status' => true, 'parent_id' => null, 'lft' => 1, 'rght' => 6])->persist();
        foreach([2 => ['index', 'トップページ', 2], 3 => ['about', '会社案内', 4]] as $id => [$name, $title, $left]) {
            ContentFactory::make(['id' => $id, 'plugin' => 'BaserCore', 'type' => 'Page', 'entity_id' => $id, 'site_id' => 1, 'url' => '/' . $name, 'name' => $name, 'title' => $title, 'site_root' => false, 'status' => true, 'self_status' => true, 'parent_id' => 1, 'lft' => $left, 'rght' => $left + 1, 'layout_template' => ''])->persist();
            PageFactory::make(['id' => $id, 'contents' => '<p>本文</p>', 'page_template' => ''])->persist();
        }
        $this->writeThemeFile('config.php', "<?php\nreturn ['type' => 'Theme', 'title' => 'テスト', 'version' => '1.0.0'];\n");
        $this->writeThemeFile('src/BcMcpTestThemePlugin.php', "<?php\nnamespace BcMcpTestTheme;\nclass BcMcpTestThemePlugin extends \\BaserCore\\BcPlugin {}\n");
        McpContext::setLoginUserId(1);
    }

    /**
     * テスト用のテーマを削除する
     *
     * @return void
     */
    protected function tearDownTheme(): void
    {
        McpContext::clear();
        (new BcFolder(ROOT . DS . 'plugins' . DS . 'BcMcpTestTheme'))->delete();
    }

    /**
     * テスト用のテーマにファイルを作成する
     *
     * @param string $path テーマの中のパス
     * @param string $contents ファイルの内容
     * @return void
     */
    protected function writeThemeFile(string $path, string $contents): void
    {
        $file = ROOT . DS . 'plugins' . DS . 'BcMcpTestTheme' . DS . $path;
        if (!is_dir(dirname($file))) mkdir(dirname($file), 0777, true);
        file_put_contents($file, $contents);
    }

    /**
     * アクセスルールで許可していても、システム管理グループ以外は使えないことを確かめる
     *
     * @param string $tool ツール名
     * @param array $arguments 引数
     * @return void
     */
    protected function assertAdminOnly(string $tool, array $arguments): void
    {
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
            'user_group_id' => 5, 'url' => '/baser/api/admin/baser-core/themes/index.json',
            'method' => 'GET', 'auth' => true, 'status' => true,
        ])->persist();
        $env = $_ENV['USE_CORE_ADMIN_API'] ?? null;
        $_ENV['USE_CORE_ADMIN_API'] = 'true';
        try {
            $authorizer = new ToolAuthorizer();
            $this->assertTrue($authorizer->isAuthorized(5, $tool, $arguments, 'mcp:read'));
            $this->assertFalse($authorizer->isAuthorized(6, $tool, $arguments, 'mcp:read'));
        } finally {
            if ($env === null) {
                unset($_ENV['USE_CORE_ADMIN_API']);
            } else {
                $_ENV['USE_CORE_ADMIN_API'] = $env;
            }
        }

        McpContext::setLoginUserId(5);
        $this->assertToolError('システム管理グループのユーザーだけです', $tool, $arguments);
    }

    /**
     * ツールが、理由を返して断ることを確かめる
     *
     * @param string $expected 理由に含まれる言葉
     * @param string $tool ツール名
     * @param array $arguments 引数
     * @return void
     */
    protected function assertToolError(string $expected, string $tool, array $arguments): void
    {
        [$result] = $this->callMcpTool($tool, $arguments);
        $this->assertSame(['content'], array_keys((array)$result), json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString($expected, $result['content']);
    }

}
