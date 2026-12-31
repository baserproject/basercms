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

use BaserCore\TestSuite\BcTestCase;
use BcMcp\Mcp\McpContext;
use BcMcp\Test\TestSuite\McpContentTestTrait;
use Cake\ORM\TableRegistry;

/**
 * ContentAliasesToolTest
 */
class ContentAliasesToolTest extends BcTestCase
{

    use McpContentTestTrait;

    /**
     * テストで作ったアイキャッチのファイル
     *
     * @var string[]
     */
    private array $files = [];

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->setUpContents(['pages']);
    }

    /**
     * Tear down
     */
    public function tearDown(): void
    {
        McpContext::clear();
        foreach($this->files as $file) {
            $info = pathinfo($file);
            foreach(glob($info['dirname'] . DS . $info['filename'] . '*') ?: [] as $path) unlink($path);
        }
        parent::tearDown();
    }

    /**
     * 1x1 ピクセルの PNG を、eyeCatch に指定できる形式で返す
     *
     * @return string
     */
    private function getImage(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bcmcp');
        imagepng(imagecreatetruecolor(20, 20), $path);
        $image = 'data:image/png;base64,' . base64_encode(file_get_contents($path));
        unlink($path);
        return $image;
    }

    /**
     * アイキャッチのファイルのパスを取得する
     *
     * @param int $contentId コンテンツID
     * @return string
     */
    private function getEyeCatchPath(int $contentId): string
    {
        $eyecatch = $this->findContent($contentId)->eyecatch;
        $this->assertNotEmpty($eyecatch);
        return $this->files[] = WWW_ROOT . 'files' . DS . 'contents' . DS . $eyecatch;
    }

    /**
     * test エイリアスを追加する
     */
    public function testAddContentAlias()
    {
        $folder = $this->callOk('addContentFolder', ['title' => '会社案内', 'name' => 'company', 'status' => 1]);
        $page = $this->callOk('addPage', [
            'title' => '会社概要', 'name' => 'about', 'status' => 1, 'publishBegin' => '2026-01-01 00:00:00', 'eyeCatch' => $this->getImage(),
        ]);
        $id = $page['content']['id'];
        $alias = $this->callOk('addContentAlias', ['aliasId' => $id]);
        $path = $this->getEyeCatchPath($id);
        $aliasPath = $this->getEyeCatchPath($alias['id']);
        $this->assertEquals($id, $alias['alias_id']);
        $this->assertEquals('Page', $alias['type']);
        $this->assertEquals($page['id'], $alias['entity_id']);
        $this->assertEquals('会社概要 のエイリアス', $alias['title']);
        $this->assertEquals(1, $alias['parent_id']);
        $this->assertEquals(1, $alias['author_id']);
        $this->assertFalse($alias['status']);
        $this->assertNull($alias['self_publish_begin']);
        $this->assertNull($alias['publish_begin']);

        $alias2 = $this->callOk('addContentAlias', [
            'aliasId' => $id, 'title' => '会社について', 'name' => 'about', 'parentId' => $folder['content']['id'], 'status' => 1,
            'publishEnd' => '2040-01-01 00:00:00',
        ]);
        $this->getEyeCatchPath($alias2['id']);
        $this->assertEquals('/company/about', $alias2['url']);
        $this->assertTrue($alias2['status']);
        $this->assertStringStartsWith('2040-01-01', $alias2['publish_end']);

        // 同じ階層で重なるときは連番が付く
        $alias3 = $this->callOk('addContentAlias', ['aliasId' => $id, 'name' => 'about']);
        $this->getEyeCatchPath($alias3['id']);
        $this->assertEquals('/about_2', $alias3['url']);

        // 画像は別々のファイルになり、エイリアスを削除しても元の画像は残る
        $this->assertNotSame($path, $aliasPath);
        $this->assertFileExists($aliasPath);
        $this->callOk('deleteContentAlias', ['id' => $alias['id']]);
        $this->assertFileDoesNotExist($aliasPath);
        $this->assertFileExists($path);
        $this->assertNull($this->findContent($alias['id'], true));
        $this->assertTrue($this->findContent($id)->status);
        $this->assertTreeIsValid();
    }

    /**
     * test 元と同じ画像ファイルを使っているエイリアスを削除しても、元の画像は残る
     */
    public function testDeleteContentAliasSharedEyeCatch()
    {
        $page = $this->callOk('addPage', ['title' => 'a', 'name' => 'a', 'eyeCatch' => $this->getImage()]);
        $path = $this->getEyeCatchPath($page['content']['id']);
        $alias = $this->callOk('addContentAlias', ['aliasId' => $page['content']['id']]);
        $this->getEyeCatchPath($alias['id']);
        TableRegistry::getTableLocator()->get('BaserCore.Contents')->updateAll(['eyecatch' => basename($path)], ['id' => $alias['id']]);
        $this->callOk('deleteContentAlias', ['id' => $alias['id']]);
        $this->assertFileExists($path);
    }

    /**
     * test 指定した項目だけを編集する
     */
    public function testEditContentAlias()
    {
        $folder = $this->callOk('addContentFolder', ['title' => '会社案内', 'name' => 'company', 'status' => 1]);
        $page = $this->callOk('addPage', ['title' => '会社概要', 'name' => 'about', 'status' => 1]);
        $source = $this->findContent($page['content']['id'])->toArray();
        $alias = $this->callOk('addContentAlias', ['aliasId' => $page['content']['id'], 'name' => 'alias', 'publishEnd' => '2040-01-01 00:00:00']);
        $id = $alias['id'];

        $result = $this->callOk('editContentAlias', ['id' => $id, 'status' => 1]);
        $this->assertTrue($result['status']);
        foreach(['title', 'name', 'url', 'parent_id', 'alias_id', 'self_publish_end'] as $column) {
            $this->assertEquals($alias[$column], $result[$column], $column);
        }
        $result = $this->callOk('editContentAlias', ['id' => $id, 'title' => '新', 'parentId' => $folder['content']['id'], 'publishEnd' => '']);
        $this->assertEquals('新', $result['title']);
        $this->assertEquals('/company/alias', $result['url']);
        $this->assertNull($result['publish_end']);
        $this->assertTrue($result['status']);
        $after = $this->findContent($page['content']['id'])->toArray();
        // 並びの番号は、ほかのコンテンツの移動でも変わる
        unset($source['lft'], $source['rght'], $after['lft'], $after['rght']);
        $this->assertEquals($source, $after);
        $this->assertTreeIsValid();
    }

    /**
     * test 不正な指定を断り、何も変えない
     */
    public function testInvalid()
    {
        $this->addOtherSite();
        $page = $this->callOk('addPage', ['title' => 'a', 'name' => 'a']);
        $id = $page['content']['id'];
        $alias = $this->callOk('addContentAlias', ['aliasId' => $id]);
        $contents = TableRegistry::getTableLocator()->get('BaserCore.Contents');
        $before = $contents->find()->orderBy(['id'])->disableHydration()->toArray();
        foreach([
            ['addContentAlias', ['aliasId' => 999], 'コンテンツが見つかりません'],
            ['addContentAlias', ['aliasId' => $alias['id']], 'エイリアスのエイリアス'],
            ['addContentAlias', ['aliasId' => 1], 'サイトルート'],
            ['addContentAlias', ['aliasId' => $id, 'parentId' => 100], '別のサイト'],
            ['addContentAlias', ['aliasId' => $id, 'title' => ''], ''],
            ['addContentAlias', ['aliasId' => $id, 'publishBegin' => '2030-01-01 00:00:00', 'publishEnd' => '2026-01-01 00:00:00'], ''],
            ['editContentAlias', ['id' => $alias['id']], '変更する項目'],
            ['editContentAlias', ['id' => $alias['id'], 'parentId' => 100], '別のサイト'],
            ['editContentAlias', ['id' => $alias['id'], 'title' => ''], ''],
            ['editContentAlias', ['id' => $id, 'title' => 'b'], 'エイリアスではありません'],
            ['deleteContentAlias', ['id' => $id], 'エイリアスではありません'],
            ['deleteContentAlias', ['id' => 999], 'コンテンツが見つかりません'],
        ] as [$tool, $args, $message]) {
            $this->assertStringContainsString($message, $this->callNg($tool, $args));
        }
        $this->assertEquals($before, $contents->find()->orderBy(['id'])->disableHydration()->toArray());
    }

    /**
     * test 権限
     */
    public function testPermission()
    {
        $this->assertToolPermissions(
            [],
            [['addContentAlias', ['aliasId' => 1]], ['editContentAlias', ['id' => 1]], ['deleteContentAlias', ['id' => 1]]],
            '/baser/api/admin/baser-core/contents/add_alias.json',
            'addContentAlias'
        );
    }

}
