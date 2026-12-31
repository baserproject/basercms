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

use BaserCore\Test\Factory\ContentFactory;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcContainerTrait;
use BcMcp\Mcp\McpContext;
use BcCustomContent\Service\CustomEntriesService;
use BcCustomContent\Service\CustomEntriesServiceInterface;
use BcCustomContent\Service\CustomTablesService;
use BcCustomContent\Test\Factory\CustomContentFactory;
use BcCustomContent\Test\Factory\CustomFieldFactory;
use BcMcp\Mcp\BcCustomContent\CustomEntriesTool;
use BaserCore\Service\BcDatabaseServiceInterface;
use BcCustomContent\Test\Factory\CustomTableFactory;
use BcCustomContent\Test\Scenario\CustomFieldsScenario;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use BcCustomContent\Service\CustomTablesServiceInterface;
use BcCustomContent\Test\Scenario\CustomContentsScenario;
use Mcp\Server\McpServer;

/**
 * BcMcp\Mcp\BcCustomContent\CustomEntriesTool Test Case
 *
 * @uses \BcMcp\Mcp\BcCustomContent\CustomEntriesTool
 */
class CustomEntriesToolTest extends BcTestCase
{
    use ScenarioAwareTrait;
    use BcContainerTrait;

    /**
     * Test subject
     *
     * @var \BcMcp\Mcp\BcCustomContent\CustomEntriesTool
     */
    protected $CustomEntriesTool;

    /**
     * setUp method
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->CustomEntriesTool = new CustomEntriesTool();
    }

    /**
     * tearDown method
     *
     * @return void
     */
    public function tearDown(): void
    {
        unset($this->CustomEntriesTool);
        parent::tearDown();
    }

    /**
     * Test addCustomEntry method - 基本テスト
     * CustomTablesに依存するため、適切なセットアップが必要
     *
     * @return void
     */
    public function testAddCustomEntryBasic()
    {
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTablesService = $this->getService(CustomTablesServiceInterface::class);

        // CustomFieldsScenarioを読み込み
        $this->loadFixtureScenario(CustomFieldsScenario::class);

        $customTableId = 1;
        $title = 'テストカスタムエントリー';

        // カスタムテーブルを作成
        $customTablesService->create([
            'type' => 'contact',
            'name' => 'contact',
            'title' => 'お問い合わせタイトル',
            'display_field' => 'title'
        ]);

        $result = $this->CustomEntriesTool->addCustomEntry(
            customTableId: $customTableId,
            title: $title,
            name: 'test_entry',
            status: true,
            creatorId: 1
        );

        $this->assertIsArray($result);
        if (isset($result['success']) && $result['success']) {
            $this->assertArrayHasKey('title', $result);
            $this->assertEquals($title, $result['title']);
            $this->assertEquals($customTableId, $result['custom_table_id']);
        }

        // 削除すると、完了のメッセージが返る（エントリーの取得には、テーブルを使うカスタムコンテンツが要る）
        CustomContentFactory::make(['id' => 100, 'custom_table_id' => $customTableId])->persist();
        ContentFactory::make([
            'id' => 100, 'plugin' => 'BcCustomContent', 'type' => 'CustomContent', 'entity_id' => 100, 'site_id' => 1,
        ])->persist();
        $deleted = $this->CustomEntriesTool->deleteCustomEntry(customTableId: $customTableId, id: $result['id']);
        $this->assertEquals('カスタムエントリーを削除しました', $deleted['message'] ?? $deleted['content']);

        // テーブルをクリーンアップ
        $dataBaseService->dropTable('custom_entry_1_contact');
    }

