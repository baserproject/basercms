<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.4.4
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BaserCore\Utility;

use BaserCore\Annotation\Checked;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\UnitTest;
use BaserCore\Error\BcException;
use Cake\Core\Configure;
use Cake\Http\Client;
use Cake\Log\Log;
use Composer\Semver\Semver;
use Psr\Log\LogLevel;

/**
 * BcReleaseLock
 *
 * 開発レポジトリのタグにある composer.json / composer.lock を、アップデートの土台として使う。
 *
 * サイトごとにパッケージの組み合わせを選び直すと、PHP や Composer のバージョン、
 * その時点の脆弱性情報によって、baserCMS 側に変更がなくてもアップデートに失敗することがある。
 * タグの composer.lock を土台にすることで、どのサイトでも同じ組み合わせになるようにする。
 *
 * タグの composer.lock には、baserCMS のパッケージ（コアとコアプラグイン）は含まれていない。
 * それらだけを Packagist から追加し、そのほかは composer.lock のバージョンに固定する。
 */
class BcReleaseLock
{

    /**
     * PHP 8.2 以上向けの composer.lock
     *
     * composer.lock は PHP 8.1 に固定しているため、修正版が PHP 8.2 以上を必要とする
     * パッケージは古いバージョンになる。PHP 8.2 以上のサイトではこちらを使う。
     * `bin/cake update_lock` で更新する
     */
    public const LOCK_PHP82 = 'composer-8.2.lock';

    /**
     * ファイルの取得を待つ時間（秒）
     */
    private const CLIENT_TIMEOUT = 30;

    /**
     * タグの composer.lock を土台に、BcComposer::setup() で指定したディレクトリのパッケージを更新する
     *
     * @param string $version 更新先のバージョン
     * @param string $php パッケージを選ぶ基準とする PHP のバージョン
     * @return bool タグの composer.lock を利用できず、更新しなかった場合は false
     * @throws BcException 更新先がサイトの PHP に対応していない場合
     * @see BcComposer::getTargetPhpVersion()
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function update(string $version, string $php = PHP_VERSION): bool
    {
        $release = self::fetch($version, $php);
        if (!$release) return false;

        $dir = BcComposer::$currentDir;
        $json = file_get_contents($dir . 'composer.json');
        $lock = file_get_contents($dir . 'composer.lock');
        $siteJson = json_decode($json, true);
        $siteLock = json_decode($lock, true);
        if (!is_array($siteJson) || !is_array($siteLock)) return false;

        $additions = self::getAdditions($siteJson, $release['json'], $dir . 'vendor' . DS . 'baserproject' . DS);
        $names = array_keys($additions['require'] + $additions['require-dev']);
        $newJson = self::mergeJson($siteJson, $release['json'], $version, $additions);

        // 独自に追加されたパッケージは、いま入っているバージョンのまま引き継ぐ
        if (self::resolve($newJson, self::mergeLock($siteLock, $release['lock'], $names), true)) return true;

        // 引き継げないものがある場合は、それだけを選び直す
        if ($names) {
            $keeps = array_values(array_filter($names, function($name) use ($siteJson, $siteLock, $release, $version, $additions) {
                $only = array_map(fn($section) => array_intersect_key($section, [$name => true]), $additions);
                return self::resolve(
                    self::mergeJson($siteJson, $release['json'], $version, $only),
                    self::mergeLock($siteLock, $release['lock'], [$name]),
                    true,
                    false
                );
            }));
            if (count($keeps) < count($names)
                && self::resolve($newJson, self::mergeLock($siteLock, $release['lock'], $keeps), false)) {
                return true;
            }
        }

        file_put_contents($dir . 'composer.json', $json);
        file_put_contents($dir . 'composer.lock', $lock);
        return false;
    }

    /**
     * composer.lock にあるパッケージを固定したまま、ないものだけを追加する
     *
     * @param array $json composer.json の内容
     * @param array $lock composer.lock の内容
     * @param bool $skipBlocking 脆弱パッケージのブロックを解除するかどうか。
     *   追加するものが baserCMS のパッケージだけの場合に解除する。バージョンを指定して更新するため、
     *   ブロックしても他の組み合わせを選べず、更新できなくなるだけになる
     * @param bool $install インストールまで実行するかどうか
     * @return bool
     */
    private static function resolve(array $json, array $lock, bool $skipBlocking, bool $install = true): bool
    {
        self::write(BcComposer::$currentDir . 'composer.json', $json);
        self::write(BcComposer::$currentDir . 'composer.lock', $lock);
        $export = BcComposer::$export;
        if ($skipBlocking) BcComposer::skipBlocking();
        $result = BcComposer::updatePackages(['baserproject/baser-core'], $install);
        BcComposer::$export = $export;
        if ($result['code'] === 0) return true;
        self::log($result['out']);
        return false;
    }

