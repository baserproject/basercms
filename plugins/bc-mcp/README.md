# BcMcp plugin for baserCMS

baserCMS用のMCP（Model Context Protocol）サーバープラグインです。  
外部のAIツールやアプリケーションからbaserCMSのデータを操作することができます。

## 機能

- 固定ページの作成、取得、編集、削除
- コンテンツフォルダの作成、取得、編集、削除
- コンテンツ一覧に置くリンクの作成、取得、編集、削除
- コンテンツの並べ替え
- ゴミ箱にあるコンテンツの取得と復元
- 固定ページ、ブログ、ブログ記事、メールフォームの複製
- エイリアスの作成、編集、削除
- ブログ関連データの作成、取得、編集、削除
- カスタムコンテンツ関連データの作成、取得、編集、削除
- メールフォームと入力項目の作成、取得、編集、削除、入力項目の並べ替え
- BurgerEditor の画像の登録、検索、削除
- アップロード管理のファイル（PDF など）の登録、検索、編集、差し替え、削除
- ユーザーの取得、無効な状態での作成、名前の編集（初期状態ではオフ）
- サイト名、サイトタイトル、説明文の取得、変更
- 公開前のページや記事を確かめる、プレビューのリンクの取得
- テーマの色、ロゴ、メインイメージの取得、変更
- サーバー情報の取得
- サーバーキャッシュの削除
- 操作ログの取得
- プラグインからのツールの追加
- HTTP と標準入出力（stdio）のトランスポートに対応

## 設定
### configフォルダの権限設定
ルート直下の `config` フォルダと `.env` に書き込み権限が必要です。

```bash
chmod 777 config
chmod 666 config/.env
```

### プラグインの有効化
BcMcp は baserCMS に同梱されているコアプラグインですが、初期状態では無効です。
baserCMSの管理画面の「システム」→「プラグイン管理」から有効化してください。

