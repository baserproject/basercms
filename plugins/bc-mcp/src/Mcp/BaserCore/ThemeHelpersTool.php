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
use BcMcp\Lib\ThemeHelperInspector;
use BcMcp\Mcp\AdminOnlyTrait;
use BcMcp\Mcp\BaseMcpTool;

/**
 * テーマ用ヘルパーツールクラス
 *
 * テーマのテンプレートで使えるヘルパーのメソッドを、動いているサイトのコードから調べる。
 */
class ThemeHelpersTool extends BaseMcpTool
{

    use AdminOnlyTrait;

    /**
     * 一度に調べられる数
     */
    private const MAX_NAMES = 50;

    /**
     * テーマ用ヘルパーのツールをサーバーに登録する
     *
     * @param \Mcp\Server\McpServer $server SDK のサーバー
     * @return \Mcp\Server\McpServer
     */
    public function registerTools(\Mcp\Server\McpServer $server): \Mcp\Server\McpServer
    {
        return $server->tool(
            name: 'getThemeHelpers',
            description: 'テーマのテンプレートで使えるヘルパーのメソッドを、このサイトのコードから調べます。テンプレートを書く前に、メソッドの有無と引数を確かめられます。'
                . 'names に「BcBaser.widgetArea」のように指定すると、使えるかどうか（status）、引数、説明を返します。「BcBaser」だけを指定すると、メソッドの一覧を返します。'
                . 'keyword を指定すると、どの画面でも使えるメソッドを、名前と説明から探します。'
                . 'status は、available（使える）、needsLoad（load の1行を書けば使える）、needsPlugin（プラグインの有効化が必要。MCP ではできないため、利用者に依頼する）、missing（存在しない）、unknown（判定できない）です。'
                . '使えるのは、システム管理グループのユーザーが許可した連携だけです',
            callback: [$this, 'getThemeHelpers'],
            outputSchema: self::OUTPUT_SCHEMA,
            annotations: self::ANNOTATION_READ,
            inputSchema: [
                'type' => 'object',
                'properties' => [
                    'names' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                        'description' => '調べる名前（最大' . self::MAX_NAMES . '件。例: ["BcBaser.blogPosts", "BcTime.format"]）'
                    ],
                    'keyword' => ['type' => 'string', 'description' => 'メソッドを探す言葉（例: パンくず）'],
                    'theme' => ['type' => 'string', 'description' => 'テーマ名。テーマ専用のヘルパーを調べる場合に指定する（省略時はメインサイトのテーマ）'],
                    'limit' => ['type' => 'number', 'description' => 'keyword で返す件数（省略時は20件、最大100件）'],
                ],
            ]
        );
    }

    /**
     * 権限チェック用のURLを取得する
     *
     * ヘルパーを調べる管理 API はないため、テーマの閲覧で判定する。
     * アクセスルールで許可していても、システム管理グループ以外は executeForAdmin() で断る。
     *
     * @param string $action アクション名
     * @param array $args 引数
     * @return array|false
     */
    public static function getPermissionUrl($action, $args = [])
    {
        return match ($action) {
            'getThemeHelpers' => ['GET' => '/baser-core/themes/index.json'],
            default => false
        };
    }

    /**
     * テーマで使えるヘルパーを調べる
     *
     * @param array|null $names 調べる名前
     * @param string|null $keyword 探す言葉
     * @param string|null $theme テーマ名
     * @param int|null $limit 件数
     * @return array
     */
    public function getThemeHelpers(?array $names = null, ?string $keyword = null, ?string $theme = null, ?int $limit = 20): array
    {
        return $this->executeForAdmin(function() use ($names, $keyword, $theme, $limit) {
            $keyword = trim((string)$keyword);
            if (!$names && $keyword === '') throw new \Exception('names か keyword のどちらかを指定してください。');
            if (count((array)$names) > self::MAX_NAMES) throw new \Exception(sprintf('names に指定できるのは、%s件までです。', self::MAX_NAMES));

            $inspector = new ThemeHelperInspector($this->resolveTheme($theme));
            $result = [];
            foreach((array)$names as $name) {
                $parsed = ThemeHelperInspector::parseName((string)$name);
                $result['helpers'][] = $parsed
                    ? $inspector->inspect(...$parsed)
                    : ['name' => (string)$name, 'status' => ThemeHelperInspector::MISSING, 'message' => '「BcBaser.widgetArea」の形で指定してください。'];
            }
            if ($keyword !== '') {
                $found = $inspector->search($keyword);
                $limit = $this->clampLimit($limit);
                $result['found'] = array_slice($found, 0, $limit);
                $result['pagination'] = ['limit' => $limit, 'count' => count($result['found']), 'total' => count($found)];
            }
            return $this->createSuccessResponse($result);
        });
    }

    /**
     * テーマ名を確かめる
     *
     * @param string|null $theme テーマ名
     * @return string
     * @throws \Exception
     */
    private function resolveTheme(?string $theme): string
    {
        if ((string)$theme === '') return BcUtil::getRootTheme();
        if (!in_array($theme, BcUtil::getAllThemeList(), true)) throw new \Exception(sprintf('テーマ「%s」はありません。', $theme));
        return $theme;
    }

}
