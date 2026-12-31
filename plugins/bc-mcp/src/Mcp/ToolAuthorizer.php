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

use BaserCore\Service\UsersServiceInterface;
use BaserCore\Utility\BcContainerTrait;
use BaserCore\Utility\BcUtil;
use Cake\Http\Exception\ForbiddenException;
use Cake\Utility\Hash;

/**
 * ツールを実行してよいかの判定
 *
 * URL での接続（McpProxyController）と、コマンドでの接続（McpStdioRunner）の
 * どちらからも使い、同じユーザーなら同じ結果になるようにする。
 */
class ToolAuthorizer
{

    use BcContainerTrait;

    /**
     * ツールを実行してよいか判定する
     *
     * @param int|null $userId 操作者のユーザーID
     * @param string $toolName ツール名
     * @param array $arguments ツールの引数
     * @param array|string|null $scopes 許可されたスコープ
     * @return bool
     * @throws \Cake\Http\Exception\ForbiddenException Admin Web API が無効な場合
     */
    public function isAuthorized(?int $userId, string $toolName, array $arguments, array|string|null $scopes): bool
    {
        if (!filter_var(env('USE_CORE_ADMIN_API', false), FILTER_VALIDATE_BOOLEAN)) {
            throw new ForbiddenException(__d('baser_core', 'baser Admin APIは許可されていません。'));
        }

        $user = $this->getService(UsersServiceInterface::class)->get($userId);
        if (!$user) return false;

        // 管理 API（Api/Admin）の利用が許可されていないユーザーグループでは操作できない
        if (!$this->hasApiAdminPrefix($user)) return false;

        // スコープを確認する。読み取り専用でないツールは mcp:write が必要
        $permissionManager = new PermissionManager();
        $permissionUrl = $permissionManager->getPermissionUrl($toolName, $arguments);
        if (!$permissionUrl) return false;
        if (!$this->hasRequiredScope((string)key($permissionUrl), $scopes)) return false;

        if (BcUtil::isAdminUser($user)) return true;
        return $permissionManager->checkPermission(
            $toolName,
            Hash::extract($user->toArray()['user_groups'], '{n}.id'),
            $arguments
        );
    }

    /**
     * ユーザーのグループに管理 API（Api/Admin）の認証プレフィックスが含まれるか判定する
     *
     * 管理画面（Admin）のみ許可されたグループのユーザーが、
     * MCP 経由で管理 API 相当の操作を行えないようにする
     *
     * @param \BaserCore\Model\Entity\User|\Cake\Datasource\EntityInterface $user
     * @return bool
     */
    public function hasApiAdminPrefix($user): bool
    {
        if (!method_exists($user, 'getAuthPrefixes')) return false;
        return in_array('Api/Admin', $user->getAuthPrefixes(), true);
    }

    /**
     * ツールの実行に必要なスコープを持っているか判定する
     *
     * 読み取り（GET）は mcp:read または mcp:write、それ以外（追加・更新・削除）は mcp:write が必要。
     * 同意時に読み取りのみ許可したトークンで書き込み系のツールを実行できないようにする
     *
     * @param string $method 権限 URL のメソッド（GET / POST 等）
     * @param array|string|null $scopes 許可されたスコープ
     * @return bool
     */
    public function hasRequiredScope(string $method, array|string|null $scopes): bool
    {
        // JWT の scopes claim は空白区切りの文字列のため配列に正規化する
        if (is_string($scopes)) {
            $scopes = preg_split('/\s+/', trim($scopes), -1, PREG_SPLIT_NO_EMPTY);
        }
        $scopes = (array)$scopes;
        if (strtoupper($method) === 'GET') {
            return in_array('mcp:read', $scopes, true) || in_array('mcp:write', $scopes, true);
        }
        return in_array('mcp:write', $scopes, true);
    }

}
