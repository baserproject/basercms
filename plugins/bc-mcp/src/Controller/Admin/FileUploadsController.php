<?php
declare(strict_types=1);

namespace BcMcp\Controller\Admin;

use BcMcp\Service\TemporaryFileService;
use BcMcp\Service\TemporaryImageService;

/**
 * ファイルアップロードコントローラー
 *
 * MCP の addFileUploadLink が作ったリンクの受け口。画面と受け付けの仕組みは、画像用のリンクと同じ。
 */
class FileUploadsController extends ImageUploadsController
{

    /**
     * @inheritDoc
     */
    protected function getLabels(TemporaryImageService $service): array
    {
        $extensions = $service instanceof TemporaryFileService? $service->getExtensions() : [];
        return [
            'label' => 'ファイル',
            'unit' => '個',
            'extensions' => $extensions,
            'formats' => implode('・', $extensions),
        ];
    }

    /**
     * @inheritDoc
     */
    protected function createService(): TemporaryImageService
    {
        return new TemporaryFileService();
    }

}
