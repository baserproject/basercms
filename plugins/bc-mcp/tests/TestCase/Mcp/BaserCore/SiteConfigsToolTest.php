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

namespace BcMcp\Test\TestCase\Mcp\BaserCore;

use BaserCore\Service\SiteConfigsServiceInterface;
use BaserCore\Test\Factory\PermissionFactory;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcContainerTrait;
use BcMcp\Mcp\McpContext;
use BcMcp\Mcp\ToolAuthorizer;
use BcMcp\Test\TestSuite\McpTestTrait;
use BcWidgetArea\Test\Factory\WidgetAreaFactory;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * SiteConfigsToolTest
 */
class SiteConfigsToolTest extends BcTestCase
{

    use BcContainerTrait;
    use McpTestTrait;
    use ScenarioAwareTrait;

    /**
     * 変更前の設定値
     */
    private const INITIAL = [
        'address' => '福岡県',
        'google_analytics_id' => '',
        'widget_area' => '1',
        'use_contents_folder_forbidden' => '0',
        'admin_list_num' => '10',
        'login_credit' => '1',
        'admin_side_banner' => '1',
        'editor_enter_br' => '0',
        'email' => 'admin@example.com',
        'smtp_user' => 'smtp-user',
        'google_maps_api_key' => 'maps-key',
        'version' => '5.4.4',
    ];

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        foreach(['users', 'user_groups', 'users_user_groups', 'permissions', 'permission_groups', 'site_configs', 'widget_areas', 'dblogs'] as $table) {
            $this->truncateTable($table);
        }
        $this->loadFixtureScenario(InitAppScenario::class);
        UserGroupFactory::make([
            'id' => 2, 'name' => 'operators', 'title' => 'operators', 'auth_prefix' => 'Admin,Api/Admin',
            'auth_prefix_settings' => json_encode(['Admin' => ['type' => '2'], 'Api/Admin' => ['type' => '2']]),
        ])->persist();
        UserFactory::make(['id' => 2, 'name' => 'operator', 'email' => 'operator@example.com', 'status' => true])->persist();
        UsersUserGroupFactory::make(['user_id' => 2, 'user_group_id' => 2])->persist();
        WidgetAreaFactory::make(['id' => 1, 'name' => '標準'])->persist();
        WidgetAreaFactory::make(['id' => 2, 'name' => 'ブログ用'])->persist();
        TableRegistry::getTableLocator()->get('BaserCore.SiteConfigs')->saveKeyValue(self::INITIAL);
        $this->getService(SiteConfigsServiceInterface::class)->clearCache();
        Router::setRequest($this->getRequest('/bc-mcp'));
        McpContext::setLoginUserId(1);
    }

    /**
     * Tear down
     */
    public function tearDown(): void
    {
        McpContext::clear();
        $this->getService(SiteConfigsServiceInterface::class)->clearCache();
        parent::tearDown();
    }

    /**
     * データベースの設定値のうち、setUp で用意した項目を取得する
     *
     * @return array
     */
    private function getStored(): array
    {
        $values = TableRegistry::getTableLocator()->get('BaserCore.SiteConfigs')->getKeyValue();
        $stored = [];
        foreach(self::INITIAL as $key => $value) {
            $stored[$key] = $values[$key];
        }
        return $stored;
    }

    /**
     * test getSiteConfigs は対象の8項目だけを返す
     */
    public function testGetSiteConfigs()
    {
        [$result, $isError] = $this->callMcpTool('getSiteConfigs', []);
        $this->assertFalse($isError);
        $this->assertSame([
            'address' => '福岡県',
            'googleAnalyticsId' => '',
            'widgetArea' => 1,
            'useContentsFolderForbidden' => false,
            'adminListNum' => 10,
            'loginCredit' => true,
            'adminSideBanner' => true,
            'editorEnterBr' => false,
        ], $result);
    }

    /**
     * test editSiteConfigs で全項目を変更し、返された変更前の値で元に戻せる
     */
    public function testEditAllAndRestore()
    {
        [$result, $isError] = $this->callMcpTool('editSiteConfigs', [
            'address' => '東京都千代田区1-1',
            'googleAnalyticsId' => 'G-ABC1234567',
            'widgetArea' => 2,
            'useContentsFolderForbidden' => true,
            'adminListNum' => 50,
            'loginCredit' => false,
            'adminSideBanner' => false,
            'editorEnterBr' => true,
        ]);
        $this->assertFalse($isError);
        $this->assertCount(8, $result['changed']);
        $this->assertSame(['before' => 1, 'after' => 2], $result['changed']['widgetArea']);
        $this->assertSame(['before' => true, 'after' => false], $result['changed']['loginCredit']);
        $this->assertSame([
            'address' => '東京都千代田区1-1',
            'google_analytics_id' => 'G-ABC1234567',
            'widget_area' => '2',
            'use_contents_folder_forbidden' => '1',
            'admin_list_num' => '50',
            'login_credit' => '0',
            'admin_side_banner' => '0',
            'editor_enter_br' => '1',
        ] + self::INITIAL, $this->getStored());

        [, $isError] = $this->callMcpTool('editSiteConfigs', array_column(
            array_map(fn($name, $value) => [$name, $value['before']], array_keys($result['changed']), $result['changed']), 1, 0
        ));
        $this->assertFalse($isError);
        $this->assertSame(self::INITIAL, $this->getStored());
    }

    /**
     * test 指定していない項目と同じ値の項目は変更されず、操作ログに変更前後が残る
     */
    public function testEditPartially()
    {
        [$result, ] = $this->callMcpTool('editSiteConfigs', ['address' => '大阪府', 'adminListNum' => 10]);
        $this->assertSame(['address'], array_keys($result['changed']));
        $this->assertSame(['address' => '大阪府'] + self::INITIAL, $this->getStored());

        $dblogs = TableRegistry::getTableLocator()->get('BaserCore.Dblogs')->find()->all()->toList();
        $this->assertCount(1, $dblogs);
        $this->assertSame(1, $dblogs[0]->user_id);
        $this->assertStringContainsString('「福岡県」→「大阪府」', $dblogs[0]->message);

        // 変更がなければ、保存も記録もしない
        [$result, ] = $this->callMcpTool('editSiteConfigs', ['address' => '大阪府']);
        $this->assertSame([], $result['changed']);
        $this->assertSame(1, TableRegistry::getTableLocator()->get('BaserCore.Dblogs')->find()->count());
    }

    /**
     * test 0 を指定すると、標準ウィジェットエリアが「なし」になる
     */
    public function testEditWidgetAreaNone()
    {
        [$result, ] = $this->callMcpTool('editSiteConfigs', ['widgetArea' => 0]);
        $this->assertSame(['before' => 1, 'after' => 0], $result['changed']['widgetArea']);
        $this->assertSame('', $this->getStored()['widget_area']);
    }

    /**
     * test 誤った値が1つでもあれば、正しい項目も保存されない
     */
    #[DataProvider('invalidDataProvider')]
    public function testEditInvalid(array $arguments, string $message)
    {
        [$result, ] = $this->callMcpTool('editSiteConfigs', ['loginCredit' => false] + $arguments);
        $this->assertStringContainsString($message, $result['content']);
        $this->assertSame(self::INITIAL, $this->getStored());
    }

    public static function invalidDataProvider(): array
    {
        return [
            '住所が長い' => [['address' => str_repeat('あ', 256)], 'address'],
            '住所に改行' => [['address' => "福岡県\n福岡市"], 'address'],
            'GAの形式' => [['googleAnalyticsId' => 'UA-1234-1'], 'googleAnalyticsId'],
            'GAにタグ' => [['googleAnalyticsId' => 'G-1"><script>'], 'googleAnalyticsId'],
            'GAの末尾に改行' => [['googleAnalyticsId' => "G-ABC1234567\n"], 'googleAnalyticsId'],
            'GAが長い' => [['googleAnalyticsId' => 'G-' . str_repeat('A', 15)], 'googleAnalyticsId'],
            '存在しないウィジェットエリア' => [['widgetArea' => 99], 'widgetArea'],
            '選べない件数' => [['adminListNum' => 30], 'adminListNum'],
        ];
    }

    /**
     * test 対象外の項目は指定しても変更されない
     */
    public function testEditIgnoresOtherConfigs()
    {
        $others = ['email' => 'evil@example.com', 'version' => '9.9.9', 'smtp_user' => 'evil', 'site_url' => 'https://evil.example.com/'];
        $this->callMcpTool('editSiteConfigs', $others);
        $this->assertSame(self::INITIAL, $this->getStored());

        $this->callMcpTool('editSiteConfigs', ['adminListNum' => 20] + $others);
        $this->assertSame('admin@example.com', $this->getStored()['email']);
        $this->assertSame('5.4.4', $this->getStored()['version']);
        $this->assertSame('smtp-user', $this->getStored()['smtp_user']);
    }

    /**
     * test 項目を1つも指定しないとエラーになる
     */
    public function testEditWithoutArguments()
    {
        [$result, ] = $this->callMcpTool('editSiteConfigs', []);
        $this->assertStringContainsString('1つ以上', $result['content']);
    }

    /**
     * test 許可の範囲
     */
    public function testPermission()
    {
        $env = $_ENV['USE_CORE_ADMIN_API'] ?? null;
        $_ENV['USE_CORE_ADMIN_API'] = 'true';
        try {
            $authorizer = new ToolAuthorizer();
            $this->assertTrue($authorizer->isAuthorized(1, 'getSiteConfigs', [], 'mcp:read'));
            $this->assertFalse($authorizer->isAuthorized(1, 'editSiteConfigs', [], 'mcp:read'));
            $this->assertTrue($authorizer->isAuthorized(1, 'editSiteConfigs', [], 'mcp:write'));
            $this->assertFalse($authorizer->isAuthorized(2, 'getSiteConfigs', [], 'mcp:write'));
            $this->assertFalse($authorizer->isAuthorized(2, 'editSiteConfigs', [], 'mcp:write'));
        } finally {
            if ($env === null) {
                unset($_ENV['USE_CORE_ADMIN_API']);
            } else {
                $_ENV['USE_CORE_ADMIN_API'] = $env;
            }
        }
    }

    /**
     * test ほかのグループは、アクセスルールで許可していても使えない
     */
    public function testNotAdmin()
    {
        foreach(['view' => 'GET', 'edit' => 'POST'] as $action => $method) {
            PermissionFactory::make([
                'user_group_id' => 2, 'url' => "/baser/api/admin/baser-core/site_configs/{$action}.json",
                'method' => $method, 'auth' => true, 'status' => true
            ])->persist();
        }
        foreach([2, null] as $userId) {
            McpContext::setLoginUserId($userId);
            [$result, ] = $this->callMcpTool('getSiteConfigs', []);
            $this->assertStringContainsString('システム管理グループ', $result['content']);
            $this->assertArrayNotHasKey('address', $result);
            [$result, ] = $this->callMcpTool('editSiteConfigs', ['address' => '大阪府']);
            $this->assertStringContainsString('システム管理グループ', $result['content']);
        }
        $this->assertSame(self::INITIAL, $this->getStored());
    }

}
