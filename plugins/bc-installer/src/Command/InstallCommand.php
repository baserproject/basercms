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

namespace BcInstaller\Command;

use BaserCore\Error\BcException;
use BaserCore\Service\SiteConfigsServiceInterface;
use BaserCore\Utility\BcApiUtil;
use BaserCore\Utility\BcContainerTrait;
use BaserCore\Utility\BcUtil;
use BcInstaller\Service\InstallationsService;
use BcInstaller\Service\InstallationsServiceInterface;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Core\Configure;
use BaserCore\Annotation\UnitTest;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;

/**
 * InstallCommand
 *
 * bin/cake install https://localhost "管理者メールアドレス" "管理者パスワード" "データベース名" --datasource "データベースの種類" --host "DBホスト名" --username="DBユーザー名" --password="DBパスワード"
 *
 * example) default db MySQL
 * bin/cake install https://localhost webmaster@example.org basercms basercms --host localhost --username root --password root
 */
class InstallCommand extends Command
{

    /**
     * Trait
     */
    use BcContainerTrait;

    /**
     * buildOptionParser
     *
     * @param \Cake\Console\ConsoleOptionParser $parser
     * @return \Cake\Console\ConsoleOptionParser
     * @checked
     * @noTodo
     * @unitTest
     */
    protected function buildOptionParser(\Cake\Console\ConsoleOptionParser $parser): \Cake\Console\ConsoleOptionParser
    {
        $parser->addArgument('siteurl', [
            'help' => __d('baser_core', 'サイトURL'),
            'default' => '',
            'required' => true
        ])->addArgument('adminemail', [
            'help' => __d('baser_core', '管理者メールアドレス'),
            'default' => '',
            'required' => true
        ])->addArgument('adminpassword', [
            'help' => __d('baser_core', '管理者パスワード'),
            'default' => '',
            'required' => true
        ])->addArgument('database', [
            'help' => __d('baser_core', 'データベース名'),
            'default' => 'basercms',
            'required' => true
        ]);

        $parser->addOption('datasource', [
            'help' => __d('baser_core', 'データベースタイプ ( mysql or postgres or sqlite )'),
            'default' => 'mysql',
        ])->addOption('host', [
            'help' => __d('baser_core', 'データベースホスト名'),
            'default' => 'localhost',
        ])->addOption('username', [
            'help' => __d('baser_core', 'データベースログインユーザー名'),
            'default' => '',
        ])->addOption('password', [
            'help' => __d('baser_core', 'データベースログインパスワード'),
            'default' => '',
        ])->addOption('prefix', [
            'help' => __d('baser_core', 'データベーステーブルプレフィックス'),
            'default' => ''
        ])->addOption('port', [
            'help' => __d('baser_core', 'データベースポート番号'),
            'default' => ''
        ])->addOption('baseurl', [
            'help' => __d('baser_core', 'ベースとなるURL'),
            'default' => '/'
        ])->addOption('sitename', [
            'help' => __d('baser_core', 'サイト名'),
            'default' => 'My Site'
        ])->addOption('data', [
            'help' => __d('baser_core', '初期データパターン'),
            'default' => Configure::read('BcApp.defaultFrontTheme') . '.default'
        ]);
        return $parser;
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
            $dbConfig = $this->getDbParams($args);
        } catch (BcException $e) {
            $io->err($e->getMessage());
            return;
        }

        if (BcUtil::isInstalled()) {
            $io->err(__d('baser_core', '既にインストール済です。 cake install reset を実行してください。'));
            return;
        }
        if (!BcUtil::isInstallMode()) {
            $io->err(__d('baser_core', 'baserCMSのインストールを行うには、.env の　INSTALL_MODE を true に設定する必要があります。'));
            return;
        }
        // 画面のインストーラーと同じく、.env が無ければ .env.example から作成する
        // .env が無いと、インストール後に INSTALL_MODE などを書き込めない
        if (!$this->createEnvFile()) {
            $io->err(__d('baser_core', '.env ファイルを作成できませんでした。config/.env.example を config/.env としてコピーしてから実行してください。'));
            return;
        }
        if (!$this->install($args, $io, $dbConfig)) {
            $io->err(__d('baser_core', 'baserCMSのインストールに失敗しました。ログファイルを確認してください。'));
        }

        $siteConfigsService = $this->getService(SiteConfigsServiceInterface::class);
        if (!$siteConfigsService->putEnv('INSTALL_MODE', 'false')) {
            $io->warning(__d('baser_core', '.env の INSTALL_MODE を false に変更できませんでした。手動で変更してください。'));
        }

