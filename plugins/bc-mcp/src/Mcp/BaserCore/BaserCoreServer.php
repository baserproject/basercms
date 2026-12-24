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
     * ユーザー管理は、設定で有効にしたサイトだけに提供する
     *
     * @return array<string> ツールクラス名の配列
     */
    public static function getToolClasses(): array
    {
        $toolClasses = [
            PagesTool::class,
            ContentFoldersTool::class,
        ];
        if (BaseUserManagementTool::isEnabled()) {
            $toolClasses[] = UsersTool::class;
            $toolClasses[] = UserGroupsTool::class;
        }
        return $toolClasses;
    }

}
