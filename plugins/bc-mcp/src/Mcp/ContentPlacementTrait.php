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

use BaserCore\Error\BcException;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;

/**
 * コンテンツ一覧の中の置き場所を扱う機能を提供するトレイト
 *
 * コンテンツフォルダやリンクなど、contents テーブルのデータを追加・移動するツールで使う。
 */
trait ContentPlacementTrait
{

    /**
     * 追加するコンテンツの親フォルダとサイトを決める
     *
     * @param int|null $parentId 親フォルダのコンテンツID（省略時はサイトルート）
     * @param int|null $siteId サイトID（省略時は親フォルダのサイト。親フォルダも省略した場合はメインサイト）
     * @return array{int, int} 親フォルダのコンテンツIDとサイトID
     * @throws \BaserCore\Error\BcException
     */
    protected function resolvePlacement(?int $parentId, ?int $siteId): array
    {
        if ($parentId !== null) {
            $parent = $this->getParentFolder($parentId);
            if ($siteId !== null && $parent->site_id !== $siteId) {
                throw new BcException('親フォルダには、siteId と同じサイトのフォルダを指定してください。');
            }
            return [$parentId, $parent->site_id];
        }
        $siteId = $siteId ?? $this->getMainSiteId();
        if (!$siteId) {
            throw new BcException('サイトを特定できませんでした。siteId を指定してください。');
        }
        $parentId = $this->getSiteRootContentId($siteId);
        if (!$parentId) {
            throw new BcException(
                sprintf('サイトID %s のルートフォルダを特定できませんでした。parentId を指定してください。', $siteId)
            );
        }
        return [$parentId, $siteId];
    }

    /**
     * 指定された親フォルダへ移動できるかどうかを確かめる
     *
     * @param \Cake\Datasource\EntityInterface $content 移動するコンテンツ
     * @param int $parentId 親フォルダのコンテンツID
     * @return void
     * @throws \BaserCore\Error\BcException
     */
    protected function assertMovable(EntityInterface $content, int $parentId): void
    {
        $parent = $this->getParentFolder($parentId);
        if ($parent->site_id !== $content->site_id) {
            throw new BcException('別のサイトのフォルダへは移動できません。');
        }
        if ($parent->lft >= $content->lft && $parent->rght <= $content->rght) {
            throw new BcException('自分自身や、自分の中にあるフォルダへは移動できません。');
        }
    }

    /**
     * 編集する項目の入力チェックに必要な、現在の値を補う
     *
     * @param array $data 変更する項目（contents の列名をキーとした値）
     * @param \Cake\Datasource\EntityInterface $content 現在のコンテンツ
     * @return array
     */
    protected function complementContentData(array $data, EntityInterface $content): array
    {
        // 同じ階層でのスラッグの重複は、親フォルダとスラッグの両方がないと確認できない
        if (isset($data['name']) || isset($data['parent_id'])) {
            $data += ['name' => $content->name, 'parent_id' => $content->parent_id];
        }
        // 終了日時の前後関係の確認には、開始日時も必要になる
        if (isset($data['self_publish_begin']) || isset($data['self_publish_end'])) {
            foreach(['self_publish_begin', 'self_publish_end'] as $column) {
                $data[$column] = $data[$column] ?? $content->{$column}?->format('Y-m-d H:i:s');
            }
        }
        return $data;
    }

    /**
     * 引数を contents の保存データに変換する
     *
     * 指定のない項目は含めない。
     *
     * @param array $args 引数
     * @param array $columns 引数名と contents の列名の対応
     * @return array
     */
    protected function toContentData(array $args, array $columns): array
    {
        $data = [];
        foreach($columns as $key => $column) {
            if (isset($args[$key])) $data[$column] = $args[$key];
        }
        if (isset($data['self_status'])) $data['self_status'] = (bool)$data['self_status'];
        return $data;
    }

    /**
     * コンテンツを取得する
     *
     * @param int $contentId コンテンツID
     * @return \Cake\Datasource\EntityInterface
     * @throws \BaserCore\Error\BcException
     */
    protected function getContentEntity(int $contentId): EntityInterface
    {
        $content = TableRegistry::getTableLocator()->get('BaserCore.Contents')->find()
            ->where(['Contents.id' => $contentId])
            ->first();
        if (!$content) {
            throw new BcException('コンテンツが見つかりません。固定ページIDなどではなく、コンテンツID（content.id）を指定してください。');
        }
        return $content;
    }

    /**
     * 親フォルダに指定できるコンテンツを取得する
     *
     * @param int $contentId コンテンツID
     * @return \Cake\Datasource\EntityInterface
     * @throws \BaserCore\Error\BcException
     */
    protected function getParentFolder(int $contentId): EntityInterface
    {
        $parent = TableRegistry::getTableLocator()->get('BaserCore.Contents')->find()
            ->where(['Contents.id' => $contentId, 'Contents.type' => 'ContentFolder', 'Contents.alias_id IS' => null])
            ->first();
        if (!$parent) {
            throw new BcException('親フォルダが見つかりません。parentId には、フォルダの id ではなく content.id を指定してください。');
        }
        return $parent;
    }

}
