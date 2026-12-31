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

namespace BcBurgerEditor\Service;

use BaserCore\Utility\BcFolder;
use BaserCore\Utility\BcUtil;
use BaserCore\Vendor\Imageresizer;
use BcBurgerEditor\Lib\BurgerEditorUtil;
use Cake\Core\Configure;
use Cake\Core\Plugin;
use Cake\Routing\Router;
use Cake\Utility\Hash;
use Psr\Http\Message\UploadedFileInterface;

class BurgerEditorService
{

    /**
     * 許可する画像の拡張子と、対応する画像形式
     */
    protected const IMAGE_TYPES = [
        'gif' => IMAGETYPE_GIF,
        'jpg' => IMAGETYPE_JPEG,
        'jpeg' => IMAGETYPE_JPEG,
        'jpe' => IMAGETYPE_JPEG,
        'jfif' => IMAGETYPE_JPEG,
        'png' => IMAGETYPE_PNG,
    ];

    protected $bgEditorBase;
    /**
     * 利用したタイプ
     *
     * @var array
     */
    protected $useAddonList = [];

    /**
     * 画像の保存先パス
     *
     * @var string
     */
    protected $imageFileBaseDir = '';

    /**
     * 画像の公開URL
     *
     * @var string
     */
    protected $imageFileBaseURL = '';

    /**
     * 画像以外のファイルの保存先パス
     *
     * @var string
     */
    protected $otherFileBaseDir = '';

    /**
     * 画像以外のファイルの公開URL
     *
     * @var string
     */
    protected $otherFileBaseURL = '';

    /**
     * 画像ファイルの最大ID
     *
     * @var int
     */
    protected $imageFileMaxId = 0;

    /**
     * 画像以外のファイルの最大ID
     *
     * @var int
     */
    protected $otherFileMaxId = 0;

    public function __construct(array $config = [])
    {
        $this->bgEditorBase = Plugin::path('BcBurgerEditor');
    }

    /**
     * 保存先のパスとURLを解決する
     *
     * 保存先フォルダが無い場合はプラグインの初期化処理で作成し、
     * Bge.fileShare が無効の場合はログインユーザ別のフォルダを用意する
     *
     * @return void
     */
    public function setupSavePath()
    {
        $this->imageFileBaseDir = realpath(WWW_ROOT) . DS . 'files' . DS . 'bgeditor' . DS . 'img' . DS;
        $this->otherFileBaseDir = realpath(WWW_ROOT) . DS . 'files' . DS . 'bgeditor' . DS . 'other' . DS;

        $baseUrl = Router::url('/');
        $this->imageFileBaseURL = $baseUrl . 'files/bgeditor/img/';
        $this->otherFileBaseURL = $baseUrl . 'files/bgeditor/other/';

        // フォルダがない場合はinit処理を実行する
        if (!file_exists($this->imageFileBaseDir) || !file_exists($this->otherFileBaseDir)) {
            /** @var \BcBurgerEditor\BcBurgerEditorPlugin $plugin */
            $plugin = Plugin::getCollection()->get('BcBurgerEditor');
            $plugin->init();
        }

        // 設定値により、ユーザ別にファイル場所を設置
        if (!Configure::read("Bge.fileShare")) {
            $user = BcUtil::loginUser();
            $userId = $user['id'];
            $this->imageFileBaseDir .= $userId . DS;
            $this->otherFileBaseDir .= $userId . DS;
            $this->imageFileBaseURL .= $userId . '/';
            $this->otherFileBaseURL .= $userId . '/';
            if (!file_exists($this->imageFileBaseDir)) {
                mkdir($this->imageFileBaseDir);
                chmod($this->imageFileBaseDir, 0777);
            }
            if (!file_exists($this->otherFileBaseDir)) {
                mkdir($this->otherFileBaseDir);
                chmod($this->otherFileBaseDir, 0777);
            }
        }
    }

    /**
     * 画像の保存先パスを取得する
     *
     * @return string
     */
    public function getImageFileBaseDir()
    {
        return $this->imageFileBaseDir;
    }

    /**
     * 画像の公開URLを取得する
     *
     * @return string
     */
    public function getImageFileBaseURL()
    {
        return $this->imageFileBaseURL;
    }

