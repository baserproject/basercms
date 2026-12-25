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

namespace BcCustomContent\Test\TestCase\Service;

use TypeError;
use Cake\ORM\Entity;
use ReflectionClass;
use Cake\Core\Configure;
use Cake\ORM\TableRegistry;
use Cake\Database\ValueBinder;
use BaserCore\Model\Entity\Content;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Service\BcDatabaseService;
use Cake\TestSuite\IntegrationTestTrait;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\Service\BcDatabaseServiceInterface;
use BcCustomContent\Service\CustomEntriesService;
use BcCustomContent\Model\Table\CustomTablesTable;
use BcCustomContent\Model\Table\CustomEntriesTable;
use BcCustomContent\Test\Factory\CustomLinkFactory;
use BcCustomContent\Test\Factory\CustomFieldFactory;
use BcCustomContent\Test\Factory\CustomEntryFactory;
use Cake\Datasource\Exception\RecordNotFoundException;
use BcCustomContent\Test\Scenario\CustomFieldsScenario;
use BcCustomContent\Test\Scenario\CustomEntriesScenario;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use BcCustomContent\Service\CustomTablesServiceInterface;
use BcCustomContent\Test\Scenario\CustomContentsScenario;
use BcCustomContent\Service\CustomEntriesServiceInterface;
use BcCcFile\Utility\BcCcFileUtil;

/**
 * CustomEntriesServiceTest
 * @property CustomEntriesService $CustomEntriesService
 * @property BcDatabaseService $BcDatabaseService
 */
class CustomEntriesServiceTest extends BcTestCase
{
    /**
     * test getPrevEntry
     */
    public function test_getPrevEntry()
    {
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTablesService = $this->getService(CustomTablesServiceInterface::class);
        $customTablesService->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        $this->CustomEntriesService->setup(1);
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);

        $entry1 = $this->CustomEntriesService->get(1); // 最初のエントリー
        $entry2 = $this->CustomEntriesService->get(2); // 2番目
        $entry3 = $this->CustomEntriesService->get(3); // 3番目

