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
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use BcMcp\Mcp\BcCustomContent\CustomTablesTool;
use BcMcp\Mcp\McpContext;
use BcMcp\Test\TestSuite\McpTestTrait;
use BaserCore\Test\Scenario\InitAppScenario;

/**
 * CustomTablesToolTest
 */
class CustomTablesToolTest extends BcTestCase
{

    use ScenarioAwareTrait;
    use McpTestTrait;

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
        CustomFieldFactory::make(['name' => 'field3', 'title' => 'field3', 'type' => 'BcCcText'])->persist();
        CustomFieldFactory::make(['name' => 'field4', 'title' => 'field4', 'type' => 'BcCcText'])->persist();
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

    /**
     * test editCustomTable は指定していない項目と関連フィールドを変更しない
     */
    public function testEditCustomTableKeepsLinks()
    {
        $tableId = $this->createTableWithEntry();
        try {
            $before = $this->getTableState($tableId);
            $this->assertCount(2, $before['links']);

            $result = $this->CustomTablesTool->editCustomTable(id: $tableId, title: '更新後のタイトル');
            $this->assertArrayHasKey('id', $result, json_encode($result, JSON_UNESCAPED_UNICODE));
            $this->assertEquals('更新後のタイトル', $result['title']);
            $this->assertEquals($before, $this->getTableState($tableId));

            // タイトルも省略できる
            $result = $this->CustomTablesTool->editCustomTable(id: $tableId, displayField: 'name');
            $this->assertEquals('更新後のタイトル', $result['title']);
            $this->assertEquals('name', $result['display_field']);
            $this->assertEquals($before['links'], $this->getTableState($tableId)['links']);
        } finally {
            $this->getService(CustomTablesServiceInterface::class)->delete($tableId);
        }
    }

    /**
     * test editCustomTable で関連フィールドを置き換えても、残すフィールドの値は消えない
     */
    public function testEditCustomTableReplaceLinks()
    {
        $tableId = $this->createTableWithEntry();
        CustomFieldFactory::make(['name' => 'field3', 'title' => 'field3', 'type' => 'BcCcText'])->persist();
        try {
            $before = $this->getTableState($tableId);

            // 存在しないフィールドを含む場合は、何も変更しない
            $result = $this->CustomTablesTool->editCustomTable(
                id: $tableId,
                title: '保存されない',
                customFieldNames: ['field2', 'unknown']
            );
            $this->assertStringContainsString('unknown', $result['content']);
            $this->assertEquals($before, $this->getTableState($tableId));
            $this->assertEquals('テストテーブル', $this->CustomTablesTool->getCustomTable($tableId)['title']);

            // field1 を外し、field2 を残し、field3 を追加する
            $result = $this->CustomTablesTool->editCustomTable(id: $tableId, customFieldNames: ['field2', 'field3']);
            $this->assertArrayHasKey('id', $result, json_encode($result, JSON_UNESCAPED_UNICODE));
            $after = $this->getTableState($tableId);
            $this->assertEquals(['field2', 'field3'], array_values($after['links']));
            $this->assertEquals('field2', $after['links'][array_search('field2', $before['links'])]);
            $this->assertEquals('値2', $after['entry']['field2']);
            $this->assertArrayNotHasKey('field1', $after['entry']);
            $this->assertArrayHasKey('field3', $after['entry']);
        } finally {
            $this->getService(CustomTablesServiceInterface::class)->delete($tableId);
        }
    }

