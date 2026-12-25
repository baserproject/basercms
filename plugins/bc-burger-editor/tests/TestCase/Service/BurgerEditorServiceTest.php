<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.4.0
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcBurgerEditor\Test\TestCase\Service;

use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BcBurgerEditor\Lib\BurgerEditorUtil;
use BcBurgerEditor\Service\BurgerEditorService;
use Cake\Core\Configure;
use Cake\Core\Configure\Engine\PhpConfig;
use Cake\Core\Plugin;
use Cake\Routing\Router;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use Laminas\Diactoros\UploadedFile;
use ReflectionProperty;

/**
 * BurgerEditorServiceTest
 */
class BurgerEditorServiceTest extends BcTestCase
{

    use ScenarioAwareTrait;

    /**
     * @var BurgerEditorService
     */
    public $BurgerEditorService;

    /**
     * 一時ファイルの配置先
     *
     * @var string
     */
    private $tmpDir;

    /**
     * setUp
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->BurgerEditorService = new BurgerEditorService();
        // プラグインの設定はテストプロセスには読み込まれないため明示的に読み込む
        // （Bge.fileShare 等が未定義だと保存先の解決結果が実行時と変わる）
        if (Configure::read('Bge') === null) {
            if (!in_array('baser', Configure::configured(), true)) {
                Configure::config('baser', new PhpConfig());
            }
            Configure::load('BcBurgerEditor.setting', 'baser');
        }

        $this->tmpDir = TMP . 'bc_burger_editor_test' . DS;
        if (!is_dir($this->tmpDir)) {
            mkdir($this->tmpDir, 0777, true);
        }
    }

    /**
     * tearDown
     */
    public function tearDown(): void
    {
        // .htaccess などのドットファイルも削除するため glob ではなく scandir を使う
        foreach(scandir($this->tmpDir) ?: [] as $file) {
            if (is_file($this->tmpDir . $file)) unlink($this->tmpDir . $file);
        }
        if (is_dir($this->tmpDir)) rmdir($this->tmpDir);
        unset($this->BurgerEditorService);
        parent::tearDown();
    }

    /**
     * test rotateImage
     *
     * Exif を持たない画像は回転せずそのまま残る
     */
    public function test_rotateImage_withoutExif()
    {
        $source = Plugin::path('BcBurgerEditor') . 'webroot' . DS . 'img' . DS . 'bg-sample.png';
        $target = $this->tmpDir . 'sample.png';
        copy($source, $target);
        $before = md5_file($target);

        $this->assertTrue($this->BurgerEditorService->rotateImage($target));
        $this->assertSame($before, md5_file($target), '回転対象外の画像が書き換えられています');
    }

    /**
     * test rotateImage
     *
     * 画像以外のファイルを渡しても例外とならない
     */
    public function test_rotateImage_withNotImageFile()
    {
        $target = $this->tmpDir . 'sample.txt';
        file_put_contents($target, 'this is not an image');
        $this->assertTrue($this->BurgerEditorService->rotateImage($target));
    }

    /**
     * test rotateImage
     *
     * 存在しないファイルを渡しても例外とならない
     */
    public function test_rotateImage_withMissingFile()
    {
        $this->assertTrue($this->BurgerEditorService->rotateImage($this->tmpDir . 'not-exists.jpg'));
    }

    /**
     * test getBasePath
     *
     * プラグインの基準パスを返す
     */
    public function test_getBasePath()
    {
        $result = $this->BurgerEditorService->getBasePath();
        $this->assertSame(Plugin::path('BcBurgerEditor'), $result);
        $this->assertDirectoryExists($result);
    }

    /**
     * test getBlockPath
     *
     * 実在するブロックの基準パスを返す
     */
    public function test_getBlockPath()
    {
        $result = $this->BurgerEditorService->getBlockPath();
        $this->assertSame(Plugin::path('BcBurgerEditor') . 'Addon' . DS . 'block' . DS, $result);
        $this->assertDirectoryExists($result);
    }

    /**
     * test getTypePath
     *
     * 実在するタイプの基準パスを返す
     */
    public function test_getTypePath()
    {
        $result = $this->BurgerEditorService->getTypePath();
        $this->assertSame(Plugin::path('BcBurgerEditor') . 'Addon' . DS . 'type' . DS, $result);
        $this->assertDirectoryExists($result);
    }

    /**
     * test element
     *
     * タイプの表示用テンプレートが出力される
     */
    public function test_element()
    {
        ob_start();
        $this->BurgerEditorService->element('embed');
        $result = ob_get_clean();
        $this->assertStringContainsString('<div class="valueembed">', $result);
        $this->assertContains('embed', $this->BurgerEditorService->getAddonList());
    }

