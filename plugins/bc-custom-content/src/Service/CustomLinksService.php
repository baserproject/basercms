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

namespace BcCustomContent\Service;

use BaserCore\Utility\BcContainerTrait;
use BcCustomContent\Model\Table\CustomLinksTable;
use BcCustomContent\Utility\CustomContentUtil;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\QueryInterface;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use BaserCore\Annotation\UnitTest;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;
use Cake\Utility\Hash;

/**
 * CustomLinksService
 *
 * @property CustomLinksTable $CustomLinks
 */
class CustomLinksService implements CustomLinksServiceInterface
{

    /**
     * Trait
     */
    use BcContainerTrait;

    /**
     * CustomLinks Table
     * @var CustomLinksTable|Table
     */
    public CustomLinksTable|Table $CustomLinks;

    /**
     * Constructor
     * @checked
     * @noTodo
     * @unitTest
     */
    public function __construct()
    {
        $this->CustomLinks = TableRegistry::getTableLocator()->get('BcCustomContent.CustomLinks');
    }

    /**
     * 関連フィールド単一データ取得
     *
     * @param int $id
     * @param array $options
     * @return \Cake\Datasource\EntityInterface
     * @checked
     * @noTodo
     * @unitTest
     */
    public function get(int $id, array $options = [])
    {
        $options = array_merge([
            'status' => '',
            'contain' => [
                'CustomFields'
            ]
        ], $options);
        $conditions = [];
        if ($options['status'] === 'publish') {
            $conditions = $this->CustomLinks->CustomTables->CustomContents->Contents->getConditionAllowPublish();
            $conditions = array_merge($conditions, ['CustomLinks.status' => true]);
            if(!isset($options['contain']['CustomTables'])) {
                $options['contain']['CustomTables'] = ['CustomContents' => ['Contents']];
            }
        }
        return $this->CustomLinks->get($id,
            contain: $options['contain'],
            conditions: $conditions
        );
    }

    /**
     * 関連フィールドの一覧データを取得する
     *
     * @param int $tableId
     * @param array $options
     * @return QueryInterface
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getIndex(int $tableId, array $options = [])
    {
        $options = array_merge([
            'finder' => 'threaded',
            'status' => null,
            'limit' => null,
            'page' => null,
            'for' => null,
            'contain' => [
                'CustomFields',
                'CustomTables' => [
                    'CustomContents' => ['Contents']
                ]
            ]
        ], $options);

        $findOptions = [];
        if (!is_null($options['for'])) {
            $findOptions['for'] = $options['for'];
        }

        $query = $this->CustomLinks->find($options['finder'], ...$findOptions)
            ->orderBy('CustomLinks.lft ASC');

        if (!is_null($options['limit'])) {
            if(!is_null($options['page'])) {
                $query = $query->limit($options['limit'])->page($options['page']);
            } else {
                $query = $query->limit($options['limit']);
            }
        }
        return $this->createIndexConditions($query, $tableId, $options);
    }

    /**
     * 関連フィールドのインデックス条件を作成する
     * @param QueryInterface $query
     * @param int $tableId
     * @param array $params
     * @return QueryInterface
     * @noTodo
     * @checked
     * @unitTest
     */
    public function createIndexConditions(QueryInterface $query, int $tableId, array $params): QueryInterface
    {
        $params = array_merge([
            'name' => null,
            'status' => null,
        ], $params);

        $conditions = ['CustomLinks.custom_table_id' => $tableId];
        if ($params['status'] === 'publish') {
            $publishContain = ['CustomTables' => ['CustomContents' => ['Contents']]];
            if (!isset($params['contain'])) {
                $params['contain'] = $publishContain;
            } else {
                // 既存のcontainと公開用のcontainをマージ
                $params['contain'] = array_merge_recursive($params['contain'], $publishContain);
            }
            $fields = $this->CustomLinks->getSchema()->columns();
            $query->select($fields);
            $conditions = array_merge(
                $conditions,
                ['CustomLinks.status' => true],
                $this->CustomLinks->CustomTables->CustomContents->Contents->getConditionAllowPublish()
            );
        }
        if(!is_null($params['name'])) {
            $conditions = array_merge($conditions, ['CustomLinks.name' => $params['name']]);
        }

        if (!isset($params['contain']) || is_null($params['contain'])) $params['contain'] = [];
        return $query->where($conditions)->contain($params['contain']);
    }

    /**
     * @param int $tableId
     * @return array
     *
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getList(int $tableId): array
    {
        $conditions = ['CustomLinks.custom_table_id' => $tableId];
        return $this->CustomLinks
            ->find('list', keyField: 'id', valueField: 'title')
            ->where($conditions)->toArray();
    }

    /**
     * 関連フィールドを新規登録する
     *
     * @param array $postData
     * @return EntityInterface
     *
     * @checked
     * @noTodo
     * @unitTest
     */
    public function create(array $postData)
    {
        $this->CustomLinks->getConnection()->begin();
        try {
            $entity = $this->CustomLinks->patchEntity($this->CustomLinks->newEmptyEntity(), $postData);
            $entity = $this->CustomLinks->saveOrFail($entity);
            /** @var CustomEntriesService $customEntriesService */
            $customEntriesService = $this->getService(CustomEntriesServiceInterface::class);
            $field = $this->CustomLinks->CustomFields->get($entity->custom_field_id);
            $columnType = CustomContentUtil::getPluginSetting($field->type, 'columnType');
            if (!$columnType) $columnType = 'text';
            $customEntriesService->addField($entity->custom_table_id, $entity->name, $columnType);
        } catch (\Throwable $e) {
            $this->CustomLinks->getConnection()->rollback();
            throw $e;
        }
        $this->CustomLinks->getConnection()->commit();
        return $entity;
    }

