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

namespace BaserCore\Test\TestCase\Controller\Api\Admin;

use BaserCore\Controller\Api\Admin\UsersController;
use BaserCore\Test\Scenario\LoginStoresScenario;
use BaserCore\Test\Scenario\SiteConfigsScenario;
use BaserCore\Test\Scenario\SitesScenario;
use BaserCore\Test\Scenario\UserGroupsScenario;
use BaserCore\Test\Scenario\UsersScenario;
use BaserCore\Test\Scenario\UsersUserGroupsScenario;
use BaserCore\TestSuite\BcTestCase;
use Cake\TestSuite\IntegrationTestTrait;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * BaserCore\Controller\Api\UsersController Test Case
 */
class UsersControllerTest extends BcTestCase
{
    use IntegrationTestTrait;
    use ScenarioAwareTrait;

    /**
     * Access Token
     * @var string
     */
    public $accessToken = null;

    /**
     * Refresh Token
     * @var null
     */
    public $refreshToken = null;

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
        $token = $this->apiLoginAdmin(1);
        $this->accessToken = $token['access_token'];
        $this->refreshToken = $token['refresh_token'];
    }

    /**
     * Tear Down
     *
     * @return void
     */
    public function tearDown(): void
    {
        parent::tearDown();
    }

    /**
     * test initialize
     * @return void
     */
    public function testInitialize(){
        $request = $this->getRequest('/baser/api/admin/baser-core/users/');
        $request = $this->loginAdmin($request);
        $usersController = new UsersController($request);
        $this->assertEquals($usersController->Authentication->getUnauthenticatedActions(), ['login']);
    }

    public function testLoginAndRefreshToken()
    {
        $this->get('/baser/api/admin/baser-core/users/login.json');
        $this->assertResponseCode(401);
        $this->post('/baser/api/admin/baser-core/users/login.json');
        $this->assertResponseCode(401);
        $this->post('/baser/api/admin/baser-core/users/login.json', ['email' => 'testuser1@example.com', 'password' => 'password']);
        $this->assertResponseOk();
        $this->assertFlashMessage('ようこそ、ニックネーム1さん。');
        $body = json_decode($this->_getBodyAsString());
        $this->get('/baser/api/admin/baser-core/users/refresh_token.json?token=' . $body->refresh_token);
        $this->assertResponseContains('access_token');
        // TRUST_PROXY 有効時、baserCMS の https 判定は X-Forwarded-Proto 等を参照するため、
        // HTTPS リクエスト（リバースプロキシ経由）を再現するため環境変数を設定する。
        $this->configRequest(['environment' => ['HTTP_X_FORWARDED_PROTO' => 'https']]);
        $this->post('https://localhost/baser/api/admin/baser-core/users/login.json', [
            'email' => 'testuser1@example.com',
            'password' => 'password',
            'saved' => 1
        ]);
        $loginStores = $this->getTableLocator()->get('BaserCore.LoginStores');
        $this->assertEquals(1, $loginStores->find()->where(['user_id' => 1])->count());
    }

    /**
     * Test index method
     *
     * @return void
     */
    public function testIndex()
    {
        $this->get('/baser/api/admin/baser-core/users/index.json?token=' . $this->accessToken);
        $this->assertResponseOk();
        $result = json_decode((string)$this->_response->getBody());
        $this->assertEquals('baser admin', $result->users[0]->name);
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
        $this->post('/baser/api/admin/baser-core/users/add.json?token=' . $this->accessToken, $data);
        $this->assertResponseSuccess();
        $users = $this->getTableLocator()->get('Users');
        $query = $users->find()->where(['name' => $data['name']]);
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
        $this->post('/baser/api/admin/baser-core/users/edit/1.json?token=' . $this->accessToken, $data);
        $this->assertResponseSuccess();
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
        $this->post('/baser/api/admin/baser-core/users/delete/2.json?token=' . $this->accessToken);
        $this->assertResponseSuccess();
    }

    /**
     * Test Delete 削除できないユーザーの場合
     */
    public function testDelete_notDeletableUser()
    {
        $this->enableSecurityToken();
        $this->enableCsrfToken();
        // ログイン中の自分自身（スーパーユーザー）は削除できない
        $this->post('/baser/api/admin/baser-core/users/delete/1.json?token=' . $this->accessToken);
        $this->assertResponseCode(400);
        $result = json_decode((string)$this->_response->getBody());
        $this->assertEquals('データベース処理中にエラーが発生しました。特権エラーが発生しました。', $result->message);
        $this->assertTrue($this->getTableLocator()->get('BaserCore.Users')->exists(['id' => 1]));
    }

    /**
     * Test View
     */
    public function testView()
    {
        $this->get('/baser/api/admin/baser-core/users/view/1.json?token=' . $this->accessToken);
        $this->assertResponseOk();
        $result = json_decode((string)$this->_response->getBody());
        $this->assertEquals('baser admin', $result->user->name);
    }

    /**
     * test refresh_token function
     * @return void
     */
    public function testRefreshToken(){
        $this->get('/baser/api/admin/baser-core/users/refresh_token.json');
        $this->assertResponseCode(401);

        $this->post('/baser/api/admin/baser-core/users/login.json', ['email' => 'testuser1@example.com', 'password' => 'password']);

        $body = json_decode($this->_getBodyAsString());
        $this->get('/baser/api/admin/baser-core/users/refresh_token.json?token=' . $body->refresh_token);
        $this->assertResponseContains('access_token');
    }
    /**
     * test Login
     * @return void
     */
    public function testLogin()
    {
        $this->get('/baser/api/admin/baser-core/users/login.json');
        $this->assertResponseCode(401);

        $this->post('/baser/api/admin/baser-core/users/login.json');
        $this->assertResponseCode(401);

        $this->post('/baser/api/admin/baser-core/users/login.json', ['email' => 'testuser1@example.com', 'password' => 'password']);
        $this->assertResponseOk();
        $this->assertFlashMessage('ようこそ、ニックネーム1さん。');
    }
}
