<?php
declare(strict_types=1);

namespace BcMcp\Mcp;

use Mcp\Server\McpServer as SdkMcpServer;

/**
 * baserCMS MCP Server
 *
 * baserCMSのデータを外部から操作するためのMCPサーバー
 * 各エンティティサーバーを統合して提供する
 *
 * プロトコルの世代判定・server/discover・必須ヘッダ検証・resultType や
 * キャッシュヒントの付与は SDK が担うため、本クラスの責務はツールの登録に絞る。
 */
class McpServer
{

    /**
     * SDK のサーバー
     * @var \Mcp\Server\McpServer
     */
    private SdkMcpServer $server;

    /**
     * コンストラクタ
     */
    public function __construct()
    {
        $this->buildServer();
    }

    /**
     * サーバーのビルド
     */
    private function buildServer(): void
    {
        $logger = new McpLogger(LOGS . 'bc_mcp_error.log');
        $this->server = new SdkMcpServer('baserCMS MCP Server', $logger, '1.0.0');

        $registry = new McpToolRegistry();
        $registry->registerTo($this->server);
        foreach($registry->getProblems() as $problem) {
            $logger->warning($problem['message'], ['exception' => $problem['exception']]);
        }
    }

    /**
     * MCPサーバーの実体を取得する
     *
     * @return \Mcp\Server\McpServer
     */
    public function getServer(): SdkMcpServer
    {
        return $this->server;
    }

}
