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

namespace BaserCore\Controller;

use Authentication\PasswordHasher\PasswordHasherFactory;
use BaserCore\Annotation\Checked;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\UnitTest;
use BaserCore\BaserCorePlugin;
use BaserCore\Service\PluginsServiceInterface;
use BaserCore\Service\SiteConfigsServiceInterface;
use BaserCore\Service\TwoFactorAuthenticationsServiceInterface;
use BaserCore\Utility\BcContainerTrait;
use BaserCore\Utility\BcDbUpdateKey;
use BaserCore\Utility\BcFile;
use BaserCore\Utility\BcUtil;
use Cake\Cache\Cache;
use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Log\Log;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;

/**
 * 管理画面を通らないデータベースのみアップデートのコントローラー
 *
 * 管理画面にログインできない状況でのみ利用する緊急用の入口。
 * config/db_update_key.php のキー（置いてから 2 時間・使い捨て。BcDbUpdateKey を参照）を必要とし、
 * 管理画面で確立済みの管理者（admins）のセッションか、
 * この画面専用のログイン（キー・メールアドレス・パスワード、必要に応じて 2 段階認証）で認証した
 * 管理者（admins）のみ利用できる。専用のログインは管理画面のログインではなく、管理画面には入れない。
 * 認証ミドルウェアやイベントを通さず、users と user_groups だけで照合する。
 * メンテナンスへのリダイレクトやサイト判定などの前処理を通さないため、AppController は継承しない。
 */
class DbUpdateController extends Controller
{

    /**
     * Trait
     */
    use BcContainerTrait;

    /**
     * 失敗回数の上限
     */
    public const MAX_FAILURES = 5;

    /**
     * ユーザーが存在しないときの照合に使うダミーのハッシュ（password_hash('dummy', PASSWORD_DEFAULT) の結果）
     */
    private const DUMMY_PASSWORD_HASH = '$2y$10$Ov34NADTdecIh4yMDED2qeTJAf9qw.i.3hirgfoTlOydg81W1953e';

    /**
     * 失敗回数を数える期間（秒）
     */
    public const FAILURE_WINDOW = 900;

    /**
     * 初期化
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->viewBuilder()
            ->setClassName('Cake\View\View')
            ->addHelper('Form')
            ->disableAutoLayout();
    }

    /**
     * データベースのみアップデートの画面
     *
     * 認証済み（管理画面のセッション、またはこの画面専用のログイン）でない場合は、専用のログインフォームを表示する。
     *
     * @param PluginsServiceInterface $service
     * @return Response|void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function index(PluginsServiceInterface $service)
    {
        $key = BcDbUpdateKey::get();
        if ($key === '') {
            throw new NotFoundException();
        }

        $user = $this->getAdminUser() ?? $this->getDbUpdateUser();
        if (!$user) {
            return $this->login($key);
        }

        $mode = (string)$this->getRequest()->getData('mode');
        if ($this->getRequest()->is('post') && in_array($mode, ['login', 'code'], true)) {
            // 認証済みのときにログインのフォームが送られた場合は、アップデートを実行せずに表示し直す
            return $this->redirect(['plugin' => 'BaserCore', 'controller' => 'DbUpdate', 'action' => 'index']);
        }

        $isUpdatable = $service->isDbOnlyUpdatable();
        $message = '';
        $isError = false;
        if ($this->getRequest()->is('post')) {
            $ip = $this->getRequest()->clientIp();
            $cacheKey = 'db_update_failures_' . md5($ip);
            $failures = $this->getFailures($cacheKey);
            if (count($failures) >= self::MAX_FAILURES) {
                $message = __d('baser_core', '試行回数の上限に達しました。しばらく時間をおいてから再度お試しください。');
                $isError = true;
            } elseif (!$this->isKeyMatched($key, $this->getRequest()->getData('key'))) {
                $this->addFailure($cacheKey);
                Log::error(__d('baser_core', 'データベースのみアップデートのキーが一致しませんでした。IP: {0}, ユーザーID: {1}', $ip, $user->id));
                $message = __d('baser_core', 'キーが正しくありません。');
                $isError = true;
            } elseif (!$service->isDbOnlyUpdatable()) {
                $message = __d('baser_core', 'データベースのみアップデートを実行できる状態ではありません。');
                $isError = true;
            } else {
                Log::notice(__d('baser_core', 'データベースのみアップデートを開始します。ユーザーID: {0}, IP: {1}', $user->id, $ip));
                try {
                    if ($service->update('BaserCore', 'default')) {
                        [$keyMessage, $isError] = $this->consumeKey($key);
                        $message = __d('baser_core', 'データベースのアップデートが完了しました。') . $keyMessage;
                    } else {
                        $message = __d('baser_core', 'アップデート処理に失敗しました。画面下部のアップデートログを確認してください。');
                        $isError = true;
                    }
                } catch (\Throwable $e) {
                    $message = __d('baser_core', 'アップデート処理に失敗しました。画面下部のアップデートログを確認してください。') . $e->getMessage();
                    $isError = true;
                }
                $isUpdatable = $service->isDbOnlyUpdatable();
            }
        }

        $this->set([
            'mode' => 'update',
            'message' => $message,
            'isError' => $isError,
            'isUpdatable' => $isUpdatable,
            'programVersion' => BcUtil::getVersion(),
            'dbVersion' => BcUtil::getDbVersion('BaserCore'),
            'updateLog' => $this->getUpdateLog(),
            'adminUrl' => $this->getAdminUrl(),
        ]);
    }

    /**
     * アップデートに成功したキーを使えなくする
     *
     * キーを使用済みとして記録し（キーファイルの削除の成否にかかわらず記録する）、そのあとキーファイルの削除を試みる。
     * 画面に表示する削除の結果のメッセージと、エラーとして表示するかどうかを返す。
     * 記録と削除の両方に失敗した場合は、キーが有効期限まで使えてしまうため、エラーとしてすぐに削除するよう求める。
     *
     * @param string $key
     * @return array{0: string, 1: bool} [メッセージ, エラーかどうか]
     * @checked
     * @noTodo
     * @unitTest
     */
    private function consumeKey(string $key): array
    {
        $recorded = BcDbUpdateKey::markUsed($key);
        if (BcDbUpdateKey::delete()) {
            return [__d('baser_core', 'キーファイルを削除しました。このキーはもう使えません。'), false];
        }
        if (!$recorded) {
            return [__d('baser_core', 'キーファイルを削除できず、使用済みの記録にも失敗しました。このキーは置いてから 2 時間は使えてしまうため、すぐに FTP で config/db_update_key.php を削除してください。'), true];
        }
        return [__d('baser_core', 'キーファイルを削除できませんでした。このキーはもう使えませんが、FTP で config/db_update_key.php を削除してください。'), false];
    }

