<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.4.0
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcBurgerEditor\Test\TestCase\Event;

use App\Controller\ErrorController;
use BaserCore\TestSuite\BcTestCase;
use BcBurgerEditor\Event\BcBurgerEditorControllerEventListener;
use Cake\Controller\Controller;
use Cake\Core\Plugin;
use Cake\Event\Event;
use Cake\Routing\Router;

/**
 * BcBurgerEditorControllerEventListenerTest
 */
class BcBurgerEditorControllerEventListenerTest extends BcTestCase
{

    /**
     * @var BcBurgerEditorControllerEventListener
     */
    public $BcBurgerEditorControllerEventListener;

    /**
     * setUp
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->BcBurgerEditorControllerEventListener = new BcBurgerEditorControllerEventListener();
    }

    /**
     * tearDown
     */
    public function tearDown(): void
    {
        unset($this->BcBurgerEditorControllerEventListener);
        parent::tearDown();
    }

    /**
     * test イベントリスナーのクラス名がコアプラグインの規約に沿っている
     *
     * BcEvent::registerPluginEvent() は「プラグイン名＋レイヤー名＋EventListener」という
     * ファイル名でのみリスナーを探索するため、名前がずれると警告もなく登録されなくなる
     *
     * @param string $layer
     * @dataProvider eventListenerLayerDataProvider
     */
    public function test_eventListenerClassName($layer)
    {
        $path = Plugin::path('BcBurgerEditor') . 'src' . DS . 'Event' . DS . 'BcBurgerEditor' . $layer . 'EventListener.php';
        $this->assertFileExists($path, "BcEvent::registerPluginEvent() が探索するファイル名と一致していません");
        $this->assertTrue(class_exists('\BcBurgerEditor\Event\BcBurgerEditor' . $layer . 'EventListener'));
    }

    public static function eventListenerLayerDataProvider()
    {
        return [
            ['Controller'],
            ['View'],
        ];
    }

    /**
     * test implementedEvents
     */
    public function test_implementedEvents()
    {
        $this->assertArrayHasKey('Controller.initialize', $this->BcBurgerEditorControllerEventListener->implementedEvents());
    }

    /**
     * test initialize
     *
     * 対象外のアクションでもヘルパーは追加される
     */
    public function test_initialize_addsHelper()
    {
        $request = $this->getRequest('/baser/admin/baser-core/users/index');
        Router::setRequest($request);
        $controller = new Controller($request);
        $event = new Event('Controller.initialize', $controller);

        $this->BcBurgerEditorControllerEventListener->initialize($event);

        $helpers = $controller->viewBuilder()->getHelpers();
        $this->assertArrayHasKey('BurgerEditor', $helpers);
        $this->assertSame('BcBurgerEditor.BurgerEditor', $helpers['BurgerEditor']['className']);
    }

    /**
     * FormProtection 付きのコントローラーで initialize を実行し、コントローラーを返す
     *
     * @param string $url リクエスト URL
     * @return Controller
     */
    private function runInitialize(string $url): Controller
    {
        $request = $this->getRequest($url);
        Router::setRequest($request);
        $controller = new Controller($request);
        $controller->loadComponent('FormProtection');
        $this->BcBurgerEditorControllerEventListener->initialize(new Event('Controller.initialize', $controller));
        return $controller;
    }

    /**
     * test initialize
     *
     * エディタを使う編集画面では、エディタが出力する入力要素を FormProtection の検証対象から除外する
     * （検証そのものは有効なまま）
     *
     * @dataProvider editorActionDataProvider
     */
    public function test_initialize_unlocksEditorFields(string $url)
    {
        $controller = $this->runInitialize($url);

        $unlocked = $controller->FormProtection->getConfig('unlockedFields');
        // エディタのテンプレートが出力する入力要素
        $this->assertContains('bge-path', $unlocked);
        // BurgerEditor 3.6.0 から、エディタは JS でフォームに input を追加しないため、固定の項目は持たない
        $this->assertNotContains('data.Page.contents_tmp', $unlocked);
        $this->assertNotContains('data.BlogPost.detail_tmp', $unlocked);
        $this->assertNotFalse($controller->FormProtection->getConfig('validate'));
    }

    public static function editorActionDataProvider()
    {
        return [
            'pages add' => ['/baser/admin/baser-core/pages/add/1'],
            'pages edit' => ['/baser/admin/baser-core/pages/edit/1'],
            'blog posts add' => ['/baser/admin/bc-blog/blog_posts/add/1'],
            'blog posts edit' => ['/baser/admin/bc-blog/blog_posts/edit/1/1'],
            'custom entries add' => ['/baser/admin/bc-custom-content/custom_entries/add/1'],
            'custom entries edit' => ['/baser/admin/bc-custom-content/custom_entries/edit/1/1'],
        ];
    }

    /**
     * test initialize
     *
     * エディタを使わない画面では、FormProtection の検証対象を除外しない
     */
    public function test_initialize_doesNotUnlockOtherActions()
    {
        $controller = $this->runInitialize('/baser/admin/baser-core/users/index');

        $this->assertEmpty($controller->FormProtection->getConfig('unlockedFields'));
    }

    /**
     * test initialize
     *
     * エラー画面（ErrorController）には、ヘルパーを追加しない
     */
    public function test_initialize_skipsErrorController()
    {
        $request = $this->getRequest('/baser/admin/baser-core/pages/edit/1');
        Router::setRequest($request);
        $controller = new ErrorController($request);

        $this->BcBurgerEditorControllerEventListener->initialize(new Event('Controller.initialize', $controller));

        $this->assertArrayNotHasKey('BurgerEditor', $controller->viewBuilder()->getHelpers());
    }

}
