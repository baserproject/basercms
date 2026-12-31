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

use BaserCore\Test\Factory\PermissionFactory;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcUtil;
use BcMcp\Mcp\McpContext;
use BcMcp\Mcp\McpStdioRunner;
use BcMcp\Test\TestSuite\McpTestTrait;
use BcMcp\Test\TestSuite\StdioTestTool;
use Cake\Core\Configure;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * McpStdioRunnerTest
 */
class McpStdioRunnerTest extends BcTestCase
{

    use McpTestTrait;
    use ScenarioAwareTrait;

    /**
     * 変更前の環境変数
     * @var array
     */
    private array $env = [];

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        foreach(['users', 'user_groups', 'users_user_groups', 'permissions', 'permission_groups', 'dblogs'] as $table) {
            $this->truncateTable($table);
        }
        $this->loadFixtureScenario(InitAppScenario::class);
        UserGroupFactory::make([
            'id' => 2, 'name' => 'operators', 'title' => 'operators', 'auth_prefix' => 'Admin,Api/Admin',
            'auth_prefix_settings' => json_encode(['Admin' => ['type' => '2'], 'Api/Admin' => ['type' => '2']]),
        ])->persist();
        UserFactory::make(['id' => 2, 'name' => 'operator', 'email' => 'operator@example.com', 'status' => true])->persist();
        UsersUserGroupFactory::make(['user_id' => 2, 'user_group_id' => 2])->persist();
        $this->setEnv('USE_CORE_ADMIN_API', 'true');
        $this->setEnv('SITE_URL', 'https://example.test:8443/');
    }

    /**
     * Tear down
     */
    public function tearDown(): void
    {
        foreach($this->env as $name => $value) {
            [$_SERVER[$name], $_ENV[$name]] = $value;
            if ($value[0] === null) unset($_SERVER[$name]);
            if ($value[1] === null) unset($_ENV[$name]);
        }
        Configure::delete('BcMcp.availableServers.Test');
        Router::fullBaseUrl('https://localhost');
        parent::tearDown();
    }

    /**
     * 環境変数を設定する
     *
     * @param string $name
     * @param string $value
     * @return void
     */
    private function setEnv(string $name, string $value): void
    {
        if (!array_key_exists($name, $this->env)) $this->env[$name] = [$_SERVER[$name] ?? null, $_ENV[$name] ?? null];
        // env() は $_SERVER を優先する
        $_SERVER[$name] = $_ENV[$name] = $value;
    }

    /**
     * メッセージを順に送り、返ってきたメッセージを ID ごとに取得する
     *
     * @param array $messages 送るメッセージ
     * @param int $userId 操作者
     * @return array
     */
    private function send(array $messages, int $userId = 1): array
    {
        $stdin = tmpfile();
        foreach($messages as $message) fwrite($stdin, json_encode($message, JSON_UNESCAPED_UNICODE) . "\n");
        rewind($stdin);
        $stdout = tmpfile();
        (new McpStdioRunner($userId, $stdin, $stdout))->run();
        rewind($stdout);
        $responses = [];
        foreach(explode("\n", trim((string)stream_get_contents($stdout))) as $line) {
            $response = json_decode($line, true);
            $this->assertIsArray($response, '通信以外の出力が混ざっています: ' . $line);
            $responses[$response['id']] = $response;
        }
        return $responses;
    }

    /**
     * tools/call のメッセージを作る
     *
     * @param int $id
     * @param string $name
     * @param array $arguments
     * @return array
     */
    private function toolCall(int $id, string $name, array $arguments = []): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'method' => 'tools/call', 'params' => [
            'name' => $name, 'arguments' => (object)$arguments, '_meta' => $this->modernMeta(),
        ]];
    }

    /**
     * テスト用のツールを登録する
     *
     * @param \Closure $callback
     * @return void
     */
    private function addTestTool(\Closure $callback): void
    {
        StdioTestTool::$callback = $callback;
        Configure::write('BcMcp.availableServers.Test', StdioTestTool::class);
    }

    /**
     * test initialize 方式で、開始から一覧、実行までできる
     */
    public function testLegacy()
    {
        $responses = $this->send([
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => [
                'protocolVersion' => '2025-06-18', 'capabilities' => (object)[],
                'clientInfo' => ['name' => 'test', 'version' => '1.0.0'],
            ]],
            ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'],
            ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'],
            ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'getUsers', 'arguments' => (object)[]]],
        ]);
        $this->assertSame('2025-06-18', $responses[1]['result']['protocolVersion']);
        $this->assertContains('addPage', array_column($responses[2]['result']['tools'], 'name'));
        $this->assertFalse($responses[3]['result']['isError'] ?? false, json_encode($responses[3], JSON_UNESCAPED_UNICODE));
        $this->assertNull(McpContext::getLoginUserId());
    }

    /**
     * test 2026-07-28 の方式でも、一覧と実行ができる
     */
    public function testModern()
    {
        $responses = $this->send([
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => ['_meta' => $this->modernMeta()]],
            $this->toolCall(2, 'getUsers'),
        ]);
        $this->assertContains('addPage', array_column($responses[1]['result']['tools'], 'name'));
        $this->assertFalse($responses[2]['result']['isError'] ?? false, json_encode($responses[2], JSON_UNESCAPED_UNICODE));
    }

    /**
     * test 許可されていない操作は、理由を返して断り、接続は続く
     */
    public function testPermission()
    {
        PermissionFactory::make([
            'user_group_id' => 2, 'url' => '/baser/api/admin/bc-blog/blog_posts/index.json',
            'method' => 'GET', 'auth' => true, 'status' => true
        ])->persist();
        $responses = $this->send([
            $this->toolCall(1, 'deleteBlogPost', ['id' => 1, 'blogContentId' => 1]),
            $this->toolCall(2, 'unknownTool'),
            $this->toolCall(3, 'getBlogPosts'),
        ], 2);
        foreach([1, 2] as $id) {
            $this->assertTrue($responses[$id]['result']['isError']);
            $this->assertStringContainsString('権限がありません', $responses[$id]['result']['content'][0]['text']);
        }
        $this->assertStringNotContainsString('権限がありません', $responses[3]['result']['content'][0]['text']);
    }

    /**
     * test Admin Web API が無効なら実行できない
     */
    public function testAdminApiDisabled()
    {
        $this->setEnv('USE_CORE_ADMIN_API', 'false');
        $responses = $this->send([$this->toolCall(1, 'getUsers')]);
        $this->assertTrue($responses[1]['result']['isError']);
        $this->assertStringContainsString('許可されていません', $responses[1]['result']['content'][0]['text']);
    }

    /**
     * test 起動中のアクセスルールの変更とユーザーの無効化が、次の実行から反映される
     */
    public function testChangesWhileRunning()
    {
        // はじめは getBlogPosts を許可していない
        foreach([
            ['id' => 100, 'url' => '/baser/api/admin/bc-blog/blog_posts/index.json', 'auth' => false],
            ['id' => 101, 'url' => '/baser/api/admin/baser-core/pages/index.json', 'auth' => true],
        ] as $permission) {
            PermissionFactory::make($permission + ['user_group_id' => 2, 'method' => 'GET', 'status' => true])->persist();
        }
        $this->addTestTool(function(string $step) {
            if ($step === 'allow') {
                TableRegistry::getTableLocator()->get('BaserCore.Permissions')->updateAll(['auth' => true], ['id' => 100]);
            } else {
                TableRegistry::getTableLocator()->get('BaserCore.Users')->updateAll(['status' => false], ['id' => 2]);
            }
            return [];
        });
        $responses = $this->send([
            $this->toolCall(1, 'getBlogPosts'),
            $this->toolCall(2, 'getStdioTest', ['step' => 'allow']),
            $this->toolCall(3, 'getBlogPosts'),
            $this->toolCall(4, 'getStdioTest', ['step' => 'disable']),
            $this->toolCall(5, 'getBlogPosts'),
        ], 2);
        $texts = array_map(fn($response) => $response['result']['content'][0]['text'], $responses);
        $this->assertSame('[]', $texts[2]);
        $this->assertStringContainsString('権限がありません', $texts[1]);
        $this->assertStringNotContainsString('権限がありません', $texts[3]);
        $this->assertStringContainsString('無効になっています', $texts[5]);
    }

    /**
     * test ツールの中では、指定したユーザーが本体のログインユーザーになる
     */
    public function testLoginUser()
    {
        $this->addTestTool(function(string $step) {
            return ['user' => BcUtil::loginUser()->id, 'admin' => BcUtil::isAdminUser()];
        });
        PermissionFactory::make([
            'user_group_id' => 2, 'url' => '/baser/api/admin/baser-core/pages/index.json',
            'method' => 'GET', 'auth' => true, 'status' => true
        ])->persist();
        foreach([1 => true, 2 => false] as $userId => $admin) {
            $result = $this->send([$this->toolCall(1, 'getStdioTest')], $userId)[1]['result'];
            $this->assertSame(['user' => $userId, 'admin' => $admin], $result['structuredContent'] ?? json_decode($result['content'][0]['text'], true));
        }
    }

    /**
     * test アップロード用のリンクが SITE_URL の URL になる
     */
    public function testSiteUrl()
    {
        foreach(['https://example.test:8443/', 'http://example.test/sub/'] as $siteUrl) {
            $this->setEnv('SITE_URL', $siteUrl);
            $text = $this->send([$this->toolCall(1, 'addImageUploadLink')])[1]['result']['content'][0]['text'];
            $url = json_decode($text, true)['url'] ?? $text;
            $this->assertStringStartsWith($siteUrl . 'baser/admin/bc-mcp/image_uploads/', $url);
        }
    }

}
