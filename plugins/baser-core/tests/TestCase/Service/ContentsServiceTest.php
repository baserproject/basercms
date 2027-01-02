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

namespace BaserCore\Test\TestCase\Service;

use BaserCore\Test\Factory\ContentFactory;
use BaserCore\Test\Factory\ContentFolderFactory;
use BaserCore\Test\Factory\PageFactory;
use BaserCore\Test\Factory\SearchIndexesFactory;
use BaserCore\Test\Factory\SiteFactory;
use BaserCore\Test\Scenario\ContentsScenario;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\Test\Scenario\MailContentsScenario;
use BaserCore\Test\Scenario\PagesScenario;
use BaserCore\Test\Scenario\SitesScenario;
use BcBlog\Test\Factory\BlogContentFactory;
use Cake\Core\Configure;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Routing\Router;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Service\ContentsService;
use BaserCore\Service\ContentFoldersService;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * BaserCore\Model\Table\ContentsTable Test Case
 *
 * @property ContentsService $ContentsService
 */
class ContentsServiceTest extends BcTestCase
{

    /**
     * Test subject
     *
     * @var ContentsService
     */
    public $Contents;
    /**
     * ScenarioAwareTrait
     */
    use ScenarioAwareTrait;

    /**
     * Set Up
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->ContentsService = new ContentsService();
        $this->ContentFoldersService = new ContentFoldersService();
    }

    /**
     * Tear Down
     *
     * @return void
     */
    public function tearDown(): void
    {
        Router::reload();
        unset($this->ContentsService);
        parent::tearDown();
    }

    /**
     * testGet
     *
     * @return void
     */
    public function testGet(): void
    {
        ContentFactory::make(['id' => 1, 'title' => 'baserCMSサンプル'])->persist();
        $result = $this->ContentsService->get(1);
        $this->assertEquals("baserCMSサンプル", $result->title);
    }

    /**
     * testGetChildren
     *
     * @return void
     */
    public function testGetChildren(): void
    {
        ContentFactory::make(['id' => 6, 'lft' => 1, 'rght' => 10])->persist();
        ContentFactory::make(['parent_id' => 6, 'lft' => 2, 'rght' => 3])->persist();
        ContentFactory::make(['parent_id' => 6, 'lft' => 4, 'rght' => 5])->persist();
        ContentFactory::make(['parent_id' => 6, 'lft' => 6, 'rght' => 7])->persist();

        $this->assertNull($this->ContentsService->getChildren(1000));
        $this->assertNull($this->ContentsService->getChildren(4));
        $this->assertEquals(3, $this->ContentsService->getChildren(6)->count());
    }

    /**
     * testGetTreeIndex
     *
     * @return void
     */
    public function testGetTreeIndex(): void
    {
        ContentFactory::make(['title' => 'baserCMSサンプル'])->persist();
        $request = $this->getRequest('/?site_id=1');
        $result = $this->ContentsService->getTreeIndex($request->getQueryParams());
        $this->assertEquals("baserCMSサンプル", $result->first()->title);
    }

    /**
     * testgetTableIndex
     *
     * @return void
     * @dataProvider getTableIndexDataProvider
     */
    public function testGetTableIndex($conditions, $expected): void
    {
        $this->loadFixtureScenario(ContentsScenario::class);
        $result = $this->ContentsService->getTableIndex($conditions);
        $this->assertEquals($expected, $result->count());
    }

    public static function getTableIndexDataProvider()
    {
        return [
            [[
                'site_id' => 1,
            ], 15],
            [[
                'site_id' => 1,
                'withTrash' => true,
            ], 19],
            [[
                'site_id' => 1,
                'open' => '1',
                'folder_id' => '',
                'name' => '',
                'type' => 'ContentFolder',
                'status' => 'publish',
                'author_id' => '',
            ], 7],
            [[
                'site_id' => 1,
                'open' => '1',
                'folder_id' => '6',
                'name' => 'サービス',
                'type' => 'Page',
                'status' => '',
                'author_id' => '',
            ], 3],
        ];
    }

    /**
     * test getIndex
     */
    public function testGetIndex(): void
    {
        $this->loadFixtureScenario(ContentsScenario::class);
        $request = $this->getRequest('/');
        $contents = $this->ContentsService->getIndex($request->getQueryParams());
        $this->assertEquals('', $contents->first()->name);

        $request = $this->getRequest('/?name=index');
        $contents = $this->ContentsService->getIndex($request->getQueryParams());
        $this->assertEquals('index', $contents->first()->name);
        $this->assertEquals('トップページ', $contents->first()->title);

        $request = $this->getRequest('/?limit=1');
        $contents = $this->ContentsService->getIndex($request->getQueryParams());
        $this->assertEquals(1, $contents->all()->count());
        // softDeleteの場合
        $request = $this->getRequest('/?status=publish');
        $contents = $this->ContentsService->getIndex($request->getQueryParams());
        $this->assertEquals(20, $contents->all()->count());
        // ゴミ箱を含むの場合
        $request = $this->getRequest('/?status=publish&withTrash=true');
        $contents = $this->ContentsService->getIndex($request->getQueryParams());
        $this->assertEquals(24, $contents->all()->count());
        // 否定の場合
        $request = $this->getRequest('/?status=publish&type!=Page');
        $contents = $this->ContentsService->getIndex($request->getQueryParams());
        $this->assertEquals(12, $contents->all()->count());
        // フォルダIDを指定する場合
        $request = $this->getRequest('/?status=publish&folder_id=6');
        $contents = $this->ContentsService->getIndex($request->getQueryParams());
        $this->assertEquals(3, $contents->all()->count());
    }

    /**
     * testGetTrashIndex
     *
     * @return void
     */
    public function testGetTrashIndex(): void
    {
        $this->loadFixtureScenario(ContentsScenario::class);
        // type: all
        $result = $this->ContentsService->getTrashIndex();
        $this->assertNotNull($result->first()->deleted_date);
        // type: threaded
        $request = $this->getRequest('/');
        $result = $this->ContentsService->getTrashIndex($request->getQueryParams(), 'threaded');
        $this->assertNotNull($result->first()->deleted_date);
    }

    /**
     * コンテンツフォルダーのリストを取得
     * コンボボックス用
     */
    public function testGetContentFolderList()
    {
        $this->loadFixtureScenario(ContentsScenario::class);
        $siteId = 1;
        $result = $this->ContentsService->getContentFolderList($siteId);
        $this->assertEquals(
            [
                1 => "baserCMSサンプル",
                6 => "　　　└サービス",
                18 => '　　　└ツリー階層削除用フォルダー(親)',
                19 => '　　　　　　└ツリー階層削除用フォルダー(子)',
                20 => '　　　　　　　　　└ツリー階層削除用フォルダー(孫)',
                21 => '　　　└testEdit',
            ],
            $result);
        $result = $this->ContentsService->getContentFolderList($siteId, ['conditions' => ['site_root' => false]]);
        $this->assertEquals([
            6 => 'サービス',
            18 => 'ツリー階層削除用フォルダー(親)',
            19 => '　　　└ツリー階層削除用フォルダー(子)',
            20 => '　　　　　　└ツリー階層削除用フォルダー(孫)',
            21 => 'testEdit',
        ], $result);
    }

    /**
     * ツリー構造のデータを コンボボックスのデータ用に変換する
     */
    public function testConvertTreeList()
    {
        $this->assertEquals([], $this->ContentsService->convertTreeList([]));
        // 空でない場合
        $this->assertEquals([6 => "　　　└service"], $this->ContentsService->convertTreeList([6 => '_service']));
    }

    /**
     * testDelete
     *
     * @return void
     */
    public function testDelete(): void
    {
        ContentFactory::make(['id' => 14, 'lft' => 1, 'rght' => 2])->persist();
        ContentFactory::make(['id' => 5, 'lft' => 1, 'rght' => 2])->persist();
        $this->assertTrue($this->ContentsService->delete(14));
        $contents = $this->ContentsService->getTrash(14);
        $this->assertNotNull($contents->deleted_date);
        // aliasの場合
        $content = $this->ContentsService->get(5);
        $this->ContentsService->update($content, ['alias_id' => 5, 'name' => 'test']);
        $this->assertTrue($this->ContentsService->delete(5));
        // ゴミ箱行きではなくちゃんと削除されてるか確認
        $this->assertTrue($this->ContentsService->getIndex(['withTrash' => true, 'id' => 5])->all()->isEmpty());
    }

