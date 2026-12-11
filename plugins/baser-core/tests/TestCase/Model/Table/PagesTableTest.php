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

namespace BaserCore\Test\TestCase\Model\Table;

use ArrayObject;
use BaserCore\Model\Entity\Page;
use BaserCore\Model\Table\PagesTable;
use BaserCore\Test\Scenario\ContentsScenario;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\Test\Scenario\PagesScenario;
use BaserCore\Test\Scenario\SitesScenario;
use Cake\Event\Event;
use Cake\ORM\Entity;
use Cake\Validation\Validator;
use BaserCore\TestSuite\BcTestCase;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * Class PagesTable Test
 *
 * @property Page $Page
 */
class PagesTableTest extends BcTestCase
{

    /**
     * ScenarioAwareTrait
     */
    use ScenarioAwareTrait;

    /**
     * setUp
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->Pages = $this->getTableLocator()->get('BaserCore.Pages');
        $this->SearchIndexes = $this->getTableLocator()->get('BcSearchIndex.SearchIndexes');
    }

    /**
     * tearDown
     *
     * @return void
     */
    public function tearDown(): void
    {
        unset($this->Pages, $this->SearchIndexes);
        parent::tearDown();
    }

    /**
     * testInitialize
     *
     * @return void
     */
    public function testInitialize()
    {
        $this->assertTrue($this->Pages->hasBehavior('BcContents'));
        $this->assertTrue($this->Pages->hasBehavior('BcSearchIndexManager'));
        $this->assertTrue($this->Pages->hasBehavior('Timestamp'));
    }

    /**
     * testValidationDefault
     *
     * @return void
     */
    public function testValidationDefault()
    {
        $validator = $this->Pages->validationDefault(new Validator());
        $fields = [];
        foreach($validator->getIterator() as $key => $value) {
            $fields[] = $key;
        }
        $this->assertEquals(['id','contents', 'draft', 'page_template'], $fields);

        $errors = $validator->validate([
            'draft' => '<?php echo $test; ?>'
        ]);
        $this->assertEquals('草稿欄でスクリプトの入力は許可されていません。', current($errors['draft']));
    }

    public function test既存ページチェック正常()
    {
        $this->markTestIncomplete('このテストは、まだ実装されていません。');
        $this->Pages->create([
            'Page' => [
                'name' => 'test',
                'page_category_id' => '1',
            ]
        ]);
        $this->assertTrue($this->Pages->validates());
    }

    /**
     * スクリプトがが埋め込まれているかチェックする
     * - 管理グループの場合は無条件に true を返却
     * - 管理グループ以外の場合に許可されている場合は無条件に true を返却
     * @param array $check
     * @param bool $expected
     * @dataProvider cotainsScriptRegularDataProvider
     */
    public function testCotainsScriptRegular($check, $expected)
    {
        $this->markTestIncomplete('このテストは、まだ実装されていません。');
        $allowedPhpOtherThanAdmins = Configure::read('BcApp.allowedPhpOtherThanAdmins');
        Configure::write('BcApp.allowedPhpOtherThanAdmins', false);
        $this->Pages->create([
            'Page' => [
                'name' => 'test',
                'contents' => $check,
            ]
        ]);
        $this->assertEquals($expected, $this->Pages->validates());
        Configure::write('BcApp.allowedPhpOtherThanAdmins', $allowedPhpOtherThanAdmins);
    }

    public static function cotainsScriptRegularDataProvider()
    {
        return [
            ['<?php echo "正しい"; ?>', false],
            ['<?PHP echo "正しい"; ?>', false],
            ['<script></script>', false],
            ['<a onclick="alert(\'test\')>"', false],
            ['<img onMouseOver="">', false],
            ['<a href="javascript:alert(\'test\')">', false],
            ['<a href=\'javascript:alert("test")\'>', false],
            ['<a href="https://basercms.net">baserCMS<\/a>', true]
        ];
    }

    public function testCotainsScriptIrregular()
    {
        $this->markTestIncomplete('このテストは、まだ実装されていません。');
        $this->Pages->create([
            'Page' => [
                'name' => 'test',
                'contents' => '<?php ??>',
            ]
        ]);
        $this->assertFalse($this->Pages->validates());
        $this->assertArrayHasKey('contents', $this->Pages->validationErrors);
        $this->assertEquals("PHPの構文エラーです： \nPHP Parse error:  syntax error, unexpected '?' in - on line 1 \nErrors parsing -", current($this->Pages->validationErrors['contents']));
    }

    /**
     * 検索用データを生成する
     */
    public function testCreateSearchIndex()
    {
        $this->loadFixtureScenario(PagesScenario::class);
        $this->loadFixtureScenario(SitesScenario::class);
        $this->loadFixtureScenario(ContentsScenario::class);
        $page = $this->Pages->find()->contain(['Contents' => ['Sites']])->first();
        $expected = [
            'model_id' => $page->id,
            'type' => 'ページ',
            'content_id' => $page->content->id,
            'title' => $page->content->title,
            'detail' => $page->contents,
            'url' => $page->content->url,
            'status' => $page->content->status,
            'site_id' => $page->content->site_id,
            'publish_begin' => $page->content->publish_begin ?? '',
            'publish_end' => $page->content->publish_end ?? '',
        ];
        $result = $this->Pages->createSearchIndex($page);
        $this->assertEquals($expected, $result, '検索用データを正しく生成できません');
    }

