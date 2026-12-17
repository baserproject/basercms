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

namespace BcBurgerEditor\Test\TestCase\Controller;

use BaserCore\Test\Factory\ContentFactory;
use BaserCore\Test\Factory\PageFactory;
use BaserCore\Test\Factory\PluginFactory;
use BaserCore\Test\Factory\SiteFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\Test\Scenario\RootContentScenario;
use BaserCore\TestSuite\BcTestCase;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * 公開側の固定ページを、メインサイト・サブサイトで表示したときの BurgerEditor の出力を確認する
 */
class FrontPageTest extends BcTestCase
{

    use ScenarioAwareTrait;

    /**
     * setUp
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->loadFixtureScenario(InitAppScenario::class);
        // イベントリスナーは、有効なプラグインにだけ登録される。本プラグインは tests/bootstrap.php の一覧に含まれないため、
        // リクエストごとに生成される app で有効になるよう、プラグインのデータを作成する
        PluginFactory::make(['name' => 'BcBurgerEditor', 'status' => true, 'priority' => 1])->persist();
    }

    /**
     * サイトのルートと、そのサイトの固定ページ（BurgerEditor のブロックを持つ）を作成する
     *
     * @param int $siteId サイト ID
     * @param string $siteUrl サイトのルートの URL（末尾にスラッシュ）
     * @param string $siteName サイトのルートの名前
     * @param int $id 固定ページ（コンテンツ）の ID
     * @return void
     */
    private function createPage(int $siteId, string $siteUrl, string $siteName, int $id): void
    {
        $this->loadFixtureScenario(RootContentScenario::class, $siteId, $siteId, $siteId === 1 ? null : 1, $siteName, $siteUrl);
        PageFactory::make([
            'id' => $id,
            'contents' => '<div data-bgb="wysiwyg"><p>bge-sample-text</p></div>',
            'draft' => '',
        ])->persist();
        ContentFactory::make(['plugin' => 'BaserCore', 'type' => 'Page'])
            ->treeNode($id, $siteId, $siteId, 'bge-test', $siteUrl . 'bge-test', $id, false, 'BGE test page')
            ->persist();
        $this->getTableLocator()->get('BaserCore.Contents')->recover();
    }

    /**
     * メインサイトの固定ページに、BurgerEditor の CSS・JS・ラッパーが出力される
     */
    public function test_mainSite()
    {
        $this->createPage(1, '/', '', 10);

        $this->get('/bge-test');

        $this->assertResponseOk();
        $body = (string)$this->_response->getBody();
        $this->assertStringContainsString('bge-sample-text', $body);
        $this->assertStringContainsString('bge-contents', $body);
        $this->assertStringContainsString('bge_style_default', $body);
        $this->assertStringContainsString('bge_functions.min.js', $body);
    }

    /**
     * サブサイトを作成する
     *
     * @param string $theme サブサイトのテーマ
     * @return void
     */
    private function createSubSite(string $theme): void
    {
        SiteFactory::make(['theme' => $theme])->english(2)->persist();
        $this->createPage(1, '/', '', 10);
        $this->createPage(2, '/en/', 'en', 11);
    }

    /**
     * サブサイト（エイリアス）の固定ページにも、BurgerEditor の CSS・JS・ラッパーが出力される
     */
    public function test_subSite()
    {
        $this->createSubSite('BcFront');

        $this->get('/en/bge-test');

        $this->assertResponseOk();
        $body = (string)$this->_response->getBody();
        $this->assertStringContainsString('bge-sample-text', $body);
        $this->assertStringContainsString('bge-contents', $body);
        $this->assertStringContainsString('bge_style_default', $body);
        $this->assertStringContainsString('bge_functions.min.js', $body);
        // 本文が、ラッパーで包まれている
        $this->assertStringContainsString('<div class="bge-contents">', $body);
    }

    /**
     * サブサイトに別のテーマを設定している場合は、そのテーマの bge_style.css を読み込む
     */
    public function test_subSite_ownTheme()
    {
        PluginFactory::make(['name' => 'BcColumn', 'status' => true, 'priority' => 2])->persist();
        $this->createSubSite('BcColumn');

        $this->get('/en/bge-test');

        $this->assertResponseOk();
        $this->assertStringContainsString('/bc_column/css/bge_style.css', (string)$this->_response->getBody());
    }

    /**
     * サブサイトのテーマの設定は、メインサイトの固定ページには影響しない
     */
    public function test_subSite_ownTheme_doesNotAffectMainSite()
    {
        PluginFactory::make(['name' => 'BcColumn', 'status' => true, 'priority' => 2])->persist();
        $this->createSubSite('BcColumn');

        $this->get('/bge-test');

        $this->assertResponseOk();
        $this->assertStringContainsString('bge-sample-text', (string)$this->_response->getBody());
        $this->assertStringNotContainsString('/bc_column/css/bge_style.css', (string)$this->_response->getBody());
    }

}
