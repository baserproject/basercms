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

namespace BaserCore\View\Helper;

use BaserCore\Model\Entity\Content;
use BaserCore\Model\Entity\Site;
use BaserCore\Model\Table\SitesTable;
use BaserCore\Service\ContentsService;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Datasource\ResultSetDecorator;
use Cake\Datasource\ResultSetInterface;
use Cake\Utility\Hash;
use Cake\View\Helper;
use Cake\Routing\Router;
use Cake\ORM\TableRegistry;
use BaserCore\Utility\BcUtil;
use BaserCore\Utility\BcContainerTrait;
use BaserCore\Model\Table\ContentsTable;
use BaserCore\Service\PermissionsService;
use BaserCore\Event\BcEventDispatcherTrait;
use BaserCore\Service\ContentsServiceInterface;
use BaserCore\Service\PermissionsServiceInterface;
use BaserCore\Annotation\UnitTest;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;
use BaserCore\Annotation\Note;
use BaserCore\Annotation\Doc;

/**
 * コンテンツヘルパ
 *
 * @var BcContentsHelper $this
 * @property ContentsTable $_Contents
 * @property PermissionsService $PermissionsService
 * @property ContentsServiceInterface|ContentsService $ContentsService
 * @property Helper\UrlHelper $Url
 */
#[\AllowDynamicProperties]
class BcContentsHelper extends Helper
{

    /**
     * Trait
     */
    use BcEventDispatcherTrait;
    use BcContainerTrait;


    /**
     * Helper
     *
     * @var array
     */
    public array $helpers = [
        'BaserCore.BcBaser',
        'Url'
    ];

    /**
     * isParentId で取得した祖先コンテンツ ID のキャッシュ
     *
     * グローバルメニューではメニュー項目ごとに同じコンテンツ ID で呼ばれるため、
     * コンテンツ ID ごとに祖先 ID の配列を保持する。
     *
     * @var array<int, array<int>>
     */
    private array $parentIdsCache = [];

    /**
     * initialize
     * @param array $config
     * @return void
     * @access public
     * @checked
     * @noTodo
     * @unitTest
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        if (!BcUtil::isInstalled()) return;
        $this->_Contents = TableRegistry::getTableLocator()->get('BaserCore.Contents');
        $this->PermissionsService = $this->getService(PermissionsServiceInterface::class);
        $this->ContentsService = $this->getService(ContentsServiceInterface::class);
        if (BcUtil::isAdminSystem()) {
            $this->setup();
        }
        $this->request = $this->getView()->getRequest();
    }

    /**
     * セットアップ
     * @checked
     * @noTodo
     * @unitTest
     */
    public function setup()
    {
        $items = $this->_View->get('contentsItems');

        if (!$items) {
            return;
        }

        $existsTitles = $this->_getExistsTitles();
        $user = BcUtil::loginUser();
        $userGroupIds = $user ? Hash::extract($user->user_groups ?? [], '{n}.id') : [];
        foreach($items as $type => $item) {

            // title
            if (empty($item['title'])) {
                $item['title'] = $type;
            }

            // omitViewAction
            if (empty($item['omitViewAction'])) {
                $item['omitViewAction'] = false;
            }

            // exists
            if (empty($item['multiple'])) {
                $item['multiple'] = false;
                if (array_key_exists($item['plugin'] . '.' . $type, $existsTitles)) {
                    $item['exists'] = true;
                    $item['existsTitle'] = $existsTitles[$item['plugin'] . '.' . $type];
                } else {
                    $item['exists'] = false;
                    $item['existsTitle'] = '';
                }
            }

            // icon
            if (empty($item['icon'])) {
                $item['icon'] = 'bca-icon--file';
            }

            // routes
            foreach(['manage', 'add', 'edit', 'delete', 'copy', 'dblclick'] as $method) {
                if (empty($item['routes'][$method]) && !in_array($method, ['add', 'copy', 'manage', 'dblclick'])) {
                    $item['routes'][$method] = ['prefix' => 'Admin', 'controller' => 'Contents', 'action' => $method];
                }
                if (!empty($item['routes'][$method])) {
                    $route = $item['routes'][$method];
                    $item['url'][$method] = Router::url($route);
                    $item['permissionCheckUrl'][$method] = Router::url([...$route, '_base' => false]);
                }
            }
            // disabled
            if (!empty($item['url']['add'])) {
                $item['addDisabled'] = !($this->PermissionsService->check($item['permissionCheckUrl']['add'], $userGroupIds));
            } else {
                $item['addDisabled'] = true;
            }

            // 追加直後にフロント側でノードを動的生成する際にも権限状態を反映できるよう保持する
            if (!empty($item['url']['edit'])) {
                $item['editDisabled'] = !($this->PermissionsService->check($item['permissionCheckUrl']['edit'], $userGroupIds));
            } else {
                $item['editDisabled'] = true;
            }
            if (!empty($item['url']['manage'])) {
                $item['manageDisabled'] = !($this->PermissionsService->check($item['permissionCheckUrl']['manage'], $userGroupIds));
            } else {
                $item['manageDisabled'] = true;
            }
            if (!empty($item['url']['delete'])) {
                $item['deleteDisabled'] = !($this->PermissionsService->check($item['permissionCheckUrl']['delete'], $userGroupIds));
            } else {
                $item['deleteDisabled'] = true;
            }
            $items[$type] = $item;
        }
        $this->setConfig('items', $items);
    }