    /**
     * 画像以外のファイルの保存先パスを取得する
     *
     * @return string
     */
    public function getOtherFileBaseDir()
    {
        return $this->otherFileBaseDir;
    }

    /**
     * 画像以外のファイルの公開URLを取得する
     *
     * @return string
     */
    public function getOtherFileBaseURL()
    {
        return $this->otherFileBaseURL;
    }

    /**
     * 画像ファイルの一覧を取得する
     *
     * あわせて最大IDを更新する
     *
     * @return array
     */
    public function getImageList()
    {
        $dir = new BcFolder($this->imageFileBaseDir);
        $tmpList = [];
        $files = $dir->find();
        foreach($files as $file) {
            // ドットファイル（.DS_Store・.htaccess・画像の書き込み中の一時ファイル等）は対象外
            if (strpos($file, '.') === 0) continue;
            if (preg_match('/(__midium|__small|__org)\.[a-z0-9]+$/i', $file)) {
                continue;
            }

            $path = $dir->pwd();
            if (substr($path, -1) != DS) {
                $path = $path . DS;
            }
            $fileKey = filemtime($path . $file);
            if (preg_match('/^(\d+)__/', $file, $matches) && isset($matches[1])) {
                $fileKey = intval($matches[1]) * 100000 + 2000000000;
            }
            while(1) {
                if (!isset($tmpList[$fileKey])) break;
                $fileKey++;
            }
            $tmpList[$fileKey] = $path . $file;

            // ファイルID取得
            $fileId = self::getFileId($file);
            if ($this->imageFileMaxId < $fileId) $this->imageFileMaxId = $fileId;
        }
        krsort($tmpList);
        return array_values($tmpList);
    }

    /**
     * 画像以外のファイルの一覧を取得する
     *
     * あわせて最大IDを更新する
     *
     * @return array
     */
    public function getFileList()
    {
        $dir = new BcFolder($this->otherFileBaseDir);
        $tmpList = [];
        $files = $dir->find();
        foreach($files as $file) {
            if (in_array($file, ['.DS_Store', '.htaccess'], true)) continue;
            $path = $dir->pwd();
            if (substr($path, -1) != DS) {
                $path = $path . DS;
            }
            $fileKey = filemtime($path . $file);
            while(1) {
                if (!isset($tmpList[$fileKey])) break;
                $fileKey++;
            }
            $tmpList[$fileKey] = $path . $file;

            // ファイルID取得
            $fileId = self::getFileId($file);
            if ($this->otherFileMaxId < $fileId) $this->otherFileMaxId = $fileId;
        }
        krsort($tmpList);
        return array_values($tmpList);
    }

    /**
     * 画像ファイルの次のIDを採番する
     *
     * @return int
     */
    public function nextImageFileId()
    {
        return ++$this->imageFileMaxId;
    }

    /**
     * 画像以外のファイルの次のIDを採番する
     *
     * @return int
     */
    public function nextOtherFileId()
    {
        return ++$this->otherFileMaxId;
    }

    /**
     * ファイル名からIDを取得する
     *
     * @param string $fileName ファイル名
     * @return mixed (int|null)
     */
    protected static function getFileId($fileName)
    {
        preg_match("/^(\d+)__/", $fileName, $matches);
        if (isset($matches[1])) return $matches[1];
        return null;
    }

