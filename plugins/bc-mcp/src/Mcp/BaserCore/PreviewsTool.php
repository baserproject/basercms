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

use BaserCore\Service\ContentsServiceInterface;
use BaserCore\Service\SitesServiceInterface;
use BcMcp\Mcp\BaseMcpTool;
use BcMcp\Mcp\TargetTypeTrait;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;

/**
 * プレビューツールクラス
 *
 * 管理画面のプレビューのURLを返す。開けるのは、管理画面にログインしているユーザーだけ。
 * 権限は、対象のデータを閲覧する管理 API の URL で判定する。
 */
class PreviewsTool extends BaseMcpTool
{

    use TargetTypeTrait;

    /**
     * プレビューできる種類
     */
    private const TYPES = ['page', 'contentFolder', 'blogContent', 'blogPost', 'mailContent', 'customContent', 'customEntry'];

    /**
     * 草稿を持つ種類
     *
     * 種類 => [テーブル, 草稿の項目]
     */
    private const DRAFTS = [
        'page' => ['BaserCore.Pages', 'draft'],
        'blogPost' => ['BcBlog.BlogPosts', 'detail_draft'],
    ];

    /**
     * プレビューのツールをサーバーに登録する
     *
     * @param \Mcp\Server\McpServer $server SDK のサーバー
     * @return \Mcp\Server\McpServer
     */
    public function registerTools(\Mcp\Server\McpServer $server): \Mcp\Server\McpServer
    {
        return $server->tool(
            name: 'getPreviewLink',
            description: 'ページや記事などの見た目を、公開する前に確かめるためのリンク（previewUrl）を取得します。保存されている内容を、サイトのテーマで表示します。'
                . 'previewUrl を利用者に示して、開いて確認してもらってください。開けるのは、サイトの管理画面にログインできる人だけです（ログインしていない場合は、ログイン画面が出ます）。'
                . 'すでに公開中の場合は、公開ページのURL（publicUrl）も返します。このツールで、公開状態や内容は変わりません',
            callback: [$this, 'getPreviewLink'],
            outputSchema: self::OUTPUT_SCHEMA,
            annotations: self::ANNOTATION_READ,
            inputSchema: [
                'type' => 'object',
                'properties' => $this->getTargetSchema(self::TYPES) + [
                    'draft' => ['type' => 'boolean', 'description' => 'true の場合、本文の代わりに、管理画面で保存した「草稿」を表示する。page と blogPost だけで使える（省略時は false）'],
                ],
                'required' => ['type', 'id']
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
        $type = $args['type'] ?? null;
        if ($action !== 'getPreviewLink' || !in_array($type, self::TYPES, true) || empty($args['id'])) return false;
        return ['GET' => self::getTargetTypes()[$type]['path'] . "/view/{$args['id']}.json"];
    }

    /**
     * プレビューのリンクを取得する
     *
     * @param string $type 対象の種類
     * @param int $id 対象のID
     * @param int|null $customTableId カスタムテーブルID
     * @param bool|null $draft 草稿を表示するかどうか
     * @return array
     */
    public function getPreviewLink(string $type, int $id, ?int $customTableId = null, ?bool $draft = false): array
    {
        return $this->executeWithErrorHandling(function() use ($type, $id, $customTableId, $draft) {
            if (!in_array($type, self::TYPES, true)) throw new \Exception('対象の種類（type）が正しくありません。');
            $entity = $this->getTargetEntity($type, $id, $customTableId);
            if ($draft) $this->checkDraft($type, $id);

            $content = $this->getContent($type, $entity, $customTableId);
            $site = $this->getService(SitesServiceInterface::class)->get($content->site_id);
            // 非公開のサイトのページは、管理画面からもプレビューできない
            if (!$site->status) {
                throw new \Exception(sprintf('サイト「%s」が非公開のため、プレビューできません。サイトを公開してから実行してください。', $site->display_name));
            }
            $path = match ($type) {
                'blogPost' => 'archives/' . $entity->no,
                'customEntry' => 'view/' . $entity->id,
                default => ''
            };
            $url = $this->getContentUrl($content) . $path;
            /** @var \BaserCore\Service\ContentsService $contentsService */
            $contentsService = $this->getService(ContentsServiceInterface::class);
            $isPublished = $contentsService->isAllowPublish($content) && ($content === $entity || $contentsService->isAllowPublish($entity));
            return $this->createSuccessResponse([
                'type' => $type,
                'id' => $id,
                'title' => $entity->title,
                'previewUrl' => Router::url('/baser/admin/baser-core/preview/view', true)
                    . '?url=' . rawurlencode($url) . '&preview=' . ($draft? 'draft' : 'publish'),
                'published' => $isPublished,
            ] + ($isPublished? ['publicUrl' => $this->encodeUrl($url)] : []));
        });
    }

    /**
     * 草稿があることを確かめる
     *
     * @param string $type 対象の種類
     * @param int $id 対象のID
     * @return void
     * @throws \Exception
     */
    private function checkDraft(string $type, int $id): void
    {
        if (!isset(self::DRAFTS[$type])) throw new \Exception('草稿を表示できるのは、固定ページ（page）とブログ記事（blogPost）だけです。');
        [$table, $field] = self::DRAFTS[$type];
        if (trim((string)TableRegistry::getTableLocator()->get($table)->get($id)->get($field)) === '') {
            throw new \Exception('草稿が保存されていません。本文を確認する場合は、draft を指定せずに実行してください。');
        }
    }

    /**
     * 対象が属するコンテンツを取得する
     *
     * @param string $type 対象の種類
     * @param \Cake\Datasource\EntityInterface $entity 対象
     * @param int|null $customTableId カスタムテーブルID
     * @return \Cake\Datasource\EntityInterface
     * @throws \Exception
     */
    private function getContent(string $type, EntityInterface $entity, ?int $customTableId): EntityInterface
    {
        if ($type === 'blogPost') return $this->getTargetEntity('blogContent', $entity->blog_content_id, null);
        if ($type === 'customEntry') {
            $customContent = TableRegistry::getTableLocator()->get('BcCustomContent.CustomContents')->find()
                ->where(['CustomContents.custom_table_id' => $customTableId])
                ->contain(['Contents'])
                ->first();
            if (!$customContent) {
                throw new \Exception('このカスタムテーブルは、カスタムコンテンツで使われていないため、エントリーのページがありません。');
            }
            return $customContent->content;
        }
        return $entity;
    }

    /**
     * コンテンツのURLを、エンコードしていない形で取得する
     *
     * プレビューは、渡されたURLをエンコードしてから使う。
     *
     * @param \Cake\Datasource\EntityInterface $content
     * @return string
     */
    private function getContentUrl(EntityInterface $content): string
    {
        $url = rawurldecode($content->url);
        $site = $this->getService(SitesServiceInterface::class)->findByUrl($content->url);
        return rawurldecode($this->getService(ContentsServiceInterface::class)->getUrl($url, true, !empty($site->use_subdomain)));
    }

    /**
     * URLのパスをエンコードする
     *
     * @param string $url
     * @return string
     */
    private function encodeUrl(string $url): string
    {
        return preg_replace_callback('/[^\x21-\x7e]+/', fn($matches) => rawurlencode($matches[0]), $url);
    }

}
