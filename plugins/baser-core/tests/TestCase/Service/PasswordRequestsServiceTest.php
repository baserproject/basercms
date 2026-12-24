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

namespace BaserCore\Test\TestCase\Service;

use BaserCore\Error\BcException;
use BaserCore\Service\PasswordRequestsService;
use BaserCore\Service\PasswordRequestsServiceInterface;
use BaserCore\Test\Factory\PasswordRequestFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Factory\SiteConfigFactory;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\Test\Scenario\SmallSetContentsScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcContainerTrait;
use Cake\Core\Configure;
use Cake\Datasource\Exception\RecordNotFoundException;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * PasswordRequestsServiceTest
 * @property PasswordRequestsService $service
 */
class PasswordRequestsServiceTest extends BcTestCase
{

    /**
     * Trait
     */
    use BcContainerTrait;
    use ScenarioAwareTrait;

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->service = $this->getService(PasswordRequestsServiceInterface::class);
    }

    /**
     * Tear down
     */
    public function tearDown(): void
    {
        parent::tearDown();
        unset($this->service);
    }

    /**
     * Test getEnableRequestData
     */
    public function testGetEnableRequestData()
    {
        UserFactory::make(['id' => 1])->persist();
        PasswordRequestFactory::make(['id' => 3, 'user_id' => 1, 'request_key' => 'testkey1'])->persist();
        $passwordRequest = $this->service->getEnableRequestData('testkey1');
        $this->assertEquals(3, $passwordRequest->id);
    }

    /**
     * Test updatePassword
     */
    public function testUpdatePassword()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        PasswordRequestFactory::make(['id' => 3, 'user_id' => 1, 'request_key' => 'testkey1'])->persist();
        $usersTable = $this->getTableLocator()->get('BaserCore.Users');
        // 変更前のパスワードを取得
        $user = $usersTable
            ->find()
            ->where(['id' => 1])
            ->first();
        $beforePassword = $user->password;

        $passwordRequest = $this->service->get(3);
        $this->assertNotEmpty($this->service->updatePassword($passwordRequest, [
            'password_1' => 'Testtest1234',
            'password_2' => 'Testtest1234'
        ]));

        $passwordRequest = $this->service->PasswordRequests
            ->find()
            ->where(['id' => 3])
            ->first();
        $this->assertEquals(1, $passwordRequest->used);

        // 変更後のパスワードを取得して比較
        $user = $usersTable
            ->find()
            ->where(['id' => 1])
            ->first();
        $afterPassword = $user->password;

        $this->assertNotEquals($beforePassword, $afterPassword);

        // 変更後のパスワードでログイン
        $this->enableSecurityToken();
        $this->enableCsrfToken();
        $this->post(Configure::read('BcPrefixAuth.Admin.loginAction'), [
            'email' => 'admin@example.com',
            'password' => 'Testtest1234'
        ]);
        $this->assertSession(1, 'AuthAdmin.id');
    }

    /**
     * test updatePassword - パスワード以外の項目（所属グループ・メールアドレス等）を更新できないこと
     *
     * パスワード再発行は未認証で到達できるため、送信データに user_groups や email を含めても
     * 反映されず、パスワードだけが更新されることを確認する。
     */
    public function testUpdatePassword_ignoresOtherFields()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        UserGroupFactory::make(['id' => 2, 'name' => 'operators', 'title' => 'operators', 'auth_prefix' => 'Admin'])->persist();
        UserFactory::make(['id' => 2, 'name' => 'operator', 'email' => 'operator@example.com', 'status' => true])->persist();
        UsersUserGroupFactory::make(['user_id' => 2, 'user_group_id' => 2])->persist();
        PasswordRequestFactory::make(['id' => 4, 'user_id' => 2, 'request_key' => 'testkey2'])->persist();

        $passwordRequest = $this->service->get(4);
        $result = $this->service->updatePassword($passwordRequest, [
            'password_1' => 'Testtest1234',
            'password_2' => 'Testtest1234',
            'id' => 1,
            'email' => 'attacker@example.com',
            'name' => 'attacker',
            'status' => false,
            'user_groups' => ['_ids' => [1]],
        ]);
        $this->assertNotEmpty($result);

        $user = $this->getTableLocator()->get('BaserCore.Users')->get(2, contain: ['UserGroups']);
        $this->assertEquals('operator@example.com', $user->email);
        $this->assertEquals('operator', $user->name);
        $this->assertTrue((bool)$user->status);
        $this->assertEquals([2], array_map(fn($g) => $g->id, $user->user_groups));
        // 管理者（id=1）は変更されていない
        $admin = $this->getTableLocator()->get('BaserCore.Users')->get(1);
        $this->assertEquals('admin@example.com', $admin->email);
    }

    /**
     * test getNew
     */
    public function testGetNew()
    {
        $this->assertEmpty($this->service->getNew()->toArray());
    }

    /**
     * test update
     */
    public function testUpdate()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(SmallSetContentsScenario::class);
        $this->getRequest();
        UserFactory::make(['email' => 'foo@example.com'])->persist();
        SiteConfigFactory::make(['name' => 'email', 'value' => 'bar@example.com'])->persist();
        SiteConfigFactory::make(['name' => 'formal_name', 'value' => 'name'])->persist();

        // 正常系
        $result = $this->service->update($this->service->getNew(), ['email' => 'foo@example.com']);
        $this->assertStringContainsString('パスワードの再発行手続きを受け付けました', $result['message']);
        $this->assertStringContainsString('From: name <bar@example.com>', $result['headers']);

        // ユーザーが存在しない
        $this->expectException(RecordNotFoundException::class);
        $this->service->update($this->service->getNew(), ['email' => 'non@example.com']);
    }

    /**
     * test get
     */
    public function testGet()
    {
        PasswordRequestFactory::make(['id' => 1])->persist();
        $this->assertEquals(1, $this->service->get(1)->id);
    }

    /**
     * test update - 利用状態が無効のユーザーは受け付けないこと
     */
    public function testUpdate_disabledUser()
    {
        UserFactory::make(['id' => 2, 'email' => 'disabled@example.com'])->suspended()->persist();
        try {
            $this->service->update($this->service->getNew(), ['email' => 'disabled@example.com']);
            $this->fail('例外が発生していません。');
        } catch (RecordNotFoundException) {
        }
        $this->assertEquals(0, $this->service->PasswordRequests->find()->count());
    }

    /**
     * test getEnableRequestData - 発行後にユーザーが無効になった・削除された場合は取得できないこと
     */
    public function testGetEnableRequestData_unavailableUser()
    {
        UserFactory::make(['id' => 2])->suspended()->persist();
        PasswordRequestFactory::make(['id' => 3, 'user_id' => 2, 'request_key' => 'disabled'])->persist();
        PasswordRequestFactory::make(['id' => 4, 'user_id' => 999, 'request_key' => 'deleted'])->persist();
        $this->assertNull($this->service->getEnableRequestData('disabled'));
        $this->assertNull($this->service->getEnableRequestData('deleted'));
        $this->assertNull($this->service->getEnableRequestData('notexists'));
    }

    /**
     * test updatePassword - 利用状態が無効のユーザーのパスワードは変更しないこと
     */
    public function testUpdatePassword_disabledUser()
    {
        UserFactory::make(['id' => 2])->suspended()->persist();
        PasswordRequestFactory::make(['id' => 3, 'user_id' => 2, 'request_key' => 'disabled'])->persist();
        $usersTable = $this->getTableLocator()->get('BaserCore.Users');
        $before = $usersTable->get(2)->password;
        try {
            $this->service->updatePassword($this->service->get(3), [
                'password_1' => 'Testtest1234',
                'password_2' => 'Testtest1234'
            ]);
            $this->fail('例外が発生していません。');
        } catch (BcException) {
        }
        $this->assertEquals($before, $usersTable->get(2)->password);
        $this->assertEquals(0, $this->service->get(3)->used);
    }

}
