<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.4.3
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcBurgerEditor\Test\TestCase\Addon;

use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\View\BcAdminAppView;
use BcBurgerEditor\Lib\BurgerEditorUtil;
use BcBurgerEditor\View\Helper\BurgerEditorHelper;
use Cake\Core\Plugin;
use Cake\Routing\Router;
use Cake\View\View;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * サードパーティのプラグインが提供する Addon（BurgerAddon フォルダ）が、エディタで使えることを確認する
 */
class ThirdPartyAddonTest extends BcTestCase
{

    use ScenarioAwareTrait;
    use ThirdPartyAddonTrait;

    /**
     * tearDown
     */
    public function tearDown(): void
    {
        $this->removeAddonPlugin();
        parent::tearDown();
    }

    /**
     * Addon を持つテスト用プラグインを読み込んだ状態で、BurgerEditor のヘルパーを作成する
     *
     * @param array $files
     * @return BurgerEditorHelper
     */
    private function createHelper(array $files): BurgerEditorHelper
    {
        $this->createAddonPlugin($files);
        Router::setRequest($this->getRequest('/'));
        return new BurgerEditorHelper(new View());
    }

    /**
     * test getAddonPath
     *
     * 本体の Addon の後に、外部プラグインの BurgerAddon が加わる
     */
    public function test_getAddonPath()
    {
        $dir = $this->createAddonPlugin($this->standardAddonFiles());
        // 既定の設定（setting.php）が読み込まれたうえで、Addon を提供するプラグインだけが指定されている
        $this->assertNotNull(\Cake\Core\Configure::read('Bge.fileShare'));

        $this->assertSame([
            Plugin::path('BcBurgerEditor') . 'Addon' . DS,
            $dir . 'BurgerAddon' . DS,
        ], BurgerEditorUtil::getAddonPath());
    }

    /**
     * test getAddonPath
     *
     * BurgerAddon フォルダが無いプラグインは対象にならない
     */
    public function test_getAddonPath_withoutBurgerAddonDir()
    {
        $this->createAddonPlugin(['README.md' => 'no addon']);

        $this->assertSame([Plugin::path('BcBurgerEditor') . 'Addon' . DS], BurgerEditorUtil::getAddonPath());
    }

    /**
     * test getTypePath / getBlockPath
     *
     * 外部プラグインのタイプとブロックのパスを取得できる
     */
    public function test_getTypePath_getBlockPath()
    {
        $dir = $this->createAddonPlugin($this->standardAddonFiles());

        $this->assertSame($dir . 'BurgerAddon' . DS . 'type' . DS . 'my-type' . DS, BurgerEditorUtil::getTypePath('my-type'));
        $this->assertSame($dir . 'BurgerAddon' . DS . 'block' . DS . 'my-block' . DS, BurgerEditorUtil::getBlockPath('my-block'));
        $this->assertFalse(BurgerEditorUtil::getTypePath('not-exists'));
        $this->assertFalse(BurgerEditorUtil::getBlockPath('not-exists'));
    }

    /**
     * test getTypePath / getBlockPath
     *
     * 本体と同じ名前のタイプ・ブロックがある場合は、本体のものが優先される
     */
    public function test_getTypePath_getBlockPath_corePriority()
    {
        $this->createAddonPlugin([
            'BurgerAddon/type/image/value.php' => 'third-party image',
            'BurgerAddon/block/hr/index.php' => 'third-party hr',
        ]);

        $this->assertSame(Plugin::path('BcBurgerEditor') . 'Addon' . DS . 'type' . DS . 'image' . DS, BurgerEditorUtil::getTypePath('image'));
        $this->assertSame(Plugin::path('BcBurgerEditor') . 'Addon' . DS . 'block' . DS . 'hr' . DS, BurgerEditorUtil::getBlockPath('hr'));
    }

    /**
     * test typeVersionList / getBgeConfig
     *
     * 外部プラグインのタイプが、バージョンとテンプレートとともに、エディタへ渡す設定に含まれる
     */
    public function test_getBgeConfig_includesThirdPartyType()
    {
        $helper = $this->createHelper($this->standardAddonFiles());

        $types = $helper->getBgeConfig()['types'];

        $this->assertArrayHasKey('my-type', $types);
        $this->assertSame('1.2.3', $types['my-type']['version']);
        $this->assertStringContainsString('my-type-value', $types['my-type']['tmpl']);
        // 本体のタイプも引き続き含まれる
        $this->assertArrayHasKey('image', $types);
    }

    /**
     * test type
     *
     * 外部プラグインのタイプを出力できる
     */
    public function test_type()
    {
        $helper = $this->createHelper($this->standardAddonFiles());

        ob_start();
        $result = $helper->type('my-type');
        $output = ob_get_clean();

        $this->assertNotFalse($result);
        $this->assertStringContainsString('data-bgt="my-type"', $output);
        $this->assertStringContainsString('data-bgt-ver="1.2.3"', $output);
        $this->assertStringContainsString('my-type-value', $output);
    }

    /**
     * Addon を持つテスト用プラグインを読み込んだ状態で、管理画面のエディタ全体（editor()）を出力する
     *
     * @param array $files
     * @return string editor() の戻り値
     */
    private function renderEditor(array $files): string
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->createAddonPlugin($files);
        $request = $this->getRequest('/baser/admin/baser-core/pages/edit/1');
        Router::setRequest($request);
        $view = new BcAdminAppView($request);
        $view->setPlugin('BaserCore');
        $helper = new BurgerEditorHelper($view);

        ob_start();
        try {
            return $helper->editor('contents');
        } finally {
            ob_end_clean();
        }
    }

    /**
     * test editor
     *
     * 外部プラグインのブロックが、編集領域に読み込まれ、「要素を追加」のパネルにカテゴリ・ラベル・画像（svg）とともに並ぶ
     */
    public function test_editor_withThirdPartyBlock()
    {
        $result = $this->renderEditor($this->standardAddonFiles());

        // ブロックの読み込み（data-bgb）
        $this->assertStringContainsString('data-bgb="my-block"', $result);
        // パネル: 外部のカテゴリ・ラベル・svg
        $this->assertStringContainsString('<dt>外部カテゴリ</dt>', $result);
        $this->assertStringContainsString('<li data-bge-block="my-block">', $result);
        $this->assertStringContainsString('外部ブロック', $result);
        $this->assertStringContainsString('id="my-block-svg"', $result);
        // 本体のブロックも引き続き並ぶ
        $this->assertStringContainsString('<li data-bge-block="title">', $result);
    }

    /**
     * test editor
     *
     * 外部プラグインのタイプの入力欄（input.php）と初期化（init.php）が出力される
     */
    public function test_editor_withThirdPartyType()
    {
        $result = $this->renderEditor($this->standardAddonFiles());

        $this->assertStringContainsString('<div class="Typemy-type"><input type="text" name="my_type_input" class="my-type-input"></div>', $result);
        $this->assertStringContainsString('<div class="Initmy-type"><script>/* my-type-init */</script></div>', $result);
    }

}
