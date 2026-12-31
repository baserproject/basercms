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

namespace BcBurgerEditor\View\Helper;

use BaserCore\Model\Table\SitesTable;
use BaserCore\Utility\BcFile;
use BaserCore\Utility\BcFolder;
use BaserCore\Utility\BcUtil;
use BcBurgerEditor\Lib\BurgerEditorUtil;
use Cake\Core\Configure;
use Cake\Core\Plugin;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;
use Cake\Http\ServerRequest;
use Cake\Log\Log;
use Cake\Routing\Router;
use Cake\Utility\Hash;
use Cake\Utility\Inflector;
use Cake\View\Helper;
use Cake\View\View;

class BurgerEditorHelper extends Helper
{

    /**
     * ブロッククラス設定オプション・API URL 等、エディタへ渡す設定
     *
     * @var array
     */
    private $bgeConfig = [];

    /**
     * 描画中に利用されたタイプ
     *
     * @var array
     */
    private $useType = [];

    /**
     * 描画中に利用されたブロック
     *
     * @var array
     */
    private $useBlock = [];

    /**
     * 設定の初期化が済んでいるか
     *
     * @var bool
     */
    private $initialized = false;

    private $loadingStyle = true;

    /**
     * プレビューのモードを記録する入力欄（#ContentPreviewMode）を出力済みか
     *
     * @var bool
     */
    private $previewModeOutput = false;

    /**
     * コンストラクタ
     *
     * @return void
     * @access public
     */
    public function __construct(View $View, $settings = [])
    {
        // property として定義すると、baserCMS 5.0系と 5.1系の両方に対応できなくなるためここで定義
        $this->helpers = ['Html', 'BaserCore.BcTime', 'BaserCore.BcBaser', 'BaserCore.BcUpload', 'BcBurgerEditor.BurgerEditor'];

        parent::__construct($View, $settings);
        if (BcUtil::isAdminSystem()) {
            $this->setSelfValue();
        }
    }

    /**
     * bgeconfig.json のパスを取得する
     *
     * @return string
     */
    private function getConfigJSONPath()
    {
        return Plugin::path('BcBurgerEditor') . 'bgeconfig.json';
    }

    /**
     * bgeconfig.json の内容を取得する
     *
     * ファイルが存在しない、または JSON として読み込めない場合は null を返す
     * 読み込めなかった場合はエラーログに記録する
     *
     * @return array|null
     */
    private function getConfigJSONData(): ?array
    {
        $path = $this->getConfigJSONPath();
        if (!file_exists($path)) return null;
        $configJSONData = json_decode((string)file_get_contents($path), true);
        if (!is_array($configJSONData)) {
            Log::error(sprintf('bgeconfig.json を読み込めませんでした。JSON の形式を確認してください。（%s）', json_last_error_msg()));
            return null;
        }
        return $configJSONData;
    }

    /**
     * Addon フォルダのパスを取得する
     *
     * @return string[]
     */
    private function getAddonDir()
    {
        return BurgerEditorUtil::getAddonPath();
    }

    /**
     * エディタへ渡す設定を取得する
     *
     * @return array
     */
    public function getBgeConfig()
    {
        $this->setSelfValue();
        return $this->bgeConfig;
    }

