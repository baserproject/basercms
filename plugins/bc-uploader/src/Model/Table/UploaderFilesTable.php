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

namespace BcUploader\Model\Table;

use ArrayObject;
use BaserCore\Model\Table\AppTable;
use BaserCore\Utility\BcContainerTrait;
use BaserCore\Utility\BcFile;
use BaserCore\Utility\BcFolder;
use BaserCore\Utility\BcUtil;
use BcUploader\Service\UploaderConfigsService;
use BcUploader\Service\UploaderConfigsServiceInterface;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Event\Event;
use Cake\Event\EventInterface;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;
use BaserCore\Annotation\UnitTest;
use Cake\Validation\Validator;

/**
 * ファイルアップローダーモデル
 *
 */
class UploaderFilesTable extends AppTable
{

    /**
     * Trait
     */
    use BcContainerTrait;

    /**
     * Initialize
     *
     * @param array $config テーブル設定
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('uploader_files');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->belongsTo('UploaderCategories', [
            'className' => 'BcUploader.UploaderCategories',
            'foreignKey' => 'uploader_category_id',
        ]);
        $this->setupUploadBehavior();
    }

    /**
     * BcUploadBehavior を設定する
     * @return void
     * @checked
     */
    public function setupUploadBehavior()
    {
        /** @var UploaderConfigsService $uploaderConfigsService */
        $uploaderConfigsService = $this->getService(UploaderConfigsServiceInterface::class);
        $uploaderConfig = $uploaderConfigsService->get();
        $sizes = ['large', 'midium', 'small', 'mobile_large', 'mobile_small'];
        $imagecopy = [];
        foreach($sizes as $size) {
            if (!isset($uploaderConfig->{$size . '_width'}) || !isset($uploaderConfig->{$size . '_height'})) {
                continue;
            }
            $imagecopy[$size] = ['suffix' => '__' . $size];
            $imagecopy[$size]['width'] = $uploaderConfig->{$size . '_width'};
            $imagecopy[$size]['height'] = $uploaderConfig->{$size . '_height'};
            if (isset($uploaderConfig->{$size . '_thumb'})) {
                $imagecopy[$size]['thumb'] = $uploaderConfig->{$size . '_thumb'};
            }
        }
        $this->addBehavior('BaserCore.BcUpload', [
            'saveDir' => 'uploads',
            'existsCheckDirs' => ['uploads/limited'],
            'fields' => [
                'name' => [
                    'type' => 'all',
                    'imagecopy' => $imagecopy
                ]
            ]
        ]);
    }

    /**
     * 公開期間をチェックする
     *
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function checkPeriod($value, $context = null)
    {
        if (!empty($context['data']['publish_begin']) && !empty($context['data']['publish_end'])) {
            if (strtotime($context['data']['publish_begin']) > strtotime($context['data']['publish_end'])) {
                return false;
            }
        }
        return true;
    }

    /**
     * validationDefault
     *
     * @param Validator $validator
     * @return Validator
     * @checked
     * @noTodo
     * @unitTest
     */
    public function validationDefault(Validator $validator): Validator
    {
        // id
        $validator
            ->integer('id')
            ->allowEmptyString('id', null, 'create');

        // name
        $validator
            ->allowEmptyString('name')
            ->add('name', [
                'fileCheck' => [
                    'rule' => ['fileCheck', BcUtil::convertSize(ini_get('upload_max_filesize'))],
                    'provider' => 'bc',
                    'message' => __d('baser_core', 'ファイルのアップロード制限を超えています。')
                ]
            ]);
        if (!BcUtil::isAdminUser() || !Configure::read('BcUploader.allowedAdmin')) {
            $validator->add('name', [
                'fileExt' => [
                    'rule' => ['fileExt', Configure::read('BcUploader.allowedExt')],
                    'provider' => 'bc',
                    'message' => __d('baser_core', '許可されていないファイルです。')
                ]
            ]);
        }

        // publish_begin
        $validator->allowEmptyDateTime('publish_begin')->add('publish_begin', [
            'checkPeriod' => [
                'rule' => 'checkPeriod',
                'provider' => 'table',
                'message' => __d('baser_core', '公開期間が不正です。')
            ]
        ]);

        // publish_end
        $validator->allowEmptyDateTime('publish_end')->add('publish_end', [
            'checkPeriod' => [
                'rule' => 'checkPeriod',
                'provider' => 'table',
                'message' => __d('baser_core', '公開期間が不正です。')
            ]
        ]);
        return $validator;
    }

