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

namespace BcBurgerEditor\Test\TestCase\Controller\Admin;

use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BcBurgerEditor\Controller\Admin\BurgerEditorController;
use BcBurgerEditor\Lib\BurgerEditorUtil;
use BcBurgerEditor\Service\BurgerEditorService;
use Cake\Core\Configure;
use Cake\Core\Configure\Engine\PhpConfig;
use Cake\Core\Plugin;
use Cake\Event\EventManager;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use Laminas\Diactoros\UploadedFile;

/**
 * BurgerEditorControllerTest
 *
 * 各アクションが exit せず Response を返すことを含めて検証する
 */
class BurgerEditorControllerTest extends BcTestCase
{
    use ScenarioAwareTrait;

    /**
     * setUp
     */
    public function setUp(): void
    {
        parent::setUp();
        // 本プラグインはマイグレーションを持たず tests/bootstrap.php の一覧に含まれないため、
        // ルートを接続するにはリクエストごとに生成される app へ明示的に読み込ませる必要がある
        $this->appPluginsToLoad[] = 'BcBurgerEditor';
        // プラグインの設定はテストプロセスには読み込まれないため明示的に読み込む
        // （Bge.fileShare 等が未定義だと保存先の解決結果が実行時と変わる）
        if (Configure::read('Bge') === null) {
            if (!in_array('baser', Configure::configured(), true)) {
                Configure::config('baser', new PhpConfig());
            }
            Configure::load('BcBurgerEditor.setting', 'baser');
        }

        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loginAdmin($this->getRequest('/baser/admin'));
    }

    /**
     * tearDown
     *
     * アップロード先は実環境と同じ webroot/files/bgeditor 配下となるため、
     * テストが作成したファイルを必ず削除する
     */
    public function tearDown(): void
    {
        foreach($this->uploadedPaths as $path) {
            if (file_exists($path)) unlink($path);
        }
        $this->uploadedPaths = [];
        // エラーとなり保存先へ移動されなかったアップロード用の一時ファイルも削除する
        foreach($this->tmpUploadPaths as $path) {
            if (file_exists($path)) unlink($path);
        }
        $this->tmpUploadPaths = [];
        parent::tearDown();
    }

    /**
     * テストが作成したファイルのパス
     *
     * @var array
     */
    private $uploadedPaths = [];

    /**
     * テストが作成したアップロード用の一時ファイルのパス
     *
     * @var array
     */
    private $tmpUploadPaths = [];

    /**
     * 指定したファイル名を基準に、サイズ別を含む生成物を後始末の対象として登録する
     *
     * @param string $baseDir
     * @param string $fileId
     * @return void
     */
    private function registerUploadedPaths($baseDir, $fileId)
    {
        foreach(glob($baseDir . $fileId . '__*') as $path) {
            $this->uploadedPaths[] = $path;
        }
    }

    /**
     * test img_list
     */
    public function test_img_list()
    {
        $this->get('/baser/admin/bc-burger-editor/burger_editor/img_list');
        $this->assertResponseOk();
        $this->assertContentType('application/json');

        $result = json_decode((string)$this->_response->getBody(), true);
        $this->assertIsArray($result);
        $this->assertFalse($result['error']);
        $this->assertArrayHasKey('data', $result);
        $this->assertArrayHasKey('pagination', $result);
        // 先頭には「画像無し」が入る
        $this->assertSame('画像無し', $result['data'][0]['name']);
    }

    /**
     * test img_list
     *
     * ページ番号を指定してもエラーとならない
     */
    public function test_img_list_withQuery()
    {
        $this->get('/baser/admin/bc-burger-editor/burger_editor/img_list?word=notfound&page=2');
        $this->assertResponseOk();
        $result = json_decode((string)$this->_response->getBody(), true);
        $this->assertFalse($result['error']);
    }

    /**
     * test file_list
     */
    public function test_file_list()
    {
        $this->get('/baser/admin/bc-burger-editor/burger_editor/file_list');
        $this->assertResponseOk();
        $this->assertContentType('application/json');

        $result = json_decode((string)$this->_response->getBody(), true);
        $this->assertFalse($result['error']);
        $this->assertArrayHasKey('pagination', $result);
    }

