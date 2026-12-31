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

namespace BcBurgerEditor\Test\TestCase\Event;

use BaserCore\Test\Factory\SiteConfigFactory;
use BaserCore\Test\Factory\SiteFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\View\BcFrontAppView;
use BcBurgerEditor\Event\BcBurgerEditorViewEventListener;
use Cake\Core\Configure;
use Cake\Event\Event;
use Cake\Routing\Router;
use Cake\View\View;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * BcBurgerEditorViewEventListenerTest
 */
class BcBurgerEditorViewEventListenerTest extends BcTestCase
{

    use ScenarioAwareTrait;

    /**
     * @var BcBurgerEditorViewEventListener
     */
    public $BcBurgerEditorViewEventListener;

    /**
     * テスト中に一時的に作成した webroot/css/bge_style.css
     * @var string|null
     */
    private ?string $tmpWebrootStyle = null;

    /**
     * setUp
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->loadFixtureScenario(InitAppScenario::class);
        // Bge の設定（config/setting.php）、アセットのパス解決、エディタ設定内の URL 生成に必要なため読み込む
        $this->loadPlugins(['BcBurgerEditor' => ['routes' => true]]);
        $this->BcBurgerEditorViewEventListener = new BcBurgerEditorViewEventListener();
    }

    /**
     * tearDown
     */
    public function tearDown(): void
    {
        if ($this->tmpWebrootStyle && file_exists($this->tmpWebrootStyle)) {
            unlink($this->tmpWebrootStyle);
        }
        unset($this->BcBurgerEditorViewEventListener);
        parent::tearDown();
    }

    /**
     * beforeLayout を実行し、実行後の View を返す
     *
     * @param string $content content ブロックに設定する HTML
     * @param string $url リクエスト URL
     * @param array $options
     *  - theme: サイトのテーマ（null の場合は変更しない）
     *  - templatePath: View のテンプレートパス
     *  - params: リクエストに追加するルーティングパラメーター
     *  - loadHelper: BurgerEditor ヘルパーを読み込むかどうか
     *  - preventLoadingStyle: BurgerEditor ヘルパーの preventLoadingStyle() を呼ぶかどうか
     *  - site: 現在のサイト（null の場合は ID 1 のサイト）
     *  - viewPlugin: View のプラグイン名
     * @return View
     */
    private function runBeforeLayout(string $content, string $url = '/', array $options = []): View
    {
        $options = array_merge([
            'theme' => null,
            'templatePath' => 'Pages',
            'params' => [],
            'loadHelper' => true,
            'preventLoadingStyle' => false,
            'site' => null,
            'viewPlugin' => null,
        ], $options);

        $site = $options['site'] ?? $this->getTableLocator()->get('BaserCore.Sites')->get(1);
        if ($options['theme'] !== null) {
            $site->theme = $options['theme'];
        }
        $request = $this->getRequest($url)->withAttribute('currentSite', $site);
        foreach ($options['params'] as $key => $value) {
            $request = $request->withParam($key, $value);
        }
        Router::setRequest($request);

        $view = new BcFrontAppView($request);
        $view->setTemplatePath($options['templatePath']);
        if ($options['viewPlugin'] !== null) {
            $view->setPlugin($options['viewPlugin']);
        }
        if ($options['loadHelper']) {
            $view->loadHelper('BcBurgerEditor.BurgerEditor');
            if ($options['preventLoadingStyle']) {
                $view->BurgerEditor->preventLoadingStyle();
            }
        }
        $view->assign('content', $content);

        $this->BcBurgerEditorViewEventListener->beforeLayout(new Event('View.beforeLayout', $view));
        return $view;
    }

    /**
     * 公開期間を持つブロックの HTML を返す
     *
     * @param string $text ブロックの中身
     * @param array $attributes ブロックに付与する属性
     * @return string
     */
    private function block(string $text, array $attributes = []): string
    {
        $attr = '';
        foreach ($attributes as $name => $value) {
            $attr .= ' ' . $name . '="' . $value . '"';
        }
        return '<div data-bgb="wysiwyg"' . $attr . '><p>' . $text . '</p></div>';
    }

