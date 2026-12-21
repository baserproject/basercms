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

namespace BcUploader\Service;

use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;
use BaserCore\Annotation\UnitTest;
use BaserCore\Error\BcBadRequestException;
use BaserCore\Error\BcException;
use Psr\Http\Message\UploadedFileInterface;
use BaserCore\Utility\BcContainerTrait;
use BaserCore\Utility\BcFileUploader;
use BaserCore\Utility\BcUtil;
use BcUploader\Model\Entity\UploaderFile;
use BcUploader\Model\Table\UploaderFilesTable;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;
use Cake\Datasource\Exception\RecordNotFoundException;
use Laminas\Diactoros\UploadedFile;
use Cake\ORM\Table;

/**
 * UploaderFilesService
 */
class UploaderFilesService implements UploaderFilesServiceInterface
{

    /**
     * Trait
     */
    use BcContainerTrait;

    /**
     * UploaderFiles Table
     * @var UploaderFilesTable|Table
     */
    public UploaderFilesTable|Table $UploaderFiles;

    /**
     * UploaderConfigs Service
     * @var UploaderConfigsServiceInterface|UploaderConfigsService
     */
    public UploaderConfigsServiceInterface|UploaderConfigsService $uploaderConfigsService;

    /**
     * constructor.
     *
     * @checked
     * @noTodo
     * @unitTest
     */
    public function __construct()
    {
        $this->UploaderFiles = TableRegistry::getTableLocator()->get('BcUploader.UploaderFiles');
        $this->uploaderConfigsService = $this->getService(UploaderConfigsServiceInterface::class);
    }

    /**
     * アップロードファイルの一覧を取得
     *
     * @param array $queryParams
     * @return \Cake\ORM\Query
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getIndex(array $queryParams = [])
    {
        $params = array_merge([
            'num' => null,
            'name' => null,
        ], $queryParams);

        $conditions = $this->createAdminIndexConditions($params);
        $query = $this->UploaderFiles->find()
            ->orderBy(['created DESC'])
            ->where($conditions);

        if($params['num']) {
            $query->limit($params['num']);
        }
        return $query;
    }

    /**
     * 一覧の検索条件を生成する
     *
     * @param array $params
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    protected function createAdminIndexConditions(array $params)
    {
        $conditionsTmp = [];
        if(!empty($params['conditions'])) {
            $conditionsTmp = $params['conditions'];
            unset($params['conditions']);
        }
        $conditions = [];
        // 数値で指定する条件に数字以外が渡されると型変換できず例外になるため、条件にしない
        if (!empty($params['uploader_category_id']) && is_scalar($params['uploader_category_id']) && ctype_digit((string)$params['uploader_category_id'])) {
            $conditions = ['UploaderFiles.uploader_category_id' => $params['uploader_category_id']];
        }
        if (!empty($params['uploader_type'])) {
            switch($params['uploader_type']) {
                case 'img':
                    $conditions['or'][] = ['UploaderFiles.name LIKE' => '%.png'];
                    $conditions['or'][] = ['UploaderFiles.name LIKE' => '%.jpg'];
                    $conditions['or'][] = ['UploaderFiles.name LIKE' => '%.jpeg'];
                    $conditions['or'][] = ['UploaderFiles.name LIKE' => '%.gif'];
                    break;
                case 'etc':
                    $conditions['and'][] = ['UploaderFiles.name NOT LIKE' => '%.png'];
                    $conditions['and'][] = ['UploaderFiles.name NOT LIKE' => '%.jpg'];
                    $conditions['and'][] = ['UploaderFiles.name NOT LIKE' => '%.jpeg'];
                    $conditions['and'][] = ['UploaderFiles.name NOT LIKE' => '%.gif'];
                    break;
                case 'all':
                case '':
            }
        }
        if (!empty($params['name'])) {
            $conditions['and']['or'][] = ['UploaderFiles.name LIKE' => '%' . $params['name'] . '%'];
            $conditions['and']['or'][] = ['UploaderFiles.alt LIKE' => '%' . $params['name'] . '%'];
        }
        // 管理ユーザ以外が利用時、ユーザ制限がOnになっていれば一覧に表示しない
        $uploaderConfig = $this->uploaderConfigsService->get();
        if ($uploaderConfig != null && $uploaderConfig->use_permission && !BcUtil::isAdminUser()) {
            $user = BcUtil::loginUser();
            if ($user) $conditions['UploaderFiles.user_id'] = $user->id;
        }
        return array_merge_recursive($conditionsTmp, $conditions);
    }

    /**
     * コントロールソースを取得する
     *
     * @param string $field フィールド名
     * @param array $options
     * @return array|false コントロールソース
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getControlSource($field = null, $options = [])
    {
        switch ($field) {
            case 'user_id':
                $usersTable = TableRegistry::getTableLocator()->get('BaserCore.Users');
                return $usersTable->getUserList($options);
            case 'uploader_category_id':
                $uploaderCategoriesTable = TableRegistry::getTableLocator()->get('BcUploader.UploaderCategories');
                return $uploaderCategoriesTable->find('list')->orderBy(['UploaderCategories.id'])->toArray();
        }
        return false;
    }

    /**
     * アップロードファイルを取得する
     *
     * @param int $id
     * @return EntityInterface
     * @checked
     * @noTodo
     * @unitTest
     */
    public function get(int $id)
    {
        return $this->UploaderFiles->get($id);
    }

