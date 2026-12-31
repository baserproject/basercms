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

use BaserCore\Utility\BcUtil;
use BaserCore\View\BcFrontAppView;
use BaserCore\View\Helper\BcBaserHelper;
use Cake\Core\App;
use Cake\Core\Plugin;
use Cake\Http\ServerRequest;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use Cake\Utility\Inflector;
use Cake\View\Exception\MissingHelperException;
use Cake\View\Helper;
use Cake\View\View;

/**
 * テーマのテンプレートで使えるヘルパーを調べる
 *
 * 一覧や説明を自分では持たず、実際に画面を表示するときと同じビューを作って、
 * 読み込まれたヘルパーのクラスとコメントから答える。
 */
class ThemeHelperInspector
{

    /**
     * 使える
     */
    public const AVAILABLE = 'available';

    /**
     * ヘルパーを読み込めば使える
     */
    public const NEEDS_LOAD = 'needsLoad';

    /**
     * プラグインを有効にすれば使える
     */
    public const NEEDS_PLUGIN = 'needsPlugin';

    /**
     * 存在しない
     */
    public const MISSING = 'missing';

    /**
     * 受け取れるかどうかを、実行しないと判定できない
     */
    public const UNKNOWN = 'unknown';

    /**
     * 返すコメントの最大文字数
     */
    private const MAX_DOC_LENGTH = 2000;

    /**
     * 似た名前を返す最大の件数
     */
    private const MAX_SUGGESTIONS = 5;

    /**
     * 画面の種類ごとのビュー
     *
     * @var array<string, \Cake\View\View>
     */
    private array $views = [];

    /**
     * ビューが最初から読み込んでいるヘルパー
     *
     * ヘルパーは、ほかのヘルパーから使われたときにも読み込まれるため、ビューを作った時点で控える。
     *
     * @var array<string, array<string>>
     */
    private array $loaded = [];

    /**
     * BcBaser に追加されたメソッド
     *
     * @var array<string, array{Helper, string, string}>|null
     */
    private ?array $delegates = null;

    /**
     * コンストラクタ
     *
     * @param string $theme テーマ名
     */
    public function __construct(private string $theme)
    {
    }

    /**
     * 「BcBaser.widgetArea」のような書き方を、ヘルパー名とメソッド名に分ける
     *
     * テンプレートに書いた「$this->BcBaser->widgetArea()」の形も受け付ける。
     *
     * @param string $name 名前
     * @return array{string, string|null}|null 読み取れない場合は null
     */
    public static function parseName(string $name): ?array
    {
        if (!preg_match('/\A(?:\$this->)?([A-Za-z]\w*)(?:(?:->|::|\.)([A-Za-z_]\w*))?(?:\(.*\))?;?\z/s', trim($name), $matches)) return null;
        return [$matches[1], $matches[2] ?? null];
    }

    /**
     * ヘルパー、またはそのメソッドを調べる
     *
     * @param string $helperName ヘルパー名（例: BcBaser）
     * @param string|null $method メソッド名
     * @param string|null $viewClass 画面の種類ごとのビュー（省略時は、どの画面にも共通のビュー）
     * @return array
     */
    public function inspect(string $helperName, ?string $method = null, ?string $viewClass = null): array
    {
        return $this->inTheme(fn() => ['name' => $helperName . ($method === null? '' : '.' . $method)]
            + $this->inspectInTheme($helperName, $method, $viewClass));
    }