        BcUtil::clearAllCache();
        $io->out(__d('baser_core', 'baserCMSのインストールが完了しました。'));
    }

    /**
     * .env ファイルが無ければ .env.example から作成する
     *
     * @param string $configPath config ディレクトリのパス
     * @return bool .env が存在する状態になれば true
     * @checked
     * @noTodo
     * @unitTest
     */
    public function createEnvFile(string $configPath = CONFIG): bool
    {
        if (file_exists($configPath . '.env')) return true;
        if (!file_exists($configPath . '.env.example')) return false;
        return copy($configPath . '.env.example', $configPath . '.env');
    }

    /**
     * インストール実行
     *
     * @param Arguments $args
     * @param ConsoleIo $io
     * @param array $dbConfig
     * @return bool
     * @checked
     */
    public function install(Arguments $args, ConsoleIo $io, array $dbConfig)
    {
        $siteUrl = $args->getArgument('siteurl');
        if (!preg_match('/\/$/', $siteUrl)) $siteUrl .= '/';
        // TODO ucmitz baseUrl 未実装
//        if ($args->getOption('baseurl')) {
//            $baseUrl = $args->getOption('baseurl');
//        } else {
//            $baseUrl = '';
//        }

        /** @var InstallationsService $service */
        $service = $this->getService(InstallationsServiceInterface::class);
        $service->BcDatabase->connectDb($dbConfig);

        // Construction db
        $service->BcDatabase->deleteTables('default', $dbConfig);
        $service->constructionDb($dbConfig, $args->getOption('data'));

        // Init admin
        $service->setAdminEmailAndVersion($args->getArgument('adminemail'));
        $service->setSiteName($args->getOption('sitename'));
        $service->addDefaultUser([
            'password_1' => $args->getArgument('adminpassword'),
            'password_2' => $args->getArgument('adminpassword'),
            'email' => $args->getArgument('adminemail')
        ]);

        // Init files
        $service->createInstallFile($dbConfig);
        BcApiUtil::createJwt();

        // Init db
        $service->createDefaultFiles();
        $service->deployEditorTemplateImage();
        $service->executeDefaultUpdates();
        $service->buildPermissions();
        $siteConfigsService = $this->getService(SiteConfigsServiceInterface::class);
        $siteConfigsService->putEnv('SITE_URL', $siteUrl);
        if ($dbConfig['datasource'] === 'postgres') {
            $service->BcDatabase->updateSequence();
        }
        return true;
    }

    /**
     * パラメーターからDBの設定を取得する
     *
     * @param Arguments $args
     * @return bool[]|int[]|null[]|string[]
     * @throws BcException
     * @checked
     * @noTodo
     */
    protected function getDbParams(Arguments $args)
    {
        $dbConfig = [
            'datasource' => '',
            'host' => '',
            'database' => $args->getArgument('database'),
            'username' => '',
            'password' => '',
            'prefix' => '',
            'port' => '',
            'persistent' => false,
            'schema' => '',
            'encoding' => ''
        ];

        // 必要なキーだけマージ
        foreach($dbConfig as $key => $value) {
            if ($args->hasOption($key)) {
                $dbConfig[$key] = $args->getOption($key);
            }
        }

        $drivers = ['mysql', 'postgres', 'sqlite'];
        if (!in_array($dbConfig['datasource'], $drivers)) {
            throw new BcException(__d('baser_core', 'データベースタイプは{0}のいずれかを指定してください。', implode(' / ', $drivers)));
        }

        switch($dbConfig['datasource']) {
            case 'mysql':
                $dbConfig['encoding'] = 'utf8mb4';
                break;
            case 'postgres':
            case 'sqlite':
            default:
                $dbConfig['encoding'] = 'utf8';
                break;
        }

        if ((!$dbConfig['username'] || !$dbConfig['password'] || !$dbConfig['host']) &&
            ($dbConfig['datasource'] == 'mysql' || $dbConfig['datasource'] == 'postgres')) {
            throw new BcException(__d('baser_core', '{0} の場合は、host / username / password をオプションで指定する必要があります。', $dbConfig['datasource']));
        }
        if (empty($localhost['port'])) {
            if ($dbConfig['datasource'] === 'mysql') {
                $dbConfig['port'] = '3306';
            } elseif ($dbConfig['datasource'] === 'postgres') {
                $dbConfig['port'] = '5432';
            }
        }
        if (empty($dbConfig['database'])) return false;
        if ($dbConfig['datasource'] == 'postgres') $dbConfig['schema'] = 'public';
        /** @var InstallationsService $service */
        $service = $this->getService(InstallationsServiceInterface::class);
        $dbConfig['database'] = $service->getRealDbName($dbConfig['datasource'], $dbConfig['database']);
        $dbConfig['driver'] = $service->BcDatabase->getDatasourceName($dbConfig['datasource']);
        return $dbConfig;
    }

}
