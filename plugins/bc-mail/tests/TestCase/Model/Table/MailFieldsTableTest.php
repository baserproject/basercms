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

namespace BcMail\Test\TestCase\Model\Table;

use BaserCore\TestSuite\BcTestCase;
use BcMail\Model\Table\MailFieldsTable;
use BcMail\Test\Factory\MailFieldsFactory;
use BcMail\Test\Scenario\MailContentsScenario;
use BcMail\Test\Scenario\MailFieldsScenario;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * @property MailFieldsTable $MailFieldsTable
 */
class MailFieldsTableTest extends BcTestCase
{

    use ScenarioAwareTrait;

    /**
     * Set Up
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->MailFieldsTable = $this->getTableLocator()->get('BcMail.MailFields');
    }

    /**
     * Tear Down
     *
     * @return void
     */
    public function tearDown(): void
    {
        unset($this->MailFieldsTable);
        parent::tearDown();
    }

    /**
     * test initialize
     */
    public function test_initialize()
    {
        $this->assertEquals('mail_fields', $this->MailFieldsTable->getTable());
        $this->assertEquals('id', $this->MailFieldsTable->getPrimaryKey());
        $this->assertTrue($this->MailFieldsTable->hasBehavior('Timestamp'));
        $this->assertTrue($this->MailFieldsTable->hasAssociation('MailContents'));
    }

    /**
     * validate
     */
    public function test_validationDefaultNotError()
    {
        $validator = $this->MailFieldsTable->getValidator('default');
        $errors = $validator->validate([
            'name' => str_repeat('a', 255),
            'field_name' => str_repeat('a', 50),
            'mail_content_id' => 999,
            'type' => 'type',
            'head' => str_repeat('a', 255),
            'attention' => str_repeat('a', 255),
            'before_attachment' => str_repeat('a', 255),
            'after_attachment' => str_repeat('a', 255),
            'options' => str_repeat('a', 255),
            'class' => str_repeat('a', 255),
            'default_value' => str_repeat('a', 255),
            'description' => str_repeat('a', 255),
            'group_field' => str_repeat('a', 255),
            'group_valid' => str_repeat('a', 255)
        ]);
        $this->assertCount(0, $errors);
    }

    public function test_validationDefaultEmpty()
    {
        $validator = $this->MailFieldsTable->getValidator('default');
        $errors = $validator->validate([
            'name' => '',
            'type' => ''
        ]);
        $this->assertEquals('項目名を入力してください。', current($errors['name']));
        $this->assertEquals('タイプを入力してください。', current($errors['type']));
        // 新規作成時はフィールド名が必須
        $this->assertEquals('フィールド名を入力してください。', current($errors['field_name']));
    }


    public function test_validationDefaultOverText()
    {
        $validator = $this->MailFieldsTable->getValidator('default');
        $errors = $validator->validate([
            'name' => str_repeat('a', 256),
            'field_name' => str_repeat('a', 51),
            'mail_content_id' => 999,
            'type' => 'type',
            'head' => str_repeat('a', 256),
            'attention' => str_repeat('a', 256),
            'before_attachment' => str_repeat('a', 256),
            'after_attachment' => str_repeat('a', 256),
            'options' => str_repeat('a', 256),
            'class' => str_repeat('a', 256),
            'default_value' => str_repeat('a', 256),
            'description' => str_repeat('a', 256),
            'group_field' => str_repeat('a', 256),
            'group_valid' => str_repeat('a', 256)
        ]);

        $this->assertEquals('項目名は255文字以内で入力してください。', current($errors['name']));
        $this->assertEquals('フィールド名は50文字以内で入力してください。', current($errors['field_name']));
        $this->assertEquals('項目見出しは255文字以内で入力してください。', current($errors['head']));
        $this->assertEquals('注意書きは255文字以内で入力してください。', current($errors['attention']));
        $this->assertEquals('前見出しは255文字以内で入力してください。', current($errors['before_attachment']));
        $this->assertEquals('後見出しは255文字以内で入力してください。', current($errors['after_attachment']));
        $this->assertEquals('オプションは255文字以内で入力してください。', current($errors['options']));
        $this->assertEquals('クラス名は255文字以内で入力してください。', current($errors['class']));
        $this->assertEquals('初期値は255文字以内で入力してください。', current($errors['default_value']));
        $this->assertEquals('説明文は255文字以内で入力してください。', current($errors['description']));
        $this->assertEquals('グループ名は255文字以内で入力してください。', current($errors['group_field']));
        $this->assertEquals('グループ入力チェックは255文字以内で入力してください。', current($errors['group_valid']));
    }

