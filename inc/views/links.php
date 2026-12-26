<?php
/** @var array $stats */
/** @var array $rows */
/** @var int $total */
/** @var int $page */
/** @var int $totalPages */
/** @var string $q */
/** @var array|null $qrAuto */
if (!defined('APP')) { http_response_code(403); exit; }
$qrAuto = $qrAuto ?? null;
?>
<section class="stats-grid">
  <div class="stat-card">
    <span class="stat-icon tone-brand"><?= svg_icon('link', 20) ?></span>
    <div class="stat-meta">
      <span class="stat-label">短链总数</span>
      <strong class="stat-value"><?= (int)$stats['links'] ?></strong>
      <span class="stat-sub">有效 <?= (int)$stats['active'] ?><?= $stats['expired'] > 0 ? ' · 已过期 ' . (int)$stats['expired'] : '' ?></span>
    </div>
  </div>
  <div class="stat-card">
    <span class="stat-icon tone-cyan"><?= svg_icon('click', 20) ?></span>
    <div class="stat-meta">
      <span class="stat-label">累计访问</span>
      <strong class="stat-value"><?= number_format((int)$stats['clicks']) ?></strong>
      <span class="stat-sub">全部短链点击合计</span>
    </div>
  </div>
  <div class="stat-card">
    <span class="stat-icon tone-amber"><?= svg_icon('clock', 20) ?></span>
    <div class="stat-meta">
      <span class="stat-label">今日访问</span>
      <strong class="stat-value"><?= number_format((int)$stats['today']) ?></strong>
      <span class="stat-sub"><?= date('Y年n月j日') ?></span>
    </div>
  </div>
  <div class="stat-card">
    <span class="stat-icon tone-green"><?= svg_icon('key', 20) ?></span>
    <div class="stat-meta">
      <span class="stat-label">有效令牌</span>
      <strong class="stat-value"><?= (int)$stats['tokens'] ?></strong>
      <span class="stat-sub"><a class="stat-link" href="./?tab=tokens">管理 API 令牌 →</a></span>
    </div>
  </div>
</section>

<section class="card">
  <div class="card-head">
    <div>
      <h2>新建短链</h2>
      <p>粘贴长网址，一键生成短链接；也可以自定义字符、有效期与备注。</p>
    </div>
  </div>
  <form method="post" class="create-form" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="create">
    <div class="create-main">
      <div class="field field-grow">
        <label for="new-url">长网址</label>
        <input id="new-url" class="input input-lg" type="url" name="url" placeholder="https://example.com/very/long/link..." required maxlength="2048" inputmode="url">
      </div>
      <button class="btn btn-primary btn-lg create-submit" type="submit"><?= svg_icon('plus', 18) ?>生成短链</button>
    </div>
    <div class="create-opts">
      <div class="field">
        <label for="new-code">自定义字符 <span class="hint">可选 · <?= code_min_length() ?>–<?= CODE_MAX_LENGTH ?> 位字母、数字、_、-</span></label>
        <input id="new-code" class="input" type="text" name="code" placeholder="留空随机生成 <?= code_gen_length() ?> 位" maxlength="<?= CODE_MAX_LENGTH ?>" spellcheck="false">
      </div>
      <div class="field">
        <label for="new-expires">过期时间 <span class="hint">可选</span></label>
        <input id="new-expires" class="input" type="datetime-local" name="expires_at">
      </div>
      <div class="field">
        <label for="new-note">备注 <span class="hint">可选</span></label>
        <input id="new-note" class="input" type="text" name="note" placeholder="用途说明，仅后台可见" maxlength="200">
      </div>
    </div>
  </form>
</section>

