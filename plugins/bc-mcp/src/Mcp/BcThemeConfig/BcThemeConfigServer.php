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

namespace BcMcp\Mcp\BcThemeConfig;

use Cake\Core\Plugin;

/**
 * テーマ設定用MCPサーバー
 */
class BcThemeConfigServer
{

    /**
     * 利用可能なツールクラス名の配列を返却
     *
     * BcThemeConfig が無効なサイトでは、ツールを提供しない
     *
     * @return array<string> ツールクラス名の配列
     */
    public static function getToolClasses(): array
    {
        if (!Plugin::isLoaded('BcThemeConfig')) return [];
        return [
            ThemeConfigsTool::class,
        ];
    }

}
