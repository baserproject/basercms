<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcCustomContent\Test\TestCase\View;

use BaserCore\Test\Factory\PluginFactory;
use BaserCore\TestSuite\BcTestCase;
use BcCcFile\Utility\BcCcFileUtil;
use BcCustomContent\Model\Entity\CustomEntry;
use BcCustomContent\Model\Entity\CustomTable;
use BcCustomContent\Test\Factory\CustomFieldFactory;
use BcCustomContent\Test\Factory\CustomLinkFactory;
use BcCustomContent\View\CustomContentAdminAppView;

/**
 * カスタムエントリー一覧の各カラム（CustomEntries/index_row_column）のテスト
 */
class CustomEntriesIndexRowColumnTest extends BcTestCase
{

    /**
     * カラムを描画する
     *
     * @param string $type フィールドタイプ
     * @param mixed $value 値
     * @param bool $isDisplayField 表示名称フィールドかどうか
     * @param array $link 関連フィールドの設定
     * @return string td の中身
     */
    private function render(string $type, $value, bool $isDisplayField = false, array $link = []): string
    {
        PluginFactory::make(['name' => 'BcCustomContent', 'status' => true])->persist();
        CustomFieldFactory::make([
            'id' => 1,
            'type' => $type,
            'source' => "A&B:1\nC:2",
            'meta' => json_encode(['BcCcCheckbox' => ['label' => 'A & B']])
        ])->persist();
        CustomLinkFactory::make($link + [
            'id' => 1,
            'custom_table_id' => 1,
            'custom_field_id' => 1,
            'name' => 'target',
            'title' => '項目',
            'display_front' => true
        ])->persist();
        if ($type === 'BcCcFile') {
            $this->getTableLocator()->get('BcCustomContent.CustomEntries');
            BcCcFileUtil::setupUploader(1);
        }
        $entity = new CustomEntry(['id' => 1, 'custom_table_id' => 1, 'target' => $value]);
        $entity->custom_table = new CustomTable(['display_field' => $isDisplayField? 'target' : 'title']);
        $view = new CustomContentAdminAppView($this->getRequest('/baser/admin/bc-custom-content/custom_entries/index/1'));
        $view->setTheme('BcAdminThird')->setPlugin('BcCustomContent');
        $out = $view->element('CustomEntries/index_row_column', [
            'entity' => $entity,
            'customLink' => $this->getTableLocator()->get('BcCustomContent.CustomLinks')->get(1, contain: ['CustomFields']),
            'tableId' => 1
        ]);
        $this->assertMatchesRegularExpression('/^\s*<td class="bca-table-listup__tbody-td">.*<\/td>\s*$/s', $out);
        return trim(preg_replace(['/^\s*<td[^>]*>|<\/td>\s*$/', '/\s+/'], ['', ' '], $out));
    }

    /**
     * フィールドタイプごとの表示
     *
     * @dataProvider columnDataProvider
     */
    public function test_column($type, $value, $expected)
    {
        $this->assertSame($expected, $this->render($type, $value));
    }

    public static function columnDataProvider()
    {
        return [
            // タグを組み立てて返すフィールドは、HTML のまま表示する
            'Eメール' => ['BcCcEmail', 'a@example.com', '<a href="mailto:a@example.com">a@example.com</a>'],
            '電話番号' => ['BcCcTel', '03-0000-0000', '<a href="tel:03-0000-0000">03-0000-0000</a>'],
            'ファイル' => ['BcCcFile', '2026/01/a.pdf', '<figure><a href="/files/bc_custom_content/1/custom_entries/2026/01/a.pdf" target="_blank">ダウンロード ≫</a><br><figcaption class="file-name">a.pdf</figcaption></figure>'],
            '画像' => ['BcCcFile', '2026/01/a.png', '<img src="/files/bc_custom_content/1/custom_entries/2026/01/a.png" alt="">'],
            'テキストエリア' => ['BcCcTextarea', "A & B\n<b>C</b>", 'A &amp; B<br /> &lt;b&gt;C&lt;/b&gt;'],
            'WYSIWYG' => ['BcCcWysiwyg', '<p>本文</p>', '<p>本文</p>'],
            // BurgerEditor は文章だけを表示する
            'BurgerEditor' => ['BcCcBurgerEditor', '<div data-bgb="wysiwyg"><p>A &amp; B</p></div>', 'A &amp; B'],
            // 二重にエスケープしない
            'テキスト' => ['BcCcText', 'A & <b>B</b>', 'A &amp; &lt;b&gt;B&lt;/b&gt;'],
            'チェックボックス' => ['BcCcCheckbox', true, 'A &amp; B'],
            'セレクト' => ['BcCcSelect', '1', 'A&amp;B'],
            // タグを組み立てて返すフィールドでも、値はエスケープされる
            'Eメールの値に含まれるタグ' => ['BcCcEmail', '"><b>x</b>', '<a href="mailto:&quot;&gt;&lt;b&gt;x&lt;/b&gt;">&quot;&gt;&lt;b&gt;x&lt;/b&gt;</a>'],
            '日付' => ['BcCcDate', '2026-01-02', '2026/01/02'],
            '隠しフィールド' => ['BcCcHidden', 'a', '<input type="hidden" name="target" class="bca-hidden__input" id="target" value="a"/>'],
            '空の値' => ['BcCcText', null, ''],
        ];
    }

    /**
     * 表示名称フィールドの場合は、文章だけを編集画面へのリンクにする
     *
     * @dataProvider displayFieldDataProvider
     */
    public function test_displayField($type, $value, $expected)
    {
        $this->assertSame(
            '<a href="/baser/admin/bc-custom-content/custom_entries/edit/1/1">' . $expected . '</a>',
            $this->render($type, $value, true)
        );
    }

    public static function displayFieldDataProvider()
    {
        return [
            'テキスト' => ['BcCcText', 'A & <b>B</b>', 'A &amp; &lt;b&gt;B&lt;/b&gt;'],
            'Eメール' => ['BcCcEmail', 'a@example.com', 'a@example.com'],
            '画像' => ['BcCcFile', '2026/01/a.png', 'a.png'],
            'WYSIWYG' => ['BcCcWysiwyg', '<p>A &amp; <b>B</b></p>', 'A &amp; B'],
        ];
    }

    /**
     * 前見出しと後見出しは、エスケープして値の前後に表示する
     */
    public function test_heads()
    {
        $this->assertSame(
            '約 &lt;&nbsp;10&nbsp;円',
            $this->render('BcCcText', '10', false, ['before_head' => '約 <', 'after_head' => '円'])
        );
    }

}