    /**
     * test img_delete
     *
     * 存在しないファイルを指定した場合は 0 を返す
     */
    public function test_img_delete_withMissingFile()
    {
        $this->enableCsrfToken();
        $this->post('/baser/admin/bc-burger-editor/burger_editor/img_delete', ['file' => 'not-exists.jpg']);
        $this->assertResponseOk();
        $this->assertSame('0', (string)$this->_response->getBody());
    }

    /**
     * test file_delete
     */
    public function test_file_delete_withMissingFile()
    {
        $this->enableCsrfToken();
        $this->post('/baser/admin/bc-burger-editor/burger_editor/file_delete', ['file' => 'not-exists.pdf']);
        $this->assertResponseOk();
        $this->assertSame('1', (string)$this->_response->getBody());
    }

    /**
     * test img_upload
     *
     * ファイルが送信されていない場合はエラーを返す
     */
    public function test_img_upload_withoutFile()
    {
        $this->enableCsrfToken();
        $this->post('/baser/admin/bc-burger-editor/burger_editor/img_upload');
        $this->assertResponseOk();

        $result = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame('ファイルがアップロードされていません', $result['error']);
    }

    /**
     * test file_upload
     *
     * ファイルが送信されていない場合はエラーを返す
     */
    public function test_file_upload_withoutFile()
    {
        $this->enableCsrfToken();
        $this->post('/baser/admin/bc-burger-editor/burger_editor/file_upload');
        $this->assertResponseOk();

        $result = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame('ファイルがアップロードされていません', $result['error']);
    }

    /**
     * test img_upload
     *
     * 画像以外を送信した場合はエラーを返す
     */
    public function test_img_upload_withNotImageFile()
    {
        $this->enableCsrfToken();
        $this->configRequest(['files' => ['file' => $this->createUploadedFile('sample.txt', 'text/plain', 'dummy')]]);
        $this->post('/baser/admin/bc-burger-editor/burger_editor/img_upload');
        $this->assertResponseOk();

        $result = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame('画像形式のファイルをアップロードしてください', $result['error']);
    }

    /**
     * test img_upload
     *
     * 拡張子が画像でも中身が画像でないファイルはエラーを返す
     */
    public function test_img_upload_withFakeImageContent()
    {
        $this->enableCsrfToken();
        $this->configRequest(['files' => ['file' => $this->createUploadedFile('fake.gif', 'image/gif', '<html><script>alert(1)</script></html>')]]);
        $this->post('/baser/admin/bc-burger-editor/burger_editor/img_upload');
        $this->assertResponseOk();

        $result = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame('画像形式のファイルをアップロードしてください', $result['error']);
    }

    /**
     * test img_upload
     *
     * 拡張子と中身の画像形式が一致しないファイルはエラーを返す
     */
    public function test_img_upload_withMismatchedImageContent()
    {
        $this->enableCsrfToken();
        $png = file_get_contents(Plugin::path('BcBurgerEditor') . 'webroot' . DS . 'img' . DS . 'bg-sample.png');
        $this->configRequest(['files' => ['file' => $this->createUploadedFile('mismatch.gif', 'image/gif', $png)]]);
        $this->post('/baser/admin/bc-burger-editor/burger_editor/img_upload');
        $this->assertResponseOk();

        $result = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame('画像形式のファイルをアップロードしてください', $result['error']);
    }

    /**
     * test img_upload
     *
     * 画像が保存され、一覧に反映される
     */
    public function test_img_upload()
    {
        $this->enableCsrfToken();
        $this->configRequest(['files' => ['file' => $this->createUploadedFile(
                'テスト画像.png',
                'image/png',
                file_get_contents(Plugin::path('BcBurgerEditor') . 'webroot' . DS . 'img' . DS . 'bg-sample.png')
            )]]);
        $this->post('/baser/admin/bc-burger-editor/burger_editor/img_upload');
        $this->assertResponseOk();

        $result = json_decode((string)$this->_response->getBody(), true);
        $this->assertFalse($result['error'], is_string($result['error'])? $result['error'] : '');
        // 「画像無し」の次にアップロードした画像が並ぶ
        $this->assertSame('テスト画像.png', $result['data'][1]['name']);
        $this->registerUploadedPaths($this->getSavePath('img'), $result['data'][1]['fileId']);
    }

