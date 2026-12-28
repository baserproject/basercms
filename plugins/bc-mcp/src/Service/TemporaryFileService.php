<?php
declare(strict_types=1);

namespace BcMcp\Service;

use BaserCore\Error\BcException;
use BaserCore\Utility\BcFileUploader;
use Cake\Core\Configure;

/**
 * ファイルの一時保管
 *
 * 利用者が専用ページから上げたファイルを、アップロード管理に登録するまで預かる。
 * 仕組みは画像の一時保管と同じで、受け付ける種類と大きさだけが違う。
 */
class TemporaryFileService extends TemporaryImageService
{

    /**
     * ツールの引数で、預かったファイルを指すときの接頭辞
     */
    public const VALUE_PREFIX = 'file:';

    /**
     * ファイルの大きさの上限（バイト）
     */
    public const MAX_SIZE = 50 * 1024 * 1024;

    protected const LABEL = 'ファイル';
    protected const UNIT = '個';
    protected const LINK_TOOL = 'addFileUploadLink';
    protected const DIR_NAME = 'files';

    /**
     * 設定で許可されていても受け付けない拡張子
     *
     * ブラウザで開くとスクリプトが動くおそれがあるもの
     */
    private const DENIED_EXTENSIONS = ['svg', 'svgz', 'html', 'htm', 'xhtml', 'shtml', 'xml', 'xsl', 'xslt', 'js', 'mjs', 'swf'];

    /**
     * 中身がテキストの拡張子
     */
    private const TEXT_EXTENSIONS = ['txt', 'csv', 'tsv', 'md'];

    /**
     * Office 文書（Office Open XML）の中にあるフォルダ
     */
    private const OFFICE_DIRS = ['docx' => 'word/', 'xlsx' => 'xl/', 'pptx' => 'ppt/'];

    /**
     * 拡張子と Content-Type
     */
    private const CONTENT_TYPES = [
        'gif' => 'image/gif',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'ico' => 'image/x-icon',
        'pdf' => 'application/pdf',
        'zip' => 'application/zip',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'ppt' => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'txt' => 'text/plain',
        'csv' => 'text/csv',
    ];

    /**
     * 受け付ける拡張子を取得する
     *
     * アップローダーの設定に従う。システム管理グループにすべての拡張子を許可する設定（allowedAdmin）は使わない。
     *
     * @return string[]
     */
    public function getExtensions(): array
    {
        $extensions = array_map(
            fn($extension) => strtolower(trim($extension)),
            explode(',', (string)Configure::read('BcUploader.allowedExt'))
        );
        return array_values(array_diff(array_unique(array_filter($extensions)), self::DENIED_EXTENSIONS));
    }

    /**
     * @inheritDoc
     */
    public function inspect(string $path, string $filename): array
    {
        $extension = strtolower(pathinfo(str_replace('\\', '/', $filename), PATHINFO_EXTENSION));
        if (!in_array($extension, $this->getExtensions(), true)) {
            throw new BcException(sprintf('対応していない形式です。使えるのは %s です。', implode('・', $this->getExtensions())));
        }
        if (!filesize($path)) throw new BcException('中身が空のファイルは使えません。');
        if (!$this->isValidContent($path, $extension)) {
            throw new BcException('ファイルの中身が、拡張子と合っていません。');
        }
        $name = ($this->normalizeName($filename) ?: 'file') . '.' . $extension;
        // 「a.php.pdf」のような名前は、保存するときに拒否される
        if ((new BcFileUploader())->isDeniedFile($name)) {
            throw new BcException('使えない拡張子が、ファイル名の途中に含まれています。名前を変えて、もう一度お試しください。');
        }
        return ['name' => $name, 'type' => $extension];
    }

    /**
     * @inheritDoc
     */
    protected function getFileType(array $image): ?array
    {
        // 預かったあとに設定が変わった場合も、保存する時点の設定に従う
        if (!in_array($image['type'], $this->getExtensions(), true)) return null;
        return ['ext' => $image['type'], 'type' => self::CONTENT_TYPES[$image['type']] ?? 'application/octet-stream'];
    }

    /**
     * 中身が拡張子と合っているかどうか
     *
     * 判定の方法が分からない拡張子は、HTML やプログラムでないことだけを確かめる。
     *
     * @param string $path ファイルのパス
     * @param string $extension 拡張子
     * @return bool
     */
    private function isValidContent(string $path, string $extension): bool
    {
        $head = (string)file_get_contents($path, false, null, 0, 1024);
        if (in_array($extension, self::TEXT_EXTENSIONS, true)) {
            // UTF-16 のテキストは NUL を含むため、BOM で見分ける
            return !str_contains($head, "\0") || str_starts_with($head, "\xFF\xFE") || str_starts_with($head, "\xFE\xFF");
        }
        if (preg_match('/<(\?php|\?=|!doctype\s+html|html|script|svg)\b/i', $head)) return false;

        $isOle = str_starts_with($head, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1");
        switch ($extension) {
            case 'jpg':
            case 'jpeg':
            case 'png':
            case 'gif':
                $types = ['jpg' => IMAGETYPE_JPEG, 'jpeg' => IMAGETYPE_JPEG, 'png' => IMAGETYPE_PNG, 'gif' => IMAGETYPE_GIF];
                return (@getimagesize($path)[2] ?? null) === $types[$extension];
            case 'ico':
                return str_starts_with($head, "\0\0\1\0");
            case 'pdf':
                return str_contains($head, '%PDF-');
            case 'zip':
                return str_starts_with($head, "PK\x03\x04") || str_starts_with($head, "PK\x05\x06");
            case 'docx':
            case 'xlsx':
            case 'pptx':
                // パスワードを付けた文書は、旧形式と同じ入れ物に入る
                return $isOle || $this->hasDirectory($path, self::OFFICE_DIRS[$extension]);
            case 'doc':
                return $isOle || str_starts_with($head, '{\rtf');
            case 'xls':
            case 'ppt':
                return $isOle;
            default:
                return true;
        }
    }

    /**
     * ZIP 形式のファイルに、指定したフォルダが含まれるかどうか
     *
     * @param string $path ファイルのパス
     * @param string $dir フォルダ名
     * @return bool
     */
    private function hasDirectory(string $path, string $dir): bool
    {
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) return false;
        try {
            for($i = 0; $i < $zip->numFiles; $i++) {
                if (str_starts_with((string)$zip->getNameIndex($i), $dir)) return true;
            }
            return false;
        } finally {
            $zip->close();
        }
    }

}
