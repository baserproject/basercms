<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.0.0
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BaserCore\Test\TestCase\View\Helper;

use BaserCore\Model\Entity\Content;
use BaserCore\Model\Entity\Page;
use BaserCore\Test\Scenario\ContentsScenario;
use BaserCore\Test\Scenario\PagesScenario;
use BaserCore\Test\Scenario\SiteConfigsScenario;
use BaserCore\Test\Scenario\SitesScenario;
use BaserCore\View\BcAdminAppView;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\View\Helper\BcUploadHelper;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * test for BcUploadHelper
 *
 * @property  BcUploadHelper $BcUpload
 */
class BcUploadHelperTest extends BcTestCase
{
    use ScenarioAwareTrait;

    /**
     * setUp
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->loadFixtureScenario(ContentsScenario::class);
        $this->loadFixtureScenario(SitesScenario::class);
        $this->loadFixtureScenario(SiteConfigsScenario::class);
        $this->loadFixtureScenario(PagesScenario::class);
        $this->BcUpload = new BcUploadHelper(new BcAdminAppView($this->getRequest()));
        $this->BcUpload->setTable('BaserCore.Contents');
    }

    /**
     * tearDown
     */
    public function tearDown(): void
    {
        unset($this->BcUpload);
        parent::tearDown();
    }

    /**
     * testInitialize
     *
     * @return void
     */
    public function testInitialize()
    {
        $this->assertNotEmpty($this->BcUpload->BcAdminForm);
        $this->assertNotEmpty($this->BcUpload->Html);
        $this->assertNotEmpty($this->BcUpload->siteConfigService);
    }

    /**
     * ファイルへのリンクタグを出力する
     */
    public function testFileLink()
    {
        $data = [
            'id' => '1',
            'name' => '画像（左）とテキスト',
            'eyecatch' => 'template1.jpg',
            'description' => '説明文',
            'modified' => '2013-07-21 01:41:12', 'created' => '2013-07-21 00:53:42',
        ];
        $request = $this->getRequest()->withData('Contents', $data);
        $BcUpload = new BcUploadHelper(new BcAdminAppView($request));
        $BcUpload->setTable('BaserCore.Contents');
        $result = $BcUpload->fileLink('eyecatch', new Content($data));
        $this->assertMatchesRegularExpression('/<a href=\"\/files\/contents\/template1\.jpg/', $result);
    }

    /**
     * ファイルへのリンクタグを出力する(hasMany対応)
     */
    public function testFileLinkHasManyField()
    {
        $data = [
            'content' => [
                'id' => '1',
                'name' => '画像（左）とテキスト',
                'eyecatch' => 'template1.jpg',
                'description' => '説明文',
                'modified' => '2013-07-21 01:41:12', 'created' => '2013-07-21 00:53:42',
            ]
        ];
        $request = $this->getRequest()->withData('Contents', $data);
        $BcUpload = new BcUploadHelper(new BcAdminAppView($request));
        $BcUpload->setTable('BaserCore.Contents');
        $result = $BcUpload->fileLink('content.eyecatch', new Page($data));
        $this->assertMatchesRegularExpression('/<a href=\"\/files\/contents\/template1\.jpg/', $result);
    }

    /**
     * アップロードした画像のタグを出力する
     */
    public function testUploadImage()
    {
        // オプションなし
        $result = $this->BcUpload->uploadImage('image', new Content(['image' => 'template1.jpg']));
        $this->assertMatchesRegularExpression('/^<a href=\"\/files\/contents\/template1\.jpg[^\"]*\"[^>]+?><img src=\"\/files\/contents\/template1\.jpg[^\"]*\"[^>]+?><\/a>/', $result);

        // サイズ指定あり
        $options = [
            'width' => '100',
            'height' => '80',
        ];
        $result = $this->BcUpload->uploadImage('image', new Content(['image' => 'template1.jpg']), $options);
        $this->assertMatchesRegularExpression('/^<a href=\"\/files\/contents\/template1\.jpg[^\"]*\"[^>]+?><img src=\"\/files\/contents\/template1\.jpg[^\"]*\"[^>]+?alt="" width="100" height="80"[^>]*?><\/a>/', $result);

        // 一時ファイルへのリンク（デフォルトでは colorbox 付きリンクで拡大できる）
        $options = [
            'tmp' => true
        ];
        $result = $this->BcUpload->uploadImage('eyecatch', new Content([
            'eyecatch' => 'template1.jpg',
            'eyecatch_tmp' => 'test'
        ]), $options);
        $expects = '<a href="/baser-core/uploads/tmp/test" rel="colorbox"><img src="/baser-core/uploads/tmp/medium/test" alt=""></a>';
        $this->assertEquals($expects, $result);

        $options = [
            'link' => false,
            'output' => 'tag'
        ];
        $result = $this->BcUpload->uploadImage('image', new Content(['image' => 'template1.jpg']), $options);
        $this->assertMatchesRegularExpression('/^<img src=\"\/files\/contents\/template1\.jpg[^>]+?\"[^>]+?>/', $result);

        // output を urlに
        $options = [
            'output' => 'url'
        ];
        $result = $this->BcUpload->uploadImage('image', new Content(['image' => 'template1.jpg']), $options);
        // ファイルが無いので、更新日時は付かない（付くことは testUploadImage_timestamp で確かめる）
        $this->assertEquals('/files/contents/template1.jpg', $result);
    }

