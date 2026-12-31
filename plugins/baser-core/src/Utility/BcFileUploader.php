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

namespace BaserCore\Utility;

use ArrayObject;
use Cake\Core\Configure;
use Cake\Core\Plugin;
use Cake\Http\Session;
use Cake\ORM\Entity;
use Cake\ORM\Table;
use Cake\Routing\Router;
use Cake\Utility\Hash;
use Cake\Utility\Inflector;
use BaserCore\Vendor\Imageresizer;
use Cake\Datasource\EntityInterface;
use BaserCore\Annotation\Note;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;
use BaserCore\Annotation\UnitTest;

/**
 * Class BcFileUploader
 */
class BcFileUploader
{

    /**
     * Trait
     */
    use BcContainerTrait;

    /**
     * 保存ディレクトリ
     *
     * @var string[]
     */
    public $savePath = '';

    /**
     * 保存時にファイルの重複確認を行うディレクトリ
     *
     * @var array
     */
    public $existsCheckDirs = [];

    /**
     * 設定
     *
     * @var array
     */
    public $settings = null;

    /**
     * 一時ID
     *
     * @var string
     */
    public $tmpId = null;

    /**
     * Session
     *
     * @var Session
     */
    public $Session = null;

    /**
     * 画像拡張子
     *
     * @var array
     */
    public $imgExts = ['gif', 'jpg', 'jpeg', 'jpe', 'jfif', 'png'];

