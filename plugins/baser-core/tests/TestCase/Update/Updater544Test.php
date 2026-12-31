<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.4.4
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BaserCore\Test\TestCase\Update;

use BaserCore\Model\Entity\Permission;
use BaserCore\Service\PermissionsServiceInterface;
use BaserCore\Test\Factory\PermissionFactory;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcUpdateLog;
use Cake\Core\Configure;
use Cake\Core\Plugin;

/**
 * 5.4.4 アップデーターのテスト
 */
class Updater544Test extends BcTestCase
{

    /**
     * tearDown
     */
    public function tearDown(): void
    {
        // アップデーターが記録したログを後続のテストに残さない
        BcUpdateLog::clear();
        parent::tearDown();
    }

    /**
     * 「ゴミ箱から戻す」のアクセスルールの method が GET から POST に書き換わること
     * それ以外のルールは変更しないこと
     */
    public function test_updateTrashReturnPermissionMethod()
    {
        PermissionFactory::make(['id' => 1, 'user_group_id' => 2, 'url' => '/baser/api/admin/baser-core/contents/trash_return/*.json', 'method' => 'GET', 'auth' => true])->persist();
        PermissionFactory::make(['id' => 2, 'user_group_id' => 2, 'url' => '/baser/api/admin/baser-core/contents/exists/*.json', 'method' => 'GET', 'auth' => true])->persist();
        PermissionFactory::make(['id' => 3, 'user_group_id' => 3, 'url' => '/baser/api/admin/baser-core/contents/trash_return/*.json', 'method' => '*', 'auth' => true])->persist();
        PermissionFactory::make(['id' => 4, 'user_group_id' => 3, 'url' => '/baser/admin/baser-core/contents/trash_return/*', 'method' => 'POST', 'auth' => true])->persist();

        include Plugin::path('BaserCore') . 'config' . DS . 'update' . DS . '5.4.4' . DS . 'updater.php';

        $permissions = $this->getTableLocator()->get('BaserCore.Permissions');
        $this->assertEquals('POST', $permissions->get(1)->method);
        $this->assertEquals('GET', $permissions->get(2)->method);
        $this->assertEquals('*', $permissions->get(3)->method);
        $this->assertEquals('POST', $permissions->get(4)->method);

        // 再実行しても変わらない
        include Plugin::path('BaserCore') . 'config' . DS . 'update' . DS . '5.4.4' . DS . 'updater.php';
        $this->assertEquals('POST', $permissions->get(1)->method);
    }

    /**
     * 初期のアクセスルール（config/permission.php）の「ゴミ箱から戻す」が、
     * コントローラーの受け付けるメソッドと同じ POST になっていること
     */
    public function test_permissionDefinition()
    {
        Configure::load('BaserCore.permission', 'baser');
        $item = Configure::read('permission.ContentsApi.items.TrashReturn');
        Configure::delete('permission');
        $this->assertEquals('POST', $item['method']);

        // 初期のルールのまま、POST のリクエストが許可されること
        $permission = new Permission(['url' => $item['url'], 'auth' => $item['auth'], 'method' => $item['method']]);
        $permissionsService = $this->getService(PermissionsServiceInterface::class);
        $this->assertTrue($permissionsService->isAuthorized(1, '/baser/api/admin/baser-core/contents/trash_return/1.json', 'POST', [$permission]));
    }

}
