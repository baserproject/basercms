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
namespace BaserCore\View\Helper;

use Cake\Datasource\EntityInterface;
use Cake\Event\Event;
use Cake\ORM\Table;
use Cake\Utility\Hash;
use Cake\Utility\Inflector;
use Cake\View\Helper;
use Cake\ORM\TableRegistry;
use BaserCore\Utility\BcUtil;
use BaserCore\Annotation\NoTodo;
use BaserCore\Error\BcException;
use BaserCore\Annotation\Checked;
use BaserCore\Annotation\UnitTest;
use BaserCore\Utility\BcContainerTrait;
use BaserCore\Event\BcEventDispatcherTrait;
use BaserCore\Service\SiteConfigsServiceInterface;
use Cake\View\Helper\HtmlHelper;
use Laminas\Diactoros\UploadedFile;
use Throwable;

/**
 * アップロードヘルパー
 *
 * @property HtmlHelper $Html
 * @property SiteConfigsServiceInterface $siteConfigService
 */
#[\AllowDynamicProperties]
class BcUploadHelper  extends Helper
{
    /**
     * Trait
     */
    use BcEventDispatcherTrait;
    use BcContainerTrait;

    /**
     * ヘルパ
     *
     * @var array
     */
    public array $helpers = ['Html', 'BaserCore.BcAdminForm'];

    /**
     * BcUploadHelperで使用するテーブル
     * initFieldにて設定
     *
     * @var Table
     */
    private $table;

    /**
     * initialize
     *
     * @param  array $config
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        if(!BcUtil::isInstalled()) return;
        $this->siteConfigService = $this->getService(SiteConfigsServiceInterface::class);
    }

    /**
     * Before Render
     * @param Event $event
     * @param string $viewFile
     * @checked
     * @noTodo
     */
    public function beforeRender(Event $event, $viewFile)
    {
        try {
            $this->table = TableRegistry::getTableLocator()->get($this->_View->getPlugin() . '.' . $this->_View->getName());
        } catch (Throwable $e) {}
    }

