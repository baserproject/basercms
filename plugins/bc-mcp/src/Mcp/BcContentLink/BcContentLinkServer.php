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

namespace BcMcp\Mcp\BcContentLink;

use Cake\Core\Plugin;

/**
 * リンク機能用MCPサーバー
 *
 * リンク関連の全てのツールクラス名を提供
 */
class BcContentLinkServer
{

    /**
     * 利用可能なリンクツールクラス名の配列を返却
     *
     * BcContentLink が有効でないサイトでは、ツールを提供しない。
     *
     * @return array<string> ツールクラス名の配列
     */
    public static function getToolClasses(): array
    {
        if (!Plugin::isLoaded('BcContentLink')) return [];
        return [
            ContentLinksTool::class,
        ];
    }

}
