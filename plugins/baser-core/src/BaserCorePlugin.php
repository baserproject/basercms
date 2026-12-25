<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.0.0
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BaserCore;

use Authentication\AuthenticationService;
use Authentication\AuthenticationServiceInterface;
use Authentication\AuthenticationServiceProviderInterface;
use Authentication\Authenticator\SessionAuthenticator;
use Authentication\Middleware\AuthenticationMiddleware;
use BaserCore\Command\ComposerCommand;
use BaserCore\Command\CreateJwtCommand;
use BaserCore\Command\RestoreDbCommand;
use BaserCore\Command\CreateReleaseCommand;
use BaserCore\Command\SetupInstallCommand;
use BaserCore\Command\SetupTestCommand;
use BaserCore\Command\UpdateCommand;
use BaserCore\Event\BcAuthenticationEventListener;
use BaserCore\Event\BcContainerEventListener;
use BaserCore\Event\BcControllerEventDispatcher;
use BaserCore\Event\BcModelEventDispatcher;
use BaserCore\Event\BcViewEventDispatcher;
use BaserCore\Middleware\BcAdminMiddleware;
use BaserCore\Middleware\BcFrontMiddleware;
use BaserCore\Middleware\BcRedirectMainSiteMiddleware;
use BaserCore\Middleware\BcRedirectSubSiteMiddleware;
use BaserCore\Middleware\BcRequestFilterMiddleware;
use BaserCore\ServiceProvider\BcServiceProvider;
use BaserCore\Utility\BcEvent;
use BaserCore\Utility\BcFolder;
use BaserCore\Utility\BcLang;
use BaserCore\Utility\BcUtil;
use Cake\Cache\Cache;
use Cake\Console\CommandCollection;
use Cake\Core\Configure;
use Cake\Core\ContainerInterface;
use Cake\Core\Exception\MissingPluginException;
use Cake\Core\PluginApplicationInterface;
use Cake\Database\Exception\MissingConnectionException;
use Cake\Event\EventManager;
use Cake\Http\Middleware\CsrfProtectionMiddleware;
use Cake\Http\MiddlewareQueue;
use Cake\Http\ServerRequestFactory;
use Cake\I18n\I18n;
use Cake\Log\Log;
use Cake\ORM\TableRegistry;
use Cake\Routing\Middleware\RoutingMiddleware;
use Cake\Routing\RouteBuilder;
use Cake\Routing\Router;
use Cake\Utility\Inflector;
use Cake\Utility\Security;
use Psr\Http\Message\ServerRequestInterface;
use Cake\Core\Plugin as CorePlugin;
use BaserCore\Annotation\UnitTest;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;
use ReflectionClass;
use ReflectionProperty;

/**
 * Class plugin
 */
class BaserCorePlugin extends BcPlugin implements AuthenticationServiceProviderInterface
{