    /**
     * test implementedEvents
     */
    public function test_implementedEvents()
    {
        $events = $this->BcBurgerEditorViewEventListener->implementedEvents();
        $this->assertArrayHasKey('View.beforeLayout', $events);
        $this->assertArrayHasKey('View.afterLayout', $events);
    }

    /**
     * test beforeLayout
     *
     * BurgerEditor ヘルパーが読み込まれていない View では何もしない
     */
    public function test_beforeLayout_withoutHelper()
    {
        $content = $this->block('text');
        $view = $this->runBeforeLayout($content, '/', ['loadHelper' => false]);

        $this->assertSame($content, $view->fetch('content'));
        $this->assertSame('', $view->fetch('css'));
        $this->assertSame('', $view->fetch('script'));
    }

    /**
     * test beforeLayout
     *
     * 管理画面では CSS・JS の読み込みとコンテンツの変換を行わない
     */
    public function test_beforeLayout_adminSystem()
    {
        $content = $this->block('text');
        $view = $this->runBeforeLayout($content, '/baser/admin/baser-core/pages/edit/1');

        $this->assertSame($content, $view->fetch('content'));
        $this->assertSame('', $view->fetch('css'));
        $this->assertSame('', $view->fetch('script'));
    }

    /**
     * test beforeLayout
     *
     * 管理画面でも、固定ページとブログのプレビューでは CSS・JS の読み込みとコンテンツの変換を行う
     *
     * @dataProvider beforeLayoutAdminPreviewDataProvider
     */
    public function test_beforeLayout_adminPreview(array $params)
    {
        $view = $this->runBeforeLayout($this->block('text'), '/baser/admin/baser-core/preview', ['params' => $params]);

        $this->assertStringContainsString('bge_style_default', $view->fetch('css'));
        $this->assertStringContainsString('bge_functions.min.js', $view->fetch('script'));
        $this->assertStringStartsWith('<div class="bge-contents">', $view->fetch('content'));
    }

    public static function beforeLayoutAdminPreviewDataProvider()
    {
        return [
            'page' => [['controller' => 'Pages', 'action' => 'display']],
            'blog' => [['plugin' => 'BcBlog', 'action' => 'archives']],
        ];
    }

    /**
     * test beforeLayout
     *
     * メール・RSS・フィードのテンプレートでは CSS・JS の読み込みとコンテンツの変換を行わない
     *
     * @dataProvider beforeLayoutExcludedTemplatePathDataProvider
     */
    public function test_beforeLayout_excludedTemplatePath(string $templatePath)
    {
        $content = $this->block('text');
        $view = $this->runBeforeLayout($content, '/', ['templatePath' => $templatePath]);

        $this->assertSame($content, $view->fetch('content'));
        $this->assertSame('', $view->fetch('css'));
        $this->assertSame('', $view->fetch('script'));
    }

    public static function beforeLayoutExcludedTemplatePathDataProvider()
    {
        return [
            'mail' => ['email/text'],
            'blog rss' => ['Blog/rss'],
            'feed' => ['Feed'],
        ];
    }

    /**
     * test beforeLayout
     *
     * 初期設定では、すべての CSS と JS を読み込む
     */
    public function test_beforeLayout_loadsAssetsByDefault()
    {
        $view = $this->runBeforeLayout($this->block('text'));

        $css = $view->fetch('css');
        $this->assertStringContainsString('bc_burger_editor/css/bge_style_default.css', $css);
        $this->assertStringContainsString('bge_style.css', $css);
        $this->assertStringContainsString('bc_burger_editor/css/colorbox.css', $css);

        $script = $view->fetch('script');
        $this->assertStringContainsString('bc_burger_editor/js/bge_modules/bge_functions.min.js', $script);
        $this->assertStringContainsString('bc_burger_editor/js/bge_modules/jquery.colorbox-min.js', $script);
        $this->assertStringContainsString('defer="defer"', $script);
    }

