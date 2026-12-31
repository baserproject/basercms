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
     * 画面で使う呼び名と、選べる形式
     *
     * @param \BcMcp\Service\TemporaryImageService $service
     * @return array
     */
    protected function getLabels(TemporaryImageService $service): array
    {
        return [
            'label' => '画像',
            'unit' => '枚',
            'extensions' => ['jpg', 'jpeg', 'png', 'gif'],
            'formats' => 'JPEG・PNG・GIF',
        ];
    }

    /**
     * 一時保管のサービスを作る
     *
     * @return \BcMcp\Service\TemporaryImageService
     */
    protected function createService(): TemporaryImageService
    {
        return new TemporaryImageService();
    }

    /**
     * 画像を受け付ける
     *
     * 画面の JavaScript は画像を1枚ずつ送り、JSON で結果を受け取る。
     * JavaScript が動かない場合は、選んだ画像をまとめて受け取る。
     *
     * @param string $token トークン
     * @return \Cake\Http\Response|null
     */
    public function edit(string $token): ?Response
    {
        $this->getRequest()->allowMethod(['get', 'post']);
        $service = $this->createService();
        $this->viewBuilder()->setTemplatePath('Admin/ImageUploads');
        $this->set($this->getLabels($service));
        $userId = BcUtil::loginUser()?->id;
        $isJson = $this->getRequest()->is('json');

        if (!$service->isAcceptable($token, $userId)) {
            // 他人のリンクかどうかを知らせないよう、理由によらず同じ表示にする
            if ($isJson) return $this->createJsonResponse(['error' => 'このリンクは使えません。'], 404);
            $this->setResponse($this->getResponse()->withStatus(404));
            return $this->render('unavailable');
        }

        if ($this->getRequest()->is('post')) {
            $no = null;
            $errors = [];
            $remove = (int)$this->getRequest()->getData('remove');
            $files = $remove? [] : ((array)$this->getRequest()->getData('images') ?: [null]);
            if ($remove) $service->remove($token, $userId, $remove);
            foreach($files as $file) {
                try {
                    $no = $service->store($token, $userId, $file instanceof UploadedFileInterface? $file : null);
                } catch (BcException $e) {
                    $errors[] = $e->getMessage();
                }
            }
            $error = implode("\n", array_unique($errors));
            if ($isJson) return $this->createJsonResponse($error? ['error' => $error] : ['no' => $no], $error? 422 : 200);
            if ($error) $this->BcMessage->setError($error);
            return $this->redirect(['action' => 'edit', $token]);
        }

        $this->set([
            'images' => $service->find($token, $userId)['images'],
            'maxSize' => $service->getMaxSize(),
            'maxSizeLabel' => $service->getMaxSizeLabel(),
            'maxImages' => $service::MAX_IMAGES_PER_LINK,
        ]);
        return null;
    }

    /**
     * JSON のレスポンスを作る
     *
     * @param array $data 返す内容
     * @param int $status ステータスコード
     * @return \Cake\Http\Response
     */
    private function createJsonResponse(array $data, int $status): Response
    {
        return $this->getResponse()
            ->withStatus($status)
            ->withType('application/json')
            ->withStringBody(json_encode($data, JSON_UNESCAPED_UNICODE));
    }

}
