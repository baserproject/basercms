<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.4.3
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcBurgerEditor\Test\TestCase\Controller\Admin;

use BaserCore\Test\Factory\PermissionFactory;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Factory\UserGroupFactory;
use BaserCore\Test\Factory\UsersUserGroupFactory;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\TestSuite\BcTestCase;
use BcBurgerEditor\Lib\BurgerEditorUtil;
use Cake\Core\Configure;
use Cake\Core\Configure\Engine\PhpConfig;
use Cake\Event\EventManager;
use Cake\Routing\Router;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use Laminas\Diactoros\UploadedFile;

/**
 * ログインしているユーザーの種類（管理者・運用者・未ログイン）による、BurgerEditor の管理画面 API の違いを確認する
 *
 * 運用者のアクセス可否は、次の2つの設定の組み合わせで決まる。
 * - ユーザーグループの設定（auth_prefix_settings の type）
 *   - 1: フルアクセス（アクセスルールを確認しない）
 *   - 2: アクセスルールで判定する
 * - システムの設定（BcPrefixAuth.Admin.permissionType）。アクセスルールで判定する場合に使う
 *   - 1: ホワイトリスト（許可したものだけ通す。初期値）
 *   - 2: ブラックリスト（拒否したものだけ止める）
 */
class UserGroupAccessTest extends BcTestCase
{

    use ScenarioAwareTrait;

    /**
     * 運用者（baser operator）のユーザー ID
     */
    private const OPERATOR_ID = 2;

    /**
     * 運用者のユーザーグループ ID
     */
    private const OPERATOR_GROUP_ID = 2;

    /**
     * テストが作成したアップロード用の一時ファイルのパス
     *
     * @var array
     */
    private $tmpUploadPaths = [];

    /**
     * テストが作成したファイルのパス
     *
     * @var array
     */
    private $createdFiles = [];

    /**
     * テストが作成したフォルダのパス
     *
     * @var array
     */
    private $createdDirs = [];

    /**
     * setUp
     */
    public function setUp(): void
    {
        parent::setUp();
        // 本プラグインは tests/bootstrap.php の一覧に含まれないため、リクエストごとに生成される app へ明示的に読み込ませる
        $this->appPluginsToLoad[] = 'BcBurgerEditor';
        // プラグインの設定はテストプロセスには読み込まれないため明示的に読み込む
        if (Configure::read('Bge') === null) {
            if (!in_array('baser', Configure::configured(), true)) {
                Configure::config('baser', new PhpConfig());
            }
            Configure::load('BcBurgerEditor.setting', 'baser');
        }
        $this->loadFixtureScenario(InitAppScenario::class);
    }

    /**
     * tearDown
     */
    public function tearDown(): void
    {
        foreach($this->tmpUploadPaths as $path) {
            if (file_exists($path)) unlink($path);
        }
        $this->tmpUploadPaths = [];
        foreach($this->createdFiles as $path) {
            if (file_exists($path)) unlink($path);
        }
        $this->createdFiles = [];
        foreach($this->createdDirs as $dir) {
            if (is_dir($dir)) rmdir($dir);
        }
        $this->createdDirs = [];
        parent::tearDown();
    }

    /**
     * 運用者のユーザーとユーザーグループを作成する
     *
     * @param bool $fullAccess true でフルアクセス、false でアクセスルールで判定する
     * @return void
     */
    private function createOperator(bool $fullAccess): void
    {
        $type = $fullAccess ? 1 : 2;
        UserGroupFactory::make([
            'id' => self::OPERATOR_GROUP_ID,
            'name' => 'operators',
            'title' => 'サイト運営者',
            'auth_prefix' => 'Admin',
            'auth_prefix_settings' => json_encode(['Admin' => ['type' => (string)$type], 'Api/Admin' => ['type' => (string)$type]]),
            'use_move_contents' => false,
        ])->persist();
        UserFactory::make([
            'id' => self::OPERATOR_ID,
            'name' => 'baser operator',
            'email' => 'operator@example.com',
            'status' => true,
        ])->persist();
        UsersUserGroupFactory::make(['user_id' => self::OPERATOR_ID, 'user_group_id' => self::OPERATOR_GROUP_ID])->persist();
    }