    /**
     * test beforeLayout
     *
     * Bge.loadCSS の各項目を false にすると、その CSS を読み込まない
     */
    public function test_beforeLayout_loadCssDisabled()
    {
        Configure::write('Bge.loadCSS', [
            'bge_style_default' => false,
            'bge_style' => false,
            'colorbox' => false,
        ]);
        $view = $this->runBeforeLayout($this->block('text'));

        $css = $view->fetch('css');
        $this->assertStringNotContainsString('bge_style_default', $css);
        $this->assertStringNotContainsString('bge_style.css', $css);
        $this->assertStringNotContainsString('colorbox', $css);
        // loadCSS の設定は JS の読み込みに影響しない
        $this->assertStringContainsString('bge_functions.min.js', $view->fetch('script'));
    }

    /**
     * test beforeLayout
     *
     * Bge.loadJS の設定が無い場合は、従来どおり bge_functions.min.js を読み込む
     */
    public function test_beforeLayout_loadJsNotConfigured()
    {
        Configure::delete('Bge.loadJS');
        $view = $this->runBeforeLayout($this->block('text'));

        $this->assertStringContainsString('bge_functions.min.js', $view->fetch('script'));
    }

    /**
     * test beforeLayout
     *
     * Bge.loadJS.bge_functions を false にすると、bge_functions.min.js のみ読み込まない
     */
    public function test_beforeLayout_loadJsDisabled()
    {
        Configure::write('Bge.loadJS.bge_functions', false);
        $view = $this->runBeforeLayout($this->block('text'));

        $script = $view->fetch('script');
        $this->assertStringNotContainsString('bge_functions.min.js', $script);
        $this->assertStringContainsString('jquery.colorbox-min.js', $script);
        // loadJS の設定は CSS の読み込みに影響しない
        $this->assertStringContainsString('bge_style_default', $view->fetch('css'));
    }

    /**
     * test beforeLayout
     *
     * テンプレートで preventLoadingStyle() を呼ぶと、bge_style_default のみ読み込まない
     */
    public function test_beforeLayout_preventLoadingStyle()
    {
        $view = $this->runBeforeLayout($this->block('text'), '/', ['preventLoadingStyle' => true]);

        $css = $view->fetch('css');
        $this->assertStringNotContainsString('bge_style_default', $css);
        $this->assertStringContainsString('bge_style.css', $css);
        $this->assertStringContainsString('colorbox.css', $css);
    }

    /**
     * test beforeLayout
     *
     * bge_style.css は、テーマに存在すればテーマのものを読み込む
     */
    public function test_beforeLayout_bgeStyleFromTheme()
    {
        $this->loadPlugins(['BcColumn']);
        $view = $this->runBeforeLayout($this->block('text'), '/', ['theme' => 'BcColumn']);

        $this->assertStringContainsString('bc_column/css/bge_style.css', $view->fetch('css'));
    }

    /**
     * test beforeLayout
     *
     * テーマを設定していないサブサイトでは、メインサイトのテーマの bge_style.css を読み込む
     */
    public function test_beforeLayout_bgeStyleFromMainSiteTheme()
    {
        $this->loadPlugins(['BcColumn']);
        $sites = $this->getTableLocator()->get('BaserCore.Sites');
        $sites->updateAll(['theme' => 'BcColumn'], ['id' => 1]);
        SiteFactory::make(['id' => 2, 'name' => 'sub', 'alias' => 'sub', 'theme' => '', 'main_site_id' => 1])->persist();
        $sub = $sites->get(2);

        $view = $this->runBeforeLayout($this->block('text'), '/sub/', ['site' => $sub]);

        $this->assertStringContainsString('bc_column/css/bge_style.css', $view->fetch('css'));
    }

    /**
     * test beforeLayout
     *
     * DebugKit の View では CSS・JS の読み込みとコンテンツの変換を行わない
     */
    public function test_beforeLayout_debugKit()
    {
        $content = $this->block('text');
        $view = $this->runBeforeLayout($content, '/', ['viewPlugin' => 'DebugKit']);

        $this->assertSame($content, $view->fetch('content'));
        $this->assertSame('', $view->fetch('css'));
        $this->assertSame('', $view->fetch('script'));
    }

