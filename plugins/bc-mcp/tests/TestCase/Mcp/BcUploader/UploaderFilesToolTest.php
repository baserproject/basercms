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

namespace BcMcp\Test\TestCase\Mcp\BcUploader;

use BaserCore\Error\BcException;
use BaserCore\Test\Factory\PageFactory;
use BaserCore\Test\Factory\PermissionFactory;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcFolder;
use BcBlog\Test\Factory\BlogPostFactory;
use BcMcp\Mcp\McpContext;
use BcMcp\Mcp\PermissionManager;
use BcMcp\Service\TemporaryFileService;
use BcMcp\Test\TestSuite\McpTestTrait;
use BcUploader\Test\Factory\UploaderCategoryFactory;
use BcUploader\Test\Factory\UploaderConfigFactory;
use Cake\Core\Plugin;
use Cake\ORM\TableRegistry;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use Laminas\Diactoros\UploadedFile;

/**
 * UploaderFilesToolTest
 *
 * リンクから上げたファイルの登録・検索・編集・差し替え・削除を tools/call と同じ経路で確認する
 */
class UploaderFilesToolTest extends BcTestCase
{
    use McpTestTrait;
    use ScenarioAwareTrait;

    /**
     * @var string ファイルの保存先
     */
    private $dir = WWW_ROOT . 'files' . DS . 'uploads' . DS;

    /**
     * @var bool テストを始める前に、保存先があったかどうか
     */
    private $dirExists;

    /**
     * @var string[]
     */
    private $filesBefore;

    /**
     * @var string[]
     */
    private $tokens = [];

    /**
     * set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->dirExists = is_dir($this->dir);
        $this->filesBefore = $this->listFiles();
        $this->getRequest('/');
        McpContext::setLoginUserId(1);
    }

    /**
     * tear down
     */
    public function tearDown(): void
    {
        McpContext::clear();
        foreach($this->tokens as $token) (new TemporaryFileService())->delete($token);
        foreach(array_diff($this->listFiles(), $this->filesBefore) as $file) unlink($this->dir . $file);
        if (!$this->dirExists) (new BcFolder($this->dir))->delete();
        parent::tearDown();
    }

    /**
     * 保存先のファイルの一覧
     */
    private function listFiles(): array
    {
        $files = array_merge(glob($this->dir . '*'), glob($this->dir . 'limited' . DS . '*'));
        return array_map(fn($file) => substr($file, strlen($this->dir)), array_values(array_filter($files, 'is_file')));
    }

    /**
     * リンクを作り、ファイルを上げて、ツールに渡す値を返す
     */
    private function upload(array $files, int $userId = 1): string
    {
        $service = new TemporaryFileService();
        $token = $this->tokens[] = $service->create($userId)['token'];
        foreach($files as $name => $content) {
            $path = tempnam(sys_get_temp_dir(), 'bcmcp');
            file_put_contents($path, $content);
            $service->store($token, $userId, new UploadedFile($path, strlen($content), UPLOAD_ERR_OK, $name));
        }
        return 'file:' . $token;
    }

    /**
     * ファイルを1個登録する
     */
    private function add(array $args): array
    {
        $result = $this->success('addUploaderFiles', $args);
        $this->assertCount(1, $result['data']);
        return $result['data'][0];
    }

    /**
     * ツールを実行して、成功した結果を返す
     */
    private function success(string $tool, array $args): array
    {
        [$result, $isError] = $this->callMcpTool($tool, $args);
        $this->assertFalse($isError || array_keys((array)$result) === ['content'], json_encode($result, JSON_UNESCAPED_UNICODE));
        return $result;
    }

    /**
     * ツールを実行して、エラーメッセージを返す
     */
    private function getError(string $tool, array $args): string
    {
        [$result, $isError] = $this->callMcpTool($tool, $args);
        $this->assertTrue($isError || array_keys((array)$result) === ['content'], json_encode($result, JSON_UNESCAPED_UNICODE));
        return json_encode($result, JSON_UNESCAPED_UNICODE);
    }

    /**
     * PNG 画像
     */
    private function png(int $width): string
    {
        ob_start();
        imagepng(imagecreatetruecolor($width, 10));
        return ob_get_clean();
    }

