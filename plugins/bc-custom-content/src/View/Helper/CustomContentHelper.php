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

namespace BcCustomContent\View\Helper;

use BcCustomContent\Service\CustomEntriesService;
use Cake\Utility\Hash;
use Cake\Core\Configure;
use Cake\ORM\TableRegistry;
use BaserCore\Utility\BcUtil;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;
use BaserCore\Annotation\UnitTest;
use BaserCore\Utility\BcContainerTrait;
use BaserCore\View\Helper\BcTimeHelper;
use Cake\Http\Exception\NotFoundException;
use BcCustomContent\Model\Entity\CustomEntry;
use BcCustomContent\Model\Entity\CustomField;
use BaserCore\Service\ContentsServiceInterface;
use BcCustomContent\Model\Entity\CustomContent;
use BcCustomContent\Service\CustomLinksService;
use BcCustomContent\Service\CustomLinksServiceInterface;
use BcCustomContent\Service\CustomEntriesServiceInterface;
use BcCustomContent\Service\Front\CustomContentFrontServiceInterface;
use Cake\Datasource\EntityInterface;

/**
 * CustomContentHelper
 *
 * @property BcTimeHelper $BcTime
 */
#[\AllowDynamicProperties]
class CustomContentHelper extends CustomContentAppHelper
{

    /**
     * Trait
     */
    use BcContainerTrait;

    /**
     * ヘルパ
     * @var string[]
     */
    public array $helpers = [
        'BaserCore.BcBaser',
        'BaserCore.BcTime'
    ];

    /**
     * カスタムリンクのキャッシュ
     *
     * CustomContentHelper::getLinks() で取得、保存
     * CustomContentHelper::clearCacheLinks() で削除
     *
     * @var array
     */
    private $cacheLinks = [];

    /**
     * カスタムコンテンツのタイトルを取得する
     *
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getTitle()
    {
        // コンテンツのタイトルは編集者が入力した値のため、エスケープして返す（格納型 XSS 対策）
        return h((string)$this->_View->getRequest()->getAttribute('currentContent')->title);
    }

    /**
     * カスタムコンテンツのタイトルを出力する
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドに付きテスト不要
     */
    public function title(): void
    {
        echo $this->getTitle();
    }

    /**
     * カスタムコンテンツに説明文が存在するか判定する
     *
     * @param CustomContent $content カスタムコンテンツ
     * @return bool 存在する場合は true を返す
     * @checked
     * @noTodo
     * @unitTest
     */
    public function descriptionExists(CustomContent $content)
    {
        return (bool)$content->description;
    }

    /**
     * カスタムコンテンツの説明文を取得する
     *
     * @param CustomContent $content カスタムコンテンツ
     * @return string 説明文
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getDescription(CustomContent $content)
    {
        return $content->description;
    }

    /**
     * カスタムコンテンツの説明文を出力する
     *
     * テンプレートでは、$this->BcBaser->customContentDescription() で呼び出す。
     *
     * @param CustomContent $content カスタムコンテンツ
     * @return void
     * @checked
     * @noTodo
     */
    public function description(CustomContent $content)
    {
        echo $this->getDescription($content);
    }

    /**
     * カスタムエントリーのタイトルを取得する
     *
     * エスケープはしないため、出力時は h() を利用する。
     *
     * @param CustomEntry $entry カスタムエントリー
     * @return string タイトル
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getEntryTitle(CustomEntry $entry)
    {
        return $entry->title;
    }

    /**
     * カスタムエントリーのタイトルを出力する
     *
     * テンプレートでは、$this->BcBaser->customEntryTitle() で呼び出す。
     *
     * @param CustomEntry $entry カスタムエントリー
     * @param array $options オプション（初期値 : []）
     *  - `link`: 詳細ページへのリンクタグとして出力するかどうか（初期値：true）
     * @return void
     * @checked
     * @noTodo
     */
    public function entryTitle(CustomEntry $entry, array $options = [])
    {
        $options = array_merge([
            'link' => true
        ], $options);
        if ($options['link']) {
            $this->BcBaser->link(
                $this->getEntryTitle($entry),
                $this->getEntryUrl($entry, false),
            );
        } else {
            echo h($this->getEntryTitle($entry));
        }
    }