    /**
     * テーマを適用した状態で、ヘルパー、またはそのメソッドを調べる
     *
     * @param string $helperName ヘルパー名
     * @param string|null $method メソッド名
     * @param string|null $viewClass 画面の種類ごとのビュー
     * @return array
     */
    private function inspectInTheme(string $helperName, ?string $method, ?string $viewClass): array
    {
        $helper = $this->getHelper($helperName, $viewClass);
        if (!$helper) return $this->inspectUnloaded($helperName, $method);
        if ($method === null) {
            return [
                'status' => self::AVAILABLE,
                'plugin' => $this->getProvider($helper::class),
                'class' => $helper::class,
                'doc' => $this->getDoc(new \ReflectionClass($helper)),
                'methods' => array_keys($this->getMethods($helper)),
            ];
        }

        $target = $this->getMethods($helper)[$method] ?? null;
        if ($target) return ['status' => self::AVAILABLE] + $this->describe(...$target);

        if (!$helper instanceof BcBaserHelper && method_exists($helper, '__call')) {
            return [
                'status' => self::UNKNOWN,
                'message' => sprintf('%s は、定義していない名前も受け付けることがあるヘルパーのため、使えるかどうかを判定できません。画面を表示して確かめてください。', $helperName),
            ];
        }
        if ($helper instanceof BcBaserHelper) {
            $plugin = $this->findDisabledPluginOfMethod($method);
            if ($plugin) {
                return [
                    'status' => self::NEEDS_PLUGIN,
                    'plugin' => $plugin,
                    'message' => sprintf('%s が有効になっていないため、呼び出してもエラーにならず、何も表示されません。', $plugin),
                ];
            }
        }
        return [
            'status' => self::MISSING,
            'message' => $helper instanceof BcBaserHelper
                ? 'このメソッドはありません。呼び出してもエラーにならず、何も表示されません。'
                : 'このメソッドはありません。呼び出すとエラーになります。',
            'suggestions' => $this->suggest($helperName, $method, array_keys($this->getMethods($helper))),
        ];
    }

    /**
     * どの画面でも使えるメソッドを、名前と説明から探す
     *
     * @param string $keyword 言葉
     * @return array<array{name: string, plugin: string|null, summary: string}>
     */
    public function search(string $keyword): array
    {
        return $this->inTheme(fn() => $this->searchInTheme($keyword));
    }

    /**
     * テーマを適用した状態で、メソッドを探す
     *
     * @param string $keyword 言葉
     * @return array
     */
    private function searchInTheme(string $keyword): array
    {
        $found = [];
        $view = $this->getView();
        foreach($this->loaded[$view::class] as $helperName) {
            foreach($this->getMethods($view->helpers()->get($helperName)) as $method => [$helper, $target]) {
                // 別のクラスへ渡されるメソッドは、定義を読めない
                $doc = !method_exists($helper, $target)? '' : $this->getDoc(new \ReflectionMethod($helper, $target));
                // 引数の説明まで含めると関係の薄いものが並ぶため、メソッド自身の説明だけを対象にする
                $description = trim(explode("\n@", "\n" . $doc)[0]);
                if (mb_stripos($method, $keyword) === false && mb_stripos($description, $keyword) === false) continue;
                $found[] = [
                    'name' => $helperName . '.' . $method,
                    'plugin' => $this->getProvider($helper::class),
                    'summary' => strtok($description, "\n") ?: '',
                ];
            }
        }
        return $found;
    }

    /**
     * エレメントを、テーマのテンプレートから呼び出せるかどうかを判定する
     *
     * どの画面から呼び出されるのかが分からない場合は、いずれかの画面で見つかればよいものとする。
     *
     * @param string $name エレメント名
     * @param string|null $viewClass 画面の種類ごとのビュー
     * @return bool
     */
    public function elementExists(string $name, ?string $viewClass = null): bool
    {
        return $this->inTheme(function() use ($name, $viewClass) {
            $view = $this->getView($viewClass);
            if ($view->elementExists($name)) return true;
            if ($viewClass !== null || str_contains($name, '.')) return false;
            foreach(Plugin::loaded() as $plugin) {
                if ($view->elementExists($plugin . '.' . $name)) return true;
            }
            return false;
        });
    }

    /**
     * ほかのヘルパーが使うために、読み込まれることのあるヘルパーかどうかを判定する
     *
     * @param string $name ヘルパー名
     * @param string|null $viewClass 画面の種類ごとのビュー
     * @return bool
     */
    public function isDependency(string $name, ?string $viewClass = null): bool
    {
        return $this->inTheme(function() use ($name, $viewClass) {
            $view = $this->getView($viewClass);
            foreach($this->loaded[$view::class] as $loaded) {
                $helpers = (new \ReflectionProperty($view->helpers()->get($loaded), 'helpers'))->getValue($view->helpers()->get($loaded));
                foreach($helpers as $key => $helper) {
                    if (pluginSplit(is_string($key)? $key : $helper)[1] === $name) return true;
                }
            }
            return false;
        });
    }

