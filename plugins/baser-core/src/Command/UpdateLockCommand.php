<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.4.4
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BaserCore\Command;

use BaserCore\Annotation\Checked;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\UnitTest;
use BaserCore\Error\BcException;
use BaserCore\Utility\BcReleaseLock;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;

/**
 * UpdateLockCommand
 *
 * 開発レポジトリの composer.lock を最新にする。リリースのタグを付ける前に実行する
 */
class UpdateLockCommand extends Command
{

    /**
     * buildOptionParser
     *
     * @param ConsoleOptionParser $parser
     * @return ConsoleOptionParser
     * @checked
     * @noTodo
     * @unitTest
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser->setDescription(__d('baser_core', 'composer.lock と {0} を最新にします。リリースのタグを付ける前に実行してください。', BcReleaseLock::LOCK_PHP82));
    }

    /**
     * execute
     *
     * @param Arguments $args
     * @param ConsoleIo $io
     * @return int|void|null
     * @checked
     * @noTodo
     */
    public function execute(Arguments $args, ConsoleIo $io)
    {
        try {
            BcReleaseLock::updateFiles();
        } catch (BcException $e) {
            $io->error($e->getMessage());
            $this->abort();
        }
        $io->out(__d('baser_core', 'composer.lock と {0} を更新しました。composer install とテストを実行してから、コミットしてください。', BcReleaseLock::LOCK_PHP82));
    }

}