    /**
     * test uploadImage - 画像の URL には、乱数ではなくファイルの更新日時が付くこと
     * 画像を差し替えたときだけ URL が変わり、ふだんはブラウザや CDN のキャッシュが効く
     */
    public function testUploadImage_timestamp()
    {
        $dir = WWW_ROOT . 'files' . DS . 'contents' . DS;
        $createdDir = !is_dir($dir);
        if ($createdDir) mkdir($dir, 0777, true);
        $path = $dir . 'timestamp_test.jpg';
        file_put_contents($path, 'test');
        touch($path, 1700000000);
        clearstatcache();
        $entity = new Content(['image' => 'timestamp_test.jpg']);

        // URL に更新日時が付く
        $result = $this->BcUpload->uploadImage('image', $entity, ['output' => 'url']);
        $this->assertEquals('/files/contents/timestamp_test.jpg?1700000000', $result);
        // 何度出しても同じ URL
        $this->assertEquals($result, $this->BcUpload->uploadImage('image', $entity, ['output' => 'url']));

        // 差し替える（更新日時が変わる）と URL が変わる
        touch($path, 1700000100);
        clearstatcache();
        $this->assertEquals('/files/contents/timestamp_test.jpg?1700000100', $this->BcUpload->uploadImage('image', $entity, ['output' => 'url']));

        // 画像タグとリンクの両方に付く
        $result = $this->BcUpload->uploadImage('image', $entity);
        $this->assertStringContainsString('href="/files/contents/timestamp_test.jpg?1700000100"', $result);
        $this->assertStringContainsString('src="/files/contents/timestamp_test.jpg?1700000100"', $result);

        unlink($path);
        if ($createdDir) rmdir($dir);

        // ファイルが無いときは付かない
        $this->assertEquals('/files/contents/timestamp_test.jpg', $this->BcUpload->uploadImage('image', $entity, ['output' => 'url']));
    }

    /**
     * test uploadImage - ファイル名に符号化した ../（%2e%2e%2f）があっても、保存先の外のファイルの有無で URL が変わらないこと
     * （URL をデコードして webroot の外を探らせない）
     */
    public function testUploadImage_encodedTraversal()
    {
        // 保存先（webroot/files/contents/）から3つ上＝webroot の外に、存在を探られる側のファイルを置く
        $outsideDir = dirname(WWW_ROOT . 'files' . DS . 'contents', 3) . DS . 'tmp' . DS;
        $createdDir = !is_dir($outsideDir);
        if ($createdDir) mkdir($outsideDir, 0777, true);
        $outsidePath = $outsideDir . 'bc_upload_traversal_test.jpg';
        file_put_contents($outsidePath, 'test');
        clearstatcache();

        // 符号化した ../ を含むファイル名：% は %25 になり、更新日時は付かない
        $entity = new Content(['image' => '%2e%2e%2f%2e%2e%2f%2e%2e%2ftmp%2fbc_upload_traversal_test.jpg']);
        $this->assertEquals(
            '/files/contents/%252e%252e%252f%252e%252e%252f%252e%252e%252ftmp%252fbc_upload_traversal_test.jpg',
            $this->BcUpload->uploadImage('image', $entity, ['output' => 'url'])
        );

        // そのままの ../ を含むファイル名も、更新日時は付かない
        $entity = new Content(['image' => '../../../tmp/bc_upload_traversal_test.jpg']);
        $this->assertStringNotContainsString('?', $this->BcUpload->uploadImage('image', $entity, ['output' => 'url']));

        unlink($outsidePath);
        if ($createdDir) rmdir($outsideDir);
    }

