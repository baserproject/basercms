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

namespace BcMail\View\Helper;

use BaserCore\View\Helper\BcBaserHelper;
use BaserCore\View\Helper\BcFreezeHelper;
use BcMail\Model\Entity\MailField;
use BaserCore\Annotation\UnitTest;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;

/**
 * メールフォームヘルパー
 *
 * @property BcBaserHelper $BcBaser
 */
#[\AllowDynamicProperties]
class MailformHelper extends BcFreezeHelper
{

    /**
     * ヘルパー
     *
     * @var array
     */
    public array $helpers = [
        'Html',
        'BaserCore.BcTime',
        'BaserCore.BcText',
        'Js',
        'BaserCore.BcUpload',
        'BaserCore.BcCkeditor',
        'BaserCore.BcBaser',
        'BaserCore.BcContents',
        'BaserCore.BcArray',
        'Url'
    ];

    /**
     * メールフィールドのデータよりコントロールを生成する
     *
     * FormHelper::control()に合わせ、baserCMS 4系からシグネチャを変更している。
     * コントロールタイプ・コントロールソースは$attributesのtype・optionsで渡す。
     * baserCMS 4系のシグネチャ：control($type, $fieldName, $options, $attributes = [])
     *
     * @param string $fieldName フィールド文字列
     * @param array $attributes HTML属性（type：コントロールタイプ、options：コントロールソース）
     * @return string フォームコントロールのHTMLタグ
     */
    public function control(string $fieldName, array $attributes = []): string
    {
        $attributes = array_merge([
            'type' => 'text',
            'escape' => true,
            'options' => []
        ], $attributes);

        $type = $attributes['type'];
        $options = $attributes['options'];
        if(!empty($attributes['text_rows'])) $attributes['rows'] = $attributes['text_rows'];
        unset($attributes['options'], $attributes['regex'], $attributes['text_rows']);

        $out = '';
        switch ($type) {
            case 'text':
                unset($attributes['rows']);
                unset($attributes['empty']);
                $out = $this->text($fieldName, $attributes);
                break;
            case 'email':
                unset($attributes['rows']);
                unset($attributes['empty']);
                $out = $this->email($fieldName, $attributes);
                break;
            case 'radio':
                unset($attributes['size']);
                unset($attributes['rows']);
                unset($attributes['maxlength']);
                unset($attributes['empty']);
                $attributes['legend'] = false;
                // CakePHPでは、初期値を指定していない場合に、hiddenタグを出力する仕様
                // 初期値が設定されている、かつ、空の選択肢を選択して送信する場合に、
                // フィールド自身が送信されないため、validatePost に引っかかってしまう
                // hiddenタグを強制的に出すため、falseを明示的に指定
                $attributes['hiddenField'] = false;
                $out = $this->hidden($fieldName, ['value' => '']);
                $out .= $this->radio($fieldName, $options, $attributes);
                break;
            case 'select':
                unset($attributes['size']);
                unset($attributes['rows']);
                unset($attributes['maxlength']);
                if (isset($attributes['empty'])) {
                    if (
                        strtolower($attributes['empty']) === 'false' ||
                        strtolower($attributes['empty']) === 'null'
                    ) {
                        $showEmpty = false;
                    } else {
                        $showEmpty = $attributes['empty'];
                    }
                } else {
                    $showEmpty = true;
                }
                $attributes['value'] = null;
                $attributes['empty'] = $showEmpty;
                $out = $this->select($fieldName, $options, $attributes);
                break;
            case 'pref':
                unset($attributes['size']);
                unset($attributes['rows']);
                unset($attributes['maxlength']);
                unset($attributes['empty']);
                $out = $this->prefTag($fieldName, null, $attributes, true);
                break;
            case 'autozip':
                unset($attributes['rows']);
                unset($attributes['empty']);
                $address1 = isset($options[key($options)])? $options[key($options)] : '';
                next($options);
                $address2 = isset($options[key($options)])? $options[key($options)] : '';
                if (!$address1) {
                    $address1 = '';
                    $address2 = '';
                } elseif (!$address2) {
                    $address2 = $address1;
                }
                // 選択リストの値を JavaScript の文字列として埋め込むため、引用符などをエスケープする
                $jsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
                $attributes['onKeyUp'] = sprintf(
                    "AjaxZip3.zip2addr(this,'',%s,%s)",
                    json_encode((string)$address1, $jsonFlags),
                    json_encode((string)$address2, $jsonFlags)
                );
                unset($attributes['type']);
                $out = $this->BcBaser->js('vendor/ajaxzip3', false) .
                    $this->text($fieldName, array_merge($attributes, [
                        'style' => 'width:auto!important'
                    ]));
                break;
            case 'check':
                unset($attributes['size']);
                unset($attributes['rows']);
                unset($attributes['maxlength']);
                unset($attributes['empty']);
                $out = $this->checkbox($fieldName, $attributes);
                break;
            case 'multi_check':
                unset($attributes['size']);
                unset($attributes['rows']);
                unset($attributes['maxlength']);
                unset($attributes['empty']);
                $attributes['multiple'] = 'checkbox';
                $attributes['value'] = null;
                $attributes['empty'] = false;
                $attributes['templateVars']['tag'] = 'span';
                // オプションでcheckboxWrapTagが指定されていた場合の対応
                if (!empty($attributes['checkboxWrapTag'])) {
                    // 取得した値が有効なタグか確認
                    $validTags = ['div', 'span', 'p', 'li', 'dt', 'dd', 'label'];
                    $rawTemplateTag = $attributes['checkboxWrapTag'];
                    foreach ($validTags as $validTag) {
                        // checkboxWrapTagが有効なタグ名から始まっている場合、$attributes['templateVars']['tag'] にセット
                        if (str_starts_with($rawTemplateTag, $validTag)) {
                            // 検証済みのタグ名のみをtemplateVars['tag']にセット
                            $attributes['templateVars']['tag'] = $validTag;
                            // 先頭のタグ名以降の文字列を取得（例: ' class="checkbox"'）
                            $rest = trim(substr($rawTemplateTag, strlen($validTag)));
                            if ($rest !== '') {
                                $rests = explode(' ', $rest);
                                foreach ($rests as $key => $restPart) {
                                    // タグ名を除外した属性値の中で、onclickやonchangeなどのイベント属性が含まれている場合、unsetする
                                    if (str_starts_with($restPart, 'on')) {
                                        unset($rests[$key]);
                                    }
                                }
                                if (!empty($rests) && isset($attributes['templateVars']['tag'])) {
                                    $attributes['templateVars']['tag'] .= ' ' . implode(' ', $rests);
                                }
                            }
                        }
                    }
                    // inputタグに出力されないようにunset
                    unset($attributes['checkboxWrapTag']);
                }
                $out = $this->select($fieldName, $options, $attributes);
                break;
            case 'file':
                unset($attributes['size']);
                unset($attributes['rows']);
                unset($attributes['maxlength']);
                unset($attributes['escape']);
                if (empty($attributes['width'])) {
                    $attributes['width'] = 400;
                }
                $attributes['delCheck'] = false;
                if (!empty($attributes['maxFileSize'])) {
                    $out = '<input type="hidden" name="MAX_FILE_SIZE" value="' . $attributes['maxFileSize'] * 1024 * 1024 . '" />';
                }
                unset($attributes['maxFileSize']);
                unset($attributes['fileExt']);
                $out .= $this->file($fieldName, $attributes);
                break;
            case 'date_time_calender':
                unset($attributes['size']);
                unset($attributes['rows']);
                unset($attributes['maxlength']);
                unset($attributes['empty']);
                $out = $this->datepicker($fieldName, $attributes);
                break;
            case 'textarea':
                $attributes['cols'] = $attributes['size'];
                unset($attributes['empty']);
                unset($attributes['size']);
                if ($attributes['maxlength'] === null) {
                    unset($attributes['maxlength']);
                }
                $out = $this->textarea($fieldName, $attributes);
                break;
            case 'tel':
                unset($attributes['rows']);
                unset($attributes['empty']);
                $attributes['type'] = 'tel';
                $out = $this->tel($fieldName, $attributes);
                break;
			case 'number':
				unset($attributes['separator']);
				unset($attributes['rows']);
				unset($attributes['empty']);
				$attributes['type'] = 'number';
				$out = $this->number($fieldName, $attributes);
				break;
            case 'password':
                unset($attributes['rows']);
                unset($attributes['empty']);
                $out = $this->password($fieldName, $attributes);
                break;
            case 'hidden':
                unset($attributes['rows']);
                unset($attributes['empty']);
                $out = $this->hidden($fieldName, $attributes);
                break;
        }
        return $out;
    }


