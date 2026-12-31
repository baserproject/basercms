<?php
declare(strict_types=1);
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcMcp\Mcp;

use Mcp\Server\McpServer as SdkMcpServer;
use Mcp\Server\TaskInputMode;
use Mcp\Server\TaskSupport;
use Mcp\Types\ToolAnnotations;

/**
 * ツールの登録内容を集めるためのサーバー
 *
 * ツールのクラスに渡して、登録しようとした内容を受け取る。公開するかどうかは、
 * 受け取った内容を見て McpToolRegistry が決めるため、クライアントにはつながらない。
 */
class ToolCollector extends SdkMcpServer
{

    /**
     * 登録しようとした内容。tool() の引数名をキーとした配列のリスト
     * @var array<array<string, mixed>>
     */
    private array $definitions = [];

    /**
     * コンストラクタ
     */
    public function __construct()
    {
        parent::__construct('collector');
    }

    /**
     * ツールの登録内容を受け取る
     *
     * SDK の登録処理も実行し、スキーマなどの誤りを、公開する前に例外で検出する。
     *
     * @inheritDoc
     */
    public function tool(
        string $name,
        string $description,
        callable $callback,
        ?string $title = null,
        ?array $icons = null,
        ?array $outputSchema = null,
        ?array $inputSchema = null,
        string $taskSupport = TaskSupport::FORBIDDEN,
        array|ToolAnnotations|null $annotations = null,
        string $taskInputMode = TaskInputMode::IN_TASK,
    ): self {
        $definition = get_defined_vars();
        parent::tool(...$definition);
        $this->definitions[] = $definition;
        return $this;
    }

    /**
     * 受け取った登録内容を取得する
     *
     * @return array<array<string, mixed>>
     */
    public function getDefinitions(): array
    {
        return $this->definitions;
    }

}