    /**
     * エディタへ渡す設定を組み立てる
     *
     * 二重実行を避けるため初回のみ処理する
     *
     * @return void
     */
    public function setSelfValue()
    {
        if ($this->initialized) return;
        $this->initialized = true;

        $addonDir = $this->getAddonDir();
        // ブロックclass設定ファイル取得
        if (file_exists($addonDir[0] . "block" . DS . 'option.php')) {
            include $addonDir[0] . "block" . DS . 'option.php';
            $this->bgeConfig['blockClassOption'] = $bgBlockConfig;
        }

        // bgeconfig.jsonの読み込み
        $configJSONData = $this->getConfigJSONData();
        if ($configJSONData !== null) {
            if (!empty($this->bgeConfig['blockClassOption'])) {
                $this->bgeConfig['blockClassOption'] = Hash::merge($this->bgeConfig['blockClassOption'], $configJSONData["bg-block-config"] ?? []);
            }
            $this->bgeConfig['ckeditorConfig'] = $configJSONData["ckeditor-config"] ?? null;
            if (!empty($configJSONData["flag"])) {
                $this->bgeConfig['flag'] = $configJSONData["flag"];
            }
        }

        $this->bgeConfig['api'] = [
            "imgList" => Router::url(['prefix' => 'Admin', 'plugin' => 'BcBurgerEditor', 'controller' => 'BurgerEditor', 'action' => 'img_list']),
            "imgUpload" => Router::url(['prefix' => 'Admin', 'plugin' => 'BcBurgerEditor', 'controller' => 'BurgerEditor', 'action' => 'img_upload']),
            "imgDelete" => Router::url(['prefix' => 'Admin', 'plugin' => 'BcBurgerEditor', 'controller' => 'BurgerEditor', 'action' => 'img_delete']),
            "fileList" => Router::url(['prefix' => 'Admin', 'plugin' => 'BcBurgerEditor', 'controller' => 'BurgerEditor', 'action' => 'file_list']),
            "fileUpload" => Router::url(['prefix' => 'Admin', 'plugin' => 'BcBurgerEditor', 'controller' => 'BurgerEditor', 'action' => 'file_upload']),
            "fileDelete" => Router::url(['prefix' => 'Admin', 'plugin' => 'BcBurgerEditor', 'controller' => 'BurgerEditor', 'action' => 'file_delete']),
            // CKEditor のテンプレート（エディタテンプレートのプラグインが有効なときだけ）
            "editorTemplates" => Plugin::isLoaded('BcEditorTemplate')?
                Router::url(['prefix' => 'Admin', 'plugin' => 'BcEditorTemplate', 'controller' => 'editor_templates', 'action' => 'js']) : null,
        ];

        $this->bgeConfig['utility'] = [
            "googleMapsApiKey" => BurgerEditorUtil::getGoogleMapApiKey(),
            "cssList" => self::getEditorCSSList($this->getView()->getRequest()),
        ];

        $this->bgeConfig['cmsVersion'] = self::getVersionOfSystem();
        $this->bgeConfig['types'] = $this->typeVersionList();

    }

    /**
     * エディタ（CKEditor）へ渡す CSS の URL 一覧を取得する
     *
     * getCSSList() の値は BcBaser::css() にも渡り、そちらでは設置先のパスが自動で付与される。
     * エディタへ渡す URL はブラウザが直接取得するため、サブディレクトリに設置している場合に
     * 備えて、サイト内の絶対パス（/ から始まるもの）にだけ設置先のパスを付与する。
     *
     * @param ServerRequest|null $request 編集中のコンテンツの判定に使うリクエスト。省略した場合は Router が保持するリクエスト
     * @return string[]
     */
    public static function getEditorCSSList(?ServerRequest $request = null): array
    {
        $request = $request ?? Router::getRequest();
        $webroot = $request ? rtrim((string)$request->getAttribute('webroot'), '/') : '';
        return array_map(
            fn($url) => ($webroot !== '' && str_starts_with($url, '/') && !str_starts_with($url, '//')) ? $webroot . $url : $url,
            self::getCSSList($request)
        );
    }

    /**
     * CSS の URL 一覧を取得する
     *
     * @param ServerRequest|null $request 編集中のコンテンツの判定に使うリクエスト。省略した場合は Router が保持するリクエスト
     * @return string[]
     */
    public static function getCSSList(?ServerRequest $request = null)
    {
        $cssList = [];
        $webroot = Configure::read('BcEnv.siteUrl');
        // テーマCSSフォルダ内のckeditor.cssを読む このCSSの中にcommon.cssなど必要なCSSをインポートする
        $themeAssetUrl = self::getThemeAssetUrl($request);
        if ($themeAssetUrl && file_exists(self::getThemeAssetPath('ckeditor.css', $request))) {
            $cssList[] = $themeAssetUrl . 'ckeditor.css' . BurgerEditorUtil::getSuffix(self::getThemeAssetPath('ckeditor.css', $request));
        } elseif (file_exists(WWW_ROOT . 'css' . DS . 'ckeditor.css')) {
            $cssList[] = $webroot . 'css/ckeditor.css';
        }

        // テーマが優先
        $themeStylePath = self::getThemeAssetPath('bge_style.css', $request);
        if ($themeAssetUrl && $themeStylePath && file_exists($themeStylePath)) {
            $cssList[] = $themeAssetUrl . 'bge_style.css' . BurgerEditorUtil::getSuffix($themeStylePath);
            // テーマになくてwebroot/cssにあれば
        } elseif (file_exists(WWW_ROOT . 'css' . DS . 'bge_style.css')) {
            $path = WWW_ROOT . 'css' . DS . 'bge_style.css';
            $cssList[] = $webroot . 'css/bge_style.css' . BurgerEditorUtil::getSuffix($path);
            // themeになく、webroot/cssにもない場合、プラグイン標準のファイルを読み込む
        } else {
            $path = Plugin::path('BcBurgerEditor') . 'webroot' . DS . 'css' . DS . 'bge_style.css';
            $cssList[] = '/bc_burger_editor/css/bge_style.css' . BurgerEditorUtil::getSuffix($path);
        }
        return $cssList;
    }

