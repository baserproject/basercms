<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) baserCMS Users Community <https://basercms.net/community/>
 *
 * @copyright       Copyright (c) baserCMS Users Community
 * @link            https://basercms.net baserCMS Project
 * @since           baserCMS v 3.0.0
 * @license         https://basercms.net/license/index.html
 */

namespace BcCustomContent\Test\TestCase\View\Helper;

use BaserCore\Service\BcDatabaseServiceInterface;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\Test\Factory\ContentFactory;
use BaserCore\TestSuite\BcTestCase;
use BcCustomContent\Model\Entity\CustomEntry;
use BcCustomContent\Service\CustomContentsServiceInterface;
use BcCustomContent\Service\CustomEntriesServiceInterface;
use BcCustomContent\Service\CustomTablesServiceInterface;
use BcCustomContent\Test\Factory\CustomEntryFactory;
use BcCustomContent\Test\Factory\CustomFieldFactory;
use BcCustomContent\Test\Factory\CustomLinkFactory;
use BcCustomContent\Test\Factory\CustomContentFactory;
use BcCustomContent\Test\Scenario\CustomContentsScenario;
use BcCustomContent\Test\Scenario\CustomFieldsScenario;
use BcCustomContent\Test\Scenario\CustomEntriesScenario;
use BcCustomContent\View\Helper\CustomContentHelper;
use Cake\Core\Configure;
use Cake\View\View;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * Blog helper library.
 *
 * @property CustomContentHelper $CustomContentHelper
 */
class CustomContentHelperTest extends BcTestCase
{

    /**
     * Trait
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
        $view = new View($this->getRequest());
        $this->CustomContentHelper = new CustomContentHelper($view);
    }

    /**
     * tearDown
     *
     * @return void
     */
    public function tearDown(): void
    {
        parent::tearDown();
    }

    /**
     * test getTitle
     */
    public function test_getTitle()
    {
        //データ生成
        $this->loadFixtureScenario(CustomContentsScenario::class);

        //currentContentをセット
        $customContentsService = $this->getService(CustomContentsServiceInterface::class);
        $customContent = $customContentsService->get(1);
        $view = new View($this->getRequest()->withAttribute('currentContent', $customContent->content));
        $this->CustomContentHelper = new CustomContentHelper($view);

        //対象メソッドをコール
        $rs = $this->CustomContentHelper->getTitle();
        //戻り値を確認
        $this->assertEquals('サービスタイトル', $rs);

        // タイトルはエスケープされる（格納型 XSS 対策）
        $customContent->content->title = 'title<script>alert(1)</script>';
        $view = new View($this->getRequest()->withAttribute('currentContent', $customContent->content));
        $this->CustomContentHelper = new CustomContentHelper($view);
        $this->assertEquals('title&lt;script&gt;alert(1)&lt;/script&gt;', $this->CustomContentHelper->getTitle());
    }

    /**
     * test descriptionExists
     */
    public function test_descriptionExists()
    {
        //check description exists
        $customContent = CustomContentFactory::make([
            'id' => 1,
            'description' => 'test',
            'content' => ContentFactory::make([
                'plugin' => 'BcCustomContent',
                'type' => 'CustomContent',
                'site_id' => 1,
                'entity_id' => 4,
            ])->getEntity()
        ])->getEntity();
        $rs = $this->CustomContentHelper->descriptionExists($customContent);
        //check result value
        $this->assertTrue($rs);
        //check description not exists
        $customContent = CustomContentFactory::make([
            'id' => 1,
            'description' => null,
            'content' => ContentFactory::make([
                'plugin' => 'BcCustomContent',
                'type' => 'CustomContent',
                'site_id' => 1,
                'entity_id' => 4,
            ])->getEntity()
        ])->getEntity();
        $rs = $this->CustomContentHelper->descriptionExists($customContent);
        //check result value
        $this->assertFalse($rs);
    }

    /**
     * test getDescription
     */
    public function test_getDescription()
    {
        //with description is null
        $customContent = CustomContentFactory::make(['description' => null])->getEntity();
        $rs = $this->CustomContentHelper->getDescription($customContent);
        $this->assertEquals('', $rs);

        //with description is not null
        $customContent = CustomContentFactory::make(['description' => 'test'])->getEntity();
        $rs = $this->CustomContentHelper->getDescription($customContent);
        $this->assertEquals('test', $rs);
    }

    /**
     * test getEntryTitle
     */
    public function test_getEntryTitle()
    {
        //サービスクラス
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        $customEntriesService = $this->getService(CustomEntriesServiceInterface::class);

        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);