    /**
     * 画面の種類ごとのビューのクラスを取得する
     *
     * 例えば「Blog」のテンプレートは、BcBlog の BlogFrontAppView で表示される。
     *
     * @param string|null $plugin プラグイン名（省略時は、有効なプラグインから探す）
     * @param string|null $directory テンプレートの templates 直下のフォルダ名（省略時は、プラグインの最初のビュー）
     * @return string|null 専用のビューがない場合は null
     */
    public static function getViewClass(?string $plugin, ?string $directory = null): ?string
    {
        foreach($plugin === null? Plugin::loaded() : [$plugin] as $name) {
            if (!Plugin::isLoaded($name)) continue;
            foreach(glob(Plugin::classPath($name) . 'View' . DS . ($directory ?? '*') . 'FrontAppView.php') ?: [] as $file) {
                $class = str_replace('/', '\\', $name) . '\\View\\' . basename($file, '.php');
                if ($class !== BcFrontAppView::class && class_exists($class) && is_subclass_of($class, View::class)) return $class;
            }
        }
        return null;
    }

    /**
     * 有効になっていないプラグインを取得する
     *
     * @return array<string, string> プラグイン名をキーとしたパス
     */
    public static function getDisabledPlugins(): array
    {
        $plugins = [];
        foreach([...App::path('plugins'), ROOT . DS . 'vendor' . DS . 'baserproject' . DS] as $path) {
            foreach(glob($path . '*', GLOB_ONLYDIR) ?: [] as $directory) {
                $name = Inflector::camelize(basename($directory), '-');
                if (!Plugin::isLoaded($name) && !isset($plugins[$name]) && file_exists($directory . DS . 'config.php')) {
                    $plugins[$name] = $directory . DS;
                }
            }
        }
        return $plugins;
    }

    /**
     * ビューに読み込まれていないヘルパーを調べる
     *
     * @param string $helperName ヘルパー名
     * @param string|null $method メソッド名
     * @return array
     */
    private function inspectUnloaded(string $helperName, ?string $method): array
    {
        foreach(Plugin::loaded() as $plugin) {
            $class = App::className($plugin . '.' . $helperName, 'View/Helper', 'Helper');
            if (!$class) continue;
            $result = [
                'status' => self::NEEDS_LOAD,
                'plugin' => $plugin,
                'class' => $class,
                'load' => sprintf("\$this->loadHelper('%s.%s')", $plugin, $helperName),
                'message' => 'どの画面でも読み込まれているヘルパーではありません。読み込まれていない画面で使うと、エラーになります。',
            ];
            if ($method === null) return $result;
            if (!is_callable([$class, $method]) && !method_exists($class, $method)) {
                $methods = array_map(fn($method) => $method->getName(), (new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC));
                return [
                    'status' => self::MISSING,
                    'message' => sprintf('%s に、このメソッドはありません。', $class),
                    'suggestions' => $this->suggest($helperName, $method, $methods),
                ];
            }
            return $result + $this->describeMethod(new \ReflectionMethod($class, $method));
        }
        foreach(self::getDisabledPlugins() as $plugin => $path) {
            if (!file_exists($path . 'src' . DS . 'View' . DS . 'Helper' . DS . $helperName . 'Helper.php')) continue;
            return [
                'status' => self::NEEDS_PLUGIN,
                'plugin' => $plugin,
                'message' => sprintf('%s が有効になっていないため、使えません。', $plugin),
            ];
        }
        return [
            'status' => self::MISSING,
            'message' => 'このヘルパーはありません。',
            'suggestions' => $this->suggest('', $helperName, $this->loaded[$this->getView()::class]),
        ];
    }

    /**
     * ヘルパーを取得する
     *
     * @param string $name ヘルパー名
     * @param string|null $viewClass 画面の種類ごとのビュー
     * @return \Cake\View\Helper|null
     */
    private function getHelper(string $name, ?string $viewClass = null): ?Helper
    {
        $view = $this->getView($viewClass);
        // CakePHP のヘルパーは、読み込んでいなくても使える
        if (!in_array($name, $this->loaded[$view::class], true) && !App::className($name, 'View/Helper', 'Helper')) return null;
        try {
            return $view->{$name};
        } catch (MissingHelperException) {
            return null;
        }
    }

