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

namespace BcMcp\Mcp;

/**
 * システム管理グループだけが使えるツールの共通処理
 */
trait AdminOnlyTrait
{

    /**
     * 操作者がシステム管理グループに所属することを確かめてから処理を実行する
     *
     * @param callable $callback 実行する処理
     * @return array
     */
    private function executeForAdmin(callable $callback): array
    {
        return $this->executeWithErrorHandling(function() use ($callback) {
            if (!$this->isAdminLoginUser(McpContext::getLoginUserId())) {
                throw new \Exception('このツールを使えるのは、システム管理グループのユーザーだけです。');
            }
            return $callback();
        });
    }

}
