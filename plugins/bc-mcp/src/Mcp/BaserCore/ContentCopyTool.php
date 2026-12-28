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

namespace BcMcp\Mcp\BaserCore;

use BaserCore\Error\BcException;
use BaserCore\Service\PagesServiceInterface;
use BcBlog\Service\BlogContentsServiceInterface;
use BcMail\Service\MailContentsServiceInterface;
use BcMcp\Mcp\BaseMcpTool;
use BcMcp\Mcp\ContentPlacementTrait;
use Cake\Core\Plugin;
use Cake\ORM\TableRegistry;

/**
 * コンテンツのコピーツールクラス
 *
 * 管理画面のコンテンツ一覧で「コピー」が使える種類だけを対象にする。
 */
class ContentCopyTool extends BaseMcpTool
{

    use ContentPlacementTrait;

    /**
     * コピーできる種類と、コピーに使うサービス、管理 API
     */
    private const COPYABLE = [
        'Page' => [PagesServiceInterface::class, '/baser-core/pages/copy.json'],
        'BlogContent' => [BlogContentsServiceInterface::class, '/bc-blog/blog_contents/copy.json'],
        'MailContent' => [MailContentsServiceInterface::class, '/bc-mail/mail_contents/copy.json'],
    ];

    /**
     * コンテンツのコピーツールをサーバーに登録する
     *
     * @param \Mcp\Server\McpServer $server SDK のサーバー
     * @return \Mcp\Server\McpServer
     */
    public function registerTools(\Mcp\Server\McpServer $server): \Mcp\Server\McpServer
    {
        return $server
            ->tool(
                name: 'copyContent',
                description: '固定ページ、ブログ、メールフォームを複製します。複製したものは非公開になります。元のコンテンツは変わりません。'
                    . 'ブログは記事も非公開で複製し、記事のカテゴリは外れます。メールフォームは入力項目も複製し、受信したメールは複製しません。'
                    . 'ブログ記事を1件だけ複製するには copyBlogPost を使います',
                callback: [$this, 'copyContent'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_CREATE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => '元のコンテンツID（必須）。固定ページIDなどではなく content.id'],
                        'title' => ['type' => 'string', 'description' => '複製したコンテンツのタイトル（省略時は、元のタイトルに _copy が付く）'],
                        'parentId' => ['type' => 'number', 'description' => '複製先の親フォルダのコンテンツID（省略時は元と同じフォルダ）。同じサイトのフォルダに限る'],
                    ],
                    'required' => ['id']
                ]
            );
    }

    /**
     * 権限チェック用のURLを取得する
     *
     * @param string $action ツール名
     * @param array $args 引数
     * @return array|false
     */
    public static function getPermissionUrl($action, $args = [])
    {
        if ($action !== 'copyContent' || empty($args['id'])) return false;
        // 種類ごとに管理 API が分かれている
        $content = TableRegistry::getTableLocator()->get('BaserCore.Contents')->find()
            ->select(['type'])
            ->where(['Contents.id' => $args['id']])
            ->first();
        return ['POST' => (self::COPYABLE[$content->type ?? ''] ?? self::COPYABLE['Page'])[1]];
    }

    /**
     * コンテンツを複製する
     *
     * @param int $id 元のコンテンツID
     * @param string|null $title 複製したコンテンツのタイトル
     * @param int|null $parentId 複製先の親フォルダのコンテンツID
     * @param int|null $loginUserId ログインユーザーID
     * @return array
     */
    public function copyContent(int $id, ?string $title = null, ?int $parentId = null, ?int $loginUserId = null): array
    {
        // 認証済みの操作者はリクエストのコンテキストから解決する
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        return $this->executeWithErrorHandling(function() use ($id, $title, $parentId, $loginUserId) {
            $source = $this->getContentEntity($id);
            if ($source->alias_id) {
                throw new BcException(sprintf('エイリアスは複製できません。元のコンテンツ（ID: %s）を指定してください。', $source->alias_id));
            }
            if (!isset(self::COPYABLE[$source->type]) || !Plugin::isLoaded($source->plugin)) {
                throw new BcException('複製できるのは、固定ページ、ブログ、メールフォームだけです。');
            }
            if ($title !== null && trim($title) === '') throw new BcException('title には、空でない文字を指定してください。');
            if ($parentId !== null && $this->getParentFolder($parentId)->site_id !== $source->site_id) {
                throw new BcException('別のサイトのフォルダへは複製できません。');
            }

            $entity = $this->getService(self::COPYABLE[$source->type][0])->copy([
                'entity_id' => $source->entity_id,
                'parent_id' => $parentId ?? $source->parent_id,
                'title' => $title,
                'site_id' => $source->site_id,
            ]);
            if (!$entity) throw new BcException('複製できませんでした。');

            $content = TableRegistry::getTableLocator()->get('BaserCore.Contents')->find()
                ->where(['Contents.type' => $source->type, 'Contents.entity_id' => $entity->id, 'Contents.alias_id IS' => null])
                ->firstOrFail();
            return $this->createSuccessResponse(
                ['id' => $entity->id, 'content' => $content->toArray()],
                [],
                sprintf('「%s」を複製し、「%s」を追加しました。', $source->title, $content->title),
                $loginUserId
            );
        });
    }

}
