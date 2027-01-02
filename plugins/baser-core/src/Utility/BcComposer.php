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

namespace BaserCore\Utility;

use Cake\Core\Configure;
use Exception;
use BaserCore\Annotation\UnitTest;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;

/**
 * BcComposer
 */
class BcComposer
{

    /**
     * composer の要件チェックで無視する PHP 拡張
     *
     * - ext-xdebug: 開発用の依存が要求するため
     * - ext-sodium: BcMcp が使う league/oauth2-server の依存 lcobucci/jwt が要求するが、
     *   baserCMS の JWT は RS256（OpenSSL）のみで Sodium を使わないため。
     *   Sodium 拡張を有効にできないサーバでもインストール・アップデートできるようにする
     *
     * @var string
     */
    private const IGNORE_PLATFORM_REQS = '--ignore-platform-req=ext-xdebug --ignore-platform-req=ext-sodium';

    /**
     * cd コマンド
     *
     * @var string
     */
    public static $cd;

    /**
     * Composer Dir
     *
     * @var string
     */
    public static $composerDir;

    /**
     * 現在のディレクトリ
     *
     * @var string
     */
    public static $currentDir;

    /**
     * export コマンド
     *
     * @var string
     */
    public static $export;

    /**
     * php パス
     *
     * @var string
     */
    public static $php = 'php';

    /**
     * Setup
     *
     * @param string $php
     * @throws Exception
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function setup(string $php = '', $dir = '')
    {
        self::checkEnv();
        $dir = ($dir)? : ROOT . DS;
        if(!preg_match('/\/$/', $dir)) {
            $dir .= '/';
        }
        self::$currentDir = $dir;
        self::$cd = "cd " . escapeshellarg($dir) . ';';
        self::$composerDir = ROOT . DS . 'composer' . DS;
        // Composer は XDG Base Directory 仕様（/etc/xdg の有無や XDG_* 環境変数）により
        // キャッシュディレクトリの位置が .composer/cache か .cache/composer かで変わるため、
        // COMPOSER_CACHE_DIR を明示してキャッシュ位置を固定する
        self::$export = "export HOME=" . self::$composerDir . ";"
            . " export COMPOSER_CACHE_DIR=" . self::$composerDir . ".composer/cache;";
        self::$php = ($php)?: 'php';
        try {
            self::checkComposer();
        } catch (\Throwable $e) {
            throw $e;
        }
    }

    /**
     * Composer がインストールされているかチェックする
     *
     * @throws Exception
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function checkComposer()
    {
        if (!file_exists(self::$composerDir . 'composer.phar')) {
            $result = self::installComposer();
            if (!file_exists(self::$composerDir . 'composer.phar')) {
                throw new Exception(__d('baser_core', 'composer がインストールできません。{0}', implode("\n", $result['out'])));
            }
            self::selfUpdate();
        }
    }

    /**
     * 環境チェック
     *
     * @throws Exception
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function checkEnv()
    {
        $error = [];
        if (!is_writable(ROOT . DS . 'composer')) {
            $error[] = __d('baser_core', '/composer に書き込み権限がありません。書き込み権限を与えてください。');
        }
        if (!is_writable(ROOT . DS . 'vendor')) {
            $error[] = __d('baser_core', '/vendor に書き込み権限がありません。書き込み権限を与えてください。');
        }
        if (!is_writable(ROOT . DS . 'config')) {
            $error[] = __d('baser_core', '/config に書き込み権限がありません。書き込み権限を与えてください。');
        }
        if (!is_writable(ROOT . DS . 'tmp')) {
            $error[] = __d('baser_core', '/tmp に書き込み権限がありません。書き込み権限を与えてください。');
        }
        if (!is_writable(ROOT . DS . 'logs')) {
            $error = __d('baser_core', '/logs に書き込み権限がありません。書き込み権限を与えてください。');
        }
        if ($error) {
            throw new Exception(implode('\n', $error));
        }
    }

    /**
     * Composer のインストール
     *
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function installComposer()
    {
        // curl と php 双方の標準エラーを exec に捕捉させるため、パイプライン全体をサブシェルで囲んで 2>&1 する
        $command = 'cd ' . escapeshellarg(self::$composerDir) . '; ( ' . self::$export . ' curl -sS https://getcomposer.org/installer | ' . escapeshellarg(self::$php) . ' ) 2>&1';
        exec($command, $out, $code);
        return [
            'out' => $out,
            'code' => $code
        ];
    }

    /**
     * composer require 実行
     *
     * @param string $package
     * @param string $version
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function require(string $package, string $version)
    {
        if(strpos($package, '/') === false) {
            $package = 'baserproject/' . $package;
        }
        return self::execCommand("require " . escapeshellarg("{$package}:{$version}") . " --with-all-dependencies " . self::IGNORE_PLATFORM_REQS);
    }

    /**
     * composer update 実行
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function update()
    {
        return self::execCommand('update --with-all-dependencies ' . self::IGNORE_PLATFORM_REQS);
    }

    /**
     * composer.lock だけを更新する
     *
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function updateLock()
    {
        return self::execCommand('update --with-all-dependencies --no-install --no-scripts ' . self::IGNORE_PLATFORM_REQS);
    }

    /**
     * 指定したパッケージだけを update する
     *
     * composer.lock にあるその他のパッケージは、バージョンを変えない
     *
     * @param array $packages
     * @param bool $install false の場合は composer.lock だけを更新する
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function updatePackages(array $packages, bool $install = true)
    {
        return self::execCommand('update ' . implode(' ', array_map('escapeshellarg', $packages)) . ($install ? ' ' : ' --no-install --no-scripts ') . self::IGNORE_PLATFORM_REQS);
    }

    /**
     * composer install 実行
     *
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function install()
    {
        return self::execCommand('install ' . self::IGNORE_PLATFORM_REQS);
    }

    /**
     * composer self-update 実行
     *
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function selfUpdate()
    {
        return self::execCommand('self-update');
    }

    /**
     * キャッシュをクリアする
     * @return array
     */
    public static function clearCache()
    {
        return self::execCommand('clear-cache');
    }

