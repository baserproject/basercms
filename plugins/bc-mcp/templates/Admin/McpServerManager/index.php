<?php
/**
 * MCPサーバー管理画面
 *
 * 常駐プロセスを持たないため、死活監視や起動・停止ではなく、接続情報・
 * 提供しているツール・直近の接続状況を表示する。
 *
 * @var \BaserCore\View\BcAdminAppView $this
 * @var string $endpointUrl
 * @var string $authorizationServerMetadataUrl
 * @var string $protectedResourceMetadataUrl
 * @var array $protocolVersions
 * @var array $tools
 * @var array $negotiations
 * @var bool $encryptionKeyMissing
 * @var bool $adminApiDisabled
 * @var array $userGroups
 */
$scopeLabels = [
  'admin' => '全ての操作',
  'full' => '全ての操作（ユーザー管理を除く）',
  'limited' => 'アクセスルールで許可した操作',
];
?>


<?php if ($encryptionKeyMissing): ?>
  <div class="bca-panel-box">
    <div class="bca-panel-box__body">
      <p class="error-message">
        暗号化キー（OAUTH2_ENC_KEY）が設定されていないため、MCP サーバーは停止しています。
        <code>config/.env</code> に <code>OAUTH2_ENC_KEY</code> を設定してください。
      </p>
    </div>
  </div>
<?php endif; ?>

<?php if ($adminApiDisabled): ?>
  <div class="bca-panel-box">
    <div class="bca-panel-box__body">
      <p class="error-message">
        Admin Web API が無効になっているため、AI エージェントからツールを実行できません。
        <code>config/.env</code> の <code>USE_CORE_ADMIN_API</code> を <code>true</code> に設定してください。
      </p>
    </div>
  </div>
<?php endif; ?>

<!-- 接続情報 -->
<div class="bca-panel-box">
  <div class="bca-panel-box__title">接続情報</div>
  <div class="bca-panel-box__body">

    <div class="bca-data-list">
      <div class="bca-data-list__item">
        <div class="bca-data-list__item-label">AIエージェント設定用URL</div>
        <div class="bca-data-list__item-value">
          <code><?= h($endpointUrl) ?></code>
          <button type="button" class="bca-btn bca-btn--sm" onclick="copyToClipboard('<?= h($endpointUrl) ?>')">
            コピー
          </button>
        </div>
      </div>

      <div class="bca-data-list__item">
        <div class="bca-data-list__item-label">認可サーバーのメタデータ</div>
        <div class="bca-data-list__item-value">
          <code><?= h($authorizationServerMetadataUrl) ?></code>
        </div>
      </div>

      <div class="bca-data-list__item">
        <div class="bca-data-list__item-label">保護リソースのメタデータ</div>
        <div class="bca-data-list__item-value">
          <code><?= h($protectedResourceMetadataUrl) ?></code>
        </div>
      </div>

      <div class="bca-data-list__item">
        <div class="bca-data-list__item-label">対応プロトコルバージョン</div>
        <div class="bca-data-list__item-value">
          <?= h(implode(' / ', $protocolVersions)) ?>
          <p><small>最新の <?= h($protocolVersions[0]) ?> と、それ以前の世代（initialize 方式）の両方に対応しています。</small></p>
        </div>
      </div>
    </div>

  </div>
</div>

<!-- AIエージェントでの設定方法 -->
<div class="bca-panel-box">
  <div class="bca-panel-box__title">AIエージェントでの設定方法</div>
  <div class="bca-panel-box__body">

    <div class="bca-data-list">
      <div class="bca-data-list__item">
        <div class="bca-data-list__item-label">手順1</div>
        <div class="bca-data-list__item-value">
          AIエージェントの設定で、上記の「AIエージェント設定用URL」をMCPサーバーとして登録してください
        </div>
      </div>

      <div class="bca-data-list__item">
        <div class="bca-data-list__item-label">手順2</div>
        <div class="bca-data-list__item-value">
          AIエージェントから「ブログ記事を追加して」などの指示でbaserCMSを操作できます
        </div>
      </div>

      <div class="bca-data-list__item">
        <div class="bca-data-list__item-label">接続の要件</div>
        <div class="bca-data-list__item-value">
          <ul>
            <li>認可方式は Authorization Code + PKCE（S256）のみに対応しています</li>
            <li>クライアントはパブリッククライアント（<code>token_endpoint_auth_method: none</code>）として登録されます</li>
            <li>リダイレクト先は https、または <code>127.0.0.1</code> / <code>[::1]</code> / <code>localhost</code> の http のみ登録できます</li>
            <li>クライアント登録は同一のIPアドレスから1時間に10件までです</li>
          </ul>
        </div>
      </div>

      <div class="bca-data-list__item">
        <div class="bca-data-list__item-label">ローカル環境で使う場合</div>
        <div class="bca-data-list__item-value">
          手元の開発環境には、AI アプリからコマンドでつなげます。設定方法は
          <a href="https://baserproject.github.io/5/functions/bc-mcp/#%E3%83%AD%E3%83%BC%E3%82%AB%E3%83%AB%E7%92%B0%E5%A2%83%E3%81%AB%E3%81%A4%E3%81%AA%E3%81%90" target="_blank" rel="noopener">公式ガイドの「ローカル環境につなぐ」</a>
          をご覧ください。
        </div>
      </div>
    </div>

  </div>
</div>

