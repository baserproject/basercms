<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.0.0
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BaserCore\Service;

use BaserCore\Error\BcException;
use BaserCore\Model\Entity\PasswordRequest;
use BaserCore\Model\Table\PasswordRequestsTable;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Mailer\MailerAwareTrait;
use Cake\ORM\TableRegistry;
use DateTime;
use BaserCore\Annotation\UnitTest;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;

/**
 * PasswordRequestsService
 */
class PasswordRequestsService implements PasswordRequestsServiceInterface
{

    /**
     * Trait
     */
    use MailerAwareTrait;

    /**
     * PasswordRequestsTable
     * @var PasswordRequestsTable|\Cake\ORM\Table
     */
    public PasswordRequestsTable|\Cake\ORM\Table $PasswordRequests;

    /**
     * コンストラクタ
     *
     * @checked
     * @noTodo
     * @unitTest
     */
    public function __construct()
    {
        $this->PasswordRequests = TableRegistry::getTableLocator()->get('BaserCore.PasswordRequests');
    }

    /**
     * 空の新規エンティティを取得する
     *
     * @return EntityInterface
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getNew(): EntityInterface
    {
        return $this->PasswordRequests->newEmptyEntity();
    }

    /**
     * 単一のエンティティを取得する
     *
     * @param int $id
     * @return EntityInterface
     * @checked
     * @noTodo
     * @unitTest
     */
    public function get($id): EntityInterface
    {
        return $this->PasswordRequests->get($id);
    }

    /**
     * パスワードリクエストを発行する
     *
     * ユーザーIDとリクエストキーを設定してパスワードリクエストを発行しDBに保存する。
     * 発行時には、パスワード再発行用のURLを記載したメールを送信する。
     * 利用状態が無効のユーザーは対象外とする。
     *
     * @param EntityInterface|PasswordRequest $entity
     * @param array $postData
     * @return array|false
     * @checked
     * @noTodo
     * @unitTest
     */
    public function update($entity, $postData): ?array
    {
        $passwordRequest = $this->PasswordRequests->patchEntity($entity, $postData);
        $usersTable = TableRegistry::getTableLocator()->get('BaserCore.Users');
        $user = $usersTable->find()
            ->where(['Users.email' => $postData['email'], 'Users.status' => true])
            ->first();
        if (empty($user)) throw new RecordNotFoundException(__d('baser_core', 'ユーザーが存在しません。'));
        $passwordRequest->user_id = $user->id;
        $passwordRequest->used = 0;
        $passwordRequest->setRequestKey();
        if ($this->PasswordRequests->saveOrFail($passwordRequest)){
            return $this->getMailer('BaserCore.Admin/PasswordRequest')->send('resetPassword', [$user, $passwordRequest]);
        }
        return false;
    }

    /**
     * 有効なパスワード変更情報を取得する
     *
     * 対象のユーザーが利用できない（無効・削除済み）場合は取得できない。
     *
     * @param [type] $requestKey
     * @return EntityInterface
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getEnableRequestData($requestKey): ?EntityInterface
    {
        $passwordRequest = $this->PasswordRequests->find()
            ->where([
                'PasswordRequests.request_key' => $requestKey,
                'PasswordRequests.created >' => new DateTime('-1 days'),
                'PasswordRequests.used' => 0,
            ])
            ->first();
        if (!$passwordRequest || !$this->findAvailableUser($passwordRequest->user_id)) return null;
        return $passwordRequest;
    }

    /**
     * パスワードを変更する
     *
     * @param EntityInterface|PasswordRequest $passwordRequest
     * @param array $postData
     * @return EntityInterface|false
     * @checked
     * @noTodo
     * @unitTest
     */
    public function updatePassword($passwordRequest, $postData): ?EntityInterface
    {
        $user = $this->findAvailableUser($passwordRequest->user_id);
        if (!$user) throw new BcException(__d('baser_core', 'ユーザーが存在しません。'));
        $db = $this->PasswordRequests->getConnection();
        $db->begin();
        try {
            $usersTable = TableRegistry::getTableLocator()->get('BaserCore.Users');
            // パスワード再発行は未認証で到達できるため、更新対象をパスワード項目に限定する。
            // 送信データを丸ごと patchEntity に渡すと、user_groups（belongsToMany）や
            // email / status 等も一緒に更新され、管理者グループへの昇格に悪用できる。
            $user = $usersTable->patchEntity(
                $user,
                [
                    'password_1' => $postData['password_1'] ?? null,
                    'password_2' => $postData['password_2'] ?? null,
                ],
                [
                    'validate' => 'passwordUpdate',
                    'fields' => ['password', 'password_1', 'password_2'],
                    'associated' => [],
                ]
            );
            $result = $usersTable->saveOrFail($user);
            $passwordRequest->used = 1;
            $this->PasswordRequests->saveOrFail($passwordRequest);
            $db->commit();
            return $result;
        } catch (\Cake\ORM\Exception\PersistenceFailedException $e) {
            $db->rollback();
            throw $e;
        }
    }

    /**
     * 利用状態が有効なユーザーを取得する
     *
     * @param int|null $userId
     * @return EntityInterface|null
     */
    private function findAvailableUser(?int $userId): ?EntityInterface
    {
        if (!$userId) return null;
        return TableRegistry::getTableLocator()->get('BaserCore.Users')->find()
            ->where(['Users.id' => $userId, 'Users.status' => true])
            ->first();
    }

}