    /**
     * ファイルへのリンクを取得する
     *
     * 画像の場合は画像タグ、その他の場合はダウンロード用のリンクを figure タグで囲んで返す
     *
     * @param string $fieldName フィールド名
     * @param EntityInterface $entity ファイル名を保持しているエンティティ
     * @param array $options オプション（初期値 : []）
     *  - `imgsize` : 画像サイズ（初期値 : medium）
     *  - `rel` : A タグの rel 属性（初期値 : ''）
     *  - `title` : A タグの title 属性（初期値 : ''）
     *  - `link` : 大きいサイズの画像へのリンク有無（初期値 : true）。画像以外で配列を指定した場合は、リンクの属性となる
     *  - `force` : ファイルの存在有無に関わらず強制的に画像タグを表示するかどうか（初期値 : false）
     *  - `width` / `height` : 画像の横幅と高さ（初期値 : ''）
     *  - `figure` / `img` / `figcaption` : 各タグの属性
     *  - `table` : BcUpload ビヘイビアを設定しているテーブル名（初期値 : setTable() で設定したテーブル）
     *  - `value` : ファイル名を直接指定する場合に指定
     * @return string|false ファイルへのリンク。値がファイル名でない場合は false
     * @throws BcException エンティティを指定していない場合
     * @checked
     * @noTodo
     * @unitTest
     */
    public function fileLink($fieldName, $entity, $options = [])
    {
        if(!($entity instanceof EntityInterface)) {
            throw new BcException(__d('baser_core', '第２引数に EntityInterface を指定してください。'));
        }
        $options = array_merge([
            'imgsize' => 'medium', // 画像サイズ
            'rel' => '', // rel属性
            'title' => '', // タイトル属性
            'link' => true, // 大きいサイズの画像へのリンク有無
            'force' => false,
            'width' => '', // 横幅
            'height' => '', // 高さ
            'figure' => null,
            'img' => ['class' => ''],
            'figcaption' => null,
            'table' => null
        ], $options);

        $this->initField($options);
        unset($options['table']);

        $tmp = false;

        try {
            $settings = $this->getBcUploadSetting();
        } catch (BcException $e) {
            throw $e;
        }

        // EVENT BcUpload.beforeFileLInk
        $event = $this->dispatchLayerEvent('beforeFileLink', [
            'formId' => $this->__id,
            'settings' => $settings,
            'fieldName' => $fieldName,
            'options' => $options
        ], ['class' => 'BcUpload', 'plugin' => '']);
        if ($event !== false) {
            $options = ($event->getResult() === null || $event->getResult() === true)? $event->getData('options') : $event->getResult();
            $settings = $event->getData('settings');
        }

        $this->setBcUploadSetting($settings);

        $basePath = '/files/' . str_replace(DS, '/', $settings['saveDir']) . '/';

        // tmp画像優先表示ロジック: fieldName変更前に_tmp値をチェック（セッションキー命名・変換は現状維持）
        $originalFieldName = $fieldName;
        $sessionKey = Hash::get($entity, $fieldName . '_tmp');

        // ネストフィールドの場合（例：seo_meta.og_image）、短いフィールド名でも試す
        $shortFieldName = $fieldName;
        if (strpos($fieldName, '.') !== false) {
            [, $shortFieldName] = explode('.', $fieldName);
            if (!$sessionKey) {
                $sessionKey = Hash::get($entity, $shortFieldName . '_tmp');
            }
        }

        if (empty($options['value'])) {
            $value = Hash::get($entity, $fieldName);
            if (!$value && strpos($fieldName, '.') !== false) {
                [, $fieldName] = explode('.', $fieldName);
                $value = Hash::get($entity, $fieldName);
                // fieldNameが変更された場合も_tmp値を再チェック
                if (!$sessionKey) {
                    $sessionKey = Hash::get($entity, $fieldName . '_tmp');
                }
            }
        } else {
            $value = $options['value'];
        }

        // セッションに一時ファイルがある場合は優先表示
        if ($sessionKey) {
            $tmp = true;
            $value = str_replace('/', '_', $sessionKey);
            $basePath = '/baser-core/uploads/tmp/';
        }

        if (is_array($value) || $value instanceof UploadedFile) {
            return false;
        }

        /* ファイルのパスを取得 */
        /* 画像の場合はサイズを指定する */
        if (isset($settings['saveDir'])) {
            if ($value && !is_array($value)) {
                $settingField = $fieldName;
                if(strpos($fieldName, '.') !== false) {
                    $fieldArray = explode('.', $fieldName);
                    $settingField = $fieldArray[count($fieldArray) - 1];
                }
                $uploadSettings = $settings['fields'][$settingField];
                $ext = BcUtil::decodeContent('', $value);
                $figureOptions = $figcaptionOptions = [];
                if (!empty($options['figcaption'])) {
                    $figcaptionOptions = $options['figcaption'];
                }
                if (!empty($options['figure'])) {
                    $figureOptions = $options['figure'];
                }
                if (!empty($figcaptionOptions['class'])) {
                    $figcaptionOptions['class'] .= ' file-name';
                } else {
                    $figcaptionOptions['class'] = 'file-name';
                }
                $imgExts = [];
                if ($this->table->hasBehavior('BcUpload')) {
                    $behavior = $this->table->getBehavior('BcUpload');
                    $alias = $this->table->getAlias();
                    if (isset($behavior->BcFileUploader[$alias])) {
                        $imgExts = $behavior->BcFileUploader[$alias]->imgExts;
                    }
                }
                if ($uploadSettings['type'] == 'image' || in_array($ext, $imgExts)) {
                    $imgOptions = array_merge([
                        'imgsize' => $options['imgsize'],
                        'rel' => $options['rel'],
                        'title' => $options['title'],
                        'link' => $options['link'],
                        'force' => $options['force'],
                        'width' => $options['width'], // 横幅
                        'height' => $options['height'] // 高さ
                    ], $options['img']);
                    if ($tmp) {
                        $imgOptions['tmp'] = true;
                    }
                    $out = $this->Html->tag('figure', $this->uploadImage($originalFieldName, $entity, $imgOptions) . '<br>' . $this->Html->tag('figcaption', h(BcUtil::mbBasename($value)), $figcaptionOptions), $figureOptions);
                } else {
                    $filePath = $basePath . $value;
                    $linkOptions = ['target' => '_blank'];
                    if (is_array($options['link'])) {
                        $linkOptions = array_merge($linkOptions, $options['link']);
                    }
                    $out = $this->Html->tag('figure', $this->Html->link(__d('baser_core', 'ダウンロード') . ' ≫', $filePath, $linkOptions) . '<br>' . $this->Html->tag('figcaption', h(BcUtil::mbBasename($value)), $figcaptionOptions), $figureOptions);
                }
            } else {
                $out = $value;
            }
        } else {
            $out = false;
        }

        // EVENT BcUpload.afterFileLink
        $event = $this->dispatchLayerEvent('afterFileLink', [
            'data' => $this->getView()->getRequest()->getData(),
            'fieldName' => $fieldName,
            'out' => $out
        ], ['class' => 'BcUpload', 'plugin' => '']);
        if ($event !== false) {
            $out = ($event->getResult() === null || $event->getResult() === true)? $event->getData('out') : $event->getResult();
        }

        return $out;
    }

