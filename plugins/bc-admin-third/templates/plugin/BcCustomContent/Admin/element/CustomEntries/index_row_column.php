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

/**
 * @var \BcCustomContent\View\CustomContentAdminAppView $this
 * @var \BcCustomContent\Model\Entity\CustomTable $customTable
 * @var \BcCustomContent\Model\Entity\CustomLink $customLink
 * @var \BcCustomContent\Model\Entity\CustomEntry $entity
 * @var int $tableId
 * @checked
 * @noTodo
 * @unitTest
 */
$value = $this->CustomContent->getFieldValue($entity, $customLink->name, [
  'beforeHead' => false,
  'afterHead' => false,
  'beforeLinefeed' => false,
  'afterLinefeed' => false
]);
$isTitle = ($entity->custom_table->display_field === $customLink->name);
$type = $customLink->custom_field->type ?? '';
// フィールドのヘルパーの get() がエスケープ済みの文字列を返すフィールドは、そのまま出力する
// （もう一度エスケープすると、「&」が「&amp;」と表示されるなど二重になるため）
$escapedTypes = ['BcCcText', 'BcCcAutoZip', 'BcCcPassword', 'BcCcPref', 'BcCcCheckbox', 'BcCcRelated', 'BcCcDate', 'BcCcDateTime', 'BcCcGoogleMap'];
// フィールドのヘルパーの get() が、エスケープ済みの値から HTML を作って返すフィールドは、そのまま出力する
// （テキストエリアの改行・メールと電話のリンク・ファイルの画像やリンク）。タイトルのリンクの中ではタグを外す
$htmlTypes = ['BcCcTextarea', 'BcCcEmail', 'BcCcTel', 'BcCcFile'];
if (in_array($type, $escapedTypes, true)) {
  $out = (string)$value;
} elseif (in_array($type, $htmlTypes, true)) {
  $out = $isTitle? strip_tags((string)$value) : (string)$value;
} elseif ($type === 'BcCcWysiwyg' && !$isTitle) {
  // WYSIWYG エディタの内容は HTML のまま表示する（タイトルのリンクの中ではエスケープする）
  $out = (string)$value;
} else {
  // それ以外（選択肢のラベルや、ほかのプラグインのフィールドなど）はエスケープして出力する（格納型 XSS 対策）
  $out = h((string)$value);
}
// 前見出し・後見出しは、それぞれエスケープしてから値と &nbsp; でつなぐ
// （値と見出しをまとめてエスケープすると &nbsp; が文字のまま表示されるため）
if (!empty($customLink->display_front)) {
  if ($customLink->before_head) $out = h($customLink->before_head) . '&nbsp;' . $out;
  if ($customLink->after_head) $out = $out . '&nbsp;' . h($customLink->after_head);
}
?>


<td class="bca-table-listup__tbody-td">
  <?php if($isTitle): ?>
  <?php $this->BcBaser->link($out, ['action' => 'edit', $tableId, $entity->id], ['escape' => false]) ?>
  <?php else : ?>
  <?php echo $out ?>
  <?php endif ?>
</td>