    /**
     * test リンクから上げたファイルを登録する
     */
    public function testAddUploaderFiles()
    {
        $link = $this->success('addFileUploadLink', []);
        $this->tokens[] = substr($link['file'], 5);
        $this->assertStringEndsWith('/baser/admin/bc-mcp/file_uploads/' . $this->tokens[0], $link['url']);
        $this->assertStringContainsString('pdf', $link['limits']);
        $this->assertStringContainsString('まだ上がっていません', $this->getError('addUploaderFiles', ['file' => $link['file']]));

        $tmpFiles = glob(sys_get_temp_dir() . DS . 'upload_*');
        $file = $this->upload(['会社 案内&<2026>.pdf' => '%PDF-1', 'photo.png' => $this->png(10)]);
        $result = $this->success('addUploaderFiles', ['file' => $file]);
        $this->assertArrayNotHasKey('errors', $result);
        [$pdf, $png] = $result['data'];
        $this->assertStringEndsWith('.pdf', $pdf['name']);
        $this->assertStringContainsString('会社 案内', $pdf['name']);
        $this->assertStringEqualsFile($this->dir . $pdf['name'], '%PDF-1');
        $this->assertSame([6, 1, null, null], [$pdf['size'], $pdf['userId'], $pdf['categoryId'], $pdf['publishBegin']]);
        $this->assertStringEndsWith('/files/uploads/' . rawurlencode($pdf['name']), $pdf['url']);
        $this->assertStringStartsWith('<a href="/files/uploads/', $pdf['html']);
        $this->assertStringStartsWith('<img src="/files/uploads/photo.png" alt="photo.png"', $png['html']);

        // 取り出した複製を残さず、上げたファイルは1回だけ使える
        $this->assertSame($tmpFiles, glob(sys_get_temp_dir() . DS . 'upload_*'));
        $this->assertStringContainsString('見つからない', $this->getError('addUploaderFiles', ['file' => $file]));

        // 名前と説明の指定。同じ名前には番号が付く
        $category = UploaderCategoryFactory::make(['name' => '資料'])->persist();
        $args = ['name' => '案内', 'description' => '"最新"の<案内>', 'categoryId' => $category->id];
        $this->add(['file' => $this->upload(['a.pdf' => '%PDF-2'])] + $args);
        $second = $this->add(['file' => $this->upload(['a.pdf' => '%PDF-3'])] + $args);
        $this->assertMatchesRegularExpression('/\A案内_+\d+\.pdf\z/u', $second['name']);
        $this->assertSame([$args['description'], $category->id], [$second['description'], $second['categoryId']]);
        $this->assertStringContainsString('>&quot;最新&quot;の&lt;案内&gt;</a>', $second['html']);
        $this->assertStringEqualsFile($this->dir . '案内.pdf', '%PDF-2');
        $result = $this->success('addUploaderFiles', ['file' => $this->upload(['a.txt' => 'a', 'b.txt' => 'b']), 'name' => 'メモ']);
        $this->assertSame(['メモ_1.txt', 'メモ_2.txt'], array_column($result['data'], 'name'));

        $result = $this->success('getUploaderCategories', []);
        $this->assertSame([['id' => $category->id, 'name' => '資料']], $result['data']);
    }

    /**
     * test 登録できない場合
     */
    public function testAddUploaderFilesError()
    {
        $file = $this->upload(['a.pdf' => '%PDF-1']);
        $this->assertStringContainsString('長すぎます', $this->getError('addUploaderFiles', ['file' => $file, 'name' => str_repeat('あ', 51)]));
        $this->assertStringContainsString('カテゴリが見つかりません', $this->getError('addUploaderFiles', ['file' => $file, 'categoryId' => 999]));
        $this->assertStringContainsString('公開開始日時の形式', $this->getError('addUploaderFiles', ['file' => $file, 'publishBegin' => 'いつか']));
        $this->assertStringContainsString('より後に', $this->getError('addUploaderFiles', [
            'file' => $file, 'publishBegin' => '2026-02-01 00:00:00', 'publishEnd' => '2026-01-01 00:00:00'
        ]));
        $this->assertStringContainsString('見つからない', $this->getError('addUploaderFiles', ['file' => $this->upload(['a.pdf' => '%PDF-1'], 2)]));
        $this->assertStringContainsString('URLを指定', $this->getError('addUploaderFiles', ['file' => '/etc/passwd']));
        // サーバーの内側の URL
        $this->getError('addUploaderFiles', ['file' => 'http://127.0.0.1/a.pdf']);
        $this->assertSame($this->filesBefore, $this->listFiles());

        // 失敗しても、同じファイルでやり直せる。壊れたファイルだけが失敗する
        $file = $this->upload(['a.pdf' => '%PDF-1', 'b.pdf' => '%PDF-2']);
        unlink(TMP . 'bc_mcp' . DS . 'files' . DS . hash('sha256', substr($file, 5)) . '.1.img');
        $result = $this->success('addUploaderFiles', ['file' => $file]);
        $this->assertSame(['b.pdf'], array_column($result['data'], 'name'));
        $this->assertSame([$file . '/1'], array_column($result['errors'], 'file'));
    }

