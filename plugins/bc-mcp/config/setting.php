<?php
declare(strict_types=1);

use Cake\Core\Configure;
use Cake\Log\Engine\FileLog;

return [
    'BcApp' => [
        /**
         * System Navigation
         */
        'adminNavigation' => [
            'Systems' => [
                'BcMcpServerManager' => [
                    'title' => 'MCPサーバー管理',
                    'type' => 'system',
                    'url' => [
                        'prefix' => 'Admin',
                        'plugin' => 'BcMcp',
                        'controller' => 'McpServerManager',
                        'action' => 'index'
                    ],
                    'currentRegex' => '/\/bc-mcp\/admin\/mcp-server-manager.*/',
                ],
            ]
        ],
        /**
         * CSRFチェックをスキップするURL
         *
         * Cookie を使わないエンドポイントのみを列挙する。ワイルドカードで
         * /bc-mcp/oauth2/* を一括指定すると、管理画面セッションで動作する
         * 同意エンドポイント（authorize）まで無防備になるため、authorize は
         * 意図的に含めない。
         */
        'skipCsrfUrl' => [
            'Mcp' => '/bc-mcp',
            'OAuth2Token' => '/bc-mcp/oauth2/token',
            'OAuth2Register' => '/bc-mcp/oauth2/register',
            'OAuth2RegisterClient' => '/bc-mcp/oauth2/register/*',
            'OAuth2Verify' => '/bc-mcp/oauth2/verify',
            'OAuth2ClientInfo' => '/bc-mcp/oauth2/client-info',
        ]
    ],
    'BcPermission' => [
        /**
         * デフォルトで許可するURL
         */
        'defaultAllows' => [
            'Authorize' => '/bc-mcp/oauth2/authorize',
            // リンクを作った本人かどうかは、コントローラーで確かめる
            'McpImageUploads' => '/baser/admin/bc-mcp/image_uploads/*',
            'McpFileUploads' => '/baser/admin/bc-mcp/file_uploads/*',
        ]
    ],
    'Log' => [
        'mcp' => [
            'className' => FileLog::class,
            'path' => LOGS,
            'file' => 'mcp',
            'scopes' => ['mcp'],
            'levels' => ['info', 'error']
        ]
    ],
    'Cache' => [
        'bc_mcp_registration' => [
            'className' => \Cake\Cache\Engine\FileEngine::class,
            'duration' => '+1 hours',
            'path' => CACHE . 'bc_mcp' . DS,
            'prefix' => 'bc_mcp_registration_',
        ]
    ],
    'BcMcp' => [
        /**
         * Origin ヘッダの許可リスト
         *
         * DNS リバインディング攻撃対策として、ブラウザから送信された Origin を
         * 検証する。Streamable HTTP の MUST 要件。
         * 空配列の場合は自サイトのオリジン（SITE_URL）のみを許可する。
         * Origin ヘッダを持たないリクエスト（サーバー間通信）は検証対象外。
         */
        'allowedOrigins' => [],
        /**
         * 利用可能なMCPサーバー
         *
         * プラグインからツールを追加する場合は、プラグインの config/setting.php で、
         * プラグイン名をキーにしてサーバーのクラスを追加する。作り方は README.md を参照。
         */
        'availableServers' => [
            'BaserCore' => \BcMcp\Mcp\BaserCore\BaserCoreServer::class,
            'BcBlog' => \BcMcp\Mcp\BcBlog\BcBlogServer::class,
            'BcCustomContent' => \BcMcp\Mcp\BcCustomContent\BcCustomContentServer::class,
            'BcMail' => \BcMcp\Mcp\BcMail\BcMailServer::class,
            'BcBurgerEditor' => \BcMcp\Mcp\BcBurgerEditor\BcBurgerEditorServer::class,
            'BcContentLink' => \BcMcp\Mcp\BcContentLink\BcContentLinkServer::class,
            'BcSeo' => \BcMcp\Mcp\BcSeo\BcSeoServer::class,
            'BcThemeConfig' => \BcMcp\Mcp\BcThemeConfig\BcThemeConfigServer::class,
            'BcUploader' => \BcMcp\Mcp\BcUploader\BcUploaderServer::class,
        ],
        /**
         * ツールを公開しないMCPサーバー
         *
         * サイトの config/setting.php で、availableServers のキーを指定する。
         * 例： ['MyPlugin']
         */
        'disabledServers' => [],
        /**
         * ユーザーを追加・編集するツールを提供するかどうか
         *
         * 無効な状態でのユーザーの追加と、名前の変更ができるようになる。
         * 利用できるのは、システム管理グループのユーザーが許可した連携だけ。
         * ユーザーとユーザーグループの閲覧は、この設定に関係なく、同じ連携で利用できる。
         * 初期状態では提供しない。提供する場合は、サイトの config/setting.php で true を設定する。
         * このファイルはサイトの config/setting.php より後に読み込まれるため、サイトの設定値を優先する。
         */
        'allowUserManagement' => Configure::read('BcMcp.allowUserManagement', false),
        /**
         * 動的クライアント登録の制限
         *
         * maxPerHour: 同一IPから1時間に登録できる件数
         * unusedClientRetentionDays: 一度も認可に使われないクライアントの保持日数
         */
        'registration' => [
            'maxPerHour' => 10,
            'unusedClientRetentionDays' => 30,
        ],
    ]
];