    /**
     * test uploadImage - ファイル名に % を含む実在のファイルは、% を %25 にした URL に、保存先のファイルの更新日時が付くこと
     */
    public function testUploadImage_percentInFileName()
    {
        $dir = WWW_ROOT . 'files' . DS . 'contents' . DS;
        $createdDir = !is_dir($dir);
        if ($createdDir) mkdir($dir, 0777, true);
        $path = $dir . 'percent%20test.jpg';
        file_put_contents($path, 'test');
        touch($path, 1700000000);
        clearstatcache();

        $entity = new Content(['image' => 'percent%20test.jpg']);
        $this->assertEquals('/files/contents/percent%2520test.jpg?1700000000', $this->BcUpload->uploadImage('image', $entity, ['output' => 'url']));

        unlink($path);
        if ($createdDir) rmdir($dir);
    }

    /**
     * test encodeFileNameForUrl
     */
    public function testEncodeFileNameForUrl()
    {
        $this->assertEquals('a.jpg', $this->execPrivateMethod($this->BcUpload, 'encodeFileNameForUrl', ['a.jpg']));
        $this->assertEquals('%252e%252e%252fa.jpg', $this->execPrivateMethod($this->BcUpload, 'encodeFileNameForUrl', ['%2e%2e%2fa.jpg']));
    }

    /**
     * test addFileTimestamp
     */
    public function testAddFileTimestamp()
    {
        $dir = WWW_ROOT . 'files' . DS . 'contents' . DS;
        $createdDir = !is_dir($dir);
        if ($createdDir) mkdir($dir, 0777, true);
        $path = $dir . 'add_timestamp_test.jpg';
        file_put_contents($path, 'test');
        touch($path, 1700000000);
        clearstatcache();

        // ファイルがあれば更新日時が付く
        $this->assertEquals('/a.jpg?1700000000', $this->execPrivateMethod($this->BcUpload, 'addFileTimestamp', ['/a.jpg', $path]));
        // パスが無い・ファイルが無い・フォルダのときは付かない
        $this->assertEquals('/a.jpg', $this->execPrivateMethod($this->BcUpload, 'addFileTimestamp', ['/a.jpg', null]));
        $this->assertEquals('/a.jpg', $this->execPrivateMethod($this->BcUpload, 'addFileTimestamp', ['/a.jpg', $dir . 'not_exists.jpg']));
        $this->assertEquals('/a.jpg', $this->execPrivateMethod($this->BcUpload, 'addFileTimestamp', ['/a.jpg', $dir]));

        unlink($path);
        if ($createdDir) rmdir($dir);
    }

    /**
     * test uploadImage - 保存されたファイル名に記号が含まれていても href 属性から脱出できないこと（格納型 XSS 対策）
     */
    public function testUploadImage_escapesHref()
    {
        $result = $this->BcUpload->uploadImage('image', new Content(['image' => 'a.jpg"><script>alert(1)</script>']));
        $this->assertStringNotContainsString('<script>', $result);
        $this->assertStringNotContainsString('a.jpg"><', $result);
        $this->assertStringContainsString('href="/files/contents/a.jpg&quot;&gt;&lt;script&gt;', $result);
        // 画像タグ自体はエスケープされずに出力される
        $this->assertMatchesRegularExpression('/^<a href="[^"]*"[^>]*><img src="[^"]*"[^>]*><\/a>/', $result);
    }

    /**
     * testGBcUploadSetting
     *
     * @return void
     */
    public function testGetBcUploadSetting()
    {
        // $this->tableの設定
        $this->execPrivateMethod($this->BcUpload, 'initField', ['Contents.test']);
        $this->assertNotEmpty($this->execPrivateMethod($this->BcUpload, 'getBcUploadSetting', []));
    }