## MCPサーバーの起動
起動操作は不要です。MCPサーバーはbaserCMSのリクエスト内で動作するため、常駐プロセスを立てる必要はありません。
手元の開発環境には、URL の代わりに[コマンドを使ってつなぐ](#ローカル環境でコマンドを使ってつなぐ)こともできます。

メニューの「MCPサーバー管理」では、接続用のURL・提供しているツールの一覧・直近の接続状況を確認できます。

## クライアント連携

### ChatGPT
ChatGPT Plus 以上の契約が必要です。  
※ 2025年9月19日現在、ChatGPT Business プランでは利用できません。

1. 「MCPサーバー管理」より、AIエージェント設定用URLをコピーします。
2. 「設定」→「コネクタ」→「高度な設定」→「開発者モード」をオン
3. 「コネクタ」に戻り、「作成する」から以下のように設定します。

- **名前**: 任意の名前
- **説明**: 任意の説明
- **MCPサーバーのURL**: AIエージェント設定用URL
- **認証**: OAuth
- わたしはこのアプリケーションを信頼しますにチェック

3. 「作成する」をクリック
4. 設置しているbaserCMSの画面に移動するので、「許可」をクリック

チャット画面にて、開発者モードをオンにして、作成したコネクタを選択します。

### Claude
Claude Pro 以上の契約が必要です。

1. 「MCPサーバー管理」より、AIエージェント設定用URLをコピーします。
2. 「設定」→「コネクタ」→「カスタムコネクタを追加」から以下のように設定します。

- **名前**: 任意の名前
- **リモートMCPサーバーURL**: AIエージェント設定用URL

3. 「連携/連携させる」をクリック
4. 設置しているbaserCMSの画面に移動するので、「許可」をクリック

### Visual Studio Code
` ~/Library/Application Support/Code/User/mcp.json`、または、プロジェクト内の `.vscode/mcp.json` に以下のように設定します。
```json
{
    "servers": {
        "ryuring": {
            "url": "AIエージェント設定用URL",
            "type": "http"
        }
    }
}
```

### その他のMCPクライアント

HTTPトランスポートか標準入出力（stdio）をサポートする、任意のMCPクライアントで使用できます。

## ローカル環境でコマンドを使ってつなぐ
手元の開発環境の baserCMS には、AI アプリからコマンドでつなげます。サイトの公開も、証明書の用意も、OAuth の許可も要りません。

使えるのは、手元のパソコンで動く AI アプリ（Claude のデスクトップアプリ、Claude Code、Visual Studio Code、Codex など）です。Web 版の Claude.ai やスマートフォンのアプリからは、この方法ではつなげません。これらから使う場合は「[ローカル環境をHTTPSで公開して動作確認する](#ローカル環境をhttpsで公開して動作確認する)」を参照してください。

### つなぎ方
先に、管理画面の「プラグイン管理」で BcMcp を有効にしておきます。有効でないと、コマンドが見つからないというエラーになります。

AI アプリの設定に、次のコマンドを登録します。コマンドの起動と終了は AI アプリが行うので、自分で実行する必要はありません。

```shell
php -d display_errors=stderr /path/to/basercms/bin/cake.php bc_mcp.server --user 1
```

| 指定 | 内容 |
|---|---|
| `/path/to/basercms` | baserCMS を設置したフォルダ。絶対パスで書きます |
| `--user` | 操作するユーザーの ID（必須）。このユーザーの権限で動きます |
| `-d display_errors=stderr` | PHP の警告が通信に混ざって、接続が切れるのを防ぎます。外さないでください |

Docker で動かしている場合は、同じコマンドの前に `docker exec` を付けます。`bc-php` は、使っているコンテナの名前に置き換えてください。

```shell
docker exec -i -u www-data bc-php php -d display_errors=stderr /var/www/html/bin/cake.php bc_mcp.server --user 1
```

`-u www-data` は、作られるファイルの所有者を Web サーバーとそろえるための指定です。付けないと、管理画面から画像などを変更できなくなることがあります。Docker を使わない場合も、Web サーバーと別のユーザーで動かすときは、`tmp`・`logs`・`webroot/files` に両方から書き込めるようにしてください。

### AI アプリの設定例
**Claude のデスクトップアプリ**（`claude_desktop_config.json`）

```json
{
  "mcpServers": {
    "basercms": {
      "command": "php",
      "args": ["-d", "display_errors=stderr", "/path/to/basercms/bin/cake.php", "bc_mcp.server", "--user", "1"]
    }
  }
}
```

Docker の場合は、次のように書きます。

```json
{
  "mcpServers": {
    "basercms": {
      "command": "docker",
      "args": [
        "exec", "-i", "-u", "www-data", "bc-php",
        "php", "-d", "display_errors=stderr", "/var/www/html/bin/cake.php", "bc_mcp.server", "--user", "1"
      ]
    }
  }
}
```

**Claude Code**

```shell
claude mcp add basercms -- php -d display_errors=stderr /path/to/basercms/bin/cake.php bc_mcp.server --user 1
```

**Visual Studio Code**（`mcp.json`）

```json
{
  "servers": {
    "basercms": {
      "type": "stdio",
      "command": "php",
      "args": ["-d", "display_errors=stderr", "/path/to/basercms/bin/cake.php", "bc_mcp.server", "--user", "1"]
    }
  }
}
```

**Codex**（`~/.codex/config.toml`）

```toml
[mcp_servers.basercms]
command = "php"
args = ["-d", "display_errors=stderr", "/path/to/basercms/bin/cake.php", "bc_mcp.server", "--user", "1"]
```

### 知っておくこと
- 使えるツールと権限は、URL でつないだときと同じです。`--user` のユーザーに許可されたことは、読み取りも書き込みもすべてできます。必要な権限だけを持つユーザーを指定してください
- PHP のコード、設定ファイル、プラグインの有効・無効を変えたときは、AI アプリからつなぎ直すと反映されます
- 画像のアップロード用リンクは、`config/.env` の `SITE_URL` をもとに作ります。開発環境の URL と合わせてください
- `php` や `docker` が見つからないというエラーになるときは、`/usr/local/bin/php` のようにフルパスで書いてください
- つながらないときは、登録したコマンドをターミナルで実行してみてください。何も表示されずに待っている状態なら、起動できています（`Ctrl+C` で終了します）。エラーの内容は `logs/bc_mcp_error.log` と `logs/cli-error.log` にも残ります
- 開発環境で使うための機能です。コマンドを実行できる人は、パスワードなしで、指定したユーザーとして操作できます

## ローカル環境をHTTPSで公開して動作確認する

ClaudeなどのMCPクライアントは、**自己署名証明書のサーバーには接続できません**。
ローカル開発環境で実クライアントとの連携を確認するには、正式な証明書を持つHTTPSのURLが必要です。

ここでは [Cloudflare Tunnel](https://developers.cloudflare.com/cloudflare-one/connections/connect-networks/)
を使い、ローカル環境を一時的にインターネットへ公開する手順を示します。独自ドメインもCloudflareアカウントも不要です。

> **注意**: この手順を実行すると、管理画面を含むサイト全体が一時的にインターネットへ公開されます。
> 動作確認が終わったら必ずトンネルを停止してください。

### 1. cloudflaredのインストール

```bash
brew install cloudflared
```

### 2. トンネルの起動

ローカル環境が `https://localhost` で動作している場合：

```bash
cloudflared tunnel --url https://localhost --no-tls-verify
```

`--no-tls-verify` は、接続先（ローカル環境）が自己署名証明書のために必要です。

起動すると `https://<ランダムな文字列>.trycloudflare.com` というURLが発行されます。
このURLは**トンネルを再起動するたびに変わります**。確認が終わるまでトンネルは起動したままにしてください。

Quick Tunnel には次の制約があります。

| 項目 | 内容 |
|---|---|
| 同時リクエスト | 200 in-flight まで |
| SSE（Server-Sent Events） | **非対応** |
| URL | 再起動のたびに変わる |
| 用途 | テストと開発のみ（本番非推奨、SLAなし） |

固定のホスト名が必要な場合は Named Tunnel を使います。Cloudflare アカウントと、
Cloudflare に登録済みのドメインが必要です。

まずトンネルを作成し、DNSレコードを登録します。

```bash
cloudflared tunnel login
cloudflared tunnel create bc-mcp-verify
cloudflared tunnel route dns bc-mcp-verify mcp-dev.example.com
```

次に `~/.cloudflared/config.yml` を作成します。`<TUNNEL_ID>` は `create` が出力したIDです。

```yaml
tunnel: <TUNNEL_ID>
credentials-file: /Users/<ユーザー名>/.cloudflared/<TUNNEL_ID>.json

ingress:
  - hostname: mcp-dev.example.com
    service: https://localhost
    originRequest:
      # ローカル環境が自己署名証明書のため
      noTLSVerify: true
  - service: http_404
```

最後の `service: http_404` は、どのルールにも一致しなかった場合の受け皿です。**省略できません。**

トンネルを起動します。

```bash
cloudflared tunnel run bc-mcp-verify
```

以降の手順では、発行された `https://<ランダムな文字列>.trycloudflare.com` の代わりに、
ここで設定した固定ホスト名（例: `https://mcp-dev.example.com`）を使います。

固定ホスト名にすると、OAuth の動的クライアント登録・`SITE_URL`・コネクタ登録を
毎回やり直す必要がなくなります。

### 3. SITE_URLの変更

`config/.env` の `SITE_URL` を、発行されたURLに変更します。

```
export SITE_URL="https://<発行されたURL>/"
```

`SITE_URL` はアクセストークン（JWT）の発行者・対象者や、動的クライアント登録のレスポンスに使われるため、
公開URLと一致していないとクライアント側の検証に失敗します。

あわせて `TRUST_PROXY` が `true` であることを確認してください。トンネル経由のリクエストは
`X-Forwarded-Proto` でHTTPSを伝えるため、これが有効でないとHTTPと判定されます。

```
export TRUST_PROXY="true"
```

変更後はキャッシュをクリアします。

```bash
bin/cake cache clear_all
```

### 4. リバースプロキシを使っている場合

`nginx-proxy` などのリバースプロキシでホスト名ごとに振り分けている環境では、
発行されたURLのホスト名を振り分け対象に追加する必要があります。追加しないと、
プロキシが転送先を判断できず **503 Service Temporarily Unavailable** になります。

`docker-compose.yml` の該当サービスの `VIRTUAL_HOST` に追記し、そのコンテナを再作成します。

```yaml
- VIRTUAL_HOST=localhost,<発行されたURLのホスト名>
```

```bash
docker compose up -d --no-deps <サービス名>
```

`LETSENCRYPT_HOST` への追加は不要です。証明書はCloudflare側が用意します。

### 5. 接続の確認

```bash
# サイトが表示されるか
curl -o /dev/null -w "%{http_code}\n" https://<発行されたURL>/

# 認可サーバーのメタデータを取得し、issuerが公開URLになっているか
curl https://<発行されたURL>/.well-known/oauth-authorization-server/bc-mcp
```

`-k` を付けずに成功すれば、正式な証明書で接続できています。

### 6. クライアントへの登録

`https://<発行されたURL>/bc-mcp` を、各クライアントのMCPサーバーURLとして登録します。
登録手順は「クライアント連携」の各項目を参照してください。

### 7. 確認後の後片付け

1. 動作確認で作成したコンテンツを削除する
2. `config/.env` の `SITE_URL` を元に戻し、キャッシュをクリアする
3. `VIRTUAL_HOST` に追加したホスト名を削除し、コンテナを再作成する
4. `cloudflared` のプロセスを停止する

### MCP Inspectorでの確認

クライアントに登録する前に、[MCP Inspector](https://github.com/modelcontextprotocol/inspector)
で確認することもできます。ローカル環境（自己署名証明書）に対して直接実行できます。

```bash
NODE_TLS_REJECT_UNAUTHORIZED=0 npx -y @modelcontextprotocol/inspector
```

`NODE_TLS_REJECT_UNAUTHORIZED=0` は自己署名証明書を許可するための指定です。
起動後、表示されるURLをブラウザで開き、次を設定して接続します。

- **Transport Type**: `Streamable HTTP`
- **URL**: `https://localhost/bc-mcp`

CLIから直接実行することもできます。

```bash
NODE_TLS_REJECT_UNAUTHORIZED=0 \
  npx -y @modelcontextprotocol/inspector --cli https://localhost/bc-mcp \
  --transport http --method tools/list
```

## 利用可能なツール

最新の一覧は「MCPサーバー管理」画面で確認できます（実際に登録されているツールを表示するため、
常に実態と一致します）。

### 固定ページ関連

- `getPages`: 固定ページ一覧を取得
- `getPage`: 単一の固定ページを取得
- `addPage`: 固定ページを追加
- `editPage`: 固定ページを編集
- `deletePage`: 固定ページをゴミ箱へ移動

### コンテンツ関連

- `getContents`: フォルダの直下にあるコンテンツを、種類を問わず今の並び順で取得
- `sortContents`: 同じフォルダの中で、コンテンツの並び順を変更
- `getTrashContents`: ゴミ箱の中のコンテンツ一覧を取得
- `restoreContent`: ゴミ箱の中のコンテンツを元に戻す（フォルダは中身ごと）
- `copyContent`: 固定ページ、ブログ、メールフォームを複製
- `addContentAlias` / `editContentAlias` / `deleteContentAlias`: エイリアス

`sortContents` で並べ替えると、メインサイトと連携しているサブサイトでは、対応するコンテンツも同じ順番に並びます。

固定ページ、ブログ、メールフォーム、カスタムコンテンツ、フォルダ、リンクを削除すると、ゴミ箱に入り、`restoreContent` で戻せます。
元のフォルダに、非公開で戻ります。元のフォルダがない場合や、元のフォルダもゴミ箱の中にある場合は、サイトルートの直下に戻り、結果の `notices` に理由が入ります。ゴミ箱を空にすることはできません。

`copyContent` は、同じサイトの中に、非公開の状態で複製します。ブログは記事ごと、メールフォームは入力項目ごと複製します。受信メールは複製しません。

エイリアスは、元のコンテンツを別のURLでも表示するものです。元のコンテンツが非公開のあいだは、エイリアスも表示されません。
`deleteContentAlias` で削除したエイリアスはゴミ箱に入らず、すぐに削除されます。元のコンテンツはそのまま残ります。

### コンテンツフォルダ関連

- `getContentFolders`: コンテンツフォルダ一覧を取得
- `getContentFolder`: 単一のコンテンツフォルダを取得
- `addContentFolder`: コンテンツフォルダを追加
- `editContentFolder`: コンテンツフォルダを編集
- `deleteContentFolder`: コンテンツフォルダをゴミ箱へ移動

中にコンテンツがあるフォルダは、`includeChildren` を指定したときだけ、中身ごとゴミ箱へ移動します。
フォルダをゴミ箱から戻すと、一緒に入れた中身も戻ります。戻したフォルダは非公開で、公開すると中身も元の公開状態になります。中にあるエイリアスはゴミ箱に入らず、すぐに削除されます。

### リンク関連

- `getContentLinks` / `getContentLink` / `addContentLink` / `editContentLink` / `deleteContentLink`: コンテンツ一覧に置くリンク

外部サイトなどへのリンクを、メニューに出せます。BcContentLink が有効になっている必要があります。
`deleteContentLink` は、リンクをゴミ箱へ移動します。

### ブログ関連

- `getBlogPosts` / `getBlogPost` / `addBlogPost` / `editBlogPost` / `deleteBlogPost`: ブログ記事
- `copyBlogPost`: ブログ記事を、同じブログの中に非公開の状態で複製
- `getBlogContents` / `getBlogContent` / `addBlogContent` / `editBlogContent` / `deleteBlogContent`: ブログ
- `getBlogCategories` / `getBlogCategory` / `addBlogCategory` / `editBlogCategory` / `deleteBlogCategory`: ブログカテゴリ
- `getBlogTags` / `getBlogTag` / `addBlogTag` / `editBlogTag` / `deleteBlogTag`: ブログタグ

### カスタムコンテンツ関連

- `getCustomContents` / `getCustomContent` / `addCustomContent` / `editCustomContent` / `deleteCustomContent`: カスタムコンテンツ
- `getCustomEntries` / `getCustomEntry` / `addCustomEntry` / `editCustomEntry` / `deleteCustomEntry`: カスタムエントリー
- `getCustomFields` / `getCustomField` / `addCustomField` / `editCustomField` / `deleteCustomField`: カスタムフィールド
- `getCustomTables` / `getCustomTable` / `addCustomTable` / `editCustomTable` / `deleteCustomTable`: カスタムテーブル
- `getCustomLinks` / `getCustomLink` / `addCustomLink` / `editCustomLink` / `deleteCustomLink`: カスタムリンク

### メールフォーム関連

- `getMailContents` / `getMailContent` / `addMailContent` / `editMailContent` / `deleteMailContent`: メールフォーム
- `getMailFields` / `getMailField` / `addMailField` / `editMailField` / `deleteMailField` / `sortMailFields`: メールフォームの入力項目

`addMailContent` は、`fields` に入力項目を渡すと、フォームと入力項目をまとめて作成します。
受信メールの閲覧には対応していません。

### 画像関連

- `addImageUploadLink`: 手元の画像を使うための、アップロード用リンクの作成
- `getBurgerEditorImages` / `addBurgerEditorImages` / `deleteBurgerEditorImage`: BurgerEditor の画像一覧にある画像（BcBurgerEditor が有効なサイトのみ）

### プレビュー

- `getPreviewLink`: 公開する前の見た目を確かめるための、管理画面のプレビューのリンクを取得

固定ページ、フォルダ、ブログ、ブログ記事、メールフォーム、カスタムコンテンツ、カスタムエントリーに対応しています。保存されている内容を、サイトのテーマで表示します。`draft` を指定すると、固定ページとブログ記事では、保存した草稿を表示します。
リンクを開けるのは、管理画面にログインできる人だけです。ログインしていない場合は、ログイン画面が出ます。リンクの取得には、対象を閲覧する権限が必要です。
公開中の場合は、公開ページのURLも返します。非公開のサイトのページと、ゴミ箱にあるものは、プレビューできません。

### アップロードファイル関連

- `addFileUploadLink`: 手元のファイルを登録するための、アップロード用リンクの作成
- `getUploaderFiles` / `addUploaderFiles` / `editUploaderFile` / `deleteUploaderFile`: 「アップロード管理」にあるファイル
- `getUploaderCategories`: アップロードカテゴリの一覧

BcUploader が有効なサイトのみ使えます。使えるユーザーは、管理画面の「アップロード管理」と同じアクセスルールで決まります。詳しくは[アップロード管理のファイル](#アップロード管理のファイル)をご覧ください。

### SEO設定関連

- `getSeoMeta` / `editSeoMeta`: SEO設定（BcSeo が有効なサイトのみ）

サイト、フォルダ、固定ページ、ブログ、ブログカテゴリ、ブログ記事、メールフォーム、カスタムコンテンツ、カスタムエントリーの、ディスクリプション、キーワード、カノニカルURL、OGタイトル、OGディスクリプション、OGタイプ、OGイメージ、OG URL を扱えます。管理画面の編集画面にある「SEO設定」と同じく、対象によって使えない項目があります。
`getSeoMeta` が返すのは、対象自身に設定した値です。空の項目には、公開ページで、サイトなど上の階層の設定や、アイキャッチが使われることがあります。
取得には対象を閲覧する権限、変更には対象を編集する権限が必要です。

### ユーザー関連（システム管理グループのみ）

- `getUsers` / `getUser`: ユーザー
- `getUserGroups`: ユーザーグループ一覧を取得
- `addUser`: ユーザーを無効な状態で追加（初期状態ではオフ）
- `editUser`: 姓、名、ニックネームを編集（初期状態ではオフ）

追加と編集を有効にする方法と注意点は「ユーザー管理について」を参照してください。

### システム情報

- `serverInfo`: サーバー情報を取得（システム管理グループのみ）
- `clearServerCache`: サーバーキャッシュを削除（管理画面の「サーバーキャッシュを削除する」と同じ）
- `getOperationLogs`: 操作ログ（管理画面の「最近の動き」）を取得
- `getSiteConfigs` / `editSiteConfigs`: システム基本設定の一部を取得・変更（システム管理グループのみ）

変更できるのは、GoogleMaps住所、Google Analytics のトラッキングID、標準ウィジェットエリア、コンテンツフォルダの一覧機能、初期一覧件数、ログインページのクレジット表示、サイドバーのバナー表示、エディタの改行モードです。
メールの送信設定、管理者メールアドレス、セキュリティ、WebサイトURL、公開状態など、ほかの項目は取得も変更もできません。管理画面で変更してください。

`clearServerCache` で、ページや記事、設定、画像は消えません。ページの本文はキャッシュしていないため、表示が古い原因がブラウザや CDN にある場合は直りません。使えるのは、キャッシュクリアのアクセスルールがあるユーザーです。検索データの作り直しは行いません。

`getOperationLogs` は、いつ、誰が、何をしたかを新しい順に返します。言葉、ユーザー、期間で絞り込めます。`viaMcp` が true のものは、MCP からの操作です。
記録されているのは操作の概要で、変更前の内容は、一部の操作にしか残っていません。使えるのは、操作ログの一覧を取得するアクセスルールがあるユーザーです。ログの削除はできません。

### テーマ設定関連

- `getThemeConfigs` / `editThemeConfigs`: テーマの色、ロゴ、メインイメージ（システム管理グループのみ。BcThemeConfig が有効なサイトのみ）

管理画面の「テーマ設定」と同じ内容です。設定はすべてのサイトで共通で、変更するとすぐに公開ページへ反映されます。
色を変更できるのは、`css/config.css` を持つテーマです。ロゴやメインイメージは、テーマによっては表示されません。
画像を差し替えたり外したりすると、前の画像には戻せません。

### テーマ作り関連（システム管理グループのみ）

- `checkTheme`: テーマが動くために必要なもののうち、サイトに足りないものを取得
- `getThemeHelpers`: テンプレートで使えるヘルパーの機能と、使い方の説明を取得
- `diagnosePage`: 公開ページを表示して、画面の裏側で起きていることを取得

手元の開発環境で、AI にテーマを作らせるときに使います。どれも調べるだけで、サイトやテーマは変更しません。

`checkTheme` は、テーマのコードを読み、存在しないヘルパーやエレメント、有効になっていないプラグインを見つけます。適用する前のテーマも調べられます。`contents`、`plugins`、`fields` に、テーマが前提とするコンテンツなどを渡すと、サイトにないものを返します。
返す内容には、AI が用意できるもの（`ai`）か、人が管理画面で行うもの（`human`）かが付きます。プラグインの有効化は、人が行います。

`getThemeHelpers` の説明は、実行中の baserCMS のコードから取得します。`BcBaser` は、存在しないメソッドを呼んでもエラーにならないため、名前の確認に使えます。

`diagnosePage` は、ログインしていない訪問者と同じ画面を表示し、ステータス、PHP の警告、使われたテンプレート、読み込んだ CSS と JavaScript、見つからないファイルを返します。`debug` に `false` を指定すると、テーマの 404 画面なども調べられます。
見た目の確認、フォームの送信、JavaScript の実行はできません。管理画面と、ほかのサイトのページは調べられません。

### サイト関連

- `getSites` / `getSite` / `addSite` / `editSite`: サイト（メインサイトとサブサイト）

`addSite` は、英語版やスマートフォン版などのサブサイトを追加します。公開状態を指定しなければ、非公開で作ります。
`editSite` で変更できるのは、サイト名、サイトタイトル、説明文、テーマです。サブサイトでは、公開状態、言語、デバイス、メインサイトとの連携も変更できます。
サブサイトの削除、識別名称とエイリアスの変更、ドメインの設定はできません。管理画面で行ってください。

テーマは、`getSites` が返す `selectableThemes` から選びます。サブサイトでは、空文字を指定するとメインサイトのテーマに従います。メインサイトのテーマを変えると、テーマ設定の色は、新しいテーマの標準の色に戻ります。テーマに付属するプラグインがあれば、管理画面と同じく一緒にインストールします。初期データは読み込みません。
言語とデバイスは、システム基本設定でそれぞれの機能を有効にしているときだけ指定できます。
自動連携は、サブサイトの公開中に、メインサイトへ追加、変更したコンテンツが対象です。すでにあるコンテンツは対象になりません。
説明文の取得と変更には、BcSeo が有効になっている必要があります。
アクセスルールの初期状態では、システム管理グループだけが使えます。

## 使用例

### フォルダと固定ページの追加

```
「会社案内」というフォルダを作って、その中に「会社概要」と「アクセス」のページを置いて
```

### ブログ記事の追加

```
「News」というブログにタイトル「AIの未来について」というタイトルで記事を作成して
```

### カスタムコンテンツ・カスタムエントリーの追加

```
カスタムコンテンツを使って、「家具紹介」のコンテンツを作って
「家具紹介」に「カジュアルデスク」というタイトルでエントリーを追加して
```

### メールフォームの追加

```
「お問い合わせ」というフォームを作って。項目はお名前、メールアドレス、お問い合わせ内容で、すべて必須にして
```

### 公開前の確認

```
新しい記事を下書きで作って、見た目を確認できるリンクを教えて
```

### SEO設定の変更

```
「会社概要」のページを読んで、検索結果用の説明文を考えて設定して
```

## プラグインからツールを追加する

プラグインを作ると、自分のツールを、このMCPサーバーに追加できます。接続先のURLや、AI アプリ側の設定は変わりません。

次の例では、`MyPlugin` というプラグインに、商品の一覧を返す `MyPlugin_getItems` を追加します。

### 1. サーバーを登録する
プラグインの `config/setting.php` で、プラグイン名をキーにして登録します。

```php
<?php
return [
    'BcMcp' => [
        'availableServers' => [
            'MyPlugin' => \MyPlugin\Mcp\MyPluginServer::class,
        ],
    ],
];
```

BcMcp が無効なサイトでは、何も起こりません。

### 2. ツールのクラスを並べる
`src/Mcp/MyPluginServer.php` で、ツールのクラス名を返します。

```php
<?php
namespace MyPlugin\Mcp;

class MyPluginServer
{
    public static function getToolClasses(): array
    {
        return [ItemsTool::class];
    }
}
```

### 3. ツールを作る
`src/Mcp/ItemsTool.php` に、ツールの内容、権限、処理を書きます。

```php
<?php
namespace MyPlugin\Mcp;

use BcMcp\Mcp\BaseMcpTool;
use Mcp\Server\McpServer;

class ItemsTool extends BaseMcpTool
{
    public function registerTools(McpServer $server): McpServer
    {
        return $server->tool(
            name: 'MyPlugin_getItems',
            description: '商品の一覧を取得します',
            callback: [$this, 'getItems'],
            annotations: self::ANNOTATION_READ,
            outputSchema: self::OUTPUT_SCHEMA,
            inputSchema: [
                'type' => 'object',
                'properties' => [
                    'keyword' => ['type' => 'string', 'description' => '商品名の一部'],
                ],
            ]
        );
    }

    public static function getPermissionUrl($action, $args = [])
    {
        return match ($action) {
            'MyPlugin_getItems' => ['GET' => '/my-plugin/items/index.json'],
            default => false
        };
    }

    public function getItems(string $keyword = ''): array
    {
        return $this->executeWithErrorHandling(function() use ($keyword) {
            // 本来は、ここでサービスクラスなどから取得する
            $items = ['りんご', 'みかん'];
            if ($keyword !== '') {
                $items = array_filter($items, fn($item) => str_contains($item, $keyword));
            }
            return $this->createSuccessResponse(['items' => array_values($items)]);
        });
    }
}
```

`annotations` には、処理に合わせて `ANNOTATION_READ`（取得）、`ANNOTATION_CREATE`（追加）、`ANNOTATION_UPDATE`（変更）、`ANNOTATION_DELETE`（削除）を指定します。AI アプリが、実行前に確認を出すかどうかの判断に使います。

プラグインを有効にすると、「MCPサーバー管理」のツールの一覧に、提供元のプラグイン名と一緒に表示されます。

### 権限の決まり方
`getPermissionUrl()` は、そのツールと同じ操作をする管理用 API の、HTTP メソッドと URL を返します。URL は `/baser/api/admin` より後ろを書きます。

- システム管理グループのユーザーは、アクセスルールに関係なく実行できます
- ほかのユーザーは、その URL がアクセスルールで許可されているときだけ実行できます。プラグインに、その URL の管理用 API が必要です
- `GET` 以外を返したツールは、読み取りだけを許可した連携では実行できません。データを変えるツールで `GET` を返さないでください
- `false` を返したツールは、だれも実行できません

### 知っておくこと
- ツール名は、`MyPlugin_getItems` のように、プラグイン名を頭に付けてください。使える文字は、半角の英数字と `_`、`-` です。同じ名前のツールがあると、標準のツールが優先され、あとから読み込まれたツールは公開されません
- エラーなどで読み込めないプラグインは、そのプラグインのツールだけが公開されません。ほかのツールはそのまま使えます
- 一覧に出ないときは、`logs/bc_mcp_error.log` に理由が記録されています
- 追加できるのはツールだけです。MCP のリソースとプロンプトは、権限を判定できないため公開しません
- ツールを止めたいサイトでは、サイトの `config/setting.php` で `BcMcp.disabledServers` にプラグイン名を指定します

```php
'BcMcp' => [
    'disabledServers' => ['MyPlugin'],
],
```

## 権限について
設定時、連携を許可する際にログインしたユーザーの権限として動作します。  
また、権限については、Admin Web APIの権限に準じます。  
システム管理グループのユーザーは特に気にする必要はありませんが、それ以外のグループのユーザーで利用する場合は、`管理画面 > ユーザー管理 > ユーザーグループ > 対象グループ > 編集` より、Admin Web API を有効化します。  
その上で、アクセスルールグループより、権限設定を調整してください。  
どのグループで利用できるかは、`管理画面 > MCPサーバー管理` の「利用できるユーザーグループ」で確認できます。


## ユーザー管理について
ユーザーとユーザーグループの閲覧は、システム管理グループのユーザーが許可した連携なら、設定なしで使えます。
`getUser` を使うと、ユーザーのメールアドレスとアカウント名が連携先の AI サービスに渡ります。一覧（`getUsers`）には含まれません。

ユーザーの追加と編集は、初期状態では提供しません。使う場合は、サイトの `config/setting.php` に次のように設定します。

```php
return [
    'BcMcp' => [
        'allowUserManagement' => true,
    ],
];
```

有効にすると、システム管理グループのユーザーがすでに許可している連携のすべてで使えるようになります。
**有効にする前に、不要な連携が残っていないか確認してください。**
閲覧も追加・編集も、システム管理グループ以外のユーザーは、アクセスルールで許可されていても使えません。

AI が読んだ文章に紛れた指示で操作されることに備え、次の制限があります。

- 追加したユーザーは必ず無効な状態になり、そのままではログインできません
- システム管理グループと、管理画面または Admin Web API の全操作を許可したグループは指定できません。それらのグループのユーザーは編集もできません
- 有効化、削除、メールアドレス・パスワード・所属グループの変更はできません

ユーザーを追加したあとは、次の手順で使えるようにします。

1. 最初の管理者（ユーザーID 1）が、管理画面のユーザー編集でメールアドレスと所属グループを確かめ、「有効」にします。メールアドレスが違っていた場合は、直して有効にせず、削除して作り直してください
2. 本人が、ログイン画面のパスワード再発行からパスワードを設定します

追加と編集は、操作ログに記録されます。

## ファイルアップロードについて
ブログ記事と固定ページのアイキャッチ画像、BurgerEditor の画像一覧に登録する画像、SEO設定のOGイメージ、テーマのロゴとメインイメージは、次の方法で指定できます。

- **手元の画像** — AI に「手元の画像をアイキャッチにしたい」「手元の画像を BurgerEditor に登録したい」と伝えると、AI が `addImageUploadLink` でアップロード用のリンクを作ります。リンクを開いて画像を選び（複数枚を選んだり、PC ではドラッグ＆ドロップしたりできます）、上げたことを AI に伝えると、その画像が使われます
- **画像のURL** — ネット上に公開された画像のURLを渡します
- **`data:` URI** — `data:image/png;base64,...` 形式で直接渡します。小さな画像に限ります

カスタムコンテンツなど、ほかの画像は、画像のURL か `data:` URI で指定します。

記事や固定ページを編集するときに、アイキャッチを空にするよう伝えると、画像を外せます。

### アップロード用のリンク

- 開くには、サイトの管理画面へのログインが必要です。使えるのは、AI との連携を許可したユーザー本人だけです
- リンクの期限は1時間です。上げた画像は24時間以内に使ってください。1つのリンクで上げられるのは20枚まで、使えるのは1枚につき1回だけです
- 受け付けるのは JPEG・PNG・GIF で、10MB（サーバーの `upload_max_filesize` と `post_max_size` がそれより小さい場合は、その値）までです
- リンクを作るには、ブログ記事か固定ページを追加する権限が必要です。1人が同時に持てるリンクは20件、預けられる画像は50枚までです
- 画像は、記事や固定ページ、BurgerEditor に使うまで `tmp/bc_mcp/uploads/` に保管します。複数台のサーバーで運用していて `tmp` を共有していない場合は、画像が見つからないことがあります

### BurgerEditor の画像

- 1つのリンクに複数枚を上げると、まとめて登録できます。名前を指定しない場合は、元のファイル名で登録します
- 登録した画像は、管理画面の BurgerEditor で画像を選ぶ画面に出ます。ページの本文に入れる操作は、管理画面で行ってください
- 使えるのは、ブログ記事か固定ページの権限に加えて、アクセスルールの「BurgerEditorの利用」が許可されているユーザーです
- 登録した画像は、使うページが下書きでも、URL を知っていれば誰でも見られます。管理画面から上げた場合と同じです
- 固定ページとブログ記事（草稿を含む）で使っている画像は削除できません。カスタムコンテンツやテーマで使っているかどうかは調べないので、削除の前に確かめてください。削除した画像は元に戻せません
- 登録しても、BurgerEditor の `afterImageSave` イベントは発行しません。画像の保存後に処理を加えるプラグインを使っている場合は、管理画面から上げてください

### アップロード管理のファイル
PDF や Word などのファイルを、ページや記事の本文からリンクできます。AI に「手元のPDFをこのページに載せたい」と伝えると、AI が `addFileUploadLink` でアップロード用のリンクを作ります。リンクを開いてファイルを上げ、上げたことを AI に伝えると、「アップロード管理」に登録し、本文にリンクを入れます。ネット上に公開されたファイルのURLも使えます。

- 受け付ける形式は、アップローダーの設定 `BcUploader.allowedExt` に従います（初期状態では gif・jpg・jpeg・png・ico・pdf・zip・doc・docx・xls・xlsx・ppt・pptx・txt）。svg や html など、ブラウザで開くとスクリプトが動くおそれのある形式は、設定で許可していても受け付けません。拡張子と中身が合わないファイルも断ります
- リンクから上げる場合は1個50MB（サーバーの `upload_max_filesize` と `post_max_size` がそれより小さい場合は、その値）まで、URLの場合は10MBまでです。1つのリンクで上げられるのは20個、1人が預けられるのは50個、合計500MBまでです
- リンクと、上げたファイルの期限は、画像の場合と同じです。登録するまで `tmp/bc_mcp/files/` に保管します
- 登録したファイルは、使うページが下書きでも、URL を知っていれば誰でも開けます。公開期間を付けると、期間の外ではシステム管理グループのユーザーしか開けません
- 差し替えると、URL を変えずに中身だけが新しくなります。拡張子が同じファイルに限ります。差し替える前の中身には戻せません
- 固定ページとブログ記事（草稿を含む）で使っているファイルは削除できません。カスタムコンテンツやテーマで使っているかどうかは調べないので、削除の前に確かめてください。削除したファイルは元に戻せません
- ファイル名の変更と、アップロードカテゴリの追加・変更・削除はできません

### AI に画像を直接渡せない理由
AI に手元の画像のデータを送らせると、base64 の文字列として出力することになり、生成できる量の制限で中断します。
Claude などのチャットに添付した画像を MCP サーバーへ渡す仕組みは、
[File Uploads Working Group](https://modelcontextprotocol.io/community/working-groups/file-uploads) で検討されている段階です。
サイトごとに URL が異なる baserCMS でも使えるようになった段階で、対応を検討します。

## 技術的な仕組み

### プロセス内実行

BcMcpプラグインは以下の仕組みでクライアントと連携します：

1. **クライアント** → HTTPリクエスト → **baserCMS(/bc-mcp)**
2. **McpProxyController** → OAuth2認証・権限チェック・Origin検証
3. **McpRequestHandler** → 同一プロセス内でMCPサーバーを実行 → **各ツール** → baserCMS操作
4. **McpProxyController** → HTTPレスポンス → **クライアント**

コマンドを使った接続では、2〜4 の代わりに `ServerCommand` と McpStdioRunner が動きます。AI アプリが接続している間は1つのプロセスで動き続け、
ツールの実行ごとに、ユーザーと権限を確かめます。

URL での接続では、常駐プロセスや内部へのHTTP転送は行いません。リクエストごとにMCPサーバーを組み立てるため、
ツールや設定の変更が即座に反映されます。

### 対応プロトコルバージョン

`2026-07-28`（ステートレスコア）と、それ以前の `initialize` 方式の世代の双方に対応しています。
プロトコルの世代判定・`server/discover`・必須ヘッダの検証などはSDKが担います。

## トラブルシューティング

### よくある問題

1. **クライアントから接続できない**
   - サーバーによっては、認証ヘッダーや Basic 認証の設定が必要です。公式ガイドの「[AIエージェント連携](https://baserproject.github.io/5/operation/application/ai_agent)」を参照
   - プラグイン管理で BcMcp が有効になっているか確認
   - **自己署名証明書のURLを登録していないか確認**（多くのクライアントは接続を拒否します。
     「ローカル環境でコマンドを使ってつなぐ」か「ローカル環境をHTTPSで公開して動作確認する」を参照）
   - ログファイルにエラーメッセージがないか確認

2. **403が返る**
   - クライアントが送る `Origin` ヘッダが許可されていない可能性があります。
     設定の `BcMcp.allowedOrigins` を確認してください。空の場合は、自サイトのオリジン（環境変数 `SITE_URL`）だけを許可します。

3. **ツールが正常に動作しない**
   - baserCMSのデータベースに接続できているか確認
   - 必要なプラグイン（BcBlog、BcCustomContent）が有効になっているか確認

4. **認可画面が表示されない**
    - baserCMSを古いバージョンからアップデートした場合、`/.htaccess` が正しく設定されていない可能性があります。次のように変更をお願いします。
```bash
# 変更前
RewriteRule ^(\.well-known/.*)$ $1 [L]
# 変更後
RewriteRule ^(\.well-known/.*)$ webroot/$1 [L]
```

### MCPサーバーのログの確認

```bash
# プロトコルのネゴシエーション状況を確認
tail -f logs/mcp.log

# MCPサーバー内部のエラーを確認
tail -f logs/bc_mcp_error.log
```

`logs/mcp.log` には、接続ごとのプロトコル世代・クライアント名・呼び出されたメソッドが記録されます。
「MCPサーバー管理」画面からも直近の内容を確認できます。

## 開発への貢献
[CONTRIBUTING.md](https://github.com/baserproject/basercms/blob/HEAD/.github/CONTRIBUTING.md) をご覧ください。
