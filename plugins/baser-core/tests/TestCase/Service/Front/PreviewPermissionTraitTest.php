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

namespace BaserCore\Test\TestCase\Service\Front;

use BaserCore\Service\Front\PreviewPermissionTrait;
use BaserCore\Test\Factory\ContentFactory;
use BaserCore\Test\Factory\PermissionFactory;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use Cake\Core\Configure;
use Cake\Http\Exception\ForbiddenException;
use Cake\I18n\DateTime;
use Cake\Routing\Router;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * PreviewPermissionTraitTest
 */
class PreviewPermissionTraitTest extends BcTestCase
{

    use PreviewPermissionTrait;
    use ScenarioAwareTrait;

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        foreach(['users', 'user_groups', 'users_user_groups', 'permissions', 'permission_groups'] as $table) {
            $this->truncateTable($table);
        }
        $this->loadFixtureScenario(InitAppScenario::class);
        // 5: 何も許可していないグループ、6: 固定ページの編集だけを許可したグループ、7: 固定ページの編集だけを拒否したグループ
        foreach([5, 6, 7] as $id) {
            UserGroupFactory::make([
                'id' => $id, 'name' => 'group' . $id, 'title' => 'group' . $id, 'auth_prefix' => 'Admin',
                'auth_prefix_settings' => json_encode(['Admin' => ['type' => '2']]),
            ])->persist();
            UserFactory::make(['id' => $id, 'name' => 'user' . $id, 'email' => "user{$id}@example.com", 'status' => true])->persist();
            UsersUserGroupFactory::make(['user_id' => $id, 'user_group_id' => $id])->persist();
        }
        foreach([
            [6, 1, '/baser/admin/baser-core/pages/edit/*', 'POST', true],
            [7, 1, '/baser/admin/*', '*', true],
            [7, 2, '/baser/admin/baser-core/pages/edit/*', '*', false],
        ] as [$groupId, $sort, $url, $method, $auth]) {
            PermissionFactory::make([
                'user_group_id' => $groupId, 'sort' => $sort, 'url' => $url, 'method' => $method, 'auth' => $auth, 'status' => true,
            ])->persist();
        }
    }

    /**
     * ログインした状態にする
     */
    private function login(?int $userId): void
    {
        $request = $this->getRequest('/about');
        $key = Configure::read('BcPrefixAuth.Admin.sessionKey');
        $request->getSession()->delete($key);
        if ($userId) $request->getSession()->write($key, $this->getUser($userId));
        Router::setRequest($request);
    }

    /**
     * 確認を通るかどうかを取得する
     */
    private function passes(callable $callback): bool
    {
        try {
            $callback();
            return true;
        } catch (ForbiddenException) {
            return false;
        }
    }

    /**
     * test 編集画面を使えるユーザーだけが通る
     */
    #[DataProvider('userDataProvider')]
    public function testRequireEditScreen(?int $userId, bool $page, bool $folder)
    {
        $this->login($userId);
        $this->assertSame($page, $this->passes(fn() => $this->requireEditScreen('/baser-core/pages/edit/2')));
        $this->assertSame($folder, $this->passes(fn() => $this->requireEditScreen('/baser-core/content_folders/edit/2')));
    }

    public static function userDataProvider(): array
    {
        return [
            'システム管理者' => [1, true, true],
            '許可のないグループ' => [5, false, false],
            '編集を許可したグループ' => [6, true, false],
            '編集を拒否したグループ' => [7, false, true],
            'ログインしていない' => [null, false, false],
        ];
    }

    /**
     * test 公開中のコンテンツは、編集画面を使えなくても通る
     */
    public function testRequireEditScreenIfUnpublished()
    {
        $contents = [
            [['status' => true, 'publish_begin' => null, 'publish_end' => null], true],
            [['status' => false, 'publish_begin' => null, 'publish_end' => null], false],
            [['status' => true, 'publish_begin' => new DateTime('+1 day'), 'publish_end' => null], false],
            [['status' => true, 'publish_begin' => null, 'publish_end' => new DateTime('-1 day')], false],
        ];
        foreach($contents as [$fields, $expected]) {
            $content = ContentFactory::make($fields)->getEntity();
            foreach([1 => true, 5 => $expected] as $userId => $passes) {
                $this->login($userId);
                $this->assertSame($passes, $this->passes(
                    fn() => $this->requireEditScreenIfUnpublished($content, '/baser-core/pages/edit/2')
                ), $userId . ' ' . json_encode($fields));
            }
        }
    }

}
