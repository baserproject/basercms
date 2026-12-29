<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.0.0
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcSearchIndex\View\Helper;

use BaserCore\Utility\BcContainerTrait;
use BcSearchIndex\Service\SearchIndexesServiceInterface;
use Cake\View\Helper;
use BaserCore\Annotation\UnitTest;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;

/**
 * Class BcSearchIndexHelper
 */
class BcSearchIndexHelper extends Helper
{

    /**
     * Trait
     */
    use BcContainerTrait;

    /**
     * 検索インデックスが公開状態かどうか確認する
     *
     * @param array|\Cake\Datasource\EntityInterface $data 検索インデックスのデータ
     * @return bool 公開状態の場合は true を返す
     * @checked
     * @noTodo
     * @unitTest （SearchIndexesTable に委ねる）
     */
    public function allowPublish($data)
    {
        $service = $this->getService(SearchIndexesServiceInterface::class);
        return $service->allowPublish($data);
    }

}