    /**
     * この画面専用のログイン
     *
     * GET ではログインフォームを表示する。
     * POST の mode が login の場合はキー・メールアドレス・パスワードを、code の場合は 2 段階認証のコードを照合する。
     * キーが一致しない限り、メールアドレスとパスワードは照合しない。
     * キーの失敗とログインの失敗は、アップデートのキーと同じカウンターで数える。
     *
     * @param string $key 正しいキー
     * @return Response|null
     * @checked
     * @noTodo
     * @unitTest
     */
    private function login(string $key): ?Response
    {
        $request = $this->getRequest();
        $session = $request->getSession();
        $mode = 'login';
        $message = '';
        $isError = true;

        $postMode = (string)$request->getData('mode');
        if ($request->is('post') && in_array($postMode, ['login', 'code'], true)) {
            $ip = $request->clientIp();
            $cacheKey = 'db_update_failures_' . md5($ip);
            if (count($this->getFailures($cacheKey)) >= self::MAX_FAILURES) {
                $message = __d('baser_core', '試行回数の上限に達しました。しばらく時間をおいてから再度お試しください。');
            } elseif ($postMode === 'login') {
                if (!$this->isKeyMatched($key, $request->getData('key'))) {
                    $this->addFailure($cacheKey);
                    Log::error(__d('baser_core', 'データベースのみアップデートのログインでキーが一致しませんでした。IP: {0}', $ip));
                    $message = __d('baser_core', 'キーが正しくありません。');
                } else {
                    $user = $this->findUserByPassword((string)$request->getData('email'), (string)$request->getData('password'));
                    if (!$user) {
                        $this->addFailure($cacheKey);
                        Log::error(__d('baser_core', 'データベースのみアップデートのログインに失敗しました。IP: {0}', $ip));
                        $message = __d('baser_core', 'メールアドレスまたはパスワードが正しくありません。');
                    } else {
                        try {
                            $useTwoFactor = (bool)$this->getService(SiteConfigsServiceInterface::class)
                                ->getValue('use_two_factor_authentication');
                        } catch (\Throwable $e) {
                            $useTwoFactor = null;
                        }
                        if ($useTwoFactor === null) {
                            Log::error(__d('baser_core', 'データベースのみアップデートのログインで 2 段階認証の設定を読み込めませんでした。IP: {0}', $ip));
                            $message = __d('baser_core', 'ログインできませんでした。');
                        } elseif (!$useTwoFactor) {
                            return $this->completeLogin($user->id);
                        } else {
                            try {
                                $this->getService(TwoFactorAuthenticationsServiceInterface::class)->send($user->id, $user->email);
                                $session->write('DbUpdate.pending', [
                                    'user_id' => $user->id,
                                    'email' => $user->email,
                                    'date' => date('Y-m-d H:i:s'),
                                ]);
                                $mode = 'code';
                                $message = __d('baser_core', '認証コードを送信しました。');
                                $isError = false;
                            } catch (\Throwable $e) {
                                Log::error(__d('baser_core', 'データベースのみアップデートのログインで認証コードを送信できませんでした。IP: {0}, ユーザーID: {1}', $ip, $user->id));
                                $message = __d('baser_core', '認証コードの送信に失敗しました。');
                            }
                        }
                    }
                }
            } else {
                $pending = $session->read('DbUpdate.pending');
                $allowMinutes = (int)Configure::read('BcApp.twoFactorAuthenticationCodeAllowTime');
                $allowTime = ($allowMinutes < 1 ? 10 : $allowMinutes) * 60;
                if (!is_array($pending) || empty($pending['user_id']) || empty($pending['date'])
                    || strtotime($pending['date']) + $allowTime < time()) {
                    $session->delete('DbUpdate.pending');
                    $message = __d('baser_core', '認証コードが正しくないか、有効期限が切れています。もう一度ログインしてください。');
                } else {
                    try {
                        $verified = $this->getService(TwoFactorAuthenticationsServiceInterface::class)
                            ->verify((int)$pending['user_id'], (string)$request->getData('code'));
                    } catch (\Throwable $e) {
                        $verified = false;
                    }
                    if ($verified && $this->findAvailableAdmin((int)$pending['user_id'])) {
                        return $this->completeLogin((int)$pending['user_id']);
                    }
                    $this->addFailure($cacheKey);
                    Log::error(__d('baser_core', 'データベースのみアップデートの認証コードが一致しませんでした。IP: {0}, ユーザーID: {1}', $ip, $pending['user_id']));
                    // 検証に失敗した時点でコードは無効になるため、ログインフォームに戻す
                    $session->delete('DbUpdate.pending');
                    $message = __d('baser_core', '認証コードが正しくないか、有効期限が切れています。もう一度ログインしてください。');
                }
            }
        }

        $this->set([
            'mode' => $mode,
            'message' => $message,
            'isError' => $isError,
        ]);
        return null;
    }