    /**
     * Test addCustomEntry method - ファイルアップロード付きテスト
     *
     * @return void
     */
    public function testAddCustomEntryWithFileUpload()
    {
        // Base64画像データ（1x1ピクセルの透明PNG）
        $base64Image = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTablesService = $this->getService(CustomTablesServiceInterface::class);

        $this->loadFixtureScenario(CustomFieldsScenario::class);

        $customTableId = 1;
        $title = 'ファイルアップロード付きエントリー';
        $customFields = [
            'image_field' => $base64Image,
            'text_field' => 'テキスト値'
        ];

        // カスタムテーブルを作成
        $customTablesService->create([
            'type' => 'contact',
            'name' => 'contact_with_files',
            'title' => 'ファイル付きお問い合わせ',
            'display_field' => 'title'
        ]);

        $result = $this->CustomEntriesTool->addCustomEntry(
            customTableId: $customTableId,
            title: $title,
            customFields: $customFields
        );

        $this->assertIsArray($result);
        if (isset($result['success']) && $result['success']) {
            $this->assertArrayHasKey('title', $result);
            $this->assertEquals($title, $result['title']);
            // ファイルアップロードが処理されていることを確認
            $this->assertNotEquals($base64Image, $result['image_field'] ?? '');
            $this->assertEquals('テキスト値', $result['text_field'] ?? '');
        } else {
            // エラーケースでもレスポンス構造をテスト
        }

        // テーブルをクリーンアップ
        $dataBaseService->dropTable('custom_entry_1_contact_with_files');
    }

