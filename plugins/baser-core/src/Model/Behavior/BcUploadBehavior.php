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

namespace BaserCore\Model\Behavior;

use ArrayObject;
use BaserCore\Utility\BcFileUploader;
use BaserCore\Utility\BcUtil;
use Cake\ORM\Behavior;
use Cake\Event\EventInterface;
use Cake\Datasource\EntityInterface;
use Cake\Validation\Validator;
use BaserCore\Annotation\Note;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;
use BaserCore\Annotation\UnitTest;

/**
 * ファイルアップロードビヘイビア
 */
/*
    《設定例》
    $this->addBehavior('BaserCore.BcUpload', [
        // 保存フォルダ名
        'saveDir' => "editor",
        // サブフォルダフォーマット
        // 保存フォルダをサブフォルダで分類する場合に設定
        'subdirDateFormat' => 'Y/m',
        // フィールドごとの設定
        'fields' => [
            // フィールド名
            'image' => [
                // ファイルタイプ
                // all | image | ファイルの拡張子
                'type' => 'image',
                // ファイル名を変換する際に参照するフィールド
                'namefield' => 'id',
                // ファイル名に追加する文字列
                // 文字列 | false
                'nameadd' => false,
                // リサイズ設定
                // アップロードした本体画像をリサイズ
                'imageresize' => [
                // プレフィックス
                'prefix' => 'template',
                // 横幅
                'width' => '100',
                // 高さ
                'height' => '100'
                ],
                // コピー設定
                'imagecopy' => [
                    'thumb' => [
                        'suffix' => 'template',
                        'width' => '150',
                        'height' => '150'
                    ],
                    'thumb_mobile' => [
                        'suffix' => 'template',
                        'width' => '100',
                        'height' => '100'
                    ]
                ]
            ],
            'pdf' => [
                'type' => 'pdf',
                'namefield' => 'id',
                'nameformat' => '%d',
                'nameadd' => false
            ]
        ]
    ]);
 */

/**
 * Class BcUploadBehavior
 *
 * @property BcFileUploader[] $BcFileUploader
 */
class BcUploadBehavior extends Behavior
{

    /**
     * BcFileUploader
     *
     * @var BcFileUploader[]
     */
    public $BcFileUploader = [];

    /**
     * Old Entity
     *
     * @var EntityInterface[]
     */
    public $oldEntity = [];

