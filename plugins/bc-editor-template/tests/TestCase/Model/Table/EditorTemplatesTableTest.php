<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) baserCMS Users Community <https://basercms.net/community/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.0.0
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcEditorTemplate\Test\TestCase\Model\Table;

use BaserCore\TestSuite\BcTestCase;
use BaserCore\Test\Scenario\InitAppScenario;
use BcEditorTemplate\Model\Table\EditorTemplatesTable;
use Cake\Routing\Router;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * Class EditorTemplatesTable
 *
 * @property EditorTemplatesTable $EditorTemplatesTable
 */
class EditorTemplatesTableTest extends BcTestCase
{

    /**
     * ScenarioAwareTrait
     */
    use ScenarioAwareTrait;

    /**
     * Set Up
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->EditorTemplatesTable = $this->getTableLocator()->get('BcEditorTemplate.EditorTemplates');
    }

    /**
     * Tear Down
     *
     * @return void
     */
    public function tearDown(): void
    {
        unset($this->EditorTemplatesTable);
        parent::tearDown();
    }

    /**
     * validate
     */
    public function test_initialize()
    {
        $this->assertEquals('editor_templates', $this->EditorTemplatesTable->getTable());
        $this->assertEquals('id', $this->EditorTemplatesTable->getPrimaryKey());
        $this->assertTrue($this->EditorTemplatesTable->hasBehavior('Timestamp'));
        $this->assertTrue($this->EditorTemplatesTable->hasBehavior('BcUpload'));
    }

    /**
     * validate
     */
    public function test_validationDefault()
    {
        $validator = $this->EditorTemplatesTable->getValidator('default');
        //入力フィールドのデータが超えた場合
        $errors = $validator->validate([
            'name' => str_repeat('a', 51),
            'description' => str_repeat('a', 256),
        ]);

        //戻り値を確認
        $this->assertEquals('テンプレート名は50文字以内で入力してください。', current($errors['name']));
        $this->assertEquals('説明文は255文字以内で入力してください。', current($errors['description']));

        //テンプレート名を入力しない場合、
        $errors = $validator->validate([
            'name' => ''
        ]);

        //戻り値を確認
        $this->assertEquals('テンプレート名を入力してください。', current($errors['name']));

        //許可されていないファイルをアップロードした場合、
        $errors = $validator->validate([
            'image' => 'image.ppp'
        ]);

        //戻り値を確認
        $this->assertEquals('許可されていないファイルです。', current($errors['image']));
    }

    /**
     * validate - コンテンツのスクリプトは管理者だけが入力できる
     */
    public function test_validationDefault_htmlContainsScript()
    {
        $validator = $this->EditorTemplatesTable->getValidator('default');
        $script = ['name' => 'test', 'html' => '<p>test</p><img src="x" onerror="alert(1)" alt="">'];

        // 管理者以外は、スクリプトを含む値を保存できない
        $errors = $validator->validate($script);
        $this->assertEquals('コンテンツでスクリプトの入力は許可されていません。', current($errors['html']));

        // スクリプトを含まない値と空の値は保存できる
        $this->assertEmpty($validator->validate(['name' => 'test', 'html' => '<p class="lead"><img src="/img/a.png" alt=""></p>']));
        $this->assertEmpty($validator->validate(['name' => 'test', 'html' => '']));

        // 管理者は、スクリプトを含む値も保存できる
        $this->loadFixtureScenario(InitAppScenario::class);
        Router::setRequest($this->loginAdmin($this->getRequest('/baser/admin')));
        $this->assertEmpty($validator->validate($script));
    }

}
