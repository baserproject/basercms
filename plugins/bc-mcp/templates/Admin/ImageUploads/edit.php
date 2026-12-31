<?php
/**
 * 画像・ファイルのアップロード画面
 *
 * @var \BaserCore\View\BcAdminAppView $this
 * @var array $images 預かっている画像・ファイル
 * @var string $label 呼び名（画像・ファイル）
 * @var string $unit 数え方（枚・個）
 * @var string[] $extensions 選べる拡張子
 * @var string $formats 選べる形式の表示
 * @var int $maxSize
 * @var string $maxSizeLabel
 * @var int $maxImages
 */
$this->BcBaser->setTitle($label . 'のアップロード');
?>


<div class="mcp-image-upload">
  <p class="mcp-image-upload__done" id="McpImageDone" role="status"<?= $images? '' : ' hidden' ?>>
    アップロードしました。<br>
    AI との会話に戻って、<?= h($label) ?>を上げたことを伝えてください。
  </p>
  <p id="McpImageLead">AI との会話で使う<?= h($label) ?>を選んで、アップロードしてください。</p>

  <?= $this->BcAdminForm->create(null, ['type' => 'file', 'id' => 'McpImageUploadForm']) ?>
  <?php // 入力欄を直接書いているため、フォームの改ざん検知の対象から外す（中身はコントローラーで検査する） ?>
  <?php $this->BcAdminForm->unlockField('images') ?>
  <?php $this->BcAdminForm->unlockField('remove') ?>
  <label class="mcp-image-upload__drop" id="McpImageDrop" for="McpImage">
    <span class="mcp-image-upload__drop-text">ここに<?= h($label) ?>をドラッグ＆ドロップ</span>
    <span class="mcp-image-upload__select"><?= h($label) ?>を選ぶ</span>
    <input type="file" name="images[]" id="McpImage" accept="<?= h('.' . implode(',.', $extensions)) ?>" multiple
      data-label="<?= h($label) ?>" data-unit="<?= h($unit) ?>" data-formats="<?= h($formats) ?>"
      data-max-size="<?= h($maxSize) ?>" data-max-size-label="<?= h($maxSizeLabel) ?>" data-max-images="<?= h($maxImages) ?>">
  </label>
  <p class="mcp-image-upload__note"><?= h($formats) ?>、1<?= h($unit . $maxSizeLabel) ?>まで、<?= h($maxImages . $unit) ?>まで</p>
  <p class="mcp-image-upload__error" id="McpImageError" role="alert" hidden></p>

  <ul class="mcp-image-upload__list" id="McpImageList">
    <?php foreach($images as $no => $image): ?>
      <li class="mcp-image-upload__item" data-no="<?= h($no) ?>">
        <span class="mcp-image-upload__thumb"></span>
        <span class="mcp-image-upload__name"><?= h($image['name'] ?: $label . $no) ?></span>
        <span class="mcp-image-upload__status">アップロード済み</span>
        <button type="submit" name="remove" value="<?= h($no) ?>" class="mcp-image-upload__remove">取り消す</button>
      </li>
    <?php endforeach ?>
  </ul>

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
  .mcp-image-upload { max-width: 640px; }
  .mcp-image-upload [hidden] { display: none !important; }
  .mcp-image-upload__done { padding: 16px; margin-bottom: 16px; border: 1px solid #59a73b; border-radius: 5px; font-weight: bold; }
  .mcp-image-upload__drop { display: block; padding: 32px 16px; border: 2px dashed #aaa; border-radius: 5px; text-align: center; cursor: pointer; }
  .mcp-image-upload__drop:hover, .mcp-image-upload__drop.is-over { border-color: #59a73b; background: #f3f9f0; }
  .mcp-image-upload__drop:focus-within { outline: 2px solid #007fae; outline-offset: 2px; }
  .mcp-image-upload__drop-text { display: block; margin-bottom: 12px; font-weight: bold; }
  .mcp-image-upload__select { display: inline-block; padding: 8px 24px; border: 1px solid #aaa; border-radius: 3px; background: #fff; }
  .mcp-image-upload__drop input { position: absolute; width: 1px; height: 1px; opacity: 0; overflow: hidden; }
  .mcp-image-upload__note { margin: 8px 0 16px; }
  .mcp-image-upload__error { color: #c30; white-space: pre-line; }
  .mcp-image-upload__list { list-style: none; margin: 0 0 16px; padding: 0; }
  .mcp-image-upload__item { display: flex; align-items: center; gap: 12px; padding: 8px 0; border-bottom: 1px solid #ddd; }
  .mcp-image-upload__thumb { flex: none; width: 64px; height: 48px; background: #eee center / contain no-repeat; }
  .mcp-image-upload__name { flex: 1; min-width: 0; overflow-wrap: anywhere; }
  .mcp-image-upload__status { flex: none; font-size: 12px; }
  .mcp-image-upload__item.is-error .mcp-image-upload__status { flex: 0 1 45%; color: #c30; }
  .mcp-image-upload__remove { flex: none; padding: 4px 8px; border: 1px solid #aaa; border-radius: 3px; background: #fff; cursor: pointer; }
  #McpImageSubmit:disabled { opacity: .4; cursor: default; }
  /* ドラッグできない端末では案内を出さない */
  @media (hover: none) {
    .mcp-image-upload__drop-text { display: none; }
  }
  /* 選んで送るだけの画面なので、幅の狭い端末ではメニューを出さない */
  @media (max-width: 767px) {
    .bca-nav { display: none !important; }
  }
</style>

<script>
  (function() {
    const form = document.getElementById('McpImageUploadForm');
    const input = document.getElementById('McpImage');
    const drop = document.getElementById('McpImageDrop');
    const list = document.getElementById('McpImageList');
    const error = document.getElementById('McpImageError');
    const done = document.getElementById('McpImageDone');
    const submit = document.getElementById('McpImageSubmit');
    const lead = document.getElementById('McpImageLead');
    const label = input.dataset.label;
    const extensions = input.accept.split(',');
    const maxSize = Number(input.dataset.maxSize);
    const maxImages = Number(input.dataset.maxImages);
    // まだ送っていない画像・ファイル。キーは一覧の行
    const files = new Map();
    let sending = false;

    const showError = function(message) {
      error.textContent = message;
      error.hidden = !message;
    };
    const update = function() {
      submit.disabled = sending || !files.size;
      done.hidden = sending || files.size > 0 || !list.querySelector('[data-no]');
      lead.hidden = !done.hidden;
      // 送るものがなくなったら、押す必要がないことが分かるように隠す
      submit.hidden = !done.hidden;
    };
    const setStatus = function(item, message, isError) {
      item.querySelector('.mcp-image-upload__status').textContent = message;
      item.classList.toggle('is-error', !!isError);
    };

    const createItem = function(file) {
      const item = document.createElement('li');
      item.className = 'mcp-image-upload__item';
      ['thumb', 'name', 'status'].forEach(function(name) {
        const span = document.createElement('span');
        span.className = 'mcp-image-upload__' + name;
        item.append(span);
      });
      const button = document.createElement('button');
      button.type = 'submit';
      button.className = 'mcp-image-upload__remove';
      button.textContent = '取り消す';
      item.append(button);
      item.querySelector('.mcp-image-upload__name').textContent = file.name;
      if (file.type.startsWith('image/')) {
        item.querySelector('.mcp-image-upload__thumb').style.backgroundImage = 'url("' + URL.createObjectURL(file) + '")';
      }
      return item;
    };

    const add = function(selected) {
      if (sending) return;
      const messages = [];
      Array.from(selected).forEach(function(file) {
        if (list.children.length >= maxImages) {
          messages.push('上げられる' + label + 'は' + maxImages + input.dataset.unit + 'までです。');
        } else if (file.size > maxSize) {
          messages.push(file.name + '：' + label + 'が大きすぎます。' + input.dataset.maxSizeLabel + '以下の' + label + 'を選んでください。');
        } else if (!extensions.some((extension) => file.name.toLowerCase().endsWith(extension))) {
          messages.push(file.name + '：対応していない形式です。' + input.dataset.formats + ' の' + label + 'を選んでください。');
        } else {
          const item = createItem(file);
          files.set(item, file);
          list.append(item);
        }
      });
      showError(Array.from(new Set(messages)).join('\n'));
      update();
    };

    // 1枚ずつ送る。まとめて送ると、サーバーの上限を超えることがあるため
    const send = async function(name, value) {
      const data = new FormData(form);
      data.delete('images[]');
      data.append(name, value);
      let response, result;
      try {
        response = await fetch(form.action, {method: 'POST', body: data, headers: {Accept: 'application/json'}});
        result = await response.json();
      } catch (e) {
        throw new Error('送信できませんでした。ページを開き直して、もう一度お試しください。');
      }
      if (!response.ok) throw new Error(result.error || '送信できませんでした。もう一度お試しください。');
      return result;
    };

    const upload = async function() {
      sending = true;
      showError('');
      update();
      for (const [item, file] of Array.from(files)) {
        setStatus(item, '送信中…');
        try {
          item.dataset.no = (await send('images[]', file)).no;
          files.delete(item);
          setStatus(item, 'アップロード済み');
        } catch (e) {
          setStatus(item, e.message, true);
        }
      }
      sending = false;
      if (files.size) showError('送信できなかった' + label + 'があります。');
      update();
    };

    const remove = async function(item) {
      if (sending) return;
      try {
        if (item.dataset.no) await send('remove', item.dataset.no);
        files.delete(item);
        item.remove();
        showError('');
      } catch (e) {
        showError(e.message);
      }
      update();
    };

    input.addEventListener('change', function() {
      add(input.files);
      // 同じものを取り消したあとに、もう一度選べるようにする
      input.value = '';
    });
    form.addEventListener('submit', function(event) {
      event.preventDefault();
      if (!sending && files.size) upload();
    });
    list.addEventListener('click', function(event) {
      const button = event.target.closest('.mcp-image-upload__remove');
      if (!button) return;
      event.preventDefault();
      remove(button.closest('li'));
    });
    // 枠の外に落としても、ファイルを開いて画面が切り替わらないようにする
    ['dragover', 'drop'].forEach(function(name) {
      document.addEventListener(name, function(event) {
        event.preventDefault();
      });
    });
    ['dragenter', 'dragover'].forEach(function(name) {
      drop.addEventListener(name, function() {
        drop.classList.add('is-over');
      });
    });
    ['dragleave', 'drop'].forEach(function(name) {
      drop.addEventListener(name, function() {
        drop.classList.remove('is-over');
      });
    });
    drop.addEventListener('drop', function(event) {
      add(event.dataTransfer.files);
    });
    update();
  })();
</script>