    /**
     * エイリアスと元のコンテンツが同じアイキャッチ画像を使っている場合の削除
     *
     * @return void
     */
    public function testDeleteWithSharedEyecatch(): void
    {
        $common = ['type' => 'Page', 'eyecatch' => '00000100_eyecatch.png'];
        ContentFactory::make(['id' => 100, 'alias_id' => null, 'lft' => 1, 'rght' => 2] + $common)->persist();
        ContentFactory::make(['id' => 101, 'alias_id' => 100, 'lft' => 3, 'rght' => 4] + $common)->persist();
        ContentFactory::make(['id' => 102, 'alias_id' => 100, 'lft' => 5, 'rght' => 6] + $common)->persist();
        $savePath = $this->ContentsService->Contents->getSaveDir();
        $files = [
            $savePath . '00000100_eyecatch.png',
            $savePath . '00000100_eyecatch_thumb.png',
            $savePath . '00000100_eyecatch_midium.png'
        ];
        array_map('touch', $files);

        try {
            // エイリアスを削除しても、元のコンテンツの画像は残る
            $this->assertTrue($this->ContentsService->delete(101));
            foreach($files as $file) $this->assertFileExists($file);

            // 元のコンテンツをゴミ箱に入れると残りのエイリアスも削除されるが、ゴミ箱から戻せるよう画像は残る
            $this->assertTrue($this->ContentsService->delete(100));
            $this->assertFalse($this->ContentsService->Contents->exists(['id' => 102]));
            $this->assertEquals('00000100_eyecatch.png', $this->ContentsService->getTrash(100)->eyecatch);
            foreach($files as $file) $this->assertFileExists($file);

            // 画像を使うコンテンツがなくなると、画像も削除される
            $this->assertTrue($this->ContentsService->hardDelete(100));
            foreach($files as $file) $this->assertFileDoesNotExist($file);
        } finally {
            foreach($files as $file) @unlink($file);
        }
    }

    /**
     * エイリアスと元のコンテンツが同じアイキャッチ画像を使っている場合の、画像の差し替え・削除
     *
     * @param int $targetId 編集するコンテンツの ID（100: 元のコンテンツ、101: エイリアス）
     * @param string|null $ext 差し替える画像の拡張子（null の場合は画像の削除）
     * @param array $expected コンテンツの ID ごとの保存後の画像
     * @param bool $remains 変更前の画像ファイルが残るかどうか
     * @return void
     * @dataProvider updateWithSharedEyecatchDataProvider
     */
    public function testUpdateWithSharedEyecatch(int $targetId, ?string $ext, array $expected, bool $remains): void
    {
        $common = ['plugin' => 'BaserCore', 'type' => 'Page', 'site_id' => 1, 'eyecatch' => '00000100_eyecatch.png'];
        ContentFactory::make(['id' => 100, 'name' => 'origin', 'title' => 'origin', 'url' => '/origin', 'alias_id' => null, 'main_site_content_id' => null, 'lft' => 1, 'rght' => 2] + $common)->persist();
        ContentFactory::make(['id' => 101, 'name' => 'alias', 'title' => 'alias', 'url' => '/alias', 'alias_id' => 100, 'main_site_content_id' => null, 'lft' => 3, 'rght' => 4] + $common)->persist();
        // 連携サイトのフォルダのように、alias_id を持たずに元の画像を使うコンテンツ
        ContentFactory::make(['id' => 102, 'name' => 'related', 'title' => 'related', 'url' => '/related', 'alias_id' => null, 'main_site_content_id' => 100, 'lft' => 5, 'rght' => 6] + $common)->persist();
        // 別の画像を登録しているエイリアス
        ContentFactory::make(['id' => 103, 'name' => 'other', 'title' => 'other', 'url' => '/other', 'alias_id' => 100, 'main_site_content_id' => null, 'lft' => 7, 'rght' => 8, 'eyecatch' => '00000103_eyecatch.png'] + $common)->persist();

        $contents = $this->ContentsService->Contents;
        $contents->disableUpdatingSystemData();
        $contents->updatingRelated = false;
        $savePath = $contents->getSaveDir();
        foreach(['', '_thumb', '_midium'] as $suffix) touch($savePath . '00000100_eyecatch' . $suffix . '.png');

        $data = ['id' => $targetId, 'name' => ($targetId === 100)? 'origin' : 'alias', 'title' => 'edited'];
        if ($ext) {
            $tmp = tempnam(sys_get_temp_dir(), 'eyecatch');
            $image = imagecreatetruecolor(10, 10);
            ($ext === 'png')? imagepng($image, $tmp) : imagejpeg($image, $tmp);
            $data['eyecatch'] = new \Laminas\Diactoros\UploadedFile($tmp, filesize($tmp), UPLOAD_ERR_OK, 'new.' . $ext, 'image/' . (($ext === 'png')? 'png' : 'jpeg'));
        } else {
            $data['eyecatch_delete'] = 1;
        }

        try {
            $this->ContentsService->update($this->ContentsService->get($targetId), $data);
            foreach($expected as $id => $eyecatch) {
                $this->assertEquals($eyecatch, $contents->get($id)->eyecatch);
                if ($eyecatch && $id !== 103) $this->assertFileExists($savePath . $eyecatch);
            }
            foreach(['', '_thumb', '_midium'] as $suffix) {
                $this->assertSame($remains, file_exists($savePath . '00000100_eyecatch' . $suffix . '.png'));
            }
        } finally {
            foreach(glob($savePath . '0000010[01]_eyecatch*') as $file) @unlink($file);
        }
    }

    public static function updateWithSharedEyecatchDataProvider(): array
    {
        $old = '00000100_eyecatch.png';
        $other = '00000103_eyecatch.png';
        return [
            '元のコンテンツで同じ拡張子の画像に差し替え' => [100, 'png', [100 => $old, 101 => $old, 102 => $old, 103 => $other], true],
            '元のコンテンツで違う拡張子の画像に差し替え' => [100, 'jpg', [100 => '00000100_eyecatch.jpg', 101 => '00000100_eyecatch.jpg', 102 => '00000100_eyecatch.jpg', 103 => $other], false],
            '元のコンテンツで画像を削除' => [100, null, [100 => '', 101 => '', 102 => '', 103 => $other], false],
            'エイリアスで画像を差し替え' => [101, 'png', [100 => $old, 101 => '00000101_eyecatch.png', 102 => $old, 103 => $other], true],
            'エイリアスで画像を削除' => [101, null, [100 => $old, 101 => '', 102 => $old, 103 => $other], true],
        ];
    }

    /**
     * testHardDelete
     *
     * @return void
     */
    public function testHardDelete(): void
    {
        ContentFactory::make(['id' => 15, 'lft' => 1, 'rght' => 2])->persist();
        ContentFactory::make(['id' => 16, 'lft' => 1, 'rght' => 2])->persist();
        // treeBehavior falseの場合
        $this->assertTrue($this->ContentsService->hardDelete(15));
        try {
            $this->ContentsService->getTrash(15);
            $this->fail();
        } catch (RecordNotFoundException $e) {
        }

        // treeBehavior trueの場合
        $this->assertTrue($this->ContentsService->hardDelete(16, true));
        try {
            $this->ContentsService->getTrash(16); // 親要素
            $this->fail();
        } catch (RecordNotFoundException $e) {
        }
    }