        // entry1の前はentry2
        $prev = $this->CustomEntriesService->getPrevEntry($entry1);
        $this->assertEquals($entry2->id, $prev->id);
        // entry2の前はentry3
        $prev = $this->CustomEntriesService->getPrevEntry($entry2);
        $this->assertEquals($entry3->id, $prev->id);
        // entry3の前はnull
        $prev = $this->CustomEntriesService->getPrevEntry($entry3);
        $this->assertNull($prev);
        $dataBaseService->dropTable('custom_entry_1_recruit_categories');
    }

    /**
     * test sanitizePostData - ツリー構造の内部値・ID・作成日時はリクエストから変更できないこと
     */
    public function test_sanitizePostData()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loginAdmin($this->getRequest());
        $result = $this->CustomEntriesService->sanitizePostData([
            'id' => 99, 'lft' => 1, 'rght' => 2, 'level' => 3, 'created' => '2000-01-01', 'modified' => '2000-01-01',
            'title' => 'title', 'creator_id' => 5,
        ], true);
        // 管理者は creator_id を指定できる
        $this->assertEquals(['title' => 'title', 'creator_id' => 5], $result);
        // 管理者以外は、新規作成時はログインユーザー、更新時は現在の作成者で上書きされる（キーは消さない）
        UserFactory::make(['id' => 2, 'email' => 'operator@example.com', 'status' => true])->persist();
        UsersUserGroupFactory::make(['user_id' => 2, 'user_group_id' => 2])->persist();
        $this->loginAdmin($this->getRequest(), 2);
        $result = $this->CustomEntriesService->sanitizePostData(['title' => 'title', 'creator_id' => 5], true);
        $this->assertEquals(['title' => 'title', 'creator_id' => 2], $result);
        $result = $this->CustomEntriesService->sanitizePostData(['title' => 'title', 'creator_id' => 5], false, 1);
        $this->assertEquals(['title' => 'title', 'creator_id' => 1], $result);
        $result = $this->CustomEntriesService->sanitizePostData(['title' => 'title'], false, 1);
        $this->assertEquals(['title' => 'title', 'creator_id' => 1], $result);
    }

    /**
     * test getSafeOrderField
     */
    public function test_getSafeOrderField()
    {
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTablesService = $this->getService(CustomTablesServiceInterface::class);
        $customTablesService->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        $this->CustomEntriesService->setup(1);

        $this->assertEquals('published', $this->CustomEntriesService->getSafeOrderField(null));
        $this->assertEquals('published', $this->CustomEntriesService->getSafeOrderField(''));
        $this->assertEquals('id', $this->CustomEntriesService->getSafeOrderField('id'));
        $this->assertEquals('created', $this->CustomEntriesService->getSafeOrderField('created'));
        // 識別子として不正な値・実在しないフィールドは published にフォールバック
        $this->assertEquals('published', $this->CustomEntriesService->getSafeOrderField('published; DROP TABLE users'));
        $this->assertEquals('published', $this->CustomEntriesService->getSafeOrderField('id` = 1 OR 1=1 -- '));
        $this->assertEquals('published', $this->CustomEntriesService->getSafeOrderField('not_exists_field'));
        $this->assertEquals('published', $this->CustomEntriesService->getSafeOrderField('Published'));
        $dataBaseService->dropTable('custom_entry_1_recruit_categories');
    }

    /**
     * test getPrevEntry / getNextEntry - list_order に不正な値が保存されていても SQL に連結されないこと
     */
    public function test_getPrevEntry_withInvalidListOrder()
    {
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTablesService = $this->getService(CustomTablesServiceInterface::class);
        $customTablesService->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        $this->CustomEntriesService->setup(1);
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);
        // バリデーションを経ずに不正な list_order を保存した状態を再現
        $this->getTableLocator()->get('BcCustomContent.CustomContents')->updateAll(
            ['list_order' => 'published` > 0 OR 1=1 -- ', 'list_direction' => 'DESC'],
            ['custom_table_id' => 1]
        );

        $entry1 = $this->CustomEntriesService->get(1);
        $entry2 = $this->CustomEntriesService->get(2);
        // 既定の published 順で取得され、SQL エラーにならない
        $prev = $this->CustomEntriesService->getPrevEntry($entry1);
        $this->assertEquals($entry2->id, $prev->id);
        $next = $this->CustomEntriesService->getNextEntry($entry2);
        $this->assertEquals($entry1->id, $next->id);
        $dataBaseService->dropTable('custom_entry_1_recruit_categories');
    }

    /**
     * test getNextEntry
     */
    public function test_getNextEntry()
    {
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTablesService = $this->getService(CustomTablesServiceInterface::class);
        $customTablesService->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        $this->CustomEntriesService->setup(1);
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);

        $entry1 = $this->CustomEntriesService->get(1); // 最初のエントリー
        $entry2 = $this->CustomEntriesService->get(2); // 2番目
        $entry3 = $this->CustomEntriesService->get(3); // 3番目

        // entry1の次はentry2
        $next = $this->CustomEntriesService->getNextEntry($entry3);
        $this->assertEquals($entry2->id, $next->id);
        // entry2の次はentry3
        $next = $this->CustomEntriesService->getNextEntry($entry2);
        $this->assertEquals($entry1->id, $next->id);
        // entry3の次はnull
        $next = $this->CustomEntriesService->getNextEntry($entry1);
        $this->assertNull($next);
        $dataBaseService->dropTable('custom_entry_1_recruit_categories');
    }

    /**
     * ScenarioAwareTrait
     */
    use ScenarioAwareTrait;
    use IntegrationTestTrait;

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->CustomEntriesService = $this->getService(CustomEntriesServiceInterface::class);
        $this->BcDatabaseService = $this->getService(BcDatabaseServiceInterface::class);
    }

    /**
     * Tear down
     */
    public function tearDown(): void
    {
        parent::tearDown();
    }

    /**
     * test __construct
     */
    public function test_construct()
    {
        $this->CustomEntriesService->__construct();
        $this->assertInstanceOf(CustomEntriesTable::class, $this->CustomEntriesService->CustomEntries);
        $this->assertInstanceOf(CustomTablesTable::class, $this->CustomEntriesService->CustomTables);
        $this->assertInstanceOf(BcDatabaseServiceInterface::class, $this->CustomEntriesService->BcDatabaseService);
    }

    /**
     * test getNew
     */
    public function test_getNew()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loginAdmin($this->getRequest());
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        //正常系実行
        $rs = $this->CustomEntriesService->getNew(1);

        $this->assertEquals(1, $rs->custom_table_id);
        $this->assertEquals(1, $rs->creator_id);
        $this->assertEquals(0, $rs->status);

        $this->CustomEntriesService->dropTable(1);
    }

    /**
     * test getFieldControlType
     */
    public function test_getFieldControlType()
    {
        Configure::write('BcCustomContent.fieldTypes.BcCcText.controlType', 'text');
        Configure::write('BcCustomContent.fieldTypes.BcCcCheckbox.controlType', 'checkbox');

        //正常系実行
        $result = $this->CustomEntriesService->getFieldControlType('BcCcText');
        $this->assertEquals('text', $result);
        $result = $this->CustomEntriesService->getFieldControlType('BcCcCheckbox');
        $this->assertEquals('checkbox', $result);

        //異常系実行
        $result = $this->CustomEntriesService->getFieldControlType('a');
        $this->assertEquals('', $result);
    }

    /**
     * test setup
     */
    public function test_setup()
    {
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        //フィクチャーからデーターを生成
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);
        //正常系実行
        $this->CustomEntriesService->setup(1);
        $this->assertTrue($this->BcDatabaseService->tableExists('custom_entry_1_recruit_categories'));
        $this->CustomEntriesService->dropTable(1);
    }

    /**
     * test getIndex
     */
    public function test_getIndex()
    {
        //準備
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        $this->CustomEntriesService->setup(1);
        //フィクチャーからデーターを生成
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);

        //正常系実行
        $result = $this->CustomEntriesService->getIndex()->all();
        $this->assertCount(3, $result);
        //containパラメータを入れる
        $result = $this->CustomEntriesService->getIndex(['contain' => ['CustomTables' => ['CustomContents' => ['Contents']]]])->all();
        $this->assertCount(3, $result);
        //limitパラメータを入れる
        $result = $this->CustomEntriesService->getIndex(['limit' => 2])->all();
        $this->assertCount(2, $result);
        //ソートする
        $result = $this->CustomEntriesService->getIndex(['order' => 'name', 'direction' => 'desc'])->all()->toArray();
        $this->assertEquals('プログラマー 3', $result[0]->name);

        //pageパラメータを入れる
        $params = ['limit' => 2, 'order' => 'id', 'direction' => 'asc'];
        $page1 = $this->CustomEntriesService->getIndex($params + ['page' => 1])->all()->toArray();
        $page2 = $this->CustomEntriesService->getIndex($params + ['page' => 2])->all()->toArray();
        //全3件を2件ずつに分割して取得できる
        $this->assertCount(2, $page1);
        $this->assertCount(1, $page2);
        //2ページ目には1ページ目と異なるデータが返る
        $this->assertNotContains($page2[0]->id, [$page1[0]->id, $page1[1]->id]);
        //正の整数でない page は無視して 1 ページ目を返す
        foreach(['abc', '-1', 0, '1.5'] as $invalidPage) {
            $result = $this->CustomEntriesService->getIndex($params + ['page' => $invalidPage])->all()->toArray();
            $this->assertEquals(array_column($page1, 'id'), array_column($result, 'id'));
        }

        //limitがない場合、pageパラメータは無視する
        $result = $this->CustomEntriesService->getIndex(['page' => 2])->all();
        $this->assertCount(3, $result);
    }

    /**
     * test createIndexConditions - status=publish 指定時に select を全カラムで上書きしないこと
     *
     * 以前は全カラムを select し直していたため、createSelect() で use_api=false のフィールドを
     * 除外していても公開 API の応答に含まれてしまっていた。
     */
    public function test_createIndexConditions_keepsSelect()
    {
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        $this->CustomEntriesService->setup(1);
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);

        $query = $this->CustomEntriesService->CustomEntries->find()->select(['CustomEntries.id', 'CustomEntries.name']);
        $query = $this->CustomEntriesService->createIndexConditions($query, ['status' => 'publish']);
        $this->assertEquals(['CustomEntries.id', 'CustomEntries.name'], array_values($query->clause('select')));
        // 実行できること（select 指定が contain と両立すること）
        foreach($query->all() as $entry) {
            $this->assertFalse($entry->has('title'));
        }
    }

    /**
     * test createIndexConditions
     */
    public function test_createIndexConditions()
    {
        //準備
        $CustomEntries = TableRegistry::getTableLocator()->get('BcCustomContent.CustomEntries');
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        $this->CustomEntriesService->setup(1);
        //フィクチャーからデーターを生成
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);

        //正常系実行
        $query = $CustomEntries->find();
        $params = [
            'title' => null,
            'creator_id' => null,
            'status' => null,
        ];
        $result = $this->CustomEntriesService->createIndexConditions($query, $params);
        $this->assertEquals($query, $result);
        $params = [
            'title' => 'a',
            'creator_id' => 1,
            'status' => 'publish',
        ];
        $result = $this->CustomEntriesService->createIndexConditions($query, $params);
        $whereSql = $result->clause('where')->sql(new ValueBinder());
        $this->assertStringContainsString('title LIKE', $whereSql);
        $this->assertStringContainsString('CustomEntries.status =', $whereSql);
        $this->assertStringContainsString('CustomEntries.publish_begin <=', $whereSql);
    }

    /**
     * test createIndexConditions 公開年で絞り込めること
     *
     * 年の取り出し方はデータベースによって違うため、SQLの文字列ではなく取得した結果で確認する
     */
    public function test_createIndexConditions_publishedYear()
    {
        $this->getService(CustomTablesServiceInterface::class)->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        $this->CustomEntriesService->setup(1);
        $this->loadFixtureScenario(CustomEntriesScenario::class);

        // URLから渡される年は文字列になる
        foreach([['2023', [1]], ['2025', [2, 3]], ['2024', []], ['abc', []], [2023, [1]]] as [$year, $expected]) {
            $query = $this->CustomEntriesService->CustomEntries->find()->orderBy(['CustomEntries.id']);
            $result = $this->CustomEntriesService->createIndexConditions($query, ['publishedYear' => $year]);
            $this->assertEquals($expected, $result->all()->extract('id')->toList(), $year . '年');
        }

        // 不要なテーブルを削除
        $this->getService(BcDatabaseServiceInterface::class)->dropTable('custom_entry_1_recruit_categories');
    }

    /**
     * test createIndexConditions マルチチェックボックス系フィールドでOR検索設定が効くこと
     *
     * @return void
     */
    public function test_createIndexConditions_orSearch()
    {
        Configure::write('BcCustomContent.fieldTypes.BcCcMultiple.controlType', 'multiCheckbox');

        //準備
        $CustomEntries = TableRegistry::getTableLocator()->get('BcCustomContent.CustomEntries');
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        $this->CustomEntriesService->setup(1);
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);

        // OR検索が有効なマルチチェックボックスフィールド
        CustomFieldFactory::make([
            'id' => 100,
            'name' => 'or_field',
            'type' => 'BcCcMultiple',
            'meta' => json_encode(['BcCustomContent' => ['or_search' => true]])
        ])->persist();
        CustomLinkFactory::make([
            'custom_table_id' => 1,
            'custom_field_id' => 100,
            'name' => 'or_field'
        ])->persist();

        // OR検索が無効（デフォルト）なマルチチェックボックスフィールド
        CustomFieldFactory::make([
            'id' => 101,
            'name' => 'and_field',
            'type' => 'BcCcMultiple'
        ])->persist();
        CustomLinkFactory::make([
            'custom_table_id' => 1,
            'custom_field_id' => 101,
            'name' => 'and_field'
        ])->persist();

        //OR検索が有効な場合、OR条件になること
        $query = $CustomEntries->find();
        $result = $this->CustomEntriesService->createIndexConditions($query, ['or_field' => ['a', 'b']]);
        $whereSql = $result->clause('where')->sql(new ValueBinder());
        $this->assertStringContainsString(' OR ', $whereSql);

        //OR検索が無効（デフォルト）な場合、AND条件のままであること
        $query = $CustomEntries->find();
        $result = $this->CustomEntriesService->createIndexConditions($query, ['and_field' => ['a', 'b']]);
        $whereSql = $result->clause('where')->sql(new ValueBinder());
        $this->assertStringNotContainsString(' OR ', $whereSql);
        $this->assertStringContainsString(' AND ', $whereSql);
    }

    /**
     * test createIndexConditions - セレクトボックス・テキストの項目に配列を渡した場合
     */
    public function test_createIndexConditions_arrayValue()
    {
        Configure::write('BcCustomContent.fieldTypes.BcCcSelect.controlType', 'select');
        Configure::write('BcCustomContent.fieldTypes.BcCcText.controlType', 'text');

        //準備
        $CustomEntries = TableRegistry::getTableLocator()->get('BcCustomContent.CustomEntries');
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        $this->CustomEntriesService->setup(1);
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);

        CustomFieldFactory::make(['id' => 100, 'name' => 'select_field', 'type' => 'BcCcSelect'])->persist();
        CustomLinkFactory::make(['custom_table_id' => 1, 'custom_field_id' => 100, 'name' => 'select_field'])->persist();
        CustomFieldFactory::make(['id' => 101, 'name' => 'text_field', 'type' => 'BcCcText'])->persist();
        CustomLinkFactory::make(['custom_table_id' => 1, 'custom_field_id' => 101, 'name' => 'text_field'])->persist();

        //配列の場合は IN 条件になること
        $query = $CustomEntries->find();
        $result = $this->CustomEntriesService->createIndexConditions($query, ['select_field' => ['a', 'b']]);
        $whereSql = $result->clause('where')->sql(new ValueBinder());
        $this->assertStringContainsString('select_field IN', $whereSql);

        //単一の値の場合は一致条件のままであること
        $query = $CustomEntries->find();
        $result = $this->CustomEntriesService->createIndexConditions($query, ['select_field' => 'a']);
        $whereSql = $result->clause('where')->sql(new ValueBinder());
        $this->assertStringContainsString('select_field =', $whereSql);

        //空の配列とテキストの項目への配列は検索条件にしないこと
        $query = $CustomEntries->find();
        $result = $this->CustomEntriesService->createIndexConditions($query, ['select_field' => [], 'text_field' => ['a']]);
        $where = $result->clause('where');
        $whereSql = $where ? $where->sql(new ValueBinder()) : '';
        $this->assertStringNotContainsString('select_field', $whereSql);
        $this->assertStringNotContainsString('text_field', $whereSql);
    }

    /**
     * test getList
     */
    public function test_getList()
    {
        //準備
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'name',
            'has_child' => 0
        ]);
        $this->CustomEntriesService->setup(1);
        //フィクチャーからデーターを生成
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);

        //正常系実行
        $result = $this->CustomEntriesService->getList();
        $this->assertCount(3, $result);
        //nameパラメータを入れる
        $result = $this->CustomEntriesService->getList(['conditions' => ['name' => 'プログラマー 2']]);
        $this->assertCount(1, $result);
        $this->assertEquals('プログラマー 2', $result[2]);

    }

    /**
     * test createOrder
     */
    public function test_createOrder()
    {
        $order = 'test';
        $direction = 'asc';
        $result = $this->CustomEntriesService->createOrder($order, $direction);
        $this->assertEquals('CustomEntries.test ASC, CustomEntries.id ASC', $result);

        // --- SQLインジェクション対策のテスト ---
        // direction に不正な値
        $result = $this->CustomEntriesService->createOrder('test', 'ASC, (SELECT SLEEP(10))');
        $this->assertEquals('CustomEntries.test DESC, CustomEntries.id DESC', $result);

        // order に不正な値
        $result = $this->CustomEntriesService->createOrder('CustomEntries.title, (SELECT SLEEP(10))', 'ASC');
        $this->assertEquals('CustomEntries.id ASC', $result);

        // 両方に不正な値
        $result = $this->CustomEntriesService->createOrder('CustomEntries.id; DROP TABLE users;', 'DELETE');
        $this->assertEquals('CustomEntries.id DESC', $result);
    }

    /**
     * test get
     */
    public function test_get()
    {
        //準備
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        $this->CustomEntriesService->setup(1);
        //フィクチャーからデーターを生成
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);
        //正常系実行

        //idで取得
        $result = $this->CustomEntriesService->get(1);
        $this->assertEquals(1, $result->id);
        $this->assertEquals('Webエンジニア・Webプログラマー', $result->title);
        //名前で取得
        $result = $this->CustomEntriesService->get('プログラマー 2');
        $this->assertEquals(2, $result->id);

        //スラッグ未入力(name=null)のエントリーをID指定＋公開状態で取得できる（Issue #4643）
        CustomEntryFactory::make([
            'id' => 4,
            'custom_table_id' => 1,
            'name' => null,
            'title' => 'スラッグなしエントリー',
            'status' => 1,
        ])->persist();
        $result = $this->CustomEntriesService->get(4, ['status' => 'publish']);
        $this->assertEquals(4, $result->id);
        //スラッグ空文字(name='')のエントリーもID指定＋公開状態で取得できる（デグレ防止）
        $result = $this->CustomEntriesService->get(1, ['status' => 'publish']);
        $this->assertEquals(1, $result->id);

        //異常系実行
        $this->expectException(RecordNotFoundException::class);
        $this->CustomEntriesService->get(99);
    }

    /**
     * test createSelect
     */
    public function test_createSelect()
    {
        //準備
        $CustomEntries = TableRegistry::getTableLocator()->get('BcCustomContent.CustomEntries');
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        $this->CustomEntriesService->setup(1);
        //フィクチャーからデーターを生成
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);
        $this->loadFixtureScenario(CustomFieldsScenario::class);

        //正常系実行: use_api = null
        $options = [
            'use_api' => null
        ];
        $result = $this->CustomEntriesService->createSelect($options);
        $this->assertCount(15, $result);
        $this->assertEquals('CustomEntries.id', $result[0]);
        $this->assertEquals('CustomEntries.created', $result[14]);
        //正常系実行: use_api = 1
        $options = [
            'use_api' => 1
        ];
        CustomLinkFactory::make([
            'id' => 99,
            'custom_table_id' => 1,
            'custom_field_id' => 1,
            'lft' => 1,
            'rght' => 2,
            'level' => 2,
            'name' => 'Nghiem',
            'title' => '求人分類',
            'display_admin_list' => 1,
            'use_api' => 1,
            'status' => 1,
        ])->persist();
        $CustomEntries->setLinks(1);
        $result = $this->CustomEntriesService->createSelect($options);
        $this->assertCount(18, $result);
        $this->assertEquals('CustomEntries.recruit_category', $result[15]);
        $this->assertEquals('CustomEntries.feature', $result[16]);
        $this->assertEquals('CustomEntries.Nghiem', $result[17]);
    }

    /**
     * test create
     */
    public function test_create()
    {
        //準備
        $CustomEntries = TableRegistry::getTableLocator()->get('BcCustomContent.CustomEntries');
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        $this->CustomEntriesService->setup(1);
        //フィクチャーからデーターを生成
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);
        $this->loadFixtureScenario(CustomFieldsScenario::class);
        $CustomEntries->setLinks(1);

        //正常系実行
        $postData = [
            'id' => 99,
            'custom_table_id' => 1,
            'title' => 'title99',
            'creator_id' => 1,
            'status' => 1,
        ];
        $result = $this->CustomEntriesService->create($postData);
        // id はリクエストから指定できない（自動採番される）
        $this->assertNotEquals(99, $result->id);
        $this->assertEquals('title99', $result->title);
        //異常系実行
        $postData = [
            'custom_table_id' => 1,
            'creator_id' => 1,
            'status' => 1,
        ];
        $this->expectExceptionMessage('Entity save failure. Found the following errors (title._required: "This field is required")');
        $this->CustomEntriesService->create($postData);

    }

    /**
     * test update
     */
    public function test_update()
    {
        //準備
        $CustomEntries = TableRegistry::getTableLocator()->get('BcCustomContent.CustomEntries');
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        $this->CustomEntriesService->setup(1);
        //フィクチャーからデーターを生成
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);
        $this->loadFixtureScenario(CustomFieldsScenario::class);
        $CustomEntries->setLinks(1);

        //正常系実行
        $postData = [
            'title' => 'Nghiem',
        ];
        $customEntry = $this->CustomEntriesService->get(1);
        $result = $this->CustomEntriesService->update($customEntry, $postData);
        $this->assertEquals('Nghiem', $result->title);
        //異常系実行
        $postData = [
            'title' => '',
        ];
        $this->expectExceptionMessage('Entity save failure. Found the following errors (title._empty: "タイトルは必須項目です。").');
        $this->CustomEntriesService->update($customEntry, $postData);

    }

    /**
     * test update（ファイルフィールドの削除）
     */
    public function test_updateDeleteFile()
    {
        //準備
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        $this->CustomEntriesService->setup(1);
        //フィクチャーからデーターを生成
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);
        $this->loadFixtureScenario(CustomFieldsScenario::class);
        //ファイルフィールドを追加し、エントリーにファイルを設定
        CustomFieldFactory::make(['id' => 99, 'name' => 'attachment', 'type' => 'BcCcFile', 'status' => true])->persist();
        CustomLinkFactory::make(['id' => 99, 'name' => 'attachment', 'custom_table_id' => 1, 'custom_field_id' => 99])->persist();
        $this->CustomEntriesService->addField(1, 'attachment', 'text');
        //BcCcFileUtil::setupUploader 内で取得されるテーブルと同一インスタンスとなるよう、改めて取得してサービスに設定する
        $CustomEntries = TableRegistry::getTableLocator()->get('BcCustomContent.CustomEntries');
        $this->CustomEntriesService->CustomEntries = $CustomEntries;
        BcCcFileUtil::setupUploader(1);
        $this->CustomEntriesService->setup(1);
        $this->assertTrue($CustomEntries->hasBehavior('BcUpload'));
        $CustomEntries->updateAll(['attachment' => 'test_attachment.png'], ['id' => 1]);
        $filePath = $CustomEntries->getSaveDir() . 'test_attachment.png';
        touch($filePath);

        try {
            //削除を指定して更新すると、ファイルフィールドの値とファイルが削除されること
            //（title と creator_id は必須のため、管理画面のフォームと同様に送信する）
            $customEntry = $this->CustomEntriesService->get(1);
            $result = $this->CustomEntriesService->update($customEntry, [
                'title' => $customEntry->title,
                'creator_id' => 1,
                'attachment_delete' => 1
            ]);
            $this->assertEmpty($result->attachment);
            $this->assertEmpty($this->CustomEntriesService->get(1)->attachment);
            $this->assertFileDoesNotExist($filePath);
        } finally {
            @unlink($filePath);
            $this->BcDatabaseService->removeColumn('custom_entry_1_recruit_categories', 'attachment');
        }
    }

    /**
     * test delete
     */
    public function test_delete()
    {
        //準備
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        $this->CustomEntriesService->setup(1);
        //フィクチャーからデーターを生成
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);
        $this->loadFixtureScenario(CustomFieldsScenario::class);

        //正常系実行
        $result = $this->CustomEntriesService->delete(1);
        $this->assertTrue($result);
        // レコードが存在しない
        $this->expectException(RecordNotFoundException::class);
        $this->CustomEntriesService->get(1);
        //異常系実行
        $this->expectException(TypeError::class);
        $this->CustomEntriesService->delete(999);


    }

    /**
     * test addField
     */
    public function test_addField()
    {
        //準備
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        $this->CustomEntriesService->setup(1);
        //フィクチャーからデーターを生成
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);
        $this->loadFixtureScenario(CustomFieldsScenario::class);

        //正常系実行
        $result = $this->CustomEntriesService->addField(1, 'nghiem', 'text');
        $this->assertTrue($result);
        $this->assertTrue($this->BcDatabaseService->columnExists('custom_entry_1_recruit_categories', 'nghiem'));
        //テストデータを削除
        $this->BcDatabaseService->removeColumn('custom_entry_1_recruit_categories', 'nghiem');
        //異常系実行
        $this->expectExceptionMessage('An invalid column type "text11" was specified for column "nghiem"');
        $this->CustomEntriesService->addField(1, 'nghiem', 'text11');

    }

    /**
     * test renameField
     */
    public function test_renameField()
    {
        //準備
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        $this->CustomEntriesService->setup(1);
        //フィクチャーからデーターを生成
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);
        $this->loadFixtureScenario(CustomFieldsScenario::class);

        //正常系実行
        $result = $this->CustomEntriesService->renameField(1, 'name', 'name_test');
        $this->assertTrue($result);
        $this->assertFalse($this->BcDatabaseService->columnExists('custom_entry_1_recruit_categories', 'name'));
        $this->assertTrue($this->BcDatabaseService->columnExists('custom_entry_1_recruit_categories', 'name_test'));
        //旧カラム名を戻す
        $this->BcDatabaseService->renameColumn('custom_entry_1_recruit_categories', 'name_test', 'name');
        //異常系実行
        try {
            $this->CustomEntriesService->renameField(1, 'test', 'test1');
            $this->fail('存在しないフィールドの名前を変更しても、例外が発生しませんでした。');
        } catch (\InvalidArgumentException $e) {
            // 文言は DB ごとに異なる（MySQL・SQLite：doesn't、PostgreSQL：does not）
            $this->assertMatchesRegularExpression("/The specified column (doesn't|does not) exist: test$/", $e->getMessage());
        } finally {
            // SQLite では、失敗すると作業用のテーブルが残り、以降のテストの列の変更が失敗する
            $this->BcDatabaseService->dropTable('custom_entry_1_recruit_categories');
            if ($this->BcDatabaseService->tableExists('tmp_custom_entry_1_recruit_categories')) {
                $this->BcDatabaseService->dropTable('tmp_custom_entry_1_recruit_categories');
            }
        }
    }

    /**
     * test removeField
     */
    public function test_removeField()
    {
        //準備
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        $this->CustomEntriesService->setup(1);
        //フィクチャーからデーターを生成
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);
        $this->loadFixtureScenario(CustomFieldsScenario::class);

        // 追加したカスタム列だけを削除し、共通列は残す
        $tableName = 'custom_entry_1_recruit_categories';
        $this->CustomEntriesService->addField(1, 'extra_field', 'text');
        $result = $this->CustomEntriesService->removeField(1, 'extra_field');
        $this->assertTrue($result);
        $this->assertFalse($this->BcDatabaseService->columnExists($tableName, 'extra_field'));
        foreach (['id', 'custom_table_id', 'name', 'title', 'parent_id', 'lft', 'rght',
            'level', 'status', 'publish_begin', 'publish_end', 'published',
            'creator_id', 'modified', 'created'] as $column) {
            $this->assertTrue($this->CustomEntriesService->removeField(1, $column));
            $this->assertTrue($this->BcDatabaseService->columnExists($tableName, $column));
        }
        //異常系実行
        try {
            $this->CustomEntriesService->renameField(1, 'test', 'test1');
            $this->fail('存在しないフィールドの名前を変更しても、例外が発生しませんでした。');
        } catch (\InvalidArgumentException $e) {
            // 文言は DB ごとに異なる（MySQL・SQLite：doesn't、PostgreSQL：does not）
            $this->assertMatchesRegularExpression("/The specified column (doesn't|does not) exist: test$/", $e->getMessage());
        } finally {
            // SQLite では、失敗すると作業用のテーブルが残り、以降のテストの列の変更が失敗する
            $this->BcDatabaseService->dropTable('custom_entry_1_recruit_categories');
            if ($this->BcDatabaseService->tableExists('tmp_custom_entry_1_recruit_categories')) {
                $this->BcDatabaseService->dropTable('tmp_custom_entry_1_recruit_categories');
            }
        }

    }

    /**
     * test createTable
     */
    public function test_createTable()
    {
        //準備
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        //正常系実行
        $result = $this->CustomEntriesService->createTable(1);
        $this->assertTrue($result);
        $this->assertTrue($this->BcDatabaseService->tableExists('custom_entry_1_recruit_categories'));
        //異常系実行
        $this->expectException(RecordNotFoundException::class);
        $this->CustomEntriesService->createTable(99);
    }

    /**
     * test renameTable
     */
    public function test_renameTable()
    {
        //準備
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        //正常系実行
        $result = $this->CustomEntriesService->renameTable(1, 'nghiem');
        $this->assertTrue($result);

    }

    /**
     * test dropTable
     */
    public function test_dropTable()
    {
        //準備
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        //正常系実行
        $result = $this->CustomEntriesService->dropTable(1);
        $this->assertTrue($result);
        $this->assertFalse($this->BcDatabaseService->tableExists('custom_entry_1_recruit_categories'));
        //異常系実行
        $this->expectExceptionMessage('Record not found in table `custom_tables`');
        $this->CustomEntriesService->dropTable(99);

    }

    /**
     * test addFields
     */
    public function test_addFields()
    {
        //準備
       $customTable = $this->getService(CustomTablesServiceInterface::class);
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);

        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        //フィクチャーからデーターを生成
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);
        $this->loadFixtureScenario(CustomFieldsScenario::class);

        //正常系実行
        $links = [
            new Entity([
                'custom_table_id' => 1,
                'custom_field_id' => 1,
                'lft' => 1,
                'rght' => 2,
                'name' => 'link1',
                'title' => '求人分類',
                'type' => 'text'
            ]),
            new Entity([
                'custom_table_id' => 1,
                'custom_field_id' => 2,
                'lft' => 1,
                'rght' => 2,
                'name' => 'link2',
                'title' => '求人分類2',
                'type' => 'text'
            ]),
        ];
        $this->CustomEntriesService->addFields(1, $links);
        $this->assertTrue($this->BcDatabaseService->columnExists('custom_entry_1_recruit_categories', 'link1'));
        $this->assertTrue($this->BcDatabaseService->columnExists('custom_entry_1_recruit_categories', 'link2'));
        //不要なテーブルを削除
        $dataBaseService->dropTable('custom_entry_1_recruit_categories');

        //異常系実行
        $this->expectExceptionMessage('Record not found in table `custom_tables`');
        $this->CustomEntriesService->addFields(99, $links);
    }

    /**
     * test getControlSource
     */
    public function test_getControlSource()
    {
        //準備
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        //フィクチャーからデーターを生成
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);

        $this->CustomEntriesService->setup(1);
        UserFactory::make([
            'id' => 2,
            'name' => 'nghiem',
            'status' => 1,
            'method' => 'ALL',
            'real_name_1' => 'real_name_12',
            'real_name_2' => 'real_name_22',
            'nickname' => 'nickname2',
        ])->persist();
        UserFactory::make([
            'id' => 3,
            'name' => 'nghiem3',
            'status' => 0,
            'method' => 'ALL',
            'real_name_1' => 'real_name_13',
            'real_name_2' => 'real_name_23',
            'nickname' => 'nickname3',
        ])->persist();

        //正常系実行
        //空のパラメータを入れる
        $result = $this->CustomEntriesService->getControlSource('', []);
        $this->assertEquals([], $result);
        //creator_idのパラメータを入れる
        $options = ['status' => 1];
        $result = $this->CustomEntriesService->getControlSource('creator_id', $options);
        $this->assertCount(2, $result);
        $this->assertEquals('nickname2', $result[2]);

    }

    /**
     * test getParentTargetList
     */
    public function test_getParentTargetList()
    {
        $this->markTestIncomplete('このテストは未確認。');
        //準備
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        //フィクチャーからデーターを生成
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomFieldsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);
        $this->CustomEntriesService->setup(1);
        //正常系実行
        $result = $this->CustomEntriesService->getParentTargetList(1);
        $this->assertCount(1, $result);
        $this->assertEquals('title1', $result[1]);

    }

    /**
     * test isAllowPublish
     */
    public function test_isAllowPublish()
    {
        //正常系実行:status = false 開始日と終了日とを指定しない
        $entity = new Entity([
            'status' => false,
            'publish_begin' => '',
            'publish_end' => '',
        ]);
        $this->assertFalse($this->CustomEntriesService->isAllowPublish($entity));

        //正常系実行:status = true 開始日と終了日とを指定しない
        $entity = new Entity([
            'status' => true,
            'publish_begin' => '',
            'publish_end' => '',
        ]);
        $this->assertTrue($this->CustomEntriesService->isAllowPublish($entity));

        //正常系実行: 将来の開始日を指定する
        $entity = new Entity([
            'status' => true,
            'publish_begin' => \Cake\I18n\DateTime::tomorrow(),
            'publish_end' => '',
        ]);
        $this->assertFalse($this->CustomEntriesService->isAllowPublish($entity));

        //正常系実行: 過去の開始日を指定する
        $entity = new Entity([
            'status' => true,
            'publish_begin' => '',
            'publish_end' => \Cake\I18n\DateTime::yesterday(),
        ]);
        $this->assertFalse($this->CustomEntriesService->isAllowPublish($entity));

    }

    /**
     * test getUrl
     */
    public function test_getUrl()
    {
        //準備
        //フィクチャーからデーターを生成
        $this->loadFixtureScenario(InitAppScenario::class);
        $entity = new Entity([
            'id' => '1',
            'name' => 'Nghiem'
        ]);
        $content = new Content([
            'id' => 1,
            'url' => 'test/',
            'name' => '',
            'plugin' => 'BcCustomContent',
            'type' => 'CustomContent',
            'site_id' => 1,
            'parent_id' => null,
            'title' => 'サービスタイトル',
            'lft' => 1,
            'rght' => 2,
            'entity_id' => 1,
            'status' => true
        ]);
        //正常系実行
        $result = $this->CustomEntriesService->getUrl($content, $entity);
        $this->assertEquals('https://localhost/test/view/Nghiem', $result);
        $result = $this->CustomEntriesService->getUrl($content, $entity, false);
        $this->assertEquals('test/view/Nghiem', $result);
        //name = ''のケース
        $entity = new Entity([
            'id' => '1',
            'name' => ''
        ]);
        $result = $this->CustomEntriesService->getUrl($content, $entity);
        $this->assertEquals('https://localhost/test/view/1', $result);
        $result = $this->CustomEntriesService->getUrl($content, $entity, false);
        $this->assertEquals('test/view/1', $result);

    }

    /**
     * test autoConvert
     */
    public function test_autoConvert()
    {
        //準備
        $CustomEntries = TableRegistry::getTableLocator()->get('BcCustomContent.CustomEntries');
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'title',
            'has_child' => 0
        ]);
        $this->CustomEntriesService->setup(1);
        //フィクチャーからデーターを生成
        $this->loadFixtureScenario(InitAppScenario::class);
        //リンクとフィールドでーたを生成
        CustomFieldFactory::make([
            'id' => 1,
            'title' => '求人分類',
            'name' => 'recruit_category',
            'type' => 'BcCcRelated',
            'auto_convert' => 'CONVERT_HANKAKU',
        ])->persist();
        CustomLinkFactory::make([
            'id' => 1,
            'custom_table_id' => 1,
            'custom_field_id' => 1,
            'lft' => 1,
            'rght' => 2,
            'level' => 0,
            'name' => 'link1',
            'title' => '求人分類',
            'status' => 1,
        ])->persist();
        CustomFieldFactory::make([
            'id' => 2,
            'title' => 'この仕事の特徴',
            'name' => 'feature',
            'type' => 'BcCcMultiple',
            'status' => 1,
            'auto_convert' => 'CONVERT_ZENKAKU',
        ])->persist();
        CustomLinkFactory::make([
            'id' => 2,
            'custom_table_id' => 1,
            'custom_field_id' => 2,
            'lft' => 1,
            'rght' => 2,
            'level' => 0,
            'name' => 'link2',
            'title' => 'この仕事の特徴',
            'status' => 1,
        ])->persist();
        $CustomEntries->setLinks(1);
        //正常系実行
        $data = [
            'link1' => 'Ｎｇｈｉｅｍ',
            'link2' => 'Nghiem',
        ];
        $result = $this->CustomEntriesService->autoConvert($data);
        $dataExpect = [
            'link1' => 'Nghiem',
            'link2' => 'Ｎｇｈｉｅｍ',
        ];
        $this->assertEquals($dataExpect, $result);

    }

    /**
     * test moveUp
     */
    public function test_moveUp()
    {
        $this->markTestIncomplete('このテストは未確認。');
        //準備
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'name',
            'has_child' => 0
        ]);
        $this->CustomEntriesService->setup(1);
        //フィクチャーからデーターを生成
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);
        //正常系実行
        $result = $this->CustomEntriesService->moveUp(3);
        $this->assertTrue($result);
        //異常系実行
        $this->expectException(RecordNotFoundException::class);
        $this->CustomEntriesService->moveUp(99);

    }

    /**
     * test moveDown
     */
    public function test_moveDown()
    {
        $this->markTestIncomplete('このテストは未確認。');
        //準備
        $customTable = $this->getService(CustomTablesServiceInterface::class);
        //カスタムテーブルとカスタムエントリテーブルを生成
        $customTable->create([
            'id' => 1,
            'name' => 'recruit_categories',
            'title' => '求人情報',
            'type' => '1',
            'display_field' => 'name',
            'has_child' => 0
        ]);
        $this->CustomEntriesService->setup(1);
        //フィクチャーからデーターを生成
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        $this->loadFixtureScenario(CustomEntriesScenario::class);
        //正常系実行
        $result = $this->CustomEntriesService->moveDown(2);
        $this->assertTrue($result);
        //異常系実行
        $this->expectException(RecordNotFoundException::class);
        $this->CustomEntriesService->moveDown(99);

    }

    /**
     * test normalizeDateString
     */
    public function test_normalizeDateString()
    {
        $reflection = new ReflectionClass($this->CustomEntriesService);
        $method = $reflection->getMethod('normalizeDateString');

        $result = $method->invoke($this->CustomEntriesService, '2025/5/4');
        $this->assertEquals('2025/05/04', $result);

        $result = $method->invoke($this->CustomEntriesService, '2025/5/10');
        $this->assertEquals('2025/05/10', $result);

        $result = $method->invoke($this->CustomEntriesService, '2025/10/5');
        $this->assertEquals('2025/10/05', $result);

        $result = $method->invoke($this->CustomEntriesService, '2025/05/04');
        $this->assertEquals('2025/05/04', $result);

        $result = $method->invoke($this->CustomEntriesService, '2025/5/10 00:01');
        $this->assertEquals('2025/05/10 00:01', $result);

        $result = $method->invoke($this->CustomEntriesService, '2025/5/10 00:01:30');
        $this->assertEquals('2025/05/10 00:01:30', $result);

        $result = $method->invoke($this->CustomEntriesService, '2025/05/10 00:01');
        $this->assertEquals('2025/05/10 00:01', $result);

        $result = $method->invoke($this->CustomEntriesService, 'not a date');
        $this->assertEquals('not a date', $result);

        $result = $method->invoke($this->CustomEntriesService, '');
        $this->assertEquals('', $result);
    }

}