    /**
     * 運用者に BurgerEditor のアクセスルールを設定する
     *
     * @param bool $auth true で許可、false で拒否
     * @return void
     */
    private function createPermission(bool $auth): void
    {
        PermissionFactory::make([
            'name' => 'BurgerEditorの利用',
            'user_group_id' => self::OPERATOR_GROUP_ID,
            'permission_group_id' => 1,
            'url' => '/baser/admin/bc-burger-editor/*',
            'method' => 'ALL',
            'auth' => $auth,
            'status' => true,
        ])->persist();
    }

    /**
     * 画像一覧 API へアクセスし、許可されたかどうかを返す
     *
     * 許可された場合は JSON を返し、拒否された場合はリダイレクトされる。
     * 拒否された場合のリダイレクト先は、未ログインの場合のログイン画面ではなく、ログイン済みユーザー向けの画面となる。
     *
     * @return bool
     */
    private function requestImgList(): bool
    {
        $this->get('/baser/admin/bc-burger-editor/burger_editor/img_list');
        if ($this->_response->getStatusCode() === 302) {
            // ログインが外れたことによるリダイレクトではなく、権限が無いことによるリダイレクトであること
            $this->assertRedirectNotContains('/users/login');
            return false;
        }
        $this->assertResponseOk();
        $this->assertContentType('application/json');
        $this->assertArrayHasKey('data', json_decode((string)$this->_response->getBody(), true));
        return true;
    }

    /**
     * 管理者は、アクセスルールを設定しなくても利用できる
     */
    public function test_admin()
    {
        $this->loginAdmin($this->getRequest('/baser/admin'));
        $this->assertTrue($this->requestImgList());
    }

    /**
     * 未ログインの場合は、ログイン画面へリダイレクトされる
     */
    public function test_guest()
    {
        $this->get('/baser/admin/bc-burger-editor/burger_editor/img_list');
        $this->assertRedirectContains('/baser/admin/baser-core/users/login');
    }

    /**
     * システムのアクセスルールをブラックリストに切り替える
     *
     * リクエスト中にプラグインの bootstrap が設定を再読込するため、bootstrap より後のイベントで書き込む。
     *
     * @return void
     */
    private function useBlacklist(): void
    {
        EventManager::instance()->on('Controller.initialize', function() {
            Configure::write('BcPrefixAuth.Admin.permissionType', 2);
        });
    }

    /**
     * 運用者（フルアクセス）は、アクセスルールを設定しなくても利用できる
     */
    public function test_operator_fullAccess()
    {
        $this->createOperator(true);
        $this->loginAdmin($this->getRequest('/baser/admin'), self::OPERATOR_ID);
        $this->assertTrue($this->requestImgList());
    }

    /**
     * 運用者（アクセスルールで判定・ホワイトリスト）は、許可するアクセスルールが無ければ利用できない
     */
    public function test_operator_ruleBased_whitelist_withoutRule()
    {
        $this->createOperator(false);
        $this->loginAdmin($this->getRequest('/baser/admin'), self::OPERATOR_ID);
        $this->assertFalse($this->requestImgList());
        $this->assertRedirect();
    }

    /**
     * 運用者（アクセスルールで判定・ホワイトリスト）は、許可するアクセスルールを設定すると利用できる
     *
     * config/permission.php が初期値として登録する「BurgerEditorの利用」と同じ内容。
     */
    public function test_operator_ruleBased_whitelist_withAllowRule()
    {
        $this->createOperator(false);
        $this->createPermission(true);
        $this->loginAdmin($this->getRequest('/baser/admin'), self::OPERATOR_ID);
        $this->assertTrue($this->requestImgList());
    }

    /**
     * 運用者（アクセスルールで判定・ホワイトリスト）は、拒否するアクセスルールを設定すると利用できない
     */
    public function test_operator_ruleBased_whitelist_withDenyRule()
    {
        $this->createOperator(false);
        $this->createPermission(false);
        $this->loginAdmin($this->getRequest('/baser/admin'), self::OPERATOR_ID);
        $this->assertFalse($this->requestImgList());
        $this->assertRedirect();
    }

    /**
     * 運用者（アクセスルールで判定・ブラックリスト）は、拒否していなければ利用できる
     */
    public function test_operator_ruleBased_blacklist_withoutRule()
    {
        $this->useBlacklist();
        $this->createOperator(false);
        $this->loginAdmin($this->getRequest('/baser/admin'), self::OPERATOR_ID);
        $this->assertTrue($this->requestImgList());
    }

