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

namespace BaserCore\Test\TestCase\Controller;

use BaserCore\Service\PluginsService;
use BaserCore\Service\PluginsServiceInterface;
use BaserCore\Service\SiteConfigsService;
use BaserCore\Service\SiteConfigsServiceInterface;
use BaserCore\Service\TwoFactorAuthenticationsServiceInterface;
use BaserCore\Test\Factory\SiteConfigFactory;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Utility\BcDbUpdateKey;
use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\ORM\TableRegistry;
use Cake\Utility\Security;
use Cake\TestSuite\IntegrationTestTrait;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;

/**
 * DbUpdateControllerTest
 *
 * 注意：実際の PluginsService::update() が実行されないよう、
 * サービスに到達し得るテストでは必ず mockService で update を差し替えること。
 */
class DbUpdateControllerTest extends BcTestCase
{

    use IntegrationTestTrait;
    use ScenarioAwareTrait;

    /**
     * 正しいキー
     * @var string
     */
    protected string $key;

    /**
     * テスト用のクライアント IP
     * @var string
     */
    protected string $ip = '192.0.2.1';

    /**
     * テスト用のキーファイル（TMP 配下。config/ には作らない）
     * @var string
     */
    protected string $keyFile = TMP . 'db_update_key_test.php';

    /**
     * Set up
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->setKeyStatic('file', $this->keyFile);
        $this->setKeyStatic('deleter', null);
        $this->key = str_repeat('a', 32);
        $this->setKey($this->key);
        $this->configRequest(['environment' => ['REMOTE_ADDR' => $this->ip]]);
        Cache::delete('db_update_failures_' . md5($this->ip), '_bc_update_');
    }

    /**
     * Tear down
     */
    public function tearDown(): void
    {
        Cache::delete('db_update_failures_' . md5($this->ip), '_bc_update_');
        putenv('DB_UPDATE_KEY');
        unset($_ENV['DB_UPDATE_KEY'], $_SERVER['DB_UPDATE_KEY']);
        putenv('HASH_TYPE');
        unset($_ENV['HASH_TYPE'], $_SERVER['HASH_TYPE']);
        if (file_exists($this->keyFile)) {
            unlink($this->keyFile);
        }
        $this->setKeyStatic('file', null);
        $this->setKeyStatic('deleter', null);
        $this->setKeyStatic('usedReader', null);
        Configure::write('BcApp.twoFactorAuthenticationCodeAllowTime', 10);
        parent::tearDown();
    }

    /**
     * BcDbUpdateKey の static プロパティを設定する（キーファイルのパス・削除の処理の差し替え）
     */
    protected function setKeyStatic(string $name, $value): void
    {
        (new \ReflectionProperty(BcDbUpdateKey::class, $name))->setValue(null, $value);
    }

    /**
     * キーを設定する
     *
     * TMP 配下のキーファイルに書き込む。空文字の場合はファイルを削除する。
     *
     * @param string $key
     * @param int|null $mtime ファイルの更新日時（null の場合は今）
     */
    protected function setKey(string $key, ?int $mtime = null): void
    {
        if ($key === '') {
            if (file_exists($this->keyFile)) {
                unlink($this->keyFile);
            }
            return;
        }
        $this->setKeyFile('<?php return ' . var_export($key, true) . ';', $mtime);
    }

    /**
     * キーのファイルを TMP 配下に作る
     *
     * @param string $content
     * @param int|null $mtime ファイルの更新日時（null の場合は今）
     */
    protected function setKeyFile(string $content, ?int $mtime = null): void
    {
        file_put_contents($this->keyFile, $content);
        touch($this->keyFile, $mtime ?? time());
        clearstatcache(true, $this->keyFile);
    }

    /**
     * 使用済みのキーの記録を取得する
     */
    protected function getUsedKeys(): string
    {
        return (string)TableRegistry::getTableLocator()->get('BaserCore.SiteConfigs')
            ->getValue(BcDbUpdateKey::USED_KEYS_NAME);
    }

    /**
     * update を差し替えたサービスのモックを登録する
     *
     * @param bool|null $dbOnlyUpdatable null の場合は isDbOnlyUpdatable を差し替えない
     * @param \PHPUnit\Framework\MockObject\Rule\InvocationOrder $updateExpects update の呼び出し期待
     */
    protected function mockUpdateService(?bool $dbOnlyUpdatable, $updateExpects): void
    {
        $this->mockService(PluginsServiceInterface::class, function () use ($dbOnlyUpdatable, $updateExpects) {
            $methods = ['update'];
            if ($dbOnlyUpdatable !== null) {
                $methods[] = 'isDbOnlyUpdatable';
            }
            $mock = $this->getMockBuilder(PluginsService::class)
                ->onlyMethods($methods)
                ->getMock();
            if ($dbOnlyUpdatable !== null) {
                $mock->method('isDbOnlyUpdatable')->willReturn($dbOnlyUpdatable);
            }
            $mock->expects($updateExpects)->method('update')->willReturn(true);
            return $mock;
        });
    }

