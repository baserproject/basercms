<?php
declare(strict_types=1);

namespace BcMcp\Mcp;

use Cake\Core\Plugin;
use Cake\ORM\TableRegistry;

/**
 * 画像やファイルを使っているコンテンツを探す
 *
 * 削除できるかどうかの判定に使う。BaseMcpTool を継承したクラスで使う。
 */
trait ContentUsageTrait
{

    /**
     * 固定ページとブログ記事（草稿を含む）の本文から、文字列を使っている場所を探す
     *
     * @param string[] $needles 探す文字列。どれか1つを含めば、使っているとみなす
     * @param string|null $pattern 含んでいるものを、さらに絞り込む正規表現
     * @return string[] 使っている場所。種類と ID
     */
    protected function findContentUsages(array $needles, ?string $pattern = null): array
    {
        $targets = [
            'BaserCore.Pages' => ['type' => '固定ページ', 'fields' => ['contents', 'draft']],
        ];
        // ブログは無効にできるため、有効なときだけ調べる
        if (Plugin::isLoaded('BcBlog')) {
            $targets['BcBlog.BlogPosts'] = ['type' => 'ブログ記事', 'fields' => ['content', 'detail', 'content_draft', 'detail_draft']];
        }

        $usages = [];
        foreach($targets as $tableName => $target) {
            $conditions = [];
            foreach($target['fields'] as $field) {
                foreach($needles as $needle) $conditions[] = [$field . ' LIKE' => '%' . $needle . '%'];
            }
            $entities = TableRegistry::getTableLocator()->get($tableName)->find()
                ->select(['id', ...$target['fields']])
                ->where(['OR' => $conditions])
                ->orderBy(['id' => 'ASC'])
                ->disableHydration()
                ->all();
            foreach($entities as $entity) {
                $text = implode("\n", array_map(fn($field) => (string)$entity[$field], $target['fields']));
                // LIKE では「_」が任意の1文字に一致するため、改めて確かめる
                foreach($needles as $needle) {
                    if (!str_contains($text, $needle)) continue;
                    if ($pattern !== null && !preg_match($pattern, $text)) continue;
                    $usages[] = $target['type'] . ' ID:' . $entity['id'];
                    break;
                }
            }
        }
        return $usages;
    }

}
