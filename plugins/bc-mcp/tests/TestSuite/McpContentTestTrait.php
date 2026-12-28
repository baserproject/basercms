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

namespace BcMcp\Test\TestSuite;

use BaserCore\Test\Factory\ContentFactory;
use BaserCore\Test\Factory\PermissionFactory;
use BaserCore\Test\Factory\SiteFactory;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\Test\Scenario\RootContentScenario;
use BcMcp\Mcp\McpContext;
use BcMcp\Mcp\ToolAuthorizer;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * コンテンツ一覧のデータを扱うツールのテスト用ヘルパ
 */
trait McpContentTestTrait
{

    use ScenarioAwareTrait;
    use McpTestTrait;

    /**
     * サイトとサイトルートだけがある状態にして、管理者として操作する
     *
     * @param string[] $tables 追加で空にするテーブル
     */
    protected function setUpContents(array $tables = []): void
    {
        foreach(array_merge([
            'sites', 'users', 'user_groups', 'users_user_groups', 'permissions', 'permission_groups',
            'contents', 'content_folders', 'search_indexes', 'dblogs',
        ], $tables) as $table) {
            $this->truncateTable($table);
        }
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(RootContentScenario::class, 1, 1, null, null, '/');
        TableRegistry::getTableLocator()->get('BaserCore.Contents')->recover();
        // 操作者を本体のログインユーザーとして参照するために、リクエストが要る
        Router::setRequest($this->getRequest());
        McpContext::setLoginUserId(1);
    }

    /**
     * ツールを実行し、成功した結果を返す
     *
     * @param string $name ツール名
     * @param array $arguments 引数
     * @return array
     */
    protected function callOk(string $name, array $arguments): array
    {
        [$result, $isError] = $this->callMcpTool($name, $arguments);
        $dump = is_string($result)? $result : json_encode($result, JSON_UNESCAPED_UNICODE);
        $this->assertFalse($isError, $dump);
        $this->assertIsArray($result, $dump);
        $this->assertTrue(!is_string($result['content'] ?? null), $dump);
        return $result;
    }

    /**
     * ツールを実行し、エラーメッセージを返す
     *
     * @param string $name ツール名
     * @param array $arguments 引数
     * @return string
     */
    protected function callNg(string $name, array $arguments): string
    {
        [$result, $isError] = $this->callMcpTool($name, $arguments);
        if ($isError) return is_string($result)? $result : json_encode($result, JSON_UNESCAPED_UNICODE);
        $this->assertIsString($result['content'] ?? null, json_encode($result, JSON_UNESCAPED_UNICODE));
        return $result['content'];
    }

    /**
     * アクセスルールで制限されたユーザーに切り替える
     *
     * @param array $urls 許可する管理 API の URL をキー、メソッドを値とした配列
     */
    protected function loginAsOperator(array $urls): void
    {
        UserGroupFactory::make([
            'id' => 2,
            'name' => 'operators',
            'title' => 'operators',
            'auth_prefix' => 'Admin,Api/Admin',
            'auth_prefix_settings' => json_encode(['Admin' => ['type' => '2'], 'Api/Admin' => ['type' => '2']]),
        ])->persist();
        UserFactory::make(['id' => 2, 'name' => 'operator', 'email' => 'operator@example.com', 'status' => true])->persist();
        UsersUserGroupFactory::make(['user_id' => 2, 'user_group_id' => 2])->persist();
        foreach($urls as $url => $method) {
            PermissionFactory::make([
                'user_group_id' => 2, 'url' => $url, 'method' => $method, 'auth' => true, 'status' => true,
            ])->persist();
        }
        McpContext::setLoginUserId(2);
    }

    /**
     * コンテンツをデータベースから取得する
     *
     * @param int $contentId コンテンツID
     * @param bool $withDeleted ゴミ箱も対象にするかどうか
     * @return \Cake\Datasource\EntityInterface|null
     */
    protected function findContent(int $contentId, bool $withDeleted = false)
    {
        $query = TableRegistry::getTableLocator()->get('BaserCore.Contents')->find();
        if ($withDeleted) $query->applyOptions(['withDeleted']);
        return $query->where(['Contents.id' => $contentId])->first();
    }

    /**
     * サイトID 2 のサイトと、そのサイトルート（コンテンツID 100）を作成する
     */
    protected function addOtherSite(): void
    {
        SiteFactory::make(['id' => 2, 'main_site_id' => null, 'name' => 'en', 'alias' => 'en', 'title' => 'en', 'status' => true])->persist();
        ContentFactory::make([
            'id' => 100, 'plugin' => 'BaserCore', 'type' => 'ContentFolder', 'entity_id' => 100, 'site_id' => 2,
            'parent_id' => null, 'site_root' => true, 'name' => 'en', 'title' => 'en', 'url' => '/en/', 'status' => true,
            'self_status' => true, 'lft' => 101, 'rght' => 102, 'level' => 0,
        ])->persist();
        TableRegistry::getTableLocator()->get('BaserCore.Contents')->recover();
    }

    /**
     * 書き込みの許可と、アクセスルールに従うことを確かめる
     *
     * @param array $reads 読み取りのツール名と引数の組
     * @param array $writes 書き込みのツール名と引数の組
     * @param string $allowedUrl アクセスルールで許可する管理 API の URL
     * @param string $allowedTool $allowedUrl で使えるようになるツール名
     */
    protected function assertToolPermissions(array $reads, array $writes, string $allowedUrl, string $allowedTool): void
    {
        $original = $_ENV['USE_CORE_ADMIN_API'] ?? null;
        $_ENV['USE_CORE_ADMIN_API'] = 'true';
        try {
            $authorizer = new ToolAuthorizer();
            foreach($reads as [$tool, $args]) {
                $this->assertTrue($authorizer->isAuthorized(1, $tool, $args, 'mcp:read'), $tool);
            }
            foreach($writes as [$tool, $args]) {
                $this->assertFalse($authorizer->isAuthorized(1, $tool, $args, 'mcp:read'), $tool);
                $this->assertTrue($authorizer->isAuthorized(1, $tool, $args, 'mcp:write'), $tool);
            }
            $this->loginAsOperator([$allowedUrl => 'POST']);
            $authorizer = new ToolAuthorizer();
            foreach($writes as [$tool, $args]) {
                $this->assertSame($tool === $allowedTool, $authorizer->isAuthorized(2, $tool, $args, 'mcp:write'), $tool);
            }
        } finally {
            if ($original === null) unset($_ENV['USE_CORE_ADMIN_API']);
            else $_ENV['USE_CORE_ADMIN_API'] = $original;
        }
    }

    /**
     * ツリー構造が壊れていないことを確かめる
     */
    protected function assertTreeIsValid(): void
    {
        $numbers = [];
        foreach(TableRegistry::getTableLocator()->get('BaserCore.Contents')->find()->all() as $content) {
            $this->assertLessThan($content->rght, $content->lft, $content->title);
            $numbers[] = $content->lft;
            $numbers[] = $content->rght;
        }
        $this->assertSame(count($numbers), count(array_unique($numbers)));
    }

}
