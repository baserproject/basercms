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
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcFolder;
use BcBlog\Test\Scenario\BlogContentScenario;
use BcMcp\Mcp\McpContext;
use BcMcp\Mcp\PermissionManager;
use BcMcp\Service\TemporaryImageService;
use BcMcp\Test\TestSuite\McpTestTrait;
use Cake\ORM\TableRegistry;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use Laminas\Diactoros\UploadedFile;

/**
 * ImageUploadsToolTest
 *
 * リンクの作成から、記事のアイキャッチに使うまでを tools/call と同じ経路で確認する
 */
class ImageUploadsToolTest extends BcTestCase
{
    use McpTestTrait;
    use ScenarioAwareTrait;

    /**
     * @var TemporaryImageService
     */
    private $service;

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
        $this->loadFixtureScenario(BlogContentScenario::class, 1, 1, null, 'news', '/news/', 'ニュース');
        $this->service = new TemporaryImageService();
        $this->getRequest('/');
        McpContext::setLoginUserId(1);
    }

    /**
     * tear down
     */
    public function tearDown(): void
    {
        McpContext::clear();
        foreach($this->tokens as $token) $this->service->delete($token);
        (new BcFolder(WWW_ROOT . 'files' . DS . 'blog' . DS . '1'))->delete();
        parent::tearDown();
    }

    /**
     * リンクを作る
     */
    private function createLink(): array
    {
        [$result, $isError] = $this->callMcpTool('addImageUploadLink', []);
        $this->assertFalse($isError);
        $this->tokens[] = substr($result['image'], 7);
        return $result;
    }

    /**
     * 画像を上げる
     */
    private function upload(string $token): void
    {
        $path = tempnam(sys_get_temp_dir(), 'bcmcp');
        imagepng(imagecreatetruecolor(40, 30), $path);
        $this->service->store($token, 1, new UploadedFile($path, filesize($path), UPLOAD_ERR_OK, 'photo.png', 'image/png'));
    }

    /**
     * 記事の件数
     */
    private function countPosts(): int
    {
        return TableRegistry::getTableLocator()->get('BcBlog.BlogPosts')->find()->count();
    }

    /**
     * test addImageUploadLink
     */
    public function testAddImageUploadLink()
    {
        $result = $this->createLink();
        $this->assertStringEndsWith('/baser/admin/bc-mcp/image_uploads/' . $this->tokens[0], $result['url']);
        $this->assertStringStartsWith('http', $result['url']);
        $this->assertStringStartsWith('upload:', $result['image']);
        $this->assertNotNull($this->service->find($this->tokens[0], 1));

        McpContext::clear();
        [$result, ] = $this->callMcpTool('addImageUploadLink', []);
        $this->assertArrayNotHasKey('url', $result);
    }

    /**
     * test 読み取りだけの連携では使えないよう、書き込みとして判定する
     */
    public function testPermissionUrl()
    {
        $this->assertSame(
            ['POST' => ['/baser/api/admin/bc-blog/blog_posts/add.json', '/baser/api/admin/baser-core/pages/add.json']],
            (new PermissionManager())->getPermissionUrl('addImageUploadLink', [])
        );
    }

    /**
     * test 上げた画像をアイキャッチにして、記事を追加・編集する
     */
    public function testUseAsEyeCatch()
    {
        $post = ['title' => '記事', 'detail' => '<p>本文</p>', 'blogContent' => 'news'];
        $link = $this->createLink();

        // 画像が上がる前は、記事を作らない
        [$result, ] = $this->callMcpTool('addBlogPost', $post + ['eyeCatch' => $link['image']]);
        $this->assertStringContainsString('まだ上がっていません', json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertSame(0, $this->countPosts());

        $tmpFiles = glob(sys_get_temp_dir() . DS . 'upload_*');

        // 保存に失敗しても、同じ画像でやり直せる
        $this->upload($this->tokens[0]);
        [$result, ] = $this->callMcpTool('addBlogPost', ['title' => str_repeat('あ', 256)] + $post + ['eyeCatch' => $link['image']]);
        $this->assertArrayNotHasKey('id', $result);
        $this->assertSame(0, $this->countPosts());

        [$result, ] = $this->callMcpTool('addBlogPost', $post + ['eyeCatch' => $link['image']]);
        $this->assertArrayHasKey('id', $result, json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertStringEndsWith('.png', $result['eye_catch']);
        $dir = WWW_ROOT . 'files' . DS . 'blog' . DS . '1' . DS . 'blog_posts' . DS;
        $this->assertFileExists($dir . $result['eye_catch']);
        // 取り出した複製を残さない
        $this->assertSame($tmpFiles, glob(sys_get_temp_dir() . DS . 'upload_*'));

        // 使用済みの画像は、もう使えない
        [$used, ] = $this->callMcpTool('editBlogPost', ['id' => $result['id'], 'title' => '変更', 'eyeCatch' => $link['image']]);
        $this->assertArrayNotHasKey('id', $used);
        $entity = TableRegistry::getTableLocator()->get('BcBlog.BlogPosts')->get($result['id']);
        $this->assertSame(['記事', $result['eye_catch']], [$entity->title, $entity->eye_catch]);

        // 編集で差し替える
        $link = $this->createLink();
        $this->upload($this->tokens[1]);
        [$edited, ] = $this->callMcpTool('editBlogPost', ['id' => $result['id'], 'eyeCatch' => $link['image']]);
        $this->assertSame('記事', $edited['title']);
        $this->assertFileExists($dir . $edited['eye_catch']);
        $this->assertNull($this->service->find($this->tokens[1], 1));
    }

    /**
     * test 他人が上げた画像は使えない
     */
    public function testCannotUseOthersImage()
    {
        $token = $this->tokens[] = $this->service->create(2)['token'];
        [$result, ] = $this->callMcpTool('addBlogPost', [
            'title' => '記事', 'detail' => '本文', 'blogContent' => 'news', 'eyeCatch' => 'upload:' . $token
        ]);
        $this->assertStringContainsString('見つからない', json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertSame(0, $this->countPosts());
    }

    /**
     * test 複数枚上がっている場合は、どれを使うかを確認する
     */
    public function testUseOneOfMultipleImages()
    {
        $post = ['title' => '記事', 'detail' => '<p>本文</p>', 'blogContent' => 'news'];
        $link = $this->createLink();
        $this->upload($this->tokens[0]);
        $this->upload($this->tokens[0]);

        [$result, ] = $this->callMcpTool('addBlogPost', $post + ['eyeCatch' => $link['image']]);
        $error = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('2枚上がっています', $error);
        $this->assertStringContainsString($link['image'] . '/2（photo）', $error);
        $this->assertSame(0, $this->countPosts());

        [$result, ] = $this->callMcpTool('addBlogPost', $post + ['eyeCatch' => $link['image'] . '/2']);
        $this->assertStringEndsWith('.png', $result['eye_catch']);
        // 使わなかった画像は残る
        $this->assertSame([1], array_keys($this->service->find($this->tokens[0], 1)['images']));
    }

}
