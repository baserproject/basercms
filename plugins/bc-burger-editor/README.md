# BurgerEditor

## License

**Dual Licensed under MIT OR Apache-2.0**

This software is available under your choice of the following licenses:

1. **MIT License**
   Recommended when used as part of baserCMS or the official BurgerEditor Plugin,
   both developed and distributed by D-ZERO Co., Ltd.

2. **Apache License 2.0**
   For all other use cases, including standalone, third-party, or commercial use.

**Files:**

- `LICENSE-MIT` - MIT License text
- `LICENSE-APACHE-2.0` - Apache License 2.0 text
- `NOTICE` - Attribution notices (required for Apache 2.0)

## サードパーティの Addon を提供しているプラグインの方へ（BurgerEditor 3.6.0）

BurgerEditor 3.6.0 から、管理画面の JavaScript は jQuery を使わなくなりました。`Addon/type/{name}/init.js` では、次のように書き換えてください。
同梱の Addon は書き換え済みです。詳しくは [@burger-editor/client](https://www.npmjs.com/package/@burger-editor/client) の「3.5 系からの移行」を参照してください。

- `editorDialog.$el`（jQuery）は、`editorDialog.el`（HTMLElement）になりました。baserCMS の管理画面には jQuery があるため、`$(editorDialog.el)` と書けば従来どおり使えます
- 編集ダイアログは、jQuery UI のダイアログ（`.ui-dialog`）から `<dialog class="bge-editor-dialog">` になりました。`.ui-dialog-buttonset button.last` のクリックで完了していた場合は、`editorDialog.complete()` を呼んでください
- カスタム関数（`data-bge-event`）の第 1 引数は、jQuery のイベントから標準の `Event` になりました。`e.currentTarget` は、フォームの要素（`editorDialog.el`）です
- 編集の部品の通知（`bge-file-upload-complete` など）は、`body` に出なくなりました。`BgE.componentObserver.on(name, listener, context)` で受け取ってください
