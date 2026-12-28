<?php
declare(strict_types=1);
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcMcp\Mcp\BcMail;

use BaserCore\Service\BcDatabaseServiceInterface;
use BcMail\Service\MailContentsServiceInterface;
use BcMail\Service\MailFieldsServiceInterface;
use BcMail\Service\MailMessagesServiceInterface;
use BcMcp\Mcp\BaseMcpTool;
use BcMcp\Mcp\SortTrait;
use Cake\ORM\TableRegistry;
use Cake\Utility\Hash;

/**
 * メールフォームの入力項目ツールクラス
 *
 * メールフォームの入力項目のCRUD操作と並べ替えを提供する。
 *
 * 入力項目を追加・削除・改名すると、受信データを保存するテーブル
 * （mail_message_{フォームID}）の列も同時に変わる点に注意する。
 */
class MailFieldsTool extends BaseMcpTool
{

    use SortTrait;

    /**
     * 指定できる入力タイプ
     *
     * MailFieldsTable::getControlSource('type') のキーと一致させる
     */
    public const TYPES = [
        'text', 'textarea', 'radio', 'select', 'email', 'multi_check', 'file', 'autozip',
        'pref', 'date_time_calender', 'tel', 'number', 'password', 'hidden',
    ];

    /**
     * 指定できる追加の入力チェック
     *
     * MailFieldsTable::getControlSource('valid_ex') のキーと一致させる
     */
    public const VALID_EX = [
        'VALID_EMAIL', 'VALID_EMAIL_CONFIRM', 'VALID_GROUP_COMPLATE', 'VALID_NUMBER', 'VALID_DATETIME',
        'VALID_MAX_FILE_SIZE', 'VALID_FILE_EXT', 'VALID_ZENKAKU_KATAKANA', 'VALID_ZENKAKU_HIRAGANA', 'VALID_REGEX',
    ];

    /**
     * 引数名と mail_fields の列名の対応
     */
    private const COLUMNS = [
        'name' => 'name',
        'fieldName' => 'field_name',
        'type' => 'type',
        'head' => 'head',
        'required' => 'valid',
        'source' => 'source',
        'validEx' => 'valid_ex',
        'attention' => 'attention',
        'beforeAttachment' => 'before_attachment',
        'afterAttachment' => 'after_attachment',
        'description' => 'description',
        'size' => 'size',
        'textRows' => 'text_rows',
        'maxlength' => 'maxlength',
        'defaultValue' => 'default_value',
        'groupField' => 'group_field',
        'groupValid' => 'group_valid',
        'options' => 'options',
        'cssClass' => 'class',
        'autoConvert' => 'auto_convert',
        'useField' => 'use_field',
        'noSend' => 'no_send',
    ];

    /**
     * 受信データのテーブルが最初から持つ列
     *
     * 同じ名前の入力項目を追加すると列が衝突するため拒否する
     */
    private const MESSAGE_COLUMNS = ['id', 'created', 'modified'];

