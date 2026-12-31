<?php
declare(strict_types=1);

namespace BcMcp\Mcp\BcCustomContent;

use BcCustomContent\Service\CustomFieldsService;
use BcCustomContent\Service\CustomFieldsServiceInterface;
use BcCustomContent\Service\CustomTablesService;
use BcCustomContent\Service\CustomTablesServiceInterface;
use BcMcp\Mcp\BaseMcpTool;
use Cake\ORM\TableRegistry;

/**
 * カスタムテーブルツールクラス
 *
 * カスタムテーブルのCRUD操作を提供
 */
class CustomTablesTool extends BaseMcpTool
{

    /**
     * カスタムテーブル関連のツールをサーバーに登録する
     *
     * @param \Mcp\Server\McpServer $server SDK のサーバー
     * @return \Mcp\Server\McpServer
     */
    public function registerTools(\Mcp\Server\McpServer $server): \Mcp\Server\McpServer
    {
        return $server
            ->tool(
                callback: [$this, 'addCustomTable'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_CREATE,
                name: 'addCustomTable',
                description: 'カスタムテーブルを追加し、指定されたカスタムフィールドを関連付けます。フィールドを関連付けるためには、事前にカスタムフィールドが作成されている必要があります。',
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'title' => ['type' => 'string', 'description' => 'テーブルタイトル（必須）'],
                        'name' => ['type' => 'string', 'description' => 'テーブル名（英数小文字、アンダースコアのみ）'],
                        'type' => ['type' => 'number', 'enum' => [1, 2], 'description' => 'テーブルタイプ（1:コンテンツ, 2:マスタ）（初期値は1）'],
                        'displayField' => ['type' => 'string', 'description' => '表示フィールド（type がコンテンツの場合に指定要、title / name / 関連付いたカスタムリンクの name から選択、初期値は title）'],
                        'hasChild' => ['type' => 'boolean', 'description' => '子テーブルを持つかどうか（false:持たない, true:持つ）（type がマスタの場合に指定が可能。初期値は0）'],
                        'customFieldNames' => [
                            'type' => 'array',
                            'items' => ['type' => 'string'],
                            'description' => '関連付けるカスタムフィールドの名前配列'
                        ]
                    ],
                    'required' => ['title']
                ]
            )
            ->tool(
                callback: [$this, 'editCustomTable'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_UPDATE,
                name: 'editCustomTable',
                description: '指定されたIDのカスタムテーブルを編集します',
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => 'カスタムテーブルID（必須）'],
                        'title' => ['type' => 'string', 'description' => 'テーブルタイトル'],
                        'name' => ['type' => 'string', 'description' => 'テーブル名（英数小文字、アンダースコアのみ）'],
                        'type' => ['type' => 'number', 'enum' => [1, 2], 'description' => 'テーブルタイプ（1:コンテンツ, 2:マスタ）'],
                        'displayField' => ['type' => 'string', 'description' => '表示フィールド（type がコンテンツの場合に指定要、title / name / 関連付いたカスタムリンクの name から選択）'],
                        'hasChild' => ['type' => 'boolean', 'description' => '子テーブルを持つかどうか（false:持たない, true:持つ）（type がマスタの場合に指定が可能）'],
                        'customFieldNames' => [
                            'type' => 'array',
                            'items' => ['type' => 'string'],
                            'description' => '関連付けるカスタムフィールドの名前配列（省略時は変更なし。含めなかったフィールドは、登録済みの値ごと外れる）'
                        ]
                    ],
                    'required' => ['id']
                ]
            )
            ->tool(
                callback: [$this, 'getCustomTables'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_READ,
                name: 'getCustomTables',
                description: 'カスタムテーブルの一覧を取得します',
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'type' => ['type' => 'string', 'description' => 'テーブルタイプ']
                    ]
                ]
            )
            ->tool(
                callback: [$this, 'getCustomTable'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_READ,
                name: 'getCustomTable',
                description: '指定されたIDのカスタムテーブルを取得します',
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => 'カスタムテーブルID（必須）']
                    ],
                    'required' => ['id']
                ]
            )
            ->tool(
                callback: [$this, 'deleteCustomTable'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_DELETE,
                name: 'deleteCustomTable',
                description: '指定されたIDのカスタムテーブルを削除します',
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => 'カスタムテーブルID（必須）']
                    ],
                    'required' => ['id']
                ]
            );
    }

    /**
     * 権限チェック用のURLを取得する
     * @param $action
     * @param $args
     * @return false|string[]
     */
    public static function getPermissionUrl($action, $args = [])
    {
        switch ($action) {
            case 'addCustomTable':
                return ['POST' => "/bc-custom-content/custom_tables/add.json"];
            case 'editCustomTable':
                if(empty($args['id'])) return false;
                return ['POST' => "/bc-custom-content/custom_tables/edit/{$args['id']}.json"];
            case 'getCustomTables':
                return ['GET' => "/bc-custom-content/custom_tables/index.json"];
            case 'getCustomTable':
                if(empty($args['id'])) return false;
                return ['GET' => "/bc-custom-content/custom_tables/view/{$args['id']}.json"];
            case 'deleteCustomTable':
                if(empty($args['id'])) return false;
                return ['POST' => "/bc-custom-content/custom_tables/delete/{$args['id']}.json"];
            default:
                return false;
        }
    }

    /**
     * カスタムテーブルを追加
     */
    public function addCustomTable(
        string $title,
        ?string $name = null,
        ?int $type = 1,
        ?string $displayField = 'title',
        bool|int|null $hasChild = false,
        ?array $customFieldNames = [],
        ?int $loginUserId = null
    ): array
    {
        return $this->executeWithErrorHandling(function() use (
            $title, $name, $type, $displayField, $hasChild, $customFieldNames, $loginUserId
        ) {
            $customTablesService = $this->getService(CustomTablesServiceInterface::class);

            $data = [
                'title' => $title,
                'name' => $name ?? 'table_' . time(),
                'type' => $type ?? 1,
                'display_field' => $displayField ?? 'title',
                'has_child' => (bool)$hasChild
            ];

            $result = $customTablesService->create($data);

            if ($result && !empty($customFieldNames)) {
                // カスタムフィールドとの関連付け
                $customLinks = $this->createCustomLinks($customFieldNames);
                if ($customLinks) {
                    // 並び順を渡さないと、指定した順と逆に並んでしまう
                    $sort = 0;
                    foreach($customLinks as $key => $customLink) {
                        $customLinks[$key]['sort'] = ++$sort;
                    }
                    $customTable = $result->toArray();
                    $customTable['custom_links'] = $customLinks;
                    $result = $customTablesService->update($result, $customTable);
                }
            }

            if ($result) {
                return $this->createSuccessResponse(
                    $result->toArray(),
                    ['customTable' => $result->toArray()],
                    sprintf('カスタムテーブル「%s」を追加しました。', $title),
                    $loginUserId
                );
            } else {
                return $this->createErrorResponse('カスタムテーブルの保存に失敗しました');
            }
        });
    }

    /**
     * カスタムフィールド名の配列からカスタムリンクの配列を作成
     * @param $customFieldNames
     * @return array
     */
    private function createCustomLinks($customFieldNames)
    {
        $customFieldsService = $this->getService(CustomFieldsServiceInterface::class);
        $customLinks = [];
        if (!empty($customFieldNames)) {
            $i = 0;
            foreach($customFieldNames as $fieldName) {
                $customField = $customFieldsService->getIndex(['name' => $fieldName])->first();
                if ($customField) {
                    $customLinks["new_" . $i + 1] = [
                        "name" => $customField->name,
                        "custom_field_id" => $customField->id,
                        "type" => $customField->type,
                        "display_front" => true,
                        "use_api" => true,
                        "status" => true,
                        "title" => $customField->title,
                        "search_target_admin" => true,
                        "search_target_front" => true
                    ];
                    $i++;
                }
            }
        }
        return $customLinks;
    }

    /**
     * カスタムテーブルの更新に渡す関連フィールドの配列を作成
     *
     * 既に関連付いているフィールドを新しく作り直すと、登録済みの値や設定が失われるため、
     * 現在の ID を引き継ぎ、関連付いていないフィールドだけを末尾に追加する。
     * no と sort は、渡さないと採番や並び順が変わってしまうため含める
     *
     * @param int $customTableId
     * @param array|null $customFieldNames 関連付けるフィールド名。null の場合は現在のものを全て引き継ぐ
     * @return array
     */
    private function buildCustomLinks(int $customTableId, ?array $customFieldNames): array
    {
        $links = TableRegistry::getTableLocator()->get('BcCustomContent.CustomLinks')->find()
            ->where(['CustomLinks.custom_table_id' => $customTableId])
            ->orderBy(['CustomLinks.lft' => 'ASC'])
            ->all()->indexBy('id')->toArray();

        $newNames = [];
        if ($customFieldNames !== null) {
            // 関連フィールドの名前は変更できるため、別のフィールドと取り違えないよう ID で照合する。
            // 該当するフィールドがない名前だけを、変更後の名前とみなす
            $fieldIds = [];
            $linkNames = [];
            foreach(array_unique($customFieldNames) as $name) {
                $field = $this->getService(CustomFieldsServiceInterface::class)->getIndex(['name' => $name])->first();
                if ($field) {
                    $fieldIds[$field->id] = $name;
                } else {
                    $linkNames[] = $name;
                }
            }
            $links = array_filter($links, fn($link) =>
                isset($fieldIds[$link->custom_field_id]) || in_array($link->name, $linkNames, true)
            );
            foreach($links as $link) unset($fieldIds[$link->custom_field_id]);
            $newNames = array_values($fieldIds);
        }

        $customLinks = [];
        $sorts = [];
        foreach($links as $link) {
            // 親のグループを外す場合は、一緒に削除されないように最上位へ移す
            $parentId = isset($links[$link->parent_id])? $link->parent_id : null;
            // 並び順は同じ階層の中での順番
            $sorts[(int)$parentId] = ($sorts[(int)$parentId] ?? 0) + 1;
            $customLinks[] = [
                'id' => $link->id,
                'no' => $link->no,
                'parent_id' => $parentId,
                'sort' => $sorts[(int)$parentId]
            ];
        }
        foreach($this->createCustomLinks($newNames) as $newLink) {
            $sorts[0] = ($sorts[0] ?? 0) + 1;
            $customLinks[] = $newLink + ['sort' => $sorts[0]];
        }
        return $customLinks;
    }

    /**
     * カスタムテーブル一覧を取得
     */
    public function getCustomTables($type = null): array
    {
        return $this->executeWithErrorHandling(function() use ($type) {
            /** @var CustomTablesService $customTablesService */
            $customTablesService = $this->getService(CustomTablesServiceInterface::class);

            $conditions = [];
            if (!empty($type)) $conditions['type'] = $type;

            $results = $customTablesService->getIndex($conditions)->toArray();
            return $this->createSuccessResponse($results);
        });
    }

    /**
     * カスタムテーブルを取得
     */
    public function getCustomTable(int $id): array
    {
        return $this->executeWithErrorHandling(function() use ($id) {
            /** @var CustomFieldsService $customTablesService */
            $customTablesService = $this->getService(CustomTablesServiceInterface::class);
            $result = $customTablesService->get($id);

            if ($result) {
                return $this->createSuccessResponse($result->toArray());
            } else {
                return $this->createErrorResponse('指定されたIDのカスタムテーブルが見つかりません');
            }
        });
    }

    /**
     * カスタムテーブルを編集
     */
    public function editCustomTable(
        int $id,
        ?string $title = null,
        ?string $name = null,
        ?int $type = null,
        ?string $displayField = null,
        bool|int|null $hasChild = null,
        ?array $customFieldNames = null,
        ?int $loginUserId = null
    ): array
    {
        return $this->executeWithErrorHandling(function() use (
            $id, $title, $name, $type, $displayField, $hasChild, $customFieldNames, $loginUserId
        ) {
            /** @var CustomTablesService $customTablesService */
            $customTablesService = $this->getService(CustomTablesServiceInterface::class);
            // 関連フィールドを読み込んでおかないと、引き継ぐ際に新規扱いになる
            $entity = $customTablesService->get($id, ['contain' => ['CustomLinks']]);

            if (!$entity) return $this->createErrorResponse('指定されたIDのカスタムテーブルが見つかりません');

            $data = [];
            if ($title !== null) $data['title'] = $title;
            if ($name !== null) $data['name'] = $name;
            if ($type !== null) $data['type'] = $type;
            if ($displayField !== null) $data['display_field'] = $displayField;
            if ($hasChild !== null) $data['has_child'] = (bool)$hasChild;

            // 関連フィールドは渡したものだけが残るため、引き継ぐものも含めて渡す
            $data['custom_links'] = $this->buildCustomLinks($id, $customFieldNames);

            $result = $customTablesService->update($entity, $data);
            // 外したフィールドがグループの配下に残って見えないよう、保存後の状態を取得し直す
            if ($result) $result = $customTablesService->get($id, ['contain' => ['CustomLinks']]);

            if ($result) {
                return $this->createSuccessResponse(
                    $result->toArray(),
                    ['customTable' => $result->toArray()],
                    sprintf('カスタムテーブル「%s」を編集しました。', $result->title),
                    $loginUserId
                );
            } else {
                return $this->createErrorResponse('カスタムテーブルの更新に失敗しました');
            }
        });
    }

    /**
     * カスタムテーブルを削除
     */
    public function deleteCustomTable(int $id, ?int $loginUserId = null): array
    {
        return $this->executeWithErrorHandling(function() use ($id, $loginUserId) {
            /** @var CustomTablesService $customTablesService */
            $customTablesService = $this->getService(CustomTablesServiceInterface::class);

            // 削除前にタイトルを取得してログ用に保存
            $entity = $customTablesService->get($id);
            if (!$entity) {
                return $this->createErrorResponse('指定されたIDのカスタムテーブルが見つかりません');
            }
            $title = $entity->title;

            $result = $customTablesService->delete($id);

            if ($result) {
                return $this->createSuccessResponse(
                    ['message' => 'カスタムテーブルを削除しました'],
                    ['customTable' => ['title' => $title]],
                    sprintf('カスタムテーブル「%s」を削除しました。', $title),
                    $loginUserId
                );
            } else {
                return $this->createErrorResponse('カスタムテーブルの削除に失敗しました');
            }
        });
    }

}