    /**
     * 専用のログインを完了する
     *
     * セッション ID を作り直し、この画面専用のセッションキーにユーザー ID を保存する。
     * 管理画面のセッション（AuthAdmin）は作らない。
     *
     * @param int $userId
     * @return Response
     * @checked
     * @noTodo
     * @unitTest
     */
    private function completeLogin(int $userId): Response
    {
        $session = $this->getRequest()->getSession();
        $session->renew();
        $session->delete('DbUpdate.pending');
        $session->write('DbUpdate.userId', $userId);
        Log::notice(__d('baser_core', 'データベースのみアップデートの画面にログインしました。ユーザーID: {0}, IP: {1}', $userId, $this->getRequest()->clientIp()));
        return $this->redirect(['plugin' => 'BaserCore', 'controller' => 'DbUpdate', 'action' => 'index']);
    }

    /**
     * アップデートキーが一致するか確かめる
     *
     * キーの長さが処理時間に表れないよう、ハッシュ同士で比較する。文字列以外は不一致とする。
     *
     * @param string $key
     * @param mixed $input
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    private function isKeyMatched(string $key, mixed $input): bool
    {
        if (!is_string($input)) {
            return false;
        }
        return hash_equals(hash('sha256', $key), hash('sha256', $input));
    }

    /**
     * メールアドレスとパスワードから、DB 上で有効な admins のユーザーを取得する
     *
     * パスワードは管理画面のログインと同じハッシャーで照合する。
     * ユーザーが存在しない場合も、存在する場合と同じくパスワードの照合を行い、処理時間の差を小さくする。
     * 例外が発生した場合は取得できなかったものとする。
     *
     * @param string $email
     * @param string $password
     * @return \BaserCore\Model\Entity\User|null
     * @checked
     * @noTodo
     * @unitTest
     */
    private function findUserByPassword(string $email, string $password)
    {
        if ($email === '' || $password === '') {
            return null;
        }
        try {
            $user = TableRegistry::getTableLocator()->get('BaserCore.Users')->find()
                ->where(['Users.email' => $email, 'Users.status' => true])
                ->contain(['UserGroups'])
                ->first();
            // 管理画面のログインと同じハッシャーで照合する（HASH_TYPE=sha1 の場合は 4系のハッシュも照合する）
            $hasher = PasswordHasherFactory::build(
                BaserCorePlugin::getPasswordHasherConfig((array)Configure::read('BcPrefixAuth.Admin')) ?? 'Authentication.Default'
            );
            if (!$user || !is_string($user->password) || $user->password === '') {
                // 処理時間からユーザーの有無が分からないよう、ダミーのハッシュで照合する
                $hasher->check($password, self::DUMMY_PASSWORD_HASH);
                return null;
            }
            if ($hasher->check($password, $user->password) && $user->isAdmin()) {
                return $user;
            }
        } catch (\Throwable $e) {
            return null;
        }
        return null;
    }