    /**
     * コンテンツが所属しているテーマのアセットのパスを取得する
     *
     * @param string $file テーマの css フォルダ配下のファイル名
     * @param ServerRequest|null $request 省略した場合は Router が保持するリクエスト
     * @return string 該当テーマが無い場合は空文字
     */
    protected static function getThemeAssetPath($file, ?ServerRequest $request = null)
    {
        $theme = self::getThemeByContent($request);
        if (!$theme || !Plugin::isLoaded($theme)) return '';
        return Plugin::path($theme) . 'webroot' . DS . 'css' . DS . $file;
    }

    /**
     * コンテンツが所属しているテーマのアセットのURLを取得する
     *
     * テーマはプラグインとして webroot をシンボリックリンクで公開するため、
     * アンダースコア区切りの名称がそのままURLとなる
     *
     * @param ServerRequest|null $request 省略した場合は Router が保持するリクエスト
     * @return string 該当テーマが無い場合は空文字
     */
    protected static function getThemeAssetUrl(?ServerRequest $request = null)
    {
        $theme = self::getThemeByContent($request);
        if (!$theme || !Plugin::isLoaded($theme)) return '';
        return '/' . Inflector::underscore($theme) . '/css/';
    }

    /**
     * baserCMSのバージョンを取得する
     *
     * /lib/Baser/VERSION.txt に記述されているバージョン
     *
     * @return string version
     */
    public static function getVersionOfSystem()
    {
        // /lib/Baser/VERSION.txt までのパスを取得
        $path = BASER . 'VERSION.txt';
        $versionFile = new BcFile($path);
        $versionData = $versionFile->read();
        $aryVersionData = explode("\n", $versionData);
        if (!empty($aryVersionData[0])) {
            // 例: 3.0.11-dev
            return trim($aryVersionData[0]);
        } else {
            return null;
        }
    }

    /**
     * baserCMSのメジャーバージョンを整数で取得する
     *
     * @return int major version
     */
    public static function getMajorVersionOfSystem()
    {
        $majorVersion = self::getVersionOfSystem();
        return intval($majorVersion);
    }

    /**
     *  タイプの読み込み
     *
     * @param String $typeName タイプ名
     */
    public function type($typeName)
    {

        // バージョン設定
        $version = "0.0.0";
        $typePath = BurgerEditorUtil::getTypePath($typeName);
        if (!$typePath) {
            return false;
        }

        if (file_exists($typePath . 'version.php')) {
            // バージョンを設定しているファイルを読み込んで
            // $version変数を上書きする
            include $typePath . 'version.php';
        }

        echo '<div data-bgt="' . h($typeName) . '" data-bgt-ver="' . h($version) . '" class="bgt-container bgt-' . h($typeName) . '-container">';
        include $typePath . 'value.php';
        echo '</div>';
        if (!in_array($typeName, $this->useType)) $this->useType[] = $typeName;
    }

