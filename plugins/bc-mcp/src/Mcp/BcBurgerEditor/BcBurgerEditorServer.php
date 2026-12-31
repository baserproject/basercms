<?php
declare(strict_types=1);

namespace BcMcp\Mcp\BcBurgerEditor;

use Cake\Core\Plugin;

/**
 * BurgerEditor 用MCPサーバー
 */
class BcBurgerEditorServer
{

    /**
     * 利用可能なツールクラス名の配列を返却
     *
     * BcBurgerEditor が無効なサイトでは、ツールを提供しない
     *
     * @return array<string> ツールクラス名の配列
     */
    public static function getToolClasses(): array
    {
        if (!Plugin::isLoaded('BcBurgerEditor')) return [];
        return [
            BurgerEditorImagesTool::class,
        ];
    }

}
