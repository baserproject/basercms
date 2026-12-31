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
use BcMcp\Mcp\BaserCore\ThemeCheckTool;
use BcMcp\Test\TestSuite\McpTestTrait;
use BcMcp\Test\TestSuite\ThemeToolTestTrait;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * ThemeCheckToolTest
 */
class ThemeCheckToolTest extends BcTestCase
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
     * test テーマのコードから、足りないものを見つける
     */
    public function testCheckThemeCode()
    {
        $this->writeThemeFile('templates/layout/default.php', "<?php\n// \$this->Commented->out();\n\$this->BcBaser->noSuchMethod();\n\$this->BcBaser->element('no_such_element');\n\$this->BcBaser->crumbsList();\n\$this->BcBaser->content();\n");
        [$result, $isError] = $this->callMcpTool('checkTheme', ['theme' => 'BcMcpTestTheme']);
        $this->assertFalse($isError, json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertFalse($result['ok']);
        $this->assertFalse($result['applied']);
        $this->assertSame(1, $result['checkedFiles']);
        $problems = json_encode($result['problems'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('noSuchMethod', $problems);
        $this->assertStringContainsString('no_such_element', $problems);
        $this->assertStringContainsString('templates/layout/default.php:3', $problems);
        $this->assertStringNotContainsString('Commented', $problems);
        $this->assertStringNotContainsString('crumbsList', $problems);
    }

    /**
     * test テーマが前提とするコンテンツとプラグインのうち、足りないものを返す
     */
    public function testCheckThemeRequirements()
    {
        $this->writeThemeFile('templates/layout/default.php', '<?php $this->BcBaser->content() ?>');
        [$result, $isError] = $this->callMcpTool('checkTheme', [
            'theme' => 'BcMcpTestTheme',
            'contents' => [['url' => '/about', 'type' => 'Page'], ['url' => '/works/', 'type' => 'ContentFolder'], ['url' => '/index', 'type' => 'BlogContent']],
            'plugins' => ['BaserCore', 'NoSuchPlugin'],
        ]);
        $this->assertFalse($isError, json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertFalse($result['ok']);
        $problems = array_column($result['problems'], null, 'name');
        $this->assertArrayNotHasKey('/about', $problems);
        $this->assertArrayNotHasKey('BaserCore', $problems);
        // コンテンツは AI が用意できるが、プラグインは人に頼む
        $this->assertSame('ai', $problems['/works']['fixBy']);
        $this->assertSame('human', $problems['NoSuchPlugin']['fixBy']);
        $this->assertArrayHasKey('/index', $problems);
    }

    /**
     * test テーマにないテンプレートを使うページを見つける
     */
    public function testCheckThemeTemplates()
    {
        $this->getTableLocator()->get('BaserCore.Contents')->updateAll(['layout_template' => 'no_such_layout'], ['id' => 3]);
        [$result] = $this->callMcpTool('checkTheme', ['theme' => 'BcMcpTestTheme']);
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('no_such_layout', json_encode($result['problems']));

        $this->assertToolError('テーマ「NoSuchTheme」はありません', 'checkTheme', ['theme' => 'NoSuchTheme']);
        $this->assertToolError('ID 999 のサイトはありません', 'checkTheme', ['siteId' => 999]);
    }

    /**
     * test システム管理グループだけが使える
     */
    public function testPermission()
    {
        $this->assertFalse(ThemeCheckTool::getPermissionUrl('other'));
        $this->assertAdminOnly('checkTheme', []);
    }

}
