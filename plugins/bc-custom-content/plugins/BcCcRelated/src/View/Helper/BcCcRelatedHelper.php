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

namespace BcCcRelated\View\Helper;

use BaserCore\Annotation\UnitTest;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;
use BaserCore\Utility\BcContainerTrait;
use BaserCore\Utility\BcUtil;
use BaserCore\View\Helper\BcAdminFormHelper;
use BcCustomContent\Model\Entity\CustomField;
use BcCustomContent\Model\Entity\CustomLink;
use BcCustomContent\Model\Table\CustomEntriesTable;
use BcCustomContent\Service\CustomEntriesServiceInterface;
use BcCustomContent\Service\CustomTablesServiceInterface;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\ORM\TableRegistry;
use Cake\Utility\Hash;
use Cake\View\Helper;

/**
 * Class BcCcRelatedHelper
 *
 * @property BcAdminFormHelper $BcAdminForm
 */
#[\AllowDynamicProperties]
class BcCcRelatedHelper extends Helper
{

    /**
     * Trait
     */
    use BcContainerTrait;

    /**
     * Helper
     * @var string[]
     */
    public array $helpers = [
        'BaserCore.BcAdminForm' => ['templates' => 'BaserCore.bc_form']
    ];

    /**
     * テーブルリストを取得する
     * @return array
     */
    public function getTableList()
    {
        /** @var CustomTablesServiceInterface $tablesService */
        $tablesService = $this->getService(CustomTablesServiceInterface::class);
        return $tablesService->getList(['type' => 2]);
    }

    /**
     * control
     *
     * @param string $fieldName
     * @param CustomField $field
     * @param array $options
     * @return string
     */
    public function control(CustomLink $link, array $options = []): string
    {
        $field = $link->custom_field;
        if(empty($field->meta['BcCcRelated']['custom_table_id'])) return '';
        $filterName = $field->meta['BcCcRelated']['filter_name'];
        $filterValue = $field->meta['BcCcRelated']['filter_value'];
        $conditions = [];
        if($filterName && $filterValue) {
            $conditions['conditions'] = ['CustomEntries.' . $filterName => $filterValue];
        }

        /** @var CustomEntriesServiceInterface $entriesService */
        $entriesService = $this->getService(CustomEntriesServiceInterface::class);
        $currentTableId = $entriesService->CustomEntries->tableId;
        try {
            $entriesService->setup($field->meta['BcCcRelated']['custom_table_id']);
            $conditions['conditions'] = array_merge(
                $conditions['conditions'] ?? [],
                $this->getPublishConditions($entriesService->CustomEntries)
            );
            $list = $entriesService->getList($conditions);
        } catch (\Throwable $e) {
            $list = [];
        }

        $optionsType = $field->meta["BcCcRelated"]["display_type"]?? '';
        $options = array_merge([
            'type' => $optionsType,
            'options' => $list,
            'empty' => __d('baser_core', '選択してください'),
        ], $options);

        // プレビューの場合はテーブルIDが存在しない
        if($currentTableId) {
            $entriesService->setup($currentTableId);
        }
        return $this->BcAdminForm->control($link->name, $options);
    }

    /**
     * プレビュー
     *
     * @param CustomLink $link
     * @return string
     */
    public function preview(CustomLink $link)
    {
        $options = [
            ':value' => 'entity.default_value'
        ];
        return $this->control($link, $options) . '<br>' . __d('baser_core', '※ 関連データはリアルタイムでのプレビューは未対応です。保存してから確認してください。');
    }

    /**
     * Search Control
     * @param string $fieldName
     * @param CustomField $field
     * @param array $options
     * @return string
     */
    public function searchControl(CustomLink $link, array $options = []): string
    {
        return $this->control($link, $options);
    }

    /**
     * Get
     *
     * @param mixed $fieldValue
     * @param CustomLink $link
     * @param array $options
     * @return mixed
     */
    public function get($fieldValue, CustomLink $link, array $options = [])
    {
        $options = array_merge([
            'getRelatedBody' => false,
            'separator' => ' / ',
            'escape' => true,
        ], $options);

        if (!$fieldValue) return '';

        /** @var CustomEntriesServiceInterface $entriesService */
        $entriesService = $this->getService(CustomEntriesServiceInterface::class);
        $entriesService->setup($link->custom_field->meta['BcCcRelated']['custom_table_id']);
        if(is_array($fieldValue)){
            $entries = [];
            foreach($fieldValue as $value) {
                $entry = $this->getDisplayEntry($entriesService, $value);
                if (!$entry) continue;
                $entries[] = $entry->{$entry->custom_table->display_field};
            }
            if ($options['getRelatedBody']) {
                return $entries;
            }
            if ($options['escape']) {
                $entries = array_map(fn($entry) => h($entry), $entries);
            }
            return implode($options['separator'], $entries);
        }else{
            $entry = $this->getDisplayEntry($entriesService, $fieldValue);
            if (!$entry) return '';
        }

        if ($options['getRelatedBody'])
            return $entry;

        $value = $entry->{$entry->custom_table->display_field};
        return $options['escape'] ? h($value) : $value;
    }