    /**
     * タグの composer.json と、PHP のバージョンに合う composer.lock を取得する
     *
     * @param string $version
     * @param string $php
     * @return array|null `json` と `lock` をキーとした配列。取得できない場合や、内容が正しくない場合は null
     * @throws BcException タグの composer.json が、指定した PHP に対応していない場合
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function fetch(string $version, string $php = PHP_VERSION): ?array
    {
        if (!preg_match('/^[0-9]+(\.[0-9]+){2,3}$/', $version)) return null;
        $json = self::fetchFile($version, 'composer.json');
        if (empty($json['require'])) return null;

        if (!Semver::satisfies($php, $json['require']['php'] ?? '*')) {
            throw new BcException(__d('baser_core', 'baserCMS {0} は、PHP {1} に対応していません。PHP のバージョンを上げてください。', $version, $php));
        }

        $file = 'composer.lock';
        if (version_compare($php, '8.2', '>=') && version_compare($json['config']['platform']['php'] ?? '8.2', '8.2', '<')) {
            $file = self::LOCK_PHP82;
            $json['config']['platform']['php'] = '8.2';
        }
        $lock = self::fetchFile($version, $file);
        if (empty($lock['packages'])) return null;
        // テストなど、開発に使うパッケージは配布しない
        $lock['packages-dev'] = [];
        return ['json' => $json, 'lock' => $lock];
    }

    /**
     * タグのファイルを取得する
     *
     * @param string $version
     * @param string $file
     * @return array|null
     */
    private static function fetchFile(string $version, string $file): ?array
    {
        $url = str_replace(['{version}', '{file}'], [$version, $file], (string)Configure::read('BcApp.coreReleaseFileUrl'));
        if (!$url) return null;
        $message = '';
        try {
            if (preg_match('/^https?:\/\//', $url)) {
                $response = (new Client(['redirect' => 5, 'timeout' => self::CLIENT_TIMEOUT]))->get($url);
                $body = $response->isOk() ? $response->getStringBody() : '';
            } else {
                $body = is_file($url) ? file_get_contents($url) : '';
            }
        } catch (\Throwable $e) {
            $body = '';
            $message = $e->getMessage();
        }
        $data = json_decode($body, true);
        if (is_array($data)) return $data;
        self::log([__d('baser_core', '{0} を取得できませんでした。{1}', $url, $message)]);
        return null;
    }

