<?php
declare(strict_types=1);

namespace BcMcp\Mcp\BaserCore;

/**
 * baserCore機能用MCPサーバー
 *
 * baserCore関連の全てのツールクラス名・リソースクラス名を提供
 */
class BaserCoreServer
{

    /**
     * 利用可能なツールクラス名の配列を返却
     *
     * ユーザーの追加と編集は、設定で有効にしたサイトだけに UsersTool が登録する
     *
     * @return array<string> ツールクラス名の配列
     */
    public static function getToolClasses(): array
    {
        return [
            PagesTool::class,
            ContentsTool::class,
            ContentFoldersTool::class,
            ContentTrashTool::class,
            ContentCopyTool::class,
            ContentAliasesTool::class,
            UsersTool::class,
            UserGroupsTool::class,
            ImageUploadsTool::class,
            PreviewsTool::class,
            ServerInfoTool::class,
            CachesTool::class,
            OperationLogsTool::class,
            SiteConfigsTool::class,
            SitesTool::class,
            PageDiagnosisTool::class,
            ThemeCheckTool::class,
            ThemeHelpersTool::class,
        ];
    }

}
