<?php
declare(strict_types=1);
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcMcp\Mcp\BaserCore;

use BaserCore\Utility\BcUtil;
use BcMcp\Lib\ThemeChecker;
use BcMcp\Mcp\AdminOnlyTrait;
use BcMcp\Mcp\BaseMcpTool;
use Cake\ORM\TableRegistry;

/**
 * テーマの前提チェックツールクラス
 *
 * テーマに必要なもののうち、サイトに足りないものを返す。テーマもサイトも変更しない。
 */
class ThemeCheckTool extends BaseMcpTool
{

    use AdminOnlyTrait;

    /**
     * 一度に調べられる数
     */
    private const MAX_ITEMS = 100;

    /**
     * テーマの前提チェックのツールをサーバーに登録する
     *
     * @param \Mcp\Server\McpServer $server SDK のサーバー
     * @return \Mcp\Server\McpServer
     */
    public function registerTools(\Mcp\Server\McpServer $server): \Mcp\Server\McpServer
    {
        return $server->tool(
            name: 'checkTheme',
            description: 'テーマに必要なもののうち、サイトに足りないものを調べます。何も変更しません。サイトに適用する前のテーマも調べられます。'
                . 'テーマのコードから、存在しないヘルパーのメソッド、見つからないエレメント、有効になっていないプラグインを、サイトの設定から、テーマにないテンプレートを使うページを探します。'
                . 'テーマが前提にするページ、プラグイン、データベースの項目があれば、contents、plugins、fields に指定すると、あわせて確かめます。'
                . 'fixBy が ai の問題は、fix に従ってテーマのファイルかサイトの設定を直してください。human の問題は MCP ではできないため、fix の内容を利用者に依頼してください。'
                . 'コードを実行せずに調べるため、見た目や動作は diagnosePage で確かめてください。使えるのは、システム管理グループのユーザーが許可した連携だけです',
            callback: [$this, 'checkTheme'],
            outputSchema: self::OUTPUT_SCHEMA,
            annotations: self::ANNOTATION_READ,
            inputSchema: [
                'type' => 'object',
                'properties' => [
                    'theme' => ['type' => 'string', 'description' => 'テーマ名（省略時は、サイトに適用しているテーマ）'],
                    'siteId' => ['type' => 'number', 'description' => 'テーマを使うサイトのID（省略時はメインサイト）'],
                    'contents' => [
                        'type' => 'array',
                        'description' => 'テーマが前提にするページ',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'url' => ['type' => 'string', 'description' => 'サイト内のURL（例: /service/）'],
                                'type' => ['type' => 'string', 'description' => '種類（Page、ContentFolder、BlogContent、MailContent、CustomContent など。省略可）'],
                            ],
                            'required' => ['url']
                        ]
                    ],
                    'plugins' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'テーマが前提にするプラグイン名（例: ["BcSeo"]）'],
                    'fields' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'テンプレートで参照するデータベースの項目（例: ["BlogPosts.title", "Contents.eyecatch"]）'],
                ],
            ]
        );
    }

    /**
     * 権限チェック用のURLを取得する
     *
     * テーマを調べる管理 API はないため、テーマの閲覧で判定する。
     * アクセスルールで許可していても、システム管理グループ以外は executeForAdmin() で断る。
     *
     * @param string $action アクション名
     * @param array $args 引数
     * @return array|false
     */
    public static function getPermissionUrl($action, $args = [])
    {
        return match ($action) {
            'checkTheme' => ['GET' => '/baser-core/themes/index.json'],
            default => false
        };
    }

    /**
     * テーマに必要なもののうち、サイトに足りないものを調べる
     *
     * @param string|null $theme テーマ名
     * @param int|null $siteId サイトID
     * @param array|null $contents 必要なコンテンツ
     * @param array|null $plugins 必要なプラグイン
     * @param array|null $fields 参照する項目
     * @return array
     */
    public function checkTheme(
        ?string $theme = null,
        ?int $siteId = null,
        ?array $contents = null,
        ?array $plugins = null,
        ?array $fields = null
    ): array
    {
        return $this->executeForAdmin(function() use ($theme, $siteId, $contents, $plugins, $fields) {
            foreach([$contents, $plugins, $fields] as $items) {
                if (count((array)$items) > self::MAX_ITEMS) throw new \Exception(sprintf('contents、plugins、fields に指定できるのは、それぞれ%s件までです。', self::MAX_ITEMS));
            }
            $sites = TableRegistry::getTableLocator()->get('BaserCore.Sites');
            $site = $siteId? $sites->find()->where(['Sites.id' => $siteId])->first() : $sites->getRootMain();
            if (!$site) throw new \Exception(sprintf('ID %s のサイトはありません。', $siteId));
            $applied = $site->theme ?: BcUtil::getRootTheme();
            if ((string)$theme === '') $theme = $applied;
            if (!in_array($theme, BcUtil::getAllThemeList(), true)) throw new \Exception(sprintf('テーマ「%s」はありません。', $theme));

            $checker = new ThemeChecker($theme, $site);
            $fileCount = $checker->checkCode();
            $checker->checkTemplates();
            $checker->checkPlugins((array)$plugins);
            $checker->checkContents(array_map(fn($content) => (array)$content, (array)$contents));
            $checker->checkFields((array)$fields);
            $problems = $checker->getProblems();
            return $this->createSuccessResponse([
                'theme' => $theme,
                'siteId' => $site->id,
                'applied' => $theme === $applied,
                'checkedFiles' => $fileCount,
                'ok' => !array_filter($problems, fn($problem) => $problem['level'] === 'error'),
                'problems' => $problems,
            ]);
        });
    }

}