    /**
     * test 検索する
     */
    public function testGetUploaderFiles()
    {
        $category = UploaderCategoryFactory::make(['name' => '資料'])->persist();
        $this->add(['file' => $this->upload(['検索1.pdf' => '%PDF-1']), 'categoryId' => $category->id]);
        $this->add(['file' => $this->upload(['検索2.png' => $this->png(10)])]);
        $this->add(['file' => $this->upload(['a.txt' => 'a']), 'description' => '検索3']);
        $getNames = fn(array $args) => array_column($this->success('getUploaderFiles', $args)['data'], 'name');
        $this->assertSame(['a.txt', '検索2.png', '検索1.pdf'], $getNames(['keyword' => '検索']));
        $this->assertSame(['検索2.png'], $getNames(['type' => 'image']));
        $this->assertSame(['検索1.pdf'], $getNames(['type' => 'other', 'categoryId' => $category->id]));
        $result = $this->success('getUploaderFiles', ['limit' => 2, 'page' => 2]);
        $this->assertSame(['検索1.pdf'], array_column($result['data'], 'name'));
        $this->assertSame(['page' => 2, 'limit' => 2, 'count' => 1, 'total' => 3], $result['pagination']);
    }

    /**
     * test 編集と差し替え
     */
    public function testEditUploaderFile()
    {
        $file = $this->add(['file' => $this->upload(['案内.png' => $this->png(10)]), 'description' => '案内図']);
        $id = $file['id'];
        $this->assertStringContainsString('変更する項目', $this->getError('editUploaderFile', ['id' => $id]));
        $this->assertStringContainsString('見つかりません', $this->getError('editUploaderFile', ['id' => 999, 'description' => 'a']));

        // 指定した項目だけを変える
        $result = $this->success('editUploaderFile', ['id' => $id, 'publishEnd' => '2020-01-01 00:00:00']);
        $this->assertSame(['案内.png', '案内図'], [$result['name'], $result['description']]);
        $this->assertStringStartsWith('2020-01-01T00:00:00', $result['publishEnd']);
        // 公開期間を付けると、直接開けない場所に移る
        $this->assertFileExists($this->dir . 'limited' . DS . '.htaccess');
        $this->assertFileExists($this->dir . 'limited' . DS . '案内.png');
        $this->assertFileDoesNotExist($this->dir . '案内.png');
        $this->assertStringContainsString('より後に', $this->getError('editUploaderFile', ['id' => $id, 'publishBegin' => '2021-01-01 00:00:00']));

        // 公開期間を付けたまま差し替えても、公開の場所には出ない
        $getWidth = fn(string $path) => getimagesize($this->dir . $path)[0];
        $result = $this->success('editUploaderFile', ['id' => $id, 'file' => $this->upload(['b.png' => $this->png(20)])]);
        $this->assertSame([$file['name'], $file['url'], '案内図'], [$result['name'], $result['url'], $result['description']]);
        $this->assertSame(20, $getWidth('limited' . DS . '案内.png'));
        $this->assertFileDoesNotExist($this->dir . '案内.png');

        // 公開期間を外すと、元の場所に戻る。同時に差し替えてもよい
        $result = $this->success('editUploaderFile', ['id' => $id, 'publishEnd' => '', 'file' => $this->upload(['c.png' => $this->png(30)])]);
        $this->assertNull($result['publishEnd']);
        $this->assertSame(30, $getWidth('案内.png'));
        $this->assertFileDoesNotExist($this->dir . 'limited' . DS . '案内.png');
        $this->success('editUploaderFile', ['id' => $id, 'file' => $this->upload(['d.png' => $this->png(40)])]);
        $this->assertSame(40, $getWidth('案内.png'));
        $this->assertCount(1, array_filter($this->listFiles(), fn($name) => !str_contains($name, '__') && str_contains($name, '案内')));

        // 差し替えられない場合は、元のまま残る
        $this->assertStringContainsString('拡張子が同じ', $this->getError('editUploaderFile', ['id' => $id, 'file' => $this->upload(['a.pdf' => '%PDF-1'])]));
        $this->assertStringContainsString('複数のファイル', $this->getError('editUploaderFile', [
            'id' => $id, 'file' => $this->upload(['a.png' => $this->png(1), 'b.png' => $this->png(2)])
        ]));
        $this->assertSame(40, $getWidth('案内.png'));
    }

