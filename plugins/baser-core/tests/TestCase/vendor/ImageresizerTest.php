<?php

namespace BaserCore\Test\TestCase\vendor;

use BaserCore\TestSuite\BcTestCase;
use BaserCore\Vendor\Imageresizer;
use Cake\Log\Log;

class ImageresizerTest extends BcTestCase
{
    /**
     * テストで使用する作業フォルダ
     * @var string
     */
    private $tmpDir;

    public function setUp(): void
    {
        parent::setUp();
        $this->Imageresizer = new Imageresizer();
        $this->tmpDir = TMP . 'imageresizer_test' . DS;
        mkdir($this->tmpDir, 0777, true);
    }

    public function tearDown(): void
    {
        foreach(glob($this->tmpDir . '{,.}*', GLOB_BRACE) as $path) {
            if (is_file($path)) {
                unlink($path);
            } elseif (is_dir($path) && !in_array(basename($path), ['.', '..'], true)) {
                rmdir($path);
            }
        }
        rmdir($this->tmpDir);
        Log::drop('imageresizer_test');
        parent::tearDown();
    }

    /**
     * テスト用の画像を作成し、そのパスを返す
     *
     * @param string $type gif|jpeg|png
     * @param int $width
     * @param int $height
     * @param string $name
     * @return string
     */
    private function createImage($type, $width, $height, $name = 'source')
    {
        $path = $this->tmpDir . $name . '.' . $type;
        $image = imagecreatetruecolor($width, $height);
        match ($type) {
            'gif' => imagegif($image, $path),
            'jpeg' => imagejpeg($image, $path),
            'png' => imagepng($image, $path),
        };
        return $path;
    }

    /**
     * Test resize
     *
     * @param string $type
     * @param int|null $newWidth
     * @param int|null $newHeight
     * @param bool $trimming
     * @param int $expectedWidth
     * @param int $expectedHeight
     * @dataProvider resizeDataProvider
     */
    public function testResize($type, $newWidth, $newHeight, $trimming, $expectedWidth, $expectedHeight)
    {
        $source = $this->createImage($type, 400, 200);
        $savePath = $this->tmpDir . 'saved.' . $type;

        $this->assertTrue($this->Imageresizer->resize($source, $savePath, $newWidth, $newHeight, $trimming));

        $info = getimagesize($savePath);
        $this->assertSame($expectedWidth, $info[0]);
        $this->assertSame($expectedHeight, $info[1]);
        $this->assertSame(
            ['gif' => IMAGETYPE_GIF, 'jpeg' => IMAGETYPE_JPEG, 'png' => IMAGETYPE_PNG][$type],
            $info[2]
        );
        // 一時ファイルが残らない
        $this->assertSame(['saved.' . $type, 'source.' . $type], $this->listFiles());
        // 元画像は変わらない
        $this->assertSame(400, getimagesize($source)[0]);
    }

    public static function resizeDataProvider()
    {
        $data = [];
        foreach(['gif', 'jpeg', 'png'] as $type) {
            $data["$type 幅を指定"] = [$type, 100, null, false, 100, 50];
            $data["$type 高さを指定"] = [$type, null, 50, false, 100, 50];
            $data["$type 幅と高さを指定"] = [$type, 100, 100, false, 100, 50];
            $data["$type 拡大しない"] = [$type, 800, null, false, 400, 200];
            $data["$type トリミング"] = [$type, 100, 100, true, 100, 100];
        }
        return $data;
    }

    /**
     * Test resize
     *
     * 読み込み元と保存先が同じパスでも、リサイズした画像に置き換わる
     */
    public function testResizeOverwriteSource()
    {
        foreach(['gif', 'jpeg', 'png'] as $type) {
            $source = $this->createImage($type, 400, 200, 'same_' . $type);
            $this->assertTrue($this->Imageresizer->resize($source, $source, 100));
            $this->assertSame(100, getimagesize($source)[0]);
        }
        $this->assertSame(['same_gif.gif', 'same_jpeg.jpeg', 'same_png.png'], $this->listFiles());
    }

    /**
     * Test resize
     *
     * 保存先に既存のファイルがあれば置き換える
     */
    public function testResizeReplaceExistingFile()
    {
        $source = $this->createImage('png', 400, 200);
        $savePath = $this->tmpDir . 'saved.png';
        file_put_contents($savePath, 'old');

        $this->assertTrue($this->Imageresizer->resize($source, $savePath, 100));
        $this->assertSame(100, getimagesize($savePath)[0]);
    }