    /**
     * メールフォームの開始タグを取得する
     *
     * ファイル添付の対応のためにデフォルト値を変更
     * テンプレートでは、$this->BcBaser->createMailForm() で呼び出す。
     *
     * @param mixed $context フォームのコンテキスト（メールメッセージのエンティティなど）（初期値 : null）
     * @param array $options オプション（初期値 : []）
     *  - `type` : フォームのタイプ（初期値 : file）
     *  - `url` : 送信先のURL
     *  ※ その他のオプションについては、BcFormHelper::create() を参照
     * @return string フォームの開始タグ
     * @checked
     * @noTodo
     * @unitTest
     */
    public function create($context = null, $options = []): string
    {
        if (!isset($options['type'])) {
            $options['type'] = 'file';
        }
        if (!empty($options['url']) && !empty($this->_View->getRequest()->getAttribute('currentSite')->same_main_url)) {
            $options['url'] = $this->BcContents->getPureUrl($options['url'], $this->_View->getRequest()->getAttribute('currentSite')->id);
        }
        return parent::create($context, $options);
    }

    /**
     * ファイルタグを取得する
     *
     * MailMessages テーブルの BcUpload 設定を利用して
     * front 側でも tmp プレビューと確認画面のリンク表示を有効にする。
     *
     * @param string $fieldName フィールド名
     * @param array $options オプション（初期値 : []）
     *  - `table` : BcUpload ビヘイビアを設定しているテーブル名（初期値 : BcMail.MailMessages）
     *  ※ その他のオプションについては、BcFormHelper::file() を参照
     * @return string ファイルタグ
     */
    public function file($fieldName, $options = []): string
    {
        $options = array_merge([
            'table' => 'BcMail.MailMessages'
        ], $options);

        return parent::file($fieldName, $options);
    }