        //データ生成
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);

        $customEntriesService->setup(1);

        //対象メソッドをコール
        $rs = $this->CustomContentHelper->getEntryTitle($customEntriesService->get(1));
        //戻り値を確認
        $this->assertEquals('Webエンジニア・Webプログラマー', $rs);

        //不要なテーブルを削除
        $dataBaseService->dropTable('custom_entry_1_recruit_categories');
    }

    /**
     * test getPublished
     */
    public function test_getPublished()
    {
        //サービスクラス
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        $customEntriesService = $this->getService(CustomEntriesServiceInterface::class);

        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);

        //データ生成
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);

        $customEntriesService->setup(1);

        //対象メソッドをコール
        $rs = $this->CustomContentHelper->getPublished($customEntriesService->get(1));
        //戻り値を確認
        $this->assertEquals('2023-01-30 07:09:22', $rs);

        //不要なテーブルを削除
        $dataBaseService->dropTable('custom_entry_1_recruit_categories');
    }

    /**
     * test getFieldTitle
     */
    public function test_getFieldTitle()
    {
        //サービスをコル
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        $customContentsService = $this->getService(CustomContentsServiceInterface::class);

        //データを生成
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomFieldsScenario::class);
        //テストデータを生成
        $customTable->create([
            'type' => 'contact',
            'name' => 'contact',
            'title' => 'お問い合わせタイトル',
            'display_field' => 'title'
        ]);

        $rs = $this->CustomContentHelper->getFieldTitle($customContentsService->get(1), 'recruit_category');
        //戻り値を確認
        $this->assertEquals('求人分類', $rs);

        //不要なテーブルを削除
        $dataBaseService->dropTable('custom_entry_1_contact');
    }

    /**
     * test getFieldValue
     * @param string $displayFront
     * @param string $fieldType
     * @param string $requestUrl
     * @param string $fieldName
     * @param string $fieldValue
     * @param array $options
     * @param string $expect
     * @dataProvider getFieldValueDataProvider
     */
    public function test_getFieldValue($displayFront, $fieldType, $requestUrl, $fieldName, $fieldValue, $options, $expect)
    {
        //plugin BcCcRelatedを追加
        Configure::write('BcCustomContent.fieldTypes.BcCcRelated', ['category' => '選択', 'label' => '関連データ', 'columnType' => 'string', 'controlType' => 'select', 'preview' => true, 'loop' => true]);
        //サービスをコル
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        $customContentsService = $this->getService(CustomContentsServiceInterface::class);

        //テストデータを生成
        $customTable->create(['id' => 1, 'type' => 'recruit_category', 'name' => 'recruit_categories', 'display_field' => 'name']);
        //データを生成
        CustomContentFactory::make(['id' => 1, 'custom_table_id' => 1, 'recruit_category' => 'test'])->persist();
        ContentFactory::make(['id' => 100, 'plugin' => 'BcCustomContent', 'type' => 'CustomContent', 'site_id' => 1, 'entity_id' => 1])->persist();
        CustomFieldFactory::make(['id' => 1, 'name' => 'recruit_category', 'type' => $fieldType, 'meta' => '{"BcCcRelated":{"custom_table_id":"1","filter_name":"","filter_value":""}}'])->persist();
        CustomEntryFactory::make(['id' => 1, 'custom_table_id' => 1, 'name' => 'プログラマー'])->persist();
        CustomLinkFactory::make([
            'id' => 1,
            'custom_table_id' => 1,
            'custom_field_id' => 1,
            'name' => 'recruit_category',
            'before_head' => true,
            'before_linefeed' => true,
            'after_head' => true,
            'after_linefeed' => true,
            'display_front' => $displayFront
        ])->persist();

        $this->getRequest($requestUrl);

        //currentContentをセット
        $customContent = $customContentsService->get(1);
        $view = new View($this->getRequest($requestUrl)->withAttribute('currentContent', $customContent->content));
        $this->CustomContentHelper = new CustomContentHelper($view);

        $rs = $this->CustomContentHelper->getFieldValue(['custom_table_id' => 1, 'recruit_category' => $fieldValue], $fieldName, $options);
        //戻り値を確認
        $this->assertEquals($expect, $rs);

        //不要なテーブルを削除
        $dataBaseService->dropTable('custom_entry_1_recruit_categories');
    }

    public static function getFieldValueDataProvider()
    {
        return [
            [null, 'group', '/', 'recruit_category', 'test', [], ''], //$customLink->display_front = null
            [true, 'group', '/', 'recruit_category', 'test', [], 'test'], //$customLink->display_front != null && $field->type === 'group'
            [true, 'BcCcRelated', '/', 'recruit_category', 1, [], 'プログラマー'], //$customLink->display_front != null && $field->type === 'group' && isAdminSystem = false
            [true, 'BcCcRelated', '/baser/admin', 'recruit_category', 1, [], '<br>1&nbsp;プログラマー&nbsp;1<br>'], //isAdminSystem = true &&　全て$options=true
            [true, 'BcCcRelated', '/baser/admin', 'recruit_category', 1, ['beforeHead' => false], '<br>プログラマー&nbsp;1<br>'], //isAdminSystem = true && beforeHead = false
            [true, 'BcCcRelated', '/baser/admin', 'recruit_category', 1, ['beforeLinefeed' => false], '1&nbsp;プログラマー&nbsp;1<br>'], //isAdminSystem = true && beforeLinefeed = false
            [true, 'BcCcRelated', '/baser/admin', 'recruit_category', 1, ['afterHead' => false], '<br>1&nbsp;プログラマー<br>'], //isAdminSystem = true && afterHead = false
            [true, 'BcCcRelated', '/baser/admin', 'recruit_category', 1, ['afterLinefeed' => false], '<br>1&nbsp;プログラマー&nbsp;1'], //isAdminSystem = true && afterLinefeed = false
            [true, 'BcCcText', '/', 'recruit_category', '<strong>タグ</strong>', [], '&lt;strong&gt;タグ&lt;/strong&gt;'], // デフォルトではエスケープされる
            [true, 'BcCcTextarea', '/', 'recruit_category', '<strong>タグ</strong>', [], '&lt;strong&gt;タグ&lt;/strong&gt;'], // デフォルトではエスケープされる
            [true, 'BcCcText', '/', 'recruit_category', '<strong>タグ</strong>', ['escape' => false], '<strong>タグ</strong>'], // escape=false でタグを保持
            [true, 'BcCcTextarea', '/', 'recruit_category', '<strong>タグ</strong>', ['escape' => false], '<strong>タグ</strong>'], // escape=false でタグを保持
            [true, 'BcCcText', '/', 'recruit_category', null, ['escape' => false], ''], // 空値でも例外にならない
            [true, 'BcCcTextarea', '/', 'recruit_category', null, ['escape' => false], ''], // 空値でも例外にならない
        ];
    }

    /**
     * test getFieldValue
     *
     * 関連データの表示名は、デフォルトでエスケープされる
     */
    public function test_getFieldValue_escapesRelatedDisplayField()
    {
        Configure::write('BcCustomContent.fieldTypes.BcCcRelated', ['category' => '選択', 'label' => '関連データ', 'columnType' => 'string', 'controlType' => 'select', 'preview' => true, 'loop' => true]);
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        $customContentsService = $this->getService(CustomContentsServiceInterface::class);

        $customTable->create(['id' => 1, 'type' => 'recruit_category', 'name' => 'recruit_categories', 'display_field' => 'name']);
        CustomContentFactory::make(['id' => 1, 'custom_table_id' => 1])->persist();
        ContentFactory::make(['id' => 100, 'plugin' => 'BcCustomContent', 'type' => 'CustomContent', 'site_id' => 1, 'entity_id' => 1])->persist();
        CustomFieldFactory::make(['id' => 1, 'name' => 'recruit_category', 'type' => 'BcCcRelated', 'meta' => '{"BcCcRelated":{"custom_table_id":"1","filter_name":"","filter_value":""}}'])->persist();
        CustomEntryFactory::make(['id' => 1, 'custom_table_id' => 1, 'name' => '<b>プログラマー</b>'])->persist();
        CustomEntryFactory::make(['id' => 2, 'custom_table_id' => 1, 'name' => '<i>デザイナー</i>'])->persist();
        CustomLinkFactory::make([
            'id' => 1,
            'custom_table_id' => 1,
            'custom_field_id' => 1,
            'name' => 'recruit_category',
            'display_front' => true
        ])->persist();

        $customContent = $customContentsService->get(1);
        $view = new View($this->getRequest('/')->withAttribute('currentContent', $customContent->content));
        $this->CustomContentHelper = new CustomContentHelper($view);

        // 単一
        $rs = $this->CustomContentHelper->getFieldValue(['custom_table_id' => 1, 'recruit_category' => 1], 'recruit_category');
        $this->assertEquals('&lt;b&gt;プログラマー&lt;/b&gt;', $rs);
        // 複数
        $rs = $this->CustomContentHelper->getFieldValue(['custom_table_id' => 1, 'recruit_category' => [1, 2]], 'recruit_category');
        $this->assertEquals('&lt;b&gt;プログラマー&lt;/b&gt; / &lt;i&gt;デザイナー&lt;/i&gt;', $rs);
        // escape=false でタグを保持
        $rs = $this->CustomContentHelper->getFieldValue(['custom_table_id' => 1, 'recruit_category' => 1], 'recruit_category', ['escape' => false]);
        $this->assertEquals('<b>プログラマー</b>', $rs);

        $dataBaseService->dropTable('custom_entry_1_recruit_categories');
    }

    /**
     * test getFieldValue
     *
     * マルチチェックボックスは選択肢のラベルを返し、選択肢にない値は表示しない
     * @param mixed $fieldValue
     * @param string $expect
     * @dataProvider getFieldValueMultipleDataProvider
     */
    public function test_getFieldValue_multiple($fieldValue, $expect)
    {
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        $customContentsService = $this->getService(CustomContentsServiceInterface::class);

        $customTable->create(['id' => 1, 'type' => 'recruit_category', 'name' => 'recruit_categories', 'display_field' => 'name']);
        CustomContentFactory::make(['id' => 1, 'custom_table_id' => 1])->persist();
        ContentFactory::make(['id' => 100, 'plugin' => 'BcCustomContent', 'type' => 'CustomContent', 'site_id' => 1, 'entity_id' => 1])->persist();
        CustomFieldFactory::make(['id' => 1, 'name' => 'recruit_category', 'type' => 'BcCcMultiple', 'source' => "東京:1\n大阪:2\n福岡:3"])->persist();
        CustomLinkFactory::make([
            'id' => 1,
            'custom_table_id' => 1,
            'custom_field_id' => 1,
            'name' => 'recruit_category',
            'display_front' => true
        ])->persist();

        $customContent = $customContentsService->get(1);
        $view = new View($this->getRequest('/')->withAttribute('currentContent', $customContent->content));
        $this->CustomContentHelper = new CustomContentHelper($view);

        $rs = $this->CustomContentHelper->getFieldValue(['custom_table_id' => 1, 'recruit_category' => $fieldValue], 'recruit_category');
        $this->assertSame($expect, $rs);

        $dataBaseService->dropTable('custom_entry_1_recruit_categories');
    }

    public static function getFieldValueMultipleDataProvider()
    {
        return [
            [['1', '3'], '東京 / 福岡'], // 配列はラベルに変換する
            ['2', '大阪'], // 文字列も選択肢のキーとして扱う
            [['1', '9', '3'], '東京 / 福岡'], // 選択肢にない値は表示しない
            ['<img src=x onerror=alert(1)>', ''], // 選択肢にない文字列は表示しない
            [['1', ['2']], '東京'], // 入れ子の配列は無視する
            ['', ''],
        ];
    }

    /**
     * test getLink
     */
    public function test_getLink()
    {
        //サービスをコル
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTable = $this->getService(CustomTablesServiceInterface::class);

        //データを生成
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomFieldsScenario::class);
        //テストデータを生成
        $customTable->create([
            'type' => 'contact',
            'name' => 'contact',
            'title' => 'お問い合わせタイトル',
            'display_field' => 'title'
        ]);

        //$fieldNameが存在した場合、
        $rs = $this->CustomContentHelper->getLink(1, 'recruit_category');
        //戻り値を確認
        $this->assertEquals('recruit_category', $rs->name);
        $this->assertEquals('求人分類', $rs->title);

        //$fieldNameが存在しない場合、
        $rs = $this->CustomContentHelper->getLink(1, 'category');
        //戻り値を確認
        $this->assertFalse($rs);

        //続けて別のテーブルを指定した場合、
        $this->assertFalse($this->CustomContentHelper->getLink(2, 'recruit_category'));
        CustomLinkFactory::make(['id' => 3, 'custom_table_id' => 2, 'custom_field_id' => 1, 'name' => 'recruit_category', 'title' => '別テーブルの分類'])->persist();
        $this->CustomContentHelper->clearCacheLinks();
        $this->assertEquals('求人分類', $this->CustomContentHelper->getLink(1, 'recruit_category')->title);
        $this->assertEquals('別テーブルの分類', $this->CustomContentHelper->getLink(2, 'recruit_category')->title);

        //不要なテーブルを削除
        $dataBaseService->dropTable('custom_entry_1_contact');
    }

    /**
     * test getField
     */
    public function test_getField()
    {
        //サービスをコル
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTable = $this->getService(CustomTablesServiceInterface::class);

        //データを生成
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomFieldsScenario::class);
        //テストデータを生成
        $customTable->create([
            'type' => 'contact',
            'name' => 'contact',
            'title' => 'お問い合わせタイトル',
            'display_field' => 'title'
        ]);

        //$fieldNameが存在した場合、
        $rs = $this->CustomContentHelper->getField(1, 'recruit_category');
        $this->assertEquals('recruit_category', $rs->name);

        //$fieldNameが存在しない場合、
        $rs = $this->CustomContentHelper->getField(1, 'category');
        $this->assertFalse($rs);

        //不要なテーブルを削除
        $dataBaseService->dropTable('custom_entry_1_contact');
    }

    /**
     * test isLoop
     */
    public function test_isLoop()
    {
        //サービスをコル
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        $customEntriesService = $this->getService(CustomEntriesServiceInterface::class);

        //テストデータを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories'
        ]);
        //データを生成
        $this->loadFixtureScenario(CustomContentsScenario::class);
        CustomFieldFactory::make([
            'id' => 1,
            'name' => 'recruit_category',
            'type' => 'group'
        ])->persist();
        CustomLinkFactory::make([
            'id' => 1,
            'custom_table_id' => 1,
            'custom_field_id' => 1,
            'use_loop' => true,
            'name' => 'recruit_category'
        ])->persist();
        CustomEntryFactory::make([
            'id' => 1,
            'custom_table_id' => 1
        ])->persist();

        $customEntriesService->setup(1);

        //trueを返す場合
        $rs = $this->CustomContentHelper->isLoop($customEntriesService->get(1), 'recruit_category');
        $this->assertTrue($rs);

        //falseを返す場合
        $rs = $this->CustomContentHelper->isLoop($customEntriesService->get(1), 'recruit');
        $this->assertFalse($rs);

        //不要なテーブルを削除
        $dataBaseService->dropTable('custom_entry_1_recruit_categories');
    }

    /**
     * test getLinks
     */
    public function test_getLinks()
    {
        //サービスをコル
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTable = $this->getService(CustomTablesServiceInterface::class);

        //データを生成
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomFieldsScenario::class);
        //テストデータを生成
        $customTable->create([
            'type' => 'contact',
            'name' => 'contact',
            'title' => 'お問い合わせタイトル',
            'display_field' => 'title'
        ]);

        CustomLinkFactory::make([
            'id' => 3,
            'custom_table_id' => 1,
            'custom_field_id' => 2,
            'parent_id' => 2,
            'lft' => 4,
            'rght' => 5,
        ])->persist();

        //$isThreaded = false 場合、
        $rs = $this->CustomContentHelper->getLinks(1, false);
        //戻り値を確認
        $this->assertCount(3, $rs);
        //親子関係のデータが取得しないか確認すること
        $customLinks = $rs->toArray();
        $this->assertArrayNotHasKey('children', $customLinks[1]);

        //$isThreaded = true 場合、
        $rs = $this->CustomContentHelper->getLinks(1);
        //戻り値を確認
        $this->assertCount(2, $rs);
        //親子関係のデータが取得できるか確認すること
        $customLinks = $rs->toArray();
        $this->assertCount(1, $customLinks[1]->children);

        //不要なテーブルを削除
        $dataBaseService->dropTable('custom_entry_1_contact');
    }

    /**
     * test getLinkChildren
     */
    public function test_getLinkChildren()
    {
        //サービスをコル
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTable = $this->getService(CustomTablesServiceInterface::class);

        //データを生成
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomFieldsScenario::class);
        //テストデータを生成
        $customTable->create([
            'type' => 'contact',
            'name' => 'contact',
            'title' => 'お問い合わせタイトル',
            'display_field' => 'title'
        ]);

        CustomLinkFactory::make([
            'id' => 3,
            'custom_table_id' => 1,
            'custom_field_id' => 2,
            'parent_id' => 2,
            'lft' => 4,
            'rght' => 5,
        ])->persist();

        //カスタムリンクの子がある場合、
        $rs = $this->CustomContentHelper->getLinkChildren(new CustomEntry(['custom_table_id' => 1]), 'feature')->toArray();
        //カスタムリンクの子を取得するできるか確認すること
        $this->assertEquals(3, $rs[0]->id);

        //カスタムリンクの子がない場合、
        $rs = $this->CustomContentHelper->getLinkChildren(new CustomEntry(['custom_table_id' => 1]), 'recruit_category');
        //カスタムリンクの子を取得するできるか確認すること
        $this->assertCount(0, $rs);

        //不要なテーブルを削除
        $dataBaseService->dropTable('custom_entry_1_contact');
    }

    /**
     * test clearCacheLinks
     */
    public function test_clearCacheLinks()
    {
        //サービスをコル
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTable = $this->getService(CustomTablesServiceInterface::class);

        //データを生成
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomFieldsScenario::class);
        //テストデータを生成
        $customTable->create([
            'type' => 'contact',
            'name' => 'contact',
            'title' => 'お問い合わせタイトル',
            'display_field' => 'title'
        ]);

        //getLink()メソッドを使ってcacheLinksをセット
        $this->CustomContentHelper->getLink(1, 'recruit_category');
        //関連リンクのエンティティキャッシュがあるか確認すること
        $this->assertCount(2, $this->getPrivateProperty($this->CustomContentHelper, 'cacheLinks')[1]);

        //関連リンクのエンティティキャッシュを削除するメソッドをコール
        $this->CustomContentHelper->clearCacheLinks();
        //関連リンクのエンティティキャッシュが削除できるか確認すること
        $this->assertEquals([], $this->getPrivateProperty($this->CustomContentHelper, 'cacheLinks'));

        //不要なテーブルを削除
        $dataBaseService->dropTable('custom_entry_1_contact');
    }

    /**
     * test isDisplayField
     */
    public function test_isDisplayField()
    {
        //サービスクラス
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        $customEntriesService = $this->getService(CustomEntriesServiceInterface::class);

        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);

        //データ生成
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomFieldsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);

        $customEntriesService->setup(1);

        //Trueを返す場合
        $rs = $this->CustomContentHelper->isDisplayField($customEntriesService->get(1), 'recruit_category');
        $this->assertTrue($rs);

        //Falseを返す場合
        $rs = $this->CustomContentHelper->isDisplayField($customEntriesService->get(1), 'feature');
        $this->assertFalse($rs);

        //不要なテーブルを削除
        $dataBaseService->dropTable('custom_entry_1_recruit_categories');
    }

    /**
     * test getFieldItemList
     */
    public function testGetFieldItemList()
    {
        // 準備
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        $customEntriesService = $this->getService(CustomEntriesServiceInterface::class);

        $customLink = CustomLinkFactory::make([
            'custom_table_id' => 1,
            'custom_field_id' => 1,
            'name' => 'category',
        ])->persist();
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);

        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomFieldsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);
        $customEntriesService->addFields(1, [$customLink]);

        $customEntriesService->setup(1);
        $customEntriesCategory = $customEntriesService->get(1);
        $arrayCategory = array_merge($customEntriesCategory->toArray(), ['category' => 1]);
        $customEntriesService->update($customEntriesCategory, $arrayCategory);

        // 存在するフィールド（リンクあり）
        $result = $this->CustomContentHelper->getFieldItemList(100, 'category');
        $this->assertEquals([
            '<a href="/test/archives/category/1">Webエンジニア・Webプログラマー</a>'
        ], $result);

        // コンテンツがフォルダの配下にある場合
        $contents = $this->getTableLocator()->get('BaserCore.Contents');
        $contents->updateAll(['url' => '/company/test/'], ['id' => 100]);
        $result = $this->CustomContentHelper->getFieldItemList(100, 'category');
        $this->assertEquals(['<a href="/company/test/archives/category/1">Webエンジニア・Webプログラマー</a>'], $result);
        $contents->updateAll(['url' => '/test/'], ['id' => 100]);

        // 存在するフィールド（リンクなし）
        $result = $this->CustomContentHelper->getFieldItemList(100, 'category', ['link' => false]);
        $this->assertEquals([
            'Webエンジニア・Webプログラマー'
        ], array_values($result));

        // 存在しないフィールド名を指定した場合
        $result = $this->CustomContentHelper->getFieldItemList(100, 'hoge', ['link' => false]);
        $this->assertEquals([], $result);

        // 存在しないコンテンツIDを指定した場合
        $result = $this->CustomContentHelper->getFieldItemList(999, 'category', ['link' => false]);
        $this->assertEquals([], $result);

        // 不要なテーブルを削除
        $dataBaseService->dropTable('custom_entry_1_recruit_categories');
    }

    /**
     * test getFieldItemList
     *
     * フィールドやテーブルが複数ある場合に、関連データのリストを取得できるか確認する
     *
     * @dataProvider getFieldItemListWithRelatedDataProvider
     * @param int $fieldId 関連データのフィールドID（もう一方のIDは、テキストのフィールドに割り当てる）
     * @param string $displayField 一覧側のテーブルの表示フィールド
     * @param string $relatedDisplayField 関連先のテーブルの表示フィールド
     * @param bool $isShared 同じフィールドを、先に別のテーブルでも利用するかどうか
     * @param string $expected リンクのテキスト
     */
    public function testGetFieldItemListWithRelated(
        int $fieldId,
        string $displayField,
        string $relatedDisplayField,
        bool $isShared,
        string $expected
    ) {
        // 準備
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loginAdmin($this->getRequest('/baser/admin'));
        $tablesService = $this->getService(CustomTablesServiceInterface::class);
        $entriesService = $this->getService(CustomEntriesServiceInterface::class);
        $tables = [
            1 => ['name' => 'recruit', 'type' => '1', 'display_field' => $displayField],
            2 => ['name' => 'occupations', 'type' => '2', 'display_field' => $relatedDisplayField],
            3 => ['name' => 'event', 'type' => '1', 'display_field' => 'title'],
        ];
        foreach($tables as $id => $table) {
            $tablesService->create($table + ['id' => $id, 'title' => $table['name'], 'has_child' => 0]);
        }

        $textFieldId = $fieldId === 1? 2 : 1;
        $meta = json_encode(['BcCcRelated' => ['custom_table_id' => '2', 'filter_name' => '', 'filter_value' => '']]);
        CustomFieldFactory::make(['id' => $textFieldId, 'name' => 'place', 'type' => 'BcCcText', 'status' => 1, 'meta' => $meta])->persist();
        CustomFieldFactory::make(['id' => $fieldId, 'name' => 'job', 'type' => 'BcCcRelated', 'status' => 1, 'meta' => $meta])->persist();
        $createLink = fn($id, $tableId, $customFieldId, $name) => CustomLinkFactory::make([
            'id' => $id,
            'custom_table_id' => $tableId,
            'custom_field_id' => $customFieldId,
            'name' => $name,
            'title' => $name,
            'lft' => $id * 2,
            'rght' => $id * 2 + 1,
            'status' => 1,
            'display_front' => 1,
            'search_target_front' => 1
        ])->persist();
        if ($isShared) $entriesService->addFields(3, [$createLink(1, 3, $fieldId, 'job')]);
        $entriesService->addFields(1, [$createLink(2, 1, $textFieldId, 'place'), $createLink(3, 1, $fieldId, 'job')]);

        foreach([1 => ['recruit', 100], 3 => ['event', 103]] as $tableId => [$name, $contentId]) {
            CustomContentFactory::make([
                'id' => $tableId,
                'custom_table_id' => $tableId,
                'template' => 'default',
                'list_count' => 10,
                'list_order' => 'id',
                'list_direction' => 'DESC'
            ])->persist();
            ContentFactory::make([
                'id' => $contentId,
                'url' => "/$name/",
                'name' => $name,
                'plugin' => 'BcCustomContent',
                'type' => 'CustomContent',
                'site_id' => 1,
                'title' => $name,
                'lft' => $contentId,
                'rght' => $contentId,
                'entity_id' => $tableId,
                'status' => true
            ])->persist();
        }

        $entry = ['status' => 1, 'published' => '2020-01-01 00:00:00', 'creator_id' => 1];
        $entriesService->setup(2);
        $relatedId = $entriesService->create($entry + ['custom_table_id' => 2, 'title' => '営業', 'name' => 'sales'])->id;
        $entriesService->create($entry + ['custom_table_id' => 2, 'title' => '事務', 'name' => 'office']);
        $entriesService->setup(1);
        $entriesService->create($entry + ['custom_table_id' => 1, 'title' => '営業募集', 'name' => '', 'place' => '福岡', 'job' => (string)$relatedId]);

        // 実行
        $result = (new CustomContentHelper(new View($this->getRequest('/'))))->getFieldItemList(100, 'job');

        // 不要なテーブルを削除
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        foreach($tables as $id => $table) {
            $dataBaseService->dropTable("custom_entry_{$id}_{$table['name']}");
        }

        $this->assertSame(['<a href="/recruit/archives/job/' . $relatedId . '">' . $expected . '</a>'], $result);
    }

    public static function getFieldItemListWithRelatedDataProvider(): array
    {
        return [
            '関連データが先頭のフィールド' => [1, 'title', 'title', false, '営業'],
            '関連データが先頭以外のフィールド' => [2, 'title', 'title', false, '営業'],
            '一覧側の表示フィールドが関連先に存在しない' => [1, 'place', 'title', false, '営業'],
            '関連先の表示フィールドがタイトル以外' => [1, 'title', 'name', false, 'sales'],
            '同じフィールドを別のテーブルでも利用' => [1, 'title', 'title', true, '営業'],
            '先頭以外のフィールドを別のテーブルでも利用' => [2, 'title', 'title', true, '営業'],
        ];
    }

     /**
     * test getGetYearList
     */
    public function testGetYearList()
    {
        // 準備
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        $customEntriesService = $this->getService(CustomEntriesServiceInterface::class);

        $customLink = CustomLinkFactory::make([
            'custom_table_id' => 1,
            'custom_field_id' => 1,
            'name' => 'category',
        ])->persist();
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);

        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomFieldsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);
        $customEntriesService->addFields(1, [$customLink]);

        $customEntriesService->setup(1);
        $customEntriesCategory = $customEntriesService->get(1);
        $arrayCategory = array_merge($customEntriesCategory->toArray(), ['category' => 1]);
        $customEntriesService->update($customEntriesCategory, $arrayCategory);

        // 存在する場合
        $result = $this->CustomContentHelper->getYearList(100);
        $this->assertEquals([
            '<a href="/test/year/2023">2023</a>',
            '<a href="/test/year/2025">2025</a>'
        ], $result);

        // 非公開のエントリーしかない年は対象外
        $entries = $this->getTableLocator()->get('BcCustomContent.CustomEntries');
        $entries->setup(1);
        $entries->updateAll(['status' => false], ['id' => 1]);
        $this->assertEquals(['<a href="/test/year/2025">2025</a>'], $this->CustomContentHelper->getYearList(100));

        // 公開期間の開始前のエントリーしかない年は対象外
        $entries->updateAll(['status' => true, 'publish_begin' => '2099-01-01 00:00:00'], ['id' => 1]);
        $this->assertEquals(['<a href="/test/year/2025">2025</a>'], $this->CustomContentHelper->getYearList(100));

        // 公開期間の終了後のエントリーしかない年は対象外
        $entries->updateAll(['publish_begin' => null, 'publish_end' => '2023-12-31 00:00:00'], ['id' => 1]);
        $this->assertEquals(['<a href="/test/year/2025">2025</a>'], $this->CustomContentHelper->getYearList(100));
        $entries->updateAll(['publish_end' => null], ['id' => 1]);

        // 同じ年に公開中のエントリーが残っていれば対象になる
        $entries->updateAll(['status' => false], ['id' => 2]);
        $this->assertEquals([
            '<a href="/test/year/2023">2023</a>',
            '<a href="/test/year/2025">2025</a>'
        ], $this->CustomContentHelper->getYearList(100));

        // 公開日が未設定のエントリーは対象外
        $entries->updateAll(['published' => null], ['id' => 1]);
        $this->assertEquals(['<a href="/test/year/2025">2025</a>'], $this->CustomContentHelper->getYearList(100));

        // エントリーが存在しない場合
        $entries->deleteAll([]);
        $this->assertSame([], $this->CustomContentHelper->getYearList(100));

        // カスタムテーブルが紐付けられていない場合
        $this->getTableLocator()->get('BcCustomContent.CustomContents')->updateAll(['custom_table_id' => null], ['id' => 1]);
        $this->assertSame([], $this->CustomContentHelper->getYearList(100));

        // 存在しないコンテンツIDを指定した場合
        $result = $this->CustomContentHelper->getYearList(999);
        $this->assertEquals([], $result);

        //不要なテーブルを削除
        $dataBaseService->dropTable('custom_entry_1_recruit_categories');
    }

    /**
     * test prevLink
     */
    public function testPrevLink()
    {
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTableService = $this->getService(CustomTablesServiceInterface::class);
        $customEntriesService = $this->getService(CustomEntriesServiceInterface::class);
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->CustomContentHelper->getView()->setRequest($this->getRequest('/test/'));

        // テーブル作成
        $customTableService->create([
            'id' => 1,
            'name' => 'test_table',
            'title' => 'テストテーブル',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        $customEntriesService->setup(1);
        // エントリー作成
        $entry = $customEntriesService->create([
            'id' => 1,
            'custom_table_id' => 1,
            'title' => '記事1',
            'published' => '2023-01-01 00:00:00',
            'status' => true
        ]);
        $customEntriesService->create([
            'id' => 2,
            'custom_table_id' => 1,
            'title' => '記事2',
            'published' => '2023-01-02 00:00:00',
            'status' => true
        ]);
        ob_start();
        $this->CustomContentHelper->prevLink($entry);
        $output = ob_get_clean();
        $this->assertEquals('<a href="/test/view/2" class="prev-link">≪ 記事2</a>', $output);
        $dataBaseService->dropTable('custom_entry_1_test_table');
    }

    /**
     * test nextLink
     */
    public function testNextLink()
    {
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTableService = $this->getService(CustomTablesServiceInterface::class);
        $customEntriesService = $this->getService(CustomEntriesServiceInterface::class);
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->CustomContentHelper->getView()->setRequest($this->getRequest('/test/'));

        // テーブル作成
        $customTableService->create([
            'id' => 1,
            'name' => 'test_table',
            'title' => 'テストテーブル',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        $customEntriesService->setup(1);
        // エントリー作成
        $customEntriesService->create([
            'id' => 1,
            'custom_table_id' => 1,
            'title' => '記事1',
            'published' => '2023-01-01 00:00:00',
            'status' => true
        ]);
        $entry = $customEntriesService->create([
            'id' => 2,
            'custom_table_id' => 1,
            'title' => '記事2',
            'published' => '2023-01-02 00:00:00',
            'status' => true
        ]);
        ob_start();
        $this->CustomContentHelper->nextLink($entry, '', []);
        $output = ob_get_clean();
        $this->assertEquals('<a href="/test/view/1" class="next-link">記事1 ≫</a>', $output);
        $dataBaseService->dropTable('custom_entry_1_test_table');
    }
}
