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

use Authentication\AuthenticationService;
use Authentication\Identity;
use BaserCore\Error\BcException;
use BaserCore\Model\Entity\User;
use BaserCore\Model\Table\LoginStoresTable;
use BaserCore\Model\Table\UsersTable;
use BaserCore\Utility\BcContainerTrait;
use BaserCore\Utility\BcUtil;
use Cake\Core\Configure;
use Cake\Http\Cookie\Cookie;
use Cake\Http\ServerRequest;
use Cake\ORM\Query;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Datasource\EntityInterface;
use BaserCore\Annotation\UnitTest;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;
use Cake\Routing\Router;
use DateTime;
use Exception;
use Cake\Http\Response;

/**
 * Class UsersService
 * @property UsersTable $Users
 * @property LoginStoresTable $LoginStores
 */
#[\AllowDynamicProperties]
class UsersService implements UsersServiceInterface
{

    /**
     * Trait
     */
    use BcContainerTrait;

    /**
     * Users Table
     * @var UsersTable|Table
     */
    public UsersTable|Table $Users;

    /**
     * LoginStores Table
     * @var LoginStoresTable|Table
     */
    public LoginStoresTable|Table $LoginStores;

    /**
     * UsersService constructor.
     *
     * @checked
     * @unitTest
     * @noTodo
     */
    public function __construct()
    {
        $this->Users = TableRegistry::getTableLocator()->get('BaserCore.Users');
        $this->LoginStores = TableRegistry::getTableLocator()->get('BaserCore.LoginStores');
    }

    /**
     * ユーザーの新規データ用の初期値を含んだエンティティを取得する
     *
     * @return User
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getNew(): EntityInterface
    {
        return $this->Users->newEntity([
            'user_groups' => [
                '_ids' => [1],
            ]], [
                'validate' => false,
            ]);
    }

    /**
     * ユーザーを取得する
     *
     * @param int $id
     * @return EntityInterface
     * @checked
     * @noTodo
     * @unitTest
     */
    public function get($id): EntityInterface
    {
        return $this->Users->get($id,
            contain: ['UserGroups'],
        );
    }

    /**
     * ユーザー管理の一覧用のデータを取得
     *
     * @param array $queryParams
     * @return Query
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getIndex(array $queryParams = []): Query
    {
        $queryParams = array_merge([
            'contain' => ['UserGroups']
        ], $queryParams);

        if (is_null($queryParams['contain']))
            $queryParams['contain'] = [];

        $query = $this->Users->find()->contain($queryParams['contain']);

        if (!empty($queryParams['limit'])) {
            $query->limit($queryParams['limit']);
        }

        $query = $this->createIndexConditions($query, $queryParams);
        return $query;
    }

    /**
     * createIndexConditions
     *
     * @param array $params
     * @return Query
     * @checked
     * @noTodo
     * @unitTest
     */
    private function createIndexConditions(Query $query, array $params): Query
    {
        foreach ($params as $key => $value) {
            if ($value === '') {
                unset($params[$key]);
            }
        }
        if (empty($params)) return $query;

        $params = array_merge([
            'user_group_id' => null,
            'name' => null,
            'email' => null,
            'real_name' => null
        ], $params);

        // 数値で指定する条件に数字以外が渡されると型変換できず例外になるため、条件にしない
        if (!is_null($params['user_group_id']) && (!is_scalar($params['user_group_id']) || !ctype_digit((string)$params['user_group_id']))) {
            $params['user_group_id'] = null;
        }
        if (!is_null($params['user_group_id'])) {
            $query->matching('UserGroups', function($q) use ($params) {
                return $q->where(['UserGroups.id' => $params['user_group_id']]);
            });
        }
        if (!is_null($params['name'])) {
            $query->where(['name LIKE' => '%' . $params['name'] . '%']);
        }
        if (!is_null($params['real_name'])) {
            $query->where(['OR' => [
                ['real_name_1 LIKE' => '%' . $params['real_name'] . '%'],
                ['real_name_2 LIKE' => '%' . $params['real_name'] . '%'],
            ]]);
        }
        if(!is_null($params['email'])) {
            $query->where(['email LIKE' => '%' . $params['email'] . '%']);
        }
        return $query;
    }

