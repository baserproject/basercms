<?php
declare(strict_types=1);

namespace BcMcp\Service;

use BaserCore\Error\BcException;
use BaserCore\Utility\BcUtil;
use Psr\Http\Message\UploadedFileInterface;

/**
 * 画像の一時保管
 *
 * AI との会話の途中で利用者が専用ページから上げた画像を、記事などに使うまで預かる。
 * 保管場所は Web から直接開けない tmp 配下とし、預かった画像を配信する機能は持たない。
 *
 * 1件につき、記録（.json）と画像（.img）の2ファイルを使う。ファイル名はトークンの
 * ハッシュとし、トークンそのものはファイル名にも記録にも残さない。
 *
 * リンクを知った他のログイン利用者による差し替えや流用を防ぐため、
 * 操作のたびにリンクを作った本人かどうかを確かめる。
 */
class TemporaryImageService
{

    /**
     * リンクの有効期間（秒）
     */
    public const LINK_LIFETIME = 3600;

    /**
     * 上げた画像の有効期間（秒）
     */
    public const IMAGE_LIFETIME = 86400;

    /**
     * 1人が同時に持てる件数
     */
    public const MAX_PER_USER = 20;

    /**
     * 画像の大きさの上限（バイト）
     */
    public const MAX_SIZE = 10 * 1024 * 1024;

    /**
     * 受け付ける画像の種類と、保存に使う拡張子
     */
    private const TYPES = [
        IMAGETYPE_JPEG => ['ext' => 'jpg', 'type' => 'image/jpeg'],
        IMAGETYPE_PNG => ['ext' => 'png', 'type' => 'image/png'],
        IMAGETYPE_GIF => ['ext' => 'gif', 'type' => 'image/gif'],
    ];

    /**
     * 保管場所
     *
     * @var string
     */
    private string $dir;

    /**
     * Constructor
     *
     * @param string|null $dir 保管場所（省略時は tmp/bc_mcp/uploads/）
     */
    public function __construct(?string $dir = null)
    {
        $this->dir = $dir ?? TMP . 'bc_mcp' . DS . 'uploads' . DS;
    }