    /**
     * Test resize
     *
     * 保存先を省略すると、画像を標準出力に出力する
     */
    public function testResizeWithoutSavePath()
    {
        foreach(['gif', 'jpeg', 'png'] as $type) {
            $source = $this->createImage($type, 400, 200, 'out_' . $type);
            ob_start();
            $result = $this->Imageresizer->resize($source, null, 100);
            $output = ob_get_clean();
            $this->assertTrue($result);
            $this->assertSame(100, getimagesizefromstring($output)[0]);
        }
    }

    /**
     * Test resize
     *
     * 画像として扱えないファイルは false を返し、保存先を作らない
     */
    public function testResizeWithInvalidSource()
    {
        $text = $this->tmpDir . 'sample.txt';
        file_put_contents($text, 'dummy');
        $bmp = $this->tmpDir . 'sample.bmp';
        $image = imagecreatetruecolor(10, 10);
        imagebmp($image, $bmp);

        foreach([$text, $bmp, $this->tmpDir . 'not-exists.png'] as $source) {
            $savePath = $this->tmpDir . 'saved.png';
            $this->assertFalse($this->Imageresizer->resize($source, $savePath, 5), $source);
            $this->assertFileDoesNotExist($savePath);
        }
    }

    /**
     * Test resize
     *
     * 保存先のフォルダに書き込めない場合は false を返す
     */
    public function testResizeWithInvalidSaveDir()
    {
        $source = $this->createImage('png', 400, 200);
        $this->assertFalse($this->Imageresizer->resize($source, $this->tmpDir . 'not-exists' . DS . 'saved.png', 100));
        $this->assertSame(['source.png'], $this->listFiles());
    }

    /**
     * Test resize
     *
     * 置き換えに失敗した場合は false を返し、一時ファイルを残さず、原因をログに記録する
     */
    public function testResizeWithFailedRename()
    {
        Log::setConfig('imageresizer_test', [
            'engine' => 'Array',
            'levels' => ['error'],
        ]);
        $source = $this->createImage('png', 400, 200);
        // 保存先のパスにフォルダがあると、rename() は失敗する
        $savePath = $this->tmpDir . 'saved.png';
        mkdir($savePath);
        file_put_contents($savePath . DS . 'keep.txt', 'keep');

        $this->assertFalse($this->Imageresizer->resize($source, $savePath, 100));

        $this->assertSame(['saved.png', 'source.png'], $this->listFiles());
        $this->assertFileExists($savePath . DS . 'keep.txt');
        $logs = Log::engine('imageresizer_test')->read();
        $this->assertCount(1, $logs);
        $this->assertStringContainsString($savePath, $logs[0]);
        unlink($savePath . DS . 'keep.txt');
    }

    /**
     * 作業フォルダ内のファイル・フォルダ名の一覧（ドットファイルを含む）を返す
     *
     * @return array
     */
    private function listFiles()
    {
        $files = array_values(array_diff(scandir($this->tmpDir), ['.', '..']));
        sort($files);
        return $files;
    }

    /**
     * Test _copyAndResize
     * @param bool $trimming
     * @param int $srcWidth
     * @param int $srcHeight
     * @param int $newWidth
     * @param int $newHeight
     * @param int $expectedWidth
     * @param int $expectedHeight
     * @dataProvider copyAndResizeDataProvider
     */
    public function testCopyAndResize($trimming, $srcWidth, $srcHeight, $newWidth, $newHeight, $expectedWidth, $expectedHeight)
    {
        $srcImage = imagecreatetruecolor($srcWidth, $srcHeight);
        $newImage = imagecreatetruecolor($newWidth, $newHeight);

        $result = $this->Imageresizer->_copyAndResize($srcImage, $newImage, $srcWidth, $srcHeight, $newWidth, $newHeight, $trimming);

        $this->assertEquals($expectedWidth, imagesx($result));
        $this->assertEquals($expectedHeight, imagesy($result));

        //delete image（PHP 8.5 で imagedestroy() は非推奨。参照を外して解放する）
        unset($srcImage);
        unset($newImage);
        unset($result);
    }

    public static function copyAndResizeDataProvider()
    {
        return [
            [
                'trimming' => true,
                'srcWidth' => 200,
                'srcHeight' => 100,
                'newWidth' => 100,
                'newHeight' => 100,
                'expectedWidth' => 100,
                'expectedHeight' => 100,
            ],
            [
                'trimming' => false,
                'srcWidth' => 200,
                'srcHeight' => 100,
                'newWidth' => 200,
                'newHeight' => 100,
                'expectedWidth' => 200,
                'expectedHeight' => 100,
            ],
        ];
    }

}
