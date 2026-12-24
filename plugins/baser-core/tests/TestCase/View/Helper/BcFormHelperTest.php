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

namespace BaserCore\Test\TestCase\View\Helper;

use BaserCore\Test\Factory\ContentFactory;
use BaserCore\Test\Factory\PageFactory;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use Cake\Event\Event;
use Cake\Event\EventList;
use Cake\Event\EventManager;
use BaserCore\View\BcAdminAppView;
use BaserCore\Model\Entity\Content;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\View\Helper\BcFormHelper;
use BaserCore\Model\Entity\ContentFolder;
use BaserCore\Event\BcContentsEventListener;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * Class BcFormHelperTest
 * @property BcFormHelper $BcForm
 */
class BcFormHelperTest extends BcTestCase
{

    use ScenarioAwareTrait;

    /**
     * setUp method
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $View = new BcAdminAppView($this->getRequest('/contacts/add'));
        $View->setRequest($View->getRequest()->withAttribute('formTokenData', [
            'unlockedFields' => [],
            'dummy'
        ]));
        $eventedView = $View->setEventManager(EventManager::instance()->on(new BcContentsEventListener('page'))->setEventList(new EventList()));
        $this->BcForm = new BcFormHelper($eventedView);
    }
    /**
     * tearDown method
     *
     * @return void
     */
    public function tearDown(): void
    {
        unset($this->BcForm);
        parent::tearDown();
    }

    /**
     * コントロールソースを取得する
     * Model側でメソッドを用意しておく必要がある
     *
     * @param string $field フィールド名
     * @param array $options
     * @dataProvider getControlSourceProvider
     */
    public function testGetControlSource($field, $expected)
    {
        UserGroupFactory::make(['id' => 1, 'title' => 'システム管理'])->persist();
        UserGroupFactory::make(['id' => 2, 'title' => 'サイト運営者'])->persist();
        UserGroupFactory::make(['id' => 3, 'title' => 'その他のグループ'])->persist();

        $result = $this->BcForm->getControlSource($field);
        if ($result) {
            $result = $result->toArray();
        } else {
            $result = [];
        }
        $this->assertEquals($expected, $result);
    }

    public static function getControlSourceProvider()
    {
        return [
            ['hoge', []],
            ['', []],
            ['BaserCore.Users.user_group_id', [1 => 'システム管理', 2 => 'サイト運営者', 3 => 'その他のグループ']]
        ];
    }

    /**
     * testDatePicker
     * @param string $fieldName フィールド文字列
     * @param array $attributes HTML属性
     * @param string $expected 期待値
     * @param string $message テストが失敗した時に表示されるメッセージ
     * @dataProvider datePickerDataProvider
     */
    public function testDatePicker($fieldName, $attributes, $expected, $message)
    {
        $result = $this->BcForm->datePicker($fieldName, $attributes);
        $this->assertMatchesRegularExpression('/' . $expected . '/s', $result, $message);
    }

    public static function datePickerDataProvider()
    {
        return [
            ['baser', [], 'type="text".*"#baser"', 'datepicker()が出力できません'],
            ['baser', ['test1' => 'testValue1'], 'test1="testValue1"', '要素に属性を付与できません'],
            ['baser', ['value' => '2010-4-1'], 'value="2010\/4\/1"', '時間を指定できません'],
        ];
    }

    /**
     * 日付カレンダーと時間フィールド
     *
     * @param string $fieldName
     * @param array $attributes
     * @param string $expected 期待値
     * @param string $message テストが失敗した時に表示されるメッセージ
     * @dataProvider dateTimePickerDataProvider
     */
    public function testDateTimePicker($fieldName, $attributes, $expected, $message)
    {
        $this->BcForm->create();
        $result = $this->BcForm->dateTimePicker($fieldName, $attributes);
        $this->assertMatchesRegularExpression('/' . $expected . '/s', $result, $message);
    }

