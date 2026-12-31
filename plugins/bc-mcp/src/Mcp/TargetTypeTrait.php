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

namespace BcMcp\Mcp;

use Cake\Core\Plugin;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;

/**
 * 種類とIDで、ページや記事などの対象を指定するツールの共通処理
 */
trait TargetTypeTrait
{

    /**
     * 対象の種類を取得する
     *
     * キーは BcSeo の設定（BcSeo.seoForms と、項目ごとの ignoreTypes）に合わせる。
     * path は、対象を閲覧・編集する管理 API の URL。content を持つものは、コンテンツ管理で管理する。
     *
     * @return array<string, array<string, string>>
     */
    protected static function getTargetTypes(): array
    {
        return [
            'site' => ['label' => 'サイト', 'plugin' => 'BaserCore', 'path' => '/baser-core/sites', 'table' => 'Sites', 'title' => 'display_name'],
            'contentFolder' => ['label' => 'フォルダ', 'plugin' => 'BaserCore', 'path' => '/baser-core/content_folders', 'content' => 'ContentFolder'],
            'page' => ['label' => '固定ページ', 'plugin' => 'BaserCore', 'path' => '/baser-core/pages', 'content' => 'Page'],
            'blogContent' => ['label' => 'ブログ', 'plugin' => 'BcBlog', 'path' => '/bc-blog/blog_contents', 'content' => 'BlogContent'],
            'blogCategory' => ['label' => 'ブログカテゴリ', 'plugin' => 'BcBlog', 'path' => '/bc-blog/blog_categories', 'table' => 'BlogCategories', 'title' => 'title'],
            'blogPost' => ['label' => 'ブログ記事', 'plugin' => 'BcBlog', 'path' => '/bc-blog/blog_posts', 'table' => 'BlogPosts', 'title' => 'title'],
            'mailContent' => ['label' => 'メールフォーム', 'plugin' => 'BcMail', 'path' => '/bc-mail/mail_contents', 'content' => 'MailContent'],
            'customContent' => ['label' => 'カスタムコンテンツ', 'plugin' => 'BcCustomContent', 'path' => '/bc-custom-content/custom_contents', 'content' => 'CustomContent'],
            'customEntry' => ['label' => 'カスタムエントリー', 'plugin' => 'BcCustomContent', 'path' => '/bc-custom-content/custom_entries', 'table' => 'CustomEntries', 'title' => 'title'],
        ];
    }

    /**
     * 対象を指定する引数の定義を取得する
     *
     * @param string[] $types 指定できる種類
     * @return array
     */
    protected function getTargetSchema(array $types): array
    {
        $config = self::getTargetTypes();
        $types = array_values(array_filter($types, fn($type) => Plugin::isLoaded($config[$type]['plugin'])));
        return [
            'type' => [
                'type' => 'string',
                'enum' => $types,
                'description' => '対象の種類（必須）。' . implode('、', array_map(fn($type) => $type . ': ' . $config[$type]['label'], $types))
            ],
            'id' => ['type' => 'number', 'description' => '対象のID（必須）。getPage や getBlogPost など、対象を取得するツールの id（コンテンツIDではない）'],
            'customTableId' => ['type' => 'number', 'description' => 'カスタムテーブルID（type が customEntry の場合は必須）'],
        ];
    }

    /**
     * 対象のデータを取得する
     *
     * @param string $type 対象の種類
     * @param int $id 対象のID
     * @param int|null $customTableId カスタムテーブルID
     * @return \Cake\Datasource\EntityInterface コンテンツ管理で管理するものは、コンテンツ
     * @throws \Exception
     */
    protected function getTargetEntity(string $type, int $id, ?int $customTableId): EntityInterface
    {
        $config = self::getTargetTypes()[$type] ?? null;
        if (!$config || !Plugin::isLoaded($config['plugin'])) throw new \Exception('対象の種類（type）が正しくありません。');

        if (isset($config['content'])) {
            $table = TableRegistry::getTableLocator()->get('BaserCore.Contents');
            // エイリアスは元のコンテンツと同じ entity_id を持つため除く
            $conditions = [
                'Contents.plugin' => $config['plugin'],
                'Contents.type' => $config['content'],
                'Contents.entity_id' => $id,
                'Contents.alias_id IS' => null
            ];
        } else {
            $table = TableRegistry::getTableLocator()->get($config['plugin'] . '.' . $config['table']);
            $conditions = [$config['table'] . '.id' => $id];
            if ($type === 'customEntry') {
                if (!$customTableId) throw new \Exception('カスタムエントリーの場合は、customTableId を指定してください。');
                $table->setup($customTableId);
            }
        }

        $entity = $table->find()->where($conditions)->first();
        if (!$entity) throw new \Exception(sprintf('指定されたIDの%sがありません。', $config['label']));
        return $entity;
    }

}
