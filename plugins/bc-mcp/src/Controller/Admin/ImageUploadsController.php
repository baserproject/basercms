<?php
declare(strict_types=1);

namespace BcMcp\Controller\Admin;

use BaserCore\Controller\Admin\BcAdminAppController;
use BaserCore\Error\BcException;
use BaserCore\Utility\BcUtil;
use BcMcp\Service\TemporaryImageService;
use Cake\Http\Response;
use Psr\Http\Message\UploadedFileInterface;

/**
 * 画像アップロードコントローラー
 *
 * MCP の addImageUploadLink が作ったリンクの受け口。ログインしていれば開けるが、
 * 操作できるのはリンクを作った本人だけ。画像は一時的に預かるだけで、
 * 公開される内容は変わらない。
 */
class ImageUploadsController extends BcAdminAppController
{

    /**
     * 画像を受け付ける
     *
     * @param string $token トークン
     * @return \Cake\Http\Response|null
     */
    public function edit(string $token): ?Response
    {
        $this->getRequest()->allowMethod(['get', 'post']);
        $service = new TemporaryImageService();
        $userId = BcUtil::loginUser()?->id;

        if (!$service->isAcceptable($token, $userId)) {
            // 他人のリンクかどうかを知らせないよう、理由によらず同じ表示にする
            $this->setResponse($this->getResponse()->withStatus(404));
            return $this->render('unavailable');
        }

        if ($this->getRequest()->is('post')) {
            $file = $this->getRequest()->getData('image');
            try {
                $service->store($token, $userId, $file instanceof UploadedFileInterface? $file : null);
            } catch (BcException $e) {
                $this->BcMessage->setError($e->getMessage());
            }
            return $this->redirect(['action' => 'edit', $token]);
        }

        $this->set([
            'uploaded' => $service->find($token, $userId)['image_type'] !== null,
            'maxSize' => $service->getMaxSize(),
            'maxSizeLabel' => $service->getMaxSizeLabel(),
        ]);
        return null;
    }

}
