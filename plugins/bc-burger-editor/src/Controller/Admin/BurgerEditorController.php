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

namespace BcBurgerEditor\Controller\Admin;

use BaserCore\Controller\Admin\BcAdminAppController;
use BaserCore\Utility\BcUtil;
use BcBurgerEditor\Lib\BurgerEditorUtil;
use BcBurgerEditor\Service\BurgerEditorService;
use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Routing\Router;
use Cake\Utility\Hash;

/**
 * BurgerEditorController
 */
class BurgerEditorController extends BcAdminAppController
{

    public $isUse = false;

    protected $fileDataMaxSize = 10485760; // アップロード可能なファイルの最大サイズ10MB

    protected $fileListPerPage  = 10; // ファイルリストの1ページあたりの表示件数
    protected $imageListPerPage = 10; // 画像リストの1ページあたりの表示件数

    /**
     * BurgerEditorService
     *
     * @var BurgerEditorService
     */
    protected $BurgerEditorService;

    /**
     * Constructor
     *
     * @param $request
     * @param $response
     */
    public function __construct($request = null, $response = null)
    {
        parent::__construct($request, $response);
        // データサイズ
        if (Configure::read('Bge.uploadFileDataSize')) {
            $this->fileDataMaxSize = Configure::read('Bge.uploadFileDataSize');
        }

        // 1ページあたりの表示件数（ファイルリスト・画像リスト）
        if (Configure::read('Bge.fileListPerPage')) {
            $configFileListPerPage = Configure::read('Bge.fileListPerPage');
            if(is_numeric($configFileListPerPage) && intval($configFileListPerPage) > 0){
                $this->fileListPerPage  = intval($configFileListPerPage);
            }
        }
        if (Configure::read('Bge.imageListPerPage')) {
            $configImageListPerPage = Configure::read('Bge.imageListPerPage');
            if(is_numeric($configImageListPerPage) && intval($configImageListPerPage) > 0){
                $this->imageListPerPage  = intval($configImageListPerPage);
            }
        }

        $this->BurgerEditorService = new BurgerEditorService();
    }

    /**
     * before filter
     *
     * @param EventInterface $event
     * @return \Cake\Http\Response|void|null
     */
    public function beforeFilter(EventInterface $event)
    {
        $this->FormProtection->setConfig('validate', false);
        $result = parent::beforeFilter($event);
        $this->BurgerEditorService->setupSavePath();
        $this->set("addonDir", BurgerEditorUtil::getAddonPath());
        return $result;
    }

    /**
     * アップロード画像一覧取得
     *
     * @return \Cake\Http\Response
     */
    public function img_list()
    {
        $query = $this->getRequest()->getQueryParams();
        $searchWord = empty($query['word'])? null : $query['word']; // 検索ワード
        $targetPage = empty($query['page'])? null : $query['page']; // ページ番号
        $selectedFilePath = empty($query['selected'])? null : $query['selected']; // 選択済みファイルパス
        $pageList = $this->getFormatedImageList($searchWord, $targetPage, $selectedFilePath, $this->imageListPerPage);
        $result = ['error' => false, 'data' => $pageList['data'], 'pagination' => $pageList['pagination']];
        return $this->getResponse()
            ->withType('application/json')
            ->withCharset('UTF-8')
            ->withStringBody(json_encode($result));
    }

