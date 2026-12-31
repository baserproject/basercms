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

namespace BcThemeFile\Service;

use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;
use BaserCore\Annotation\UnitTest;
use BaserCore\Error\BcException;
use BaserCore\Error\BcFormFailedException;
use BaserCore\Utility\BcContainerTrait;
use BaserCore\Utility\BcFolder;
use BaserCore\Utility\BcUtil;
use BcThemeFile\Form\ThemeFolderForm;
use BcThemeFile\Model\Entity\ThemeFolder;
use Cake\Core\Plugin;
use Cake\Utility\Inflector;

/**
 * ThemeFoldersService
 */
class ThemeFoldersService extends BcThemeFileService implements ThemeFoldersServiceInterface
{

    /**
     * Trait
     */
    use BcContainerTrait;

    /**
     * テーマフォルダの初期データを取得する
     *
     * @param string $file
     * @return ThemeFolder
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getNew(string $file)
    {
        return new ThemeFolder([
            'fullpath' => $file,
            'type' => 'folder',
        ], ['new' => true]);
    }

    /**
     * 単一データ取得
     * @param string $file
     * @return ThemeFolder
     * @checked
     * @noTodo
     * @unitTest
     */
    public function get(string $file)
    {
        // パストラバーサル対策(GHSA-rqr8-gmx5-xvrr): 読み出しでも境界を検証する
        $this->assertWithinPluginsDir($file);
        return new ThemeFolder([
            'fullpath' => $file,
            'type' => 'folder'
        ]);
    }

    /**
     * 一覧データ取得
     *
     * @param array $params
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getIndex(array $params)
    {
        $excludeFolderList = ['_notes'];
        $excludeFileList = [];
        if ($params['type'] === 'etc') {
            // レイアウト／エレメント以外のその他テンプレート
            $excludeFolderList = [];
            $excludeFileList = [
                'screenshot.png',
                'VERSION.txt',
                'config.php',
                'AppView.php',
                'BcAppView.php'
            ];
            if (!$params['path']) {
                $excludeFolderList = [
                    'layout',
                    'element',
                    'email',
                    'Helper',
                    'plugin',
                    'img',
                    'css',
                    'js',
                    '_notes'
                ];
            }
        }
        $folder = new BcFolder($params['fullpath']);
        $themeFiles = [];
        $folders = [];
        foreach($folder->getFolders() as $file) {
            if (str_starts_with($file, '.')) continue;
            if (in_array($file, $excludeFolderList)) continue;
            $folders[] = $this->get($params['fullpath'] . $file);
        }
        $themeFilesService = $this->getService(ThemeFilesServiceInterface::class);
        foreach($folder->getFiles() as $file) {
            if (str_starts_with($file, '.')) continue;
            if (in_array($file, $excludeFileList)) continue;
            $themeFiles[] = $themeFilesService->get($params['fullpath'] . $file);
        }
        $themeFiles = array_merge($folders, $themeFiles);
        return $themeFiles;
    }

    /**
     * 作成
     *
     * @param array $postData
     * @return ThemeFolderForm
     * @checked
     * @noTodo
     * @unitTest
     */
    public function create(array $postData)
    {
        // パストラバーサル対策(GHSA-2pj4-v76f-wjvx): テーマディレクトリ外へのフォルダ作成を防ぐ
        $this->assertWithinThemeDir((string)($postData['fullpath'] ?? ''));
        $postData['mode'] = 'create';
        $form = new ThemeFolderForm();
        if ($form->validate($postData)) {
            if ($form->execute($postData)) {
                $form->set('fullpath', $postData['fullpath'] . DS . $postData['name']);
                return $form;
            } else {
                throw new BcException(__d('baser_core', 'フォルダの作成に失敗しました。書き込み権限に問題がある可能性があります。'));
            }
        } else {
            throw new BcFormFailedException($form, __d('baser_core', 'フォルダの作成に失敗しました。'));
        }
    }

    /**
     * 編集
     *
     * @param array $postData
     * @return ThemeFolderForm
     * @checked
     * @noTodo
     * @unitTest
     */
    public function update(array $postData)
    {
        // パストラバーサル対策(GHSA-2pj4-v76f-wjvx): テーマディレクトリ外へのフォルダ操作を防ぐ
        $this->assertWithinThemeDir((string)($postData['fullpath'] ?? ''));
        $postData['mode'] = 'update';
        $form = new ThemeFolderForm();
        if ($form->validate($postData)) {
            if ($form->execute($postData)) {
                $form->set('fullpath', dirname($postData['fullpath']) . DS . $postData['name']);
                return $form;
            } else {
                throw new BcException(__d('baser_core', 'フォルダのリネームに失敗しました。書き込み権限に問題がある可能性があります。'));
            }
        } else {
            throw new BcFormFailedException($form, __d('baser_core', 'フォルダのリネームに失敗しました。'));
        }
    }

