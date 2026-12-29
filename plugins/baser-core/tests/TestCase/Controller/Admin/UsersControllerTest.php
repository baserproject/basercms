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

namespace BaserCore\Test\TestCase\Controller\Admin;

use BaserCore\Controller\Admin\UsersController;
use BaserCore\Service\SiteConfigsServiceInterface;
use BaserCore\Service\UsersServiceInterface;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Test\Scenario\DblogsScenario;
use BaserCore\Test\Scenario\LoginStoresScenario;
use BaserCore\Test\Scenario\SiteConfigsScenario;
use BaserCore\Test\Scenario\SitesScenario;
use BaserCore\Test\Scenario\UserGroupsPaginationsScenario;
use BaserCore\Test\Scenario\UserGroupsScenario;
use BaserCore\Test\Scenario\UsersScenario;
use BaserCore\Test\Scenario\UsersUserGroupsScenario;
use BaserCore\Utility\BcContainerTrait;
use Cake\Core\Configure;
use Cake\Event\Event;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * BaserCore\Controller\Admin\UsersController Test Case
 */
class UsersControllerTest extends BcTestCase
{

    /**
     * Trait
     */
    use IntegrationTestTrait;
    use BcContainerTrait;
    use ScenarioAwareTrait;
    use EmailTrait;

    /**
     * UsersController
     * @var UsersController
     */
    public $UsersController;

    /**
     * @var TwoFactorAuthenticationsTable
     */
    public $TwoFactorAuthentications;

    /**
     * set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->loadFixtureScenario(SitesScenario::class);
        $this->loadFixtureScenario(SiteConfigsScenario::class);
        $this->loadFixtureScenario(UserGroupsScenario::class);
        $this->loadFixtureScenario(UsersUserGroupsScenario::class);
        $this->loadFixtureScenario(UsersScenario::class);
        $this->loadFixtureScenario(LoginStoresScenario::class);
        $this->loadFixtureScenario(DblogsScenario::class);
        $this->loadFixtureScenario(UserGroupsPaginationsScenario::class);

        $request = $this->getRequest('/baser/admin/baser-core/users/');
        $request = $this->loginAdmin($request);
        $this->UsersController = new UsersController($request);
        $this->TwoFactorAuthentications = $this->getTableLocator()->get('BaserCore.TwoFactorAuthentications');
    }

    /**
     * Tear Down
     *
     * @return void
     */
    public function tearDown(): void
    {
        unset($this->UsersController);
        unset($this->TwoFactorAuthentications);
        parent::tearDown();
    }

    /**
     * Test index method
     *
     * @return void
     */
    public function testInitialize()
    {
        $this->assertEquals($this->UsersController->Authentication->getUnauthenticatedActions(), ['login', 'login_code']);
        $this->assertNotEmpty($this->UsersController->Authentication->getConfig('logoutRedirect'));
    }

    /**
     * Test index method
     *
     * @return void
     */
    public function testIndex()
    {
        $this->get('/baser/admin/baser-core/users/');
        $this->assertResponseOk();

        // イベントテスト
        $this->entryEventToMock(self::EVENT_LAYER_CONTROLLER, 'BaserCore.Users.searchIndex', function(Event $event) {
            $request = $event->getData('request');
            return $request->withQueryParams(['num' => 1]);
        });
        // アクション実行（requestの変化を判定するため $this->get() ではなくクラスを直接利用）
        $this->UsersController->beforeFilter(new Event('beforeFilter'));
        $this->UsersController->index($this->getService(UsersServiceInterface::class), $this->getService(SiteConfigsServiceInterface::class));
        $this->assertEquals(1, $this->UsersController->getRequest()->getQuery('num'));
    }

    /**
     * Test index - contain / order 経由の SQL インジェクションが無効化されること
     *
     * 管理画面の一覧はリクエストのクエリパラメータをそのまま Service の getIndex() に
     * 渡し、Service が `array_merge([既定の contain], $queryParams)` でリクエスト値を
     * 優先させるため、contain[UserGroups][conditions][] 等で任意の SQL が注入できた。
     * AppController::beforeFilter で ORM 内部構造キーが除去され、不正な SQL が
     * 実行されず（500 にならず）一覧が正常に表示されることを確認する。
     *
     * @return void
     */
    public function test_index_reject_contain_injection()
    {
        // 注入が有効なら構文エラーで SQL が失敗し 500 になる payload
        $payload = rawurlencode('1=1 AND (SELECT * FROM');
        $this->get('/baser/admin/baser-core/users/index?contain%5BUserGroups%5D%5Bconditions%5D%5B0%5D=' . $payload);
        $this->assertResponseOk();

        $this->get('/baser/admin/baser-core/users/index?order=' . $payload);
        $this->assertResponseOk();

        // amp; 付きキーの正規化を経由しても除去される
        $this->get('/baser/admin/baser-core/users/index?a=1&amp;contain%5BUserGroups%5D%5Bconditions%5D%5B0%5D=' . $payload);
        $this->assertResponseOk();
    }