    /**
     * 画面を表示するときと同じビューを取得する
     *
     * @param string|null $viewClass 画面の種類ごとのビュー
     * @return \Cake\View\View
     */
    private function getView(?string $viewClass = null): View
    {
        $viewClass ??= BcFrontAppView::class;
        if (!isset($this->views[$viewClass])) {
            /** @var \Cake\View\View $view */
            $view = new $viewClass(Router::getRequest());
            $view->setTheme($this->theme);
            // プラグインの画面では、プラグインのテンプレートも使われる
            if ($viewClass !== BcFrontAppView::class) $view->setPlugin($this->getProvider($viewClass));
            $view->loadHelpers();
            $this->loaded[$viewClass] = $view->helpers()->loaded();
            $this->views[$viewClass] = $view;
        }
        return $this->views[$viewClass];
    }

    /**
     * テーマを適用したサイトを表示しているものとして、処理を実行する
     *
     * 本体は、テーマを現在のリクエストのサイトから判定する。
     * サイトに適用していないテーマはプラグインとして読み込まれていないため、処理の間だけ読み込む。
     *
     * @param callable $callback 処理
     * @return mixed
     */
    private function inTheme(callable $callback): mixed
    {
        $current = Router::getRequest();
        $site = clone TableRegistry::getTableLocator()->get('BaserCore.Sites')->getRootMain();
        $site->theme = $this->theme;
        $request = ($current ?? new ServerRequest())
            ->withParam('prefix', null)
            ->withAttribute('currentSite', $site);
        $plugins = Plugin::getCollection();
        $isLoaded = $plugins->has($this->theme);
        Router::setRequest($request);
        try {
            if (!$isLoaded && BcUtil::includePluginClass($this->theme)) $plugins->add($plugins->create($this->theme));
            return $callback();
        } finally {
            if (!$isLoaded) $plugins->remove($this->theme);
            if ($current) Router::setRequest($current);
        }
    }

    /**
     * テンプレートから呼び出せるメソッドを取得する
     *
     * @param \Cake\View\Helper $helper ヘルパー
     * @return array<string, array{\Cake\View\Helper, string}> メソッド名をキーとした、処理をするヘルパーとメソッド名
     */
    private function getMethods(Helper $helper): array
    {
        $methods = [];
        foreach((new \ReflectionClass($helper))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            // CakePHP がヘルパー自身のために使うメソッドは、テンプレートから呼び出さない
            if ($method->isStatic() || str_starts_with($method->getName(), '_')) continue;
            if (in_array($method->getDeclaringClass()->getName(), [Helper::class], true)) continue;
            if (in_array($method->getName(), ['initialize', 'implementedEvents'], true)) continue;
            $methods[$method->getName()] = [$helper, $method->getName()];
        }
        if ($helper instanceof BcBaserHelper) $methods += $this->getDelegates($helper);
        ksort($methods);
        return $methods;
    }

    /**
     * プラグインが BcBaser に追加したメソッドを取得する
     *
     * @param \BaserCore\View\Helper\BcBaserHelper $bcBaser
     * @return array<string, array{\Cake\View\Helper, string}>
     * @see \BaserCore\View\Helper\BcBaserHelper::__call()
     */
    private function getDelegates(BcBaserHelper $bcBaser): array
    {
        if ($this->delegates !== null) return $this->delegates;
        $this->delegates = [];
        $plugins = array_map(fn($plugin) => Inflector::camelize($plugin->name), BcUtil::getEnablePlugins());
        foreach([...$plugins, 'BaserCore'] as $plugin) {
            $pluginBaser = $bcBaser->getPluginBaser($plugin);
            if (!$pluginBaser) continue;
            foreach($pluginBaser->methods() as $name => $target) {
                if (!isset($target[0], $target[1]) || isset($this->delegates[$name])) continue;
                $helper = $pluginBaser->{$target[0]};
                if ($helper && is_callable([$helper, $target[1]])) $this->delegates[$name] = [$helper, $target[1]];
            }
        }
        return $this->delegates;
    }

