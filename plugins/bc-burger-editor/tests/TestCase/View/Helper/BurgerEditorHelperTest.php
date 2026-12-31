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
use BaserCore\Test\Factory\SiteConfigFactory;
use BaserCore\Test\Factory\SiteFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\View\BcAdminAppView;
use BcBurgerEditor\Lib\BurgerEditorUtil;
use BcBurgerEditor\View\Helper\BurgerEditorHelper;
use Cake\Core\Configure;
use Cake\Core\Plugin;
use Cake\ORM\Entity;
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
     * テスト中に一時的に作成したファイル
     * @var string[]
     */
    private array $tmpFiles = [];

    /**
     * テスト中に一時的に作成したフォルダ（外部プラグインの代わり）
     * @var string[]
     */
    private array $tmpDirs = [];

    /**
     * 1ピクセルの PNG 画像（base64）
     */
    private const PNG_1PX = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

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
        foreach ($this->tmpFiles as $file) {
            if (file_exists($file)) {
                unlink($file);
            }
        }
        foreach ($this->tmpDirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $items = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($items as $item) {
                $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }
            rmdir($dir);
        }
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
     * エディタテンプレートの URL は、プラグインが有効なときだけ渡す
     */
    public function test_getBgeConfig_editorTemplates()
    {
        $result = $this->BurgerEditor->getBgeConfig();
        $this->assertNull($result['api']['editorTemplates']);

        $this->loadPlugins(['BcEditorTemplate' => ['routes' => true]]);
        $result = (new BurgerEditorHelper(new View()))->getBgeConfig();
        $this->assertSame('/baser/admin/bc-editor-template/editor_templates/js', $result['api']['editorTemplates']);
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
     * パネルの画像に panel.png を使う外部プラグインのブロックも、パネルとして出力できる
     * （panel.svg と同じく、画像は URL で参照せず、HTML へ埋め込む）
     */
    public function test_panelArea_withPngPanel()
    {
        $dir = TMP . 'bge_test_addon_' . uniqid() . DS;
        $blockDir = $dir . 'BurgerAddon' . DS . 'block' . DS;
        mkdir($blockDir . 'my-png-block', 0777, true);
        $this->tmpDirs[] = $dir;
        file_put_contents($blockDir . 'my-png-block' . DS . 'index.php', '<p>my-png-block</p>');
        file_put_contents($blockDir . 'my-png-block' . DS . 'panel.png', base64_decode(self::PNG_1PX));
        file_put_contents($blockDir . 'category.php', "<?php \$bgCategory = ['外部カテゴリ' => ['my-png-block' => '外部PNGブロック']];");
        $this->loadPlugins([
            'BcBurgerEditor' => ['routes' => true],
            'BgeTestAddon' => ['path' => $dir, 'bootstrap' => false, 'routes' => false],
        ]);
        Configure::write('Bge.enableAddonPlugin', ['BgeTestAddon']);

        ob_start();
        $this->BurgerEditor->defaultBlock([BurgerEditorUtil::getBlockPath('my-png-block')]);
        ob_end_clean();

        ob_start();
        $this->BurgerEditor->panelArea();
        $result = ob_get_clean();

        $this->assertStringContainsString('<li data-bge-block="my-png-block">', $result);
        $this->assertStringContainsString('外部PNGブロック', $result);
        // PNG は URL で参照せず、data URI として埋め込まれる（配置場所・ベース URL・コントローラーの影響を受けない）
        $this->assertStringContainsString("background-image: url('data:image/png;base64," . self::PNG_1PX . "');", $result);
        $this->assertStringNotContainsString('/panel/my-png-block.png', $result);
    }

    /**
     * test panelArea
     *
     * panel.png が読み込めない（ファイルではない）場合は、画像を埋め込まず、「画像無し」を出力する
     */
    public function test_panelArea_withUnreadablePngPanel()
    {
        $dir = TMP . 'bge_test_addon_' . uniqid() . DS;
        $blockDir = $dir . 'BurgerAddon' . DS . 'block' . DS;
        // panel.png という名前のフォルダを作る
        mkdir($blockDir . 'my-png-block' . DS . 'panel.png', 0777, true);
        $this->tmpDirs[] = $dir;
        file_put_contents($blockDir . 'my-png-block' . DS . 'index.php', '<p>my-png-block</p>');
        file_put_contents($blockDir . 'category.php', "<?php \$bgCategory = ['外部カテゴリ' => ['my-png-block' => '外部PNGブロック']];");
        $this->loadPlugins([
            'BcBurgerEditor' => ['routes' => true],
            'BgeTestAddon' => ['path' => $dir, 'bootstrap' => false, 'routes' => false],
        ]);
        Configure::write('Bge.enableAddonPlugin', ['BgeTestAddon']);

        ob_start();
        $this->BurgerEditor->defaultBlock([BurgerEditorUtil::getBlockPath('my-png-block')]);
        ob_end_clean();

        ob_start();
        $this->BurgerEditor->panelArea();
        $result = ob_get_clean();

        $this->assertStringContainsString('外部PNGブロック（画像無し）', $result);
        $this->assertStringNotContainsString('data:image/png', $result);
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
     * 管理画面では、編集しているカスタムエントリーのサイトのテーマを返す
     *
     * カスタムエントリーの編集画面は、管理画面で選択中のサイト（currentSite）を更新せず、
     * 紐付くカスタムコンテンツを currentContent としてリクエストに設定する。
     */
    public function test_getThemeByContent_adminCustomEntryOfSubSite()
    {
        SiteFactory::make(['id' => 1, 'theme' => 'BcFront'])->persist();
        SiteFactory::make(['id' => 2, 'name' => 'sub', 'alias' => 'sub', 'theme' => 'BcColumn'])->persist();
        $content = ContentFactory::make(['type' => 'CustomContent', 'plugin' => 'BcCustomContent', 'entity_id' => 5, 'site_id' => 2])->persist();
        $site = $this->getTableLocator()->get('BaserCore.Sites')->get(1);
        $request = $this->getRequest('/baser/admin/bc-custom-content/custom_entries/edit/3/1')
            ->withAttribute('currentSite', $site)
            ->withAttribute('currentContent', $content);
        // Router のリクエストには currentContent が無く、View が持つリクエストにだけ設定されている状態にする
        Router::setRequest($this->getRequest('/baser/admin/bc-custom-content/custom_entries/edit/3/1')->withAttribute('currentSite', $site));
        $this->assertEquals('BcFront', $this->execPrivateMethod($this->BurgerEditor, 'getThemeByContent'));
        $this->assertEquals('BcColumn', $this->execPrivateMethod($this->BurgerEditor, 'getThemeByContent', [$request]));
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
     * テスト用のファイルを一時的に作成する
     *
     * 利用者が独自に設置するファイルのため、既に存在する場合は上書きせずテストをスキップする
     *
     * @param string $path
     * @param string $content
     * @return void
     */
    private function createTmpFile(string $path, string $content = ''): void
    {
        if (file_exists($path)) {
            $this->markTestSkipped($path . ' が既に存在するため検証できません');
        }
        file_put_contents($path, $content);
        $this->tmpFiles[] = $path;
        // 致命的なエラーなどで tearDown が実行されなかった場合も、ソースのディレクトリに残さないよう削除する
        register_shutdown_function(static function () use ($path) {
            if (file_exists($path)) {
                unlink($path);
            }
        });
    }

    /**
     * 管理画面のリクエストと View で BurgerEditor ヘルパーを作り直す
     *
     * @param string|null $theme 現在のサイトのテーマ（null の場合は変更しない）
     * @param string $base サブディレクトリに設置している場合のパス（例: /cms）
     * @return BurgerEditorHelper
     */
    private function createAdminHelper(?string $theme = null, string $base = ''): BurgerEditorHelper
    {
        $site = $this->getTableLocator()->get('BaserCore.Sites')->get(1);
        if ($theme !== null) {
            $site->theme = $theme;
        }
        $config = $base === '' ? [] : ['base' => $base, 'webroot' => $base . '/'];
        $request = $this->getRequest('/baser/admin/baser-core/pages/edit/1', [], 'GET', $config)->withAttribute('currentSite', $site);
        Router::setRequest($request);
        $view = new BcAdminAppView($request);
        $view->setPlugin('BaserCore');
        return new BurgerEditorHelper($view);
    }

    /**
     * editor() の出力から、エディタへ渡す設定（bge-config）を取り出す
     *
     * @param string $html
     * @return array
     */
    private function extractBgeConfig(string $html): array
    {
        $this->assertSame(1, preg_match('#<script id="bge-config" type="application/json">(.*?)</script>#s', $html, $matches));
        return json_decode($matches[1], true);
    }

    /**
     * test editor
     *
     * 本稿の入力欄、エディタへ渡す設定、編集領域を出力し、必要な CSS・JS を読み込む
     */
    public function test_editor()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $helper = $this->createAdminHelper();

        ob_start();
        $result = $helper->editor('contents');
        $echoed = ob_get_clean();

        $this->assertMatchesRegularExpression('#<input type="hidden" name="contents" id="contents"#', $result);
        $this->assertStringContainsString('<div id="ValueArea" class="bge-view-value bge_content bge-contents"></div>', $result);
        // 下書きを指定しない場合は下書き用の UI を出力しない
        $this->assertStringNotContainsString('draft-btn', $result);
        $this->assertStringNotContainsString('DraftArea', $result);

        $config = $this->extractBgeConfig($result);
        $this->assertSame('contents', $config['utility']['mainFieldId']);
        $this->assertNull($config['utility']['draftFieldId']);
        $this->assertArrayHasKey('api', $config);
        $this->assertArrayHasKey('types', $config);

        $view = $helper->getView();
        $css = $view->fetch('css');
        $this->assertStringContainsString('bc_burger_editor/css/admin/burger_editor.css', $css);
        // baserCMS 側の調整用 CSS は、npm パッケージの CSS より後に読み込む
        $this->assertGreaterThan(
            strpos($css, 'bc_burger_editor/css/admin/burger_editor.css'),
            strpos($css, 'bc_burger_editor/css/admin/bc_burger_editor.css')
        );
        $this->assertStringContainsString('bc_burger_editor/css/bge_style_default.css', $css);
        $this->assertStringContainsString('bc_burger_editor/css/bge_style.css', $css);
        // JS は script ブロックへ追加せず、editor() を呼び出した位置にその場で出力する
        $ckeditorPos = strpos($echoed, 'vendor/ckeditor/ckeditor.js');
        $adapterPos = strpos($echoed, 'vendor/ckeditor/adapters/jquery.js');
        $burgerEditorPos = strpos($echoed, 'bc_burger_editor/js/admin/burger_editor.js');
        $this->assertNotFalse($ckeditorPos);
        $this->assertGreaterThan($ckeditorPos, $adapterPos);
        $this->assertGreaterThan($adapterPos, $burgerEditorPos);
        // BurgerEditor 3.6.0 から、初期化・CSRF トークン・保存・プレビューは、ホストが行う。
        // baserCMS 側の組み込み用の JS は、npm パッケージからコピーされる burger_editor.js より後に読み込む
        $hostPos = strpos($echoed, 'bc_burger_editor/js/admin/bc_burger_editor.js');
        $this->assertNotFalse($hostPos);
        $this->assertGreaterThan($burgerEditorPos, $hostPos);
        // プレビューのモードを記録する入力欄は、name を持たず（フォームの送信対象にならず）、本稿から始まる
        $this->assertSame(1, substr_count($result, 'id="ContentPreviewMode"'));
        $this->assertStringContainsString('<input type="hidden" id="ContentPreviewMode" value="publish">', $result);
        // 同じ画面で editor() をもう一度呼んでも、入力欄は重複しない
        ob_start();
        $second = $helper->editor('detail');
        ob_end_clean();
        $this->assertStringNotContainsString('id="ContentPreviewMode"', $second);
        $this->assertStringNotContainsString('bc_burger_editor/js/admin/burger_editor.js', $view->fetch('script'));
    }

    /**
     * test editor
     *
     * 下書きの入力欄を指定すると、下書き用の UI と入力欄を出力する
     */
    public function test_editor_withDraftField()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $helper = $this->createAdminHelper();

        ob_start();
        $result = $helper->editor('contents', ['editorDraftField' => 'draft', 'editorUseDraft' => true]);
        ob_end_clean();

        $this->assertStringContainsString('<div class="draft-btn clearfix">', $result);
        $this->assertStringContainsString('CbeSoukouBtn', $result);
        $this->assertMatchesRegularExpression('#<input type="hidden" name="draft" id="draft"#', $result);
        $this->assertStringContainsString('id="DraftArea"', $result);
        $this->assertSame('draft', $this->extractBgeConfig($result)['utility']['draftFieldId']);
    }

    /**
     * test editor
     *
     * 下書きを利用しない設定の場合は、下書き用の UI を非表示で出力する
     */
    public function test_editor_withDraftFieldNotUsed()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $helper = $this->createAdminHelper();

        ob_start();
        $result = $helper->editor('contents', ['editorDraftField' => 'draft', 'editorUseDraft' => false]);
        ob_end_clean();

        $this->assertStringContainsString('<div class="draft-btn clearfix"style="display:none">', $result);
        $this->assertMatchesRegularExpression('#<input type="hidden" name="draft" id="draft"#', $result);
    }

    /**
     * test editor
     *
     * Bge の設定をエディタへ渡す（エディタ側は setting.publishTimer などで UI を切り替える）
     */
    public function test_editor_passesBgeSetting()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        Configure::write('Bge.publishTimer', true);
        $helper = $this->createAdminHelper();

        ob_start();
        $config = $this->extractBgeConfig($helper->editor('contents'));
        ob_end_clean();

        $this->assertTrue($config['setting']['publishTimer']);
        $this->assertSame(Configure::read('Bge.wrapperClass'), $config['setting']['wrapperClass']);
    }

    /**
     * test editor
     *
     * 利用しているタイプの load.php を読み込む
     */
    public function test_editor_loadsTypeLoadFiles()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $helper = $this->createAdminHelper();

        ob_start();
        $result = $helper->editor('contents');
        ob_end_clean();

        // image タイプの load.php で読み込むスクリプトは、エディタの HTML に含めて返す
        $this->assertStringContainsString('bc_burger_editor/js/vendor/jquery.upload-1.0.0.min.js', $result);
    }

    /**
     * test editor
     *
     * Google Maps API キーが設定されている場合、google-maps タイプの load.php は
     * API の script を script ブロックへ追加せず、エディタの HTML に含めて返す
     */
    public function test_editor_loadsGoogleMapsApi()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        SiteConfigFactory::make(['name' => 'google_maps_api_key', 'value' => 'test-api-key'])->persist();
        $helper = $this->createAdminHelper();

        ob_start();
        $result = $helper->editor('contents');
        ob_end_clean();

        $this->assertStringContainsString('//maps.google.com/maps/api/js?key=test-api-key', $result);
        $this->assertStringNotContainsString('maps.google.com', $helper->getView()->fetch('script'));
    }

    /**
     * test getCSSList
     *
     * テーマにも webroot/css にも bge_style.css が無い場合は、プラグイン標準のものだけを返す
     */
    public function test_getCSSList_fromPlugin()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->createAdminHelper('BcPluginSample');

        $this->assertSame(['/bc_burger_editor/css/bge_style.css'], BurgerEditorHelper::getCSSList());
    }

    /**
     * test getEditorCSSList
     *
     * サブディレクトリに設置している場合は、URL に設置先のパスを付与する
     * （CKEditor へそのまま渡され、ブラウザが直接取得するため）
     */
    public function test_getEditorCSSList_inSubdirectory()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->createAdminHelper('BcPluginSample', '/cms');

        $this->assertSame(['/cms/bc_burger_editor/css/bge_style.css'], BurgerEditorHelper::getEditorCSSList());
    }

    /**
     * test getBgeConfig
     *
     * サブディレクトリに設置している場合は、エディタへ渡す CSS の URL に設置先のパスを付与する
     */
    public function test_getBgeConfig_cssListInSubdirectory()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $helper = $this->createAdminHelper('BcPluginSample', '/cms');

        $config = $helper->getBgeConfig();
        $this->assertSame(['/cms/bc_burger_editor/css/bge_style.css'], $config['utility']['cssList']);
    }

    /**
     * test getEditorCSSList
     *
     * サブディレクトリに設置している場合は、テーマの CSS の URL にも設置先のパスを付与する
     */
    public function test_getEditorCSSList_fromThemeInSubdirectory()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadPlugins(['BcColumn']);
        $this->createTmpFile(Plugin::path('BcColumn') . 'webroot' . DS . 'css' . DS . 'ckeditor.css');
        $this->createAdminHelper('BcColumn', '/cms');

        $this->assertSame(
            ['/cms/bc_column/css/ckeditor.css', '/cms/bc_column/css/bge_style.css'],
            BurgerEditorHelper::getEditorCSSList()
        );
    }

    /**
     * test getEditorCSSList
     *
     * 編集しているコンテンツが View のリクエストにだけある場合（カスタムエントリーの編集画面）も、
     * そのコンテンツのサイトのテーマの CSS を、設置先のパスを付けて返す
     */
    public function test_getEditorCSSList_withRequestOfSubSiteInSubdirectory()
    {
        SiteFactory::make(['id' => 1, 'theme' => 'BcFront'])->persist();
        SiteFactory::make(['id' => 2, 'name' => 'sub', 'alias' => 'sub', 'theme' => 'BcColumn'])->persist();
        $content = ContentFactory::make(['type' => 'CustomContent', 'plugin' => 'BcCustomContent', 'entity_id' => 5, 'site_id' => 2])->persist();
        $this->loadPlugins(['BcFront', 'BcColumn']);
        $site = $this->getTableLocator()->get('BaserCore.Sites')->get(1);
        $url = '/baser/admin/bc-custom-content/custom_entries/edit/3/1';
        $config = ['base' => '/cms', 'webroot' => '/cms/'];
        // Router のリクエストには currentContent が無く、View が持つリクエストにだけ設定されている状態にする
        Router::setRequest($this->getRequest($url, [], 'GET', $config)->withAttribute('currentSite', $site));
        $request = $this->getRequest($url, [], 'GET', $config)
            ->withAttribute('currentSite', $site)
            ->withAttribute('currentContent', $content);

        $this->assertSame(['/cms/bc_front/css/bge_style.css'], BurgerEditorHelper::getEditorCSSList());
        $this->assertSame(['/cms/bc_column/css/bge_style.css'], BurgerEditorHelper::getEditorCSSList($request));
    }

    /**
     * test getCSSList
     *
     * テーマに bge_style.css がある場合は、テーマのものを返す
     */
    public function test_getCSSList_fromTheme()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadPlugins(['BcColumn']);
        $this->createAdminHelper('BcColumn');

        $this->assertSame(['/bc_column/css/bge_style.css'], BurgerEditorHelper::getCSSList());
    }

    /**
     * test getCSSList
     *
     * テーマに無く webroot/css にある場合は、webroot/css の bge_style.css を返す
     */
    public function test_getCSSList_fromWebroot()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->createTmpFile(WWW_ROOT . 'css' . DS . 'bge_style.css');
        $this->createAdminHelper('BcPluginSample');

        $this->assertSame([Configure::read('BcEnv.siteUrl') . 'css/bge_style.css'], BurgerEditorHelper::getCSSList());
    }

    /**
     * test getCSSList
     *
     * ckeditor.css は、テーマにあればテーマのものを先頭に追加する
     */
    public function test_getCSSList_ckeditorCssFromTheme()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadPlugins(['BcColumn']);
        $this->createTmpFile(Plugin::path('BcColumn') . 'webroot' . DS . 'css' . DS . 'ckeditor.css');
        $this->createAdminHelper('BcColumn');

        $this->assertSame(
            ['/bc_column/css/ckeditor.css', '/bc_column/css/bge_style.css'],
            BurgerEditorHelper::getCSSList()
        );
    }

    /**
     * test getCSSList
     *
     * ckeditor.css がテーマに無く webroot/css にある場合は、webroot/css のものを先頭に追加する
     */
    public function test_getCSSList_ckeditorCssFromWebroot()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->createTmpFile(WWW_ROOT . 'css' . DS . 'ckeditor.css');
        $this->createAdminHelper('BcPluginSample');

        $this->assertSame(
            [Configure::read('BcEnv.siteUrl') . 'css/ckeditor.css', '/bc_burger_editor/css/bge_style.css'],
            BurgerEditorHelper::getCSSList()
        );
    }

    /**
     * test getCSSList
     *
     * Bge.enableStaticFileSuffix が有効な場合は、更新日時のサフィックスを付与する
     */
    public function test_getCSSList_withSuffix()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        Configure::write('Bge.enableStaticFileSuffix', true);
        Configure::write('Bge.staticFileSuffix', 'v1');
        $this->createAdminHelper('BcPluginSample');

        $mtime = filemtime(Plugin::path('BcBurgerEditor') . 'webroot' . DS . 'css' . DS . 'bge_style.css');
        $this->assertSame(['/bc_burger_editor/css/bge_style.css?' . $mtime . '-v1'], BurgerEditorHelper::getCSSList());
    }

    /**
     * test getMajorVersionOfSystem
     *
     * baserCMS のバージョンのメジャー番号を整数で返す
     */
    public function test_getMajorVersionOfSystem()
    {
        $version = BurgerEditorHelper::getVersionOfSystem();
        $this->assertNotEmpty($version);
        $this->assertSame((int)explode('.', $version)[0], BurgerEditorHelper::getMajorVersionOfSystem());
    }

    /**
     * test getPostImage
     *
     * 記事本文の画像の URL を、number で指定した順番で返す
     */
    public function test_getPostImage()
    {
        $post = ['BlogPost' => ['detail' => "<p><img src=\"/files/a.png\" alt=\"a\"></p>\n<p><img src='/files/b.png'></p>"]];

        $this->assertSame('/files/a.png', $this->BurgerEditor->getPostImage($post));
        $this->assertSame('/files/a.png', $this->BurgerEditor->getPostImage($post, ['number' => 0]));
        $this->assertSame('/files/b.png', $this->BurgerEditor->getPostImage($post, ['number' => 1]));
    }

    /**
     * test getPostImage
     *
     * baserCMS 5 のブログ記事（エンティティ）から画像の URL を取得できる
     */
    public function test_getPostImage_entity()
    {
        $post = new Entity(['detail' => "<p><img src=\"/files/a.png\"></p>\n<p><img src='/files/b.png'></p>"]);

        $this->assertSame('/files/a.png', $this->BurgerEditor->getPostImage($post));
        $this->assertSame('/files/a.png', $this->BurgerEditor->getPostImage($post, ['number' => 0]));
        $this->assertSame('/files/b.png', $this->BurgerEditor->getPostImage($post, ['number' => 1]));
    }

    /**
     * test getPostImage
     *
     * 1行に複数の img 要素があっても、number で指定した順番の画像を返す
     *
     * @dataProvider getPostImageInlineDataProvider
     */
    public function test_getPostImage_inline($detail, $number, $expected)
    {
        $post = ['BlogPost' => ['detail' => $detail]];
        $this->assertSame($expected, $this->BurgerEditor->getPostImage($post, ['number' => $number]));
    }

    public static function getPostImageInlineDataProvider()
    {
        $multi = '<p><img src="/a.png"><img src="/b.png"></p>';
        return [
            'multiple in a line: first' => [$multi, 0, '/a.png'],
            'multiple in a line: second' => [$multi, 1, '/b.png'],
            'multiple in a line: out of range' => [$multi, 2, null],
            'data-src before src' => ['<img data-src="/x.png" src="/a.png">', 0, '/a.png'],
            'greater-than in attribute' => ['<img alt="a > b" src="/a.png">', 0, '/a.png'],
            'src in attribute value' => ['<img alt="src=\'/x.png\'" src="/a.png">', 0, '/a.png'],
            'no space before src' => ['<img alt="x"src="/a.png">', 0, '/a.png'],
            'long attribute value' => ['<img alt="' . str_repeat('a', 200000) . '" src="/a.png">', 0, '/a.png'],
            'other quote in value' => ['<img src="/it\'s.png">', 0, '/it\'s.png'],
        ];
    }

    /**
     * test getPostImage
     *
     * 画像を取得できない場合は null を返す
     *
     * @dataProvider getPostImageReturnsNullDataProvider
     */
    public function test_getPostImage_returnsNull($post, $options)
    {
        $this->assertNull($this->BurgerEditor->getPostImage($post, $options));
    }

    public static function getPostImageReturnsNullDataProvider()
    {
        $post = ['BlogPost' => ['detail' => '<p><img src="/files/a.png"></p>']];
        return [
            'no detail' => [['BlogPost' => []], []],
            'entity: no detail' => [new Entity([]), []],
            'entity: empty detail' => [new Entity(['detail' => '']), []],
            'entity: no image' => [new Entity(['detail' => '<p>text</p>']), []],
            'entity: null detail' => [new Entity(['detail' => null]), []],
            'empty detail' => [['BlogPost' => ['detail' => '']], []],
            'no image' => [['BlogPost' => ['detail' => '<p>text</p>']], []],
            'number out of range' => [$post, ['number' => 1]],
            'number is not int' => [$post, ['number' => '0']],
        ];
    }

    /**
     * test postImage
     *
     * 記事本文の画像を img 要素で出力する（number は属性として出力しない）
     */
    public function test_postImage()
    {
        $post = ['BlogPost' => ['detail' => '<p><img src="/files/a.png"></p>']];

        ob_start();
        $this->BurgerEditor->postImage($post, ['number' => 0, 'alt' => 'eye catch']);
        $result = ob_get_clean();

        $this->assertMatchesRegularExpression('#<img src="/files/a\.png" alt="eye catch"\s*/?>#', $result);
        $this->assertStringNotContainsString('number', $result);
    }

    /**
     * test postImage
     *
     * エンティティでも img 要素を出力する
     */
    public function test_postImage_entity()
    {
        $post = new Entity(['detail' => '<p><img src="/files/a.png"></p>']);

        ob_start();
        $this->BurgerEditor->postImage($post, ['number' => 0, 'alt' => 'eye catch']);
        $result = ob_get_clean();

        $this->assertMatchesRegularExpression('#<img src="/files/a\.png" alt="eye catch"\s*/?>#', $result);
    }

    /**
     * test postImage
     *
     * 画像が無い場合は何も出力しない
     */
    public function test_postImage_withoutImage()
    {
        ob_start();
        $result = $this->BurgerEditor->postImage(['BlogPost' => ['detail' => '<p>text</p>']]);
        $output = ob_get_clean();

        $this->assertNull($result);
        $this->assertSame('', $output);
    }

    /**
     * test panelArea
     *
     * 埋め込みブロックは、利用できるユーザー（管理者など）にだけ選択肢として出力する
     */
    public function test_panelArea_embedBlock()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        ob_start();
        $this->BurgerEditor->defaultBlock([BurgerEditorUtil::getBlockPath('embed'), BurgerEditorUtil::getBlockPath('hr')]);
        ob_end_clean();

        // ログインしていない（管理者でない）場合は出力しない
        ob_start();
        $this->BurgerEditor->panelArea();
        $result = ob_get_clean();
        $this->assertStringNotContainsString('data-bge-block="embed"', $result);
        $this->assertStringContainsString('data-bge-block="hr"', $result);

        // 管理者以外にスクリプトを許可する設定の場合は出力する
        Configure::write('BcApp.allowedPhpOtherThanAdmins', true);
        ob_start();
        $this->BurgerEditor->panelArea();
        $result = ob_get_clean();
        $this->assertStringContainsString('data-bge-block="embed"', $result);
        Configure::write('BcApp.allowedPhpOtherThanAdmins', false);

        // 管理者の場合は出力する
        Router::setRequest($this->loginAdmin($this->getRequest('/')));
        ob_start();
        $this->BurgerEditor->panelArea();
        $result = ob_get_clean();
        $this->assertStringContainsString('data-bge-block="embed"', $result);
    }

    /**
     * test escapeBlockLabel
     *
     * 許可した <small> <br> 以外はエスケープする
     *
     * @dataProvider escapeBlockLabelDataProvider
     */
    public function test_escapeBlockLabel($label, $expected)
    {
        $this->assertSame($expected, $this->execPrivateMethod($this->BurgerEditor, 'escapeBlockLabel', [$label]));
    }

    public static function escapeBlockLabelDataProvider()
    {
        return [
            ['画像2列<small>リンク付</small>', '画像2列<small>リンク付</small>'],
            ['ファイル<br>ダウンロード', 'ファイル<br>ダウンロード'],
            ['ファイル<br/>ダウンロード', 'ファイル<br/>ダウンロード'],
            ['ファイル<br />ダウンロード', 'ファイル<br />ダウンロード'],
            ['<script>alert(1)</script>', '&lt;script&gt;alert(1)&lt;/script&gt;'],
            ['<small onclick="x">a</small>', '&lt;small onclick=&quot;x&quot;&gt;a</small>'],
            ['A & B', 'A &amp; B'],
            ['A &amp; B', 'A &amp; B'],
            [1, '1'],
            [['a'], ''],
        ];
    }

    /**
     * test panelArea
     *
     * ブロック名は許可したタグ以外をエスケープして出力する
     */
    public function test_panelArea_blockLabel()
    {
        $this->createTmpFile(Plugin::path('BcBurgerEditor') . 'bgeconfig.json', json_encode([
            'bg-category' => ['独自カテゴリ' => ['hr' => '<img src=x onerror=alert(1)>区切り線']],
            'bg-block-config' => [],
            'ckeditor-config' => [],
        ]));
        $helper = new BurgerEditorHelper(new View());
        ob_start();
        $helper->defaultBlock([BurgerEditorUtil::getBlockPath('image-link2'), BurgerEditorUtil::getBlockPath('hr')]);
        ob_end_clean();
        ob_start();
        $helper->panelArea();
        $result = ob_get_clean();

        $this->assertStringContainsString('<figcaption>画像2列<small>リンク付</small></figcaption>', $result);
        $this->assertStringNotContainsString('<img src=x', $result);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;区切り線', $result);
    }

    /**
     * test panelArea / getBgeConfig
     *
     * bgeconfig.json があれば、ブロックのカテゴリ・CKEditor の設定・フラグを上書きする
     */
    public function test_bgeconfigJson()
    {
        $this->createTmpFile(Plugin::path('BcBurgerEditor') . 'bgeconfig.json', json_encode([
            'bg-category' => [
                '独自カテゴリ' => ['hr' => '独自の区切り線'],
                // null のブロックは選択肢から除外する
                'その他' => ['table' => null],
            ],
            'bg-block-config' => [],
            'ckeditor-config' => ['toolbar' => [['Source']]],
            'flag' => ['custom' => true],
        ]));
        $helper = new BurgerEditorHelper(new View());

        $config = $helper->getBgeConfig();
        $this->assertSame(['toolbar' => [['Source']]], $config['ckeditorConfig']);
        $this->assertSame(['custom' => true], $config['flag']);

        ob_start();
        $helper->defaultBlock([BurgerEditorUtil::getBlockPath('hr'), BurgerEditorUtil::getBlockPath('table')]);
        ob_end_clean();
        ob_start();
        $helper->panelArea();
        $result = ob_get_clean();

        $this->assertStringContainsString('<dt>独自カテゴリ</dt>', $result);
        $this->assertStringContainsString('独自の区切り線', $result);
        $this->assertStringNotContainsString('data-bge-block="table"', $result);
    }

    /**
     * test panelArea / getBgeConfig
     *
     * bgeconfig.json が JSON として不正な場合は無視し、エラーにしない
     */
    public function test_bgeconfigJson_invalid()
    {
        $this->createTmpFile(Plugin::path('BcBurgerEditor') . 'bgeconfig.json', "{ 'invalid': ['json'] }");
        $helper = new BurgerEditorHelper(new View());

        $config = $helper->getBgeConfig();
        $this->assertArrayNotHasKey('ckeditorConfig', $config);

        ob_start();
        $helper->defaultBlock([BurgerEditorUtil::getBlockPath('hr')]);
        ob_end_clean();
        ob_start();
        $helper->panelArea();
        $result = ob_get_clean();
        $this->assertStringContainsString('data-bge-block="hr"', $result);
    }

    /**
     * bgeconfig.json.sample は JSON として正しい形式である
     */
    public function test_bgeconfigJsonSample_isValid()
    {
        $data = json_decode(file_get_contents(Plugin::path('BcBurgerEditor') . 'bgeconfig.json.sample'), true);
        $this->assertIsArray($data);
        $this->assertArrayHasKey('bg-category', $data);
        $this->assertArrayHasKey('ckeditor-config', $data);
    }

    /**
     * test getThemeByContent
     *
     * 公開側では、固定ページ・ブログ記事の追加・編集以外ではテーマを返さない
     */
    public function test_getThemeByContent_front()
    {
        Router::setRequest($this->getRequest('/')->withParam('controller', 'Pages')->withParam('action', 'display'));
        $this->assertSame('', $this->execPrivateMethod($this->BurgerEditor, 'getThemeByContent'));
    }

    /**
     * test getThemeByContent
     *
     * 公開側でコンテンツが特定できる場合は、そのコンテンツのサイトのテーマを返す
     */
    public function test_getThemeByContent_frontWithContent()
    {
        SiteFactory::make(['id' => 1, 'theme' => 'BcFront'])->persist();
        SiteFactory::make(['id' => 2, 'name' => 'sub', 'alias' => 'sub', 'theme' => 'BcColumn'])->persist();
        $content = ContentFactory::make(['type' => 'BlogContent', 'plugin' => 'BcBlog', 'entity_id' => 1, 'site_id' => 2])->persist();
        Router::setRequest($this->getRequest('/')
            ->withParam('controller', 'BlogPosts')
            ->withParam('action', 'edit')
            ->withAttribute('currentContent', $content));
        $this->assertSame('BcColumn', $this->execPrivateMethod($this->BurgerEditor, 'getThemeByContent'));
    }

    /**
     * test getThemeByContent
     *
     * 管理画面で、編集しているコンテンツが無く currentSite にもテーマが無い場合は空文字を返す
     */
    public function test_getThemeByContent_adminWithoutTheme()
    {
        SiteFactory::make(['id' => 1, 'theme' => ''])->persist();
        Router::setRequest($this->getRequest('/baser/admin/baser-core/dashboard/index'));
        $this->assertSame('', $this->execPrivateMethod($this->BurgerEditor, 'getThemeByContent'));
    }
}
