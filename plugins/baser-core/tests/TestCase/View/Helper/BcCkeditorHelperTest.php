<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.0.0
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BaserCore\Test\TestCase\View\Helper;

use BaserCore\Model\Entity\Site;
use BaserCore\View\BcAdminAppView;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\View\Helper\BcCkeditorHelper;
use Cake\Core\Plugin;
use Cake\I18n\I18n;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * text helper library.
 *
 * @property BcCkeditorHelper $BcCkeditor
 */
class BcCkeditorHelperTest extends BcTestCase
{
    use ScenarioAwareTrait;

    /**
     * setUp
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->BcCkeditor = new BcCkeditorHelper(new BcAdminAppView($this->getRequest('/baser/admin')));
    }

    /**
     * tearDown
     */
    public function tearDown(): void
    {
        unset($this->BcCkeditor);
        parent::tearDown();
    }

    /**
     * testInitialize
     *
     * @return void
     */
    public function testInitialize()
    {
        $this->assertnotEmpty($this->BcCkeditor->style);
    }
    /**
     * CKEditorのテキストエリアを出力する
     *
     * @param string $fieldName エディタのid, nameなどの名前を指定
     * @param array $options
     * @param boolean $expected 期待値
     */
    public function testEditor()
    {
        $this->BcCkeditor->getView()->setTheme('BcAdminThird');
        $fieldName = 'Page.test';
        $request = $this->getRequest('/')->withAttribute('formTokenData', ['test']);
        $this->BcCkeditor->getView()->setRequest($request);
        $this->BcCkeditor->BcAdminForm->create();
        $result = $this->BcCkeditor->editor($fieldName, []);
        $tagList = ['/<span class="bca-textarea"/', '/<textarea name="Page\[test\]"/'];
        foreach ($tagList as $requiredTag) {
            $this->assertMatchesRegularExpression($requiredTag, $result);
        }
    }

    /**
     * testBuildTmpScript
     *
     * @return void
     */
    public function testBuild()
    {
        $this->BcCkeditor->getView()->setTheme('BcAdminThird');
        $options = [
            'editor' => 'BcCkeditor',
            'style' => 'width:99%;height:540px',
            'editorUseDraft' => true,
            'editorDraftField' => 'draft',
            'editorWidth' => 'auto',
            'editorHeight' => '480px',
            'editorEnterBr' => '0',
            'editorDisableDraft' => false,
            'editorStylesSet' => 'default',
            'editorStyles' => [
                'default' => [
                    0 => [
                        'name' => '青見出し(h3)',
                        'element' => 'h3',
                        'styles' => ['color' => 'Blue',],
                        ],
                    ],
                ],
            'type' => 'textarea',
            ];
        $request = $this->BcCkeditor->getView()->getRequest()->withAttribute('formTokenData', ['dummy']);
        $this->BcCkeditor->getView()->setRequest($request);
        $this->BcCkeditor->BcAdminForm->create();
        $result = $this->execPrivateMethod($this->BcCkeditor, 'build', ["Page.contents", $options]);
        $this->assertMatchesRegularExpression('/<input type="hidden" name="ContentPreviewMode"/', $result);
        $jsResult = $this->BcCkeditor->getView()->fetch('script');
        $this->assertMatchesRegularExpression('/let config = \{"ckeditorField/', $jsResult);
    }

    /**
     * スタイルに引用符や HTML を含んでも、JavaScript と script タグを壊さず、元の値のまま引き渡せることを確認
     */
    public function testBuildEscapesEditorStyles()
    {
        $this->BcCkeditor->getView()->setTheme('BcAdminThird');
        $request = $this->BcCkeditor->getView()->getRequest()->withAttribute('formTokenData', ['dummy']);
        $this->BcCkeditor->getView()->setRequest($request);
        $this->BcCkeditor->BcAdminForm->create();

        $styles = ['default' => [[
            'name' => "見出し'\"</script><!--<script>&(h3)",
            'element' => 'h3',
            'styles' => ['font-family' => '"MS Gothic"', 'content' => "'\\201C'"]
        ]]];
        $this->execPrivateMethod($this->BcCkeditor, 'build', ['Page.contents', [
            'editorStylesSet' => 'default',
            'editorStyles' => $styles
        ]]);
        $jsResult = $this->BcCkeditor->getView()->fetch('script');
        $this->assertSame(1, preg_match('/let config = (\{.*\});\s*\$\.bcCkeditor/s', $jsResult, $matches));
        $this->assertDoesNotMatchRegularExpression('/[<>&\']/', $matches[1]);
        $config = json_decode($matches[1], true);
        $this->assertSame($styles, $config['editorStyle']);
        $this->assertSame($styles, $config['editorOptions']['styles']);
    }

    /**
     * Test build locale-aware editor language
     */
    public function testBuildEditorLanguageByLocale()
    {
        $this->BcCkeditor->getView()->setTheme('BcAdminThird');
        $request = $this->BcCkeditor->getView()->getRequest()->withAttribute('formTokenData', ['dummy']);
        $this->BcCkeditor->getView()->setRequest($request);
        $this->BcCkeditor->BcAdminForm->create();

        $originalLocale = I18n::getLocale();
        try {
            I18n::setLocale('en_US');
            $this->execPrivateMethod($this->BcCkeditor, 'build', ['Page.contents', []]);
            $jsResult = $this->BcCkeditor->getView()->fetch('script');
            $editorLanguagePath = Plugin::path('BcAdminThird') . 'webroot' . DS . 'js' . DS . 'vendor' . DS . 'ckeditor' . DS . 'lang' . DS . 'en.js';
            $this->assertFileExists($editorLanguagePath);
            $this->assertStringContainsString('"language":"en"', $jsResult);
        } finally {
            I18n::setLocale($originalLocale);
        }
    }