    /**
     * bootstrap
     *
     * @param PluginApplicationInterface $app
     *
     * @checked
     * @unitTest
     * @noTodo
     */
    public function bootstrap(PluginApplicationInterface $app): void
    {
        /**
         * composer インストール対応
         * composer でインストールした場合、プラグインは vendor 保存されるためパスを追加
         * bootstrap() で、setting.php の読み込みがあるので、その前に呼び出す必要あり
         */
        Configure::write('App.paths.plugins', array_merge(
            Configure::read('App.paths.plugins'),
            [ROOT . DS . 'vendor' . DS . 'baserproject' . DS]
        ));

        /**
         * インストール状態の設定
         * インストールされてない場合のテストをできるようにするため、Configure の設定を優先する
         */
        $hasInstall = file_exists(CONFIG . 'install.php');
        if (is_null(Configure::read('BcEnv.isInstalled'))) {
            Configure::write('BcEnv.isInstalled', $hasInstall);
        }

        /**
         * コンソール判定
         * BcUtil::isConsole で利用
         */
        // 'cli-server'（PHP ビルトインサーバー）は Web リクエストなのでコンソール扱いにしない
        $_ENV['IS_CONSOLE'] = (php_sapi_name() === 'cli');

        /**
         * 言語設定
         * ブラウザよりベースとなる言語を設定
         */
        if (isset($_SERVER['HTTP_ACCEPT_LANGUAGE']) && !BcUtil::isTest()) {
            I18n::setLocale(BcLang::parseLang($_SERVER['HTTP_ACCEPT_LANGUAGE']));
        }

        /**
         * インストール状態による初期化設定
         * インストールされている場合は、TMP フォルダの設定を行い、
         * されていない場合は、インストールプラグインをロードする。
         */
        if (BcUtil::isInstalled()) {
            BcUtil::checkTmpFolders();
        } else {
            $app->addPlugin('BcInstaller');
            Configure::load('BcInstaller.setting');
        }

        /**
         * プラグインごとの設定ファイル読み込み
         */
        parent::bootstrap($app);

        /**
         * vendor 配下で baserCMSのプラグインを持っているもののパスを追加
         * bootstrap の後でないとキャッシュが使えないため、ここで呼び出す
         */
        $pluginVendorPath = $this->getPluginVendorPath();
        if ($pluginVendorPath) {
            Configure::write('App.paths.plugins', array_merge(
                Configure::read('App.paths.plugins'),
                $this->getPluginVendorPath()
            ));
        }

        /**
         * 文字コードの検出順を指定
         */
        if (function_exists('mb_detect_order')) {
            mb_detect_order(implode(',', Configure::read('BcEncode.detectOrder')));
        }

        /**
         * 設定ファイル読み込み
         * baserCMSの各種設定は、ここで上書きできる事を想定
         */
        if (file_exists(CONFIG . 'setting.php')) Configure::load('setting', 'baser');

        /**
         * ログ設定
         * ユニットテストの際、複数回設定するとエラーになるため
         * 設定済かチェックを実施
         */
        if (!Log::getConfig('update')) {
            Log::setConfig(Configure::consume('Log'));
        }

        /**
         * テーマ・プラグインロード
         */
        if (!filter_var(env('USE_DEBUG_KIT', true), FILTER_VALIDATE_BOOLEAN)) {
            // 明示的に指定がない場合、DebugKitは重すぎるのでデバッグモードでも利用しない
            \Cake\Core\Plugin::getCollection()->remove('DebugKit');
        }

        // CSRFトークンの場合は高速化のためここで処理を終了
        // BcRequestFilterMiddleware::isRequestView() と同じく、トークン取得の GET リクエストに限定する
        // （この時点ではベースパスが確定しないため末尾で判定する）
        if (!empty($_SERVER['REQUEST_URI'])
            && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
            && preg_match('/\/baser-core\/bc_form\/get_token\?requestview=false$/', $_SERVER['REQUEST_URI'])) {
            return;
        }

        if (BcUtil::isTest() && !$app->getPlugins()->has('CakephpFixtureFactories')) $app->addPlugin('CakephpFixtureFactories');

        // 利用可能なテーマを取得
        $themes = $this->getAvailableThemes();
        // プラグインを追加する前にテーマが保有するプラグインのパスをセット
        $this->setupThemePlugin($themes);
        // テーマが保有するプラグインも含めてプラグインを読み込む
        $this->addPlugin($app);
        // ======================================================
        // テーマはプラグインの後に読み込む
        // テーマもプラグインとして扱う場合があるため、
        // その場合に、テーマでプラグインの設定等を上書きできるようにする
        // ======================================================
        $this->addTheme($app, $themes);

        /**
         * デフォルトテンプレートを設定する
         */
        $this->setupDefaultTemplatesPath();

        /**
         * グローバルイベント登録
         */
        $event = EventManager::instance();
        $event->on(new BcControllerEventDispatcher());
        $event->on(new BcModelEventDispatcher());
        $event->on(new BcViewEventDispatcher());
        $event->on(new BcContainerEventListener());
        $event->on(new BcAuthenticationEventListener());
    }