    /**
     * アップロードした画像のタグをリンク付きで取得する
     *
     * Uploadビヘイビアの設定による
     * 上から順に大きい画像を並べている事が前提で
     * 指定したサイズ内で最大の画像を出力
     * リンク先は存在する最大の画像へのリンクとなる
     * 事前に setTable() でテーブルを設定するか、`table` オプションを指定する
     *
     * @param string $fieldName フィールド名
     * @param EntityInterface $entity ファイル名を保持しているエンティティ
     * @param array $options オプション（初期値 : []）
     *  - `imgsize` : 画像サイズ。default で元のサイズ（初期値 : medium）
     *  - `link` : 大きいサイズの画像へのリンク有無（初期値 : true）
     *  - `alt` : alt属性（初期値 : ''）
     *  - `width` / `height` : 横幅と高さ（初期値 : ''）
     *  - `class` : 画像タグの class 属性（初期値 : ''）
     *  - `noimage` : 画像が存在しない場合に表示する画像（初期値 : ''）
     *  - `output` : 出力形式。url でURL、tag で画像タグだけを返す。未指定の場合は `link` に従う（初期値 : ''）
     *  - `table` : BcUpload ビヘイビアを設定しているテーブル名（初期値 : setTable() で設定したテーブル）
     *  - `mobile` : モバイルの画像を表示する場合に true を指定（初期値 : false）
     *  - `tmp` : 一時保存データの場合に true を指定（初期値 : false）
     *  - `force` : 画像が存在しない場合でも強制的に出力する場合に true を指定（初期値 : false）
     *  - `limited` : 公開制限フォルダを利用する場合にフォルダ名を設定する（初期値 : false）
     * @return string 画像のHTML、またはURL。画像が設定されていない場合は空文字
     * @throws BcException エンティティを指定していない場合
     * @checked
     * @unitTest
     * @noTodo
     */
    public function uploadImage($fieldName, $entity, $options = [])
    {
        if(!($entity instanceof EntityInterface)) throw new BcException(__d('baser_core', '第２引数に EntityInterface を指定してください。'));
        $options = array_merge([
            'imgsize' => 'medium', // 画像サイズ
            'escape' => false, // エスケープ
            'mobile' => false, // モバイル
            'alt' => '', // alt属性
            'width' => '', // 横幅
            'height' => '', // 高さ
            'noimage' => '', // 画像がなかった場合に表示する画像
            'tmp' => false,
            'force' => false,
            'output' => '', // 出力タイプ tag ,url を指定、未指定(or false)の場合は、tagで出力(互換性のため)
            'limited' => false,  // 公開制限フォルダを利用する場合にフォルダ名を設定する
            'link' => true, // 大きいサイズの画像へのリンク有無
            'img' => null,
            'class' => ''
        ], $options);

        $this->initField($options);
        unset($options['table']);

        try {
            $settings = $this->getBcUploadSetting();
        } catch (BcException $e) {
            throw $e;
        }

        $fileName = Hash::get($entity, $fieldName);
        // ドット記法（例: seo_meta.og_image）の場合、エンティティがネスト先そのものであれば
        // 短いフィールド名（最後のセグメント）でフォールバック取得
        if (!$fileName && strpos($fieldName, '.') !== false) {
            $parts = explode('.', $fieldName);
            $fileName = Hash::get($entity, end($parts));
        }

        // EVENT BcUpload.beforeUploadImage
        $event = $this->dispatchLayerEvent('beforeUploadImage', [
            'formId' => $this->__id,
            'settings' => $settings,
            'fieldName' => $fieldName,
            'options' => $options
        ], ['class' => 'BcUpload', 'plugin' => '']);
        if ($event !== false) {
            $options = ($event->getResult() === null || $event->getResult() === true)? $event->getData('options') : $event->getResult();
            $settings = $event->getData('settings');
        }

        $this->setBcUploadSetting($settings);

        $imgOptions = [
            'alt' => $options['alt'],
            'width' => $options['width'],
            'height' => $options['height'],
            'class' => $options['class']
        ];
        if (empty($imgOptions['class'])) {
            unset($imgOptions['class']);
        }
        if ($imgOptions['width'] === '') {
            unset($imgOptions['width']);
        }
        if ($imgOptions['height'] === '') {
            unset($imgOptions['height']);
        }
        $linkOptions = [
            'rel' => 'colorbox',
            'escape' => $options['escape']
        ];
        if (!empty($options['link']) && is_array($options['link'])) {
            $linkOptions = array_merge($linkOptions, $options['link']);
        }
        if (empty($linkOptions['class'])) {
            unset($linkOptions['class']);
        }

        // tmp画像優先表示ロジック（セッションキー命名・変換は現状維持）
        if($entity) {
            $sessionKey = Hash::get($entity, $fieldName . '_tmp');
            // ドット記法の場合は短いフィールド名でも試みる
            if (!$sessionKey && strpos($fieldName, '.') !== false) {
                $parts = explode('.', $fieldName);
                $sessionKey = Hash::get($entity, end($parts) . '_tmp');
            }
            if ($sessionKey) {
                $fileName = $sessionKey;
                $options['tmp'] = true;
            }
        }

        if ($options['noimage']) {
            if (!$fileName) {
                $fileName = $options['noimage'];
            }
        } else {
            if (!$fileName) {
                return '';
            }
        }

        $fileUrl = $this->getBasePath($settings);;
        $fileUrlInTheme = $this->getBasePath($settings, true);
        $saveDir = $this->table->getSaveDir(false, $options['limited']);
        $saveDirInTheme = $this->table->getSaveDir(true, $options['limited']) ?? '';

        $settingField = $fieldName;
        if(strpos($fieldName, '.') !== false) {
            $fieldArray = explode('.', $fieldName);
            $settingField = $fieldArray[count($fieldArray) - 1];
        }
        if (isset($settings['fields'][$settingField]['imagecopy'])) {
            $copySettings = $settings['fields'][$settingField]['imagecopy'];
        } else {
            $copySettings = "";
        }

        if (!$options['imgsize']) {
            $options['imgsize'] = 'default';
        }
        if ($options['tmp']) {
            $fileUrl = '/baser-core/uploads/tmp/';
            $maxSizeUrl = $fileUrl . str_replace('/', '_', $fileName);
            if ($options['imgsize'] && $options['imgsize'] !== 'default') {
                $fileUrl .= $options['imgsize'] . '/';
            }
        }

        if ($fileName == $options['noimage']) {
            $mostSizeUrl = $fileName;
        } elseif ($options['tmp']) {
            $mostSizeUrl = $fileUrl . str_replace('/', '_', $fileName);
        } else {
            $check = false;
            $inTheme = false;
            $maxSizeExists = false;
            $mostSizeExists = false;

            if ($copySettings && ($options['imgsize'] != 'default')) {

                foreach($copySettings as $key => $copySetting) {

                    if ($key == $options['imgsize']) {
                        $check = true;
                    }

                    if (isset($copySetting['mobile'])) {
                        if ($copySetting['mobile'] != $options['mobile']) {
                            continue;
                        }
                    } else {
                        if ($options['mobile'] != preg_match('/^mobile_/', $key)) {
                            continue;
                        }
                    }

                    $imgPrefix = '';
                    $imgSuffix = '';

                    if (isset($copySetting['suffix'])) {
                        $imgSuffix = $copySetting['suffix'];
                    }
                    if (isset($copySetting['prefix'])) {
                        $imgPrefix = $copySetting['prefix'];
                    }

                    $pathinfo = pathinfo($fileName);
                    $ext = $pathinfo['extension'];
                    $basename = basename($fileName, '.' . $ext);

                    $subdir = str_replace($basename . '.' . $ext, '', $fileName);
                    $file = str_replace('/', DS, $subdir) . $imgPrefix . $basename . $imgSuffix . '.' . $ext;

                    $fileExists = false;
                    $filePath = null;
                    if (file_exists($saveDir . $file)) {
                        $fileExists = true;
                        $filePath = $saveDir . $file;
					} elseif (file_exists($saveDirInTheme . $file)) {
						$fileExists = true;
						$fileUrl = $fileUrlInTheme;
                        $inTheme = true;
                        $filePath = $saveDirInTheme . $file;
					}

                    if ($fileExists || $options['force']) {
                        if ($check && !$mostSizeExists) {
                            $mostSizeUrl = $fileUrl . $this->encodeFileNameForUrl($subdir . $imgPrefix . $basename . $imgSuffix . '.' . $ext);
                            $mostSizePath = $filePath;
                            $mostSizeExists = true;
                        } elseif (!$mostSizeExists && !$maxSizeExists) {
                            $maxSizeUrl = $fileUrl . $this->encodeFileNameForUrl($subdir . $imgPrefix . $basename . $imgSuffix . '.' . $ext);
                            $maxSizePath = $filePath;
                            $maxSizeExists = true;
                        }
                    }
                }
            }

            // 元の画像の保存先（URL がテーマのファイルを指していればテーマ側）
            $originalPath = ($inTheme? $saveDirInTheme : $saveDir) . str_replace('/', DS, $fileName);
            if (!isset($mostSizeUrl)) {
                $mostSizeUrl = $fileUrl . $this->encodeFileNameForUrl($fileName);
                $mostSizePath = $originalPath;
            }
            if (!isset($maxSizeUrl)) {
                $maxSizeUrl = $fileUrl . $this->encodeFileNameForUrl($fileName);
                $maxSizePath = $originalPath;
            }

            // 画像を差し替えたときだけ URL が変わるよう、乱数ではなくファイルの更新日時を付ける
            // サイトの Asset.timestamp の設定に関係なく付ける（差し替えた画像が古いまま表示されないように）
            // 更新日時は URL からではなく、保存先の実際のパスから取る（URL をデコードして webroot の外を探らせないため）
            // ファイル名に .. を含むときは、保存先の外を指しうるので付けない
            if (!preg_match('#(^|[/\\\\])\.\.([/\\\\]|$)#', $fileName)) {
                $mostSizeUrl = $this->addFileTimestamp($mostSizeUrl, $mostSizePath ?? null);
                $maxSizeUrl = $this->addFileTimestamp($maxSizeUrl, $maxSizePath ?? null);
            }
        }

        $output = $options['output'];
        $link = $options['link'];
        $noimage = $options['noimage'];
        unset($options['imgsize']);
        unset($options['link']);
        unset($options['escape']);
        unset($options['mobile']);
        unset($options['alt']);
        unset($options['width']);
        unset($options['height']);
        unset($options['noimage']);
        unset($options['tmp']);
        unset($options['force']);
        unset($options['output']);
        unset($options['class']);

        switch($output) {
            case 'url' :
                $out = $mostSizeUrl;
                break;
            case 'tag' :
                $out = $this->Html->image($mostSizeUrl, array_merge($options, $imgOptions));
                break;
            default :
                if ($link && !($noimage == $fileName)) {
                    // 画像タグ（タイトル部分）のみ非エスケープとし、href と属性はエスケープする。
                    // escape=false だと保存されたファイル名に含まれる記号で href 属性から脱出できる（格納型 XSS）
                    $linkOptions['escape'] = true;
                    $linkOptions['escapeTitle'] = false;
                    $out = $this->Html->link($this->Html->image($mostSizeUrl, $imgOptions), $maxSizeUrl, array_merge($options, $linkOptions));
                } else {
                    $out = $this->Html->image($mostSizeUrl, array_merge($options, $imgOptions));
                }
        }

        // EVENT BcUpload.afterUploadImage
        $event = $this->dispatchLayerEvent('afterUploadImage', [
            'data' => $this->getView()->getRequest()->getData(),
            'fieldName' => $fieldName,
            'out' => $out
        ], ['class' => 'BcUpload', 'plugin' => '']);
        if ($event !== false) {
            $out = ($event->getResult() === null || $event->getResult() === true)? $event->getData('out') : $event->getResult();
        }
        return $out;
    }