    /**
     * test file_upload
     *
     * 許可されていない拡張子はエラーを返す
     */
    public function test_file_upload_withNotAllowedExtension()
    {
        $this->enableCsrfToken();
        $this->configRequest(['files' => ['file' => $this->createUploadedFile('sample.exe', 'application/octet-stream', 'dummy')]]);
        $this->post('/baser/admin/bc-burger-editor/burger_editor/file_upload');
        $this->assertResponseOk();

        $result = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame('許可されていないファイル形式です', $result['error']);
    }


    /**
     * test file_upload
     *
     * Bge.allowedAdmin が有効でもサーバーサイドで解釈され得る拡張子は受け付けない
     *
     * allowedAdmin は allowedExt 以外の拡張子を許可する設定だが、
     * Bge.deniedExtension に該当するものはこの設定に関係なく拒否される。
     *
     * @dataProvider deniedExtensionDataProvider
     */
    public function test_file_upload_withAllowedAdmin_andDeniedExtension($filename)
    {
        $this->allowAdminAnyExtension();
        $this->enableCsrfToken();
        $this->configRequest(['files' => ['file' => $this->createUploadedFile($filename, 'text/plain', 'dummy')]]);
        $this->post('/baser/admin/bc-burger-editor/burger_editor/file_upload');
        $this->assertResponseOk();

        $result = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame('許可されていないファイル形式です', $result['error'], "{$filename} が拒否されていません");
    }

    /**
     * test file_upload
     *
     * Bge.allowedAdmin が有効な場合、拒否対象外の拡張子は allowedExt に無くても許可する
     *
     * 拡張子制限の強化によって allowedAdmin 本来の用途が損なわれていないことを確認する。
     */
    public function test_file_upload_withAllowedAdmin()
    {
        $this->allowAdminAnyExtension();
        $this->enableCsrfToken();
        $this->configRequest(['files' => ['file' => $this->createUploadedFile('sample.psd', 'application/octet-stream', 'dummy')]]);
        $this->post('/baser/admin/bc-burger-editor/burger_editor/file_upload');
        $this->assertResponseOk();

        $result = json_decode((string)$this->_response->getBody(), true);
        $this->assertFalse($result['error'], is_string($result['error'])? $result['error'] : '');
        $this->registerUploadedPaths($this->getSavePath('other'), $result['data'][0]['fileId']);
    }

    /**
     * Bge.allowedAdmin を有効にする
     *
     * リクエスト中にプラグインの bootstrap が setting.php を再読込するため、
     * post の前に Configure::write してもスカラー値は上書きされてしまう。
     * bootstrap より後に発生するイベントで書き込む必要がある。
     *
     * @return void
     */
    private function allowAdminAnyExtension()
    {
        EventManager::instance()->on('Controller.initialize', function() {
            Configure::write('Bge.allowedAdmin', true);
        });
    }

    /**
     * test file_upload
     *
     * サーバーサイドで解釈され得る拡張子は受け付けない
     *
     * @dataProvider deniedExtensionDataProvider
     */
    public function test_file_upload_withDeniedExtension($filename)
    {
        $this->enableCsrfToken();
        $this->configRequest(['files' => ['file' => $this->createUploadedFile($filename, 'text/plain', 'dummy')]]);
        $this->post('/baser/admin/bc-burger-editor/burger_editor/file_upload');
        $this->assertResponseOk();

        $result = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame('許可されていないファイル形式です', $result['error'], "{$filename} が拒否されていません");
    }

    public static function deniedExtensionDataProvider()
    {
        return [
            ['sample.php'],
            // 大文字混在でも拒否する
            ['sample.pHp'],
            ['sample.PHP'],
            ['sample.phtml'],
            ['sample.phar'],
            ['sample.php5'],
            ['sample.cgi'],
            ['.htaccess'],
        ];
    }

    /**
     * test file_upload
     *
     * Bge.deniedExtension は Bge.allowedExt より優先される
     *
     * allowedExt に含まれる拡張子であっても、deniedExtension に指定されていれば
     * 受け付けない。allowedExt に含まれる txt を deniedExtension に加えることで、
     * allowedAdmin が無効な場合でも deniedExtension の判定が先に働くことを確認する。
     */
    public function test_file_upload_deniedExtensionTakesPrecedence()
    {
        // Configure::load は配列を追記するため、この指定はリクエスト中も保持される
        Configure::write('Bge.deniedExtension', ['txt']);
        $this->enableCsrfToken();
        $this->configRequest(['files' => ['file' => $this->createUploadedFile('sample.txt', 'text/plain', 'dummy')]]);
        $this->post('/baser/admin/bc-burger-editor/burger_editor/file_upload');
        $this->assertResponseOk();

        $result = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame('許可されていないファイル形式です', $result['error']);
    }

