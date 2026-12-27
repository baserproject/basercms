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

namespace BcMcp\Command;

use BcMcp\Mcp\McpStdioRunner;
use BcMcp\OAuth2\Repository\OAuth2UserRepository;
use Cake\Console\Arguments;
use Cake\Console\BaseCommand;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;

/**
 * MCP サーバーを標準入出力で動かすコマンド
 *
 * 開発環境の baserCMS に、手元の AI アプリからつなぐために使う。
 * AI アプリの設定に登録しておくと、AI アプリが起動と終了を行う。
 */
class ServerCommand extends BaseCommand
{

    /**
     * オプションを定義する
     *
     * @param \Cake\Console\ConsoleOptionParser $parser
     * @return \Cake\Console\ConsoleOptionParser
     */
    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return parent::buildOptionParser($parser)
            ->setDescription('MCP サーバーを標準入出力で動かします。AI アプリの設定に登録して使います。')
            ->addOption('user', [
                'help' => '操作者のユーザーID。このユーザーの権限で動きます。',
                'required' => true,
            ]);
    }

    /**
     * MCP サーバーを動かす
     *
     * @param \Cake\Console\Arguments $args
     * @param \Cake\Console\ConsoleIo $io
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $userId = (string)$args->getOption('user');
        if (!ctype_digit($userId) || !OAuth2UserRepository::isActiveUser($userId)) {
            $io->err('--user に、有効なユーザーの ID を指定してください。');
            return self::CODE_ERROR;
        }

        // 標準出力は MCP の通信だけに使う。ほかの出力が混ざると接続が壊れるため、
        // ログ・PHP の警告・echo は標準出力に出さない
        $io->setLoggers(false);
        ini_set('display_errors', 'stderr');
        ob_start(function(string $buffer): string {
            fwrite(STDERR, $buffer);
            return '';
        }, 1);
        try {
            $this->createRunner((int)$userId)->run();
        } finally {
            ob_end_clean();
        }
        return self::CODE_SUCCESS;
    }

    /**
     * 実行するサーバーを作成する
     *
     * @param int $userId 操作者のユーザーID
     * @return \BcMcp\Mcp\McpStdioRunner
     */
    protected function createRunner(int $userId): McpStdioRunner
    {
        return new McpStdioRunner($userId);
    }

}
