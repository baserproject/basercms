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

/**
 * 並べ替えの順番を計算する機能を提供するトレイト
 *
 * 「ids を、書いた順に、afterId のすぐ後ろへ移す」という指定のしかたを、並べ替えのツールで共通にする。
 */
trait SortTrait
{

    /**
     * 並べ替えの引数のスキーマを取得する
     *
     * @param string $label 並べ替えるものの名称
     * @param string $idLabel ID の名称
     * @return array
     */
    protected static function getSortProperties(string $label, string $idLabel): array
    {
        return [
            'ids' => [
                'type' => 'array',
                'items' => ['type' => 'number'],
                'description' => "動かす{$label}の{$idLabel}を、並べたい順に指定する（必須）。1件でも全件でもよい。指定しないものは、今の順番のまま残る"
            ],
            'afterId' => [
                'type' => 'number',
                'description' => "このIDの{$label}のすぐ後ろへ移す（省略時は先頭へ移す）。最後へ移すには、最後にある{$label}の{$idLabel}を指定する"
            ],
        ];
    }

    /**
     * 並べ替えた後の順番を計算する
     *
     * @param array<int> $currentIds 今の順番
     * @param array $ids 動かすもの
     * @param int|null $afterId このIDのすぐ後ろへ移す（null の場合は先頭）
     * @return array<int> 並べ替えた後の順番
     * @throws \Exception
     */
    protected function calculateOrder(array $currentIds, array $ids, ?int $afterId): array
    {
        $ids = $this->normalizeSortIds($ids);
        $unknown = array_diff($afterId === null? $ids : [...$ids, $afterId], $currentIds);
        if ($unknown) {
            throw new \Exception('並べ替えの対象ではないIDが含まれているため、何も変更していません。ID: ' . implode('、', $unknown));
        }
        if (in_array($afterId, $ids, true)) {
            throw new \Exception('afterId には、ids に含まれないIDを指定してください。何も変更していません。');
        }
        $order = array_values(array_diff($currentIds, $ids));
        $position = $afterId === null? 0 : array_search($afterId, $order, true) + 1;
        array_splice($order, $position, 0, $ids);
        return $order;
    }

    /**
     * 動かすものの ID を確かめて、整数の配列にする
     *
     * @param array $ids
     * @return array<int>
     * @throws \Exception
     */
    protected function normalizeSortIds(array $ids): array
    {
        if (!$ids) throw new \Exception('ids に、動かすものを1件以上指定してください。');
        $result = [];
        foreach($ids as $id) {
            $value = filter_var($id, FILTER_VALIDATE_INT);
            if ($value === false) throw new \Exception('ids には、IDを整数で指定してください。何も変更していません。');
            $result[] = $value;
        }
        if (count($result) !== count(array_unique($result))) {
            throw new \Exception('ids に同じIDが重なっているため、何も変更していません。');
        }
        return $result;
    }

    /**
     * 並べ替えの結果を、ID と名前の一覧にする
     *
     * @param array<int> $order 順番
     * @param array $names ID をキーとした名前
     * @return array
     */
    protected function toOrderResult(array $order, array $names): array
    {
        return array_map(fn($id) => ['id' => $id, 'name' => $names[$id]], array_values($order));
    }

    /**
     * 並べ替えの操作ログの文言を作成する
     *
     * 上限（1000文字）を超えると記録されないため、その手前で切る
     *
     * @param string $target 並べ替えた場所
     * @param array<int> $before 変更前の順番
     * @param array<int> $after 変更後の順番
     * @param array $names ID をキーとした名前
     * @return string
     */
    protected function createSortLog(string $target, array $before, array $after, array $names): string
    {
        $toText = fn(array $order) => implode('、', array_map(fn($id) => $names[$id], $order));
        return mb_substr(sprintf('%sの並び順を変更しました。「%s」→「%s」', $target, $toText($before), $toText($after)), 0, 1000);
    }

}
