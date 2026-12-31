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

namespace BaserCore\Test\TestCase\Service;

use BaserCore\Controller\PagesController;
use BaserCore\Service\Front\PagesFrontService;
use BaserCore\Service\Front\PagesFrontServiceInterface;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\Test\Scenario\SmallSetContentsScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcContainerTrait;
use Cake\Routing\Router;
use Cake\Core\Configure;
use Cake\Http\Exception\ForbiddenException;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * PagesFrontServiceTest
 */
class PagesFrontServiceTest extends BcTestCase
{

    /**
     * Trait
     */
    use BcContainerTrait;
    use ScenarioAwareTrait;

    /**
     * PagesFront
     * @var PagesFrontService
     */
    public $PagesFront;

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loadFixtureScenario(SmallSetContentsScenario::class);
        $this->PagesFront = $this->getService(PagesFrontServiceInterface::class);
    }

    /**
     * Tear down
     */
    public function tearDown(): void
    {
        parent::tearDown();
        unset($this->PagesFront);
    }

    /**
     * test getViewVarsForDisplay
     */
    public function test_getViewVarsForView()
    {
        $vars = $this->PagesFront->getViewVarsForView(
            $this->PagesFront->get(2),
            $this->getRequest('/')
        );
        $this->assertArrayHasKey('page', $vars);
        $this->assertArrayHasKey('editLink', $vars);
    }

    /**
     * test setupPreviewForView
     */
    public function test_setupPreviewForView()
    {
        $request = $this->getRequest();
        $controller = new PagesController($request);

        $this->PagesFront->setupPreviewForView($controller);
        $this->assertArrayHasKey('page', $controller->viewBuilder()->getVars());
        $this->assertArrayNotHasKey('editLink', $controller->viewBuilder()->getVars());

        // リンクから開いた場合（POSTデータなし）は、保存されている本文か草稿を表示する
        $id = $controller->viewBuilder()->getVar('page')->id;
        $this->PagesFront->Pages->updateAll(['contents' => '本文', 'draft' => '草稿'], ['id' => $id]);
        foreach(['publish' => '本文', 'draft' => '草稿'] as $preview => $contents) {
            $request = $this->getRequest()->withQueryParams(['preview' => $preview]);
            $request->getSession()->write(Configure::read('BcPrefixAuth.Admin.sessionKey'), $this->getUser(1));
            Router::setRequest($request);
            $controller = new PagesController($request);
            $this->PagesFront->setupPreviewForView($controller);
            $this->assertEquals($contents, $controller->viewBuilder()->getVar('page')->contents);
        }

        // 草稿と、公開していない固定ページは、編集画面を使えない場合は表示しない
        $request->getSession()->delete(Configure::read('BcPrefixAuth.Admin.sessionKey'));
        $contentId = $controller->viewBuilder()->getVar('page')->content->id;
        $post = ['contents' => '送信した本文', 'draft' => '送信した草稿', 'content' => ['title' => 'タイトル']];
        foreach([[true, 'publish', [], true], [true, 'draft', [], false], [false, 'publish', [], false], [false, 'publish', $post, false]] as $case) {
            [$status, $preview, $data, $expected] = $case;
            $this->PagesFront->Contents->updateAll(['status' => $status], ['id' => $contentId]);
            $controller = new PagesController($request->withQueryParams(['preview' => $preview])->withParsedBody($data));
            try {
                $this->PagesFront->setupPreviewForView($controller);
                $result = true;
            } catch (ForbiddenException) {
                $result = false;
            }
            $this->assertSame($expected, $result, json_encode($case));
        }
    }
}