    /**
     * プラグインを追加する
     * @param PluginApplicationInterface $app
     * @return void
     * @checked
     * @noTodo
     */
    public function addPlugin(PluginApplicationInterface $app): void
    {
        if (!$app->getPlugins()->has('Authentication')) $app->addPlugin('Authentication');
        if (!$app->getPlugins()->has('Migrations')) $app->addPlugin('Migrations');

        $plugins = BcUtil::getEnablePlugins();
        if (!$plugins) return;
        foreach($plugins as $plugin) {
            if (!BcUtil::includePluginClass($plugin->name)) continue;
            $this->loadPlugin($app, $plugin->name, $plugin->priority);
        }
    }

    /**
     * テーマを追加する
     *
     * @param PluginApplicationInterface $application
     * @noTodo
     * @checked
     */
    public function addTheme(PluginApplicationInterface $application, array $themes): void
    {
        $coreAdminTheme = Inflector::camelize(Configure::read('BcApp.coreAdminTheme'), '-');
        if (!$application->getPlugins()->has($coreAdminTheme)) {
            $application->addPlugin($coreAdminTheme);
        }
        $coreFrontTheme = Inflector::camelize(Configure::read('BcApp.coreFrontTheme'), '-');
        if (!$application->getPlugins()->has($coreFrontTheme)) {
            $application->addPlugin($coreFrontTheme);
        }
        if (!BcUtil::isInstalled()) return;

        foreach($themes as $theme) {
            if ($application->getPlugins()->has($theme)) continue;
            if (!BcUtil::includePluginClass($theme)) continue;
            try {
                $application->addPlugin($theme);
            } catch (MissingPluginException $e) {
                $this->log($e->getMessage());
            }
        }
    }

    /**
     * テーマが保有するプラグインのパスを追加する
     * @param array $themes
     * @return void
     * @checked
     * @noTodo
     */
    public function setupThemePlugin(array $themes): void
    {
        if (!BcUtil::isInstalled()) return;
        if (!$themes) return;
        $path = [];
        foreach($themes as $theme) {
            $pluginsPath = CorePlugin::path($theme) . 'plugins' . DS;
            // path() を実行するとプラグインクラスがコレクションに登録されてしまう
            // ここで登録されてしまうと、対象プラグインの bootstrap() が正常に実行されないため
            // ここでは一旦削除する。
            CorePlugin::getCollection()->remove($theme);
            if (!is_dir($pluginsPath)) continue;
            $path[] = $pluginsPath;
        }
        if (isset($path) && $path) {
            Configure::write('App.paths.plugins', array_merge(
                Configure::read('App.paths.plugins'),
                $path
            ));
        }
    }

    /**
     * 利用可能なテーマを取得する
     * @return array
     * @checked
     * @noTodo
     */
    public function getAvailableThemes(): array
    {
        if (!BcUtil::isInstalled()) return [];
        $sitesTable = TableRegistry::getTableLocator()->get('BaserCore.Sites');
        try {
            $sites = $sitesTable->find()->where(['Sites.status' => true]);
        } catch (MissingConnectionException) {
            return [];
        }
        $themes = [];
        foreach($sites as $site) {
            if ($site->theme) {
                if (!CorePlugin::isLoaded($site->theme)) {
                    try {
                        $pluginPath = CorePlugin::path($site->theme);
                    } catch (\Throwable) {
                        continue;
                    }
                    // path() を実行するとプラグインクラスがコレクションに登録されてしまう
                    // ここで登録されてしまうと、対象プラグインの bootstrap() が正常に実行されないため
                    // ここでは一旦削除する。
                    CorePlugin::getCollection()->remove($site->theme);
                    if (!is_dir($pluginPath)) {
                        continue;
                    }
                }
                if (in_array($site->theme, $themes)) continue;
                $themes[] = $site->theme;
            }
        }
        return $themes;
    }