    /**
     * Test index pagination
     *
     * @return void
     */
    public function testIndex_pagination()
    {
        $this->markTestIncomplete('loadFixtures を利用すると全体のテストが失敗してしまうためスキップ。対応方法検討要');
        $this->get('/baser/admin/baser-core/users/index?num=1&page=2');
        $this->assertResponseOk();
    }

    /**
     * Test add method
     *
     * @return void
     */
    public function testAdd()
    {
        $this->enableSecurityToken();
        $this->enableCsrfToken();
        $data = [
            'name' => 'Test_test_Man',
            'password_1' => 'Lorem ipsum dolor sit amet1',
            'password_2' => 'Lorem ipsum dolor sit amet1',
            'real_name_1' => 'Lorem ipsum dolor sit amet',
            'real_name_2' => 'Lorem ipsum dolor sit amet',
            'email' => 'test@example.com',
            'nickname' => 'Lorem ipsum dolor sit amet',
            'user_groups' => [
                '_ids' => [1]
            ],
        ];
        $this->post('/baser/admin/baser-core/users/add', $data);
        $this->assertResponseSuccess();
        $users = $this->getTableLocator()->get('BaserCore.Users');
        $query = $users->find()->where(['name' => $data['name']]);
        $this->assertEquals(1, $query->count());

        // イベントテスト
        $this->entryEventToMock(self::EVENT_LAYER_CONTROLLER, 'BaserCore.Users.afterAdd', function(Event $event) {
            $user = $event->getData('user');
            $users = TableRegistry::getTableLocator()->get('BaserCore.Users');
            $user->name = 'etc';
            $users->save($user);
        });
        $data = [
            'name' => 'Test_test_Man2',
            'password_1' => 'Lorem ipsum dolor sit amet1',
            'password_2' => 'Lorem ipsum dolor sit amet1',
            'real_name_1' => 'Lorem ipsum dolor sit amet',
            'real_name_2' => 'Lorem ipsum dolor sit amet',
            'email' => 'test2@example.com',
            'nickname' => 'Lorem ipsum dolor sit amet',
            'user_groups' => [
                '_ids' => [1]
            ],
        ];
        $this->post('/baser/admin/baser-core/users/add', $data);
        $query = $users->find()->where(['name' => 'etc']);
        $this->assertEquals(1, $query->count());
    }

    /**
     * Test beforeAddEvent
     */
    public function testBeforeAddEvent()
    {
        $this->enableSecurityToken();
        $this->enableCsrfToken();
        $this->entryEventToMock(self::EVENT_LAYER_CONTROLLER, 'BaserCore.Users.beforeAdd', function (Event $event) {
            $data = $event->getData('data');
            $data['name'] = 'beforeAdd';
            $event->setData('data', $data);
        });
        $data = [
            'name' => 'Test_test_Man2',
            'password_1' => 'Lorem ipsum dolor sit amet1',
            'password_2' => 'Lorem ipsum dolor sit amet1',
            'real_name_1' => 'Lorem ipsum dolor sit amet',
            'real_name_2' => 'Lorem ipsum dolor sit amet',
            'email' => 'test2@example.com',
            'nickname' => 'Lorem ipsum dolor sit amet',
            'user_groups' => [
                '_ids' => [1]
            ],
        ];
        $this->post('/baser/admin/baser-core/users/add', $data);
        $users = $this->getTableLocator()->get('BaserCore.Users');
        $query = $users->find()->where(['name' => 'beforeAdd']);
        $this->assertEquals(1, $query->count());
    }

    /**
     * Test beforeEdit method
     *
     * @return void
     */
    public function testBeforeEditEvent(): void
    {
        $this->entryEventToMock(self::EVENT_LAYER_CONTROLLER, 'BaserCore.Users.beforeEdit', function (Event $event) {
            $user = $event->getData('data');
            $user['name'] = 'Nghiem';
            $event->setData('data', $user);
        });
        $this->enableSecurityToken();
        $this->enableCsrfToken();
        $data = [
            'name' => 'testBeforeEditEvent'
        ];
        $this->post('/baser/admin/baser-core/users/edit/1', $data);
        $users = $this->getTableLocator()->get('BaserCore.Users');
        $query = $users->find()->where(['name' => 'Nghiem']);
        $this->assertEquals(1, $query->count());
    }