    /**
     * 削除
     *
     * @param string $fullpath
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function delete(string $fullpath)
    {
        // パストラバーサル対策(GHSA-2pj4-v76f-wjvx): テーマディレクトリ外のフォルダ削除を防ぐ
        $this->assertWithinThemeDir($fullpath);
        if (is_dir($fullpath)) {
            $folder = new BcFolder($fullpath);
            return $folder->delete();
        } else {
            return false;
        }
    }

    /**
     * コピー
     *
     * @param string $fullpath
     * @return ThemeFolder|false
     * @checked
     * @noTodo
     * @unitTest
     */
    public function copy(string $fullpath)
    {
        // パストラバーサル対策(GHSA-2pj4-v76f-wjvx): コピー元がテーマディレクトリ配下であることを検証
        $this->assertWithinThemeDir($fullpath);
        $fullpath = preg_replace('/\/$/is', '', $fullpath);
        $newPath = $fullpath . '_copy';
        while(true) {
            if (!is_dir($newPath)) {
                $newEntity = $this->get($newPath);
                break;
            }
            $newPath .= '_copy';
        }
        $folder = new BcFolder($fullpath);
        $result = $folder->copy($newPath);
        $folder = null;
        if ($result) {
            return $newEntity;
        } else {
            return false;
        }
    }

    /**
     * 一括処理
     *
     * @param string $method
     * @param array $paths
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function batch(string $method, array $paths): bool
    {
        if (!$paths) return true;
        $themeFilesService = $this->getService(ThemeFilesServiceInterface::class);
        foreach($paths as $path) {
            if(is_dir($path)) {
                $service = $this;
            } else {
                $service = $themeFilesService;
            }
            if (!$service->$method($path)) {
                throw new BcException(__d('baser_core', 'エラーが発生しました。書き込み権限に問題がある可能性があります。'));
            }
        }
        return true;
    }

    /**
     * 複数のフルパスからフォルダ名、ファイル名を取得する
     *
     * @param array $paths
     * @return array|bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getNamesByFullpath(array $paths)
    {
        if (!$paths) return true;
        $themeFilesService = $this->getService(ThemeFilesServiceInterface::class);
        $names = [];
        foreach($paths as $path) {
            if(is_dir($path)) {
                $service = $this;
            } else {
                $service = $themeFilesService;
            }
            $entity = $service->get($path);
            $names[] = $entity->name;
        }
        return $names;
    }

    /**
     * 現在のテーマにフォルダをコピー
     *
     * @param array $params
     * @return array|false|string|string[]
     * @checked
     * @noTodo
     * @unitTest
     */
    public function copyToTheme(array $params)
    {
        $theme = BcUtil::getCurrentTheme();
        // コピー先は、テーマファイル管理の編集画面が開く場所（ThemeFilesService::copyToTheme() と同じ）にする
        $isPlugin = !empty($params['plugin']) && $params['plugin'] !== 'BaserCore';
        if (in_array($params['type'], ['css', 'js', 'img'])) {
            $themePath = Plugin::path($theme) . 'webroot' . DS;
            if ($isPlugin) $themePath .= Inflector::underscore($params['plugin']) . DS;
        } else {
            $themePath = Plugin::templatePath($theme);
            if ($isPlugin) $themePath .= 'plugin' . DS . $params['plugin'] . DS;
        }
        if ($params['type'] !== 'etc') $themePath .= $params['type'] . DS;
        if ($params['path']) $themePath .= $params['path'] . DS;
        // パストラバーサル対策(GHSA-2pj4-v76f-wjvx / GHSA-f6p8-29pq-8m9h):
        // コピー先 $themePath は $params['type'] / $params['path'] から組み立てられ getFullpath() を
        // 通らないため、コピー先がカレントテーマのディレクトリ配下であることを sink で必ず検証する。
        $this->assertWithinThemeDir($themePath, $theme);
        // コピー元 $params['fullpath'] も、コピー元のテーマ／プラグインの当該タイプのディレクトリ配下で
        // あることを検証する
        $this->assertWithinSourceDir($params);
        (new BcFolder(dirname($themePath)))->create();
        $folder = new BcFolder($params['fullpath']);
        if ($folder->copy($themePath)) {
            return str_replace(ROOT, '', $themePath);
        } else {
            return false;
        }
    }

    /**
     * フォームフォルダを取得する
     *
     * @param array $data
     * @return ThemeFolderForm
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getForm(array $data)
    {
        return (new ThemeFolderForm())->setData($data);
    }
}