    /**
     * メソッドの内容を取得する
     *
     * @param \Cake\View\Helper $helper 処理をするヘルパー
     * @param string $method メソッド名
     * @return array
     */
    private function describe(Helper $helper, string $method): array
    {
        $result = ['plugin' => $this->getProvider($helper::class), 'class' => $helper::class];
        // 別のクラスへ渡されるメソッドは、定義を読めない
        if (!method_exists($helper, $method)) return $result + ['signature' => $method . '(...)', 'doc' => ''];
        return $result + $this->describeMethod(new \ReflectionMethod($helper, $method));
    }

    /**
     * 引数と説明を取得する
     *
     * @param \ReflectionMethod $method メソッド
     * @return array{signature: string, doc: string}
     */
    private function describeMethod(\ReflectionMethod $method): array
    {
        $params = [];
        foreach($method->getParameters() as $param) {
            $text = ($param->hasType()? $param->getType() . ' ' : '') . ($param->isVariadic()? '...' : '') . '$' . $param->getName();
            if ($param->isDefaultValueAvailable()) {
                $value = $param->getDefaultValue();
                $default = $param->isDefaultValueConstant()
                    ? $param->getDefaultValueConstantName()
                    : ($value === null? 'null' : (is_scalar($value)? var_export($value, true) : json_encode($value, JSON_UNESCAPED_UNICODE)));
                $text .= ' = ' . $default;
            }
            $params[] = $text;
        }
        return [
            'signature' => $method->getName() . '(' . implode(', ', $params) . ')' . ($method->hasReturnType()? ': ' . $method->getReturnType() : ''),
            'doc' => $this->getDoc($method),
        ];
    }

    /**
     * コメントを、読みやすい文章にする
     *
     * @param \ReflectionClass|\ReflectionMethod $reflection
     * @return string
     */
    private function getDoc(\ReflectionClass|\ReflectionMethod $reflection): string
    {
        $doc = preg_replace(['/\A\s*\/\*\*|\*\/\s*\z/', '/^[ \t]*\*[ ]?/m'], '', (string)$reflection->getDocComment());
        // 開発の進み具合を表す印は、使う人には関係がない
        $doc = preg_replace('/^@(checked|noTodo|unitTest|doc|note|todo|property|method|package|access)\b.*\R?/mi', '', $doc);
        return mb_strimwidth(trim($doc), 0, self::MAX_DOC_LENGTH, '…');
    }

    /**
     * クラスを提供しているプラグインの名前を取得する
     *
     * @param string $class クラス名
     * @return string|null CakePHP のクラスの場合は null
     */
    private function getProvider(string $class): ?string
    {
        $plugin = strtok($class, '\\');
        return Plugin::isLoaded($plugin)? $plugin : null;
    }

    /**
     * BcBaser のメソッドを提供する、有効になっていないプラグインを探す
     *
     * クラスを読み込めないため、対応表の書き方から判定する。
     *
     * @param string $method メソッド名
     * @return string|null
     */
    private function findDisabledPluginOfMethod(string $method): ?string
    {
        foreach(self::getDisabledPlugins() as $plugin => $path) {
            $file = $path . 'src' . DS . 'View' . DS . 'Helper' . DS . $plugin . 'BaserHelper.php';
            if (!file_exists($file)) continue;
            if (preg_match('/[\'"]' . preg_quote($method, '/') . '[\'"]\s*=>\s*\[/', (string)file_get_contents($file))) return $plugin;
        }
        return null;
    }

    /**
     * 似た名前を探す
     *
     * @param string $prefix 返す名前の前に付けるヘルパー名
     * @param string $name 探している名前
     * @param array<string> $candidates 候補
     * @return array<string>
     */
    private function suggest(string $prefix, string $name, array $candidates): array
    {
        $scores = [];
        $name = strtolower($name);
        foreach($candidates as $candidate) {
            $lower = strtolower($candidate);
            $distance = levenshtein($name, $lower);
            $contains = str_contains($lower, $name) || str_contains($name, $lower);
            if ($contains || $distance <= max(2, (int)(strlen($name) / 3))) $scores[$candidate] = $distance;
        }
        asort($scores);
        return array_map(
            fn($candidate) => ($prefix === ''? '' : $prefix . '.') . $candidate,
            array_slice(array_keys($scores), 0, self::MAX_SUGGESTIONS)
        );
    }

}