    /**
     * Test edit method
     *
     * @return void
     */
    public function testEdit()
    {
        $this->enableSecurityToken();
        $this->enableCsrfToken();
        $data = [
            'name' => 'Test_test_Man'
        ];
        $this->post('/baser/admin/baser-core/users/edit/1', $data);
        $this->assertResponseSuccess();

        // イベントテスト
        $this->entryEventToMock(self::EVENT_LAYER_CONTROLLER, 'BaserCore.Users.afterEdit', function(Event $event) {
            $user = $event->getData('user');
            $users = TableRegistry::getTableLocator()->get('BaserCore.Users');
            $user->name = 'etc';
            $users->save($user);
        });
        $data = [
            'id' => 1,
            'name' => 'Test_test_Man2',
            'password_1' => 'Lorem ipsum dolor sit amet1',
            'password_2' => 'Lorem ipsum dolor sit amet1',
            'real_name_1' => 'Lorem ipsum dolor sit amet',
            'real_name_2' => 'Lorem ipsum dolor sit amet',
            'email' => 'test2@example.com',
            'nickname' => 'Lorem ipsum dolor sit amet',
        ];
        $this->post('/baser/admin/baser-core/users/edit/1', $data);
        $users = $this->getTableLocator()->get('BaserCore.Users');
        $query = $users->find()->where(['name' => 'etc']);
        $this->assertEquals(1, $query->count());
    }

    /**
     * Test edit_password
     */
    public function testEdit_password()
    {
        $users = $this->getTableLocator()->get('BaserCore.Users');
        $user = $users->get(1);
        $beforePassword = $user->password;
        $this->enableSecurityToken();
        $this->enableCsrfToken();
        $data = [
            'password_1' => 'Testtest1234',
            'password_2' => 'Testtest1234',
        ];
        $this->post('/baser/admin/baser-core/users/edit_password', $data);
        $this->assertResponseSuccess();
        $user = $users->get(1);
        $this->assertNotEquals($beforePassword, $user->password);
    }

    /**
     * Test edit_password 外部URLへのオープンリダイレクトを拒否する（M-4 回帰テスト）
     */
    public function testEdit_password_preventsOpenRedirect()
    {
        $this->enableSecurityToken();
        $this->enableCsrfToken();
        $data = ['password_1' => 'Testtest1234', 'password_2' => 'Testtest1234'];
        // スキーム付き外部URLは拒否し、edit_password へ戻る
        $this->post('/baser/admin/baser-core/users/edit_password?redirect=' . rawurlencode('https://evil.example.com'), $data);
        $this->assertRedirect('/baser/admin/baser-core/users/edit_password');
    }

    /**
     * Test edit_password 同一サイト内の絶対パスへのリダイレクトは許可する（M-4 回帰テスト）
     */
    public function testEdit_password_allowsLocalRedirect()
    {
        $this->enableSecurityToken();
        $this->enableCsrfToken();
        $data = ['password_1' => 'Testtest1234', 'password_2' => 'Testtest1234'];
        $this->post('/baser/admin/baser-core/users/edit_password?redirect=/baser/admin/baser-core/contents/', $data);
        $this->assertRedirect('/baser/admin/baser-core/contents/');
    }

    /**
     * Test delete method
     *
     * @return void
     */
    public function testDelete()
    {
        $this->enableSecurityToken();
        $this->enableCsrfToken();
        $this->post('/baser/admin/baser-core/users/delete/2');
        $this->assertResponseSuccess();
        $this->assertRedirect([
            'plugin' => 'BaserCore',
            'prefix' => 'Admin',
            'controller' => 'users',
            'action' => 'index'
        ]);
    }

    /**
     * [ADMIN] 削除できないユーザーを削除しようとした場合
     *
     * 例外で落ちずに一覧へリダイレクトし、エラーメッセージを表示する
     */
    public function testDelete_notDeletableUser()
    {
        $this->enableSecurityToken();
        $this->enableCsrfToken();
        // ログイン中の自分自身（スーパーユーザー）は削除できない
        $this->post('/baser/admin/baser-core/users/delete/1');
        $this->assertResponseCode(302);
        $this->assertRedirect([
            'plugin' => 'BaserCore',
            'prefix' => 'Admin',
            'controller' => 'users',
            'action' => 'index'
        ]);
        $this->assertFlashMessage('データベース処理中にエラーが発生しました。特権エラーが発生しました。');
        $this->assertTrue($this->getTableLocator()->get('BaserCore.Users')->exists(['id' => 1]));
    }

    /**
     * [ADMIN] 管理者ログイン後ログアウト
     */
    public function testLogin()
    {
        $this->enableSecurityToken();
        $this->enableCsrfToken();
        $this->post('/baser/admin/baser-core/users/login');
        $this->assertResponseSuccess();
        $this->assertRedirect('/baser/admin');
    }

