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

namespace BcMcp\Mcp\BaserCore;

use BaserCore\Model\Entity\User;
use BaserCore\Model\Entity\UserGroup;
use BcMcp\Mcp\BaseMcpTool;
use BcMcp\Mcp\McpContext;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;

/**
 * ユーザー管理ツールの基底クラス
 *
 * 利用できるのは、システム管理グループに所属する操作者だけ。
 * 閲覧は設定なしで、追加と編集は設定 BcMcp.allowUserManagement で有効にしたサイトだけで利用できる。
 */
abstract class BaseUserManagementTool extends BaseMcpTool
{

    /**
     * AI へ返す名前の最大文字数
     */
    protected const MAX_TEXT_LENGTH = 100;

    /**
     * ユーザーの追加と編集が有効かどうか判定する
     *
     * 'false' などの文字列を有効とみなさないよう、true だけを有効とする
     *
     * @return bool
     */
    public static function isEnabled(): bool
    {
        return Configure::read('BcMcp.allowUserManagement') === true;
    }

    /**
     * ユーザーの追加と編集を利用できることを確かめてから処理を実行する
     *
     * @param callable $callback 実行する処理
     * @return array
     */
    protected function executeUserManagement(callable $callback): array
    {
        return $this->executeForAdmin(function() use ($callback) {
            if (!self::isEnabled()) {
                throw new \Exception('ユーザーの追加と編集は、このサイトでは有効になっていません。');
            }
            return $callback();
        });
    }

    /**
     * 操作者がシステム管理グループに所属することを確かめてから処理を実行する
     *
     * システム管理グループの操作者にはアクセスルールの判定が働かず、
     * それ以外のグループにはアクセスルールで許可できてしまうため、ここで判定する
     *
     * @param callable $callback 実行する処理
     * @return array
     */
    protected function executeForAdmin(callable $callback): array
    {
        return $this->executeWithErrorHandling(function() use ($callback) {
            if (!$this->isAdminLoginUser(McpContext::getLoginUserId())) {
                throw new \Exception('ユーザーの情報を扱えるのは、システム管理グループのユーザーだけです。');
            }
            return $callback();
        });
    }

    /**
     * ツールで扱えない、強い権限を持つグループかどうか判定する
     *
     * システム管理グループと、管理画面または管理 API の全操作を許可したグループが該当する
     *
     * @param EntityInterface|UserGroup $userGroup
     * @return bool
     */
    protected function isPrivilegedGroup(EntityInterface $userGroup): bool
    {
        if ((int)$userGroup->id === (int)Configure::read('BcApp.adminGroupId')) return true;
        foreach(['Admin', 'Api/Admin'] as $prefix) {
            if ((int)$userGroup->getAuthPrefixSetting($prefix, 'type') === 1) return true;
        }
        return false;
    }

    /**
     * ツールで扱えない、強い権限を持つユーザーかどうか判定する
     *
     * @param EntityInterface|User $user ユーザーグループを含むユーザー
     * @return bool
     */
    protected function isPrivilegedUser(EntityInterface $user): bool
    {
        if ($user->isSuper()) return true;
        foreach($user->user_groups as $userGroup) {
            if ($this->isPrivilegedGroup($userGroup)) return true;
        }
        return false;
    }

    /**
     * 利用者が入力した文字列を、AI へ返す形に整える
     *
     * 文中に指示を紛れ込ませにくくするため、改行や制御文字を空白に置き換え、長さを制限する
     *
     * @param string|null $value
     * @param int $maxLength 最大文字数
     * @return string
     */
    protected function cleanText(?string $value, int $maxLength = self::MAX_TEXT_LENGTH): string
    {
        $value = trim((string)preg_replace('/[\p{C}\p{Z}\s]+/u', ' ', (string)$value));
        return mb_substr($value, 0, $maxLength);
    }

}