    /**
     *  タイプのリスト
     *
     * @param String $typeName タイプ名
     */
    public function typeVersionList()
    {

        $path = $this->getAddonDir();
        $blockList = [];
        foreach($path as $addonDir) {
            if (!is_dir($addonDir . 'type')) {
                continue;
            }
            if ($dh = opendir($addonDir . 'type' . DS)) {
                while(($typeName = readdir($dh)) !== false) {
                    if ($typeName == '.' || $typeName == '..' || !is_dir($addonDir . 'type' . DS . $typeName)) continue;
                    $version = "0.0.0";
                    $tmpl = '';
                    $blockList[$typeName] = [];

                    if (file_exists($addonDir . 'type' . DS . $typeName . DS . 'version.php')) {
                        // バージョンを設定しているファイルを読み込んで $version 変数を上書きする
                        include $addonDir . 'type' . DS . $typeName . DS . 'version.php';
                    }
                    $blockList[$typeName]['version'] = $version;

                    if (file_exists($addonDir . 'type' . DS . $typeName . DS . 'value.php')) {
                        ob_start();
                        $this->type($typeName);
                        $tmpl = ob_get_contents();
                        ob_end_clean();
                    }
                    $blockList[$typeName]['tmpl'] = $tmpl;
                }
                closedir($dh);
            }
        }
        return $blockList;
    }

    /**
     *  ブロックの読み込み
     *
     * @param String $typeName タイプ名
     */
    public function defaultBlock($blockPathList)
    {
        foreach($blockPathList as $block) {
            $blockName = basename($block);
            if (!in_array($blockName, $this->useBlock)) $this->useBlock[] = $blockName;
            echo '<div data-bgb="' . h($blockName) . '" class="bgb-' . h($blockName) . '">';
            include $block . 'index.php';
            echo '</div>' . "\n\n";
        }
    }

    public function inputArea()
    {
        if (!$this->useType) trigger_error("ブロックの読み込みが完了していません。");
        foreach($this->useType as $type) {
            echo '<div class="Type' . h($type) . '">';
            include BurgerEditorUtil::getTypePath($type) . 'input.php';
            echo '</div>' . "\n\n";
        }
    }

    public function panelArea()
    {
        $this->setSelfValue();
        if (!$this->useType) trigger_error("ブロックの読み込みが完了していません。");

        $addonDir = $this->getAddonDir();
        $bgCategory = [];
        $bgCategoryTmp = [];
        foreach($addonDir as $path) {
            // ブロックカテゴリファイルの取得（bgeconfig.jsonがあった場合は上書きマージする）
            $categoryPath = $path . "block" . DS . 'category.php';
            if (file_exists($categoryPath)) {
                include $categoryPath;
                $bgCategoryTmp = Hash::merge($bgCategoryTmp, $bgCategory);
            }
        }
        $bgCategory = $bgCategoryTmp;

        $configJSONData = $this->getConfigJSONData();
        if (!empty($configJSONData["bg-category"])) {
            $bgCategory = Hash::merge($bgCategory, $configJSONData["bg-category"]);
        }

        // 埋め込みブロックを保存できないユーザーには、選択肢に表示しない
        if (!BurgerEditorUtil::canUseEmbedBlock()) {
            foreach($bgCategory as $categoryName => $blockList) {
                unset($bgCategory[$categoryName]['embed']);
            }
        }

        // start output
        echo '<div class="bg-block-selection">';
        echo '<div class="bg-blocks">';
        echo '<dl>';

        foreach($bgCategory as $categoryName => $blockList) {
            echo '<dt>' . h($categoryName) . '</dt>';
            echo '<dd>';
            echo '<ul>' . "\n";
            foreach($blockList as $blockName => $block) {
                if ($block === null) {
                    continue;
                }
                if (in_array($blockName, $this->useBlock)) {
                    echo '<li data-bge-block="' . h($blockName) . '">';
                    // svg優先でロード
                    $blockPath = BurgerEditorUtil::getBlockPath($blockName);
                    if (file_exists($blockPath . 'panel.svg')) {
                        $imgSrc = file_get_contents($blockPath . 'panel.svg');
                        echo '<figure>';
                        echo '<div>' . $imgSrc . '</div>';
                        echo '<figcaption>' . $this->escapeBlockLabel($block) . '</figcaption>';
                        echo '</figure>' . "\n";
                    } elseif (is_file($blockPath . 'panel.png')
                        && is_readable($blockPath . 'panel.png')
                        && ($pngData = file_get_contents($blockPath . 'panel.png')) !== false
                    ) {
                        // panel.svg と同じく、URL で参照せず HTML へ埋め込む。
                        // URL で参照すると、ブロックを置いたプラグインのフォルダと公開側の URL の対応や、
                        // 画像ごとにコントローラーを経由する処理が必要になるため
                        $imgSrc = 'data:image/png;base64,' . base64_encode($pngData);
                        echo '<figure>';
                        echo '<div style="background-image: url(\'' . $imgSrc . '\');" role="image"></div>';
                        echo '<figcaption>' . $this->escapeBlockLabel($block) . '</figcaption>';
                        echo '</figure>' . "\n";
                    } else {
                        echo $this->escapeBlockLabel($block) . '（画像無し）';
                    }
                    echo '</li>' . "\n";
                }
            }
            echo '</ul>';
            echo '</dd>';
        }

        echo '</dl>';
        echo '</div>';
        echo '</div>';

    }