    /**
     * Initialize
     *
     * @param array $config
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function initialize(array $config): void
    {
        $this->BcFileUploader[$this->table()->getAlias()] = new BcFileUploader();
        $this->BcFileUploader[$this->table()->getAlias()]->initialize($config, $this->table());
    }

    /**
     * Before Marshal
     *
     * @param EventInterface $event
     * @param ArrayObject $data
     * @param ArrayObject $options
     * @checked
     * @noTodo
     * @unitTest
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data, ArrayObject $options)
    {
        // アップロード用のリクエストデータを変換する
        // 更新前のエンティティを渡し、保存済みと同じ名前のファイル（上書き）は名前をそろえずに使う
        $oldEntity = (!empty($data['id']))? $this->getOldEntity($data['id']) : null;
        $this->BcFileUploader[$this->table()->getAlias()]->setupRequestData($data, $oldEntity);
        $this->BcFileUploader[$this->table()->getAlias()]->setupTmpData($data);
        // PHP 8.5 で null を配列オフセットに使うのは非推奨のため空文字に変換する
        $this->oldEntity[$this->table()->getAlias()][$data['_bc_upload_id'] ?? ''] = $oldEntity;
        // ファイルアップロード用のフィールドのエンティティ変換を許可する
        $options['accessibleFields']['_bc_upload_id'] = true;

        // バリデーションエラー時の_tmp値保持のため、_tmpフィールドも許可
        $settings = $this->getSettings();
        foreach ($settings['fields'] as $setting) {
            $options['accessibleFields'][$setting['name'] . '_tmp'] = true;
        }
    }

    /**
     * After Marshal
     *
     * バリデーションエラーが発生した際、ファイルアップロード対象のデータを元に戻す
     *
     * @param EventInterface $event
     * @param EntityInterface $entity
     * @param ArrayObject $data
     * @param ArrayObject $options
     * @checked
     * @noTodo
     */
    public function afterMarshal(EventInterface $event, EntityInterface $entity, ArrayObject $data, ArrayObject $options)
    {
        // 現在のエンティティにエラーがある場合
        if ($entity->getErrors()) {
            $this->BcFileUploader[$this->table()->getAlias()]->rollbackFile($entity);
        }

        // アソシエーションエンティティ（例: BlogContent->content、BlogPost->seo_meta）にもrollbackFile()を適用
        // 複数モデルの場合、関連するContentなどのエンティティのバリデーションエラーにも対応
        foreach ($this->table()->associations() as $association) {
            $associationName = $association->getName();
            // アソシエーション名をプロパティ名に変換（例: "Contents" → "content", "BlogCategories" → "blog_categories"）
            $associationProperty = \Cake\Utility\Inflector::variable($associationName);

            // アソシエーションのプロパティ名も確認（CakePHPのORM定義による）
            $associationPropertyName = $association->getProperty();

            // 実際のプロパティ名を特定（両方試す）
            $associatedEntity = null;
            if (isset($entity->{$associationProperty}) && $entity->{$associationProperty} instanceof EntityInterface) {
                $associatedEntity = $entity->{$associationProperty};
            } elseif (isset($entity->{$associationPropertyName}) && $entity->{$associationPropertyName} instanceof EntityInterface) {
                $associatedEntity = $entity->{$associationPropertyName};
            }

            if ($associatedEntity) {
                $associatedTable = $association->getTarget();
                if ($associatedTable->hasBehavior('BcUpload')) {
                    $associatedBehavior = $associatedTable->getBehavior('BcUpload');

                    // メインエンティティにエラーがある場合、アソシエーションエンティティのファイルも復元する
                    // $force=true でエンティティ自身のエラー有無チェックをスキップ
                    if ($entity->getErrors()) {
                        $associatedBehavior->BcFileUploader[$associatedTable->getAlias()]->rollbackFile($associatedEntity, true);
                    } else {
                        $associatedBehavior->BcFileUploader[$associatedTable->getAlias()]->rollbackFile($associatedEntity);
                    }
                }
            }
        }
    }

    /**
     * Build Validator
     *
     * @param EventInterface $event
     * @param Validator $validator
     * @param string $name
     */
    public function buildValidator(EventInterface $event, Validator $validator, $name)
    {
        $settings = $this->getSettings();
        foreach ($settings['fields'] as $field => $fieldSettings) {
            $validator->add($field, 'checkFilePath', [
                'rule' => function ($value) {
                    return (!is_string($value) || !str_contains($value, '../'));
                },
                'message' => __d('baser_core', '許可されていないファイルです。')
            ]);
        }
    }

    /**
     * After Save
     *
     * @param EventInterface $event
     * @param EntityInterface $entity
     * @checked
     * @noTodo
     * @unitTest
     */
    public function afterSave(EventInterface $event, EntityInterface $entity)
    {
        // PHP 8.5 で null を配列オフセットに使うのは非推奨のため空文字に変換する（beforeMarshal の格納時と整合）
        $uploadId = $entity->_bc_upload_id ?? '';
        if ($entity->id && !empty($this->oldEntity[$this->table()->getAlias()][$uploadId])) {
            $oldEntity = $this->oldEntity[$this->table()->getAlias()][$uploadId];
            $oldEntity->_bc_upload_id = $entity->_bc_upload_id;
            $this->BcFileUploader[$this->table()->getAlias()]->deleteExistingFiles($oldEntity);
        }
        $this->BcFileUploader[$this->table()->getAlias()]->saveFiles($entity);
        if ($entity->id && !empty($this->oldEntity[$this->table()->getAlias()][$uploadId])) {
            $this->BcFileUploader[$this->table()->getAlias()]->deleteFiles($this->oldEntity[$this->table()->getAlias()][$uploadId], $entity);
        }
        if ($this->BcFileUploader[$this->table()->getAlias()]->isUploaded()) {
            $this->BcFileUploader[$this->table()->getAlias()]->renameToBasenameFields($entity);
            $this->BcFileUploader[$this->table()->getAlias()]->resetUploaded();
        }
        // 保存時にbeforeSaveとafterSaveのループを防ぐ
        $eventManager = $this->table()->getEventManager();
        $beforeSaveListeners = BcUtil::offEvent($eventManager, 'Model.beforeSave');
        $afterSaveListeners = BcUtil::offEvent($eventManager, 'Model.afterSave');

        $this->table()->save($entity, ['validate' => false, 'associated' => false]);

        BcUtil::onEvent($eventManager, 'Model.beforeSave', $beforeSaveListeners);
        BcUtil::onEvent($eventManager, 'Model.afterSave', $afterSaveListeners);

        // 同じファイルを使う他のレコードに、差し替え・削除を反映する
        if ($entity->id && !empty($this->oldEntity[$this->table()->getAlias()][$uploadId])) {
            $this->BcFileUploader[$this->table()->getAlias()]->syncSharedFiles($this->oldEntity[$this->table()->getAlias()][$uploadId], $entity);
        }
    }

