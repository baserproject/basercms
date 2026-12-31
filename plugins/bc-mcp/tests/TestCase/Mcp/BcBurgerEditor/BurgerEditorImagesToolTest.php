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

namespace BcMcp\Test\TestCase\Mcp\BcBurgerEditor;

use BaserCore\Test\Factory\PageFactory;
use BaserCore\Test\Factory\PermissionFactory;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BcBlog\Test\Factory\BlogPostFactory;
use BcBurgerEditor\Service\BurgerEditorService;
use BcMcp\Mcp\McpContext;
use BcMcp\Mcp\PermissionManager;
use BcMcp\Service\TemporaryImageService;
use BcMcp\Test\TestSuite\McpTestTrait;
use Cake\Core\Configure;
use Cake\Core\Plugin;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use Laminas\Diactoros\UploadedFile;

/**
 * BurgerEditorImagesToolTest
 *
 * リンクから上げた画像の登録・検索・削除を tools/call と同じ経路で確認する
 */
class BurgerEditorImagesToolTest extends BcTestCase
{
    use McpTestTrait;
    use ScenarioAwareTrait;

    /**
     * @var string 画像の保存先
     */
    private $dir;

    /**
     * @var string[] テストを始める前から保存先にあるファイル
     */
    private $filesBefore;

    /**
     * @var string[]
     */
    private $tokens = [];

    /**
     * @var array|null
     */
    private $bge;

    /**
     * set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->loadFixtureScenario(InitAppScenario::class);
        // BcBurgerEditor はテスト環境で読み込まれないため、設定とあわせて読み込む
        $this->Application->addPlugin('BcBurgerEditor');
        Plugin::getCollection()->get('BcBurgerEditor')->routes(Router::createRouteBuilder('/'));
        $this->bge = Configure::read('Bge');
        Configure::write('Bge', (include Plugin::path('BcBurgerEditor') . 'config' . DS . 'setting.php')['Bge']);
        $this->getRequest('/');
        McpContext::setLoginUserId(1);

        $service = new BurgerEditorService();
        $service->setupSavePath();
        $this->dir = $service->getImageFileBaseDir();
        $this->filesBefore = $this->listFiles();
    }

    /**
     * tear down
     */
    public function tearDown(): void
    {
        McpContext::clear();
        foreach($this->tokens as $token) (new TemporaryImageService())->delete($token);
        foreach(array_diff($this->listFiles(), $this->filesBefore) as $file) unlink($this->dir . $file);
        Configure::write('Bge', $this->bge);
        Plugin::getCollection()->remove('BcBurgerEditor');
        parent::tearDown();
    }

    /**
     * 保存先のファイルの一覧
     */
    private function listFiles(): array
    {
        return array_values(array_filter(scandir($this->dir), fn($file) => is_file($this->dir . $file) && $file[0] !== '.'));
    }

    /**
     * リンクを作り、画像を上げて、ツールに渡す値を返す
     */
    private function upload(int $userId = 1, int $width = 3000, int $height = 20, bool $gif = false): string
    {
        $service = new TemporaryImageService();
        $token = $this->tokens[] = $service->create($userId)['token'];
        $path = tempnam(sys_get_temp_dir(), 'bcmcp');
        $image = imagecreatetruecolor($width, $height);
        $gif? imagegif($image, $path) : imagepng($image, $path);
        $service->store($token, $userId, new UploadedFile($path, filesize($path), UPLOAD_ERR_OK, 'photo.png', 'image/png'));
        return 'upload:' . $token;
    }

    /**
     * 画像を1枚登録する
     */
    private function add(array $args): array
    {
        [$result, ] = $this->callMcpTool('addBurgerEditorImages', $args);
        $this->assertCount(1, $result['data'] ?? [], json_encode($result, JSON_UNESCAPED_UNICODE));
        return $result['data'][0];
    }

    /**
     * ツールを実行して、エラーメッセージを返す
     */
    private function getError(string $tool, array $args): string
    {
        [$result, ] = $this->callMcpTool($tool, $args);
        $this->assertArrayNotHasKey('data', (array)$result);
        return json_encode($result, JSON_UNESCAPED_UNICODE);
    }

