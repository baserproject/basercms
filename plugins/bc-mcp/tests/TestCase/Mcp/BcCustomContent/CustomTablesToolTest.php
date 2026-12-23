<?php
declare(strict_types=1);
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.0.7
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcMcp\Test\TestCase\Mcp\BcCustomContent;

use BaserCore\TestSuite\BcTestCase;
use BcCustomContent\Service\CustomEntriesServiceInterface;
use BcCustomContent\Service\CustomTablesServiceInterface;
use BcCustomContent\Test\Factory\CustomFieldFactory;
use BcCustomContent\Test\Scenario\CustomTablesScenario;
use Cake\ORM\TableRegistry;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use BcMcp\Mcp\BcCustomContent\CustomTablesTool;

/**
 * CustomTablesToolTest
 */
class CustomTablesToolTest extends BcTestCase
{

    use ScenarioAwareTrait;

    /**
     * @var CustomTablesTool
     */
    public $CustomTablesTool;

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->CustomTablesTool = new CustomTablesTool();
    }

    /**
     * Tear down
     */
    public function tearDown(): void
    {
        unset($this->CustomTablesTool);
        parent::tearDown();
    }

    /**
     * test addCustomTable
     */
    public function testAddCustomTable()
    {
        CustomFieldFactory::make([
            'name' => 'field1'
        ])->persist();
        CustomFieldFactory::make([
            'name' => 'field2'
        ])->persist();
        $result = $this->CustomTablesTool->addCustomTable(
            name: 'test_table',
            title: 'テストテーブル',
            customFieldNames: ['field1', 'field2']
        );

        $this->assertArrayHasKey('title', $result);
        $this->assertEquals('test_table', $result['name']);
        $this->assertEquals('テストテーブル', $result['title']);
    }

    /**
     * test getCustomTables
     */
    public function testGetCustomTables()
    {
        $this->loadFixtureScenario(CustomTablesScenario::class);
        $result = $this->CustomTablesTool->getCustomTables();

        $this->assertIsArray($result);
        $this->assertNotEmpty($result);
    }

    /**
     * test getCustomTable
     */
    public function testGetCustomTable()
    {
        $this->loadFixtureScenario(CustomTablesScenario::class);
        $result = $this->CustomTablesTool->getCustomTable(2);

        $this->assertArrayHasKey('title', $result);
        $this->assertEquals(2, $result['id']);
    }

    /**
     * test editCustomTable
     */
    public function testEditCustomTable()
    {
        $this->loadFixtureScenario(CustomTablesScenario::class);
        $result = $this->CustomTablesTool->editCustomTable(
            id: 2,
            name: 'updated_table',
            title: '更新されたテーブル',
            customFieldNames: ['field3', 'field4']
        );

        $this->assertArrayHasKey('title', $result);
        $this->assertEquals('updated_table', $result['name']);
        $this->assertEquals('更新されたテーブル', $result['title']);
    }

    /**
     * test editCustomTable 指定していない種別と関連フィールドを変更しない
     */
    public function testEditCustomTableKeepsUnspecifiedValues()
    {
        CustomFieldFactory::make(['name' => 'field1', 'title' => 'フィールド1', 'type' => 'BcCcText'])->persist();
        CustomFieldFactory::make(['name' => 'field2', 'title' => 'フィールド2', 'type' => 'BcCcText'])->persist();
        CustomFieldFactory::make(['name' => 'group1', 'title' => 'グループ1', 'type' => 'group'])->persist();
        $table = $this->CustomTablesTool->addCustomTable(
            name: 'keep_table',
            title: '編集前',
            type: 2,
            customFieldNames: ['field1', 'group1', 'field2']
        );
        $customLinks = TableRegistry::getTableLocator()->get('BcCustomContent.CustomLinks');
        $getLinks = fn() => $customLinks->find()
            ->select(['id', 'no', 'name', 'title', 'parent_id', 'lft', 'rght', 'status'])
            ->where(['custom_table_id' => $table['id']])
            ->orderBy(['lft' => 'ASC'])
            ->disableHydration()
            ->toArray();
        // field1 をグループの配下に移し、入れ子の関連フィールドも確認できるようにする
        $child = $customLinks->find()->where(['custom_table_id' => $table['id'], 'name' => 'field1'])->first();
        $group = $customLinks->find()->where(['custom_table_id' => $table['id'], 'name' => 'group1'])->first();
        $child->parent_id = $group->id;
        $customLinks->saveOrFail($child);
        $before = $getLinks();
        $this->assertCount(3, $before);
        $this->assertEquals($group->id, array_column($before, 'parent_id', 'name')['field1']);

        // 関連フィールドが作り直されると、登録済みの値が失われる
        $entriesService = $this->getService(CustomEntriesServiceInterface::class);
        $entriesService->setup($table['id']);
        $connection = $entriesService->CustomEntries->getConnection();
        $entryTable = $entriesService->CustomEntries->getTable();
        $connection->insert($entryTable, ['custom_table_id' => $table['id'], 'title' => 'エントリー', 'field1' => '値1', 'field2' => '値2']);
        $getEntry = fn() => $connection->execute("SELECT field1, field2 FROM {$entryTable}")->fetch('assoc');

        $result = $this->CustomTablesTool->editCustomTable(id: $table['id'], title: '編集後');

        $this->assertEquals('編集後', $result['title'] ?? null, json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertEquals(2, $result['type']);
        $this->assertEquals($before, $getLinks());
        $this->assertEquals(['field1' => '値1', 'field2' => '値2'], $getEntry());

        // タイトルを省略しても編集できる
        $result = $this->CustomTablesTool->editCustomTable(id: $table['id'], type: 1);
        $this->assertEquals('編集後', $result['title'] ?? null, json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertEquals(1, $result['type']);
        $this->assertEquals($before, $getLinks());
        $this->assertEquals(['field1' => '値1', 'field2' => '値2'], $getEntry());

        $this->CustomTablesTool->deleteCustomTable($table['id']);
    }

    /**
     * test deleteCustomTable
     */
    public function testDeleteCustomTable()
    {
        $customEntriesService = $this->getService(CustomEntriesServiceInterface::class);
        $customTablesService = $this->getService(CustomTablesServiceInterface::class);
        $customTablesService->create([
            'name' => 'test_table',
            'title' => 'テストテーブル',
            'type' => 'default'
        ]);
        $customEntriesService->setup(1);
        $result = $this->CustomTablesTool->deleteCustomTable(1);

        $this->assertArrayHasKey('message', $result);
        $this->assertEquals('カスタムテーブルを削除しました', $result['message']);
    }

    /**
     * test getCustomTables with search parameters
     */
    public function testGetCustomTablesWithSearch()
    {
        $this->loadFixtureScenario(CustomTablesScenario::class);
        $result = $this->CustomTablesTool->getCustomTables(2, 1, 'default', 10, 1);

        $this->assertIsArray($result);
        $this->assertNotEmpty($result);
    }

    /**
     * test getCustomTable with invalid ID
     */
    public function testGetCustomTableWithInvalidId()
    {
        $result = $this->CustomTablesTool->getCustomTable(999);

        $this->assertArrayHasKey('content', $result);
        $this->assertEquals('Record not found in table `custom_tables`.', $result['content']);
    }

    /**
     * test editCustomTable with invalid ID
     */
    public function testEditCustomTableWithInvalidId()
    {
        $result = $this->CustomTablesTool->editCustomTable(999, 'test', 'Test Table');

        $this->assertArrayHasKey('content', $result);
        $this->assertEquals('Record not found in table `custom_tables`.', $result['content']);
    }

    /**
     * test deleteCustomTable with invalid ID
     */
    public function testDeleteCustomTableWithInvalidId()
    {
        $result = $this->CustomTablesTool->deleteCustomTable(999);

        $this->assertArrayHasKey('content', $result);
        $this->assertEquals('Record not found in table `custom_tables`.', $result['content']);
    }

    /**
     * test addCustomTable without customFieldNames
     */
    public function testAddCustomTableWithoutCustomFieldNames()
    {
        $result = $this->CustomTablesTool->addCustomTable(
            name: 'simple_table',
            title: 'シンプルテーブル'
        );

        $this->assertArrayHasKey('title', $result);
        $this->assertEquals('simple_table', $result['name']);
        $this->assertEquals('シンプルテーブル', $result['title']);
    }
}
