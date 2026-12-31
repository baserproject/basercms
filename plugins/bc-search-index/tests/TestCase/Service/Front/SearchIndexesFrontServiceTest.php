<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) baserCMS User Community <https://basercms.net/community/>
 *
 * @copyright     Copyright (c) baserCMS User Community
 * @link          https://basercms.net baserCMS Project
 * @since         5.0.0
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcSearchIndex\Test\TestCase\Service\Front;

use BaserCore\Test\Factory\ContentFactory;
use BaserCore\Test\Factory\SiteFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcContainerTrait;
use BcSearchIndex\Controller\SearchIndexesController;
use BcSearchIndex\Service\Front\SearchIndexesFrontServiceInterface;
use BcSearchIndex\Service\SearchIndexesServiceInterface;
use Cake\ORM\TableRegistry;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * Class SearchIndexesFrontServiceTest
 */
class SearchIndexesFrontServiceTest extends BcTestCase
{

    /**
     * Trait
     */
    use ScenarioAwareTrait;
    use BcContainerTrait;

    /**
     * Set Up
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
    }

    /**
     * Tear Down
     *
     * @return void
     */
    public function tearDown(): void
    {
        parent::tearDown();
    }

    /**
     * Test getViewVarsForSearch
     *
     * @return void
     */
    public function test_getViewVarsForSearch(): void
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        ContentFactory::make(['site_id' => 1, 'site_root' => true])->persist();
        $controller = new SearchIndexesController($this->getRequest());
        $service = $this->getService(SearchIndexesServiceInterface::class);
        $frontService = $this->getService(SearchIndexesFrontServiceInterface::class);
        $searchIndexes = $controller->paginate($service->getIndex());
        $request = $this->getRequest()
            ->withAttribute('currentSite', SiteFactory::get(1))
            ->withQueryParams(['q' => 'test']);
        $vars = $frontService->getViewVarsForSearch($searchIndexes, $request);
        $this->assertTrue(isset($vars['searchIndexes']));
        $this->assertTrue(isset($vars['query']));
        $this->assertTrue(isset($vars['contentFolders']));
        $this->assertTrue(isset($vars['searchIndexesFront']));
    }

    /**
     * Test getViewVarsForSearch
     * contentFolders に公開中のフォルダだけが入る
     *
     * @return void
     */
    public function test_getViewVarsForSearch_contentFoldersPublishedOnly(): void
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        ContentFactory::make()->treeNode(1, 1, null, 'root', '/', 1, true)->setField('type', 'ContentFolder')->persist();
        // 公開
        ContentFactory::make()->treeNode(2, 1, 1, 'public', '/public/', 2, false, 'public')->setField('type', 'ContentFolder')->persist();
        // 非公開
        ContentFactory::make()->treeNode(3, 1, 1, 'private', '/private/', 3, false, 'private')->setField('type', 'ContentFolder')
            ->setField('status', false)->persist();
        // 公開期間（終了）
        ContentFactory::make()->treeNode(4, 1, 1, 'ended', '/ended/', 4, false, 'ended')->setField('type', 'ContentFolder')
            ->setField('publish_end', '2000-01-01 00:00:00')->persist();
        // 公開期間（開始前）
        ContentFactory::make()->treeNode(5, 1, 1, 'future', '/future/', 5, false, 'future')->setField('type', 'ContentFolder')
            ->setField('publish_begin', '2100-01-01 00:00:00')->persist();
        // 非公開のフォルダの下のフォルダ（親に合わせて status が false になる）
        ContentFactory::make()->treeNode(6, 1, 3, 'child', '/private/child/', 6, false, 'child')->setField('type', 'ContentFolder')
            ->setField('status', false)->persist();
        TableRegistry::getTableLocator()->get('BaserCore.Contents')->recover();

        $controller = new SearchIndexesController($this->getRequest());
        $service = $this->getService(SearchIndexesServiceInterface::class);
        $frontService = $this->getService(SearchIndexesFrontServiceInterface::class);
        $searchIndexes = $controller->paginate($service->getIndex());
        $request = $this->getRequest()->withAttribute('currentSite', SiteFactory::get(1))->withQueryParams(['q' => 'test']);
        $vars = $frontService->getViewVarsForSearch($searchIndexes, $request);
        $this->assertEquals([2], array_keys($vars['contentFolders']));
    }

}