    /**
     * 認証キャプチャを出力する
     *
     * auth_captcha エレメントを読み込む。
     * テンプレートでは、$this->BcBaser->mailFormAuthCaptcha() で呼び出す。
     *
     * 《利用例》
     * $this->BcBaser->mailFormAuthCaptcha('auth_captcha')
     *
     * @param string $fieldName フィールド名
     * @param array $options オプション（初期値 : []）
     *  - `helper` : エレメントの出力に利用する BcBaserHelper（初期値 : MailformHelper が利用する BcBaserHelper）
     *  - `separate` : 画像と入力欄の区切り（初期値：''）
     *  - `class` : CSSクラス名（初期値：auth-captcha-image）
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function authCaptcha(string $fieldName, array $options = [])
    {
        $options = array_merge([
            'helper' => $this->BcBaser,
            'separate' => '',
            'class' => 'auth-captcha-image'
        ], $options);
        $captchaId = mt_rand(0, 99999999);
        $request = $this->getView()->getRequest();
        $url = $request->getAttribute('currentContent')->url;
        if (!empty($request->getAttribute('currentSite')->same_main_url)) {
            $url = $this->BcContents->getPureUrl($url, $request->getAttribute('currentSite')->id);
        }
        $options['helper']->element('auth_captcha', [
            'fieldName' => $fieldName,
            'captchaUrl' => $url . 'captcha/' . $captchaId,
            'captchaId' => $captchaId,
            'options' => $options,
        ]);
    }

    /**
     * 指定したgroup_validをもつフィールドのエラーを取得する
     *
     * テンプレートでは、$this->BcBaser->getMailFormGroupValidErrors() で呼び出す。
     *
     * @param iterable $mailFields メールフィールドの一覧
     * @param string $groupValid グループ入力チェックのグループ名
     * @param array $options error() に引き渡すオプション（初期値 : []）
     * @param bool $distinct 同じエラーメッセージをまとめる（初期値 : true）
     * @return array フィールド名をキー、エラーメッセージのHTMLを値とした配列
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getGroupValidErrors(iterable $mailFields, string $groupValid, array $options = [], bool $distinct = true)
    {
        // 呼び出し元のイテレーションに影響が出ないよう配列化する（CakePHP 5.2 で ResultSet はクローン不可）
        $mailFields = is_array($mailFields) ? $mailFields : $mailFields->toArray();
        $errors = [];
        foreach ($mailFields as $mailField) {
            if ($mailField->group_valid !== $groupValid) continue;
            if (!in_array('VALID_GROUP_COMPLATE', explode(',', $mailField->valid_ex))) continue;

            $errorMessage = $this->error($mailField->field_name, null, $options);
            if ($errorMessage && (!$distinct || !array_search($errorMessage, $errors))) {
                $errors[$mailField->field_name] = $errorMessage;
            }

            $context = $this->_getContext();
            if ($context->hasError($mailField->field_name)) {
                foreach ($context->error($mailField->field_name) as $key => $error) {
                    if ($error !== true) {
                        $entity = $context->entity();
                        $entity->setError($mailField->field_name, [], true);
                    }
                }
            }
        }
        return $errors;
    }

    /**
     * メールフィールドのグループの最後か判定する
     *
     * - 次のフィールドがないもの
     * - 次のフィールドがある、次のフィールドとグループが違うもの
     * テンプレートでは、$this->BcBaser->isMailFormGroupLastField() で呼び出す。
     *
     * @param iterable $mailFields メールフィールドの一覧
     * @param MailField $currentMailField 判定するメールフィールド
     * @return bool グループの最後の場合は true を返す。グループに属していない場合は false
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isGroupLastField(iterable $mailFields, MailField $currentMailField)
    {
        if (empty($currentMailField->group_field)) return false;
        // 呼び出し元のイテレーションに影響が出ないよう配列化する（CakePHP 5.2 で ResultSet はクローン不可）
        $fields = is_array($mailFields) ? array_values($mailFields) : $mailFields->toArray();
        foreach ($fields as $i => $mailField) {
            if ($currentMailField !== $mailField) continue;
            // 次のフィールドを確認する
            $nextField = $fields[$i + 1] ?? null;
            if (!$nextField) return true;
            if (!$nextField->group_field || $currentMailField->group_field !== $nextField->group_field) {
                return true;
            }
            return false;
        }
        return true;
    }

}
