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

namespace BcBurgerEditor\Test\TestCase\View\Helper;

use BaserCore\Test\Factory\ContentFactory;
use BaserCore\Test\Factory\SiteFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\View\BcAdminAppView;
use BcBurgerEditor\Lib\BurgerEditorUtil;
use BcBurgerEditor\View\Helper\BurgerEditorHelper;
use Cake\Routing\Router;
use Cake\View\View;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * BurgerEditorHelperTest
 */
class BurgerEditorHelperTest extends BcTestCase
{

    use ScenarioAwareTrait;

    /**
     * @var BurgerEditorHelper
     */
    public $BurgerEditor;

    /**
     * setUp
     */
    public function setUp(): void
    {
        parent::setUp();
        // 設定内の API URL 生成にプラグインのルートが必要となるため読み込む
        $this->loadPlugins(['BcBurgerEditor' => ['routes' => true]]);
        // テーマ判定がリクエストを参照するためセットする
        Router::setRequest($this->getRequest('/'));
        $this->BurgerEditor = new BurgerEditorHelper(new View());
    }

    /**
     * tearDown
     */
    public function tearDown(): void
    {
        unset($this->BurgerEditor);
        parent::tearDown();
    }

    /**
     * test getBgeConfig
     *
     * エディタへ渡す設定が組み立てられる
     */
    public function test_getBgeConfig()
    {
        $result = $this->BurgerEditor->getBgeConfig();

        $this->assertArrayHasKey('api', $result);
        $this->assertStringContainsString('img_list', $result['api']['imgList']);
        $this->assertStringContainsString('file_upload', $result['api']['fileUpload']);
        $this->assertArrayHasKey('utility', $result);
        $this->assertArrayHasKey('types', $result);
        // Addon のタイプが列挙される
        $this->assertArrayHasKey('image', $result['types']);
        $this->assertArrayHasKey('version', $result['types']['image']);
    }

    /**
     * test getBgeConfig
     *
     * 状態がインスタンスごとに独立している
     */
    public function test_getBgeConfig_isNotShared()
    {
        ob_start();
        $this->BurgerEditor->type('image');
        ob_end_clean();

        $other = new BurgerEditorHelper(new View());

        // 別インスタンスで読み込んだタイプは引き継がれない
        $this->assertSame(['image'], $this->getPrivateProperty($this->BurgerEditor, 'useType'));
        $this->assertSame([], $this->getPrivateProperty($other, 'useType'));
    }

    /**
     * test type
     *
     * タイプが出力され、利用済みとして記録される
     */
    public function test_type()
    {
        ob_start();
        $this->BurgerEditor->type('image');
        $result = ob_get_clean();

        $this->assertStringContainsString('data-bgt="image"', $result);
        $this->assertStringContainsString('bgt-image-container', $result);

        // 記録されたタイプが初期化処理の出力対象となる
        ob_start();
        $this->BurgerEditor->initArea();
        $initResult = ob_get_clean();
        $this->assertStringContainsString('Initimage', $initResult);
    }

    /**
     * test type
     *
     * 存在しないタイプは false を返す
     */
    public function test_type_withMissingType()
    {
        ob_start();
        $result = $this->BurgerEditor->type('not-exists-type');
        ob_end_clean();
        $this->assertFalse($result);
    }

    /**
     * test inputArea
     *
     * 読み込んだタイプの入力欄が出力される
     */
    public function test_inputArea()
    {
        ob_start();
        $this->BurgerEditor->type('image');
        ob_end_clean();

        ob_start();
        $this->BurgerEditor->inputArea();
        $result = ob_get_clean();

        $this->assertStringContainsString('Typeimage', $result);
    }

    /**
     * test defaultBlock
     *
     * ブロックが出力され、利用済みとして記録される
     */
    public function test_defaultBlock()
    {
        $blockPath = BurgerEditorUtil::getBlockPath('image2');

        ob_start();
        $this->BurgerEditor->defaultBlock([$blockPath]);
        $result = ob_get_clean();

        $this->assertStringContainsString('data-bgb="image2"', $result);
        $this->assertStringContainsString('class="bgb-image2"', $result);
        // ブロックが読み込んだタイプも記録される
        $this->assertStringContainsString('data-bgt="image"', $result);
    }

