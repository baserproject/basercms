<?php
/**
 * 画像・ファイルのアップロード画面（リンクが使えない場合）
 *
 * @var \BaserCore\View\BcAdminAppView $this
 * @var string $label 呼び名（画像・ファイル）
 */
$this->BcBaser->setTitle($label . 'のアップロード');
?>


<p>このリンクは使えません。期限が切れたか、すでに使われたか、別のユーザーのために作られたリンクです。</p>
<p>AI との会話に戻って、新しいリンクを作るように頼んでください。</p>
