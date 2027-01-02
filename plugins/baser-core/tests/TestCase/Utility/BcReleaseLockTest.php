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

use BaserCore\Error\BcException;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcComposer;
use BaserCore\Utility\BcFolder;
use BaserCore\Utility\BcReleaseLock;
use Cake\Core\Configure;

/**
 * BcReleaseLockTest
 */
class BcReleaseLockTest extends BcTestCase
{

    /**
     * 作業用ディレクトリ
     * @var string
     */
    private $dir = TMP_TESTS . 'release_lock' . DS;

    /**
     * set up
     */
    public function setUp(): void
    {
        parent::setUp();
        (new BcFolder($this->dir . 'vendor' . DS . 'baserproject' . DS . 'baser-core'))->create();
        Configure::write('BcApp.coreReleaseLockUrl', $this->dir . '{version}.json');
    }

    /**
     * tear down
     */
    public function tearDown(): void
    {
        (new BcFolder($this->dir))->delete();
        if (file_exists(TMP . 'basercms-9.9.9-lock.json')) unlink(TMP . 'basercms-9.9.9-lock.json');
        // static で保持される対象ディレクトリと環境変数を元に戻す
        BcComposer::setup();
        parent::tearDown();
    }

    /**
     * ローカルのパッケージを作成し、composer.lock に書く内容を返す
     */
    private function createPackage(string $name, string $version, array $require = []): array
    {
        $path = $this->dir . 'packages' . DS . str_replace('/', '-', $name) . '-' . $version;
        (new BcFolder($path))->create();
        $data = ['name' => $name, 'version' => $version] + ($require ? ['require' => $require] : []);
        file_put_contents($path . DS . 'composer.json', json_encode($data));
        return $data + [
            'dist' => ['type' => 'path', 'url' => $path, 'reference' => $version],
            'type' => 'library',
            'transport-options' => ['symlink' => false, 'relative' => false],
        ];
    }

    private function createLock(array $packages): array
    {
        return [
            'content-hash' => 'test', 'packages' => $packages, 'packages-dev' => [], 'aliases' => [],
            'minimum-stability' => 'stable', 'stability-flags' => [], 'prefer-stable' => false,
            'prefer-lowest' => false, 'platform' => [], 'platform-dev' => []
        ];
    }

    private function writeJson(string $name, array $data): void
    {
        file_put_contents($this->dir . $name, json_encode($data, JSON_UNESCAPED_SLASHES));
    }

    private function installedVersions(): array
    {
        $installed = json_decode(file_get_contents($this->dir . 'vendor/composer/installed.json'), true);
        return array_column($installed['packages'], 'version', 'name');
    }

    /**
     * サイトと、配布元の一覧を用意する
     */
    private function setUpSite(array $additions = [], array $addedPackages = []): void
    {
        $config = ['platform' => ['php' => '8.1']];
        $this->writeJson('composer.json', [
            'repositories' => [['packagist.org' => false]],
            'require' => ['acme/core' => '1.0.0', 'acme/dropped' => '1.0.0'] + $additions,
            'config' => $config
        ]);
        $this->writeJson('composer.lock', $this->createLock(array_merge([
            $this->createPackage('acme/core', '1.0.0'),
            $this->createPackage('acme/dropped', '1.0.0'),
        ], $addedPackages)));
        $this->writeJson('vendor/baserproject/baser-core/composer.json', ['require' => ['acme/dropped' => '1.0.0']]);
        $sets = [];
        foreach(['8.1' => '1.1.0', '8.2' => '1.2.0'] as $php => $version) {
            $sets[$php] = [
                'json' => ['require' => ['acme/core' => $version], 'config' => ['platform' => ['php' => $php]]],
                'lock' => $this->createLock([$this->createPackage('acme/core', $version)])
            ];
        }
        $this->writeJson('9.9.9.json', ['version' => '9.9.9', 'sets' => $sets]);
        BcComposer::setup('', $this->dir);
    }

    /**
     * test update
     * @dataProvider updateDataProvider
     */
    public function testUpdate(string $php, string $expected)
    {
        $this->setUpSite(['acme/added' => '^2.0'], [
            $this->createPackage('acme/added', '2.0.0', ['acme/child' => '^1.0']),
            $this->createPackage('acme/child', '1.0.0')
        ]);
        $this->assertTrue(BcReleaseLock::update('9.9.9', $php));
        // 独自に追加されたパッケージと依存は、いまのバージョンのまま残る
        $this->assertEquals(
            ['acme/added' => '2.0.0', 'acme/child' => '1.0.0', 'acme/core' => $expected],
            $this->installedVersions()
        );
        $json = json_decode(file_get_contents($this->dir . 'composer.json'), true);
        $this->assertEquals(['acme/core' => $expected, 'acme/added' => '^2.0'], $json['require']);
    }