    /**
     * 画像の受け取り口を作る
     *
     * @param int $userId 作成するユーザーのID
     * @return array{token: string, expires: int} トークンと、リンクの期限（UNIX タイムスタンプ）
     * @throws \BaserCore\Error\BcException
     */
    public function create(int $userId): array
    {
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0770, true) && !is_dir($this->dir)) {
            throw new BcException('画像の一時保管場所を作成できませんでした。tmp フォルダの書き込み権限を確認してください。');
        }
        $this->clean();
        if ($this->countByUser($userId) >= self::MAX_PER_USER) {
            throw new BcException(sprintf(
                '同時に作成できるアップロード用リンクは%d件までです。上げた画像を使うか、期限が切れるまでお待ちください。',
                self::MAX_PER_USER
            ));
        }
        $token = bin2hex(random_bytes(32));
        $expires = time() + self::LINK_LIFETIME;
        $this->writeRecord($token, [
            'user_id' => $userId,
            'link_expires' => $expires,
            'image_expires' => null,
            'image_type' => null,
        ]);
        return ['token' => $token, 'expires' => $expires];
    }

    /**
     * 有効な記録を取得する
     *
     * 存在しない・期限切れ・他人のものは区別せず null を返す。
     *
     * @param string $token トークン
     * @param int|null $userId 操作するユーザーのID
     * @return array|null
     */
    public function find(string $token, ?int $userId): ?array
    {
        if (!$userId || !$this->isToken($token)) return null;
        $record = $this->readRecord($this->getPath($token, 'json'));
        if (!$record || $record['user_id'] !== $userId || $this->isExpired($record)) return null;
        return $record;
    }

    /**
     * 画像を受け付けられる状態かどうか
     *
     * 上げた画像の期限はリンクより長いため、リンクの期限は別に確かめる。
     *
     * @param string $token トークン
     * @param int|null $userId 操作するユーザーのID
     * @return bool
     */
    public function isAcceptable(string $token, ?int $userId): bool
    {
        $record = $this->find($token, $userId);
        return $record && $record['link_expires'] > time();
    }

    /**
     * 画像を預かる
     *
     * すでに預かっている場合は置き換える。
     *
     * @param string $token トークン
     * @param int|null $userId 操作するユーザーのID
     * @param \Psr\Http\Message\UploadedFileInterface|null $file アップロードされたファイル
     * @return void
     * @throws \BaserCore\Error\BcException
     */
    public function store(string $token, ?int $userId, ?UploadedFileInterface $file): void
    {
        if (!$this->isAcceptable($token, $userId)) {
            throw new BcException('このリンクは使えません。');
        }
        if (!$file || $file->getError() === UPLOAD_ERR_NO_FILE) {
            throw new BcException('画像を選んでください。');
        }
        $tooLarge = sprintf('画像が大きすぎます。%s以下の画像を選んでください。', $this->getMaxSizeLabel());
        if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new BcException($tooLarge);
        }
        if ($file->getError() !== UPLOAD_ERR_OK) {
            throw new BcException('アップロードに失敗しました。もう一度お試しください。');
        }
        if ($file->getSize() > $this->getMaxSize()) {
            throw new BcException($tooLarge);
        }

        // 検査に通るまで、預かっている画像には触れない
        $work = $this->getPath($token, bin2hex(random_bytes(8)) . '.tmp');
        try {
            $file->moveTo($work);
            // 拡張子と申告された種類は信用せず、内容から判定する
            $info = @getimagesize($work);
            if (!$info || !$info[0] || !$info[1] || !isset(self::TYPES[$info[2]])) {
                throw new BcException('対応していない形式です。JPEG・PNG・GIF の画像を選んでください。');
            }
            if (!rename($work, $this->getPath($token, 'img'))) {
                throw new BcException('画像を保存できませんでした。');
            }
        } finally {
            if (is_file($work)) unlink($work);
        }

        $record = $this->readRecord($this->getPath($token, 'json'));
        if (!$record) throw new BcException('このリンクは使えません。');
        $record['image_type'] = $info[2];
        $record['image_expires'] = time() + self::IMAGE_LIFETIME;
        $this->writeRecord($token, $record);
    }

    /**
     * 預かった画像を、保存処理へ渡せる形で取り出す
     *
     * 保存処理は渡されたファイルを回転したり削除したりするため、複製を渡す。
     * 保存に失敗したときは、預かった画像でやり直せる。複製は呼び出し側で削除する。
     *
     * @param string $token トークン
     * @param int|null $userId 操作するユーザーのID
     * @return array アップロード情報の配列
     * @throws \BaserCore\Error\BcException
     */
    public function getFileData(string $token, ?int $userId): array
    {
        $record = $this->find($token, $userId);
        if (!$record) {
            throw new BcException('アップロード用リンクが見つからないか、期限が切れています。addImageUploadLink で作り直してください。');
        }
        $source = $this->getPath($token, 'img');
        $type = self::TYPES[(int)$record['image_type']] ?? null;
        if (!$type || !is_file($source)) {
            throw new BcException('画像がまだ上がっていません。利用者にリンクを開いて画像を上げてもらってから、もう一度実行してください。');
        }
        $name = 'upload_' . bin2hex(random_bytes(8)) . '.' . $type['ext'];
        $path = sys_get_temp_dir() . DS . $name;
        if (!copy($source, $path)) {
            throw new BcException('画像を取り出せませんでした。');
        }
        return [
            'name' => $name,
            'type' => $type['type'],
            'tmp_name' => $path,
            'error' => UPLOAD_ERR_OK,
            'size' => filesize($path),
            'ext' => $type['ext'],
        ];
    }

    /**
     * 記録と画像を削除する
     *
     * @param string $token トークン
     * @return void
     */
    public function delete(string $token): void
    {
        if (!$this->isToken($token)) return;
        $this->deleteFiles($this->getPath($token, 'json'));
    }

    /**
     * 受け付ける大きさの上限を取得する
     *
     * @return int バイト数
     */
    public function getMaxSize(): int
    {
        $limits = [self::MAX_SIZE];
        foreach(['upload_max_filesize', 'post_max_size'] as $key) {
            $limit = (int)BcUtil::convertSize((string)ini_get($key));
            // 0 は無制限を表す
            if ($limit > 0) $limits[] = $limit;
        }
        return min($limits);
    }

    /**
     * 受け付ける大きさの上限を、表示用の文字列で取得する
     *
     * @return string
     */
    public function getMaxSizeLabel(): string
    {
        return floor($this->getMaxSize() / 1024 / 1024 * 10) / 10 . 'MB';
    }

    /**
     * 期限切れのファイルを片付ける
     *
     * @return void
     */
    public function clean(): void
    {
        foreach(glob($this->dir . '*.json') ?: [] as $path) {
            $record = $this->readRecord($path);
            if ($record? $this->isExpired($record) : $this->isAbandoned($path)) $this->deleteFiles($path);
        }
        // 記録のない画像や、処理の中断で残った作業用ファイル
        foreach(array_merge(glob($this->dir . '*.img') ?: [], glob($this->dir . '*.tmp') ?: []) as $path) {
            $json = $this->dir . strstr(basename($path), '.', true) . '.json';
            if (is_file($json) && str_ends_with($path, '.img')) continue;
            if ($this->isAbandoned($path)) @unlink($path);
        }
    }

    /**
     * トークンの形式かどうか
     *
     * @param string $token トークン
     * @return bool
     */
    private function isToken(string $token): bool
    {
        return (bool)preg_match('/\A[0-9a-f]{64}\z/', $token);
    }

    /**
     * ファイルのパスを取得する
     *
     * @param string $token トークン
     * @param string $suffix 拡張子
     * @return string
     */
    private function getPath(string $token, string $suffix): string
    {
        return $this->dir . hash('sha256', $token) . '.' . $suffix;
    }

    /**
     * 期限切れかどうか
     *
     * @param array $record 記録
     * @return bool
     */
    private function isExpired(array $record): bool
    {
        return max($record['link_expires'], (int)$record['image_expires']) <= time();
    }

    /**
     * 持ち主の分からないファイルが、残しておく期間を過ぎているかどうか
     *
     * 書き込みの途中のファイルを消さないよう、画像の有効期間だけ待つ。
     *
     * @param string $path パス
     * @return bool
     */
    private function isAbandoned(string $path): bool
    {
        return (int)@filemtime($path) < time() - self::IMAGE_LIFETIME;
    }

    /**
     * ユーザーが持っている件数を数える
     *
     * @param int $userId ユーザーID
     * @return int
     */
    private function countByUser(int $userId): int
    {
        $count = 0;
        foreach(glob($this->dir . '*.json') ?: [] as $path) {
            $record = $this->readRecord($path);
            if ($record && $record['user_id'] === $userId) $count++;
        }
        return $count;
    }

    /**
     * 記録を読み込む
     *
     * @param string $path 記録のパス
     * @return array|null 読めない・形が崩れている場合は null
     */
    private function readRecord(string $path): ?array
    {
        $json = is_file($path)? @file_get_contents($path) : false;
        $record = $json? json_decode($json, true) : null;
        if (!is_array($record) || !is_int($record['user_id'] ?? null) || !is_int($record['link_expires'] ?? null)) return null;
        return $record + ['image_expires' => null, 'image_type' => null];
    }

    /**
     * 記録を書き込む
     *
     * 読み込み側が書きかけの内容を読まないよう、別名で書いてから置き換える。
     *
     * @param string $token トークン
     * @param array $record 記録
     * @return void
     * @throws \BaserCore\Error\BcException
     */
    private function writeRecord(string $token, array $record): void
    {
        $work = $this->getPath($token, bin2hex(random_bytes(8)) . '.tmp');
        if (@file_put_contents($work, json_encode($record)) === false || !rename($work, $this->getPath($token, 'json'))) {
            throw new BcException('画像の一時保管場所に書き込めませんでした。tmp フォルダの書き込み権限を確認してください。');
        }
    }

    /**
     * 1件分のファイルを削除する
     *
     * @param string $jsonPath 記録のパス
     * @return void
     */
    private function deleteFiles(string $jsonPath): void
    {
        foreach([$jsonPath, substr($jsonPath, 0, -4) . 'img'] as $path) {
            if (is_file($path)) @unlink($path);
        }
    }

}
