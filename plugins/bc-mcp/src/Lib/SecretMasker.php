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

/**
 * ログに記録する内容から秘密情報を伏せる
 */
class SecretMasker
{

    /**
     * 値を伏せるキーに含まれる語
     */
    private const KEYS = 'password|passwd|secret|token|authorization|code_verifier|code_challenge|refresh_token|access_token|client_secret|code';

    /**
     * 秘密情報（トークン・パスワード・PKCE の検証値等）を伏せる
     *
     * 処理に失敗した場合は、伏せていない内容を記録しないよう、内容ごと省略する
     *
     * @param string $content
     * @return string
     */
    public static function mask(string $content): string
    {
        // password_1 のような数字を含むキーも対象にする
        $key = '[a-z0-9_]*(?:' . self::KEYS . ')[a-z0-9_]*';
        $masked = preg_replace([
            // JSON 形式（"key": "value"）。長い値でも失敗しないよう、後戻りしない繰り返しを使う
            '/("' . $key . '"\s*:\s*")(?:[^"\\\\]++|\\\\.)*+(")/is',
            // JSON 形式（"key": 123）
            '/("' . $key . '"\s*:\s*)(-?[0-9][0-9.e+-]*+)/i',
            // フォーム形式（key=value）
            '/((?:^|[&?])' . $key . '=)[^&\s]*+/i',
            // Bearer トークン
            '/(Bearer\s+)[A-Za-z0-9._~+\/=-]++/i',
        ], [
            '$1***$2',
            '$1"***"',
            '$1***',
            '$1***',
        ], $content);
        return $masked ?? '（秘密情報を伏せる処理に失敗したため、内容を省略しました）';
    }

}
