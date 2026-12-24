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
use BcCustomContent\Service\CustomLinksServiceInterface;
use BcCustomContent\Service\CustomTablesServiceInterface;
use BcCustomContent\Test\Factory\CustomFieldFactory;
use BcCustomContent\Test\Scenario\CustomTablesScenario;
use Cake\ORM\TableRegistry;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use BcMcp\Mcp\BcCustomContent\CustomTablesTool;
use BcMcp\Test\TestSuite\McpTestTrait;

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
     * test addCustomTable
     *
     * 関連フィールドが、指定した順に並ぶこと
     */
    public function testAddCustomTableKeepsFieldOrder()
    {
        $names = ['field_b', 'field_c', 'field_a'];
        foreach($names as $name) {
            CustomFieldFactory::make(['name' => $name, 'title' => $name, 'type' => 'BcCcText'])->persist();
        }

        $result = $this->CustomTablesTool->addCustomTable(title: 'テーブル', name: 'order_table', customFieldNames: $names);
        try {
            $this->assertArrayHasKey('id', $result, json_encode($result, JSON_UNESCAPED_UNICODE));
            $this->assertSame($names, array_keys($this->getLinkIds($result['id'])));
        } finally {
            if (isset($result['id'])) $this->CustomTablesTool->deleteCustomTable($result['id']);
        }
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
     * test editCustomTable 関連フィールドを指定し直しても、残すフィールドの値は消えない
     */
    public function testEditCustomTableKeepsValuesOfRemainingFields()
    {
        foreach(['field1', 'field2', 'field3', 'field4'] as $name) {
            CustomFieldFactory::make(['name' => $name, 'title' => $name, 'type' => 'BcCcText'])->persist();
        }
        CustomFieldFactory::make(['name' => 'group1', 'title' => 'group1', 'type' => 'group'])->persist();
        $table = $this->CustomTablesTool->addCustomTable(
            name: 'remaining_table',
            title: 'テーブル',
            type: 2,
            customFieldNames: ['field1', 'field2', 'field3', 'group1']
        );
        $customLinks = TableRegistry::getTableLocator()->get('BcCustomContent.CustomLinks');
        $getLinks = fn() => $customLinks->find()
            ->where(['custom_table_id' => $table['id']])
            ->orderBy(['lft' => 'ASC'])
            ->all()->indexBy('name')->toArray();
        // field1 は設定を変更したうえで、グループの配下に置く
        $links = $getLinks();
        $links['field1']->parent_id = $links['group1']->id;
        $links['field1']->title = '変更した見出し';
        $links['field1']->required = true;
        $customLinks->saveOrFail($links['field1']);

        $entriesService = $this->getService(CustomEntriesServiceInterface::class);
        $entriesService->setup($table['id']);
        $connection = $entriesService->CustomEntries->getConnection();
        $entryTable = $entriesService->CustomEntries->getTable();
        $connection->insert($entryTable, [
            'custom_table_id' => $table['id'], 'title' => 'エントリー', 'field1' => '値1', 'field2' => '値2', 'field3' => '値3'
        ]);

        // field3 を外し、field4 を加える
        $before = $getLinks();
        $result = $this->CustomTablesTool->editCustomTable(
            id: $table['id'],
            customFieldNames: ['field1', 'field2', 'group1', 'field4']
        );
        $this->assertArrayHasKey('id', $result, json_encode($result, JSON_UNESCAPED_UNICODE));
        $after = $getLinks();
        $order = array_values(array_diff(array_keys($before), ['field3']));
        $this->assertSame([...$order, 'field4'], array_keys($after));
        foreach($order as $name) {
            foreach(['id', 'no', 'title', 'required', 'parent_id'] as $column) {
                $this->assertEquals($before[$name]->{$column}, $after[$name]->{$column}, $name . '.' . $column);
            }
        }
        $entry = $connection->execute("SELECT * FROM {$entryTable}")->fetch('assoc');
        $this->assertSame('値1', $entry['field1']);
        $this->assertSame('値2', $entry['field2']);
        $this->assertArrayNotHasKey('field3', $entry);
        $this->assertArrayHasKey('field4', $entry);

        // グループだけを外しても、配下にあったフィールドは残る
        $result = $this->CustomTablesTool->editCustomTable(
            id: $table['id'],
            customFieldNames: ['field1', 'field2', 'field4']
        );
        $this->assertArrayHasKey('id', $result, json_encode($result, JSON_UNESCAPED_UNICODE));
        $after = $getLinks();
        $this->assertEqualsCanonicalizing(['field1', 'field2', 'field4'], array_keys($after));
        $this->assertNull($after['field1']->parent_id);
        $entry = $connection->execute("SELECT * FROM {$entryTable}")->fetch('assoc');
        $this->assertSame('値1', $entry['field1']);
        $this->assertSame('値2', $entry['field2']);

        // 空配列を指定すると、すべて外す
        $this->CustomTablesTool->editCustomTable(id: $table['id'], customFieldNames: []);
        $this->assertSame([], $getLinks());

        $this->CustomTablesTool->deleteCustomTable($table['id']);
    }

    /**
     * test editCustomTable フィールド名が「0」でも、関連付け済みのものを引き継ぐ
     */
    public function testEditCustomTableKeepsFieldNamedZero()
    {
        foreach(['0', 'field1'] as $name) {
            CustomFieldFactory::make(['name' => $name, 'title' => 'フィールド', 'type' => 'BcCcText'])->persist();
        }
        $table = $this->CustomTablesTool->addCustomTable(title: 'テーブル', name: 'zero_table', customFieldNames: ['0']);
        $before = $this->getLinkIds($table['id']);
        $this->assertCount(1, $before);

        $result = $this->CustomTablesTool->editCustomTable(id: $table['id'], customFieldNames: ['0', 'field1']);

        $this->assertArrayHasKey('id', $result, json_encode($result, JSON_UNESCAPED_UNICODE));
        $after = $this->getLinkIds($table['id']);
        $this->assertCount(2, $after);
        $this->assertSame($before['0'], $after['0']);

        $this->CustomTablesTool->deleteCustomTable($table['id']);
    }

    /**
     * test editCustomTable 名前を変更した関連フィールドの照合
     */
    public function testEditCustomTableWithRenamedLink()
    {
        foreach(['foo', 'bar'] as $name) {
            CustomFieldFactory::make(['name' => $name, 'title' => $name, 'type' => 'BcCcText'])->persist();
        }
        $table = $this->CustomTablesTool->addCustomTable(title: 'テーブル', name: 'renamed_table', customFieldNames: ['foo']);
        $linksService = $this->getService(CustomLinksServiceInterface::class);
        $linkId = $this->getLinkIds($table['id'])['foo'];

        // 元のフィールドの名前でも、変更後の名前でも引き継ぐ
        $linksService->update($linksService->get($linkId), ['name' => 'renamed']);
        foreach(['foo', 'renamed'] as $name) {
            $result = $this->CustomTablesTool->editCustomTable(id: $table['id'], customFieldNames: [$name]);
            $this->assertArrayHasKey('id', $result, json_encode($result, JSON_UNESCAPED_UNICODE));
            $this->assertSame(['renamed' => $linkId], $this->getLinkIds($table['id']));
        }

        // 変更後の名前が別のフィールドの名前と同じ場合、別のフィールドの指定とみなす。
        // 名前が重複して関連付けられないため、エラーとし、現在の関連フィールドは変更しない
        $linksService->update($linksService->get($linkId), ['name' => 'bar']);
        $result = $this->CustomTablesTool->editCustomTable(id: $table['id'], customFieldNames: ['bar']);
        $this->assertArrayNotHasKey('id', $result, '別のフィールドの関連を、指定されたものとして扱っています');
        $this->assertSame(['bar' => $linkId], $this->getLinkIds($table['id']));

        $this->CustomTablesTool->deleteCustomTable($table['id']);
    }

    /**
     * test editCustomTable
     *
     * 子を持つグループごと、関連フィールドから外せること
     */
    public function testEditCustomTableRemovesGroupWithChildren()
    {
        foreach(['group1' => 'group', 'field1' => 'BcCcText', 'field2' => 'BcCcText'] as $name => $type) {
            CustomFieldFactory::make(['name' => $name, 'title' => $name, 'type' => $type])->persist();
        }
        $table = $this->CustomTablesTool->addCustomTable(title: 'テーブル', name: 'group_table', customFieldNames: ['group1', 'field1', 'field2']);
        try {
            $customLinks = TableRegistry::getTableLocator()->get('BcCustomContent.CustomLinks');
            $ids = $this->getLinkIds($table['id']);
            $child = $customLinks->get($ids['field1']);
            $child->parent_id = $ids['group1'];
            $customLinks->saveOrFail($child);

            $result = $this->CustomTablesTool->editCustomTable(id: $table['id'], customFieldNames: ['field2']);

            $this->assertArrayHasKey('id', $result, json_encode($result, JSON_UNESCAPED_UNICODE));
            $this->assertSame(['field2'], array_keys($this->getLinkIds($table['id'])));
        } finally {
            $this->CustomTablesTool->deleteCustomTable($table['id']);
        }
    }

    /**
     * test editCustomTable 戻り値に、外したフィールドが残らない
     */
    public function testEditCustomTableReturnsSavedLinks()
    {
        foreach(['group1' => 'group', 'field1' => 'BcCcText'] as $name => $type) {
            CustomFieldFactory::make(['name' => $name, 'title' => $name, 'type' => $type])->persist();
        }
        $table = $this->CustomTablesTool->addCustomTable(title: 'テーブル', name: 'group_table', customFieldNames: ['group1', 'field1']);
        $customLinks = TableRegistry::getTableLocator()->get('BcCustomContent.CustomLinks');
        $ids = $this->getLinkIds($table['id']);
        $child = $customLinks->get($ids['field1']);
        $child->parent_id = $ids['group1'];
        $customLinks->saveOrFail($child);

        $result = $this->CustomTablesTool->editCustomTable(id: $table['id'], customFieldNames: ['group1']);

        $this->assertSame(['group1'], array_keys($this->getLinkIds($table['id'])));
        $this->assertSame(['group1'], array_column($result['custom_links'], 'name'));
        $this->assertEmpty($result['custom_links'][0]['children']);

        $this->CustomTablesTool->deleteCustomTable($table['id']);
    }

    /**
     * 関連フィールドの名前と ID の一覧を取得
     *
     * @param int $tableId
     * @return array
     */
    private function getLinkIds(int $tableId): array
    {
        return TableRegistry::getTableLocator()->get('BcCustomContent.CustomLinks')->find()
            ->where(['custom_table_id' => $tableId])
            ->orderBy(['lft' => 'ASC'])
            ->all()->combine('name', 'id')->toArray();
    }

    /**
     * test editCustomTable 表示フィールドと子の有無を保存する
     *
     * 引数の型の変換も確認するため、MCP の呼び出しと同じ経路で実行する
     */
    public function testEditCustomTableSavesDisplayFieldAndHasChild()
    {
        [$table, $isError] = $this->callMcpTool('addCustomTable', [
            'title' => 'マスタ',
            'name' => 'master_table',
            'type' => 2,
            'hasChild' => false
        ]);
        $this->assertFalse($isError, json_encode($table, JSON_UNESCAPED_UNICODE));
        $this->assertFalse($table['has_child']);

        [$result, $isError] = $this->callMcpTool('editCustomTable', [
            'id' => $table['id'],
            'displayField' => 'name',
            'hasChild' => true
        ]);
        $this->assertFalse($isError, json_encode($result, JSON_UNESCAPED_UNICODE));
        $entity = TableRegistry::getTableLocator()->get('BcCustomContent.CustomTables')->get($table['id']);
        $this->assertSame('name', $entity->display_field);
        $this->assertTrue($entity->has_child);

        // 指定しない場合は変わらない
        $this->callMcpTool('editCustomTable', ['id' => $table['id'], 'title' => '変更後']);
        $entity = TableRegistry::getTableLocator()->get('BcCustomContent.CustomTables')->get($table['id']);
        $this->assertSame('変更後', $entity->title);
        $this->assertSame('name', $entity->display_field);
        $this->assertTrue($entity->has_child);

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
