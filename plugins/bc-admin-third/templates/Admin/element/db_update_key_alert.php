<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.4.4
 * @license       https://basercms.net/license/index.html MIT License
 */

/**
 * データベースのみアップデートのキーファイルが置かれているときの警告
 * @var \BaserCore\View\BcAdminAppView $this
 * @checked
 * @noTodo
 * @unitTest
 */
?>


<?php // 専用の id（#AlertMessage を使うと $.bcUtil.hideMessage() で消えてしまうため）。スタイルは _notification.scss で #AlertMessage と揃えている ?>
<div id="DbUpdateKeyAlert" class="message alert-message">
  <?php echo h(__d('baser_core', 'データベースのみアップデートのキーファイル（config/db_update_key.php）が置かれています。作業が終わったら削除してください。')) ?>
</div>
