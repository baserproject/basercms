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

namespace BaserCore\Vendor;

use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;
use BaserCore\Annotation\UnitTest;
use BaserCore\Utility\BcFolder;
use Cake\Core\Configure;
use Cake\Log\Log;

/**
 * Imagereizer
 */
class Imageresizer
{

    /**
     * 画像をリサイズする
     * @param string $imgPath ソースファイルのパス
     * @param string $savePath 保存先のパス
     * @param int $newWidth 幅
     * @param int $newHeight 高さ
     * @param bool $trimming トリミングするかどうか
     * @param array $quality 圧縮レベル (JPEG: 90 (0-100), PNG: 6 (0-9)) ※BcApp.imageJpegQuality / BcApp.imagePngQuality で上書き可能
     * @return boolean
     * @checked
     * @noTodo
     * @unitTest
     */
    function resize($imgPath, $savePath = null, $newWidth = null, $newHeight = null, $trimming = false, $quality = [])
    {
        // 画像種類別の圧縮レベルのデフォルト値
        $quality = $quality + [
                IMAGETYPE_JPEG => Configure::read('BcApp.imageJpegQuality'),    //  0 - 100
                IMAGETYPE_PNG => Configure::read('BcApp.imagePngQuality'),        // 	0 - 9
            ];

        // 元画像のサイズを取得
        $imginfo = @getimagesize($imgPath);
        if (!$imginfo) {
            return false;
        }
        $srcWidth = $imginfo[0];
        $srcHeight = $imginfo[1];
        $image_type = $imginfo[2];

        // 元となる画像のオブジェクトを生成
        switch($image_type) {
            case IMAGETYPE_GIF:
                $srcImage = imagecreatefromgif($imgPath);
                break;

            case IMAGETYPE_JPEG:
                $srcImage = imagecreatefromjpeg($imgPath);
                break;

            case IMAGETYPE_PNG:
                $srcImage = imagecreatefrompng($imgPath);
                break;

            default:
                return false;
        }

        if (!$srcImage) {
            return false;
        }

        // 新しい画像のサイズを取得
        if (!$newWidth) {
            if ($srcHeight < $newHeight) {
                $rate = 1;
            } else {
                $rate = $srcHeight / $newHeight;
            }
        } elseif (!$newHeight) {
            if ($srcWidth < $newWidth) {
                $rate = 1;
            } else {
                $rate = $srcWidth / $newWidth;
            }
        } else {
            $w = $srcWidth / $newWidth;
            $h = $srcHeight / $newHeight;
            if ($w < 1 && $h < 1) {
                $rate = 1;
            } elseif ($w > $h) {
                $rate = $w;
            } else {
                $rate = $h;
            }
        }

        if (!$trimming) {
            $newWidth = floor($srcWidth / $rate);
            $newHeight = floor($srcHeight / $rate);
        }

        // 新しい画像のベースを作成
        switch($image_type) {
            case IMAGETYPE_GIF:
                $newImage = imagecreatetruecolor((int)$newWidth, (int)$newHeight);
                $alpha = imagecolorallocatealpha($newImage, 255, 255, 255, 0);
                imagefill($newImage, 0, 0, $alpha);
                imagecolortransparent($newImage, $alpha);
                break;
            case IMAGETYPE_PNG:
                $newImage = imagecreatetruecolor($newWidth, $newHeight);
                imagealphablending($newImage, false);
                imagesavealpha($newImage, true);
                break;
            default:
                $newImage = imagecreatetruecolor($newWidth, $newHeight);
                $color = imagecolorallocatealpha($newImage, 255, 255, 255, 0);
                imagealphablending($newImage, true);
                imagesavealpha($newImage, true);
                imagefill($newImage, 0, 0, $color);
                break;
        }

        // 画像をコピーし、リサイズする
        $newImage = $this->_copyAndResize($srcImage, $newImage, $srcWidth, $srcHeight, $newWidth, $newHeight, $trimming);
        // PHP 8.5 で imagedestroy() は非推奨（8.0 以降 GdImage はオブジェクトで GC 管理）。参照を外して解放する
        unset($srcImage);

        if (!$savePath) {
            // 保存先がない場合は標準出力に出力する
            switch($image_type) {
                case IMAGETYPE_GIF:
                    imagegif($newImage);
                    break;
                case IMAGETYPE_JPEG:
                    imagejpeg($newImage, null, $quality[IMAGETYPE_JPEG]);
                    break;
                case IMAGETYPE_PNG:
                    imagepng($newImage);
                    break;
                default:
                    return false;
            }
            // PHP 8.5 で imagedestroy() は非推奨。参照を外して解放する
            unset($newImage);
            return true;
        }

        // 保存先を削除してから書き込むと、書き込みに失敗したときに元のファイルが失われる。
        // そのため、同じディレクトリの一時ファイルに書き出してから置き換える
        $saveDir = dirname($savePath);
        if (!is_dir($saveDir) || !is_writable($saveDir)) {
            Log::error(__d('baser_core', '画像の保存先に書き込めません。: {0}', $saveDir));
            return false;
        }
        // tempnam() は書き込めないディレクトリを指定されるとシステムの一時ディレクトリに作成するため、上で確認している
        $tmpPath = tempnam($saveDir, '.rs');
        if ($tmpPath === false) {
            Log::error(__d('baser_core', '画像の一時ファイルを作成できません。: {0}', $saveDir));
            return false;
        }

        // 失敗時に error_get_last() が無関係な過去のエラーを返さないようにする
        error_clear_last();
        switch($image_type) {
            case IMAGETYPE_GIF:
                $result = @imagegif($newImage, $tmpPath);
                break;
            case IMAGETYPE_JPEG:
                $result = @imagejpeg($newImage, $tmpPath, $quality[IMAGETYPE_JPEG]);
                break;
            case IMAGETYPE_PNG:
                $result = @imagepng($newImage, $tmpPath, $quality[IMAGETYPE_PNG]);
                break;
            default:
                $result = false;
        }
        // PHP 8.5 で imagedestroy() は非推奨。参照を外して解放する
        unset($newImage);

        if (!$result) {
            $error = error_get_last();
            @unlink($tmpPath);
            Log::error(__d('baser_core', '画像の書き込みに失敗しました。: {0} {1}', $savePath, $error['message'] ?? ''));
            return false;
        }
        error_clear_last();
        if (!@rename($tmpPath, $savePath)) {
            $error = error_get_last();
            @unlink($tmpPath);
            Log::error(__d('baser_core', '画像の保存に失敗しました。: {0} {1}', $savePath, $error['message'] ?? ''));
            return false;
        }
        chmod($savePath, BcFolder::getFilePermission());
        return true;
    }

