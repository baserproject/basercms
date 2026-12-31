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

use BaserCore\TestSuite\BcTestCase;
use BcMcp\Mcp\BaserCore\PageDiagnosisTool;
use BcMcp\Test\TestSuite\McpTestTrait;
use BcMcp\Test\TestSuite\ThemeToolTestTrait;
use Cake\Core\Configure;
use Cake\Routing\Router;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * PageDiagnosisToolTest
 */
class PageDiagnosisToolTest extends BcTestCase
{

    use McpTestTrait;
    use ScenarioAwareTrait;
    use ThemeToolTestTrait;

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->setUpTheme();
    }

    /**
     * Tear down
     */
    public function tearDown(): void
    {
        $this->tearDownTheme();
        parent::tearDown();
    }

    /**
     * test テンプレート、CSS、警告、見つからないファイルを返す
     */
    public function testDiagnosePage()
    {
        $this->writeThemeFile('webroot/css/style.css', 'body {}');
        $this->writeThemeFile('templates/layout/default.php', '<!DOCTYPE html><html><head><title>テスト</title><?php $this->BcBaser->css("style") ?>'
            . '<link rel="stylesheet" href="https://example.com/a.css"><script src="/js/no_such.js"></script></head>'
            . '<body><h1>見出し</h1><?php $a = []; echo $a["missing_key"]; echo $a["missing_key"]; $this->BcBaser->content() ?></body></html>');
        $this->getTableLocator()->get('BaserCore.Sites')->updateAll(['theme' => 'BcMcpTestTheme'], ['id' => 1]);

        $request = $this->getRequest('/bc-mcp');
        Router::setRequest($request);
        $routes = Router::getRouteCollection();
        $debug = Configure::read('debug');
        [$result, $isError] = $this->callMcpTool('diagnosePage', ['url' => '/about']);
        $this->assertFalse($isError, json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertSame(200, $result['status'], json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertNull($result['exception']);
        $this->assertSame(['Page', '会社案内', '/about'], [$result['currentContent']['type'], $result['currentContent']['title'], $result['currentContent']['url']]);
        $this->assertArrayNotHasKey('currentContentNote', $result);
        $this->assertSame('BcMcpTestTheme', $result['theme']);
        $this->assertSame('テスト', $result['title']);
        $this->assertContains('h1: 見出し', $result['headings']);

        $templates = array_column($result['templates'], 'plugin', 'file');
        $this->assertSame('BcMcpTestTheme', $templates['plugins/BcMcpTestTheme/templates/layout/default.php'] ?? null);
        $this->assertCount(1, $result['phpErrors']);
        $this->assertStringContainsString('missing_key', $result['phpErrors'][0]['message']);
        $this->assertSame([2, 'plugins/BcMcpTestTheme/templates/layout/default.php:1'], [$result['phpErrors'][0]['count'], $result['phpErrors'][0]['file']]);
        $styles = array_column($result['styles'], null, 'url');
        $this->assertTrue($styles['https://example.com/a.css']['external']);
        $this->assertContains('BcMcpTestTheme', array_column($result['styles'], 'plugin'));
        $this->assertSame(['/js/no_such.js'], $result['missingFiles']);
        $this->assertArrayNotHasKey('html', $result);

        // 表示のために切り替えた状態は、元に戻る
        $this->assertSame($request, Router::getRequest());
        $this->assertSame($routes, Router::getRouteCollection());
        $this->assertSame($debug, Configure::read('debug'));
    }

    /**
     * test エラーになる画面を調べる
     */
    public function testDiagnosePageWithError()
    {
        [$result, $isError] = $this->callMcpTool('diagnosePage', ['url' => '/no_such_page', 'debug' => false, 'includeHtml' => true]);
        $this->assertFalse($isError, json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertSame(404, $result['status']);
        $this->assertNotEmpty($result['exception']['class']);
        $this->assertFalse($result['debug']);
        $this->assertStringContainsString('<html', $result['html']);
        // コンテンツ管理にない画面では、トップページが現在のコンテンツになる
        $this->assertSame('/index', $result['currentContent']['url']);
        $this->assertArrayHasKey('currentContentNote', $result);

        // テンプレートの中で起きた例外も、場所が分かる
        $this->writeThemeFile('templates/layout/default.php', "<?php\nthrow new \\RuntimeException('テンプレートのエラー');");
        $this->getTableLocator()->get('BaserCore.Sites')->updateAll(['theme' => 'BcMcpTestTheme'], ['id' => 1]);
        [$result] = $this->callMcpTool('diagnosePage', ['url' => '/about', 'debug' => true]);
        $this->assertSame(500, $result['status']);
        $this->assertSame('テンプレートのエラー', $result['exception']['message']);
        $this->assertSame('plugins/BcMcpTestTheme/templates/layout/default.php:2', $result['exception']['file']);
    }

    /**
     * test 公開ページ以外は調べられない
     *
     * @param string $url
     * @param string $expected 理由に含まれる言葉
     * @dataProvider invalidUrlDataProvider
     */
    public function testDiagnosePageWithInvalidUrl(string $url, string $expected)
    {
        $this->assertToolError($expected, 'diagnosePage', ['url' => $url]);
    }

    /**
     * testDiagnosePageWithInvalidUrl のデータ
     *
     * @return array
     */
    public static function invalidUrlDataProvider(): array
    {
        return [
            '管理画面' => ['/baser/admin/baser-core/users/index', '公開ページだけです'],
            '管理画面（エンコード）' => ['/%62aser/admin', '公開ページだけです'],
            '管理 API' => ['/baser/api/admin/baser-core/users/index.json', '公開ページだけです'],
            'MCP サーバー' => ['/bc-mcp', '公開ページだけです'],
            '別のサイト' => ['https://example.com/', 'このサイトのページだけ'],
            'スキームを省いた別のサイト' => ['//example.com/', '/ から指定してください'],
            '相対パス' => ['about', '/ から指定してください'],
            '空' => ['', '/ から指定してください'],
        ];
    }

    /**
     * test システム管理グループだけが使える
     */
    public function testPermission()
    {
        $this->assertFalse(PageDiagnosisTool::getPermissionUrl('other'));
        $this->assertAdminOnly('diagnosePage', ['url' => '/']);
    }

}