    /**
     * test file_upload
     *
     * 複数のドットを含むファイル名でも、保存名の拡張子は末尾の1つだけになる
     */
    public function test_file_upload_withMultipleDots()
    {
        $this->enableCsrfToken();
        $this->configRequest(['files' => ['file' => $this->createUploadedFile('sample.php.txt', 'text/plain', 'dummy')]]);
        $this->post('/baser/admin/bc-burger-editor/burger_editor/file_upload');
        $this->assertResponseOk();

        $result = json_decode((string)$this->_response->getBody(), true);
        $this->assertFalse($result['error'], is_string($result['error'])? $result['error'] : '');

        $this->registerUploadedPaths($this->getSavePath('other'), $result['data'][0]['fileId']);
        $this->assertCount(1, $this->uploadedPaths);
        $this->assertStringEndsWith('.txt', $this->uploadedPaths[0]);
        $this->assertStringNotContainsString('.php', basename($this->uploadedPaths[0]));
    }

    /**
     * test file_upload / file_delete
     *
     * ファイルが保存され、削除できる
     */
    public function test_file_upload()
    {
        $this->enableCsrfToken();
        $this->configRequest(['files' => ['file' => $this->createUploadedFile('テスト資料.txt', 'text/plain', 'dummy')]]);
        $this->post('/baser/admin/bc-burger-editor/burger_editor/file_upload');
        $this->assertResponseOk();

        $result = json_decode((string)$this->_response->getBody(), true);
        $this->assertFalse($result['error'], is_string($result['error'])? $result['error'] : '');
        $this->assertSame('テスト資料.txt', $result['data'][0]['name']);

        // 実ファイルが保存されている
        $this->registerUploadedPaths($this->getSavePath('other'), $result['data'][0]['fileId']);
        $this->assertCount(1, $this->uploadedPaths);
    }

    /**
     * test file_upload
     *
     * 一覧のファイル名は HTML エスケープして返す（一覧ダイアログで HTML として描画されるため）
     */
    public function test_file_upload_escapesFileName()
    {
        $this->enableCsrfToken();
        $this->configRequest(['files' => ['file' => $this->createUploadedFile('<b onclick=x>資料.txt', 'text/plain', 'dummy')]]);
        $this->post('/baser/admin/bc-burger-editor/burger_editor/file_upload');
        $this->assertResponseOk();
        $result = json_decode((string)$this->_response->getBody(), true);
        $this->assertFalse($result['error'], is_string($result['error'])? $result['error'] : '');
        $this->assertSame('&lt;b onclick=x&gt;資料.txt', $result['data'][0]['name']);
        $this->registerUploadedPaths($this->getSavePath('other'), $result['data'][0]['fileId']);
    }

    /**
     * test img_upload
     *
     * 一覧のファイル名は HTML エスケープして返す（一覧ダイアログで HTML として描画されるため）
     */
    public function test_img_upload_escapesFileName()
    {
        $this->enableCsrfToken();
        $this->configRequest(['files' => ['file' => $this->createUploadedFile(
            '<b onclick=x>画像.png',
            'image/png',
            file_get_contents(Plugin::path('BcBurgerEditor') . 'webroot' . DS . 'img' . DS . 'bg-sample.png')
        )]]);
        $this->post('/baser/admin/bc-burger-editor/burger_editor/img_upload');
        $this->assertResponseOk();
        $result = json_decode((string)$this->_response->getBody(), true);
        $this->assertFalse($result['error'], is_string($result['error'])? $result['error'] : '');
        $this->assertSame('&lt;b onclick=x&gt;画像.png', $result['data'][1]['name']);
        $this->registerUploadedPaths($this->getSavePath('img'), $result['data'][1]['fileId']);
    }

    /**
     * test file_delete
     *
     * 保存済みファイルが削除される
     */
    public function test_file_delete()
    {
        $filename = '9999__' . BurgerEditorUtil::b64e('削除対象') . '.txt';
        $filePath = $this->getSavePath('other') . $filename;
        file_put_contents($filePath, 'dummy');

        $this->enableCsrfToken();
        $this->post('/baser/admin/bc-burger-editor/burger_editor/file_delete', ['file' => $filename]);
        $this->assertResponseOk();
        $this->assertFileDoesNotExist($filePath);
    }