    /**
     * testHardDeleteWithAssoc
     *
     * @return void
     */
    public function testHardDeleteWithAssoc(): void
    {
        ContentFactory::make(['id' => 16, 'type' => "ContentFolder", 'entity_id' => 1, 'deleted_date' => '2021-09-03 13:10:08', 'lft' => 1, 'rght' => 2])->persist();
        ContentFolderFactory::make(['id' => 1])->persist();
        $content = $this->ContentsService->getTrash(16);
        $this->assertTrue($this->ContentsService->hardDeleteWithAssoc(16));
        try {
            $this->ContentsService->getTrash(16);
            throw new \Exception();
        } catch (\Exception $e) {
            $this->assertSame('Cake\Datasource\Exception\RecordNotFoundException', get_class($e));
        }
        try {
            $this->ContentFoldersService->get($content->entity_id);
        } catch (\Exception $e) {
            $this->assertSame('Cake\Datasource\Exception\RecordNotFoundException', get_class($e));
        }
        try {
            $this->assertTrue($this->ContentsService->hardDeleteWithAssoc(999));
            throw new \Exception();
        } catch (\Exception $e) {
            $this->assertSame('Cake\Datasource\Exception\RecordNotFoundException', get_class($e));
        }
    }

    /**
     * testDeleteAll
     *
     * @return void
     */
    public function testDeleteAll(): void
    {
        ContentFactory::make()->persist();
        ContentFactory::make()->persist();
        $this->assertEquals(2, $this->ContentsService->deleteAll());
        $contents = $this->ContentsService->getIndex();
        $this->assertEquals(0, $contents->all()->count());
    }

    /**
     * testRestore
     *
     * @return void
     */
    public function testRestore()
    {
        ContentFactory::make(['id' => 1, 'site_root' => true, 'lft' => 1, 'rght' => 4,])->persist();
        ContentFactory::make(['id' => 16, 'type' => "ContentFolder", 'deleted_date' => '2021-09-03 13:10:08', 'parent_id' => 1, 'lft' => 2, 'rght' => 3])->persist();
        $this->assertNotEmpty($this->ContentsService->restore(16));
        $this->assertNotEmpty($this->ContentsService->get(16));
    }

    /**
     * testRestore 元のフォルダに非公開で戻す
     *
     * @return void
     */
    public function testRestoreToOriginalFolder()
    {
        $this->loadFixtureScenario(SitesScenario::class);
        $this->loadFixtureScenario(ContentsScenario::class);
        $this->loadFixtureScenario(PagesScenario::class);
        $this->ContentsService->delete(11);
        $trash = $this->ContentsService->getTrash(11);
        $this->assertEquals(6, $trash->trashed_parent_id);
        $this->assertTrue($trash->trashed_self_status);
        $this->assertEquals(11, $trash->trashed_root_id);

        $restored = $this->ContentsService->restore(11);
        $this->assertEquals(6, $restored->parent_id);
        $this->assertEquals('/service/service1', $restored->url);
        $this->assertFalse($restored->self_status);
        $this->assertFalse($restored->status);
        foreach(['trashed_parent_id', 'trashed_self_status', 'trashed_lft', 'trashed_root_id'] as $field) {
            $this->assertNull($this->ContentsService->get(11)->{$field});
        }
        $this->assertSame([], $this->ContentsService->getRestoreNotices($trash, $restored));
    }

    /**
     * testRestore 元のフォルダが存在しない場合はサイト直下に非公開で戻す
     *
     * @return void
     */
    public function testRestoreWhenOriginalFolderNotExists()
    {
        $this->loadFixtureScenario(SitesScenario::class);
        $this->loadFixtureScenario(ContentsScenario::class);
        $this->loadFixtureScenario(PagesScenario::class);
        $this->ContentsService->delete(11);
        $this->ContentsService->deleteRecursive(6);

        $restored = $this->ContentsService->restore(11);
        $this->assertEquals(1, $restored->parent_id);
        $this->assertEquals('/service1', $restored->url);
        $this->assertFalse($restored->self_status);
        $this->assertFalse($restored->status);
    }

    /**
     * testRestore フォルダは、一緒にゴミ箱へ入れた中身ごと戻す
     *
     * @return void
     */
    public function testRestoreFolderWithChildren()
    {
        $this->loadFixtureScenario(SitesScenario::class);
        $this->loadFixtureScenario(ContentsScenario::class);
        $this->loadFixtureScenario(PagesScenario::class);
        // 並び順を ID の順と変える（13, 11, 12）
        $this->ContentsService->Contents->moveUp($this->ContentsService->get(13), true);
        $this->ContentsService->update($this->ContentsService->get(12), ['id' => 12, 'self_status' => false]);
        // 先に個別でゴミ箱へ入れたものは、一緒に戻さない
        $this->ContentsService->delete(11);
        $this->ContentsService->deleteRecursive(6);
        $this->assertEquals(11, $this->ContentsService->getTrash(11)->trashed_root_id);
        $this->assertEquals(6, $this->ContentsService->getTrash(13)->trashed_root_id);

        $folder = $this->ContentsService->restore(6);
        $this->assertEquals(1, $folder->parent_id);
        $this->assertFalse($folder->self_status);
        $this->assertFalse($this->ContentsService->exists(11));
        $this->assertEquals([13, 12], $this->ContentsService->getChildren(6)->all()->extract('id')->toList());

        // 中身の self_status は元の値に戻るが、フォルダが非公開のため公開されない
        $content = $this->ContentsService->get(13);
        $this->assertEquals('/service/service3', $content->url);
        $this->assertTrue($content->self_status);
        $this->assertFalse($content->status);
        $this->assertFalse($this->ContentsService->get(12)->self_status);

        // フォルダを公開すると、中身も元の公開状態になる
        $this->ContentsService->publish(6);
        $this->assertTrue($this->ContentsService->get(13)->status);
        $this->assertFalse($this->ContentsService->get(12)->status);

        // 個別でゴミ箱へ入れたものも、元のフォルダに戻せる
        $this->assertEquals('/service/service1', $this->ContentsService->restore(11)->url);
        $this->assertFalse($this->ContentsService->get(11)->status);
    }

    /**
     * testRestore 入れ子のフォルダも中身ごと戻し、途中のフォルダだけを戻すこともできる
     *
     * @return void
     */
    public function testRestoreNestedFolder()
    {
        $this->loadFixtureScenario(SitesScenario::class);
        $this->loadFixtureScenario(ContentsScenario::class);
        $this->loadFixtureScenario(PagesScenario::class);
        $parent = $this->ContentsService->Contents->saveOrFail($this->ContentsService->Contents->newEntity([
            'name' => 'parent', 'title' => '親', 'plugin' => 'BaserCore', 'type' => 'ContentFolder', 'entity_id' => 99,
            'site_id' => 1, 'parent_id' => 1, 'self_status' => true, 'created_date' => '2026-12-31 00:00:00'
        ]));
        $this->ContentsService->update($this->ContentsService->get(6), ['id' => 6, 'name' => 'service', 'parent_id' => $parent->id]);

        // 入れ子のまま戻す
        $this->ContentsService->deleteRecursive($parent->id);
        $this->ContentsService->restore($parent->id);
        $this->assertEquals('/parent/service/service1', $this->ContentsService->get(11)->url);
        $this->assertFalse($this->ContentsService->get(11)->status);

        // 途中のフォルダだけを戻すと、その中身と一緒にサイト直下へ戻る
        $this->ContentsService->deleteRecursive($parent->id);
        $trash = $this->ContentsService->getTrash(6);
        $restored = $this->ContentsService->restore(6);
        $this->assertStringContainsString('元のフォルダもゴミ箱の中にある', $this->ContentsService->getRestoreNotices($trash, $restored)[0]);
        $this->assertEquals('/service/service1', $this->ContentsService->get(11)->url);
        $this->ContentsService->restore($parent->id);
        $this->assertNull($this->ContentsService->getChildren($parent->id));
    }