    /**
     * カスタムエントリーの公開日を取得する
     *
     * @param CustomEntry $entry カスタムエントリー
     * @return string ロケールの標準の形式に変換した公開日。公開日がない場合は空文字
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getPublished(CustomEntry $entry)
    {
        return $this->BcTime->format($entry->published);
    }

    /**
     * カスタムエントリーの公開日を出力する
     *
     * テンプレートでは、$this->BcBaser->customEntryPublished() で呼び出す。
     *
     * @param CustomEntry $entry カスタムエントリー
     * @return void
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドに付きテスト不要
     */
    public function published(CustomEntry $entry)
    {
        echo $this->getPublished($entry);
    }

    /**
     * カスタムエントリーのフィールドのタイトルを取得する
     *
     * エスケープ済みの値を返す。
     * テンプレートでは、$this->BcBaser->getCustomFieldTitle() で呼び出す。
     *
     * @param CustomEntry|array $entry カスタムエントリー
     * @param string $fieldName フィールド名
     * @return string フィールドのタイトル
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getFieldTitle(mixed $entry, string $fieldName)
    {
        if (is_array($entry)) $entry = new CustomEntry($entry);
        $customLink = $this->getLink($entry->custom_table_id, $fieldName);
        return h($customLink->title);
    }

    /**
     * カスタムエントリーのフィールドの値を取得する
     *
     * フィールドのタイプに応じて、表示用に整形した値を返す。
     * フロントに表示しない設定のフィールドの場合は、空文字を返す。
     * テンプレートでは、$this->BcBaser->getCustomFieldValue() で呼び出す。
     *
     * @param CustomEntry|array $entry カスタムエントリー
     * @param string $fieldName フィールド名
     * @param array $options オプション（初期値 : []）
     *  - `escape` : 値をエスケープするかどうか（初期値 : true）
     *  - `beforeHead` / `afterHead` : 前見出しと後見出しを付けるかどうか。管理画面のみ有効（初期値 : true）
     *  - `beforeLinefeed` / `afterLinefeed` : 前後の改行を付けるかどうか。管理画面のみ有効（初期値 : true）
     *  ※ その他のオプションについては、フィールドのタイプごとのヘルパー（例：BcCcFileHelper）の get() を参照
     * @return mixed フィールドの値。グループの場合は、中のフィールドの値の配列
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getFieldValue(mixed $entry, string $fieldName, array $options = [])
    {
        if (is_array($entry)) $entry = new CustomEntry($entry);
        $options = array_merge([
            'escape' => true,
            'beforeHead' => true,
            'afterHead' => true,
            'beforeLinefeed' => true,
            'afterLinefeed' => true,
            'entity' => $entry
        ], $options);

        $customLink = $this->getLink($entry->custom_table_id, $fieldName);

        if (empty($customLink->display_front)) return '';
        /** @var CustomField $field */
        $field = $customLink->custom_field;

        if ($field->type === 'group') return $entry->{$fieldName};

