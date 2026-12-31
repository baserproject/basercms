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

namespace BcThemeConfig\Service;

use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;
use BaserCore\Annotation\UnitTest;
use BaserCore\Error\BcException;
use BaserCore\Utility\BcFile;
use BaserCore\Utility\BcFolder;
use BaserCore\Utility\BcUtil;
use BaserCore\Vendor\Imageresizer;
use BcThemeConfig\Model\Entity\ThemeConfig;
use BcThemeConfig\Model\Table\ThemeConfigsTable;
use Cake\Core\Plugin;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Exception\PersistenceFailedException;
use Cake\ORM\TableRegistry;

/**
 * ThemeConfigsService
 */
class ThemeConfigsService implements ThemeConfigsServiceInterface
{

    /**
     * キャッシュ用 Entity
     * @var ThemeConfig
     */
    protected $entity;

    /**
     * ThemeConfigs Table
     * @var ThemeConfigsTable|\Cake\ORM\Table
     */
    public ThemeConfigsTable|\Cake\ORM\Table $ThemeConfigs;

    /**
     * constructor.
     *
     * @checked
     * @noTodo
     * @unitTest
     */
    public function __construct()
    {
        $this->ThemeConfigs = TableRegistry::getTableLocator()->get('BcThemeConfig.ThemeConfigs');
    }

    /**
     * テーマ設定を取得
     * @return ThemeConfig|\Cake\Datasource\EntityInterface
     * @checked
     * @noTodo
     * @unitTest
     */
    public function get()
    {
        if (!$this->entity) {
            $this->entity = $this->ThemeConfigs->newEntity(
                $this->ThemeConfigs->getKeyValue(),
                ['validate' => 'keyValue']
            );
        }
        return $this->entity;
    }

    /**
     * キャッシュ用 Entity を削除
     *
     * @checked
     * @noTodo
     * @unitTest
     */
    public function clearCache()
    {
        $this->entity = null;
    }

    /**
     * テーマ設定を更新する
     *
     * @param array $postData
     * @return ThemeConfig|\Cake\Datasource\EntityInterface|false
     * @noTodo
     * @checked
     * @unitTest
     */
    public function update(array $postData)
    {
        if (BcUtil::isOverPostSize()) {
            throw new BcException(__d('baser_core',
                '送信できるデータ量を超えています。合計で {0} 以内のデータを送信してください。',
                ini_get('post_max_size')
            ));
        }

        $entity = $this->ThemeConfigs->newEntity($postData, ['validate' => 'keyValue']);
        if ($entity->hasErrors()) {
            throw new PersistenceFailedException($entity, __d('baser_core', '入力エラーです。内容を修正してください。'));
        }

        // 一部の色だけが渡された場合に、ほかの色が標準に戻らないよう、保存済みの色で補う
        $colors = array_flip(['color_main', 'color_sub', 'color_link', 'color_hover']);
        $postedColors = array_intersect_key($postData, $colors);
        if ($postedColors) {
            $this->updateColorConfig(new ThemeConfig(
                $postedColors + array_intersect_key($this->ThemeConfigs->getKeyValue(), $colors)
            ));
        }
        $entity = $this->saveImage($entity);
        $entity = $this->deleteImage($entity);
        $entityArray = array_filter(
            $entity->toArray(),
            fn($key) => !preg_match('/\A(logo|main_image_[0-9])_delete\z/', $key),
            ARRAY_FILTER_USE_KEY
        );
        if ($this->ThemeConfigs->saveKeyValue($entityArray)) {
            $this->entity = null;
            return $this->get();
        }
        return false;
    }


