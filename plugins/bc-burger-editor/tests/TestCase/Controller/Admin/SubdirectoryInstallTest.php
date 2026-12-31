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

namespace BcBurgerEditor\Test\TestCase\Controller\Admin;

use BaserCore\Test\Scenario\ContentFoldersScenario;
use BaserCore\Test\Scenario\ContentsScenario;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\Test\Scenario\PagesScenario;
use BaserCore\Test\Scenario\PluginsScenario;
use BaserCore\Test\Scenario\SiteConfigsScenario;
use BaserCore\TestSuite\BcTestCase;
use Cake\Core\Configure;
use Cake\Core\Configure\Engine\PhpConfig;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * サブディレクトリに設置した場合の、固定ページ編集画面（エディタ）の出力を確認する
 */
class SubdirectoryInstallTest extends BcTestCase
{

    use ScenarioAwareTrait;

    /**
     * テスト前の App.base
     *
     * @var string|false|null
     */
    private $originalAppBase;

    /**
     * setUp
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->originalAppBase = Configure::read('App.base');
        // 本プラグインは tests/bootstrap.php の一覧に含まれないため、リクエストごとに生成される app へ明示的に読み込ませる
        $this->appPluginsToLoad[] = 'BcBurgerEditor';
        // プラグインの設定はテストプロセスには読み込まれないため明示的に読み込む
        if (Configure::read('Bge') === null) {
            if (!in_array('baser', Configure::configured(), true)) {
                Configure::config('baser', new PhpConfig());
            }
            Configure::load('BcBurgerEditor.setting', 'baser');
        }
        $this->loadFixtureScenario(PluginsScenario::class);
        $this->loadFixtureScenario(SiteConfigsScenario::class);
        $this->loadFixtureScenario(ContentFoldersScenario::class);
        $this->loadFixtureScenario(ContentsScenario::class);
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(PagesScenario::class);
        $this->getTableLocator()->get('BaserCore.SiteConfigs')->saveKeyValue(['editor' => 'BcBurgerEditor.BurgerEditor']);
    }

    /**
     * tearDown
     *
     * Configure はテスト間で自動的に戻らないため、書き換えた App.base を元に戻す
     */
    public function tearDown(): void
    {
        Configure::write('App.base', $this->originalAppBase);
        parent::tearDown();
    }

    /**
     * 編集画面の HTML からエディタへ渡す設定（bge-config）を取り出す
     *
     * @return array
     */
    private function extractBgeConfig(): array
    {
        $body = (string)$this->_response->getBody();
        $this->assertSame(1, preg_match('#<script id="bge-config" type="application/json">(.*?)</script>#s', $body, $matches), 'bge-config が出力されていません');
        return json_decode($matches[1], true);
    }

    /**
     * 編集対象の固定ページの ID を取得する
     *
     * @return int
     */
    private function getPageId(): int
    {
        return $this->getTableLocator()->get('BaserCore.Pages')->find()->orderBy(['id' => 'ASC'])->firstOrFail()->id;
    }

    /**
     * 設置先がドメイン直下の場合の編集画面
     */
    public function test_pagesEdit()
    {
        $this->loginAdmin($this->getRequest('/'));
        $this->get('/baser/admin/baser-core/pages/edit/' . $this->getPageId());
        $this->assertResponseOk();

        $config = $this->extractBgeConfig();
        $this->assertSame(['/bc_front/css/bge_style.css'], $config['utility']['cssList']);
        $this->assertSame('/baser/admin/bc-burger-editor/burger_editor/img_list', $config['api']['imgList']);
    }

    /**
     * サブディレクトリに設置した場合は、エディタへ渡す URL のすべてに設置先のパスが付く
     */
    public function test_pagesEdit_inSubdirectory()
    {
        Configure::write('App.base', '/cms');
        $this->loginAdmin($this->getRequest('/', [], 'GET', ['base' => '/cms', 'webroot' => '/cms/']));
        $this->get('/baser/admin/baser-core/pages/edit/' . $this->getPageId());
        $this->assertResponseOk();

        $config = $this->extractBgeConfig();
        $this->assertSame(['/cms/bc_front/css/bge_style.css'], $config['utility']['cssList']);
        foreach($config['api'] as $name => $url) {
            $this->assertStringStartsWith('/cms/baser/admin/', $url, "api.{$name} に設置先のパスが付いていません");
        }
        // 二重に付いていないこと
        $this->assertStringNotContainsString('/cms/cms/', (string)$this->_response->getBody());
    }

}