    /**
     * 初期処理ファイル読み込み
     */
    public function initArea()
    {
        if (!$this->useType) trigger_error("ブロックの読み込みが完了していません。");

        foreach($this->useType as $type) {
            $typeInitPath = BurgerEditorUtil::getTypePath($type) . 'init.php';
            if (file_exists($typeInitPath)) {
                echo '<div class="Init' . h($type) . '">';
                include $typeInitPath;
                echo '</div>' . "\n\n";
            }
        }

    }


    /**
     * BurgerEditor 出力
     */
    public function editor($fieldName, $options = [])
    {
        $this->setSelfValue();
        $inputId = $fieldName;
        $draftId = $options['editorDraftField']?? null;

        $editorHtml = '<h2 style="text-align:left;">コンテンツ編集エリア</h2>';
        $editorHtml .= $this->getView()->BcAdminForm->hidden($fieldName, ['id' => $inputId]);
        $this->getView()->BcAdminForm->unlockField($fieldName);

        // データ領域はここで出力
        $editorHtml .= '<div id="ValueMigrationMessage"></div>';

        // 下書き機能を利用するかチェック
        if (!empty($options['editorDraftField'])) {
            $context = $this->getView()->BcAdminForm->context();
            $draftVal = $context->val($options['editorDraftField']);
            if ($draftId) {
                $editorHtml .= '<div class="draft-btn clearfix"' . ((empty($options['editorUseDraft']))? 'style="display:none"' : '') . '>';
                $editorHtml .= '<div class="draft-tab-btn">';
                $editorHtml .= '<a id="CbeHonkouBtn" class="on">本稿モード</a>';
                $editorHtml .= '<a id="CbeSoukouBtn">下書きモード</a>';
                $editorHtml .= '</div>';
                $editorHtml .= '<div class="draft-copy-btn">';
                $editorHtml .= '<a id="CbeHonkouCopyBtn">本稿を下書きにコピー</a>';
                $editorHtml .= '<a id="CbeSoukouCopyBtn">下書きを本稿にコピー</a>';
                $editorHtml .= '</div>';
                $editorHtml .= '</div>';
                $editorHtml .= $this->getView()->BcAdminForm->hidden($options['editorDraftField'], ['id' => $draftId]);
                $this->getView()->BcAdminForm->unlockField($options['editorDraftField']);
                $editorHtml .= '<div id="DraftArea" class="bge-view-value bge_content bge-contents" hidden></div>';
            }
        }

        $this->bgeConfig['utility']['mainFieldId'] = $inputId;
        $this->bgeConfig['utility']['draftFieldId'] = $draftId;
        $this->bgeConfig['setting'] = Configure::read('Bge');

        $editorHtml .= '<script id="bge-config" type="application/json">';
        $editorHtml .= json_encode($this->bgeConfig);
        $editorHtml .= '</script>';

        // プレビューのモード（publish / draft）を記録する入力欄
        // BurgerEditor 3.6.0 から、BurgerEditor は作らないため、ここで出力する。値は bc_burger_editor.js が更新する
        // name を持たないため、フォームの送信対象にはならない
        // 1 つの画面に複数のエディタがあっても、id が重複しないよう、1 度だけ出力する
        if (!$this->previewModeOutput) {
            $editorHtml .= '<input type="hidden" id="ContentPreviewMode" value="publish">';
            $this->previewModeOutput = true;
        }

        $editorHtml .= '<div id="ValueArea" class="bge-view-value bge_content bge-contents"></div>';

        $editorHtml .= $this->getView()->cell('BcBurgerEditor.BurgerEditor', [
            $inputId,
            $draftId
        ])->render();

        // load読み込み
        ob_start();
        foreach($this->useType as $type) {
            $typeLoadPath = BurgerEditorUtil::getTypePath($type) . 'load.php';
            if (file_exists($typeLoadPath)) {
                include $typeLoadPath;
            }
        }
        $editorHtml .= ob_get_clean();

        $this->BcBaser->css([
            'admin/ckeditor/editor',
            'BcBurgerEditor.admin/burger_editor',
            // admin/burger_editor.css は npm パッケージからコピーされ上書きされるため、
            // baserCMS 側の調整は必ず後続のこのファイルに記述する
            'BcBurgerEditor.admin/bc_burger_editor'
        ], false);

        // JS は script ブロックへ追加せず、editor() を呼び出した位置にそのまま出力する（baserCMS 3 の頃からの挙動）
        $this->BcBaser->js([
            'vendor/ckeditor/ckeditor',
            'vendor/ckeditor/adapters/jquery',
            'BcBurgerEditor.admin/burger_editor',
            // burger_editor.js は npm パッケージからコピーされ上書きされるため、
            // baserCMS 側の組み込み（初期化・CSRF トークン・保存・プレビュー）は後続のこのファイルに記述する
            'BcBurgerEditor.admin/bc_burger_editor',
        ]);

        // ユーザ(サイト制作者)定義CSSの自動読込
        $cssList = [];
        $cssList[] = "BcBurgerEditor.bge_style_default";
        $cssList[] = self::getCSSList($this->getView()->getRequest());
        $this->BcBaser->css($cssList, false);
        return $editorHtml;
    }