    public static function dateTimePickerDataProvider()
    {
        return [
            ['baser', [], '<span><label.*?>日付.+?<input .+?<span><label.*?>時間.+?<input .+?<input type="hidden".+?', 'dateTimePicker()が出力されません'],
            ['baser', ['value' => '2010-4-1 11:22:33'], 'value="2010\/4\/1".*value="11:22:33".*value="2010-4-1 11:22:33"', '時間指定が正しく出力できません'],
            ['baser', ['value' => '2010-04-01 11:22:33'], 'value="2010\/04\/01".*value="11:22:33".*value="2010-04-01 11:22:33"', '時間指定が正しく出力できません'],
            ['baser', ['value' => '2010-4-1 '], 'value="2010\/4\/1".*value="".* value="2010-4-1 "', '時間を指定いない場合出力できません'],
            ['baser', ['value' => '2010 hogehoge'], 'value="2010".*value="hogehoge".*value="2010 hogehoge"', '時間指定が不適切でない場合出力できません'],
            ['baser', ['value' => 'hoge hogehoge'], 'value="hoge".*value="hogehoge".*value="hoge hogehoge"', '時間指定が不適切でない場合出力できません']
        ];
    }

    /**
     * Creates a hidden input field.
     *
     * @param string $fieldName Name of a field, in the form of "Modelname.fieldname"
     * @param array $options Array of HTML attributes.
     * @param string $expected 期待値
     * @param string $message テストが失敗した時に表示されるメッセージ
     * @dataProvider hiddenDataProvider
     */
    public function testHidden($fieldName, $options, $expected, $message)
    {
        $this->BcForm->create();
        $result = $this->BcForm->hidden($fieldName, $options);
        $this->assertMatchesRegularExpression('/' . $expected . '/s', $result, $message);
    }

    public static function hiddenDataProvider()
    {
        return [
            ['test', [], '<input type="hidden" name="test"', 'hidden()を出力できません'],
            ['test', ['class' => 'bcclass'], 'class="bcclass"', '属性を付与できません'],
            ['test', ['multiple' => 'checkbox', 'value' => ['value1', 'value2']], 'value="value1".*value="value2"', '値を複数追加できません'],
        ];
    }


    /**
     * create
     * フック用にラッピング
     *
     * @param array $model
     * @param array $options
     * @return string
     */
    public function testCreate()
    {
        UserFactory::make(['id'=>1])->persist();
        // 引数がない場合
        $result = $this->BcForm->create();
        $this->assertMatchesRegularExpression('/<form method="post" accept-charset="utf-8" novalidate="novalidate" action="\/contacts\/add">.*/', $result);
        // 引数が既存エンティティの場合の場合
        $user = $this->getTableLocator()->get('BaserCore.Users')->get(1);
        $result = $this->BcForm->create($user);
        $this->assertMatchesRegularExpression('/<form method="post" accept-charset="utf-8" novalidate="novalidate" action="\/contacts\/add"><div style="display:none;"><input type="hidden" name="_method" value="PUT"><\/div>.*/', $result);
        $this->assertEventFired('Helper.Form.beforeCreate');
        $this->assertEventFired('Helper.Form.afterCreate');
    }