    /**
     * アップロードファイルを削除する
     *
     * @param int $id
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function delete(int $id): bool
    {
        $entity = $this->UploaderFiles->get($id);
        if(!$this->isEditable($entity->toArray())) {
            throw new BcException(__d('baser_core', 'ファイルの変更権限がありません。' ));
        }
        return $this->UploaderFiles->delete($entity);
    }

    /**
     * アップロードファイルを登録する
     *
     * @param array $postData
     * @return \Cake\Datasource\EntityInterface
     * @checked
     * @noTodo
     */
    public function create(array $postData)
    {
        if (BcUtil::isOverPostSize()) {
            throw new BcException(__d('baser_core',
                '送信できるデータ量を超えています。合計で {0} 以内のデータを送信してください。',
                ini_get('post_max_size')
            ));
        }
        if (!empty($postData['publish_begin'])) $postData['publish_begin'] = new \Cake\I18n\DateTime($postData['publish_begin']);
        if (!empty($postData['publish_end'])) $postData['publish_end'] = new \Cake\I18n\DateTime($postData['publish_end']);

        if (!isset($postData['file'])){
            throw new BcException(__d('baser_core', 'ファイルが存在しません。'));
        }
        // 所有者はログインユーザーに固定する
        $loginUser = BcUtil::loginUser();
        if ($loginUser) $postData['user_id'] = $loginUser->id;
        /** @var UploadedFile $file */
        $file = $postData['file'];
        $fileError = $file->getError();
        if ($fileError === UPLOAD_ERR_INI_SIZE) {
            throw new BcException(__d('baser_core',
                '送信できるデータ量を超えています。 {0} 以内のデータを送信してください。',
                [ini_get('upload_max_filesize')]
            ));
        }
        $name = BcFileUploader::normalizeFileName($file->getClientFilename());
        $name = str_replace(['/', '&', '?', '=', '#', ':', '%', '+'], '_', h($name));
        $postData['name'] = new UploadedFile($file->getStream(), $file->getSize(), $file->getError(), $name, $file->getClientMediaType());
        $postData['alt'] = $name;
        $entity = $this->UploaderFiles->patchEntity($this->getNew(), $postData);
        return $this->UploaderFiles->saveOrFail($entity);
    }

