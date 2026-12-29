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
use Cake\Core\Plugin;
use Cake\Routing\Router;
use Cake\Utility\Inflector;

/**
 * 公開ページを表示して、画面の裏側で起きていることを調べる
 */
class PageDiagnoser
{

    /**
     * 返す警告の最大の件数
     */
    private const MAX_ERRORS = 50;

    /**
     * 返す文章の最大文字数
     */
    private const MAX_TEXT_LENGTH = 1000;

    /**
     * 返す HTML の最大文字数
     */
    private const MAX_HTML_LENGTH = 100000;

    /**
     * 警告の種類
     */
    private const ERROR_LEVELS = [
        E_WARNING => 'warning',
        E_USER_WARNING => 'warning',
        E_NOTICE => 'notice',
        E_USER_NOTICE => 'notice',
        E_DEPRECATED => 'deprecated',
        E_USER_DEPRECATED => 'deprecated',
    ];

    /**
     * 読み込まれているプラグイン（テーマを含む）のパス
     *
     * @var array<string, string>
     */
    private array $paths = [];

    /**
     * 公開ページを調べる
     *
     * @param string $url サイト内の URL（設置フォルダを含まない）
     * @param bool $debug デバッグモードで表示するかどうか
     * @param bool $includeHtml 表示した HTML を返すかどうか
     * @return array
     */
    public function diagnose(string $url, bool $debug, bool $includeHtml = false): array
    {
        $runner = new FrontPageRunner();
        $response = $runner->run($url, $debug);
        foreach(Plugin::loaded() as $plugin) $this->paths[$plugin] = Plugin::path($plugin);
        foreach($runner->themes as $theme) $this->paths[$theme] = (string)BcUtil::getPluginPath($theme);
        $html = (string)$response->getBody();
        $isHtml = str_contains($response->getHeaderLine('Content-Type'), 'html') && $html !== '';

        $result = ['url' => $url, 'status' => $response->getStatusCode(), 'debug' => $debug];
        if ($response->getHeaderLine('Location') !== '') $result['redirectTo'] = $response->getHeaderLine('Location');
        $result['exception'] = $runner->exception? [
            'class' => $runner->exception::class,
            'message' => mb_strimwidth($runner->exception->getMessage(), 0, self::MAX_TEXT_LENGTH, '…'),
            'file' => $this->shortenPath($runner->exception->getFile()) . ':' . $runner->exception->getLine(),
        ] : null;
        $result['phpErrors'] = $this->getErrors($runner->errors);
        $result += $this->getRouteInfo($runner, $url);
        $result['templates'] = $this->getTemplates($runner->templates);
        if ($isHtml) $result += $this->parseHtml($html);
        if (trim($runner->output) !== '') {
            $result['strayOutput'] = mb_strimwidth($runner->output, 0, self::MAX_TEXT_LENGTH, '…');
        }
        if ($includeHtml) {
            $result['html'] = mb_substr($html, 0, self::MAX_HTML_LENGTH);
            $result['htmlTruncated'] = mb_strlen($html) > self::MAX_HTML_LENGTH;
        }
        return $result;
    }

    /**
     * 警告を、同じものをまとめて取得する
     *
     * @param array $errors 警告
     * @return array
     */
    private function getErrors(array $errors): array
    {
        $result = [];
        foreach($errors as $error) {
            $place = $this->shortenPath($error['file']) . ':' . $error['line'];
            $key = $place . $error['message'];
            $result[$key] ??= [
                'level' => self::ERROR_LEVELS[$error['code']] ?? 'error',
                'message' => mb_strimwidth(str_replace(ROOT . DS, '', $error['message']), 0, self::MAX_TEXT_LENGTH, '…'),
                'file' => $place,
                'count' => 0,
            ];
            $result[$key]['count']++;
        }
        return array_slice(array_values($result), 0, self::MAX_ERRORS);
    }

    /**
     * 画面を担当する処理と、現在のコンテンツを取得する
     *
     * @param \BcMcp\Lib\FrontPageRunner $runner
     * @param string $url サイト内の URL
     * @return array
     */
    private function getRouteInfo(FrontPageRunner $runner, string $url): array
    {
        $request = $runner->request;
        if (!$request) return [];
        $content = $request->getAttribute('currentContent');
        $site = $request->getAttribute('currentSite');
        $result = [
            'route' => array_filter([
                'plugin' => $request->getParam('plugin'),
                'controller' => $request->getParam('controller'),
                'action' => $request->getParam('action'),
            ]),
            'theme' => $site? ($site->theme ?: BcUtil::getRootTheme()) : null,
            'currentContent' => $content? [
                'id' => $content->id,
                'type' => $content->type,
                'title' => $content->title,
                'url' => $content->url,
                'layoutTemplate' => $content->layout_template,
            ] : null,
        ];
        // コンテンツ管理にない画面では、BcFrontMiddleware がトップページを現在のコンテンツにする
        $path = trim((string)parse_url($url, PHP_URL_PATH), '/');
        $contentPath = $content? trim(preg_replace('#/index$#', '/', (string)$content->url), '/') : '';
        if ($content && ($content->site_root || str_ends_with((string)$content->url, '/index')) && !in_array($path, [$contentPath, trim($contentPath . '/index', '/')], true)) {
            $reason = $runner->exception? 'エラー画面では' : 'この画面はコンテンツ管理にないため';
            $result['currentContentNote'] = $reason . '、トップページが現在のコンテンツとして扱われています。メニューの現在地やパンくずに、トップページが使われていないか確かめてください。';
        }
        return $result;
    }