    /**
     * end
     * フック用にラッピング
     */
    public function testEnd()
    {
        // 通常
        $result = $this->BcForm->end();
        $this->assertEquals('</form>', $result);

        // トークン付き
        $view = $this->BcForm->getView();
        $request = $view->getRequest();
        $view->setRequest($request->withAttribute('formTokenData', ['test']));
        $usersTable = $this->getTableLocator()->get('BaserCore.Users');
        $user = $usersTable->find()->where(['id' => 1])->first();
        $this->BcForm->create($user);
        $result = $this->BcForm->end();
        $this->assertStringContainsString('</div></form>', $result);

        // beforeEnd
        $this->entryEventToMock(self::EVENT_LAYER_HELPER, 'Form.beforeEnd', function(Event $event){
            $data = $event->getData();
            $this->assertTrue(array_key_exists('id', $data));
            $this->assertTrue(array_key_exists('secureAttributes', $data));
            $event->setData('secureAttributes', ['debugSecurity' => true]);
        });
        $this->BcForm->create($user);
        $result = $this->BcForm->end();
        $this->assertStringContainsString('_Token[debug]', $result);

        // afterEnd
        $this->entryEventToMock(self::EVENT_LAYER_HELPER, 'Form.afterEnd', function(Event $event){
            $data = $event->getData();
            $this->assertTrue(array_key_exists('id', $data));
            $this->assertTrue(array_key_exists('out', $data));
            $event->setData('out', 'test');
        });
        $this->assertEquals('test', $this->BcForm->end());
    }

    /**
     * testSubmit
     *
     * @return void
     */
    public function testSubmit()
    {
        $result = $this->BcForm->submit('保存');
        $this->assertMatchesRegularExpression('/<div class="submit"><input type="submit" value="保存"><\/div>/', $result);
        $this->assertEventFired('Helper.Form.afterSubmit');
    }

    /**
     * ラベルを取得する
     */
    public function testLabel()
    {
        $expected = 'class="bca-label"';
        $result = $this->BcForm->label('User.id', 'id', ['class' => 'bca-label']);
        $this->assertMatchesRegularExpression('/' . $expected . '/s', $result, 'ラベルに正しいクラスが付与できません');
    }

    /**
     * CKEditorを出力する
     *
     * @param string $fieldName
     * @param array $options
     * @param array $editorOptions
     * @param array $styles
     * @param string $expected 期待値
     * @param string $message テストが失敗した時に表示されるメッセージ
     * @dataProvider ckeditorDataProvider
     */
    public function testCkeditor($fieldName, $options, $expected, $message)
    {
        $this->BcForm->BcCkeditor->BcAdminForm->create();
        $result = $this->BcForm->ckeditor($fieldName, $options);
        $this->assertMatchesRegularExpression('/' . $expected . '/s', $result, $message);
    }

    public static function ckeditorDataProvider()
    {
        return [
            ['test', [], '<textarea name="test".*bca-textarea__textarea', 'CKEditorを出力できません'],
            ['test', ['editorUseDraft' => true, 'editorPreviewModeId' => "name"], '<textarea name="test".*<input type="hidden" name="name" id="name" value="publish"', 'オプションを設定できません'],
        ];
    }

    /**
     * エディタを表示する
     *
     * @param string $fieldName
     * @param array $options
     * @param string $expected 期待値
     * @param string $message テストが失敗した時に表示されるメッセージ
     * @dataProvider editorDataProvider
     */
    public function testEditor($fieldName, $options, $expected, $message)
    {
        $this->BcForm->BcCkeditor->BcAdminForm->create();
        $result = $this->BcForm->editor($fieldName, $options);
        $this->assertMatchesRegularExpression('/' . $expected . '/s', $result, $message);
    }

    public static function editorDataProvider()
    {
        return [
            ['test', [], '<span class="bca-textarea"><textarea name="test" style="width:99%;height:540px" .*', 'CKEditorを出力できません'],
            ['test', ['editorUseDraft' => true, 'editorPreviewModeId' => "name"], '<span class="bca-textarea"><textarea name="test" .*<input type="hidden" name="name" id="name" value="publish"', 'オプションを設定できません'],
        ];
    }


    /**
     * 都道府県用のSELECTタグを表示する
     *
     * @param string $fieldName Name attribute of the SELECT
     * @param mixed $selected Selected option
     * @param array $attributes Array of HTML options for the opening SELECT element
     * @param string $expected 期待値
     * @param string $message テストが失敗した時に表示されるメッセージ
     * @dataProvider prefTagDataProvider
     */
    public function testPrefTag($fieldName, $selected, $attributes, $expected, $message)
    {
        $result = $this->BcForm->prefTag($fieldName, $selected, $attributes);
        $this->assertMatchesRegularExpression('/' . $expected . '/s', $result, $message);
    }

