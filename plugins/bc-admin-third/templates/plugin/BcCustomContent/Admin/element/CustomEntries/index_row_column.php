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
// WYSIWYG エディタ以外のフィールドは、値（関連データの表示名・選択肢等）を
// エスケープして出力する（格納型 XSS 対策）。WYSIWYG エディタの内容は HTML のまま表示する
// タイトルのリンクは、WYSIWYG エディタでもエスケープする
$isHtmlField = !empty($customLink->custom_field) && $customLink->custom_field->type === 'BcCcWysiwyg';
$out = ($isHtmlField && !$isTitle)? (string)$value : h((string)$value);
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

