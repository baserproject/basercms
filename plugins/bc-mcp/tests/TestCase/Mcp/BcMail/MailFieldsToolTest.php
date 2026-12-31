<?php
declare(strict_types=1);
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcMcp\Test\TestCase\Mcp\BcMail;

use BaserCore\Test\Factory\PermissionFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\Test\Scenario\RootContentScenario;
use BaserCore\TestSuite\BcTestCase;
use BcMail\Service\MailFieldsServiceInterface;
use BcMail\Service\MailMessagesServiceInterface;
use BcMcp\Mcp\McpContext;
use BcMcp\Mcp\BcMail\MailFieldsTool;
use BcMcp\Mcp\PermissionManager;
use BcMcp\Test\TestSuite\McpTestTrait;
use Cake\Core\Plugin;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\Exception\PersistenceFailedException;
use Cake\ORM\TableRegistry;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * MailFieldsToolTest
 */
class MailFieldsToolTest extends BcTestCase
{

    use ScenarioAwareTrait;
    use McpTestTrait;

    /**
     * 作成した受信データのテーブルを持つフォームのID
     *
     * @var array<int>
     */
    private array $mailContentIds = [];

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        foreach([
            'sites', 'users', 'user_groups', 'users_user_groups', 'permissions', 'permission_groups',
            'contents', 'content_folders', 'mail_contents', 'mail_fields', 'search_indexes', 'dblogs',
        ] as $table) {
            $this->truncateTable($table);
        }
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(RootContentScenario::class, 1, 1, null, null, '/');
        TableRegistry::getTableLocator()->get('BaserCore.Contents')->recover();
        McpContext::setLoginUserId(1);
    }

    /**
     * Tear down
     */
    public function tearDown(): void
    {
        McpContext::clear();
        // 受信データのテーブルはフィクスチャの対象外のため、作成した分を削除する
        foreach($this->mailContentIds as $id) {
            $this->getService(MailMessagesServiceInterface::class)->dropTable($id);
        }
        parent::tearDown();
    }

    /**
     * ツールを実行し、成功した結果を返す
     *
     * @param string $name ツール名
     * @param array $arguments 引数
     * @return array
     */
    private function callOk(string $name, array $arguments): array
    {
        [$result, $isError] = $this->callMcpTool($name, $arguments);
        $dump = is_string($result)? $result : json_encode($result, JSON_UNESCAPED_UNICODE);
        $this->assertFalse($isError, $dump);
        $this->assertIsArray($result, $dump);
        $this->assertTrue(!is_string($result['content'] ?? null), $dump);
        if ($name === 'addMailContent') $this->mailContentIds[] = $result['id'];
        return $result;
    }

    /**
     * ツールを実行し、エラーメッセージを返す
     *
     * @param string $name ツール名
     * @param array $arguments 引数
     * @return string
     */
    private function callNg(string $name, array $arguments): string
    {
        [$result, $isError] = $this->callMcpTool($name, $arguments);
        if ($isError) return is_string($result)? $result : json_encode($result, JSON_UNESCAPED_UNICODE);
        $this->assertIsString($result['content'] ?? null, json_encode($result, JSON_UNESCAPED_UNICODE));
        return $result['content'];
    }

    /**
     * 受信データのテーブルの列名を取得する
     *
     * @param int $mailContentId メールフォームID
     * @return array<string>|null テーブルがない場合は null
     */
    private function getMessageColumns(int $mailContentId): ?array
    {
        $connection = ConnectionManager::get('test');
        $table = 'mail_message_' . $mailContentId;
        $schema = $connection->getSchemaCollection();
        if (!in_array($table, $schema->listTables(), true)) return null;
        return $schema->describe($table, ['forceRefresh' => true])->columns();
    }

    /**
     * test addMailField と getMailField
     */
    public function testAddMailField()
    {
        $form = $this->callOk('addMailContent', ['title' => 'フォーム']);
        $result = $this->callOk('addMailField', [
            'mailContentId' => $form['id'], 'name' => '種別', 'fieldName' => 'kind', 'type' => 'radio',
            'source' => ['資料請求', 'その他'], 'required' => true, 'validEx' => ['VALID_GROUP_COMPLATE', 'VALID_NUMBER'],
            'size' => 20, 'cssClass' => 'wide',
        ]);
        $this->assertEquals("資料請求\nその他", $result['source']);
        $this->assertEquals('VALID_GROUP_COMPLATE,VALID_NUMBER', $result['valid_ex']);
        $this->assertEquals('種別', $result['head']);
        $this->assertEquals('wide', $result['class']);
        $this->assertContains('kind', $this->getMessageColumns($form['id']));

        $single = $this->callOk('getMailField', ['id' => $result['id']]);
        $this->assertEquals('kind', $single['field_name']);
        $this->assertEquals(20, $single['size']);
        $this->assertTrue((bool)$single['valid']);
        $this->assertTrue($single['not_empty']);
        $this->assertTrue($single['use_field']);
        $this->assertFalse($single['no_send']);
        // 通知先のメールアドレスを持つフォームの設定は含めない
        $this->assertArrayNotHasKey('mail_content', $single);
    }

    /**
     * test addMailField は誤った指定を拒否し、受信データのテーブルを変更しない
     */
    public function testAddMailFieldInvalid()
    {
        $form = $this->callOk('addMailContent', ['title' => 'フォーム', 'fields' => [
            ['name' => 'メール', 'fieldName' => 'email', 'type' => 'email'],
        ]]);
        $columns = $this->getMessageColumns($form['id']);
        $base = ['mailContentId' => $form['id'], 'name' => '項目', 'type' => 'text'];

        $this->assertStringContainsString('既に登録のあるフィールド名', $this->callNg('addMailField', ['fieldName' => 'email'] + $base));
        $this->assertStringContainsString('利用できません', $this->callNg('addMailField', ['fieldName' => 'modified'] + $base));
        $this->callNg('addMailField', ['fieldName' => 'item', 'type' => 'unknown'] + $base);
        $this->callNg('addMailField', ['fieldName' => 'item', 'mailContentId' => 9999] + $base);
        $this->assertEquals($columns, $this->getMessageColumns($form['id']));
    }

    /**
     * test 同じ項目が別の処理で先に追加されても、その列を削除しない
     */
    public function testAddMailFieldKeepsColumnAddedByOthers()
    {
        $form = $this->callOk('addMailContent', ['title' => 'フォーム']);
        // 列の有無を確認したあとに、別の処理が同じ項目を追加した状態を再現する
        $tool = new class extends MailFieldsTool {
            public $onLocked;
            protected function messageColumnExists(int $mailContentId, string $fieldName): bool
            {
                $exists = parent::messageColumnExists($mailContentId, $fieldName);
                if ($this->onLocked) {
                    $onLocked = $this->onLocked;
                    $this->onLocked = null;
                    $onLocked();
                }
                return $exists;
            }
        };
        $field = ['name' => 'メール', 'fieldName' => 'email', 'type' => 'email'];
        $tool->onLocked = function() use ($form, $field) {
            $this->getService(MailFieldsServiceInterface::class)->create([
                'mail_content_id' => $form['id'], 'name' => $field['name'], 'field_name' => $field['fieldName'], 'type' => $field['type'],
            ]);
        };
        try {
            $tool->createField($form['id'], $field);
            $this->fail('重複する項目を追加できてしまいました');
        } catch (PersistenceFailedException) {
        }
        $this->assertContains('email', $this->getMessageColumns($form['id']));
        $this->assertCount(1, $this->callOk('getMailFields', ['mailContentId' => $form['id']])['data']);
    }

    /**
     * test editMailField は指定した項目だけを変更する
     */
    public function testEditMailFieldKeepsOtherValues()
    {
        $form = $this->callOk('addMailContent', ['title' => 'フォーム', 'fields' => [[
            'name' => '種別', 'fieldName' => 'kind', 'type' => 'select', 'source' => ['A', 'B'],
            'required' => true, 'validEx' => ['VALID_NUMBER'], 'attention' => '選んでください',
        ]]]);
        $added = $this->callOk('getMailField', ['id' => $form['mail_fields'][0]['id']]);

        $result = $this->callOk('editMailField', ['id' => $added['id'], 'name' => 'お問い合わせ種別']);
        $this->assertEquals('お問い合わせ種別', $result['name']);
        $saved = $this->callOk('getMailField', ['id' => $added['id']]);
        unset($added['name'], $saved['name'], $added['modified'], $saved['modified']);
        $this->assertEquals($added, $saved);

        // 必須を外すと、必須マークの表示も連動する
        $this->callOk('editMailField', ['id' => $added['id'], 'required' => false, 'validEx' => []]);
        $saved = $this->callOk('getMailField', ['id' => $added['id']]);
        $this->assertFalse((bool)$saved['valid']);
        $this->assertFalse($saved['not_empty']);
        $this->assertSame('', $saved['valid_ex']);
    }

    /**
     * test editMailField でフィールド名を変えると、受信データの列名も変わる
     */
    public function testEditMailFieldRenamesColumn()
    {
        $form = $this->callOk('addMailContent', ['title' => 'フォーム', 'fields' => [
            ['name' => '名前', 'fieldName' => 'your_name', 'type' => 'text'],
            ['name' => 'メール', 'fieldName' => 'email', 'type' => 'email'],
        ]]);
        $id = $form['mail_fields'][0]['id'];

        $this->callOk('editMailField', ['id' => $id, 'fieldName' => 'full_name']);
        $this->assertContains('full_name', $this->getMessageColumns($form['id']));
        $this->assertNotContains('your_name', $this->getMessageColumns($form['id']));

        // ほかの項目や、管理用の列と同じ名前にはできない
        $this->assertStringContainsString('既に登録のあるフィールド名', $this->callNg('editMailField', ['id' => $id, 'fieldName' => 'email']));
        $this->assertStringContainsString('利用できません', $this->callNg('editMailField', ['id' => $id, 'fieldName' => 'id']));
        $this->assertContains('full_name', $this->getMessageColumns($form['id']));
    }

    /**
     * test getMailFields
     */
    public function testGetMailFields()
    {
        $form = $this->callOk('addMailContent', ['title' => 'フォーム', 'fields' => [
            ['name' => '名前', 'fieldName' => 'your_name', 'type' => 'text'],
            ['name' => 'メール', 'fieldName' => 'email', 'type' => 'email'],
        ]]);
        $result = $this->callOk('getMailFields', ['mailContentId' => $form['id'], 'limit' => 1, 'page' => 2]);
        $this->assertEquals(['email'], array_column($result['data'], 'field_name'));
        $this->assertEquals(['page' => 2, 'limit' => 1, 'count' => 1], $result['pagination']);
        $this->callNg('getMailFields', ['mailContentId' => 9999]);
    }

    /**
     * test deleteMailField は受信データの列も削除する
     */
    public function testDeleteMailField()
    {
        $form = $this->callOk('addMailContent', ['title' => 'フォーム', 'fields' => [
            ['name' => '名前', 'fieldName' => 'your_name', 'type' => 'text'],
            ['name' => 'メール', 'fieldName' => 'email', 'type' => 'email'],
        ]]);
        $this->callOk('deleteMailField', ['id' => $form['mail_fields'][0]['id']]);
        $this->assertNotContains('your_name', $this->getMessageColumns($form['id']));
        $this->assertContains('email', $this->getMessageColumns($form['id']));
        $this->callNg('getMailField', ['id' => $form['mail_fields'][0]['id']]);
    }

    /**
     * 並べ替えの確認用のフォームを作成する
     *
     * @param array $names フィールド名 => グループ名
     * @return array [フォームID, フィールド名をキーとした入力項目ID]
     */
    private function addSortForm(array $names): array
    {
        $fields = [];
        foreach($names as $name => $group) {
            $fields[] = ['name' => $name, 'fieldName' => $name, 'type' => 'text', 'groupField' => $group];
        }
        $form = $this->callOk('addMailContent', ['title' => 'フォーム', 'fields' => $fields]);
        return [$form['id'], array_column($form['mail_fields'], 'id', 'field_name')];
    }

    /**
     * フォームに並ぶ順でフィールド名を取得する
     *
     * @param int $mailContentId メールフォームID
     * @return string
     */
    private function getFieldOrder(int $mailContentId): string
    {
        return implode(' ', array_column($this->callOk('getMailFields', ['mailContentId' => $mailContentId])['data'], 'field_name'));
    }

    /**
     * test sortMailFields で並べ替えて、変更前の並びで元に戻せる
     */
    public function testSortMailFields()
    {
        [$otherId] = $this->addSortForm(['a' => '', 'b' => '']);
        [$formId, $ids] = $this->addSortForm(['a' => '', 'b' => '', 'c' => '', 'd' => '']);
        $sort = fn(array $args) => $this->callOk('sortMailFields', ['mailContentId' => $formId] + $args);

        $result = $sort(['ids' => [$ids['d']], 'afterId' => $ids['a']]);
        $this->assertSame('a d b c', $this->getFieldOrder($formId));
        $this->assertSame(['a', 'b', 'c', 'd'], array_column($result['before'], 'name'));
        $this->assertSame(['a', 'd', 'b', 'c'], array_column($result['after'], 'name'));

        // 先頭、最後、複数件
        $sort(['ids' => [$ids['c']]]);
        $this->assertSame('c a d b', $this->getFieldOrder($formId));
        $sort(['ids' => [$ids['a'], $ids['c']], 'afterId' => $ids['b']]);
        $this->assertSame('d b a c', $this->getFieldOrder($formId));

        $sort(['ids' => array_column($result['before'], 'id')]);
        $this->assertSame('a b c d', $this->getFieldOrder($formId));
        $this->assertSame('a b', $this->getFieldOrder($otherId));

        // 並び順の値が重なっていても並べ替えられる
        TableRegistry::getTableLocator()->get('BcMail.MailFields')->updateAll(['sort' => 1], ['mail_content_id' => $formId]);
        $sort(['ids' => [$ids['d']], 'afterId' => $ids['a']]);
        $this->assertSame('a d b c', $this->getFieldOrder($formId));
    }

    /**
     * test sortMailFields は誤った指定を拒否し、何も変更しない
     */
    public function testSortMailFieldsInvalid()
    {
        [, $otherIds] = $this->addSortForm(['a' => '']);
        [$formId, $ids] = $this->addSortForm(['a' => '', 'zip1' => 'zip', 'zip2' => 'zip', 'b' => '']);
        $sort = fn(array $args) => $this->callNg('sortMailFields', $args + ['mailContentId' => $formId]);

        // 同じグループの間に入れる、グループの1件だけを離す
        $this->assertStringContainsString('グループ: zip', $sort(['ids' => [$ids['b']], 'afterId' => $ids['zip1']]));
        $this->assertStringContainsString('グループ: zip', $sort(['ids' => [$ids['zip1']], 'afterId' => $ids['b']]));
        $this->assertStringContainsString('対象ではないID', $sort(['ids' => [$otherIds['a']]]));
        $this->assertStringContainsString('対象ではないID', $sort(['ids' => [$ids['a']], 'afterId' => 9999]));
        $this->assertStringContainsString('重なって', $sort(['ids' => [$ids['b'], $ids['b']]]));
        $this->assertStringContainsString('afterId', $sort(['ids' => [$ids['b']], 'afterId' => $ids['b']]));
        $this->assertStringContainsString('1件以上', $sort(['ids' => []]));
        $sort(['ids' => [$ids['b']], 'mailContentId' => 9999]);
        $this->assertSame('a zip1 zip2 b', $this->getFieldOrder($formId));

        // グループをまとめて動かすことはできる
        $this->callOk('sortMailFields', ['mailContentId' => $formId, 'ids' => [$ids['zip2'], $ids['zip1']], 'afterId' => $ids['b']]);
        $this->assertSame('a b zip2 zip1', $this->getFieldOrder($formId));
    }

    /**
     * test 指定できる値が BcMail の定義と一致している
     *
     * BcMail 側で増減したときに、スキーマの更新漏れを検出する
     */
    public function testEnumsMatchBcMail()
    {
        $mailFields = TableRegistry::getTableLocator()->get('BcMail.MailFields');
        $this->assertEqualsCanonicalizing(array_keys($mailFields->getControlSource('type')), MailFieldsTool::TYPES);
        $this->assertEqualsCanonicalizing(array_keys($mailFields->getControlSource('valid_ex')), MailFieldsTool::VALID_EX);
    }

    /**
     * test 権限の判定に使う URL が、アクセスルールの初期値と一致する
     */
    public function testGetPermissionUrl()
    {
        $manager = new PermissionManager();
        $base = '/baser/api/admin/bc-mail/mail_fields';
        $this->assertEquals(['GET' => "$base/index/1.json"], $manager->getPermissionUrl('getMailFields', ['mailContentId' => 1]));
        $this->assertEquals(['GET' => "$base/view/1.json"], $manager->getPermissionUrl('getMailField', ['id' => 1]));
        $this->assertEquals(['POST' => "$base/add/1.json"], $manager->getPermissionUrl('addMailField', ['mailContentId' => 1]));
        $this->assertEquals(['POST' => "$base/edit/1.json"], $manager->getPermissionUrl('editMailField', ['id' => 1]));
        $this->assertEquals(['POST' => "$base/delete/1.json"], $manager->getPermissionUrl('deleteMailField', ['id' => 1]));
        $this->assertEquals(['POST' => "$base/update_sort/1.json"], $manager->getPermissionUrl('sortMailFields', ['mailContentId' => 1]));
        $this->assertFalse($manager->getPermissionUrl('getMailFields', []));
        $this->assertFalse($manager->getPermissionUrl('sortMailFields', []));
    }

    /**
     * test BcMail のアクセスルールの初期値では、制限のあるグループは入力項目を操作できない
     */
    public function testDefaultPermissionDeniesFields()
    {
        UserGroupFactory::make([
            'id' => 2, 'name' => 'operators', 'title' => 'operators', 'auth_prefix' => 'Admin,Api/Admin',
            'auth_prefix_settings' => json_encode(['Admin' => ['type' => '2'], 'Api/Admin' => ['type' => '2']]),
        ])->persist();
        $permissions = include Plugin::path('BcMail') . 'config' . DS . 'permission.php';
        foreach(['MailContentsApi', 'MailFieldsApi'] as $group) {
            foreach($permissions['permission'][$group]['items'] as $item) {
                PermissionFactory::make([
                    'user_group_id' => 2, 'url' => $item['url'], 'method' => $item['method'], 'auth' => $item['auth'], 'status' => true,
                ])->persist();
            }
        }
        $manager = new PermissionManager();
        foreach(['getMailContents', 'getMailContent', 'addMailContent', 'editMailContent', 'deleteMailContent'] as $tool) {
            $this->assertTrue($manager->checkPermission($tool, [2], ['id' => 1]), $tool);
        }
        foreach(['getMailFields', 'getMailField', 'addMailField', 'editMailField', 'deleteMailField', 'sortMailFields'] as $tool) {
            $this->assertFalse($manager->checkPermission($tool, [2], ['id' => 1, 'mailContentId' => 1]), $tool);
        }
    }

}