    /**
     * HTMLを許容する付加文字列フィールドでも、スクリプトの入力は弾く
     * （フロント入力画面での stored XSS 対策・JPCERT#14353754）
     */
    public function test_validationDefaultContainsScript()
    {
        $validator = $this->MailFieldsTable->getValidator('default');
        $script = '<script>alert(1)</script>';
        $errors = $validator->validate([
            'name' => 'name',
            'field_name' => 'field_name',
            'mail_content_id' => 999,
            'type' => 'text',
            'head' => $script,
            'attention' => $script,
            'before_attachment' => $script,
            'after_attachment' => $script,
            'description' => $script,
        ]);
        $this->assertArrayHasKey('containsScript', $errors['head']);
        $this->assertArrayHasKey('containsScript', $errors['attention']);
        $this->assertArrayHasKey('containsScript', $errors['before_attachment']);
        $this->assertArrayHasKey('containsScript', $errors['after_attachment']);
        $this->assertArrayHasKey('containsScript', $errors['description']);
    }

    public function test_validationDefaultHankakuCheck()
    {
        $validator = $this->MailFieldsTable->getValidator('default');
        $errors = $validator->validate([
            'mail_content_id' => 999,
            'field_name' => '１２３ａｂｃ',
            'group_field' => '１２３ａｂｃ',
            'group_valid' => '１２３ａｂｃ'
        ]);

        $this->assertEquals('フィールド名は小文字の半角英数字、アンダースコアのみで入力してください。', current($errors['field_name']));
        $this->assertEquals('グループ名は半角英数字、ハイフン、アンダースコアで入力してください。', current($errors['group_field']));
        $this->assertEquals('グループ入力チェックは半角英数字、ハイフン、アンダースコアで入力してください。', current($errors['group_valid']));
    }

    public function test_validationDefaultAllowHyphenOnlyForGroupFields()
    {
        $validator = $this->MailFieldsTable->getValidator('default');
        $errors = $validator->validate([
            'name' => 'test',
            'mail_content_id' => 999,
            'type' => 'text',
            'field_name' => 'field-name',
            'group_field' => 'Group-Name',
            'group_valid' => 'Group-Valid'
        ]);

        $this->assertEquals('フィールド名は小文字の半角英数字、アンダースコアのみで入力してください。', current($errors['field_name']));
        $this->assertArrayNotHasKey('group_field', $errors);
        $this->assertArrayNotHasKey('group_valid', $errors);
    }

    public function test_validationDefaultDuplicate()
    {
        MailFieldsFactory::make(['mail_content_id' => 1, 'field_name' => 'field_1'])->persist();
        $validator = $this->MailFieldsTable->getValidator('default');
        $errors = $validator->validate([
            'mail_content_id' => 1,
            'field_name' => 'field_1'
        ]);

        $this->assertEquals('既に登録のあるフィールド名です。', current($errors['field_name']));
    }

    public function test_validationDefaultReserved()
    {
        $validator = $this->MailFieldsTable->getValidator('default');
        $errors = $validator->validate([
            'mail_content_id' => 1,
            'field_name' => 'select'
        ]);

        $this->assertEquals('システム予約名称のため利用できません。', current($errors['field_name']));
    }

    /**
     * コントロールソースを取得する
     */
    public function testGetControlSource()
    {
        //$field = null
        $rs = $this->MailFieldsTable->getControlSource();
        $this->assertEquals('テキスト', $rs['type']['text']);
        $this->assertEquals('Eメール形式チェック', $rs['valid_ex']['VALID_EMAIL']);
        $this->assertEquals('半角変換', $rs['auto_convert']['CONVERT_HANKAKU']);

        //$field != null
        $rs = $this->MailFieldsTable->getControlSource('type');
        $this->assertEquals('テキストエリア', $rs['textarea']);
        $this->assertEquals('隠しフィールド', $rs['hidden']);
    }

    /**
     * 同じ名称のフィールド名がないかチェックする
     * 同じメールコンテンツが条件
     */
    public function testDuplicateMailField()
    {
        $this->loadFixtureScenario(MailFieldsScenario::class);
        $this->loadFixtureScenario(MailContentsScenario::class);

        $context = [
            'field' => 'field_name',
            'data' => ['mail_content_id' => 1, 'id' => 2],
            'newRecord' => true
        ];
        //case false
        $result = $this->MailFieldsTable->duplicateMailField('name_1', $context);
        $this->assertFalse($result);

        //case true
        $result = $this->MailFieldsTable->duplicateMailField('name_test', $context);
        $this->assertTrue($result);

    }