    /**
     * アップロードファイルを更新する
     *
     * @param EntityInterface $entity
     * @param array $postData
     * @return EntityInterface
     * @checked
     * @noTodo
     * @unitTest
     */
    public function update(EntityInterface $entity, array $postData)
    {
        if(!$this->isEditable($entity->toArray())) {
            throw new BcException(__d('baser_core', 'ファイルの変更権限がありません。' ));
        }
        if(!empty($postData['overwrite']) && !empty($postData['file'])) {
            $file = $postData['file'];
            if (!($file instanceof UploadedFileInterface)) {
                throw new BcBadRequestException(__d('baser_core', 'ファイルが不正です。'));
            }
            $fileError = $file->getError();
            if ($fileError === UPLOAD_ERR_INI_SIZE) {
                throw new BcBadRequestException(__d('baser_core',
                    '送信できるデータ量を超えています。 {0} 以内のデータを送信してください。',
                    [ini_get('upload_max_filesize')]
                ));
            }
            // 上書きでは、保存済みのファイルと同じ名前で渡す（NFD のまま保存されたファイルの名前・URL を変えない）
            $name = $entity->name;
            $postData['name'] = new UploadedFile($file->getStream(), $file->getSize(), $file->getError(), $name, $file->getClientMediaType());
            $postData['id'] = $entity->id;
        }
        foreach([
            'publish_begin' => __d('baser_core', '公開開始日時が不正です。'),
            'publish_end' => __d('baser_core', '公開終了日時が不正です。'),
        ] as $field => $message) {
            if (empty($postData[$field])) continue;
            try {
                if (!is_string($postData[$field]) && !($postData[$field] instanceof \DateTimeInterface)) {
                    throw new \InvalidArgumentException();
                }
                $postData[$field] = new \Cake\I18n\DateTime($postData[$field]);
            } catch (\Exception) {
                throw new BcBadRequestException($message);
            }
        }
        // 文字列で送信された name（ファイル名の変更）は、ファイル名として妥当で、かつ他のレコードで
        // 使われていないものに限定する。任意の name を保存できると、beforeSave のリネームや削除時の
        // unlink で他ユーザーの実ファイルを操作できる。所有者（user_id）もリクエストから変更させない
        if (isset($postData['name']) && !($postData['name'] instanceof UploadedFile)) {
            $name = (string)$postData['name'];
            if ($name !== (string)$entity->name) {
                if (!BcFileUploader::isValidFileName($name)) {
                    throw new BcBadRequestException(__d('baser_core', 'ファイル名が不正です。'));
                }
                $exists = $this->UploaderFiles->find()
                    ->where(['UploaderFiles.name' => $name, 'UploaderFiles.id <>' => $entity->id])
                    ->count();
                if ($exists) {
                    throw new BcBadRequestException(__d('baser_core', '同じ名前のファイルが既に存在します。'));
                }
            }
        }
        unset($postData['user_id']);
        $entity = $this->UploaderFiles->patchEntity($entity, $postData);
        return $this->UploaderFiles->saveOrFail($entity);
    }

    /**
     * 編集可能な権限を持っているかどうか
     *
     * @param array $postData
     * @return bool
     * @checked
     * @noTodo
     */
    public function isEditable(array $postData)
    {
        // アップローダー設定が未登録の場合は get() が null を返すため null 安全に判定する。
        // 設定なし、または use_permission が無効なら権限制限なし（編集可）。
        $config = $this->uploaderConfigsService->get();
        if(!$config || !$config->use_permission) return true;
        if(!isset($postData['user_id'])) return false;
        $user = BcUtil::loginUser();
        if(!$user) return false;
        if (!BcUtil::isAdminUser($user) && (int)$postData['user_id'] !== (int)$user->id) {
            return false;
        }
        return true;
    }

    /**
     * 初期データ取得
     *
     * @return \Cake\Datasource\EntityInterface
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getNew()
    {
        return $this->UploaderFiles->newEntity([
            'user_id' => BcUtil::loginUser()->id
        ]);
    }

    /**
     * アップロードファイル名から既存のエンティティを取得する
     *
     * 上書きアップロード時に既存レコードを取得するために使用する。
     * 保存時のファイル名正規化（create() 参照）と同じルールで
     * ファイル名を変換した上で完全一致検索する。
     *
     * @param string $name
     * @return EntityInterface
     * @throws RecordNotFoundException
     */
    public function getByName(string $name): EntityInterface
    {
        // 保存時と同じく NFC にそろえた名前で探し、見つからなければ元の名前でも探す
        // （NFC にそろえる前に、NFD のままの名前で保存されたファイルを上書きできるように）
        $names = array_unique([BcFileUploader::normalizeFileName($name), $name]);
        foreach($names as $candidate) {
            $entity = $this->findByExactName($candidate);
            if ($entity) return $entity;
        }
        throw new RecordNotFoundException(__d('baser_core', '同じ名称のファイルが存在しません。'));
    }

    /**
     * ファイル名に完全一致するアップロードファイルを取得する
     *
     * @param string $name
     * @return EntityInterface|null
     */
    protected function findByExactName(string $name): ?EntityInterface
    {
        $query = $this->UploaderFiles->find();
        $driver = $query->getConnection()->getDriver();
        $name = str_replace(['/', '&', '?', '=', '#', ':', '%', '+'], '_', h($name));
        if ($driver instanceof \Cake\Database\Driver\Mysql) {
            $conditions = ['UploaderFiles.name COLLATE utf8mb4_bin =' => $name];
        } else {
            $conditions = ['UploaderFiles.name' => $name];
        }
        return $query->where($conditions)->first();
    }

    /**
     * ファイル名から実ファイルが存在するかどうかを取得する
     * @param string $name
     * @return array|false
     */
    public function filesExistsByName(string $name)
    {
        try {
            /** @var UploaderFile $entity */
            $entity = $this->getByName($name);
        } catch (RecordNotFoundException $e) {
            return false;
        }
        return $entity->filesExists();
    }

}
