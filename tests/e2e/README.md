# baserCMS E2E テスト

Playwright で、ローカルの Docker 環境の管理画面を操作して確かめるテストです。
PHPUnit では確かめられない、ブラウザ上の JavaScript の振る舞い（BurgerEditor の保存・プレビュー・CSRF トークン付きのアップロードなど）を対象にします。

## 準備

1. `docker/` で `docker compose up -d` を実行し、環境を起動する（初期化が終わるまで待つ）
2. 依存を入れる

   ```
   cd tests/e2e
   npm install
   npx playwright install chromium
   ```

3. 管理者の認証情報を、環境変数で渡す。`.env.e2e`（Git の管理外）に書いておくと使い回せる

   ```
   E2E_USER=<管理者のメールアドレス>
   E2E_PASSWORD=<パスワード>
   E2E_BASE_URL=https://localhost   # 省略可
   ```

   実際の管理者のパスワードを使わず、E2E 専用の管理者を作ることを勧めます。

## 実行

```
cd tests/e2e
set -a && . ./.env.e2e && set +a
npx playwright test
```

テストは同じ DB を触るため、直列で実行します。作ったデータは、各テストの終わりに削除します。
失敗したときは、`test-results/` に trace が残ります（`npx playwright show-trace <trace.zip>`）。

## 構成

- `specs/` … テスト本体
- `support/` … ログイン（`auth.setup.ts`）と、BurgerEditor の操作ヘルパー
- `fixtures/` … アップロードに使う画像
