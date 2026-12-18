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

use ArrayAccess;
use Authentication\Authenticator\AuthenticatorInterface;
use Authentication\Authenticator\Result;
use Authentication\Authenticator\ResultInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * MCP の認証済みユーザーを本体の認証結果として扱うための Authenticator
 *
 * OAuth のアクセストークンは McpProxyController で検証済みのため、ここでは
 * 検証済みのユーザーをそのまま認証結果として返す。本体の BcUtil::loginUser() は
 * リクエストの authentication 属性から認証結果を取得するため、
 * BaseMcpTool がツールの実行中だけこの Authenticator を使った認証結果を載せる。
 */
class McpAuthenticator implements AuthenticatorInterface
{

    /**
     * Constructor
     *
     * @param \ArrayAccess|array $user 検証済みのユーザー（ユーザーグループを含む）
     */
    public function __construct(private ArrayAccess|array $user)
    {
    }

    /**
     * 検証済みのユーザーを認証結果として返す
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @return \Authentication\Authenticator\ResultInterface
     */
    public function authenticate(ServerRequestInterface $request): ResultInterface
    {
        return new Result($this->user, Result::SUCCESS);
    }

}
