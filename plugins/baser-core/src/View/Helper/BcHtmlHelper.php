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

namespace BaserCore\View\Helper;

use BaserCore\Event\BcEventDispatcherTrait;
use Cake\View\Helper\BreadcrumbsHelper;
use Cake\View\Helper\HtmlHelper;
use BaserCore\Annotation\UnitTest;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;
use Cake\View\Helper\UrlHelper;

/**
 * Htmlヘルパーの拡張クラス
 * @property UrlHelper $Url
 * @property BreadcrumbsHelper $Breadcrumbs
 */
#[\AllowDynamicProperties]
class BcHtmlHelper extends HtmlHelper
{

// CUSTOMIZE ADD 2014/07/03 ryuring
// >>>

    /**
     * Trait
     */
    use BcEventDispatcherTrait;

    /**
     * Included helpers.
     *
     * @var array
     */
    public array $helpers = [
        'Url',
        'Breadcrumbs'
    ];

    /**
     * タグにラッピングされていないパンくずデータを取得する
     * @return array
     * @checked
     * @noTodo
     * @unitTest ラッパーのためテスト不要
     */
    public function getStripCrumbs()
    {
        return $this->Breadcrumbs->getCrumbs();
    }

    /**
     * JavaScript に変数を引き渡す
     *
     * @param string $variable 変数名（グローバル変数）
     * @param mixed $value 値（JSON に変換して出力する）
     * @param array $options オプション（初期値 : []）
     *  - `block` : 追加先のビューブロック。true で script ブロック、false の場合は文字列で返す（初期値 : true）
     *  - `declaration` : var 宣言を行うかどうか（初期値 : true）
     * @return string script タグ。ビューブロックに追加した場合は空文字
     * @checked
     * @noTodo
     * @unitTest
     */
    public function setScript($variable, $value, $options = []): string
    {
        if (isset($options['inline'])) {
            trigger_error('オプション inline は利用できなくなりました。 block を利用してください。', E_USER_WARNING);
        }
        $options = array_merge([
            'declaration' => true,
            'block' => true
        ], $options);
        $code = '';
        if ($options['declaration']) {
            $code = 'var ';
        }
        $code .= h($variable) . ' = ' . json_encode($value, JSON_UNESCAPED_UNICODE) . ";";
        unset($options['declaration'], $options['escape']);
        $result = $this->scriptBlock($code, $options);
        if (!$options['block']) {
            return $result;
        }
        return '';
    }

    /**
     * i18n 用の変数を宣言する
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function declarationI18n()
    {
        return $this->setScript('bcI18n', [], ['block' => false]);
    }

    /**
     * JavaScript に、翻訳データを引き渡す
     *
     * `bcI18n.キー名` で参照可能
     * （例）bcI18n.alertMessage
     * 事前に BcHtmlHelper::declarationI18n() で変数を宣言しておく必要がある。
     *
     * @param array $data 値（連想配列）
     * @param array $options オプション（初期値 : []）
     *  - `block` : 追加先のビューブロック。true で script ブロック、false の場合は文字列で返す（初期値 : true）
     * @return string script タグ。ビューブロックに追加した場合は空文字
     * @checked
     * @noTodo
     */
    public function i18nScript($data, $options = [])
    {
        $options = array_merge([
            'block' => true
        ], $options);
        $result = '';
        if (is_array($data)) {
            $options['declaration'] = false;
            foreach($data as $key => $value) {
                $result .= $this->setScript('bcI18n.' . $key, $value, $options) . "\n";
            }
            if (!$options['block']) {
                return $result;
            }
        }
        return '';
    }
// <<<
}
