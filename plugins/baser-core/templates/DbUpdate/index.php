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
 * データベースのみアップデート
 * @var \Cake\View\View $this
 * @var string $mode 表示する状態（login：ログイン / code：認証コードの入力 / update：アップデート）
 * @var string $message
 * @var bool $isError
 * @var bool $isUpdatable mode が update の場合のみ
 * @var string $programVersion mode が update の場合のみ
 * @var string $dbVersion mode が update の場合のみ
 * @var string $updateLog mode が update の場合のみ
 * @var string $adminUrl 管理画面（ダッシュボード）の URL。mode が update の場合のみ（生成できない場合は空文字）
 */
$url = ['plugin' => 'BaserCore', 'controller' => 'DbUpdate', 'action' => 'index'];
$inputContainer = ['inputContainer' => '<div class="input {{type}}{{required}}">{{content}}<p class="help">{{help}}</p></div>'];
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?php echo h(__d('baser_core', 'データベースのみアップデート')) ?></title>
    <?php // アップデート途中はアセットが配信できない場合があるため、外部ファイルに頼らずインラインで定義する ?>
    <style>
        body { margin: 0; background: #f3f4f6; color: #333; font-family: -apple-system, BlinkMacSystemFont, "Hiragino Sans", "Hiragino Kaku Gothic ProN", Meiryo, sans-serif; font-size: 15px; line-height: 1.7; }
        .container { max-width: 720px; margin: 40px auto; padding: 32px; background: #fff; border-radius: 8px; box-shadow: 0 1px 4px rgba(0, 0, 0, .08); }
        h1 { margin: 0 0 24px; font-size: 22px; }
        h2 { margin: 32px 0 8px; font-size: 17px; }
        .versions { margin: 0 0 24px; display: grid; grid-template-columns: max-content 1fr; gap: 4px 16px; }
        .versions dt { color: #666; }
        .versions dd { margin: 0; font-weight: bold; }
        .message { margin: 0 0 16px; padding: 12px 16px; border-radius: 6px; }
        .message.is-success { background: #e8f5e9; color: #1b5e20; }
        .message.is-error { background: #fdecea; color: #b71c1c; }
        .message.is-notice { background: #fff8e1; color: #7a5a00; }
        form { margin: 0 0 16px; }
        label { display: block; margin-bottom: 4px; font-weight: bold; }
        input[type="password"], input[type="email"], input[type="text"] { box-sizing: border-box; width: 100%; padding: 8px 10px; border: 1px solid #ccc; border-radius: 4px; font-size: 15px; }
        button { margin-top: 16px; padding: 10px 24px; border: 0; border-radius: 4px; background: #2e7d32; color: #fff; font-size: 15px; cursor: pointer; }
        button:hover { background: #1b5e20; }
        pre { margin: 0; padding: 12px; max-height: 400px; overflow: auto; background: #263238; color: #eceff1; border-radius: 4px; font-size: 13px; white-space: pre-wrap; word-break: break-all; }
        .note { margin: 24px 0 0; color: #666; font-size: 13px; }
        .help { margin: 4px 0 0; color: #666; font-size: 13px; }
        .input + .input { margin-top: 16px; }
        .lead { margin: 0 0 24px; }
        .admin-link { margin: 0 0 16px; }
        .admin-link a { display: inline-block; padding: 10px 24px; border: 1px solid #2e7d32; border-radius: 4px; color: #2e7d32; text-decoration: none; }
        .admin-link a:hover { background: #e8f5e9; }
    </style>
</head>
<body>
<div class="container">
<h1><?php echo h(__d('baser_core', 'データベースのみアップデート')) ?></h1>
<?php if ($mode === 'update'): ?>
<dl class="versions">
    <dt><?php echo h(__d('baser_core', 'プログラムのバージョン')) ?></dt>
    <dd><?php echo h($programVersion) ?></dd>
    <dt><?php echo h(__d('baser_core', 'データベースのバージョン')) ?></dt>
    <dd><?php echo h($dbVersion) ?></dd>
</dl>
<?php endif ?>
<?php if ($message): ?>
    <p class="message <?php echo $isError ? 'is-error' : 'is-success' ?>"><?php echo h($message) ?></p>
<?php endif ?>
<?php if ($mode === 'login'): ?>
    <p class="lead"><?php echo h(__d('baser_core', 'admins グループのユーザーでログインしてください。この画面専用のログインのため、管理画面にはログインしません。')) ?></p>
    <?php echo $this->Form->create(null, ['url' => $url]) ?>
    <?php echo $this->Form->hidden('mode', ['value' => 'login']) ?>
    <?php echo $this->Form->control('key', [
        'type' => 'password',
        'label' => __d('baser_core', 'アップデートキー'),
        'autocomplete' => 'off',
        'value' => '',
        'templateVars' => ['help' => __d('baser_core', 'config/db_update_key.php に設定した値を入力してください。')],
        'templates' => $inputContainer,
    ]) ?>
    <?php echo $this->Form->control('email', [
        'type' => 'email',
        'label' => __d('baser_core', 'メールアドレス'),
        'autocomplete' => 'username',
    ]) ?>
    <?php echo $this->Form->control('password', [
        'type' => 'password',
        'label' => __d('baser_core', 'パスワード'),
        'autocomplete' => 'current-password',
        'value' => '',
    ]) ?>
    <?php echo $this->Form->button(__d('baser_core', 'ログイン'), ['type' => 'submit']) ?>
    <?php echo $this->Form->end() ?>
<?php elseif ($mode === 'code'): ?>
    <?php echo $this->Form->create(null, ['url' => $url]) ?>
    <?php echo $this->Form->hidden('mode', ['value' => 'code']) ?>
    <?php echo $this->Form->control('code', [
        'type' => 'text',
        'label' => __d('baser_core', '認証コード'),
        'autocomplete' => 'one-time-code',
        'value' => '',
        'templateVars' => ['help' => __d('baser_core', 'メールで受信した認証コードを入力してください。')],
        'templates' => $inputContainer,
    ]) ?>
    <?php echo $this->Form->button(__d('baser_core', '認証する'), ['type' => 'submit']) ?>
    <?php echo $this->Form->end() ?>
<?php else: ?>
<?php if (!$isUpdatable): ?>
    <p class="message is-notice"><?php echo h(__d('baser_core', 'データベースのみアップデートを実行できる状態ではありません。')) ?></p>
<?php endif ?>
    <?php echo $this->Form->create(null, ['url' => $url]) ?>
    <?php echo $this->Form->hidden('mode', ['value' => 'update']) ?>
    <?php echo $this->Form->control('key', [
        'type' => 'password',
        'label' => __d('baser_core', 'アップデートキー'),
        'autocomplete' => 'off',
        'value' => '',
        'templateVars' => ['help' => __d('baser_core', 'config/db_update_key.php に設定した値を入力してください。')],
        'templates' => $inputContainer,
    ]) ?>
    <?php echo $this->Form->button(__d('baser_core', 'データベースのみアップデートを実行する'), ['type' => 'submit']) ?>
    <?php echo $this->Form->end() ?>
<?php if (!empty($adminUrl)): ?>
    <p class="admin-link"><a href="<?php echo h($adminUrl) ?>"><?php echo h(__d('baser_core', '管理画面へ')) ?></a></p>
<?php endif ?>
<?php if ($updateLog): ?>
    <h2><?php echo h(__d('baser_core', 'アップデートログ')) ?></h2>
    <pre><?php echo h($updateLog) ?></pre>
<?php endif ?>
<?php endif ?>
<p class="note"><?php echo h(__d('baser_core', 'この画面は、config/db_update_key.php を置いてから 2 時間だけ開けます。アップデートが成功すると、このファイルは自動で削除され、キーは使えなくなります。作業が終わったら、ファイルが残っていないか確かめてください。')) ?></p>
</div>
</body>
</html>