    /**
     * test element
     *
     * 存在しないタイプを指定しても何も出力されない
     */
    public function test_element_withMissingType()
    {
        ob_start();
        $this->BurgerEditorService->element('not-exists-type');
        $result = ob_get_clean();
        $this->assertSame('', $result);
    }

    /**
     * test addAddonList / getAddonList
     *
     * 同じ名前は重複して登録されない
     */
    public function test_getAddonList()
    {
        ob_start();
        $this->BurgerEditorService->element('embed');
        $this->BurgerEditorService->element('embed');
        ob_end_clean();
        $result = $this->BurgerEditorService->getAddonList();
        $this->assertSame(['embed'], $result);
    }

    /**
     * test getAddonList
     *
     * 状態がインスタンスごとに独立している
     */
    public function test_getAddonList_isNotShared()
    {
        ob_start();
        $this->BurgerEditorService->element('embed');
        ob_end_clean();

        $other = new BurgerEditorService();
        $this->assertSame([], $other->getAddonList());
    }

    /**
     * test setupSavePath
     *
     * 保存先のパスとURLが解決される
     */
    public function test_setupSavePath()
    {
        // 解決前は空
        $this->assertSame('', $this->BurgerEditorService->getImageFileBaseDir());

        $this->BurgerEditorService->setupSavePath();

        $this->assertSame(realpath(WWW_ROOT) . DS . 'files' . DS . 'bgeditor' . DS . 'img' . DS, $this->BurgerEditorService->getImageFileBaseDir());
        $this->assertSame(realpath(WWW_ROOT) . DS . 'files' . DS . 'bgeditor' . DS . 'other' . DS, $this->BurgerEditorService->getOtherFileBaseDir());
        $this->assertStringEndsWith('files/bgeditor/img/', $this->BurgerEditorService->getImageFileBaseURL());
        $this->assertStringEndsWith('files/bgeditor/other/', $this->BurgerEditorService->getOtherFileBaseURL());
        // 保存先フォルダは作成される
        $this->assertDirectoryExists($this->BurgerEditorService->getImageFileBaseDir());
        $this->assertDirectoryExists($this->BurgerEditorService->getOtherFileBaseDir());
    }

    /**
     * test nextImageFileId / nextOtherFileId
     *
     * 呼び出すたびに採番される
     */
    public function test_nextFileId()
    {
        $this->assertSame(1, $this->BurgerEditorService->nextImageFileId());
        $this->assertSame(2, $this->BurgerEditorService->nextImageFileId());
        $this->assertSame(1, $this->BurgerEditorService->nextOtherFileId());
    }

    /**
     * test getImageList
     *
     * 一覧取得により最大IDが更新され、次の採番に反映される
     */
    public function test_getImageList_updatesMaxId()
    {
        $this->BurgerEditorService->setupSavePath();
        $path = $this->BurgerEditorService->getImageFileBaseDir() . '9999__c2FtcGxl.png';
        file_put_contents($path, 'dummy');

        try {
            $result = $this->BurgerEditorService->getImageList();
            $this->assertContains($path, $result);
            $this->assertSame(10000, $this->BurgerEditorService->nextImageFileId());
        } finally {
            unlink($path);
        }
    }

    /**
     * test getFileId
     *
     * @param string $fileName
     * @param string|null $expected
     * @dataProvider getFileIdDataProvider
     */
    public function test_getFileId($fileName, $expected)
    {
        $this->assertSame($expected, $this->execPrivateMethod($this->BurgerEditorService, 'getFileId', [$fileName]));
    }

    public static function getFileIdDataProvider()
    {
        return [
            ['12__c2FtcGxl.jpg', '12'],
            ['1__c2FtcGxl.jpg', '1'],
            // 先頭が数字＋アンダースコア2つでない場合は取得できない
            ['sample.jpg', null],
            ['__sample.jpg', null],
        ];
    }

    /**
     * test getFileListWithPagination
     *
     * ページ指定が無く選択済みも無い場合は先頭ページを返す
     */
    public function test_getFileListWithPagination_default()
    {
        $result = BurgerEditorService::getFileListWithPagination($this->createFileList(25), null, null, 10);
        $this->assertCount(10, $result['data']);
        $this->assertSame('1', $result['data'][0]['fileId']);
        $this->assertSame(3, $result['pagination']['pageMaxNumber']);
        $this->assertSame(1, $result['pagination']['currentPageNumber']);
        $this->assertNull($result['pagination']['selectedFileId']);
    }

