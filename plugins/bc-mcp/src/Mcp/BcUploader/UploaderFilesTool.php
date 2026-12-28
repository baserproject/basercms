<?php
declare(strict_types=1);

namespace BcMcp\Mcp\BcUploader;

use BaserCore\Error\BcException;
use BcMcp\Mcp\BaseMcpTool;
use BcMcp\Mcp\ContentUsageTrait;
use BcMcp\Service\TemporaryFileService;
use BcUploader\Service\Admin\UploaderFilesAdminServiceInterface;
use BcUploader\Service\UploaderCategoriesServiceInterface;
use BcUploader\Service\UploaderFilesServiceInterface;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\I18n\DateTime;
use Cake\ORM\Exception\PersistenceFailedException;
use Cake\Routing\Router;
use Cake\Utility\Hash;

/**
 * アップロードファイルのツールクラス
 *
 * 「アップロード管理」にあるファイルの登録・検索・編集・差し替え・削除を提供する。
 */
class UploaderFilesTool extends BaseMcpTool
{

    use ContentUsageTrait;

    /**
     * 1回の実行でファイルの登録を続ける時間（秒）
     *
     * 個数や大きさによってはクライアントの待ち時間を超えるため、残りは次の実行に分ける
     */
    private const TIME_LIMIT = 20;

    /**
     * サイズ違いの画像が作られる拡張子
     */
    private const IMAGE_EXTENSIONS = ['gif', 'jpg', 'jpeg', 'png'];

