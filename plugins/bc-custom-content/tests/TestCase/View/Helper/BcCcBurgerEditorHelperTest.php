<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.4.3
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcCustomContent\Test\TestCase\View\Helper;

use BaserCore\TestSuite\BcTestCase;
use BaserCore\View\BcAdminAppView;
use BcCcBurgerEditor\View\Helper\BcCcBurgerEditorHelper;
use BcCustomContent\Model\Entity\CustomField;
use BcCustomContent\Model\Entity\CustomLink;
use Cake\Core\Configure;
use Cake\Core\Configure\Engine\PhpConfig;

/**
 * BcCcBurgerEditorHelper Test Case
 * @property BcCcBurgerEditorHelper $BcCcBurgerEditorHelper
 */
class BcCcBurgerEditorHelperTest extends BcTestCase
{

    /**
     * control() の実行中に標準出力へ出力された内容
     *
     * @var string
     */
    private $echoed = '';

    /**
     * setUp
     */
    public function setUp(): void
    {
        parent::setUp();
        // BurgerEditor のヘルパーが、プラグインの設定（Bge）を参照するため読み込む
        $this->loadPlugins(['BcBurgerEditor' => ['routes' => true], 'BcCcBurgerEditor']);
        if (Configure::read('Bge') === null) {
            if (!in_array('baser', Configure::configured(), true)) {
                Configure::config('baser', new PhpConfig());
            }
            Configure::load('BcBurgerEditor.setting', 'baser');
        }
        $this->BcCcBurgerEditorHelper = new BcCcBurgerEditorHelper(new BcAdminAppView($this->getRequest('/baser/admin')));
    }

    /**
     * tearDown
     */
    public function tearDown(): void
    {
        unset($this->BcCcBurgerEditorHelper);
        parent::tearDown();
    }

    /**
     * カスタムリンクを作成する
     *
     * @param array|null $meta カスタムフィールドの meta（null の場合は設定しない）
     * @return CustomLink
     */
    private function createLink(?array $meta = null): CustomLink
    {
        $field = new CustomField(['placeholder' => '', 'size' => 40]);
        if ($meta !== null) {
            $field->meta = $meta;
        }
        return new CustomLink(['name' => 'contents', 'custom_field' => $field]);
    }

    /**
     * control() を実行し、戻り値を返す
     *
     * エディタは、スクリプトの読み込みを戻り値ではなく標準出力へ出力するため、それを受け取って $echoed に保持する
     *
     * @param CustomLink $link
     * @return string
     */
    private function renderControl(CustomLink $link): string
    {
        ob_start();
        try {
            $result = $this->BcCcBurgerEditorHelper->control($link);
        } finally {
            $this->echoed = ob_get_clean();
        }
        return $result;
    }

    /**
     * test control
     *
     * 下書きを利用しない場合は、下書き用のフィールドを出力しない
     *
     * @dataProvider controlWithoutDraftDataProvider
     */
    public function test_control_withoutDraft(?array $meta)
    {
        $result = $this->renderControl($this->createLink($meta));

        $this->assertStringContainsString('name="contents"', $result);
        $this->assertStringContainsString('id="bge-config"', $result);
        // エディタのスクリプトが読み込まれる
        $this->assertStringContainsString('burger_editor.js', $this->echoed);
        $this->assertStringNotContainsString('contents_draft', $result);
        $this->assertStringNotContainsString('DraftArea', $result);
    }

    public static function controlWithoutDraftDataProvider()
    {
        return [
            'no meta' => [null],
            'no setting' => [['BcCcBurgerEditor' => []]],
            'disabled' => [['BcCcBurgerEditor' => ['editor_use_draft' => '0']]],
        ];
    }

    /**
     * test control
     *
     * 下書きを利用する場合は、下書き用のフィールド（{フィールド名}_draft）と、モードの切り替えを出力する
     */
    public function test_control_withDraft()
    {
        $result = $this->renderControl($this->createLink(['BcCcBurgerEditor' => ['editor_use_draft' => '1']]));

        $this->assertStringContainsString('name="contents"', $result);
        $this->assertStringContainsString('name="contents_draft"', $result);
        $this->assertStringContainsString('DraftArea', $result);
        // 切り替えのボタンは表示される（非表示の指定が付かない）
        $this->assertStringContainsString('<div class="draft-btn clearfix">', $result);
        $this->assertStringContainsString('"draftFieldId":"contents_draft"', $result);
    }

    /**
     * test searchControl
     *
     * 検索では、テキストの入力欄を出力する
     */
    public function test_searchControl()
    {
        $result = $this->BcCcBurgerEditorHelper->searchControl($this->createLink());

        $this->assertStringContainsString('type="text"', $result);
        $this->assertStringContainsString('name="contents"', $result);

        // 指定したオプションは、初期値より優先される
        $result = $this->BcCcBurgerEditorHelper->searchControl($this->createLink(), ['type' => 'number']);
        $this->assertStringContainsString('type="number"', $result);
        $this->assertStringNotContainsString('type="text"', $result);
    }

    /**
     * test get
     *
     * 値は、そのまま文字列として返す
     */
    public function test_get()
    {
        $link = $this->createLink();
        $this->assertSame('<p>text</p>', $this->BcCcBurgerEditorHelper->get('<p>text</p>', $link));
        $this->assertSame('', $this->BcCcBurgerEditorHelper->get(null, $link));
    }

}