<section class="card">
  <div class="card-head card-head-row">
    <div>
      <h2>短链列表 <span class="count-badge"><?= (int)$total ?></span></h2>
      <p>点击短链字符可直接访问；点击复制按钮复制短网址，点击二维码按钮可查看并下载二维码。</p>
    </div>
    <form method="get" class="search-form">
      <input type="hidden" name="tab" value="links">
      <div class="search-box">
        <?= svg_icon('search', 16) ?>
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="搜索短链、网址或备注" aria-label="搜索短链">
        <?php if ($q !== ''): ?>
          <a class="search-clear" href="./?tab=links" title="清除搜索" aria-label="清除搜索"><?= svg_icon('x', 14) ?></a>
        <?php endif; ?>
      </div>
      <button class="btn btn-secondary" type="submit">搜索</button>
    </form>
  </div>

  <?php if (!$rows): ?>
    <div class="empty">
      <div class="empty-icon"><?= svg_icon('link', 26) ?></div>
      <?php if ($q !== ''): ?>
        <h3>没有找到匹配的短链</h3>
        <p>换个关键词试试，或 <a href="./?tab=links">查看全部短链</a>。</p>
      <?php else: ?>
        <h3>还没有短链</h3>
        <p>在上方粘贴一个长网址，生成第一条短链接吧。</p>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>短链</th>
            <th>目标网址</th>
            <th class="num">访问</th>
            <th>有效期</th>
            <th>创建时间</th>
            <th class="actions-col">操作</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $r): $pub = link_public($r); ?>
          <tr>
            <td data-label="短链">
              <div class="code-cell">
                <a class="short-link" href="<?= e($pub['short_url']) ?>" target="_blank" rel="noopener">/<?= e($r['code']) ?></a>
                <button type="button" class="icon-btn copy-btn" data-copy="<?= e($pub['short_url']) ?>" title="复制短链接" aria-label="复制短链接"><?= svg_icon('copy', 15) ?></button>
                <button type="button" class="icon-btn js-qr" title="查看二维码" aria-label="查看 /<?= e((string)$r['code']) ?> 的二维码"
                  data-code="<?= e((string)$r['code']) ?>"
                  data-short-url="<?= e($pub['short_url']) ?>"
                  data-target="<?= e((string)$r['url']) ?>"
                  data-note="<?= e((string)$r['note']) ?>"
                ><?= svg_icon('qrcode', 15) ?></button>
              </div>
              <?php if ((string)$r['note'] !== ''): ?>
                <div class="note"><?= e((string)$r['note']) ?></div>
              <?php endif; ?>
            </td>
            <td data-label="目标网址">
              <a class="target-url" href="<?= e((string)$r['url']) ?>" target="_blank" rel="noopener noreferrer" title="<?= e((string)$r['url']) ?>"><?= e((string)$r['url']) ?></a>
            </td>
            <td data-label="访问" class="num">
              <span class="clicks" title="累计访问 <?= (int)$r['clicks'] ?> 次"><?= number_format((int)$r['clicks']) ?></span>
            </td>
            <td data-label="有效期">
              <?php if ($r['expires_at'] !== null): ?>
                <span class="badge <?= $pub['expired'] ? 'badge-danger' : 'badge-ok' ?>">
                  <?= $pub['expired'] ? '已过期' : '至 ' . date('Y-m-d', (int)$r['expires_at']) ?>
                </span>
              <?php else: ?>
                <span class="badge badge-muted">永久</span>
              <?php endif; ?>
            </td>
            <td data-label="创建时间" class="muted nowrap"><?= date('Y-m-d H:i', (int)$r['created_at']) ?></td>
            <td data-label="操作" class="actions-col">
              <div class="row-actions">
                <button type="button" class="btn btn-sm btn-secondary js-edit"
                  data-code="<?= e((string)$r['code']) ?>"
                  data-url="<?= e((string)$r['url']) ?>"
                  data-note="<?= e((string)$r['note']) ?>"
                  data-expires="<?= $r['expires_at'] !== null ? date('Y-m-d\TH:i', (int)$r['expires_at']) : '' ?>"
                ><?= svg_icon('edit', 14) ?>编辑</button>
                <form method="post" class="inline-form" data-confirm="确定删除短链 /<?= e((string)$r['code']) ?> 吗？删除后无法恢复，且该短链将立即失效。">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="code" value="<?= e((string)$r['code']) ?>">
                  <input type="hidden" name="return_page" value="<?= (int)$page ?>">
                  <input type="hidden" name="return_q" value="<?= e($q) ?>">
                  <button type="submit" class="btn btn-sm btn-danger-ghost"><?= svg_icon('trash', 14) ?>删除</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalPages > 1): ?>
      <div class="pagination">
        <span class="page-info">第 <?= (int)$page ?> / <?= (int)$totalPages ?> 页 · 共 <?= (int)$total ?> 条</span>
        <div class="page-links">
          <?php if ($page > 1): ?>
            <a class="page-btn" href="<?= e(links_page_url($page - 1, $q)) ?>" aria-label="上一页"><?= svg_icon('chev-left', 16) ?></a>
          <?php else: ?>
            <span class="page-btn disabled"><?= svg_icon('chev-left', 16) ?></span>
          <?php endif; ?>
          <?php foreach (page_window($page, $totalPages) as $p): ?>
            <?php if ($p === '…'): ?>
              <span class="page-ellipsis">…</span>
            <?php elseif ($p === $page): ?>
              <span class="page-btn active" aria-current="page"><?= (int)$p ?></span>
            <?php else: ?>
              <a class="page-btn" href="<?= e(links_page_url((int)$p, $q)) ?>"><?= (int)$p ?></a>
            <?php endif; ?>
          <?php endforeach; ?>
          <?php if ($page < $totalPages): ?>
            <a class="page-btn" href="<?= e(links_page_url($page + 1, $q)) ?>" aria-label="下一页"><?= svg_icon('chev-right', 16) ?></a>
          <?php else: ?>
            <span class="page-btn disabled"><?= svg_icon('chev-right', 16) ?></span>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</section>