<!-- 利用できるユーザーグループ -->
<section class="bca-section">
  <div class="bca-collapse__action">
    <button type="button" class="bca-collapse__btn" data-bca-collapse="collapse"
            data-bca-target="#mcpUserGroupsBody" aria-expanded="false"
            aria-controls="mcpUserGroupsBody">
      利用できるユーザーグループ&nbsp;&nbsp;
      <i class="bca-icon--chevron-down bca-collapse__btn-icon"></i>
    </button>
  </div>
  <div class="bca-collapse" id="mcpUserGroupsBody" data-bca-state="">

    <p>AI エージェントは、連携を許可したユーザーの権限で動作します。</p>

    <table class="bca-table-listup">
      <thead>
      <tr>
        <th class="bca-table-listup__thead-th">ユーザーグループ</th>
        <th class="bca-table-listup__thead-th">MCP の利用</th>
        <th class="bca-table-listup__thead-th">操作できる範囲</th>
        <th class="bca-table-listup__thead-th">設定</th>
      </tr>
      </thead>
      <tbody>
      <?php foreach($userGroups as $userGroup): ?>
        <tr>
          <td class="bca-table-listup__tbody-td"><?= h($userGroup['title']) ?></td>
          <td class="bca-table-listup__tbody-td"><?= $userGroup['available'] ? '利用できる' : '利用できない' ?></td>
          <td class="bca-table-listup__tbody-td">
            <?= $userGroup['available'] ? h($scopeLabels[$userGroup['scope']]) : '-' ?>
          </td>
          <td class="bca-table-listup__tbody-td">
            <?php if ($userGroup['scope'] !== 'admin'): ?>
              <?= $this->Html->link('グループの編集', [
                'prefix' => 'Admin', 'plugin' => 'BaserCore', 'controller' => 'UserGroups', 'action' => 'edit', $userGroup['id']
              ]) ?>
              ／
              <?= $this->Html->link('アクセスルール', [
                'prefix' => 'Admin', 'plugin' => 'BaserCore', 'controller' => 'PermissionGroups', 'action' => 'index', $userGroup['id'],
                '?' => ['list_type' => 'Api/Admin']
              ]) ?>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>

    <p>
      設定方法と、接続できないときの確認点は、
      <a href="https://baserproject.github.io/5/operation/application/ai_agent" target="_blank" rel="noopener">公式ガイドの「AIエージェント連携」</a>
      を参照してください。
    </p>

  </div>
</section>

<!-- 直近の接続状況 -->
<section class="bca-section">
  <div class="bca-collapse__action">
    <button type="button" class="bca-collapse__btn" data-bca-collapse="collapse"
            data-bca-target="#mcpNegotiationsBody" aria-expanded="false"
            aria-controls="mcpNegotiationsBody">
      直近の接続状況&nbsp;&nbsp;
      <i class="bca-icon--chevron-down bca-collapse__btn-icon"></i>
    </button>
  </div>
  <div class="bca-collapse" id="mcpNegotiationsBody" data-bca-state="">

    <?php if ($negotiations): ?>
      <table class="bca-table-listup">
        <thead>
        <tr>
          <th class="bca-table-listup__thead-th">日時</th>
          <th class="bca-table-listup__thead-th">世代</th>
          <th class="bca-table-listup__thead-th">プロトコルバージョン</th>
          <th class="bca-table-listup__thead-th">クライアント</th>
          <th class="bca-table-listup__thead-th">メソッド</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach($negotiations as $negotiation): ?>
          <tr>
            <td class="bca-table-listup__tbody-td"><?= h($negotiation['loggedAt']) ?></td>
            <td class="bca-table-listup__tbody-td"><?= h($negotiation['era']) ?></td>
            <td class="bca-table-listup__tbody-td"><?= h($negotiation['protocolVersion']) ?></td>
            <td class="bca-table-listup__tbody-td">
              <?= h($negotiation['clientName']) ?>
              <?php if ($negotiation['clientVersion']): ?>
                <small>(<?= h($negotiation['clientVersion']) ?>)</small>
              <?php endif; ?>
            </td>
            <td class="bca-table-listup__tbody-td"><?= h($negotiation['method']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <p><small>クライアントが新しい世代（<?= h($protocolVersions[0]) ?>）へ切り替わったかどうかを、ここで確認できます。</small></p>
    <?php else: ?>
      <p>まだ接続がありません。</p>
    <?php endif; ?>

  </div>
</section>

<!-- 利用可能なツール -->
<section class="bca-section">
  <div class="bca-collapse__action">
    <button type="button" class="bca-collapse__btn" data-bca-collapse="collapse"
            data-bca-target="#mcpToolsBody" aria-expanded="false"
            aria-controls="mcpToolsBody">
      利用可能なツール（<?= count($tools) ?>件）&nbsp;&nbsp;
      <i class="bca-icon--chevron-down bca-collapse__btn-icon"></i>
    </button>
  </div>
  <div class="bca-collapse" id="mcpToolsBody" data-bca-state="">

    <?php if ($tools): ?>
      <table class="bca-table-listup">
        <thead>
        <tr>
          <th class="bca-table-listup__thead-th">ツール名</th>
          <th class="bca-table-listup__thead-th">提供元</th>
          <th class="bca-table-listup__thead-th">説明</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach($tools as $tool): ?>
          <tr>
            <td class="bca-table-listup__tbody-td"><code><?= h($tool['name']) ?></code></td>
            <td class="bca-table-listup__tbody-td"><?= h($tool['server']) ?></td>
            <td class="bca-table-listup__tbody-td"><?= h($tool['description'] ?? '') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php else: ?>
      <p>利用可能なツールがありません。</p>
    <?php endif; ?>

  </div>
</section>


<script>
  function copyToClipboard(text) {
    navigator.clipboard.writeText(text).then(function () {
      alert('URLをクリップボードにコピーしました');
    }, function (err) {
      console.error('コピーに失敗しました: ', err);
    });
  }
</script>
