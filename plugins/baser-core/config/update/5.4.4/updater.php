<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.4.4
 * @license       https://basercms.net/license/index.html MIT License
 */

/**
 * 5.4.4 アップデーター
 *
 * Admin Web API の「ゴミ箱から戻す」（contents/trash_return）は POST 等のみを受け付けるが、
 * 初期のアクセスルールの method が GET になっていたため、POST のリクエストが拒否され、
 * システム管理グループ以外のユーザーが利用できなかった。
 * 既存のアクセスルールで method が GET になっている「ゴミ箱から戻す」のルールを POST に書き換える。
 */
use BaserCore\Utility\BcUpdateLog;
use Cake\ORM\TableRegistry;

$urls = [
    '/baser/api/admin/baser-core/contents/trash_return/*.json',
];

try {
    $count = TableRegistry::getTableLocator()->get('BaserCore.Permissions')->updateAll(
        ['method' => 'POST'],
        ['url IN' => $urls, 'method' => 'GET']
    );
} catch (\Throwable $e) {
    BcUpdateLog::set(__d('baser_core', '「ゴミ箱から戻す」のアクセスルールの書き換えに失敗しました。アクセスルール管理にて、コンテンツAPIの「ゴミ箱から戻す」のルールのメソッドを POST に変更してください。') . ' ' . $e->getMessage());
    return;
}

if ($count) {
    BcUpdateLog::set(__d('baser_core', '「ゴミ箱から戻す」のアクセスルール {0} 件のメソッドを POST に変更しました。', $count));
}