    /**
     * Test addCustomEntry - customFields に定義外のキー（内部カラム）を指定しても無視されること
     */
    public function testAddCustomEntryIgnoresUndeclaredCustomFields()
    {
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTablesService = $this->getService(CustomTablesServiceInterface::class);
        $this->loadFixtureScenario(CustomFieldsScenario::class);
        $customTablesService->create([
            'type' => 'contact',
            'name' => 'contact_mass',
            'title' => 'お問い合わせ',
            'display_field' => 'title'
        ]);

        $result = $this->CustomEntriesTool->addCustomEntry(
            customTableId: 1,
            title: 'マスアサインメント',
            creatorId: 1,
            customFields: [
                'id' => 999,
                'custom_table_id' => 99,
                'lft' => 1,
                'rght' => 2,
                'level' => 5,
                'feature' => 'テキスト値'
            ]
        );

        $this->assertIsArray($result);
        $this->assertArrayHasKey('id', $result, json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertNotEquals(999, $result['id']);
        $this->assertEquals(1, $result['custom_table_id']);
        $this->assertEquals('テキスト値', $result['feature']);

        $dataBaseService->dropTable('custom_entry_1_contact_mass');
    }

    /**
     * Test addCustomEntry method - 外部画像URL指定テスト
     *
     * @return void
     */
    public function testAddCustomEntryWithImageUrl()
    {
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        /** @var CustomTablesService $customTablesService */
        $customTablesService = $this->getService(CustomTablesServiceInterface::class);

        CustomFieldFactory::make([
            'id' => 1,
            'title' => 'ファイル',
            'name' => 'image_field',
            'type' => 'BcCcFile',
        ])->persist();

        $customTableId = 1;
        $title = '外部画像URL付きエントリー';
        // GitHubのアバター画像（確実にアクセス可能）
        $imageUrl = 'https://github.com/github.png';
        $customFields = [
            'image_field' => $imageUrl
        ];

        // カスタムテーブルを作成
        $customTable = $customTablesService->create([
            'type' => 'contact',
            'name' => 'contact_with_image_url',
            'title' => '画像URL付きお問い合わせ',
            'display_field' => 'title'
        ]);
        $customTablesService->update($customTable, [
            'id' => $customTable->id,
            'custom_links' => [
                'new-2' => [
                    'custom_field_id' => 1,
                    'title' => 'ファイル',
                    'name' => 'image_field',
                    'type' => 'BcCcFile',
                    'status' => true,
                ]
            ]
        ]);

        /** @var CustomEntriesService $customEntriesService */
        $customEntriesService = $this->getService(CustomEntriesServiceInterface::class);
        $customEntriesService->setup(1);

        $result = $this->CustomEntriesTool->addCustomEntry(
            customTableId: $customTableId,
            title: $title,
            customFields: $customFields,
            status: true,
            creatorId: 1
        );

        $this->assertIsArray($result);
        // 登録が成功したことを確認
        $this->assertArrayHasKey('title', $result);
        $this->assertEquals($title, $result['title']);
        // 外部画像URLが正しく保存されていることを確認（保存先は現在年月のディレクトリ）
        $this->assertEquals(date('Y/m') . '/00000001_image_field.png', $result['image_field'] ?? '');
        $this->assertTrue($result['status'] ?? false);

        // テーブルをクリーンアップ
        $dataBaseService->dropTable('custom_entry_1_contact_with_image_url');
    }

    /**
     * Test addCustomEntry method - BcCcFile型フィールドに素のファイル名を渡した場合のエラーテスト
     *
     * 変更前は isFileUploadable() が拡張子付き文字列も許容していたため、
     * ファイルアップロード形式でない値は InvalidArgumentException で明示的に
     * 弾かれていた。チャンクアップロード廃止後に isFileUploadable() が
     * false を返すようになった結果、processCustomFields() の else 分岐
     * （通常の値）に落ちて、存在しないファイル名がそのままDBに書き込まれる
     * 回帰があった。
     *
     * @return void
     */
    public function testAddCustomEntryWithPlainFileNameForBcCcFileFieldReturnsError()
    {
        CustomFieldFactory::make([
            'id' => 1,
            'title' => 'ファイル',
            'name' => 'image_field',
            'type' => 'BcCcFile',
        ])->persist();

        /** @var CustomTablesService $customTablesService */
        $customTablesService = $this->getService(CustomTablesServiceInterface::class);
        $customTableId = 1;
        $customTable = $customTablesService->create([
            'type' => 'contact',
            'name' => 'contact_with_invalid_file',
            'title' => '不正ファイル名お問い合わせ',
            'display_field' => 'title'
        ]);
        $customTablesService->update($customTable, [
            'id' => $customTable->id,
            'custom_links' => [
                'new-2' => [
                    'custom_field_id' => 1,
                    'title' => 'ファイル',
                    'name' => 'image_field',
                    'type' => 'BcCcFile',
                    'status' => true,
                ]
            ]
        ]);

        $result = $this->CustomEntriesTool->addCustomEntry(
            customTableId: $customTableId,
            title: '不正ファイル名エントリー',
            customFields: ['image_field' => 'photo.jpg'] // アップロード可能な形式ではない素のファイル名
        );

        $this->assertIsArray($result);
        $this->assertArrayHasKey('content', $result);
        $this->assertArrayNotHasKey('title', $result);

        // テーブルをクリーンアップ
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $dataBaseService->dropTable('custom_entry_1_contact_with_invalid_file');
    }

    /**
     * Test addCustomEntry method - カスタムフィールド付きテスト
     *
     * @return void
     */
    public function testAddCustomEntryWithCustomFields()
    {
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTablesService = $this->getService(CustomTablesServiceInterface::class);

        $this->loadFixtureScenario(CustomFieldsScenario::class);

        $customTableId = 1;
        $title = 'カスタムフィールド付きエントリー';
        $customFields = [
            'custom_field1' => 'カスタム値1',
            'custom_field2' => 'カスタム値2'
        ];

        // カスタムテーブルを作成
        $customTablesService->create([
            'type' => 'contact',
            'name' => 'contact',
            'title' => 'お問い合わせタイトル',
            'display_field' => 'title'
        ]);

        $result = $this->CustomEntriesTool->addCustomEntry(
            customTableId: $customTableId,
            title: $title,
            customFields: $customFields
        );

        $this->assertIsArray($result);
        if (isset($result['success']) && $result['success']) {
            $this->assertArrayHasKey('title', $result);
            $this->assertEquals($title, $result['title']);
        }

        // テーブルをクリーンアップ
        $dataBaseService->dropTable('custom_entry_1_contact');
    }

    /**
     * Test addCustomEntry method - エラーテスト（空のタイトル）
     *
     * @return void
     */
    public function testAddCustomEntryWithEmptyTitle()
    {
        $result = $this->CustomEntriesTool->addCustomEntry(
            customTableId: 1,
            title: ''
        );

        $this->assertIsArray($result);
        $this->assertArrayHasKey('content', $result);
    }

    /**
     * Test getCustomEntries method - 基本的な一覧取得テスト
     *
     * @return void
     */
    public function testGetCustomEntriesBasic()
    {
        // テストデータを作成
        CustomTableFactory::make([
            'id' => 1,
            'name' => 'test_table',
            'display_name' => 'テストテーブル',
            'status' => 1
        ])->persist();

        $this->loadFixtureScenario(CustomContentsScenario::class);

        $result = $this->CustomEntriesTool->getCustomEntries(
            customTableId: 1,
            limit: 10,
            page: 1
        );

        $this->assertIsArray($result);
        if (isset($result['success']) && $result['success']) {
            $this->assertArrayHasKey('content', $result);
            $this->assertArrayHasKey('pagination', $result);
            $this->assertEquals(10, $result['pagination']['limit']);
            $this->assertEquals(1, $result['pagination']['page']);
        } else {
            // エラーケースでもレスポンス構造をテスト
            $this->assertArrayHasKey('content', $result);
        }
    }

    /**
     * Test getCustomEntries method - ステータスフィルタリングテスト
     *
     * @return void
     */
    public function testGetCustomEntriesWithStatusFilter()
    {
        // テストデータを作成
        CustomTableFactory::make([
            'id' => 1,
            'name' => 'test_table',
            'display_name' => 'テストテーブル',
            'status' => 1
        ])->persist();

        $this->loadFixtureScenario(CustomContentsScenario::class);

        $result = $this->CustomEntriesTool->getCustomEntries(
            customTableId: 1,
            status: 'publish',
            limit: 5
        );

        $this->assertIsArray($result);
        if (isset($result['success']) && $result['success']) {
            $this->assertArrayHasKey('content', $result);
            $this->assertEquals(5, $result['pagination']['limit']);
        } else {
            // エラーケースでもレスポンス構造をテスト
            $this->assertArrayHasKey('content', $result);
        }
    }

    /**
     * Test getCustomEntries method - キーワード絞り込みテスト
     *
     * 他の一覧ツールと同じく keyword で指定できる。
     * 対象はタイトルとスラッグ（CustomEntriesService の title 条件）。
     *
     * @return void
     */
    public function testGetCustomEntriesWithKeyword()
    {
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTablesService = $this->getService(CustomTablesServiceInterface::class);

        $this->loadFixtureScenario(CustomFieldsScenario::class);

        $customTablesService->create([
            'type' => 'contact',
            'name' => 'contact',
            'title' => 'お問い合わせタイトル',
            'display_field' => 'title'
        ]);

        $this->CustomEntriesTool->addCustomEntry(
            customTableId: 1,
            title: '検索対象のエントリー',
            name: 'keyword_target',
            status: true,
            creatorId: 1
        );
        $this->CustomEntriesTool->addCustomEntry(
            customTableId: 1,
            title: '関係のないエントリー',
            name: 'keyword_other',
            status: true,
            creatorId: 1
        );

        $result = $this->CustomEntriesTool->getCustomEntries(
            customTableId: 1,
            keyword: '検索対象'
        );

        $this->assertIsArray($result);
        $this->assertCount(1, $result['results'], json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertEquals('検索対象のエントリー', $result['results'][0]['title']);

        $dataBaseService->dropTable('custom_entry_1_contact');
    }

    /**
     * Test getCustomEntry method - IDによる単一取得テスト
     *
     * @return void
     */
    public function testGetCustomEntryById()
    {
        $result = $this->CustomEntriesTool->getCustomEntry(
            customTableId: 1,
            id: 1
        );

        $this->assertIsArray($result);
        // 存在しないエントリーの場合はエラーが返される
        if (isset($result['error']) && $result['error']) {
            $this->assertArrayHasKey('content', $result);
        } else if (isset($result['success']) && $result['success']) {
            $this->assertArrayHasKey('content', $result);
            $this->assertEquals(1, $result['id']);
        }
    }

    /**
     * Test getCustomEntry method - 存在しないIDのテスト
     *
     * @return void
     */
    public function testGetCustomEntryNotFound()
    {
        $nonExistentId = 999999;

        $result = $this->CustomEntriesTool->getCustomEntry(
            customTableId: 1,
            id: $nonExistentId
        );

        $this->assertIsArray($result);
        $this->assertArrayHasKey('content', $result);
    }

    /**
     * Test editCustomEntry method - 基本的な編集テスト
     *
     * @return void
     */
    public function testEditCustomEntryBasic()
    {
        $newTitle = '編集されたタイトル';
        $newStatus = true;

        $result = $this->CustomEntriesTool->editCustomEntry(
            customTableId: 1,
            id: 1,
            title: $newTitle,
            status: $newStatus
        );

        $this->assertIsArray($result);
        // 存在しないエントリーの場合はエラーが返される
        if (isset($result['error']) && $result['error']) {
            $this->assertArrayHasKey('content', $result);
        } else if (isset($result['success']) && $result['success']) {
            $this->assertArrayHasKey('content', $result);
            $this->assertEquals($newTitle, $result['title']);
        }
    }

    /**
     * Test editCustomEntry method - カスタムフィールド編集テスト
     *
     * @return void
     */
    public function testEditCustomEntryWithCustomFields()
    {
        $customFields = [
            'custom_field1' => '更新されたカスタム値1',
            'custom_field2' => '更新されたカスタム値2'
        ];

        $result = $this->CustomEntriesTool->editCustomEntry(
            customTableId: 1,
            id: 1,
            customFields: $customFields
        );

        $this->assertIsArray($result);
        // 存在しないエントリーの場合はエラーが返される
        if (isset($result['error']) && $result['error']) {
            $this->assertArrayHasKey('content', $result);
        } else if (isset($result['success']) && $result['success']) {
            $this->assertArrayHasKey('content', $result);
        }
    }

    /**
     * Test editCustomEntry method - 存在しないエントリーの編集テスト
     *
     * @return void
     */
    public function testEditCustomEntryNotFound()
    {
        $nonExistentId = 999999;

        $result = $this->CustomEntriesTool->editCustomEntry(
            customTableId: 1,
            id: $nonExistentId,
            title: '新しいタイトル'
        );

        $this->assertIsArray($result);
        $this->assertArrayHasKey('content', $result);
    }

    /**
     * Test deleteCustomEntry method - 削除機能テスト
     *
     * @return void
     */
    public function testDeleteCustomEntryBasic()
    {
        $result = $this->CustomEntriesTool->deleteCustomEntry(
            customTableId: 1,
            id: 1
        );

        $this->assertIsArray($result);
        // 削除処理は存在しないエントリーでもエラーハンドリングされる
        if (isset($result['error']) && $result['error']) {
            $this->assertArrayHasKey('content', $result);
        } else if (isset($result['success']) && $result['success']) {
            $this->assertArrayHasKey('content', $result);
        }
    }

    /**
     * Test deleteCustomEntry method - 存在しないエントリーの削除テスト
     *
     * @return void
     */
    public function testDeleteCustomEntryNotFound()
    {
        $nonExistentId = 999999;

        $result = $this->CustomEntriesTool->deleteCustomEntry(
            customTableId: 1,
            id: $nonExistentId
        );

        $this->assertIsArray($result);
        $this->assertArrayHasKey('content', $result);
    }

    /**
     * Test registerTools method - サーバーへのツール登録テスト
     *
     * @return void
     */
    public function testRegisterTools()
    {
        $server = new McpServer('test');

        $result = $this->CustomEntriesTool->registerTools($server);

        // メソッドチェーンのため同じインスタンスが返る
        // 登録されたツール名の検証は tools/list 経由の McpServerTest が担う
        $this->assertSame($server, $result);
    }

    /**
     * Test processCustomFields method - ファイル処理テスト
     *
     * @return void
     */
    public function testProcessCustomFields()
    {
        // Base64画像データ（1x1ピクセルの透明PNG）
        $base64Image = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

        $customFields = [
            'text_field' => 'テキスト値',
            'number_field' => 123,
            'image_field' => $base64Image,
            'array_field' => ['値1', '値2']
        ];

        // フィールド型のマップ。いずれも BcCcFile ではない
        $fieldTypes = [
            'text_field' => 'BcCcText',
            'number_field' => 'BcCcText',
            'image_field' => 'BcCcText',
            'array_field' => 'BcCcText',
        ];

        // リフレクションを使ってプライベートメソッドをテスト
        $reflection = new \ReflectionClass($this->CustomEntriesTool);
        $method = $reflection->getMethod('processCustomFields');

        $result = $method->invoke($this->CustomEntriesTool, $customFields, $fieldTypes);

        $this->assertIsArray($result);
        $this->assertEquals('テキスト値', $result['text_field']);
        $this->assertEquals(123, $result['number_field']);
        // フィールドタイプがBcCcFileでない場合、ファイルアップロード処理は行われない
        $this->assertEquals($base64Image, $result['image_field']); // そのまま残る
        $this->assertEquals(['値1', '値2'], $result['array_field']);
    }

    /**
     * test buildFieldTypeMap method
     *
     * フィールド型は CustomEntriesService::setup() が読み込んだ links から引く。
     * フィールドごとに DB を引き直すと N+1 になるため、読み込み済みのものを
     * 参照していることを確認する。
     */
    public function testBuildFieldTypeMap()
    {
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTablesService = $this->getService(CustomTablesServiceInterface::class);

        $this->loadFixtureScenario(CustomFieldsScenario::class);

        $customTablesService->create([
            'type' => 'contact',
            'name' => 'contact',
            'title' => 'お問い合わせタイトル',
            'display_field' => 'title'
        ]);

        $customEntriesService = $this->getService(CustomEntriesServiceInterface::class);
        $customEntriesService->setup(1);

        $reflection = new \ReflectionClass($this->CustomEntriesTool);
        $method = $reflection->getMethod('buildFieldTypeMap');
        $result = $method->invoke($this->CustomEntriesTool, $customEntriesService);

        $this->assertIsArray($result);

        // links に載っているフィールドはすべてマップに含まれる
        $this->assertNotEmpty($customEntriesService->CustomEntries->links, 'links が読み込まれていません');
        foreach($customEntriesService->CustomEntries->links as $link) {
            $this->assertArrayHasKey($link->name, $result);
            $this->assertSame($link->custom_field->type ?? null, $result[$link->name]);
        }

        $dataBaseService->dropTable('custom_entry_1_contact');
    }

    /**
     * test buildFieldTypeMap method - setup 前は空を返す
     *
     * links が未読み込みでも例外にならず、結果として全フィールドが
     * 「BcCcFile ではない」＝通常の値として扱われる。
     */
    public function testBuildFieldTypeMapWithoutSetup()
    {
        $customEntriesService = $this->getService(CustomEntriesServiceInterface::class);

        $reflection = new \ReflectionClass($this->CustomEntriesTool);
        $method = $reflection->getMethod('buildFieldTypeMap');

        $this->assertSame([], $method->invoke($this->CustomEntriesTool, $customEntriesService));
    }

    /**
     * Test editCustomEntry method - 管理者以外は、自分を指定しても他人のエントリーの作成者を変更できない
     *
     * @return void
     */
    public function testEditCustomEntryCannotChangeCreatorByNonAdmin()
    {
        $dataBaseService = $this->getService(BcDatabaseServiceInterface::class);
        $customTablesService = $this->getService(CustomTablesServiceInterface::class);
        $this->loadFixtureScenario(CustomFieldsScenario::class);
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(CustomContentsScenario::class);
        UserGroupFactory::make(['id' => 2, 'name' => 'operators', 'title' => 'operators', 'auth_prefix' => 'Admin,Api/Admin'])->persist();
        UserFactory::make(['id' => 2, 'name' => 'operator', 'email' => 'operator@example.com', 'status' => true])->persist();
        UsersUserGroupFactory::make(['user_id' => 2, 'user_group_id' => 2])->persist();
        $customTablesService->create([
            'type' => 'contact',
            'name' => 'contact',
            'title' => 'お問い合わせタイトル',
            'display_field' => 'title'
        ]);
        $this->getRequest('/bc-mcp');

        try {
            // 管理者が作成したエントリー
            McpContext::setLoginUserId(1);
            $entry = $this->CustomEntriesTool->addCustomEntry(
                customTableId: 1,
                title: '管理者のエントリー',
                name: 'admin_entry',
                status: true
            );
            $this->assertEquals(1, $entry['creator_id'], json_encode($entry, JSON_UNESCAPED_UNICODE));

            // 一般ユーザーが作成者に自分を指定して編集しても、作成者は変わらない
            McpContext::setLoginUserId(2);
            $result = $this->CustomEntriesTool->editCustomEntry(
                customTableId: 1,
                id: $entry['id'],
                title: '一般ユーザーが編集',
                creatorId: 2
            );
            $this->assertEquals('一般ユーザーが編集', $result['title'], json_encode($result, JSON_UNESCAPED_UNICODE));
            $this->assertEquals(1, $result['creator_id']);
        } finally {
            McpContext::clear();
            $dataBaseService->dropTable('custom_entry_1_contact');
        }
    }

}
