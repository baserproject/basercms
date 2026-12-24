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

use BaserCore\Service\UserGroupsServiceInterface;

/**
 * ユーザーグループツールクラス
 *
 * ユーザーグループの一覧を提供する。
 */
class UserGroupsTool extends BaseUserManagementTool
{

    /**
     * ユーザーグループ関連のツールをサーバーに登録する
     *
     * @param \Mcp\Server\McpServer $server SDK のサーバー
     * @return \Mcp\Server\McpServer
     */
    public function registerTools(\Mcp\Server\McpServer $server): \Mcp\Server\McpServer
    {
        return $server
            ->tool(
                name: 'getUserGroups',
                description: 'ユーザーグループの一覧を取得します。addUser の userGroupIds に指定できるのは、assignable が true のグループの id だけです',
                callback: [$this, 'getUserGroups'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_READ,
                inputSchema: [
                    'type' => 'object',
                ]
            );
    }

    /**
     * 権限チェック用のURLを取得する
     *
     * @param string $action アクション名
     * @param array $args 引数
     * @return array|false
     */
    public static function getPermissionUrl($action, $args = [])
    {
        if (!self::isEnabled()) return false;
        switch($action) {
            case 'getUserGroups':
                return ['GET' => '/baser-core/user_groups/index.json'];
            default:
                return false;
        }
    }

    /**
     * ユーザーグループの一覧を取得する
     *
     * @return array
     */
    public function getUserGroups(): array
    {
        return $this->executeUserManagement(function() {
            /** @var \BaserCore\Service\UserGroupsService $service */
            $service = $this->getService(UserGroupsServiceInterface::class);
            $data = [];
            // 所属ユーザーを含めないよう contain を空にする
            foreach($service->getIndex(['contain' => []])->orderBy(['UserGroups.id' => 'ASC'])->all() as $userGroup) {
                $data[] = [
                    'id' => $userGroup->id,
                    'name' => $this->cleanText($userGroup->name),
                    'title' => $this->cleanText($userGroup->title),
                    'assignable' => !$this->isPrivilegedGroup($userGroup),
                ];
            }
            return $this->createSuccessResponse(['data' => $data]);
        });
    }

}
