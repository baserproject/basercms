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

use BaserCore\View\BcAdminAppView;

/**
 * データベースのみアップデート
 *
 * プログラムのファイルが更新済みで、データベースのバージョンが古い場合に表示する
 *
 * @var BcAdminAppView $this
 */
?>


<div class="bca-panel-box">
  <h2 class="bca-main__heading" data-bca-heading-size="lg">
    <?php echo __d('baser_core', 'データベースのみアップデート') ?>
  </h2>
  <p><?php echo __d('baser_core', 'プログラムのファイルは更新済みです。「データベースのみアップデート」をクリックすると、マイグレーションとアップデートスクリプトを実行し、データベースのバージョンを更新します。') ?></p>

  <?php echo $this->BcAdminForm->create(null, [
    'url' => ['action' => 'update', 'BaserCore'],
    'id' => 'PluginUpdateDbOnlyForm'
  ]) ?>
  <?php echo $this->BcAdminForm->control('update', ['type' => 'hidden', 'value' => true]) ?>

  <div class="bca-actions">
    <div class="bca-actions__before">
      <?php echo $this->BcHtml->link(__d('baser_core', '一覧に戻る'), [
        'plugin' => 'BaserCore',
        'controller' => 'Plugins',
        'action' => 'index',
      ], [
        'class' => 'bca-btn bca-actions__item',
        'data-bca-btn-type' => 'back-to-list'
      ]) ?>
    </div>
    <div class="bca-actions__main">
      <?php echo $this->BcAdminForm->submit(__d('baser_core', 'データベースのみアップデート'), [
        'class' => 'bca-btn bca-actions__item',
        'data-bca-btn-size' => 'lg',
        'data-bca-btn-width' => 'lg',
        'data-bca-btn-type' => 'save',
        'id' => 'BtnUpdateDbOnly',
        'div' => false
      ]) ?>
    </div>
  </div>
  <?php echo $this->BcAdminForm->end() ?>
</div>