    public static function prefTagDataProvider()
    {
        return [
            ['test', null, [], '<select name="test">.*<option value="">都道府県.*<option value="1">北海道.*<option value="47">沖縄県', 'prefTag()を出力できません'],
            ['test', '40', [], '<option value="40" selected="selected">', '要素を選択状態にできません'],
            ['test', null, ['class' => 'testclass'], ' class="testclass"', '要素に属性を付与できません'],
        ];
    }


    /**
     * ファイルインプットボックス出力
     *
     * @param string $fieldName
     * @param array $options
     * @param string $expected 期待値
     * @param string $message テストが失敗した時に表示されるメッセージ
     * @dataProvider fileDataProvider
     */
    public function testFile($fieldName, $options, $expected, $message = null)
    {
        $pagesTable = $this->getTableLocator()->get('BaserCore.Pages');
        $page = $pagesTable->find()->where(['Pages.id' => 2])->contain(['Contents'])->first();
        $this->BcForm->create($page);
        $result = $this->BcForm->file($fieldName, $options);
        $this->assertMatchesRegularExpression('/' . $expected . '/s', $result, $message);
    }

    public static function fileDataProvider()
    {
        return [
            ['hoge', [], '<input type="file" name="hoge"', 'ファイルインプットボックス出力できません'],
            ['hoge', ['imgsize' => '50'], 'imgsize="50"', 'ファイルインプットボックス出力できません'],
            ['hoge', ['link' => 'page'], 'link="page"', 'ファイルインプットボックス出力できません'],
            ['hoge', ['delCheck' => 'page'], 'delCheck="page"', 'ファイルインプットボックス出力できません'],
            ['hoge', ['force' => 'page'], 'force="page"', 'ファイルインプットボックス出力できません'],
            ['hoge', ['rel' => 'page'], 'rel="page"', 'ファイルインプットボックス出力できません'],
            ['hoge', ['title' => 'page'], 'title="page"', 'ファイルインプットボックス出力できません'],
            ['hoge', ['width' => 'page'], 'width="page"', 'ファイルインプットボックス出力できません'],
            ['hoge', ['height' => 'page'], 'height="page"', 'ファイルインプットボックス出力できません'],
            ['hoge', ['value' => 'page'], '<input type="file" name="hoge"', 'ファイルインプットボックス出力できません'],
            ['hoge', ['hoge' => 'page'], 'hoge="page"', 'ファイルインプットボックス出力できません']
        ];
    }

    /**
     * フォームの最後のフィールドの後に発動する前提としてイベントを発動する
     *
     * @param string $type フォームのタイプ タイプごとにイベントの登録ができる
     * @dataProvider dispatchAfterFormDataProvider
     */
    public function testDispatchAfterForm($type, $fields, $res, $expected)
    {
        $this->attachEvent(['Helper.Form.after' . $type . 'Form' => ['callable' => function(Event $event) use ($fields, $res) {
            $event->setData('fields', $fields);
            // CakePHP 5 ではイベントリスナーからの戻り値は非推奨のため setResult() を使う
            $event->setResult($res);
        }]]);
        $result = $this->BcForm->dispatchAfterForm($type);
        $this->assertMatchesRegularExpression('/' . $expected . '/s', $result);
        $this->resetEvent();
    }

    public static function dispatchAfterFormDataProvider()
    {
        return [
            ['Hoge', [['title' => '1', 'input' => '2']], true, '<tr><th class="bca-form-table__label">1<\/th>\n<td class="bca-form-table__input">2<\/td>\n<\/tr>'],
            ['Hoge', [['title' => '1', 'input' => '2']], false, '<tr><th class="bca-form-table__label">1<\/th>\n<td class="bca-form-table__input">2<\/td>\n<\/tr>'],
            ['Hoge', '', true, ''],
            ['Hoge', '', false, ''],
        ];
    }