    /**
     * 入力項目の引数のスキーマを取得する
     *
     * 入力項目の追加・編集と、フォーム作成時のまとめ登録で共用する
     *
     * @return array
     */
    public static function getFieldProperties(): array
    {
        return [
            'name' => ['type' => 'string', 'description' => '項目名。管理画面で項目を見分けるための名前（日本語可）'],
            'fieldName' => ['type' => 'string', 'description' => 'フィールド名。小文字の半角英数字とアンダースコアのみ。フォーム内で重複不可'],
            'type' => ['type' => 'string', 'enum' => self::TYPES, 'description' => '入力タイプ'],
            'head' => ['type' => 'string', 'description' => 'フォームに表示する項目見出し（省略時は項目名）'],
            'required' => ['type' => 'boolean', 'description' => '入力必須にするかどうか。必須マークの表示も連動する（省略時は false）'],
            'source' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => '選択肢の一覧。type が radio / select / multi_check / autozip のときは必須。autozip は補完先の都道府県・住所のフィールド名を順に指定'],
            'validEx' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => self::VALID_EX], 'description' => '追加の入力チェック'],
            'attention' => ['type' => 'string', 'description' => '入力欄の近くに表示する注意書き'],
            'beforeAttachment' => ['type' => 'string', 'description' => '入力欄の前に表示する文言'],
            'afterAttachment' => ['type' => 'string', 'description' => '入力欄の後に表示する文言'],
            'description' => ['type' => 'string', 'description' => '説明文'],
            'size' => ['type' => 'number', 'description' => '表示サイズ'],
            'textRows' => ['type' => 'number', 'description' => 'テキストエリアの行数'],
            'maxlength' => ['type' => 'number', 'description' => '入力できる最大文字数'],
            'defaultValue' => ['type' => 'string', 'description' => '初期値'],
            'groupField' => ['type' => 'string', 'description' => 'グループ名。同じ名前の項目をひとまとまりで表示する'],
            'groupValid' => ['type' => 'string', 'description' => 'グループ入力チェックの名前。同じ名前の項目のエラーをまとめて表示する'],
            'options' => ['type' => 'string', 'description' => 'オプション（管理画面の「オプション」と同じ書式）'],
            'cssClass' => ['type' => 'string', 'description' => '入力欄の class 属性'],
            'autoConvert' => ['type' => 'string', 'enum' => ['', 'CONVERT_HANKAKU'], 'description' => '自動変換（CONVERT_HANKAKU: 半角変換）'],
            'useField' => ['type' => 'boolean', 'description' => 'フォームで利用するかどうか（省略時は true）'],
            'noSend' => ['type' => 'boolean', 'description' => 'メール本文に含めないかどうか（省略時は false）'],
        ];
    }

    /**
     * 入力項目関連のツールをサーバーに登録する
     *
     * @param \Mcp\Server\McpServer $server SDK のサーバー
     * @return \Mcp\Server\McpServer
     */
    public function registerTools(\Mcp\Server\McpServer $server): \Mcp\Server\McpServer
    {
        return $server
            ->tool(
                name: 'getMailFields',
                description: '指定されたメールフォームの入力項目の一覧を、フォームに並ぶ順で取得します',
                callback: [$this, 'getMailFields'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_READ,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'mailContentId' => ['type' => 'number', 'description' => 'メールフォームID（必須）'],
                        'limit' => ['type' => 'number', 'description' => '取得件数（省略時は100件、最大100件）'],
                        'page' => ['type' => 'number', 'description' => 'ページ番号（省略時は1ページ目）'],
                    ],
                    'required' => ['mailContentId']
                ]
            )
            ->tool(
                name: 'getMailField',
                description: '指定されたIDの入力項目を取得します',
                callback: [$this, 'getMailField'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_READ,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => '入力項目ID（必須）'],
                    ],
                    'required' => ['id']
                ]
            )
            ->tool(
                name: 'addMailField',
                description: 'メールフォームの末尾に入力項目を1つ追加します。フォームを新しく作るときは addMailContent の fields でまとめて追加できます',
                callback: [$this, 'addMailField'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_CREATE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'mailContentId' => ['type' => 'number', 'description' => 'メールフォームID（必須）'],
                    ] + self::getFieldProperties(),
                    'required' => ['mailContentId', 'name', 'fieldName', 'type']
                ]
            )
            ->tool(
                name: 'editMailField',
                description: '入力項目を編集します。指定した項目だけを変更します。fieldName を変更すると、受信済みデータの列名も変わります',
                callback: [$this, 'editMailField'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_UPDATE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => '入力項目ID（必須）'],
                    ] + self::getFieldProperties(),
                    'required' => ['id']
                ]
            )
            ->tool(
                name: 'deleteMailField',
                description: '指定されたIDの入力項目を削除します。受信済みデータのうち、この項目に入力された内容もすべて完全に削除され、元に戻せません。フォームに表示しないだけなら editMailField の useField を false にしてください',
                callback: [$this, 'deleteMailField'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_DELETE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => '入力項目ID（必須）'],
                    ],
                    'required' => ['id']
                ]
            )
            ->tool(
                name: 'sortMailFields',
                description: 'メールフォームの入力項目の並び順を変えます。IDは getMailFields で確認してください。変更前（before）と変更後（after）の並びを返し、変更前の ID をすべて ids に指定すると元に戻せます。'
                    . '同じグループ（group_field）の項目が離れる並べ方はできないため、グループの項目はまとめて指定してください',
                callback: [$this, 'sortMailFields'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_UPDATE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'mailContentId' => ['type' => 'number', 'description' => 'メールフォームID（必須）'],
                    ] + self::getSortProperties('入力項目', '入力項目ID'),
                    'required' => ['mailContentId', 'ids']
                ]
            );
    }

    /**
     * 権限チェック用のURLを取得する
     *
     * 一覧と追加は、アクセスルールの初期値（index/*.json、add/*.json）に
     * 合わせてメールフォームIDを付けた URL で判定する。
     *
     * @param string $action アクション名
     * @param array $args 引数
     * @return array|false
     */
    public static function getPermissionUrl($action, $args = [])
    {
        switch ($action) {
            case 'getMailFields':
                if (empty($args['mailContentId'])) return false;
                return ['GET' => "/bc-mail/mail_fields/index/{$args['mailContentId']}.json"];
            case 'getMailField':
                if (empty($args['id'])) return false;
                return ['GET' => "/bc-mail/mail_fields/view/{$args['id']}.json"];
            case 'addMailField':
                if (!isset($args['mailContentId'])) return false;
                return ['POST' => "/bc-mail/mail_fields/add/{$args['mailContentId']}.json"];
            case 'editMailField':
                if (empty($args['id'])) return false;
                return ['POST' => "/bc-mail/mail_fields/edit/{$args['id']}.json"];
            case 'deleteMailField':
                if (empty($args['id'])) return false;
                return ['POST' => "/bc-mail/mail_fields/delete/{$args['id']}.json"];
            case 'sortMailFields':
                if (empty($args['mailContentId'])) return false;
                return ['POST' => "/bc-mail/mail_fields/update_sort/{$args['mailContentId']}.json"];
            default:
                return false;
        }
    }

    /**
     * 入力項目の一覧を取得する
     *
     * @param int $mailContentId メールフォームID
     * @param int|null $limit 取得件数
     * @param int|null $page ページ番号
     * @return array
     */
    public function getMailFields(int $mailContentId, ?int $limit = 100, ?int $page = 1): array
    {
        return $this->executeWithErrorHandling(function() use ($mailContentId, $limit, $page) {
            // 存在しないフォームを「項目が0件」と区別する
            $this->getService(MailContentsServiceInterface::class)->get($mailContentId, ['contain' => []]);

            $limit = $this->clampLimit($limit, 100);
            $page = max(1, $page ?? 1);
            /** @var \BcMail\Service\MailFieldsService $mailFieldsService */
            $mailFieldsService = $this->getService(MailFieldsServiceInterface::class);
            $query = $mailFieldsService->getIndex($mailContentId, ['limit' => $limit, 'contain' => []])
                ->offset(($page - 1) * $limit);

            $mailFields = [];
            foreach($query->all() as $entity) {
                $mailFields[] = $entity->toArray();
            }
            return $this->createSuccessResponse([
                'data' => $mailFields,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'count' => count($mailFields),
                ]
            ]);
        });
    }

    /**
     * 入力項目の並び順を変える
     *
     * @param int $mailContentId メールフォームID
     * @param array $ids 動かす入力項目のID
     * @param int|null $afterId この入力項目のすぐ後ろへ移す
     * @return array
     */
    public function sortMailFields(int $mailContentId, array $ids, ?int $afterId = null): array
    {
        return $this->executeWithErrorHandling(function() use ($mailContentId, $ids, $afterId) {
            $this->getService(MailContentsServiceInterface::class)->get($mailContentId, ['contain' => []]);
            /** @var \BcMail\Service\MailFieldsService $mailFieldsService */
            $mailFieldsService = $this->getService(MailFieldsServiceInterface::class);
            $fields = $mailFieldsService->getIndex($mailContentId, ['contain' => []])
                ->orderBy(['MailFields.id' => 'ASC'])
                ->all()->indexBy('id')->toArray();
            $names = array_map(fn($field) => $field->name, $fields);
            $before = array_keys($fields);
            $after = $this->calculateOrder($before, $ids, $afterId);

            $groups = array_map(fn($field) => (string)$field->group_field, $fields);
            $splitGroups = array_diff($this->findSplitGroups($after, $groups), $this->findSplitGroups($before, $groups));
            if ($splitGroups) {
                throw new \Exception(sprintf(
                    '同じグループの項目が離れて、フォームの表示が崩れるため、何も変更していません。グループ: %s',
                    implode('、', $splitGroups)
                ));
            }

            $result = [
                'mailContentId' => $mailContentId,
                'before' => $this->toOrderResult($before, $names),
                'after' => $this->toOrderResult($after, $names),
            ];
            if ($before === $after) return $this->createSuccessResponse($result);

            // 並び順の値が重なっているフォームでも正しく並ぶよう、1から振り直す
            $entities = [];
            foreach($after as $index => $id) {
                $fields[$id]->sort = $index + 1;
                if ($fields[$id]->isDirty('sort')) $entities[] = $fields[$id];
            }
            if ($entities && !$mailFieldsService->MailFields->saveMany($entities)) {
                throw new \Exception('並べ替えに失敗しました。何も変更していません。');
            }
            return $this->createSuccessResponse(
                $result,
                [],
                $this->createSortLog(sprintf('メールフォーム（ID: %d）の入力項目', $mailContentId), $before, $after, $names)
            );
        });
    }

    /**
     * 項目が離れているグループを探す
     *
     * @param array<int> $order 入力項目IDの並び
     * @param array $groups 入力項目IDをキーとしたグループ名
     * @return array<string>
     */
    private function findSplitGroups(array $order, array $groups): array
    {
        $closed = $split = [];
        $current = '';
        foreach($order as $id) {
            if ($groups[$id] === $current) continue;
            if ($current !== '') $closed[$current] = true;
            $current = $groups[$id];
            if (isset($closed[$current])) $split[$current] = $current;
        }
        return array_values($split);
    }

    /**
     * 指定されたIDの入力項目を取得する
     *
     * @param int $id 入力項目ID
     * @return array
     */
    public function getMailField(int $id): array
    {
        return $this->executeWithErrorHandling(function() use ($id) {
            return $this->createSuccessResponse($this->getEntity($id)->toArray());
        });
    }

    /**
     * 入力項目を追加する
     *
     * @param int $mailContentId メールフォームID
     * @param string $name 項目名
     * @param string $fieldName フィールド名
     * @param string $type 入力タイプ
     * @param string|null $head フォームに表示する項目見出し（省略時は項目名）
     * @param bool|null $required 入力必須にするかどうか
     * @param array|null $source 選択肢の一覧
     * @param array|null $validEx 追加の入力チェック
     * @param string|null $attention 入力欄の近くに表示する注意書き
     * @param string|null $beforeAttachment 入力欄の前に表示する文言
     * @param string|null $afterAttachment 入力欄の後に表示する文言
     * @param string|null $description 説明文
     * @param int|null $size 表示サイズ
     * @param int|null $textRows テキストエリアの行数
     * @param int|null $maxlength 入力できる最大文字数
     * @param string|null $defaultValue 初期値
     * @param string|null $groupField グループ名
     * @param string|null $groupValid グループ入力チェックの名前
     * @param string|null $options オプション（管理画面の「オプション」と同じ書式）
     * @param string|null $cssClass 入力欄の class 属性
     * @param string|null $autoConvert 自動変換（CONVERT_HANKAKU: 半角変換）
     * @param bool|null $useField フォームで利用するかどうか（省略時は true）
     * @param bool|null $noSend メール本文に含めないかどうか（省略時は false）
     * @param int|null $loginUserId ログインユーザーID
     * @return array
     */
    public function addMailField(
        int $mailContentId,
        string $name,
        string $fieldName,
        string $type,
        ?string $head = null,
        ?bool $required = null,
        ?array $source = null,
        ?array $validEx = null,
        ?string $attention = null,
        ?string $beforeAttachment = null,
        ?string $afterAttachment = null,
        ?string $description = null,
        ?int $size = null,
        ?int $textRows = null,
        ?int $maxlength = null,
        ?string $defaultValue = null,
        ?string $groupField = null,
        ?string $groupValid = null,
        ?string $options = null,
        ?string $cssClass = null,
        ?string $autoConvert = null,
        ?bool $useField = null,
        ?bool $noSend = null,
        ?int $loginUserId = null
    ): array
    {
        // 認証済みの操作者はリクエストのコンテキストから解決する
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        $field = compact(
            'name', 'fieldName', 'type', 'head', 'required',
            'source', 'validEx', 'attention', 'beforeAttachment', 'afterAttachment',
            'description', 'size', 'textRows', 'maxlength', 'defaultValue',
            'groupField', 'groupValid', 'options', 'cssClass', 'autoConvert',
            'useField', 'noSend'
        );
        return $this->executeWithErrorHandling(function() use ($mailContentId, $field, $loginUserId) {
            // 存在しないフォームには受信データのテーブルがないため、先に確かめる
            $this->getService(MailContentsServiceInterface::class)->get($mailContentId, ['contain' => []]);

            $errors = $this->validateFields([$field], $mailContentId);
            if ($errors) return $this->createErrorResponse(implode("\n", $errors));

            $mailField = $this->createField($mailContentId, $field);
            return $this->createSuccessResponse(
                $mailField->toArray(),
                [],
                sprintf('メールフォームの入力項目「%s」を追加しました。', $mailField->name),
                $loginUserId
            );
        });
    }

    /**
     * 入力項目を編集する
     *
     * 指定された項目のみを更新する。
     *
     * @param int $id 入力項目ID
     * @param string|null $name 項目名
     * @param string|null $fieldName フィールド名
     * @param string|null $type 入力タイプ
     * @param string|null $head フォームに表示する項目見出し（省略時は項目名）
     * @param bool|null $required 入力必須にするかどうか
     * @param array|null $source 選択肢の一覧
     * @param array|null $validEx 追加の入力チェック
     * @param string|null $attention 入力欄の近くに表示する注意書き
     * @param string|null $beforeAttachment 入力欄の前に表示する文言
     * @param string|null $afterAttachment 入力欄の後に表示する文言
     * @param string|null $description 説明文
     * @param int|null $size 表示サイズ
     * @param int|null $textRows テキストエリアの行数
     * @param int|null $maxlength 入力できる最大文字数
     * @param string|null $defaultValue 初期値
     * @param string|null $groupField グループ名
     * @param string|null $groupValid グループ入力チェックの名前
     * @param string|null $options オプション（管理画面の「オプション」と同じ書式）
     * @param string|null $cssClass 入力欄の class 属性
     * @param string|null $autoConvert 自動変換（CONVERT_HANKAKU: 半角変換）
     * @param bool|null $useField フォームで利用するかどうか（省略時は true）
     * @param bool|null $noSend メール本文に含めないかどうか（省略時は false）
     * @param int|null $loginUserId ログインユーザーID
     * @return array
     */
    public function editMailField(
        int $id,
        ?string $name = null,
        ?string $fieldName = null,
        ?string $type = null,
        ?string $head = null,
        ?bool $required = null,
        ?array $source = null,
        ?array $validEx = null,
        ?string $attention = null,
        ?string $beforeAttachment = null,
        ?string $afterAttachment = null,
        ?string $description = null,
        ?int $size = null,
        ?int $textRows = null,
        ?int $maxlength = null,
        ?string $defaultValue = null,
        ?string $groupField = null,
        ?string $groupValid = null,
        ?string $options = null,
        ?string $cssClass = null,
        ?string $autoConvert = null,
        ?bool $useField = null,
        ?bool $noSend = null,
        ?int $loginUserId = null
    ): array
    {
        // 認証済みの操作者はリクエストのコンテキストから解決する
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        $field = compact(
            'name', 'fieldName', 'type', 'head', 'required',
            'source', 'validEx', 'attention', 'beforeAttachment', 'afterAttachment',
            'description', 'size', 'textRows', 'maxlength', 'defaultValue',
            'groupField', 'groupValid', 'options', 'cssClass', 'autoConvert',
            'useField', 'noSend'
        );
        return $this->executeWithErrorHandling(function() use ($id, $field, $loginUserId) {
            $target = $this->getEntity($id);

            $errors = $this->checkFormat($field);
            if ($errors) return $this->createErrorResponse(implode("\n", $errors));

            // MailFieldsService::update() は source がないと選択肢を空にするため、
            // 指定がなければ現在の値を渡す。id・mail_content_id・type は、
            // フィールド名の重複と選択肢の入力チェックが参照する。
            $postData = $this->toPostData($field) + [
                'id' => $id,
                'mail_content_id' => $target->mail_content_id,
                'type' => $target->type,
                'source' => $target->source,
            ];
            /** @var \BcMail\Service\MailFieldsService $mailFieldsService */
            $mailFieldsService = $this->getService(MailFieldsServiceInterface::class);
            $mailField = $mailFieldsService->update($target, $postData);
            return $this->createSuccessResponse(
                $mailField->toArray(),
                [],
                sprintf('メールフォームの入力項目「%s」を編集しました。', $mailField->name),
                $loginUserId
            );
        });
    }

    /**
     * 入力項目を削除する
     *
     * 受信データのテーブルから列ごと削除されるため、復元できない点に注意する。
     *
     * @param int $id 入力項目ID
     * @param int|null $loginUserId ログインユーザーID
     * @return array
     */
    public function deleteMailField(int $id, ?int $loginUserId = null): array
    {
        // 認証済みの操作者はリクエストのコンテキストから解決する
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        return $this->executeWithErrorHandling(function() use ($id, $loginUserId) {
            $mailField = $this->getEntity($id);
            /** @var \BcMail\Service\MailFieldsService $mailFieldsService */
            $mailFieldsService = $this->getService(MailFieldsServiceInterface::class);
            if (!$mailFieldsService->delete($id)) {
                return $this->createErrorResponse('入力項目の削除に失敗しました');
            }
            return $this->createSuccessResponse(
                ['id' => $id, 'name' => $mailField->name, 'field_name' => $mailField->field_name],
                [],
                sprintf('メールフォームの入力項目「%s」を削除しました。', $mailField->name),
                $loginUserId
            );
        });
    }

    /**
     * 入力項目を1件登録する
     *
     * 入力内容は validateFields() で確認済みであること。
     *
     * 受信データのテーブルへの列の追加は MySQL ではロールバックされない。
     * 登録に失敗したまま列が残ると、同じ項目を追加し直せなくなるため取り除く。
     *
     * @param int $mailContentId メールフォームID
     * @param array $field 入力項目の引数
     * @return \Cake\Datasource\EntityInterface
     * @throws \Throwable
     */
    public function createField(int $mailContentId, array $field)
    {
        /** @var \BcMail\Service\MailFieldsService $mailFieldsService */
        $mailFieldsService = $this->getService(MailFieldsServiceInterface::class);
        // 同じ項目が同時に追加されると、失敗した側の後始末が、成功した側の列を削除しうる。
        // 列の確認から後始末までを、フォームごとに1つずつ実行する。
        $lock = fopen(TMP . 'bc_mcp_mail_field_' . $mailContentId . '.lock', 'c');
        if ($lock) flock($lock, LOCK_EX);
        try {
            // もともとある列には受信データが入っている可能性があるため、今回追加した列だけを対象にする
            $existed = $this->messageColumnExists($mailContentId, $field['fieldName']);
            try {
                return $mailFieldsService->create($this->toCreateData($mailContentId, $field));
            } catch (\Throwable $e) {
                // 管理画面など、ロックを使わない経路から追加された項目の列は残す
                if (!$existed
                    && !$this->fieldExists($mailContentId, $field['fieldName'])
                    && $this->messageColumnExists($mailContentId, $field['fieldName'])
                ) {
                    $this->getService(MailMessagesServiceInterface::class)
                        ->deleteMessageField($mailContentId, $field['fieldName']);
                }
                throw $e;
            }
        } finally {
            if ($lock) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    /**
     * 登録する入力項目をまとめて検証する
     *
     * 受信データのテーブルへの列の追加は MySQL では取り消せないため、
     * 登録を始める前にすべての項目を確認する。
     *
     * @param array $fields 入力項目の引数の配列
     * @param int $mailContentId メールフォームID（新規作成前は 0）
     * @return array<string> エラーメッセージ（問題がなければ空）
     */
    public function validateFields(array $fields, int $mailContentId = 0): array
    {
        $mailFieldsTable = TableRegistry::getTableLocator()->get('BcMail.MailFields');
        $messages = [];
        $fieldNames = [];
        $position = 0;
        foreach($fields as $field) {
            $position++;
            if (!is_array($field)) {
                $messages[] = sprintf('入力項目 %d 件目: オブジェクトで指定してください。', $position);
                continue;
            }
            $errors = $this->checkFormat($field);
            if (!$errors) {
                foreach(['name' => '項目名', 'fieldName' => 'フィールド名', 'type' => 'タイプ'] as $key => $label) {
                    if (($field[$key] ?? '') === '') $errors[] = sprintf('%s（%s）は必須です。', $label, $key);
                }
            }
            if (!$errors) {
                $entity = $mailFieldsTable->newEntity($this->toCreateData($mailContentId, $field));
                $errors = array_values(Hash::flatten($entity->getErrors()));
                if (in_array($field['fieldName'], $fieldNames, true)) {
                    $errors[] = 'フィールド名が、同時に指定したほかの入力項目と重複しています。';
                }
                $fieldNames[] = $field['fieldName'];
            }
            foreach($errors as $error) {
                $messages[] = sprintf('入力項目 %d 件目: %s', $position, $error);
            }
        }
        return $messages;
    }

    /**
     * 引数の形式を確認する
     *
     * fields でまとめて渡された項目の中身は SDK の検証に頼らず、ここで確認する。
     *
     * @param array $field 入力項目の引数
     * @return array<string> エラーメッセージ
     */
    private function checkFormat(array $field): array
    {
        $errors = [];
        foreach($field as $key => $value) {
            if ($value === null) continue;
            if (!isset(self::COLUMNS[$key])) {
                $errors[] = sprintf('「%s」は指定できない項目です。', $key);
                continue;
            }
            if ($key === 'source' || $key === 'validEx') {
                if (!is_array($value) || array_filter($value, fn($item) => !is_string($item) && !is_int($item))) {
                    $errors[] = sprintf('%s は文字列の配列で指定してください。', $key);
                }
                continue;
            }
            if (!is_scalar($value)) {
                $errors[] = sprintf('%s の形式が正しくありません。', $key);
            }
        }
        if ($errors) return $errors;

        if (isset($field['type']) && !in_array($field['type'], self::TYPES, true)) {
            $errors[] = sprintf('タイプ（type）は次のいずれかを指定してください: %s', implode(', ', self::TYPES));
        }
        if (array_diff($field['validEx'] ?? [], self::VALID_EX)) {
            $errors[] = sprintf('入力チェック（validEx）は次のいずれかを指定してください: %s', implode(', ', self::VALID_EX));
        }
        // 保存時に「|」と改行で選択肢が分割されるため、1つの選択肢として保存できない
        foreach($field['source'] ?? [] as $item) {
            // 保存時に空白（全角を含む）が取り除かれ、選択肢がない状態になる
            if (preg_match('/^\s*$/u', (string)$item)) {
                $errors[] = '空白だけの選択肢（source）は指定できません。';
                break;
            }
            if (preg_match('/[|\r\n]/', (string)$item)) {
                $errors[] = '選択肢（source）に「|」と改行は使えません。';
                break;
            }
        }
        if (in_array($field['fieldName'] ?? null, self::MESSAGE_COLUMNS, true)) {
            $errors[] = sprintf('フィールド名「%s」は受信データの管理に使うため利用できません。', $field['fieldName']);
        }
        return $errors;
    }

    /**
     * 引数を mail_fields の保存データに変換する
     *
     * 指定のない項目は含めない。
     *
     * @param array $field 入力項目の引数
     * @return array
     */
    private function toPostData(array $field): array
    {
        $postData = [];
        foreach(self::COLUMNS as $key => $column) {
            if (isset($field[$key])) $postData[$column] = $field[$key];
        }
        if (isset($postData['source'])) $postData['source'] = implode("\n", $postData['source']);
        if (isset($postData['valid_ex'])) $postData['valid_ex'] = implode(',', $postData['valid_ex']);
        // 管理画面では「入力必須」と「必須マークの表示」が別の設定だが、
        // 食い違いを防ぐため、ツールでは1つの指定で両方を切り替える
        if (isset($postData['valid'])) {
            $postData['not_empty'] = (bool)$postData['valid'];
            $postData['valid'] = $postData['valid']? '1' : '0';
        }
        foreach(['size', 'text_rows', 'maxlength'] as $column) {
            if (isset($postData[$column])) $postData[$column] = (string)$postData[$column];
        }
        return $postData;
    }

    /**
     * 引数を新規登録用の保存データに変換する
     *
     * @param int $mailContentId メールフォームID
     * @param array $field 入力項目の引数
     * @return array
     */
    private function toCreateData(int $mailContentId, array $field): array
    {
        return $this->toPostData($field) + [
            'mail_content_id' => $mailContentId,
            'head' => $field['name'] ?? '',
            'source' => '',
            'valid' => '0',
            'not_empty' => false,
            'use_field' => true,
            'no_send' => false,
        ];
    }

    /**
     * 入力項目のエンティティを取得する
     *
     * MailFieldsService::get() はフォームの設定（通知先のメールアドレス等）も
     * 含めて返すため、入力項目だけを取得する。
     *
     * @param int $id 入力項目ID
     * @return \Cake\Datasource\EntityInterface
     */
    private function getEntity(int $id)
    {
        return TableRegistry::getTableLocator()->get('BcMail.MailFields')->get($id);
    }

    /**
     * 受信データのテーブルに列があるかどうかを確認する
     *
     * @param int $mailContentId メールフォームID
     * @param string $fieldName フィールド名
     * @return bool
     */
    protected function messageColumnExists(int $mailContentId, string $fieldName): bool
    {
        return $this->getService(BcDatabaseServiceInterface::class)
            ->columnExists('mail_message_' . $mailContentId, $fieldName);
    }

    /**
     * 入力項目が登録されているかどうかを確認する
     *
     * @param int $mailContentId メールフォームID
     * @param string $fieldName フィールド名
     * @return bool
     */
    private function fieldExists(int $mailContentId, string $fieldName): bool
    {
        return TableRegistry::getTableLocator()->get('BcMail.MailFields')
            ->exists(['mail_content_id' => $mailContentId, 'field_name' => $fieldName]);
    }

}
