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
use Cake\Log\Log;
use Cake\ORM\TableRegistry;

/**
 * データベースのみアップデートのキー
 *
 * 管理画面を通らないデータベースのみアップデートの入口（/baser/update）で使うキーを扱う。
 * キーは config/db_update_key.php だけから読む。ファイルの場所は設定では変えられない。
 * ファイルの更新日時から一定時間を過ぎたキー、更新日時が未来のキー、一度使ったキーは無効とする。
 */
class BcDbUpdateKey
{

    /**
     * 有効期限（ファイルの更新日時からの秒数）
     */
    public const LIFETIME = 7200;

    /**
     * 更新日時が未来の場合に許容する秒数（サーバー間の時刻のずれ）
     */
    public const FUTURE_TOLERANCE = 300;

    /**
     * キーの最小文字数
     */
    public const MIN_LENGTH = 32;

    /**
     * 使用済みのキーのハッシュを記録する site_configs の名前
     */
    public const USED_KEYS_NAME = 'db_update_used_keys';

    /**
     * 使用済みのキーのハッシュを残す件数
     */
    public const MAX_USED_KEYS = 50;

    /**
     * キーファイルのパス（テストでのみ差し替える。null の場合は config/db_update_key.php）
     * @var string|null
     */
    protected static ?string $file = null;

    /**
     * キーファイルを削除する処理（テストでのみ差し替える。null の場合は unlink）
     * @var \Closure|null
     */
    protected static ?\Closure $deleter = null;

    /**
     * 使用済みのキーの記録を読む処理（テストでのみ差し替える。null の場合は site_configs から読む）
     * @var \Closure|null
     */
    protected static ?\Closure $usedReader = null;

    /**
     * キーファイルのパスを取得する
     *
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function getFile(): string
    {
        return static::$file ?? CONFIG . 'db_update_key.php';
    }

    /**
     * キーファイルがあるかどうか
     *
     * 有効かどうかは問わない（期限切れ・使用済みでも、ファイルがあれば true）。
     * 管理画面の警告で使うため、DB は読まない。
     *
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function exists(): bool
    {
        return is_file(static::getFile());
    }

    /**
     * 有効なキーを取得する
     *
     * 次のすべてを満たす場合のみキーを返し、満たさない場合は空文字を返す。
     * - ファイルがある
     * - ファイルの更新日時が、有効期限内で、未来（許容範囲を超える）でない
     * - ファイルが前後の空白を除いて 32 文字以上の文字列を返す
     * - 使用済みでない（使用済みの記録を読めない場合も無効とする）
     *
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function get(): string
    {
        $file = static::getFile();
        clearstatcache(true, $file);
        if (!is_file($file)) {
            return '';
        }
        $mtime = filemtime($file);
        if ($mtime === false) {
            return '';
        }
        $now = time();
        if ($mtime <= $now - self::LIFETIME) {
            Log::notice(__d('baser_core', 'データベースのみアップデートのキーファイルは有効期限が切れています。新しいキーでファイルを置き直してください。'));
            return '';
        }
        if ($mtime >= $now + self::FUTURE_TOLERANCE) {
            Log::notice(__d('baser_core', 'データベースのみアップデートのキーファイルの更新日時が未来になっているため、無効にしました。'));
            return '';
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
        try {
            $key = include $file;
        } catch (\Throwable $e) {
            return '';
        }
        if (!is_string($key)) {
            return '';
        }
        $key = trim($key);
        if (strlen($key) < self::MIN_LENGTH) {
            return '';
        }
        try {
            $used = static::isUsed($key);
        } catch (\Throwable $e) {
            Log::error(__d('baser_core', 'データベースのみアップデートの使用済みのキーの記録を読み込めませんでした。{0}', $e->getMessage()));
            return '';
        }
        if ($used) {
            Log::notice(__d('baser_core', 'データベースのみアップデートのキーファイルのキーは使用済みです。新しいキーでファイルを置き直してください。'));
            return '';
        }
        return $key;
    }

    /**
     * キーが使用済みかどうか
     *
     * 使用済みの記録を読めない場合は例外が発生する。
     *
     * @param string $key
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function isUsed(string $key): bool
    {
        $hash = hash('sha256', $key);
        foreach (static::getUsedHashes() as $usedHash) {
            if (hash_equals($usedHash, $hash)) {
                return true;
            }
        }
        return false;
    }

    /**
     * キーを使用済みとして記録する
     *
     * キーの SHA-256 を site_configs に記録する。古いものから順に、一定の件数を超えた分は捨てる。
     * 記録に失敗した場合はエラーログを残し、false を返す。
     *
     * @param string $key
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function markUsed(string $key): bool
    {
        try {
            $hashes = static::getUsedHashes();
        } catch (\Throwable $e) {
            $hashes = [];
        }
        $hashes[] = hash('sha256', $key);
        $hashes = array_slice(array_values(array_unique($hashes)), -self::MAX_USED_KEYS);
        try {
            $result = TableRegistry::getTableLocator()->get('BaserCore.SiteConfigs')
                ->saveValue(self::USED_KEYS_NAME, implode(',', $hashes));
        } catch (\Throwable $e) {
            $result = false;
        }
        if (!$result) {
            Log::error(__d('baser_core', 'データベースのみアップデートのキーを使用済みとして記録できませんでした。config/db_update_key.php を削除してください。'));
        }
        return $result;
    }

    /**
     * キーファイルを削除する
     *
     * @return bool 削除できた場合（もともとない場合を含む）は true
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function delete(): bool
    {
        $file = static::getFile();
        if (!is_file($file)) {
            return true;
        }
        $deleter = static::$deleter ?? fn(string $file) => @unlink($file);
        $result = (bool)$deleter($file);
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
        clearstatcache(true, $file);
        if (!$result || is_file($file)) {
            Log::error(__d('baser_core', 'データベースのみアップデートのキーファイルを削除できませんでした。config/db_update_key.php を削除してください。'));
            return false;
        }
        return true;
    }

    /**
     * 使用済みのキーのハッシュの一覧を取得する
     *
     * 読み込めない場合は例外が発生する。
     *
     * @return string[]
     * @checked
     * @noTodo
     * @unitTest
     */
    protected static function getUsedHashes(): array
    {
        $value = static::$usedReader !== null
            ? (static::$usedReader)()
            : TableRegistry::getTableLocator()->get('BaserCore.SiteConfigs')->getValue(self::USED_KEYS_NAME);
        if (!is_string($value) || $value === '') {
            return [];
        }
        return array_values(array_filter(explode(',', $value), fn($hash) => $hash !== ''));
    }

}
