<?php
/**
 * 画像アップロード画面
 *
 * @var \BaserCore\View\BcAdminAppView $this
 * @var bool $uploaded
 * @var int $maxSize
 * @var string $maxSizeLabel
 */
$this->BcBaser->setTitle('画像のアップロード');
?>


<div class="mcp-image-upload">
  <?php if ($uploaded): ?>
    <p class="mcp-image-upload__done">
      アップロードしました。<br>
      AI との会話に戻って、画像を上げたことを伝えてください。
    </p>
    <p>画像を間違えたときは、下から選び直せます。</p>
  <?php else: ?>
    <p>AI との会話で使う画像を1枚選んで、アップロードしてください。</p>
  <?php endif ?>

  <?= $this->BcAdminForm->create(null, ['type' => 'file', 'id' => 'McpImageUploadForm']) ?>
  <?php // 入力欄を直接書いているため、フォームの改ざん検知の対象から外す（中身はコントローラーで検査する） ?>
  <?php $this->BcAdminForm->unlockField('image') ?>
  <label class="mcp-image-upload__label" for="McpImage">画像</label>
  <input type="file" name="image" id="McpImage" accept="image/jpeg,image/png,image/gif" required
    data-max-size="<?= h($maxSize) ?>">
  <p class="mcp-image-upload__note">JPEG・PNG・GIF、<?= h($maxSizeLabel) ?>まで</p>
  <p class="mcp-image-upload__error" id="McpImageError" role="alert" hidden>
    画像が大きすぎます。<?= h($maxSizeLabel) ?>以下の画像を選んでください。
  </p>
  <img class="mcp-image-upload__preview" id="McpImagePreview" alt="選んだ画像の見本" hidden>
  <?= $this->BcAdminForm->button('アップロード', [
    'type' => 'submit',
    'id' => 'McpImageSubmit',
    'class' => 'bca-btn',
    'data-bca-btn-type' => 'save',
    'data-bca-btn-size' => 'lg',
    'data-bca-btn-width' => 'lg',
  ]) ?>
  <?= $this->BcAdminForm->end() ?>
</div>

<style>
  .mcp-image-upload { max-width: 480px; }
  .mcp-image-upload__label { display: block; font-weight: bold; margin-bottom: 8px; }
  .mcp-image-upload input[type="file"] { max-width: 100%; }
  .mcp-image-upload__note { margin: 8px 0 16px; }
  .mcp-image-upload__error { color: #c30; }
  .mcp-image-upload__done { padding: 16px; margin-bottom: 16px; border: 1px solid #59a73b; border-radius: 5px; font-weight: bold; }
  .mcp-image-upload__preview { display: block; max-width: 100%; max-height: 320px; margin-bottom: 16px; }
  .mcp-image-upload__preview[hidden] { display: none; }
  /* 画像を選ぶだけの画面なので、幅の狭い端末ではメニューを出さない */
  @media (max-width: 767px) {
    .bca-nav { display: none !important; }
  }
</style>

<script>
  (function() {
    const input = document.getElementById('McpImage');
    const preview = document.getElementById('McpImagePreview');
    const error = document.getElementById('McpImageError');
    const submit = document.getElementById('McpImageSubmit');
    let url = null;
    input.addEventListener('change', function() {
      const file = input.files[0];
      const tooLarge = !!file && file.size > Number(input.dataset.maxSize);
      if (url) URL.revokeObjectURL(url);
      url = file && !tooLarge ? URL.createObjectURL(file) : null;
      preview.hidden = !url;
      if (url) preview.src = url;
      error.hidden = !tooLarge;
      submit.disabled = tooLarge;
    });
    // 見本を表示できない形式は、送信後の検査で断る
    preview.addEventListener('error', function() {
      preview.hidden = true;
    });
  })();
</script>