            /**
     * ページデータをコピーする
     *
     * @param array $postData 送信するデータ
     * @dataProvider copyDataProvider
     */
    public function testCopy($id, $newParentId, $newTitle, $newAuthorId, $newSiteId)
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(PagesScenario::class);
        $this->loadFixtureScenario(ContentsScenario::class);
        $sourcePage = $this->Pages->get($id, contain: ['Contents']);
        $contents = $this->getTableLocator()->get('BaserCore.Contents');
        $contents->updateAll(['layout_template' => 'page_layout'], ['id' => $sourcePage->content->id]);
        $this->loginAdmin($this->getRequest());
        $result = $this->Pages->copy($id, $newParentId, $newTitle, $newAuthorId, $newSiteId);
        $page = $this->Pages->get($result->id, contain: ['Contents' => ['Sites']]);
        $this->assertStringContainsString("_2", $page->content->name);
        $this->assertEquals("hoge1", $page->content->title);
        $this->assertEquals(10, $page->content->author_id);
        $this->assertEquals('page_layout', $page->content->layout_template);
    }

    public static function copyDataProvider()
    {
        return [
            [2, 1, 'hoge1', 10, 1]
        ];
    }

    /**
     * コピー時にアイキャッチ画像が新IDでリネームコピーされること
     *
     * @return void
     */
    public function testCopyEyecatch()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(PagesScenario::class);
        $this->loadFixtureScenario(ContentsScenario::class);
        $this->loginAdmin($this->getRequest());

        $contentsTable = $this->getTableLocator()->get('BaserCore.Contents');
        $savePath = $contentsTable->getSaveDir();
        $source = $this->Pages->get(2, contain: ['Contents']);
        touch($savePath . 'test.png');
        $contentsTable->updateAll(['eyecatch' => 'test.png'], ['id' => $source->content->id]);

        $result = $this->Pages->copy(2, 1, 'hoge1', 10, 1);

        $newFileName = sprintf('%08d', $result->content->id) . '_eyecatch.png';
        $this->assertEquals($newFileName, $result->content->eyecatch);
        $this->assertFileExists($savePath . 'test.png');
        $this->assertFileExists($savePath . $newFileName);
        $page = $this->Pages->get($result->id, contain: ['Contents']);
        $this->assertEquals($newFileName, $page->content->eyecatch);

        @unlink($savePath . 'test.png');
        @unlink($savePath . $newFileName);
    }

    /**
     * test beforeSave
     * @return void
     */
    public function testBeforeSave()
    {
        $event = new Event("copy");
        $object = new ArrayObject();

        $data = new Entity([
            'test' => 'テストBeforeSave',
            'content' => [
                'title' => 'abc'
            ]
        ]);

        $this->Pages->beforeSave($event, $data, $object);
        $this->assertFalse($this->Pages->isExcluded());

        $this->Pages->searchIndexSaving = false;
        $this->Pages->beforeSave($event, $data, $object);
        $this->assertFalse($this->Pages->isExcluded());

        $data = new Entity([
            'test' => 'テストBeforeSave',
        ]);

        $this->Pages->searchIndexSaving = true;
        $this->Pages->beforeSave($event, $data, $object);
        $this->assertTrue($this->Pages->isExcluded());

        // 検索対象外のページの後に保存するページは、検索対象外にならない
        $data = new Entity([
            'test' => 'テストBeforeSave',
            'content' => [
                'title' => 'abc'
            ]
        ]);
        $this->Pages->beforeSave($event, $data, $object);
        $this->assertFalse($this->Pages->isExcluded());
    }

    /**
     * test validationDefault - page_template はテンプレート名として妥当な値のみ許可する
     */
    public function testValidationPageTemplate()
    {
        $validator = $this->Pages->getValidator('default');
        $errors = $validator->validate(['page_template' => 'default']);
        $this->assertArrayNotHasKey('page_template', $errors);
        $errors = $validator->validate(['page_template' => 'サービスページ']);
        $this->assertArrayNotHasKey('page_template', $errors);
        $errors = $validator->validate(['page_template' => '']);
        $this->assertArrayNotHasKey('page_template', $errors);
        $errors = $validator->validate(['page_template' => '../../../../config/app']);
        $this->assertArrayHasKey('regex', $errors['page_template']);
        // 「x」や「0」を含む名前は使える
        foreach (['program_index', 'page_01', 'x', '0'] as $template) {
            $errors = $validator->validate(['page_template' => $template]);
            $this->assertArrayNotHasKey('page_template', $errors, $template);
        }
        // バックスラッシュと NULL バイトは使えない
        foreach (['a\\b', "a\0b"] as $template) {
            $errors = $validator->validate(['page_template' => $template]);
            $this->assertArrayHasKey('regex', $errors['page_template']);
        }
    }
}