    /**
     * ユーザー登録
     *
     * @param array $data
     * @return \Cake\Datasource\EntityInterface
     * @throws \Cake\ORM\Exception\PersistenceFailedException
     * @checked
     * @noTodo
     * @unitTest
     */
    public function create(array $postData): ?EntityInterface
    {
        $postData = $this->filterUserGroupIds($postData);
        $loginUser = BcUtil::loginUser();
        $postData = $this->normalizeUserGroups($postData);
        if(!empty($postData['user_groups']['_ids']) && in_array(Configure::read('BcApp.adminGroupId'), $postData['user_groups']['_ids'])) {
            if(BcUtil::isInstalled() && !$loginUser->isAddableToAdminGroup()) {
                throw new BcException(__d('baser_core', '特権エラーが発生しました。'));
            }
        }
        $user = $this->Users->newEmptyEntity();
        $user = $this->Users->patchEntity($user, $postData, ['validate' => 'new']);
        return $this->Users->saveOrFail($user);
    }

    /**
     * 送信データのユーザーグループ ID から数字以外を取り除く
     *
     * patchEntity は user_groups._ids を使ってユーザーグループを検索するため、
     * 数字以外が含まれると int に変換できず例外になる
     *
     * @param array $postData
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    public function filterUserGroupIds(array $postData): array
    {
        if (!isset($postData['user_groups']['_ids'])) return $postData;
        $ids = $postData['user_groups']['_ids'];
        if (!is_array($ids)) {
            $postData['user_groups']['_ids'] = [];
            return $postData;
        }
        $postData['user_groups']['_ids'] = array_values(array_filter($ids, function ($id) {
            return is_scalar($id) && ctype_digit((string)$id);
        }));
        return $postData;
    }

    /**
     * ユーザー情報を更新する
     *
     * @param EntityInterface $target
     * @param array $postData
     * @return EntityInterface
     * @throws \Cake\ORM\Exception\PersistenceFailedException
     * @checked
     * @noTodo
     * @unitTest
     */
    public function update(EntityInterface $target, array $postData): ?EntityInterface
    {
        // ログインユーザー ID と編集対象の ID は、リクエスト値ではなくサーバ側の値で固定する。
        // リクエストの login_user_id を信用すると、willChangeSelfGroup の判定を偽装できる
        $loginUser = BcUtil::loginUser();
        if(!empty($loginUser['id'])) {
            $postData['login_user_id'] = (string) $loginUser['id'];
        } else {
            unset($postData['login_user_id']);
        }
        $postData['id'] = (string) $target->id;
        $postData = $this->normalizeUserGroups($postData);
        if(!empty($postData['user_groups']['_ids']) && in_array(Configure::read('BcApp.adminGroupId'), $postData['user_groups']['_ids'])) {
            if(!$loginUser || !$loginUser->isAddableToAdminGroup()) {
                throw new BcException(__d('baser_core', '特権エラーが発生しました。'));
            }
        }
        // 所属グループの変更はスーパーユーザーのみ可能（管理画面の isUserGroupEditable と同じ基準）。
        // スーパーユーザー以外は送信された user_groups を無視し、対象の現在値を維持する
        if ($loginUser && !$loginUser->isSuper()) {
            unset($postData['user_groups']);
        }
        if(!$loginUser || !$loginUser->isEditableUser($target)) {
            throw new BcException(__d('baser_core', '特権エラーが発生しました。'));
        }
        $user = $this->Users->patchEntity($target, $postData);
        return $this->Users->saveOrFail($user);
    }

    /**
     * 送信データの user_groups を `_ids`（整数の配列）形式に正規化する
     *
     * 管理者グループの付与チェックや自身のグループ変更チェックは `_ids` 形式を前提としているため、
     * `user_groups[0][id]` のような行形式で送信されるとチェックを迂回して紐付けを書き換えられる。
     * どの形式で送信されても `_ids` 形式に揃えてからチェックを行う。
     *
     * @param array $postData
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    public function normalizeUserGroups(array $postData): array
    {
        if (!array_key_exists('user_groups', $postData)) return $postData;
        $ids = [];
        $groups = $postData['user_groups'];
        if (is_array($groups)) {
            if (array_key_exists('_ids', $groups)) {
                $ids = is_array($groups['_ids']) ? $groups['_ids'] : [];
            } else {
                foreach($groups as $group) {
                    if (is_array($group) && isset($group['id'])) {
                        $ids[] = $group['id'];
                    } elseif (is_scalar($group)) {
                        $ids[] = $group;
                    }
                }
            }
        }
        $ids = array_values(array_unique(array_map('intval', array_filter($ids, fn($v) => is_numeric($v)))));
        $postData['user_groups'] = ['_ids' => $ids];
        return $postData;
    }

    /**
     * パスワードを更新する
     *
     * @param EntityInterface $user
     * @param array $postData
     * @return EntityInterface
     * @throws \Cake\ORM\Exception\PersistenceFailedException
     */
    public function updatePassword(EntityInterface $user, array $postData): ?EntityInterface
    {
        $user = $this->Users->patchEntity(
            $user,
            ['password_1' => $postData['password_1'], 'password_2' => $postData['password_2']],
            ['validate' => 'passwordUpdate']
        );
        return $this->Users->saveOrFail($user);
    }