    /**
     * 使われたテンプレートを、同じものをまとめて取得する
     *
     * @param array<string> $files パス
     * @return array
     */
    private function getTemplates(array $files): array
    {
        $result = [];
        foreach($files as $file) {
            $path = $this->shortenPath($file);
            $result[$path] ??= ['file' => $path, 'plugin' => $this->getProvider($file), 'count' => 0];
            $result[$path]['count']++;
        }
        return array_values($result);
    }

    /**
     * HTML から、タイトル、見出し、読み込んでいるファイルを取得する
     *
     * @param string $html
     * @return array
     */
    private function parseHtml(string $html): array
    {
        $document = new \DOMDocument();
        $useErrors = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($useErrors);
        $xpath = new \DOMXPath($document);
        $getText = fn($node) => trim(preg_replace('/\s+/u', ' ', $node->textContent));

        $headings = $styles = $scripts = $missing = [];
        foreach($xpath->query('//h1|//h2') as $node) {
            $headings[] = $node->nodeName . ': ' . mb_strimwidth($getText($node), 0, 100, '…');
        }
        foreach($xpath->query('//link[@href]') as $node) {
            $isStyle = in_array('stylesheet', preg_split('/\s+/', strtolower($node->getAttribute('rel'))), true);
            if ($isStyle) $styles[] = $this->getAsset($node->getAttribute('href'));
        }
        foreach($xpath->query('//script[@src]') as $node) $scripts[] = $this->getAsset($node->getAttribute('src'));
        foreach([...$styles, ...$scripts] as $asset) {
            if ($asset['file'] === null && !$asset['external']) $missing[] = $asset['url'];
        }
        foreach($xpath->query('//img[@src]') as $node) {
            $asset = $this->getAsset($node->getAttribute('src'));
            // 画像を出力するプログラムの URL は、ファイルの有無では判定できない
            $isFile = preg_match('/\.(jpe?g|png|gif|webp|svg|ico)\z/i', (string)parse_url($asset['url'], PHP_URL_PATH));
            if ($isFile && $asset['file'] === null && !$asset['external']) $missing[] = $asset['url'];
        }
        $title = $xpath->query('//head/title')->item(0);
        return [
            'title' => $title? $getText($title) : null,
            'headings' => $headings,
            'styles' => $styles,
            'scripts' => $scripts,
            'missingFiles' => array_values(array_unique($missing)),
        ];
    }

    /**
     * URL から、読み込まれるファイルを調べる
     *
     * @param string $url
     * @return array{url: string, file: string|null, plugin: string|null, external: bool}
     */
    private function getAsset(string $url): array
    {
        $result = ['url' => $url, 'file' => null, 'plugin' => null, 'external' => false];
        $parts = parse_url($url);
        $request = Router::getRequest();
        if (!$parts || str_starts_with($url, 'data:')
            || (isset($parts['host']) && $parts['host'] !== parse_url('//' . $request?->host(), PHP_URL_HOST))) {
            return ['external' => true] + $result;
        }
        $path = rawurldecode($parts['path'] ?? '');
        $base = (string)$request?->getAttribute('base');
        if ($base !== '' && str_starts_with($path, $base . '/')) $path = substr($path, strlen($base));
        $path = ltrim($path, '/');
        if (str_contains($path, '..')) return $result;

        // Web サーバーは、公開フォルダにあるファイルを優先し、なければプラグインの webroot から返す
        $file = WWW_ROOT . $path;
        if (!is_file($file)) {
            $segments = explode('/', $path, 2);
            $plugin = Inflector::camelize($segments[0]);
            if (!isset($segments[1]) || !isset($this->paths[$plugin])) return $result;
            $file = $this->paths[$plugin] . 'webroot' . DS . $segments[1];
            if (!is_file($file)) return $result;
        }
        return ['file' => $this->shortenPath($file), 'plugin' => $this->getProvider($file)] + $result;
    }

    /**
     * ファイルを提供しているプラグイン（テーマを含む）を取得する
     *
     * @param string $file ファイルのパス
     * @return string|null
     */
    private function getProvider(string $file): ?string
    {
        $file = realpath($file) ?: $file;
        foreach($this->paths as $plugin => $path) {
            $path = realpath($path);
            if ($path && str_starts_with($file, $path . DS)) return $plugin;
        }
        return null;
    }

    /**
     * baserCMS を設置した場所からのパスにする
     *
     * @param string $path パス
     * @return string
     */
    private function shortenPath(string $path): string
    {
        return str_replace(DS, '/', str_starts_with($path, ROOT . DS)? substr($path, strlen(ROOT . DS)) : $path);
    }

}