    /**
     * ファイル名を URL に使える形にする
     *
     * ファイル名に含まれる % を %25 にして、%2e%2e%2f のような符号化された文字列が
     * ブラウザやサーバで別の文字（../ など）として解釈されないようにする
     *
     * @param string $fileName
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    protected function encodeFileNameForUrl(string $fileName): string
    {
        return str_replace('%', '%25', $fileName);
    }

    /**
     * URL にファイルの更新日時を付ける
     *
     * 更新日時は、保存先の実際のパスから取る（URL をデコードしてパスを組み立てることはしない）
     * ファイルが無いときは付けない
     *
     * @param string $url
     * @param string|null $path 保存先の実際のパス
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    protected function addFileTimestamp(string $url, ?string $path): string
    {
        if (!$path || !is_file($path)) {
            return $url;
        }
        $time = filemtime($path);
        if ($time === false) {
            return $url;
        }
        return $url . '?' . $time;
    }

	/**
	 * アップロード先のベースパスを取得
	 *
	 * @param array $settings BcUpload ビヘイビアの設定。`saveDir` を参照する
	 * @param bool $isTheme テーマ内の初期データのパスとするかどうか（初期値 : false）
	 * @return string パス
	 * @checked
	 * @noTodo
	 * @unitTest
	 */
	public function getBasePath($settings, $isTheme = false)
	{
        $theme = BcUtil::getCurrentTheme();
		if (!$isTheme || !$theme) {
			return '/files/' . str_replace(DS, '/', $settings['saveDir']) . '/';
		} else {
		    $themePath = Inflector::underscore($theme);
			return '/' . $themePath . '/files/' . str_replace(DS, '/', $settings['saveDir']) . '/';
		}
	}