    /**
     * test panelArea
     *
     * 読み込んだブロックがパネルとして出力される
     */
    public function test_panelArea()
    {
        ob_start();
        $this->BurgerEditor->defaultBlock([BurgerEditorUtil::getBlockPath('image2')]);
        ob_end_clean();

        ob_start();
        $this->BurgerEditor->panelArea();
        $result = ob_get_clean();

        $this->assertStringContainsString('bg-block-selection', $result);
        $this->assertStringContainsString('data-bge-block="image2"', $result);
        // panel.svg はインラインで埋め込まれる
        $this->assertStringContainsString('<svg', $result);
    }

    /**
     * test panelArea
     *
     * 読み込んでいないブロックは出力されない
     */
    public function test_panelArea_withoutBlock()
    {
        ob_start();
        $this->BurgerEditor->type('image');
        ob_end_clean();

        ob_start();
        $this->BurgerEditor->panelArea();
        $result = ob_get_clean();

        $this->assertStringContainsString('bg-block-selection', $result);
        $this->assertStringNotContainsString('data-bge-block=', $result);
    }

    /**
     * test shouldLoadStyle
     *
     * 初期状態では読み込む
     */
    public function test_shouldLoadStyle_default()
    {
        $this->assertTrue($this->BurgerEditor->shouldLoadStyle());
    }

    /**
     * test preventLoadingStyle
     *
     * 呼び出すと読み込まなくなる
     */
    public function test_preventLoadingStyle()
    {
        $this->BurgerEditor->preventLoadingStyle();
        $this->assertFalse($this->BurgerEditor->shouldLoadStyle());
    }

    /**
     * test getThemeByContent
     *
     * 管理画面では、編集しているブログ記事のサイトのテーマを返す
     */
    public function test_getThemeByContent_adminBlogPostOfSubSite()
    {
        SiteFactory::make(['id' => 1, 'theme' => 'BcFront'])->persist();
        SiteFactory::make(['id' => 2, 'name' => 'sub', 'alias' => 'sub', 'theme' => 'BcColumn'])->persist();
        ContentFactory::make(['type' => 'BlogContent', 'plugin' => 'BcBlog', 'entity_id' => 5, 'site_id' => 2])->persist();
        Router::setRequest($this->getRequest('/baser/admin/bc-blog/blog_posts/edit/5/1'));
        $this->assertEquals('BcColumn', $this->execPrivateMethod($this->BurgerEditor, 'getThemeByContent'));
    }

    /**
     * test getThemeByContent
     *
     * 管理画面で編集しているコンテンツが見つからない場合は、これまでどおり currentSite のテーマを返す
     */
    public function test_getThemeByContent_adminFallbackToCurrentSite()
    {
        SiteFactory::make(['id' => 1, 'theme' => 'BcFront'])->persist();
        Router::setRequest($this->getRequest('/baser/admin/bc-blog/blog_posts/edit/99/1'));
        $this->assertEquals('BcFront', $this->execPrivateMethod($this->BurgerEditor, 'getThemeByContent'));
    }

    /**
     * test editor
     *
     * BurgerEditor 3.6.0 から、初期化・プレビューのモードの記録は、BurgerEditor を埋め込む側（ホスト）が行う。
     * プレビューのモードを記録する入力欄を出力し、baserCMS 側の組み込み用の JS を、
     * npm パッケージからコピーされる burger_editor.js より後に読み込むこと
     */
    public function test_editor_host()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $site = $this->getTableLocator()->get('BaserCore.Sites')->get(1);
        $request = $this->getRequest('/baser/admin/baser-core/pages/edit/1')->withAttribute('currentSite', $site);
        Router::setRequest($request);
        $view = new BcAdminAppView($request);
        $view->setPlugin('BaserCore');
        $helper = new BurgerEditorHelper($view);

        ob_start();
        $result = $helper->editor('contents');
        $echoed = ob_get_clean();

        // プレビューのモードの入力欄は、name を持たず（フォームの送信対象にならず）、本稿から始まる
        $this->assertSame(1, substr_count($result, 'id="ContentPreviewMode"'));
        $this->assertStringContainsString('<input type="hidden" id="ContentPreviewMode" value="publish">', $result);

        // 同じ画面で editor() をもう一度呼んでも、入力欄は重複しない
        ob_start();
        $second = $helper->editor('detail');
        ob_end_clean();
        $this->assertStringNotContainsString('id="ContentPreviewMode"', $second);

        $scripts = $echoed . $view->fetch('script');
        $editor = strpos($scripts, 'bc_burger_editor/js/admin/burger_editor.js');
        $host = strpos($scripts, 'bc_burger_editor/js/admin/bc_burger_editor.js');
        $this->assertNotFalse($editor);
        $this->assertNotFalse($host);
        $this->assertGreaterThan($editor, $host);
    }
}
