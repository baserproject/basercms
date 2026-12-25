<?php
declare(strict_types=1);

namespace BcMcp\Mcp\BcBurgerEditor;

use BaserCore\Service\PermissionsServiceInterface;
use BaserCore\Service\UsersServiceInterface;
use BaserCore\Utility\BcUtil;
use BcBurgerEditor\Lib\BurgerEditorUtil;
use BcBurgerEditor\Service\BurgerEditorService;
use BcMcp\Mcp\BaseMcpTool;
use BcMcp\Mcp\UploadedImageTrait;
use BcMcp\Service\TemporaryImageService;
use Cake\Core\Plugin;
use Cake\Http\ServerRequest;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use Cake\Utility\Hash;
use Laminas\Diactoros\UploadedFile;
use Psr\Http\Message\UploadedFileInterface;

/**
 * BurgerEditor の画像ツールクラス
 *
 * BurgerEditor の画像一覧にある画像の登録・検索・削除を提供する。
 */
class BurgerEditorImagesTool extends BaseMcpTool
{

    use UploadedImageTrait;

    /**
     * 1回の実行で画像の登録を続ける時間（秒）
     *
     * 枚数や大きさによってはクライアントの待ち時間を超えるため、残りは次の実行に分ける
     */
    private const TIME_LIMIT = 20;

    /**
     * BurgerEditor の画像を使っているか調べるテーブルと項目
     */
    private const USAGE_TARGETS = [
        'BaserCore.Pages' => ['type' => '固定ページ', 'fields' => ['contents', 'draft']],
        'BcBlog.BlogPosts' => ['type' => 'ブログ記事', 'fields' => ['content', 'detail', 'content_draft', 'detail_draft']],
    ];

