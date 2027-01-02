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
use Psr\Log\LogLevel;

/**
 * BcReleaseLock
 *
 * 配布元で動作を確認したパッケージの一覧（composer.json と composer.lock の組）を扱う。
 *
 * サイトごとにパッケージの組み合わせを選び直すと、PHP や Composer のバージョン、
 * その時点の脆弱性情報によって、baserCMS 側に変更がなくてもアップデートに失敗することがある。
 * リリース時に確認した一覧を土台にすることで、どのサイトでも同じ結果になるようにする。
 *
 * 一覧は PHP のバージョンごとに用意し、次の形式の JSON とする
 * {"version": "x.y.z", "sets": {"8.1": {"json": {...}, "lock": {...}}, "8.2": {...}}}
 */
class BcReleaseLock
{

    /**
     * 一覧の取得を待つ時間（秒）
     */
    private const CLIENT_TIMEOUT = 30;

    /**
     * 一覧を土台に、BcComposer::setup() で指定したディレクトリのパッケージを更新する
     *
     * @param string $version 更新先のバージョン
     * @param string $php パッケージを選ぶ基準とする PHP のバージョン
     * @return bool 一覧を利用できず、更新しなかった場合は false
     * @throws BcException 更新先がサイトの PHP に対応していない場合
     * @see BcComposer::getTargetPhpVersion()
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function update(string $version, string $php = PHP_VERSION): bool
    {
        $release = self::fetch($version);
        if (!$release) return false;

        $set = self::selectSet($release['sets'], $php);
        if (!$set) {
            throw new BcException(__d('baser_core', 'baserCMS {0} は、PHP {1} に対応していません。PHP のバージョンを上げてください。', $version, $php));
        }

        $dir = BcComposer::$currentDir;
        $json = file_get_contents($dir . 'composer.json');
        $lock = file_get_contents($dir . 'composer.lock');
        $siteJson = json_decode($json, true);
        $siteLock = json_decode($lock, true);
        if (!is_array($siteJson) || !is_array($siteLock)) return false;

        $additions = self::getAdditions($siteJson, $set['json'], $dir . 'vendor' . DS . 'baserproject' . DS);
        $newJson = self::mergeJson($siteJson, $set['json'], $additions);
        $names = array_keys($additions['require'] + $additions['require-dev']);

        // 独自に追加されたパッケージは、いま入っているバージョンのまま引き継ぐ
        self::write($dir . 'composer.json', $newJson);
        self::write($dir . 'composer.lock', self::mergeLock($siteLock, $set['lock'], $names));
        $result = BcComposer::install();
        if ($result['code'] === 0) return true;
        self::log($result['out']);

        // 引き継げない場合は、独自に追加されたパッケージだけを選び直す
        if ($names) {
            self::write($dir . 'composer.json', $newJson);
            self::write($dir . 'composer.lock', $set['lock']);
            $result = BcComposer::updatePackages($names);
            if ($result['code'] === 0) return true;
            self::log($result['out']);
        }

        file_put_contents($dir . 'composer.json', $json);
        file_put_contents($dir . 'composer.lock', $lock);
        return false;
    }

    /**
     * 一覧を取得する
     *
     * @param string $version
     * @return array|null 取得できない場合や、内容が正しくない場合は null
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function fetch(string $version): ?array
    {
        if (!preg_match('/^[0-9]+(\.[0-9]+){2,3}$/', $version)) return null;
        $url = str_replace('{version}', $version, (string)Configure::read('BcApp.coreReleaseLockUrl'));
        if (!$url) return null;
        try {
            if (preg_match('/^https?:\/\//', $url)) {
                $response = (new Client(['redirect' => 5, 'timeout' => self::CLIENT_TIMEOUT]))->get($url);
                $body = $response->isOk() ? $response->getStringBody() : '';
            } else {
                $body = is_file($url) ? file_get_contents($url) : '';
            }
        } catch (\Throwable $e) {
            self::log([$e->getMessage()]);
            return null;
        }
        $release = json_decode($body, true);
        if (!is_array($release) || ($release['version'] ?? null) !== $version || empty($release['sets']) || !is_array($release['sets'])) {
            self::log([__d('baser_core', '{0} から、パッケージの一覧を取得できませんでした。', $url)]);
            return null;
        }
        foreach($release['sets'] as $set) {
            if (empty($set['json']['require']) || empty($set['lock']['packages'])) return null;
        }
        return $release;
    }

    /**
     * 指定した PHP で利用できる一覧のうち、最も新しい PHP 向けのものを選ぶ
     *
     * @param array $sets PHP のバージョンをキーとした一覧
     * @param string $php
     * @return array|null 利用できるものがない場合は null
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function selectSet(array $sets, string $php): ?array
    {
        uksort($sets, fn($a, $b) => version_compare((string)$b, (string)$a));
        foreach($sets as $version => $set) {
            if (version_compare($php, (string)$version, '>=')) return $set;
        }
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
     * サイトの composer.json に、一覧のパッケージの指定を反映する
     *
     * パッケージと PHP のバージョンの指定以外は、サイトの設定を引き継ぐ
     *
     * @param array $siteJson
     * @param array $releaseJson
     * @param array $additions
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function mergeJson(array $siteJson, array $releaseJson, array $additions): array
    {
        foreach(['require', 'require-dev'] as $section) {
            $siteJson[$section] = ($releaseJson[$section] ?? []) + $additions[$section];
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
     * 一覧の composer.lock に、独自に追加されたパッケージとその依存を、いまのバージョンのまま加える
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
        $exists = array_column(array_merge($releaseLock['packages'], $releaseLock['packages-dev'] ?? []), 'name', 'name');
        $installed = [];
        foreach(['packages', 'packages-dev'] as $section) {
            foreach($siteLock[$section] ?? [] as $package) {
                $installed[strtolower($package['name'])] = [$section, $package];
            }
        }
        $queue = array_map('strtolower', $names);
        while($queue) {
            $name = array_shift($queue);
            if (isset($exists[$name]) || !isset($installed[$name])) continue;
            [$section, $package] = $installed[$name];
            $exists[$name] = $name;
            $releaseLock[$section][] = $package;
            if (isset($siteLock['stability-flags'][$name])) {
                $releaseLock['stability-flags'][$name] = $siteLock['stability-flags'][$name];
            }
            $queue = array_merge($queue, array_map('strtolower', array_keys($package['require'] ?? [])));
        }
        return $releaseLock;
    }

    /**
     * リリース時に、PHP のバージョンごとの一覧を作成する
     *
     * 配布用にセットアップ済みの composer.json / composer.lock を元にし、作成後は元の内容に戻す
     *
     * @param string $version
     * @param string $packagePath 配布パッケージのパス
     * @return string 作成したファイルのパス
     * @throws BcException 一覧を作成できない場合
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function create(string $version, string $packagePath): string
    {
        $jsonPath = $packagePath . 'composer.json';
        $lockPath = $packagePath . 'composer.lock';
        $json = file_get_contents($jsonPath);
        $lock = file_get_contents($lockPath);
        $distPhp = json_decode($json, true)['config']['platform']['php'] ?? null;

        $sets = [];
        try {
            foreach(Configure::read('BcApp.coreReleaseLockPhpVersions') as $php) {
                if ($php !== $distPhp) {
                    // 配布パッケージと異なる PHP 向けは、脆弱パッケージのブロックを有効にして選び直す
                    BcComposer::setup('', $packagePath);
                    $data = json_decode($json, true);
                    $data['config']['platform']['php'] = $php;
                    self::write($jsonPath, $data);
                    $result = BcComposer::updateLock();
                    if ($result['code'] !== 0) {
                        throw new BcException(__d('baser_core', 'PHP {0} 向けのパッケージの一覧を作成できませんでした。{1}', $php, implode("\n", $result['out'])));
                    }
                }
                $sets[$php] = [
                    'json' => json_decode(file_get_contents($jsonPath), true),
                    'lock' => json_decode(file_get_contents($lockPath), true),
                ];
                file_put_contents($jsonPath, $json);
                file_put_contents($lockPath, $lock);
            }
        } finally {
            file_put_contents($jsonPath, $json);
            file_put_contents($lockPath, $lock);
        }

        $path = TMP . 'basercms-' . $version . '-lock.json';
        self::write($path, ['version' => $version, 'sets' => $sets]);
        return $path;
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