    /**
     * 実行できる状態で、update の戻り値を指定したサービスのモックを登録する
     *
     * 複数のリクエストをまたいで 1 回だけであることを確かめるため、同じモックを使い回す。
     *
     * @param bool $result update の戻り値
     */
    protected function mockUpdateResult(bool $result): void
    {
        $mock = $this->getMockBuilder(PluginsService::class)
            ->onlyMethods(['isDbOnlyUpdatable', 'update'])
            ->getMock();
        $mock->method('isDbOnlyUpdatable')->willReturn(true);
        $mock->expects($this->once())->method('update')->with('BaserCore', 'default')->willReturn($result);
        $this->mockService(PluginsServiceInterface::class, fn() => $mock);
    }

    /**
     * 管理画面のセッションを設定する
     */
    protected function sessionAdmin(int $id = 1): void
    {
        $user = TableRegistry::getTableLocator()->get('BaserCore.Users')->find()
            ->where(['Users.id' => $id])
            ->contain(['UserGroups'])
            ->first();
        $this->session([Configure::read('BcPrefixAuth.Admin.sessionKey') => $user]);
    }

    /**
     * POST の準備
     */
    protected function preparePost(): void
    {
        $this->enableSecurityToken();
        $this->enableCsrfToken();
    }

    /**
     * 直前のリクエストのセッションを次のリクエストに引き継ぐ
     *
     * リクエストの終了時にセッションが閉じられるため、Session::read() ではなく $_SESSION から読む。
     */
    protected function carrySession(): void
    {
        $this->_session = $_SESSION ?? [];
    }

    /**
     * ログインフォームが表示され、アップデートのフォームが表示されていないことを確認する
     */
    protected function assertLoginForm(): void
    {
        $this->assertResponseOk();
        $this->assertResponseContains('name="mode" value="login"');
        $this->assertResponseContains('name="email"');
        $this->assertResponseContains('name="password"');
        $this->assertResponseNotContains('name="mode" value="update"');
        $this->assertResponseNotContains('データベースのみアップデートを実行する');
    }

    /**
     * ログインの POST を送る
     */
    protected function postLogin(?string $key = null, string $email = 'admin@example.com', string $password = 'password'): void
    {
        $this->post('/baser/update', [
            'mode' => 'login',
            'key' => $key ?? $this->key,
            'email' => $email,
            'password' => $password,
        ]);
    }

    /**
     * 失敗の記録数を取得する
     */
    protected function countFailures(): int
    {
        $failures = Cache::read('db_update_failures_' . md5($this->ip), '_bc_update_');
        return is_array($failures) ? count($failures) : 0;
    }

    /**
     * test index
     * キーが無効な場合は 404
     */
    public function test_index_disabled(): void
    {
        $this->sessionAdmin();
        foreach (['', str_repeat('a', 31)] as $key) {
            $this->setKey($key);
            $this->get('/baser/update');
            $this->assertResponseCode(404);
        }
    }

    /**
     * test index
     * ログインしていない場合は専用のログインフォームを表示し、実行されない
     */
    public function test_index_notLoggedIn(): void
    {
        $this->mockUpdateService(null, $this->never());
        $this->get('/baser/update');
        $this->assertLoginForm();
        $this->assertResponseContains('name="key"');
        // 未ログインではバージョンやアップデートログを表示しない
        $this->assertResponseNotContains('プログラムのバージョン');
        $this->preparePost();
        $this->post('/baser/update', ['key' => $this->key]);
        $this->assertLoginForm();
    }

    /**
     * test index
     * フォームログインの情報を POST しても認証されない
     */
    public function test_index_formLoginBypass(): void
    {
        $this->mockUpdateService(true, $this->never());
        $this->preparePost();
        $adminSessionKey = Configure::read('BcPrefixAuth.Admin.sessionKey');

        // mode を付けずに email で送っても、専用のログインとしても扱わない
        $this->post('/baser/update', [
            'email' => 'admin@example.com',
            'password' => 'password',
            'key' => $this->key,
        ]);
        $this->assertLoginForm();
        $this->assertSessionNotHasKey($adminSessionKey);
        $this->assertSessionNotHasKey('DbUpdate.userId');
        $this->carrySession();
        $this->get('/baser/update');
        $this->assertLoginForm();
        $this->assertSessionNotHasKey($adminSessionKey);

        // username で送った場合も認証されない
        // （フロントの認証器が users に存在しない username 列を照合しようとしてエラーになる既存の動作。
        // いずれにしても認証はされず、アップデートのフォームも表示されない）
        $this->post('/baser/update', [
            'username' => 'admin@example.com',
            'password' => 'password',
            'key' => $this->key,
        ]);
        $this->assertResponseNotContains('name="mode" value="update"');
        $this->assertSessionNotHasKey($adminSessionKey);
        $this->assertSessionNotHasKey('DbUpdate.userId');
        $this->carrySession();
        $this->get('/baser/update');
        $this->assertLoginForm();
        $this->assertSessionNotHasKey($adminSessionKey);
        $this->assertSessionNotHasKey('DbUpdate.userId');
    }