    /**
     * 管理画面のセッションから、DB 上で有効な admins のユーザーを取得する
     *
     * セッションに保存されたユーザー情報は信用せず、id のみを使って DB から読み直す。
     * BcUtil::loginUser() は Form 認証器の結果を拾うため使用しない。
     *
     * @return \BaserCore\Model\Entity\User|null
     * @checked
     * @noTodo
     * @unitTest
     */
    private function getAdminUser()
    {
        try {
            $sessionUser = BcUtil::loginUserFromSession('Admin');
            if (!$sessionUser || empty($sessionUser->id)) {
                return null;
            }
            return $this->findAvailableAdmin((int)$sessionUser->id);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * この画面専用のセッションから、DB 上で有効な admins のユーザーを取得する
     *
     * 取得できない場合は、専用のセッションを削除する。
     *
     * @return \BaserCore\Model\Entity\User|null
     * @checked
     * @noTodo
     * @unitTest
     */
    private function getDbUpdateUser()
    {
        $session = $this->getRequest()->getSession();
        $userId = $session->read('DbUpdate.userId');
        if (!$userId) {
            return null;
        }
        $user = $this->findAvailableAdmin((int)$userId);
        if (!$user) {
            $session->delete('DbUpdate.userId');
        }
        return $user;
    }

    /**
     * ユーザー ID から、DB 上で有効な admins のユーザーを取得する
     *
     * 読み直しに失敗した場合（テーブルの構造が合わないなど）は取得できなかったものとする。
     *
     * @param int $userId
     * @return \BaserCore\Model\Entity\User|null
     * @checked
     * @noTodo
     * @unitTest
     */
    private function findAvailableAdmin(int $userId)
    {
        try {
            $user = TableRegistry::getTableLocator()->get('BaserCore.Users')->find()
                ->where(['Users.id' => $userId, 'Users.status' => true])
                ->contain(['UserGroups'])
                ->first();
            if ($user && $user->isAdmin()) {
                return $user;
            }
        } catch (\Throwable $e) {
            return null;
        }
        return null;
    }

    /**
     * 失敗を記録する
     *
     * @param string $cacheKey
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    private function addFailure(string $cacheKey): void
    {
        $failures = $this->getFailures($cacheKey);
        $failures[] = time();
        Cache::write($cacheKey, $failures, '_bc_update_');
    }

    /**
     * 期間内の失敗時刻の一覧を取得する
     *
     * @param string $cacheKey
     * @return int[]
     * @checked
     * @noTodo
     * @unitTest
     */
    private function getFailures(string $cacheKey): array
    {
        $failures = Cache::read($cacheKey, '_bc_update_');
        if (!is_array($failures)) {
            return [];
        }
        $threshold = time() - self::FAILURE_WINDOW;
        return array_values(array_filter($failures, fn($time) => $time > $threshold));
    }

    /**
     * 管理画面（ダッシュボード）の URL を取得する
     *
     * 生成に失敗した場合は空文字を返し、画面にリンクを出さない。
     *
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    private function getAdminUrl(): string
    {
        try {
            return Router::url([
                'prefix' => 'Admin',
                'plugin' => 'BaserCore',
                'controller' => 'Dashboard',
                'action' => 'index',
            ]);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * アップデートログを取得する
     *
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    private function getUpdateLog(): string
    {
        $file = LOGS . 'update.log';
        if (!file_exists($file)) {
            return '';
        }
        return (new BcFile($file))->read();
    }

}
