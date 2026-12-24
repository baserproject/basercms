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
$type = $customLink->custom_field->type ?? '';
$isDisplayField = $entity->custom_table->display_field === $customLink->name;
// 前後見出しは、値と分けてエスケープして出力する
$value = (string)$this->CustomContent->getFieldValue($entity, $customLink->name, [
  'beforeHead' => false,
  'afterHead' => false,
  'beforeLinefeed' => false,
  'afterLinefeed' => false
]);
// リンク・画像・改行などのタグを組み立てて返すフィールドは、値をヘルパー側でエスケープしているため HTML のまま表示する
// WYSIWYG エディタの内容も HTML のまま表示する
$isHtmlField = in_array($type, ['BcCcWysiwyg', 'BcCcTextarea', 'BcCcEmail', 'BcCcTel', 'BcCcFile', 'BcCcHidden'], true);
if ($isDisplayField || !$isHtmlField) {
  // 編集画面へのリンクに使う場合と、BurgerEditor の内容は、文章だけを表示する
  if ($type === 'BcCcFile') {
    $fileName = $entity->{$customLink->name};
    $value = is_string($fileName)? basename($fileName) : '';
  } elseif ($isHtmlField || $type === 'BcCcBurgerEditor') {
    $value = strip_tags($value);
  }
  // それ以外のフィールドは、エスケープして出力する（格納型 XSS 対策）。ヘルパー側でエスケープ済みの値を、二重にエスケープしない
  $value = h($value, false);
}
?>


<td class="bca-table-listup__tbody-td">
  <?php echo $this->CustomContentAdmin->beforeHead($customLink) ?>
  <?php if($isDisplayField): ?>
  <?php $this->BcBaser->link($value, ['action' => 'edit', $tableId, $entity->id], ['escapeTitle' => false]) ?>
  <?php else : ?>
  <?php echo $value ?>
  <?php endif ?>
  <?php echo $this->CustomContentAdmin->afterHead($customLink) ?>
</td>