    /**
     * BurgerEditor の画像のツールを登録する
     *
     * @param \Mcp\Server\McpServer $server SDK のサーバー
     * @return \Mcp\Server\McpServer
     */
    public function registerTools(\Mcp\Server\McpServer $server): \Mcp\Server\McpServer
    {
        return $server
            ->tool(
                name: 'getBurgerEditorImages',
                description: 'BurgerEditor の画像一覧にある画像を検索します。新しい順に返します',
                callback: [$this, 'getBurgerEditorImages'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_READ,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'keyword' => ['type' => 'string', 'description' => '画像の名前か番号の一部（省略時は全て）'],
                        'limit' => ['type' => 'number', 'description' => '取得件数（省略時は20件、最大100件）'],
                        'page' => ['type' => 'number', 'description' => 'ページ番号（省略時は1ページ目）'],
                    ]
                ]
            )
            ->tool(
                name: 'addBurgerEditorImages',
                description: 'BurgerEditor の画像一覧に画像を登録します。addImageUploadLink のリンクに複数枚上がっている場合は、まとめて登録します。登録した画像は、管理画面の BurgerEditor で選べるようになります。ページの本文には入りません。'
                    . '利用者の手元にある画像は、先に addImageUploadLink で上げてもらってください。'
                    . '戻り値に remaining がある場合は、まだ登録していない画像が残っているので、同じ image でもう一度実行してください。'
                    . '登録した画像は、使うページが下書きでも、URL を知っていれば誰でも見られます',
                callback: [$this, 'addBurgerEditorImages'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_CREATE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'image' => ['type' => 'string', 'description' => '画像（必須）。addImageUploadLink が返した image の値（upload:…。末尾に「/番号」を付けると1枚だけを指す）、または公開されている画像のURL。JPEG・PNG・GIF'],
                        'name' => ['type' => 'string', 'description' => '画像一覧に表示する名前（' . TemporaryImageService::NAME_MAX_LENGTH . '文字まで、拡張子は不要）。複数枚の場合は末尾に番号を付ける。省略時は元のファイル名'],
                    ],
                    'required' => ['image']
                ]
            )
            ->tool(
                name: 'deleteBurgerEditorImage',
                description: 'BurgerEditor の画像一覧から画像を1枚削除します。元に戻せません。'
                    . '固定ページかブログ記事（草稿を含む）で使っている画像は削除できません。カスタムコンテンツやテーマで使っているかどうかは調べないため、'
                    . '実行する前に、画像の名前と URL を利用者に示して、削除してよいか確認してください',
                callback: [$this, 'deleteBurgerEditorImage'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_DELETE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'file' => ['type' => 'string', 'description' => '削除する画像（必須）。getBurgerEditorImages が返した file の値'],
                    ],
                    'required' => ['file']
                ]
            );
    }

    /**
     * 権限チェック用のURLを取得する
     *
     * BurgerEditor には管理 API がないため、画像を使うコンテンツの権限で判定する。
     * BurgerEditor を利用する権限は、ツールの中で canUseBurgerEditor() が確かめる。
     *
     * @param string $action
     * @param array $args
     * @return array|false
     */
    public static function getPermissionUrl($action, $args = [])
    {
        return match ($action) {
            'getBurgerEditorImages' => ['GET' => ['/bc-blog/blog_posts/index.json', '/baser-core/pages/index.json']],
            'addBurgerEditorImages',
            'deleteBurgerEditorImage' => ['POST' => ['/bc-blog/blog_posts/add.json', '/baser-core/pages/add.json']],
            default => false
        };
    }

    /**
     * 画像を検索する
     *
     * @param string|null $keyword 画像の名前か番号の一部
     * @param int|null $limit 取得件数
     * @param int|null $page ページ番号
     * @param int|null $loginUserId 操作者のユーザーID
     * @return array
     */
    public function getBurgerEditorImages(?string $keyword = null, ?int $limit = 20, ?int $page = 1, ?int $loginUserId = null): array
    {
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        return $this->executeWithErrorHandling(function() use ($keyword, $limit, $page, $loginUserId) {
            if (!$this->canUseBurgerEditor('img_list', 'GET', $loginUserId)) {
                return $this->createErrorResponse('BurgerEditor の画像一覧を見る権限がありません');
            }
            $images = $this->createService()->searchImages($keyword === ''? null : $keyword);
            $limit = $this->clampLimit($limit);
            $page = max(1, (int)$page);
            $pageImages = array_slice($images, ($page - 1) * $limit, $limit);
            return $this->createSuccessResponse([
                'data' => array_map([$this, 'formatImage'], $pageImages),
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'count' => count($pageImages),
                    'total' => count($images),
                ]
            ]);
        });
    }

    /**
     * 画像を登録する
     *
     * 複数枚のうち一部が失敗しても、ほかの画像は登録する。
     *
     * @param string $image 画像を指す値
     * @param string|null $name 画像一覧に表示する名前
     * @param int|null $loginUserId 操作者のユーザーID
     * @return array
     */
    public function addBurgerEditorImages(string $image, ?string $name = null, ?int $loginUserId = null): array
    {
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        return $this->executeWithErrorHandling(function() use ($image, $name, $loginUserId) {
            if (!$this->canUseBurgerEditor('img_upload', 'POST', $loginUserId)) {
                return $this->createErrorResponse('BurgerEditor に画像を登録する権限がありません');
            }
            $name = trim((string)$name);
            if (mb_strlen($name) > TemporaryImageService::NAME_MAX_LENGTH || strlen($name) > TemporaryImageService::NAME_MAX_BYTES) {
                return $this->createErrorResponse(sprintf('名前が長すぎます。%d文字以内で指定してください', TemporaryImageService::NAME_MAX_LENGTH));
            }

            $service = $this->createService();
            BurgerEditorUtil::ensureUploadDirProtection();
            if (!is_writable($service->getImageFileBaseDir())) {
                return $this->createErrorResponse('アップロードフォルダに書き込めません');
            }

            $targets = $this->splitImageValue($image, $loginUserId);
            $start = microtime(true);
            $saved = $errors = [];
            $remaining = count($targets);
            foreach($targets as $value => $originalName) {
                if ($saved && microtime(true) - $start > self::TIME_LIMIT) break;
                $imageName = $originalName;
                if ($name !== '') {
                    $imageName = count($targets) > 1? $name . ' ' . substr(strrchr($value, '/'), 1) : $name;
                }
                try {
                    $saved[] = $this->saveImage($service, $value, $imageName, $loginUserId);
                } catch (\Throwable $e) {
                    $errors[] = ['image' => $value, 'name' => $imageName, 'message' => $e->getMessage()];
                }
                $remaining--;
            }
            if (!$saved) {
                return $this->createErrorResponse(implode('、', array_unique(array_column($errors, 'message'))));
            }
            $result = ['data' => $saved];
            if ($errors) $result['errors'] = $errors;
            if ($remaining) $result['remaining'] = $remaining;
            return $this->createSuccessResponse(
                $result,
                [],
                sprintf('BurgerEditor に画像を%d枚登録しました。', count($saved)),
                $loginUserId
            );
        });
    }

    /**
     * 画像を削除する
     *
     * @param string $file 画像のファイル名
     * @param int|null $loginUserId 操作者のユーザーID
     * @return array
     */
    public function deleteBurgerEditorImage(string $file, ?int $loginUserId = null): array
    {
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        return $this->executeWithErrorHandling(function() use ($file, $loginUserId) {
            if (!$this->canUseBurgerEditor('img_delete', 'POST', $loginUserId)) {
                return $this->createErrorResponse('BurgerEditor の画像を削除する権限がありません');
            }
            $service = $this->createService();
            $image = $this->findImage($service, $file);
            if (!$image) {
                return $this->createErrorResponse('指定された画像が見つかりません。getBurgerEditorImages が返した file の値を指定してください');
            }
            $usages = $this->findUsages($image['url']);
            if ($usages) {
                return $this->createErrorResponse('この画像は使われているため、削除できません。使っている場所: ' . implode('、', $usages));
            }
            if (!$service->deleteImage($image['file'])) {
                return $this->createErrorResponse('画像の削除に失敗しました');
            }
            $message = sprintf('BurgerEditor の画像「%s」を削除しました。', $image['name']);
            return $this->createSuccessResponse(['message' => $message], [], $message, $loginUserId);
        });
    }

    /**
     * 管理画面の BurgerEditor で、同じ操作をする権限があるかどうか
     *
     * @param string $action BurgerEditorController のアクション
     * @param string $method HTTP メソッド
     * @param int|null $loginUserId 操作者のユーザーID
     * @return bool
     */
    private function canUseBurgerEditor(string $action, string $method, ?int $loginUserId): bool
    {
        if (!$loginUserId) return false;
        $url = BcUtil::getPrefix() . '/bc-burger-editor/burger_editor/' . $action;
        // PermissionsService は解決できない URL を許可とみなすため、管理画面として解決できることを先に確かめる
        try {
            $params = Router::parseRequest(new ServerRequest(['url' => $url]));
        } catch (\Throwable) {
            return false;
        }
        if (($params['prefix'] ?? null) !== 'Admin') return false;
        $user = $this->getService(UsersServiceInterface::class)->get($loginUserId);
        return $this->getService(PermissionsServiceInterface::class)->check(
            $url,
            Hash::extract($user->toArray(), 'user_groups.{n}.id'),
            $method
        );
    }

    /**
     * 保存先を解決した BurgerEditorService を作る
     *
     * @return \BcBurgerEditor\Service\BurgerEditorService
     */
    private function createService(): BurgerEditorService
    {
        $service = new BurgerEditorService();
        $service->setupSavePath();
        return $service;
    }

    /**
     * 画像一覧から、ファイル名が完全に一致する画像を探す
     *
     * @param \BcBurgerEditor\Service\BurgerEditorService $service
     * @param string $file 画像のファイル名
     * @return array|null
     */
    private function findImage(BurgerEditorService $service, string $file): ?array
    {
        foreach($service->searchImages() as $image) {
            if ($image['file'] === $file) return $image;
        }
        return null;
    }

    /**
     * 画像の情報を、ツールの戻り値の形にする
     *
     * @param array $image BurgerEditorService::searchImages() が返す画像の情報
     * @return array
     */
    private function formatImage(array $image): array
    {
        return [
            'file' => $image['file'],
            'name' => $image['name'],
            'created' => $image['filetime'],
            'size' => $image['size'],
            'path' => $image['url'],
            'original' => $image['original'] ?: null,
            'thumb' => $image['thumb'] ?: null,
        ];
    }

    /**
     * 拡張子はそのままで、ファイルの名前を変える
     *
     * @param \Psr\Http\Message\UploadedFileInterface $file
     * @param string $name 拡張子を除いた名前
     * @return \Psr\Http\Message\UploadedFileInterface
     */
    private function renameFile(UploadedFileInterface $file, string $name): UploadedFileInterface
    {
        return new UploadedFile(
            $file->getStream(),
            (int)$file->getSize(),
            $file->getError(),
            $name . '.' . BurgerEditorUtil::getExtension((string)$file->getClientFilename()),
            $file->getClientMediaType()
        );
    }

    /**
     * 固定ページとブログ記事から、画像を使っている場所を探す
     *
     * @param string $url 標準サイズの画像の URL
     * @return string[] 使っている場所。種類と ID
     */
    private function findUsages(string $url): array
    {
        // サイズ違いの画像と、サイトの設置場所が違う URL も見つけられるよう、拡張子とサイトのパスを除いて探す
        $path = BurgerEditorUtil::getFileNameNoExtension(strstr($url, 'files/bgeditor/'));
        $needles = array_unique([$path, implode('/', array_map('rawurlencode', explode('/', $path)))]);

        $usages = [];
        foreach(self::USAGE_TARGETS as $tableName => $target) {
            // ブログは無効にできるため、有効なときだけ調べる
            if ($tableName === 'BcBlog.BlogPosts' && !Plugin::isLoaded('BcBlog')) continue;
            $conditions = [];
            foreach($target['fields'] as $field) {
                foreach($needles as $needle) $conditions[] = [$field . ' LIKE' => '%' . $needle . '%'];
            }
            $entities = TableRegistry::getTableLocator()->get($tableName)->find()
                ->select(['id', ...$target['fields']])
                ->where(['OR' => $conditions])
                ->orderBy(['id' => 'ASC'])
                ->disableHydration()
                ->all();
            foreach($entities as $entity) {
                $text = implode("\n", array_map(fn($field) => (string)$entity[$field], $target['fields']));
                // LIKE では「_」が任意の1文字に一致するため、改めて確かめる
                foreach($needles as $needle) {
                    if (str_contains($text, $needle)) {
                        $usages[] = $target['type'] . ' ID:' . $entity['id'];
                        break;
                    }
                }
            }
        }
        return $usages;
    }

    /**
     * 画像を1枚保存する
     *
     * @param \BcBurgerEditor\Service\BurgerEditorService $service
     * @param string $value 画像1枚を指す値
     * @param string $name 画像一覧に表示する名前。空の場合は自動で付ける
     * @param int|null $loginUserId 操作者のユーザーID
     * @return array 画像の情報。画像ブロックで使う値を含む
     * @throws \Exception
     */
    private function saveImage(BurgerEditorService $service, string $value, string $name, ?int $loginUserId): array
    {
        $files = $this->saveUploadedImage($value, $loginUserId, function(UploadedFileInterface $file) use ($service, $name) {
            if ($name !== '') $file = $this->renameFile($file, $name);
            $error = $service->validateImage($file);
            if ($error) throw new \Exception($error);
            return $service->saveImage($file);
        });
        if (!$files) throw new \Exception('画像の保存に失敗しました');

        [$original, , $default] = $files;
        $image = $this->formatImage($this->findImage($service, $default));
        // 画像ブロックは、大きい画像の寸法を使う
        [$width, $height] = getimagesize($service->getImageFileBaseDir() . $original);
        return $image + [
            'srcset' => $image['path'] . ', ' . $image['original'] . ' 2x',
            'width' => $width,
            'height' => $height,
        ];
    }

}
