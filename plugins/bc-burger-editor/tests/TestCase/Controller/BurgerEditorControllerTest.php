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

namespace BcBurgerEditor\Test\TestCase\Controller;

use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BcBurgerEditor\Lib\BurgerEditorUtil;
use Cake\Core\Configure;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * BurgerEditorControllerTest
 *
 * 公開側のファイルダウンロード（ログインしていなくても利用できる）を検証する
 */
class BurgerEditorControllerTest extends BcTestCase
{
    use ScenarioAwareTrait;

    /**
     * テストが作成したファイル
     *
     * @var string[]
     */
    private array $tmpFiles = [];

    /**
     * テストが作成したフォルダ
     *
     * @var string[]
     */
    private array $tmpDirs = [];

    /**
     * setUp
     */
    public function setUp(): void
    {
        parent::setUp();
        // 本プラグインはマイグレーションを持たず tests/bootstrap.php の一覧に含まれないため、
        // ルートを接続するにはリクエストごとに生成される app へ明示的に読み込ませる必要がある
        $this->appPluginsToLoad[] = 'BcBurgerEditor';
        $this->loadFixtureScenario(InitAppScenario::class);
    }

    /**
     * tearDown
     */
    public function tearDown(): void
    {
        foreach($this->tmpFiles as $file) {
            if (file_exists($file)) unlink($file);
        }
        foreach(array_reverse($this->tmpDirs) as $dir) {
            if (is_dir($dir)) rmdir($dir);
        }
        parent::tearDown();
    }

    /**
     * 画像以外のファイルの保存先にファイルを作成する
     *
     * @param string $path 保存先からの相対パス
     * @param string $content
     * @return void
     */
    private function createOtherFile(string $path, string $content = 'dummy'): void
    {
        $fullPath = WWW_ROOT . 'files' . DS . 'bgeditor' . DS . 'other' . DS . $path;
        $dir = dirname($fullPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
            $this->tmpDirs[] = $dir;
        }
        if (file_exists($fullPath)) {
            $this->markTestSkipped($fullPath . ' が既に存在するため検証できません');
        }
        file_put_contents($fullPath, $content);
        $this->tmpFiles[] = $fullPath;
    }

    /**
     * test dl
     *
     * ログインしていなくても、保存名から元のファイル名を復元してファイルを返す
     */
    public function test_dl()
    {
        $filename = '9999__' . BurgerEditorUtil::b64e('資料') . '.txt';
        $this->createOtherFile($filename, 'download content');

        $this->get('/bc-burger-editor/burger_editor/dl/' . $filename);

        $this->assertResponseOk();
        $this->assertContentType('text/plain');
        $this->assertHeader('Content-Disposition', "inline; filename*=UTF-8''" . rawurlencode('資料.txt'));
        $this->assertSame(WWW_ROOT . 'files' . DS . 'bgeditor' . DS . 'other' . DS . $filename, $this->_response->getFile()->getPathname());
    }

    /**
     * test dl
     *
     * 保存名の規則に合わないファイル名は、そのままのファイル名で返す
     */
    public function test_dl_withPlainName()
    {
        $this->createOtherFile('bc-burger-editor-plain.txt');

        $this->get('/bc-burger-editor/burger_editor/dl/bc-burger-editor-plain.txt');

        $this->assertResponseOk();
        $this->assertHeader('Content-Disposition', "inline; filename*=UTF-8''bc-burger-editor-plain.txt");
    }

    /**
     * test dl
     *
     * Bge.fileShare が無効の場合の、ユーザーの ID のフォルダにあるファイルを返す
     * （1階層目は数値として扱う）
     */
    public function test_dl_withUserId()
    {
        $filename = '9999__' . BurgerEditorUtil::b64e('資料') . '.txt';
        $this->createOtherFile('9999' . DS . $filename);

        $this->get('/bc-burger-editor/burger_editor/dl/9999/' . $filename);
        $this->assertResponseOk();
        $this->assertHeader('Content-Disposition', "inline; filename*=UTF-8''" . rawurlencode('資料.txt'));

        // 1階層目は数値に変換するため、数値でない部分は無視される
        $this->get('/bc-burger-editor/burger_editor/dl/9999abc/' . $filename);
        $this->assertResponseOk();
    }

    /**
     * test dl
     *
     * MIME タイプが不明な拡張子は application/octet-stream で返す
     */
    public function test_dl_withUnknownMimeType()
    {
        $this->createOtherFile('bc-burger-editor-sample.unknownext');

        $this->get('/bc-burger-editor/burger_editor/dl/bc-burger-editor-sample.unknownext');

        $this->assertResponseOk();
        $this->assertContentType('application/octet-stream');
    }

    /**
     * test dl
     *
     * パスの指定が不正な場合や、ファイルが無い場合は 404 を返す
     *
     * @dataProvider dlNotFoundDataProvider
     */
    public function test_dl_notFound($path)
    {
        // 実在するファイル・フォルダを含むパスでも 404 となることを確認するため作成する
        $this->createOtherFile('bc-burger-editor-sample.txt');
        $this->createOtherFile('9999' . DS . 'bc-burger-editor-sample.txt');

        $this->get('/bc-burger-editor/burger_editor/dl' . $path);

        $this->assertResponseCode(404);
    }

    /**
     * test dl
     *
     * デバッグモードが無効の場合も、ファイルが無ければ 404 を返し、デバッグ情報を出力しない
     */
    public function test_dl_notFoundWithoutDebug()
    {
        $debug = Configure::read('debug');
        Configure::write('debug', false);
        try {
            $this->get('/bc-burger-editor/burger_editor/dl/bc-burger-editor-not-exists.txt');
            $this->assertResponseCode(404);
            $this->assertStringNotContainsString('Stack Trace', (string)$this->_response->getBody());
        } finally {
            Configure::write('debug', $debug);
        }
    }

    public static function dlNotFoundDataProvider()
    {
        return [
            'no path' => [''],
            // パスは2階層まで
            'three levels' => ['/bc-burger-editor-sample.txt/sub/sub'],
            'missing file' => ['/bc-burger-editor-not-exists.txt'],
            'directory' => ['/9999'],
            // 保存先より上の階層のファイルは返さない
            'traversal' => ['/..%2F..%2F..%2Findex.php'],
            'traversal with user id' => ['/9999/..%2F..%2F..%2F..%2Findex.php'],
        ];
    }

}
