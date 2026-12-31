<?php
declare(strict_types=1);
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcMcp\Lib;

use App\Application;
use BaserCore\Utility\BcContainer;
use BaserCore\Utility\BcUtil;
use Cake\Core\Configure;
use Cake\Core\Plugin;
use Cake\Core\PluginCollection;
use Cake\Event\EventInterface;
use Cake\Event\EventManager;
use Cake\Http\MiddlewareQueue;
use Cake\Http\Runner;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use Psr\Http\Message\ResponseInterface;

/**
 * 公開ページを、同じプロセスの中で表示する
 *
 * ログインしていない訪問者が開いたときと同じ処理を通し、その間に起きたことを記録する。
 * ネットワークには接続しない。表示のために切り替えた状態は、終わったあとに元へ戻す。
 */
class FrontPageRunner
{

    /**
     * 使われたテンプレートのパス。使われた順に並ぶ
     *
     * @var array<string>
     */
    public array $templates = [];

    /**
     * PHP の警告など
     *
     * @var array<array{code: int, message: string, file: string, line: int}>
     */
    public array $errors = [];

    /**
     * 画面の表示を中断した例外
     *
     * @var \Throwable|null
     */
    public ?\Throwable $exception = null;

    /**
     * レスポンスではなく、直接出力された内容
     *
     * @var string
     */
    public string $output = '';

    /**
     * 最後に処理したリクエスト
     *
     * @var \Cake\Http\ServerRequest|null
     */
    public ?ServerRequest $request = null;

    /**
     * 表示のために一時的に読み込んだテーマ
     *
     * @var array<string>
     */
    public array $themes = [];

    /**
     * 公開ページを表示する
     *
     * @param string $url サイト内の URL（設置フォルダを含まない）
     * @param bool $debug デバッグモードで表示するかどうか
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function run(string $url, bool $debug): ResponseInterface
    {
        $current = Router::getRequest();
        $routes = Router::getRouteCollection();
        $container = BcContainer::get();
        $currentDebug = Configure::read('debug');
        $session = $_SESSION ?? null;
        $isConsole = $_ENV['IS_CONSOLE'] ?? null;
        $eventManager = EventManager::instance();
        $onRender = function(EventInterface $event, string $file) {
            $this->templates[] = $file;
        };
        $onException = function(EventInterface $event) {
            $this->exception = $event->getData('exception');
        };

        $eventManager->on('View.beforeRenderFile', $onRender);
        $eventManager->on('Exception.beforeRender', $onException);
        set_error_handler(function(int $code, string $message, string $file, int $line) {
            // 「@」を付けて抑制したものは、記録しない
            if (error_reporting() & $code) $this->errors[] = compact('code', 'message', 'file', 'line');
            return true;
        });
        Configure::write('debug', $debug);
        $level = ob_get_level();
        ob_start();
        try {
            // ルーティングは、ミドルウェアがもう一度登録する
            Router::resetRoutes();
            // コンソールから使われたときも、Web からのアクセスと同じルーティングにする
            $_ENV['IS_CONSOLE'] = false;
            // 起動時の処理は済んでいるため、イベントなどが二重に登録されないよう、専用のイベントマネージャーを渡す
            $app = $this->createApplication();
            $this->themes = $this->loadThemes();
            $queue = $app->pluginMiddleware($app->middleware(new MiddlewareQueue([], $app->getContainer())));
            $request = $this->createRequest($url, $current);
            // ルーティングの登録は、表示するページの URL を見て行われる
            Router::setRequest($request);
            $response = (new Runner())->run($queue, $request, $app);
            $this->request = Router::getRequest();
            return $response;
        } finally {
            while(ob_get_level() > $level + 1) ob_end_flush();
            if (ob_get_level() > $level) $this->output = (string)ob_get_clean();
            Configure::write('debug', $currentDebug);
            if ($isConsole === null) {
                unset($_ENV['IS_CONSOLE']);
            } else {
                $_ENV['IS_CONSOLE'] = $isConsole;
            }
            restore_error_handler();
            $eventManager->off('View.beforeRenderFile', $onRender);
            $eventManager->off('Exception.beforeRender', $onException);
            foreach($this->themes as $theme) Plugin::getCollection()->remove($theme);
            BcContainer::set($container);
            Router::resetRoutes();
            Router::setRouteCollection($routes);
            if ($current) Router::setRequest($current);
            if ($session === null) {
                unset($_SESSION);
            } else {
                $_SESSION = $session;
            }
        }
    }

    /**
     * 読み込み済みのプラグインを引き継いだアプリケーションを作成する
     *
     * @return \App\Application
     */
    private function createApplication(): Application
    {
        return new class(CONFIG, new EventManager(), Plugin::getCollection()) extends Application {

            /**
             * コンストラクタ
             *
             * @param string $configDir 設定ファイルのフォルダ
             * @param \Cake\Event\EventManager $eventManager イベントマネージャー
             * @param \Cake\Core\PluginCollection $plugins 読み込み済みのプラグイン
             */
            public function __construct(string $configDir, EventManager $eventManager, PluginCollection $plugins)
            {
                parent::__construct($configDir, $eventManager);
                // 親クラスは、プラグインの一覧を空にする
                $this->plugins = $plugins;
                Plugin::setCollection($plugins);
            }

        };
    }

    /**
     * サイトに適用されているテーマのうち、まだ読み込まれていないものを読み込む
     *
     * 通常は起動時に読み込まれるが、起動したままの MCP サーバーでは、あとからテーマが変わることがある。
     *
     * @return array<string> 読み込んだテーマ
     */
    private function loadThemes(): array
    {
        $plugins = Plugin::getCollection();
        $themes = [];
        foreach(TableRegistry::getTableLocator()->get('BaserCore.Sites')->find()->all() as $site) {
            if (!$site->theme || $plugins->has($site->theme) || !BcUtil::includePluginClass($site->theme)) continue;
            $plugins->add($plugins->create($site->theme));
            $themes[] = $site->theme;
        }
        return $themes;
    }

    /**
     * ログインしていない訪問者のリクエストを作成する
     *
     * @param string $url サイト内の URL
     * @param \Cake\Http\ServerRequest|null $current 現在のリクエスト
     * @return \Cake\Http\ServerRequest
     */
    private function createRequest(string $url, ?ServerRequest $current): ServerRequest
    {
        // ブラウザにセッションの Cookie を送らないよう、セッションをメモリの中だけで扱う
        $session = new class extends Session {

            /**
             * コンストラクタ
             */
            public function __construct()
            {
                parent::__construct();
                $this->_isCLI = true;
            }

        };
        $base = (string)$current?->getAttribute('base');
        $https = $current?->scheme() === 'https'? 'on' : '';
        $request = new ServerRequest([
            'url' => $url,
            'base' => $base,
            'webroot' => $base . '/',
            'session' => $session,
            'environment' => [
                'REQUEST_METHOD' => 'GET',
                'HTTP_HOST' => $current?->host() ?: 'localhost',
                'HTTPS' => $https,
            ],
        ]);
        return $request->withEnv('HTTPS', $https);
    }

}