    /**
     * test getTrashedPlaces / getTrashedPlaceTexts / getRestoreNotices
     *
     * @return void
     */
    public function testGetTrashedPlacesAndRestoreNotices()
    {
        $this->loadFixtureScenario(SitesScenario::class);
        $this->loadFixtureScenario(ContentsScenario::class);
        $this->loadFixtureScenario(PagesScenario::class);
        // 16 は、元の場所の記録がない
        $this->ContentsService->delete(11);
        $trashes = [$this->ContentsService->getTrash(11), $this->ContentsService->getTrash(16)];
        $this->assertEquals(['original', 'unknown'], array_column($this->ContentsService->getTrashedPlaces($trashes), 'status'));
        $this->assertEquals([11 => '/service/', 16 => '記録がありません'], $this->ContentsService->getTrashedPlaceTexts($trashes));

        // 同じ URL のコンテンツができている場合は、番号を付けて戻し、知らせる
        $this->ContentsService->Contents->updateAll(['name' => 'service1', 'url' => '/service/service1'], ['id' => 12]);
        $restored = $this->ContentsService->restore(11);
        $this->assertEquals('/service/service1_2', $restored->url);
        $this->assertEquals(
            ['同じ URL のコンテンツがあるため、URL を /service/service1_2 に変更しました。'],
            $this->ContentsService->getRestoreNotices($trashes[0], $restored)
        );

        // 元のフォルダもゴミ箱の中にある
        $this->ContentsService->deleteRecursive(6);
        $trash = $this->ContentsService->getTrash(11);
        $this->assertStringContainsString('このフォルダもゴミ箱の中にあります', $this->ContentsService->getTrashedPlaceTexts([$trash])[11]);

        // 元のフォルダが存在しない
        $this->ContentsService->hardDelete(6);
        $this->assertEquals('元のフォルダが存在しません', $this->ContentsService->getTrashedPlaceTexts([$trash])[11]);
        $restored = $this->ContentsService->restore(11);
        $this->assertEquals(1, $restored->parent_id);
        $this->assertEquals(['元のフォルダが存在しないため、サイト直下に戻しました。'], $this->ContentsService->getRestoreNotices($trash, $restored));
    }

    /**
     * testRestoreAll
     *
     * @return void
     */
    public function testRestoreAll()
    {
        ContentFactory::make(['id' => 1, 'site_root' => true, 'lft' => 1, 'rght' => 6,])->persist();
        ContentFactory::make(['type' => "ContentFolder", 'deleted_date' => '2021-09-03 13:10:08', 'parent_id' => 1, 'lft' => 2, 'rght' => 3])->persist();
        ContentFactory::make(['type' => "ContentFolder", 'deleted_date' => '2021-09-03 13:10:08', 'parent_id' => 1, 'lft' => 4, 'rght' => 5])->persist();
        $this->assertEquals(2, $this->ContentsService->restoreAll(['type' => "ContentFolder"]));
        $this->assertTrue($this->ContentsService->getTrashIndex(['type' => "ContentFolder"])->all()->isEmpty());
    }

    /**
     * testRestoreAll フォルダごとゴミ箱に入れた場合は、元の階層構造に戻す
     *
     * @return void
     */
    public function testRestoreAllToOriginalFolder()
    {
        $this->loadFixtureScenario(SitesScenario::class);
        $this->loadFixtureScenario(ContentsScenario::class);
        $this->loadFixtureScenario(PagesScenario::class);
        // シナリオで元からゴミ箱にあるデータは対象外とする
        $this->ContentsService->hardDeleteAll(new \DateTime());
        $this->ContentsService->deleteRecursive(6);

        $this->ContentsService->restoreAll();
        $this->assertTrue($this->ContentsService->getTrashIndex()->all()->isEmpty());
        $folder = $this->ContentsService->get(6);
        $this->assertEquals(1, $folder->parent_id);
        $this->assertEquals('/service/', $folder->url);
        // 元が公開でも、フォルダを非公開で戻すため、中身も公開されない
        $this->assertFalse($folder->status);
        foreach([11 => '/service/service1', 12 => '/service/service2', 13 => '/service/service3'] as $id => $url) {
            $content = $this->ContentsService->get($id);
            $this->assertEquals(6, $content->parent_id);
            $this->assertEquals($url, $content->url);
            $this->assertTrue($content->self_status);
            $this->assertFalse($content->status);
        }
        // ツリー構造が崩れていないこと
        $this->assertEquals(
            [11, 12, 13],
            $this->ContentsService->getChildren(6)->all()->extract('id')->toList()
        );
    }

    /**
     * testGetContentsInfo
     *
     * @return void
     */
    public function testGetContentsInfo()
    {
        SiteFactory::make()->persist();
        $result = $this->ContentsService->getContentsInfo();
        $this->assertTrue(isset($result[0]['unpublished']));
        $this->assertTrue(isset($result[0]['published']));
        $this->assertTrue(isset($result[0]['total']));
        $this->assertTrue(isset($result[0]['display_name']));
    }

    /**
     * 再帰的に削除
     * エイリアスの場合物理削除
     */
    public function testDeleteRecursive()
    {
        ContentFactory::make(['id' => 4, 'lft' => 1, 'rght' => 2])->persist();

        ContentFactory::make(['id' => 6, 'lft' => 3, 'rght' => 6])->persist();
        ContentFactory::make(['id' => 7, 'parent_id' => 6, 'lft' => 4, 'rght' => 5])->persist();

        ContentFactory::make(['id' => 18, 'lft' => 7, 'rght' => 10])->persist();
        ContentFactory::make(['id' => 19, 'parent_id' => 18, 'lft' => 8, 'rght' => 9])->persist();

        ContentFactory::make(['id' => 21, 'lft' => 11, 'rght' => 14])->persist();
        ContentFactory::make(['id' => 22, 'parent_id' => 21, 'lft' => 12, 'rght' => 13, 'alias_id' => 21])->persist();


        // 子要素がない場合
        $this->assertTrue($this->ContentsService->deleteRecursive(4));
        $this->assertNotEmpty($this->ContentsService->getTrash(4));
        // 子要素がある場合
        $children = $this->ContentsService->getChildren(6);
        $this->assertTrue($this->ContentsService->deleteRecursive(6));
        foreach ($children as $child) {
            $this->assertNotEmpty($this->ContentsService->getTrash($child->id));
        }
        // 子要素の階層が深い場合
        $children = $this->ContentsService->getChildren(18);
        $this->assertTrue($this->ContentsService->deleteRecursive(18));
        foreach ($children as $child) {
            $this->assertNotEmpty($this->ContentsService->getTrash($child->id));
        }
        // エイリアスを子に持つ場合
        $this->assertTrue($this->ContentsService->deleteRecursive(21));
        $this->assertFalse($this->ContentsService->exists(22, true)); // エイリアス
        // エンティティが存在しない場合
        $this->expectExceptionMessage('idが指定されてません');
        $this->assertFalse($this->ContentsService->deleteRecursive(0));
    }

    /**
     * test getParentLayoutTemplate
     */
    public function testGetParentLayoutTemplate()
    {
        ContentFactory::make(['id' => 1, 'parent_id' => 0, 'lft' => 1, 'rght' => 48, 'layout_template' => 'default'])->persist();
        ContentFactory::make(['id' => 6, 'parent_id' => 1, 'lft' => 8, 'rght' => 15])->persist();
        $result = $this->ContentsService->getParentLayoutTemplate(6);
        $this->assertEquals('default', $result);
    }

    /**
     * コンテンツIDよりURLを取得する
     *
     * @param int $id コンテンツID
     * @param bool $full http からのフルのURLかどうか
     * @param string $expects 期待するURL
     * @dataProvider getUrlByIdDataProvider
     */
    public function testGetUrlById($id, $full, $expects)
    {
        $this->loadFixtureScenario(SitesScenario::class);
        $this->loadFixtureScenario(ContentsScenario::class);
        $siteUrl = Configure::read('BcEnv.siteUrl');
        Configure::write('BcEnv.siteUrl', 'http://main.com');
        $result = $this->ContentsService->getUrlById($id, $full);
        $this->assertEquals($expects, $result);
        Configure::write('BcEnv.siteUrl', $siteUrl);
    }

    public static function getUrlByIdDataProvider()
    {
        return [
            // ノーマルURL
            [1, false, '/'],
            [1, true, 'http://main.com/'],    // フルURL
            [999, false, ''],                // 存在しないid
            ['あ', false, '']                // 異常系
        ];
    }