    /**
     * testSBcUploadSetting
     *
     * @return void
     */
    public function testSetBcUploadSetting()
    {
        // $this->tableの設定
        $this->execPrivateMethod($this->BcUpload, 'initField', ['Contents.test']);
        $this->execPrivateMethod($this->BcUpload, 'setBcUploadSetting', [['test']]);
        $this->assertEquals([
            0 => 'test',
            'saveDir' => '',
            'existsCheckDirs' => [],
            'fields' => []
        ], $this->execPrivateMethod($this->BcUpload, 'getBcUploadSetting', []));
    }

    /**
     * testInitField
     *
     * @return void
     */
    public function testInitField()
    {
        $this->execPrivateMethod($this->BcUpload, 'initField', [['table' => 'BaserCore.Contents']]);
        $this->assertNotEmpty($this->getPrivateProperty($this->BcUpload, 'table'));
    }

    /**
     * test setTable
     */
    public function testSetTable()
    {
        $this->BcUpload->setTable('contents');
        // テーブルがセットされたかどうか確認する
        $this->assertEquals('contents', $this->getPrivateProperty($this->BcUpload, 'table')->getTable());
    }

    /**
     * test fileLink with _tmp value
     * {field}_tmp値がある場合、/baser-core/uploads/tmp/パスを使って優先表示する
     */
    public function testFileLinkWithTmpValue()
    {
        $data = [
            'eyecatch' => 'original_image.jpg',
            'eyecatch_tmp' => 'session_eyecatch_key.jpg',
        ];
        $result = $this->BcUpload->fileLink('eyecatch', new Content($data));
        $expectedKey = str_replace('/', '_', 'session_eyecatch_key.jpg');

        // セッション画像のパス(/baser-core/uploads/tmp/)が使われていることを確認
        $this->assertStringContainsString('/baser-core/uploads/tmp/', $result, '_tmp値がある場合は/baser-core/uploads/tmp/パスを使うべきです');
        $this->assertStringContainsString($expectedKey, $result, 'セッションキーが正しく変換されていません');
        $this->assertStringContainsString('rel="colorbox"', $result, 'tmp画像でもcolorboxリンクが付与されるべきです');
    }

    /**
     * test fileLink - 一時ファイル名（_tmp）が figcaption へ無エスケープ出力されないこと（自己 XSS 対策）
     */
    public function testFileLinkEscapesFigcaption()
    {
        $data = [
            'eyecatch' => 'original_image.jpg',
            'eyecatch_tmp' => '<img src=x onerror=alert(1)>.jpg',
        ];
        $result = $this->BcUpload->fileLink('eyecatch', new Content($data));
        $this->assertStringNotContainsString('<img src=x', $result);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;.jpg', $result);
    }

    /**
     * test uploadImage auto-detects _tmp value
     * {field}_tmpがエンティティにセットされていれば、tmp=trueを明示しなくてもtmpパスで画像URLが生成される
     */
    public function testUploadImageAutoTmpValue()
    {
        $data = [
            'eyecatch' => 'original_image.jpg',
            'eyecatch_tmp' => 'session_og_image.jpg',
        ];

        // tmp=trueを明示しない（自動検出のテスト）
        $result = $this->BcUpload->uploadImage('eyecatch', new Content($data));
        $expectedKey = str_replace('/', '_', 'session_og_image.jpg');

        // tmpパスが自動的に使われることを確認
        $this->assertStringContainsString('/baser-core/uploads/tmp/', $result, '_tmp値がある場合は自動的にtmpパスを使うべきです');
        $this->assertStringContainsString($expectedKey, $result, 'セッションキーが正しく変換されていません');
        $this->assertStringContainsString('href="/baser-core/uploads/tmp/' . $expectedKey . '"', $result, 'tmp画像の拡大リンク先は元サイズであるべきです');
        $this->assertStringContainsString('rel="colorbox"', $result, 'tmp画像でもcolorboxリンクが付与されるべきです');
    }

    /**
     * test uploadImage tmp with link false
     * tmp画像でも link=false が明示された場合はリンクを出力しない
     */
    public function testUploadImageTmpWithLinkFalse()
    {
        $result = $this->BcUpload->uploadImage('eyecatch', new Content([
            'eyecatch' => 'template1.jpg',
            'eyecatch_tmp' => 'test'
        ]), [
            'tmp' => true,
            'link' => false,
        ]);

        $this->assertEquals('<img src="/baser-core/uploads/tmp/medium/test" alt="">', $result);
    }

}