    /**
     * レスポンス用のファイルリストとページネーションを作成する
     *
     * @param array $fileList
     * @param int $targetPage
     * @param int $selectedFileId
     * @param int $pageNum
     * @return array 該当ページ分のファイルリスト(data)とページネーション情報(pagination)を含む
     */
    public static function getFileListWithPagination($fileList, $targetPage, $selectedFileId, $pageNum)
    {
        $startIndex = 0;
        $currentPage = 1;

        if(is_null($targetPage) && $selectedFileId){
            // 選択済み画像ページを表示（初期表示時限定）
            foreach($fileList as $key => $file){
                if($file['fileId'] === $selectedFileId){
                    $currentPage = intdiv((int)$key, $pageNum) + 1;
                    $startIndex = ($currentPage - 1) * $pageNum;
                }
            }
        }elseif($targetPage >= 1){
            // 指定ページを表示
            $startIndex = ($targetPage - 1) * $pageNum;
            if(count($fileList) <= $startIndex){
                // ページ数分の要素がない場合は先頭ページを表示
                $startIndex = 0;
                $currentPage = 1;
            }else{
                $currentPage = $targetPage;
            }
        }

        $pageList = array_slice($fileList, $startIndex, $pageNum);

        // 最大ページ数
        $imagePaginationMaxPage = intdiv(count($fileList)-1, $pageNum) + 1;

        return [
            'data' => $pageList,
            'pagination' => [
                'pageMaxNumber' => $imagePaginationMaxPage,
                'currentPageNumber' => $currentPage,
                'selectedFileId' => $selectedFileId,
            ],
        ];
    }

    /**
     * プラグインの基準パスを取得する
     *
     * @return string
     */
    public function getBasePath()
    {
        return $this->bgEditorBase;
    }

    /**
     * ブロックの基準パスを取得する
     *
     * @return string
     */
    public function getBlockPath()
    {
        return BurgerEditorUtil::getAddonPath()[0] . 'block' . DS;
    }

    /**
     * タイプの基準パスを取得する
     *
     * @return string
     */
    public function getTypePath()
    {
        return BurgerEditorUtil::getAddonPath()[0] . 'type' . DS;
    }

    /**
     * タイプの表示用テンプレートを出力する
     *
     * Addon を提供するプラグイン側のタイプも対象とするため、
     * パスの解決は BurgerEditorUtil に委譲する
     *
     * @param string $name タイプ名
     * @return void
     */
    public function element($name)
    {
        $this->addAddonList($name);
        $typePath = BurgerEditorUtil::getTypePath($name);
        if (!$typePath || !file_exists($typePath . 'value.php')) {
            return;
        }
        echo '<div class="value' . $name . '">';
        include $typePath . 'value.php';
        echo '</div>';
    }

    /**
     * 利用したタイプを記録する
     *
     * @param string $name タイプ名
     * @return void
     */
    protected function addAddonList($name)
    {
        if (!in_array($name, $this->useAddonList)) $this->useAddonList[] = $name;
    }

    /**
     * 利用したタイプの一覧を取得する
     *
     * @return array
     */
    public function getAddonList()
    {
        return $this->useAddonList;
    }

    /**
     * 画像をExif情報を元に正しい確度に回転する
     *
     * @param $file
     * @return bool
     */
    public function rotateImage($file)
    {
        if (!function_exists('exif_read_data')) {
            return false;
        }
        $exif = @exif_read_data($file); // exifが読めるか読み込むまでわからないため@ハンドリング
        if (empty($exif) || empty($exif['Orientation'])) {
            return true;
        }
        switch($exif['Orientation']) {
            case 3:
                $angle = 180;
                break;
            case 6:
                $angle = 270;
                break;
            case 8:
                $angle = 90;
                break;
            default:
                return true;
        }
        $imgInfo = getimagesize($file);
        $imageType = $imgInfo[2];
        // 元となる画像のオブジェクトを生成
        switch($imageType) {
            case IMAGETYPE_GIF:
                $srcImage = imagecreatefromgif($file);
                break;
            case IMAGETYPE_JPEG:
                $srcImage = imagecreatefromjpeg($file);
                break;
            case IMAGETYPE_PNG:
                $srcImage = imagecreatefrompng($file);
                break;
            default:
                return false;
        }
        $rotate = imagerotate($srcImage, $angle, 0);
        switch($imageType) {
            case IMAGETYPE_GIF:
                imagegif($rotate, $file);
                break;
            case IMAGETYPE_JPEG:
                imagejpeg($rotate, $file, 100);
                break;
            case IMAGETYPE_PNG:
                imagepng($rotate, $file);
                break;
            default:
                return false;
        }
        // GdImage はオブジェクトのため参照を外せば GC が解放する。
        // imagedestroy() は PHP 8.5 で非推奨。
        unset($srcImage, $rotate);
        return true;
    }

