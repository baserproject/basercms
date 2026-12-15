<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.4.0
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcBurgerEditor\Test\TestCase\View\Cell;

use BaserCore\TestSuite\BcTestCase;
use BcBurgerEditor\Lib\BurgerEditorUtil;
use BcBurgerEditor\View\Cell\BurgerEditorCell;
use Cake\Http\Response;

/**
 * BurgerEditorCellTest
 */
class BurgerEditorCellTest extends BcTestCase
{

    /**
     * test display
     *
     * 入力欄の ID と Addon のフォルダをテンプレートへ渡す
     */
    public function test_display()
    {
        $cell = new BurgerEditorCell($this->getRequest('/baser/admin'), new Response());
        $cell->display('contents', 'draft');

        $vars = $cell->viewBuilder()->getVars();
        $this->assertSame('contents', $vars['inputId']);
        $this->assertSame('draft', $vars['draftId']);
        $this->assertSame(BurgerEditorUtil::getAddonPath(), $vars['addonDir']);
    }

}
