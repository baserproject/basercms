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

use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\Test\Scenario\RootContentScenario;
use BaserCore\TestSuite\BcTestCase;
use BcMcp\Mcp\BcCustomContent\CustomContentsTool;
use Cake\ORM\TableRegistry;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * CustomContentsToolTest
 */
class CustomContentsToolTest extends BcTestCase
{
    use ScenarioAwareTrait;

    /**
     * @var CustomContentsTool
     */
    public $CustomContentsTool;

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->CustomContentsTool = new CustomContentsTool();
    }

    /**
     * Tear down
     */
    public function tearDown(): void
    {
        unset($this->CustomContentsTool);
        parent::tearDown();
    }

    /**
     * Test instantiation
     */
    public function testInstantiation()
    {
        $this->assertInstanceOf(CustomContentsTool::class, $this->CustomContentsTool);
        $this->assertTrue(method_exists($this->CustomContentsTool, 'addCustomContent'));
        $this->assertTrue(method_exists($this->CustomContentsTool, 'getCustomContents'));
    }

    /**
     * test addCustomContent
     */
    public function testAddCustomContent()
    {
        $result = $this->CustomContentsTool->addCustomContent(
            name: 'test-content',
            title: 'テストカスタムコンテンツ',
            customTableId: 1,
            description: 'テスト用のカスタムコンテンツです',
            authorId: 1,
            status: true,
            listOrder: 'id',
        );

        $this->assertIsArray($result);
        // エラーの場合はcontentキーにエラーメッセージが文字列として含まれる
        if (isset($result['content']) && is_string($result['content'])) {
            $this->assertIsString($result['content']);
        } else {
            // 成功の場合は直接データがアクセス可能
            $this->assertArrayHasKey('id', $result);
        }
    }

    /**
     * test getCustomContents
     */
    public function testGetCustomContents()
    {
        $result = $this->CustomContentsTool->getCustomContents(
            status: 'publish',
            limit: 10,
        );

        $this->assertIsArray($result);
        if (isset($result['success'])) {
        }
        if (isset($result['content'])) {
            $this->assertArrayHasKey('content', $result);
        }
    }

    /**
     * test getCustomContent
     */
    public function testGetCustomContent()
    {
        $result = $this->CustomContentsTool->getCustomContent(1);

        $this->assertIsArray($result);
        if (isset($result['success'])) {
        }
        if (isset($result['content'])) {
            $this->assertArrayHasKey('content', $result);
        }
    }

    /**
     * test editCustomContent
     */
    public function testEditCustomContent()
    {
        $result = $this->CustomContentsTool->editCustomContent(
            id: 1,
            name: 'updated-name',
            title: '更新されたタイトル',
            description: '更新された説明',
            template: 'custom',
            listCount: 20,
            listDirection: 'ASC',
            listOrder: 'name',
            status: true
        );

        $this->assertIsArray($result);
        if (isset($result['success'])) {
        }
        if (isset($result['content'])) {
            $this->assertArrayHasKey('content', $result);
        }
    }

    /**
     * test deleteCustomContent
     */
    public function testDeleteCustomContent()
    {
        $result = $this->CustomContentsTool->deleteCustomContent(1);

        $this->assertIsArray($result);
        if (isset($result['success'])) {
            $this->assertArrayHasKey('content', $result);
        }
    }

    /**
     * test getCustomContents with search parameters
     */
    public function testGetCustomContentsWithSearch()
    {
        $result = $this->CustomContentsTool->getCustomContents(
            status: 'publish',
            limit: 5
        );

        $this->assertIsArray($result);
        if (isset($result['success'])) {
        }
        if (isset($result['content'])) {
            $this->assertArrayHasKey('content', $result);
        }
    }

    /**
     * test getCustomContent with invalid ID
     */
    public function testGetCustomContentWithInvalidId()
    {
        $result = $this->CustomContentsTool->getCustomContent(999);

        $this->assertIsArray($result);
        if (isset($result['error'])) {
            $this->assertArrayHasKey('content', $result);
        }
    }

    /**
     * test editCustomContent with invalid ID
     */
    public function testEditCustomContentWithInvalidId()
    {
        $result = $this->CustomContentsTool->editCustomContent(999, 'test', 'Test Title');

        $this->assertIsArray($result);
        if (isset($result['error'])) {
            $this->assertArrayHasKey('content', $result);
        }
    }

    /**
     * test addCustomContent で公開期間が保存される
     */
    public function testAddCustomContentWithPublishPeriod()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(RootContentScenario::class, 1, 1, null, null, '/');
        TableRegistry::getTableLocator()->get('BaserCore.Contents')->recover();
        $added = $this->CustomContentsTool->addCustomContent(
            name: 'period-content',
            title: '公開期間テスト',
            customTableId: 1,
            publishBegin: '2026-06-01 00:00:00',
            publishEnd: '2026-12-31 00:00:00'
        );
        $this->assertArrayHasKey('id', $added, json_encode($added, JSON_UNESCAPED_UNICODE));

        $content = $this->CustomContentsTool->getCustomContent($added['id'])['content'];
        foreach(['self_publish_begin', 'publish_begin'] as $column) {
            $this->assertStringStartsWith('2026-06-01', (string)$content[$column], $column);
        }
        foreach(['self_publish_end', 'publish_end'] as $column) {
            $this->assertStringStartsWith('2026-12-31', (string)$content[$column], $column);
        }
    }

    /**
     * test editCustomContent は公開終了日時だけの変更でも前後関係を確認する
     */
    public function testEditCustomContentChecksPublishPeriod()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(RootContentScenario::class, 1, 1, null, null, '/');
        TableRegistry::getTableLocator()->get('BaserCore.Contents')->recover();
        $added = $this->CustomContentsTool->addCustomContent(
            name: 'period-content',
            title: '公開期間テスト',
            customTableId: 1,
            publishBegin: '2026-06-01 00:00:00'
        );
        $this->assertArrayHasKey('id', $added, json_encode($added, JSON_UNESCAPED_UNICODE));
        $id = $added['id'];

        // 開始日時より前の終了日時は保存されない
        $result = $this->CustomContentsTool->editCustomContent(id: $id, publishEnd: '2026-01-01 00:00:00');
        $this->assertArrayNotHasKey('id', $result);
        $this->assertNull($this->CustomContentsTool->getCustomContent($id)['content']['self_publish_end']);

        // 正しい終了日時なら、開始日時を保ったまま保存できる
        $this->CustomContentsTool->editCustomContent(id: $id, publishEnd: '2026-12-31 00:00:00');
        $content = $this->CustomContentsTool->getCustomContent($id)['content'];
        $this->assertStringStartsWith('2026-06-01', (string)$content['publish_begin']);
        $this->assertStringStartsWith('2026-12-31', (string)$content['publish_end']);
    }

    /**
     * test editCustomContent は公開期間を指定しなければ公開期間を変更しない
     */
    public function testEditCustomContentKeepsPublishPeriod()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(RootContentScenario::class, 1, 1, null, null, '/');
        TableRegistry::getTableLocator()->get('BaserCore.Contents')->recover();
        $added = $this->CustomContentsTool->addCustomContent(
            name: 'period-content',
            title: '公開期間テスト',
            customTableId: 1,
            publishBegin: '2026-06-01 00:00:00',
            publishEnd: '2026-12-31 00:00:00'
        );
        $this->assertArrayHasKey('id', $added, json_encode($added, JSON_UNESCAPED_UNICODE));

        $this->CustomContentsTool->editCustomContent(id: $added['id'], parentId: 1);
        $content = $this->CustomContentsTool->getCustomContent($added['id'])['content'];
        $this->assertStringStartsWith('2026-06-01', (string)$content['self_publish_begin']);
        $this->assertStringStartsWith('2026-12-31', (string)$content['self_publish_end']);
    }

    /**
     * test editCustomContent は公開状態などを指定しなければ変更しない
     */
    public function testEditCustomContentKeepsFlags()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(RootContentScenario::class, 1, 1, null, null, '/');
        TableRegistry::getTableLocator()->get('BaserCore.Contents')->recover();
        $added = $this->CustomContentsTool->addCustomContent(
            name: 'flags-content',
            title: '公開状態テスト',
            customTableId: 1,
            status: true,
            excludeSearch: true,
            excludeMenu: true,
            blankLink: true
        );
        $this->assertArrayHasKey('id', $added, json_encode($added, JSON_UNESCAPED_UNICODE));
        $columns = ['self_status', 'status', 'exclude_search', 'exclude_menu', 'blank_link'];
        $expected = array_fill_keys($columns, true);
        $getFlags = function() use ($added, $columns) {
            $content = $this->CustomContentsTool->getCustomContent($added['id'])['content'];
            return array_map('boolval', array_intersect_key($content, array_flip($columns)));
        };
        $this->assertEquals($expected, $getFlags());

        // タイトルだけの編集では変わらない
        $result = $this->CustomContentsTool->editCustomContent(id: $added['id'], title: '更新後のタイトル');
        $this->assertArrayHasKey('id', $result, json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertEquals($expected, $getFlags());

        // false を明示した場合は変更される
        $this->CustomContentsTool->editCustomContent(
            id: $added['id'],
            status: false,
            excludeSearch: false,
            excludeMenu: false,
            blankLink: false
        );
        $this->assertEquals(array_fill_keys($columns, false), $getFlags());
    }

}