    /**
     * 画像を検索する
     *
     * 名前か番号の一部で探す。番号の降順で返す。
     *
     * @param string|null $searchWord 検索ワード（null の場合はすべて）
     * @return array 画像の情報の一覧。名前は HTML エスケープしていない
     */
    public function searchImages(?string $searchWord = null): array
    {
        $images = [];
        foreach($this->getImageList() as $path) {
            if (!file_exists($path)) continue;
            $image = $this->getImageInfo($path);
            if ($searchWord !== null
                && strpos($image['fileId'], $searchWord) === false
                && strpos($image['name'], $searchWord) === false
            ) {
                continue;
            }
            // 文字化けファイルがアップロードされた場合JSONが変換できないためUTF-8として読み込める文字に変換
            $image['name'] = mb_convert_encoding($image['name'], 'UTF-8', 'UTF-8');
            $images[] = $image;
        }
        // No(fileId)の降順に並べ替える
        return Hash::sort($images, '{n}.fileId', 'DESC');
    }

    /**
     * 画像の情報を取得する
     *
     * @param string $path 標準サイズの画像のパス
     * @return array
     */
    protected function getImageInfo(string $path): array
    {
        $file = BurgerEditorUtil::mb_basename($path);
        $fileId = (string)self::getFileId($file);
        $name = $file;
        $original = $thumb = 0;
        if ($fileId !== '') {
            $ext = BurgerEditorUtil::getExtension($file);
            $base = BurgerEditorUtil::getFileNameNoExtension($file);
            $name = BurgerEditorUtil::b64d(preg_replace('/^\d+__/', '', $base)) . '.' . $ext;
            if (file_exists($this->imageFileBaseDir . $base . '__org.' . $ext)) {
                $original = $this->imageFileBaseURL . $base . '__org.' . $ext;
            }
            if (file_exists($this->imageFileBaseDir . $base . '__small.' . $ext)) {
                $thumb = $this->imageFileBaseURL . $base . '__small.' . $ext;
            }
        }
        return [
            'file' => $file,
            'url' => $this->imageFileBaseURL . $file,
            'fileId' => $fileId,
            'name' => $name,
            'filetime' => date('Y/m/d H:i', filemtime($path)),
            'size' => filesize($path),
            'original' => $original,
            'thumb' => $thumb,
        ];
    }

    /**
     * アップロードされた画像を検査する
     *
     * @param \Psr\Http\Message\UploadedFileInterface $uploadedFile
     * @return string|null エラーメッセージ。問題がない場合は null
     */
    public function validateImage(UploadedFileInterface $uploadedFile): ?string
    {
        if ($uploadedFile->getError() === UPLOAD_ERR_PARTIAL) {
            return 'ファイルが正しくアップロードされませんでした';
        }
        $fileExt = strtolower((string)BurgerEditorUtil::getExtension((string)$uploadedFile->getClientFilename()));
        if (!isset(self::IMAGE_TYPES[$fileExt])) {
            return '画像形式のファイルをアップロードしてください';
        }
        // 拡張子だけでなくファイルの中身が画像であることを確認する。
        // GIF は再エンコードせずそのまま公開ディレクトリへ保存するため、
        // 中身が HTML 等のファイルを画像として配置できてしまう
        if ($uploadedFile->getError() === UPLOAD_ERR_OK && !$this->isValidImageContent($uploadedFile, $fileExt)) {
            return '画像形式のファイルをアップロードしてください';
        }
        if ($uploadedFile->getError() === UPLOAD_ERR_INI_SIZE) {
            return 'ファイル容量が大きすぎます';
        }
        // 画像データサイズ制限
        $maxSize = Configure::read('Bge.uploadImageDataSize') ?: 10485760;
        if ($uploadedFile->getSize() > $maxSize) {
            $viewSize = (($maxSize / 1024) / 1024) . 'MB';
            return "データサイズは{$viewSize}以下のファイルをアップロードしてください";
        }
        return null;
    }

    /**
     * アップロードされたファイルの中身が拡張子に対応する画像形式かどうかを判定する
     *
     * @param \Psr\Http\Message\UploadedFileInterface $uploadedFile
     * @param string $fileExt 拡張子（小文字）
     * @return bool
     */
    protected function isValidImageContent(UploadedFileInterface $uploadedFile, string $fileExt): bool
    {
        $path = $uploadedFile->getStream()->getMetadata('uri');
        if (!$path || !is_file($path)) return false;
        $info = @getimagesize($path);
        return $info && $info[2] === self::IMAGE_TYPES[$fileExt];
    }

