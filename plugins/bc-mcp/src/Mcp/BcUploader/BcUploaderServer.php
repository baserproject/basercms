<?php
declare(strict_types=1);

namespace BcMcp\Mcp\BcUploader;

use Cake\Core\Plugin;

/**
 * アップローダー用MCPサーバー
 */
class BcUploaderServer
{

    /**
     * 利用可能なツールクラス名の配列を返却
     *
     * BcUploader が無効なサイトでは、ツールを提供しない
     *
     * @return array<string> ツールクラス名の配列
     */
    public static function getToolClasses(): array
    {
        if (!Plugin::isLoaded('BcUploader')) return [];
        return [
            UploaderFilesTool::class,
        ];
    }

}
