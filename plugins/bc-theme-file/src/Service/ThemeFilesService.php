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
use BaserCore\Utility\BcFile;
use BaserCore\Utility\BcFolder;
use BaserCore\Utility\BcUtil;
use BaserCore\Vendor\Imageresizer;
use BcThemeFile\Form\ThemeFileForm;
use BcThemeFile\Model\Entity\ThemeFile;
use BcThemeFile\Utility\BcThemeFileUtil;
use Cake\Core\Plugin;
use Cake\Http\Exception\NotFoundException;
use Cake\Utility\Inflector;

/**
 * ThemeFilesService
 *
 * @property ThemeFileForm $ThemeFileForm
 */
class ThemeFilesService extends BcThemeFileService implements ThemeFilesServiceInterface
{

    /**
     * ThemeFile Form
     * @var ThemeFileForm
     */
    public ThemeFileForm $ThemeFileForm;

    /**
     * Constructor
     *
     * @checked
     * @noTodo
     * @unitTest
     */
    public function __construct()
    {
        $this->ThemeFileForm = new ThemeFileForm();
    }

    /**
     * テーマファイルの初期値を取得
     *
     * @param string $file
     * @param string $type
     * @return ThemeFile
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getNew(string $file, string $type)
    {
        return new ThemeFile([
            'fullpath' => $file,
        ], ['new' => true, 'type' => $type]);
    }

    /**
     * 単一データ取得
     *
     * @param string $file
     * @return ThemeFile
     * @checked
     * @noTodo
     * @unitTest
     */
    public function get(string $file)
    {
        // パストラバーサル対策(GHSA-rqr8-gmx5-xvrr): 読み出しでも境界を検証する
        $this->assertWithinPluginsDir($file);
        return new ThemeFile(['fullpath' => $file]);
    }

    /**
     * フォームを取得
     *
     * @param array $data
     * @return ThemeFileForm
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getForm(array $data)
    {
        return (new ThemeFileForm())->setData($data);
    }

    /**
     * テーマファイルを作成
     *
     * @param array $postData
     * @return ThemeFileForm
     * @checked
     * @noTodo
     * @unitTest
     */
    public function create(array $postData)
    {
        // パストラバーサル対策(GHSA-2pj4-v76f-wjvx):
        // Admin web 経路はリクエストの fullpath を直接書き込み先に使い getFullpath() を通らないため、
        // 実際の書き込み先がテーマディレクトリ配下であることを sink で必ず検証する。
        $this->assertWithinThemeDir((string)($postData['fullpath'] ?? ''));

        $postData['mode'] = 'create';
        $form = new ThemeFileForm();
        if ($form->validate($postData)) {
            if ($form->execute($postData)) {
                $form->set('fullpath', $postData['fullpath'] . $postData['base_name'] . '.' . $postData['ext']);
                return $form;
            } else {
                throw new BcException(__d('baser_core', 'ファイルの作成に失敗しました。書き込み権限に問題がある可能性があります。'));
            }
        } else {
            throw new BcFormFailedException($form, __d('baser_core', 'ファイルの作成に失敗しました。'));
        }
    }

    /**
     * テーマファイルを編集
     *
     * @param array $postData
     * @return ThemeFileForm
     * @checked
     * @noTodo
     * @unitTest
     */
    public function update(array $postData)
    {
        // パストラバーサル対策(GHSA-2pj4-v76f-wjvx): create() と同様、書き込み sink で
        // テーマディレクトリ配下であることを検証する。
        $this->assertWithinThemeDir((string)($postData['fullpath'] ?? ''));
        // 名前変更の行き先（ThemeFileForm::_execute の $newPath と同じ組み立て）も検査する（GHSA-q7g3-qwrc-mp89）
        if (isset($postData['base_name']) && is_string($postData['base_name']) && $postData['base_name'] !== '') {
            $newPath = dirname((string)$postData['fullpath']) . DS . rawurldecode($postData['base_name']);
            if (!empty($postData['ext'])) $newPath .= '.' . $postData['ext'];
            $this->assertWithinThemeDir($newPath);
        }

        $postData['mode'] = 'update';
        $themeFileForm = new ThemeFileForm();
        if ($themeFileForm->validate($postData)) {
            if ($themeFileForm->execute($postData)) {
                $themeFileForm->set('fullpath', dirname($postData['fullpath']) . DS . $postData['base_name'] . '.' . $postData['ext']);
                return $themeFileForm;
            } else {
                throw new BcException(__d('baser_core', '書き込み権限に問題がある可能性があります。'));
            }
        } else {
            throw new BcFormFailedException($themeFileForm, __d('baser_core', 'ファイルの保存に失敗しました。'));
        }
    }