    /**
     * testFileUploadField method
     *
     * @return void
     */
    public function testFileUploadField()
    {
        $fieldName = 'Content.upload';
        $this->BcForm->setEntity($fieldName);
        // 通常
        $result = $this->BcForm->file($fieldName);
        $this->assertEquals('<input type="file" name="Content[upload]">', $result);
    }

    /**
     * ファイルアップロードフィールドのテスト
     *
     * データと画像が既に存在する場合について
     *
     * @return void
     */
    public function testFileUploadFieldWithImageFile()
    {
        $this->markTestIncomplete('このテストは、まだ実装されていません。');
        $fieldName = 'Contact.eye_catch';
        $request = $this->getRequest('/')->withData('Contact', [
            'id' => '1',
            'eye_catch' => 'template1.jpg',
            'modified' => '2013-07-21 01:41:12', 'created' => '2013-07-21 00:53:42',
        ]);
        $View = new BcAdminAppView($request);
        $BcForm = new BcFormHelper($View);

        $result = $BcForm->file($fieldName);
        $this->assertEquals('<input type="file" name="Contact[eye_catch]" id="ContactEyeCatch"/>&nbsp;<span><input type="hidden" name="Contact[eye_catch_delete]" value="0"/><input type="checkbox" name="Contact[eye_catch_delete]" value="1" id="ContactEyeCatchDelete"/><label for="ContactEyeCatchDelete">削除する</label></span><input type="hidden" name="Contact[eye_catch_]" value="template1.jpg" id="ContactEyeCatch"/><br /><figure><a href="/files/template1.jpg?271873778" rel="colorbox" title=""><img src="/files/template1.jpg?570639534" alt=""/></a><br><figcaption class="file-name">template1.jpg</figcaption></figure>', $result);

        // $expected = [
        //     ['input' => ['type' => 'file', 'name' => 'data[Contact][eye_catch]', 'id' => 'ContactEyeCatch']],
        //     '&nbsp;',
        //     ['span' => []],
        //     ['input' => ['type' => 'hidden', 'name' => 'data[Contact][eye_catch_delete]', 'id' => 'ContactEyeCatchDelete_', 'value' => '0']],
        //     ['input' => ['type' => 'checkbox', 'name' => 'data[Contact][eye_catch_delete]', 'value' => '1', 'id' => 'ContactEyeCatchDelete']],
        //     ['label' => ['for' => 'ContactEyeCatchDelete']],
        //     '削除する',
        //     '/label',
        //     '/span',
        //     ['input' => ['type' => 'hidden', 'name' => 'data[Contact][eye_catch_]', 'value' => 'template1.jpg', 'id' => 'ContactEyeCatch']],
        //     ['br' => true],
        //     ['figure' => []],
        //     ['a' => ['href' => 'preg:/' . preg_quote('/files/template1.jpg?', '/') . '\d+/', 'rel' => 'colorbox', 'title' => '']],
        //     ['img' => ['src' => 'preg:/' . preg_quote('/files/template1.jpg?', '/') . '\d+/', 'alt' => '']],
        //     '/a',
        //     ['br' => true],
        //     ['figcaption' => ['class' => 'file-name']],
        //     'template1.jpg',
        //     '/figcaption',
        //     '/figure',
        // ];
    }