    /**
     * コマンド実行
     *
     * @param string $command
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function execCommand(string $command)
    {
        $command = self::createCommand($command);
        exec($command, $out, $code);
        return [
            'out' => $out,
            'code' => $code
        ];
    }

    /**
     * コマンド作成
     *
     * @param string $command
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function createCommand(string $command)
    {
        return self::$cd . ' ' . self::$export . ' echo y | ' . escapeshellarg(self::$php) . ' ' . escapeshellarg(self::$composerDir . 'composer.phar') . ' ' . $command . ' 2>&1';
    }

    /**
     * 配布用に composer.json をセットアップする
     * @param string $version
     * @return array
     * @noTodo
     * @checked
     * @unitTest
     */
    public static function setupComposerForDistribution(string $version)
    {
        self::deleteReplace();
        self::relaxFrameworkConstraints();
        $result = self::require('baser-core', $version);
        (new BcFolder(self::$currentDir . 'vendor'))->delete();
        mkdir(self::$currentDir . 'vendor');
        (new BcFile(self::$currentDir . 'vendor' . DS . '.gitkeep'))->create();
        return $result;
    }

    /**
     * changeMinimumStabilityToDev
     *
     * @return void
     * @checked
     * @noTodo
     */
    public static function changeMinimumStabilityToDev()
    {
        $file = new BcFile(self::$currentDir . 'composer.json');
        $json = $file->read();

        if(strpos($json, '"minimum-stability"') !== false) {
            $json = preg_replace('/"minimum-stability"\s*:\s*".+?"/', '"minimum-stability": "dev"', $json);
        } else {
            $json = preg_replace('/"require"\s*:\s*{/', '"minimum-stability": "dev",' . "\n" . '    "require": {', $json);
        }
        if(strpos($json, '"prefer-stable"') !== false) {
            $json = preg_replace('/"prefer-stable"\s*:\s*[a-zA-Z]+/', '"prefer-stable": true', $json);
        } else {
            $json = preg_replace('/"require"\s*:\s*{/', '"prefer-stable": true,' . "\n" . '    "require": {', $json);
        }

        $file->write($json);
    }

    /**
     * replace を削除する
     * @return void
     */
    public static function deleteReplace()
    {
        $file = new BcFile(self::$currentDir . 'composer.json');
        $json = $file->read();
        $data = json_decode($json, true);
        if(isset($data['replace'])) {
            unset($data['replace']);
        }
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $file->write($json);
    }