    /**
     * ログイン中のユーザーが、コンテンツに対するアクションを利用可能かどうか確認する
     *
     * @param string $type コンテンツタイプ
     * @param string $action アクション（manage / add / edit / delete / copy / dblclick）
     * @param int $entityId コンテンツを特定するID
     * @return bool 利用可能な場合は true を返す
     * @checked
     * @unitTest
     * @noTodo
     */
    public function isActionAvailable($type, $action, $entityId): bool
    {
        $user = BcUtil::loginUser();
        if (!isset($this->getConfig('items')[$type]['permissionCheckUrl'][$action])) {
            return false;
        }
        $url = $this->getConfig('items')[$type]['permissionCheckUrl'][$action] . '/' . $entityId;
        if (isset($user->user_groups)) {
            $userGroups = $user->user_groups;
            $userGroupIds = [];
            foreach($userGroups as $group) {
                $userGroupIds[] = $group->id;
            }
            if ($this->PermissionsService->check($url, $userGroupIds)) {
                return true;
            }
        }
        return false;
    }

    /**
     * シングルコンテンツで既に登録済のタイトルを取得する
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    protected function _getExistsTitles()
    {
        $contentItems = BcUtil::getContentsItem();
        // シングルコンテンツの存在チェック
        $conditions = [];
        foreach($contentItems as $name => $items) {
            foreach($items as $type => $item) {
                if (empty($item['multiple'])) {
                    $conditions = [
                        'OR' => [
                            'plugin' => $name,
                            'type' => $type,
                            'alias_id IS' => null,
                        ]
                    ];
                }
            }
        }
        $contents = $this->_Contents->find('all', ...['withDeleted'])->select(['plugin', 'type', 'title'])->where([$conditions]);
        $existContents = [];
        foreach($contents as $content) {
            $existContents[$content->plugin . '.' . $content->type] = $content->title;
        }
        return $existContents;
    }

    /**
     * コンテンツ設定を Json 形式で取得する
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getJsonItems()
    {
        return json_encode($this->getConfig('items'));
    }

    /**
     * サイトのプレフィックスを除いたURLを取得する
     *
     * @param string $url コンテンツ管理上のURL
     * @param int $siteId サイトID
     * @return string プレフィックスを除いたURL
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためテスト不要
     */
    public function getPureUrl($url, $siteId)
    {
        return $this->_Contents->pureUrl($url, $siteId);
    }