    /**
     * test beforeLayout
     *
     * bge_style.css がテーマに無く、webroot/css にあれば webroot/css のものを読み込む
     * （テーマには bge_style.css を持たない BcPluginSample を使う）
     */
    public function test_beforeLayout_bgeStyleFromWebroot()
    {
        $path = WWW_ROOT . 'css' . DS . 'bge_style.css';
        $this->assertFileDoesNotExist($path, 'webroot/css/bge_style.css が既に存在するため検証できません');
        // 既存のファイルを tearDown で削除しないよう、作成するときにだけ後片付けの対象にする
        $this->tmpWebrootStyle = $path;
        touch($path);
        // 致命的なエラーなどで tearDown が実行されなかった場合も、ソースのディレクトリに残さないよう削除する
        register_shutdown_function(static function () use ($path) {
            if (file_exists($path)) {
                unlink($path);
            }
        });

        $view = $this->runBeforeLayout($this->block('text'), '/', ['theme' => 'BcPluginSample']);

        $css = $view->fetch('css');
        $this->assertMatchesRegularExpression('#href="/css/bge_style\.css#', $css);
        $this->assertStringNotContainsString('bc_burger_editor/css/bge_style.css', $css);
    }

    /**
     * test beforeLayout
     *
     * bge_style.css がテーマにも webroot/css にも無ければ、プラグイン標準のものを読み込む
     * （テーマには bge_style.css を持たない BcPluginSample を使う）
     */
    public function test_beforeLayout_bgeStyleFromPlugin()
    {
        $view = $this->runBeforeLayout($this->block('text'), '/', ['theme' => 'BcPluginSample']);

        $this->assertStringContainsString('bc_burger_editor/css/bge_style.css', $view->fetch('css'));
    }

    /**
     * test beforeLayout
     *
     * Google Maps API キーが設定されていない場合は API を読み込まない
     */
    public function test_beforeLayout_withoutGoogleMapsApiKey()
    {
        $view = $this->runBeforeLayout($this->block('text'));
        $this->assertStringNotContainsString('maps.google.com', $view->fetch('script'));
    }

    /**
     * test beforeLayout
     *
     * Google Maps API キーが設定されている場合は API を読み込む
     */
    public function test_beforeLayout_withGoogleMapsApiKey()
    {
        SiteConfigFactory::make(['name' => 'google_maps_api_key', 'value' => 'test-api-key'])->persist();
        $view = $this->runBeforeLayout($this->block('text'));
        $this->assertStringContainsString('//maps.google.com/maps/api/js?key=test-api-key', $view->fetch('script'));
    }

    /**
     * test beforeLayout
     *
     * ブロック内の hidden 要素は削除し、ブロック外の hidden 要素は残す
     */
    public function test_beforeLayout_removesHiddenInBlock()
    {
        Configure::write('Bge.autoWrapper', false);
        $content = '<div data-bgb="wysiwyg"><input type="hidden" name="in-block"><p>text</p></div>'
            . '<input type="hidden" name="out-of-block">';
        $view = $this->runBeforeLayout($content);

        $result = $view->fetch('content');
        $this->assertStringNotContainsString('in-block', $result);
        $this->assertStringContainsString('out-of-block', $result);
        $this->assertStringContainsString('<p>text</p>', $result);
    }

    /**
     * test beforeLayout
     *
     * 埋め込みブロックは、base64 で保存されたコードを展開して出力する
     */
    public function test_beforeLayout_expandsEmbedBlock()
    {
        Configure::write('Bge.autoWrapper', false);
        $code = '<form action="/contact"><button>送信</button></form>';
        $content = '<div data-bgb="embed">'
            . '<div data-bgt="embed"><div data-bge="embed-code">' . base64_encode($code) . '</div></div>'
            . '</div>';
        $view = $this->runBeforeLayout($content);

        $result = $view->fetch('content');
        $this->assertStringContainsString($code, $result);
        $this->assertStringNotContainsString('data-bgt="embed"', $result);
        $this->assertStringNotContainsString(base64_encode($code), $result);
    }

