<?php
/** @var array $tokens */
if (!defined('APP')) { http_response_code(403); exit; }
$activeCount = 0;
foreach ($tokens as $t) {
    if ($t['revoked_at'] === null) { $activeCount++; }
}
?>
<section class="card">
  <div class="card-head card-head-row">
    <div>
      <h2>创建 API 令牌</h2>
      <p>令牌用于调用 REST API。完整令牌保存在数据库中（仅登录后台可见），创建后可随时在下方查看与复制；接口校验仍使用 SHA-256 摘要。</p>
    </div>
    <a class="btn btn-secondary" href="./?tab=docs"><?= svg_icon('book', 16) ?>查看 API 文档</a>
  </div>
  <form method="post" class="token-form" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="token_create">
    <div class="field field-grow">
      <label for="token-name">令牌名称</label>
      <input class="input input-lg" id="token-name" name="name" type="text" placeholder="例如：自动发布脚本、手机快捷指令" maxlength="40" required>
    </div>
    <button class="btn btn-primary btn-lg" type="submit"><?= svg_icon('plus', 18) ?>生成令牌</button>
  </form>
</section>

<section class="card">
  <div class="card-head">
    <div>
      <h2>令牌列表 <span class="count-badge"><?= count($tokens) ?></span></h2>
      <p>当前有效令牌 <?= $activeCount ?> 个。点击「查看」显示完整令牌，点击「复制」直接复制；每个令牌每分钟最多调用 <?= (int)API_RATE_LIMIT ?> 次 API。</p>
    </div>
  </div>

  <?php if (!$tokens): ?>
    <div class="empty">
      <div class="empty-icon"><?= svg_icon('key', 26) ?></div>
      <h3>还没有 API 令牌</h3>
      <p>在上方填写名称并生成一个令牌，即可通过 API 程序化创建和管理短链。</p>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table tokens-table">
        <thead>
          <tr>
            <th>名称</th>
            <th>令牌（可随时查看）</th>
            <th>状态</th>
            <th>创建时间</th>
            <th>最近使用</th>
            <th class="actions-col">操作</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($tokens as $t): ?>
          <?php
            $revoked = $t['revoked_at'] !== null;
            $plain = (string)($t['token_plain'] ?? '');
            $prefix = (string)$t['token_prefix'];
          ?>
          <tr>
            <td data-label="名称"><strong class="token-name"><?= e((string)$t['name']) ?></strong></td>
            <td data-label="令牌">
              <?php if ($plain !== ''): ?>
                <div class="token-cell">
                  <code class="token-value" data-token="<?= e($plain) ?>" data-mask="<?= e($prefix) ?>"><?= e($prefix) ?></code>
                  <button type="button" class="btn btn-sm btn-secondary js-token-toggle" aria-label="显示或隐藏完整令牌">查看</button>
                  <button type="button" class="btn btn-sm btn-secondary copy-btn" data-copy="<?= e($plain) ?>" aria-label="复制完整令牌"><?= svg_icon('copy', 14) ?>复制</button>
                </div>
              <?php else: ?>
                <div class="token-cell token-cell-empty">
                  <code class="token-prefix"><?= e($prefix) ?></code>
                  <span class="hint">旧令牌未保存明文，请重新生成</span>
                </div>
              <?php endif; ?>
            </td>
            <td data-label="状态">
              <?php if ($revoked): ?>
                <span class="badge badge-danger">已吊销</span>
              <?php else: ?>
                <span class="badge badge-ok">启用中</span>
              <?php endif; ?>
            </td>
            <td data-label="创建时间" class="muted nowrap"><?= date('Y-m-d H:i', (int)$t['created_at']) ?></td>
            <td data-label="最近使用" class="muted nowrap">
              <?php if ($t['last_used_at']): ?>
                <?= date('Y-m-d H:i', (int)$t['last_used_at']) ?>
                <?php if (!empty($t['last_used_ip'])): ?><span class="ip"><?= e((string)$t['last_used_ip']) ?></span><?php endif; ?>
              <?php else: ?>
                <span class="muted-2">从未使用</span>
              <?php endif; ?>
            </td>
            <td data-label="操作" class="actions-col">
              <div class="row-actions">
                <?php if (!$revoked): ?>
                  <form method="post" class="inline-form" data-confirm="确定吊销令牌「<?= e((string)$t['name']) ?>」吗？吊销后使用该令牌的请求将立即失败。">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="token_revoke">
                    <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-secondary"><?= svg_icon('lock', 14) ?>吊销</button>
                  </form>
                <?php endif; ?>
                <form method="post" class="inline-form" data-confirm="确定永久删除令牌「<?= e((string)$t['name']) ?>」的记录吗？">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="token_delete">
                  <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                  <button type="submit" class="btn btn-sm btn-danger-ghost"><?= svg_icon('trash', 14) ?>删除</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