    /**
     * フォームのIDを取得する
     *
     * @dataProvider createIdDataProvider
     */
    public function testCreateId($context, $options, $expected)
    {
        $request = $this->getRequest('/')->withParam('prefix', 'Admin')->withParam('controller', 'testController')->withParam('action', 'test');
        $BcForm = new BcFormHelper(new BcAdminAppView($request));
        $result = $this->execPrivateMethod($BcForm, "createId", [$context, $options]);
        $this->assertEquals($expected, $result);
    }
    public static function createIdDataProvider()
    {
        $context = new ContentFolder();
        $context->setSource("BaserCore.ContentFolder");
        $secondContext = new Content();
        $secondContext->setSource("BaserCore.Content");
        $arrayContext = [$context, $secondContext];
        return [
            // contextがない場合(Controller名が使われれるか)
            [null, [], "TestControllerAdminTestForm"],
            // context名が使われる場合
            [$context, [], "ContentFolderAdminTestForm"],
            // 複数のcontextが使用される場合１つ目のcontextがidとして使用される
            [$arrayContext, [], "ContentFolderAdminTestForm"],
            // 指定したoptionIDが使われる場合
            [$context, ['id' => 'testForm'], "testForm"],
        ];
        // return [
        //     ['', 'addForm'],
        //     ['hogehoge', 'hogehogeAddForm'],
        //     ['CakeSchema', 'CakeSchemaAddForm'],
        //     ['Content', 'ContentAddForm'],
        //     ['EditTemplate', 'EditTemplateAddForm'],
        //     ['Member', 'MemberAddForm'],
        //     ['Page', 'PageAddForm'],
        //     ['Plugin', 'PluginAddForm'],
        //     ['Site', 'SiteAddForm'],
        //     ['SiteConfig', 'SiteConfigAddForm'],
        //     ['Theme', 'ThemeAddForm'],
        //     ['ThemeFile', 'ThemeFileAddForm'],
        //     ['ThemeFolder', 'ThemeFolderAddForm'],
        //     ['Tool', 'ToolAddForm'],
        //     ['Updater', 'UpdaterAddForm'],
        //     ['User', 'UserAddForm'],
        //     ['UserGroup', 'UserGroupAddForm']
        // ];
    }
    /**
     * Paramや_registryAliasがなしの状態でフォームのIDを取得する場合（異常系）
     *
     */
    public function testCreateIdWithNoParam()
    {
        $context = new ContentFolder();
        $BcForm = new BcFormHelper(new BcAdminAppView($this->getRequest('/')->withParam('action', '')));
        $result = $this->execPrivateMethod($BcForm, "createId", [$context, []]);
        $this->assertNull($result);
    }

    /**
     * testGetIdandSetId
     *
     * @return void
     */
    public function testGetIdandSetId()
    {
        $result = $this->BcForm->setId("test");
        $this->assertEquals($this->BcForm->getId(), $result);
    }

    /**
     * test getTable
     */
    public function testGetTable()
    {
        PageFactory::make(['id' => 1])->persist();
        ContentFactory::make(['id' => 1, 'plugin' => 'BaserCore', 'type' => 'Page', 'entity_id' => 1])->persist();
        $pagesTable = $this->getTableLocator()->get('BaserCore.Pages');
        $page = $pagesTable->find()->where(['Pages.id' => 1])->contain(['Contents'])->first();
        $this->BcForm->create($page);

        // テーブル名なし
        $table = $this->BcForm->getTable('contents');
        $this->assertEquals('BaserCore\Model\Table\PagesTable', get_class($table));

        // テーブル名あり
        $table = $this->BcForm->getTable('Pages.contents');
        $this->assertEquals('BaserCore\Model\Table\PagesTable', get_class($table));

        // アソシエーションのテーブル名あり
        $table = $this->BcForm->getTable('Pages.content.eyecatch');
        $this->assertEquals('BaserCore\Model\Table\ContentsTable', get_class($table));
    }

    /**
     * test control
     */
    public function test_control()
    {
        $option = ['type' => 'radio', 'options' => [1, 2]];
        $result = $this->BcForm->control('country', $option);
        $this->assertStringContainsString('name="country"', $result);
        $this->assertStringContainsString('type="radio"', $result);
        $this->assertStringNotContainsString('legend', $result);
        $this->assertStringNotContainsString('error', $result);
        $this->assertStringNotContainsString('<label>', $result);
    }