    /**
     * ファイルをコピーし、リサイズする
     * @param \GdImage|resource $srcImage ソースイメージオブジェクト
     * @param \GdImage|resource $newImage リサイズイメージ格納用のイメージオブジェクト
     * @param int $srcWidth 元の幅
     * @param int $srcHeight 元の高さ
     * @param int $newWidth 新しい幅
     * @param int $newHeight 新しい高さ
     * @param bool $trimming トリミングするかどうか
     * @return \GdImage|resource 新しいイメージオブジェクト
     * @checked
     * @noTodo
     * @unitTest
     */
    function _copyAndResize($srcImage, $newImage, $srcWidth, $srcHeight, $newWidth, $newHeight, $trimming = false)
    {
        if ($trimming) {
            if ($srcWidth > $srcHeight) {
                $x = ($srcWidth - $srcHeight) / 2;
                $y = 0;
                $srcWidth = $srcHeight;
            } elseif ($srcWidth < $srcHeight) {
                $x = 0;
                $y = ($srcHeight - $srcWidth) / 2;
                $srcHeight = $srcWidth;
            } else {
                $x = 0;
                $y = 0;
            }
        } else {
            $x = 0;
            $y = 0;
        }
        imagecopyresampled($newImage, $srcImage, 0, 0, (int)$x, (int)$y, (int)$newWidth, (int)$newHeight, (int)$srcWidth, (int)$srcHeight);
        return $newImage;
    }

}
