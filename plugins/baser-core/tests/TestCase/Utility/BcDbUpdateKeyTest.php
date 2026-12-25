<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.4.4
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BaserCore\Test\TestCase\Utility;

use BaserCore\Model\Table\SiteConfigsTable;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcDbUpdateKey;
use Cake\ORM\TableRegistry;

/**
 * BcDbUpdateKeyTest
 *
 * キーファイルは TMP 配下に作る。config/ には作らない。
 */
class BcDbUpdateKeyTest extends BcTestCase
{

    /**
     * テスト用のキーファイル
     * @var string
     */
    protected string $keyFile = TMP . 'db_update_key_unit_test.php';

    /**
     * 32 文字のキー
     * @var string
     */
    protected string $key;

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->key = str_repeat('a', 32);
        $this->setStatic('file', $this->keyFile);
        $this->setStatic('deleter', null);
    }

    /**
     * Tear down
     */
    public function tearDown(): void
    {
        if (file_exists($this->keyFile)) {
            unlink($this->keyFile);
        }
        $this->setStatic('file', null);
        $this->setStatic('deleter', null);
        parent::tearDown();
    }

    /**
     * static プロパティを設定する
     */
    protected function setStatic(string $name, $value): void
    {
        (new \ReflectionProperty(BcDbUpdateKey::class, $name))->setValue(null, $value);
    }

    /**
     * キーファイルを作る
     */
    protected function putFile(string $content, ?int $mtime = null): void
    {
        file_put_contents($this->keyFile, $content);
        touch($this->keyFile, $mtime ?? time());
        clearstatcache(true, $this->keyFile);
    }

    /**
     * キーを返すキーファイルを作る
     */
    protected function putKey(string $key, ?int $mtime = null): void
    {
        $this->putFile('<?php return ' . var_export($key, true) . ';', $mtime);
    }

    /**
     * test getFile
     */
    public function test_getFile(): void
    {
        $this->assertEquals($this->keyFile, BcDbUpdateKey::getFile());
        $this->setStatic('file', null);
        $this->assertEquals(CONFIG . 'db_update_key.php', BcDbUpdateKey::getFile());
    }

    /**
     * test exists
     * 期限切れでもファイルがあれば true
     */
    public function test_exists(): void
    {
        $this->assertFalse(BcDbUpdateKey::exists());
        $this->putKey($this->key, time() - 3 * 3600);
        $this->assertTrue(BcDbUpdateKey::exists());
    }

    /**
     * test get
     * ファイルがない・文字数不足・文字列以外・例外は空文字
     */
    public function test_get_invalidContent(): void
    {
        $this->assertSame('', BcDbUpdateKey::get());
        foreach ([
            "<?php return '" . str_repeat('a', 31) . "';",
            "<?php return '  " . str_repeat('a', 31) . "  ';",
            "<?php return ['" . str_repeat('a', 40) . "'];",
            "<?php return 1;",
            "<?php throw new \\Exception('error');",
        ] as $content) {
            $this->putFile($content);
            $this->assertSame('', BcDbUpdateKey::get(), $content);
        }
    }

    /**
     * test get
     * 前後の空白を除いたキーを返す
     */
    public function test_get_valid(): void
    {
        $this->putKey(' ' . $this->key . "\n");
        $this->assertSame($this->key, BcDbUpdateKey::get());
    }

    /**
     * test get
     * 有効期限（2 時間）
     */
    public function test_get_expired(): void
    {
        $this->putKey($this->key, time() - (BcDbUpdateKey::LIFETIME + 60));
        $this->assertSame('', BcDbUpdateKey::get());
        $this->putKey($this->key, time() - (BcDbUpdateKey::LIFETIME - 60));
        $this->assertSame($this->key, BcDbUpdateKey::get());
    }

    /**
     * test get
     * 更新日時が未来（5 分を超える）
     */
    public function test_get_future(): void
    {
        $this->putKey($this->key, time() + 600);
        $this->assertSame('', BcDbUpdateKey::get());
        $this->putKey($this->key, time() + 60);
        $this->assertSame($this->key, BcDbUpdateKey::get());
    }

    /**
     * test markUsed / isUsed / get
     * 使用済みのキーは無効になり、別のキーは有効のまま
     */
    public function test_markUsed(): void
    {
        $this->putKey($this->key);
        $this->assertFalse(BcDbUpdateKey::isUsed($this->key));
        $this->assertTrue(BcDbUpdateKey::markUsed($this->key));
        $this->assertTrue(BcDbUpdateKey::isUsed($this->key));
        $this->assertSame('', BcDbUpdateKey::get());

        // 別のキーを使用済みにしても、前のキーは使用済みのまま
        $other = str_repeat('b', 32);
        $this->assertFalse(BcDbUpdateKey::isUsed($other));
        $this->putKey($other);
        $this->assertSame($other, BcDbUpdateKey::get());
        $this->assertTrue(BcDbUpdateKey::markUsed($other));
        $this->assertTrue(BcDbUpdateKey::isUsed($this->key));
        $this->assertTrue(BcDbUpdateKey::isUsed($other));

        // 記録にはハッシュだけが残る
        $value = TableRegistry::getTableLocator()->get('BaserCore.SiteConfigs')->getValue(BcDbUpdateKey::USED_KEYS_NAME);
        $this->assertStringNotContainsString($this->key, $value);
        $this->assertStringContainsString(hash('sha256', $this->key), $value);
    }

    /**
     * test markUsed
     * 件数の上限を超えた古いものから捨てる
     */
    public function test_markUsed_limit(): void
    {
        for ($i = 0; $i <= BcDbUpdateKey::MAX_USED_KEYS; $i++) {
            BcDbUpdateKey::markUsed('key' . $i);
        }
        $this->assertFalse(BcDbUpdateKey::isUsed('key0'));
        $this->assertTrue(BcDbUpdateKey::isUsed('key1'));
        $this->assertTrue(BcDbUpdateKey::isUsed('key' . BcDbUpdateKey::MAX_USED_KEYS));
    }

    /**
     * test get / markUsed
     * 使用済みの記録を読めない場合は無効、記録できない場合は false
     */
    public function test_usedRecordError(): void
    {
        $this->putKey($this->key);
        $siteConfigs = $this->getMockBuilder(SiteConfigsTable::class)
            ->onlyMethods(['find'])
            ->getMock();
        $siteConfigs->method('find')->willThrowException(new \Exception('error'));
        TableRegistry::getTableLocator()->set('BaserCore.SiteConfigs', $siteConfigs);
        $this->assertSame('', BcDbUpdateKey::get());
        $this->assertFalse(BcDbUpdateKey::markUsed($this->key));
    }

    /**
     * test delete
     */
    public function test_delete(): void
    {
        // ファイルがない場合は true
        $this->assertTrue(BcDbUpdateKey::delete());

        $this->putKey($this->key);
        $this->assertTrue(BcDbUpdateKey::delete());
        $this->assertFileDoesNotExist($this->keyFile);

        // 削除に失敗した場合は false
        $this->putKey($this->key);
        $this->setStatic('deleter', fn(string $file) => false);
        $this->assertFalse(BcDbUpdateKey::delete());
        $this->assertFileExists($this->keyFile);
    }

}