    /**
     * test img_delete
     *
     * 保存済み画像がサイズ別ファイルも含めて削除される
     */
    public function test_img_delete()
    {
        $base = '9999__' . BurgerEditorUtil::b64e('削除対象');
        $paths = [
            $this->getSavePath('img') . $base . '.png',
            $this->getSavePath('img') . $base . '__org.png',
            $this->getSavePath('img') . $base . '__small.png',
        ];
        foreach($paths as $path) {
            file_put_contents($path, 'dummy');
        }

        $this->enableCsrfToken();
        $this->post('/baser/admin/bc-burger-editor/burger_editor/img_delete', ['file' => $base . '.png']);
        $this->assertResponseOk();
        $this->assertSame('1', (string)$this->_response->getBody());
        foreach($paths as $path) {
            $this->assertFileDoesNotExist($path);
        }
    }

    /**
     * 保存先パスを取得する
     *
     * @param string $type img|other
     * @return string
     */
    private function getSavePath($type)
    {
        $service = new BurgerEditorService();
        $service->setupSavePath();
        return $type === 'img'? $service->getImageFileBaseDir() : $service->getOtherFileBaseDir();
    }

    /**
     * テスト用のアップロードファイルを生成する
     *
     * @param string $filename
     * @param string $type
     * @param string $content
     * @return UploadedFile
     */
    private function createUploadedFile($filename, $type, $content)
    {
        $tmpPath = TMP . 'bc_burger_editor_upload_' . uniqid() . '_' . $filename;
        file_put_contents($tmpPath, $content);
        $this->tmpUploadPaths[] = $tmpPath;
        return new UploadedFile($tmpPath, filesize($tmpPath), UPLOAD_ERR_OK, $filename, $type);
    }

    /**
     * test __construct
     *
     * Bge.fileListPerPage・Bge.imageListPerPage で一覧の1ページあたりの件数を変更でき、
     * 正の整数でない値は無視する
     *
     * @dataProvider listPerPageDataProvider
     */
    public function test_construct_listPerPage($value, $expected)
    {
        Configure::write('Bge.fileListPerPage', $value);
        Configure::write('Bge.imageListPerPage', $value);
        $controller = new BurgerEditorController($this->getRequest('/baser/admin/bc-burger-editor/burger_editor/img_list'));

        $this->assertSame($expected, $this->getPrivateProperty($controller, 'fileListPerPage'));
        $this->assertSame($expected, $this->getPrivateProperty($controller, 'imageListPerPage'));
    }

    public static function listPerPageDataProvider()
    {
        return [
            'int' => [20, 20],
            'numeric string' => ['5', 5],
            'zero' => [0, 10],
            'negative' => [-1, 10],
            'not numeric' => ['abc', 10],
            'null' => [null, 10],
        ];
    }

    /**
     * test img_list
     *
     * Bge.imageListPerPage の件数ごとにページを分ける（先頭の「画像無し」を含む）
     */
    public function test_img_list_withImageListPerPage()
    {
        $this->writeConfigOnRequest(['Bge.imageListPerPage' => 2]);
        $saveDir = $this->getSavePath('img');
        // 保存先にある他の画像に影響されないよう、検索ワードでこのテストの画像だけに絞り込む
        foreach(['9997', '9998', '9999'] as $fileId) {
            $path = $saveDir . $fileId . '__' . BurgerEditorUtil::b64e('bge-per-page-test') . '.png';
            copy(Plugin::path('BcBurgerEditor') . 'webroot' . DS . 'img' . DS . 'bg-sample.png', $path);
            $this->uploadedPaths[] = $path;
        }

        $this->get('/baser/admin/bc-burger-editor/burger_editor/img_list?page=2&word=bge-per-page-test');
        $this->assertResponseOk();

        $result = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame(['9998', '9997'], array_column($result['data'], 'fileId'));
        // 指定したページ番号はクエリの文字列のまま返る
        $this->assertEquals(2, $result['pagination']['currentPageNumber']);
        $this->assertSame(2, $result['pagination']['pageMaxNumber']);
    }