    /**
     * 運用者（アクセスルールで判定・ブラックリスト）は、拒否するアクセスルールを設定すると利用できない
     */
    public function test_operator_ruleBased_blacklist_withDenyRule()
    {
        $this->useBlacklist();
        $this->createOperator(false);
        $this->createPermission(false);
        $this->loginAdmin($this->getRequest('/baser/admin'), self::OPERATOR_ID);
        $this->assertFalse($this->requestImgList());
        $this->assertRedirect();
    }

    /**
     * 削除対象のファイルを、アップロード先（共有フォルダ）に作成する
     *
     * テスト終了時に、作成したファイルだけを削除する。
     *
     * @return string ファイル名
     */
    private function createOtherFile(): string
    {
        $dir = WWW_ROOT . 'files' . DS . 'bgeditor' . DS . 'other' . DS;
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
            $this->createdDirs[] = $dir;
        }
        $name = '999999__' . BurgerEditorUtil::b64e('access-test') . '.txt';
        file_put_contents($dir . $name, 'dummy');
        $this->createdFiles[] = $dir . $name;
        return $name;
    }

    /**
     * 拒否された運用者は、更新系（POST）の API も実行できず、ファイルは削除されない
     */
    public function test_operator_denied_post()
    {
        $this->createOperator(false);
        $name = $this->createOtherFile();
        $this->loginAdmin($this->getRequest('/baser/admin'), self::OPERATOR_ID);
        $this->enableCsrfToken();
        $this->post('/baser/admin/bc-burger-editor/burger_editor/file_delete', ['file' => $name]);
        $this->assertRedirect();
        $this->assertRedirectNotContains('/users/login');
        $this->assertFileExists(WWW_ROOT . 'files' . DS . 'bgeditor' . DS . 'other' . DS . $name);
    }

    /**
     * 許可された運用者は、更新系（POST）の API を実行でき、ファイルが削除される
     *
     * 上のテストで「削除されない」ことが、権限の判定によるものであることを示すための対照。
     */
    public function test_operator_allowed_post()
    {
        $this->createOperator(true);
        $name = $this->createOtherFile();
        $this->loginAdmin($this->getRequest('/baser/admin'), self::OPERATOR_ID);
        $this->enableCsrfToken();
        $this->post('/baser/admin/bc-burger-editor/burger_editor/file_delete', ['file' => $name]);
        $this->assertResponseOk();
        $this->assertSame('1', (string)$this->_response->getBody());
        $this->assertFileDoesNotExist(WWW_ROOT . 'files' . DS . 'bgeditor' . DS . 'other' . DS . $name);
    }

    /**
     * 運用者は、Bge.allowedAdmin が有効でも allowedExt 以外の拡張子をアップロードできない
     *
     * Bge.allowedAdmin はシステム管理者にだけ適用される設定。
     */
    public function test_operator_file_upload_ignoresAllowedAdmin()
    {
        $this->createOperator(true);
        // リクエスト中にプラグインの bootstrap が setting.php を再読込するため、bootstrap より後のイベントで書き込む
        EventManager::instance()->on('Controller.initialize', function() {
            Configure::write('Bge.allowedAdmin', true);
        });
        $this->loginAdmin($this->getRequest('/baser/admin'), self::OPERATOR_ID);
        $this->enableCsrfToken();
        $this->configRequest(['files' => ['file' => $this->createUploadedFile('sample.psd', 'application/octet-stream', 'dummy')]]);
        $this->post('/baser/admin/bc-burger-editor/burger_editor/file_upload');
        $this->assertResponseOk();

        $result = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame('許可されていないファイル形式です', $result['error']);
    }

    /**
     * BurgerEditorUtil::canUseEmbedBlock() は、運用者の場合、管理者以外にスクリプトの保存を許可する設定
     * （BcApp.allowedPhpOtherThanAdmins）が無効なら false を返し、有効なら true を返す
     *
     * 管理画面 API を経由せず、ログイン済みの運用者のリクエストで判定の関数を直接確認する。
     */
    public function test_operator_canUseEmbedBlock()
    {
        $this->createOperator(true);
        $allowed = Configure::read('BcApp.allowedPhpOtherThanAdmins');
        try {
            Router::setRequest($this->loginAdmin($this->getRequest('/baser/admin'), self::OPERATOR_ID));
            Configure::write('BcApp.allowedPhpOtherThanAdmins', false);
            $this->assertFalse(BurgerEditorUtil::canUseEmbedBlock());
            Configure::write('BcApp.allowedPhpOtherThanAdmins', true);
            $this->assertTrue(BurgerEditorUtil::canUseEmbedBlock());
        } finally {
            Configure::write('BcApp.allowedPhpOtherThanAdmins', $allowed);
        }
    }

    /**
     * Bge.fileShare が無効の場合、ユーザーが保存したファイルは、他のユーザーの一覧に表示されない
     */
    public function test_fileShareDisabled_isolatesUsers()
    {
        $this->createOperator(true);
        EventManager::instance()->on('Controller.initialize', function() {
            Configure::write('Bge.fileShare', false);
        });
        $baseDir = WWW_ROOT . 'files' . DS . 'bgeditor' . DS;
        // 保存先の解決時には、ユーザーごとに画像用・それ以外用の両方のフォルダを作成する。
        // 既に存在するフォルダは削除しないよう、テストで作成したものだけを後片付けの対象にする
        $createdDirs = [];
        foreach([1, self::OPERATOR_ID] as $userId) {
            foreach(['img', 'other'] as $kind) {
                $dir = $baseDir . $kind . DS . $userId . DS;
                if (!is_dir($dir)) $createdDirs[] = $dir;
            }
        }

        try {
            // 管理者がアップロードする
            $this->loginAdmin($this->getRequest('/baser/admin'), 1);
            $this->enableCsrfToken();
            $this->configRequest(['files' => ['file' => $this->createUploadedFile('資料.txt', 'text/plain', 'dummy')]]);
            $this->post('/baser/admin/bc-burger-editor/burger_editor/file_upload');
            $this->assertResponseOk();
            $result = json_decode((string)$this->_response->getBody(), true);
            $this->assertFalse($result['error'], is_string($result['error']) ? $result['error'] : '');
            $this->assertCount(1, $result['data']);

            // 管理者自身の一覧には表示される
            // （直前の POST のために有効にした CSRF トークンやファイルの設定を引き継がないよう状態を戻し、ログインし直す）
            $this->cleanup();
            $this->loginAdmin($this->getRequest('/baser/admin'), 1);
            $this->get('/baser/admin/bc-burger-editor/burger_editor/file_list');
            $this->assertCount(1, json_decode((string)$this->_response->getBody(), true)['data']);

            // 運用者の一覧には表示されない
            $this->cleanup();
            $this->loginAdmin($this->getRequest('/baser/admin'), self::OPERATOR_ID);
            $this->get('/baser/admin/bc-burger-editor/burger_editor/file_list');
            $this->assertResponseOk();
            $this->assertSame([], json_decode((string)$this->_response->getBody(), true)['data']);
        } finally {
            // テストがアップロードしたファイル（サイズ別の生成物を含む）だけを削除する。
            // 既存のファイルを消さないよう、フォルダ内のファイルをまとめて削除しない
            if (isset($result['data'][0]['fileId'])) {
                foreach(glob($baseDir . 'other' . DS . '1' . DS . $result['data'][0]['fileId'] . '__*') ?: [] as $path) {
                    if (is_file($path)) unlink($path);
                }
            }
            foreach($createdDirs as $dir) {
                if (is_dir($dir)) {
                    foreach(glob($dir . '{,.}*', GLOB_BRACE) ?: [] as $path) {
                        if (is_file($path)) unlink($path);
                    }
                    rmdir($dir);
                }
            }
        }
    }

    /**
     * アップロード用の一時ファイルを作成する
     *
     * @param string $filename
     * @param string $type
     * @param string $content
     * @return UploadedFile
     */
    private function createUploadedFile(string $filename, string $type, string $content): UploadedFile
    {
        $tmpPath = TMP . 'bc_burger_editor_upload_' . uniqid() . '_' . $filename;
        file_put_contents($tmpPath, $content);
        $this->tmpUploadPaths[] = $tmpPath;
        return new UploadedFile($tmpPath, filesize($tmpPath), UPLOAD_ERR_OK, $filename, $type);
    }

}