    /**
     * サーバ上で実行され得る拡張子の禁止リスト
     *
     * 各機能側の許可リスト設定（カスタムフィールドの拡張子設定や allowedAdmin 等）に関わらず、
     * 基盤側で無条件にブロックし、webroot への Web シェル設置（RCE）を防ぐ。
     *
     * @var array
     */
    public $deniedExts = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phps', 'pht', 'phar',
        'cgi', 'pl', 'py', 'rb', 'sh', 'bash',
        'asp', 'aspx', 'jsp', 'jspx',
        'exe', 'bat', 'cmd', 'com', 'msi',
        'htaccess', 'htpasswd',
    ];

    /**
     * アップロードしたかどうか
     *
     * afterSave のリネーム判定に利用
     * モデルごとに設定する
     * @var array
     */
    public $uploaded = false;

    /**
     * Table
     * @var Table
     */
    public $table = null;

    /**
     * uploadingFiles
     *
     * @var array
     */
    private $uploadingFiles = [];

    /**
     * 同一テーブルのデータを複数扱う場合の競合対策のための固有ID
     *
     * @var int
     */
    private $bcUploadId = 1;

    /**
     * Initialize
     * @param array $config
     * @param Table $table
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function initialize(array $config, $table): void
    {
        $this->table = $table;
        $this->settings = $this->getSettings($config);
        $this->savePath = $this->getSaveDir();
        if ($this->savePath) {
            if (!is_dir($this->savePath)) {
                $Folder = new BcFolder($this->savePath);
                $Folder->create();
            }
            // アップロードのベースディレクトリにスクリプト実行禁止の .htaccess を同梱する（RCE対策・Apache用）。
            // ベースに1つ置けば配下のサブディレクトリへも再帰適用される。
            if (is_dir(WWW_ROOT . 'files')) {
                $this->putDenyExecutionHtaccess(WWW_ROOT . 'files' . DS);
            }
        }
        $this->existsCheckDirs = $this->getExistsCheckDirs();
        $this->Session = new Session();
    }

    /**
     * configの初期設定を取得する
     *
     * @param array $config
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getSettings(array $config = []): array
    {
        $setting = Hash::merge([
            'saveDir' => '',
            'existsCheckDirs' => [],
            'fields' => []
        ], $config);
        foreach($setting['fields'] as $key => $field) {
            if (empty($field['name'])) {
                $setting['fields'][$key]['name'] = $key;
            }
            if (!empty($field['imageresize'])) {
                if (empty($field['imageresize']['thumb'])) {
                    $setting['fields'][$key]['imageresize']['thumb'] = false;
                }
            } else {
                $setting['fields'][$key]['imageresize'] = false;
            }
            if (!isset($field['getUniqueFileName'])) {
                $setting['fields'][$key]['getUniqueFileName'] = true;
            }
        }
        return $setting;
    }

    /**
     * 保存時にファイルの重複確認を行うディレクトリのリストを取得する
     *
     * @param string alias
     * @checked
     * @noTodo
     * @unitTest
     */
    private function getExistsCheckDirs(): array
    {
        $existsCheckDirs = [];
        $existsCheckDirs[] = $this->savePath;
        $basePath = WWW_ROOT . 'files' . DS;
        if ($this->settings['existsCheckDirs']) {
            foreach($this->settings['existsCheckDirs'] as $existsCheckDir) {
                $existsCheckDirs[] = $basePath . $existsCheckDir . DS;
            }
        }
        return $existsCheckDirs;
    }

    /**
     * 保存済みファイル名として妥当な文字列か判定する
     *
     * ディレクトリ区切り（/ \\）、引用符、山括弧、制御文字、`..` を含む値は不正とみなす。
     *
     * @param string $fileName
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function isValidFileName(string $fileName): bool
    {
        if (str_contains($fileName, '..')) return false;
        return !preg_match('/[\/\\\\<>"\'\x00-\x1f\x7f]/', $fileName);
    }

    /**
     * 保存済みの値（保存先からの相対パス）として妥当な文字列か判定する
     *
     * subdirDateFormat が設定されている場合、保存済みの値は「2026/11/ファイル名」のように
     * サブディレクトリを含むため、`/` で区切った各要素をファイル名として判定する。
     * 空の要素（先頭の `/` や `//`）と `.` の要素は不正とみなす。
     * subdirDateFormat が無い場合は isValidFileName() と同じ判定を行う。
     *
     * @param string $value
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isValidStoredFileName(string $value): bool
    {
        if (empty($this->settings['subdirDateFormat'])) return self::isValidFileName($value);
        foreach(explode('/', $value) as $part) {
            if ($part === '' || $part === '.' || !self::isValidFileName($part)) return false;
        }
        return true;
    }

    /**
     * アップロードされたファイルの名前を Unicode の NFC にそろえる
     *
     * macOS から送られたファイル名は、濁点・半濁点が NFD（例：「ハ」＋「゜」）のまま届くことがある。
     * 本文などから参照する URL は NFC（「パ」）で書かれることが多く、NFC と NFD を別の名前として扱う
     * Linux のサーバでは、そのままの名前で保存すると参照先が見つからない（404）。
     * 保存する前に NFC にそろえる
     *
     * @param string|null $fileName
     * @return string|null
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function normalizeFileName(?string $fileName): ?string
    {
        if ($fileName === null || $fileName === '' || !class_exists(\Normalizer::class)) {
            return $fileName;
        }
        if (\Normalizer::isNormalized($fileName, \Normalizer::FORM_C)) {
            return $fileName;
        }
        $normalized = \Normalizer::normalize($fileName, \Normalizer::FORM_C);
        return ($normalized === false)? $fileName : $normalized;
    }

    /**
     * アップロードされたファイルの拡張子を取得する
     *
     * ファイル名に拡張子が含まれる場合はそれを正とし（小文字に統一）、
     * 拡張子が無い場合のみクライアントが申告した Content-Type から導出する。
     * Content-Type を優先すると、拡張子と異なる種類のファイルとして扱われてしまう
     *
     * @param string|null $type Content-Type
     * @param string|null $fileName ファイル名
     * @return string|false
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function getExtFromUpload(?string $type, ?string $fileName): string|false
    {
        $ext = ($fileName)? BcUtil::getExtension($fileName) : false;
        if ($ext) return strtolower($ext);
        return BcUtil::decodeContent($type, $fileName);
    }

    /**
     * リクエストされたデータを処理しやすいようにセットアップする
     * $data は参照渡し
     *
     * ファイル名は NFC にそろえる。ただし、更新前のエンティティ（$oldEntity）に保存されている名前と
     * 同じ名前のファイルが届いた場合（上書き）は、URL が変わらないように、そろえずにそのまま使う
     * @param array|ArrayObject $data
     * @param EntityInterface|null $oldEntity 更新前のエンティティ
     * @checked
     * @unitTest
     * @noTodo
     */
    public function setupRequestData($data, ?EntityInterface $oldEntity = null)
    {
        $files = [];
        foreach($this->settings['fields'] as $setting) {
            $name = $setting['name'];
            $file = [];
            // アップロード対象フィールドに文字列（既存のファイル名）が直接送信された場合は、
            // ファイル名として妥当でない値（ディレクトリ区切り・引用符・タグ・制御文字を含む値）を
            // 保存させない。任意文字列を保存できると、表示時に属性から脱出する格納型 XSS や
            // パストラバーサルに悪用される
            // subdirDateFormat が設定されている場合は、サブディレクトリを含む保存済みの値を許可する
            if (isset($data[$name]) && is_string($data[$name]) && $data[$name] !== '' && !$this->isValidStoredFileName($data[$name])) {
                $data[$name] = '';
            }
            if (!empty($data[$name]) && (is_array($data[$name]) || $data[$name] instanceof \Laminas\Diactoros\UploadedFile)) {
                $uploadFile = $data[$name];
                $clientFileName = $uploadFile->getClientFilename();
                $storedFileName = ($oldEntity && is_string($oldEntity->{$name}))? basename($oldEntity->{$name}) : '';
                $file = [
                    'name' => ($clientFileName !== null && $clientFileName === $storedFileName)?
                        $clientFileName : self::normalizeFileName($clientFileName),
                    'size' => $uploadFile->getSize(),
                    'type' => $uploadFile->getClientMediaType(),
                    'error' => $uploadFile->getError(),
                    'tmp_name' => ($uploadFile->getError() === UPLOAD_ERR_OK)? $uploadFile->getStream()->getMetadata('uri') : '',
                    'ext' => self::getExtFromUpload($uploadFile->getClientMediaType(), $uploadFile->getClientFilename())
                ];
                $file['uploadable'] = $this->isUploadable($setting['type'], $uploadFile->getClientMediaType(), $file);
                if (isset($file['error']) && (int)$file['error'] === UPLOAD_ERR_NO_FILE) {
                    if (isset($data[$name . '_'])) {
                        // 新しいデータが送信されず、既存データを引き継ぐ場合は、元のフィールド名に戻す
                        $data[$name] = $data[$name . '_'];
                    } else {
                        $data[$name] = '';
                    }
                } else {
                    // =========================================================================
                    // フィールドには、UploadedFileクラスが入っているが、そのままだとMarshallerによって
                    // 型変換エラーを引き起こしてしまう。
                    // また、バリデーションでの判定を行う必要があるため、一旦、配列の情報として引き渡しておく。
                    // 配列の場合、Marshaller では、エラーとはならないが、一旦、フィールドの値が null と
                    // なってしまう。
                    // そのため、afterSave で、再度、ファイル情報を取得して、保存する。
                    // =========================================================================
                    $data[$name] = $file;
                }
                if (isset($data[$setting['name'] . '_'])) unset($data[$setting['name'] . '_']);
            }
            if (isset($data[$name . '_delete'])) {
                $file['delete'] = $data[$name . '_delete'];
            } else {
                $file['delete'] = null;
            }
            $files[$name] = $file;
        }
        $data['_bc_upload_id'] = $this->bcUploadId++;
        $this->setUploadingFiles($files, $data['_bc_upload_id']);
        return $data;
    }

    /**
     * リクエストされたデータを処理しやすいようにセットアップする
     * $data は参照渡し
     * @param ArrayObject|array $data
     * @checked
     * @unitTest
     * @noTodo
     */
    public function setupTmpData($data)
    {
        foreach($this->settings['fields'] as $setting) {
            $name = $setting['name'];

            // _tmp値が存在し、かつ新しいファイルがアップロードされていない場合のみ、セッションから復元
            // 新しいファイルがアップロードされている場合は、そちらを優先してセッション復元をスキップ
            // UPLOAD_ERR_OK で判定することで、環境依存の /tmp/ パスに依存しない
            $hasNewFile = !empty($data[$name])
                && is_array($data[$name])
                && isset($data[$name]['error'])
                && (int)$data[$name]['error'] === UPLOAD_ERR_OK
                && !empty($data[$name]['name'])
                && !empty($data[$name]['tmp_name']);

            if (isset($data[$name . '_tmp']) && !$hasNewFile && $this->moveFileSessionToTmp($data, $name)) {
                $data[$setting['name']] = $this->getUploadingFiles($data['_bc_upload_id'])[$setting['name']];
                // セッションに一時ファイルが保存されている場合は復元する
                // 注: _tmp値は削除せず保持（バリデーションエラー時のrollbackFileで使用）
                // unset($data[$setting['name'] . '_tmp']);
            }
        }
    }

    /**
     * アップロード可能か判定
     *
     * @param array|string $fileType
     * @param string $contentType
     * @param string|array $fileName
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isUploadable($fileType, $contentType, $file)
    {
        // 実行系拡張子は設定に関わらず無条件で拒否する（Webシェル設置によるRCE対策）
        if (!empty($file['name']) && $this->isDeniedFile($file['name'])) {
            return false;
        }
        if (!empty($file) && is_array($file) && (int)@$file['error'] === 0 && $file['name'] && $file['tmp_name']) {
            // タイプ別除外
            $targets = [];
            if ($fileType === 'image') {
                $targets = $this->imgExts;
            } elseif (is_array($fileType)) {
                $targets = $fileType;
            } elseif ($fileType !== 'all') {
                $targets = [$fileType];
            }
            if ($targets && !in_array(self::getExtFromUpload($contentType, $file['name']), $targets)) {
                $uploadable = false;
            } else {
                $uploadable = true;
            }
        } else {
            $uploadable = false;
        }
        return $uploadable;
    }

    /**
     * 実行され得る拒否拡張子を含むファイル名か判定する
     *
     * 多重拡張子（例: shell.php.jpg）でも検出できるよう、ファイル名のドット区切り全要素を検査する。
     *
     * @param string $fileName
     * @return bool
     * @noTodo
     */
    public function isDeniedFile($fileName)
    {
        if (empty($fileName)) return false;
        $parts = explode('.', strtolower(basename($fileName)));
        array_shift($parts); // ファイル名本体を除き、拡張子要素のみを検査対象にする
        foreach($parts as $part) {
            if (in_array($part, $this->deniedExts, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * アップロードディレクトリにスクリプト実行を禁止する .htaccess を設置する
     *
     * webroot/files 配下は .gitignore 対象でリポジトリに同梱できないため、
     * ディレクトリ作成時にフレームクワークが生成する。Apache でのみ有効（nginx 等では無視され実害なし）。
     * PHP 側の拡張子ハードブロックと併用する多層防御。
     *
     * @param string $dir
     * @return void
     * @noTodo
     */
    public function putDenyExecutionHtaccess($dir)
    {
        if (empty($dir) || !is_dir($dir)) return;
        $htaccess = rtrim($dir, '/' . DS) . DS . '.htaccess';
        if (file_exists($htaccess)) return;
        $content = '# baserCMS: アップロードディレクトリでのスクリプト実行を禁止する（RCE対策）' . "\n"
            . '<FilesMatch "(?i)\.(php|php3|php4|php5|php7|php8|phtml|phps|pht|phar|cgi|pl|py|asp|aspx|jsp)$">' . "\n"
            . '    <IfModule mod_authz_core.c>' . "\n"
            . '        Require all denied' . "\n"
            . '    </IfModule>' . "\n"
            . '    <IfModule !mod_authz_core.c>' . "\n"
            . '        Order allow,deny' . "\n"
            . '        Deny from all' . "\n"
            . '    </IfModule>' . "\n"
            . '</FilesMatch>' . "\n";
        @file_put_contents($htaccess, $content);
    }

    /**
     * ファイル群を保存する
     *
     * @param EntityInterface $entity
     * @checked
     * @noTodo
     * @unitTest
     */
    public function saveFiles($entity)
    {
        $files = $this->getUploadingFiles($entity->_bc_upload_id);
        $this->uploaded = false;
        foreach($this->settings['fields'] as $setting) {
            $file = $files[$setting['name']] ?? [];
            $result = $this->saveFileWhileChecking($setting, $file, $entity);
            if ($result) {
                $files[$setting['name']] = $result;
                if (!empty($files[$setting['name']]['name'])) {
                    $entity->{$setting['name']} = $files[$setting['name']]['name'];
                }
            }
            // 保存完了後は tmp セッションを削除（セッション肥大化防止）
            $tmpValue = $entity->get($setting['name'] . '_tmp');
            if ($tmpValue) {
                $sessionKey = str_replace(['.', '/'], ['_', '_'], $tmpValue);
                $this->Session->delete('Upload.' . $sessionKey);
            }
        }
        $this->setUploadingFiles($files, $entity->_bc_upload_id);
    }

    /**
     * 保存対象かチェックしながらファイルを保存する
     * @param array $setting
     * @param array $file
     * @param array $options
     *    - deleteTmpFiles : 一時ファイルを削除するかどうか
     * @return array|false $file
     * @checked
     * @noTodo
     * @unitTest
     */
    public function saveFileWhileChecking($setting, $file, $entity, $options = [])
    {
        if (empty($file['uploadable'])) return false;
        $options = array_merge([
            'deleteTmpFiles' => true
        ], $options);
        if ($setting['getUniqueFileName']) {
            $file['name'] = $this->getUniqueFileName($setting, $file, $entity);
        }
        $fileName = $this->saveFile($setting, $file);
        if ($fileName) {
            $file['name'] = $fileName;
            if (($setting['type'] == 'all' || $setting['type'] == 'image') && !empty($setting['imagecopy']) && in_array($file['ext'], $this->imgExts)) {
                $this->copyImages($setting, $file);
            }
            if (!empty($setting['imageresize'])) {
                $filePath = $this->savePath . $fileName;
                $this->resizeImage($filePath, $filePath, $setting['imageresize']['width'], $setting['imageresize']['height'], $setting['imageresize']['thumb']);
            }
            if ($options['deleteTmpFiles']) {
                @unlink($file['tmp_name']);
            }
            $this->uploaded = true;
        } else {
            $file['name'] = '';
        }
        return $file;
    }

    /**
     * ファイルを保存する
     *
     * @param array $setting 画像保存対象フィールドの設定
     * @param array $file
     * @return string|false ファイル名
     * @checked
     * @noTodo
     * @unitTest
     */
    public function saveFile($setting, $file)
    {
        if (empty($file['tmp_name'])) return false;
        $fileName = $this->getSaveFileName($setting, $file);
        $filePath = $this->savePath . $fileName;

        // .htaccessは保存させない
        if (preg_match('/\.htaccess$/is', $fileName)) {
            return false;
        }

        // 実行系拡張子は設定に関わらず無条件で拒否する（Webシェル設置によるRCE対策）。
        // 元のアップロード名・保存名の双方を検査し、多重拡張子も弾く。
        if ($this->isDeniedFile($file['name'] ?? '') || $this->isDeniedFile($fileName)) {
            return false;
        }

        $this->rotateImage($file['tmp_name']);
        if (copy($file['tmp_name'], $filePath)) {
            chmod($filePath, BcFolder::getFilePermission());
            return $fileName;
        } else {
            return false;
        }
    }

    /**
     * 削除対象かチェックしながらファイル群を削除する
     * @param EntityInterface $newEntity
     * @param bool $force
     * @checked
     * @noTodo
     * @unitTest
     */
    public function deleteFiles($oldEntity, $newEntity, $force = false)
    {
        $files = $this->getUploadingFiles($newEntity->_bc_upload_id);
        foreach($this->settings['fields'] as $setting) {
            $file = $files[$setting['name']] ?? [];
            $newEntity = $this->deleteFileWhileChecking($setting, $file, $newEntity, $oldEntity, $force);
        }
        return $newEntity;
    }

    /**
     * 削除対象かチェックしながらファイルを削除する
     *
     * @param string $name
     * @param array $file
     * @param array $setting
     * @param EntityInterface $newEntity
     * @param EntityInterface $oldEntity
     * @checked
     * @noTodo
     * @unitTest
     */
    public function deleteFileWhileChecking($setting, $file, $newEntity, $oldEntity, $force = false)
    {
        if ((!empty($file['delete']) || $force) && !empty($oldEntity->{$setting['name']})) {
            // 他のレコードが同じファイルを使っている場合は、ファイルを残す
            if (!empty($setting['shared']) && $this->isUsedByOthers($setting, $oldEntity)) {
                // レコードの削除時は値もそのまま残し、画像だけの削除時は値を空にする
                if (!$force) $newEntity->{$setting['name']} = '';
                return $newEntity;
            }
            $file = $oldEntity->{$setting['name']};
            if (method_exists($oldEntity, 'isLimited') && $oldEntity->isLimited()) {
                $file = 'limited' . DS . $file;
            }
            $this->deleteFile($setting, $file);
            $newEntity->{$setting['name']} = '';
        }
        return $newEntity;
    }

    /**
     * 他のレコードが同じファイルを使っているかどうか
     *
     * ゴミ箱に入っているレコードも、戻したときにファイルが必要になるため対象に含める
     *
     * @param array $setting
     * @param EntityInterface $entity
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isUsedByOthers(array $setting, EntityInterface $entity): bool
    {
        $alias = $this->table->getAlias();
        return !$this->table->find()
            ->applyOptions(['withDeleted'])
            ->where([
                $alias . '.' . $setting['name'] => $entity->{$setting['name']},
                $alias . '.id <>' => $entity->id
            ])
            ->all()
            ->isEmpty();
    }

    /**
     * 共有しているファイルの変更を、同じファイルを使う参照側のレコードに反映する
     *
     * フィールドの設定 `shared` には、参照元の ID を持つカラム名を配列で指定する（例: エイリアスの alias_id）
     * 参照元でファイルを差し替え・削除したとき、変更前と同じファイルを使う参照側のレコードの値を変更後の値にそろえ、
     * 使うレコードがなくなった変更前のファイルを削除する
     *
     * @param EntityInterface $oldEntity 変更前のエンティティ
     * @param EntityInterface $newEntity 変更後のエンティティ
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function syncSharedFiles(EntityInterface $oldEntity, EntityInterface $newEntity): void
    {
        foreach($this->settings['fields'] as $setting) {
            if (empty($setting['shared'])) continue;
            $name = $setting['name'];
            $oldValue = $oldEntity->{$name};
            $newValue = $newEntity->{$name} ?? '';
            if (!$oldValue || !is_string($newValue) || $oldValue === $newValue) continue;
            $this->table->updateAll([$name => $newValue], [
                $name => $oldValue,
                'OR' => array_fill_keys((array)$setting['shared'], $newEntity->id)
            ]);
            if (!$this->isUsedByOthers($setting, $oldEntity)) {
                $this->deleteFile($setting, $oldValue);
            }
        }
    }

    /**
     * ファイルを削除する
     *
     * @param array $setting 保存対象フィールドの設定
     *  - prefix : 対象のファイルの接頭辞
     *  - suffix : 対象のファイルの接尾辞
     * @param string $file
     * @param boolean $delImagecopy
     * @return boolean
     * @checked
     * @noTodo
     * @unitTest
     */
    public function deleteFile($setting, $file, $delImagecopy = true)
    {
        if (!$file || is_array($file)) return true;
        $prefix = (!empty($setting['prefix']))? $setting['prefix'] : '';
        $suffix = (!empty($setting['suffix']))? $setting['suffix'] : '';
        $pathinfo = pathinfo($file);
        $ext = $pathinfo['extension'];
        $filePath = $this->savePath . $prefix . preg_replace("/\." . $ext . "$/is", '', $file) . $suffix . '.' . $ext;
        if (!empty($setting['imagecopy']) && $delImagecopy) {
            foreach($setting['imagecopy'] as $copy) {
                $this->deleteFile($copy, $file, false);
            }
        }
        if (file_exists($filePath)) {
            return unlink($filePath);
        }
        return true;
    }

    /**
     * セッションに保存されたファイルデータをファイルとして保存する
     *
     * @param ArrayObject $data
     * @param string $fieldName
     * @return boolean
     * @checked
     * @noTodo
     * @unitTest
     */
    public function moveFileSessionToTmp($data, $fieldName)
    {
        $fileName = $data[$fieldName . '_tmp'];
        $sessionKey = str_replace(['.', '/'], ['_', '_'], $fileName);
        $tmpName = $this->savePath . $sessionKey;
        $fileData = $this->Session->read('Upload.' . $sessionKey . '.data');

        // セッションにデータが存在しない場合は処理をスキップ
        if ($fileData === null) {
            return false;
        }

        $fileData = base64_decode($fileData);
        $fileType = $this->Session->read('Upload.' . $sessionKey . '.type');

        // 注: バリデーションエラーが繰り返される場合に備えて、セッションは削除しない
        // 保存成功時に削除される（BcFileUploader::saveFiles() → BcFileUploader::deleteFiles()）
        // $this->Session->delete('Upload.' . $sessionKey);

        // サイズを取得
        if (ini_get('mbstring.func_overload') & 2 && function_exists('mb_strlen')) {
            $fileSize = mb_strlen($fileData, 'ASCII');
        } else {
            $fileSize = strlen($fileData);
        }

        if ($fileSize == 0) {
            return false;
        }

        // ファイルを一時ファイルとして保存
        $file = new BcFile($tmpName);
        $file->create();
        $file->write($fileData);

        // アップロードされたデータとしてデータを復元する
        $uploadInfo['error'] = 0;
        $uploadInfo['name'] = $fileName;
        $uploadInfo['tmp_name'] = $tmpName;
        $uploadInfo['size'] = $fileSize;
        $uploadInfo['type'] = $fileType;
        $uploadInfo['uploadable'] = true;
        $uploadInfo['ext'] = self::getExtFromUpload($fileType, $fileName);
        $uploadedFile[$fieldName] = $uploadInfo;

        // 一時ファイルを一度に複数扱う場合に1ファイルしかアップロードされない問題への対応
        // 例: メールフォームのファイルフィールドなど
        $uploadedFile = array_merge($this->getUploadingFiles($data['_bc_upload_id']), $uploadedFile);

        $this->setUploadingFiles($uploadedFile, $data['_bc_upload_id']);
        return true;
    }

    /**
     * 保存用ファイル名を取得する
     *
     * @param array $setting
     * @param array $file
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getSaveFileName($setting, $file)
    {
        if (empty($file['name'])) return '';
        $name = $file['name'];
        $ext = $file['ext'];
        $prefix = (!empty($setting['prefix']))? $setting['prefix'] : '';
        $suffix = (!empty($setting['suffix']))? $setting['suffix'] : '';
        $pathinfo = pathinfo($name);
        $basename = $pathinfo['filename'];
        $fileName = $prefix . $basename . $suffix . '.' . $ext;
        if ($this->isFileExists($fileName)) {
            if (preg_match('/(.+_)([0-9]+)$/', $basename, $matches)) {
                $basename = $matches[1] . ((int)$matches[2] + 1);
            } else {
                $basename = $basename . '_1';
            }
            $file['name'] = $basename . '.' . $ext;
            $fileName = $this->getSaveFileName($setting, $file);
        }
        return $fileName;
    }

    /**
     * 画像をExif情報を元に正しい確度に回転する
     *
     * @param $file
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function rotateImage($file)
    {
        if (!extension_loaded("exif")) {
            return false;
        }
        $exif = @exif_read_data($file);
        if (empty($exif) || empty($exif['Orientation'])) {
            return true;
        }
        switch($exif['Orientation']) {
            case 3:
                $angle = 180;
                break;
            case 6:
                $angle = 270;
                break;
            case 8:
                $angle = 90;
                break;
            default:
                return true;
        }
        $imgInfo = getimagesize($file);
        $imageType = $imgInfo[2];
        // 元となる画像のオブジェクトを生成
        switch($imageType) {
            case IMAGETYPE_GIF:
                $srcImage = imagecreatefromgif($file);
                break;
            case IMAGETYPE_JPEG:
                $srcImage = imagecreatefromjpeg($file);
                break;
            case IMAGETYPE_PNG:
                $srcImage = imagecreatefrompng($file);
                break;
            default:
                return false;
        }
        $rotate = imagerotate($srcImage, $angle, 0);
        switch($imageType) {
            case IMAGETYPE_GIF:
                imagegif($rotate, $file);
                break;
            case IMAGETYPE_JPEG:
                imagejpeg($rotate, $file, 100);
                break;
            case IMAGETYPE_PNG:
                imagepng($rotate, $file);
                break;
            default:
                return false;
        }
        // PHP 8.5 で imagedestroy() は非推奨（8.0 以降 GdImage はオブジェクトで GC 管理）。参照を外して解放する
        unset($srcImage);
        unset($rotate);
        return true;
    }

    /**
     * 画像をコピーする
     *
     * @param array $setting 画像保存対象フィールドの設定
     * @return boolean
     * @checked
     * @noTodo
     * @unitTest
     */
    public function copyImage($setting, $file)
    {
        $prefix = (!empty($setting['prefix']))? $setting['prefix'] : '';
        $suffix = (!empty($setting['suffix']))? $setting['suffix'] : '';
        $basename = preg_replace("/\." . $file['ext'] . "$/is", '', $file['name']);
        $filePath = $this->savePath . $prefix . $basename . $suffix . '.' . $file['ext'];
        if (!empty($setting['thumb'])) {
            $thumb = $setting['thumb'];
        } else {
            $thumb = false;
        }
        return $this->resizeImage($file['tmp_name'], $filePath, $setting['width'], $setting['height'], $thumb);
    }

    /**
     * 画像ファイルをコピーする
     * リサイズ可能
     *
     * @param string $source コピー元のパス
     * @param string $distination コピー先のパス
     * @param int $width 横幅
     * @param int $height 高さ
     * @param boolean $thumb サムネイルとしてコピーするか
     * @return boolean
     * @checked
     * @noTodo
     * @unitTest
     */
    public function resizeImage($source, $distination, $width = 0, $height = 0, $thumb = false)
    {
        if ($width > 0 || $height > 0) {
            $imageresizer = new Imageresizer();
            $ret = $imageresizer->resize($source, $distination, $width, $height, $thumb);
        } else {
            $ret = copy($source, $distination);
        }
        if ($ret) {
            chmod($distination, BcFolder::getFilePermission());
        }
        return $ret;
    }

    /**
     * 画像のサイズを取得
     *
     * 指定したパスにある画像のサイズを配列(高さ、横幅)で返す
     *
     * @param string $path 画像のパス
     * @return mixed array / false
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getImageSize($path)
    {
        $imginfo = getimagesize($path);
        if ($imginfo) {
            return ['width' => $imginfo[0], 'height' => $imginfo[1]];
        }
        return false;
    }

    /**
     * 全フィールドのファイル名をフィールド値ベースのファイル名に変更する
     *
     * @param EntityInterface $entity
     * @param bool $copy
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function renameToBasenameFields($entity, $copy = false)
    {
        if (!$copy) {
            $files = $this->getUploadingFiles($entity->_bc_upload_id);
        }
        foreach($this->settings['fields'] as $setting) {
            if ($copy) {
                $value = $this->renameToBasenameField($setting, ['name' => $entity->{$setting['name']}], $entity, $copy);
            } else {
                $value = $this->renameToBasenameField($setting, $files[$setting['name']], $entity, $copy);
            }
            if ($value !== false) {
                $entity->{$setting['name']} = $value;
            }
        }
    }

    /**
     * ファイル名をフィールド値ベースのファイル名に変更する
     *
     * @param array $setting
     * @param array $file
     * @param EntityInterface $entity
     * @param bool $copy
     * @return bool|mixed
     * @checked
     * @noTodo
     * @unitTest
     */
    public function renameToBasenameField($setting, $file, $entity, $copy = false)
    {
        if (empty($setting['namefield']) || empty($file) || !empty($file['delete'])) {
            return false;
        }
        $oldName = @$file['name'];
        if (!$oldName || is_array($oldName)) {
            return false;
        }
        if (!empty($file['ext'])) {
            $pathInfo = pathinfo($oldName);
            $oldName = $pathInfo['filename'] . '.' . $file['ext'];
        }
        $saveDir = $this->savePath;
        $saveDirInTheme = $this->getSaveDir(true);
        $oldSaveDir = '';
        if (file_exists($saveDir . $oldName)) {
            $oldSaveDir = $saveDir;
        } elseif ($saveDirInTheme !== false && file_exists($saveDirInTheme . $oldName)) {
            $oldSaveDir = $saveDirInTheme;
        } else {
            // 管理画面からの操作時など getSaveDir(true) が正しいテーマを参照しない場合に
            // コアフロントテーマの files ディレクトリも確認する（初期データ複製対応）
            $coreFrontThemeSaveDir = $this->getCoreFrontThemeSaveDir();
            if ($coreFrontThemeSaveDir && file_exists($coreFrontThemeSaveDir . $oldName)) {
                $oldSaveDir = $coreFrontThemeSaveDir;
            }
        }
        if (!$oldSaveDir || !file_exists($oldSaveDir . $oldName)) {
            return '';
        }
        $newName = $this->getFieldBasename($setting, $file, $entity);
        if (!$newName) {
            return false;
        }
        if ($oldName == $newName) {
            return false;
        }
        if (!empty($setting['imageresize'])) {
            $newName = $this->getFileName($setting['imageresize'], $newName);
        } else {
            $newName = $this->getFileName(null, $newName);
        }

        if (!$copy) {
            rename($oldSaveDir . $oldName, $saveDir . $newName);
        } else {
            copy($oldSaveDir . $oldName, $saveDir . $newName);
        }
        if (!empty($setting['imagecopy'])) {
            foreach($setting['imagecopy'] as $copysetting) {
                $oldCopyname = $this->getFileName($copysetting, $oldName);
                if (file_exists($oldSaveDir . $oldCopyname)) {
                    $newCopyname = $this->getFileName($copysetting, $newName);
                    if (!$copy) {
                        rename($oldSaveDir . $oldCopyname, $saveDir . $newCopyname);
                    } else {
                        copy($oldSaveDir . $oldCopyname, $saveDir . $newCopyname);
                    }
                }
            }
        }
        return str_replace(DS, '/', $newName);
    }

    /**
     * フィールドベースのファイル名を取得する
     *
     * @param array $setting
     * - namefield 対象となるファイルのベースの名前が格納されたフィールド名
     * - nameformat ファイル名のフォーマット
     * - name ファイル名の後に追加する名前
     * - nameadd nameを追加しないか
     * @param array $file ファイルの拡張子
     * @param EntityInterface $entity
     * @return mixed false / string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getFieldBasename($setting, $file, $entity)
    {
        if (empty($setting['namefield'])) return false;
        if (is_null($entity->{$setting['namefield']})) return false;
        $basename = $entity->{$setting['namefield']};
        if (!empty($setting['nameformat'])) {
            $basename = sprintf($setting['nameformat'], $basename);
        }
        if (!isset($setting['nameadd']) || $setting['nameadd'] !== false) {
            $basename .= '_' . $setting['name'];
        }
        $subdir = '';
        if (!empty($this->settings['subdirDateFormat'])) {
            $subdir .= date($this->settings['subdirDateFormat']);
            if (!preg_match('/\/$/', $subdir)) {
                $subdir .= '/';
            }
            $subdir = str_replace('/', DS, $subdir);
            $path = $this->savePath . $subdir;
            if (!is_dir($path)) {
                $Folder = new BcFolder($path);
                $Folder->create();
            }
        }
        if (empty($file['ext'])) {
            $pathInfo = pathinfo($entity->{$setting['name']});
            $file['ext'] = $pathInfo['extension'];
        }
        return $subdir . $basename . '.' . $file['ext'];
    }

    /**
     * ベースファイル名からプレフィックス付のファイル名を取得する
     *
     * @param array $setting
     * @param string $filename
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getFileName($setting, $filename)
    {
        if (empty($setting)) {
            return $filename;
        }

        $pathinfo = pathinfo($filename);
        $ext = $pathinfo['extension'];
        // プレフィックス、サフィックスを取得
        $prefix = '';
        $suffix = '';
        if (!empty($setting['prefix'])) {
            $prefix = $setting['prefix'];
        }
        if (!empty($setting['suffix'])) {
            $suffix = $setting['suffix'];
        }

        $basename = preg_replace("/\." . $ext . "$/is", '', $filename);
        return $prefix . $basename . $suffix . '.' . $ext;
    }

    /**
     * ファイル名からベースファイル名を取得する
     * @param array $setting
     * @param string $filename
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getBasename(array $setting, string $filename): string
    {
        $pattern = "/^" . $setting['prefix'] . "(.*?)" . $setting['suffix'] . "\.[a-zA-Z0-9]*$/is";
        if (preg_match($pattern, $filename, $maches)) {
            return $maches[1];
        } else {
            return '';
        }
    }

    /**
     * 一意のファイル名を取得する
     *
     * @param array $setting 一意の名前を取得する元となるフィールド名
     * @param array $file 対象のファイル
     * @param EntityInterface $entity
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getUniqueFileName(array $setting, array $file, EntityInterface $entity): string
    {
        if (!empty($this->settings['getUniqueFileName']) && method_exists($this->table, $this->settings['getUniqueFileName'])) {
            return $this->table->{$this->settings['getUniqueFileName']}($setting, $file, $entity);
        }
        if (!isset($file['name'])) return '';
        $ext = $file['ext'];
        $pathInfo = pathinfo($file['name']);
        $basename = $pathInfo['filename'];
        // 先頭が同じ名前のリストを取得し、後方プレフィックス付きのフィールド名を取得する
        $where = [$setting['name'] . ' LIKE' => $basename . '%' . $ext];
        if ($entity->id) {
            $where = array_merge($where, [$this->table->getAlias() . '.id <>' => $entity->id]);
        }
        $records = $this->table->find()->where($where)->select($setting['name'])->all()->toArray();
        $numbers = [];
        if ($records) {
            foreach($records as $data) {
                if (!empty($data[$setting['name']])) {
                    $_basename = preg_replace("/\." . $ext . "$/is", '', $data[$setting['name']]);
                    $lastPrefix = preg_replace('/^' . preg_quote($basename, '/') . '/', '', $_basename);
                    if (!$lastPrefix) {
                        $numbers[1] = 1;
                    } elseif (preg_match("/^__([0-9]+)$/s", $lastPrefix, $matches)) {
                        $numbers[$matches[1]] = true;
                    }
                }
            }
            if ($numbers) {
                $prefixNo = 1;
                while(true) {
                    if (!isset($numbers[$prefixNo])) break;
                    $prefixNo++;
                }
                if ($prefixNo == 1) {
                    return $basename . '.' . $ext;
                } else {
                    return $basename . '__' . ($prefixNo) . '.' . $ext;
                }
            } else {
                return $basename . '.' . $ext;
            }
        } else {
            return $basename . '.' . $ext;
        }
    }

    /**
     * コアフロントテーマの files 保存ディレクトリを取得する
     *
     * 管理画面からファイルを操作する場合など getSaveDir(true) が正しいテーマを
     * 参照できないケースのフォールバックとして使用する
     * （初期データのアイキャッチはコアフロントテーマ側に保存されているため）
     *
     * @return string|false
     */
    private function getCoreFrontThemeSaveDir(): string|false
    {
        $frontTheme = Configure::read('BcApp.coreFrontTheme');
        if (!$frontTheme) return false;
        $basePath = false;
        $themeCandidates = array_unique([
            $frontTheme,
            Inflector::camelize($frontTheme, '-'),
        ]);
        foreach ($themeCandidates as $themeCandidate) {
            try {
                $candidatePath = Plugin::path($themeCandidate) . 'webroot' . DS . 'files' . DS;
            } catch (\Throwable $e) {
                continue;
            }
            if (is_dir($candidatePath)) {
                $basePath = $candidatePath;
                break;
            }
        }
        if (!$basePath) return false;
        if ($this->settings['saveDir']) {
            return $basePath . $this->settings['saveDir'] . DS;
        }
        return $basePath;
    }

    /**
     * 保存先のフォルダを設定し、取得する
     * @param bool $isTheme
     * @param bool $limited
     * @return string|bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getSaveDir(bool $isTheme = false, bool $limited = false): bool|string
    {
        if (!$isTheme) {
            $basePath = WWW_ROOT . 'files' . DS;
        } else {
            $request = Router::getRequest();

            if (is_null($request)) return false;

            $site = $request->getAttribute('currentSite');
            if ($site && $site->theme) {
                $basePath = ROOT . DS . 'plugins' . DS . $site->theme . DS . 'webroot' . DS . 'files' . DS;
            } else {
                $basePath = BcUtil::getViewPath() . 'webroot' . DS . 'files' . DS;
            }
        }
        if ($limited) {
            $basePath = $basePath . $limited . DS;
        }
        if ($this->settings['saveDir']) {
            $saveDir = $basePath . $this->settings['saveDir'] . DS;
        } else {
            $saveDir = $basePath;
        }
        return $saveDir;
    }

    /**
     * ファイルが重複しているかをチェックする
     *
     * @param string $fileName
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isFileExists(string $fileName): bool
    {
        $duplicates = $this->existsCheckDirs;
        if ($duplicates) {
            // existsCheckDirが存在する場合
            foreach($duplicates as $dir) {
                if (file_exists($dir . DS . $fileName)) return true;
            }
        } else {
            // saveDirのみの場合
            if (file_exists($this->savePath . $fileName)) return true;
        }
        return false;
    }

    /**
     * アップロード中のフィールドにおいて既に存在する画像を全て削除する
     *
     * @param EntityInterface $oldEntity
     * @param bool $force
     * @checked
     * @noTodo
     * @unitTest
     */
    public function deleteExistingFiles($oldEntity, $force = false): void
    {
        if (!$oldEntity) return;
        $files = $this->getUploadingFiles($oldEntity->_bc_upload_id);
        if (!$files) return;
        foreach($files as $name => $file) {
            if (!empty($file['uploadable']) || $force) {
                $this->deleteExistingFile($name, $file, $oldEntity, $force);
            }
        }
    }

    /**
     * アップロード中のフィールドにおいて既に存在する画像を削除する
     *
     * @param string $name
     * @param array $file
     * @param EntityInterface $entity
     * @param bool $force
     * @checked
     * @noTodo
     * @unitTest
     */
    public function deleteExistingFile(string $name, array $file, EntityInterface $entity, bool $force = false)
    {
        if ((!empty($file['tmp_name']) || $force) && $entity->{$name}) {
            $setting = $this->settings['fields'][$name];
            // 他のレコードが同じファイルを使っている場合は、ファイルを残す
            if (!empty($setting['shared']) && $this->isUsedByOthers($setting, $entity)) return;
            $this->deleteFile($setting, $entity->{$name});
        }
    }

    /**
     * 画像をコピーする
     * @param array $setting
     * @param array $file
     * @checked
     * @noTodo
     * @unitTest
     */
    public function copyImages(array $setting, array $file): void
    {
        if (($setting['type'] == 'all' || $setting['type'] == 'image') && !empty($setting['imagecopy']) && in_array($file['ext'], $this->imgExts)) {
            foreach($setting['imagecopy'] as $copy) {
                $copy['name'] = $setting['name'];
                $this->copyImage($copy, $file);
            }
        }
    }

    /**
     * 実際にアップロードされた情報を保持する
     *
     * @param array $files
     * @checked
     * @noTodo
     * @unitTest
     */
    public function setUploadingFiles(array $files, $bcUploadId): void
    {
        // PHP 8.5 で null を配列オフセットに使うのは非推奨のため空文字に変換する（従来の暗黙変換と同等）
        $this->uploadingFiles[$bcUploadId ?? ''] = $files;
    }

    /**
     * 実際にアップロードされた情報を取得する
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getUploadingFiles($bcUploadId): array
    {
        // PHP 8.5 で null を配列オフセットに使うのは非推奨のため空文字に変換する（setUploadingFiles と整合）
        return $this->uploadingFiles[$bcUploadId ?? ''] ?? [];
    }

    /**
     * 一時ファイルとして保存する
     *
     * @param array $data
     * @param string $tmpId
     * @return false|EntityInterface
     * @checked
     * @noTodo
     * @unitTest
     */
    public function saveTmpFiles($data, $tmpId)
    {
        if (!$data) return false;
        $this->tmpId = $tmpId;
        $data = $this->setupRequestData($data);
        $files = $this->getUploadingFiles($data['_bc_upload_id']);
        $entity = new Entity($data);
        foreach($this->settings['fields'] as $setting) {
            $fileName = $this->saveTmpFile($setting, $files[$setting['name']], $entity);
            if ($fileName) {
                $entity[$setting['name']] = $files[$setting['name']] = $fileName;
                $entity[$setting['name'] . '_tmp'] = $entity[$setting['name']];
            } elseif ($fileName === false) {
                $entity[$setting['name']] = $files[$setting['name']] = '';
            }
        }
        // 削除するチェックボックスにチェックが入っている場合の処理
        foreach($files as $field => $value) {
            if (!empty($value['delete'])) {
                unset($entity[$field]);
            }
        }
        $this->setUploadingFiles($files, $data['_bc_upload_id']);
        return $entity;
    }

    /**
     * ファイルを保存する
     *
     * @param array $setting 画像保存対象フィールドの設定
     * @param array $file
     * @param EntityInterface $entity
     * @return string|false ファイル名
     * @checked
     * @noTodo
     * @unitTest
     */
    public function saveTmpFile($setting, $file, $entity)
    {
        if (empty($file['tmp_name'])) return '';
        if (!empty($file['error'])) {
            if ($file['error'] === UPLOAD_ERR_NO_FILE) {
                return '';
            } else {
                return false;
            }
        }
        // 実行系拡張子は設定に関わらず無条件で拒否する（Webシェル設置によるRCE対策）
        if ($this->isDeniedFile($file['name'] ?? '')) {
            return false;
        }
        $fileName = $this->getSaveTmpFileName($setting, $file, $entity);
        $this->rotateImage($file['tmp_name']);
        $name = str_replace(['.', '/'], ['_', '_'], $fileName);

        // 同フィールドの古い tmp セッションを削除（複数回アップロード時の旧エントリ蓄積を防ぐ）
        $oldTmp = $entity->get($setting['name'] . '_tmp');
        if ($oldTmp) {
            $oldSessionKey = str_replace(['.', '/'], ['_', '_'], $oldTmp);
            $this->Session->delete('Upload.' . $oldSessionKey);
        }

        $this->Session->write('Upload.' . $name, $setting);
        $this->Session->write('Upload.' . $name . '.type', $file['type']);
        $this->Session->write('Upload.' . $name . '.data', base64_encode(file_get_contents($file['tmp_name'])));
        return $fileName;
    }

    /**
     * 保存用ファイル名を取得する
     *
     * @param EntityInterface $entity
     * @param $setting
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getSaveTmpFileName($setting, $file, $entity)
    {
        if (!empty($setting['namefield'])) {
            if (empty($entity[$setting['namefield']])) {
                $entity[$setting['namefield']] = $this->tmpId;
            }
            $fileName = $this->getFieldBasename($setting, $file, $entity);

            // getFieldBasename()がfalseを返した場合（entity_idが空など）、
            // 代替のファイル名を生成（tmpId + フィールド名 + タイムスタンプ）
            if ($fileName === false) {
                // _bc_upload_idがある場合はそれを使用、なければ'tmp'を使用
                $tmpId = !empty($entity['_bc_upload_id']) ? $entity['_bc_upload_id'] : 'tmp';
                $unique = (string)hrtime(true);
                $fileName = $tmpId . '_' . $setting['name'] . '_' . $unique . '.' . $file['ext'];
            } else {
                // 一時ファイルの場合、ファイル名にタイムスタンプを追加してユニーク化
                // （バリデーションエラー時に新しいファイルをアップロードした際のブラウザキャッシュ問題を回避）
                $pathInfo = pathinfo($fileName);
                $dirname = $pathInfo['dirname'];
                $unique = (string)hrtime(true);
                if ($dirname === '.') {
                    $fileName = $pathInfo['filename'] . '_' . $unique . '.' . $pathInfo['extension'];
                } else {
                    $fileName = $dirname . '/' .
                                $pathInfo['filename'] . '_' .
                                $unique . '.' .
                                $pathInfo['extension'];
                }
            }
        } else {
            // namefieldが指定されていない場合
            $tmpId = !empty($entity['_bc_upload_id']) ? $entity['_bc_upload_id'] : 'tmp';
            $unique = (string)hrtime(true);
            $fileName = $tmpId . '_' . $setting['name'] . '_' . $unique . '.' . $file['ext'];
        }
        return $fileName;
    }

    /**
     * アップロードされているかどうか
     * @return false|mixed
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isUploaded()
    {
        return $this->uploaded ?? false;
    }

    /**
     * アップロード状態をリセット
     * @checked
     * @noTodo
     * @unitTest
     */
    public function resetUploaded()
    {
        $this->uploaded = false;
    }

    /**
     * ファイルアップロード対象のデータを元に戻す
     *
     * @param EntityInterface $entity
     * @param bool $force エラーがなくても強制実行する場合に true を指定
     * @checked
     * @noTodo
     * @unitTest
     */
    public function rollbackFile(EntityInterface $entity, bool $force = false)
    {
        if (!$force && !$entity->getErrors()) return;

        // バリデーションエラー時、アップロードされたファイルをセッションに保存して復元可能にする
        $uploadingFiles = $this->getUploadingFiles($entity->_bc_upload_id);

        foreach($this->settings['fields'] as $setting) {
            // 値を入れ直すとエラー状態がリセットされてしまうので改めてセットしなおす
            $error = $entity->getError($setting['name']);

            // 実際にユーザーが新規アップロードしたファイルかを判定
            // UPLOAD_ERR_OK で判定することで、環境依存の /tmp/ パスに依存しない
            // （セッションから復元されたファイルは error キーを持たないか UPLOAD_ERR_OK 以外になる）
            $isNewUpload = !empty($uploadingFiles[$setting['name']])
                && isset($uploadingFiles[$setting['name']]['error'])
                && (int)$uploadingFiles[$setting['name']]['error'] === UPLOAD_ERR_OK
                && !empty($uploadingFiles[$setting['name']]['name'])
                && !empty($uploadingFiles[$setting['name']]['tmp_name']);

            // 新しいファイルがアップロードされている場合：セッションを新規ファイルで更新
            if ($isNewUpload) {
                $tmpFileName = $this->saveTmpFile($setting, $uploadingFiles[$setting['name']], $entity);
                if ($tmpFileName) {
                    // _tmpサフィックスでファイル名を保持（次回のリクエストで復元用）
                    $entity->{$setting['name'] . '_tmp'} = $tmpFileName;
                }
            } else {
                // 新しいファイルがアップロードされていない場合：既存のセッション画像を保持
                // リクエストデータ（hidden フィールド）から_tmp値を取得
                // （getOriginal()ではなく、エンティティの現在の値を取得）
                $tmpValue = $entity->get($setting['name'] . '_tmp');

                if ($tmpValue) {
                    $entity->{$setting['name'] . '_tmp'} = $tmpValue;
                } else {
                    // フォールバック: getOriginal()でも試す（念のため）
                    $originalTmpValue = $entity->getOriginal($setting['name'] . '_tmp');
                    if ($originalTmpValue) {
                        $entity->{$setting['name'] . '_tmp'} = $originalTmpValue;
                    }
                }
            }

            $entity->{$setting['name']} = $entity->getOriginal($setting['name']);
            if ($error) $entity->setError($setting['name'], $error);
        }
    }

}
