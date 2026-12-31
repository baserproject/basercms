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
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\Test\Scenario\RootContentScenario;
use BaserCore\TestSuite\BcTestCase;
use BcMail\Service\MailMessagesServiceInterface;
use BcMcp\Mcp\McpContext;
use BcMcp\Mcp\PermissionManager;
use BcMcp\Test\TestSuite\McpTestTrait;
use Cake\Datasource\ConnectionManager;
use Cake\Event\EventManager;
use Cake\ORM\TableRegistry;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * MailContentsToolTest
 */
class MailContentsToolTest extends BcTestCase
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
     * 問い合わせフォームの3項目
     *
     * @return array
     */
    private function getFields(): array
    {
        return [
            ['name' => 'お名前', 'fieldName' => 'your_name', 'type' => 'text', 'required' => true],
            ['name' => 'メール', 'fieldName' => 'email', 'type' => 'email', 'required' => true, 'validEx' => ['VALID_EMAIL']],
            ['name' => '種別', 'fieldName' => 'kind', 'type' => 'select', 'source' => ['資料請求', 'その他']],
        ];
    }

    /**
     * アクセスルールで制限されたユーザーに切り替える
     *
     * @param array $urls 許可する管理 API の URL
     */
    private function loginAsOperator(array $urls): void
    {
        UserGroupFactory::make([
            'id' => 2,
            'name' => 'operators',
            'title' => 'operators',
            'auth_prefix' => 'Admin,Api/Admin',
            'auth_prefix_settings' => json_encode(['Admin' => ['type' => '2'], 'Api/Admin' => ['type' => '2']]),
        ])->persist();
        UserFactory::make(['id' => 2, 'name' => 'operator', 'email' => 'operator@example.com', 'status' => true])->persist();
        UsersUserGroupFactory::make(['user_id' => 2, 'user_group_id' => 2])->persist();
        foreach($urls as $url) {
            PermissionFactory::make([
                'user_group_id' => 2, 'url' => $url, 'method' => 'POST', 'auth' => true, 'status' => true,
            ])->persist();
        }
        McpContext::setLoginUserId(2);
    }

    /**
     * test addMailContent でフォームと入力項目をまとめて作成できる
     */
    public function testAddMailContentWithFields()
    {
        $result = $this->callOk('addMailContent', [
            'title' => 'お問い合わせ', 'name' => 'inquiry', 'status' => 1, 'sender1' => 'admin@example.com',
            'acceptBegin' => '2026-01-01 00:00:00', 'publishEnd' => '2030-01-01 00:00:00',
            'fields' => $this->getFields(),
        ]);

        $this->assertEquals('お問い合わせ', $result['content']['title']);
        $this->assertEquals('inquiry', $result['content']['name']);
        $this->assertEquals('BcMail', $result['content']['plugin']);
        $this->assertEquals('MailContent', $result['content']['type']);
        $this->assertEquals(1, $result['content']['author_id']);
        $this->assertTrue($result['content']['self_status']);
        $this->assertEquals('admin@example.com', $result['sender_1']);
        // フォームの受付期間とページの公開期間は別の項目に保存される
        $this->assertStringStartsWith('2026-01-01', $result['publish_begin']);
        $this->assertStringStartsWith('2030-01-01', $result['content']['self_publish_end']);
        // 指定しなかった項目は初期値になる
        $this->assertEquals('default', $result['form_template']);
        $this->assertEquals('mail_default', $result['mail_template']);

        // 渡した順に並ぶ
        $this->assertEquals(['your_name', 'email', 'kind'], array_column($result['mail_fields'], 'field_name'));
        $list = $this->callOk('getMailFields', ['mailContentId' => $result['id']]);
        $this->assertEquals(['your_name', 'email', 'kind'], array_column($list['data'], 'field_name'));
        // 受信データのテーブルに列ができる
        foreach(['your_name', 'email', 'kind'] as $column) {
            $this->assertContains($column, $this->getMessageColumns($result['id']));
        }
    }

    /**
     * test addMailContent は省略時に非公開・入力項目なしで作成する
     */
    public function testAddMailContentDefaults()
    {
        $result = $this->callOk('addMailContent', ['title' => 'フォーム']);
        $this->assertFalse($result['content']['self_status']);
        $this->assertEquals(1, $result['content']['site_id']);
        $this->assertArrayNotHasKey('mail_fields', $result);
        $this->assertEquals(['id', 'modified', 'created'], $this->getMessageColumns($result['id']));
    }

    /**
     * test 入力項目に誤りがあるとフォームも作成しない
     *
     * @dataProvider invalidFieldsDataProvider
     */
    public function testAddMailContentWithInvalidFields(array $field, string $expected)
    {
        $message = $this->callNg('addMailContent', [
            'title' => 'お問い合わせ',
            'fields' => array_merge($this->getFields(), [$field]),
        ]);
        $this->assertStringContainsString($expected, $message);
        $this->assertEquals(0, TableRegistry::getTableLocator()->get('BcMail.MailContents')->find()->count());
        $this->assertEquals(0, TableRegistry::getTableLocator()->get('BcMail.MailFields')->find()->count());
    }

    public static function invalidFieldsDataProvider(): array
    {
        $base = ['name' => '項目', 'fieldName' => 'item', 'type' => 'text'];
        return [
            '同時に指定した項目と重複' => [['fieldName' => 'email'] + $base, '重複しています'],
            'フィールド名の文字種' => [['fieldName' => 'Item-1'] + $base, '小文字の半角英数字'],
            '予約名称' => [['fieldName' => 'select'] + $base, 'システム予約名称'],
            '受信データの管理列' => [['fieldName' => 'created'] + $base, '利用できません'],
            '選択肢がない' => [['type' => 'radio'] + $base, '選択リストを入力してください'],
            '選択肢の区切り文字' => [['type' => 'radio', 'source' => ['A|B']] + $base, '「|」と改行は使えません'],
            '選択肢が空白だけ' => [['type' => 'radio', 'source' => ['A', '　']] + $base, '空白だけの選択肢'],
            'スクリプト' => [['attention' => '<script>alert(1)</script>'] + $base, 'スクリプトの入力は許可されていません'],
        ];
    }

    /**
     * test 入力項目の登録が途中で失敗しても、続きから再開できる
     */
    public function testAddMailContentPartialFailure()
    {
        $eventManager = EventManager::instance();
        $listener = function($event, $entity) {
            if ($entity->getSource() === 'BcMail.MailFields' && $entity->field_name === 'email') throw new \Exception('保存に失敗しました');
        };
        $eventManager->on('Model.beforeSave', $listener);
        [$result] = $this->callMcpTool('addMailContent', ['title' => 'お問い合わせ', 'fields' => $this->getFields()]);
        $eventManager->off('Model.beforeSave', $listener);

        $this->mailContentIds[] = $result['mail_content_id'];
        $this->assertEquals('保存に失敗しました', $result['content']);
        $this->assertEquals(['your_name'], $result['added_fields']);
        $this->assertEquals('email', $result['failed_field']);
        $this->assertStringContainsString('2 件目', $result['message']);
        // 失敗した項目の列が残ると、同じ項目を追加し直せない
        $this->assertNotContains('email', $this->getMessageColumns($result['mail_content_id']));

        foreach(array_slice($this->getFields(), 1) as $field) {
            $this->callOk('addMailField', ['mailContentId' => $result['mail_content_id']] + $field);
        }
        $list = $this->callOk('getMailFields', ['mailContentId' => $result['mail_content_id']]);
        $this->assertEquals(['your_name', 'email', 'kind'], array_column($list['data'], 'field_name'));
    }

    /**
     * test 項目の追加権限がないユーザーは、まとめて作成することもできない
     *
     * addMailContent の fields を、入力項目の追加制限の抜け道にさせない
     */
    public function testAddMailContentWithFieldsRequiresFieldPermission()
    {
        $this->loginAsOperator(['/baser/api/admin/bc-mail/mail_contents/add.json']);
        $this->assertTrue((new PermissionManager())->checkPermission('addMailContent', [2], []));

        $message = $this->callNg('addMailContent', ['title' => 'お問い合わせ', 'fields' => $this->getFields()]);
        $this->assertStringContainsString('入力項目を追加する権限がありません', $message);
        $this->assertEquals(0, TableRegistry::getTableLocator()->get('BcMail.MailContents')->find()->count());

        // 入力項目を渡さなければ作成できる
        $this->callOk('addMailContent', ['title' => 'お問い合わせ']);
    }

    /**
     * test 項目の追加権限があるユーザーは、まとめて作成できる
     */
    public function testAddMailContentWithFieldsAllowed()
    {
        $this->loginAsOperator([
            '/baser/api/admin/bc-mail/mail_contents/add.json',
            '/baser/api/admin/bc-mail/mail_fields/add/*.json',
        ]);
        $result = $this->callOk('addMailContent', ['title' => 'お問い合わせ', 'fields' => $this->getFields()]);
        $this->assertCount(3, $result['mail_fields']);
        $this->assertEquals(2, $result['content']['author_id']);
    }

    /**
     * test editMailContent は指定した項目だけを変更する
     */
    public function testEditMailContentKeepsOtherValues()
    {
        $added = $this->callOk('addMailContent', [
            'title' => 'お問い合わせ', 'name' => 'inquiry', 'status' => 1,
            'sender1' => 'admin@example.com', 'sender2' => 'bcc@example.com', 'thanks' => '<p>送信しました</p>',
            'acceptBegin' => '2026-01-01 00:00:00', 'acceptEnd' => '2026-12-31 00:00:00',
        ]);

        $result = $this->callOk('editMailContent', ['id' => $added['id'], 'subjectUser' => '受け付けました']);
        $this->assertEquals('受け付けました', $result['subject_user']);
        foreach(['sender_1', 'sender_2', 'thanks', 'publish_begin', 'publish_end', 'subject_admin', 'save_info'] as $column) {
            $this->assertEquals($added[$column], $result[$column], $column);
        }
        foreach(['title', 'name', 'self_status', 'parent_id', 'url'] as $column) {
            $this->assertEquals($added['content'][$column], $result['content'][$column], $column);
        }

        // コンテンツ側の項目だけを変更しても送信先は消えない
        $result = $this->callOk('editMailContent', ['id' => $added['id'], 'title' => '資料請求', 'status' => 0]);
        $this->assertEquals('資料請求', $result['content']['title']);
        $this->assertFalse($result['content']['self_status']);
        $this->assertEquals('inquiry', $result['content']['name']);
        $this->assertEquals('admin@example.com', $result['sender_1']);

        // 空文字を指定すると、サイトの管理者メールアドレスを使う設定に戻る
        $result = $this->callOk('editMailContent', ['id' => $added['id'], 'sender1' => '']);
        $this->assertSame('', $result['sender_1']);
    }

    /**
     * test editMailContent は受付終了日時だけの変更でも前後関係を確認する
     */
    public function testEditMailContentChecksAcceptPeriod()
    {
        $added = $this->callOk('addMailContent', ['title' => 'フォーム', 'acceptBegin' => '2026-06-01 00:00:00']);
        $message = $this->callNg('editMailContent', ['id' => $added['id'], 'acceptEnd' => '2026-01-01 00:00:00']);
        $this->assertStringContainsString('公開終了日は、公開開始日より新しい日付', $message);
    }

    /**
     * test editMailContent は公開終了日時だけの変更でも前後関係を確認する
     */
    public function testEditMailContentChecksPublishPeriod()
    {
        $added = $this->callOk('addMailContent', ['title' => 'フォーム', 'publishBegin' => '2026-06-01 00:00:00']);
        $this->callNg('editMailContent', ['id' => $added['id'], 'publishEnd' => '2026-01-01 00:00:00']);
        $saved = $this->callOk('getMailContent', ['id' => $added['id']]);
        $this->assertNull($saved['content']['self_publish_end']);

        // 正しい終了日時なら、開始日時を保ったまま保存できる
        $result = $this->callOk('editMailContent', ['id' => $added['id'], 'publishEnd' => '2026-12-31 00:00:00']);
        $this->assertEquals($added['content']['self_publish_begin'], $result['content']['self_publish_begin']);
        $this->assertStringStartsWith('2026-12-31', $result['content']['self_publish_end']);
    }

    /**
     * test getMailContents と getMailContent
     */
    public function testGetMailContents()
    {
        $first = $this->callOk('addMailContent', ['title' => 'お問い合わせ', 'name' => 'a', 'status' => 1, 'fields' => $this->getFields()]);
        $second = $this->callOk('addMailContent', ['title' => '資料請求', 'name' => 'b']);

        $ids = fn(array $args) => array_column($this->callOk('getMailContents', $args)['data'], 'id');
        $this->assertEquals([$first['id'], $second['id']], $ids([]));
        $this->assertEquals([$first['id']], $ids(['status' => 1]));
        $this->assertEquals([$second['id']], $ids(['keyword' => '資料']));
        $this->assertEquals([$second['id']], $ids(['limit' => 1, 'page' => 2]));
        $this->assertEquals([], $ids(['siteId' => 99]));

        $single = $this->callOk('getMailContent', ['id' => $first['id']]);
        $this->assertEquals('お問い合わせ', $single['content']['title']);
        // 入力項目は別のアクセスルールで守られているため含めない
        $this->assertArrayNotHasKey('mail_fields', $single);
    }

    /**
     * test deleteMailContent はゴミ箱へ移し、入力項目と受信データのテーブルは残す
     */
    public function testDeleteMailContent()
    {
        $added = $this->callOk('addMailContent', ['title' => 'お問い合わせ', 'fields' => $this->getFields()]);
        $this->assertNotNull($this->getMessageColumns($added['id']));

        $result = $this->callOk('deleteMailContent', ['id' => $added['id']]);
        $this->assertEquals('お問い合わせ', $result['title']);
        $this->assertNotNull($this->getMessageColumns($added['id']));
        $this->assertEquals(1, TableRegistry::getTableLocator()->get('BcMail.MailContents')->find()->count());
        $this->assertGreaterThan(0, TableRegistry::getTableLocator()->get('BcMail.MailFields')->find()->count());
        $this->assertEquals(0, TableRegistry::getTableLocator()->get('BaserCore.Contents')->find()->where(['type' => 'MailContent'])->count());
        $this->callNg('getMailContent', ['id' => $added['id']]);

        // ゴミ箱から戻すと、入力項目ごと元に戻る
        $this->callOk('restoreContent', ['id' => $added['content']['id']]);
        $this->assertEquals('お問い合わせ', $this->callOk('getMailContent', ['id' => $added['id']])['content']['title']);
    }

    /**
     * test 権限の判定に使う URL が、アクセスルールの初期値と一致する
     */
    public function testGetPermissionUrl()
    {
        $manager = new PermissionManager();
        $base = '/baser/api/admin/bc-mail/mail_contents';
        $this->assertEquals(['GET' => "$base/index.json"], $manager->getPermissionUrl('getMailContents', []));
        $this->assertEquals(['GET' => "$base/view/1.json"], $manager->getPermissionUrl('getMailContent', ['id' => 1]));
        $this->assertEquals(['POST' => "$base/add.json"], $manager->getPermissionUrl('addMailContent', []));
        $this->assertEquals(['POST' => "$base/edit/1.json"], $manager->getPermissionUrl('editMailContent', ['id' => 1]));
        $this->assertEquals(['POST' => "$base/delete/1.json"], $manager->getPermissionUrl('deleteMailContent', ['id' => 1]));
        $this->assertFalse($manager->getPermissionUrl('deleteMailContent', []));
    }

}
