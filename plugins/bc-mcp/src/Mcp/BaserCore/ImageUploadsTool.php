<?php
declare(strict_types=1);

namespace BcMcp\Mcp\BaserCore;

use BcMcp\Mcp\BaseMcpTool;
use BcMcp\Service\TemporaryImageService;
use Cake\Routing\Router;

/**
 * 画像アップロードツール
 *
 * 手元の画像を AI に送らせることはできないため、利用者が画像を上げる専用ページの
 * リンクを作る。上がった画像は一時的に預かり、画像を保存するツールで使う。
 */
class ImageUploadsTool extends BaseMcpTool
{

    /**
     * 画像アップロードのツールを登録する
     *
     * @param \Mcp\Server\McpServer $server SDK のサーバー
     * @return \Mcp\Server\McpServer
     */
    public function registerTools(\Mcp\Server\McpServer $server): \Mcp\Server\McpServer
    {
        return $server
            ->tool(
                name: 'addImageUploadLink',
                description: '利用者の手元にある画像をサイトで使うための、アップロード用リンクを作成します。'
                    . '返された url を利用者に示して画像を上げてもらい、上げたと言われてから、image の値をそのまま、画像を保存するツールに指定してください。'
                    . '指定できるのは、ブログ記事のアイキャッチ（addBlogPost・editBlogPost の eyeCatch）、固定ページのアイキャッチ（addPage・editPage の eyeCatch）、BurgerEditor の画像一覧への登録（addBurgerEditorImages の image）、SEO設定のOGイメージ（editSeoMeta の ogImage）、テーマのロゴとメインイメージ（editThemeConfigs の logo・mainImages）です。'
                    . 'リンクを開けるのは、この連携を許可したユーザー本人だけで、サイトの管理画面へのログインが必要です。1つのリンクで複数枚を上げられます。上げた画像は、1枚につき1回だけ使えます',
                callback: [$this, 'addImageUploadLink'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_CREATE,
                inputSchema: ['type' => 'object']
            );
    }

    /**
     * 権限チェック用のURLを取得する
     *
     * 対応する管理 API がないため、画像の使い道となるコンテンツのどれかを追加できるかで判定する。
     * 画像は一時的に預かるだけで、保存するときに、使うツールの権限をあらためて確かめる。
     *
     * @param string $action
     * @param array $args
     * @return array|false
     */
    public static function getPermissionUrl($action, $args = [])
    {
        return match ($action) {
            'addImageUploadLink' => ['POST' => ['/bc-blog/blog_posts/add.json', '/baser-core/pages/add.json']],
            default => false
        };
    }

    /**
     * 画像のアップロード用リンクを作成する
     *
     * @param int|null $loginUserId 操作者のユーザーID
     * @return array
     */
    public function addImageUploadLink(?int $loginUserId = null): array
    {
        $loginUserId = $this->resolveLoginUserId($loginUserId);
        return $this->executeWithErrorHandling(function() use ($loginUserId) {
            if (!$loginUserId) return $this->createErrorResponse('操作者を特定できませんでした');
            $service = new TemporaryImageService();
            $link = $service->create($loginUserId);
            return $this->createSuccessResponse([
                'url' => Router::url([
                    'plugin' => 'BcMcp',
                    'prefix' => 'Admin',
                    'controller' => 'ImageUploads',
                    'action' => 'edit',
                    $link['token']
                ], true),
                'image' => TemporaryImageService::VALUE_PREFIX . $link['token'],
                'expires' => date('c', $link['expires']),
                'limits' => sprintf('JPEG・PNG・GIF、1枚%sまで、%d枚まで', $service->getMaxSizeLabel(), TemporaryImageService::MAX_IMAGES_PER_LINK),
            ]);
        });
    }

}
