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
 * 1つのリンクで複数の画像を預かる。リンクごとに記録（.json）を1つ、画像ごとに番号を付けた
 * ファイル（.1.img など）を1つ使う。ファイル名はトークンのハッシュとし、トークンそのものは
 * ファイル名にも記録にも残さない。
 *
 * リンクを知った他のログイン利用者による差し替えや流用を防ぐため、
 * 操作のたびにリンクを作った本人かどうかを確かめる。
 */
class TemporaryImageService
{

    /**
     * ツールの引数で、預かった画像を指すときの接頭辞
     */
    public const VALUE_PREFIX = 'upload:';

    /**
     * 預かるものの呼び名と数え方、リンクを作るツールの名前
     */
    protected const LABEL = '画像';
    protected const UNIT = '枚';
    protected const LINK_TOOL = 'addImageUploadLink';

    /**
     * 保管場所のフォルダ名
     */
    protected const DIR_NAME = 'uploads';

    /**
     * リンクの有効期間（秒）
     */
    public const LINK_LIFETIME = 3600;

    /**
     * 上げた画像の有効期間（秒）
     */
    public const IMAGE_LIFETIME = 86400;

    /**
     * 1人が同時に持てるリンクの件数
     */
    public const MAX_PER_USER = 20;

    /**
     * 1つのリンクで預かる画像の枚数
     */
    public const MAX_IMAGES_PER_LINK = 20;

    /**
     * 1人が同時に預けられる画像の枚数
     */
    public const MAX_IMAGES_PER_USER = 50;

    /**
     * 画像の大きさの上限（バイト）
     */
    public const MAX_SIZE = 10 * 1024 * 1024;

    /**
     * 1人が同時に預けられる大きさの合計（バイト）
     */
    public const MAX_TOTAL_SIZE = 500 * 1024 * 1024;

    /**
     * 画像の名前の最大文字数
     */
    public const NAME_MAX_LENGTH = 50;

    /**
     * 画像の名前の最大バイト数
     *
     * 名前を base64 でファイル名に含める保存先でも、ファイル名の上限を超えない長さにする
     */
    public const NAME_MAX_BYTES = 150;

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
    protected string $dir;