    /**
     * アップロードファイルのツールを登録する
     *
     * @param \Mcp\Server\McpServer $server SDK のサーバー
     * @return \Mcp\Server\McpServer
     */
    public function registerTools(\Mcp\Server\McpServer $server): \Mcp\Server\McpServer
    {
        $file = 'addFileUploadLink が返した file の値（file:…。末尾に「/番号」を付けると1個だけを指す）、または公開されているファイルのURL';
        return $server
            ->tool(
                name: 'addFileUploadLink',
                description: '利用者の手元にあるファイル（PDF・Word・Excel・画像など）を「アップロード管理」に登録するための、アップロード用リンクを作成します。'
                    . '返された url を利用者に示してファイルを上げてもらい、上げたと言われてから、file の値をそのまま addUploaderFiles（登録）か editUploaderFile（差し替え）に指定してください。'
                    . 'リンクを開けるのは、この連携を許可したユーザー本人だけで、サイトの管理画面へのログインが必要です。1つのリンクで複数のファイルを上げられます。上げたファイルは、1個につき1回だけ使えます。'
                    . 'アイキャッチなどの画像には addImageUploadLink を使ってください',
                callback: [$this, 'addFileUploadLink'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_CREATE,
                inputSchema: ['type' => 'object']
            )
            ->tool(
                name: 'getUploaderFiles',
                description: '「アップロード管理」に登録されているファイルを検索します。新しい順に返します。本文からリンクするときは、結果の html を使えます',
                callback: [$this, 'getUploaderFiles'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_READ,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'keyword' => ['type' => 'string', 'description' => 'ファイル名か説明の一部（省略時は全て）'],
                        'type' => ['type' => 'string', 'enum' => ['image', 'other'], 'description' => 'image: 画像のみ, other: 画像以外のみ（省略時は全て）'],
                        'categoryId' => ['type' => 'number', 'description' => 'アップロードカテゴリID（省略時は全て）'],
                        'limit' => ['type' => 'number', 'description' => '取得件数（省略時は20件、最大100件）'],
                        'page' => ['type' => 'number', 'description' => 'ページ番号（省略時は1ページ目）'],
                    ]
                ]
            )
            ->tool(
                name: 'addUploaderFiles',
                description: '「アップロード管理」にファイルを登録します。addFileUploadLink のリンクに複数のファイルが上がっている場合は、まとめて登録します。'
                    . '登録しただけではページに出ません。ページや記事の本文に、結果の html を入れてください。'
                    . '戻り値に remaining がある場合は、まだ登録していないファイルが残っているので、同じ file でもう一度実行してください。'
                    . '登録したファイルは、使うページが下書きでも、URL を知っていれば誰でも開けます。公開してよいファイルかどうかを、先に利用者に確認してください',
                callback: [$this, 'addUploaderFiles'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_CREATE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'file' => ['type' => 'string', 'description' => 'ファイル（必須）。' . $file],
                        'name' => ['type' => 'string', 'description' => 'URLに使うファイル名（' . TemporaryFileService::NAME_MAX_LENGTH . '文字まで、拡張子は不要）。複数の場合は末尾に番号を付ける。省略時は元のファイル名。同じ名前がある場合は、連番が付く'],
                        'description' => ['type' => 'string', 'description' => '説明。画像の代替テキストにも使われる（省略時はファイル名）'],
                        'categoryId' => ['type' => 'number', 'description' => 'アップロードカテゴリID（省略時はなし）。getUploaderCategories で確認できる'],
                        'publishBegin' => ['type' => 'string', 'format' => 'date-time', 'description' => '公開開始日時（省略時はなし）'],
                        'publishEnd' => ['type' => 'string', 'format' => 'date-time', 'description' => '公開終了日時（省略時はなし）'],
                    ],
                    'required' => ['file']
                ]
            )
            ->tool(
                name: 'editUploaderFile',
                description: '「アップロード管理」のファイルを編集します。指定した項目だけを変更します。'
                    . 'file を指定すると、URL を変えずに中身を差し替えます。本文のリンクを直す必要はありません。差し替える前の中身には戻せないため、'
                    . '実行する前に、差し替えるファイルの名前と URL を利用者に示して確認してください。ファイル名は変更できません',
                callback: [$this, 'editUploaderFile'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_UPDATE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => 'アップロードファイルID（必須）'],
                        'file' => ['type' => 'string', 'description' => '差し替えるファイル。今と同じ拡張子に限る。' . $file],
                        'description' => ['type' => 'string', 'description' => '説明。画像の代替テキストにも使われる'],
                        'categoryId' => ['type' => 'number', 'description' => 'アップロードカテゴリID（0でカテゴリなし）'],
                        'publishBegin' => ['type' => 'string', 'format' => 'date-time', 'description' => '公開開始日時（空文字でなし）'],
                        'publishEnd' => ['type' => 'string', 'format' => 'date-time', 'description' => '公開終了日時（空文字でなし）'],
                    ],
                    'required' => ['id']
                ]
            )
            ->tool(
                name: 'deleteUploaderFile',
                description: '「アップロード管理」からファイルを1個削除します。元に戻せません。'
                    . '固定ページかブログ記事（草稿を含む）の本文で使っているファイルは削除できません。カスタムコンテンツやテーマで使っているかどうかは調べないため、'
                    . '実行する前に、ファイルの名前と URL を利用者に示して、削除してよいか確認してください',
                callback: [$this, 'deleteUploaderFile'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_DELETE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'number', 'description' => 'アップロードファイルID（必須）'],
                    ],
                    'required' => ['id']
                ]
            )
            ->tool(
                name: 'getUploaderCategories',
                description: 'アップロードファイルを分類するカテゴリの一覧を取得します',
                callback: [$this, 'getUploaderCategories'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_READ,
                inputSchema: ['type' => 'object']
            );
    }

    /**
     * 権限チェック用のURLを取得する
     *
     * @param string $action ツール名
     * @param array $args 引数
     * @return array|false
     */
    public static function getPermissionUrl($action, $args = [])
    {
        switch ($action) {
            case 'getUploaderFiles':
                return ['GET' => '/bc-uploader/uploader_files/index.json'];
            case 'addFileUploadLink':
            case 'addUploaderFiles':
                return ['POST' => '/bc-uploader/uploader_files/upload.json'];
            case 'editUploaderFile':
                if (empty($args['id'])) return false;
                return ['POST' => "/bc-uploader/uploader_files/edit/{$args['id']}.json"];
            case 'deleteUploaderFile':
                if (empty($args['id'])) return false;
                return ['POST' => "/bc-uploader/uploader_files/delete/{$args['id']}.json"];
            case 'getUploaderCategories':
                return ['GET' => '/bc-uploader/uploader_categories/index.json'];
            default:
                return false;
        }
    }

    /**
     * ファイルのアップロード用リンクを作成する
     *
     * @param int|null $loginUserId 操作者のユーザーID
     * @return array
     */
    public function addFileUploadLink(?int $loginUserId = null): array
    {
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        return $this->executeWithErrorHandling(function() use ($loginUserId) {
            if (!$loginUserId) return $this->createErrorResponse('操作者を特定できませんでした');
            $service = new TemporaryFileService();
            $link = $service->create($loginUserId);
            return $this->createSuccessResponse([
                'url' => Router::url([
                    'plugin' => 'BcMcp',
                    'prefix' => 'Admin',
                    'controller' => 'FileUploads',
                    'action' => 'edit',
                    $link['token']
                ], true),
                'file' => TemporaryFileService::VALUE_PREFIX . $link['token'],
                'expires' => date('c', $link['expires']),
                'limits' => sprintf(
                    '%s、1個%sまで、%d個まで',
                    implode('・', $service->getExtensions()),
                    $service->getMaxSizeLabel(),
                    TemporaryFileService::MAX_IMAGES_PER_LINK
                ),
            ]);
        });
    }

    /**
     * ファイルを検索する
     *
     * @param string|null $keyword ファイル名か説明の一部
     * @param string|null $type 種類（image / other）
     * @param int|null $categoryId アップロードカテゴリID
     * @param int|null $limit 取得件数
     * @param int|null $page ページ番号
     * @return array
     */
    public function getUploaderFiles(
        ?string $keyword = null,
        ?string $type = null,
        ?int $categoryId = null,
        ?int $limit = 20,
        ?int $page = 1
    ): array
    {
        return $this->executeWithErrorHandling(function() use ($keyword, $type, $categoryId, $limit, $page) {
            $limit = $this->clampLimit($limit);
            $page = max(1, (int)$page);
            $query = $this->getFilesService()->getIndex([
                'name' => $keyword,
                'uploader_type' => ['image' => 'img', 'other' => 'etc'][(string)$type] ?? null,
                'uploader_category_id' => $categoryId,
            ]);
            $total = $query->count();
            $files = $query->orderBy(['UploaderFiles.id' => 'DESC'])->limit($limit)->page($page)->all()->toList();
            return $this->createSuccessResponse([
                'data' => array_map([$this, 'formatFile'], $files),
                'pagination' => ['page' => $page, 'limit' => $limit, 'count' => count($files), 'total' => $total]
            ]);
        });
    }

    /**
     * ファイルを登録する
     *
     * 複数のうち一部が失敗しても、ほかのファイルは登録する。
     *
     * @param string $file ファイルを指す値
     * @param string|null $name ファイル名
     * @param string|null $description 説明
     * @param int|null $categoryId アップロードカテゴリID
     * @param string|null $publishBegin 公開開始日時
     * @param string|null $publishEnd 公開終了日時
     * @param int|null $loginUserId 操作者のユーザーID
     * @return array
     */
    public function addUploaderFiles(
        string $file,
        ?string $name = null,
        ?string $description = null,
        ?int $categoryId = null,
        ?string $publishBegin = null,
        ?string $publishEnd = null,
        ?int $loginUserId = null
    ): array
    {
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        return $this->executeWithErrorHandling(function() use (
            $file, $name, $description, $categoryId, $publishBegin, $publishEnd, $loginUserId
        ) {
            $name = trim((string)$name);
            if (mb_strlen($name) > TemporaryFileService::NAME_MAX_LENGTH || strlen($name) > TemporaryFileService::NAME_MAX_BYTES) {
                throw new BcException(sprintf('名前が長すぎます。%d文字以内で指定してください。', TemporaryFileService::NAME_MAX_LENGTH));
            }
            $data = $this->createData($description, $categoryId, $publishBegin, $publishEnd);
            $this->prepareDirectory();

            $values = $this->splitValue($file, $loginUserId);
            $start = microtime(true);
            $saved = $errors = [];
            $remaining = count($values);
            foreach($values as $value) {
                if ($saved && microtime(true) - $start > self::TIME_LIMIT) break;
                $fileName = $name;
                if ($name !== '' && count($values) > 1) $fileName .= '_' . substr(strrchr($value, '/'), 1);
                try {
                    $saved[] = $this->withFile($value, $loginUserId, fn($fileData) => $this->saveFile($fileData, $fileName, $data));
                } catch (\Throwable $e) {
                    $errors[] = ['file' => $value, 'message' => $this->getErrorMessage($e)];
                }
                $remaining--;
            }
            if (!$saved) throw new BcException(implode('、', array_unique(array_column($errors, 'message'))));

            $result = ['data' => array_map([$this, 'formatFile'], $saved)];
            if ($errors) $result['errors'] = $errors;
            if ($remaining) $result['remaining'] = $remaining;
            return $this->createSuccessResponse(
                $result,
                [],
                sprintf('アップロードファイル「%s」を登録しました。', implode('」「', array_column($result['data'], 'name'))),
                $loginUserId
            );
        });
    }

    /**
     * ファイルを編集する
     *
     * @param int $id アップロードファイルID
     * @param string|null $file 差し替えるファイルを指す値
     * @param string|null $description 説明
     * @param int|null $categoryId アップロードカテゴリID
     * @param string|null $publishBegin 公開開始日時
     * @param string|null $publishEnd 公開終了日時
     * @param int|null $loginUserId 操作者のユーザーID
     * @return array
     */
    public function editUploaderFile(
        int $id,
        ?string $file = null,
        ?string $description = null,
        ?int $categoryId = null,
        ?string $publishBegin = null,
        ?string $publishEnd = null,
        ?int $loginUserId = null
    ): array
    {
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        return $this->executeWithErrorHandling(function() use (
            $id, $file, $description, $categoryId, $publishBegin, $publishEnd, $loginUserId
        ) {
            $entity = $this->getFile($id);
            $data = $this->createData($description, $categoryId, $publishBegin, $publishEnd, $entity);
            if (!$data && $file === null) throw new BcException('変更する項目を指定してください。');
            $this->prepareDirectory();

            if ($file !== null) {
                if (count($this->splitValue($file, $loginUserId)) > 1) {
                    throw new BcException('複数のファイルが上がっています。どれに差し替えるか利用者に確認して、file の末尾に「/番号」を付けて指定してください。');
                }
                $entity = $this->withFile($file, $loginUserId, fn($fileData) => $this->replaceFile($entity, $fileData, $data));
            } else {
                $entity = $this->updateFile($entity, $data);
            }
            return $this->createSuccessResponse(
                $this->formatFile($entity),
                [],
                sprintf('アップロードファイル「%s」を%s。', $entity->name, $file !== null? '差し替えました' : '編集しました'),
                $loginUserId
            );
        });
    }

    /**
     * ファイルを削除する
     *
     * @param int $id アップロードファイルID
     * @param int|null $loginUserId 操作者のユーザーID
     * @return array
     */
    public function deleteUploaderFile(int $id, ?int $loginUserId = null): array
    {
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        return $this->executeWithErrorHandling(function() use ($id, $loginUserId) {
            $entity = $this->getFile($id);
            $name = $entity->name;
            $usages = $this->findUsages($name);
            if ($usages) {
                throw new BcException('このファイルは使われているため、削除できません。使っている場所: ' . implode('、', $usages));
            }
            if (!$this->getFilesService()->delete($id)) throw new BcException('ファイルを削除できませんでした。');
            return $this->createSuccessResponse(
                ['id' => $id, 'name' => $name],
                [],
                sprintf('アップロードファイル「%s」を削除しました。', $name),
                $loginUserId
            );
        });
    }

    /**
     * アップロードカテゴリの一覧を取得する
     *
     * @return array
     */
    public function getUploaderCategories(): array
    {
        return $this->executeWithErrorHandling(function() {
            $categories = $this->getService(UploaderCategoriesServiceInterface::class)
                ->getIndex(['contain' => null])
                ->orderBy(['UploaderCategories.id' => 'ASC'])
                ->all()
                ->map(fn($category) => ['id' => $category->id, 'name' => $category->name])
                ->toList();
            return $this->createSuccessResponse(['data' => $categories]);
        });
    }

    /**
     * アップロードファイルのサービスを取得する
     *
     * @return \BcUploader\Service\UploaderFilesService
     */
    private function getFilesService(): UploaderFilesServiceInterface
    {
        return $this->getService(UploaderFilesServiceInterface::class);
    }

    /**
     * 変更できるファイルを取得する
     *
     * @param int $id アップロードファイルID
     * @return \Cake\Datasource\EntityInterface
     * @throws \BaserCore\Error\BcException
     */
    private function getFile(int $id): EntityInterface
    {
        try {
            $entity = $this->getFilesService()->get($id);
        } catch (RecordNotFoundException) {
            throw new BcException('指定されたIDのアップロードファイルが見つかりません。');
        }
        if (!$this->getFilesService()->isEditable($entity->toArray())) {
            throw new BcException('このファイルを変更する権限がありません。');
        }
        return $entity;
    }

    /**
     * 引数を、保存するデータに変える
     *
     * @param string|null $description 説明
     * @param int|null $categoryId アップロードカテゴリID。0 でカテゴリなし
     * @param string|null $publishBegin 公開開始日時。空文字でなし
     * @param string|null $publishEnd 公開終了日時。空文字でなし
     * @param \Cake\Datasource\EntityInterface|null $entity 編集するファイル
     * @return array
     * @throws \BaserCore\Error\BcException
     */
    private function createData(
        ?string $description,
        ?int $categoryId,
        ?string $publishBegin,
        ?string $publishEnd,
        ?EntityInterface $entity = null
    ): array
    {
        $data = [];
        if ($description !== null) $data['alt'] = $description;
        if ($categoryId !== null) {
            if ($categoryId && !$this->getService(UploaderCategoriesServiceInterface::class)
                ->getIndex(['contain' => null])->where(['UploaderCategories.id' => $categoryId])->count()) {
                throw new BcException('指定されたIDのアップロードカテゴリが見つかりません。');
            }
            $data['uploader_category_id'] = $categoryId ?: null;
        }
        $period = [];
        foreach(['publish_begin' => [$publishBegin, '公開開始日時'], 'publish_end' => [$publishEnd, '公開終了日時']] as $field => [$value, $label]) {
            if ($value === null) {
                $period[$field] = $entity?->{$field};
                continue;
            }
            try {
                $period[$field] = $data[$field] = trim($value) === ''? null
                    : (new DateTime($value))->setTimezone(date_default_timezone_get());
            } catch (\Exception) {
                throw new BcException($label . 'の形式が正しくありません。');
            }
        }
        if ($period['publish_begin'] && $period['publish_end'] && $period['publish_begin'] > $period['publish_end']) {
            throw new BcException('公開終了日時は、公開開始日時より後にしてください。');
        }
        return $data;
    }

    /**
     * 保存先のフォルダを用意する
     *
     * 公開期間を付けたファイルを置くフォルダと、それを直接開けなくする設定は、管理画面の一覧を開いたときに作られる。
     * 管理画面を開く前でも同じ状態になるよう、同じ処理を呼ぶ。
     *
     * @return void
     * @throws \BaserCore\Error\BcException
     */
    private function prepareDirectory(): void
    {
        $message = $this->getService(UploaderFilesAdminServiceInterface::class)->getViewVarsForIndex()['installMessage'];
        if ($message) throw new BcException($message);
    }

    /**
     * 渡された値を、ファイル1個ずつの値に分ける
     *
     * @param string $value ファイルを指す値
     * @param int|null $loginUserId 操作者のユーザーID
     * @return string[]
     */
    private function splitValue(string $value, ?int $loginUserId): array
    {
        if (!str_starts_with($value, TemporaryFileService::VALUE_PREFIX)) return [$value];
        return array_column((new TemporaryFileService())->getImages($value, $loginUserId), 'value');
    }

    /**
     * 渡されたファイルを1個用意して、保存処理を実行する
     *
     * 専用ページから上げたファイルは、保存できたときだけ片付けるので、失敗しても同じファイルでやり直せる。
     *
     * @param string $value ファイル1個を指す値
     * @param int|null $loginUserId 操作者のユーザーID
     * @param callable $save 保存処理。アップロード情報の配列を受け取り、保存した結果を返す
     * @return \Cake\Datasource\EntityInterface
     * @throws \Exception
     */
    private function withFile(string $value, ?int $loginUserId, callable $save): EntityInterface
    {
        $service = new TemporaryFileService();
        $image = null;
        if (str_starts_with($value, TemporaryFileService::VALUE_PREFIX)) {
            $image = $service->getImages($value, $loginUserId)[0];
            $fileData = $service->getFileData($image['token'], $loginUserId, $image['no']);
            $fileData['name'] = $image['name'];
        } elseif (preg_match('/^https?:\/\//', $value)) {
            $fileData = $this->download($service, $value);
        } else {
            throw new BcException('file には、addFileUploadLink が返した file の値か、公開されているファイルのURLを指定してください。');
        }
        try {
            $entity = $save($fileData);
        } finally {
            $this->cleanupTempFile($fileData['tmp_name']);
        }
        if ($image) $service->delete($image['token'], $image['no']);
        return $entity;
    }

    /**
     * 公開されているファイルを取得する
     *
     * @param \BcMcp\Service\TemporaryFileService $service
     * @param string $url ファイルのURL
     * @return array アップロード情報の配列
     * @throws \Exception
     */
    private function download(TemporaryFileService $service, string $url): array
    {
        [$content, ] = $this->fetchUrl($url);
        $maxSize = min($service->getMaxSize(), 10 * 1024 * 1024);
        if (strlen($content) > $maxSize) {
            throw new BcException(sprintf('ファイルが大きすぎます。URLで登録できるのは%dMBまでです。', $maxSize / 1024 / 1024));
        }
        $path = sys_get_temp_dir() . DS . 'download_' . bin2hex(random_bytes(8));
        if (file_put_contents($path, $content) === false) throw new BcException('一時ファイルを作成できませんでした。');
        try {
            $info = $service->inspect($path, rawurldecode(basename((string)parse_url($url, PHP_URL_PATH))));
        } catch (\Throwable $e) {
            $this->cleanupTempFile($path);
            throw $e;
        }
        return [
            'name' => $info['name'],
            'type' => $this->getMimeTypeFromExtension($info['type']),
            'tmp_name' => $path,
            'error' => UPLOAD_ERR_OK,
            'size' => strlen($content),
            'ext' => $info['type'],
        ];
    }

    /**
     * ファイルを1個登録する
     *
     * @param array $fileData アップロード情報の配列
     * @param string $name 拡張子を除いたファイル名。空の場合は元のファイル名
     * @param array $data そのほかの項目
     * @return \Cake\Datasource\EntityInterface
     */
    private function saveFile(array $fileData, string $name, array $data): EntityInterface
    {
        if ($name !== '') $fileData['name'] = (new TemporaryFileService())->inspect($fileData['tmp_name'], $name . '.' . $fileData['ext'])['name'];
        $service = $this->getFilesService();
        // 公開期間は、ファイルを保存する場所が変わるため、登録と同時に付ける
        $entity = $service->create(['file' => $this->createUploadedFileFromArray($fileData)] + $data);
        try {
            if (!is_file($this->getPath($entity))) throw new BcException('ファイルを保存できませんでした。');
            // 説明は、登録するとファイル名になるため、あとから付ける
            return isset($data['alt'])? $this->updateFile($entity, ['alt' => $data['alt']]) : $service->get($entity->id);
        } catch (\Throwable $e) {
            // 説明が反映されないまま公開されないよう、登録を取り消す
            $service->delete($entity->id);
            throw $e;
        }
    }

    /**
     * ファイルの情報を更新する
     *
     * @param \Cake\Datasource\EntityInterface $entity
     * @param array $data 変更する項目
     * @return \Cake\Datasource\EntityInterface
     */
    private function updateFile(EntityInterface $entity, array $data): EntityInterface
    {
        $service = $this->getFilesService();
        // 登録や差し替えの直後のエンティティは、アップロードの情報を持っているため、取り直してから使う
        $service->update($service->get($entity->id), $data);
        return $service->get($entity->id);
    }

    /**
     * URL を変えずに、ファイルの中身を差し替え、ほかの項目も更新する
     *
     * 新しい中身と新しい公開期間は、どちらかを先に保存することになる。
     * いま公開しているファイルは項目を先に、公開していないファイルは中身を先に保存し、途中で公開範囲が広がらないようにする。
     *
     * @param \Cake\Datasource\EntityInterface $entity
     * @param array $fileData アップロード情報の配列
     * @param array $data 変更する項目
     * @return \Cake\Datasource\EntityInterface
     */
    private function replaceFile(EntityInterface $entity, array $fileData, array $data): EntityInterface
    {
        $extension = strtolower(pathinfo($entity->name, PATHINFO_EXTENSION));
        $normalize = fn($extension) => $extension === 'jpeg'? 'jpg' : $extension;
        if ($normalize($extension) !== $normalize($fileData['ext'])) {
            throw new BcException(sprintf('差し替えられるのは、拡張子が同じファイル（%s）だけです。', $extension));
        }
        $service = $this->getFilesService();
        $file = ['overwrite' => true, 'file' => $this->createUploadedFileFromArray($fileData)];
        if (!$data || !$this->isPublished($entity)) {
            $service->update($entity, $file);
            return $data? $this->updateFile($entity, $data) : $service->get($entity->id);
        }
        $before = $entity->extract(array_keys($data));
        $entity = $this->updateFile($entity, $data);
        try {
            $service->update($entity, $file);
        } catch (\Throwable $e) {
            $this->updateFile($entity, $before);
            throw $e;
        }
        return $service->get($entity->id);
    }

    /**
     * ファイルが、いま公開されているかどうか
     *
     * @param \Cake\Datasource\EntityInterface $entity
     * @return bool
     */
    private function isPublished(EntityInterface $entity): bool
    {
        $now = new DateTime();
        return (!$entity->publish_begin || $entity->publish_begin <= $now) && (!$entity->publish_end || $entity->publish_end >= $now);
    }

    /**
     * ファイルのパスを取得する
     *
     * @param \Cake\Datasource\EntityInterface $entity
     * @return string
     */
    private function getPath(EntityInterface $entity): string
    {
        return WWW_ROOT . 'files' . DS . 'uploads' . DS . ($entity->isLimited()? 'limited' . DS : '') . $entity->name;
    }

    /**
     * 固定ページとブログ記事の本文から、ファイルを使っている場所を探す
     *
     * サイズ違いの画像を使っている場合も、使っているとみなす。
     *
     * @param string $name ファイル名
     * @return string[] 使っている場所。種類と ID
     */
    private function findUsages(string $name): array
    {
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $base = substr($name, 0, -strlen($extension) - 1);
        // 本文の URL は、管理画面で入れるとそのまま、ツールで入れるとエンコードした形になる
        $bases = array_unique([$base, h($base), rawurlencode($base), str_replace('%20', ' ', rawurlencode($base)), str_replace(' ', '%20', $base)]);
        return $this->findContentUsages(
            array_map(fn($base) => 'files/uploads/' . $base, $bases),
            sprintf(
                '/files\/uploads\/(%s)(__[a-z_]+)?\.%s/i',
                implode('|', array_map(fn($base) => preg_quote($base, '/'), $bases)),
                preg_quote($extension, '/')
            )
        );
    }

    /**
     * ファイルの情報を、ツールの戻り値の形にする
     *
     * @param \Cake\Datasource\EntityInterface $entity
     * @return array
     */
    private function formatFile(EntityInterface $entity): array
    {
        $path = '/files/uploads/' . rawurlencode($entity->name);
        $url = h(Router::url($path));
        $isImage = in_array(strtolower(pathinfo($entity->name, PATHINFO_EXTENSION)), self::IMAGE_EXTENSIONS, true);
        $file = $this->getPath($entity);
        return [
            'id' => $entity->id,
            'name' => $entity->name,
            'description' => $entity->alt,
            'categoryId' => $entity->uploader_category_id,
            'url' => Router::url($path, true),
            'html' => $isImage
                ? sprintf('<img src="%s" alt="%s">', $url, h($entity->alt))
                : sprintf('<a href="%s" target="_blank">%s</a>', $url, h($entity->alt ?: $entity->name)),
            'size' => is_file($file)? filesize($file) : null,
            'publishBegin' => $entity->publish_begin?->format('c'),
            'publishEnd' => $entity->publish_end?->format('c'),
            'userId' => $entity->user_id,
            'created' => $entity->created?->format('c'),
            'modified' => $entity->modified?->format('c'),
        ];
    }

    /**
     * 1個ずつの失敗の理由を、利用者に見せる文にする
     *
     * @param \Throwable $e
     * @return string
     */
    private function getErrorMessage(\Throwable $e): string
    {
        if ($e instanceof PersistenceFailedException) {
            return implode('、', array_unique(Hash::flatten($e->getEntity()->getErrors())));
        }
        return $this->createErrorResponse($e->getMessage(), $e)['content'];
    }

}