    /**
     * 画像ファイルアップロード
     *
     * @return \Cake\Http\Response
     */
    public function img_upload()
    {
        BurgerEditorUtil::ensureUploadDirProtection();
        $savePath = $this->BurgerEditorService->getImageFileBaseDir();

        $uploadedFiles = $this->getRequest()->getUploadedFiles();

        $hasError = false;
        if (!$uploadedFiles) $hasError = 'ファイルがアップロードされていません';
        if (!is_writeable($savePath)) $hasError = 'アップロードフォルダに書き込めません';
        foreach($uploadedFiles as $name => $uploadedFile) {
            if (!$name) {
                $hasError = 'アップロードに失敗しました';
            } else {
                $hasError = $this->BurgerEditorService->validateImage($uploadedFile) ?? $hasError;
            }

            if ($hasError) break;
        }

        // 何かしらエラー
        if ($hasError) {
            $result = ['error' => $hasError, 'data' => $hasError];
        } else {

            // 保存
            $uploaddir = $savePath;

            $saveFiles = [];
            foreach($uploadedFiles as $uploadedFile) {
                $createdFiles = $this->BurgerEditorService->saveImage($uploadedFile);
                if (!$createdFiles) {
                    $hasError = '画像の保存に失敗しました';
                    break;
                }
                $saveFiles = array_merge($saveFiles, $createdFiles);
            }

            /*** BurgerEditor.afterImageSave ***/
            // 保存できたファイルがある場合のみ発火する（途中で失敗した場合も、それまでに保存できた分は残る）
            if ($saveFiles) {
                $this->dispatchEvent('afterImageSave', [
                    'data' => [
                        'files' => $saveFiles,
                        'uploaddir' => $uploaddir,
                    ],
                ]);
            }

            if ($hasError) {
                $result = ['error' => $hasError, 'data' => $hasError];
            } else {
                // ファイル読み直し
                $fileList = $this->getFormatedImageList(null, null, null, $this->imageListPerPage);

                // アップロード後はアップロードされたファイルを選択済みとする(先頭は画像無しなので1を指定)
                if(isset($fileList['data'][1])){
                    $fileList['pagination']['selectedFileId'] = $fileList['data'][1]['fileId'];
                }

                $result = ['error' => $hasError, 'data' => $fileList['data'], 'pagination' => $fileList['pagination']];
            }
        }

        return $this->getResponse()
            ->withType('application/json')
            ->withCharset('UTF-8')
            ->withStringBody(json_encode($result));

    }

    /**
     * アップロードファイル削除
     *
     * @return \Cake\Http\Response
     */
    public function img_delete()
    {
        $res = $this->BurgerEditorService->deleteImage((string)$this->request->getData('file'));
        return $this->getResponse()->withStringBody((string)intval($res));
    }

    /**
     * アップロードファイル一覧取得
     *
     * @return \Cake\Http\Response
     */
    public function file_list()
    {
        $query = $this->getRequest()->getQueryParams();
        $searchWord = empty($query['word'])? null : $query['word']; // 検索ワード
        $targetPage = empty($query['page'])? null : $query['page']; // ページ番号
        $selectedFilePath = empty($query['selected'])? null : $query['selected']; // 選択済みファイルパス
        $pageList = $this->getFormatedOtherList($searchWord, $targetPage, $selectedFilePath, $this->fileListPerPage);
        $result = ['error' => false, 'data' => $pageList['data'], 'pagination' => $pageList['pagination']];
        return $this->getResponse()
            ->withType('application/json')
            ->withCharset('UTF-8')
            ->withStringBody(json_encode($result));
    }