    /**
     * [ADMIN] 二段階認証コード入力
     */
    public function testLoginCode()
    {
        $this->enableSecurityToken();
        $this->enableCsrfToken();

        $sessionKey = Configure::read('BcPrefixAuth.Admin.sessionKey');

        // 認証セッション削除
        $this->session([$sessionKey => null]);

        // コード入力画面: 二段階認証用のセッションがない場合はログイン画面にリダイレクト
        $this->post('/baser/admin/baser-core/users/login_code');
        $this->assertRedirect('/baser/admin/baser-core/users/login');

        // ログイン画面: 二段階認証無効時はログイン成功
        $this->post('/baser/admin/baser-core/users/login',
            ['email' => 'testuser1@example.com', 'password' => 'password']);
        $this->assertRedirect('/baser/admin');
        $this->assertSessionHasKey($sessionKey);

        // ログイン画面: 二段階認証有効時は認証コード入力画面にリダイレクト
        $siteConfigsService = $this->getService(SiteConfigsServiceInterface::class);
        $siteConfigsService->setValue('use_two_factor_authentication', 1);
        $siteConfigsService->setValue('email', 'from@example.com');

        $this->post('/baser/admin/baser-core/users/login',
            ['email' => 'testuser1@example.com', 'password' => 'password']);
        $this->assertRedirect('/baser/admin/baser-core/users/login_code');
        $this->assertSessionNotHasKey($sessionKey);
        $this->session($this->getSession()->read());

        // コード入力画面: 再送信
        $this->post('/baser/admin/baser-core/users/login_code', ['resend' => 1]);
        $this->assertMailSentTo('testuser1@example.com');
        $this->assertMailContainsText('認証コード');

        // コード入力画面: 認証コード検証 失敗（総当たり対策で有効なコードが無効化される）
        $this->post('/baser/admin/baser-core/users/login_code', ['code' => 1234]);
        $this->assertResponseOk();

        // 失敗でコードが無効化されるため、クールダウン経過後に再送信して新しいコードを取得する
        \Cake\I18n\FrozenTime::setTestNow(\Cake\I18n\FrozenTime::now()->addSeconds(61));
        $this->post('/baser/admin/baser-core/users/login_code', ['resend' => 1]);

        // コード入力画面: 認証コード検証 成功
        $twoFactorAuthentication = $this->TwoFactorAuthentications->find()
            ->where(['is_verified' => 0])
            ->orderByDesc('modified')
            ->first();
        $this->post('/baser/admin/baser-core/users/login_code', ['code' => $twoFactorAuthentication->code]);
        $this->assertRedirect('/baser/admin');
        \Cake\I18n\FrozenTime::setTestNow();
    }

    /**
     * [ADMIN] 管理者ログイン後ログアウト
     */
    public function testLogout()
    {
        $this->get('/baser/admin/baser-core/users/logout');
        $this->assertRedirect('/baser/admin/baser-core/users/login');
    }

    /**
     * [ADMIN] 代理ログイン
     */
    public function testLogin_agent()
    {
        // 代理先 id:2 (operator)
        $this->get('/baser/admin/baser-core/users/login_agent/2');
        $this->assertEquals(1, $_SESSION['AuthAgent']['User']->id);
        $this->assertRedirect('/baser/admin');
    }

    /**
     * 代理ログインをしている場合、元のユーザーに戻る
     */
    public function testBack_agent()
    {
        $request = $this->loginAdmin($this->getRequest());
        $this->session(['AuthAgent.User' => $request->getAttribute('authentication')->getIdentity()->getOriginalData()]);
        $this->get('/baser/admin/baser-core/users/back_agent');
        $this->assertSession(null, 'AuthAgent');
        $this->assertRedirect('/baser/admin');
    }

    /**
     * test back_agent
     * 代理ログインしていない場合はエラーメッセージを表示してリダイレクトする
     */
    public function testBack_agent_without_agent()
    {
        $this->get('/baser/admin/baser-core/users/back_agent');
        $this->assertRedirect();
        $this->assertSession('対象データが見つかりません。', 'Flash.flash.0.message');
    }

    /**
     * test edit / login_agent
     * 数字以外の ID は 404
     */
    public function testEdit_non_numeric_id()
    {
        $this->get('/baser/admin/baser-core/users/edit/' . urlencode("1'"));
        $this->assertResponseCode(404);
        $this->get('/baser/admin/baser-core/users/login_agent/' . urlencode("1'"));
        $this->assertResponseCode(404);
    }

    /**
     * test delete
     * 数字以外の ID は 404
     */
    public function testDelete_non_numeric_id()
    {
        $this->enableSecurityToken();
        $this->enableCsrfToken();
        $this->post('/baser/admin/baser-core/users/delete/' . urlencode("1'"));
        $this->assertResponseCode(404);
    }

}
