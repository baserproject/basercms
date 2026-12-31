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

use BaserCore\Test\Factory\DblogFactory;
use BaserCore\Test\Factory\PermissionFactory;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BcMcp\Mcp\BaserCore\OperationLogsTool;
use BcMcp\Mcp\McpContext;
use BcMcp\Mcp\ToolAuthorizer;
use BcMcp\Test\TestSuite\McpTestTrait;
use Cake\ORM\TableRegistry;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * OperationLogsToolTest
 */
class OperationLogsToolTest extends BcTestCase
{

    use McpTestTrait;
    use ScenarioAwareTrait;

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
        UserFactory::make(['id' => 5, 'name' => 'editor', 'nickname' => '編集者', 'email' => 'editor@example.com', 'status' => true])->persist();
        foreach([
            [1, '固定ページ「会社概要」を編集しました。', 5, 'Pages', '2026-01-01 00:00:00'],
            [2, 'ブログ記事「100%満足」を追加しました。', 5, 'McpProxy', '2026-01-02 12:00:00'],
            [3, 'ブログ記事「100点満足」を追加しました。', 99, 'BlogPosts', '2026-01-02 23:59:59'],
            [4, 'ログインしました。', null, 'Users', '2026-01-03 00:00:00'],
        ] as [$id, $message, $userId, $controller, $created]) {
            DblogFactory::make([
                'id' => $id, 'message' => $message, 'user_id' => $userId, 'controller' => $controller, 'action' => 'edit', 'created' => $created
            ])->persist();
        }
        McpContext::setLoginUserId(1);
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
     * ツールを実行する
     */
    private function call(array $arguments = []): array
    {
        return $this->callMcpTool('getOperationLogs', $arguments)[0];
    }