    /**
     * testGetUrl
     *
     * $param string $host ホスト名
     * $param string $userAgent ユーザーエージェント名
     * @param string $url 変換前URL
     * @param boolean $full フルURLで出力するかどうか
     * @param boolean $useSubDomain サブドメインを利用するかどうか
     * @param string $expects 期待するURL
     * @dataProvider getUrlDataProvider
     */
    public function testGetUrl($host, $userAgent, $url, $full, $useSubDomain, $expects)
    {
        $this->loadFixtureScenario(SitesScenario::class);
        $this->loadFixtureScenario(ContentsScenario::class);
        $siteUrl = Configure::read('BcEnv.siteUrl');
        Configure::write('BcEnv.siteUrl', 'http://main.com');
        if ($userAgent) {
            $_SERVER['HTTP_USER_AGENT'] = $userAgent;
        }
        if ($host) {
            Configure::write('BcEnv.host', $host);
        }
        // Router::setRequestInfo($this->_getRequest('/m/'));
        $result = $this->ContentsService->getUrl($url, $full, $useSubDomain);
        $this->assertEquals($expects, $result);
        Configure::write('BcEnv.siteUrl', $siteUrl);
    }

    public static function getUrlDataProvider()
    {
        return [
            //NOTE: another.comがそもそもSiteに無いため一旦コメントアウト
            // ノーマルURL
            ['main.com', '', null, false, false, '/'],
            ['main.com', '', '/', false, false, '/'],
            ['main.com', '', '/index', false, false, '/'],
            ['main.com', '', '/news/archives/1', false, false, '/news/archives/1'],
            ['main.com', 'SoftBank', '/m/news/archives/1', false, false, '/m/news/archives/1'],
            ['main.com', 'iPhone', '/news/archives/1', false, false, '/news/archives/1'],    // 同一URL
            ['sub.main.com', '', '/sub/', false, true, '/'],
            ['sub.main.com', '', '/sub/index', false, true, '/'],
            ['sub.main.com', '', '/sub/news/archives/1', false, true, '/news/archives/1'],
            // ['another.com', '', '/another.com/', false, true, '/'],
            // ['another.com', '', '/another.com/index', false, true, '/'],
            // ['another.com', '', '/another.com/news/archives/1', false, true, '/news/archives/1'],
            // ['another.com', 'iPhone', '/another.com/s/news/archives/1', false, true, '/news/archives/1'],
            // フルURL
            ['main.com', '', null, true, false, 'http://main.com/'],
            ['main.com', '', '/', true, false, 'http://main.com/'],
            ['main.com', '', '/index', true, false, 'http://main.com/'],
            ['main.com', '', '/news/archives/1', true, false, 'http://main.com/news/archives/1'],
            ['main.com', 'SoftBank', '/m/news/archives/1', true, false, 'http://main.com/m/news/archives/1'],
            ['main.com', 'iPhone', '/news/archives/1', true, false, 'http://main.com/news/archives/1'],    // 同一URL
            ['sub.main.com', '', '/sub/', true, true, 'https://sub.main.com/'],
            ['sub.main.com', '', '/sub/index', true, true, 'https://sub.main.com/'],
            ['sub.main.com', '', '/sub/news/archives/1', true, true, 'https://sub.main.com/news/archives/1'],
            // ['another.com', '', '/another.com/', true, true, 'http://another.com/'],
            // ['another.com', '', '/another.com/index', true, true, 'http://another.com/'],
            // ['another.com', '', '/another.com/news/archives/1', true, true, 'http://another.com/news/archives/1'],
            // ['another.com', 'iPhone', '/another.com/s/news/archives/1', true, true, 'http://another.com/news/archives/1'],
        ];
    }

    /**
     * testGetUrl の base テスト
     *
     * @param $url
     * @param $base
     * @param $expects
     * @dataProvider getUrlBaseDataProvider
     */
    public function testGetUrlBase($url, $base, $useBase, $expects)
    {
        $this->markTestIncomplete('こちらのテストはまだ未確認です');
        Configure::write('app.baseUrl', $base);
        $request = $this->_getRequest('/');
        $request->base = $base;
        Router::setRequestInfo($request);
        $result = $this->ContentsService->getUrl($url, false, false, $useBase);
        $this->assertEquals($result, $expects);
    }

    public static function getUrlBaseDataProvider()
    {
        return [
            ['/news/archives/1', '', true, '/news/archives/1'],
            ['/news/archives/1', '', false, '/news/archives/1'],
            ['/news/archives/1', '/sub', true, '/sub/news/archives/1'],
            ['/news/archives/1', '/sub', false, '/news/archives/1'],
        ];
    }

    /**
     * Test update
     */
    public function testUpdate()
    {
        ContentFactory::make(
            [
                'id' => 1,
                'name' => 'testEdit',
                'plugin' => 'BaserCore',
                'type' => 'ContentFolder',
                'entity_id' => 1,
                'site_id' => 1,
                'alias_id' => null,
                'parent_id' => 0,
                'lft' => 1,
                'rght' => 48,
                'created_date' => '2020-09-14 21:10:41',
                'modified_date' => '2019-06-11 12:27:01',
                'site_root' => true,
            ]
        )->persist();
        ContentFolderFactory::make(['id' => 1])->persist();
        SiteFactory::make(['id' => '1'])->persist();
        $name = "testUpdate";
        $newContent = $this->ContentsService->getIndex(['name' => 'testEdit'])->first();
        $newContent->name = $name;
        $newContent->site->name = 'ucmitz'; // site側でエラーが出るため
        // SiteFactoryのデフォルトnameがエイリアスとして保存されるため有効な値で上書きする
        $newContent->site->alias = 'ucmitz';
        $this->ContentsService->update($this->ContentsService->get($newContent->id), $newContent->toArray());
        $this->assertEquals($this->ContentsService->get($newContent->id)->name, $name);
    }

    /**
     * コピーする
     *
     * @dataProvider copyDataProvider
     */
    public function testCopy($id, $entityId, $newTitle, $newAuthorId, $newSiteId, $titleExpected)
    {
        $this->markTestIncomplete('こちらのテストはまだ未確認です');
        $this->loginAdmin($this->getRequest());
        $result = $this->Content->copy($id, $entityId, $newTitle, $newAuthorId, $newSiteId)['Content'];
        $this->assertEquals($result['site_id'], $newSiteId);
        $this->assertEquals($result['entity_id'], $entityId);
        $this->assertEquals($result['title'], $titleExpected);
        $this->assertEquals($result['author_id'], $newAuthorId);
    }

    public static function copyDataProvider()
    {
        return [
            [1, 2, 'hoge', 3, 4, 'hoge'],
            [1, 2, '', 3, 4, 'baserCMS inc. [デモ] のコピー'],
        ];
    }