    /**
     * サイトの composer.json から、独自に追加されたパッケージを取り出す
     *
     * 配布パッケージの composer.json には、コアとコアプラグインの依存が重複して書かれている。
     * インストール済みの baserproject のパッケージが依存するものは、独自の追加とはみなさない
     *
     * @param array $siteJson
     * @param array $releaseJson
     * @param string $corePath vendor/baserproject のパス
     * @return array `require` と `require-dev` をキーとした配列
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function getAdditions(array $siteJson, array $releaseJson, string $corePath): array
    {
        $known = ($releaseJson['require'] ?? []) + ($releaseJson['require-dev'] ?? []);
        foreach(glob($corePath . '*' . DS . 'composer.json') ?: [] as $path) {
            $json = json_decode(file_get_contents($path), true);
            $known += ($json['require'] ?? []) + ($json['require-dev'] ?? []);
        }
        $additions = [];
        foreach(['require', 'require-dev'] as $section) {
            $additions[$section] = array_filter(
                array_diff_key($siteJson[$section] ?? [], $known),
                fn($name) => str_contains($name, '/'),
                ARRAY_FILTER_USE_KEY
            );
        }
        return $additions;
    }

    /**
     * サイトの composer.json に、タグの composer.json の指定を反映する
     *
     * パッケージと PHP のバージョンの指定以外は、サイトの設定を引き継ぐ。
     * タグの composer.json にある個々のパッケージは、コアとコアプラグインの依存と重複しているため含めない
     *
     * @param array $siteJson
     * @param array $releaseJson
     * @param string $version 更新先のバージョン
     * @param array $additions 独自に追加されたパッケージ
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function mergeJson(array $siteJson, array $releaseJson, string $version, array $additions): array
    {
        $release = ['require' => ['baserproject/baser-core' => $version], 'require-dev' => []];
        foreach($release as $section => $packages) {
            // PHP と拡張
            $platforms = array_filter($releaseJson[$section] ?? [], fn($name) => !str_contains($name, '/'), ARRAY_FILTER_USE_KEY);
            $siteJson[$section] = $platforms + $packages + $additions[$section];
            if (!$siteJson[$section]) unset($siteJson[$section]);
        }
        unset($siteJson['config']['platform']['php']);
        if (isset($releaseJson['config']['platform']['php'])) {
            $siteJson['config']['platform']['php'] = $releaseJson['config']['platform']['php'];
        }
        if (empty($siteJson['config']['platform'])) unset($siteJson['config']['platform']);
        return $siteJson;
    }

    /**
     * タグの composer.lock に、独自に追加されたパッケージとその依存を、いまのバージョンのまま加える
     *
     * @param array $siteLock
     * @param array $releaseLock
     * @param array $names 独自に追加されたパッケージ名
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function mergeLock(array $siteLock, array $releaseLock, array $names): array
    {
        $requested = array_map('strtolower', $names);
        $exists = array_column(array_merge($releaseLock['packages'], $releaseLock['packages-dev'] ?? []), 'name', 'name');
        $installed = [];
        $providers = [];
        foreach(['packages', 'packages-dev'] as $section) {
            foreach($siteLock[$section] ?? [] as $package) {
                $name = strtolower($package['name']);
                $installed[$name] = [$section, $package];
                // 別の名前で要求されるもの（psr/log-implementation など）
                foreach(array_keys(($package['provide'] ?? []) + ($package['replace'] ?? [])) as $provided) {
                    $providers[strtolower($provided)][] = $name;
                }
            }
        }
        $queue = array_map('strtolower', $names);
        while($queue) {
            $name = array_shift($queue);
            if (isset($exists[$name])) continue;
            if (!isset($installed[$name])) {
                // タグの composer.lock に提供元があれば、それを使う
                $candidates = $providers[$name] ?? [];
                if (!array_intersect_key(array_flip($candidates), $exists)) $queue = array_merge($queue, $candidates);
                $exists[$name] = $name;
                continue;
            }
            [$section, $package] = $installed[$name];
            $exists[$name] = $name;
            // baserCMS のパッケージは、更新先のバージョンを追加する
            if (str_starts_with($name, 'baserproject/') && !in_array($name, $requested, true)) continue;
            $releaseLock[$section][] = $package;
            if (isset($siteLock['stability-flags'][$name])) {
                $releaseLock['stability-flags'][$name] = $siteLock['stability-flags'][$name];
            }
            $queue = array_merge($queue, array_map('strtolower', array_keys($package['require'] ?? [])));
        }
        return $releaseLock;
    }

    /**
     * 開発レポジトリの composer.lock と、PHP 8.2 以上向けの composer.lock を最新にする
     *
     * @param string $dir 開発レポジトリのパス
     * @return void
     * @throws BcException パッケージの組み合わせを選べない場合。このとき、ファイルは変更しない
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function updateFiles(string $dir = ROOT . DS): void
    {
        $json = json_decode(file_get_contents($dir . 'composer.json'), true);
        $json82 = $json;
        $json82['config']['platform']['php'] = '8.2';
        // PHP 8.2 以上向けはアップデートだけに使うため、開発に使うパッケージは含めない
        unset($json82['require-dev']);

        $locks = [];
        $work = TMP . 'update_lock' . DS;
        try {
            foreach(['composer.lock' => $json, self::LOCK_PHP82 => $json82] as $file => $data) {
                (new BcFolder($work))->create();
                self::write($work . 'composer.json', $data);
                BcComposer::setup('', $work);
                // PHP 8.1 で動くものに、脆弱性のないバージョンがないパッケージがある
                if ($file === 'composer.lock') BcComposer::skipBlockingForPhp81(80100);
                $result = BcComposer::updateLock();
                if ($result['code'] !== 0) {
                    throw new BcException(__d('baser_core', '{0} を更新できませんでした。{1}', $file, implode("\n", $result['out'])));
                }
                $locks[$file] = file_get_contents($work . 'composer.lock');
                (new BcFolder($work))->delete();
            }
        } finally {
            (new BcFolder($work))->delete();
            BcComposer::setup();
        }
        foreach($locks as $file => $lock) {
            file_put_contents($dir . $file, $lock);
        }
    }

    /**
     * JSON ファイルに書き込む
     *
     * @param string $path
     * @param array $data
     * @return void
     */
    private static function write(string $path, array $data): void
    {
        file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * アップデートログに記録する
     *
     * @param array $messages
     * @return void
     */
    private static function log(array $messages): void
    {
        Log::write(LogLevel::WARNING, implode("\n", $messages), 'update');
    }

}
