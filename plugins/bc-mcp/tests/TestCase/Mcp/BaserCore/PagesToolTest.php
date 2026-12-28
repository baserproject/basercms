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

use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\Test\Scenario\RootContentScenario;
use BaserCore\TestSuite\BcTestCase;
use BcMcp\Mcp\BaserCore\PagesTool;
use BcMcp\Mcp\McpContext;
use BcMcp\Service\TemporaryImageService;
use BcMcp\Test\TestSuite\McpTestTrait;
use Cake\ORM\TableRegistry;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use Laminas\Diactoros\UploadedFile;

/**
 * PagesToolTest
 */
class PagesToolTest extends BcTestCase
{

    use ScenarioAwareTrait;
    use McpTestTrait;

    /**
     * 作成したアップロード用リンクのトークン
     *
     * @var string[]
     */
    private $tokens = [];

    /**
     * テスト前からあるアイキャッチのファイル
     *
     * @var string[]
     */
    private $existingFiles = [];

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        // 固定ページの保存は afterSave で検索インデックスなど複数のテーブルへ
        // 書き込むため、前のテストのデータが残ると一意制約に衝突する。
        // シナリオ読み込みの前に明示的に空にする。
        foreach([
            'sites', 'users', 'user_groups', 'users_user_groups',
            'contents', 'content_folders', 'pages', 'search_indexes', 'dblogs',
        ] as $table) {
            $this->truncateTable($table);
        }
        $this->loadFixtureScenario(InitAppScenario::class);
        // 親フォルダを省略した場合の配置先となるサイトルートを用意する
        $this->loadFixtureScenario(RootContentScenario::class, 1, 1, null, null, '/');
        // ファクトリで作成したノードは lft / rght が整合しないため、
        // TreeBehavior が辿れるようツリーを再構築する
        TableRegistry::getTableLocator()->get('BaserCore.Contents')->recover();
        McpContext::setLoginUserId(1);
        $this->existingFiles = $this->getEyeCatchFiles();
    }

    /**
     * Tear down
     */
    public function tearDown(): void
    {
        McpContext::clear();
        foreach($this->tokens as $token) (new TemporaryImageService())->delete($token);
        foreach($this->getNewEyeCatchFiles() as $file) unlink($file);
        parent::tearDown();
    }

    /**
     * test addPage で固定ページが登録できる
     *
     * 固定ページは pages テーブルと contents テーブルの複合構造であり、
     * 本文は pages.contents、タイトルや URL はコンテンツ情報に保存される
     */
    public function testAddPage()
    {
        [$result, $isError] = $this->callMcpTool('addPage', [
            'title' => '会社概要',
            'name' => 'about',
            'content' => '<p>会社概要のページです。</p>',
            'status' => 1,
        ]);

        $this->assertFalse($isError, 'ツールの実行に失敗しました。' . (is_string($result)? $result : json_encode($result, JSON_UNESCAPED_UNICODE)));
        $this->assertArrayHasKey('id', $result, json_encode($result, JSON_UNESCAPED_UNICODE));
        // 本文は pages.contents に保存される
        $this->assertEquals('<p>会社概要のページです。</p>', $result['contents']);
        // タイトルと URL はコンテンツ情報に保存される
        $this->assertEquals('会社概要', $result['content']['title']);
        $this->assertEquals('about', $result['content']['name']);
        // plugin と type はツール側で補われる
        $this->assertEquals('BaserCore', $result['content']['plugin']);
        $this->assertEquals('Page', $result['content']['type']);
        $this->assertTrue((bool)$result['content']['self_status']);
    }

    /**
     * test editPage で固定ページが編集できる
     */
    public function testEditPage()
    {
        [$added] = $this->callMcpTool('addPage', [
            'title' => '編集前',
            'name' => 'before-edit',
            'content' => '<p>編集前の本文</p>',
        ]);

        [$result, $isError] = $this->callMcpTool('editPage', [
            'id' => $added['id'],
            'title' => '編集後',
            'content' => '<p>編集後の本文</p>',
        ]);

        $this->assertFalse($isError, 'ツールの実行に失敗しました。' . (is_string($result)? $result : json_encode($result, JSON_UNESCAPED_UNICODE)));
        $this->assertEquals('編集後', $result['content']['title']);
        $this->assertEquals('<p>編集後の本文</p>', $result['contents']);
        // 指定しなかった項目は変更されない
        $this->assertEquals('before-edit', $result['content']['name']);
    }

    /**
     * test getPages と getPage で固定ページを取得できる
     */
    public function testGetPages()
    {
        [$added] = $this->callMcpTool('addPage', [
            'title' => '取得テスト',
            'name' => 'get-test',
            'content' => '<p>取得テストの本文</p>',
        ]);

        [$list, $listError] = $this->callMcpTool('getPages', ['limit' => 10]);
        $this->assertFalse($listError, is_string($list)? $list : json_encode($list, JSON_UNESCAPED_UNICODE));
        // 他の一覧系ツールと同じ data / pagination 形式で返る
        $this->assertNotEmpty($list['data']);
        $this->assertEquals(1, $list['pagination']['page']);
        $this->assertEquals(10, $list['pagination']['limit']);
        $this->assertEquals(count($list['data']), $list['pagination']['count']);

        [$single, $singleError] = $this->callMcpTool('getPage', ['id' => $added['id']]);
        $this->assertFalse($singleError, is_string($single)? $single : json_encode($single, JSON_UNESCAPED_UNICODE));
        $this->assertEquals('取得テスト', $single['content']['title']);
        $this->assertEquals('<p>取得テストの本文</p>', $single['contents']);
    }

    /**
     * test getPages はキーワードで本文を検索できる
     */
    public function testGetPagesWithKeyword()
    {
        $this->callMcpTool('addPage', [
            'title' => 'キーワード対象',
            'name' => 'keyword-target',
            'content' => '<p>特別な検索語を含む本文</p>',
        ]);
        $this->callMcpTool('addPage', [
            'title' => 'キーワード対象外',
            'name' => 'keyword-other',
            'content' => '<p>関係のない本文</p>',
        ]);

        [$list, $isError] = $this->callMcpTool('getPages', ['keyword' => '特別な検索語']);

        $this->assertFalse($isError, is_string($list)? $list : json_encode($list, JSON_UNESCAPED_UNICODE));
        $this->assertCount(1, $list['data']);
        $this->assertEquals('キーワード対象', $list['data'][0]['content']['title']);
    }

    /**
     * test deletePage で固定ページが削除できる
     *
     * PagesService::delete() は完全削除であり、pages と contents の
     * レコードがいずれも消える（ゴミ箱にも残らない）
     */
    public function testDeletePage()
    {
        [$added] = $this->callMcpTool('addPage', [
            'title' => '削除対象',
            'name' => 'to-be-deleted',
            'content' => '<p>削除対象の本文</p>',
        ]);

        [$result, $isError] = $this->callMcpTool('deletePage', ['id' => $added['id']]);
        $this->assertFalse($isError, is_string($result)? $result : json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertEquals('削除対象', $result['title']);

        // 本文は残り、ゴミ箱に入る
        $this->assertEquals('<p>削除対象の本文</p>', TableRegistry::getTableLocator()->get('BaserCore.Pages')->get($added['id'])->contents);
        $contents = TableRegistry::getTableLocator()->get('BaserCore.Contents');
        $this->assertEquals(0, $contents->find()->where(['Contents.id' => $added['content']['id']])->count());
        $this->assertNotNull($contents->find()->applyOptions(['withDeleted'])
            ->where(['Contents.id' => $added['content']['id']])->first()->deleted_date);
        // 削除済みのため取得できない。
        // BaseMcpTool::executeWithErrorHandling() が例外を戻り値へ包むため、
        // MCP レベルの isError にはならず content にエラーメッセージが入る
        [$notFound] = $this->callMcpTool('getPage', ['id' => $added['id']]);
        $this->assertStringContainsString(
            'Record not found',
            $notFound['content'] ?? '',
            '削除したページが取得できてしまいました。' . json_encode($notFound, JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * test siteId を省略した場合はメインサイトに作成される
     *
     * 固定ページは Content が必須で、Content にはサイトの指定が必須である。
     * 省略時は ID の決め打ちではなくメインサイトを解決する
     */
    public function testAddPageResolvesMainSite()
    {
        $mainSiteId = TableRegistry::getTableLocator()->get('BaserCore.Sites')->getRootMain()->id;

        [$result, $isError] = $this->callMcpTool('addPage', [
            'title' => 'サイト解決テスト',
            'name' => 'main-site-resolution',
            'content' => '<p>本文</p>',
        ]);

        $this->assertFalse($isError, is_string($result)? $result : json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertEquals($mainSiteId, $result['content']['site_id']);
        // 親フォルダはそのサイトのルートになる
        $this->assertNotEmpty($result['content']['parent_id']);
    }

    /**
     * test siteId を明示した場合はそのサイトに作成される
     */
    public function testAddPageWithExplicitSiteId()
    {
        [$result, $isError] = $this->callMcpTool('addPage', [
            'title' => 'サイト指定テスト',
            'name' => 'explicit-site',
            'content' => '<p>本文</p>',
            'siteId' => 1,
        ]);

        $this->assertFalse($isError, is_string($result)? $result : json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertEquals(1, $result['content']['site_id']);
    }

    /**
     * test addPage で公開期間が保存される
     *
     * publish_begin / publish_end は、保存時に self_publish_begin / self_publish_end と
     * 親フォルダの公開期間から計算し直される
     */
    public function testAddPageWithPublishPeriod()
    {
        [$added] = $this->callMcpTool('addPage', [
            'title' => '公開期間テスト',
            'name' => 'publish-period',
            'publishBegin' => '2026-06-01 00:00:00',
            'publishEnd' => '2026-12-31 00:00:00',
        ]);
        $this->assertArrayHasKey('id', $added, json_encode($added, JSON_UNESCAPED_UNICODE));

        [$saved] = $this->callMcpTool('getPage', ['id' => $added['id']]);
        foreach(['self_publish_begin', 'publish_begin'] as $column) {
            $this->assertStringStartsWith('2026-06-01', (string)$saved['content'][$column], $column);
        }
        foreach(['self_publish_end', 'publish_end'] as $column) {
            $this->assertStringStartsWith('2026-12-31', (string)$saved['content'][$column], $column);
        }
    }

    /**
     * test editPage は公開終了日時だけの変更でも前後関係を確認する
     */
    public function testEditPageChecksPublishPeriod()
    {
        [$added] = $this->callMcpTool('addPage', [
            'title' => '公開期間テスト',
            'name' => 'publish-period',
            'publishBegin' => '2026-06-01 00:00:00',
        ]);
        $getContent = fn() => $this->callMcpTool('getPage', ['id' => $added['id']])[0]['content'];

        // 開始日時より前の終了日時は保存されない
        [$result] = $this->callMcpTool('editPage', ['id' => $added['id'], 'publishEnd' => '2026-01-01 00:00:00']);
        $this->assertArrayNotHasKey('id', $result);
        $this->assertNull($getContent()['self_publish_end']);

        // 正しい終了日時なら、開始日時を保ったまま保存できる
        $this->callMcpTool('editPage', ['id' => $added['id'], 'publishEnd' => '2026-12-31 00:00:00']);
        $content = $getContent();
        $this->assertStringStartsWith('2026-06-01', (string)$content['publish_begin']);
        $this->assertStringStartsWith('2026-12-31', (string)$content['publish_end']);

        // 終了日時より後の開始日時も保存されない
        [$result] = $this->callMcpTool('editPage', ['id' => $added['id'], 'publishBegin' => '2027-01-01 00:00:00']);
        $this->assertArrayNotHasKey('id', $result);

        // 公開期間を指定しない編集では変更されない
        $this->callMcpTool('editPage', ['id' => $added['id'], 'title' => '変更後']);
        $content = $getContent();
        $this->assertEquals('変更後', $content['title']);
        $this->assertStringStartsWith('2026-06-01', (string)$content['self_publish_begin']);
        $this->assertStringStartsWith('2026-12-31', (string)$content['self_publish_end']);
    }

    /**
     * アイキャッチの保存先にあるファイルを取得する
     *
     * @return string[]
     */
    private function getEyeCatchFiles(): array
    {
        return glob(WWW_ROOT . 'files' . DS . 'contents' . DS . '*.*') ?: [];
    }

    /**
     * テストで増えたアイキャッチのファイルを取得する
     *
     * @return string[]
     */
    private function getNewEyeCatchFiles(): array
    {
        return array_values(array_diff($this->getEyeCatchFiles(), $this->existingFiles));
    }

    /**
     * 専用ページから画像を上げ、eyeCatch に指定する値を返す
     *
     * @param int $userId
     * @return string
     */
    private function uploadImage(int $userId = 1): string
    {
        $service = new TemporaryImageService();
        $token = $this->tokens[] = $service->create($userId)['token'];
        $path = tempnam(sys_get_temp_dir(), 'bcmcp');
        imagepng(imagecreatetruecolor(400, 300), $path);
        $service->store($token, $userId, new UploadedFile($path, filesize($path), UPLOAD_ERR_OK, 'photo.png', 'image/png'));
        return TemporaryImageService::VALUE_PREFIX . $token;
    }

    /**
     * アイキャッチ付きの固定ページを追加する
     *
     * @return array addPage の結果
     */
    private function addPageWithEyeCatch(): array
    {
        [$page, $isError] = $this->callMcpTool('addPage', [
            'title' => '会社概要', 'name' => 'about', 'eyeCatch' => $this->uploadImage()
        ]);
        $this->assertFalse($isError);
        return $page;
    }

    /**
     * 保存されているコンテンツ情報を取得する
     *
     * @param int $pageId
     * @return \Cake\Datasource\EntityInterface
     */
    private function getSavedContent(int $pageId)
    {
        return TableRegistry::getTableLocator()->get('BaserCore.Contents')->find()
            ->where(['type' => 'Page', 'entity_id' => $pageId])->firstOrFail();
    }

    /**
     * test 上げた画像をアイキャッチにして、固定ページを追加する
     */
    public function testAddPageWithEyeCatch()
    {
        $page = $this->addPageWithEyeCatch();

        $eyeCatch = $this->getSavedContent($page['id'])->eyecatch;
        $this->assertStringEndsWith('.png', $eyeCatch);
        $this->assertSame($eyeCatch, $page['content']['eyecatch']);
        // 元の画像と、サムネイル2種類ができる
        $this->assertFileExists(WWW_ROOT . 'files' . DS . 'contents' . DS . $eyeCatch);
        $this->assertCount(3, $this->getNewEyeCatchFiles());
        // 使った画像は片付ける
        $this->assertNull((new TemporaryImageService())->find($this->tokens[0], 1));
    }

    /**
     * test data: URI をアイキャッチにして、固定ページを追加する
     */
    public function testAddPageWithBase64EyeCatch()
    {
        ob_start();
        imagepng(imagecreatetruecolor(40, 30));
        $eyeCatch = 'data:image/png;base64,' . base64_encode(ob_get_clean());
        [$page, $isError] = $this->callMcpTool('addPage', ['title' => '会社概要', 'name' => 'about', 'eyeCatch' => $eyeCatch]);

        $this->assertFalse($isError);
        $this->assertFileExists(WWW_ROOT . 'files' . DS . 'contents' . DS . $this->getSavedContent($page['id'])->eyecatch);
    }

    /**
     * test アイキャッチを差し替える
     */
    public function testEditPageReplacesEyeCatch()
    {
        $page = $this->addPageWithEyeCatch();
        $before = file_get_contents(WWW_ROOT . 'files' . DS . 'contents' . DS . $page['content']['eyecatch']);

        $service = new TemporaryImageService();
        $token = $this->tokens[] = $service->create(1)['token'];
        $path = tempnam(sys_get_temp_dir(), 'bcmcp');
        imagejpeg(imagecreatetruecolor(500, 200), $path);
        $service->store($token, 1, new UploadedFile($path, filesize($path), UPLOAD_ERR_OK, 'new.jpg', 'image/jpeg'));
        [, $isError] = $this->callMcpTool('editPage', [
            'id' => $page['id'], 'eyeCatch' => TemporaryImageService::VALUE_PREFIX . $token
        ]);

        $this->assertFalse($isError);
        $content = $this->getSavedContent($page['id']);
        $this->assertSame('会社概要', $content->title);
        $this->assertStringEndsWith('.jpg', $content->eyecatch);
        $this->assertNotSame($before, file_get_contents(WWW_ROOT . 'files' . DS . 'contents' . DS . $content->eyecatch));
        // 前の画像は残らない
        $this->assertCount(3, $this->getNewEyeCatchFiles());
    }

    /**
     * test アイキャッチは、省略すると変わらず、空文字を指定すると外れる
     */
    public function testEditPageKeepsOrRemovesEyeCatch()
    {
        $page = $this->addPageWithEyeCatch();

        $this->callMcpTool('editPage', ['id' => $page['id'], 'title' => '会社案内']);
        $content = $this->getSavedContent($page['id']);
        $this->assertSame(['会社案内', $page['content']['eyecatch']], [$content->title, $content->eyecatch]);
        $this->assertCount(3, $this->getNewEyeCatchFiles());

        [$result, $isError] = $this->callMcpTool('editPage', ['id' => $page['id'], 'eyeCatch' => '']);
        $this->assertFalse($isError);
        $this->assertEmpty($result['content']['eyecatch']);
        $content = $this->getSavedContent($page['id']);
        $this->assertSame('会社案内', $content->title);
        $this->assertEmpty($content->eyecatch);
        $this->assertCount(0, $this->getNewEyeCatchFiles());
    }

    /**
     * test 使えない画像を指定すると、固定ページを変更せずにエラーを返す
     *
     * 以前は、値を捨てたまま保存して成功を返し、編集では元のアイキャッチも外れていた
     */
    public function testInvalidEyeCatchDoesNotChangePage()
    {
        $page = $this->addPageWithEyeCatch();
        $used = TemporaryImageService::VALUE_PREFIX . $this->tokens[0];
        $others = $this->uploadImage(2);
        $pages = TableRegistry::getTableLocator()->get('BaserCore.Pages');
        $count = $pages->find()->count();

        foreach([$used, $others, 'photo.png', 'http://127.0.0.1:1/photo.png'] as $eyeCatch) {
            [$result, ] = $this->callMcpTool('addPage', ['title' => '別のページ', 'eyeCatch' => $eyeCatch]);
            $this->assertArrayNotHasKey('id', $result, $eyeCatch);
            [$result, ] = $this->callMcpTool('editPage', ['id' => $page['id'], 'title' => '変更', 'eyeCatch' => $eyeCatch]);
            $this->assertArrayNotHasKey('id', $result, $eyeCatch);
        }

        $this->assertSame($count, $pages->find()->count());
        $content = $this->getSavedContent($page['id']);
        $this->assertSame(['会社概要', $page['content']['eyecatch']], [$content->title, $content->eyecatch]);
        $this->assertCount(3, $this->getNewEyeCatchFiles());
    }

    /**
     * test 保存に失敗しても、今のアイキャッチは変わらず、同じ画像でやり直せる
     */
    public function testRetryEyeCatchAfterSaveError()
    {
        $page = $this->addPageWithEyeCatch();
        $image = $this->uploadImage();

        [$result, ] = $this->callMcpTool('editPage', [
            'id' => $page['id'], 'title' => str_repeat('あ', 256), 'eyeCatch' => $image
        ]);
        $this->assertArrayNotHasKey('id', $result);
        $this->assertSame($page['content']['eyecatch'], $this->getSavedContent($page['id'])->eyecatch);
        $this->assertFileExists(WWW_ROOT . 'files' . DS . 'contents' . DS . $page['content']['eyecatch']);

        [, $isError] = $this->callMcpTool('editPage', ['id' => $page['id'], 'eyeCatch' => $image]);
        $this->assertFalse($isError);
        $this->assertFileExists(WWW_ROOT . 'files' . DS . 'contents' . DS . $this->getSavedContent($page['id'])->eyecatch);
    }

    /**
     * test 権限チェック用のURL
     */
    public function testGetPermissionUrl()
    {
        $this->assertEquals(
            ['POST' => '/baser-core/pages/add.json'],
            PagesTool::getPermissionUrl('addPage')
        );
        $this->assertEquals(
            ['POST' => '/baser-core/pages/edit/3.json'],
            PagesTool::getPermissionUrl('editPage', ['id' => 3])
        );
        $this->assertEquals(
            ['POST' => '/baser-core/pages/delete/3.json'],
            PagesTool::getPermissionUrl('deletePage', ['id' => 3])
        );
        $this->assertEquals(
            ['GET' => '/baser-core/pages/index.json'],
            PagesTool::getPermissionUrl('getPages')
        );
        $this->assertEquals(
            ['GET' => '/baser-core/pages/view/3.json'],
            PagesTool::getPermissionUrl('getPage', ['id' => 3])
        );
        // id が無い編集・削除・取得は権限チェックの対象にできない
        $this->assertFalse(PagesTool::getPermissionUrl('editPage'));
        $this->assertFalse(PagesTool::getPermissionUrl('unknownAction'));
    }

}
