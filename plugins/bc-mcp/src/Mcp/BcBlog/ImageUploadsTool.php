<?php
declare(strict_types=1);

namespace BcMcp\Mcp\BcBlog;

use BcMcp\Mcp\BaseMcpTool;
use BcMcp\Service\TemporaryImageService;
use Cake\Routing\Router;

/**
 * 画像アップロードツール
 *
 * 手元の画像を AI に送らせることはできないため、利用者が画像を上げる専用ページの
 * リンクを作る。上がった画像は一時的に預かり、記事のツールで使う。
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
                description: '利用者の手元にある画像をブログ記事のアイキャッチにするための、アップロード用リンクを作成します。'
                    . '返された url を利用者に示して画像を上げてもらい、上げたと言われてから、eyeCatch の値をそのまま addBlogPost または editBlogPost の eyeCatch に指定してください。'
                    . 'リンクを開けるのは、この連携を許可したユーザー本人だけで、サイトの管理画面へのログインが必要です。1つのリンクで上げられる画像は1枚で、使えるのは1回です',
                callback: [$this, 'addImageUploadLink'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_CREATE,
                inputSchema: ['type' => 'object']
            );
    }

    /**
     * 権限チェック用のURLを取得する
     *
     * 対応する管理 API がないため、画像の使い道であるブログ記事の追加と同じ権限で判定する。
     *
     * @param string $action
     * @param array $args
     * @return array|false
     */
    public static function getPermissionUrl($action, $args = [])
    {
        return match ($action) {
            'addImageUploadLink' => ['POST' => '/bc-blog/blog_posts/add.json'],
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
                'eyeCatch' => BlogPostsTool::UPLOAD_PREFIX . $link['token'],
                'expires' => date('c', $link['expires']),
                'limits' => 'JPEG・PNG・GIF、' . $service->getMaxSizeLabel() . 'まで',
            ]);
        });
    }

}