    /**
     * テーマファイルを削除
     * @param string $fullpath
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function delete(string $fullpath)
    {
        // パストラバーサル対策(GHSA-2pj4-v76f-wjvx): テーマディレクトリ外のファイル削除を防ぐ
        $this->assertWithinThemeDir($fullpath);
        if (file_exists($fullpath)) {
            return unlink($fullpath);
        } else {
            return false;
        }
    }

    /**
     * コピー
     *
     * @param string $fullpath
     * @return ThemeFile|false
     * @checked
     * @noTodo
     * @unitTest
     */
    public function copy(string $fullpath)
    {
        // パストラバーサル対策(GHSA-2pj4-v76f-wjvx): コピー元がテーマディレクトリ配下であることを検証
        $this->assertWithinThemeDir($fullpath);
        $entity = $this->get($fullpath);
        $newPathBase = $entity->parent . $entity->base_name . '_copy';
        while(true) {
            if (!file_exists($newPathBase . '.' . $entity->ext)) {
                $newEntity = $this->get($newPathBase . '.' . $entity->ext);
                break;
            }
            $newPathBase .= '_copy';
        }
        // パストラバーサル対策(GHSA-q7g3-qwrc-mp89): コピー先も念のためテーマディレクトリ配下であることを検証（多層防御）
        $this->assertWithinThemeDir($newEntity->fullpath);
        $result = copy(rawurldecode($fullpath), $newEntity->fullpath);
        if ($result) {
            chmod($newEntity->fullpath, 0666);
            return $newEntity;
        } else {
            return false;
        }
    }

    /**
     * ファイルをアップロードする
     *
     * @param string $fullpath
     * @param array $postData
     * @checked
     * @noTodo
     * @unitTest
     */
    public function upload(string $fullpath, array $postData)
    {
        if (BcUtil::isOverPostSize()) {
            throw new BcException(__d('baser_core',
                '送信できるデータ量を超えています。合計で {0} 以内のデータを送信してください。',
                ini_get('post_max_size')
            ));
        }
        // パストラバーサル対策(GHSA-2pj4-v76f-wjvx): アップロード先がテーマディレクトリ配下であることを検証
        $this->assertWithinThemeDir($fullpath);
        $Folder = new BcFolder($fullpath);
        $Folder->create();
        // アップロードファイル名のトラバーサルも防ぐため basename で正規化し最終書き込み先も検証する
        $name = basename($postData['file']->getClientFilename());
        // 同じ名前のファイルがすでにある場合（上書き）は、参照している URL が変わらないようにそのままの名前を使う
        if (!in_array($name, scandir($fullpath), true)) {
            $name = $this->normalizeFileName($name);
        }
        $target = $fullpath . DS . $name;
        $this->assertWithinThemeDir($target);
        $postData['file']->moveTo($target);
    }