    /**
     * ファイルアップロード
     *
     * @return \Cake\Http\Response
     */
    public function file_upload()
    {
        $this->BurgerEditorService->getFileList(); // ファイル一覧取得・データ更新
        BurgerEditorUtil::ensureUploadDirProtection();

        $uploadedFiles = $this->getRequest()->getUploadedFiles();

        $hasError = false;
        if (!$uploadedFiles) $hasError = 'ファイルがアップロードされていません';
        foreach($uploadedFiles as $name => $uploadedFile) {
            if (!$name) {
                $hasError = 'アップロードに失敗しました';
            } else {
                if ($uploadedFile->getError() === UPLOAD_ERR_INI_SIZE) {
                    $hasError = 'ファイル容量が大きすぎます';
                }
                $fileExt = strtolower((string)BurgerEditorUtil::getExtension($uploadedFile->getClientFilename()));
                if (in_array($fileExt, BurgerEditorUtil::getDeniedExts(), true)) {
                    // Bge.allowedAdmin の値にかかわらず、実行され得る拡張子は常に拒否する
                    $hasError = '許可されていないファイル形式です';
                } elseif (!BcUtil::isAdminUser() || !Configure::read('Bge.allowedAdmin')) {
                    if (!in_array($fileExt, explode(',', Configure::read('Bge.allowedExt')))) {
                        $hasError = '許可されていないファイル形式です';
                    }
                }
                if ($uploadedFile->getError() === UPLOAD_ERR_PARTIAL) {
                    $hasError = "ファイルが正しくアップロードされませんでした";
                }
            }

            // ファイルデータサイズ制限
            if (!$hasError && $uploadedFile->getSize() > $this->fileDataMaxSize) {
                $viewSize = (($this->fileDataMaxSize / 1024) / 1024) . 'MB';
                $hasError = "データサイズは{$viewSize}以下のファイルをアップロードしてください";
            }

            if ($hasError) break;
        }

        // 何かしらエラー
        if ($hasError) {
            $result = ['error' => $hasError, 'data' => $hasError];
        } else {

            // 保存
            $uploaddir = $this->BurgerEditorService->getOtherFileBaseDir();
            foreach($uploadedFiles as $name => $uploadedFile) {
                $basename = $uploadedFile->getClientFilename();
                // 基底名を base64 化するため、複数のドットを含むファイル名でも
                // 保存名の拡張子は末尾の1つだけになる。この命名規則を変更する場合は、
                // Bge.deniedExtension の判定範囲を見直す必要がある。
                $filename = $this->BurgerEditorService->nextOtherFileId() . "__" . BurgerEditorUtil::b64e(BurgerEditorUtil::getFileNameNoExtension($basename));
                $ext = BurgerEditorUtil::getExtension($basename);
                if ($ext) {
                    $filename .= "." . $ext;
                }
                $uploadedFile->moveTo($uploaddir . $filename);
            }

            // ファイル読み直し
            $fileList = $this->getFormatedOtherList(null, null, null, $this->fileListPerPage);

            // アップロード後はアップロードされたファイルを選択済みとする
            if(isset($fileList['data'][0])){
                $fileList['pagination']['selectedFileId'] = $fileList['data'][0]['fileId'];
            }

            $result = ['error' => $hasError, 'data'=> $fileList['data'], 'pagination' => $fileList['pagination']];
        }

        return $this->getResponse()
            ->withType('application/json')
            ->withCharset('UTF-8')
            ->withStringBody(json_encode($result));

    }

    /**
     * アップロードファイル削除
     *
     * @return \Cake\Http\Response
     */
    public function file_delete()
    {
        $filename = BurgerEditorUtil::mb_basename($this->request->getData('file'));
        if (file_exists($this->BurgerEditorService->getOtherFileBaseDir() . $filename)) {
            unlink($this->BurgerEditorService->getOtherFileBaseDir() . $filename);
        }
        return $this->getResponse()->withStringBody('1');
    }

    /**
     * base64encodeされたファイル名をdecodeして変換
     *
     * @param $encodedFileName
     * @return \Cake\Http\Response
     */
    public function get_filename($encodedFileName)
    {
        // no__から始まるファイル名のみ
        $fileId = preg_match("/^(\d+)__/", $encodedFileName, $maches);
        if (isset($maches[1])) {
            $fileId = (isset($maches[1]))? $maches[1] : '';
            $basename = BurgerEditorUtil::getFileNameNoExtension(preg_replace("/^\d+__/", "", $encodedFileName));
            $ext = '';
            if (BurgerEditorUtil::getExtension($encodedFileName)) {
                $ext = "." . BurgerEditorUtil::getExtension($encodedFileName);
            }
            $filename = $fileId . '.' . BurgerEditorUtil::b64d($basename) . $ext;
        } else {
            $filename = $encodedFileName;
        }

        return $this->getResponse()
            ->withType('application/json')
            ->withCharset('UTF-8')
            ->withStringBody(json_encode(['filename' => $filename]));
    }

