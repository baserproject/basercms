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

use BaserCore\TestSuite\BcTestCase;
use BcMcp\Mcp\BcBlog\BcBlogServer;
use BcMcp\Mcp\BcBlog\BlogPostsTool;
use BcMcp\Mcp\McpToolRegistry;
use BcMcp\Mcp\PermissionManager;
use BcMcp\Test\TestSuite\McpTestTrait;
use BcMcp\Test\TestSuite\PluginTestTool;
use Cake\Core\Configure;

/**
 * McpToolRegistryTest
 */
class McpToolRegistryTest extends BcTestCase
{

    use McpTestTrait;

    /**
     * 変更前の設定
     * @var array
     */
    private array $config = [];

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->config = Configure::read('BcMcp');
        PluginTestTool::$names = ['myPluginGetItems'];
        PluginTestTool::$afterRegister = null;
        Configure::write('BcMcp.availableServers.MyPlugin', PluginTestTool::class);
    }

    /**
     * Tear down
     */
    public function tearDown(): void
    {
        Configure::write('BcMcp', $this->config);
        parent::tearDown();
    }

    /**
     * ツールの一覧の名前を取得する
     *
     * @return array<string>
     */
    private function listNames(): array
    {
        $response = $this->callMcp(
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => ['_meta' => $this->modernMeta()]],
            ['MCP-Protocol-Version' => '2026-07-28', 'Mcp-Method' => 'tools/list']
        );
        return array_column($response['result']['tools'], 'name');
    }

    /**
     * test プラグインが設定に追加したツールを、一覧に出して実行できる
     */
    public function testPluginTool()
    {
        $names = $this->listNames();
        $this->assertContains('myPluginGetItems', $names);
        $this->assertContains('getBlogPosts', $names);

        [$result, $isError] = $this->callMcpTool('myPluginGetItems', ['keyword' => 'a']);
        $this->assertFalse($isError);
        $this->assertSame(['plugin' => 'a'], $result);

        $registry = new McpToolRegistry();
        $this->assertSame('MyPlugin', $registry->getServerName('myPluginGetItems'));
        $this->assertSame(PluginTestTool::class, $registry->getToolClass('myPluginGetItems'));
        $this->assertNull($registry->getServerName('notExists'));
        $this->assertNull($registry->getToolClass('notExists'));
        $this->assertSame([], $registry->getProblems());
    }

    /**
     * test 標準のツールと同じ名前は、設定の順番に関係なく標準のツールを使う
     */
    public function testSameNameAsStandardTool()
    {
        PluginTestTool::$names = ['getBlogPosts', 'myPluginGetItems'];
        Configure::write('BcMcp.availableServers', ['MyPlugin' => PluginTestTool::class, 'BcBlog' => BcBlogServer::class]);

        $this->assertCount(1, array_keys($this->listNames(), 'getBlogPosts'));
        $registry = new McpToolRegistry();
        $this->assertSame(BlogPostsTool::class, $registry->getToolClass('getBlogPosts'));
        // 重複していないツールは使える
        $this->assertSame(PluginTestTool::class, $registry->getToolClass('myPluginGetItems'));
        $this->assertCount(1, $registry->getProblems());
        $this->assertStringContainsString('getBlogPosts', $registry->getProblems()[0]['message']);
        // 権限も標準のツールのもので判定する
        $this->assertSame(
            ['GET' => '/baser/api/admin/bc-blog/blog_posts/index.json'],
            (new PermissionManager())->getPermissionUrl('getBlogPosts', [])
        );
    }

    /**
     * test 権限の判定は、ほかのプラグインの定義に影響されない
     */
    public function testPermissionIsNotAffectedByOtherPlugin()
    {
        // PluginTestTool は、どのツール名でも固定ページの一覧の URL を返す
        Configure::write('BcMcp.availableServers', ['MyPlugin' => PluginTestTool::class, 'BcBlog' => BcBlogServer::class]);
        $permissionManager = new PermissionManager();
        $this->assertSame(
            ['POST' => '/baser/api/admin/bc-blog/blog_posts/delete/1.json'],
            $permissionManager->getPermissionUrl('deleteBlogPost', ['id' => 1])
        );
        $this->assertFalse($permissionManager->getPermissionUrl('notExists', []));
    }

    /**
     * test ツールの読み込みに失敗したプラグインだけを外す
     *
     * @dataProvider brokenPluginDataProvider
     */
    public function testBrokenPlugin(string $serverClass, array $names, ?\Closure $afterRegister)
    {
        PluginTestTool::$names = $names;
        PluginTestTool::$afterRegister = $afterRegister;
        Configure::write('BcMcp.availableServers.MyPlugin', $serverClass);

        $listed = $this->listNames();
        $this->assertContains('getBlogPosts', $listed);
        // 途中まで登録したツールも公開しない
        $this->assertNotContains('myPluginGetItems', $listed);
        $this->assertFalse((new PermissionManager())->getPermissionUrl('myPluginGetItems', []));

        $problems = (new McpToolRegistry())->getProblems();
        $this->assertCount(1, $problems);
        $this->assertStringContainsString('MyPlugin', $problems[0]['message']);
        $this->assertInstanceOf(\Throwable::class, $problems[0]['exception']);
    }

    public static function brokenPluginDataProvider(): array
    {
        $withoutPermission = new class {
            public static function getToolClasses(): array
            {
                return [PluginTestTool::class, self::class];
            }
        };
        return [
            'クラスがない' => ['MyPlugin\\Mcp\\NotExists', [], null],
            '登録の途中でエラー' => [PluginTestTool::class, ['myPluginGetItems'], fn() => throw new \Error('test')],
            '使えない文字のツール名' => [PluginTestTool::class, ['myPluginGetItems', 'my plugin'], null],
            '権限の定義がない' => [$withoutPermission::class, ['myPluginGetItems'], null],
        ];
    }

    /**
     * test 権限を判定できないリソースとプロンプトは公開しない
     */
    public function testResourceIsNotPublished()
    {
        PluginTestTool::$afterRegister = fn($server) => $server->resource(uri: 'my-plugin://secret', name: 'secret', callback: fn() => 'secret');
        $response = $this->callMcp(
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'resources/read', 'params' => ['uri' => 'my-plugin://secret', '_meta' => $this->modernMeta()]],
            ['MCP-Protocol-Version' => '2026-07-28', 'Mcp-Method' => 'resources/read', 'Mcp-Name' => 'my-plugin://secret']
        );
        $this->assertArrayHasKey('error', $response);
        $this->assertContains('myPluginGetItems', $this->listNames());
    }

    /**
     * test disabledServers に書いたプラグインのツールは公開しない
     */
    public function testDisabledServers()
    {
        Configure::write('BcMcp.disabledServers', ['MyPlugin']);
        $names = $this->listNames();
        $this->assertNotContains('myPluginGetItems', $names);
        $this->assertContains('getBlogPosts', $names);
        $this->assertFalse((new PermissionManager())->getPermissionUrl('myPluginGetItems', []));
    }

}