    public static function updateDataProvider(): array
    {
        return [
            'PHP 8.1' => ['8.1.34', '1.1.0'],
            'PHP 8.2' => ['8.2.0', '1.2.0'],
            'PHP 8.5' => ['8.5.12', '1.2.0'],
        ];
    }

    /**
     * test update 一覧を利用できない場合は、composer.json / composer.lock を変更しない
     */
    public function testUpdateFallback()
    {
        // 独自に追加されたパッケージが、更新後のコアと両立しない
        $this->setUpSite(['acme/added' => '^2.0'], [
            $this->createPackage('acme/added', '2.0.0', ['acme/core' => '1.0.0'])
        ]);
        $json = file_get_contents($this->dir . 'composer.json');
        $lock = file_get_contents($this->dir . 'composer.lock');
        $this->assertFalse(BcReleaseLock::update('9.9.9'));
        $this->assertSame($json, file_get_contents($this->dir . 'composer.json'));
        $this->assertSame($lock, file_get_contents($this->dir . 'composer.lock'));

        // 一覧がない
        $this->assertFalse(BcReleaseLock::update('9.9.8'));
    }

    /**
     * test update 更新先がサイトの PHP に対応していない場合
     */
    public function testUpdateUnsupportedPhp()
    {
        $this->setUpSite();
        $this->expectException(BcException::class);
        $this->expectExceptionMessage('PHP 8.0.30 に対応していません');
        BcReleaseLock::update('9.9.9', '8.0.30');
    }

    /**
     * test fetch
     */
    public function testFetch()
    {
        $set = ['json' => ['require' => ['a/b' => '1']], 'lock' => ['packages' => [['name' => 'a/b']]]];
        $this->writeJson('9.9.9.json', ['version' => '9.9.9', 'sets' => ['8.1' => $set]]);
        $this->assertEquals(['8.1' => $set], BcReleaseLock::fetch('9.9.9')['sets']);

        // ファイルがない
        $this->assertNull(BcReleaseLock::fetch('9.9.8'));
        // バージョンの形式が不正
        $this->assertNull(BcReleaseLock::fetch('../9.9.9'));
        // バージョンが一致しない
        $this->writeJson('9.9.7.json', ['version' => '9.9.9', 'sets' => ['8.1' => $set]]);
        $this->assertNull(BcReleaseLock::fetch('9.9.7'));
        // 内容が不足している
        $this->writeJson('9.9.6.json', ['version' => '9.9.6', 'sets' => ['8.1' => ['json' => []]]]);
        $this->assertNull(BcReleaseLock::fetch('9.9.6'));
        // JSON でない
        file_put_contents($this->dir . '9.9.5.json', '<html>');
        $this->assertNull(BcReleaseLock::fetch('9.9.5'));
        // 接続できない
        Configure::write('BcApp.coreReleaseLockUrl', 'http://127.0.0.1:1/{version}.json');
        $this->assertNull(BcReleaseLock::fetch('9.9.9'));
    }

    /**
     * test selectSet
     * @dataProvider selectSetDataProvider
     */
    public function testSelectSet(string $php, ?array $expected)
    {
        $sets = ['8.1' => ['a'], '8.10' => ['c'], '8.2' => ['b']];
        $this->assertSame($expected, BcReleaseLock::selectSet($sets, $php));
    }

    public static function selectSetDataProvider(): array
    {
        return [
            ['8.0.30', null],
            ['8.1.0', ['a']],
            ['8.1.34', ['a']],
            ['8.2.0', ['b']],
            ['8.5.12', ['b']],
            ['8.10.1', ['c']],
        ];
    }

    /**
     * test getAdditions
     */
    public function testGetAdditions()
    {
        $this->writeJson('vendor/baserproject/baser-core/composer.json', [
            'require' => ['acme/old' => '1'], 'require-dev' => ['acme/old-dev' => '1']
        ]);
        $this->assertEquals(
            ['require' => ['acme/added' => '1'], 'require-dev' => ['acme/added-dev' => '1']],
            BcReleaseLock::getAdditions(
                [
                    'require' => ['php' => '>=8.1', 'ext-intl' => '*', 'acme/core' => '1', 'acme/old' => '1', 'acme/added' => '1'],
                    'require-dev' => ['acme/old-dev' => '1', 'acme/added-dev' => '1']
                ],
                ['require' => ['acme/core' => '2']],
                $this->dir . 'vendor' . DS . 'baserproject' . DS
            )
        );
    }

