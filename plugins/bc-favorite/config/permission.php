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

/**
 * アクセスルール初期値
 */

return [
    'permission' => [

        /**
         * Web API
         */
        'FavoritesApi' => [
            'title' => __d('baser_core', 'お気に入りAPI'),
            'plugin' => 'BcFavorite',
            'type' => 'Api/Admin',
            'items' => [
                // ログインユーザー別の制御（他のユーザーのお気に入りを扱えないようにする）は、
                // FavoritesController・FavoritesService側で行う
                'Full' => ['title' => __d('baser_core', 'フルアクセス'), 'url' => '/baser/api/admin/bc-favorite/favorites/*.json', 'method' => '*', 'auth' => true],
            ]
        ],
    ]
];

