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

namespace BcMcp\Test\TestCase\Mcp;

use BaserCore\TestSuite\BcTestCase;
use BcMcp\Mcp\PermissionManager;
use BcMcp\Test\TestSuite\McpTestTrait;
use Cake\Core\Configure;

/**
 * McpServerTest
 */
class McpServerTest extends BcTestCase
{

    use McpTestTrait;

    /**
     * 接頭辞ごとに期待する注釈
     *
     * @var array<string, array>
     */
    private const EXPECTED = [
        'get' => ['readOnlyHint' => true, 'openWorldHint' => false],
        'check' => ['readOnlyHint' => true, 'openWorldHint' => false],
        'diagnose' => ['readOnlyHint' => true, 'openWorldHint' => false],
        'add' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
        'edit' => ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false],
        'restore' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
        'copy' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
        'sort' => ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false],
        'clear' => ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false],
        'delete' => ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false],
    ];

    /**
     * tools/list を実行する
     *
     * @return array
     */
    private function listTools(): array
    {
        return $this->callMcp([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/list',
            'params' => ['_meta' => $this->modernMeta()],
        ], [
            'MCP-Protocol-Version' => '2026-07-28',
            'Mcp-Method' => 'tools/list',
        ]);
    }

    /**
     * test tools/list に全プラグインのツールが並ぶ
     */
    public function testToolsListContainsAllTools()
    {
        $response = $this->listTools();

        $this->assertArrayNotHasKey('error', $response, json_encode($response, JSON_UNESCAPED_UNICODE));
        $names = array_column($response['result']['tools'], 'name');

        // BcBlog
        $this->assertContains('addBlogPost', $names);
        $this->assertContains('getBlogContents', $names);
        $this->assertContains('addBlogCategory', $names);
        $this->assertContains('addBlogTag', $names);
        $this->assertContains('addImageUploadLink', $names);
        // BcCustomContent
        $this->assertContains('addCustomTable', $names);
        $this->assertContains('addCustomContent', $names);
        $this->assertContains('addCustomField', $names);
        $this->assertContains('addCustomEntry', $names);
        $this->assertContains('addCustomLink', $names);
        // BcMail
        $this->assertContains('addMailContent', $names);
        $this->assertContains('addMailField', $names);
        // BaserCore（固定ページ）
        $this->assertContains('getPages', $names);
        $this->assertContains('getPage', $names);
        $this->assertContains('addPage', $names);
        $this->assertContains('editPage', $names);
        $this->assertContains('deletePage', $names);
        // BaserCore（コンテンツフォルダ）
        $this->assertContains('getContentFolders', $names);
        $this->assertContains('getContentFolder', $names);
        $this->assertContains('addContentFolder', $names);
        $this->assertContains('editContentFolder', $names);
        $this->assertContains('deleteContentFolder', $names);
        // BaserCore
        $this->assertContains('serverInfo', $names);
        $this->assertContains('clearServerCache', $names);
        $this->assertContains('getOperationLogs', $names);
        $this->assertContains('getSiteConfigs', $names);
        $this->assertContains('editSiteConfigs', $names);
        $this->assertContains('getSites', $names);
        $this->assertContains('getSite', $names);
        $this->assertContains('addSite', $names);
        $this->assertContains('editSite', $names);
        // BcContentLink
        $this->assertContains('getContentLinks', $names);
        $this->assertContains('getContentLink', $names);
        $this->assertContains('addContentLink', $names);
        $this->assertContains('editContentLink', $names);
        $this->assertContains('deleteContentLink', $names);
        $this->assertContains('getContents', $names);
        $this->assertContains('getTrashContents', $names);
        $this->assertContains('restoreContent', $names);
        $this->assertContains('copyContent', $names);
        $this->assertContains('addContentAlias', $names);
        $this->assertContains('editContentAlias', $names);
        $this->assertContains('deleteContentAlias', $names);
        $this->assertContains('copyBlogPost', $names);
        $this->assertContains('sortContents', $names);
        $this->assertContains('getPreviewLink', $names);
        $this->assertContains('sortMailFields', $names);
        // BcSeo
        $this->assertContains('getSeoMeta', $names);
        $this->assertContains('editSeoMeta', $names);
        // BcThemeConfig
        $this->assertContains('getThemeConfigs', $names);
        $this->assertContains('editThemeConfigs', $names);
        // BcUploader
        foreach(['addFileUploadLink', 'getUploaderFiles', 'addUploaderFiles', 'editUploaderFile', 'deleteUploaderFile', 'getUploaderCategories'] as $name) {
            $this->assertContains($name, $names);
        }
    }

    /**
     * test tools/list の結果にキャッシュヒントが付与される
     *
     * 2026-07-28 では ttlMs / cacheScope が必須項目であり、SDK が付与する
     */
    public function testToolsListHasCacheHints()
    {
        $response = $this->listTools();

        $this->assertArrayHasKey('ttlMs', $response['result']);
        $this->assertArrayHasKey('cacheScope', $response['result']);
    }

    /**
     * test 全 result に resultType が付与される
     */
    public function testResultTypeIsComplete()
    {
        $response = $this->listTools();

        $this->assertEquals('complete', $response['result']['resultType']);
    }

    /**
     * test loginUserId が inputSchema に公開されていない
     *
     * 公開すると AI クライアントが他ユーザーの ID を指定できてしまう
     */
    public function testLoginUserIdIsNotExposed()
    {
        $response = $this->listTools();

        foreach($response['result']['tools'] as $tool) {
            $properties = $tool['inputSchema']['properties'] ?? [];
            $this->assertArrayNotHasKey(
                'loginUserId',
                $properties,
                "ツール {$tool['name']} の inputSchema に loginUserId が公開されています"
            );
        }
    }

    /**
     * test 編集ツールの inputSchema に初期値が宣言されていない
     *
     * 接続するアプリが初期値を補って送ると、利用者が指定していない項目まで
     * 初期値で上書きされてしまう
     */
    public function testEditToolsHaveNoDefaultInSchema()
    {
        $response = $this->listTools();

        $defaults = [];
        foreach($response['result']['tools'] as $tool) {
            if (!str_starts_with($tool['name'], 'edit')) continue;
            foreach($tool['inputSchema']['properties'] ?? [] as $property => $schema) {
                if (array_key_exists('default', $schema)) $defaults[] = $tool['name'] . '.' . $property;
            }
        }

        $this->assertSame([], $defaults, '編集ツールの inputSchema に初期値が宣言されています');
    }

    /**
     * test すべてのツールに、権限の判定に使う URL がある
     *
     * ない場合は、システム管理グループのユーザーでも実行できない
     */
    public function testAllToolsHavePermissionUrl()
    {
        $permissionManager = new PermissionManager();
        foreach($this->listTools()['result']['tools'] as $tool) {
            // 引数によって URL が変わるツールのため、ID を渡しておく
            $args = ['id' => 1, 'blogContentId' => 1, 'customTableId' => 1, 'mailContentId' => 1, 'type' => 'page'];
            $this->assertNotFalse($permissionManager->getPermissionUrl($tool['name'], $args), $tool['name']);
        }
    }

    /**
     * test 全ツールが接頭辞に応じた注釈を宣言している
     *
     * 注釈は接頭辞ごとに手で指定する方針のため、ツールを追加したときの
     * 付け忘れを検出する仕組みが要る。個別ツールごとではなく tools/list を
     * 走査して全数を確認する。
     *
     * 付け忘れ・値の取り違えに加え、余分な項目も検出する。
     */
    public function testAllToolsDeclareAnnotations()
    {
        $response = $this->listTools();
        $tools = $response['result']['tools'] ?? [];
        $this->assertNotEmpty($tools, 'ツール一覧を取得できませんでした');

        foreach($tools as $tool) {
            $name = $tool['name'];

            // serverInfo は接頭辞を持たないが読み取り専用
            $prefix = ($name === 'serverInfo')? 'get' : null;
            foreach(array_keys(self::EXPECTED) as $candidate) {
                if (str_starts_with($name, $candidate)) {
                    $prefix = $candidate;
                    break;
                }
            }

            $this->assertNotNull($prefix, "ツール {$name} の接頭辞が想定外です。注釈の割り当てを決めてください。");
            $this->assertArrayHasKey('annotations', $tool, "ツール {$name} に注釈がありません");

            // 期待する項目だけを個別に見ると、余分な項目（読み取り専用ツールに
            // destructiveHint が付いている等）を見逃す。配列全体を比較する。
            // title は任意項目のため比較から除く。
            $actual = $tool['annotations'];
            unset($actual['title']);
            ksort($actual);
            $expected = self::EXPECTED[$prefix];
            ksort($expected);

            $this->assertSame(
                $expected,
                $actual,
                sprintf(
                    'ツール %s の注釈が想定と異なります。期待: %s / 実際: %s',
                    $name,
                    json_encode($expected),
                    json_encode($actual)
                )
            );
        }
    }

    /**
     * test 公開しているツールの数が変わっていない
     *
     * スコープ整理でツールを増減させていないことの確認
     */
    public function testToolCount()
    {
        $response = $this->listTools();

        $this->assertCount(107, $response['result']['tools']);
    }

    /**
     * test ユーザーの追加と編集を有効にしたときのツール
     *
     * 初期状態では提供しないため、ツールの共通の決まりを有効にした状態でも確認する
     */
    public function testUserManagementTools()
    {
        Configure::write('BcMcp.allowUserManagement', true);
        try {
            $names = array_column($this->listTools()['result']['tools'], 'name');
            $this->assertCount(109, $names);
            foreach(['getUsers', 'getUser', 'getUserGroups', 'addUser', 'editUser'] as $name) {
                $this->assertContains($name, $names);
            }
            $this->testAllToolsDeclareAnnotations();
            $this->testEditToolsHaveNoDefaultInSchema();
            $this->testLoginUserIdIsNotExposed();
        } finally {
            Configure::write('BcMcp.allowUserManagement', false);
        }
    }

}