    /**
     * デフォルトテンプレートを設定する
     * @checked
     * @unitTest
     * @noTodo
     */
    public function setupDefaultTemplatesPath()
    {
        $admin = Configure::read('BcApp.coreAdminTheme');
        $front = Configure::read('BcApp.coreFrontTheme');
        Configure::write('App.paths.templates', array_merge([
            ROOT . DS . 'plugins' . DS . $front . DS . 'templates' . DS,
            ROOT . DS . 'vendor' . DS . 'baserproject' . DS . $front . DS . 'templates' . DS,
            ROOT . DS . 'plugins' . DS . $admin . DS . 'templates' . DS,
            ROOT . DS . 'vendor' . DS . 'baserproject' . DS . $admin . DS . 'templates' . DS
        ], Configure::read('App.paths.templates')));
    }

    /**
     * プラグインを読み込む
     *
     * @param PluginApplicationInterface $application
     * @param string $plugin
     * @return bool
     * @unitTest
     * @checked
     * @noTodo
     */
    function loadPlugin(PluginApplicationInterface $application, $plugin, $priority)
    {
        if ($application->getPlugins()->has($plugin)) return true;
        try {
            $application->addPlugin($plugin);
        } catch (MissingPluginException $e) {
            $this->log($e->getMessage());
            return false;
        }
        BcEvent::registerPluginEvent($plugin, $priority);
        return true;
    }

    /**
     * Setup the middleware queue your application will use.
     *
     * @param \Cake\Http\MiddlewareQueue $middlewareQueue The middleware queue to setup.
     * @return \Cake\Http\MiddlewareQueue The updated middleware queue.
     * @checked
     * @noTodo
     * @unitTest
     */
    public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
    {
        $middlewareQueue
            ->insertBefore(RoutingMiddleware::class, new BcRequestFilterMiddleware())
            ->insertBefore(RoutingMiddleware::class, new BcRedirectMainSiteMiddleware())
            ->insertBefore(CsrfProtectionMiddleware::class, new AuthenticationMiddleware($this))
            ->add(new BcAdminMiddleware())
            ->add(new BcFrontMiddleware())
            ->add(new BcRedirectSubSiteMiddleware());

        // APIへのアクセスの場合、セッションによる認証以外は、CSRFを利用しない設定とする
        $ref = new ReflectionClass($middlewareQueue);
        $queue = $ref->getProperty('queue');

        foreach($queue->getValue($middlewareQueue) as $middleware) {
            if ($middleware instanceof CsrfProtectionMiddleware) {

                $middleware->skipCheckCallback(function($request) {
                    $prefix = $request->getParam('prefix');
                    $authSetting = Configure::read('BcPrefixAuth.' . $prefix);

                    // 設定ファイルでスキップの定義がされている場合はスキップ
                    if ($this->isSkipCsrfUrl($request->getPath())) return true;

                    // 領域が REST API でない場合はスキップしない
                    if (empty($authSetting['isRestApi'])) return false;

                    $authenticator = $request->getAttribute('authentication')->getAuthenticationProvider();
                    if ($authenticator) {
                        // 認証済の際、セッション認証以外はスキップ
                        if (!$authenticator instanceof SessionAuthenticator) return true;
                    }
                    return false;
                });

            }
        }

        return $middlewareQueue;
    }

    /**
     * Web API のPOST送信において CSRF をスキップするURLについて、
     * Router で変換した上で取得
     *
     * @return array
     * @noTodo
     * @checked
     * @unitTest
     */
    protected function getSkipCsrfUrl(): array
    {
        $skipUrl = [];
        $skipUrlSrc = Configure::read('BcApp.skipCsrfUrl');
        foreach($skipUrlSrc as $url) {
            $skipUrl[] = Router::url($url);
        }
        return $skipUrl;
    }