    /**
     * 関連フィールドを編集する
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
        $this->CustomLinks->getConnection()->begin();
        try {
            $oldName = $entity->name;
            unset($postData['custom_field']);
            $entity = $this->CustomLinks->patchEntity($entity, $postData);
            $result = $this->CustomLinks->saveOrFail($entity);
            if($oldName !== $entity->name) {
                /** @var CustomEntriesService $customEntriesService */
                $customEntriesService = $this->getService(CustomEntriesServiceInterface::class);
                $customEntriesService->renameField($entity->custom_table_id, $oldName, $entity->name);
            }
        } catch (\Throwable $e) {
            $this->CustomLinks->getConnection()->rollback();
            throw $e;
        }
        $this->CustomLinks->getConnection()->commit();
        return $result;
    }

    /**
     * コントロールソースを取得する
     *
     * @param string $field
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getControlSource(string $field, $options = []): array
    {
        if ($field === 'parent_id') {
            return $this->getGroupList($options['tableId']);
        }
        return [];
    }

    /**
     * 関連フィールドのグループのリストを取得する
     *
     * @param int $tableId
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getGroupList(int $tableId)
    {
        $query = $this->CustomLinks->find('list')
            ->contain(['CustomFields'])
            ->where([
                'CustomLinks.custom_table_id' => $tableId,
                'CustomFields.type' => 'group',
                'CustomLinks.status' => true
            ]);
        return $query->toArray();
    }

    /**
     * 関連フィールドを削除する
     *
     * エントリーテーブルのカラムも削除する
     *
     * @param int $id
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function delete(int $id): bool
    {
        $this->CustomLinks->getConnection()->begin();
        try {
            $entity = $this->CustomLinks->get($id);
            // グループを削除すると配下の関連フィールドも TreeBehavior により削除されるため、
            // エントリー用テーブルの列も合わせて削除できるよう、削除前に取得しておく
            $this->CustomLinks->setTreeScope($entity->custom_table_id);
            $children = $this->CustomLinks->find('children', for: $id)->all()->toList();
            $result = $this->CustomLinks->delete($entity);

            /** @var CustomEntriesService $customEntriesService */
            $customEntriesService = $this->getService(CustomEntriesServiceInterface::class);
            foreach([$entity, ...$children] as $link) {
                $customEntriesService->removeField($link->custom_table_id, $link->name);
            }
        } catch (\Throwable $e) {
            $this->CustomLinks->getConnection()->rollback();
            throw $e;
        }
        $this->CustomLinks->getConnection()->commit();
        return $result;
    }

    /**
     * 削除されたフィールドの反映、並び順の更新を実行
     *
     * @param int $tableId
     * @param array $customLinks
     *
     * @checked
     * @noTodo
     * @unitTest
     */
    public function updateFields(int $tableId, array $customLinks)
    {
        $this->deleteFields($tableId, $customLinks);
        $this->CustomLinks->updateSort($customLinks);
    }

    /**
     * 削除されたフィールドを反映する
     *
     * 存在対象のフィールド以外を削除する
     *
     * @param int $tableId
     * @param array $customLinks 存在対象のフィールド
     * @checked
     * @noTodo
     * @unitTest
     */
    public function deleteFields(int $tableId, array $customLinks)
    {
        // 親を先に削除すると、子も TreeBehavior により削除されて取得できなくなるため、子から順に処理する
        $entities = $this->CustomLinks->find()
            ->where(['custom_table_id' => $tableId])
            ->orderBy(['CustomLinks.lft' => 'DESC'])
            ->all();
        $existsIds = Hash::extract($customLinks, '{n}.id');
        $removeIds = array_diff($entities->extract('id')->toList(), $existsIds);
        if (!$removeIds) return;

        // 残すフィールドの親を削除する場合は、一緒に削除されないよう先に最上位へ移動する
        foreach($entities as $entity) {
            if (in_array($entity->id, $removeIds) || !in_array($entity->parent_id, $removeIds)) continue;
            $entity = $this->CustomLinks->get($entity->id);
            $entity->parent_id = null;
            $this->CustomLinks->saveOrFail($entity);
        }

        foreach($removeIds as $id) {
            // グループの削除に伴い、既に削除されている場合がある
            if (!$this->CustomLinks->exists(['id' => $id])) continue;
            $this->delete($id);
        }
    }

    /**
     * フィールド名をもとにカスタムリンクの単一データを取得する
     *
     * @param string $name
     * @return EntityInterface
     * @checked
     * @noTodo
     * @unitTest
     */
    public function findByName(string $name, array $queryParams = [])
    {
        $options = array_merge([
            'status' => null,
            'contain' => null,
            'custom_table_id' => null
        ], $queryParams);
        $conditions = [
            'CustomLinks.name' => $name
        ];
        // status 指定時に name 条件が上書きされ別のフィールド定義を返していた問題を修正
        if(!is_null($options['status'])) $conditions['CustomLinks.status'] = $options['status'];
        if(!is_null($options['custom_table_id'])) $conditions['CustomLinks.custom_table_id'] = (int)$options['custom_table_id'];
        $query = $this->CustomLinks->find()->where($conditions);
        if(!is_null($options['contain'])) {
            $query->contain($options['contain']);
        }
        $entitiy = $query->first();
        if(!$entitiy) {
            return [];
        }
        return $query->first()->toArray();
    }

}
