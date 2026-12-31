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

use Cake\Core\Configure;
use Cake\Core\Plugin;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;

/**
 * SEO設定（BcSeo）の値を読み書きする機能を提供するトレイト
 *
 * BcSeo は管理画面と管理 API のリクエストのときだけ、本体のデータと一緒に SEO設定を扱う。
 * MCP のリクエストは対象にならないため、ツールから直接読み書きする。
 */
trait SeoMetaTrait
{

    /**
     * SEO設定の項目を扱えるかどうか
     *
     * @param string $field 項目名（description など）
     * @return bool
     */
    protected function isSeoFieldAvailable(string $field): bool
    {
        return Plugin::isLoaded('BcSeo') && Configure::check('BcSeo.fields.' . $field);
    }

    /**
     * SEO設定の項目の値を取得する
     *
     * @param string $field 項目名
     * @param string $tableAlias 対象のテーブル（Sites / Contents など）
     * @param int $entityId 対象のID
     * @param int $tableId カスタムテーブルのID（カスタムエントリーの場合だけ指定する）
     * @return string|null 扱えない項目の場合は null
     */
    protected function getSeoValue(string $field, string $tableAlias, int $entityId, int $tableId = 0): ?string
    {
        if (!$this->isSeoFieldAvailable($field)) return null;
        return (string)$this->findSeoMeta($tableAlias, $entityId, $tableId)?->get($field);
    }

    /**
     * SEO設定の値を確かめる
     *
     * @param array $values 項目名をキーとした値
     * @return array 項目名をキーとしたエラーメッセージ
     */
    protected function validateSeoValues(array $values): array
    {
        $errors = $available = [];
        foreach($values as $field => $value) {
            if ($this->isSeoFieldAvailable($field)) {
                $available[$field] = $value;
            } else {
                $errors[$field] = 'SEO設定のプラグイン（BcSeo）が有効ではないため、変更できません。';
            }
        }
        if (!$available) return $errors;
        $validator = TableRegistry::getTableLocator()->get('BcSeo.SeoMetas')->getValidator();
        foreach($validator->validate($available, false) as $field => $messages) {
            $errors[$field] = implode(' ', $messages);
        }
        return $errors;
    }

    /**
     * SEO設定のうち、指定した項目だけを保存する
     *
     * 指定していない項目（キーワードや OG 画像など）は変更しない。
     * 画像は UploadedFileInterface で渡す。「項目名_delete」に 1 を渡すと削除する。
     *
     * @param array $values 項目名をキーとした値
     * @param string $tableAlias 対象のテーブル（Sites / Contents など）
     * @param int $entityId 対象のID
     * @param int $tableId カスタムテーブルのID（カスタムエントリーの場合だけ指定する）
     * @return void
     * @throws \Cake\ORM\Exception\PersistenceFailedException
     */
    protected function saveSeoValues(array $values, string $tableAlias, int $entityId, int $tableId = 0): void
    {
        $seoMetas = TableRegistry::getTableLocator()->get('BcSeo.SeoMetas');
        $seoMeta = $this->findSeoMeta($tableAlias, $entityId, $tableId);
        if (!$seoMeta) {
            $seoMeta = $seoMetas->newEntity([]);
            $seoMeta->table_alias = $tableAlias;
            $seoMeta->table_id = $tableId;
            $seoMeta->entity_id = $entityId;
        }
        // 画像の差し替えと削除では、BcUploadBehavior が今のデータを調べるために id を、処理の対象を見分けるために _bc_upload_id を使う
        $seoMetas->saveOrFail($seoMetas->patchEntity(
            $seoMeta,
            $values + ($seoMeta->isNew()? [] : ['id' => $seoMeta->id]),
            ['fields' => [...array_keys($values), '_bc_upload_id']]
        ));
    }

    /**
     * SEO設定のデータを取得する
     *
     * @param string $tableAlias 対象のテーブル
     * @param int $entityId 対象のID
     * @param int $tableId カスタムテーブルのID
     * @return EntityInterface|null
     */
    private function findSeoMeta(string $tableAlias, int $entityId, int $tableId): ?EntityInterface
    {
        return TableRegistry::getTableLocator()->get('BcSeo.SeoMetas')->find()
            ->where(['table_alias' => $tableAlias, 'table_id' => $tableId, 'entity_id' => $entityId])
            ->first();
    }

}