    /**
     * ユーザー情報を削除する
     * 最後のシステム管理者でなければ削除
     *
     * @param int $id
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function delete($id): bool
    {
        $user = $this->get($id);
        $loginUser = BcUtil::loginUser();
        if(!$loginUser->isDeletableUser($user)) {
            throw new BcException(__d('baser_core', '特権エラーが発生しました。'));
        }
        return $this->Users->delete($user);
    }

    /**
     * ユーザーリストを取得する
     *
     * @return mixed
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getList(array $queryParams = []): array
    {
        $options = array_merge([
            'status' => null
        ], $queryParams);

        $conditions = [];
        if(!is_null($options['status'])) $conditions['status'] = $options['status'];
        return $this->Users->getUserList($conditions);
    }

    /**
     * ログイン
     *
     * @param ServerRequest $request
     * @param Response $response
     * @param $id
     * @return array|false
     * @checked
     * @noTodo
     * @unitTest
     */
    public function login(ServerRequest $request, Response $response, $id)
    {
        $user = $this->get($id);
        if (!$user) {
            return false;
        }
        $authentication = $request->getAttribute('authentication');
        $authentication->persistIdentity($request, $response, $user);
        return [
            'request' => $request->withAttribute('identity', new Identity($user)),
            'response' => $response
        ];
    }

    /**
     * ログアウト
     *
     * @param ServerRequest $request
     * @param Response $response
     * @return array|false
     * @checked
     * @noTodo
     * @unitTest
     */
    public function logout(ServerRequest $request, Response $response, $id)
    {
        if (!$sessionKey = $this->getAuthSessionKey($request->getParam('prefix'))) {
            return false;
        }

        $this->removeLoginKey($id);
        $this->response = $response->withExpiredCookie(new Cookie(LoginStoresTable::KEY_NAME));

        /** @var \Cake\Http\Session $session */
        $session = $request->getAttribute('session');
        $session->delete($sessionKey);
        $session->renew();
        return [
            'request' => $request->withoutAttribute('identity'),
            'response' => $response
        ];
    }

    /**
     * 認証用のセッションキーを取得
     *
     * @param string $prefix
     * @return false|string
     * @checked
     * @noTodo
     * @unitTest
     */
    private function getAuthSessionKey($prefix)
    {
        $authSetting = Configure::read('BcPrefixAuth.' . $prefix);
        if (!$authSetting) {
            return false;
        }
        return $authSetting['sessionKey'];
    }

    /**
     * 再ログイン
     *
     * @param ServerRequest $request
     * @param Response $response
     * @return array|false
     * @checked
     * @noTodo
     * @unitTest
     */
    public function reLogin(ServerRequest $request, Response $response)
    {
        $user = BcUtil::loginUser();
        if (!$user) {
            return false;
        }
        $result = $this->logout($request, $response, $user->id);
        if ($result) {
            return $this->login($result['request'], $result['response'], $user->id);
        }
        return false;
    }

    /**
     * ログイン状態の保存のキー送信
     *
     * @param Response
     * @param int $id
     * @return Response
     * @see https://book.cakephp.org/4/ja/controllers/request-response.html#response-cookies
     * @checked
     * @noTodo
     * @unitTest
     */
    public function setCookieAutoLoginKey($response, $id): Response
    {
        $loginStore = $this->LoginStores->addKey('Admin', $id);
        return $response->withCookie(Cookie::create(
            LoginStoresTable::KEY_NAME,
            $loginStore->store_key,
            [
                'expires' => new DateTime(LoginStoresTable::EXPIRE),
                'httponly' => true,
                'secure' => true,
            ]
        ));
    }

    /**
     * ログインキーを削除する
     *
     * @param int $id
     * @return int 削除行数
     * @checked
     * @noTodo
     * @unitTest
     */
    public function removeLoginKey($id)
    {
        return $this->LoginStores->removeKey('Admin', $id);
    }