    /**
     * 画像を保存する
     *
     * @param EntityInterface $entity
     * @return EntityInterface
     * @noTodo
     * @checked
     * @unitTest
     */
    public function saveImage($entity)
    {
        $saveDir = WWW_ROOT . 'files' . DS . 'theme_configs' . DS;
        if (!is_dir($saveDir)) {
            $folder = new BcFolder($saveDir);
            $folder->create();
        }
        $thumbSuffix = '_thumb';
        $oldEntity = $this->ThemeConfigs->getKeyValue();

        foreach (['logo', 'main_image_1', 'main_image_2', 'main_image_3', 'main_image_4', 'main_image_5'] as $image) {
            $imageEntity = $entity->{$image};
            if (!is_null($imageEntity) && !empty($imageEntity->getClientFileName())) {
                // 古い本体ファイルとサムネイルを削除
                if (!empty($oldEntity[$image])) {
                    $pathinfo = pathinfo($oldEntity[$image]);
                    @unlink($saveDir . $oldEntity[$image]);
                    @unlink($saveDir . $pathinfo['filename'] . $thumbSuffix . '.' . $pathinfo['extension']);
                }

                // 本体ファイルを保存
                $ext = BcUtil::decodeContent($imageEntity->getClientMediaType(), $imageEntity->getClientFilename());
                $fileName = $image . '.' . $ext;
                $filePath = $saveDir . $fileName;
                $imageEntity->moveTo($filePath);

                // サムネイルを保存
                $imageresizer = new Imageresizer();
                $thumbPath = $saveDir . $image . $thumbSuffix . '.' . $ext;
                if (file_exists($filePath))
                    $imageresizer->resize($filePath, $thumbPath, 320, 320);

                // エンティティを更新
                $entity->{$image} = $fileName;
            } else {
                unset($entity->{$image});
            }
        }

        return $entity;
    }

    /**
     * 画像を削除する
     *
     * @param EntityInterface $entity
     * @return EntityInterface
     * @noTodo
     * @checked
     * @unitTest
     */
    public function deleteImage($entity)
    {
        $saveDir = WWW_ROOT . 'files' . DS . 'theme_configs' . DS;
        $images = ['logo', 'main_image_1', 'main_image_2', 'main_image_3', 'main_image_4', 'main_image_5'];
        $thumbSuffix = '_thumb';
        $oldEntity = $this->ThemeConfigs->getKeyValue();
        foreach($images as $image) {
            if (!empty($entity->{$image . '_delete'})) {
                if (!empty($oldEntity[$image])) {
                    $pathinfo = pathinfo($oldEntity[$image]);
                    @unlink($saveDir . $oldEntity[$image]);
                    @unlink($saveDir . $pathinfo['filename'] . $thumbSuffix . '.' . $pathinfo['extension']);
                }
                $entity->{$image} = '';
            }
        }

        return $entity;
    }

    /**
     * テーマカラー設定を保存する
     *
     * @param EntityInterface $entity
     * @return boolean
     * @noTodo
     * @checked
     * @unitTest
     */
    public function updateColorConfig($entity)
    {
        $configPath = Plugin::path(BcUtil::getCurrentTheme()) . 'webroot' . DS . 'css' . DS . 'config.css';
        if (!file_exists($configPath)) {
            return false;
        }
        $File = new BcFile($configPath);
        $config = $File->read();
        $settings = [
            'MAIN' => 'color_main',
            'SUB' => 'color_sub',
            'LINK' => 'color_link',
            'HOVER' => 'color_hover'
        ];
        $settingExists = false;
        foreach($settings as $key => $setting) {
            if (empty($entity->{$setting})) {
                $config = preg_replace("/\n.+?" . $key . ".+?\n/", "\n", $config);
            } else {
                $config = str_replace($key, '#' . $entity->{$setting}, $config);
                $settingExists = true;
            }
        }
        $outputPath = WWW_ROOT . 'files' . DS . 'theme_configs' . DS . 'config.css';
        if (!$settingExists) {
            // 色の指定が全て空の場合は、生成済みのCSSを削除し、テーマの標準の色に戻す
            if (file_exists($outputPath)) {
                unlink($outputPath);
            }
            return true;
        }
        $File = new BcFile($outputPath, true, 0666);
        $File->write($config);
        return true;
    }

}