    /**
     * test beforeLayout
     *
     * 埋め込みブロックのコードが複数ある場合は連結して出力する
     */
    public function test_beforeLayout_expandsEmbedBlockWithMultipleCodes()
    {
        Configure::write('Bge.autoWrapper', false);
        $content = '<div data-bgb="embed"><div data-bgt="embed">'
            . '<div data-bge="embed-code">' . base64_encode('<p>first</p>') . '</div>'
            . '<div data-bge="embed-code">' . base64_encode('<p>second</p>') . '</div>'
            . '</div></div>';
        $view = $this->runBeforeLayout($content);

        $this->assertStringContainsString('<p>first</p><p>second</p>', $view->fetch('content'));
    }

    /**
     * test beforeLayout
     *
     * 初期設定では、コンテンツを bge-contents クラスの要素で囲む
     */
    public function test_beforeLayout_autoWrapper()
    {
        $view = $this->runBeforeLayout($this->block('text'));

        $this->assertSame('<div class="bge-contents">' . $this->block('text') . '</div>', $view->fetch('content'));
    }

    /**
     * test beforeLayout
     *
     * Bge.wrapperClass で囲む要素のクラス名を変更できる
     */
    public function test_beforeLayout_autoWrapperWithWrapperClass()
    {
        Configure::write('Bge.wrapperClass', 'custom-wrapper');
        $view = $this->runBeforeLayout($this->block('text'));

        $this->assertStringStartsWith('<div class="custom-wrapper">', $view->fetch('content'));
    }

    /**
     * test beforeLayout
     *
     * Bge.wrapperClass が空の場合は bge-contents クラスで囲む
     */
    public function test_beforeLayout_autoWrapperWithEmptyWrapperClass()
    {
        Configure::write('Bge.wrapperClass', '');
        $view = $this->runBeforeLayout($this->block('text'));

        $this->assertStringStartsWith('<div class="bge-contents">', $view->fetch('content'));
    }

    /**
     * test beforeLayout
     *
     * Bge.autoWrapper を false にすると、コンテンツを囲まない
     */
    public function test_beforeLayout_autoWrapperDisabled()
    {
        Configure::write('Bge.autoWrapper', false);
        $view = $this->runBeforeLayout($this->block('text'));

        $this->assertSame($this->block('text'), $view->fetch('content'));
    }

    /**
     * test beforeLayout
     *
     * BaserPageTag は、囲む要素の先頭へ移動して残す
     */
    public function test_beforeLayout_keepsBaserPageTag()
    {
        $pageTag = '<!-- BaserPageTagBegin --><?php $this->BcBaser->setTitle("t") ?><!-- BaserPageTagEnd -->';
        $view = $this->runBeforeLayout($this->block('text') . $pageTag);

        $this->assertSame(
            '<div class="bge-contents">' . $pageTag . $this->block('text') . '</div>',
            $view->fetch('content')
        );
    }

    /**
     * test beforeLayout
     *
     * Bge.publishTimer が false（初期設定）の場合は、公開期間を無視してすべてのブロックを出力する
     */
    public function test_beforeLayout_publishTimerDisabled()
    {
        Configure::write('Bge.autoWrapper', false);
        $content = $this->block('future', ['data-bgb-publish-datetime' => '2999-01-01 00:00'])
            . $this->block('expired', ['data-bgb-unpublish-datetime' => '2000-01-01 00:00']);
        $view = $this->runBeforeLayout($content);

        $result = $view->fetch('content');
        $this->assertStringContainsString('future', $result);
        $this->assertStringContainsString('expired', $result);
    }

    /**
     * test beforeLayout
     *
     * Bge.publishTimer が true の場合は、現在日時が公開期間外のブロックを出力しない
     */
    public function test_beforeLayout_publishTimerByCurrentTime()
    {
        Configure::write('Bge.autoWrapper', false);
        Configure::write('Bge.publishTimer', true);
        $content = $this->block('no-period')
            . $this->block('published', ['data-bgb-publish-datetime' => '2000-01-01 00:00'])
            . $this->block('future', ['data-bgb-publish-datetime' => '2999-01-01 00:00'])
            . $this->block('not-expired', ['data-bgb-unpublish-datetime' => '2999-01-01 00:00'])
            . $this->block('expired', ['data-bgb-unpublish-datetime' => '2000-01-01 00:00'])
            . $this->block('in-period', [
                'data-bgb-publish-datetime' => '2000-01-01 00:00',
                'data-bgb-unpublish-datetime' => '2999-01-01 00:00',
            ]);
        $view = $this->runBeforeLayout($content);

        $result = $view->fetch('content');
        $this->assertStringContainsString('no-period', $result);
        $this->assertStringContainsString('published', $result);
        $this->assertStringNotContainsString('future', $result);
        $this->assertStringContainsString('not-expired', $result);
        $this->assertStringNotContainsString('>expired<', $result);
        $this->assertStringContainsString('in-period', $result);
    }