    /**
     * test getFileListWithPagination
     *
     * ページを指定した場合は該当ページを返す
     */
    public function test_getFileListWithPagination_withTargetPage()
    {
        $result = BurgerEditorService::getFileListWithPagination($this->createFileList(25), 3, null, 10);
        $this->assertCount(5, $result['data']);
        $this->assertSame('21', $result['data'][0]['fileId']);
        $this->assertSame(3, $result['pagination']['currentPageNumber']);
    }

    /**
     * test getFileListWithPagination
     *
     * 存在しないページを指定した場合は先頭ページを返す
     */
    public function test_getFileListWithPagination_withOverflowPage()
    {
        $result = BurgerEditorService::getFileListWithPagination($this->createFileList(25), 99, null, 10);
        $this->assertCount(10, $result['data']);
        $this->assertSame('1', $result['data'][0]['fileId']);
        $this->assertSame(1, $result['pagination']['currentPageNumber']);
    }

    /**
     * test getFileListWithPagination
     *
     * 選択済みファイルがある場合はそのファイルを含むページを返す
     */
    public function test_getFileListWithPagination_withSelectedFileId()
    {
        $result = BurgerEditorService::getFileListWithPagination($this->createFileList(25), null, '15', 10);
        $this->assertSame(2, $result['pagination']['currentPageNumber']);
        $this->assertSame('11', $result['data'][0]['fileId']);
        $this->assertSame('15', $result['pagination']['selectedFileId']);
    }

    /**
     * test getFileListWithPagination
     *
     * 空のリストでもエラーとならない
     */
    public function test_getFileListWithPagination_withEmptyList()
    {
        $result = BurgerEditorService::getFileListWithPagination([], null, null, 10);
        $this->assertSame([], $result['data']);
        $this->assertSame(1, $result['pagination']['pageMaxNumber']);
        $this->assertSame(1, $result['pagination']['currentPageNumber']);
    }

    /**
     * test setupSavePath
     *
     * Bge.fileShare が無効の場合は、ログインユーザーの ID のフォルダを保存先とする
     */
    public function test_setupSavePath_withoutFileShare()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        Configure::write('Bge.fileShare', false);
        Router::setRequest($this->loginAdmin($this->getRequest('/baser/admin')));

        $baseDir = realpath(WWW_ROOT) . DS . 'files' . DS . 'bgeditor' . DS;
        $imageDir = $baseDir . 'img' . DS . '1' . DS;
        $otherDir = $baseDir . 'other' . DS . '1' . DS;
        // 既に存在するフォルダは削除しないよう、テストで作成したものだけを後片付けの対象にする
        $createdDirs = array_values(array_filter([$imageDir, $otherDir], fn($dir) => !is_dir($dir)));