    /**
     * test 公開期間を付けたファイルは、保存の途中でも、直接開ける場所に置かない
     */
    public function testNeverExposeLimitedFile()
    {
        $table = TableRegistry::getTableLocator()->get('BcUploader.UploaderFiles');
        $exposed = [];
        $check = function() use (&$exposed) {
            foreach(glob($this->dir . '期間*') as $path) {
                // 差し替える前の画像（幅10）は、はじめから公開しているので除く
                if (getimagesize($path)[0] !== 10) $exposed[] = basename($path);
            }
        };
        foreach(['Model.beforeSave', 'Model.afterSave', 'Model.afterSaveCommit'] as $event) {
            foreach([-100, 100] as $priority) $table->getEventManager()->on($event, ['priority' => $priority], $check);
        }

        // 登録
        $file = $this->add([
            'file' => $this->upload(['期間.png' => $this->png(20)]), 'description' => '予告',
            'publishBegin' => '2040-01-01 00:00:00', 'publishEnd' => '2040-02-01 00:00:00',
        ]);
        $this->assertSame('予告', $file['description']);
        $this->assertStringStartsWith('2040-01-01T00:00:00', $file['publishBegin']);
        $this->assertFileExists($this->dir . 'limited' . DS . '期間.png');
        // 同じ名前のファイルを登録しても、上書きしない
        $second = $this->add(['file' => $this->upload(['期間.png' => $this->png(10)])]);
        $this->assertNotSame('期間.png', $second['name']);
        $this->assertFileExists($this->dir . $second['name']);
        $this->assertSame(20, getimagesize($this->dir . 'limited' . DS . '期間.png')[0]);

        // 公開しているファイルを、公開期間と同時に差し替える
        $this->success('editUploaderFile', [
            'id' => $second['id'], 'file' => $this->upload(['b.png' => $this->png(30)]), 'publishBegin' => '2040-01-01 00:00:00',
        ]);
        $this->assertSame(30, getimagesize($this->dir . 'limited' . DS . $second['name'])[0]);
        $this->assertFileDoesNotExist($this->dir . $second['name']);
        $this->assertSame([], $exposed);
    }

    /**
     * test 公開期間と同時の差し替えに失敗した場合は、公開期間も元に戻す
     */
    public function testEditUploaderFileRestorePeriod()
    {
        $file = $this->add(['file' => $this->upload(['期間.png' => $this->png(10)])]);
        $table = TableRegistry::getTableLocator()->get('BcUploader.UploaderFiles');
        $count = 0;
        $table->getEventManager()->on('Model.beforeSave', ['priority' => -100], function() use (&$count) {
            if (++$count === 2) throw new BcException('保存の失敗');
        });
        $this->assertStringContainsString('保存の失敗', $this->getError('editUploaderFile', [
            'id' => $file['id'], 'file' => $this->upload(['b.png' => $this->png(30)]), 'publishBegin' => '2040-01-01 00:00:00',
        ]));
        $this->assertNull($table->get($file['id'])->publish_begin);
        $this->assertSame(10, getimagesize($this->dir . '期間.png')[0]);
    }

