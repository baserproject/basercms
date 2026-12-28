<?php
declare(strict_types=1);
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcMcp\Test\TestCase\Service;

use BaserCore\Error\BcException;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcFolder;
use BcMcp\Service\TemporaryFileService;
use Cake\Core\Configure;
use Laminas\Diactoros\UploadedFile;

/**
 * TemporaryFileServiceTest
 *
 * 画像の一時保管と違う点だけを確認する
 */
class TemporaryFileServiceTest extends BcTestCase
{

    /**
     * @var TemporaryFileService
     */
    private $service;

    /**
     * @var string
     */
    private $dir;

    /**
     * @var string|null
     */
    private $allowedExt;

    /**
     * set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->dir = TMP . 'tests' . DS . 'bc_mcp_files' . DS;
        (new BcFolder($this->dir))->delete();
        $this->service = new TemporaryFileService($this->dir);
        $this->allowedExt = Configure::read('BcUploader.allowedExt');
        Configure::write('BcUploader.allowedExt', 'gif,jpg,jpeg,png,ico,pdf,zip,doc,docx,xls,xlsx,ppt,pptx,txt');
    }

    /**
     * tear down
     */
    public function tearDown(): void
    {
        Configure::write('BcUploader.allowedExt', $this->allowedExt);
        (new BcFolder($this->dir))->delete();
        parent::tearDown();
    }

    /**
     * ファイルを預ける
     */
    private function store(string $token, string $content, string $name): int
    {
        $path = tempnam(sys_get_temp_dir(), 'bcmcp');
        file_put_contents($path, $content);
        return $this->service->store($token, 1, new UploadedFile($path, strlen($content), UPLOAD_ERR_OK, $name));
    }

    /**
     * ZIP 形式の内容を作る
     */
    private function zip(string $entry): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bcmcp');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString($entry, '<x/>');
        $zip->close();
        $content = file_get_contents($path);
        unlink($path);
        return $content;
    }

    /**
     * PNG 画像
     */
    private function png(): string
    {
        ob_start();
        imagepng(imagecreatetruecolor(4, 3));
        return ob_get_clean();
    }

    /**
     * 拒否されることを確認する
     */
    private function assertRejected(string $message, callable $callback): void
    {
        try {
            $callback();
        } catch (BcException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
            return;
        }
        $this->fail('拒否されませんでした: ' . $message);
    }

    /**
     * test 中身が拡張子と合っているファイルを預かる
     */
    public function testStore()
    {
        $ole = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1" . str_repeat("\0", 20);
        $files = [
            "カ\u{3099}イト.v2.PDF" => ['%PDF-1.7 ...', 'ガイト.v2.pdf', 'application/pdf'],
            '申込書.docx' => [$this->zip('word/document.xml'), '申込書.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            '暗号化.xlsx' => [$ole, '暗号化.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            '../a\\b.pptx' => [$this->zip('ppt/presentation.xml'), 'b.pptx', 'application/vnd.openxmlformats-officedocument.presentationml.presentation'],
            'a.xls' => [$ole, 'a.xls', 'application/vnd.ms-excel'],
            'a.doc' => ['{\rtf1 a}', 'a.doc', 'application/msword'],
            'a.zip' => [$this->zip('a.txt'), 'a.zip', 'application/zip'],
            'a.png' => [$this->png(), 'a.png', 'image/png'],
            'a.ico' => ["\0\0\1\0\1\0", 'a.ico', 'image/x-icon'],
            'メモ.txt' => ['<html> の書き方', 'メモ.txt', 'text/plain'],
            '.txt' => ['a', 'file.txt', 'text/plain'],
        ];
        $token = $this->service->create(1)['token'];
        $no = 0;
        foreach($files as $filename => [$content, $name, $type]) {
            $this->assertSame(++$no, $this->store($token, $content, $filename));
            $image = $this->service->getImages('file:' . $token . '/' . $no, 1)[0];
            $this->assertSame([$name, 'file:' . $token . '/' . $no], [$image['name'], $image['value']]);
            $data = $this->service->getFileData($token, 1, $no);
            $this->assertSame([$type, pathinfo($name, PATHINFO_EXTENSION)], [$data['type'], $data['ext']]);
            $this->assertSame($content, file_get_contents($data['tmp_name']));
            unlink($data['tmp_name']);
        }

        // 預かったあとに、設定で許可されなくなった形式は使えない
        Configure::write('BcUploader.allowedExt', 'txt');
        $this->assertRejected('見つかりません', fn() => $this->service->getFileData($token, 1, 1));
        // 画像用の値とは混ざらない
        $this->assertRejected('', fn() => $this->service->getImages('upload:' . $token, 1));
    }

    /**
     * test 受け付けないファイル
     */
    public function testStoreInvalidFile()
    {
        $token = $this->service->create(1)['token'];
        $this->assertRejected('ファイルがまだ上がっていません', fn() => $this->service->getImages('file:' . $token, 1));
        foreach(['a.php' => '<?php', 'a.exe' => 'MZ', 'a' => 'a', 'a.svg' => '<svg/>', 'a.html' => '<html>'] as $name => $content) {
            $this->assertRejected('対応していない形式', fn() => $this->store($token, $content, $name));
        }
        // 設定で許可されていても、スクリプトが動くおそれのある形式は受け付けない
        Configure::write('BcUploader.allowedExt', 'pdf, svg,HTML,txt,docx,png,jpg,zip,xls,mp3');
        $this->assertSame(['pdf', 'txt', 'docx', 'png', 'jpg', 'zip', 'xls', 'mp3'], $this->service->getExtensions());
        $this->assertRejected('対応していない形式', fn() => $this->store($token, '<svg/>', 'a.svg'));
        $this->assertRejected('空', fn() => $this->store($token, '', 'a.txt'));
        $files = [
            'a.pdf' => '<html><script>alert(1)</script>%PDF-1.7</html>',
            'b.pdf' => $this->png(),
            'a.docx' => $this->zip('xl/workbook.xml'),
            'b.docx' => "PK\x03\x04broken",
            'a.jpg' => $this->png(),
            'a.zip' => 'zip',
            'a.xls' => '<html><table></table></html>',
            'a.txt' => "\x7FELF\0\0",
            'a.mp3' => '<?php phpinfo();',
        ];
        foreach($files as $name => $content) {
            $this->assertRejected('拡張子と合っていません', fn() => $this->store($token, $content, $name));
        }
        $this->assertRejected('途中に含まれています', fn() => $this->store($token, '%PDF-1.7', 'a.php.pdf'));
        $this->assertSame([], $this->service->find($token, 1)['images']);
        $this->assertSame(1, $this->store($token, 'ID3', 'a.mp3'));
    }

}