    /**
     * Before Save
     *
     * @param array $options
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function beforeSave(EventInterface $event, EntityInterface $entity, ArrayObject $options)
    {
        // 公開期間を付けたファイルは、新規でも上書きでも、はじめから limited フォルダに保存する
        $this->setupSavePath((bool)$entity->isLimited());
        if ($entity->id) {
            $savePath = $this->getBehavior('BcUpload')->getFileUploader()->getSaveDir();
            $sizes = ['large', 'midium', 'small', 'mobile_large', 'mobile_small'];
            // 編集画面でファイルを選ばずに保存すると、BcFileUploader の仕様として一時的に null が設定されるため、保存前の名前を使う
            $name = $entity->name ?? $entity->getOriginal('name');
            if (!$name) return;
            $pathinfo = pathinfo($name);

            if (!empty($entity->publish_begin) || !empty($entity->publish_end)) {
                if (file_exists($savePath . $name)) {
                    rename($savePath . $name, $savePath . 'limited' . DS . $name);
                }
                foreach($sizes as $size) {
                    $file = $pathinfo['filename'] . '__' . $size . '.' . $pathinfo['extension'];
                    if (file_exists($savePath . $file)) {
                        rename($savePath . $file, $savePath . 'limited' . DS . $file);
                    }
                }
            } else {
                // ファイルを上書きアップロードする場合 BcFileUploader の仕様として、一時的に null が設定されてしまう
                // 上記処理の場合、公開期間の変更はない前提の仕様のため、処理をスキップする
                if(is_null($entity->name)) {
                    return;
                }
                if (file_exists($savePath . 'limited' . DS . $entity->name)) {
                    rename($savePath . 'limited' . DS . $entity->name, $savePath . $entity->name);
                }
                foreach($sizes as $size) {
                    $file = $pathinfo['filename'] . '__' . $size . '.' . $pathinfo['extension'];
                    if (file_exists($savePath . 'limited' . DS . $file)) {
                        rename($savePath . 'limited' . DS . $file, $savePath . $file);
                    }
                }
            }
        }
    }

    /**
     * After Save
     *
     * @param EventInterface $event
     * @param EntityInterface $entity
     * @param ArrayObject $options
     * @return void
     */
    public function afterSave(EventInterface $event, EntityInterface $entity, ArrayObject $options)
    {
        // BcUploadBehavior がファイルを保存したあとに、beforeSave() で変えたフォルダを元に戻す
        $this->setupSavePath(false);
    }

    /**
     * ソースファイルの名称を取得する
     * @param $fileName
     * @return mixed
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getSourceFileName($fileName)
    {
        $sizes = ['large', 'midium', 'small', 'mobile_large', 'mobile_small'];
        return preg_replace('/__(' . implode('|', $sizes) . ')\./', '.', $fileName);
    }

    /**
     * Before Delete
     *
     * @param Event $event
     * @checked
     * @noTodo
     */
    public function beforeDelete(EventInterface $event, EntityInterface $entity, \ArrayObject $options)
    {
        // limited フォルダのファイルかどうかは BcUploadBehavior が判定するため、元のフォルダに戻す
        $this->setupSavePath(false);
    }

    /**
     * ファイルを保存・削除するフォルダを設定する
     *
     * @param bool $limited 公開期間を付けたファイルのフォルダにするかどうか
     * @return void
     */
    private function setupSavePath(bool $limited): void
    {
        $fileUploader = $this->getFileUploader();
        $fileUploader->savePath = $fileUploader->getSaveDir() . ($limited? 'limited' . DS : '');
        if ($limited && !is_dir($fileUploader->savePath)) {
            (new BcFolder($fileUploader->savePath))->create();
            (new BcFile($fileUploader->savePath . '.htaccess'))->write("Order allow,deny\nDeny from all");
        }
    }

}
