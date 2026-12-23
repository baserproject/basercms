/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.4.0
 * @license       https://basercms.net/license/index.html MIT License
 */

/**
 * BurgerEditor を baserCMS の管理画面へ組み込む
 *
 * burger_editor.js（@burger-editor/client）は npm パッケージからコピーされ、yarn install のたびに
 * 上書きされるため、baserCMS 側の処理は、このファイルに記述する。
 *
 * BurgerEditor 3.6.0 から、初期化・フォームの送信・プレビューの内容の受け渡し・CSRF トークンの取得は、
 * BurgerEditor を埋め込む側（ホスト）が行う。
 *
 * - BgE.registerHooks() で、CSRF トークンの取得と、編集領域（本稿・下書き）の切り替えの通知を渡す
 * - BgE.init() を呼ぶ（Addon の BgE.registerTypeModule() は、init() より前に登録済み）
 * - 保存・プレビューのボタンが押されたとき、およびフォームが送信されるときに、BgE.save() で編集内容を hidden に書き戻す
 *   （送信は、各画面の既存のボタンの処理が行う）
 *
 * @see https://www.npmjs.com/package/@burger-editor/client
 */
(function () {
    'use strict';

    /**
     * CSRF トークンを取得する
     *
     * アップロードと削除の要求の前に、BurgerEditor から呼ばれる。
     * 要求ごとに、サーバーから新しいトークンを取得する。取得に失敗したら reject し、
     * BurgerEditor は要求を送らずにエラーを通知する。
     *
     * @returns {Promise<string>}
     */
    function getCsrfToken() {
        return new Promise(function (resolve, reject) {
            $.bcToken.update({hideLoader: true, loaderType: 'none'}).done(function () {
                resolve($.bcToken.key);
            }).fail(function () {
                // $.bcToken.update() は失敗すると requesting を戻さず、以降の $.bcToken.check()（保存ボタンなど）が
                // 待ち続けてしまうため、ここで戻す
                $.bcToken.requesting = false;
                reject(new Error('CSRF token error'));
            });
        });
    }

    /**
     * 編集領域が変わったときに、プレビューのモードを hidden に記録する
     *
     * プレビューの JS が、この値（publish か draft）を読んで、プレビューの URL を決める。
     *
     * @param {'publish'|'draft'} mode
     */
    function onContentAreaChange(mode) {
        // CKEditor など、同じ id の入力欄が他にあっても、すべて更新する
        document.querySelectorAll('[id="ContentPreviewMode"]').forEach(function (input) {
            input.value = mode;
        });
    }

    function init() {
        BgE.registerHooks({
            getCsrfToken: getCsrfToken,
            onContentAreaChange: onContentAreaChange
        });
        BgE.init();

        // 保存・プレビューの前に、編集内容を hidden に書き戻す
        // 既存のボタンの処理（フォームの送信など）より先に実行するため、キャプチャで受け取る
        document.addEventListener('click', function (event) {
            if (event.target instanceof Element && event.target.closest('#BtnSave, #BtnPreview')) {
                BgE.save();
            }
        }, true);
        // Enter キーなど、ボタンを経由しない送信でも、編集内容を書き戻す
        document.addEventListener('submit', function () {
            BgE.save();
        }, true);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