    /**
     * baser-core が自身の composer.json で依存管理しているフレームワーク系パッケージについて、
     * ルート composer.json 側の重複した明示pinを削除し、baser-core側の制約を優先させる
     *
     * 配布パッケージのルート composer.json は cakephp/cakephp 等、本来 baser-core の間接依存に
     * すぎないパッケージを明示的に重複してrequireしている。この重複pinが古いバージョンのまま
     * 残っていると、baser-core を新しいバージョンへ require する際、要求されるフレームワーク
     * バージョンと衝突して失敗するため、require実行前に呼び出す。
     *
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function relaxFrameworkConstraints()
    {
        $candidates = [
            self::$currentDir . 'vendor' . DS . 'baserproject' . DS . 'baser-core' . DS . 'composer.json',
            self::$currentDir . 'plugins' . DS . 'baser-core' . DS . 'composer.json',
        ];
        $baserCoreComposerJson = null;
        foreach($candidates as $candidate) {
            if (file_exists($candidate)) {
                $baserCoreComposerJson = $candidate;
                break;
            }
        }
        if (!$baserCoreComposerJson) return;

        $baserCoreData = json_decode((new BcFile($baserCoreComposerJson))->read(), true);

        $file = new BcFile(self::$currentDir . 'composer.json');
        $data = json_decode($file->read(), true);

        // composer require は --with-all-dependencies でも require-dev の解決を無視しないため、
        // require と同様に require-dev 側の重複pinも対象にする
        foreach(['require', 'require-dev'] as $section) {
            if (empty($data[$section]) || empty($baserCoreData[$section])) continue;
            foreach(array_keys($baserCoreData[$section]) as $package) {
                if (strpos($package, '/') === false) continue;
                if (strpos($package, 'baserproject/') === 0) continue;
                unset($data[$section][$package]);
            }
        }

        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $file->write($json);
    }

    /**
     * パッケージを選ぶ基準とする PHP のバージョンを取得する
     *
     * サイトを表示する PHP と、コマンドを実行する PHP が異なるサーバでは、
     * 高い方に合わせるとサイトを表示できなくなるため、低い方を基準とする
     *
     * @param string $webPhp サイトを表示する PHP のバージョン
     * @param string $cliPhp コマンドを実行する PHP のバージョン
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function getTargetPhpVersion(string $webPhp, string $cliPhp = PHP_VERSION): string
    {
        if (!preg_match('/^\d+\.\d+/', $webPhp)) return $cliPhp;
        return version_compare($webPhp, $cliPhp, '<') ? $webPhp : $cliPhp;
    }

    /**
     * composer.json の PHP バージョンの固定を、実行中の PHP に合わせる
     *
     * 配布パッケージの composer.json は config.platform.php が 8.1 に固定されているため、
     * PHP 8.2 以上のサーバでも PHP 8.1 用のパッケージしか選ばれず、アップデートに失敗する。
     * Web と CLI で PHP のバージョンが違うサーバを考慮し、実行中のバージョンではなく 8.2 とする
     *
     * @param int $phpVersionId 実行中の PHP のバージョン（PHP_VERSION_ID の形式）
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function relaxPhpPlatform(int $phpVersionId = PHP_VERSION_ID)
    {
        if ($phpVersionId < 80200) return;
        $file = new BcFile(self::$currentDir . 'composer.json');
        $data = json_decode($file->read(), true);
        $platform = $data['config']['platform']['php'] ?? null;
        if (!is_string($platform) || version_compare($platform, '8.2', '>=')) return;
        $data['config']['platform']['php'] = '8.2';
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $file->write($json);
    }

    /**
     * 基準とする PHP が実行中の PHP より低い場合に、composer.json の PHP バージョンの固定をそれ以下にする
     *
     * 固定がない、または基準より高いと、サイトを表示する PHP で動かないパッケージが選ばれる
     *
     * @param string $php 基準とする PHP のバージョン
     * @param string $cliPhp 実行中の PHP のバージョン
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     * @see getTargetPhpVersion()
     */
    public static function limitPhpPlatform(string $php, string $cliPhp = PHP_VERSION)
    {
        if (version_compare($php, $cliPhp, '>=')) return;
        $file = new BcFile(self::$currentDir . 'composer.json');
        $data = json_decode($file->read(), true);
        $platform = $data['config']['platform']['php'] ?? null;
        if (is_string($platform) && version_compare($platform, $php, '<=')) return;
        $data['config']['platform']['php'] = implode('.', array_slice(explode('.', $php), 0, 2));
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $file->write($json);
    }

    /**
     * PHP 8.1 の場合に、composer のパッケージのブロックを、実行するコマンドの間だけ解除する
     *
     * ブロックの対象になっていないバージョンが PHP 8.2 以上を必要とするパッケージがあり、
     * PHP 8.1 ではブロックしたままだとアップデートできない。
     * PHP を 8.2 以上に上げた後まで解除が残らないよう、composer.json には書き込まない。
     * setup() を実行すると元に戻る
     *
     * @param int $phpVersionId 実行中の PHP のバージョン（PHP_VERSION_ID の形式）
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function skipBlockingForPhp81(int $phpVersionId = PHP_VERSION_ID)
    {
        if ($phpVersionId >= 80200) return;
        self::skipBlocking();
    }

    /**
     * composer のパッケージのブロックを、setup() を再度実行するまでの間だけ解除する
     *
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function skipBlocking()
    {
        self::$export .= ' export COMPOSER_NO_SECURITY_BLOCKING=1;';
    }

    /**
     * 脆弱パッケージの導入を禁止を解除する
     * ユニットテストで過去バージョンのインストールテストがあるため、一時的に解除するのに利用する
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function disableBlockInsecure()
    {
        $file = new BcFile(self::$currentDir . 'composer.json');
        $json = $file->read();
        $data = json_decode($json, true);
        $data['config']['audit']['block-insecure'] = false;
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $file->write($json);
    }

}
