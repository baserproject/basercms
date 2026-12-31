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

namespace BaserCore\Model\Table;

use ArrayObject;
use BaserCore\Error\BcBadRequestException;
use Cake\Chronos\Chronos;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Utility\Hash;
use Cake\Core\Configure;
use Cake\ORM\TableRegistry;
use BaserCore\Utility\BcUtil;
use Cake\Event\EventInterface;
use Cake\Validation\Validator;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;
use BaserCore\Annotation\UnitTest;
use BaserCore\Annotation\Note;
use BaserCore\Model\Entity\Content;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\ConnectionManager;

/**
 * Class ContentsTable
 * @property SitesTable $Sites
 */
class ContentsTable extends AppTable
{

    /**
     * Trait
     */
    use SoftDeleteTrait;

    /**
     * 論理削除フィールド名
     * @var string
     */
    protected $softDeleteField = 'deleted_date';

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
        $this->setTable('contents');
        $this->addBehavior('Tree', ['level' => 'level']);
        $this->addBehavior('BaserCore.BcUpload', [
            'saveDir' => "contents",
            'fields' => [
                'eyecatch' => [
                    'type' => 'image',
                    'namefield' => 'id',
                    'nameadd' => true,
                    'nameformat' => '%08d',
                    // エイリアスと連携サイトのコンテンツは、元のコンテンツと同じファイルを使う
                    // 元のコンテンツの ID を持つカラムを指定する
                    'shared' => ['alias_id', 'main_site_content_id'],
                    'imagecopy' => [
                        'thumb' => ['suffix' => '_thumb', 'width' => '300', 'height' => '300'],
                        'medium' => ['suffix' => '_midium', 'width' => '800', 'height' => '800']
                    ]
                ]
            ]]);
        $this->belongsTo('Sites', [
            'className' => 'BaserCore.Sites',
            'foreignKey' => 'site_id',
        ]);
        $this->belongsTo('Users', [
            'className' => 'BaserCore.Users',
            'foreignKey' => 'author_id',
        ]);
        $this->addBehavior('Timestamp');
    }

    /**
     * 関連データを更新する
     *
     * @var bool
     */
    public $updatingRelated = true;

    /**
     * システムデータを更新する
     *
     * @var bool
     */
    protected $updatingSystemData = true;

    /**
     * Implemented Events
     *
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    public function implementedEvents(): array
    {
        return [
            'Model.beforeMarshal' => 'beforeMarshal',
            'Model.beforeSave' => ['callable' => 'beforeSave', 'passParams' => true],
            'Model.afterSave' => ['callable' => 'afterSave', 'passParams' => true]
        ];
    }

    /**
     * Validation Default
     *
     * @param Validator $validator
     * @return Validator
     * @checked
     * @noTodo
     * @unitTest
     *
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->integer('id')
            ->allowEmptyString('id', null, 'create')
            ->numeric('id', __d('baser_core', 'IDに不正な値が利用されています。'), 'update')
            ->requirePresence('id', 'update', __d('baser_core', 'IDに不正な値が利用されています。'));

        $validator
            ->integer('site_id')
            ->requirePresence('site_id', 'create', __d('baser_core', 'content[site_id] フィールドが存在しません。'))
            ->notEmptyString('site_id', __d('baser_core', 'サイトIDを入力してください。'));

        $validator
            ->integer('parent_id')
            ->requirePresence('parent_id', 'create', __d('baser_core', 'content[parent_id] フィールドが存在しません。'))
            ->allowEmptyString('parent_id', __d('baser_core', '親フォルダを入力してください。'), function(array $context) {
                return (isset($context['data']['id']) && $context['data']['id'] === 1);
            });

        $validator
            ->scalar('name')
            ->requirePresence('name', 'create', __d('baser_core', 'content[name] フィールドが存在しません。'))
            ->maxLength('name', 230, __d('baser_core', '名前は230文字以内で入力してください。'))
            ->add('name', 'notBlankIfNonTop', [
                'rule' => 'notBlank',
                'on' => function ($context) {
                    return !empty($context['data']['parent_id']);
                },
                'message' => __d('baser_core', 'URLを入力してください。')
            ])
            ->add('name', [
                'bcUtileUrlencodeBlank' => [
                    'rule' => ['bcUtileUrlencodeBlank'],
                    'provider' => 'bc',
                    'message' => __d('baser_core', 'URLはスペース、全角スペース及び、指定の記号(\\\'|`^"(){}[];/?:@&=+$,%<>#!)だけの名前は付けられません。')
                ]
            ])
            ->add('name', [
                'duplicateRelatedSiteContent' => [
                    'rule' => [$this, 'duplicateRelatedSiteContent'],
                    'message' => __d('baser_core', '連携しているサブサイトでスラッグが重複するコンテンツが存在します。重複するコンテンツのスラッグ名を先に変更してください。'),
                ]
            ]);
        $validator
            ->scalar('title')
            ->requirePresence('title', 'create', __d('baser_core', 'content[title] フィールドが存在しません。'))
            ->notEmptyString('title', __d('baser_core', 'タイトルを入力してください。'))
            ->maxLength('title', 230, __d('baser_core', 'タイトルは230文字以内で入力してください。'))
            ->regex('title', '/\A(?!.*(\t)).*\z/', __d('baser_core', 'タイトルはタブを含む名前は付けられません。'))
            ->add('title', [
                'bcUtileUrlencodeBlank' => [
                    'rule' => ['bcUtileUrlencodeBlank'],
                    'provider' => 'bc',
                    'message' => __d('baser_core', 'タイトルはスペース、全角スペース及び、指定の記号(\\\'|`^"(){}[];/?:@&=+$,%<>#!)だけの名前は付けられません。')
                ]
            ]);
        $validator
            ->allowEmptyString('eyecatch')
            ->add('eyecatch', [
                'fileCheck' => [
                    'rule' => ['fileCheck', BcUtil::convertSize(ini_get('upload_max_filesize'))],
                    'provider' => 'bc',
                    'message' => __d('baser_core', 'ファイルのアップロードに失敗しました。')
                ]
            ])
            ->add('eyecatch', [
                'fileExt' => [
                    'rule' => ['fileExt', ['gif', 'jpg', 'jpeg', 'jpe', 'jfif', 'png']],
                    'provider' => 'bc',
                    'message' => __d('baser_core', '許可されていないファイルです。')
                ]
            ]);
        $validator
            ->add('self_publish_begin', [
                'dateTime' => [
                    'rule' => ['dateTime'],
                    'message' => __d('baser_core', '公開開始日に不正な文字列が入っています。')
                ]
            ])
            ->allowEmptyDateTime('self_publish_begin');

        $validator
            ->add('self_publish_end', [
                'dateTime' => [
                    'rule' => ['dateTime'],
                    'message' => __d('baser_core', '公開終了日に不正な文字列が入っています。')
                ]
            ])
            ->allowEmptyDateTime('self_publish_end')
            ->add('self_publish_end', [
                'checkDateAfterThan' => [
                    'rule' => ['checkDateAfterThan', 'self_publish_begin'],
                    'provider' => 'bc',
                    'message' => __d('baser_core', '公開終了日は、公開開始日より新しい日付で入力してください。')
                ]
            ]);
        $validator
            ->add('created_date', [
                'dateTime' => [
                    'rule' => ['dateTime'],
                    'message' => __d('baser_core', '作成日が正しくありません。')
                ]
            ])
            ->requirePresence('created_date', 'create', __d('baser_core', '作成日がありません。'))
            ->notEmptyDateTime('created_date', __d('baser_core', '作成日が空になってます。'));
        $validator
            ->add('modified_date', [
                'dateTime' => [
                    'rule' => ['dateTime'],
                    'message' => __d('baser_core', '更新日が正しくありません。')
                ]
            ])
            ->notEmptyDateTime('modified_date', __d('baser_core', '更新日が空になってます。'), 'update');
        // 新規作成時、プラグインと種類が登録済みのコンテンツの種類か確かめる
        // （不正な値で保存されると、以後そのコンテンツの操作がエラーになるため）
        foreach(['plugin', 'type'] as $field) {
            $validator->add($field, 'registeredContentType', [
                'rule' => [$this, 'registeredContentType'],
                'on' => 'create',
                'message' => __d('baser_core', 'コンテンツのプラグインまたは種類に不正な値が指定されています。')
            ]);
        }
        return $validator;
    }

    /**
     * プラグインと種類の組み合わせが、登録済みのコンテンツの種類かどうか
     *
     * @param mixed $value
     * @param array $context
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function registeredContentType($value, array $context): bool
    {
        $plugin = $context['data']['plugin'] ?? null;
        $type = $context['data']['type'] ?? null;
        // プラグインの指定がない場合は確かめない
        if ($plugin === null) return true;
        if (!is_string($plugin) || !is_string($type)) return false;
        $items = Configure::read('BcContents.items');
        return isset($items[$plugin][$type]);
    }

    /**
     * 最大のバイト数チェック
     * - 対象となる値のサイズが、指定した最大値より短い場合、true を返す
     *
     * @param mixed $value 対象となる値
     * @param int $max バイト数の最大値
     * @return boolean
     * @checked
     * @noTodo
     * @unitTest
     */
    public static function notEmptyString($value, $max)
    {
        $value = (is_array($value))? current($value) : $value;
        $byte = strlen($value);
        return ($byte <= $max);
    }

    /**
     * メインサイトのコンテンツと連携しているサブサイトで、URL が重複するコンテンツがないか確認する
     *
     * - 新規の際は、同じ URL のコンテンツが存在するだけでエラー
     * - 編集の際は、名前か親フォルダを変えるときだけ確認し、
     *   alias_id と main_site_content_id のどちらも自身の ID でないコンテンツが存在する場合エラー
     * - フォルダ同士はそのまま連携するため、エラーとしない
     *
     * @param mixed $check
     * @param array $context
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function duplicateRelatedSiteContent($check, array $context): bool
    {
        $data = $context['data'];
        $id = $data['id'] ?? null;
        if ($id) {
            $saved = $this->find()->select(['name', 'site_id', 'parent_id', 'plugin', 'type'])->where([$this->aliasField('id') => $id])->first();
            if ($saved) {
                // 一部の項目だけを更新する場合は、保存済みの値で補う
                $data += $saved->toArray();
                // もとから重複しているコンテンツでも、タイトルなどは変更できるようにする
                if ((string)$saved->name === (string)$check && (string)$saved->parent_id === (string)$data['parent_id']) return true;
            }
        }
        // 名前や親フォルダが空の場合（サイトのルートなど）や不正な値の場合は、ほかのチェックに任せる
        if (!is_scalar($check) || (string)$check === '') return true;
        if (!is_numeric($data['site_id'] ?? null) || !is_numeric($data['parent_id'] ?? null)) return true;
        if (!$this->Sites->isMain((int)$data['site_id'])) return true;

        $sites = $this->Sites->find()->where(['main_site_id' => $data['site_id'], 'relate_main_site' => true, 'status' => true])->all();
        if ($sites->isEmpty()) return true;
        $parent = $this->find()->select(['url'])->where([$this->aliasField('id') => $data['parent_id']])->first();
        if (!$parent) return true;

        // URL の末尾の / の有無を createUrl() にそろえる
        $plugin = $data['plugin'] ?? '';
        $type = $data['type'] ?? '';
        $isContentFolder = ($type === 'ContentFolder');
        $url = $this->pureUrl($parent->url, $data['site_id']) . $check;
        if ($isContentFolder || !Configure::read("BcContents.items.{$plugin}.{$type}.omitViewAction")) {
            $url .= '/';
        }
        foreach($sites as $site) {
            $prefix = $this->Sites->getPrefix($site->id);
            $conditions = [
                $this->aliasField('site_id') => $site->id,
                $this->aliasField('url') => ($prefix? '/' . $prefix : '') . $url,
            ];
            if ($isContentFolder) {
                $conditions[$this->aliasField('type') . ' <>'] = 'ContentFolder';
            }
            if ($id) {
                $conditions[] = ['OR' => [$this->aliasField('alias_id') . ' <>' => $id, $this->aliasField('alias_id') . ' IS' => null]];
                $conditions[] = ['OR' => [$this->aliasField('main_site_content_id') . ' <>' => $id, $this->aliasField('main_site_content_id') . ' IS' => null]];
            }
            if ($this->exists($conditions)) return false;
        }
        return true;
    }

    /**
     * Before Marshal
     *
     * @param EventInterface $event
     * @param ArrayObject $content
     * @param ArrayObject $options
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $content, ArrayObject $options)
    {
        // 入力チェックより前に ID を検索条件に使い、文字列を加工するため、ここで型を確かめる。
        // 不正な値のまま進むと、型変換の例外や TypeError となる
        $messages = [
            'id' => __d('baser_core', 'コンテンツの ID に不正な値が指定されています。'),
            'parent_id' => __d('baser_core', '親フォルダの ID に不正な値が指定されています。'),
            'title' => __d('baser_core', 'タイトルに不正な値が指定されています。'),
            'name' => __d('baser_core', '名前に不正な値が指定されています。'),
        ];
        foreach(['id', 'parent_id'] as $field) {
            if (!isset($content[$field]) || $content[$field] === '') continue;
            if (!is_scalar($content[$field]) || !ctype_digit((string)$content[$field])) {
                throw new BcBadRequestException($messages[$field]);
            }
        }
        foreach(['title', 'name'] as $field) {
            if (isset($content[$field]) && !is_scalar($content[$field])) {
                throw new BcBadRequestException($messages[$field]);
            }
        }
        // タイトルは強制的に255文字でカット
        if (!empty($content['title'])) {
            $content['title'] = mb_substr($content['title'], 0, 254, 'UTF-8');
        }
        $isNew = empty($content['id']) || !empty($options['firstCreate']);
        if ($isNew) {
            // IEのURL制限が2083文字のため、全て全角文字を想定し231文字でカット
            if (empty($content['name']) && !empty($content['title'])) {
                $content['name'] = BcUtil::urlencode(mb_substr($content['title'], 0, 230, 'UTF-8'));
            }
            if (!isset($content['self_status'])) {
                $content['self_status'] = false;
            }
            if (!isset($content['self_publish_begin'])) {
                $content['self_publish_begin'] = null;
            }
            if (!isset($content['self_publish_end'])) {
                $content['self_publish_end'] = null;
            }
            if (!isset($content['created_date'])) {
                $content['created_date'] = \Cake\I18n\DateTime::now();
            }
            if (!isset($content['site_root'])) {
                $content['site_root'] = 0;
            }
            if (!isset($content['exclude_search'])) {
                $content['exclude_search'] = 0;
            }
            if (!isset($content['author_id'])) {
                $user = BcUtil::loginUser();
                if ($user) $content['author_id'] = $user['id'];
            }
        } else {
            if (isset($content['name'])) {
                $old = $this->get($content['id']);
                $content['lft'] = $old->lft;
                $content['rght'] = $old->rght;
                if($content['name'] !== $old->name) {
                    $content['name'] = BcUtil::urlencode(mb_substr($content['name'], 0, 230, 'UTF-8'));
                }
            }
            if (empty($content['modified_date'])) {
                $content['modified_date'] = \Cake\I18n\DateTime::now();
            }
        }
        // name の 重複チェック＆リネーム
        if (!empty($content['name'])) {
            $contentId = null;
            if (!empty($content['id'])) {
                $contentId = $content['id'];
            }
            $content['name'] = $this->getUniqueName($content['name'], $content['parent_id'] ?? null, $contentId);
        }
    }

    /**
     * ゴミ箱のコンテンツを取得する
     * @param int $id
     * @return EntityInterface|array
     * @throws \Cake\Datasource\Exception\RecordNotFoundException
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getTrash($id)
    {
        return $this->findById($id)->applyOptions(['withDeleted'])->contain(['Sites'])->where(['Contents.deleted_date IS NOT NULL'])->firstOrFail();
    }

    /**
     * 一意の name 値を取得する
     *
     * @param string $name name フィールドの値
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getUniqueName($name, $parentId, $contentId = null)
    {

        // 先頭が同じ名前のリストを取得し、後方プレフィックス付きのフィールド名を取得する
        $query = $this->find()->where(['name LIKE' => $name . '%', 'site_root' => false]);
        if (isset($parentId)) $query = $query->andWhere(['parent_id' => $parentId]);
        if ($contentId) {
            $query = $query->andWhere(['Contents.id <>' => $contentId]);
        }
        $datas = $query->select('name')->orderBy('name')->all()->toArray();
        $datas = Hash::extract($datas, '{n}.name');
        $numbers = [];

        if ($datas) {
            foreach($datas as $data) {
                if ($name === $data) {
                    $numbers[1] = 1;
                } elseif (preg_match("/^" . preg_quote($name, '/') . "_([0-9]+)$/s", $data, $matches)) {
                    $numbers[$matches[1]] = true;
                }
            }
            if ($numbers) {
                $prefixNo = 1;
                while(true) {
                    if (!isset($numbers[$prefixNo])) {
                        break;
                    }
                    $prefixNo++;
                }
                if ($prefixNo == 1) {
                    return $name;
                } else {
                    return $name . '_' . ($prefixNo);
                }
            } else {
                return $name;
            }
        } else {
            return $name;
        }

    }

    /**
     * Before Save
     * @param EventInterface $event
     * @param EntityInterface $entity
     * @param ArrayObject $options
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function beforeSave(EventInterface $event, EntityInterface $entity, ArrayObject $options)
    {
        if (!empty($entity->name)) {
            $entity->name = $this->urlEncode(mb_substr(rawurldecode($entity->name), 0, 230, 'UTF-8'));
        }
    }

    /**
     * afterSave
     *
     * @param EventInterface $event
     * @param EntityInterface $entity
     * @param ArrayObject $options
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function afterSave(EventInterface $event, EntityInterface $entity, ArrayObject $options)
    {
        if ($this->updatingSystemData) {
            $this->updateSystemData($entity);
        }
        if ($this->updatingRelated) {
            // ゴミ箱から戻す場合、 type の定義がないが問題なし
            if (!empty($entity->type) && $entity->type == 'ContentFolder') {
                $this->updateChildren($entity->id);
            }
            $this->updateRelateSubSiteContent($entity);
        }
    }

    /**
     * 自データのエイリアスを削除する
     *
     * 全サイトにおけるエイリアスを全て削除
     *
     * @param EntityInterface $content
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function deleteAlias($content): void
    {
        if (empty($content->alias_id)) {
            $contents = $this->find()->select('id')->where(['Contents.alias_id' => $content->id])->applyOptions(['callbacks' => false]);
            if (!$contents->all()->isEmpty()) {
                // afterDelete・afterSaveのループを防ぐ
                foreach(['afterSave'] as $eventName) {
                    $event = $this->getEventManager()->matchingListeners($eventName);
                    if ($event) $this->getEventManager()->off('Model.' . $eventName);
                }
                foreach($contents as $content) {
                    $this->removeFromTree($content);
                    $this->hardDelete($content, ['callbacks' => false]);
                }
            }
        }
    }

    /**
     * URL用に文字列を変換する
     *
     *
     * @param $value
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    protected function urlEncode($value)
    {
        // 以前は「%XX%XX を含む値はエンコード済み」とみなして記号除去を省略していたが、
        // 二重に URL エンコードした値を送ると記号除去を迂回でき、表示時にデコードされて
        // 属性から脱出する格納型 XSS に悪用できた。エンコード済みかどうかに関係なく
        // 完全にデコードしてから記号を除去し、改めてエンコードする
        $value = (string)$value;
        for ($i = 0; $i < 5; $i++) {
            $decoded = rawurldecode($value);
            if ($decoded === $value) break;
            $value = $decoded;
        }
        return rawurlencode($this->textFormatting($value));
    }

    /**
     * できるだけ可読性を高める為、不要な記号は除外する
     *
     * @param $value
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    protected function textFormatting($value)
    {
        $value = str_replace([
            ' ', '　', '	', '\\', '\'', '|', '`', '^', '"', ')', '(', '}', '{', ']', '[', ';',
            '/', '?', ':', '@', '&', '=', '+', '$', ',', '%', '<', '>', '#', '!'
        ], '_', $value);
        $value = preg_replace('/\_{2,}/', '_', $value);
        $value = preg_replace('/(^_|_$)/', '', $value);
        return $value;
    }

    /**
     * メインサイトの場合、連携設定がされている子サイトのエイリアス削除する
     *
     * @param EntityInterface $content
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function deleteRelateSubSiteContent($content)
    {
        // 自身がエイリアスか確認し、エイリアスの場合は終了
        if (!$content->alias_id) {
            // メインサイトか確認し、メインサイトでない場合は終了
            if (is_null($content->site_id) || !$this->Sites->isMain($content->site_id)) {
                return;
            }
            // 連携設定となっている小サイトを取得
            $sites = $this->Sites->find()->where(['main_site_id' => $content->site_id, 'relate_main_site' => true]);
            if ($sites->all()->isEmpty()) {
                return;
            }
            // 同階層に同名のコンテンツがあるか確認
            foreach($sites as $site) {
                $contents = $this->find()->where(['site_id' => $site->id, 'main_site_content_id' => $content->id]);
                if (!$contents->all()->isEmpty()) {
                    $content = $contents->first();
                    // afterDelete・afterSaveのループを防ぐ
                    foreach(['afterSave', 'afterDelete'] as $eventName) {
                        $event = $this->getEventManager()->matchingListeners($eventName);
                        if ($event) $this->getEventManager()->off('Model.' . $eventName);
                    }
                    // 存在する場合は、自身のエイリアスかどうか確認し削除する
                    if ($content->alias_id == $content->id) {
                        $this->removeFromTree($content);
                        $this->hardDelete($content);
                    } elseif ($content->type == 'ContentFolder') {
                        $this->updateChildren($content->id);
                    }
                }
            }
        }
    }

    /**
     * メインサイトの場合、連携設定がされている子サイトのエイリアスを追加・更新する
     *
     * @param Content $data
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    protected function updateRelateSubSiteContent($data)
    {
        // 自身がエイリアスか確認し、エイリアスの場合は終了
        if (!empty($data->alias_id) || !isset($data->site_id)) {
            return true;
        }

        $isContentFolder = (bool)(!empty($data->type) && $data->type == 'ContentFolder');
        // メインサイトか確認し、メインサイトでない場合は終了
        if (!$this->Sites->isMain($data->site_id)) {
            return true;
        }
        // 連携設定となっている小サイトを取得
        $sites = $this->Sites->find()->where(['main_site_id' => $data->site_id, 'relate_main_site' => true]);
        if ($sites->all()->isEmpty()) {
            return true;
        }
        $_data = $this->findById($data->id)->applyOptions(['withDeleted'])->first();
        if ($_data) {
            $this->getEventManager()->off('Model.beforeMarshal');
            // 編集画面などから保存した場合は、サイトやユーザーの情報も読み込まれている
            // 含めたままにすると、新しいサイトなどとして登録しようとして入力チェックに失敗し、エイリアスを作成できないため除く
            $dataArray = $data->toArray();
            unset($dataArray['site'], $dataArray['user']);
            $data = $this->patchEntity($_data, $dataArray, ['validate' => false]);
        }

        // URLが空の場合はゴミ箱へ移動する処理のため、連携更新を行わない
        if (!$data->url) {
            return true;
        }
        $pureUrl = $this->pureUrl($data->url, $data->site_id);
        // 同階層に同名のコンテンツがあるか確認
        $result = true;
        foreach($sites as $site) {
            if (!$site->status) {
                continue;
            }
            $relatedContentName = $data->name;
            $relatedParentId = null;
            if (!$this->find()->select(['id'])->where(['site_id' => $site->id, 'site_root' => true])->first()) {
                continue;
            }
            if (!empty($data->site_root)) {
                $relatedContentName = $site->alias ?: $site->name ?: $data->name;
                $relatedParentId = $data->id;
            }
            $url = $pureUrl;
            $prefix = $this->Sites->getPrefix($site->id);
            if ($prefix) {
                $url = '/' . $prefix . $url;
            }
            $content = $this->find()->where([
                'site_id' => $site->id,
                'or' => [
                    'main_site_content_id' => $data->id,
                    'url' => $url
                ],
            ])->first();
            if ($content) {
                // 存在する場合は、自身のエイリアスかどうか確認し、エイリアスの場合は、公開状態とタイトル、説明文、アイキャッチ、更新日を更新
                // フォルダの場合も更新する
                if ($content->alias_id == $data->id || ($content->type == 'ContentFolder' && $isContentFolder)) {
                    $content->name = $relatedContentName;
                    $content->title = $data->title;
                    $content->self_status = $data->self_status;
                    $content->self_publish_begin = $data->self_publish_begin;
                    $content->self_publish_end = $data->self_publish_end;
                    $content->created_date = $data->created_date;
                    $content->modified_date = $data->modified_date;
                    $content->exclude_search = $data->exclude_search;
                    if (!empty($data->eyecatch)) {
                        $content->eyecatch = $data->eyecatch;
                    }
                    $url = $data->url;
                    if ($content->type == 'ContentFolder') {
                        $url = preg_replace('/\/[^\/]+\/$/', '/', $url);
                    }
                    if (is_null($relatedParentId)) {
                        $relatedParentId = $this->copyContentFolderPath($url, $site->id);
                    }
                    // 親フォルダを決められない場合は、親の無いノードになりツリー構造が壊れるため、今の場所に残す
                    if ($relatedParentId !== false) {
                        $content->parent_id = $relatedParentId;
                    }
                } else {
                    $content->name = $relatedContentName;
                }
            } else {
                // 存在しない場合はエイリアスを作成
                // フォルダの場合は実体として作成
                $content = clone($data);
                unset($content->id);
                unset($content->name);
                unset($content->url);
                unset($content->lft);
                unset($content->rght);
                unset($content->created_date);
                unset($content->modified_date);
                unset($content->created);
                unset($content->modified);
                unset($content->layout_template);
                $content->created_date = $content->created = \Cake\I18n\DateTime::now();
                $content->name = $relatedContentName;
                $content->main_site_content_id = $data->id;
                $content->site_id = $site->id;
                $url = $data->url;
                if ($content->type == 'ContentFolder') {
                    $url = preg_replace('/\/[^\/]+\/$/', '/', $url);
                    unset($content->entity_id);
                } else {
                    $content->alias_id = $data->id;
                }
                if (is_null($relatedParentId)) {
                    $relatedParentId = $this->copyContentFolderPath($url, $site->id);
                }
                // 親フォルダを決められない場合は、親の無いノードになりツリー構造が壊れるため、エイリアスを作らない
                if ($relatedParentId === false) {
                    continue;
                }
                $content->parent_id = $relatedParentId;
                $content = $this->newEntity($content->toArray(), ['validate' => false]);
            }
            // 作成・名前の変更・移動で、同じ場所に同名の別のコンテンツと並ぶ場合は、このサイトのコンテンツを作成・更新しない
            // 同じ URL のコンテンツは上の検索で見つかるため、新規作成で並ぶのは URL の末尾の / だけが違うフォルダとページ
            // 名前などを戻して保存すると、main_site_content_id が URL から計算し直されて切れ、重なりの解消後も連携されなくなるため保存しない
            if ($content->isDirty('name') || $content->isDirty('parent_id')) {
                // プラグインが検索に別のテーブルを結合することがあるため、列名にテーブル名を付ける
                $conditions = [
                    $this->aliasField('site_id') => $content->site_id,
                    $this->aliasField('parent_id') => $content->parent_id,
                    $this->aliasField('name') => $content->name,
                ];
                if (!$content->isNew()) {
                    $conditions[$this->aliasField('id') . ' <>'] = $content->id;
                }
                if ($this->exists($conditions)) {
                    continue;
                }
            }
            $this->offEvent('Model.afterSave');
            $savedContent = $this->save($content);
            if (!$savedContent || !$this->updateSystemData($savedContent)) {
                $result = false;
            }
            $this->onEvent('Model.afterSave');
        }
        return $result;
    }

    /**
     * 現在のフォルダのURLを元に別サイトにフォルダを生成する
     * 最下層のIDを返却する
     *
     * @param $currentUrl
     * @param $targetSiteId
     * @return bool|null
     * @checked
     * @unitTest
     * @noTodo
     */
    public function copyContentFolderPath($currentUrl, $targetSiteId)
    {

        $current = $this->find()->where(['url' => $currentUrl]);
        if ($current->all()->isEmpty()) {
            return false;
        } else {
            $currentId = $current->first()->id;
        }
        $prefix = $this->Sites->getPrefix($targetSiteId);
        $path = $this->find('path', for: $currentId)->toArray();
        if (!$path) {
            return false;
        }
        $url = '/';
        if ($prefix) {
            $url .= $prefix . '/';
        }
        unset($path[0]);
        $parentId = $this->Sites->getRootContentId($targetSiteId);
        /* @var ContentFoldersTable $contentFoldersTable */
        $contentFoldersTable = TableRegistry::getTableLocator()->get('BaserCore.ContentFolders');
        foreach($path as $currentContentFolder) {
            if ($currentContentFolder->type != 'ContentFolder') {
                break;
            }
            if ($currentContentFolder->site_root) {
                continue;
            }
            // findByUrl() は公開中のコンテンツしか探さず、非公開のフォルダを見落として同名のフォルダを作るため、
            // 同じ場所にある同名のページ（URL の末尾に / が無い）とフォルダ（/ がある）を、URL だけでまとめて探す
            $url .= $currentContentFolder->name;
            $sameNameIds = $this->find('list', keyField: 'url', valueField: 'id')
                ->where([$this->aliasField('site_id') => $targetSiteId, $this->aliasField('url') . ' IN' => [$url, $url . '/']])
                ->toArray();
            if (isset($sameNameIds[$url])) {
                return false;
            }
            $url .= '/';
            if (isset($sameNameIds[$url])) {
                $parentId = $sameNameIds[$url];
            } else {
                $contentFolder = $contentFoldersTable->patchEntity($contentFoldersTable->newEmptyEntity(), [
                    'content' => [
                        'name' => $currentContentFolder->name,
                        'title' => $currentContentFolder->title,
                        'parent_id' => $parentId,
                        'plugin' => 'BaserCore',
                        'type' => 'ContentFolder',
                        'site_id' => $targetSiteId,
                        'self_status' => true,
                        'created_date' => \Cake\I18n\DateTime::now()
                    ]
                ]);
                $result = $contentFoldersTable->save($contentFolder);
                if ($result) {
                    $parentId = $result->content->id;
                } else {
                    return false;
                }
            }
        }
        return $parentId;
    }

    /**
     * サブサイトのプレフィックスがついていない純粋なURLを取得
     *
     * @param string $url
     * @param int $siteId
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function pureUrl($url, $siteId)
    {
        if (empty($url)) {
            $url = '/';
        }
        $sites = TableRegistry::getTableLocator()->get('BaserCore.Sites');
        $site = $sites->findById($siteId)->first();
        return $site? $site->getPureUrl($url) : $url;
    }

    /**
     * Content data を作成して保存する
     *
     * @param array $content
     * @param string $plugin
     * @param string $type
     * @param int $entityId
     * @return EntityInterface|false
     * @checked
     * @noTodo
     * @unitTest
     */
    public function createContent($content, $plugin, $type, $entityId = null, $validate = true)
    {
        if (!isset($content)) return false;
        $content['plugin'] = $plugin;
        $content['type'] = $type;
        $content['entity_id'] = $entityId;
        if (!isset($content['deleted_date'])) {
            $content['deleted_date'] = '';
        }
        if (!isset($content['site_root'])) {
            $content['site_root'] = 0;
        }
        if (!isset($content['exclude_search'])) {
            $content['exclude_search'] = 0;
        }
        if (!isset($content['created_date'])) {
            $content['created_date'] = \Cake\I18n\DateTime::now();
        }
        $content = $this->newEntity($content);
        return $this->save($content);
    }

    /**
     * コピーされたコンテンツのアイキャッチ画像を、コピー先のコンテンツIDに基づく
     * ファイル名でリネームコピーする
     *
     * @param EntityInterface $content 保存済み（IDが確定した）Contentエンティティ
     * @return EntityInterface
     * @checked
     * @noTodo
     * @unitTest
     */
    public function copyEyecatchFile(EntityInterface $content): EntityInterface
    {
        if (empty($content->eyecatch)) {
            return $content;
        }
        $this->renameToBasenameFields($content, true);
        return $this->saveOrFail($content);
    }

    /**
     * コンテンツデータよりURLを生成する
     *
     * @param int $id コンテンツID
     * @return mixed URL | false
     * @checked
     * @unitTest
     * @noTodo
     */
    public function createUrl($id)
    {
        $prefix = $this->getConnection()->config()['prefix'];
        switch((int)$id) {
            case null:
                return false;
            case 1:
                $url = '/';
                break;
            default:
                // =========================================================================================================
                // サイト全体のURLを変更する場合、TreeBehavior::getPath() を利用するとかなりの時間がかかる為、DataSource::query() を利用する
                // 2018/02/04 ryuring
                // プリペアドステートメントを利用する為、fetchAll() を利用しようとしたが、SQLite のドライバが対応してない様子。
                // CakePHP３系に対応する際、SQLite を標準のドライバに変更してから、プリペアドステートメントに書き換えていく。
                // それまでは、SQLインジェクション対策として、値をチェックしてから利用する。
                // =========================================================================================================
                $connection = ConnectionManager::get('default');
                $content = $connection
                    ->selectQuery()
                    ->select(['lft', 'rght'])
                    ->from($prefix . 'contents')
                    ->where(['id' => $id, 'deleted_date IS' => null])
                    ->execute()
                    ->fetchAll('assoc');
                if ($content) {
                    $content = $content[0];
                } else {
                    return false;
                }
                $parents = $connection
                    ->selectQuery()
                    ->select(['name', 'plugin', 'type'])
                    ->from($prefix . 'contents')
                    ->where(['lft <=' => $content['lft'], 'rght >=' => $content['rght'], 'deleted_date IS' => null])
                    ->orderBy(['lft' => 'ASC'])
                    ->execute()
                    ->fetchAll('assoc');
                unset($parents[0]);
                if (!$parents) {
                    return false;
                } else {
                    $names = [];
                    unset($content);
                    foreach($parents as $parent) {
                        if (isset($parent)) {
                            $parent = $parent;
                        } else {
                            $parent = $parent[0];
                        }
                        $names[] = $parent['name'];
                        $content = $parent;
                    }
                    $plugin = $content['plugin'];
                    $type = $content['type'];
                    $url = '/' . implode('/', $names);
                    $setting = Configure::read('BcContents.items.' . $plugin . '.' . $type);
                    if ($type == 'ContentFolder' || empty($setting['omitViewAction'])) {
                        $url .= '/';
                    }
                }
                break;
        }
        return $url;
    }

    /**
     * システムデータを更新する
     *
     * URL / 公開状態 / メインサイトの関連コンテンツID
     *
     * @param Content $content
     * @return EntityInterface|false
     * @checked
     * @unitTest
     * @noTodo
     */
    protected function updateSystemData($content)
    {
        if (empty($content->name)) {
            if ($content->id != 1) {
                return false;
            }
        }
        if ($content->site_id) {
            $site = $this->Sites->find()->where(['Sites.id' => $content->site_id])->first();
        }
        // URLを更新
        $content->url = $this->createUrl($content->id);
        // 親フォルダの公開状態に合わせて公開状態を更新（自身も含める）
        if (isset($content->self_status)) {
            $content->status = $content->self_status;
        }
        $content = $this->updatePublishDate($content);
        if (!empty($content->parent_id)) {
            $parent = $this->find()
                ->select(['Contents.name', 'Contents.status', 'Contents.publish_begin', 'Contents.publish_end'])
                ->where(['Contents.id' => $content->parent_id])
                ->first();
            // 親フォルダが非公開の場合は自身も非公開
            if (!$parent->status) {
                $content->status = $parent->status;
            }
            // 親フォルダに公開期間が設定されている場合は自身の公開期間を上書き
            if ($parent->publish_begin || $parent->publish_end) {
                $content->publish_begin = $parent->publish_begin;
                $content->publish_end = $parent->publish_end;
            }
        }
        // 主サイトの関連コンテンツIDを更新
        if (!empty($site)) {
            // 主サイトの同一階層のコンテンツを特定
            $prefix = $site->name;
            if ($site->alias) {
                $prefix = $site->alias;
            }
            if ($prefix) {
                $url = preg_replace('/^\/' . preg_quote($prefix, '/') . '\//', '/', $content->url);
            }
            $mainSitePrefix = $this->Sites->getPrefix($site->main_site_id);
            if ($mainSitePrefix) {
                $url = '/' . $mainSitePrefix . $url;
            }
            // main_site_content_id を更新
            if (!$content->isNew() && $site->main_site_id) {
                $mainSiteContent = $this->find()
                    ->select(['Contents.id'])
                    ->where(['Contents.site_id' => $site->main_site_id, 'Contents.url' => $url])
                    ->first();
                $content->main_site_content_id = $mainSiteContent->id ?? null;
            } else {
                $content->main_site_content_id = null;
            }
        }

        $this->offEvent('Model.beforeSave');
        $this->offEvent('Model.afterSave');
        $result = $this->save($content, ['validate' => false]);
        $this->onEvent('Model.beforeSave');
        $this->onEvent('Model.afterSave');
        return $result;
    }

    /**
     * 公開・非公開の日時を更新する
     *
     * @param Content $content
     * @return Content $content
     * @checked
     * @unitTest
     * @noTodo
     */
    protected function updatePublishDate($content)
    {
        foreach(['publish_begin', 'publish_end'] as $date) {
            if ($content[$date] !== $content["self_" . $date]) {
                if ($content[$date] instanceof \Cake\I18n\DateTime && $content["self_" . $date] instanceof \Cake\I18n\DateTime) {
                    if ($content[$date]->__toString() !== $content["self_" . $date]->__toString()) {
                        $content->$date = $content["self_" . $date];
                    }
                } else {
                    $content->$date = $content["self_" . $date];
                }
            }
        }
        return $content;
    }

    /**
     * ID を指定して公開状態かどうか判定する
     * @param $id
     * @return bool
     * @checked
     * @unitTest
     * @noTodo
     */
    public function isPublishById($id)
    {
        return !$this->findById($id)->where([$this->getConditionAllowPublish()])->all()->isEmpty();
    }

    /**
     * 子ノードのシステムデータを全て更新する
     *
     * @param $id
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function updateChildren($id)
    {
        $children = $this->find('children', for: $id)->orderBy('Contents.lft');
        $result = true;
        if (!$children->all()->isEmpty()) {
            foreach($children as $child) {
                if (!$this->updateSystemData($child)) {
                    $result = false;
                }
            }
        }
        return $result;
    }

    /**
     * タイプよりコンテンツを取得する
     *
     * @param string $type 例）Blog.BlogContent
     * @param int $entityId
     * @return array
     * @checked
     * @unitTest
     * @noTodo
     */
    public function findByType($type, $entityId = null)
    {
        [$plugin, $type] = pluginSplit($type);
        if (!$plugin) {
            $plugin = 'BaserCore';
        }
        $conditions = [
            'Contents.plugin' => $plugin,
            'Contents.type' => $type,
            'Contents.alias_id IS NULL',
        ];
        if ($entityId) {
            $conditions['Contents.entity_id'] = $entityId;
        }
        return $this->find()->where([$conditions])->orderBy(['Contents.id'])->first();
    }

    /**
     * タイプよりコンテンツを削除する
     *
     * @param string $type 例）Blog.BlogContent
     * @param int $entityId
     * @return bool
     */
    public function deleteByType($type, $entityId = null)
    {
        [$plugin, $type] = pluginSplit($type);
        if (!$plugin) {
            $plugin = 'BaserCore';
        }
        $conditions = [
            'Contents.plugin' => $plugin,
            'Contents.type' => $type,
            'Contents.alias_id' => null
        ];
        if ($entityId) {
            $conditions['Content.entity_id'] = $entityId;
        }
        $softDelete = $this->softDelete(null);
        $this->softDelete(false);
        $id = $this->field('Contents.id', $conditions);
        $result = $this->removeFromTree($id, true);
        $this->softDelete($softDelete);
        return $result;
    }

    /**
     * 公開済の conditions を取得
     *
     * @return array 公開条件（conditions 形式）
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getConditionAllowPublish()
    {
        return [
            'Contents.status' => true,
            ['or' => [
                ['Contents.publish_begin <=' => date('Y-m-d H:i:s')],
                ['Contents.publish_begin IS' => null],
            ]],
            ['or' => [
                ['Contents.publish_end >=' => date('Y-m-d H:i:s')],
                ['Contents.publish_end IS' => null],
            ]]
        ];
    }

    /**
     * データが公開済みかどうかチェックする
     *
     * @param boolean $status 公開ステータス
     * @param string $publishBegin 公開開始日時
     * @param string $publishEnd 公開終了日時
     * @return    bool
     * @checked
     * @unitTest
     * @noTodo
     */
    public function isPublish($status, $publishBegin, $publishEnd)
    {
        if (!$status) {
            return false;
        }
        // FrozenTimeの場合は変換
        if ($publishBegin instanceof \Cake\I18n\DateTime) {
            $publishBegin = $publishBegin->i18nFormat('yyyy-MM-dd HH:mm:ss');
        }
        if ($publishEnd instanceof \Cake\I18n\DateTime) {
            $publishEnd = $publishEnd->i18nFormat('yyyy-MM-dd HH:mm:ss');
        }
        if ($publishBegin && $publishBegin != '0000-00-00 00:00:00') {
            if ($publishBegin > date('Y-m-d H:i:s')) {
                return false;
            }
        }
        if ($publishEnd && $publishEnd != '0000-00-00 00:00:00') {
            if ($publishEnd < date('Y-m-d H:i:s')) {
                return false;
            }
        }
        return true;
    }

    /**
     * 親のテンプレートを取得する
     *
     * @param $id
     * @checked
     * @unitTest
     * @noTodo
     */
    public function getParentTemplate($id)
    {
        $contents = $this->find('path', for: $id)->contain(['Sites'])->all()->toArray();
        $contents = array_reverse($contents);
        unset($contents[0]);
        $parentTemplates = Hash::extract($contents, '{n}.layout_template');
        $parentTemplate = '';
        foreach($parentTemplates as $parentTemplate) {
            if ($parentTemplate) {
                break;
            }
        }
        if (!$parentTemplate) {
            $parentTemplate = 'default';
        }
        return $parentTemplate;
    }

    /**
     * 関連サイトの関連コンテンツを取得する
     *
     * @param int $id
     * @param array $options オプション
     *  - `excludeIds` : 除外するサイトID
     * @return array|false
     */
    public function getRelatedSiteContents(int $id, array $options = []): array
    {
        $options = array_merge([
            'excludeIds' => []
        ], $options);

        $conditions = [
            ['OR' => [
                ['Contents.id' => $id],
                ['Contents.main_site_content_id' => $id]
            ]],
            ['Sites.status' => true]
        ];
        if ($options['excludeIds']) {
            $conditions['Contents.site_id NOT IN'] = $options['excludeIds'];
        }
        $conditions = array_merge($conditions, $this->getConditionAllowPublish());

        return $this->find('all',
            conditions: $conditions,
            order: ['Contents.id']
        )->contain('Sites')->toArray();
    }

    /**
     * 全てのURLをデータの状況に合わせ更新する
     *
     * @return bool
     */
    public function updateAllUrl()
    {
        $contents = $this->find('all',
        recursive: -1,
        order: ['Content.lft']);
        $result = true;
        $updatingRelated = $this->updatingRelated;
        $updatingSystemData = $this->updatingSystemData;
        $this->updatingRelated = false;
        $this->updatingSystemData = false;
        foreach($contents as $content) {
            $content['Content']['url'] = $this->createUrl($content['Content']['id'], $content['Content']['plugin'], $content['Content']['type']);
            if (!$this->save($content)) {
                $result = false;
            }
        }
        $this->updatingRelated = $updatingRelated;
        $this->updatingSystemData = $updatingSystemData;
        return $result;
    }

    /**
     * 指定したコンテンツ配下のコンテンツのURLを一括更新する
     * @param $id
     * @checked
     * @unitTest
     * @noTodo
     */
    public function updateChildrenUrl($id)
    {
        set_time_limit(0);
        $children = $this->find('children', for: $id)->select(['url', 'id'])->orderBy('lft');
        /** @var \Cake\Database\Connection $connection */
        $connection = ConnectionManager::get('default');
        if ($children) {
            foreach($children as $child) {
                // サイト全体を更新する為、サイト規模によってはかなり時間がかかる為、SQLを利用
                $connection->update($this->getTable(), ['url' => $this->createUrl($child->id)], ['id' => $child->id]);
            }
        }
        return true;
    }

    /**
     * コンテンツ管理のツリー構造をリセットする
     * @checked
     * @noTodo
     * @unitTest
     */
    public function resetTree()
    {
        $this->removeBehavior('Tree');
        $this->updatingRelated = false;

        $eventManager = $this->getEventManager();
        $beforeSaveListeners = BcUtil::offEvent($eventManager, 'Model.beforeSave');
        $afterSaveListeners = BcUtil::offEvent($eventManager, 'Model.afterSave');

        $this->getConnection()->begin();
        $result = true;
        $siteRoots = $this->find()
            ->where(['Contents.site_root' => true])
            ->orderBy('Contents.lft')
            ->all();
        $count = 0;
        $mainSite = [];
        foreach($siteRoots as $siteRoot) {
            $count++;
            $siteRoot->lft = $count;
            $siteRoot->level = ($siteRoot->id == 1)? 0 : 1;
            $siteRoot->parent_id = ($siteRoot->id == 1)? null : 1;
            $contents = $this->find()
                ->where(['Contents.site_id' => $siteRoot->site_id, 'Contents.site_root' => false])
                ->orderBy('Contents.lft')
                ->all();
            if ($contents) {
                foreach($contents as $content) {
                    $count++;
                    $content->lft = $count;
                    $count++;
                    $content->rght = $count;
                    $content->level = $siteRoot->level + 1;
                    $content->parent_id = $siteRoot->id;
                    if (!$this->save($content)) $result = false;
                }
            }
            if ($siteRoot->id == 1) {
                $mainSite = $siteRoot;
            } else {
                $count++;
                $siteRoot->rght = $count;
                if (!$this->save($siteRoot)) $result = false;
            }
        }
        $count++;
        $mainSite->rght = $count;
        if (!$this->save($mainSite)) $result = false;

        // 関連データ更新機能をオンにした状態で再度更新
        $this->addBehavior('Tree');
        $this->updatingRelated = true;

        BcUtil::onEvent($eventManager, 'Model.beforeSave', $beforeSaveListeners);
        BcUtil::onEvent($eventManager, 'Model.afterSave', $afterSaveListeners);

        $contents = $this->find()->orderBy(['Contents.lft'])->all();
        if ($contents) {
            foreach($contents as $content) {
                // setDirty を利用して同名コンテンツを強制的にリネームする
                $content->setDirty('name', true);
                if (!$this->save($content)) $result = false;
            }
        }
        if (!$result) {
            $this->getConnection()->rollback();
            return false;
        }
        $this->getConnection()->commit();
        return true;
    }

    /**
     * URLに関連するコンテンツ情報を取得する
     * サイト情報を含む
     *
     * @param string $url 検索対象のURL
     * @param bool $publish 公開状態かどうか
     * @param bool $extend 拡張URLに対応するかどうか /news/ というコンテンツが存在する場合、/news/archives/1 で検索した際にヒットさせる
     * @param bool $sameUrl 対象をメインサイトと同一URLで表示するサイト設定内のコンテンツするかどうか
     * @param bool $useSubDomain 対象をサブドメインを利用しているサイト設定内のコンテンツをするかどうか
     * @return mixed false|array Content データ
     * @checked
     * @noTodo
     * @unitTest
     */
    public function findByUrl($url, $publish = true, $extend = false, $sameUrl = false, $useSubDomain = false)
    {
        $url = preg_replace('/^\//', '', $url);
        $query = $this->find()->orderBy(['Contents.url' => 'DESC'])->contain('Sites');
        if ($extend) {
            $params = explode('/', $url);
            $condUrls = [];
            $condUrls[] = '/' . implode('/', $params);
            $count = count($params);
            for($i = $count; $i > 1; $i--) {
                unset($params[$i - 1]);
                $path = implode('/', $params);
                $condUrls[] = '/' . $path . '/';
                $condUrls[] = '/' . $path;
            }
            // 固定ページはURL拡張はしない
            $query->where([
                'Contents.type <>' => 'Page',
                'Contents.url IN' => $condUrls
            ]);
        } else {
            $query->where([
                'Contents.url IN' => $this->getUrlPattern($url)
            ]);
        }
        $query->innerJoinWith('Sites', function($q) use ($sameUrl, $useSubDomain) {
            return $q->where([
                ['Sites.status' => true],
                ['Sites.same_main_url' => $sameUrl],
                ['Sites.use_subdomain' => $useSubDomain]
            ]);
        });
        if ($publish) {
            $query->where($this->getConditionAllowPublish());
        }
        $content = $query->first();
        if (!$content) {
            return false;
        }
        if ($extend && $content->type == 'ContentFolder') {
            return false;
        }
        return $content;
    }

    /**
     * 同じ階層における並び順を取得
     *
     * id が空の場合は、一番最後とみなす
     *
     * @param string $id
     * @param int $parentId
     * @return bool|int|null
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getOrderSameParent($id, $parentId)
    {
        $contents = $this->find()
            ->select(['Contents.id', 'Contents.parent_id', 'Contents.title'])
            ->where(['Contents.parent_id' => $parentId])
            ->orderBy('Contents.lft');
        $order = null;
        if (!$contents->all()->isEmpty()) {
            if ($id) {
                foreach($contents as $key => $data) {
                    if ($id == $data->id) {
                        $order = $key + 1;
                        break;
                    }
                }
            } else {
                return $contents->all()->count();
            }
        } else {
            return false;
        }
        return $order;
    }

    /**
     * オフセットを元にコンテンツを移動する
     *
     * @param $id
     * @param $offset
     * @return EntityInterface|bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function moveOffset($id, $offset)
    {
        $offset = (int)$offset;
        $content = $this->get($id);
        $this->disableSoftDelete();
        if ($offset > 0) {
            $result = $this->moveDown($content, abs($offset));
        } elseif ($offset < 0) {
            $result = $this->moveUp($content, abs($offset));
        } else {
            $result = true;
        }
        $this->enableSoftDelete();
        return $result? $content : false;
    }

    /**
     * UpdatingSystemData無効化
     *
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function disableUpdatingSystemData()
    {
        $this->updatingSystemData = false;
    }

    /**
     * UpdatingSystemData有効化
     *
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function enableUpdatingSystemData()
    {
        $this->updatingSystemData = true;
    }
}
