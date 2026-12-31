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

namespace BcBurgerEditor\Test\TestCase;

use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BcBurgerEditor\BcBurgerEditorPlugin;
use Cake\Core\Plugin;
use Cake\Database\Driver\Mysql;
use Cake\Datasource\ConnectionManager;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * BcBurgerEditorPluginTest
 */
class BcBurgerEditorPluginTest extends BcTestCase
{

    use ScenarioAwareTrait;

    /**
     * @var BcBurgerEditorPlugin
     */
    private $BcBurgerEditorPlugin;

    /**
     * テスト前の保存先にあったサンプルファイルの内容（無かった場合は null）
     *
     * @var array
     */
    private $backups = [];

    /**
     * 保存先のフォルダ
     *
     * @var string
     */
    private $savePath;

    /**
     * setUp
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->loadFixtureScenario(InitAppScenario::class);
        // init() は、BcBlog が有効な場合だけブログ記事のカラムも変更するため、あわせて読み込む
        $this->loadPlugins(['BcBurgerEditor' => ['routes' => true], 'BcBlog']);
        $this->BcBurgerEditorPlugin = new BcBurgerEditorPlugin(['name' => 'BcBurgerEditor', 'path' => Plugin::path('BcBurgerEditor')]);
        $this->savePath = WWW_ROOT . 'files' . DS . 'bgeditor' . DS;
    }

    /**
     * tearDown
     *
     * 保存先に元からあったファイルは元に戻し、テストが作成したファイルは削除する
     */
    public function tearDown(): void
    {
        foreach($this->backups as $path => $content) {
            if ($content === null) {
                if (file_exists($path)) unlink($path);
            } else {
                file_put_contents($path, $content);
            }
        }
        $this->backups = [];
        unset($this->BcBurgerEditorPlugin);
        parent::tearDown();
    }

    /**
     * 保存先のファイルを退避する
     *
     * @param string $name ファイル名
     * @return string ファイルのパス
     */
    private function backup(string $name): string
    {
        $path = $this->savePath . $name;
        $this->backups[$path] = file_exists($path) ? file_get_contents($path) : null;
        return $path;
    }

    /**
     * test init
     *
     * サンプルのファイルが保存先に無い場合は、プラグインのファイルをコピーする
     */
    public function test_init_copiesSampleFiles()
    {
        $samples = ['bg-sample.png', 'bg-noimage.gif', 'bg-sample.pdf'];
        foreach($samples as $name) {
            $path = $this->backup($name);
            if (file_exists($path)) unlink($path);
        }

        $this->BcBurgerEditorPlugin->init();

        foreach($samples as $name) {
            $this->assertFileEquals(Plugin::path('BcBurgerEditor') . 'webroot' . DS . 'img' . DS . $name, $this->savePath . $name);
        }
    }

    /**
     * test init
     *
     * 保存先のフォルダと、アップロードしたファイルを保護する .htaccess が用意される
     */
    public function test_init_preparesDirectories()
    {
        $this->backup('other' . DS . '.htaccess');
        $this->backup('img' . DS . '.htaccess');
        foreach(['other', 'img'] as $dir) {
            $htaccess = $this->savePath . $dir . DS . '.htaccess';
            if (file_exists($htaccess)) unlink($htaccess);
        }

        $this->BcBurgerEditorPlugin->init();

        $this->assertDirectoryExists($this->savePath . 'img');
        $this->assertDirectoryExists($this->savePath . 'other');
        $this->assertFileExists($this->savePath . 'other' . DS . '.htaccess');
        $this->assertFileExists($this->savePath . 'img' . DS . '.htaccess');
    }

    /**
     * test init
     *
     * エディタが BurgerEditor に設定される
     */
    public function test_init_setsEditor()
    {
        $this->getTableLocator()->get('BaserCore.SiteConfigs')->saveKeyValue(['editor' => 'BaserCore.Ckeditor5']);

        $this->BcBurgerEditorPlugin->init();

        $this->assertSame('BcBurgerEditor.BurgerEditor', $this->getTableLocator()->get('BaserCore.SiteConfigs')->getKeyValue()['editor']);
    }

    /**
     * test init
     *
     * MySQL では、固定ページとブログ記事の本文のカラムが longtext になる
     *
     * 既に longtext の場合は何もしないため、実行前に text へ戻してから確認する
     */
    public function test_init_longtextColumns()
    {
        $db = ConnectionManager::get('default');
        if ($db->config()['driver'] !== Mysql::class) {
            $this->markTestSkipped('MySQL のみが対象です');
        }
        $targets = [
            'BaserCore.Pages' => ['contents', 'draft'],
            'BcBlog.BlogPosts' => ['detail', 'detail_draft'],
        ];
        // スキーマのキャッシュを経由せず、DB から直接カラムの型を取得する
        $dataType = function(string $alias, string $column) use ($db): string {
            $table = $this->getTableLocator()->get($alias)->getTable();
            return strtolower((string)$db->execute(
                'SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$table, $column]
            )->fetchColumn(0));
        };
        foreach($targets as $alias => $columns) {
            $table = $this->getTableLocator()->get($alias)->getTable();
            foreach($columns as $column) {
                $db->execute("ALTER TABLE {$table} MODIFY {$column} text");
                $this->assertSame('text', $dataType($alias, $column), "{$alias}.{$column} の準備");
            }
        }

        $this->BcBurgerEditorPlugin->init();

        foreach($targets as $alias => $columns) {
            foreach($columns as $column) {
                $this->assertSame('longtext', $dataType($alias, $column), "{$alias}.{$column}");
            }
        }
    }

}
