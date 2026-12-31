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

namespace BcMcp\Mcp\BcMail;

/**
 * メールフォーム機能用MCPサーバー
 *
 * メールフォーム関連の全てのツールクラス名を提供
 */
class BcMailServer
{

    /**
     * 利用可能なメールフォームツールクラス名の配列を返却
     *
     * @return array<string> ツールクラス名の配列
     */
    public static function getToolClasses(): array
    {
        return [
            MailContentsTool::class,
            MailFieldsTool::class,
        ];
    }

}
