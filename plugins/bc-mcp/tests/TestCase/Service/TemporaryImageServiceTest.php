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

namespace BcMcp\Test\TestCase\Service;

use BaserCore\Error\BcException;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcFolder;
use BcMcp\Service\TemporaryImageService;
use Laminas\Diactoros\UploadedFile;

/**
 * TemporaryImageServiceTest
 */
class TemporaryImageServiceTest extends BcTestCase
{

    /**
     * @var TemporaryImageService
     */
    private $service;

    /**
     * @var string
     */
    private $dir;

    /**
     * set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->dir = TMP . 'tests' . DS . 'bc_mcp_uploads' . DS;
        (new BcFolder($this->dir))->delete();
        $this->service = new TemporaryImageService($this->dir);
    }

    /**
     * tear down
     */
    public function tearDown(): void
    {
        (new BcFolder($this->dir))->delete();
        parent::tearDown();
    }

    /**
     * アップロードされたファイルを作る
     */
    private function upload(string $content, string $name = 'photo.jpg', int $error = UPLOAD_ERR_OK, ?int $size = null): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'bcmcp');
        file_put_contents($path, $content);
        return new UploadedFile($path, $size ?? strlen($content), $error, $name, 'image/jpeg');
    }

    /**
     * 画像の内容を作る
     */
    private function image(string $type): string
    {
        ob_start();
        ('image' . $type)(imagecreatetruecolor(4, 3));
        return ob_get_clean();
    }

    /**
     * 記録を書き換える
     */
    private function changeRecord(string $token, array $data): void
    {
        $path = $this->dir . hash('sha256', $token) . '.json';
        file_put_contents($path, json_encode($data + json_decode(file_get_contents($path), true)));
    }

    /**
     * 例外のメッセージを確認する
     */
    private function assertRejected(string $message, callable $callback): void
    {
        try {
            $callback();
        } catch (BcException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
            return;
        }
        $this->fail('拒否されませんでした: ' . $message);
    }

    /**
     * test 預けてから取り出し、削除するまで
     */
    public function testLifecycle()
    {
        $link = $this->service->create(1);
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $link['token']);
        $this->assertEqualsWithDelta(time() + 3600, $link['expires'], 5);
        $this->assertRejected('まだ上がっていません', fn() => $this->service->getImages('upload:' . $link['token'], 1));

        $this->service->store($link['token'], 1, $this->upload($this->image('png')));
        $data = $this->service->getFileData($link['token'], 1, 1);
        // 申告は jpg だが、内容から png と判定する
        $this->assertSame(['png', 'image/png'], [$data['ext'], $data['type']]);
        $this->assertStringEndsWith('.png', $data['name']);

        // 取り出した複製を消しても、預かった画像は残る
        unlink($data['tmp_name']);
        $data = $this->service->getFileData($link['token'], 1, 1);
        $this->assertFileExists($data['tmp_name']);
        unlink($data['tmp_name']);

        // トークンはファイル名にも記録にも残らない
        foreach(glob($this->dir . '*') as $path) {
            $this->assertStringNotContainsString($link['token'], $path . file_get_contents($path));
        }

        // 最後の画像を使い終えると、リンクも閉じる
        $this->service->delete($link['token'], 1);
        $this->assertSame([], glob($this->dir . '*'));
        $this->assertNull($this->service->find($link['token'], 1));
    }

    /**
     * test 複数の画像を預ける
     */
    public function testMultipleImages()
    {
        $token = $this->service->create(1)['token'];
        $getNames = fn(string $value) => array_column($this->service->getImages($value, 1), 'name', 'no');

        $this->assertSame(1, $this->service->store($token, 1, $this->upload($this->image('png'), "カ\u{3099}イト.jpg")));
        $this->assertSame(2, $this->service->store($token, 1, $this->upload($gif = $this->image('gif'), "../a\\外観\n.v2.png")));
        // 受け付けられないファイルを選んでも、ほかの画像は残る
        $this->assertRejected('対応していない形式', fn() => $this->service->store($token, 1, $this->upload('<?php echo 1;')));
        $this->assertSame(3, $this->service->store($token, 1, $this->upload($this->image('png'), str_repeat('😀', 60) . '.png')));

        // 名前は表示用に整える
        $this->assertSame([1 => 'ガイト', 2 => '外観.v2', 3 => str_repeat('😀', 37)], $getNames('upload:' . $token));
        $this->assertSame([2 => '外観.v2'], $getNames('upload:' . $token . '/2'));
        foreach(['/4', '/', '/2x', '/02', '/../2'] as $invalid) {
            $this->assertRejected('番号の画像が見つかりません', fn() => $getNames('upload:' . $token . $invalid));
        }
        $data = $this->service->getFileData($token, 1, 2);
        $this->assertSame($gif, file_get_contents($data['tmp_name']));
        unlink($data['tmp_name']);

        // 取り消した番号は使い回さない
        $this->service->remove($token, 1, 3);
        $this->assertSame(4, $this->service->store($token, 1, $this->upload($this->image('png'), '')));
        $this->service->delete($token, 1);
        $this->assertSame([2 => '外観.v2', 4 => ''], $getNames('upload:' . $token));
        $this->assertCount(3, glob($this->dir . '*'));

        // 本人がすべて取り消しても、リンクは使える
        $this->service->remove($token, 1, 2);
        $this->service->remove($token, 1, 4);
        $this->assertTrue($this->service->isAcceptable($token, 1));
        $this->assertCount(1, glob($this->dir . '*'));
    }

    /**
     * test 預けられる枚数
     */
    public function testLimitImages()
    {
        $store = fn(string $token) => $this->service->store($token, 1, $this->upload($this->image('png')));
        $tokens = [];
        for($i = 0; $i < 3; $i++) $tokens[] = $this->service->create(1)['token'];
        for($i = 0; $i < 20; $i++) $store($tokens[0]);
        $this->assertRejected('20枚まで', fn() => $store($tokens[0]));
        for($i = 0; $i < 20; $i++) $store($tokens[1]);
        for($i = 0; $i < 10; $i++) $store($tokens[2]);
        $this->assertRejected('50枚まで', fn() => $store($tokens[2]));
        $this->service->remove($tokens[0], 1, 1);
        $this->assertSame(11, $store($tokens[2]));
        $this->assertSame([], glob($this->dir . '*.tmp'));
    }

    /**
     * test 本人以外は何もできない
     */
    public function testOwnerOnly()
    {
        $token = $this->service->create(1)['token'];
        foreach([2, 0, null] as $userId) {
            $this->assertNull($this->service->find($token, $userId));
            $this->assertFalse($this->service->isAcceptable($token, $userId));
            $this->assertRejected('使えません', fn() => $this->service->store($token, $userId, $this->upload($this->image('png'))));
        }
        $this->service->store($token, 1, $this->upload($this->image('png')));
        $this->assertRejected('使えません', fn() => $this->service->remove($token, 2, 1));
        $this->assertRejected('見つかりません', fn() => $this->service->getFileData($token, 2, 1));
        $this->assertRejected('見つからない', fn() => $this->service->getImages('upload:' . $token, 2));
    }

    /**
     * test 形の違うトークン
     */
    public function testInvalidToken()
    {
        $token = $this->service->create(1)['token'];
        foreach(['', '../../config/install', strtoupper($token) . 'x', $token . "\n", str_repeat('0', 64)] as $invalid) {
            $this->assertNull($this->service->find($invalid, 1));
            $this->service->delete($invalid);
        }
        $this->assertNotNull($this->service->find($token, 1));
    }

    /**
     * test 受け付けないファイル
     */
    public function testStoreInvalidFile()
    {
        $token = $this->service->create(1)['token'];
        $store = fn($file) => fn() => $this->service->store($token, 1, $file);
        $this->assertRejected('選んでください', $store(null));
        $this->assertRejected('選んでください', $store($this->upload('', '', UPLOAD_ERR_NO_FILE)));
        $this->assertRejected('大きすぎます', $store($this->upload('', 'a.jpg', UPLOAD_ERR_INI_SIZE)));
        $this->assertRejected('大きすぎます', $store($this->upload('x', 'a.jpg', UPLOAD_ERR_OK, 10 * 1024 * 1024 + 1)));
        $this->assertRejected('失敗しました', $store($this->upload('', 'a.jpg', UPLOAD_ERR_PARTIAL)));
        $files = [
            '',
            '<html><script>alert(1)</script></html>',
            '<?php phpinfo();',
            '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"></svg>',
            "\xFF\xD8\xFF",
            "RIFF\x1A\x00\x00\x00WEBPVP8L\x0D\x00\x00\x00\x2F\x00\x00\x00\x10\x07\x10\x11\x11\x88\x88\xFE\x07\x00",
            $this->image('bmp'),
        ];
        foreach($files as $content) {
            $this->assertRejected('対応していない形式', $store($this->upload($content)));
        }
        $this->assertCount(1, glob($this->dir . '*'));
    }

    /**
     * test 期限
     */
    public function testExpiration()
    {
        // リンクだけの期限切れ
        $token = $this->service->create(1)['token'];
        $this->changeRecord($token, ['link_expires' => time() - 1]);
        $this->assertNull($this->service->find($token, 1));

        // 画像を上げてあれば、リンクの期限が切れても使えるが、選び直しはできない
        $uploaded = $this->service->create(1)['token'];
        $this->service->store($uploaded, 1, $this->upload($this->image('jpeg')));
        $this->changeRecord($uploaded, ['link_expires' => time() - 1]);
        $this->assertNotNull($this->service->find($uploaded, 1));
        $this->assertFalse($this->service->isAcceptable($uploaded, 1));

        // 作成時に、期限切れのものだけを片付ける
        $this->service->create(1);
        $this->assertFileDoesNotExist($this->dir . hash('sha256', $token) . '.json');
        $this->assertNotNull($this->service->find($uploaded, 1));

        $image = $this->service->find($uploaded, 1)['images'][1];
        $this->changeRecord($uploaded, ['images' => [1 => ['expires' => time() - 1] + $image]]);
        $this->assertNull($this->service->find($uploaded, 1));
        $this->service->clean();
        $this->assertCount(1, glob($this->dir . '*'));
    }

    /**
     * test 1人が同時に持てる件数
     */
    public function testLimitPerUser()
    {
        for($i = 0; $i < 20; $i++) $token = $this->service->create(1)['token'];
        $this->assertRejected('20件まで', fn() => $this->service->create(1));
        $this->service->create(2);
        $this->service->delete($token);
        $this->service->create(1);
    }

    /**
     * test 壊れた記録と、残されたファイル
     */
    public function testCleanAbandonedFiles()
    {
        $token = $this->service->create(1)['token'];
        $json = $this->dir . hash('sha256', $token) . '.json';
        file_put_contents($json, '{broken');
        $this->assertNull($this->service->find($token, 1));
        file_put_contents($this->dir . 'orphan.img', 'x');
        file_put_contents($this->dir . 'orphan.work.tmp', 'x');
        // 書き込みの途中かもしれないため、しばらくは残す
        $this->service->clean();
        $this->assertCount(3, glob($this->dir . '*'));
        foreach(glob($this->dir . '*') as $path) touch($path, time() - 86401);
        $this->service->clean();
        $this->assertSame([], glob($this->dir . '*'));
    }

}
