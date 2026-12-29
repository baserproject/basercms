<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) baserCMS Users Community <https://basercms.net/community/>
 *
 * @copyright       Copyright (c) baserCMS Users Community
 * @link            https://basercms.net baserCMS Project
 * @since           baserCMS v 3.0.6
 * @license         https://basercms.net/license/index.html
 */

namespace BaserCore\Test\TestCase\View\Helper;

use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\Error\BcException;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\View\BcFrontAppView;
use BaserCore\View\Helper\BcGoogleMapsHelper;
use BaserCore\View\Helper\BcTextHelper;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * text helper library.
 *
 * @property BcTextHelper $Helper
 * @property BcGoogleMapsHelper $BcGooglemaps
 */
class BcGooglemapsHelperTest extends BcTestCase
{

    use ScenarioAwareTrait;

    /**
     * set up
     */
    public function setUp(): void
    {
        parent::setUp();
//        $View = new View();
//        $this->BcGooglemaps = new BcGooglemapsHelper($View);
    }

    /**
     * tearDown
     *
     * @return void
     */
    public function tearDown(): void
    {
        unset($this->BcGooglemaps);
        parent::tearDown();
    }


    /**
     * Google マップ を読み込む
     *
     * @param string $address
     * @param int $width
     * @param int $height
     * @param string $expected 期待値
     * 2018/07/19 ryuring GoogleMapsAPIがAPIキー必須となった為コメントアウト
     * @todo 処理内容を変える等の検討が必要
     */
    public function testLoad()
//	public function testLoad($address, $width, $height, $expected)
    {
        $this->markTestIncomplete('このテストは、まだ実装されていません。');
//		ob_start();
//		$result = $this->BcGooglemaps->load($address, $width, $height);
//		$output = ob_get_clean();
//
//		if (!empty($address)) {
//			if ($result) {
//				$this->assertMatchesRegularExpression('/' . $expected . '/', $output, 'Google マップを正しく出力できません');
//			} else {
//				$this->markTestIncomplete('GoogleMapの情報の取得に失敗したため、テストをスキップします');
//			}
//
//		} else {
//			$this->assertMatchesRegularExpression('/' . $expected . '/', $output, 'Google マップを正しく出力できません');
//		}

    }

    /**
     * 読み込むスクリプトは Google Maps API に限定する
     */
    public function testLoad_restrictApiBaseUrl()
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $request = $this->getRequest('/')
            ->withAttribute('currentSite', $this->getTableLocator()->get('BaserCore.Sites')->get(1));
        $view = new BcFrontAppView($request);
        $view->setTheme('BcFront');
        $helper = new BcGoogleMapsHelper($view);
        $options = [
            'title' => 'test',
            'address' => 'test',
            'latitude' => '1',
            'longitude' => '1',
            'apiKey' => 'k&callback=x',
        ];

        // Google 以外の URL は既定の URL に置き換える
        $helper->load($options + ['apiBaseUrl' => '//example.com/test.js?']);
        $script = $view->fetch('script');
        $this->assertStringNotContainsString('example.com', $script);
        $this->assertStringContainsString('https://maps.google.com/maps/api/js?key=k%26callback%3Dx', $script);

        // Google Maps API の URL はそのまま利用できる
        $view->assign('script', '');
        $helper->load($options + ['apiBaseUrl' => 'https://maps.googleapis.com/maps/api/js']);
        $this->assertStringContainsString('https://maps.googleapis.com/maps/api/js?key=', $view->fetch('script'));
    }

    /**
     * 緯度・経度と住所の指定
     *
     * @dataProvider loadLocationDataProvider
     */
    public function testLoad_location($options, $expectedException)
    {
        $helper = $this->createHelper();
        if ($expectedException) $this->expectException(BcException::class);
        $helper->load($options + ['title' => 'test', 'apiKey' => 'k']);
        $script = $helper->getView()->fetch('script');
        $this->assertStringContainsString('data-latitude="33.5"', $script);
        $this->assertStringContainsString('data-longitude="130.4"', $script);
    }

    public static function loadLocationDataProvider()
    {
        return [
            '住所が空で緯度・経度を指定' => [['address' => '', 'latitude' => '33.5', 'longitude' => '130.4'], false],
            '住所が null で緯度・経度を指定' => [['address' => null, 'latitude' => '33.5', 'longitude' => '130.4'], false],
            '住所が空で緯度のみ指定' => [['address' => '', 'latitude' => '33.5'], true],
            '住所が空で経度のみ指定' => [['address' => '', 'longitude' => '130.4'], true],
            '住所も緯度・経度もない' => [['address' => ''], true],
        ];
    }

    /**
     * 吹き出しの内容の指定
     *
     * @dataProvider loadMarkerTextDataProvider
     */
    public function testLoad_markerText($markerText, $contains, $notContains)
    {
        $helper = $this->createHelper();
        $helper->load([
            'title' => 'タイトル',
            'address' => '福岡',
            'latitude' => '1',
            'longitude' => '1',
            'markerText' => $markerText,
            'apiKey' => 'k'
        ]);
        $script = html_entity_decode($helper->getView()->fetch('script'));
        $this->assertStringContainsString($contains, $script);
        $this->assertStringNotContainsString($notContains, $script);
    }

    public static function loadMarkerTextDataProvider()
    {
        return [
            '省略時は title と address から生成' => ['', '<span class="address">福岡</span>', '本社'],
            '指定した HTML を表示' => ['<strong class="name">本社</strong>', '<strong class="name">本社</strong>', '福岡</span>'],
            'イベント属性を除去' => ['本社<img src="x.png" onerror="alert(1)">', '本社<img src="x.png"', 'onerror'],
            'script タグを除去' => ['本社<script>alert(1)</script>', '本社', 'alert(1)'],
        ];
    }

    /**
     * テスト対象のヘルパーを生成する
     */
    private function createHelper(): BcGoogleMapsHelper
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $request = $this->getRequest('/')
            ->withAttribute('currentSite', $this->getTableLocator()->get('BaserCore.Sites')->get(1));
        $view = new BcFrontAppView($request);
        $view->setTheme('BcFront');
        return new BcGoogleMapsHelper($view);
    }

//	public static function loadDataProvider()
//	{
//		return [
//			['福岡', null, null, '<div id="map">'],
//			['福岡', 100, null, '<div id="map" style="width: 100px; height:px">'],
//			['福岡', null, 100, '<div id="map" style="width: px; height:100px">'],
//			['福岡', 100, 100, '<div id="map" style="width: 100px; height:100px">'],
//			['', 100, 100, '^$'],
//		];
//	}

}