    /**
     * test img_upload
     *
     * Bge.noResizeExtension の拡張子（初期値は gif）はリサイズせず、そのままコピーする
     */
    public function test_img_upload_withNoResizeExtension()
    {
        $result = $this->uploadImage('アニメ.gif', 'image/gif', $this->createImage('gif', 700, 10));
        $this->assertFalse($result['error'], is_string($result['error'])? $result['error'] : '');

        // 元画像・元サイズ・サムネイルの3つだけを作成し、いずれも元画像と同じ内容になる
        $this->assertCount(3, $this->uploadedPaths);
        $hashes = array_unique(array_map('md5_file', $this->uploadedPaths));
        $this->assertCount(1, $hashes);
        $this->assertSame(700, getimagesize($this->uploadedPaths[0])[0]);
    }

    /**
     * test img_upload
     *
     * リサイズせずコピーした画像にも、設定された権限（BcApp.filePermission）を適用する
     */
    public function test_img_upload_noResizeExtensionFilePermission()
    {
        $this->writeConfigOnRequest(['BcApp.filePermission' => 0640]);
        $result = $this->uploadImage('権限.gif', 'image/gif', $this->createImage('gif', 10, 10));
        $this->assertFalse($result['error'], is_string($result['error'])? $result['error'] : '');

        $fileId = $result['data'][1]['fileId'];
        $baseFile = $this->getSavePath('img') . $fileId . '__' . BurgerEditorUtil::b64e('権限');
        foreach(['__org.gif', '__small.gif'] as $suffix) {
            $this->assertSame('0640', substr(sprintf('%o', fileperms($baseFile . $suffix)), -4), $suffix);
        }
    }

    /**
     * test img_upload
     *
     * Bge.noResizeExtension に含まれない拡張子は、Bge.uploadImageSize の幅にリサイズする
     */
    public function test_img_upload_resizesImage()
    {
        $this->writeConfigOnRequest(['Bge.noResizeExtension' => []]);
        $result = $this->uploadImage('画像.gif', 'image/gif', $this->createImage('gif', 700, 10));
        $this->assertFalse($result['error'], is_string($result['error'])? $result['error'] : '');
        $fileId = $result['data'][1]['fileId'];

        $baseFile = $this->getSavePath('img') . $fileId . '__' . BurgerEditorUtil::b64e('画像');
        // サムネイルは imgSizeWidthSmall（600px）に縮小する
        $this->assertSame(600, getimagesize($baseFile . '__small.gif')[0]);
        // 元サイズ（imgSizeWidthMax）・標準サイズ（imgSizeWidthDefault）より小さい画像は拡大しない
        $this->assertSame(700, getimagesize($baseFile . '__org.gif')[0]);
        $this->assertSame(700, getimagesize($baseFile . '.gif')[0]);
    }

    /**
     * test img_upload
     *
     * JPEG・PNG は、標準サイズ・元サイズ・サムネイルの3つを設定の幅にリサイズして保存し、
     * 読み込み元の一時ファイルを残さない
     *
     * @dataProvider uploadResizeDataProvider
     */
    public function test_img_upload_resizesJpegAndPng($type, $filename, $mime)
    {
        $tmpFilesBefore = glob(TMP . 'bge*');
        // 元サイズの幅（初期値 2400px）を超える画像をアップロードする
        $result = $this->uploadImage($filename, $mime, $this->createImage($type, 3000, 20));
        $this->assertFalse($result['error'], is_string($result['error'])? $result['error'] : '');
        $fileId = $result['data'][1]['fileId'];

        $baseFile = $this->getSavePath('img') . $fileId . '__' . BurgerEditorUtil::b64e('画像');
        $ext = pathinfo($filename, PATHINFO_EXTENSION);
        $size = Configure::read('Bge.uploadImageSize');
        $this->assertSame($size['imgSizeWidthSmall'], getimagesize($baseFile . '__small.' . $ext)[0]);
        $this->assertSame($size['imgSizeWidthMax'], getimagesize($baseFile . '__org.' . $ext)[0]);
        $this->assertSame($size['imgSizeWidthDefault'], getimagesize($baseFile . '.' . $ext)[0]);
        $this->assertCount(3, $this->uploadedPaths);
        // 読み込み元の一時ファイルを残さない
        $this->assertSame($tmpFilesBefore, glob(TMP . 'bge*'));
    }

    public static function uploadResizeDataProvider()
    {
        return [
            'png' => ['png', '画像.png', 'image/png'],
            'jpeg' => ['jpeg', '画像.jpg', 'image/jpeg'],
        ];
    }