    /**
     * フィールド名を指定して、関連先のテーブルに登録されているエントリーのリストを取得する
     *
     * @param int $contentId コンテンツID（カスタムコンテンツIDではなく、コンテンツ管理上のID）
     * @param string $fieldName フィールド名
     * @return array エントリーIDをキー、関連先のテーブルの表示フィールドの値を値とするリスト
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getFieldItemList(Int $contentId, string $fieldName)
    {
        // 対象のカスタムコンテンツで利用しているフィールドに限定する
        $customFieldsTable = TableRegistry::getTableLocator()->get('BcCustomContent.CustomFields');
        $customField = $customFieldsTable->find()
            ->matching('CustomLinks', function($q) use($fieldName) {
                return $q->where(['CustomLinks.name' => $fieldName]);
            })
            ->matching('CustomLinks.CustomTables.CustomContents.Contents', function($q) use($contentId) {
                return $q->where(['Contents.id' => $contentId]);
            })
            ->first();
        if(!$customField) return [];

        $customTableId = $customField->meta['BcCcRelated']['custom_table_id']?? null;
        if(!$customTableId) return [];

        // 表示フィールドは、関連先のテーブルの設定を利用する
        $customTablesTable = TableRegistry::getTableLocator()->get('BcCustomContent.CustomTables');
        $customTable = $customTablesTable->find()->where(['CustomTables.id' => $customTableId])->first();
        if(!$customTable) return [];
        $displayField = $customTable->display_field;

        $customEntriesTable = TableRegistry::getTableLocator()->get('BcCustomContent.CustomEntries');
        $customEntriesTable->setup($customTableId);
        // display_field / filter_name は設定値だが任意の文字列を保存できるため、
        // SELECT 句・WHERE 句のキーへ連結する前に識別子として妥当かつ実在するフィールドに限定する
        if (!$this->isSafeFieldName($customEntriesTable, $displayField)) return [];
        $query = $customEntriesTable->find()
            ->select([
                'CustomEntries.id',
                'CustomEntries.' . $displayField
        ]);

        $filterName = $customField->meta['BcCcRelated']['filter_name']?? null;
        $filterValue = $customField->meta['BcCcRelated']['filter_value']?? null;

        if($filterName && $filterValue && $this->isSafeFieldName($customEntriesTable, $filterName)) {
            $query->where(['CustomEntries.' . $filterName => $filterValue]);
        }
        $query->where($this->getPublishConditions($customEntriesTable));
        $customEntries = $query->all()->toArray();

        $entryTitles = Hash::combine($customEntries, '{n}.id', '{n}.' . $displayField);

        return $entryTitles;
    }


    /**
     * 公開側で関連データを絞り込む条件を取得する
     *
     * コンテンツタイプのテーブルだけを対象とする。
     * マスタタイプのテーブルは、管理画面に公開状態の項目がなく、公開状態を持たないものとして扱う。
     *
     * @param CustomEntriesTable $customEntriesTable setup() 済みのテーブル
     * @return array
     */
    private function getPublishConditions(CustomEntriesTable $customEntriesTable): array
    {
        if (BcUtil::isAdminSystem()) return [];
        $table = $customEntriesTable->CustomTables->get($customEntriesTable->tableId);
        if ((string)$table->type !== '1') return [];
        return $customEntriesTable->getConditionAllowPublish();
    }

    /**
     * 表示対象の関連データのエントリーを取得する
     *
     * 関連先のエントリーが削除されている場合や、表示対象でない場合は null を返す。
     *
     * @param CustomEntriesServiceInterface $entriesService
     * @param mixed $id エントリーID
     * @return EntityInterface|null
     */
    private function getDisplayEntry(CustomEntriesServiceInterface $entriesService, mixed $id): ?EntityInterface
    {
        try {
            $entry = $entriesService->get($id, ['contain' => 'CustomTables']);
        } catch (RecordNotFoundException) {
            return null;
        }
        return $this->isDisplayEntry($entriesService, $entry)? $entry : null;
    }

    /**
     * 関連データのエントリーを表示してよいか判定する
     *
     * @param CustomEntriesServiceInterface $entriesService
     * @param EntityInterface $entry CustomTables を含むエントリー
     * @return bool
     */
    private function isDisplayEntry(CustomEntriesServiceInterface $entriesService, EntityInterface $entry): bool
    {
        if (BcUtil::isAdminSystem()) return true;
        if ((string)$entry->custom_table->type !== '1') return true;
        return (bool)$entriesService->isAllowPublish($entry);
    }

    /**
     * フィールド名が識別子として妥当で、テーブルに実在するか判定する
     *
     * @param \Cake\ORM\Table $table
     * @param mixed $fieldName
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isSafeFieldName($table, $fieldName): bool
    {
        if (!is_string($fieldName) || !preg_match('/^[a-z0-9_]+$/', $fieldName)) return false;
        return $table->hasField($fieldName);
    }

}
