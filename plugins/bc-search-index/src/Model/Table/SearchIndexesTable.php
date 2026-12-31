<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) baserCMS User Community <https://basercms.net/community/>
 *
 * @copyright     Copyright (c) baserCMS User Community
 * @link          https://basercms.net baserCMS Project
 * @since         5.0.0
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcSearchIndex\Model\Table;

use BaserCore\Model\Table\AppTable;
use BaserCore\Annotation\UnitTest;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;
use BaserCore\Annotation\Note;
use Cake\ORM\TableRegistry;

/**
 * SearchIndexesTable
 */
class SearchIndexesTable extends AppTable
{
    /**
     * Initialize
     *
     * @param array $config テーブル設定
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->addBehavior('Timestamp');
    }

    /**
     * 公開状態確認
     *
     * @param array $data
     * @return bool|int
     * @checked
     * @noTodo
     * @unitTest
     */
    public function allowPublish($data)
    {
        $allowPublish = (int)$data['status'];
        if ($data['publish_begin'] == '0000-00-00 00:00:00') {
            $data['publish_begin'] = null;
        }
        if ($data['publish_end'] == '0000-00-00 00:00:00') {
            $data['publish_end'] = null;
        }
        // 期限を設定している場合に条件に該当しない場合は強制的に非公開とする
        if (($data['publish_begin'] && $data['publish_begin'] >= date('Y-m-d H:i:s')) ||
            ($data['publish_end'] && $data['publish_end'] <= date('Y-m-d H:i:s'))) {
            $allowPublish = false;
        }
        return $allowPublish;
    }

    /**
     * 公開状態となっている検索インデックスを取得するための conditions を取得
     *
     * 検索インデックスの公開状態は保存時の写しのため、親フォルダやブログなど、
     * 上位の公開状態が変わると古くなる場合がある。
     * 元のコンテンツが非公開のものは、検索インデックスが公開状態でも対象にしない。
     *
     * @return array
     */
    public function getConditionAllowPublish()
    {
        $now = date('Y-m-d H:i:s');
        $privateContents = TableRegistry::getTableLocator()->get('BaserCore.Contents')->find()
            ->applyOptions(['withDeleted'])
            ->select(['Contents.id'])
            ->where(['OR' => [
                ['Contents.status' => false],
                ['Contents.status IS' => null],
                ['Contents.publish_begin >' => $now],
                ['Contents.publish_end <' => $now],
            ]]);
        $conditions = parent::getConditionAllowPublish();
        $conditions[] = ['OR' => [
            [$this->getAlias() . '.content_id IS' => null],
            [$this->getAlias() . '.content_id NOT IN' => $privateContents],
        ]];
        return $conditions;
    }

}