        if (method_exists($this->{$field->type}, 'get')) {
            $out = $this->{$field->type}->get($entry->{$fieldName}, $customLink, $options);
            if (BcUtil::isAdminSystem()) {
                if ($options['beforeHead'] && $customLink->before_head) $out = "{$customLink->before_head}&nbsp;{$out}";
                if ($options['beforeLinefeed'] && $customLink->before_linefeed) $out = "<br>{$out}";
                if ($options['afterHead'] && $customLink->after_head) $out = "{$out}&nbsp;{$customLink->after_head}";
                if ($options['afterLinefeed'] && $customLink->after_linefeed) $out = "$out<br>";
            }
            return $out;
        }
        return '';
    }

    /**
     * フィールド名を指定して、関連リンク（テーブルに設定されたフィールドの情報）のエンティティを取得する
     *
     * 最初に取得したテーブルの内容を保持するため、別のテーブルを扱う場合は、先に clearCacheLinks() を呼び出す。
     *
     * @param int $tableId カスタムテーブルID
     * @param string $fieldName フィールド名
     * @return CustomLink|false 関連リンク。存在しない場合は false
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getLink(int $tableId, string $fieldName)
    {
        if (!$this->cacheLinks) {
            $links = $this->getLinks($tableId, false)->toArray();
            $arrayLinks = array_combine(Hash::extract($links, '{n}.name'), array_values($links));
            $this->cacheLinks = $arrayLinks;
        }
        if (isset($this->cacheLinks[$fieldName])) {
            return $this->cacheLinks[$fieldName];
        }
        return false;
    }

    /**
     * テーブルIDとフィールド名を指定して、カスタムフィールドを取得する
     *
     * @param int $tableId カスタムテーブルID
     * @param string $fieldName フィールド名
     * @return CustomField|false カスタムフィールド。存在しない場合は false
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getField(int $tableId, string $fieldName): CustomField|false
    {
        $link = $this->getLink($tableId, $fieldName);
        if (!$link || empty($link->custom_field)) return false;
        return $link->custom_field;
    }

    /**
     * 繰り返しを利用するグループフィールドかどうか判定する
     *
     * @param CustomEntry $customEntry カスタムエントリー
     * @param string $fieldName フィールド名
     * @return bool 繰り返しを利用するグループの場合は true を返す
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isLoop(CustomEntry $customEntry, string $fieldName): bool
    {
        $link = $this->getLink($customEntry->custom_table_id, $fieldName);
        if (!$link || empty($link->custom_field)) return false;
        return ($link->use_loop && $link->custom_field->type === 'group');
    }

    /**
     * 有効な関連リンク（テーブルに設定されたフィールドの情報）の一覧を取得する
     *
     * テンプレートでは、$this->BcBaser->getCustomLinks() で呼び出す。
     *
     * @param int $tableId カスタムテーブルID
     * @param bool $isThreaded グループの中のフィールドを `children` にまとめた階層構造で取得するかどうか（初期値 : true）
     * @return \Cake\Datasource\ResultSetInterface 関連リンクの一覧
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getLinks(int $tableId, bool $isThreaded = true)
    {
        if ($isThreaded) {
            $options = ['finder' => 'threaded', 'contain' => ['CustomFields', 'CustomTables']];
        } else {
            $options = ['finder' => 'all', 'contain' => ['CustomFields', 'CustomTables']];
        }
        $options['status'] = true;
        /** @var CustomLinksService $linksService */
        $linksService = $this->getService(CustomLinksServiceInterface::class);
        $links = $linksService->getIndex($tableId, $options)->all();
        return $links;
    }

    /**
     * グループフィールドに属する関連リンクを取得する
     *
     * @param CustomEntry $customEntry カスタムエントリー
     * @param string $fieldName グループのフィールド名
     * @return \Cake\Datasource\ResultSetInterface 関連リンクの一覧
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getLinkChildren(CustomEntry $customEntry, string $fieldName)
    {
        $link = $this->getLink($customEntry->custom_table_id, $fieldName);
        /** @var CustomLinksService $linksService */
        $linksService = $this->getService(CustomLinksServiceInterface::class);
        return $linksService->getIndex($customEntry->custom_table_id, [
            'finder' => 'children',
            'for' => $link->id
        ])->all();
    }

    /**
     * 関連リンクのエンティティキャッシュを削除する
     * @checked
     * @noTodo
     * @unitTest
     */
    public function clearCacheLinks()
    {
        $this->cacheLinks = [];
    }

    /**
     * カスタムエントリーのフィールドについて表示対象かどうか判定する
     *
     * テンプレートでは、$this->BcBaser->isDisplayCustomField() で呼び出す。
     *
     * @param CustomEntry $entry カスタムエントリー
     * @param string $fieldName フィールド名
     * @return bool フロントに表示する設定の場合は true を返す
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isDisplayField(CustomEntry $entry, string $fieldName)
    {
        $customLink = $this->getLink($entry->custom_table_id, $fieldName);
        return (bool)$customLink->display_front;
    }

    /**
     * フィールド名を指定して、登録されているアイテムのリストを取得する
     *
     * 公開中のエントリーが存在するアイテムだけを取得する。
     * アーカイブページに対応しているタイプのフィールド以外の場合は、空の配列を返す。
     *
     * @param int $contentId コンテンツID（カスタムコンテンツIDではなく、コンテンツ管理上のID）
     * @param string $fieldName フィールド名
     * @param array $options オプション（初期値 : []）
     *  - `link` : アーカイブページへのリンクタグとして取得するかどうか（初期値 : true）
     * @return array アイテムのリスト
     */
    public function getFieldItemList(Int $contentId, string $fieldName, array $options = [])
    {
        $options = array_merge([
            'link' => true
        ], $options);

        $customFieldsTable = TableRegistry::getTableLocator()->get('BcCustomContent.CustomFields');
        $customField = $customFieldsTable->find()
            ->matching('CustomLinks', function($q) use($fieldName) {
                return $q->where(['CustomLinks.name' => $fieldName]);
            })
            ->matching('CustomLinks.CustomTables.CustomContents.Contents', function($q) use($contentId) {
                return $q->where(['Contents.id' => $contentId]);
            })
            ->contain([
                'CustomLinks',
                'CustomLinks.CustomTables',
                'CustomLinks.CustomTables.CustomContents',
                'CustomLinks.CustomTables.CustomContents.Contents'
            ]
        )->first();

        if(!$customField) {
            return [];
        }

        $type = $customField->type;
        $hasArchives = Configure::read('BcCustomContent.fieldTypes.' . $type . '.hasArchives');
        if($hasArchives !== true) {
            return [];
        }

        if (method_exists($this->{$type}, 'getFieldItemList')) {
            $source = $this->{$type}->getFieldItemList($contentId, $fieldName, $options);
            // 配列のキーが連想配列かどうかを確認し、連想配列の場合はキーを取得
            if(!isset($source[0])) {
                $targets = array_keys($source);
                $values = array_values($source);
            } else {
                $targets = $values = $source;
            }
        } else {
            $targets = $values = explode("\n", $customField->source);
        }

        $customContent = $customField->custom_links[0]->custom_table->custom_content;
        $customContentFrontService = $this->getService(CustomContentFrontServiceInterface::class);
        $customEntriesTable = TableRegistry::getTableLocator()->get('BcCustomContent.CustomEntries');
        $customEntriesTable->setup($customContent->custom_table_id);
        foreach ($targets as $key => $item) {
            if ($customContentFrontService->getCustomEntries($customContent, [$fieldName => $item])->count() === 0) {
                unset($values[$key]);
                unset($targets[$key]);
            }
        }

        // リンクを表示する
        if ($options['link'] == true) {
            $linkValues = [];
            foreach ($values as $key => $value) {
                $linkValues[] = $this->BcBaser->getLink($value, '/' . $customContent->content->name . '/archives/' . $fieldName . '/' . $targets[$key]);
            }
            return $linkValues;
        }
        return $values;

    }

    /**
     * カスタムエントリーが存在する年のリストを取得する
     *
     * 各年は、年別アーカイブページへのリンクタグとして取得する。
     *
     * @param int $contentId コンテンツID（カスタムコンテンツIDではなく、コンテンツ管理上のID）
     * @return array 年別アーカイブページへのリンクタグのリスト
     */
    public function getYearList(Int $contentId)
    {
        $contentTable = TableRegistry::getTableLocator()->get('BaserCore.Contents');
        $content = $contentTable->find()
            ->select(['entity_id'])
            ->where(['id' => $contentId])
            ->first();
        if (!$content) return [];
        $entityId = $content->entity_id;
        if(!$entityId) return [];

        $customContentTable = TableRegistry::getTableLocator()->get('BcCustomContent.CustomContents');
        $customTable = $customContentTable->find()
            ->select(['custom_table_id'])
            ->where(['id' => $entityId])
            ->first();

        // カスタムテーブルのIDを取得
        $targetEntries = TableRegistry::getTableLocator()->get('BcCustomContent.CustomEntries');
        $targetEntries->setup($customTable->custom_table_id);
        // カスタムテーブルの情報を取得
        $tables = TableRegistry::getTableLocator()->get('BcCustomContent.CustomTables');
        // カスタムテーブルのIDを指定して、テーブル情報を取得
        $targetTable = $tables->find()
            ->where(['id' => $targetEntries->tableId])
            ->first();

        $query = $targetEntries->find();
        $records = $query
            ->select(['year' => $query->func()->extract('YEAR', 'published')])
            ->distinct(['year'])
            ->all()
            ->toArray();

        foreach ($records as $record) {
            $years[] = $this->BcBaser->getLink($record->year, '/' . $targetTable->name . '/year/' . $record->year);
        }
        return $years;
    }

    /**
     * エントリーリストを取得する
     *
     * カスタムコンテンツのテンプレートフォルダにある entries テンプレートを、$customEntries と $customContent を渡して読み込む。
     * テンプレートでは、$this->BcBaser->getCustomEntries() で呼び出す。
     *
     * @param string $contentsName カスタムコンテンツのコンテンツ名。２階層目以降はURLで指定
     * @param int $limit 件数（初期値 : 5）
     * @param array $options オプション（初期値 : []）
     *  - `limit` : 件数（初期値 : $limit）
     *  - `page` : ページ数（初期値 : null）
     *  - `order` : 並び替えの基準となるフィールド（初期値 : created）
     *  - `direction` : 並び順の方向 [昇順:ASC or 降順:DESC]（初期値 : DESC）
     *  - `status` : 公開状態。publish で公開中のもの、unpublish で非公開のもの（初期値 : publish）
     *  - `title` : タイトルまたはスラッグの部分一致で絞り込む
     *  - `creator_id` : 作成者のユーザーIDで絞り込む
     *  - `published` : 公開日で絞り込む
     *  - `publishedYear` : 公開年で絞り込む
     *  ※ その他に、フィールド名をキーに指定して絞り込める。フロントの検索対象に設定されているフィールドが対象
     * @return string エントリーリスト
     * @throws NotFoundException 指定したコンテンツがカスタムコンテンツでない場合
     */
    public function getEntries(string $contentsName, int $limit = 5, array $options = []): string
    {
        $options = array_merge([
            'limit' => $limit,
            'status' => 'publish',
            'order' => 'created',
            'direction' => 'DESC',
        ], $options);
        $contentService = $this->getService(ContentsServiceInterface::class);
        $url = $this->parseContentsName($contentsName);
        $content = $contentService->Contents->findByUrl($url, ['Contain' => ['CustomContents']]);
        if($content->type !== 'CustomContent') {
            throw new NotFoundException(__d('baser_core', '指定されたコンテンツは存在しません。'));
        }
        $request = $this->getView()->getRequest()->withAttribute('currentContent', $content);
        $this->getView()->setRequest($request);
        $service = $this->getService(CustomContentFrontServiceInterface::class);
        $customContent = $service->ContentsService->get($content->entity_id);
        $service->EntriesService->setup($customContent->custom_table_id);
        $entities = $service->EntriesService->getIndex($options);
        return $this->BcBaser->getElement("BcCustomContent.../CustomContent/{$customContent->template}/entries", [
            'customEntries' => $entities,
            'customContent' => $customContent
        ]);
    }

    /**
     * コンテンツ名を、前後にスラッシュを付けたURLに変換する
     *
     * @param string $contentsName コンテンツ名（例：works）
     * @return string URL（例：/works/）
     */
    Public function parseContentsName (string $contentsName): string
    {
        if(!preg_match('/^\//', $contentsName)) {
            $contentsName = '/' . $contentsName;
        }
        if(!preg_match('/\/$/', $contentsName)) {
            $contentsName .= '/';
        }
        return $contentsName;
    }

    /**
     * エントリーリストを出力する
     *
     * テンプレートでは、$this->BcBaser->customEntries() で呼び出す。
     *
     * 《利用例》
     * $this->BcBaser->customEntries('works', 3)
     *
     * @param string $contentsName カスタムコンテンツのコンテンツ名。２階層目以降はURLで指定
     * @param int $limit 件数（初期値 : 5）
     * @param array $options オプション（初期値 : []）
     *  ※ CustomContentHelper::getEntries() を参照
     * @return void
     */
    public function entries(string $contentsName, int $limit = 5, array $options = []): void
    {
        echo $this->getEntries($contentsName, $limit, $options);
    }

    /**
     * 指定したCustomEntryの前のエントリーを取得する
     *
     * @param CustomEntry $entry カスタムエントリー
     * @return CustomEntry|null 前のエントリー。存在しない場合は null
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドに付きテスト不要
     */
    public function getPrevEntry(CustomEntry|EntityInterface $entry)
    {
        $service = $this->getService(CustomEntriesServiceInterface::class);
        $service->setup($entry->custom_table_id);
        return $service->getPrevEntry($entry);
    }

    /**
     * 指定したCustomEntryの次のエントリーを取得する
     *
     * @param CustomEntry $entry カスタムエントリー
     * @return CustomEntry|null 次のエントリー。存在しない場合は null
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドに付きテスト不要
     */
    public function getNextEntry(CustomEntry|EntityInterface $entry)
    {
        /** @var CustomEntriesService $service */
        $service = $this->getService(CustomEntriesServiceInterface::class);
        $service->setup($entry->custom_table_id);
        return $service->getNextEntry($entry);
    }

    /**
     * 指定したCustomEntryの前のエントリーが存在するか判定する
     *
     * @param CustomEntry $entry カスタムエントリー
     * @return bool 存在する場合は true を返す
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドに付きテスト不要
     */
    public function hasPrevEntry(CustomEntry|EntityInterface $entry): bool
    {
        return $this->getPrevEntry($entry) !== null;
    }

    /**
     * 指定したCustomEntryの次のエントリーが存在するか判定する
     *
     * @param CustomEntry $entry カスタムエントリー
     * @return bool 存在する場合は true を返す
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドに付きテスト不要
     */
    public function hasNextEntry(CustomEntry|EntityInterface $entry): bool
    {
        return $this->getNextEntry($entry) !== null;
    }

    /**
     * 前のエントリーへのリンクを出力する
     *
     * 前のエントリーがない場合は何も出力しない。
     * テンプレートでは、$this->BcBaser->prevCustomEntryLink() で呼び出す。
     *
     * @param CustomEntry $entry 現在のエントリー
     * @param string $title リンクテキスト（初期値 : ''）※ 省略した場合は、前のエントリーのタイトル
     * @param array $options オプション（初期値 : []）
     *  - `class` : CSSのクラス名（初期値 : prev-link）
     *  - `arrow` : リンクテキストの前に付ける文字列（初期値 : '≪ '）
     *  ※ その他のオプションについては、BcBaserHelper::getLink() を参照
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function prevLink(CustomEntry|EntityInterface $entry, string $title = '', array $options = []): void
    {
        $prev = $this->getPrevEntry($entry);
        $options = array_merge(['class' => 'prev-link', 'arrow' => '≪ '], $options);
        $arrow = $options['arrow'];
        unset($options['arrow']);
        if ($prev) {
            if (!$title) {
                $title = $prev->title;
            }
            if ($arrow) {
                $title = $arrow . $title;
            }
            $url = $this->getEntryUrl($prev, false);
            echo $this->BcBaser->getLink($title, $url, $options);
        }
    }

    /**
     * 次のエントリーへのリンクを出力する
     *
     * 次のエントリーがない場合は何も出力しない。
     * テンプレートでは、$this->BcBaser->nextCustomEntryLink() で呼び出す。
     *
     * @param CustomEntry $entry 現在のエントリー
     * @param string $title リンクテキスト（初期値 : ''）※ 省略した場合は、次のエントリーのタイトル
     * @param array $options オプション（初期値 : []）
     *  - `class` : CSSのクラス名（初期値 : next-link）
     *  - `arrow` : リンクテキストの後に付ける文字列（初期値 : ' ≫'）
     *  ※ その他のオプションについては、BcBaserHelper::getLink() を参照
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function nextLink(CustomEntry|EntityInterface $entry, string $title = '', array $options = []): void
    {
        $next = $this->getNextEntry($entry);
        $options = array_merge(['class' => 'next-link', 'arrow' => ' ≫'], $options);
        $arrow = $options['arrow'];
        unset($options['arrow']);
        if ($next) {
            if (!$title) {
                $title = $next->title;
            }
            if ($arrow) {
                $title = $title . $arrow;
            }
            $url = $this->getEntryUrl($next, false);
            echo $this->BcBaser->getLink($title, $url, $options);
        }
    }

}