<dialog id="editDialog" class="dialog">
  <form method="post" class="dialog-body" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="update">
    <input type="hidden" name="old_code" id="edit-old-code">
    <input type="hidden" name="return_page" value="<?= (int)$page ?>">
    <input type="hidden" name="return_q" value="<?= e($q) ?>">
    <div class="dialog-head">
      <h3>编辑短链</h3>
      <button type="button" class="icon-btn js-dialog-close" aria-label="关闭"><?= svg_icon('x', 18) ?></button>
    </div>
    <div class="field">
      <label for="edit-url">目标网址</label>
      <input class="input" id="edit-url" name="url" type="url" required maxlength="2048">
    </div>
    <div class="field">
      <label for="edit-code">短链字符 <span class="hint"><?= code_min_length() ?>–<?= CODE_MAX_LENGTH ?> 位 · 修改后旧短链立即失效</span></label>
      <input class="input" id="edit-code" name="new_code" type="text" required maxlength="<?= CODE_MAX_LENGTH ?>" spellcheck="false">
    </div>
    <div class="field">
      <label for="edit-expires">过期时间 <span class="hint">留空表示永不过期</span></label>
      <input class="input" id="edit-expires" name="expires_at" type="datetime-local">
    </div>
    <div class="field">
      <label for="edit-note">备注</label>
      <input class="input" id="edit-note" name="note" type="text" maxlength="200">
    </div>
    <div class="dialog-foot">
      <button type="button" class="btn btn-secondary js-dialog-close">取消</button>
      <button type="submit" class="btn btn-primary">保存修改</button>
    </div>
  </form>
</dialog>

<dialog id="qrDialog" class="dialog qr-dialog"
  data-auto-code="<?= e($qrAuto['code'] ?? '') ?>"
  data-auto-short-url="<?= e($qrAuto['short_url'] ?? '') ?>"
  data-auto-target="<?= e($qrAuto['url'] ?? '') ?>"
  data-auto-note="<?= e($qrAuto['note'] ?? '') ?>">
  <div class="dialog-body">
    <div class="dialog-head">
      <h3>短链二维码</h3>
      <button type="button" class="icon-btn js-qr-close" aria-label="关闭"><?= svg_icon('x', 18) ?></button>
    </div>
    <div class="qr-preview">
      <img id="qr-image" class="qr-image" alt="短链二维码" width="480" height="480" decoding="async">
    </div>
    <div class="qr-info">
      <div class="qr-short-row">
        <a id="qr-short-url" class="qr-short-url" href="#" target="_blank" rel="noopener"></a>
        <button type="button" class="icon-btn js-qr-copy" title="复制短网址" aria-label="复制短网址"><?= svg_icon('copy', 15) ?></button>
      </div>
      <div id="qr-target" class="qr-target"></div>
    </div>
    <div class="qr-actions">
      <a id="qr-download-png" class="btn btn-primary" href="#" download><?= svg_icon('download', 16) ?>下载 PNG</a>
      <a id="qr-download-svg" class="btn btn-secondary" href="#" download><?= svg_icon('download', 16) ?>下载 SVG</a>
    </div>
    <p class="qr-tip">二维码指向该短网址本身；若之后修改了短链字符，请重新下载二维码。</p>
  </div>
</dialog>