        try {
            $this->BurgerEditorService->setupSavePath();

            $this->assertSame($imageDir, $this->BurgerEditorService->getImageFileBaseDir());
            $this->assertSame($otherDir, $this->BurgerEditorService->getOtherFileBaseDir());
            $this->assertStringEndsWith('files/bgeditor/img/1/', $this->BurgerEditorService->getImageFileBaseURL());
            $this->assertStringEndsWith('files/bgeditor/other/1/', $this->BurgerEditorService->getOtherFileBaseURL());
            $this->assertDirectoryExists($imageDir);
            $this->assertDirectoryExists($otherDir);
        } finally {
            foreach($createdDirs as $dir) {
                if (is_dir($dir)) rmdir($dir);
            }
        }
    }

    /**
     * test getImageList
     *
     * サイズ別の画像とドットファイル（.htaccess・画像の書き込み中の一時ファイル等）を除き、ID の降順（ID の無いものは後）で返す
     */
    public function test_getImageList()
    {
        foreach(['1__YQ.png', '1__YQ__org.png', '1__YQ__small.png', '2__Yg.png', 'plain.png', '.htaccess', '.DS_Store', '.rsAbc123'] as $file) {
            file_put_contents($this->tmpDir . $file, 'dummy');
        }
        $this->setBaseDir('imageFileBaseDir', $this->tmpDir);

        $this->assertSame(
            [$this->tmpDir . '2__Yg.png', $this->tmpDir . '1__YQ.png', $this->tmpDir . 'plain.png'],
            $this->BurgerEditorService->getImageList()
        );
        // 最大の ID の次を採番する
        $this->assertSame(3, $this->BurgerEditorService->nextImageFileId());
    }

    /**
     * test getFileList
     *
     * .htaccess などを除き、更新日時の新しい順で返す
     */
    public function test_getFileList()
    {
        foreach(['5__eA.pdf' => 1000, '3__eQ.txt' => 3000, 'plain.txt' => 2000, '.htaccess' => 4000, '.DS_Store' => 4000] as $file => $mtime) {
            file_put_contents($this->tmpDir . $file, 'dummy');
            touch($this->tmpDir . $file, $mtime);
        }
        $this->setBaseDir('otherFileBaseDir', $this->tmpDir);

        $this->assertSame(
            [$this->tmpDir . '3__eQ.txt', $this->tmpDir . 'plain.txt', $this->tmpDir . '5__eA.pdf'],
            $this->BurgerEditorService->getFileList()
        );
        // 最大の ID の次を採番する
        $this->assertSame(6, $this->BurgerEditorService->nextOtherFileId());
    }

    /**
     * test rotateImage
     *
     * Exif の Orientation に従って画像を回転する
     *
     * @param int $orientation
     * @param int $expectedWidth
     * @param int $expectedHeight
     * @param array $expectedColors 回転後の画像の [x, y, 赤か(true)・青か(false)] の一覧
     * @dataProvider rotateImageDataProvider
     */
    public function test_rotateImage($orientation, $expectedWidth, $expectedHeight, $expectedColors)
    {
        $path = $this->tmpDir . 'rotate.jpg';
        $this->createJpegWithOrientation($path, $orientation);

        $this->assertTrue($this->BurgerEditorService->rotateImage($path));

        [$width, $height] = getimagesize($path);
        $this->assertSame([$expectedWidth, $expectedHeight], [$width, $height]);
        $image = imagecreatefromjpeg($path);
        foreach($expectedColors as [$x, $y, $isRed]) {
            $rgb = imagecolorat($image, $x, $y);
            $red = ($rgb >> 16) & 0xFF;
            $blue = $rgb & 0xFF;
            $this->assertSame($isRed, $red > $blue, "({$x}, {$y}) の色が想定と異なります");
        }
    }

    public static function rotateImageDataProvider()
    {
        // 元の画像は横 40px・縦 20px で、左半分が赤、右半分が青
        return [
            // 回転しない
            'orientation 1' => [1, 40, 20, [[5, 10, true], [35, 10, false]]],
            // 180度回転すると左が青、右が赤になる
            'orientation 3' => [3, 40, 20, [[5, 10, false], [35, 10, true]]],
            // 時計回りに90度回転すると上が赤、下が青になる
            'orientation 6' => [6, 20, 40, [[10, 5, true], [10, 35, false]]],
            // 反時計回りに90度回転すると上が青、下が赤になる
            'orientation 8' => [8, 20, 40, [[10, 5, false], [10, 35, true]]],
        ];
    }

    /**
     * Exif の Orientation を持つ JPEG 画像を作成する
     *
     * 横 40px・縦 20px で、左半分が赤、右半分が青の画像を作成する
     *
     * @param string $path
     * @param int $orientation
     * @return void
     */
    private function createJpegWithOrientation(string $path, int $orientation): void
    {
        $image = imagecreatetruecolor(40, 20);
        imagefilledrectangle($image, 0, 0, 19, 19, imagecolorallocate($image, 255, 0, 0));
        imagefilledrectangle($image, 20, 0, 39, 19, imagecolorallocate($image, 0, 0, 255));
        ob_start();
        imagejpeg($image, null, 100);
        $jpeg = ob_get_clean();

        // Orientation（0x0112）だけを持つ Exif（APP1 セグメント）を SOI の直後に挿入する
        $tiff = "MM\x00\x2A\x00\x00\x00\x08"
            . "\x00\x01"
            . "\x01\x12\x00\x03\x00\x00\x00\x01" . pack('n', $orientation) . "\x00\x00"
            . "\x00\x00\x00\x00";
        $app1 = "Exif\x00\x00" . $tiff;
        file_put_contents($path, substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($jpeg, 2));
    }

    /**
     * 保存先のパスを設定する
     *
     * @param string $property imageFileBaseDir または otherFileBaseDir
     * @param string $dir
     * @return void
     */
    private function setBaseDir(string $property, string $dir): void
    {
        $property = new ReflectionProperty(BurgerEditorService::class, $property);
        $property->setValue($this->BurgerEditorService, $dir);
    }

    /**
     * テスト用のファイルリストを生成する
     *
     * @param int $count
     * @return array
     */
    private function createFileList($count)
    {
        $fileList = [];
        for($i = 1; $i <= $count; $i++) {
            $fileList[] = ['fileId' => (string)$i, 'name' => "sample{$i}.jpg"];
        }
        return $fileList;
    }

    /**
     * test searchImages
     *
     * 名前か番号の一部で探し、番号の降順で返す
     */
    public function test_searchImages()
    {
        $this->setBaseDir('imageFileBaseDir', $this->tmpDir);
        $this->setBaseDir('imageFileBaseURL', '/files/');
        $gaikan = '12__' . BurgerEditorUtil::b64e('会社の<外観>');
        $staff = '3__' . BurgerEditorUtil::b64e('スタッフ');
        foreach([$gaikan . '.png', $gaikan . '__org.png', $gaikan . '__small.png', $staff . '.jpg', 'plain.png'] as $file) {
            file_put_contents($this->tmpDir . $file, 'dummy');
        }
        $getFiles = fn(?string $word) => array_column($this->BurgerEditorService->searchImages($word), 'file');

        $this->assertSame([$gaikan . '.png', $staff . '.jpg', 'plain.png'], $getFiles(null));
        $this->assertSame([$gaikan . '.png'], $getFiles('外観'));
        $this->assertSame([$staff . '.jpg'], $getFiles('3'));
        $this->assertSame([], $getFiles('ありません'));

        $image = $this->BurgerEditorService->searchImages('外観')[0];
        // エスケープは表示する側で行う
        $this->assertSame('会社の<外観>.png', $image['name']);
        $this->assertSame('/files/' . $gaikan . '.png', $image['url']);
        $this->assertSame('/files/' . $gaikan . '__org.png', $image['original']);
        $this->assertSame('/files/' . $gaikan . '__small.png', $image['thumb']);
        // サイズ別のファイルがない場合は 0
        $this->assertSame(0, $this->BurgerEditorService->searchImages('スタッフ')[0]['original']);
    }

    /**
     * test validateImage と saveImage
     */
    public function test_saveImage()
    {
        $this->setBaseDir('imageFileBaseDir', $this->tmpDir);
        file_put_contents($this->tmpDir . '7__YQ.png', 'dummy');
        $create = function(string $name, string $content) {
            $path = $this->tmpDir . '.' . uniqid();
            file_put_contents($path, $content);
            return new UploadedFile($path, filesize($path), UPLOAD_ERR_OK, $name);
        };
        $png = file_get_contents(Plugin::path('BcBurgerEditor') . 'webroot' . DS . 'img' . DS . 'bg-sample.png');

        $this->assertNull($this->BurgerEditorService->validateImage($create('外観.png', $png)));
        $this->assertNotNull($this->BurgerEditorService->validateImage($create('外観.png', '<script></script>')));
        // 拡張子と中身が一致しない
        $this->assertNotNull($this->BurgerEditorService->validateImage($create('外観.jpg', $png)));
        $this->assertNotNull($this->BurgerEditorService->validateImage($create('外観.php', $png)));

        $base = '8__' . BurgerEditorUtil::b64e('外観');
        $this->assertSame(
            [$base . '__org.png', $base . '__small.png', $base . '.png'],
            $this->BurgerEditorService->saveImage($create('外観.png', $png))
        );
        $this->assertFileExists($this->tmpDir . $base . '.png');
    }

    /**
     * test deleteImage
     *
     * サイズ別のファイルもあわせて削除し、保存先の外のファイルは削除しない
     */
    public function test_deleteImage()
    {
        $imageDir = $this->tmpDir . 'img' . DS;
        mkdir($imageDir);
        $this->setBaseDir('imageFileBaseDir', $imageDir);
        foreach(['img/1__YQ.png', 'img/1__YQ__org.png', 'img/1__YQ__small.png', 'img/2__Yg.png', 'outside.png'] as $file) {
            file_put_contents($this->tmpDir . $file, 'dummy');
        }
        try {
            $this->assertTrue($this->BurgerEditorService->deleteImage('1__YQ.png'));
            $this->assertSame(['2__Yg.png'], array_values(array_diff(scandir($imageDir), ['.', '..'])));

            $this->assertFalse($this->BurgerEditorService->deleteImage('1__YQ.png'));
            $this->assertFalse($this->BurgerEditorService->deleteImage(''));
            $this->assertFalse($this->BurgerEditorService->deleteImage('../outside.png'));
            $this->assertFileExists($this->tmpDir . 'outside.png');
        } finally {
            array_map('unlink', glob($imageDir . '*'));
            rmdir($imageDir);
        }
    }

}