    /**
     * 記事に埋め込まれた画像を表示する
     *
     * @param EntityInterface|array $post blogpost（エンティティ。互換性のため ['BlogPost' => ['detail' => ...]] の配列も可）
     * @param array $options option
     * @return    string    imgタグ
     */
    public function postImage($post, $options = [])
    {

        $imgUrl = $this->getPostImage($post, $options);

        if (empty($imgUrl)) {
            return null;
        }

        if (isset($options['number'])) {
            unset($options['number']);
        }


        echo $this->Html->image($imgUrl, $options);
    }

    /**
     * 記事に埋め込まれた画像のパスを取得する(ブログにのみ対応)
     *
     * @param EntityInterface|array $post blogpost（エンティティ。互換性のため ['BlogPost' => ['detail' => ...]] の配列も可）
     * @param array $options option
     * @return string filepath
     */
    public function getPostImage($post, $options = [])
    {

        if ($post instanceof EntityInterface) {
            $detail = $post->get('detail');
        } else {
            $detail = $post['BlogPost']['detail'] ?? null;
        }

        if (!is_string($detail) || $detail === '') {
            return null;
        }

        if (isset($options['number']) && !is_int($options['number'])) {
            return null;
        }

        $number = (isset($options['number']))? $options['number'] : 0;
        $images = [];

        // img 要素をまたがず、属性値内の > や src= に惑わされないように、引用符で囲まれた値を単位として読む
        preg_match_all(
            '/<img\b(?:[^>"\']|"[^"]*+"|\'[^\']*+\')*?(?<![\w-])src\s*=\s*(["\'])(.*?)\1/is',
            $detail,
            $images
        );

        if (!isset($images[2]) || count($images[2]) == 0) {
            return null;
        }

        if (isset($number) && !isset($images[2][$number])) {
            return null;
        }


        return $images[2][$number];

    }