    /**
     * アップロードの設定を取得する
     *
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    protected function getBcUploadSetting()
    {
        return $this->table->getSettings();
    }

    /**
     * setBcUploadSetting
     *
     * @param  mixed $settings
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    protected function setBcUploadSetting($settings)
    {
        $this->table->setSettings($settings);
    }

    /**
     * initField
     *
     * @param  string $fieldName
     * @checked
     * @noTodo
     * @unitTest
     */
    protected function initField($options = [])
    {
        if(!empty($options['table'])) {
            $this->table = TableRegistry::getTableLocator()->get($options['table']);
        }
        if (is_null($this->table)) {
            throw new BcException(__d('baser_core', 'BcUploadHelper を利用するには、$this->BcUpload->setTable() か、 $this->BcUpload->fileLink() または、$this->BcUpload->uploadImage() の第３引数の `table` キーでテーブル名を指定してください。'));
        }
        if (!$this->table->hasBehavior('BcUpload')) {
            throw new BcException(__d('baser_core', 'BcUploadHelper を利用するには、テーブル {0} で BcUploadBehavior の利用設定が必要です。
            テーブルを変更するには、$options[\'table\'] でテーブル名を指定してください。', get_class($this->table)));
        }
    }

    /**
     * アップロード画像を扱うテーブルを設定する
     *
     * uploadImage() や fileLink() の前に呼び出す。
     * テンプレートでは、$this->BcBaser->setTableToUpload() でも呼び出せる。
     *
     * @param string $tableName テーブル名（例：BcBlog.BlogPosts）
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function setTable(string $tableName)
    {
        $this->table = TableRegistry::getTableLocator()->get($tableName);
    }

}