    /**
     * 現在のURLを元に指定したサイトのURLを取得する
     *
     * 《利用例》
     * // /about を表示中に、英語サイト（エイリアス : en）のURLを取得する場合。/en/about を返す
     * $this->BcContents->getCurrentRelatedSiteUrl('english')
     *
     * コンテンツ管理上のURLを返し、クエリーは含まない。指定したサイトに同じURLのコンテンツが存在するかどうかは確認しない。
     * サブドメインや別ドメインを利用するサイトの場合は、BcContentsHelper::getUrl($url, true, true) で正式なURLに変換する。
     *
     * @param string $siteName サイトの識別名称。メインサイトの場合は空文字
     * @return string URL。サイトが存在しない場合、現在のサイトを特定できない場合は空文字
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getCurrentRelatedSiteUrl($siteName)
    {
        $request = $this->getView()->getRequest();
        $currentSite = $request->getAttribute('currentSite');
        if (!$currentSite) {
            return '';
        }
        $sites = TableRegistry::getTableLocator()->get('BaserCore.Sites');
        /** @var Site $site */
        $site = $sites->find()
            ->where(['Sites.name' => $siteName])
            ->orderBy(['Sites.id' => 'ASC'])
            ->first();
        if (!$site) {
            return '';
        }
        $url = $this->getPureUrl($request->getPath(), $currentSite->id);
        // エイリアスが未設定の場合は識別名称となる
        return $site->alias? '/' . $site->alias . $url : $url;
    }

    /**
     * 公開中のコンテンツをツリー構造で取得する
     *
     * $id で指定したコンテンツの配下を取得する。各コンテンツの子は `children` で参照できる。
     *
     * @param int $id 起点となるコンテンツID（初期値 : 1）
     * @param int|null $level 階層を指定する場合に階層数を指定（初期値 : null）
     * @param array $options オプション（初期値 : []）
     *  - `type` : コンテンツタイプで絞り込む。コンテンツフォルダは常に含む（例：Page）
     *  - `order` : ソート順（初期値：['Contents.site_id', 'Contents.lft']）
     *  - `siteId` : サイトIDで絞り込む（初期値 : null）
     *  - `conditions` : CakePHP形式の検索条件を追加する
     * @return ResultSetInterface ツリー構造のコンテンツ。起点となるコンテンツが公開中でない場合は空
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getTree(int $id = 1, ?int $level = null, array $options = []): ResultSetInterface
    {
        $options = array_merge([
            'type' => '',
            'order' => ['Contents.site_id', 'Contents.lft'],
            'siteId' => null
        ], $options);
        $conditions = array_merge($this->_Contents->getConditionAllowPublish(), ['Contents.id' => $id]);
        $content = $this->_Contents->find()->where($conditions)->first();
        if (!$content) {
            return new ResultSetDecorator([]);
        }
        $conditions = array_merge($this->_Contents->getConditionAllowPublish(), [
            'Contents.site_root' => false,
            'rght <' => $content->rght,
            'lft >' => $content->lft
        ]);
        if($options['siteId']) {
            $conditions['Contents.site_id'] = $options['siteId'];
        }
        if ($level) {
            $level = $level + $content->level + 1;
            $conditions['Contents.level <'] = $level;
        }
        if (!empty($options['type'])) {
            $conditions['Contents.type IN'] = ['ContentFolder', $options['type']];
        }
        if (!empty($options['conditions'])) {
            $conditions = array_merge($conditions, $options['conditions']);
        }
        return $this->_Contents->find('threaded')
            ->orderBy($options['order'])
            ->where($conditions)->all();
    }

    /**
     * 親コンテンツを取得する
     *
     * - 引数なしで現在のコンテンツの親情報を取得
     * - $id を指定して取得する事ができる
     * - $direct を false に設定する事で、最上位までの親情報を取得
     *
     * @param int|null $id コンテンツID（初期値 : null）※ 省略した場合は現在のコンテンツ
     * @param bool $direct 直接の親だけを取得するかどうか（初期値 : true）
     * @return EntityInterface|array|false 親コンテンツ。$direct が false の場合は、最上位から順に並べた配列。存在しない場合は false
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getParent(?int $id = null, bool $direct = true): EntityInterface|array|false
    {
        if (!$id && !empty($this->request->getAttribute('currentContent')->id)) {
            $id = $this->request->getAttribute('currentContent')->id;
        }
        if (!$id) return false;

        if ($direct) {
            $content = $this->_Contents->find()->where(['Contents.id' => $id])->first();
            if(!$content) return false;
            $parent = $this->_Contents->find()->where(['Contents.id' => $content->parent_id])->first();
            return $parent?: false;
        } else {
            $siteId = $this->_Contents->find()->where(['Contents.id' => $id])->first()->site_id;
            $parents = $this->_Contents->find('path', for: $id)->where(['Contents.site_id' => $siteId])->all()->toArray();
            if(!$parents) return false;
            $result = [];
            foreach($parents as $parent) {
                if ($parent->id !== $id && $parent->site_id === $siteId) {
                    $result[] = $parent;
                }
            }
            return $result?: false;
        }
    }

    /**
     * サイト連携データかどうか確認する
     *
     * @param EntityInterface $content コンテンツデータ
     * @return bool
     * @unitTest
     */
    public function isSiteRelated(EntityInterface $content)
    {
        if(!$content || !$content->site) return false;
        if($content->site->relate_main_site && $content->main_site_content_id) {
            if($content->alias_id) return true;
            if($content->type === 'ContentFolder') return true;
        }
        return false;
    }

    /**
     * 関連サイトのコンテンツを取得する
     *
     * メインサイトのコンテンツと、それに連携している各サイトのコンテンツのうち、公開中のものを取得する。
     *
     * @param int|null $id メインサイト側のコンテンツID（初期値 : null）※ 省略した場合は現在のコンテンツから判定
     * @param array $options オプション（初期値 : []）
     *  - `excludeIds` : 除外するサイトIDの配列（初期値 : []）
     * @return array|false コンテンツの配列。現在のコンテンツを特定できない場合は false
     */
    public function getRelatedSiteContents(?int $id = null, array $options = []): array|false
    {
        $options = array_merge([
            'excludeIds' => []
        ], $options);

        if (!$id) {
            if (empty($this->request->getAttribute('currentContent'))) return false;
            $content = $this->request->getAttribute('currentContent');
            if ($content->main_site_content_id) {
                $id = $content->main_site_content_id;
            } else {
                $id = $content->id;
            }
        }
        return $this->_Contents->getRelatedSiteContents($id, $options);
    }

    /**
     * 関連サイトのリンク情報を取得する
     *
     * @param int|null $id メインサイト側のコンテンツID（初期値 : null）※ 省略した場合は現在のコンテンツから判定
     * @param array $options オプション（初期値 : []）
     *  - `excludeIds` : 除外するサイトIDの配列（初期値 : []）
     * @return array 次のキーを持つ配列のリスト
     *  - `prefix` : サイトの識別名称
     *  - `name` : サイト名
     *  - `url` : コンテンツ管理上のURL
     * @noTodo
     * @checked
     * @unitTest
     */
    public function getRelatedSiteLinks($id = null, $options = [])
    {
        $options = array_merge([
            'excludeIds' => []
        ], $options);
        $contents = $this->getRelatedSiteContents($id, $options);
        $urls = [];
        if ($contents) {
            foreach($contents as $content) {
                $urls[] = [
                    'prefix' => $content->site->name,
                    'name' => $content->site->display_name,
                    'url' => $content->url
                ];
            }
        }
        return $urls;
    }

    /**
     * コンテンツフォルダのリストを取得する
     *
     * 階層を字下げで表現したタイトルの一覧で、セレクトボックスの選択肢に利用できる。
     *
     * @param int|null $siteId サイトID（初期値 : null）※ 省略した場合は全サイト
     * @param array $options オプション（初期値 : []）
     *  - `excludeId` : 除外するコンテンツID（初期値 : null）
     *  - `conditions` : CakePHP形式の検索条件
     * @return array|bool コンテンツIDをキー、タイトルを値とした配列
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getContentFolderList($siteId = null, $options = [])
    {
        $contentsService = $this->getService(ContentsServiceInterface::class);
        return $contentsService->getContentFolderList($siteId, $options);
    }


    /**
     * コンテンツが編集可能かどうか確認
     *
     * @param Content $content コンテンツ、サイト情報を格納した配列
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isEditable($content)
    {
        if (isset($content) && isset($content->site)) {
            $site = $content->site;
        } else {
            return false;
        }
        // サイトルートの場合は編集不可
        if ($content->site_root) {
            return false;
        }
        // サイトルート以外で、管理ユーザーの場合は、強制的に編集可
        if (BcUtil::isAdminUser()) {
            return true;
        }
        // エイリアスを利用してメインサイトと自動連携する場合、親サイトに関連しているコンテンツ（＝子サイト）
        if ($site->relate_main_site && $content->main_site_content_id) {
            // エイリアス、または、フォルダの場合は編集不可
            if ($content->alias_id || $content->type == 'ContentFolder') {
                return false;
            }
        }
        return true;
    }

    /**
     * エンティティIDから公開中のコンテンツの情報を取得する
     *
     * @param int $id エンティティID
     * @param string $contentType コンテンツタイプ
     *  ('Page','MailContent','BlogContent','ContentFolder' など)
     * @param string|null $field 取得したい値（初期値 : null）
     *  'name','url','title'など
     *  省略した場合はエンティティを取得
     * @return EntityInterface|mixed|false コンテンツ、または $field で指定した値。存在しない場合は false
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getContentByEntityId($id, $contentType, $field = null)
    {
        $conditions = array_merge($this->_Contents->getConditionAllowPublish(), ['Contents.type' => $contentType, 'Contents.entity_id' => $id]);
        return $this->_getContent($conditions, $field);
    }

    /**
     * URLから公開中のコンテンツの情報を取得する
     *
     * @param string $url コンテンツ管理上のURL（例：/about）
     * @param string $contentType コンテンツタイプ
     *  ('Page','MailContent','BlogContent','ContentFolder' など)
     * @param string|null $field 取得したい値（初期値 : null）
     *  'name','url','title'など
     *  省略した場合はエンティティを取得
     * @return EntityInterface|mixed|false コンテンツ、または $field で指定した値。存在しない場合は false
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getContentByUrl($url, $contentType, $field = null)
    {
        $conditions = array_merge($this->_Contents->getConditionAllowPublish(), ['type' => $contentType, 'url' => $url]);
        return $this->_getContent($conditions, $field);
    }

    /**
     * 条件を指定してコンテンツを取得する
     * フィールドを指定した場合はフィールドの値を取得する
     * @param array $conditions
     * @param string|null $field
     * @return array|EntityInterface|false|mixed
     * @checked
     * @noTodo
     * @unitTest
     */
    private function _getContent($conditions, $field = null)
    {
        $content = $this->_Contents->find()->where($conditions)->orderBy(['Contents.id'])->first();
        if (!empty($content)) {
            if ($field) {
                return $content->{$field};
            } else {
                return $content;
            }
        } else {
            return false;
        }
    }

    /**
     * IDがコンテンツ自身の親のIDかを判定する
     *
     * @param int $id コンテンツ自身のID
     * @param int $parentId 親として判定するID
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isParentId(int $id, int $parentId): bool
    {
        if (!array_key_exists($id, $this->parentIdsCache)) {
            $this->parentIdsCache[$id] = $this->getParentIds($id);
        }
        $parentIds = $this->parentIdsCache[$id];
        return ($parentIds && in_array($parentId, $parentIds)) ? true : false;
    }

    /**
     * 指定したコンテンツの祖先コンテンツ ID を取得する（自身は含まない）
     *
     * @param int $id
     * @return array<int>
     * @checked
     * @noTodo
     * @unitTest
     */
    private function getParentIds(int $id): array
    {
        try {
            $path = $this->_Contents->find('path', for: $id)
                ->all()
                ->toArray();
        } catch (RecordNotFoundException) {
            return [];
        }
        if (!$path) return [];
        $parentIds = Hash::extract($path, '{n}.id');
        unset($parentIds[count($parentIds) - 1]);
        return $parentIds;
    }

    /**
     * フォルダかどうか確認する
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isFolder()
    {
        if (BcUtil::isAdminSystem() || !$this->getView()->getRequest()->getAttribute('currentContent')->type) {
            return false;
        }
        return ($this->getView()->getRequest()->getAttribute('currentContent')->type === 'ContentFolder');
    }

    /**
     * サイトIDからサイトルートとなるコンテンツを取得する
     *
     * @param int $siteId サイトID
     * @return Content サイトルートのコンテンツ
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getSiteRoot($siteId)
    {
        return $this->ContentsService->getSiteRoot($siteId);
    }

    /**
     * サイトIDからサイトルートとなるコンテンツIDを取得する
     *
     * @param int $siteId サイトID
     * @return int|false コンテンツID。存在しない場合は false
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getSiteRootId($siteId)
    {
        $content = $this->getSiteRoot($siteId);
        if ($content) {
            return $content->id;
        } else {
            return false;
        }
    }

    /**
     * コンテンツ管理上のURLを元に正式なURLを取得する
     *
     * ドメインからのフルパスでない場合、デフォルトでは、
     * サブフォルダ設置時等の baseUrl（サブフォルダまでのパス）は含まない
     *
     * @param string $url コンテンツ管理上のURL
     * @param bool $full http からのフルのURLかどうか
     * @param bool $useSubDomain サブドメインを利用しているかどうか
     * @param bool $base $full が false の場合、ベースとなるURLを含めるかどうか
     * @return string URL
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためテスト不要
     */
    public function getUrl($url, $full = false, $useSubDomain = false, $base = false)
    {
        if(BcUtil::isInstalled()) {
            return $this->ContentsService->getUrl($url, $full, $useSubDomain, $base);
        } else {
            return $this->Url->build($url, ['fullBase' => $full]);
        }
    }

    /**
     * コンテンツIDよりURLを取得する
     *
     * @param int $id コンテンツID
     * @param bool $full http からのフルのURLかどうか（初期値 : false）
     * @return string|false URL。$id が数値でない場合は空文字、コンテンツが存在しない場合は false
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためテスト不要
     */
    public function getUrlById($id, $full = false)
    {
        return $this->ContentsService->getUrlById($id, $full);
    }

    /**
     * 対象コンテンツが属するフォルダまでのフルパスを取得する
     * フォルダ名称部分にはフォルダ編集画面へのリンクを付与する
     * コンテンツ編集画面で利用
     *
     * @param Content $content コンテンツデータ
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getFolderLinkedUrl(EntityInterface $content)
    {
        if ($content->url) {
            $urlArray = explode('/', preg_replace('/(^\/|\/$)/', '', $content->url));
            unset($urlArray[count($urlArray) - 1]);
        } elseif ($content->parent_id) {
            $parent = $this->ContentsService->get($content->parent_id);
            $urlArray = explode('/', preg_replace('/(^\/|\/$)/', '', $parent->url));
        }
        if (count($urlArray) === 1 && !$urlArray[0]) {
            $urlArray = [];
        }

        if ($content->site->same_main_url) {
            $sites = TableRegistry::getTableLocator()->get('BaserCore.Sites');
            $site = $sites->findById($content->site->main_site_id)->first();
            array_shift($urlArray);
            if ($site->alias) {
                $urlArray = explode('/', $site->alias) + $urlArray;
            }
        }
        if ($content->site->use_subdomain) {
            $host = $this->getUrl('/' . $content->site->alias . '/', true, $content->site->use_subdomain);
            array_shift($urlArray);
            $checkUrl = '/' . $content->site->alias . '/';
        } else {
            $host = $this->getUrl('/', true, $content->site->use_subdomain);
            $checkUrl = '/';
        }

        $contentsTable = TableRegistry::getTableLocator()->get('BaserCore.Contents');
        foreach($urlArray as $key => $value) {
            $checkUrl .= $value . '/';
            $target = $contentsTable->find()->select('entity_id')->where(['url' => $checkUrl])->first();
            /* @var Content $target */
            if (!$target) {
                // 該当するフォルダが存在しない場合はリンクにしない
                $urlArray[$key] = h(rawurldecode($value));
                continue;
            }
            $entityId = $target->entity_id;
            $urlArray[$key] = $this->BcBaser->getLink(rawurldecode($value), [
                'admin' => true,
                'plugin' => 'BaserCore',
                'controller' => 'content_folders',
                'action' => 'edit',
                $entityId
            ], ['forceTitle' => true]);
        }
        $folderLinkedUrl = $host;
        if ($urlArray) {
            $folderLinkedUrl .= implode('/', $urlArray) . '/';
        }
        return $folderLinkedUrl;
    }

    /**
     * データが公開状態にあるか確認する
     *
     * @param array $data コンテンツデータ
     * @param bool $self コンテンツ自身の公開状態かどうか
     * @return mixed
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためテスト不要
     */
    public function isAllowPublish($data, $self = false)
    {
        return $this->ContentsService->isAllowPublish($data, $self);
    }

    /**
     * フォルダ内の次のコンテンツへのリンクを取得する
     *
     * @param string $title リンクのタイトル（初期値 : ''）※ 省略した場合は、次のコンテンツのタイトルと `arrow`
     * @param array $options オプション（初期値 : []）
     *  - `class` : CSSのクラス名（初期値 : 'next-link'）
     *  - `arrow` : $title を省略した場合に、タイトルの後に付ける文字列（初期値 : ' ≫'）
     *  - `overFolder` : フォルダ外も含めるかどうか（初期値 : false）
     *  - `escape` : エスケープするかどうか（初期値 : true）
     *  ※ その他のオプションについては、BcBaserHelper::getLink() を参照
     * @return string|false 次のコンテンツがない場合は false
     * @checked
     * @noTodo
     * @unitTest
     * @doc
     */
    public function getNextLink($title = '', $options = [])
    {
        $request = $this->getView()->getRequest();
        if (empty($request->getAttribute('currentContent')->id) || empty($request->getAttribute('currentContent')->parent_id)) {
            return false;
        }
        $options = array_merge([
            'class' => 'next-link',
            'arrow' => ' ≫',
            'overFolder' => false,
            'escape' => true
        ], $options);

        $arrow = $options['arrow'];
        $overFolder = $options['overFolder'];
        unset($options['arrow']);
        unset($options['overFolder']);

        $neighbors = $this->getPageNeighbors($request->getAttribute('currentContent'), $overFolder);

        if (empty($neighbors['next'])) {
            return false;
        } else {
            if (!$title) {
                $title = $neighbors['next']['title'] . $arrow;
            }
            $url = $neighbors['next']['url'];
            return $this->BcBaser->getLink($title, $url, $options);
        }
    }

    /**
     * フォルダ内の次のコンテンツへのリンクを出力する
     *
     * 次のコンテンツがない場合は何も出力しない。
     *
     * @param string $title リンクのタイトル（初期値 : ''）※ 省略した場合は、次のコンテンツのタイトルと `arrow`
     * @param array $options オプション（初期値 : []）
     *  - `class` : CSSのクラス名（初期値 : 'next-link'）
     *  - `arrow` : $title を省略した場合に、タイトルの後に付ける文字列（初期値 : ' ≫'）
     *  - `overFolder` : フォルダ外も含めるかどうか（初期値 : false）
     *  - `escape` : エスケープするかどうか（初期値 : true）
     *  ※ その他のオプションについては、BcBaserHelper::getLink() を参照
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     * @doc
     */
    public function nextLink($title = '', $options = [])
    {
        echo $this->getNextLink($title, $options);
    }

    /**
     * フォルダ内の前のコンテンツへのリンクを取得する
     *
     * @param string $title リンクのタイトル（初期値 : ''）※ 省略した場合は、`arrow` と前のコンテンツのタイトル
     * @param array $options オプション（初期値 : []）
     *  - `class` : CSSのクラス名（初期値 : 'prev-link'）
     *  - `arrow` : $title を省略した場合に、タイトルの前に付ける文字列（初期値 : '≪ '）
     *  - `overFolder` : フォルダ外も含めるかどうか（初期値 : false）
     *  - `escape` : エスケープするかどうか（初期値 : true）
     *  ※ その他のオプションについては、BcBaserHelper::getLink() を参照
     * @return string|false 前のコンテンツがない場合は false
     * @checked
     * @noTodo
     * @unitTest
     * @doc
     */
    public function getPrevLink($title = '', $options = [])
    {
        $request = $this->getView()->getRequest();
        if (empty($request->getAttribute('currentContent')->id) || empty($request->getAttribute('currentContent')->parent_id)) {
            return false;
        }
        $options = array_merge([
            'class' => 'prev-link',
            'arrow' => '≪ ',
            'overFolder' => false,
            'escape' => true
        ], $options);

        $arrow = $options['arrow'];
        $overFolder = $options['overFolder'];
        unset($options['arrow']);
        unset($options['overFolder']);
        $content = $request->getAttribute('currentContent');
        $neighbors = $this->getPageNeighbors($content, $overFolder);

        if (empty($neighbors['prev'])) {
            return false;
        } else {
            if (!$title) {
                $title = $arrow . $neighbors['prev']['title'];
            }
            $url = $neighbors['prev']['url'];
            return $this->BcBaser->getLink($title, $url, $options);
        }
    }

    /**
     * フォルダ内の前のコンテンツへのリンクを出力する
     *
     * 前のコンテンツがない場合は何も出力しない。
     *
     * @param string $title リンクのタイトル（初期値 : ''）※ 省略した場合は、`arrow` と前のコンテンツのタイトル
     * @param array $options オプション（初期値 : []）
     *  - `class` : CSSのクラス名（初期値 : 'prev-link'）
     *  - `arrow` : $title を省略した場合に、タイトルの前に付ける文字列（初期値 : '≪ '）
     *  - `overFolder` : フォルダ外も含めるかどうか（初期値 : false）
     *  - `escape` : エスケープするかどうか（初期値 : true）
     *  ※ その他のオプションについては、BcBaserHelper::getLink() を参照
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     * @doc
     */
    public function prevLink($title = '', $options = [])
    {
        echo $this->getPrevLink($title, $options);
    }

    /**
     * 指定した固定ページデータの次、または、前のデータを取得する
     *
     * @param Content $content
     * @param bool $overFolder フォルダ外も含めるかどうか
     * @return array 次、または、前の固定ページデータ
     * @checked
     * @noTodo
     * @unitTest
     */
    protected function getPageNeighbors($content, $overFolder = false)
    {
        $conditions = array_merge($this->ContentsService->getConditionAllowPublish(), [
            'Contents.type <>' => 'ContentFolder',
            'Contents.site_id' => $content->site_id
        ]);
        if ($overFolder !== true) {
            $conditions['Contents.parent_id'] = $content->parent_id;
        }
        $options = [
            'field' => 'lft',
            'value' => $content->lft,
            'conditions' => $conditions,
            'order' => ['Contents.lft'],
        ];
        return $this->ContentsService->getNeighbors($options);
    }

    /**
     * 公開状態のサイトを全て取得する
     *
     * @return \Cake\Datasource\ResultSetInterface
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためテスト不要
     */
    public function getPublishedSites()
    {
        /** @var SitesTable $sites */
        $sites = TableRegistry::getTableLocator()->get('BaserCore.Sites');
        return $sites->getPublishedAll();
    }

    /**
     * フロントページにおいて現在のサイトを取得する
     * @return false|Site
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getCurrentSite()
    {
        if (BcUtil::isAdminSystem()) return false;
        return $this->getView()->getRequest()->getAttribute('currentSite');
    }

    /**
     * フロントページにおいて現在のコンテンツを取得する
     *
     * @return Content|null|false 現在のコンテンツ。管理画面の場合は false
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getCurrentContent()
    {
        if (BcUtil::isAdminSystem()) return false;
        return $this->getView()->getRequest()->getAttribute('currentContent');
    }

}