    /**
     * test 手元の画像を登録する
     */
    public function testAddBurgerEditorImages()
    {
        [$link, ] = $this->callMcpTool('addImageUploadLink', []);
        $this->tokens[] = substr($link['image'], 7);
        $this->assertStringContainsString('まだ上がっていません', $this->getError('addBurgerEditorImages', ['image' => $link['image']]));

        $tmpFiles = glob(sys_get_temp_dir() . DS . 'upload_*');
        $image = $this->upload();
        $result = $this->add(['image' => $image, 'name' => '会社の<外観>.2026']);
        $this->assertArrayHasKey('file', $result, json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertSame('会社の<外観>.2026.png', $result['name']);
        // 画像ブロックで選んだときと同じ値を返す
        $base = '/files/bgeditor/img/' . pathinfo($result['file'], PATHINFO_FILENAME);
        $this->assertSame($base . '.png', $result['path']);
        $this->assertSame($base . '.png, ' . $base . '__org.png 2x', $result['srcset']);
        $this->assertSame([2400, 16], [$result['width'], $result['height']]);
        // 3つの大きさで保存する
        $getWidth = fn(string $url) => getimagesize($this->dir . basename($url))[0];
        $this->assertSame([1200, 2400, 600], [$getWidth($result['path']), $getWidth($result['original']), $getWidth($result['thumb'])]);

        // 取り出した複製を残さず、上げた画像は1回だけ使える
        $this->assertSame($tmpFiles, glob(sys_get_temp_dir() . DS . 'upload_*'));
        $this->assertStringContainsString('見つからない', $this->getError('addBurgerEditorImages', ['image' => $image]));

        // GIF は縮小しない。名前を省略した場合は元のファイル名を使う
        $result = $this->add(['image' => $this->upload(gif: true)]);
        $this->assertSame(3000, $getWidth($result['thumb']));
        $this->assertSame('photo.gif', $result['name']);
    }

    /**
     * test 1つのリンクに上がっている画像を、まとめて登録する
     */
    public function testAddMultipleImages()
    {
        $service = new TemporaryImageService();
        $image = $this->upload(width: 10);
        $upload = function(string $name) use ($service, &$image) {
            $path = tempnam(sys_get_temp_dir(), 'bcmcp');
            imagepng(imagecreatetruecolor(10, 10), $path);
            $service->store(substr($image, 7), 1, new UploadedFile($path, filesize($path), UPLOAD_ERR_OK, $name));
        };
        $upload('外観.png');
        $upload('受付.png');
        // 預かったファイルが壊れている画像だけが失敗し、ほかは登録する
        $broken = TMP . 'bc_mcp' . DS . 'uploads' . DS . hash('sha256', substr($image, 7)) . '.2.img';
        $content = file_get_contents($broken);
        file_put_contents($broken, 'broken');
        [$result, ] = $this->callMcpTool('addBurgerEditorImages', ['image' => $image]);
        $this->assertSame(['photo.png', '受付.png'], array_column($result['data'], 'name'));
        $this->assertSame([$image . '/2'], array_column($result['errors'], 'image'));
        $this->assertArrayNotHasKey('remaining', $result);

        // 残った画像は、やり直せる
        file_put_contents($broken, $content);
        $this->assertSame('外観.png', $this->add(['image' => $image])['name']);
        $this->assertStringContainsString('見つからない', $this->getError('addBurgerEditorImages', ['image' => $image]));

        // 名前を指定した場合は、番号を付ける
        $image = $this->upload(width: 10);
        $upload('a.png');
        [$result, ] = $this->callMcpTool('addBurgerEditorImages', ['image' => $image, 'name' => '社内']);
        $this->assertSame(['社内 1.png', '社内 2.png'], array_column($result['data'], 'name'));
    }

    /**
     * test 登録できない場合
     */
    public function testAddBurgerEditorImagesError()
    {
        $image = $this->upload();
        $this->assertStringContainsString('長すぎます', $this->getError('addBurgerEditorImages', ['image' => $image, 'name' => str_repeat('あ', 51)]));
        $this->assertStringContainsString('長すぎます', $this->getError('addBurgerEditorImages', ['image' => $image, 'name' => str_repeat('😀', 40)]));
        Configure::write('Bge.uploadImageDataSize', 10);
        $this->assertStringContainsString('データサイズ', $this->getError('addBurgerEditorImages', ['image' => $image]));
        // 他人が上げた画像、画像ではないもの
        $this->assertStringContainsString('見つからない', $this->getError('addBurgerEditorImages', ['image' => $this->upload(2)]));
        $this->assertStringContainsString('形式が不正', $this->getError('addBurgerEditorImages', ['image' => '/etc/passwd']));
        $this->assertStringContainsString('画像形式', $this->getError('addBurgerEditorImages', [
            'image' => 'data:text/plain;base64,' . base64_encode('<script></script>')
        ]));
        $this->assertSame($this->filesBefore, $this->listFiles());

        // 失敗しても、同じ画像でやり直せる。上限いっぱいの名前でも保存できる
        Configure::write('Bge.uploadImageDataSize', 10485760);
        $result = $this->add(['image' => $image, 'name' => str_repeat('あ', 50)]);
        $this->assertSame(str_repeat('あ', 50) . '.png', $result['name']);
    }

    /**
     * test 画像を検索する
     */
    public function testGetBurgerEditorImages()
    {
        foreach(['検索テスト1', '検索テスト2', '検索テスト3'] as $name) {
            $this->callMcpTool('addBurgerEditorImages', ['image' => $this->upload(width: 10), 'name' => $name]);
        }
        [$result, ] = $this->callMcpTool('getBurgerEditorImages', ['keyword' => '検索テスト', 'limit' => 2]);
        $this->assertSame(['検索テスト3.png', '検索テスト2.png'], array_column($result['data'], 'name'));
        $this->assertSame(['page' => 1, 'limit' => 2, 'count' => 2, 'total' => 3], $result['pagination']);
        [$result, ] = $this->callMcpTool('getBurgerEditorImages', ['keyword' => '検索テスト', 'limit' => 2, 'page' => 2]);
        $this->assertSame(['検索テスト1.png'], array_column($result['data'], 'name'));
        [$result, ] = $this->callMcpTool('getBurgerEditorImages', ['keyword' => 'ありません']);
        $this->assertSame([], $result['data']);
    }

    /**
     * test 画像を削除する
     */
    public function testDeleteBurgerEditorImage()
    {
        $image = $this->add(['image' => $this->upload(), 'name' => '削除']);
        $files = $this->listFiles();

        // 画像一覧にあるものと完全に一致しないと削除しない
        foreach(['', $image['name'], '../img/' . $image['file'], basename($image['original']), '../../../index.php', '.htaccess'] as $file) {
            $this->assertStringContainsString('見つかりません', $this->getError('deleteBurgerEditorImage', ['file' => $file]));
        }
        $this->assertSame($files, $this->listFiles());

        // 使っている画像は削除しない
        $page = PageFactory::make(['contents' => '', 'draft' => '<img src="' . $image['path'] . '">'])->persist();
        $post = BlogPostFactory::make(['detail' => '<a href="/sub' . $image['original'] . '">拡大</a>'])->persist();
        $error = $this->getError('deleteBurgerEditorImage', ['file' => $image['file']]);
        $this->assertStringContainsString('固定ページ ID:' . $page->id, $error);
        $this->assertStringContainsString('ブログ記事 ID:' . $post->id, $error);
        $this->assertSame($files, $this->listFiles());

        // 「_」が別の文字になっているだけの、違う画像は関係ない
        TableRegistry::getTableLocator()->get('BaserCore.Pages')
            ->updateAll(['draft' => str_replace('__', 'xx', $image['path'])], ['id' => $page->id]);
        TableRegistry::getTableLocator()->get('BcBlog.BlogPosts')->deleteAll(['id' => $post->id]);
        [$result, ] = $this->callMcpTool('deleteBurgerEditorImage', ['file' => $image['file']]);
        $this->assertStringContainsString('削除しました', $result['message'], json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertSame($this->filesBefore, $this->listFiles());
    }

    /**
     * test 権限
     */
    public function testPermission()
    {
        // 権限のないグループ、固定ページを追加できるグループ、さらに BurgerEditor を利用できるグループ
        $page = ['/baser/api/admin/baser-core/pages/add.json', 'POST'];
        foreach([5 => [], 6 => [$page], 7 => [$page, ['/baser/admin/bc-burger-editor/*', '*']]] as $id => $permissions) {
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
        // ブログ記事か固定ページの、どちらかの権限があればよい
        $manager = new PermissionManager();
        foreach(['addImageUploadLink', 'addBurgerEditorImages', 'deleteBurgerEditorImage'] as $tool) {
            $this->assertFalse($manager->checkPermission($tool, [5], []), $tool);
            $this->assertTrue($manager->checkPermission($tool, [6], []), $tool);
        }
        $this->assertFalse($manager->checkPermission('getBurgerEditorImages', [6], []));

        // BurgerEditor を利用する権限がないと使えない
        McpContext::setLoginUserId(60);
        $this->assertStringContainsString('権限がありません', $this->getError('getBurgerEditorImages', []));
        $this->assertStringContainsString('権限がありません', $this->getError('addBurgerEditorImages', ['image' => $this->upload(60)]));
        $this->assertStringContainsString('権限がありません', $this->getError('deleteBurgerEditorImage', ['file' => 'a.png']));
        $this->assertSame($this->filesBefore, $this->listFiles());

        McpContext::setLoginUserId(70);
        $result = $this->add(['image' => $this->upload(70)]);
        $this->assertArrayHasKey('file', $result, json_encode($result, JSON_UNESCAPED_UNICODE));
    }

    /**
     * test 利用者ごとに画像を分ける設定では、本人のフォルダに保存する
     */
    public function testWithoutFileShare()
    {
        Configure::write('Bge.fileShare', false);
        $result = $this->add(['image' => $this->upload(width: 10)]);
        $dir = $this->dir . '1' . DS;
        try {
            $this->assertStringStartsWith('/files/bgeditor/img/1/', $result['path'] ?? json_encode($result, JSON_UNESCAPED_UNICODE));
            $this->assertFileExists($dir . $result['file']);
            [$result, ] = $this->callMcpTool('deleteBurgerEditorImage', ['file' => $result['file']]);
            $this->assertStringContainsString('削除しました', $result['message']);
        } finally {
            foreach([$dir, dirname($this->dir) . DS . 'other' . DS . '1' . DS] as $path) {
                array_map('unlink', glob($path . '*'));
                if (is_dir($path)) rmdir($path);
            }
        }
    }

    /**
     * test BcBurgerEditor が無効なサイトではツールを提供しない
     */
    public function testNotProvidedWithoutPlugin()
    {
        Plugin::getCollection()->remove('BcBurgerEditor');
        foreach(['getBurgerEditorImages', 'addBurgerEditorImages', 'deleteBurgerEditorImage'] as $tool) {
            $this->assertFalse((new PermissionManager())->getPermissionUrl($tool, []));
        }
    }

}