    /**
     * test img_upload
     *
     * 保存に失敗した場合はエラーを返し、その画像のファイルを残さず、一時ファイルも残さない
     */
    public function test_img_upload_failsToSave()
    {
        // 次に採番される ID の __small の保存先にフォルダがあると、サムネイルの保存に失敗する
        $service = new BurgerEditorService();
        $service->setupSavePath();
        $service->getImageList();
        $fileId = $service->nextImageFileId();
        $baseFile = $service->getImageFileBaseDir() . $fileId . '__' . BurgerEditorUtil::b64e('画像');
        $blocker = $baseFile . '__small.png';
        mkdir($blocker);
        $tmpFilesBefore = glob(TMP . 'bge*');

        try {
            $result = $this->uploadImage('画像.png', 'image/png', $this->createImage('png', 3000, 20));
            $this->assertSame('画像の保存に失敗しました', $result['error']);
            $this->assertSame('画像の保存に失敗しました', $result['data']);
            // 失敗前に作成した元サイズのファイルも残らない
            $this->assertFileDoesNotExist($baseFile . '__org.png');
            $this->assertFileDoesNotExist($baseFile . '.png');
            $this->assertSame($tmpFilesBefore, glob(TMP . 'bge*'));
        } finally {
            if (is_dir($blocker)) rmdir($blocker);
        }
    }

    /**
     * test img_upload
     *
     * Bge.uploadImageDataSize を超える画像はエラーを返す
     */
    public function test_img_upload_exceedsDataSize()
    {
        $this->writeConfigOnRequest(['Bge.uploadImageDataSize' => 10]);
        $result = $this->uploadImage('画像.png', 'image/png', $this->createImage('png', 10, 10));
        $this->assertIsString($result['error']);
        $this->assertStringStartsWith('データサイズは', $result['error']);
    }

    /**
     * test file_upload
     *
     * Bge.uploadFileDataSize を超えるファイルはエラーを返す
     */
    public function test_file_upload_exceedsDataSize()
    {
        $this->writeConfigOnRequest(['Bge.uploadFileDataSize' => 10]);
        $this->enableCsrfToken();
        $this->configRequest(['files' => ['file' => $this->createUploadedFile('sample.txt', 'text/plain', str_repeat('a', 11))]]);
        $this->post('/baser/admin/bc-burger-editor/burger_editor/file_upload');
        $this->assertResponseOk();

        $result = json_decode((string)$this->_response->getBody(), true);
        if ($result['error'] === false && isset($result['data'][0]['fileId'])) {
            // エラーとならず保存されてしまった場合も残さない
            $this->registerUploadedPaths($this->getSavePath('other'), $result['data'][0]['fileId']);
        }
        $this->assertIsString($result['error']);
        $this->assertStringStartsWith('データサイズは', $result['error']);
    }

    /**
     * test img_upload / file_upload
     *
     * アップロードに失敗したファイルはエラーを返す
     *
     * @dataProvider uploadErrorDataProvider
     */
    public function test_upload_withUploadError($action, $filename, $error, $expected)
    {
        $tmpPath = TMP . 'bc_burger_editor_upload_' . uniqid() . '_' . $filename;
        file_put_contents($tmpPath, 'dummy');
        $this->tmpUploadPaths[] = $tmpPath;
        $this->enableCsrfToken();
        $this->configRequest(['files' => ['file' => new UploadedFile($tmpPath, 5, $error, $filename, 'application/octet-stream')]]);
        $this->post('/baser/admin/bc-burger-editor/burger_editor/' . $action);
        $this->assertResponseOk();

        $result = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame($expected, $result['error']);
    }

    public static function uploadErrorDataProvider()
    {
        return [
            'img ini size' => ['img_upload', 'sample.png', UPLOAD_ERR_INI_SIZE, 'ファイル容量が大きすぎます'],
            'img partial' => ['img_upload', 'sample.png', UPLOAD_ERR_PARTIAL, 'ファイルが正しくアップロードされませんでした'],
            'file ini size' => ['file_upload', 'sample.txt', UPLOAD_ERR_INI_SIZE, 'ファイル容量が大きすぎます'],
            'file partial' => ['file_upload', 'sample.txt', UPLOAD_ERR_PARTIAL, 'ファイルが正しくアップロードされませんでした'],
        ];
    }