    /**
     * test 削除する
     */
    public function testDeleteUploaderFile()
    {
        $file = $this->add(['file' => $this->upload(['会社 案内.png' => $this->png(10)])]);
        $other = $this->add(['file' => $this->upload(['会社 案内2.png' => $this->png(10)])]);
        $files = $this->listFiles();

        // 使っているファイルは削除しない
        $page = PageFactory::make(['contents' => '', 'draft' => $file['html']])->persist();
        $post = BlogPostFactory::make(['detail' => '<img src="/sub/files/uploads/会社 案内__small.png">'])->persist();
        $error = $this->getError('deleteUploaderFile', ['id' => $file['id']]);
        $this->assertStringContainsString('固定ページ ID:' . $page->id, $error);
        $this->assertStringContainsString('ブログ記事 ID:' . $post->id, $error);
        $this->assertSame($files, $this->listFiles());

        // 名前の一部が同じ、別のファイルは関係ない
        $this->success('deleteUploaderFile', ['id' => $other['id']]);
        TableRegistry::getTableLocator()->get('BaserCore.Pages')
            ->updateAll(['draft' => '/files/uploads/会社 案内 2.png /files/uploads/会社 案内.pdf'], ['id' => $page->id]);
        TableRegistry::getTableLocator()->get('BcBlog.BlogPosts')->deleteAll(['id' => $post->id]);

        // 公開期間を付けたファイルも、実体まで消える
        $this->success('editUploaderFile', ['id' => $file['id'], 'publishEnd' => '2020-01-01 00:00:00']);
        $this->success('deleteUploaderFile', ['id' => $file['id']]);
        $this->assertSame($this->filesBefore, $this->listFiles());
        $this->assertStringContainsString('見つかりません', $this->getError('deleteUploaderFile', ['id' => $file['id']]));
    }

    /**
     * test 権限
     */
    public function testPermission()
    {
        foreach([5 => [], 6 => [
            ['/baser/api/admin/bc-uploader/uploader_files/*', '*'],
        ]] as $id => $permissions) {
            UserGroupFactory::make([
                'id' => $id, 'name' => 'group' . $id, 'title' => 'group' . $id, 'auth_prefix' => 'Admin,Api/Admin',
                'auth_prefix_settings' => json_encode(['Admin' => ['type' => '2'], 'Api/Admin' => ['type' => '2']]),
            ])->persist();
            UserFactory::make(['id' => $id * 10, 'status' => true])->persist();
            UsersUserGroupFactory::make(['user_id' => $id * 10, 'user_group_id' => $id])->persist();
            foreach($permissions as [$url, $method]) {
                PermissionFactory::make([
                    'user_group_id' => $id, 'url' => $url, 'method' => $method, 'auth' => true, 'status' => true
                ])->persist();
            }
        }
        $manager = new PermissionManager();
        foreach(['addFileUploadLink', 'getUploaderFiles', 'addUploaderFiles', 'editUploaderFile', 'deleteUploaderFile'] as $tool) {
            $this->assertFalse($manager->checkPermission($tool, [5], ['id' => 1]), $tool);
            $this->assertTrue($manager->checkPermission($tool, [6], ['id' => 1]), $tool);
        }
        $this->assertFalse($manager->checkPermission('getUploaderCategories', [6], []));
        $this->assertFalse($manager->checkPermission('editUploaderFile', [6], []));

        // 他人のファイルの編集を制限する設定
        UploaderConfigFactory::make(['name' => 'use_permission', 'value' => '1'])->persist();
        $file = $this->add(['file' => $this->upload(['a.txt' => 'a'])]);
        McpContext::setLoginUserId(60);
        $this->assertSame([], $this->success('getUploaderFiles', [])['data']);
        $this->assertStringContainsString('権限がありません', $this->getError('editUploaderFile', ['id' => $file['id'], 'description' => 'b']));
        $this->assertStringContainsString('権限がありません', $this->getError('deleteUploaderFile', ['id' => $file['id']]));
        $own = $this->add(['file' => $this->upload(['b.txt' => 'b'], 60)]);
        $this->assertSame(60, $own['userId']);
        $this->success('deleteUploaderFile', ['id' => $own['id']]);
    }

    /**
     * test BcUploader が無効なサイトではツールを提供しない
     */
    public function testNotProvidedWithoutPlugin()
    {
        $plugin = Plugin::getCollection()->get('BcUploader');
        Plugin::getCollection()->remove('BcUploader');
        try {
            foreach(['addFileUploadLink', 'getUploaderFiles', 'addUploaderFiles'] as $tool) {
                $this->assertFalse((new PermissionManager())->getPermissionUrl($tool, []));
            }
        } finally {
            Plugin::getCollection()->add($plugin);
        }
    }

}
