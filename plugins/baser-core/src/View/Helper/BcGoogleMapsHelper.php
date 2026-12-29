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

namespace BaserCore\View\Helper;

use BaserCore\Error\BcException;
use BaserCore\Utility\BcGmaps;
use BaserCore\Utility\BcSiteConfig;
use Cake\View\Helper;
use BaserCore\Event\BcEventDispatcherTrait;
use BaserCore\Annotation\UnitTest;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;

/**
 * GoogleMapヘルパー
 *
 * @property BcBaserHelper $BcBaser
 */
#[\AllowDynamicProperties]
class BcGoogleMapsHelper extends Helper
{

    /**
     * Trait
     */
    use BcEventDispatcherTrait;

    /**
     * ヘルパー
     *
     * @var array
     */
    public array $helpers = ['BaserCore.BcBaser'];

    /**
     * Google マップを取得する
     *
     * google_maps エレメントを読み込む。緯度と経度を指定しない場合は、住所から取得する。
     * テンプレートでは、$this->BcBaser->googleMaps() で呼び出す。
     *
     * @param array $options オプション
     *  - `title` : タイトル（初期値 : 現在のサイトのタイトル）
     *  - `address` : 住所（初期値 : システム基本設定の値）
     *  - `latitude` / `longitude` : 緯度と経度（初期値 : ''）
     *  - `width` : 横幅（初期値 : 600）
     *  - `height` : 高さ（初期値 : 400）
     *  - `zoom` : ズーム（初期値 : 16）
     *  - `mapId` : 地図を表示する要素の id 属性（初期値 : map）
     *  - `apiKey` : Google Maps の APIキー（初期値 : システム基本設定の値）
     *  ※ `markerText` は、`title` と `address` から生成するため指定しても反映されない
     * @return string Google マップの HTML
     * @throws BcException 住所も緯度・経度も指定されていない場合
     * @checked
     * @noTodo
     */
    public function load($options)
    {
        $options = array_merge([
            'title' => $this->getView()->getRequest()->getAttribute('currentSite')->title,
            'address' => BcSiteConfig::get('address'),
            'longitude' => '',
            'latitude' => '',
            'width' => 600,
            'height' => 400,
            'markerText' => '',
            'zoom' => 16,
            'mapId' => 'map',
            'apiKey' => BcSiteConfig::get('google_maps_api_key'),
            'apiBaseUrl' => 'https://maps.google.com/maps/api/js',
            'apiUrl' => null,
        ], $options);

        if (empty($options['address']) && empty($options['latitude'] && empty($options['longitude'])) ) {
            if(empty($options['address'])) {
                throw new BcException(__d('baser_core', 'システム基本設定で住所を指定するか、パラーメーター address を指定してください。'));
            }
        }
        if(empty($options['latitude']) || empty($options['longitude'])) {
            try {
                $location = $this->getLocation($options['address'], $options['apiKey']);
            } catch (\Throwable $e){
                $location = [];
            }
            if($location) $options = array_merge($options, $location);
        }
        // 読み込むスクリプトは Google Maps API に限定する
        // ショートコードの引数から任意の URL を読み込ませないため
        if (!preg_match('/\Ahttps:\/\/maps\.(google|googleapis)\.com\//', (string)$options['apiBaseUrl'])) {
            $options['apiBaseUrl'] = 'https://maps.google.com/maps/api/js';
        }
        $options['apiUrl'] = $options['apiBaseUrl'] . '?key=' . rawurlencode((string)$options['apiKey']);
        $options['markerText'] = $this->getMarker($options['title'], $options['address']);

        return $this->BcBaser->getElement('google_maps', $options);
    }

    /**
     * マーカーをクリックした際に表示する内容を取得する
     *
     * google_maps_marker エレメントを読み込む。
     *
     * @param string $title タイトル
     * @param string $address 住所
     * @return string マーカーの内容
     * @checked
     * @noTodo
     */
    public function getMarker(string $title, string $address)
    {
        return $this->BcBaser->getElement('google_maps_marker', [
            'title' => $title,
            'address' => $address
        ]);
    }

    /**
     * 住所から位置情報（緯度・経度）を取得する
     *
     * @param string $address 住所
     * @param string|null $apiKey Google Maps の APIキー
     * @return array|null 位置情報
     * @throws \Throwable
     * @checked
     * @noTodo
     */
    public function getLocation(string $address, ?string $apiKey)
    {
        try {
            $gmaps = new BcGmaps($apiKey);
            return $gmaps->getLocation($address);
        } catch (\Throwable $e) {
            throw $e;
        }
    }

}
