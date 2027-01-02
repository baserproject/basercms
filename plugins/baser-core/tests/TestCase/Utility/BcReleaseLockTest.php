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
use Composer\Semver\Semver;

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
        Configure::write('BcApp.coreReleaseFileUrl', $this->dir . '{version}' . DS . '{file}');
    }

    /**
     * tear down
     */
    public function tearDown(): void
    {
        (new BcFolder($this->dir))->delete();
        // static で保持される対象ディレクトリと環境変数を元に戻す
        BcComposer::setup();
        parent::tearDown();
    }

    /**
     * ローカルのパッケージを作成し、composer.lock に書く内容を返す
     */
    private function createPackage(string $name, string $version, array $require = [], array $extra = []): array
    {
        $path = $this->dir . 'packages' . DS . str_replace('/', '-', $name) . '-' . $version;
        (new BcFolder($path))->create();
        $data = ['name' => $name, 'version' => $version] + ($require ? ['require' => $require] : []) + $extra;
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
     * サイトと、更新先のタグのファイルを用意する
     *
     * 更新先の baser-core は acme/lib の ^1.0 を必要とする。acme/lib は 1.9.0 まであるが、
     * タグの composer.lock は 1.1.0（PHP 8.2 以上向けは 1.2.0）としている
     */
    private function setUpSite(array $additions = [], array $addedPackages = [], string $libConstraint = '^1.0'): void
    {
        $this->createPackage('baserproject/baser-core', '9.9.9', ['acme/lib' => $libConstraint]);
        $this->createPackage('acme/lib', '1.9.0');
        $this->createPackage('acme/added', '2.9.0');
        $this->writeJson('composer.json', [
            'repositories' => [['type' => 'path', 'url' => $this->dir . 'packages/*', 'options' => ['symlink' => false]], ['packagist.org' => false]],
            'require' => ['baserproject/baser-core' => '1.0.0', 'acme/dropped' => '1.0.0'] + $additions,
            'config' => ['platform' => ['php' => '8.1']]
        ]);
        $this->writeJson('composer.lock', $this->createLock(array_merge([
            $this->createPackage('baserproject/baser-core', '1.0.0'),
            $this->createPackage('acme/dropped', '1.0.0'),
            $this->createPackage('acme/lib', '1.0.0'),
        ], $addedPackages)));
        $this->writeJson('vendor/baserproject/baser-core/composer.json', ['require' => ['acme/dropped' => '1.0.0']]);

        (new BcFolder($this->dir . '9.9.9'))->create();
        $this->writeJson('9.9.9/composer.json', [
            'require' => ['php' => '>=8.1', 'acme/lib' => '^1.0'],
            'require-dev' => ['acme/dev' => '1.0.0'],
            'config' => ['platform' => ['php' => '8.1']],
            'replace' => ['baserproject/baser-core' => '9.9.9']
        ]);
        $this->writeJson('9.9.9/composer.lock', ['packages-dev' => [$this->createPackage('acme/dev', '1.0.0')]]
            + $this->createLock([$this->createPackage('acme/lib', '1.1.0')]));
        $this->writeJson('9.9.9/' . BcReleaseLock::LOCK_PHP82, $this->createLock([$this->createPackage('acme/lib', '1.2.0')]));
        BcComposer::setup('', $this->dir);
    }

    /**
     * test update
     * @dataProvider updateDataProvider
     */
    public function testUpdate(string $php, string $expectedLib, string $expectedPlatform)
    {
        $this->setUpSite(['acme/added' => '^2.0'], [
            $this->createPackage('acme/added', '2.0.0', ['acme/child' => '^1.0', 'acme/virtual' => '^1.0']),
            $this->createPackage('acme/child', '1.0.0'),
            $this->createPackage('acme/provider', '1.0.0', [], ['provide' => ['acme/virtual' => '1.0.0']])
        ]);
        $export = BcComposer::$export;
        $this->assertTrue(BcReleaseLock::update('9.9.9', $php));
        // タグの composer.lock のバージョンに固定し、独自に追加されたパッケージと依存は、いまのバージョンのまま残す
        $this->assertEquals([
            'acme/added' => '2.0.0', 'acme/child' => '1.0.0', 'acme/provider' => '1.0.0',
            'acme/lib' => $expectedLib, 'baserproject/baser-core' => '9.9.9'
        ], $this->installedVersions());
        $json = json_decode(file_get_contents($this->dir . 'composer.json'), true);
        $this->assertEquals(['php' => '>=8.1', 'baserproject/baser-core' => '9.9.9', 'acme/added' => '^2.0'], $json['require']);
        $this->assertSame($expectedPlatform, $json['config']['platform']['php']);
        // composer.lock が composer.json と一致している
        $this->assertSame(0, BcComposer::execCommand('validate --no-check-publish --no-check-all')['code']);
        // ブロックの解除が残らない
        $this->assertSame($export, BcComposer::$export);
    }

    public static function updateDataProvider(): array
    {
        return [
            'PHP 8.1' => ['8.1.34', '1.1.0', '8.1'],
            'PHP 8.2' => ['8.2.0', '1.2.0', '8.2'],
            'PHP 8.5' => ['8.5.12', '1.2.0', '8.2'],
        ];
    }

    /**
     * test update 引き継げないパッケージだけを選び直す
     */
    public function testUpdateResolveAdditions()
    {
        $this->setUpSite(['acme/added' => '^2.0', 'acme/keep' => '^1.0'], [
            // 更新後のコアと両立しない
            $this->createPackage('acme/added', '2.0.0', ['baserproject/baser-core' => '1.0.0']),
            $this->createPackage('acme/keep', '1.0.0')
        ]);
        $this->createPackage('acme/keep', '1.9.0');
        $this->assertTrue(BcReleaseLock::update('9.9.9', '8.1.34'));
        $this->assertEquals([
            'acme/added' => '2.9.0', 'acme/keep' => '1.0.0', 'acme/lib' => '1.1.0', 'baserproject/baser-core' => '9.9.9'
        ], $this->installedVersions());
    }

    /**
     * test update タグの composer.lock を利用できない場合は、composer.json / composer.lock を変更しない
     */
    public function testUpdateFallback()
    {
        $assertUnchanged = function(string $version, string $php) {
            $json = file_get_contents($this->dir . 'composer.json');
            $lock = file_get_contents($this->dir . 'composer.lock');
            $this->assertFalse(BcReleaseLock::update($version, $php));
            $this->assertSame($json, file_get_contents($this->dir . 'composer.json'));
            $this->assertSame($lock, file_get_contents($this->dir . 'composer.lock'));
        };

        // 独自に追加されたパッケージに、更新後のコアと両立するバージョンがない
        $this->setUpSite(['acme/added' => '2.0.0'], [
            $this->createPackage('acme/added', '2.0.0', ['baserproject/baser-core' => '1.0.0'])
        ]);
        $assertUnchanged('9.9.9', '8.1.34');

        // composer.lock の更新を忘れ、コアが必要とするバージョンと合わない
        $this->setUpSite([], [], '^1.5');
        $assertUnchanged('9.9.9', '8.1.34');

        // PHP 8.2 以上向けの composer.lock がない
        $this->setUpSite();
        unlink($this->dir . '9.9.9' . DS . BcReleaseLock::LOCK_PHP82);
        $assertUnchanged('9.9.9', '8.2.0');

        // タグがない
        $assertUnchanged('9.9.8', '8.1.34');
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
        $this->setUpSite();
        $lib = fn($release) => $release['lock']['packages'][0]['version'];

        $release = BcReleaseLock::fetch('9.9.9', '8.1.34');
        $this->assertSame('1.1.0', $lib($release));
        $this->assertSame('8.1', $release['json']['config']['platform']['php']);
        $this->assertSame([], $release['lock']['packages-dev']);

        $release = BcReleaseLock::fetch('9.9.9', '8.10.0');
        $this->assertSame('1.2.0', $lib($release));
        $this->assertSame('8.2', $release['json']['config']['platform']['php']);

        // composer.lock 自体が PHP 8.2 以上向けの場合
        $this->writeJson('9.9.9/composer.json', ['require' => ['php' => '>=8.2'], 'config' => ['platform' => ['php' => '8.2']]]);
        $this->assertSame('1.1.0', $lib(BcReleaseLock::fetch('9.9.9', '8.5.12')));

        // バージョンの形式が不正
        $this->assertNull(BcReleaseLock::fetch('../9.9.9'));
        // JSON でない
        file_put_contents($this->dir . '9.9.9/composer.lock', '<html>');
        $this->assertNull(BcReleaseLock::fetch('9.9.9', '8.5.12'));
        // 接続できない
        Configure::write('BcApp.coreReleaseFileUrl', 'http://127.0.0.1:1/{version}/{file}');
        $this->assertNull(BcReleaseLock::fetch('9.9.9'));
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
                'require' => ['baserproject/baser-core' => '1', 'acme/added' => '1'], 'require-dev' => ['acme/old-dev' => '1'],
                'repositories' => ['custom'], 'config' => ['sort-packages' => true, 'platform' => ['php' => '8.1', 'ext-intl' => '1']]
            ],
            ['require' => ['php' => '>=8.2', 'acme/lib' => '2'], 'config' => ['platform' => ['php' => '8.2']], 'repositories' => ['release']],
            '2',
            ['require' => ['acme/added' => '1'], 'require-dev' => []]
        );
        $this->assertEquals([
            'require' => ['php' => '>=8.2', 'baserproject/baser-core' => '2', 'acme/added' => '1'],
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
     * test updateFiles
     */
    public function testUpdateFiles()
    {
        $this->createPackage('acme/lib', '1.0.0');
        $this->createPackage('acme/dev', '1.0.0');
        $json = [
            'repositories' => [['type' => 'path', 'url' => $this->dir . 'packages/*'], ['packagist.org' => false]],
            'require' => ['acme/lib' => '^1.0'], 'require-dev' => ['acme/dev' => '^1.0'],
            'config' => ['platform' => ['php' => '8.1']]
        ];
        $this->writeJson('composer.json', $json);
        $read = fn($file) => json_decode(file_get_contents($this->dir . $file), true);

        BcReleaseLock::updateFiles($this->dir);

        $this->assertSame('8.1', $read('composer.lock')['platform-overrides']['php']);
        $this->assertCount(1, $read('composer.lock')['packages-dev']);
        $this->assertSame('8.2', $read(BcReleaseLock::LOCK_PHP82)['platform-overrides']['php']);
        $this->assertSame(['acme/lib'], array_column($read(BcReleaseLock::LOCK_PHP82)['packages'], 'name'));
        $this->assertSame([], $read(BcReleaseLock::LOCK_PHP82)['packages-dev']);
        $this->assertEquals($json, $read('composer.json'));

        // 更新できない場合は変更しない
        $lock = file_get_contents($this->dir . 'composer.lock');
        $this->writeJson('composer.json', ['require' => ['acme/lib' => '^5.0']] + $json);
        try {
            BcReleaseLock::updateFiles($this->dir);
            $this->fail();
        } catch (BcException) {
            $this->assertSame($lock, file_get_contents($this->dir . 'composer.lock'));
        }
    }

    /**
     * 開発レポジトリの composer.lock が、アップデートの土台として使えることを確認する
     *
     * 失敗した場合は `bin/cake update_lock` を実行する
     */
    public function testRepositoryLock()
    {
        $json = json_decode(file_get_contents(ROOT . DS . 'composer.json'), true);
        $requires = [];
        foreach(glob(ROOT . DS . 'plugins' . DS . '*' . DS . 'composer.json') as $path) {
            $plugin = json_decode(file_get_contents($path), true);
            foreach($plugin['require'] ?? [] as $name => $constraint) {
                if (!str_contains($name, '/') || str_starts_with($name, 'baserproject/')) continue;
                $requires[$name][basename(dirname($path))] = $constraint;
            }
        }
        // ルートにしかないパッケージは、アップデートしたサイトに入らない
        $root = array_filter($json['require'], fn($name) => str_contains($name, '/'), ARRAY_FILTER_USE_KEY);
        $this->assertSame([], array_keys(array_diff_key($root, $requires)), 'ルートの composer.json のパッケージを、必要とするプラグインの composer.json にも追加してください。');

        foreach(['composer.lock', BcReleaseLock::LOCK_PHP82] as $file) {
            $versions = array_column(json_decode(file_get_contents(ROOT . DS . $file), true)['packages'], 'version', 'name');
            foreach($requires as $name => $constraints) {
                $this->assertArrayHasKey($name, $versions, "{$file} に {$name} がありません。bin/cake update_lock を実行してください。");
                foreach($constraints as $plugin => $constraint) {
                    $this->assertTrue(
                        Semver::satisfies($versions[$name], $constraint),
                        "{$file} の {$name} {$versions[$name]} が、{$plugin} の {$constraint} と合いません。bin/cake update_lock を実行してください。"
                    );
                }
            }
        }
    }

}
