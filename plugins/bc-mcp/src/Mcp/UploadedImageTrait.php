<?php
declare(strict_types=1);

namespace BcMcp\Mcp;

use BcMcp\Service\TemporaryImageService;
use Psr\Http\Message\UploadedFileInterface;

/**
 * ツールの引数で渡された画像を受け取る
 *
 * 専用ページから上げた画像（upload:…）、公開されている画像の URL、data: URI を、
 * 保存処理へ渡せるファイルに変える。BaseMcpTool を継承したクラスで使う。
 */
trait UploadedImageTrait
{

    /**
     * 渡された値を、画像1枚ずつの値に分ける
     *
     * 専用ページから上げた画像は、1つのリンクに複数枚あることがある。
     *
     * @param string $value 画像を指す値
     * @param int|null $loginUserId 操作者のユーザーID
     * @return array<string, string> 画像1枚を指す値をキー、画像の名前を値とした一覧
     * @throws \Exception
     */
    protected function splitImageValue(string $value, ?int $loginUserId): array
    {
        if (!str_starts_with($value, TemporaryImageService::VALUE_PREFIX)) return [$value => ''];
        return array_column((new TemporaryImageService())->getImages($value, $loginUserId), 'name', 'value');
    }

    /**
     * 渡された画像を1枚用意して、保存処理を実行する
     *
     * 専用ページから上げた画像は、保存できたときだけ片付ける。保存処理が例外を投げるか
     * 空の値を返したときは残るので、同じ画像でやり直せる。
     *
     * @param string $value 画像1枚を指す値
     * @param int|null $loginUserId 操作者のユーザーID
     * @param callable $save 保存処理。UploadedFileInterface を受け取り、保存した結果を返す
     * @param string $label エラーメッセージに使う画像の呼び名
     * @return mixed 保存処理の戻り値
     * @throws \Exception
     */
    protected function saveUploadedImage(string $value, ?int $loginUserId, callable $save, string $label = '画像'): mixed
    {
        $service = new TemporaryImageService();
        $image = null;
        if (str_starts_with($value, TemporaryImageService::VALUE_PREFIX)) {
            $images = $service->getImages($value, $loginUserId);
            if (count($images) > 1) {
                throw new \Exception(sprintf(
                    '画像が%d枚上がっています。どれを使うか利用者に確認して、次の値のどれか1つを指定してください。%s',
                    count($images),
                    implode('、', array_map(fn($image) => sprintf('%s（%s）', $image['value'], $image['name'] ?: '名前なし'), $images))
                ));
            }
            $image = $images[0];
            $fileData = $service->getFileData($image['token'], $loginUserId, $image['no']);
        } elseif ($this->isFileUploadable($value)) {
            $fileData = $this->processFileUpload($value, $label);
            if (!$fileData) throw new \Exception($label . 'のアップロードに失敗しました');
        } else {
            throw new \Exception($label . 'の形式が不正です');
        }

        try {
            $result = $save($this->createUploadedFileFromArray($fileData));
        } finally {
            $this->cleanupTempFile($fileData['tmp_name']);
        }
        if ($result && $image) $service->delete($image['token'], $image['no']);
        return $result;
    }

}
