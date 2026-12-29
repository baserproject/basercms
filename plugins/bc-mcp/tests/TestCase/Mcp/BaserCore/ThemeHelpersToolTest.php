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
use BcMcp\Mcp\BaserCore\ThemeHelpersTool;
use BcMcp\Test\TestSuite\McpTestTrait;
use BcMcp\Test\TestSuite\ThemeToolTestTrait;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * ThemeHelpersToolTest
 */
class ThemeHelpersToolTest extends BcTestCase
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
     * test 使えるヘルパーと、使えないヘルパーを見分ける
     */
    public function testGetThemeHelpers()
    {
        [$result, $isError] = $this->callMcpTool('getThemeHelpers', ['names' => [
            'BcBaser.crumbsList', 'BcBaser.crumbList', 'Html.link', 'NoSuch.method', 'Text',
        ]]);
        $this->assertFalse($isError, json_encode($result, JSON_UNESCAPED_UNICODE));
        $helpers = array_column($result['helpers'], null, 'name');
        $this->assertSame('available', $helpers['BcBaser.crumbsList']['status']);
        $this->assertSame('available', $helpers['Html.link']['status']);
        $this->assertSame('missing', $helpers['NoSuch.method']['status']);
        // 存在しないメソッドを呼んでもエラーにならないため、名前の間違いに気づけるようにする
        $this->assertSame('missing', $helpers['BcBaser.crumbList']['status']);
        $this->assertStringContainsString('crumbsList', json_encode($helpers['BcBaser.crumbList'], JSON_UNESCAPED_UNICODE));
    }

    /**
     * test テーマが持つヘルパーは、適用していないテーマのものも調べられる
     */
    public function testGetThemeHelpersOfTheme()
    {
        $this->writeThemeFile('src/View/Helper/BcMcpTestThemeHelper.php', "<?php\nnamespace BcMcpTestTheme\\View\\Helper;\nclass BcMcpTestThemeHelper extends \\Cake\\View\\Helper {\n    /**\n     * 住所を表示する\n     */\n    public function address(string \$zip): string { return \$zip; }\n}\n");
        [$result] = $this->callMcpTool('getThemeHelpers', ['names' => ['BcMcpTestTheme.address'], 'theme' => 'BcMcpTestTheme']);
        $this->assertStringContainsString('住所を表示する', json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertNotSame('missing', $result['helpers'][0]['status']);
        // 調べ終わったあとは、テーマを読み込んだままにしない
        $this->assertFalse(\Cake\Core\Plugin::isLoaded('BcMcpTestTheme'));
    }

    /**
     * test 言葉でヘルパーを探す
     */
    public function testSearch()
    {
        [$result, $isError] = $this->callMcpTool('getThemeHelpers', ['keyword' => 'パンくず', 'limit' => 1]);
        $this->assertFalse($isError);
        $this->assertCount(1, $result['found']);
        $this->assertGreaterThan(1, $result['pagination']['total']);

        $this->assertToolError('どちらかを指定してください', 'getThemeHelpers', []);
        $this->assertToolError('はありません', 'getThemeHelpers', ['names' => ['BcBaser'], 'theme' => '../config']);
    }

    /**
     * test システム管理グループだけが使える
     */
    public function testPermission()
    {
        $this->assertFalse(ThemeHelpersTool::getPermissionUrl('other'));
        $this->assertAdminOnly('getThemeHelpers', ['keyword' => 'パンくず']);
    }

}
