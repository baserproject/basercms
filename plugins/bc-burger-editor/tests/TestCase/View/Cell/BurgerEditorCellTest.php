<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.4.0
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcBurgerEditor\Test\TestCase\View\Cell;

use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\View\BcAdminAppView;
use BcBurgerEditor\Lib\BurgerEditorUtil;
use BcBurgerEditor\View\Cell\BurgerEditorCell;
use BcBurgerEditor\View\Helper\BurgerEditorHelper;
use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Routing\Router;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * BurgerEditorCellTest
 */
class BurgerEditorCellTest extends BcTestCase
{

    use ScenarioAwareTrait;

    /**
     * テストが作成したフォルダ（外部プラグインの代わり）
     *
     * @var string|null
     */
    private ?string $tmpDir = null;

    /**
     * テスト前の Bge.enableAddonPlugin
     *
     * @var mixed
     */
    private mixed $originalAddonPlugins = null;

    /**
     * tearDown
     */
    public function tearDown(): void
    {
        if ($this->originalAddonPlugins !== null) {
            Configure::write('Bge.enableAddonPlugin', $this->originalAddonPlugins);
            $this->originalAddonPlugins = null;
        }
        if ($this->tmpDir && is_dir($this->tmpDir)) {
            $items = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->tmpDir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($items as $item) {
                $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }
            rmdir($this->tmpDir);
        }
        $this->tmpDir = null;
        parent::tearDown();
    }

    /**
     * test display
     *
     * 入力欄の ID と Addon のフォルダをテンプレートへ渡す
     */
    public function test_display()
    {
        $cell = new BurgerEditorCell($this->getRequest('/baser/admin'), new Response());
        $cell->display('contents', 'draft');

        $vars = $cell->viewBuilder()->getVars();
        $this->assertSame('contents', $vars['inputId']);
        $this->assertSame('draft', $vars['draftId']);
        $this->assertSame(BurgerEditorUtil::getAddonPath(), $vars['addonDir']);
    }

    /**
     * test display
     *
     * 外部プラグインがタイプだけを提供し、block フォルダが無い場合も、PHP の警告を出さずにエディタを出力できる
     */
    public function test_display_withAddonWithoutBlockDir()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->tmpDir = TMP . 'bge_test_addon_' . uniqid() . DS;
        mkdir($this->tmpDir . 'BurgerAddon' . DS . 'type' . DS . 'my-type', 0777, true);
        file_put_contents($this->tmpDir . 'BurgerAddon' . DS . 'type' . DS . 'my-type' . DS . 'value.php', '<span>my-type-value</span>');
        file_put_contents($this->tmpDir . 'BurgerAddon' . DS . 'type' . DS . 'my-type' . DS . 'input.php', '<input type="text" name="my_type_input">');
        $this->loadPlugins([
            'BcBurgerEditor' => ['routes' => true],
            'BgeTestAddon' => ['path' => $this->tmpDir, 'bootstrap' => false, 'routes' => false],
        ]);
        $this->originalAddonPlugins = Configure::read('Bge.enableAddonPlugin', []);
        Configure::write('Bge.enableAddonPlugin', ['BgeTestAddon']);
        $request = $this->getRequest('/baser/admin/baser-core/pages/edit/1');
        Router::setRequest($request);
        $view = new BcAdminAppView($request);
        $view->setPlugin('BaserCore');
        $helper = new BurgerEditorHelper($view);

        $warnings = [];
        set_error_handler(function(int $no, string $message) use (&$warnings) {
            $warnings[] = $message;
            return true;
        }, E_WARNING | E_NOTICE);
        ob_start();
        try {
            $result = $helper->editor('contents');
        } finally {
            ob_end_clean();
            restore_error_handler();
        }

        $this->assertSame([], $warnings);
        // 本体のブロックは、引き続き出力される
        $this->assertStringContainsString('data-bgb="title"', $result);
        $this->assertStringContainsString('<div class="Typemy-type">', $result);
    }

}