    /**
     * ログイン状態の保存確認
     *
     * @return User|false
     * @checked
     * @noTodo
     * @unitTest
     */
    public function checkAutoLogin(ServerRequest $request, Response $response)
    {
        /* @var AuthenticationService $authentication */
        $authentication = $request->getAttribute('authentication');
        if(!$authentication) return false;

        $user = $authentication->getIdentity();
        if ($user !== null) return false;

        $autoLoginKey = $request->getCookie(LoginStoresTable::KEY_NAME);
        if ($autoLoginKey === null) return false;

        $loginStore = $this->LoginStores->getEnableLoginStore($autoLoginKey);
        if ($loginStore === null) return false;

        $user = $this->get($loginStore->user_id);
        if ($user === null) return false;

        $authentication->persistIdentity($request, $response, $user);
        return $user;
    }

    /**
     * ユーザーのパスワード更新日時チェック
     *
     * @param ServerRequest $request
     * @param EntityInterface $user
     * @return boolean
     */
    public function checkPasswordModified(ServerRequest $request, EntityInterface $user)
    {
        $siteConfigsService = $this->getService(SiteConfigsServiceInterface::class);
        $passwordResetDays = $siteConfigsService->getValue('password_reset_days');
        if (!$passwordResetDays) {
            return true;
        }
        if (!$user['password_modified']) {
            return false;
        }
        // システム基本設定「ログインパスワードの再設定日数」で設定した日数以上パスワードが更新されていない場合
        if ($user['password_modified']->modify('+' . $passwordResetDays . ' days') <= new DateTime()) {
            return false;
        }
        return true;
    }

    /**
     * 代理ログインを行う
     *
     * @param ServerRequest $request
     * @param int $id
     * @param string $referer
     * @checked
     * @noTodo
     * @unitTest
     */
    public function loginToAgent(ServerRequest $request, Response $response, $id, $referer = ''): bool
    {
        $user = BcUtil::loginUser();
        $target = $this->get($id);
        if(!$user->isEnableLoginAgent($target)) {
            throw new BcException(__d('baser_core', '特権エラーが発生しました。'));
        }
        $this->logout($request, $response, $user->id);
        if($this->login($request, $response, $id)) {
            $session = $request->getSession();
            $session->write('AuthAgent.User', $user);
            $session->write('AuthAgent.referer', $referer);
            return true;
        } else {
            return false;
        }
    }

    /**
     * 代理ログインから元のユーザーに戻る
     *
     * @param ServerRequest $request
     * @param Response $response
     * @return array|mixed|string
     * @throws Exception
     * @checked
     * @noTodo
     * @unitTest
     */
    public function returnLoginUserFromAgent(ServerRequest $request, Response $response)
    {
        $session = $request->getSession();
        $user = $session->read('AuthAgent.User');
        if (empty($user)) {
            throw new Exception(__d('baser_core', '対象データが見つかりません。'));
        }
        $currentUser = BcUtil::loginUser();
        $this->logout($request, $response, $currentUser->id);
        $this->login($request, $response, $user->id);
        $redirectUrl = $session->read('AuthAgent.referer') ?? Router::url(Configure::read('BcPrefixAuth.Admin.loginRedirect'));
        $session->delete('AuthAgent');
        return $redirectUrl;
    }

    /**
     * ログイン情報をリロードする
     *
     * @param ServerRequest $request
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function reload(ServerRequest $request)
    {
        $prefix = BcUtil::getRequestPrefix($request);
        $sessionUser = BcUtil::loginUser();
        if ($sessionUser === false) {
            return true;
        }
        $session = $request->getSession();
        $sessionKey = Configure::read('BcPrefixAuth.' . $prefix . '.sessionKey');
        try {
            $user = $this->Users->find('available')->where([
                'Users.id' => $sessionUser->id
            ])->first();
        } catch (Exception $e) {
            $user = null;
        }
        if($user) {
            $session->write($sessionKey, $user);
            return true;
        } else {
            $session->delete('AuthAgent');
            $session->delete($sessionKey);
            return false;
        }
    }

    /**
     * ユーザーが有効化チェックする
     *
     * `status` フィールドが false の場合は無効とみなす。
     *
     * @param int $id
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isAvailable(int $id): bool
    {
        return (bool) $this->Users->find('available')->where([
            'Users.id' => $id
        ])->count();
    }

}