    /**
     * testAlias
     *
     * @return void
     */
    public function testAlias()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        ContentFactory::make([
            'id' => 1,
            'name' => '',
            'plugin' => 'BaserCore',
            'type' => 'ContentFolder',
            'entity_id' => 1,
            'url' => '/',
            'site_id' => 1,
            'alias_id' => null,
            'main_site_content_id' => null,
            'parent_id' => 0,
            'lft' => 1,
            'rght' => 48,
            'level' => 0,
            'title' => 'baserCMSサンプル',
        ])->persist();
        $request = $this->loginAdmin($this->getRequest('/'));
        Router::setRequest($request);
        $content = $this->ContentsService->getIndex()->all()->last();
        $request = $request->withParsedBody([
            'parent_id' => '1',
            'plugin' => 'BaserCore',
            'type' => 'ContentFolder',
            'title' => 'テストエイリアス',
            'alias_id' => $content->id
        ]);
        $result = $this->ContentsService->alias($request->getData());
        $expected = $this->ContentsService->Contents->find()->all()->last();
        $this->assertEquals($expected->name, $result->name);
        $this->assertEquals($content->id, $result->alias_id);
    }

    /**
     * Test publish
     *
     * @return void
     */
    public function testPublish()
    {
        $this->loadFixtureScenario(MailContentsScenario::class);
        PageFactory::make([
            ['id' => 2],
            ['id' => 16],
            ['id' => 3],
            ['id' => 5],
            ['id' => 6],
            ['id' => 7],
            ['id' => 19],
            ['id' => 20],
            ['id' => 21]
        ])->persist();
        BlogContentFactory::make(['id' => 31, 'description' => ''])->persist();
        $contents = $this->getTableLocator()->get('Contents');
        ContentFactory::make(['plugin' => 'BaserCore', 'type' => 'ContentFolder', 'lft' => 1, 'rght' => 2])->persist();
        $content = $contents->find()->orderBy(['id' => 'ASC'])->first();
        $content->status = false;
        $contents->save($content);

        $content = $this->ContentsService->publish($content->id);
        $this->assertTrue($content->self_status);
    }

    /**
     * Test unpublish
     *
     * @return void
     */
    public function testUnpublish()
    {
        $this->loadFixtureScenario(MailContentsScenario::class);
        ContentFactory::make([
            'id' => 1,
            'name' => '',
            'plugin' => 'BaserCore',
            'type' => 'ContentFolder',
            'entity_id' => 1,
            'url' => '/',
            'site_id' => 1,
            'alias_id' => null,
            'main_site_content_id' => null,
            'parent_id' => 0,
            'lft' => 1,
            'rght' => 48,
            'level' => 0,
            'title' => 'baserCMSサンプル',
        ])->persist();
        PageFactory::make([
            ['id' => 2],
            ['id' => 16],
            ['id' => 3],
            ['id' => 5],
            ['id' => 6],
            ['id' => 7],
            ['id' => 19],
            ['id' => 20],
            ['id' => 21]
        ])->persist();
        ContentFactory::make(['plugin' => 'BaserCore', 'type' => 'ContentFolder', 'lft' => 1, 'rght' => 2])->persist();
        BlogContentFactory::make(['id' => 31, 'description' => ''])->persist();
        $contents = $this->getTableLocator()->get('Contents');

        $content = $contents->find()->orderBy(['id' => 'ASC'])->first();
        $content->status = true;
        $contents->save($content);

        $content = $this->ContentsService->unpublish($content->id);
        $this->assertFalse($content->self_status);
    }

    /**
     * testExists
     *
     * @return void
     */
    public function testExists()
    {
        ContentFactory::make(['id' => 1])->persist();
        $this->assertTrue($this->ContentsService->exists(1));
        $this->assertFalse($this->ContentsService->exists(100));
    }

    /**
     * testMove
     *
     * @return void
     */
    public function testMove()
    {
        $this->loadFixtureScenario(ContentsScenario::class);
        SiteFactory::make(['id' => 1])->persist();
        PageFactory::make([
            ['id' => 2],
            ['id' => 16],
            ['id' => 3],
            ['id' => 5],
            ['id' => 6],
            ['id' => 7],
            ['id' => 19],
            ['id' => 20],
            ['id' => 21]
        ])->persist();
        // 移動元のエンティティ
        $originEntity = $this->ContentsService->getIndex(['parent_id' => 1])->orderBy('lft')->first();
        $origin = [
            'id' => $originEntity->id,
            'parentId' => $originEntity->parent_id
        ];
        $target1 = [
            'id' => "9",
            'parentId' => "1",
            'siteId' => "1",
        ];
        $this->ContentsService->move($origin, $target1);
        $movedEntity = $this->ContentsService->get(4);
        $this->assertEquals(14, $movedEntity->lft);
        $this->assertEquals(15, $movedEntity->rght);
        // 対象が同じ要素の2番目のエンティティなので、直前つまり最初に移動
        $target2 = [
            'id' => "10",
            'parentId' => "1",
            'siteId' => "1",
        ];
        $result = $this->ContentsService->move($origin, $target2);
        $firstEntity = $this->ContentsService->getIndex(['parent_id' => 1])->orderBy('lft')->first();
        $this->assertEquals($result->title, $originEntity->title);
        $this->assertEquals($result->title, $firstEntity->title);
    }

    /**
     * メインサイトの場合、連携設定がされている子サイトも移動する
     *
     * @return void
     * @todo 子サイトが複数ある状況のテストを追加する
     */
    public function testMoveRelateSubSiteContent()
    {
        ContentFactory::make(['id' => 6])->persist();
        ContentFactory::make(['id' => 12])->persist();
        $result = $this->execPrivateMethod($this->ContentsService, 'moveRelateSubSiteContent', ['12', '6', '']);
        $this->assertTrue($result);
    }

    /**
     * 公開状態を取得する
     */
    public function testIsAllowPublish()
    {
        ContentFactory::make(['id' => 1])->persist();
        $content = $this->ContentsService->get(1);
        $this->assertTrue($this->ContentsService->isAllowPublish($content));
    }

    /**
     * サイトルートコンテンツを取得する
     *
     * @param int $siteId
     * @param mixed $expects 期待するコンテントのid (存在しない場合はから配列)
     * @dataProvider getSiteRootDataProvider
     */
    public function testGetSiteRoot($siteId, $expects)
    {
        ContentFactory::make([
            'id' => 1,
            'plugin' => 'BaserCore',
            'type' => 'ContentFolder',
            'parent_id' => 0,
            'lft' => 1,
            'rght' => 48,
            'level' => 0,
            'site_root' => true,
        ])->persist();
        $result = $this->ContentsService->getSiteRoot($siteId);
        if ($result) {
            $result = $result->id;
        }

        $this->assertEquals($expects, $result);
    }

    public static function getSiteRootDataProvider()
    {
        return [
            [1, 1],
            [7, null],        // 存在しないsiteId
        ];
    }

    /**
     * 指定したURLのパス上のコンテンツでフォルダ以外が存在するか確認
     */
    public function testExistsContentByUrl()
    {
        ContentFactory::make(['url' => '/about'])->persist();
        $this->assertFalse($this->ContentsService->existsContentByUrl('/aaa'));
        $this->assertTrue($this->ContentsService->existsContentByUrl('/about'));
    }

    /**
     * タイトル、URL、公開状態が更新されているか確認する
     * @dataProvider isChangedStatusDataProvider
     */
    public function testIsChangedStatus($id, $newData, $expected)
    {
        ContentFactory::make(
            [
                'id' => 1,
                'name' => '',
                'plugin' => 'BaserCore',
                'type' => 'ContentFolder',
                'entity_id' => 1,
                'url' => '/',
                'site_id' => 1,
                'alias_id' => null,
                'main_site_content_id' => null,
                'parent_id' => 0,
                'lft' => 1,
                'rght' => 48,
                'level' => 0,
                'title' => 'baserCMSサンプル',
                'description' => '',
                'eyecatch' => '',
                'author_id' => 1,
                'layout_template' => 'default',
                'status' => true,
                'publish_begin' => null,
                'publish_end' => null,
                'self_status' => true,
                'self_publish_begin' => '2019-06-11 12:27:01',
                'self_publish_end' => null,
                'exclude_search' => false,
                'created_date' => null,
                'modified_date' => '2019-06-11 12:27:01',
                'site_root' => true,
                'deleted_date' => null,
                'exclude_menu' => false,
                'blank_link' => false,
                'created' => '2016-07-29 18:02:53',
                'modified' => '2020-09-14 21:10:41',
            ]
        )->persist();
        $this->assertEquals($expected, $this->ContentsService->isChangedStatus($id, $newData));
    }

    public static function isChangedStatusDataProvider()
    {
        return [
            // idが存在しない場合はtrueを返す
            [
                100, [], true
            ],
            [
                1,
                [
                    "self_status" => "1",
                    "self_publish_begin_date" => "2022/01/04",
                    "self_publish_begin_time" => "00:00:00",
                    "self_publish_begin" => "2022-01-04 00:00:00",
                    "self_publish_end_date" => "2022/01/07",
                    "self_publish_end_time" => "00:00:00",
                    "self_publish_end" => "2022-01-07 00:00:00"
                ],
                true
            ]
        ];
    }

    /**
     * testSetTreeConfig
     *
     * @return void
     */
    public function testSetTreeConfig()
    {
        $treeBehavior = $this->ContentsService->setTreeConfig('scope', ['country_name' => 'France']);
        $this->assertEquals($treeBehavior->getConfig('scope'), ['country_name' => 'France']);
    }

    /**
     * testGetNeighbors
     *
     * @param mixed $options
     * @return void
     */
    public function testGetNeighbors()
    {
        ContentFactory::make(['id' => 5, 'lft' => 6, 'rght' => 7])->persist();
        ContentFactory::make(['id' => 6, 'lft' => 4, 'rght' => 5, 'title' => 'NEWS(※関連Fixture未完了)'])->persist();
        ContentFactory::make(['id' => 7, 'lft' => 9, 'rght' => 10, 'title' => 'サービス１',])->persist();
        $content = $this->ContentsService->get(5);
        $conditions = array_merge($this->ContentsService->getConditionAllowPublish(), [
            'Contents.type <>' => 'ContentFolder',
            'Contents.site_id' => $content->site_id
        ]);
        $options = [
            'field' => 'lft',
            'value' => $content->lft,
            'conditions' => $conditions,
            'order' => ['Contents.lft'],
        ];
        $neighbors = $this->ContentsService->getNeighbors($options);
        $this->assertEquals("サービス１", $neighbors['next']['title']);
        $this->assertEquals("NEWS(※関連Fixture未完了)", $neighbors['prev']['title']);
        // 100より前を取得する場合
        $options = [
            'field' => 'id',
            'value' => 100,
            'conditions' => ['Contents.site_id' => 1]
        ];
        $neighbors = $this->ContentsService->getNeighbors($options);
        // フィールドが空かテスト
        $this->assertEquals($this->ContentsService->getIndex(['site_id' => 1])->all()->last(), $neighbors['prev']);
    }


    /**
     * testEncodeParsedUrl
     * @dataProvider encodeParsedUrlDataProvider
     * @return void
     */
    public function testEncodeParsedUrl($path, $expected)
    {
        $result = $this->ContentsService->encodeParsedUrl($path);
        $this->assertEquals($expected, $result["path"]);
    }

    public static function encodeParsedUrlDataProvider()
    {
        // サブサイトはすべて同じpathに変換されているかテスト
        return [
            // サブサイト
            [
                "http://localhost/en/新しい_固定ページ",
                "/en/%E6%96%B0%E3%81%97%E3%81%84_%E5%9B%BA%E5%AE%9A%E3%83%9A%E3%83%BC%E3%82%B8"
            ],
            // サブドメインを使う場合
            [
                "https://en.localhost/新しい_固定ページ",
                "/en/%E6%96%B0%E3%81%97%E3%81%84_%E5%9B%BA%E5%AE%9A%E3%83%9A%E3%83%BC%E3%82%B8"
            ],
            // サブドメインを使う場合 type2
            [
                "http://en/新しい_固定ページ",
                "/en/%E6%96%B0%E3%81%97%E3%81%84_%E5%9B%BA%E5%AE%9A%E3%83%9A%E3%83%BC%E3%82%B8"
            ],
        ];
    }

    /**
     * test getPath
     */
    public function testGetPath()
    {
        ContentFactory::make(['id' => 1, 'lft' => 1, 'rght' => 4])->persist();
        ContentFactory::make(['id' => 2, 'lft' => 2, 'rght' => 3])->persist();
        $this->assertEquals(1, $this->ContentsService->getPath(1)->all()->count());
        $this->assertEquals(2, $this->ContentsService->getPath(2)->all()->count());
        $this->expectException(RecordNotFoundException::class);
        $this->ContentsService->getPath(100)->all()->count();
    }

    /**
     * test getList
     */
    public function test_getList()
    {
        ContentFactory::make(['title' => 'testEdit'])->persist();
        $result = $this->ContentsService->getList();
        $this->assertContains('testEdit', $result);
    }

    /**
     * test getNew
     */
    public function test_getNew()
    {
        $content = $this->ContentsService->getNew()->toArray();
        $this->assertArrayHasKey('self_status', $content);
        $this->assertArrayHasKey('self_publish_begin', $content);
        $this->assertArrayHasKey('self_publish_end', $content);
        $this->assertArrayHasKey('created_date', $content);
        $this->assertArrayHasKey('site_root', $content);
        $this->assertArrayHasKey('exclude_search', $content);
    }

    /**
     * test getParent
     */
    public function test_getParent()
    {
        ContentFactory::make(['id' => 1, 'lft' => 1, 'rght' => 4])->persist();
        ContentFactory::make(['id' => 2, 'lft' => 2, 'rght' => 3, 'parent_id' => 1])->persist();
        //正常系実行
        $result = $this->ContentsService->getParent(2);
        $this->assertEquals(1, $result->id);
        //正常系実行: false返す
        $result = $this->ContentsService->getParent(1);
        $this->assertFalse($result);
        //異常系実行
        $this->expectException('Cake\Datasource\Exception\RecordNotFoundException');
        $this->ContentsService->getLocalNavi(999)->toArray();
    }


    /**
     * test create
     */
    public function test_create()
    {
        $this->assertNull($this->ContentsService->create([]));
    }

    /**
     * test getLocalNavi
     */
    public function test_getLocalNavi()
    {
        $this->loadFixtureScenario(ContentsScenario::class);
        //正常系実行
        $result = $this->ContentsService->getLocalNavi(4)->toArray();
        $this->assertCount(13, $result);
        $this->assertEquals(1, $result[0]->parent_id);
        $this->assertEquals(21, $result[10]->id);
        //正常系実行: null返す
        $result = $this->ContentsService->getLocalNavi(1);
        $this->assertNull($result);
        //異常系実行
        $this->expectException('Cake\Datasource\Exception\RecordNotFoundException');
        $this->ContentsService->getLocalNavi(999)->toArray();

    }


    /**
     * test batch
     * @return void
     */
    public function testBatch()
    {
        ContentFactory::make(['id' => 100, 'plugin' => 'BaserCore', 'type' => 'ContentFolder', 'site_id' => 100, 'lft' => 1, 'rght' => 2,], 1)->persist();
        ContentFactory::make(['id' => 101, 'plugin' => 'BaserCore', 'type' => 'ContentFolder', 'site_id' => 100, 'lft' => 3, 'rght' => 4,], 1)->persist();
        ContentFactory::make(['id' => 102, 'plugin' => 'BaserCore', 'type' => 'ContentFolder', 'site_id' => 100, 'lft' => 5, 'rght' => 6,], 1)->persist();


        $this->ContentsService->batch('delete', [100, 101, 102]);

        $contents = $this->ContentsService->getIndex(['site_id' => 100])->all();
        $this->assertEquals(0, count($contents));
    }

    /**
     * test getTitlesById
     */
    public function testGetTitlesById()
    {
        ContentFactory::make(['id' => 110, 'title' => 'ID110'], 1)->persist();
        ContentFactory::make(['id' => 111, 'title' => 'ID111'], 1)->persist();
        $titles = $this->ContentsService->getTitlesById([110, 111]);
        $this->assertCount(2, $titles);
        $this->assertEquals('ID110', $titles[110]);
        $this->assertEquals('ID111', $titles[111]);
    }

    /**
     * test getGlobalNavi
     */
    public function test_getGlobalNavi()
    {
        $this->loadFixtureScenario(ContentsScenario::class);
        //正常系実行
        $result = $this->ContentsService->getGlobalNavi(26)->toArray();
        $this->assertCount(3, $result);
        $this->assertEquals(3, $result[0]->site_id);
        $this->assertFalse($result[2]->exclude_menu);
        //異常系実行
        $this->expectException('Cake\Datasource\Exception\RecordNotFoundException');
        $this->ContentsService->getGlobalNavi(999)->toArray();
    }


    /**
     * test rename
     */
    public function testRename()
    {
        SiteFactory::make(['id' => 1])->persist();
        $this->loadFixtureScenario(ContentsScenario::class);
        PageFactory::make(['id' => 16, 'content' => 'test'])->persist();
        $content = ContentFactory::get(5);
        $originalName = $content['name'];
        $postData = ['id' => 5, 'title' => 'タイトル編集済', 'first' => true];
        $this->ContentsService->rename($content, $postData);
        // first オプションを有効にした場合、content.name の変更を確認
        $this->assertNotEquals($originalName, $content['name']);

        PageFactory::make(['id' => 2, 'content' => 'test'])->persist();
        $countBefore = SearchIndexesFactory::count();
        $content = ContentFactory::get(4);
        $originalName = $content['name'];
        $postData = ['id' => 4, 'title' => 'タイトル編集済'];
        $this->ContentsService->rename($content, $postData);
        $content = ContentFactory::get(4);
        // DBの content.titleの変更を確認
        $this->assertEquals($postData['title'], $content['title']);
        // first オプションを無効にした場合、content.name の値を確認
        $this->assertEquals($originalName, $content['name']);
        // DBの search_indexes の変更を確認（BcSearchIndexプラグインの有効化が必要）
        $this->assertEquals($countBefore + 1, SearchIndexesFactory::count());
    }

    /**
     * test getNext
     */
    public function test_getNext()
    {
        ContentFactory::make(['id' => 1, 'lft' => 1, 'rght' => 6, 'level' => 0])->persist();
        ContentFactory::make(['id' => 2, 'parent_id' => 1, 'lft' => 2, 'rght' => 3, 'level' => 1])->persist();
        ContentFactory::make(['id' => 3, 'parent_id' => 1, 'lft' => 4, 'rght' => 5, 'level' => 1])->persist();
        //正常系実行
        $result = $this->ContentsService->getNext(2);
        $this->assertEquals(3, $result->id);
        //正常系実行: null返す
        $result = $this->ContentsService->getNext(1);
        $this->assertNull($result);
        //異常系実行
        $this->expectException('Cake\Datasource\Exception\RecordNotFoundException');
        $this->ContentsService->getPrev(999);
    }


    /**
     * test setCurrentToRequest
     */
    public function testSetCurrentToRequest()
    {
        ContentFactory::make(
            [
                'id' => 111,
                'plugin' => 'BaserCore',
                'type' => 'Nghiem',
                'entity_id' => 1,
                'site_id' => 1,
                'lft' => 1,
                'rght' => 2,
            ], 1)->persist();
        ContentFactory::make(
            [
                'id' => 222,
                'plugin' => 'BaserCore',
                'type' => 'Page',
                'entity_id' => 1,
                'site_id' => 1,
                'lft' => 3,
                'rght' => 4,
            ], 1)->persist();
        $request = $this->getRequest();
        $result = $this->ContentsService->setCurrentToRequest('Page', 1, $request);
        $this->assertEquals(222, $result->getAttribute('currentContent')->id);

        $result = $this->ContentsService->setCurrentToRequest('Nghiem', 1, $request);
        $this->assertEquals(111, $result->getAttribute('currentContent')->id);

        $result = $this->ContentsService->setCurrentToRequest('Test', 1, $request);
        $this->assertEquals(false, $result);
    }

    /**
     * test getPrev
     */
    public function test_getPrev()
    {
        ContentFactory::make(['id' => 1, 'lft' => 1, 'rght' => 6, 'level' => 0])->persist();
        ContentFactory::make(['id' => 2, 'parent_id' => 1, 'lft' => 2, 'rght' => 3, 'level' => 1])->persist();
        ContentFactory::make(['id' => 3, 'parent_id' => 1, 'lft' => 4, 'rght' => 5, 'level' => 1])->persist();
        //正常系実行
        $result = $this->ContentsService->getPrev(3);
        $this->assertEquals(2, $result->id);
        //正常系実行: null返す
        $result = $this->ContentsService->getPrev(1);
        $this->assertNull($result);
        //異常系実行
        $this->expectException('Cake\Datasource\Exception\RecordNotFoundException');
        $this->ContentsService->getPrev(1111);

    }

    /**
     * test getCrumbs
     */
    public function testGetCrumbs()
    {
        //データ生成
        ContentFactory::make(['id' => 1, 'lft' => 1, 'rght' => 10])->persist();
        ContentFactory::make(['id' => 2, 'lft' => 2, 'rght' => 5, 'exclude_menu' => true])->persist();
        ContentFactory::make(['id' => 3, 'lft' => 3, 'rght' => 4])->persist();

        ContentFactory::make(['id' => 4, 'lft' => 6, 'rght' => 9])->persist();
        ContentFactory::make(['id' => 5, 'lft' => 7, 'rght' => 8])->persist();

        //親IDを指定
        $rs = $this->ContentsService->getCrumbs(1);
        $this->assertCount(1, $rs);

        //第一子かつexclude_menu＝trueを指定
        $rs = $this->ContentsService->getCrumbs(2);
        $this->assertCount(1, $rs);

        //第二子かつexclude_menu＝trueを指定
        $rs = $this->ContentsService->getCrumbs(3);
        $this->assertCount(2, $rs);


        //第一子かつexclude_menu＝falseを指定
        $rs = $this->ContentsService->getCrumbs(4);
        $this->assertCount(2, $rs);

        //第二子かつexclude_menu＝falseを指定
        $rs = $this->ContentsService->getCrumbs(5);
        $this->assertCount(3, $rs);
    }

    /**
     * test getIndex
     * 数字以外の作成者ID・フォルダーID、存在しないフォルダーIDは条件にしない
     */
    public function testGetIndex_invalid_filter(): void
    {
        $this->loadFixtureScenario(ContentsScenario::class);
        $count = $this->ContentsService->getIndex([])->count();
        $this->assertEquals($count, $this->ContentsService->getIndex(['author_id' => "1'"])->count());
        $this->assertEquals($count, $this->ContentsService->getIndex(['folder_id' => "1'"])->count());
        $this->assertEquals($count, $this->ContentsService->getIndex(['folder_id' => 99999])->count());
    }

    /**
     * test saveSearchIndex
     * フォルダを公開しても、中の非公開コンテンツの検索インデックスは非公開のままにする
     */
    public function testSaveSearchIndex_keepsChildStatus(): void
    {
        SiteFactory::make(['id' => 1])->persist();
        $default = ['plugin' => 'BaserCore', 'site_id' => 1, 'alias_id' => null, 'site_root' => false, 'exclude_search' => false,
            'self_publish_begin' => null, 'self_publish_end' => null, 'publish_begin' => null, 'publish_end' => null];
        ContentFactory::make(['id' => 1, 'type' => 'ContentFolder', 'entity_id' => 1, 'parent_id' => null, 'lft' => 1, 'rght' => 6,
            'name' => 'folder', 'title' => 'フォルダ', 'status' => false, 'self_status' => false] + $default)->persist();
        ContentFactory::make(['id' => 2, 'type' => 'Page', 'entity_id' => 2, 'parent_id' => 1, 'lft' => 2, 'rght' => 3,
            'name' => 'public', 'title' => '公開', 'status' => false, 'self_status' => true] + $default)->persist();
        ContentFactory::make(['id' => 3, 'type' => 'Page', 'entity_id' => 3, 'parent_id' => 1, 'lft' => 4, 'rght' => 5,
            'name' => 'private', 'title' => '非公開', 'status' => false, 'self_status' => false] + $default)->persist();
        PageFactory::make([['id' => 2, 'contents' => 'a'], ['id' => 3, 'contents' => 'b']])->persist();
        $status = fn($contentId) => $this->getTableLocator()->get('BcSearchIndex.SearchIndexes')->find()
            ->where(['content_id' => $contentId])->firstOrFail()->status;

        $this->ContentsService->publish(1);
        $this->assertTrue($status(2));
        $this->assertFalse($status(3));

        $this->ContentsService->unpublish(1);
        $this->assertFalse($status(2));
        $this->assertFalse($status(3));
    }

}
