<?php
declare(strict_types=1);

namespace BcMcp\Mcp;

use Cake\Core\Configure;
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
        $this->server = new SdkMcpServer(
            'baserCMS MCP Server',
            new McpLogger(LOGS . 'bc_mcp_error.log'),
            '1.0.0'
        );

        $availableServers = Configure::read('BcMcp.availableServers', []);
        foreach($availableServers as $serverClass) {
            foreach($serverClass::getToolClasses() as $toolClass) {
                (new $toolClass())->registerTools($this->server);
            }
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