    /**
     * test index
     * admins 以外のユーザーでは実行されない
     */
    public function test_index_notAdmin(): void
    {
        $this->mockUpdateService(true, $this->never());
        $this->sessionAdmin(2);
        $this->preparePost();
        $this->post('/baser/update', ['key' => $this->key]);
        $this->assertLoginForm();
    }

    /**
     * test index
     * セッションが残っていても DB 上で無効化・admins から外されたユーザーは実行されない
     */
    public function test_index_staleSession(): void
    {
        $this->mockUpdateService(true, $this->never());
        $users = TableRegistry::getTableLocator()->get('BaserCore.Users');

        // status が false
        $this->sessionAdmin();
        $users->updateAll(['status' => false], ['id' => 1]);
        $this->preparePost();
        $this->post('/baser/update', ['key' => $this->key]);
        $this->assertLoginForm();
        $users->updateAll(['status' => true], ['id' => 1]);

        // admins から外された
        $this->sessionAdmin();
        TableRegistry::getTableLocator()->get('BaserCore.UsersUserGroups')->deleteAll(['user_id' => 1]);
        $this->post('/baser/update', ['key' => $this->key]);
        $this->assertLoginForm();
    }

    /**
     * test index
     * 間違ったキーでは実行されない
     */
    public function test_index_wrongKey(): void
    {
        $this->mockUpdateService(true, $this->never());
        $this->sessionAdmin();
        $this->preparePost();
        $this->post('/baser/update', ['key' => 'wrong']);
        $this->assertResponseOk();
        $this->assertResponseContains('キーが正しくありません。');
    }

    /**
     * test index
     * キーの長さが違う・配列の場合も不一致として扱われる（警告は出ない）
     */
    public function test_index_wrongKeyVariants(): void
    {
        $this->mockUpdateService(true, $this->never());
        $this->sessionAdmin();
        $this->preparePost();
        foreach ([$this->key . 'x', substr($this->key, 0, 10), '', ['a' => 'b']] as $input) {
            $this->post('/baser/update', ['key' => $input]);
            $this->assertResponseOk();
            $this->assertResponseContains('キーが正しくありません。');
        }
    }