    /**
     * test beforeLayout
     *
     * プレビューでは bgtimerdate で指定した日時を基準に公開期間を判定する
     * 公開開始日時ちょうどは公開し、公開終了日時ちょうどは公開しない
     *
     * @dataProvider beforeLayoutPublishTimerByPreviewDateDataProvider
     */
    public function test_beforeLayout_publishTimerByPreviewDate(string $timerDate, array $expected)
    {
        Configure::write('Bge.autoWrapper', false);
        Configure::write('Bge.publishTimer', true);
        $content = $this->block('start-block', ['data-bgb-publish-datetime' => '2030-01-01 10:00'])
            . $this->block('end-block', ['data-bgb-unpublish-datetime' => '2030-01-01 10:00']);
        $view = $this->runBeforeLayout($content, '/?preview=default&bgtimerdate=' . urlencode($timerDate));

        $result = $view->fetch('content');
        foreach ($expected as $text => $shown) {
            if ($shown) {
                $this->assertStringContainsString($text, $result);
            } else {
                $this->assertStringNotContainsString($text, $result);
            }
        }
    }

    public static function beforeLayoutPublishTimerByPreviewDateDataProvider()
    {
        return [
            'before' => ['2030-01-01 09:59', ['start-block' => false, 'end-block' => true]],
            'just' => ['2030-01-01 10:00', ['start-block' => true, 'end-block' => false]],
            'after' => ['2030-01-01 10:01', ['start-block' => true, 'end-block' => false]],
        ];
    }

    /**
     * test beforeLayout
     *
     * 管理画面のプレビュー（固定ページ・ブログ）でも、bgtimerdate で指定した日時を基準に公開期間を判定する
     *
     * @dataProvider beforeLayoutAdminPreviewDataProvider
     */
    public function test_beforeLayout_publishTimerByPreviewDateInAdminPreview(array $params)
    {
        Configure::write('Bge.autoWrapper', false);
        Configure::write('Bge.publishTimer', true);
        $content = $this->block('start-block', ['data-bgb-publish-datetime' => '2030-01-01 10:00'])
            . $this->block('end-block', ['data-bgb-unpublish-datetime' => '2030-01-01 10:00']);
        $url = '/baser/admin/baser-core/preview?preview=default&bgtimerdate=' . urlencode('2030-01-01 10:00');
        $view = $this->runBeforeLayout($content, $url, ['params' => $params]);

        $result = $view->fetch('content');
        $this->assertStringContainsString('start-block', $result);
        $this->assertStringNotContainsString('end-block', $result);
    }

    /**
     * test beforeLayout
     *
     * preview の指定が無い場合は bgtimerdate を無視し、現在日時で判定する
     */
    public function test_beforeLayout_publishTimerIgnoresTimerDateWithoutPreview()
    {
        Configure::write('Bge.autoWrapper', false);
        Configure::write('Bge.publishTimer', true);
        $content = $this->block('future', ['data-bgb-publish-datetime' => '2999-01-01 00:00']);
        $view = $this->runBeforeLayout($content, '/?bgtimerdate=' . urlencode('2999-12-31 00:00'));

        $this->assertStringNotContainsString('future', $view->fetch('content'));
    }

