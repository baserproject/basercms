<?php
declare(strict_types=1);
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.4.4
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BaserCore\Service\Front;

use BaserCore\Model\Entity\Content;
use BaserCore\Service\ContentsServiceInterface;
use BaserCore\Service\PermissionsServiceInterface;
use BaserCore\Utility\BcContainerTrait;
use BaserCore\Utility\BcUtil;
use Cake\Datasource\EntityInterface;
use Cake\Http\Exception\ForbiddenException;
use Cake\ORM\TableRegistry;
use Cake\Utility\Hash;

/**
 * プレビューの表示条件を確認する処理
 */
trait PreviewPermissionTrait
{

    use BcContainerTrait;

    /**
     * 管理画面にログイン中のユーザーが、編集画面を使えることを確認する
     *
     * @param string $path 編集画面のパス（管理画面のプレフィックスを除く）
     * @return void
     * @throws ForbiddenException 使えない場合
     */
    protected function requireEditScreen(string $path): void
    {
        if (!$this->isAllowedAdminScreen($path)) {
            throw new ForbiddenException(__d('baser_core', 'プレビューを表示する権限がありません。'));
        }
    }

    /**
     * 管理画面にログイン中のユーザーが、管理画面の指定した画面を使えるかを確認する
     *
     * @param string $path 画面のパス（管理画面のプレフィックスを除く）
     * @return bool
     */
    protected function isAllowedAdminScreen(string $path): bool
    {
        $loginUser = BcUtil::loginUserFromSession('Admin');
        // 所属グループは、セッションの控えではなく、いまのものを使う
        $user = $loginUser? TableRegistry::getTableLocator()->get('BaserCore.Users')->find()
            ->where(['Users.id' => $loginUser->id])->contain(['UserGroups'])->first() : null;
        $userGroupIds = $user? Hash::extract($user->user_groups, '{n}.id') : [];
        return $userGroupIds
            && $this->getService(PermissionsServiceInterface::class)->check(BcUtil::getPrefix() . $path, $userGroupIds);
    }

    /**
     * 公開していないコンテンツの場合に、編集画面を使えることを確認する
     *
     * @param Content|EntityInterface $content
     * @param string $path 編集画面のパス（管理画面のプレフィックスを除く）
     * @return void
     * @throws ForbiddenException 使えない場合
     */
    protected function requireEditScreenIfUnpublished(EntityInterface $content, string $path): void
    {
        if ($this->getService(ContentsServiceInterface::class)->isAllowPublish($content)) return;
        $this->requireEditScreen($path);
    }

}