    /**
     * test mergeJson
     */
    public function testMergeJson()
    {
        $result = BcReleaseLock::mergeJson(
            [
                'require' => ['acme/core' => '1', 'acme/added' => '1'], 'require-dev' => ['acme/old-dev' => '1'],
                'repositories' => ['custom'], 'config' => ['sort-packages' => true, 'platform' => ['php' => '8.1', 'ext-intl' => '1']]
            ],
            ['require' => ['acme/core' => '2'], 'config' => ['platform' => ['php' => '8.2']], 'repositories' => ['release']],
            ['require' => ['acme/added' => '1'], 'require-dev' => []]
        );
        $this->assertEquals([
            'require' => ['acme/core' => '2', 'acme/added' => '1'],
            'repositories' => ['custom'],
            'config' => ['sort-packages' => true, 'platform' => ['php' => '8.2', 'ext-intl' => '1']]
        ], $result);
    }

    /**
     * test mergeLock
     */
    public function testMergeLock()
    {
        $package = fn($name, $version, $require = []) => ['name' => $name, 'version' => $version, 'require' => $require];
        $result = BcReleaseLock::mergeLock(
            [
                'packages' => [
                    $package('acme/core', '1'),
                    $package('acme/dropped', '1'),
                    $package('acme/added', '1', ['php' => '*', 'acme/core' => '*', 'acme/child' => '*']),
                    $package('acme/child', '1', ['acme/added' => '*']),
                ],
                'packages-dev' => [$package('acme/added-dev', '1')],
                'stability-flags' => ['acme/added' => 20, 'acme/dropped' => 20]
            ],
            ['packages' => [$package('acme/core', '2')], 'packages-dev' => [], 'stability-flags' => []],
            ['Acme/Added', 'acme/added-dev']
        );
        $this->assertEquals(
            ['acme/core' => '2', 'acme/added' => '1', 'acme/child' => '1'],
            array_column($result['packages'], 'version', 'name')
        );
        $this->assertEquals(['acme/added-dev'], array_column($result['packages-dev'], 'name'));
        $this->assertEquals(['acme/added' => 20], $result['stability-flags']);
    }

    /**
     * test create
     */
    public function testCreate()
    {
        $this->setUpSite();
        $package = $this->createPackage('acme/core', '1.0.0');
        $this->writeJson('composer.json', [
            'repositories' => [['type' => 'path', 'url' => $package['dist']['url']], ['packagist.org' => false]],
            'require' => ['acme/core' => '1.0.0'],
            'config' => ['platform' => ['php' => '8.1']]
        ]);
        $json = file_get_contents($this->dir . 'composer.json');
        $lock = file_get_contents($this->dir . 'composer.lock');

        $path = BcReleaseLock::create('9.9.9', $this->dir);

        $this->assertSame(TMP . 'basercms-9.9.9-lock.json', $path);
        $release = json_decode(file_get_contents($path), true);
        $this->assertSame('9.9.9', $release['version']);
        $this->assertEquals(Configure::read('BcApp.coreReleaseLockPhpVersions'), array_keys($release['sets']));
        // 配布パッケージと同じ PHP 向けは、配布パッケージの内容をそのまま使う
        $this->assertEquals(json_decode($lock, true), $release['sets']['8.1']['lock']);
        $this->assertSame('8.2', $release['sets']['8.2']['json']['config']['platform']['php']);
        $this->assertSame('8.2', $release['sets']['8.2']['lock']['platform-overrides']['php']);
        // 配布パッケージの内容は変わらない
        $this->assertSame($json, file_get_contents($this->dir . 'composer.json'));
        $this->assertSame($lock, file_get_contents($this->dir . 'composer.lock'));

        // 作成できない場合
        $this->writeJson('composer.json', [
            'repositories' => [['packagist.org' => false]],
            'require' => ['acme/core' => '5.0.0'],
            'config' => ['platform' => ['php' => '8.1']]
        ]);
        $this->expectException(BcException::class);
        BcReleaseLock::create('9.9.9', $this->dir);
    }

}
