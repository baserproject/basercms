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

use BaserCore\Service\UsersServiceInterface;
use BaserCore\Utility\BcUtil;
use BcMail\Service\MailContentsServiceInterface;
use BcMcp\Mcp\BaseMcpTool;
use BcMcp\Mcp\PermissionManager;
use Cake\Utility\Hash;

/**
 * メールフォームツールクラス
 *
 * メールフォームのCRUD操作を提供する。
 *
 * メールフォームは mail_contents テーブルと contents テーブルの複合構造であり、
 * 公開期間が2種類ある点に注意する。
 * - mail_contents.publish_begin / publish_end … フォームの受付期間（acceptBegin / acceptEnd）
 * - contents.self_publish_begin / self_publish_end … ページの公開期間（publishBegin / publishEnd）
 */
class MailContentsTool extends BaseMcpTool
{

    /**
     * 引数名と mail_contents の列名の対応
     */
    private const COLUMNS = [
        'description' => 'description',
        'thanks' => 'thanks',
        'unpublish' => 'unpublish',
        'sender1' => 'sender_1',
        'sender2' => 'sender_2',
        'senderName' => 'sender_name',
        'subjectUser' => 'subject_user',
        'subjectAdmin' => 'subject_admin',
        'formTemplate' => 'form_template',
        'mailTemplate' => 'mail_template',
        'redirectUrl' => 'redirect_url',
        'saveInfo' => 'save_info',
        'authCaptcha' => 'auth_captcha',
        'acceptBegin' => 'publish_begin',
        'acceptEnd' => 'publish_end',
    ];

    /**
     * 引数名と contents の列名の対応
     */
    private const CONTENT_COLUMNS = [
        'title' => 'title',
        'name' => 'name',
        'parentId' => 'parent_id',
        'status' => 'self_status',
        'publishBegin' => 'self_publish_begin',
        'publishEnd' => 'self_publish_end',
    ];