    /**
     * JSON変換用画像ファイルリストを取得する
     *
     * @return array
     */
    protected function getFormatedImageList($searchWord = null, $targetPage = null, $selectedFilePath = null, $pageNum = 10)
    {
        $fileList = [];
        $selectedFileId = null;
        foreach($this->BurgerEditorService->searchImages($searchWord) as $image) {
            // 選択済みファイルIDを保持
            if ($selectedFilePath && $image['file'] === BurgerEditorUtil::mb_basename($selectedFilePath)) $selectedFileId = $image['fileId'];
            unset($image['file']);
            foreach(['url', 'name', 'original', 'thumb'] as $key) {
                if ($image[$key]) $image[$key] = h($image[$key]);
            }
            $fileList[] = $image;
        }

        $webroot = $this->getRequest()->getAttribute('webroot');

        // 画像なしを先頭へ追加
        array_unshift(
            $fileList,
            [
                "url" => $webroot . 'files/bgeditor/bg-noimage.gif',
                'fileId' => '',
                'name' => '画像無し',
                'filetime' => '',
                'size' => 0,
                'original' => 0,
                'thumb' => 0,
            ]
        );

        // ページ切り出し＆ページネーション作成
        return BurgerEditorService::getFileListWithPagination($fileList, $targetPage, $selectedFileId, $pageNum);
    }

    /**
     * JSON変換用ファイルリストを取得する
     *
     * @return array
     */
    protected function getFormatedOtherList($searchWord = null, $targetPage = null, $selectedFilePath = null, $pageNum = 10)
    {
        $fileList = [];
        $user = BcUtil::loginUser();
        $otherFileList = $this->BurgerEditorService->getFileList();
        $selectedFileId = null;
        foreach($otherFileList as $filePath) {
            $fileId = preg_match("/^(\d+)__/", BurgerEditorUtil::mb_basename($filePath), $maches);
            $fileId = (isset($maches[1]))? $maches[1] : '';
            $filename = preg_replace("/^\d+__/", "", BurgerEditorUtil::mb_basename($filePath));
            $basename = BurgerEditorUtil::getFileNameNoExtension($filename);
            if ($filename != BurgerEditorUtil::mb_basename($filePath)) {
                $filename = BurgerEditorUtil::b64d($basename) . "." . BurgerEditorUtil::getExtension($filePath);
            }

            // ファイルパスのディレクトリを取得する
            $fileNameAry = str_replace($this->BurgerEditorService->getOtherFileBaseDir(), '', $filePath);
            // 設定値により、ユーザ別にファイル場所を設置している場合
            if (!Configure::read("Bge.fileShare")) {
                $fileNameAry = $user['id'] . DS . $fileNameAry;
            }
            $urlAry = ['prefix' => false, 'plugin' => 'BcBurgerEditor', 'controller' => 'burger_editor', 'action' => 'dl'] + explode(DS, $fileNameAry);

            if (file_exists($filePath)) {
                if ($searchWord === null || (strpos($fileId, $searchWord) !== false || strpos($filename, $searchWord) !== false)) {
                    $fileList[] = [
                        'url' => h(Router::url($urlAry)),
                        'fileId' => $fileId,
                        'name' => h(mb_convert_encoding($filename, 'UTF-8', 'UTF-8')), // 文字化けファイルがアップロードされた場合JSONが変換できないためUTF-8として読み込める文字に変換
                        'filetime' => date('Y/m/d H:i', filemtime($filePath)),
                        'size' => filesize($filePath)
                    ];

                    // 選択済みファイルIDを保持
                    if($selectedFilePath && BurgerEditorUtil::mb_basename($filePath) === BurgerEditorUtil::mb_basename($selectedFilePath)) $selectedFileId = $fileId;
                }
            }
        }

        // No(fileId)の降順に並べ替える
        $fileList = Hash::sort($fileList, '{n}.fileId', 'DESC');

        // ページ切り出し＆ページネーション作成
        return BurgerEditorService::getFileListWithPagination($fileList, $targetPage, $selectedFileId, $pageNum);
    }

}