    /**
     * test file_upload / file_list
     *
     * Bge.fileShare が無効の場合は、ログインユーザーの ID のフォルダに保存し、
     * ダウンロード用の URL にもユーザーの ID を含める
     */
    public function test_file_upload_withoutFileShare()
    {
        $this->writeConfigOnRequest(['Bge.fileShare' => false]);
        $otherDir = $this->getSavePath('other') . '1' . DS;
        // 保存先の解決時には画像用・それ以外用の両方のフォルダを作成する。
        // 既に存在するフォルダは削除しないよう、テストで作成したものだけを後片付けの対象にする
        $createdDirs = array_values(array_filter(
            [$this->getSavePath('img') . '1' . DS, $otherDir],
            fn($dir) => !is_dir($dir)
        ));

        try {
            $this->enableCsrfToken();
            $this->configRequest(['files' => ['file' => $this->createUploadedFile('資料.txt', 'text/plain', 'dummy')]]);
            $this->post('/baser/admin/bc-burger-editor/burger_editor/file_upload');
            $this->assertResponseOk();

            $result = json_decode((string)$this->_response->getBody(), true);
            $this->assertFalse($result['error'], is_string($result['error'])? $result['error'] : '');
            $fileId = $result['data'][0]['fileId'];
            $this->registerUploadedPaths($otherDir, $fileId);
            $this->assertCount(1, $this->uploadedPaths);
            $this->assertSame(
                '/bc-burger-editor/burger_editor/dl/1/' . $fileId . '__' . BurgerEditorUtil::b64e('資料') . '.txt',
                $result['data'][0]['url']
            );
        } finally {
            foreach($this->uploadedPaths as $path) {
                if (file_exists($path)) unlink($path);
            }
            foreach($createdDirs as $dir) {
                if (is_dir($dir)) rmdir($dir);
            }
        }
    }

    /**
     * リクエスト中に Configure へ書き込む
     *
     * リクエスト中にプラグインの bootstrap が setting.php を再読込するため、
     * コントローラーのコンストラクタで読み込む設定は、bootstrap の後でコントローラーの生成より前に書き込む
     *
     * @param array $values
     * @return void
     */
    private function writeConfigOnRequest(array $values)
    {
        EventManager::instance()->on('Server.buildMiddleware', function() use ($values) {
            foreach($values as $key => $value) {
                Configure::write($key, $value);
            }
        });
    }

    /**
     * 画像をアップロードし、結果を返す
     *
     * 保存された場合は、サイズ別を含む生成物を後片付けの対象にする
     * （エラーとなるはずのテストで保存されてしまった場合も残さないため）
     *
     * @param string $filename
     * @param string $type
     * @param string $content
     * @return array
     */
    private function uploadImage($filename, $type, $content)
    {
        $this->enableCsrfToken();
        $this->configRequest(['files' => ['file' => $this->createUploadedFile($filename, $type, $content)]]);
        $this->post('/baser/admin/bc-burger-editor/burger_editor/img_upload');
        $this->assertResponseOk();
        $result = json_decode((string)$this->_response->getBody(), true);
        if ($result['error'] === false && isset($result['data'][1]['fileId'])) {
            $this->registerUploadedPaths($this->getSavePath('img'), $result['data'][1]['fileId']);
        }
        return $result;
    }

    /**
     * テスト用の画像を作成し、その内容を返す
     *
     * @param string $type gif|jpeg|png
     * @param int $width
     * @param int $height
     * @return string
     */
    private function createImage($type, $width, $height)
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        match ($type) {
            'gif' => imagegif($image),
            'jpeg' => imagejpeg($image),
            default => imagepng($image),
        };
        return ob_get_clean();
    }

    /**
     * test get_filename
     *
     * エンコードされたファイル名が復元される
     */
    public function test_get_filename()
    {
        $encoded = '12__' . BurgerEditorUtil::b64e('サンプル') . '.jpg';
        $this->get('/baser/admin/bc-burger-editor/burger_editor/get_filename/' . $encoded);
        $this->assertResponseOk();
        $this->assertContentType('application/json');

        $result = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame('12.サンプル.jpg', $result['filename']);
    }

    /**
     * test get_filename
     *
     * 規則に合わないファイル名はそのまま返る
     */
    public function test_get_filename_withPlainName()
    {
        $this->get('/baser/admin/bc-burger-editor/burger_editor/get_filename/sample.jpg');
        $this->assertResponseOk();

        $result = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame('sample.jpg', $result['filename']);
    }

}