    /**
     * メールフィールドの値として正しい文字列か検証する
     * 半角小文字英数字とアンダースコア
     */
    public function testHalfTextMailField()
    {
        //case true
        $string = 'abc123_';
        $result = $this->MailFieldsTable->halfTextMailField($string);
        $this->assertTrue($result);

        //case false
        $string = 'abcABC123_';
        $result = $this->MailFieldsTable->halfTextMailField($string);
        $this->assertFalse($result);

        //case false
        $string = 'abc123-_';
        $result = $this->MailFieldsTable->halfTextMailField($string);
        $this->assertFalse($result);
    }

    /**
     * グループ系フィールドの値として正しい文字列か検証する
     */
    public function testHalfTextMailGroupField()
    {
        //case true
        $string = 'abcABC123-_';
        $result = $this->MailFieldsTable->halfTextMailGroupField($string);
        $this->assertTrue($result);

        //case false
        $string = 'abcABC123-_:!';
        $result = $this->MailFieldsTable->halfTextMailGroupField($string);
        $this->assertFalse($result);
    }

    /**
     * 選択リストの入力チェック
     * @dataProvider sourceMailFieldDataProvider
     */
    public function test_sourceMailField($value, $context, $expected)
    {
        $result = $this->MailFieldsTable->sourceMailField($value, $context);
        $this->assertEquals($expected, $result);
    }

    public static function sourceMailFieldDataProvider()
    {
        return [
            ['radio', ['data' => ['type' => 'radio']], true],
            ['', ['data' => ['type' => 'radio']], false],
            ['select', ['data' => ['type' => 'select']], true],
            ['', ['data' => ['type' => 'select']], false],
            ['multi_check', ['data' => ['type' => 'multi_check']], true],
            ['', ['data' => ['type' => 'multi_check']], false],
            ['autozip', ['data' => ['type' => 'autozip']], true],
            ['', ['data' => ['type' => 'autozip']], false],
            ['text', ['data' => ['type' => 'text']], true]
        ];
    }


    /**
     * フィールドデータをコピーする
     */
    public function testCopy()
    {
        //準備
        MailFieldsFactory::make([
            'id' => 1,
            'mail_content_id' => 1,
            'no' => 1,
            'name' => '性',
            'field_name' => 'name_1',
            'type' => 'text',
            'head' => 'お名前',
            'attention' => '',
            'before_attachment' => '',
            'after_attachment' => '',
            'source' => '資料請求|問い合わせ|その他',
            'size' => 1,
            'text_rows' => 1,
            'maxlength' => 1,
            'options' => '',
            'class' => '',
            'default_value' => '',
            'description' => '',
            'group_field' => '',
            'group_valid' => '',
            'valid' => ''
        ])->persist();

        $options = ['sortUpdateOff' => false];
        $result = $this->MailFieldsTable->copy(1, null, $options);
        $this->assertEquals('性_copy', $result['name']);

        $data = MailFieldsFactory::make(['mail_content_id' => 2, 'field_name' => 'name_2', 'name' => 'hogeName', 'sort' => 999])->getEntity();
        $result = $this->MailFieldsTable->copy(false, $data, $options);
        $this->assertEquals('hogeName', $result['name']);

        // 未設定（null）の項目があっても複製できる
        MailFieldsFactory::make([
            'id' => 10, 'mail_content_id' => 3, 'no' => 1, 'name' => 'お名前', 'field_name' => 'name_3', 'type' => 'text',
            'attention' => null, 'description' => null, 'default_value' => null, 'group_field' => null,
        ])->persist();
        $result = $this->MailFieldsTable->copy(10, null, $options);
        $this->assertEquals('name_3_copy', $result['field_name']);
        $this->assertNull($result['description']);
    }

    /**
     * After Delete
     */
    public function testAfterDelete()
    {
        $this->markTestIncomplete('このテストは、まだ実装されていません。');
    }

    /**
     * After Save
     */
    public function testAfterSave()
    {
        $this->markTestIncomplete('このテストは、まだ実装されていません。');
    }

    /**
     * testFormatSource
     * @dataProvider formatSourceDataProvider
     */
    public function testFormatSource($source, $expected)
    {
        $result = $this->MailFieldsTable->formatSource($source);
        $this->assertEquals($expected, $result);
    }

    public static function formatSourceDataProvider()
    {
        return [
            ["  １|２|３|４|５", "１\n２\n３\n４\n５"],
            ["１|２ ３|４|５", "１\n２ ３\n４\n５"],
            ["\r１|\r２|３|４|５", "１\n２\n３\n４\n５"],
            ["１\n２\n３\n４\n５", "１\n２\n３\n４\n５"],
            // 選択リスト未入力（null）でも非推奨警告を出さずに空文字を返す
            [null, ""],
            ["１|\n２|３|４|５", "１\n\n２\n３\n４\n５"]
        ];
    }
}