    /**
     * Constructor
     *
     * @param string|null $dir 保管場所（省略時は tmp/bc_mcp/ の下）
     */
    public function __construct(?string $dir = null)
    {
        $this->dir = $dir ?? TMP . 'bc_mcp' . DS . static::DIR_NAME . DS;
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
            throw new BcException(static::LABEL . 'の一時保管場所を作成できませんでした。tmp フォルダの書き込み権限を確認してください。');
        }
        $this->clean();
        $token = bin2hex(random_bytes(32));
        $expires = time() + static::LINK_LIFETIME;
        $this->withLock(function() use ($token, $userId, $expires) {
            if (count($this->findByUser($userId)) >= static::MAX_PER_USER) {
                throw new BcException(sprintf(
                    '同時に作成できるアップロード用リンクは%d件までです。上げた%sを使うか、期限が切れるまでお待ちください。',
                    static::MAX_PER_USER,
                    static::LABEL
                ));
            }
            $this->writeRecord($token, ['user_id' => $userId, 'link_expires' => $expires, 'last_no' => 0, 'images' => []]);
        });
        return ['token' => $token, 'expires' => $expires];
    }

    /**
     * 有効な記録を取得する
     *
     * 存在しない・期限切れ・他人のものは区別せず null を返す。期限の切れた画像は含めない。
     *
     * @param string $token トークン
     * @param int|null $userId 操作するユーザーのID
     * @return array|null
     */
    public function find(string $token, ?int $userId): ?array
    {
        if (!$userId || !$this->isToken($token)) return null;
        $record = $this->readRecord($this->getPath($token, 'json'));
        if (!$record || $record['user_id'] !== $userId) return null;
        $record['images'] = $this->getValidImages($record);
        return $this->isExpired($record)? null : $record;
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
     * 画像を1枚預かる
     *
     * @param string $token トークン
     * @param int|null $userId 操作するユーザーのID
     * @param \Psr\Http\Message\UploadedFileInterface|null $file アップロードされたファイル
     * @return int 画像の番号
     * @throws \BaserCore\Error\BcException
     */
    public function store(string $token, ?int $userId, ?UploadedFileInterface $file): int
    {
        if (!$this->isAcceptable($token, $userId)) {
            throw new BcException('このリンクは使えません。');
        }
        if (!$file || $file->getError() === UPLOAD_ERR_NO_FILE) {
            throw new BcException(static::LABEL . 'を選んでください。');
        }
        $tooLarge = sprintf('%1$sが大きすぎます。%2$s以下の%1$sを選んでください。', static::LABEL, $this->getMaxSizeLabel());
        if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new BcException($tooLarge);
        }
        if ($file->getError() !== UPLOAD_ERR_OK) {
            throw new BcException('アップロードに失敗しました。もう一度お試しください。');
        }
        if ($file->getSize() > $this->getMaxSize()) {
            throw new BcException($tooLarge);
        }

        $work = $this->getPath($token, bin2hex(random_bytes(8)) . '.tmp');
        try {
            $file->moveTo($work);
            $info = $this->inspect($work, (string)$file->getClientFilename());
            return $this->withLock(function() use ($token, $userId, $work, $info) {
                $record = $this->find($token, $userId);
                if (!$record) throw new BcException('このリンクは使えません。');
                if (count($record['images']) >= static::MAX_IMAGES_PER_LINK) {
                    throw new BcException(sprintf('1つのリンクで上げられる%sは%d%sまでです。', static::LABEL, static::MAX_IMAGES_PER_LINK, static::UNIT));
                }
                $kept = array_merge(...array_column($this->findByUser($userId), 'images'));
                $size = filesize($work);
                if (count($kept) >= static::MAX_IMAGES_PER_USER
                    || array_sum(array_column($kept, 'size')) + $size > static::MAX_TOTAL_SIZE) {
                    throw new BcException(sprintf(
                        '同時に預けられる%1$sは%2$d%3$sまで（合計%4$dMBまで）です。上げた%1$sを使うか、期限が切れるまでお待ちください。',
                        static::LABEL,
                        static::MAX_IMAGES_PER_USER,
                        static::UNIT,
                        static::MAX_TOTAL_SIZE / 1024 / 1024
                    ));
                }
                // 使い終わった番号が別の画像を指さないよう、番号は使い回さない
                $no = ++$record['last_no'];
                if (!rename($work, $this->getPath($token, $no . '.img'))) {
                    throw new BcException(static::LABEL . 'を保存できませんでした。');
                }
                $record['images'][$no] = $info + [
                    'size' => $size,
                    'expires' => time() + static::IMAGE_LIFETIME,
                ];
                $this->writeRecord($token, $record);
                return $no;
            });
        } finally {
            if (is_file($work)) unlink($work);
        }
    }

    /**
     * 預かった画像を、本人の操作で取り消す
     *
     * @param string $token トークン
     * @param int|null $userId 操作するユーザーのID
     * @param int $no 画像の番号
     * @return void
     * @throws \BaserCore\Error\BcException
     */
    public function remove(string $token, ?int $userId, int $no): void
    {
        if (!$this->isAcceptable($token, $userId)) {
            throw new BcException('このリンクは使えません。');
        }
        $this->deleteImage($token, $no);
    }

    /**
     * ツールの引数の値が指す画像を取得する
     *
     * 値は「upload:トークン」で上がった画像のすべて、「upload:トークン/番号」で1枚を指す。
     *
     * @param string $value ツールの引数の値
     * @param int|null $userId 操作するユーザーのID
     * @return array{token: string, no: int, value: string, name: string}[] 画像の一覧。1枚以上
     * @throws \BaserCore\Error\BcException
     */
    public function getImages(string $value, ?int $userId): array
    {
        [$token, $no] = explode('/', substr($value, strlen(static::VALUE_PREFIX)), 2) + [1 => null];
        $record = $this->find($token, $userId);
        if (!$record) {
            throw new BcException('アップロード用リンクが見つからないか、期限が切れています。' . static::LINK_TOOL . ' で作り直してください。');
        }
        $images = [];
        foreach($record['images'] as $imageNo => $image) {
            if ($no !== null && $no !== (string)$imageNo) continue;
            $images[] = [
                'token' => $token,
                'no' => $imageNo,
                'value' => static::VALUE_PREFIX . $token . '/' . $imageNo,
                'name' => $image['name'],
            ];
        }
        if (!$images) {
            throw new BcException($no === null
                ? sprintf('%1$sがまだ上がっていません。利用者にリンクを開いて%1$sを上げてもらってから、もう一度実行してください。', static::LABEL)
                : sprintf('指定された番号の%1$sが見つかりません。すでに使ったか、取り消された%1$sです。', static::LABEL));
        }
        return $images;
    }

    /**
     * 預かった画像を、保存処理へ渡せる形で取り出す
     *
     * 保存処理は渡されたファイルを回転したり削除したりするため、複製を渡す。
     * 保存に失敗したときは、預かった画像でやり直せる。複製は呼び出し側で削除する。
     *
     * @param string $token トークン
     * @param int|null $userId 操作するユーザーのID
     * @param int $no 画像の番号
     * @return array アップロード情報の配列
     * @throws \BaserCore\Error\BcException
     */
    public function getFileData(string $token, ?int $userId, int $no): array
    {
        $image = $this->find($token, $userId)['images'][$no] ?? null;
        $source = $this->getPath($token, $no . '.img');
        $type = $image? $this->getFileType($image) : null;
        if (!$type || !is_file($source)) {
            throw new BcException(static::LABEL . 'が見つかりません。すでに使ったか、期限が切れています。');
        }
        $name = 'upload_' . bin2hex(random_bytes(8)) . '.' . $type['ext'];
        $path = sys_get_temp_dir() . DS . $name;
        if (!copy($source, $path)) {
            throw new BcException(static::LABEL . 'を取り出せませんでした。');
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
     * 受け取ったファイルを調べて、記録する名前と種類を決める
     *
     * 拡張子と申告された種類は信用せず、内容から判定する。
     *
     * @param string $path ファイルのパス
     * @param string $filename 元のファイル名
     * @return array{name: string, type: int|string}
     * @throws \BaserCore\Error\BcException 受け付けないファイルの場合
     */
    public function inspect(string $path, string $filename): array
    {
        $info = @getimagesize($path);
        if (!$info || !$info[0] || !$info[1] || !isset(self::TYPES[$info[2]])) {
            throw new BcException('対応していない形式です。JPEG・PNG・GIF の画像を選んでください。');
        }
        return ['name' => $this->normalizeName($filename), 'type' => $info[2]];
    }

    /**
     * 記録した種類から、保存に使う拡張子と Content-Type を取得する
     *
     * @param array $image 画像の記録
     * @return array{ext: string, type: string}|null
     */
    protected function getFileType(array $image): ?array
    {
        return self::TYPES[(int)$image['type']] ?? null;
    }

    /**
     * 使い終わった画像を削除する
     *
     * 画像がなくなったリンクは、使い終わったものとして閉じる。
     *
     * @param string $token トークン
     * @param int|null $no 画像の番号。省略時はリンクごと削除する
     * @return void
     */
    public function delete(string $token, ?int $no = null): void
    {
        if (!$this->isToken($token)) return;
        if ($no !== null && $this->deleteImage($token, $no)) return;
        $this->deleteFiles($this->getPath($token, 'json'));
    }

    /**
     * 受け付ける大きさの上限を取得する
     *
     * @return int バイト数
     */
    public function getMaxSize(): int
    {
        $limits = [static::MAX_SIZE];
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
        $this->withLock(function() {
            foreach(glob($this->dir . '*.json') ?: [] as $path) {
                $record = $this->readRecord($path);
                if ($record? $this->isExpired($record) : $this->isAbandoned($path)) $this->deleteFiles($path);
            }
            // 期限の切れた画像、記録のない画像、処理の中断で残った作業用ファイル
            foreach(array_merge(glob($this->dir . '*.img') ?: [], glob($this->dir . '*.tmp') ?: []) as $path) {
                if ($this->isAbandoned($path)) @unlink($path);
            }
        });
    }

    /**
     * トークンの形式かどうか
     *
     * @param string $token トークン
     * @return bool
     */
    protected function isToken(string $token): bool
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
    protected function getPath(string $token, string $suffix): string
    {
        return $this->dir . hash('sha256', $token) . '.' . $suffix;
    }

    /**
     * 期限切れかどうか
     *
     * @param array $record 記録
     * @return bool
     */
    protected function isExpired(array $record): bool
    {
        return $record['link_expires'] <= time() && !$this->getValidImages($record);
    }

    /**
     * 期限の切れていない画像を取得する
     *
     * @param array $record 記録
     * @return array 画像の番号をキーとした一覧
     */
    protected function getValidImages(array $record): array
    {
        return array_filter($record['images'], fn($image) => ($image['expires'] ?? 0) > time());
    }

    /**
     * 持ち主の分からないファイルが、残しておく期間を過ぎているかどうか
     *
     * 書き込みの途中のファイルを消さないよう、画像の有効期間だけ待つ。
     *
     * @param string $path パス
     * @return bool
     */
    protected function isAbandoned(string $path): bool
    {
        return (int)@filemtime($path) < time() - static::IMAGE_LIFETIME;
    }

    /**
     * ユーザーが持っている、期限内の記録を取得する
     *
     * @param int $userId ユーザーID
     * @return array 記録の一覧。期限の切れた画像は含めない
     */
    protected function findByUser(int $userId): array
    {
        $records = [];
        foreach(glob($this->dir . '*.json') ?: [] as $path) {
            $record = $this->readRecord($path);
            if (!$record || $record['user_id'] !== $userId || $this->isExpired($record)) continue;
            $record['images'] = $this->getValidImages($record);
            $records[] = $record;
        }
        return $records;
    }

    /**
     * 記録を読み込む
     *
     * @param string $path 記録のパス
     * @return array|null 読めない・形が崩れている場合は null
     */
    protected function readRecord(string $path): ?array
    {
        $json = is_file($path)? @file_get_contents($path) : false;
        $record = $json? json_decode($json, true) : null;
        if (!is_array($record)
            || !is_int($record['user_id'] ?? null)
            || !is_int($record['link_expires'] ?? null)
            || !is_int($record['last_no'] ?? null)
            || !is_array($record['images'] ?? null)
        ) {
            return null;
        }
        return $record;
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
    protected function writeRecord(string $token, array $record): void
    {
        $work = $this->getPath($token, bin2hex(random_bytes(8)) . '.tmp');
        if (@file_put_contents($work, json_encode($record)) === false || !rename($work, $this->getPath($token, 'json'))) {
            throw new BcException(static::LABEL . 'の一時保管場所に書き込めませんでした。tmp フォルダの書き込み権限を確認してください。');
        }
    }

    /**
     * 1件分のファイルを削除する
     *
     * @param string $jsonPath 記録のパス
     * @return void
     */
    protected function deleteFiles(string $jsonPath): void
    {
        foreach([$jsonPath, ...(glob(substr($jsonPath, 0, -4) . '*.img') ?: [])] as $path) {
            if (is_file($path)) @unlink($path);
        }
    }

    /**
     * 画像を1枚削除する
     *
     * @param string $token トークン
     * @param int $no 画像の番号
     * @return bool 画像が残っているかどうか
     */
    protected function deleteImage(string $token, int $no): bool
    {
        return $this->withLock(function() use ($token, $no) {
            $record = $this->readRecord($this->getPath($token, 'json'));
            if (!$record) return false;
            if (isset($record['images'][$no])) {
                unset($record['images'][$no]);
                $this->writeRecord($token, $record);
                @unlink($this->getPath($token, $no . '.img'));
            }
            return (bool)$this->getValidImages($record);
        });
    }

    /**
     * ほかの処理と重ならないようにして実行する
     *
     * 画像を続けて上げたときに、記録の書き込みが競合して失われるのを防ぐ。
     *
     * @param callable $callback 実行する処理
     * @return mixed 処理の戻り値
     * @throws \BaserCore\Error\BcException
     */
    protected function withLock(callable $callback): mixed
    {
        if (!is_dir($this->dir)) return $callback();
        $handle = @fopen($this->dir . '.lock', 'c');
        if (!$handle || !flock($handle, LOCK_EX)) {
            throw new BcException(static::LABEL . 'の一時保管場所に書き込めませんでした。tmp フォルダの書き込み権限を確認してください。');
        }
        try {
            return $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * 元のファイル名から、画像の名前を作る
     *
     * 画面と画像一覧での表示にだけ使い、保存先のファイル名には使わない。
     *
     * @param string $filename 元のファイル名
     * @return string 拡張子を除いた名前。使える文字がない場合は空文字
     */
    protected function normalizeName(string $filename): string
    {
        $filename = mb_scrub($filename, 'UTF-8');
        // Mac から上げると濁点が分かれた文字になり、検索で見つからなくなるため、1文字にまとめる
        if (class_exists(\Normalizer::class)) $filename = \Normalizer::normalize($filename) ?: $filename;
        $name = preg_replace('/\.[^.]*\z/u', '', basename(str_replace('\\', '/', $filename)));
        $name = trim((string)preg_replace('/[\p{Cc}\p{Cf}]/u', '', $name));
        return mb_strcut(mb_substr($name, 0, static::NAME_MAX_LENGTH), 0, static::NAME_MAX_BYTES);
    }

}