    /**
     * CSRF をスキップするURLかどうかをワイルドカードパターンで判定
     *
     * ワイルドカード（*）を使用したパターンマッチングに対応
     * 例: '/api/*' は '/api/users', '/api/posts' などにマッチ
     *
     * @param string $path チェック対象のパス
     * @return bool スキップする場合は true
     * @noTodo
     * @checked
     * @unitTest
     */
    protected function isSkipCsrfUrl(string $path): bool
    {
        $skipUrls = $this->getSkipCsrfUrl();

        foreach($skipUrls as $skipUrl) {
            // 完全一致チェック（従来の動作を維持）
            if ($path === $skipUrl) {
                return true;
            }

            // ワイルドカードパターンマッチング
            if (strpos($skipUrl, '*') !== false) {
                // ワイルドカードを正規表現に変換
                $pattern = str_replace(
                    ['*', '/'],
                    ['.*', '\/'],
                    $skipUrl
                );
                $pattern = '/^' . $pattern . '$/';

                if (preg_match($pattern, $path)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * 認証サービスプロバイダ生成
     *
     * - インストール前の場合は、設定なしで、Session のみ読み込む
     *   （インストールの動作テストを複数回行う場合にセッションが残ってしまい内部的なエラーを吐いてしまうため）
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @return \Authentication\AuthenticationServiceInterface
     * @checked
     * @unitTest
     * @noTodo
     */
    public function getAuthenticationService(ServerRequestInterface $request): AuthenticationServiceInterface
    {
        $service = new AuthenticationService();
        $prefix = BcUtil::getRequestPrefix($request);
        $authSetting = Configure::read('BcPrefixAuth.' . $prefix);

        if (!$this->isRequiredAuthentication($authSetting)) {
            $service->loadAuthenticator('Authentication.Form');
            if (!empty($authSetting['sessionKey']) && empty($authSetting['disabled'])) {
                $service->loadAuthenticator('Authentication.Session', [
                    'sessionKey' => $authSetting['sessionKey'],
                ]);
            }
            return $service;
        }

        switch($authSetting['type']) {
            case 'Session':
                $this->setupSessionAuth($service, $authSetting);
                break;
            case 'Jwt':
                $this->setupJwtAuth($service, $authSetting, $prefix);
                if ($prefix === 'Api/Admin') {
                    // GHSA-wgvx-x5g3-9v29: なりすまし可能な Referer 一致判定（CWE-290）を撤去し、
                    // 管理画面 SPA（セッション Cookie で稼働）向けに Session authenticator を常時ロードする。
                    // ロード順は JWT(先)→Session(後)。JWT ヘッダ付きは JWT が、無ければ Session が
                    // 認証 provider となる。USE_CORE_ADMIN_API=false 時のアクセス可否は
                    // BcAdminApiController::beforeFilter() で「provider が SessionAuthenticator か」で判定する。
                    $service->loadAuthenticator('Authentication.Session', [
                        'sessionKey' => $authSetting['sessionKey'],
                    ]);
                }
                break;
        }

        return $service;
    }

    /**
     * 認証が必要か判定する
     *
     * @param array $authSetting
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isRequiredAuthentication(array $authSetting)
    {
        if (!$authSetting || empty($authSetting['type'])) return false;
        if (!empty($authSetting['disabled'])) return false;
        if (!BcUtil::isInstalled()) return false;
        return true;
    }

    /**
     * セッション認証のセットアップ
     *
     * @param AuthenticationService $service
     * @param array $authSetting
     * @return AuthenticationService
     * @checked
     * @noTodo
     */
    public function setupSessionAuth(AuthenticationService $service, array $authSetting)
    {
        if ($authSetting['userModel'] === 'BaserCore.Users' && empty($authSetting['finder'])) {
            $authSetting['finder'] = 'available';
        }
        $service->setConfig([
            'unauthenticatedRedirect' => Router::url($authSetting['loginAction'], true),
            'queryParam' => 'redirect',
        ]);
        $service->loadAuthenticator('Authentication.Session', [
            'sessionKey' => $authSetting['sessionKey'],
        ]);
        $service->loadAuthenticator('Authentication.Form', [
            'fields' => [
                'username' => is_array($authSetting['username'])? $authSetting['username'][0] : $authSetting['username'],
                'password' => $authSetting['password']
            ],
            'loginUrl' => Router::url($authSetting['loginAction']),
        ]);

        $passwordHasher = self::getPasswordHasherConfig($authSetting);

        $service->identifiers()->load('Authentication.Password', [
            'fields' => [
                'username' => $authSetting['username'],
                'password' => $authSetting['password']
            ],
            'resolver' => [
                'className' => 'Authentication.Orm',
                'userModel' => $authSetting['userModel'],
                'finder' => $authSetting['finder'] ?? null
            ],
            'passwordHasher' => $passwordHasher
        ]);
        return $service;
    }

    /**
     * 認証設定からパスワードハッシャーの設定を取得する
     *
     * 認証設定に passwordHasher があればそれを、.env の HASH_TYPE が sha1 の場合は
     * 4系のハッシュも照合できる Fallback を返す。どちらでもなければ null（標準のハッシャー）を返す。
     * 管理画面のログインと、データベースのみアップデートの専用ログインで同じ照合を行うために共用する。
     *
     * @param array $authSetting
     * @return array|string|null
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function getPasswordHasherConfig(array $authSetting): array|string|null
    {
        if (!empty($authSetting['passwordHasher'])) {
            return $authSetting['passwordHasher'];
        }
        if (env('HASH_TYPE') === 'sha1') {
            // .env に HASH_TYPE で sha1が設定されている場合 4系のハッシュアルゴリズムを使用
            return [
                'className' => 'Authentication.Fallback',
                'hashers' => [
                    'Authentication.Default',
                    [
                        'className' => 'Authentication.Legacy',
                        'hashType' => 'sha1',
                        'salt' => true
                    ]
                ]
            ];
        }
        return null;
    }

    /**
     * JWT 認証のセットアップ
     *
     * @param AuthenticationService $service
     * @param array $authSetting
     * @return AuthenticationService
     * @checked
     * @noTodo
     */
    public function setupJwtAuth(AuthenticationService $service, array $authSetting, string $prefix)
    {
        if (Configure::read('Jwt.algorithm') === 'HS256') {
            $secretKey = Security::getSalt();
        } elseif (Configure::read('Jwt.algorithm') === 'RS256') {
            $secretKey = file_get_contents(Configure::read('Jwt.publicKeyPath'));
        } else {
            return $service;
        }

        $service->loadAuthenticator('Authentication.Jwt', [
            'secretKey' => $secretKey,
            'algorithm' => Configure::read('Jwt.algorithm'),
            'returnPayload' => false,
            'resolver' => [
                'className' => 'Authentication.Orm',
                'userModel' => $authSetting['userModel'],
            ],
        ]);
        $service->identifiers()->load('Authentication.JwtSubject', [
            'resolver' => [
                'className' => 'BaserCore.PrefixOrm',
                'userModel' => $authSetting['userModel'],
                'finder' => $authSetting['finder'] ?? 'available',
                'prefix' => $prefix,
            ],
        ]);
        $service->loadAuthenticator('Authentication.Form', [
            'fields' => [
                'username' => is_array($authSetting['username'])? $authSetting['username'][0] : $authSetting['username'],
                'password' => $authSetting['password']
            ],
        ]);
        $service->identifiers()->load('Authentication.Password', [
            'returnPayload' => false,
            'fields' => [
                'username' => $authSetting['username'],
                'password' => $authSetting['password']
            ],
            'resolver' => [
                'className' => 'Authentication.Orm',
                'userModel' => $authSetting['userModel'],
                'finder' => $authSetting['finder'] ?? 'available'
            ],
        ]);
        return $service;
    }

    /**
     * Routes
     *
     * 次のルートを設定するが、未インストール時はインストーラーのみ設定し他はスキップする。
     *
     * ### コンテンツルーティング
     * /*
     *
     * ### 管理画面ダッシュボード
     * /baser/admin
     *
     * ### JWTトークン検証用
     * /baser/api/baser-core/.well-known/jwks.json
     *
     *
     * @param RouteBuilder $routes
     * @checked
     * @noTodo
     * @unitTest
     */
    public function routes(RouteBuilder $routes): void
    {

        // migrations コマンドの場合は実行しない
        if (BcUtil::isMigrations()) {
            parent::routes($routes);
            return;
        }

        // インストールされていない場合は実行しない
        if (!BcUtil::isInstalled()) {
            parent::routes($routes);
            return;
        }

        $request = Router::getRequest();
        if (!$request) {
            $request = ServerRequestFactory::fromGlobals();
        }

        /**
         * /config/routes.php を無効化する
         * DebugKit・実コンソールコマンドでは実行しない。
         * ただしユニットテスト時は実行する。コンソールを一律除外すると、テストでのみ
         * config/routes.php の fallbacks() が残り、本番と挙動が乖離して 404 となるため、
         * テスト（isTest）のみコンソールでも実行して本番と挙動を一致させる。
         */
        if (!Configure::read('BcApp.enableRootRoutes')
            && (!BcUtil::isConsole() || BcUtil::isTest())
            && !preg_match('/^\/debug-kit\//', $request->getPath())
        ) {
            $this->disableRootRoutes($routes);
        }

        /**
         * フィード出力
         * 拡張子rssの場合は、rssディレクトリ内のビューを利用する
         */
        if (!BcUtil::isAdminSystem()) {
            $routes->setExtensions('rss');
        }

        /**
         * メンテナンス
         */
        $routes->connect('/maintenance', ['plugin' => 'BaserCore', 'controller' => 'Maintenance', 'action' => 'index']);

        /**
         * 管理画面を通らないデータベースのみアップデート（キーが無効な場合はコントローラーで 404 を返す）
         */
        $routes->connect('/' . Configure::read('BcApp.baserCorePrefix') . '/update', ['plugin' => 'BaserCore', 'controller' => 'DbUpdate', 'action' => 'index']);

        /**
         * コンテンツルーティング
         */
        $routes->connect('/*', [], ['routeClass' => 'BaserCore.BcContentsRoute']);

        /**
         * 管理画面
         */
        $routes->prefix(
            'Admin',
            ['path' => BcUtil::getPrefix()],
            function(RouteBuilder $routes) {
                // ダッシュボード
                $routes->connect('', ['plugin' => 'BaserCore', 'controller' => 'Dashboard', 'action' => 'index']);
            }
        );

        /**
         * JWTトークン検証用ルーティング
         * /baser/api/baser-core/.well-known/jwks.json でアクセス
         */
        $routes->prefix(
            'Api/Admin',
            ['path' => '/' . Configure::read('BcApp.baserCorePrefix') . '/', Configure::read('BcApp.apiPrefix')],
            function(RouteBuilder $routes) {
                $routes->plugin(
                    'BaserCore',
                    ['path' => '/baser-core'],
                    function(RouteBuilder $routes) {
                        $routes->setExtensions(['json']);
                        $routes->connect('/.well-known/{controller}/*', ['action' => 'index'], ['controller' => '(jwks)']);
                    }
                );
            }
        );

        parent::routes($routes);
    }

    /**
     * config/routes.php の fallbacks() が追加する汎用ルートを無効化する
     *
     * baserCMS はコンテンツルーティング（BcContentsRoute）で URL を解決するため、
     * fallbacks() の /{controller}/... がそれを隠さないよう取り除く。
     *
     * @param RouteBuilder $routes
     * @throws \ReflectionException
     */
    public function disableRootRoutes(RouteBuilder $routes): void
    {
        $property = new ReflectionProperty(get_class($routes), '_collection');
        $collection = $property->getValue($routes);

        // config/routes.php の fallbacks() が追加する汎用ルート（/{controller}/index,
        // /{controller}/{action}/*）のみを取り除く。これらは BcContentsRoute（/*）より
        // 先にマッチし、ブログのアーカイブ等のコンテンツルーティングを隠してしまうため。
        //
        // 以前はコレクションを全 wipe していたが、テスト環境ではルートがリクエストを跨いで
        // 蓄積され、2回目以降のビルドで API ルート等まで巻き込んで消えてしまう問題があった。
        // そこで fallback パターンのルートだけを除外してコレクションを再構築する。
        $kept = [];
        foreach ($collection->routes() as $route) {
            // fallbacks() 由来（ルート直下の /{controller} 始まり）は除外
            if (str_starts_with($route->template, '/{controller}')) continue;
            $kept[] = $route;
        }
        foreach (['_routeTable', '_paths', 'staticPaths'] as $prop) {
            $p = new ReflectionProperty(get_class($collection), $prop);
            $p->setValue($collection, []);
        }
        foreach ($kept as $route) {
            $collection->add($route);
        }
    }

    /**
     * 初期データ読み込み時の更新処理
     * @param array $options
     * @return void
     */
    public function updateDefaultData($options = []): void
    {
        // コンテンツの作成日を更新
        $this->updateDateNow('BaserCore.Contents', ['created_date'], [], $options);
    }

    /**
     * services
     * @param ContainerInterface $container
     * @checked
     * @noTodo
     * @unitTest
     */
    public function services(ContainerInterface $container): void
    {
        $container->addServiceProvider(new BcServiceProvider());
    }

    /**
     * コマンド定義
     *
     * @param CommandCollection $commands
     * @return CommandCollection
     * @checked
     * @noTodo
     * @unitTest
     */
    public function console(CommandCollection $commands): CommandCollection
    {
        $commands->add('setup test', SetupTestCommand::class);
        $commands->add('composer', ComposerCommand::class);
        $commands->add('update', UpdateCommand::class);
        $commands->add('create release', CreateReleaseCommand::class);
        $commands->add('setup install', SetupInstallCommand::class);
        $commands->add('create jwt', CreateJwtCommand::class);
        $commands->add('bc_utility restore_db', RestoreDbCommand::class);
        return $commands;
    }

    /**
     * baserCMSのプラグインを保有しているベンダーパスを取得する
     * @param bool $force
     * @return array
     */
    public function getPluginVendorPath(bool $force = false): array
    {
        if (!BcUtil::isInstalled() && !$force) return [];
        $pluginVendorPaths = Cache::read('plugin_vendor_paths', '_bc_env_');
        if (!Configure::read('debug') && !$force && $pluginVendorPaths) {
            return $pluginVendorPaths;
        }
        if (empty($pluginVendorPaths)) {
            $pluginVendorPaths = [];
        }
        $folder = new BcFolder(ROOT . DS . 'vendor');
        $vendorPaths = $folder->getFolders(['full' => true]);
        foreach($vendorPaths as $vendorPath) {
            if (preg_match('/baserproject$/', $vendorPath)) continue;
            $folder = new BcFolder($vendorPath);
            $packagePaths = $folder->getFolders(['full' => true]);
            $hasPlugin = false;
            foreach($packagePaths as $packagePath) {
                if (!file_exists($packagePath . DS . 'config.php')) continue;
                $config = require $packagePath . DS . 'config.php';
                $type = $config['type'] ?? null;
                if (!is_array($type)) $type = [$type];
                if (!in_array('Plugin', $type) && !in_array('CorePlugin', $type)) continue;
                if (!in_array($vendorPath . DS, $pluginVendorPaths)) {
                    $hasPlugin = true;
                    break;
                }
            }
            if ($hasPlugin) {
                $pluginVendorPaths[] = $vendorPath . DS;
            }
        }
        if ($pluginVendorPaths) {
            Cache::write('enable_plugin_paths', $pluginVendorPaths, '_bc_env_');
        }
        return $pluginVendorPaths;
    }

}
