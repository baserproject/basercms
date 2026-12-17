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

use BaserCore\Service\BcDatabaseServiceInterface;
use BaserCore\Test\Factory\ContentFactory;
use BaserCore\Test\Factory\SiteFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\Test\Scenario\PluginsScenario;
use BaserCore\Test\Scenario\SiteConfigsScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcContainerTrait;
use BcCustomContent\Service\CustomTablesServiceInterface;
use BcCustomContent\Test\Factory\CustomContentFactory;
use BcCustomContent\Test\Factory\CustomEntryFactory;
use BcCustomContent\Test\Factory\CustomFieldFactory;
use BcCustomContent\Test\Factory\CustomLinkFactory;
use Cake\Core\Configure;
use Cake\Core\Configure\Engine\PhpConfig;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * カスタムエントリーの編集画面（BurgerEditor）で、エントリーが属するサイトのテーマを使うことを確認する
 */
class CustomEntryThemeTest extends BcTestCase
{

    use ScenarioAwareTrait;
    use BcContainerTrait;

    /**
     * setUp
     */
    public function setUp(): void
    {
        parent::setUp();
        // 本プラグインは tests/bootstrap.php の一覧に含まれないため、リクエストごとに生成される app へ明示的に読み込ませる
        $this->appPluginsToLoad[] = 'BcBurgerEditor';
        $this->appPluginsToLoad[] = 'BcCcBurgerEditor';
        // プラグインの設定はテストプロセスには読み込まれないため明示的に読み込む
        if (Configure::read('Bge') === null) {
            if (!in_array('baser', Configure::configured(), true)) {
                Configure::config('baser', new PhpConfig());
            }
            Configure::load('BcBurgerEditor.setting', 'baser');
        }
        $this->loadFixtureScenario(PluginsScenario::class);
        $this->loadFixtureScenario(SiteConfigsScenario::class);
        $this->loadFixtureScenario(InitAppScenario::class);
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
     * サブサイトに属するカスタムコンテンツのエントリーを、メインサイトを選択した状態で編集する
     *
     * 管理画面で選択中のサイト（currentSite）はメインサイトのままでも、
     * エントリーが属するサブサイトのテーマの CSS をエディタへ渡す。
     */
    public function test_customEntriesEdit_ofSubSite()
    {
        SiteFactory::make(['id' => 2, 'name' => 'sub', 'alias' => 'sub', 'theme' => 'BcColumn', 'main_site_id' => 1])->persist();

        $this->getService(CustomTablesServiceInterface::class)->create([
            'id' => 1,
            // CustomEntryFactory がこのテーブル名（custom_entry_1_recruit_categories）を前提としている
            'name' => 'recruit_categories',
            'title' => 'テーマ確認',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        CustomFieldFactory::make(['id' => 1, 'name' => 'body', 'title' => '本文', 'type' => 'BcCcBurgerEditor'])->persist();
        CustomLinkFactory::make(['id' => 1, 'custom_table_id' => 1, 'custom_field_id' => 1, 'name' => 'body', 'title' => '本文'])->persist();
        CustomContentFactory::make(['id' => 1, 'custom_table_id' => 1, 'template' => 'default'])->persist();
        ContentFactory::make([
            'id' => 100, 'url' => '/sub/test/', 'name' => 'test', 'plugin' => 'BcCustomContent', 'type' => 'CustomContent',
            'site_id' => 2, 'parent_id' => null, 'title' => 'サブサイトのカスタムコンテンツ',
            'lft' => 1, 'rght' => 2, 'entity_id' => 1, 'level' => 1, 'layout_template' => 'default', 'status' => true,
        ])->persist();
        CustomEntryFactory::make(['id' => 1, 'custom_table_id' => 1, 'title' => 'エントリー'])->persist();

        $this->loginAdmin($this->getRequest('/'));
        $this->get('/baser/admin/bc-custom-content/custom_entries/edit/1/1');
        $this->assertResponseOk();

        $config = $this->extractBgeConfig();
        $this->assertSame(['/bc_column/css/bge_style.css'], $config['utility']['cssList']);
    }

}
