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

namespace BcCustomContent\Test\TestCase\View\Helper;

use BaserCore\Service\BcDatabaseServiceInterface;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BcCcRelated\View\Helper\BcCcRelatedHelper;
use BcCustomContent\Model\Entity\CustomField;
use BcCustomContent\Model\Entity\CustomLink;
use BcCustomContent\Service\CustomEntriesServiceInterface;
use BcCustomContent\Service\CustomTablesServiceInterface;
use Cake\View\View;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * BcCcRelatedHelperTest
 */
class BcCcRelatedHelperTest extends BcTestCase
{

    /**
     * Trait
     */
    use ScenarioAwareTrait;

    /**
     * 関連先のテーブルとエントリーを作成する
     *
     * @param string $type テーブルタイプ（1: コンテンツ / 2: マスタ）
     * @return array タイトルをキーにしたエントリーIDのリスト
     */
    private function createRelatedEntries(string $type): array
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loginAdmin($this->getRequest('/baser/admin'));
        $this->getService(CustomTablesServiceInterface::class)->create([
            'id' => 1,
            'name' => 'related',
            'title' => '関連先',
            'type' => $type,
            'display_field' => 'title',
            'has_child' => 0
        ]);
        $entriesService = $this->getService(CustomEntriesServiceInterface::class);
        $entriesService->setup(1);
        $ids = [];
        foreach([
            'OPEN' => [true, null, null],
            'CLOSED' => [false, null, null],
            'ENDED' => [true, '2020-01-01 00:00:00', '2021-01-01 00:00:00'],
            'BEFORE' => [true, '2099-01-01 00:00:00', null],
        ] as $title => [$status, $begin, $end]) {
            $ids[$title] = $entriesService->create([
                'custom_table_id' => 1,
                'title' => $title,
                'name' => '',
                'status' => $status,
                'publish_begin' => $begin,
                'publish_end' => $end,
                'published' => '2020-01-01 00:00:00',
                'creator_id' => 1
            ])->id;
        }
        return $ids;
    }

    /**
     * 関連データのリンクを作成する
     *
     * @return CustomLink
     */
    private function createLink(): CustomLink
    {
        return new CustomLink([
            'name' => 'related',
            'custom_field' => new CustomField([
                'type' => 'BcCcRelated',
                'meta' => ['BcCcRelated' => [
                    'custom_table_id' => 1,
                    'filter_name' => '',
                    'filter_value' => '',
                    'display_type' => 'select'
                ]]
            ])
        ]);
    }

    /**
     * 関連先のテーブルタイプとURLごとに、表示対象のエントリーを確認する
     *
     * @dataProvider displayEntriesDataProvider
     */
    public function test_displayEntries(string $type, string $url, array $expected)
    {
        $ids = $this->createRelatedEntries($type);
        $helper = new BcCcRelatedHelper(new View($this->getRequest($url)));
        $link = $this->createLink();

        // 検索欄の選択肢
        $control = $helper->searchControl($link);
        foreach(array_keys($ids) as $title) {
            $this->assertSame(in_array($title, $expected), str_contains($control, '>' . $title . '</option>'), $title);
        }

        // 値の表示（単一）
        foreach($ids as $title => $id) {
            $this->assertSame(in_array($title, $expected)? $title : '', $helper->get($id, $link), $title);
        }

        // 値の表示（複数）
        $this->assertSame(implode(' / ', $expected), $helper->get(array_values($ids), $link));
        $this->assertSame($expected, $helper->get(array_values($ids), $link, ['getRelatedBody' => true]));

        // 表示対象がない場合
        if (!in_array('CLOSED', $expected)) {
            $this->assertSame('', $helper->get([$ids['CLOSED']], $link));
        }
    }

    public static function displayEntriesDataProvider(): array
    {
        $all = ['OPEN', 'CLOSED', 'ENDED', 'BEFORE'];
        return [
            'コンテンツタイプ・公開側' => ['1', '/', ['OPEN']],
            'コンテンツタイプ・管理画面' => ['1', '/baser/admin/bc-custom-content/custom_entries/index/1', $all],
            'マスタタイプ・公開側' => ['2', '/', $all],
        ];
    }

    /**
     * tearDown
     */
    public function tearDown(): void
    {
        $this->getService(BcDatabaseServiceInterface::class)->dropTable('custom_entry_1_related');
        parent::tearDown();
    }

}
