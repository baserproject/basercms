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

use BaserCore\Service\DblogsServiceInterface;
use BcMcp\Mcp\BaseMcpTool;
use Cake\I18n\DateTime;

/**
 * 操作ログツールクラス
 *
 * 管理画面の「最近の動き」を取得する。追加、変更、削除はしない。
 */
class OperationLogsTool extends BaseMcpTool
{

    /**
     * MCP からの操作のログに保存する、コントローラー名
     *
     * @see BaseMcpTool::saveDblog()
     */
    private const MCP_CONTROLLER = 'McpProxy';

    /**
     * 操作ログのツールをサーバーに登録する
     *
     * @param \Mcp\Server\McpServer $server SDK のサーバー
     * @return \Mcp\Server\McpServer
     */
    public function registerTools(\Mcp\Server\McpServer $server): \Mcp\Server\McpServer
    {
        return $server->tool(
            name: 'getOperationLogs',
            description: '操作ログ（管理画面の「最近の動き」）を、新しい順に取得します。いつ、誰が、何をしたかを調べられます。'
                . '記録されているのは操作の概要で、変更前の内容は、一部の操作にしか残っていません。管理画面でログを削除した場合、それより前の操作は分かりません',
            callback: [$this, 'getOperationLogs'],
            outputSchema: self::OUTPUT_SCHEMA,
            annotations: self::ANNOTATION_READ,
            inputSchema: [
                'type' => 'object',
                'properties' => [
                    'keyword' => ['type' => 'string', 'description' => '記録の文章に含まれる言葉（ページのタイトルなど）'],
                    'userId' => ['type' => 'number', 'description' => '操作したユーザーのID'],
                    'from' => ['type' => 'string', 'description' => '期間の始まり（YYYY-MM-DD または YYYY-MM-DD HH:MM:SS）。この日時を含む'],
                    'to' => ['type' => 'string', 'description' => '期間の終わり（YYYY-MM-DD または YYYY-MM-DD HH:MM:SS）。この日時を含む。日付だけの場合は、その日の終わりまで'],
                    'onlyMcp' => ['type' => 'boolean', 'description' => 'true の場合、AI（MCP）からの操作だけに絞る（省略時は false）'],
                    'limit' => ['type' => 'number', 'description' => '取得件数（省略時は20件、最大100件）'],
                    'page' => ['type' => 'number', 'description' => 'ページ番号（省略時は1ページ目）'],
                ],
            ]
        );
    }

    /**
     * 権限チェック用のURLを取得する
     *
     * @param string $action アクション名
     * @param array $args 引数
     * @return array|false
     */
    public static function getPermissionUrl($action, $args = [])
    {
        return match ($action) {
            'getOperationLogs' => ['GET' => '/baser-core/dblogs/index.json'],
            default => false
        };
    }

    /**
     * 操作ログを取得する
     *
     * @param string|null $keyword 記録の文章に含まれる言葉
     * @param int|null $userId ユーザーID
     * @param string|null $from 期間の始まり
     * @param string|null $to 期間の終わり
     * @param bool|null $onlyMcp MCP からの操作だけに絞るかどうか
     * @param int|null $limit 取得件数
     * @param int|null $page ページ番号
     * @return array
     */
    public function getOperationLogs(
        ?string $keyword = null,
        ?int $userId = null,
        ?string $from = null,
        ?string $to = null,
        ?bool $onlyMcp = false,
        ?int $limit = 20,
        ?int $page = 1
    ): array
    {
        return $this->executeWithErrorHandling(function() use ($keyword, $userId, $from, $to, $onlyMcp, $limit, $page) {
            $limit = $this->clampLimit($limit);
            $page = max(1, (int)$page);

            $query = $this->getService(DblogsServiceInterface::class)->getIndex([]);
            if ((string)$keyword !== '') {
                // SQLite には既定のエスケープ文字がなく、「\」の扱いも DB によって違うため、「!」を明示する
                $query->where("Dblogs.message LIKE :keyword ESCAPE '!'")
                    ->bind(':keyword', '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $keyword) . '%', 'string');
            }
            if ($userId !== null) $query->where(['Dblogs.user_id' => $userId]);
            $from = $this->parseDate('from', $from, false);
            $to = $this->parseDate('to', $to, true);
            if ($from && $to && $from > $to) throw new \Exception('期間の始まり（from）が、終わり（to）より後になっています。');
            if ($from) $query->where(['Dblogs.created >=' => $from]);
            if ($to) $query->where(['Dblogs.created <=' => $to]);
            if ($onlyMcp) $query->where(['Dblogs.controller' => self::MCP_CONTROLLER]);

            $total = $query->count();
            $data = [];
            foreach($query->orderBy(['Dblogs.id' => 'DESC'])->limit($limit)->page($page)->all() as $dblog) {
                $data[] = [
                    'id' => $dblog->id,
                    'created' => $dblog->created?->format('Y-m-d H:i:s'),
                    'message' => (string)$dblog->message,
                    'userId' => $dblog->user_id,
                    // 削除されたユーザーの場合は、名前が分からない
                    'userName' => $dblog->user? $dblog->user->getDisplayName() : null,
                    'viaMcp' => $dblog->controller === self::MCP_CONTROLLER,
                ];
            }
            return $this->createSuccessResponse([
                'data' => $data,
                'pagination' => ['page' => $page, 'limit' => $limit, 'count' => count($data), 'total' => $total]
            ]);
        });
    }

    /**
     * 期間の指定を日時にする
     *
     * @param string $name 引数の名前
     * @param string|null $value 日付、または日時
     * @param bool $endOfDay 日付だけの場合に、その日の終わりとするかどうか
     * @return \Cake\I18n\DateTime|null
     * @throws \Exception
     */
    private function parseDate(string $name, ?string $value, bool $endOfDay): ?DateTime
    {
        if ((string)$value === '') return null;
        foreach(['Y-m-d', 'Y-m-d H:i:s', 'Y-m-d H:i'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!' . $format, $value);
            // 2月30日のような、存在しない日付を断る
            if (!$date || $date->format($format) !== $value) continue;
            $date = new DateTime($date);
            return ($format === 'Y-m-d' && $endOfDay)? $date->endOfDay() : $date;
        }
        throw new \Exception(sprintf('%s は、YYYY-MM-DD または YYYY-MM-DD HH:MM:SS の形で指定してください。', $name));
    }

}