    /**
     * アップロードされたファイルの名前を Unicode の NFC にそろえる
     *
     * macOS から送られたファイル名は、濁点・半濁点が NFD（例：「ハ」＋「゜」）のまま届くことがある。
     * テンプレートや CSS から参照する名前は NFC（「パ」）で書かれることが多く、NFC と NFD を別の名前として扱う
     * Linux のサーバでは、そのままの名前で保存すると参照先が見つからない（404）。
     * intl 拡張が無い場合や、そろえられなかった場合は元の名前のまま返す
     *
     * @param string $fileName
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    protected function normalizeFileName(string $fileName): string
    {
        if ($fileName === '' || !class_exists(\Normalizer::class)) {
            return $fileName;
        }
        $normalized = \Normalizer::normalize($fileName, \Normalizer::FORM_C);
        return ($normalized === false)? $fileName : $normalized;
    }

    /**
     * 現在のテーマにファイルをコピー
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
        if ($params['type'] !== 'etc') {
            if ($params['assets']) {
                if($params['plugin'] === 'BaserCore') {
                    $themePath = Plugin::path($theme) . 'webroot' . DS . $params['type'] . DS . $params['path'];
                } else {
                    $themePath = Plugin::path($theme) . 'webroot' . DS . Inflector::underscore($params['plugin']) . DS . $params['type'] . DS . $params['path'];
                }
            } else {
                if($params['plugin'] === 'BaserCore') {
                    $themePath = Plugin::templatePath($theme) . $params['type'] . DS . $params['path'];
                } else {
                    $themePath = Plugin::templatePath($theme) . 'plugin' . DS . $params['plugin'] . DS . $params['type'] . DS . $params['path'];
                }
            }
        } else {
            if($params['plugin'] === 'BaserCore') {
                $themePath = Plugin::templatePath($theme) . $params['path'];
            } else {
                $themePath = Plugin::templatePath($theme) . 'plugin' . DS . $params['plugin'] . DS . $params['path'];
            }
        }
        // パストラバーサル対策(GHSA-2pj4-v76f-wjvx / GHSA-f6p8-29pq-8m9h):
        // コピー先 $themePath は $params['type'] / $params['path'] から組み立てられ getFullpath() を
        // 通らないため、コピー先がカレントテーマのディレクトリ配下であることを sink で必ず検証する。
        $this->assertWithinThemeDir($themePath, $theme);
        // コピー元 $params['fullpath'] も、コピー元のテーマ／プラグインの当該タイプのディレクトリ配下で
        // あることを検証する（Admin web 経路の parseArgs でも検証するが、Service 単体でも守る）。
        $this->assertWithinSourceDir($params);
        $folder = new BcFolder(dirname($themePath));
        $folder->create();
        if (file_exists($params['fullpath']) && copy($params['fullpath'], $themePath)) {
            chmod($themePath, 0666);
            return str_replace(ROOT, '', $themePath);
        } else {
            return false;
        }
    }

    /**
     * テーマ内のイメージデータを取得する
     *
     * @param $args
     * @return array
     *
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getImg($args)
    {
        $contents = ['jpg' => 'jpeg', 'gif' => 'gif', 'png' => 'png'];
        $pathinfo = pathinfo($args['fullpath']);

        if (!BcThemeFileUtil::getTemplateTypeName($args['type']) || !isset($contents[$pathinfo['extension']]) || !file_exists($args['fullpath'])) {
            throw new NotFoundException();
        }

        $file = new BcFile($args['fullpath']);
        if (!$file->read()) {
            throw new NotFoundException();
        }

        return [
            'img' => $file->read(),
            'size' => $file->size(),
            'type' => $contents[$pathinfo['extension']]
        ];
    }


    /**
     * テーマ内の画像のサムネイルイメージのデータを取得する
     *
     * @param array $args
     * @param int $width
     * @param int $height
     * @return array
     *
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getImgThumb(array $args, int $width, int $height)
    {
        $contents = ['jpeg' => 'jpeg', 'jpg' => 'jpeg', 'gif' => 'gif', 'png' => 'png'];
        $pathinfo = pathinfo($args['fullpath']);

        if (!BcThemeFileUtil::getTemplateTypeName($args['type']) || !isset($contents[strtolower($pathinfo['extension'])]) || !file_exists($args['fullpath'])) {
            throw new NotFoundException();
        }

        $Imageresizer = new Imageresizer();
        ob_start();
        $Imageresizer->resize($args['fullpath'], null, $width, $height);
        return [
            'imgThumb' => ob_get_clean(),
            'extension' => $contents[strtolower($pathinfo['extension'])]
        ];
    }

}