    /**
     * test beforeLayout
     *
     * 公開開始・公開終了日時が空・値なし・不正な値の場合は、期間の指定がないものとして表示する
     *
     * @dataProvider beforeLayoutPublishTimerInvalidDatetimeDataProvider
     */
    public function test_beforeLayout_publishTimerInvalidDatetime(string $attribute)
    {
        Configure::write('Bge.autoWrapper', false);
        Configure::write('Bge.publishTimer', true);
        $content = '<div data-bgb="wysiwyg" ' . $attribute . '><p>target</p></div>';
        $view = $this->runBeforeLayout($content);

        $this->assertStringContainsString('target', $view->fetch('content'));
    }

    public static function beforeLayoutPublishTimerInvalidDatetimeDataProvider()
    {
        return [
            'publish empty' => ['data-bgb-publish-datetime=""'],
            'publish invalid' => ['data-bgb-publish-datetime="abc"'],
            'publish no value' => ['data-bgb-publish-datetime'],
            'unpublish empty' => ['data-bgb-unpublish-datetime=""'],
            'unpublish invalid' => ['data-bgb-unpublish-datetime="abc"'],
            'unpublish no value' => ['data-bgb-unpublish-datetime'],
        ];
    }

    /**
     * test beforeLayout
     *
     * プレビューの bgtimerdate が日時として読めない場合は、現在日時で判定する
     *
     * @dataProvider beforeLayoutPublishTimerInvalidTimerDateDataProvider
     */
    public function test_beforeLayout_publishTimerInvalidTimerDate(string $query)
    {
        Configure::write('Bge.autoWrapper', false);
        Configure::write('Bge.publishTimer', true);
        $content = $this->block('future-start', ['data-bgb-publish-datetime' => '2999-01-01 00:00'])
            . $this->block('past-start', ['data-bgb-publish-datetime' => '2000-01-01 00:00'])
            . $this->block('past-end', ['data-bgb-unpublish-datetime' => '2000-01-01 00:00'])
            . $this->block('future-end', ['data-bgb-unpublish-datetime' => '2999-01-01 00:00']);
        $view = $this->runBeforeLayout($content, '/?preview=default&' . $query);

        $result = $view->fetch('content');
        $this->assertStringNotContainsString('future-start', $result);
        $this->assertStringContainsString('past-start', $result);
        $this->assertStringNotContainsString('past-end', $result);
        $this->assertStringContainsString('future-end', $result);
    }

    public static function beforeLayoutPublishTimerInvalidTimerDateDataProvider()
    {
        return [
            'invalid' => ['bgtimerdate=abc'],
            'array' => ['bgtimerdate[]=abc'],
        ];
    }

    /**
     * test afterLayout
     *
     * Google Maps API が複数回読み込まれている場合、2つ目以降が除去される
     */
    public function test_afterLayout_removesDuplicatedGoogleMapsApi()
    {
        $script = '<script src="//maps.google.com/maps/api/js?key=test"></script>';
        $view = new View();
        $view->assign('content', '<div>' . $script . '</div><div>' . $script . '</div>');

        $this->BcBurgerEditorViewEventListener->afterLayout(new Event('View.afterLayout', $view));

        $result = $view->fetch('content');
        $this->assertSame(1, substr_count($result, 'maps.google.com/maps/api/js'), '重複した Google Maps API が除去されていません');
        $this->assertStringContainsString('<!-- delete google map api calling by BGE -->', $result);
    }

    /**
     * test afterLayout
     *
     * Google Maps API が1つだけの場合は書き換えられない
     */
    public function test_afterLayout_keepsSingleGoogleMapsApi()
    {
        $content = '<div><script src="//maps.google.com/maps/api/js?key=test"></script></div>';
        $view = new View();
        $view->assign('content', $content);

        $this->BcBurgerEditorViewEventListener->afterLayout(new Event('View.afterLayout', $view));

        $this->assertSame($content, $view->fetch('content'));
    }

    /**
     * test afterLayout
     *
     * Google Maps API 以外のスクリプトは除去されない
     */
    public function test_afterLayout_keepsOtherScripts()
    {
        $content = '<script src="/js/a.js"></script><script src="/js/b.js"></script>';
        $view = new View();
        $view->assign('content', $content);

        $this->BcBurgerEditorViewEventListener->afterLayout(new Event('View.afterLayout', $view));

        $this->assertSame($content, $view->fetch('content'));
    }

}