    /**
     * test control with table option
     * tableオプションを使用したテーブル指定の動作確認
     */
    public function testControlWithTableOption()
    {
        // tableオプションを使用してアソシエーション先のテーブルを指定
        $result = $this->BcForm->control('eyecatch', [
            'type' => 'file',
            'table' => 'BaserCore.Contents'
        ]);

        $this->assertStringContainsString('name="eyecatch"', $result, 'フィールド名が正しく出力されていません');
        $this->assertStringContainsString('type="file"', $result, 'type属性が正しく出力されていません');
    }

    /**
     * test file outputs hidden for _tmp value
     * エンティティに{field}_tmp値がある場合、hidden[{field}_tmp]が出力される
     */
    public function testFileOutputsTmpHidden()
    {
        $contentsTable = $this->getTableLocator()->get('BaserCore.Contents');
        $content = $contentsTable->newEmptyEntity();
        $content->eyecatch_tmp = 'session_eyecatch_file.jpg';

        $this->BcForm->create($content);
        // BcUploadHelperにテーブルを指定（fileLink()が必要とする）
        $result = $this->BcForm->file('eyecatch', ['table' => 'BaserCore.Contents']);

        // _tmp hidden が出力されていることを確認
        $this->assertStringContainsString('name="eyecatch_tmp"', $result, 'eyecatch_tmp hiddenが出力されていません');
        $this->assertStringContainsString('value="session_eyecatch_file.jpg"', $result, '_tmpの値が正しくありません');
    }

    /**
     * test file nested field outputs hidden for _tmp value
     * ネストフィールド(content.eyecatch)でも_tmp hiddenが出力される
     */
    public function testFileNestedFieldTmpHidden()
    {
        PageFactory::make(['id' => 1])->persist();
        ContentFactory::make(['id' => 1, 'plugin' => 'BaserCore', 'type' => 'Page', 'entity_id' => 1])->persist();

        $pagesTable = $this->getTableLocator()->get('BaserCore.Pages');
        $page = $pagesTable->find()->where(['Pages.id' => 1])->contain(['Contents'])->first();

        // content.eyecatch_tmp を設定
        $page->content->eyecatch_tmp = 'session_content_eyecatch.jpg';

        $this->BcForm->create($page);
        // BcUploadHelperにContentsTableを指定（ネストフィールドでも同じ）
        $result = $this->BcForm->file('content.eyecatch', ['table' => 'BaserCore.Contents']);

        // ネストフィールドの _tmp hidden が出力されていることを確認（CakePHP はブラケット記法を使用）
        $this->assertStringContainsString('name="content[eyecatch_tmp]"', $result, 'content.eyecatch_tmp hiddenが出力されていません');
        $this->assertStringContainsString('value="session_content_eyecatch.jpg"', $result, '_tmpの値が正しくありません');
    }

    /**
     * test control type=file also outputs tmp hidden
     * control()にtype='file'を指定した場合も_tmp hiddenが出力される
     */
    public function testControlTypeFileOutputsTmpHidden()
    {
        $contentsTable = $this->getTableLocator()->get('BaserCore.Contents');
        $content = $contentsTable->newEmptyEntity();
        $content->eyecatch_tmp = 'session_via_control.jpg';

        $this->BcForm->create($content);
        // BcUploadHelperにテーブルを指定（control(type=file)→file()経由でfileLink()が必要とする）
        $result = $this->BcForm->control('eyecatch', ['type' => 'file', 'table' => 'BaserCore.Contents']);

        // control(type='file')でも_tmp hiddenが出力されることを確認
        $this->assertStringContainsString('name="eyecatch_tmp"', $result, 'control(type=file)でeyecatch_tmp hiddenが出力されていません');
        $this->assertStringContainsString('value="session_via_control.jpg"', $result, '_tmpの値が正しくありません');
    }

}