    /**
     * Test build falls back to ja for unsupported locale
     */
    public function testBuildEditorLanguageFallbackToJa()
    {
        $this->BcCkeditor->getView()->setTheme('BcAdminThird');
        $request = $this->BcCkeditor->getView()->getRequest()->withAttribute('formTokenData', ['dummy']);
        $this->BcCkeditor->getView()->setRequest($request);
        $this->BcCkeditor->BcAdminForm->create();

        $originalLocale = I18n::getLocale();
        try {
            I18n::setLocale('fr_FR');
            $this->execPrivateMethod($this->BcCkeditor, 'build', ['Page.contents', []]);
            $jsResult = $this->BcCkeditor->getView()->fetch('script');
            $this->assertStringContainsString('"language":"ja"', $jsResult);
        } finally {
            I18n::setLocale($originalLocale);
        }
    }

    /**
     * Test setEditorToolbar
     */
    public function testSetEditorToolbar()
    {
        $options = $this->BcCkeditor->setEditorToolbar(['editorToolbar' => [['Bold']]]);
        $this->assertEquals(['editorToolbar' => [['Bold']]], $options);
        $options = $this->BcCkeditor->setEditorToolbar([
            'editorToolbar' => [['Bold']],
            'editorUseTemplates' => false,
            'editorToolType' => 'simple'
        ]);
        $this->assertIsArray($options['editorToolbar']);
        (new \BcEditorTemplate\BcEditorTemplatePlugin())->install(['connection' => 'test']);
        $options = $this->BcCkeditor->setEditorToolbar([
            'editorToolbar' => [],
            'editorUseTemplates' => true,
            'editorToolType' => 'simple'
        ]);
        $this->assertContains('Templates', $options['editorToolbar'][0]);
        $options = $this->BcCkeditor->setEditorToolbar([
            'editorToolbar' => [],
            'editorUseTemplates' => true,
            'editorToolType' => 'normal'
        ]);
        $this->assertContains('Templates', $options['editorToolbar'][1]);
    }

    /**
     * Test setDraft
     */
    public function testSetDraft()
    {
        $request = $this->BcCkeditor->getView()->getRequest()->withAttribute('formTokenData', ['dummy']);
        $this->BcCkeditor->getView()->setRequest($request);
        $this->BcCkeditor->BcAdminForm->create();

        $options = [
            'editorToolbar' => [['Bold']],
            'editorDisableCopyDraft' => ['test draft'],
            'editorDisableCopyPublish' => ['test publish'],
            'editorDraftField' => 'test',
        ];
        $result = $this->BcCkeditor->setDraft('contents', $options);
        $this->assertCount(5, $result['editorToolbar'][0]);

        $options = [
            'editorToolbar' => [['Bold']],
            'editorDisableCopyDraft' => [],
            'editorDisableCopyPublish' => [],
            'editorDraftField' => 'test',
        ];
        $result = $this->BcCkeditor->setDraft('contents', $options);
        $this->assertContains('CopyDraft', $result['editorToolbar'][0]);
        $this->assertContains('CopyPublish', $result['editorToolbar'][0]);
        $this->assertEquals('Contents', $result['publishAreaId']);
        $this->assertEquals('Test', $result['draftAreaId']);

        $result = $this->BcCkeditor->setDraft('page.contents', $options);
        $this->assertEquals('PageContents', $result['publishAreaId']);
        $this->assertEquals('PageTest', $result['draftAreaId']);
    }

    /**
     * Test getThemeEditorCsses
     */
    public function testGetThemeEditorCsses()
    {
        // テーマが無いサイトでは空
        $request = $this->getRequest('/baser/admin')->withAttribute('currentSite', new Site(['theme' => null, 'alias' => null]));
        $helper = new BcCkeditorHelper(new BcAdminAppView($request));
        $this->assertSame([], $helper->getThemeEditorCsses());

        // 別名のあるサイトで、テーマに別名用の editor.css が無く、テーマ直下の css/editor.css だけある場合（BcFront）
        // 別名用の候補を除いたあとも、添字が 0 から詰まった配列で返り、JSON にしても配列になること
        $request = $this->getRequest('/baser/admin')->withAttribute('currentSite', new Site(['theme' => 'BcFront', 'alias' => 'en']));
        $helper = new BcCkeditorHelper(new BcAdminAppView($request));
        $result = $helper->getThemeEditorCsses();
        $this->assertCount(1, $result);
        $this->assertTrue(array_is_list($result));
        $this->assertStringEndsWith('css/editor.css', $result[0]);
        $this->assertStringStartsWith('[', json_encode($result));
    }

    /**
     * Test createDomId
     */

    public function test_createDomId()
    {
        //the field is empty
        $rs = $this->BcCkeditor->createDomId('');
        $this->assertEmpty($rs);

        //the field is not empty
        $rs = $this->BcCkeditor->createDomId('Page.contents');
        $this->assertEquals('PageContents', $rs);
    }

}