    /**
     * 画像を3つのサイズで保存する
     *
     * 事前に validateImage() で検査しておくこと。保存に失敗した場合は、途中まで作ったファイルを残さない。
     *
     * @param \Psr\Http\Message\UploadedFileInterface $uploadedFile
     * @return array|false 保存したファイル名の一覧（元サイズ・サムネイル・標準サイズの順）。失敗した場合は false
     */
    public function saveImage(UploadedFileInterface $uploadedFile): array|false
    {
        $this->getImageList(); // 最大IDを更新する
        $filename = (string)$uploadedFile->getClientFilename();
        $ext = BurgerEditorUtil::getExtension($filename);
        $base = $this->nextImageFileId() . '__' . BurgerEditorUtil::b64e(BurgerEditorUtil::getFileNameNoExtension($filename));

        // 公開ディレクトリには置かず、TMP の一時ファイルを読み込み元にする。
        // 読み込み元と保存先を同じパスにすると、保存に失敗したときに元画像が失われる
        $tmpFile = tempnam(TMP, 'bge');
        if ($tmpFile === false) return false;
        try {
            $uploadedFile->moveTo($tmpFile);
            $this->rotateImage($tmpFile);

            $size = (array)Configure::read('Bge.uploadImageSize') + [
                'imgSizeWidthMax' => 1920,
                'imgSizeWidthSmall' => 640,
                'imgSizeWidthDefault' => 1000,
            ];
            $targets = [
                $base . '__org.' . $ext => $size['imgSizeWidthMax'],
                $base . '__small.' . $ext => $size['imgSizeWidthSmall'],
                $base . '.' . $ext => $size['imgSizeWidthDefault'],
            ];
            // リサイズ除外拡張子判定
            $noResize = in_array(strtolower($ext), (array)Configure::read('Bge.noResizeExtension'));
            $imageResizer = new Imageresizer();
            $createdFiles = [];
            foreach($targets as $target => $width) {
                // 書きかけのファイルが残ることがあるため、保存の成否が決まる前に記録する
                $createdFiles[] = $target;
                $path = $this->imageFileBaseDir . $target;
                if ($noResize) {
                    // リサイズせずコピー
                    $saved = copy($tmpFile, $path);
                    // リサイズする場合（Imageresizer）と同じく、設定された権限を適用する
                    if ($saved) chmod($path, BcFolder::getFilePermission());
                } else {
                    // $width を超える場合は $width にリサイズ
                    $saved = $imageResizer->resize($tmpFile, $path, $width, null, false, (array)Configure::read('Bge.uploadImageQuality'));
                }
                if (!$saved) {
                    foreach($createdFiles as $createdFile) {
                        @unlink($this->imageFileBaseDir . $createdFile);
                    }
                    return false;
                }
            }
            return $createdFiles;
        } finally {
            // 一時ファイルは常に削除する。Windows では開いたままのハンドルがあると削除に失敗することがあるが、
            // 公開ディレクトリの外（TMP）にあるため、公開されることはない
            unset($imageResizer);
            @unlink($tmpFile);
        }
    }

    /**
     * 画像を、サイズ別に生成したファイルとあわせて削除する
     *
     * @param string $file 標準サイズの画像のファイル名
     * @return bool
     */
    public function deleteImage(string $file): bool
    {
        $file = BurgerEditorUtil::mb_basename($file);
        if (!is_file($this->imageFileBaseDir . $file)) return false;
        $result = unlink($this->imageFileBaseDir . $file);

        // サイズ別に生成したファイルがあれば削除
        $base = BurgerEditorUtil::getFileNameNoExtension($file);
        $ext = BurgerEditorUtil::getExtension($file);
        foreach(['__org.', '__small.'] as $suffix) {
            $path = $this->imageFileBaseDir . $base . $suffix . $ext;
            if (file_exists($path)) unlink($path);
        }
        return $result;
    }

}