    /**
     * 記事が所属するsiteIdから、どのテーマファイルがロードされているかを取得する
     *
     * @param ServerRequest|null $request 省略した場合は Router が保持するリクエスト。
     *  カスタムエントリーの編集画面は、紐付くコンテンツ（currentContent）をコントローラーのリクエストにのみ
     *  設定するため、View が持つリクエストを渡す必要がある
     * @return string theme
     */
    private static function getThemeByContent(?ServerRequest $request = null)
    {
        if(BcUtil::isAdminSystem()) {
            $request = $request ?? Router::getRequest();
            // 編集しているコンテンツのサイトのテーマを優先する（管理画面の currentSite はメインサイトのことがあるため）
            $theme = self::getThemeByEditingContent($request);
            if ($theme) return $theme;
            $site = $request->getAttribute('currentSite');
            if (!empty($site) && !empty($site->theme)) {
                return $site->theme;
            } else {
                return '';
            }
        }

        $request = $request ?? Router::getRequest();

        $controller = $request->getParam('controller');
        $action = $request->getParam('action');
        $pass = $request->getParam('pass');
        $content = $request->getAttribute('currentContent');

        if (!in_array($controller, ['Pages', 'BlogPosts'])) return '';
        if (!in_array($action, ['add', 'edit'])) return '';

        //固定ページの場合はsite_idを取得
        if ($controller == 'Pages' && empty($content)) {
            $Content = TableRegistry::getTableLocator()->get('BaserCore.Contents');
            $entityId = $pass[0];
            $conditions = ['entity_id' => $entityId, 'type' => 'Page'];
            $entity = $Content->find()->where($conditions)->first();
            $siteId = $entity->site_id;
        } else {
            //後々Pageの方でもCotent属性が得られるようになったらこちらの処理に自動で結合される
            $siteId = $content->site_id;
        }
        /** @var SitesTable $Sites */
        $Sites = TableRegistry::getTableLocator()->get('BaserCore.Sites');
        $entity = $Sites->get($siteId);

        if ($entity) {
            return $entity->theme;
        } else {
            return '';
        }
    }

    /**
     * 管理画面で編集しているコンテンツ（固定ページ・ブログ記事・カスタムエントリー）が所属するサイトのテーマを取得する
     *
     * @param ServerRequest|null $request
     * @return string 編集画面でない、またはサイトにテーマが無い場合は空文字
     */
    private static function getThemeByEditingContent(?ServerRequest $request): string
    {
        if (!$request) return '';
        $controller = $request->getParam('controller');
        $action = $request->getParam('action');
        $pass = $request->getParam('pass');
        if (empty($pass[0])) return '';
        if ($controller === 'Pages' && $action === 'edit') {
            $type = 'Page';
        } elseif ($controller === 'BlogPosts' && in_array($action, ['add', 'edit'], true)) {
            $type = 'BlogContent';
        } elseif ($controller === 'CustomEntries' && in_array($action, ['add', 'edit'], true)) {
            // カスタムエントリーは先頭の引数がカスタムテーブルの ID で、同じテーブルを複数のコンテンツが
            // 利用できるため、コントローラーが紐付けて設定した currentContent から取得する
            $type = null;
        } else {
            return '';
        }
        if ($type === null) {
            $content = $request->getAttribute('currentContent');
        } else {
            $content = TableRegistry::getTableLocator()->get('BaserCore.Contents')->find()
                ->select(['site_id'])
                ->where(['Contents.type' => $type, 'Contents.entity_id' => $pass[0]])
                ->first();
        }
        if (!$content || $content->site_id === null) return '';
        $site = TableRegistry::getTableLocator()->get('BaserCore.Sites')->find()
            ->where(['Sites.id' => $content->site_id])
            ->first();
        return $site && $site->theme ? (string)$site->theme : '';
    }

    /**
     * スタイルの読み込みを防止する
     * @return void
     */
    public function preventLoadingStyle()
    {
        $this->loadingStyle = false;
    }

    /**
     * スタイルを読み込むかどうか
     * @return false
     */
    public function shouldLoadStyle()
    {
        return $this->loadingStyle;
    }

    /**
     * ブロック選択パネルに表示するブロック名をエスケープする
     *
     * 全体を h() でエスケープしたあと、補足表示に使われる
     * 属性のない <small> <br> のみ元に戻す
     *
     * @param mixed $label
     * @return string
     */
    private function escapeBlockLabel($label): string
    {
        if (!is_scalar($label)) return '';
        $escaped = h((string)$label, false);
        return str_replace(
            ['&lt;small&gt;', '&lt;/small&gt;', '&lt;br&gt;', '&lt;br/&gt;', '&lt;br /&gt;'],
            ['<small>', '</small>', '<br>', '<br/>', '<br />'],
            $escaped
        );
    }

}