    /**
     * test index
     * 5 回失敗すると、正しいキーでも実行されない
     */
    public function test_index_rateLimit(): void
    {
        $this->mockUpdateService(true, $this->never());
        $this->sessionAdmin();
        $this->preparePost();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/baser/update', ['key' => 'wrong']);
            $this->assertResponseContains('キーが正しくありません。');
        }
        $this->post('/baser/update', ['key' => $this->key]);
        $this->assertResponseOk();
        $this->assertResponseContains('試行回数の上限に達しました。しばらく時間をおいてから再度お試しください。');
    }

    /**
     * test index
     * メンテナンス中でも admins のセッションであれば表示できる
     */
    public function test_index_maintenance(): void
    {
        SiteConfigFactory::make(['name' => 'maintenance', 'value' => '1'])->persist();
        $this->sessionAdmin();
        $this->get('/baser/update');
        $this->assertResponseOk();
        $this->assertResponseContains('name="key"');
    }

    /**
     * test index
     * 実行できる状態では BaserCore の update が 1 回だけ実行される
     * （once() の期待により、モックが注入されていることも証明する）
     */
    public function test_index_success(): void
    {
        $this->mockService(PluginsServiceInterface::class, function () {
            $mock = $this->getMockBuilder(PluginsService::class)
                ->onlyMethods(['isDbOnlyUpdatable', 'update'])
                ->getMock();
            $mock->method('isDbOnlyUpdatable')->willReturn(true);
            $mock->expects($this->once())->method('update')->with('BaserCore', 'default')->willReturn(true);
            return $mock;
        });
        $this->sessionAdmin();
        $this->preparePost();
        $this->post('/baser/update', ['key' => $this->key]);
        $this->assertResponseOk();
        $this->assertResponseContains('データベースのアップデートが完了しました。');
    }

    /**
     * test index
     * 開発版では実行できない（isDbOnlyUpdatable は差し替えない）
     */
    public function test_index_notUpdatable(): void
    {
        $this->mockUpdateService(null, $this->never());
        $this->sessionAdmin();
        $this->preparePost();
        $this->post('/baser/update', ['key' => $this->key]);
        $this->assertResponseOk();
        $this->assertResponseContains('データベースのみアップデートを実行できる状態ではありません。');
    }

    /**
     * test index
     * ログインでキーが一致しない場合は、メールアドレスとパスワードが正しくてもログインできない
     */
    public function test_login_wrongKey(): void
    {
        $this->mockUpdateService(null, $this->never());
        $this->preparePost();
        $this->postLogin(str_repeat('b', 32));
        $this->assertLoginForm();
        $this->assertResponseContains('キーが正しくありません。');
        $this->assertSessionNotHasKey('DbUpdate.userId');
        $this->assertSessionNotHasKey('DbUpdate.pending');
        $this->assertEquals(1, $this->countFailures());
    }

    /**
     * test index
     * パスワードが違う場合はログインできない
     */
    public function test_login_wrongPassword(): void
    {
        $this->mockUpdateService(null, $this->never());
        $this->preparePost();
        $this->postLogin(null, 'admin@example.com', 'wrong');
        $this->assertLoginForm();
        $this->assertResponseContains('メールアドレスまたはパスワードが正しくありません。');
        $this->assertSessionNotHasKey('DbUpdate.userId');
        $this->assertEquals(1, $this->countFailures());

        // 存在しないメールアドレスでも同じ文言
        $this->postLogin(null, 'nobody@example.com', 'password');
        $this->assertLoginForm();
        $this->assertResponseContains('メールアドレスまたはパスワードが正しくありません。');
        $this->assertEquals(2, $this->countFailures());
    }

    /**
     * test index
     * admins 以外のユーザーはログインできない
     */
    public function test_login_notAdmin(): void
    {
        $this->mockUpdateService(null, $this->never());
        UserFactory::make(['id' => 2, 'email' => 'operator@example.com', 'password' => 'password'])->persist();
        UsersUserGroupFactory::make(['user_id' => 2, 'user_group_id' => 2])->persist();
        $this->preparePost();
        $this->postLogin(null, 'operator@example.com', 'password');
        $this->assertLoginForm();
        $this->assertResponseContains('メールアドレスまたはパスワードが正しくありません。');
        $this->assertSessionNotHasKey('DbUpdate.userId');
        $this->assertEquals(1, $this->countFailures());
    }

    /**
     * test index
     * 無効なユーザーはログインできない
     */
    public function test_login_disabledUser(): void
    {
        $this->mockUpdateService(null, $this->never());
        TableRegistry::getTableLocator()->get('BaserCore.Users')->updateAll(['status' => false], ['id' => 1]);
        $this->preparePost();
        $this->postLogin();
        $this->assertLoginForm();
        $this->assertResponseContains('メールアドレスまたはパスワードが正しくありません。');
        $this->assertSessionNotHasKey('DbUpdate.userId');
        $this->assertEquals(1, $this->countFailures());
    }

    /**
     * test index
     * 正しいキー・メールアドレス・パスワードでログインでき、その後アップデートを実行できる
     * 管理画面のセッションは作られない
     */
    public function test_login_success(): void
    {
        // 複数のリクエストをまたいで 1 回だけであることを確かめるため、同じモックを使い回す
        $mock = $this->getMockBuilder(PluginsService::class)
            ->onlyMethods(['isDbOnlyUpdatable', 'update'])
            ->getMock();
        $mock->method('isDbOnlyUpdatable')->willReturn(true);
        $mock->expects($this->once())->method('update')->with('BaserCore', 'default')->willReturn(true);
        $this->mockService(PluginsServiceInterface::class, fn() => $mock);
        $this->preparePost();
        $this->postLogin();
        $this->assertRedirectContains('/baser/update');
        $this->assertSession(1, 'DbUpdate.userId');
        $this->assertSessionNotHasKey('DbUpdate.pending');
        $this->assertSessionNotHasKey(Configure::read('BcPrefixAuth.Admin.sessionKey'));
        $this->assertEquals(0, $this->countFailures());

        // ログイン後はアップデートのフォームが表示される
        $this->carrySession();
        $this->get('/baser/update');
        $this->assertResponseOk();
        $this->assertResponseContains('name="mode" value="update"');
        $this->assertResponseContains('プログラムのバージョン');
        $this->assertResponseNotContains('name="mode" value="login"');

        // 認証済みのときにログインの POST を送っても、アップデートは実行されない
        $this->postLogin();
        $this->assertRedirectContains('/baser/update');

        // 正しいキーで実行される（update は 1 回だけ）
        $this->post('/baser/update', ['mode' => 'update', 'key' => $this->key]);
        $this->assertResponseOk();
        $this->assertResponseContains('データベースのアップデートが完了しました。');
        $this->assertSessionNotHasKey(Configure::read('BcPrefixAuth.Admin.sessionKey'));

        // 管理画面には入れない
        $this->get('/baser/admin/baser-core/dashboard/index');
        $this->assertRedirectContains('/baser/admin/baser-core/users/login');
    }

    /**
     * test index
     * 2 段階認証が有効な場合は、パスワードの後に認証コードを求める
     */
    public function test_login_twoFactor(): void
    {
        $this->mockUpdateService(null, $this->never());
        SiteConfigFactory::make(['name' => 'use_two_factor_authentication', 'value' => '1'])->persist();
        $twoFactor = $this->createMock(TwoFactorAuthenticationsServiceInterface::class);
        $twoFactor->expects($this->exactly(2))->method('send')->with(1, 'admin@example.com');
        $twoFactor->expects($this->exactly(2))->method('verify')
            ->willReturnCallback(fn(int $userId, string $code) => $userId === 1 && $code === '123456');
        $this->mockService(TwoFactorAuthenticationsServiceInterface::class, fn() => $twoFactor);
        $this->preparePost();

        // パスワードが合うと認証コードの入力を求める
        $this->postLogin();
        $this->assertResponseOk();
        $this->assertResponseContains('name="mode" value="code"');
        $this->assertResponseContains('name="code"');
        $this->assertSessionNotHasKey('DbUpdate.userId');
        $this->assertSession(1, 'DbUpdate.pending.user_id');

        // 間違ったコードではログインフォームに戻る（コードは無効になっているため）
        $this->carrySession();
        $this->post('/baser/update', ['mode' => 'code', 'code' => '000000']);
        $this->assertLoginForm();
        $this->assertResponseContains('認証コードが正しくないか、有効期限が切れています。もう一度ログインしてください。');
        $this->assertSessionNotHasKey('DbUpdate.userId');
        $this->assertSessionNotHasKey('DbUpdate.pending');
        $this->assertEquals(1, $this->countFailures());

        // もう一度ログインして、正しいコードでログイン
        $this->carrySession();
        $this->postLogin();
        $this->assertResponseContains('name="mode" value="code"');
        $this->carrySession();
        $this->post('/baser/update', ['mode' => 'code', 'code' => '123456']);
        $this->assertRedirectContains('/baser/update');
        $this->assertSession(1, 'DbUpdate.userId');
        $this->assertSessionNotHasKey('DbUpdate.pending');
        $this->assertSessionNotHasKey(Configure::read('BcPrefixAuth.Admin.sessionKey'));
    }

    /**
     * test index
     * 認証コードの失敗が 5 回たまった後は、コードの POST も拒否される
     */
    public function test_login_code_rateLimit(): void
    {
        $this->mockUpdateService(null, $this->never());
        $twoFactor = $this->createMock(TwoFactorAuthenticationsServiceInterface::class);
        $twoFactor->expects($this->never())->method('verify');
        $this->mockService(TwoFactorAuthenticationsServiceInterface::class, fn() => $twoFactor);
        Cache::write('db_update_failures_' . md5($this->ip), array_fill(0, 5, time()), '_bc_update_');
        $this->session(['DbUpdate' => ['pending' => [
            'user_id' => 1,
            'email' => 'admin@example.com',
            'date' => date('Y-m-d H:i:s'),
        ]]]);
        $this->preparePost();
        $this->post('/baser/update', ['mode' => 'code', 'code' => '123456']);
        $this->assertLoginForm();
        $this->assertResponseContains('試行回数の上限に達しました。しばらく時間をおいてから再度お試しください。');
        $this->assertSessionNotHasKey('DbUpdate.userId');
    }

    /**
     * test index
     * ファイルが 32 文字以上の文字列を返す場合は、前後の空白を除いたキーでログインできる
     */
    public function test_key_fromFile(): void
    {
        $this->mockUpdateService(null, $this->never());
        $fileKey = str_repeat('f', 40);
        $this->setKeyFile("<?php return ' " . $fileKey . " ';");
        $this->get('/baser/update');
        $this->assertLoginForm();
        $this->preparePost();
        $this->postLogin($fileKey);
        $this->assertRedirectContains('/baser/update');
        $this->assertSession(1, 'DbUpdate.userId');
    }

    /**
     * test index
     * ファイルが 31 文字・配列・例外の場合は 404
     */
    public function test_key_fromFile_invalid(): void
    {
        foreach ([
            "<?php return '" . str_repeat('f', 31) . "';",
            "<?php return ['" . str_repeat('f', 40) . "'];",
            "<?php throw new \\Exception('error');",
        ] as $content) {
            $this->setKeyFile($content);
            $this->get('/baser/update');
            $this->assertResponseCode(404);
        }
    }

    /**
     * test index
     * 環境変数 DB_UPDATE_KEY に 32 文字以上を設定しても、ファイルがなければ 404
     */
    public function test_key_envIgnored(): void
    {
        $this->setKey('');
        $envKey = str_repeat('e', 40);
        putenv('DB_UPDATE_KEY=' . $envKey);
        $_ENV['DB_UPDATE_KEY'] = $envKey;
        $_SERVER['DB_UPDATE_KEY'] = $envKey;
        Configure::write('BcApp.dbUpdateKey', $envKey);
        $this->sessionAdmin();
        $this->get('/baser/update');
        $this->assertResponseCode(404);
        Configure::delete('BcApp.dbUpdateKey');
    }

    /**
     * test index
     * 更新日時から 2 時間を過ぎたキーファイルは 404、2 時間以内なら開ける
     */
    public function test_key_expired(): void
    {
        $this->sessionAdmin();
        $this->setKey($this->key, time() - (2 * 3600 + 60));
        $this->get('/baser/update');
        $this->assertResponseCode(404);
        $this->setKey($this->key, time() - (3600 + 59 * 60));
        $this->get('/baser/update');
        $this->assertResponseOk();
        $this->assertResponseContains('name="mode" value="update"');
    }

    /**
     * test index
     * 更新日時が未来（10 分後）のキーファイルは 404
     */
    public function test_key_future(): void
    {
        $this->sessionAdmin();
        $this->setKey($this->key, time() + 600);
        $this->get('/baser/update');
        $this->assertResponseCode(404);
    }

    /**
     * test index
     * アップデートが成功すると、キーファイルが削除され、キーが使用済みになる
     * 同じキーのファイルを置き直しても開けず、別のキーなら開ける
     */
    public function test_update_success_consumesKey(): void
    {
        $this->mockUpdateResult(true);
        $this->sessionAdmin();
        $this->preparePost();
        $this->post('/baser/update', ['mode' => 'update', 'key' => $this->key]);
        $this->assertResponseOk();
        $this->assertResponseContains('データベースのアップデートが完了しました。');
        $this->assertResponseContains('キーファイルを削除しました。このキーはもう使えません。');
        $this->assertFileDoesNotExist($this->keyFile);
        $this->assertStringContainsString(hash('sha256', $this->key), $this->getUsedKeys());

        // 削除されたので開けない
        $this->get('/baser/update');
        $this->assertResponseCode(404);

        // 同じキーのファイルを置き直しても開けない
        $this->setKey($this->key);
        $this->get('/baser/update');
        $this->assertResponseCode(404);

        // 別のキーなら開ける
        $this->setKey(str_repeat('c', 32));
        $this->get('/baser/update');
        $this->assertResponseOk();
        $this->assertResponseContains('name="mode" value="update"');
    }

    /**
     * test index
     * CSRF トークンなしの POST（ログイン・アップデート）は拒否され、update は呼ばれない
     */
    public function test_post_withoutCsrfToken(): void
    {
        $mock = $this->getMockBuilder(PluginsService::class)
            ->onlyMethods(['isDbOnlyUpdatable', 'update'])
            ->getMock();
        $mock->method('isDbOnlyUpdatable')->willReturn(true);
        $mock->expects($this->never())->method('update');
        $this->mockService(PluginsServiceInterface::class, fn() => $mock);

        // ログイン（トークンなし）
        $this->post('/baser/update', [
            'mode' => 'login',
            'key' => $this->key,
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);
        $this->assertResponseCode(403);

        // アップデート（管理者のセッションがあっても、トークンなしは拒否）
        $this->sessionAdmin();
        $this->post('/baser/update', ['mode' => 'update', 'key' => $this->key]);
        $this->assertResponseCode(403);
        $this->assertFileExists($this->keyFile);
    }

    /**
     * test index
     * アップデートの画面（GET・成功後の POST）には管理画面へのリンクを出し、ログインフォームには出さない
     */
    public function test_index_adminLink(): void
    {
        // ダッシュボードは Router で /baser/admin に生成される
        $link = '<a href="/baser/admin">';
        $this->mockUpdateResult(true);

        // ログインフォームには出さない
        $this->get('/baser/update');
        $this->assertLoginForm();
        $this->assertResponseNotContains('管理画面へ');
        $this->assertResponseNotContains($link);

        // アップデートの画面（GET）
        $this->sessionAdmin();
        $this->get('/baser/update');
        $this->assertResponseOk();
        $this->assertResponseContains('name="mode" value="update"');
        $this->assertResponseContains($link);
        $this->assertResponseContains('管理画面へ');

        // 成功後の POST
        $this->preparePost();
        $this->post('/baser/update', ['mode' => 'update', 'key' => $this->key]);
        $this->assertResponseOk();
        $this->assertResponseContains('データベースのアップデートが完了しました。');
        $this->assertResponseContains($link);
    }

    /**
     * test index
     * アップデートが成功してキーファイルを削除できなかった場合も、キーは使用済みになり、FTP での削除を求める
     */
    public function test_update_success_deleteFails(): void
    {
        $this->mockUpdateResult(true);
        $this->setKeyStatic('deleter', fn(string $file) => false);
        $this->sessionAdmin();
        $this->preparePost();
        $this->post('/baser/update', ['mode' => 'update', 'key' => $this->key]);
        $this->assertResponseOk();
        $this->assertResponseContains('データベースのアップデートが完了しました。');
        $this->assertResponseContains('キーファイルを削除できませんでした。このキーはもう使えませんが、FTP で config/db_update_key.php を削除してください。');
        $this->assertFileExists($this->keyFile);
        $this->assertStringContainsString(hash('sha256', $this->key), $this->getUsedKeys());

        // ファイルは残っているが、使用済みのため開けない
        $this->get('/baser/update');
        $this->assertResponseCode(404);
    }

    /**
     * test index
     * アップデートが成功して、使用済みの記録とキーファイルの削除の両方に失敗した場合は、
     * キーが使えてしまうため、エラーとしてすぐに削除するよう求める
     */
    public function test_update_success_recordAndDeleteFail(): void
    {
        $this->mockUpdateResult(true);
        $this->setKeyStatic('deleter', fn(string $file) => false);
        // 読み込みはそのままで、保存だけ失敗させる
        $siteConfigs = $this->getMockBuilder(\BaserCore\Model\Table\SiteConfigsTable::class)
            ->setConstructorArgs([[
                'alias' => 'SiteConfigs',
                'table' => 'site_configs',
                'entityClass' => \BaserCore\Model\Entity\SiteConfig::class,
            ]])
            ->onlyMethods(['save'])
            ->getMock();
        $siteConfigs->method('save')->willReturn(false);
        TableRegistry::getTableLocator()->set('BaserCore.SiteConfigs', $siteConfigs);
        $this->sessionAdmin();
        $this->preparePost();
        $this->post('/baser/update', ['mode' => 'update', 'key' => $this->key]);
        $this->assertResponseOk();
        $this->assertResponseContains('データベースのアップデートが完了しました。');
        $this->assertResponseContains('キーファイルを削除できず、使用済みの記録にも失敗しました。このキーは置いてから 2 時間は使えてしまうため、すぐに FTP で config/db_update_key.php を削除してください。');
        $this->assertResponseContains('message is-error');
        $this->assertResponseNotContains('このキーはもう使えません');
        $this->assertFileExists($this->keyFile);
        $this->assertSame('', $this->getUsedKeys());
    }

    /**
     * test index
     * アップデートが失敗した場合は、キーファイルを残し、使用済みにもしない
     */
    public function test_update_failure_keepsKey(): void
    {
        $this->mockUpdateResult(false);
        $this->sessionAdmin();
        $this->preparePost();
        $this->post('/baser/update', ['mode' => 'update', 'key' => $this->key]);
        $this->assertResponseOk();
        $this->assertResponseContains('アップデート処理に失敗しました。');
        $this->assertResponseNotContains('キーファイルを削除');
        $this->assertFileExists($this->keyFile);
        $this->assertSame('', $this->getUsedKeys());

        // 再実行できるよう、開けるまま
        $this->get('/baser/update');
        $this->assertResponseOk();
        $this->assertResponseContains('name="mode" value="update"');
    }

    /**
     * test index
     * 使用済みの記録を読めない場合は 404
     */
    public function test_key_usedRecordUnreadable(): void
    {
        // 使用済みの記録の読み込みだけを失敗させる
        // （site_configs 全体を失敗させると、リクエスト中の他の処理（サイト設定の読み込み等）も
        // 例外になり、実行順によって 404 ではなく 500 になるため）
        $this->setKeyStatic('usedReader', function () {
            throw new \Exception('error');
        });
        $this->get('/baser/update');
        $this->assertResponseCode(404);
    }

    /**
     * test 管理画面の警告
     * キーファイルがあると管理画面に警告が出て、ないと出ない
     */
    public function test_adminAlert(): void
    {
        $message = 'データベースのみアップデートのキーファイル（config/db_update_key.php）が置かれています。作業が終わったら削除してください。';
        $this->sessionAdmin();
        $this->get('/baser/admin/baser-core/dashboard/index');
        $this->assertResponseOk();
        $this->assertResponseContains($message);

        // 期限切れでもファイルがあれば出す
        $this->setKey($this->key, time() - 3 * 3600);
        $this->get('/baser/admin/baser-core/dashboard/index');
        $this->assertResponseContains($message);

        $this->setKey('');
        $this->get('/baser/admin/baser-core/dashboard/index');
        $this->assertResponseOk();
        $this->assertResponseNotContains($message);
    }

    /**
     * test index
     * キーが違う場合は、パスワードの照合（ユーザーの検索）に進まない
     */
    public function test_login_keyMismatch_skipsPassword(): void
    {
        $this->mockUpdateService(null, $this->never());
        $users = $this->getMockBuilder(\BaserCore\Model\Table\UsersTable::class)
            ->onlyMethods(['find'])
            ->getMock();
        $users->expects($this->never())->method('find');
        TableRegistry::getTableLocator()->set('BaserCore.Users', $users);
        $this->preparePost();
        $this->postLogin(str_repeat('b', 32));
        $this->assertLoginForm();
        $this->assertResponseContains('キーが正しくありません。');
        $this->assertEquals(1, $this->countFailures());
    }

    /**
     * test index
     * 認証コードの有効期限が切れている場合はログインできない
     */
    public function test_login_twoFactorExpired(): void
    {
        $this->mockUpdateService(null, $this->never());
        $twoFactor = $this->createMock(TwoFactorAuthenticationsServiceInterface::class);
        $twoFactor->expects($this->never())->method('send');
        $twoFactor->expects($this->never())->method('verify');
        $this->mockService(TwoFactorAuthenticationsServiceInterface::class, fn() => $twoFactor);
        $this->session(['DbUpdate' => ['pending' => [
            'user_id' => 1,
            'email' => 'admin@example.com',
            'date' => date('Y-m-d H:i:s', strtotime('-1 day')),
        ]]]);
        $this->preparePost();
        $this->post('/baser/update', ['mode' => 'code', 'code' => '123456']);
        $this->assertLoginForm();
        $this->assertResponseContains('認証コードが正しくないか、有効期限が切れています。もう一度ログインしてください。');
        $this->assertSessionNotHasKey('DbUpdate.userId');
        $this->assertSessionNotHasKey('DbUpdate.pending');
    }

    /**
     * test index
     * 認証コードの有効期限の設定がない場合は 10 分（9 分前の pending は通り、11 分前は拒否される）
     */
    public function test_login_twoFactorDefaultAllowTime(): void
    {
        $this->mockUpdateService(null, $this->never());
        Configure::delete('BcApp.twoFactorAuthenticationCodeAllowTime');
        $twoFactor = $this->createMock(TwoFactorAuthenticationsServiceInterface::class);
        $twoFactor->expects($this->once())->method('verify')->willReturn(true);
        $this->mockService(TwoFactorAuthenticationsServiceInterface::class, fn() => $twoFactor);
        $this->preparePost();

        // 11 分前は拒否される（verify は呼ばれない）
        $this->session(['DbUpdate' => ['pending' => [
            'user_id' => 1,
            'email' => 'admin@example.com',
            'date' => date('Y-m-d H:i:s', strtotime('-11 minutes')),
        ]]]);
        $this->post('/baser/update', ['mode' => 'code', 'code' => '123456']);
        $this->assertLoginForm();
        $this->assertResponseContains('認証コードが正しくないか、有効期限が切れています。もう一度ログインしてください。');
        $this->assertSessionNotHasKey('DbUpdate.userId');

        // 9 分前は通る
        Configure::delete('BcApp.twoFactorAuthenticationCodeAllowTime');
        $this->session(['DbUpdate' => ['pending' => [
            'user_id' => 1,
            'email' => 'admin@example.com',
            'date' => date('Y-m-d H:i:s', strtotime('-9 minutes')),
        ]]]);
        $this->post('/baser/update', ['mode' => 'code', 'code' => '123456']);
        $this->assertRedirectContains('/baser/update');
        $this->assertSession(1, 'DbUpdate.userId');
    }

    /**
     * test index
     * 2 段階認証の設定が読めない場合は、安全側に倒してログインできない
     */
    public function test_login_twoFactorConfigError(): void
    {
        $this->mockUpdateService(null, $this->never());
        $this->mockService(SiteConfigsServiceInterface::class, function () {
            $mock = $this->getMockBuilder(SiteConfigsService::class)
                ->onlyMethods(['getValue'])
                ->getMock();
            $mock->method('getValue')->willThrowException(new \Exception('error'));
            return $mock;
        });
        $twoFactor = $this->createMock(TwoFactorAuthenticationsServiceInterface::class);
        $twoFactor->expects($this->never())->method('send');
        $this->mockService(TwoFactorAuthenticationsServiceInterface::class, fn() => $twoFactor);
        $this->preparePost();
        $this->postLogin();
        $this->assertLoginForm();
        $this->assertSessionNotHasKey('DbUpdate.userId');
        $this->assertSessionNotHasKey('DbUpdate.pending');
    }

    /**
     * test index
     * ログインに 5 回失敗すると、正しい組み合わせでもログインできない
     */
    public function test_login_rateLimit(): void
    {
        $this->mockUpdateService(null, $this->never());
        $this->preparePost();
        for ($i = 0; $i < 5; $i++) {
            $this->postLogin(null, 'admin@example.com', 'wrong');
            $this->assertResponseContains('メールアドレスまたはパスワードが正しくありません。');
        }
        $this->postLogin();
        $this->assertLoginForm();
        $this->assertResponseContains('試行回数の上限に達しました。しばらく時間をおいてから再度お試しください。');
        $this->assertSessionNotHasKey('DbUpdate.userId');
    }

    /**
     * test index
     * 専用のセッションがあっても、DB 上で無効化されたユーザーは認証済みにならない
     */
    public function test_dbUpdateSession_stale(): void
    {
        $this->mockUpdateService(true, $this->never());
        TableRegistry::getTableLocator()->get('BaserCore.Users')->updateAll(['status' => false], ['id' => 1]);
        $this->session(['DbUpdate' => ['userId' => 1]]);
        $this->preparePost();
        $this->post('/baser/update', ['mode' => 'update', 'key' => $this->key]);
        $this->assertLoginForm();
        $this->assertSessionNotHasKey('DbUpdate.userId');
    }

    /**
     * test index
     * HASH_TYPE=sha1 の場合は、管理画面のログインと同じく 4 系のパスワードハッシュでもログインできる
     */
    public function test_login_legacySha1Hash(): void
    {
        $this->mockUpdateService(null, $this->never());
        putenv('HASH_TYPE=sha1');
        $_ENV['HASH_TYPE'] = 'sha1';
        $_SERVER['HASH_TYPE'] = 'sha1';
        // 4 系と同じく、Security のソルト付き sha1 で保存されたパスワード（エンティティを通さずに書き込む）
        TableRegistry::getTableLocator()->get('BaserCore.Users')->updateAll(
            ['password' => Security::hash('legacypass', 'sha1', true)],
            ['id' => 1]
        );
        $this->preparePost();

        // 間違ったパスワードではログインできない
        $this->postLogin(null, 'admin@example.com', 'wrong');
        $this->assertLoginForm();
        $this->assertResponseContains('メールアドレスまたはパスワードが正しくありません。');
        $this->assertSessionNotHasKey('DbUpdate.userId');

        // 正しいパスワードでログインできる
        $this->postLogin(null, 'admin@example.com', 'legacypass');
        $this->assertRedirectContains('/baser/update');
        $this->assertSession(1, 'DbUpdate.userId');
        $this->assertSessionNotHasKey(Configure::read('BcPrefixAuth.Admin.sessionKey'));
    }

}