    /**
     * メールフォーム関連のツールをサーバーに登録する
     *
     * @param \Mcp\Server\McpServer $server SDK のサーバー
     * @return \Mcp\Server\McpServer
     */
    public function registerTools(\Mcp\Server\McpServer $server): \Mcp\Server\McpServer
    {
        return $server
            ->tool(
                name: 'getMailContents',
                description: 'メールフォームの一覧を取得します',
                callback: [$this, 'getMailContents'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_READ,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'keyword' => ['type' => 'string', 'description' => '検索キーワード（フォームのタイトルを対象に検索）'],
                        'siteId' => ['type' => 'number', 'description' => 'サイトID（省略時は全て）'],
                        'status' => ['type' => 'number', 'description' => '公開ステータス（1: 公開のみ）（省略時は全て）'],
                        'limit' => ['type' => 'number', 'description' => '取得件数（省略時は20件、最大100件）'],
                        'page' => ['type' => 'number', 'description' => 'ページ番号（省略時は1ページ目）'],
                    ]
                ]
            )
            ->tool(
                name: 'getMailContent',
                description: '指定されたIDのメールフォームの設定を取得します。入力項目は getMailFields で取得します',
                callback: [$this, 'getMailContent'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_READ,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => 'メールフォームID（必須）'],
                    ],
                    'required' => ['id']
                ]
            )
            ->tool(
                name: 'addMailContent',
                description: 'メールフォームを追加します。fields を指定すると、入力項目もまとめて追加します。入力者へ自動返信メールを送るには、type が email の項目が必要です',
                callback: [$this, 'addMailContent'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_CREATE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'title' => ['type' => 'string', 'description' => 'フォームのタイトル（必須）'],
                        'name' => ['type' => 'string', 'description' => 'URLのスラッグ。URLにおけるフォームを特定する識別子（省略時は自動採番）'],
                        'parentId' => ['type' => 'number', 'description' => '親フォルダのコンテンツID（省略時はサイトルート）'],
                        'status' => ['type' => 'number', 'description' => '公開ステータス（0: 非公開, 1: 公開）（省略時は0）'],
                        'publishBegin' => ['type' => 'string', 'format' => 'date-time', 'description' => 'ページの公開開始日時（省略時はなし）'],
                        'publishEnd' => ['type' => 'string', 'format' => 'date-time', 'description' => 'ページの公開終了日時（省略時はなし）'],
                        'description' => ['type' => 'string', 'description' => 'フォームの説明文。HTML可'],
                        'thanks' => ['type' => 'string', 'description' => '送信完了画面に表示する文章。HTML可'],
                        'unpublish' => ['type' => 'string', 'description' => '受付期間外に表示する文章。HTML可'],
                        'sender1' => ['type' => 'string', 'description' => '通知メールの送信先メールアドレス。複数はカンマ区切り（省略時または空文字はサイトの管理者メールアドレス）'],
                        'sender2' => ['type' => 'string', 'description' => '通知メールのBCC用メールアドレス。複数はカンマ区切り'],
                        'senderName' => ['type' => 'string', 'description' => '自動返信メールの差出人名'],
                        'subjectUser' => ['type' => 'string', 'description' => '入力者へ送る自動返信メールの件名'],
                        'subjectAdmin' => ['type' => 'string', 'description' => '管理者へ送る通知メールの件名'],
                        'formTemplate' => ['type' => 'string', 'description' => 'フォームのテンプレート名（省略時は default）'],
                        'mailTemplate' => ['type' => 'string', 'description' => '送信メールのテンプレート名（省略時は mail_default）'],
                        'redirectUrl' => ['type' => 'string', 'description' => '送信完了後に移動するURL'],
                        'saveInfo' => ['type' => 'boolean', 'description' => '受信データをデータベースに保存するかどうか'],
                        'authCaptcha' => ['type' => 'boolean', 'description' => '画像認証を使うかどうか'],
                        'acceptBegin' => ['type' => 'string', 'format' => 'date-time', 'description' => 'フォームの受付開始日時（省略時はなし）'],
                        'acceptEnd' => ['type' => 'string', 'format' => 'date-time', 'description' => 'フォームの受付終了日時（省略時はなし）'],
                        'siteId' => ['type' => 'number', 'description' => 'どのサイトに作成するかを指定するサイトID（省略時はメインサイト）'],
                        'fields' => [
                            'type' => 'array',
                            'description' => '入力項目の一覧。指定した順にフォームへ並ぶ（省略時は入力項目なしで作成）',
                            'items' => [
                                'type' => 'object',
                                'properties' => MailFieldsTool::getFieldProperties(),
                                'required' => ['name', 'fieldName', 'type'],
                            ],
                        ],
                    ],
                    'required' => ['title']
                ]
            )
            ->tool(
                name: 'editMailContent',
                description: 'メールフォームの設定を編集します。指定した項目だけを変更します。入力項目は addMailField / editMailField / deleteMailField で変更します',
                callback: [$this, 'editMailContent'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_UPDATE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => 'メールフォームID（必須）'],
                        'title' => ['type' => 'string', 'description' => 'フォームのタイトル'],
                        'name' => ['type' => 'string', 'description' => 'URLのスラッグ。URLにおけるフォームを特定する識別子'],
                        'parentId' => ['type' => 'number', 'description' => '親フォルダのコンテンツID'],
                        'status' => ['type' => 'number', 'description' => '公開ステータス（0: 非公開, 1: 公開）'],
                        'publishBegin' => ['type' => 'string', 'format' => 'date-time', 'description' => 'ページの公開開始日時'],
                        'publishEnd' => ['type' => 'string', 'format' => 'date-time', 'description' => 'ページの公開終了日時'],
                        'description' => ['type' => 'string', 'description' => 'フォームの説明文。HTML可'],
                        'thanks' => ['type' => 'string', 'description' => '送信完了画面に表示する文章。HTML可'],
                        'unpublish' => ['type' => 'string', 'description' => '受付期間外に表示する文章。HTML可'],
                        'sender1' => ['type' => 'string', 'description' => '通知メールの送信先メールアドレス。複数はカンマ区切り（空文字を指定するとサイトの管理者メールアドレス）'],
                        'sender2' => ['type' => 'string', 'description' => '通知メールのBCC用メールアドレス。複数はカンマ区切り'],
                        'senderName' => ['type' => 'string', 'description' => '自動返信メールの差出人名'],
                        'subjectUser' => ['type' => 'string', 'description' => '入力者へ送る自動返信メールの件名'],
                        'subjectAdmin' => ['type' => 'string', 'description' => '管理者へ送る通知メールの件名'],
                        'formTemplate' => ['type' => 'string', 'description' => 'フォームのテンプレート名'],
                        'mailTemplate' => ['type' => 'string', 'description' => '送信メールのテンプレート名'],
                        'redirectUrl' => ['type' => 'string', 'description' => '送信完了後に移動するURL'],
                        'saveInfo' => ['type' => 'boolean', 'description' => '受信データをデータベースに保存するかどうか'],
                        'authCaptcha' => ['type' => 'boolean', 'description' => '画像認証を使うかどうか'],
                        'acceptBegin' => ['type' => 'string', 'format' => 'date-time', 'description' => 'フォームの受付開始日時'],
                        'acceptEnd' => ['type' => 'string', 'format' => 'date-time', 'description' => 'フォームの受付終了日時'],
                    ],
                    'required' => ['id']
                ]
            )
            ->tool(
                name: 'deleteMailContent',
                description: '指定されたIDのメールフォームを削除します。入力項目と受信済みデータもすべて完全に削除され、ゴミ箱にも残らないため元に戻せません。受付を止めるだけなら editMailContent の status を 0 にしてください',
                callback: [$this, 'deleteMailContent'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_DELETE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => 'メールフォームID（必須）'],
                    ],
                    'required' => ['id']
                ]
            );
    }

    /**
     * 権限チェック用のURLを取得する
     *
     * @param string $action アクション名
     * @param array $args 引数
     * @return array|false
     */
    public static function getPermissionUrl($action, $args = [])
    {
        switch ($action) {
            case 'addMailContent':
                return ['POST' => '/bc-mail/mail_contents/add.json'];
            case 'editMailContent':
                if (empty($args['id'])) return false;
                return ['POST' => "/bc-mail/mail_contents/edit/{$args['id']}.json"];
            case 'deleteMailContent':
                if (empty($args['id'])) return false;
                return ['POST' => "/bc-mail/mail_contents/delete/{$args['id']}.json"];
            case 'getMailContents':
                return ['GET' => '/bc-mail/mail_contents/index.json'];
            case 'getMailContent':
                if (empty($args['id'])) return false;
                return ['GET' => "/bc-mail/mail_contents/view/{$args['id']}.json"];
            default:
                return false;
        }
    }

    /**
     * メールフォームの一覧を取得する
     *
     * @param string|null $keyword 検索キーワード
     * @param int|null $siteId サイトID
     * @param int|null $status 公開ステータス
     * @param int|null $limit 取得件数
     * @param int|null $page ページ番号
     * @return array
     */
    public function getMailContents(
        ?string $keyword = null,
        ?int $siteId = null,
        ?int $status = null,
        ?int $limit = 20,
        ?int $page = 1
    ): array
    {
        return $this->executeWithErrorHandling(function() use ($keyword, $siteId, $status, $limit, $page) {
            $limit = $this->clampLimit($limit, 20);
            $page = max(1, $page ?? 1);
            $params = ['limit' => $limit];
            if ($status === 1) $params['status'] = 'publish';

            /** @var \BcMail\Service\MailContentsService $mailContentsService */
            $mailContentsService = $this->getService(MailContentsServiceInterface::class);
            $query = $mailContentsService->getIndex($params)
                ->orderBy(['MailContents.id' => 'ASC'])
                ->offset(($page - 1) * $limit);
            if ($keyword !== null) $query->where(['Contents.title LIKE' => '%' . $keyword . '%']);
            if ($siteId !== null) $query->where(['Contents.site_id' => $siteId]);

            $mailContents = [];
            foreach($query->all() as $entity) {
                $mailContents[] = $entity->toArray();
            }
            return $this->createSuccessResponse([
                'data' => $mailContents,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'count' => count($mailContents),
                ]
            ]);
        });
    }

    /**
     * 指定されたIDのメールフォームを取得する
     *
     * 入力項目は別のアクセスルールで守られているため含めない。
     *
     * @param int $id メールフォームID
     * @return array
     */
    public function getMailContent(int $id): array
    {
        return $this->executeWithErrorHandling(function() use ($id) {
            return $this->createSuccessResponse($this->getEntity($id)->toArray());
        });
    }

    /**
     * メールフォームを追加する
     *
     * @param string $title フォームのタイトル
     * @param string|null $name URLのスラッグ
     * @param int|null $parentId 親フォルダのコンテンツID
     * @param int|null $status 公開ステータス
     * @param string|null $publishBegin ページの公開開始日時
     * @param string|null $publishEnd ページの公開終了日時
     * @param string|null $description フォームの説明文
     * @param string|null $thanks 送信完了画面に表示する文章
     * @param string|null $unpublish 受付期間外に表示する文章
     * @param string|null $sender1 通知メールの送信先メールアドレス
     * @param string|null $sender2 通知メールのBCC用メールアドレス
     * @param string|null $senderName 自動返信メールの差出人名
     * @param string|null $subjectUser 入力者へ送る自動返信メールの件名
     * @param string|null $subjectAdmin 管理者へ送る通知メールの件名
     * @param string|null $formTemplate フォームのテンプレート名
     * @param string|null $mailTemplate 送信メールのテンプレート名
     * @param string|null $redirectUrl 送信完了後に移動するURL
     * @param bool|null $saveInfo 受信データをデータベースに保存するかどうか
     * @param bool|null $authCaptcha 画像認証を使うかどうか
     * @param string|null $acceptBegin フォームの受付開始日時
     * @param string|null $acceptEnd フォームの受付終了日時
     * @param int|null $siteId サイトID
     * @param array|null $fields 入力項目の一覧
     * @param int|null $loginUserId ログインユーザーID
     * @return array
     */
    public function addMailContent(
        string $title,
        ?string $name = null,
        ?int $parentId = null,
        ?int $status = null,
        ?string $publishBegin = null,
        ?string $publishEnd = null,
        ?string $description = null,
        ?string $thanks = null,
        ?string $unpublish = null,
        ?string $sender1 = null,
        ?string $sender2 = null,
        ?string $senderName = null,
        ?string $subjectUser = null,
        ?string $subjectAdmin = null,
        ?string $formTemplate = null,
        ?string $mailTemplate = null,
        ?string $redirectUrl = null,
        ?bool $saveInfo = null,
        ?bool $authCaptcha = null,
        ?string $acceptBegin = null,
        ?string $acceptEnd = null,
        ?int $siteId = null,
        ?array $fields = null,
        ?int $loginUserId = null
    ): array
    {
        // 認証済みの操作者はリクエストのコンテキストから解決する
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        $args = compact(
            'title', 'name', 'parentId', 'status', 'publishBegin',
            'publishEnd', 'description', 'thanks', 'unpublish', 'sender1',
            'sender2', 'senderName', 'subjectUser', 'subjectAdmin', 'formTemplate',
            'mailTemplate', 'redirectUrl', 'saveInfo', 'authCaptcha', 'acceptBegin',
            'acceptEnd'
        );
        return $this->executeWithErrorHandling(function() use ($args, $siteId, $fields, $loginUserId) {
            $fields = $fields ?? [];
            $mailFieldsTool = new MailFieldsTool();
            if ($fields) {
                // 入力項目の追加は、フォームの追加とは別のアクセスルールで守られている。
                // まとめて渡すことで制限を回避できないよう、ここでも確認する。
                if (!$this->canAddFields($loginUserId)) {
                    return $this->createErrorResponse('入力項目を追加する権限がありません。フォームは作成していません。');
                }
                // 途中で失敗すると取り消せないため、フォームを作る前にすべて確認する
                $errors = $mailFieldsTool->validateFields($fields);
                if ($errors) {
                    return $this->createErrorResponse("フォームは作成していません。\n" . implode("\n", $errors));
                }
            }

            $siteId = $siteId ?? $this->getMainSiteId();
            if (!$siteId) {
                return $this->createErrorResponse('サイトを特定できませんでした。siteId を指定してください。');
            }
            $args['parentId'] = $args['parentId'] ?? $this->getSiteRootContentId($siteId);
            if (!$args['parentId']) {
                return $this->createErrorResponse(
                    sprintf('サイトID %s のルートフォルダを特定できませんでした。parentId を指定してください。', $siteId)
                );
            }

            $postData = $this->toPostData($args);
            $postData['content'] += [
                // plugin と type は固定値のためツール側で補う
                'plugin' => 'BcMail',
                'type' => 'MailContent',
                'site_id' => $siteId,
                'self_status' => false,
                'author_id' => $loginUserId,
            ];
            /** @var \BcMail\Service\MailContentsService $mailContentsService */
            $mailContentsService = $this->getService(MailContentsServiceInterface::class);
            $mailContent = $mailContentsService->create($postData);
            $this->saveDblog($loginUserId, sprintf('メールフォーム「%s」を追加しました。', $args['title']));

            $added = [];
            foreach(array_values($fields) as $i => $field) {
                try {
                    $added[] = $mailFieldsTool->createField($mailContent->id, $field)->toArray();
                } catch (\Throwable $e) {
                    // 受信データのテーブルへの列の追加は取り消せないため、フォームを残し、
                    // 続きから再開できる情報を返す
                    return $this->createErrorResponse($e->getMessage(), $e) + [
                        'mail_content_id' => $mailContent->id,
                        'added_fields' => array_column($added, 'field_name'),
                        'failed_field' => $field['fieldName'],
                        'message' => sprintf(
                            'フォームは作成しましたが、入力項目の %d 件目で失敗しました。原因を直し、addMailField で続きを追加してください。',
                            $i + 1
                        ),
                    ];
                }
            }
            return $this->createSuccessResponse(
                $this->getEntity($mailContent->id)->toArray(),
                $fields? ['mail_fields' => $added] : []
            );
        });
    }

    /**
     * メールフォームを編集する
     *
     * 指定された項目のみを更新する。
     *
     * @param int $id メールフォームID
     * @param string|null $title フォームのタイトル
     * @param string|null $name URLのスラッグ
     * @param int|null $parentId 親フォルダのコンテンツID
     * @param int|null $status 公開ステータス
     * @param string|null $publishBegin ページの公開開始日時
     * @param string|null $publishEnd ページの公開終了日時
     * @param string|null $description フォームの説明文
     * @param string|null $thanks 送信完了画面に表示する文章
     * @param string|null $unpublish 受付期間外に表示する文章
     * @param string|null $sender1 通知メールの送信先メールアドレス
     * @param string|null $sender2 通知メールのBCC用メールアドレス
     * @param string|null $senderName 自動返信メールの差出人名
     * @param string|null $subjectUser 入力者へ送る自動返信メールの件名
     * @param string|null $subjectAdmin 管理者へ送る通知メールの件名
     * @param string|null $formTemplate フォームのテンプレート名
     * @param string|null $mailTemplate 送信メールのテンプレート名
     * @param string|null $redirectUrl 送信完了後に移動するURL
     * @param bool|null $saveInfo 受信データをデータベースに保存するかどうか
     * @param bool|null $authCaptcha 画像認証を使うかどうか
     * @param string|null $acceptBegin フォームの受付開始日時
     * @param string|null $acceptEnd フォームの受付終了日時
     * @param int|null $loginUserId ログインユーザーID
     * @return array
     */
    public function editMailContent(
        int $id,
        ?string $title = null,
        ?string $name = null,
        ?int $parentId = null,
        ?int $status = null,
        ?string $publishBegin = null,
        ?string $publishEnd = null,
        ?string $description = null,
        ?string $thanks = null,
        ?string $unpublish = null,
        ?string $sender1 = null,
        ?string $sender2 = null,
        ?string $senderName = null,
        ?string $subjectUser = null,
        ?string $subjectAdmin = null,
        ?string $formTemplate = null,
        ?string $mailTemplate = null,
        ?string $redirectUrl = null,
        ?bool $saveInfo = null,
        ?bool $authCaptcha = null,
        ?string $acceptBegin = null,
        ?string $acceptEnd = null,
        ?int $loginUserId = null
    ): array
    {
        // 認証済みの操作者はリクエストのコンテキストから解決する
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        $args = compact(
            'title', 'name', 'parentId', 'status', 'publishBegin',
            'publishEnd', 'description', 'thanks', 'unpublish', 'sender1',
            'sender2', 'senderName', 'subjectUser', 'subjectAdmin', 'formTemplate',
            'mailTemplate', 'redirectUrl', 'saveInfo', 'authCaptcha', 'acceptBegin',
            'acceptEnd'
        );
        return $this->executeWithErrorHandling(function() use ($id, $args, $loginUserId) {
            $target = $this->getEntity($id);
            $postData = $this->toPostData($args);
            // 終了日時の前後関係の確認には、開始日時も必要になる
            if ($args['publishBegin'] !== null || $args['publishEnd'] !== null) {
                foreach(['self_publish_begin', 'self_publish_end'] as $column) {
                    $postData['content'][$column] = $postData['content'][$column]
                        ?? $target->content->{$column}?->format('Y-m-d H:i:s');
                }
            }
            if ($postData['content']) {
                $postData['content']['id'] = $target->content->id;
            } else {
                unset($postData['content']);
            }
            // MailContentsService::update() は sender_1_select がないと送信先を空にする。
            // 指定がなければ現在の値と一緒に渡し、送信先が消えないようにする。
            $postData['sender_1'] = $args['sender1'] ?? $target->sender_1;
            $postData['sender_1_select'] = '1';
            // 受付期間も同様に、指定のない側を現在の値で補う
            if ($args['acceptBegin'] !== null || $args['acceptEnd'] !== null) {
                foreach(['publish_begin', 'publish_end'] as $column) {
                    $postData[$column] = $postData[$column] ?? $target->{$column}?->format('Y-m-d H:i:s');
                }
            }

            /** @var \BcMail\Service\MailContentsService $mailContentsService */
            $mailContentsService = $this->getService(MailContentsServiceInterface::class);
            $mailContentsService->update($target, $postData);
            $mailContent = $this->getEntity($id);
            return $this->createSuccessResponse(
                $mailContent->toArray(),
                [],
                sprintf('メールフォーム「%s」を編集しました。', $mailContent->content->title),
                $loginUserId
            );
        });
    }

    /**
     * メールフォームを削除する
     *
     * 受信データのテーブルと入力項目も削除される。ゴミ箱にも残らないため
     * 復元できない点に注意する。
     *
     * @param int $id メールフォームID
     * @param int|null $loginUserId ログインユーザーID
     * @return array
     */
    public function deleteMailContent(int $id, ?int $loginUserId = null): array
    {
        // 認証済みの操作者はリクエストのコンテキストから解決する
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        return $this->executeWithErrorHandling(function() use ($id, $loginUserId) {
            $title = $this->getEntity($id)->content->title;
            /** @var \BcMail\Service\MailContentsService $mailContentsService */
            $mailContentsService = $this->getService(MailContentsServiceInterface::class);
            if (!$mailContentsService->delete($id)) {
                return $this->createErrorResponse('メールフォームの削除に失敗しました');
            }
            return $this->createSuccessResponse(
                ['id' => $id, 'title' => $title],
                [],
                sprintf('メールフォーム「%s」を削除しました。', $title),
                $loginUserId
            );
        });
    }

    /**
     * 入力項目を追加できるユーザーかどうかを判定する
     *
     * @param int|null $loginUserId 操作者のユーザーID
     * @return bool
     */
    private function canAddFields(?int $loginUserId): bool
    {
        if (!$loginUserId) return false;
        $user = $this->getService(UsersServiceInterface::class)->get($loginUserId);
        if (BcUtil::isAdminUser($user)) return true;
        return (new PermissionManager())->checkPermission(
            'addMailField',
            Hash::extract($user->toArray(), 'user_groups.{n}.id'),
            // フォームの作成前で ID がないため、実在しない 0 で判定する
            ['mailContentId' => 0]
        );
    }

    /**
     * 引数を保存データに変換する
     *
     * 指定のない項目は含めない。
     *
     * @param array $args 引数
     * @return array
     */
    private function toPostData(array $args): array
    {
        $postData = ['content' => []];
        foreach(self::COLUMNS as $key => $column) {
            if (isset($args[$key])) $postData[$column] = $args[$key];
        }
        foreach(self::CONTENT_COLUMNS as $key => $column) {
            if (isset($args[$key])) $postData['content'][$column] = $args[$key];
        }
        if (isset($postData['content']['self_status'])) {
            $postData['content']['self_status'] = (bool)$postData['content']['self_status'];
        }
        return $postData;
    }

    /**
     * メールフォームのエンティティを入力項目なしで取得する
     *
     * @param int $id メールフォームID
     * @return \Cake\Datasource\EntityInterface
     */
    private function getEntity(int $id)
    {
        return $this->getService(MailContentsServiceInterface::class)
            ->get($id, ['contain' => ['Contents' => ['Sites']]]);
    }

}
