<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.1.0
 * @license       https://basercms.net/license/index.html MIT License
 */

use BcBurgerEditor\Lib\BurgerEditorUtil;
use Cake\Utility\Hash;

$config = [
    'BcApp' => [
        'editors' => ['BcBurgerEditor.BurgerEditor' => 'BurgerEditor'],
        'containsScript' => [
            // 埋め込みブロックは保存時に中身を検査できないため、スクリプトを保存できないユーザーには保存させない
            'extractors' => [BurgerEditorUtil::class . '::denyEmbedBlocks']
        ]
    ],
    'BcShortCode' => [
        'BcBurgerEditor' => [
            'BurgerEditor.preventLoadingStyle'
        ]
    ],
    'Bge' => [
        // ログインユーザに関わらずアップロードファイルを共有する
        'fileShare' => true,
        // 自動的に bge-contentsクラスを付与する
        'autoWrapper' => true,
        // autoWrapper で付与するクラス名
        'wrapperClass' => 'bge-contents',
        // ブロックに設定された公開日時・非公開日時による出し分けを行う
        'publishTimer' => false,
        // プラグイン側のCSSを自動的に読み込む
        // テーマ側で読み込みを制御したい場合は false を指定する
        // テーマでは、npm パッケージ @burger-editor/css と @burger-editor/runtime を
        // テーマのビルドに取り込み、loadCSS / loadJS を false にする使い方を推奨する
        'loadCSS' => [
            // プラグイン標準のスタイル
            'bge_style_default' => true,
            // テーマ、webroot/css、プラグインの順に探索して読み込むスタイル
            'bge_style' => true,
            // 画像ポップアップ（colorbox）用のスタイル
            'colorbox' => true,
        ],
        // プラグイン側のJSを自動的に読み込む
        // テーマ側で読み込みを制御したい場合は false を指定する
        // false にすると、画像のポップアップ・ギャラリー・YouTube・Google Maps のタイプが動かなくなるため、
        // テーマ側で同等のスクリプトを、DOMContentLoaded より前に実行されるように読み込むこと
        'loadJS' => [
            // 公開ページ用のランタイム（npm パッケージ @burger-editor/runtime の bge_functions.min.js）
            'bge_functions' => true,
        ],
        // 画像タイプのポップアップ選択設定を初期値onにする
        'defaultImagePopup' => true,
        // リサイズしない拡張子指定
        'noResizeExtension' => [
            'gif'
        ],
        'uploadImageSize' => [
            'imgSizeWidthMax' => 2400,
            'imgSizeWidthDefault' => 1200,
            'imgSizeWidthSmall' => 600,
        ],
        // (1024 * 1024 * 10)アップロード可能な最大サイズ10MB
        'uploadImageDataSize' => 10485760,
        // 画像以外のアップロード可能な最大サイズ10MB
        'uploadFileDataSize' => 10485760,
        // ファイル選択ダイアログの一覧で、1ページあたりに表示するファイル数（1以上の整数）
        // 1以上の数値以外を指定した場合は 10 になる
        'fileListPerPage' => 10,
        // 画像選択ダイアログの一覧で、1ページあたりに表示する画像数（2以上の整数）
        // 先頭の「画像無し」も1件として数えるため、1 を指定するとアップロード直後の画像が選択されない
        // 1以上の数値以外を指定した場合は 10 になる
        'imageListPerPage' => 10,
        // 画像リサイズ時の圧縮レベル
        'uploadImageQuality' => [
            IMAGETYPE_JPEG => 90, // JPEG: 0 から 100 を指定
            IMAGETYPE_PNG => 6, // PNG:  0 から   9 を指定
        ],
        // cssに対するサフィックスを付与
        'enableStaticFileSuffix' => false,
        // サフィックスに追加する文字列
        'staticFileSuffix' => '',
        // Addon を提供するプラグインを配列で指定
        // プラグインの直下に「BurgerAddon」というフォルダに Addon を配置する
        'enableAddonPlugin' => [],
        // システム管理者によるアップロードで allowedExt 以外の拡張子も許可する
        // ただし php, phtml, phar, cgi 等のサーバーサイドで実行され得る拡張子は、
        // 本設定を true にしても常に拒否される
        'allowedAdmin' => false,
        // システム管理者グループ以外のユーザーがアップロード可能なファイル（拡張子をカンマ区切りで指定する）
        'allowedExt' => 'gif,jpg,jpeg,png,ico,pdf,zip,doc,docx,xls,xlsx,ppt,pptx,txt',
        // アップロードを常に拒否する拡張子（配列で指定する）
        // allowedAdmin や allowedExt の設定にかかわらず拒否される。
        // アップロードディレクトリに設置する .htaccess もこの一覧から生成される。
        'deniedExtension' => [
            'php', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8',
            'phtml', 'phtm', 'pht', 'phps', 'phar',
            'shtml', 'shtm',
            'cgi', 'pl', 'py', 'rb', 'sh', 'bash',
            'jsp', 'jspx', 'asp', 'aspx', 'ashx',
            'htaccess', 'htpasswd',
        ],
        // 保存対象のターゲットとなるフィールド
        'targetColumns' => ['content', 'content_draft', 'detail', 'detail_draft']
    ]
];

return $config;