    /**
     * test editCustomTable はグループの階層と並び順を変更しない
     */
    public function testEditCustomTableKeepsTree()
    {
        $tableId = $this->createTableWithEntry();
        $customLinks = $this->getTableLocator()->get('BcCustomContent.CustomLinks');
        $getTree = fn() => $customLinks->find()
            ->select(['id', 'name', 'parent_id', 'lft', 'rght', 'no'])
            ->where(['custom_table_id' => $tableId])
            ->orderBy(['lft' => 'ASC'])
            ->disableHydration()
            ->toArray();
        try {
            foreach(['field3', 'field4'] as $name) {
                CustomFieldFactory::make(['name' => $name, 'title' => $name, 'type' => 'BcCcText'])->persist();
            }
            $this->CustomTablesTool->editCustomTable(id: $tableId, customFieldNames: ['field1', 'field2', 'field3', 'field4']);
            // field1 の中に field2 と field3 を入れる
            $ids = array_flip($this->getTableState($tableId)['links']);
            foreach(['field2', 'field3'] as $name) {
                $customLinks->setTreeScope($tableId);
                $customLinks->saveOrFail($customLinks->patchEntity($customLinks->get($ids[$name]), ['parent_id' => $ids['field1']]));
            }
            $before = $getTree();
            $this->assertCount(4, $before);

            $result = $this->CustomTablesTool->editCustomTable(id: $tableId, title: '更新後のタイトル');
            $this->assertArrayHasKey('id', $result, json_encode($result, JSON_UNESCAPED_UNICODE));
            $this->assertEquals($before, $getTree());

            // 子だけを指定した場合は、親も残る
            $result = $this->CustomTablesTool->editCustomTable(id: $tableId, customFieldNames: ['field3']);
            $this->assertArrayHasKey('id', $result, json_encode($result, JSON_UNESCAPED_UNICODE));
            $this->assertEquals(['field1', 'field3'], array_column($getTree(), 'name'));

            // 子を持つグループごと外せる
            $result = $this->CustomTablesTool->editCustomTable(id: $tableId, customFieldNames: ['field4']);
            $this->assertArrayHasKey('id', $result, json_encode($result, JSON_UNESCAPED_UNICODE));
            $this->assertEquals(['field4'], array_column($getTree(), 'name'));
            $entry = $this->getTableState($tableId)['entry'];
            $this->assertArrayNotHasKey('field1', $entry);
            $this->assertArrayNotHasKey('field3', $entry);
        } finally {
            $this->getService(CustomTablesServiceInterface::class)->delete($tableId);
        }
    }

    /**
     * test tools/call editCustomTable - タイトルを省略でき、子テーブルの有無を変更できること
     */
    public function testCallToolEditCustomTable()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        McpContext::setLoginUserId(1);
        $tableId = $this->createTableWithEntry();
        try {
            $before = $this->getTableState($tableId);
            $this->assertTrue($before['has_child']);
            [$result] = $this->callMcpTool('editCustomTable', ['id' => $tableId, 'hasChild' => false]);
            $this->assertArrayHasKey('id', $result, json_encode($result, JSON_UNESCAPED_UNICODE));
            $this->assertEquals(['has_child' => false] + $before, $this->getTableState($tableId));

            // 追加時も真偽値で指定できる
            [$result] = $this->callMcpTool('addCustomTable', ['title' => 'マスタ', 'name' => 'test_master', 'type' => 2, 'hasChild' => true]);
            $this->assertArrayHasKey('id', $result, json_encode($result, JSON_UNESCAPED_UNICODE));
            $this->assertTrue($result['has_child']);
            $this->getService(CustomTablesServiceInterface::class)->delete($result['id']);
        } finally {
            McpContext::clear();
            $this->getService(CustomTablesServiceInterface::class)->delete($tableId);
        }
    }

    /**
     * 関連フィールドとエントリーを持つカスタムテーブルを作成する
     *
     * @return int
     */
    private function createTableWithEntry(): int
    {
        foreach(['field1', 'field2'] as $name) {
            CustomFieldFactory::make(['name' => $name, 'title' => $name, 'type' => 'BcCcText'])->persist();
        }
        $result = $this->CustomTablesTool->addCustomTable(
            title: 'テストテーブル',
            name: 'test_links',
            type: 2,
            hasChild: 1,
            customFieldNames: ['field1', 'field2']
        );
        $this->assertArrayHasKey('id', $result, json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->getTableLocator()->get('BcCustomContent.CustomTables')->getConnection()->insert(
            'custom_entry_' . $result['id'] . '_test_links',
            ['custom_table_id' => $result['id'], 'title' => 'エントリー', 'field1' => '値1', 'field2' => '値2']
        );
        return $result['id'];
    }

    /**
     * カスタムテーブルの設定・関連フィールド・エントリーを取得する
     *
     * @param int $tableId
     * @return array
     */
    private function getTableState(int $tableId): array
    {
        $customTables = $this->getTableLocator()->get('BcCustomContent.CustomTables');
        $table = $customTables->get($tableId);
        return [
            'type' => $table->type,
            'has_child' => $table->has_child,
            'links' => $this->getTableLocator()->get('BcCustomContent.CustomLinks')->find('list', keyField: 'id', valueField: 'name')
                ->where(['custom_table_id' => $tableId])
                ->orderBy(['lft' => 'ASC'])
                ->toArray(),
            'entry' => $customTables->getConnection()
                ->execute('SELECT * FROM custom_entry_' . $tableId . '_test_links')
                ->fetch('assoc'),
        ];
    }

}