    /**
     * テーブル削除時に対象の画像ファイルの削除を行う
     * 削除に失敗してもデータの削除は行う
     *
     * @param EventInterface $event
     * @param EntityInterface $entity
     * @checked
     * @noTodo
     * @unitTest
     */
    public function beforeDelete(EventInterface $event, EntityInterface $entity, \ArrayObject $options)
    {
        $oldEntity = $this->getOldEntity($entity->id);
        $this->BcFileUploader[$this->table()->getAlias()]->deleteFiles($oldEntity, $entity, true);
    }

    /**
     * 一時ファイルとして保存する
     *
     * @param array $data
     * @param string $tmpId
     * @return mixed false|array
     * @checked
     * @noTodo
     */
    public function saveTmpFiles($data, $tmpId)
    {
        return $this->BcFileUploader[$this->table()->getAlias()]->saveTmpFiles($data, $tmpId);
    }

    /**
     * 設定情報を取得
     *
     * @param $alias
     * @return mixed
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getSettings()
    {
        return $this->BcFileUploader[$this->table()->getAlias()]->settings;
    }

    /**
     * 設定情報を設定
     *
     * @param $alias
     * @param $settings
     * @checked
     * @noTodo
     * @unitTest
     */
    public function setSettings($settings)
    {
        $this->BcFileUploader[$this->table()->getAlias()]->initialize($settings, $this->table());
    }

    /**
     * 保存先のパスを取得
     *
     * @param $alias
     * @param false $isTheme
     * @param false $limited
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getSaveDir($isTheme = false, $limited = false)
    {
        return $this->BcFileUploader[$this->table()->getAlias()]->getSaveDir($isTheme, $limited);
    }

    /**
     * getFileUploader
     *
     * @param $modelName
     * @return BcFileUploader|false
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getFileUploader()
    {
        return (isset($this->BcFileUploader[$this->table()->getAlias()]))? $this->BcFileUploader[$this->table()->getAlias()] : false;
    }

    /**
     * getOldEntity
     *
     * @param int $id
     * @return EntityInterface|null
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getOldEntity($id)
    {
        // 数字以外の ID は検索時に型変換の例外となるため、データなしとして扱う
        if (filter_var($id, FILTER_VALIDATE_INT) === false) return null;
        $table = $this->table();
        $query = $table->find()->where([$table->getAlias() . '.id' => $id]);
        if ($table instanceof \BaserCore\Model\Table\ContentsTable) {
            $oldEntity = $query->applyOptions(['withDeleted'])->first();
        } else {
            $oldEntity = $query->first();
        }
        return ($oldEntity)?: null;
    }

    /**
     * 全フィールドのファイル名をフィールド値ベースのファイル名に変更する
     *
     * @param EntityInterface $entity
     * @param bool $copy
     * @checked
     * @noTodo
     * @unitTest
     */
    public function renameToBasenameFields($entity, $copy = false)
    {
        $this->BcFileUploader[$this->table()->getAlias()]->renameToBasenameFields($entity, $copy);
    }

}
