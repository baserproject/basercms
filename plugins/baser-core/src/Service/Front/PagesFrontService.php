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

namespace BaserCore\Service\Front;

use BaserCore\Model\Entity\Page;
use BaserCore\Service\PagesService;
use Cake\Controller\Controller;
use Cake\Datasource\EntityInterface;
use Cake\Http\ServerRequest;
use BaserCore\Annotation\UnitTest;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;

/**
 * PagesFrontService
 */
class PagesFrontService extends PagesService implements PagesFrontServiceInterface
{

    /**
     * Trait
     */
    use PreviewPermissionTrait;

    /**
     * 固定ページ用のデータを取得する
     * @param EntityInterface $page
     * @param ServerRequest $request
     * @return array
     * @noTodo
     * @checked
     * @unitTest
     */
    public function getViewVarsForView(EntityInterface $page, ServerRequest $request): array
    {
        return [
            'page' => $page,
            'editLink' => $this->getEditLink($request)
        ];
    }

    /**
     * プレビューのためのセットアップを行う
     * @param Controller $controller
     * @noTodo
     * @checked
     * @unitTest
     */
    public function setupPreviewForView(Controller $controller): void
    {
        /* @var Page $page */
        $page = $this->get($controller->getRequest()->getParam('entityId'));
        $vars = $this->getViewVarsForView($page, $controller->getRequest());
        $request = $controller->getRequest();
        $pageArray = $request->getData();
        // 送信された内容で書き換える前の、保存されている公開状態で確認する
        $editScreen = '/baser-core/pages/edit/' . $page->id;
        $this->requireEditScreenIfUnpublished($page->content, $editScreen);
        if($pageArray) {
            if ($request->getQuery('preview') === 'draft') {
                $pageArray['contents'] = $pageArray['draft'];
            }
            $page = $this->Pages->patchEntity($page, $pageArray);
            $page->content = $this->Contents->saveTmpFiles($request->getData('content'), mt_rand(0, 99999999));
        } elseif ($request->getQuery('preview') === 'draft') {
            // リンクから開いた場合は、保存されている草稿を表示する
            $this->requireEditScreen($editScreen);
            $page->contents = $page->draft;
        }
        unset($vars['editLink']);
        $controller->set($vars);
        $controller->viewBuilder()->setTemplate($this->getPageTemplate($page));
    }

}