    /**
     * test 新しい順に取得し、ログは増やさない
     */
    public function testGetOperationLogs()
    {
        $result = $this->call();
        $this->assertSame([4, 3, 2, 1], array_column($result['data'], 'id'), json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertSame(['page' => 1, 'limit' => 20, 'count' => 4, 'total' => 4], $result['pagination']);
        $this->assertSame([
            'id' => 2, 'created' => '2026-01-02 12:00:00', 'message' => 'ブログ記事「100%満足」を追加しました。',
            'userId' => 5, 'userName' => '編集者', 'viaMcp' => true,
        ], $result['data'][2]);
        $this->assertFalse($result['data'][3]['viaMcp']);
        // 削除されたユーザーと、ユーザーの記録がない操作
        $this->assertSame([99, null], [$result['data'][1]['userId'], $result['data'][1]['userName']]);
        $this->assertSame([null, null], [$result['data'][0]['userId'], $result['data'][0]['userName']]);
        // メールアドレスとログインIDは返さない
        $this->assertStringNotContainsString('editor', json_encode($result));

        $result = $this->call(['limit' => 1, 'page' => 2]);
        $this->assertSame([3], array_column($result['data'], 'id'));
        $this->assertSame(['page' => 2, 'limit' => 1, 'count' => 1, 'total' => 4], $result['pagination']);
        $this->assertSame(4, TableRegistry::getTableLocator()->get('BaserCore.Dblogs')->find()->count());
    }

    /**
     * test 絞り込み
     */
    #[DataProvider('conditionDataProvider')]
    public function testConditions(array $arguments, array $expected)
    {
        $result = $this->call($arguments);
        $this->assertSame($expected, array_column($result['data'] ?? [], 'id'), json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertSame(count($expected), $result['pagination']['total']);
    }

    public static function conditionDataProvider(): array
    {
        return [
            '言葉' => [['keyword' => '会社概要'], [1]],
            '記号を含む言葉' => [['keyword' => '100%'], [2]],
            'ユーザー' => [['userId' => 5], [2, 1]],
            'いないユーザー' => [['userId' => -1], []],
            '始まりの日付' => [['from' => '2026-01-02'], [4, 3, 2]],
            '終わりの日付は、その日を含む' => [['to' => '2026-01-02'], [3, 2, 1]],
            '1日' => [['from' => '2026-01-02', 'to' => '2026-01-02'], [3, 2]],
            '日時' => [['from' => '2026-01-01 00:00:01', 'to' => '2026-01-02 12:00'], [2]],
            'MCP' => [['onlyMcp' => true], [2]],
            '組み合わせ' => [['keyword' => 'ブログ記事', 'userId' => 5, 'from' => '2026-01-01'], [2]],
        ];
    }

    /**
     * test 記号を、そのままの文字として検索する
     */
    #[DataProvider('symbolDataProvider')]
    public function testKeywordWithSymbol(string $keyword, array $expected)
    {
        foreach([11 => '「a_b」', 12 => '「a%b」', 13 => '「a\\b」', 14 => '「a!b」', 15 => '「a!_b」', 16 => "「a'b」", 17 => '「axb」'] as $id => $message) {
            DblogFactory::make(['id' => $id, 'message' => $message, 'user_id' => 5, 'controller' => 'Pages', 'action' => 'edit'])->persist();
        }
        $result = $this->call(['keyword' => $keyword]);
        $this->assertSame($expected, array_column($result['data'] ?? [], 'id'), json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertSame(count($expected), $result['pagination']['total']);
    }

    public static function symbolDataProvider(): array
    {
        return [
            '_' => ['a_b', [11]],
            '%' => ['a%b', [12]],
            '\\' => ['a\\b', [13]],
            '!' => ['a!b', [14]],
            '!_' => ['a!_b', [15]],
            "'" => ["a'b", [16]],
        ];
    }

    /**
     * test 期間の指定の誤り
     */
    public function testInvalidDate()
    {
        foreach(['昨日', '2026-02-30', '2026/01/01'] as $value) {
            $result = $this->call(['from' => $value]);
            $this->assertSame(['content'], array_keys($result));
            $this->assertStringContainsString('from は、', $result['content']);
        }
        $this->assertStringContainsString('より後', $this->call(['from' => '2026-01-03', 'to' => '2026-01-02'])['content']);
    }

    /**
     * test ログを見る権限がなければ使えない
     */
    public function testPermission()
    {
        $this->assertSame(['GET' => '/baser-core/dblogs/index.json'], OperationLogsTool::getPermissionUrl('getOperationLogs'));
        $this->assertFalse(OperationLogsTool::getPermissionUrl('other'));

        UserGroupFactory::make([
            'id' => 5, 'name' => 'editors', 'title' => 'editors', 'auth_prefix' => 'Admin,Api/Admin',
            'auth_prefix_settings' => json_encode(['Admin' => ['type' => '2'], 'Api/Admin' => ['type' => '2']]),
        ])->persist();
        UsersUserGroupFactory::make(['user_id' => 5, 'user_group_id' => 5])->persist();
        PermissionFactory::make([
            'user_group_id' => 5, 'url' => '/baser/api/admin/baser-core/dblogs/index.json',
            'method' => '*', 'auth' => true, 'status' => true,
        ])->persist();
        // アクセスルールのないグループのユーザー
        UserGroupFactory::make([
            'id' => 6, 'name' => 'writers', 'title' => 'writers', 'auth_prefix' => 'Admin,Api/Admin',
            'auth_prefix_settings' => json_encode(['Admin' => ['type' => '2'], 'Api/Admin' => ['type' => '2']]),
        ])->persist();
        UserFactory::make(['id' => 6, 'name' => 'writer', 'email' => 'writer@example.com', 'status' => true])->persist();
        UsersUserGroupFactory::make(['user_id' => 6, 'user_group_id' => 6])->persist();
        $env = $_ENV['USE_CORE_ADMIN_API'] ?? null;
        $_ENV['USE_CORE_ADMIN_API'] = 'true';
        try {
            $this->assertTrue((new ToolAuthorizer())->isAuthorized(5, 'getOperationLogs', [], 'mcp:read'));
            $this->assertFalse((new ToolAuthorizer())->isAuthorized(6, 'getOperationLogs', [], 'mcp:read'));
        } finally {
            if ($env === null) {
                unset($_ENV['USE_CORE_ADMIN_API']);
            } else {
                $_ENV['USE_CORE_ADMIN_API'] = $env;
            }
        }
    }

}
