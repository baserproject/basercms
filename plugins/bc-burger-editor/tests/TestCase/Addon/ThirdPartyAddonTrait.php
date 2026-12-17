<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.4.3
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcBurgerEditor\Test\TestCase\Addon;

use Cake\Core\Configure;

/**
 * サードパーティのプラグインが提供する Addon（プラグイン直下の BurgerAddon フォルダ）を、
 * テスト用に一時フォルダへ作成して読み込むための trait
 *
 * 利用するテストクラスの tearDown で removeAddonPlugin() を呼ぶこと。
 */
trait ThirdPartyAddonTrait
{

    /**
     * テスト用プラグインの名前
     */
    private string $addonPluginName = 'BgeTestAddon';

    /**
     * テスト用プラグインを作成したフォルダ（最後に作成したもの）
     *
     * @var string|null
     */
    private ?string $addonPluginDir = null;

    /**
     * テスト用プラグインを作成したフォルダの一覧（後片付けの対象）
     *
     * @var string[]
     */
    private array $addonPluginDirs = [];

    /**
     * テスト用プラグインを一時フォルダへ作成し、Addon を提供するプラグインとして有効にする
     *
     * @param array $files プラグインのフォルダからの相対パス => ファイルの内容
     *                     （BurgerAddon フォルダの外にあるファイルも作成できる）
     * @param array $plugins あわせて読み込むプラグイン
     * @return string プラグインのフォルダ（末尾にディレクトリセパレーター）
     */
    private function createAddonPlugin(array $files, array $plugins = ['BcBurgerEditor' => ['routes' => true]]): string
    {
        $dir = TMP . 'bge_test_addon_' . uniqid() . DS;
        mkdir($dir, 0777, true);
        $this->addonPluginDir = $dir;
        $this->addonPluginDirs[] = $dir;
        foreach($files as $path => $content) {
            $file = $dir . str_replace('/', DS, $path);
            if (!is_dir(dirname($file))) {
                mkdir(dirname($file), 0777, true);
            }
            file_put_contents($file, $content);
        }
        $plugins[$this->addonPluginName] = ['path' => $dir, 'bootstrap' => false, 'routes' => false];
        $this->loadPlugins($plugins);
        Configure::write('Bge.enableAddonPlugin', [$this->addonPluginName]);
        return $dir;
    }

    /**
     * 作成したテスト用プラグインのフォルダを、すべて削除する
     *
     * @return void
     */
    private function removeAddonPlugin(): void
    {
        foreach($this->addonPluginDirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $items = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach($items as $item) {
                $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }
            rmdir($dir);
        }
        $this->addonPluginDir = null;
        $this->addonPluginDirs = [];
    }

    /**
     * 標準的なサードパーティの Addon（タイプ1つとブロック1つ）のファイル一式を返す
     *
     * @return array
     */
    private function standardAddonFiles(): array
    {
        return [
            // 外部プラグインのタイプ
            'BurgerAddon/type/my-type/version.php' => "<?php \$version = '1.2.3';",
            'BurgerAddon/type/my-type/value.php' => '<span class="my-type-value">my-type-value</span>',
            'BurgerAddon/type/my-type/input.php' => '<input type="text" name="my_type_input" class="my-type-input">',
            'BurgerAddon/type/my-type/init.php' => '<script>/* my-type-init */</script>',
            // 外部プラグインのブロック（panel.svg）
            'BurgerAddon/block/my-block/index.php' => "<?php \$this->BurgerEditor->type('my-type') ?>",
            'BurgerAddon/block/my-block/panel.svg' => '<svg xmlns="http://www.w3.org/2000/svg" id="my-block-svg"></svg>',
            // 外部プラグインのカテゴリ
            'BurgerAddon/block/category.php' => "<?php \$bgCategory = ['外部カテゴリ' => ['my-block' => '外部ブロック']];",
        ];
    }

}
