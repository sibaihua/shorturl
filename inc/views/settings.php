<?php
/** @var array $stats */
/** @var array $admin */
if (!defined('APP')) { http_response_code(403); exit; }
$sqliteVersion = (string)db()->query('SELECT sqlite_version()')->fetchColumn();
clearstatcache();
$dbSize = @filesize(DB_FILE);
$dbSizeText = $dbSize !== false ? ($dbSize >= 1048576 ? round($dbSize / 1048576, 2) . ' MB' : round($dbSize / 1024, 1) . ' KB') : '未知';
$admin = $admin ?? current_admin();
?>
<section class="card">
  <div class="card-head">
    <div>
      <h2>登录方式与账号</h2>
      <p>本后台已关闭密码登录，仅允许通过 OAuth 2.0 单点登录授权进入。首个完成登录的账号会自动绑定为管理员，之后其他账号将被拒绝。</p>
    </div>
  </div>
  <dl class="info-grid">
    <div class="info-item"><dt>认证方式</dt><dd>OAuth 2.0 · 授权码模式单点登录</dd></div>
    <div class="info-item"><dt>当前账号</dt><dd><?= e($admin['name'] !== '' ? $admin['name'] : '—') ?></dd></div>
    <div class="info-item"><dt>邮箱</dt><dd><?= e($admin['email'] !== '' ? $admin['email'] : '—') ?></dd></div>
    <div class="info-item"><dt>账号标识（sub）</dt><dd><code><?= e($admin['sub'] !== '' ? $admin['sub'] : '—') ?></code></dd></div>
    <div class="info-item"><dt>授权范围</dt><dd><code>openid email profile</code></dd></div>
    <div class="info-item"><dt>本次登录时间</dt><dd><?= $admin['login_at'] > 0 ? e(date('Y-m-d H:i:s', $admin['login_at'])) : '—' ?></dd></div>
  </dl>
  <form method="post" class="settings-actions">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="logout">
    <button class="btn btn-secondary" type="submit"><?= svg_icon('logout', 16) ?>退出当前账号</button>
  </form>
</section>

<section class="card">
  <div class="card-head">
    <div>
      <h2>短链字符规则</h2>
      <p>控制留空时自动生成的短链长度，以及自定义字符允许的最短长度。修改后仅对之后新建或修改的短链生效，已有短链不受影响。</p>
    </div>
  </div>
  <form method="post" class="create-form" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="settings_save">
    <div class="create-opts">
      <div class="field">
        <label for="code_gen_length">随机生成字符长度 <span class="hint"><?= (int)CODE_MIN_LENGTH_DEFAULT ?>–<?= (int)CODE_MAX_LENGTH ?> 位 · 默认 <?= (int)CODE_GEN_LENGTH_DEFAULT ?> 位</span></label>
        <input id="code_gen_length" class="input" type="number" name="code_gen_length" min="<?= (int)CODE_MIN_LENGTH_DEFAULT ?>" max="<?= (int)CODE_MAX_LENGTH ?>" step="1" value="<?= code_gen_length() ?>" required inputmode="numeric">
      </div>
      <div class="field">
        <label for="code_min_length">自定义字符最短长度 <span class="hint">1–<?= (int)CODE_MAX_LENGTH ?> 位 · 默认 <?= (int)CODE_MIN_LENGTH_DEFAULT ?> 位</span></label>
        <input id="code_min_length" class="input" type="number" name="code_min_length" min="1" max="<?= (int)CODE_MAX_LENGTH ?>" step="1" value="<?= code_min_length() ?>" required inputmode="numeric">
      </div>
      <div class="field">
        <label>当前生效规则</label>
        <div class="muted">留空自动生成 <?= code_gen_length() ?> 位随机字符；自定义短链字符 <?= code_min_length() ?>–<?= (int)CODE_MAX_LENGTH ?> 位（字母、数字、下划线、连字符）。</div>
      </div>
    </div>
    <div class="settings-actions">
      <button class="btn btn-primary" type="submit"><?= svg_icon('check', 16) ?>保存字符规则</button>
      <span class="hint">随机生成长度不能小于自定义最短长度。</span>
    </div>
  </form>
</section>

<section class="card">
  <div class="card-head">
    <div>
      <h2>系统信息</h2>
      <p>当前运行环境与数据概况。</p>
    </div>
  </div>
  <dl class="info-grid">
    <div class="info-item"><dt>网站名称</dt><dd><?= e(SITE_NAME) ?></dd></div>
    <div class="info-item"><dt>程序版本</dt><dd>v<?= e(APP_VERSION) ?></dd></div>
    <div class="info-item"><dt>PHP 版本</dt><dd><?= e(PHP_VERSION) ?></dd></div>
    <div class="info-item"><dt>SQLite 版本</dt><dd><?= e($sqliteVersion) ?></dd></div>
    <div class="info-item"><dt>数据库大小</dt><dd><?= e($dbSizeText) ?>（WAL 模式）</dd></div>
    <div class="info-item"><dt>短链总数</dt><dd><?= (int)$stats['links'] ?> 条（有效 <?= (int)$stats['active'] ?> 条）</dd></div>
    <div class="info-item"><dt>累计访问</dt><dd><?= number_format((int)$stats['clicks']) ?> 次</dd></div>
    <div class="info-item"><dt>API 基础地址</dt><dd><code><?= e(base_url()) ?>/api/v1</code></dd></div>
    <div class="info-item"><dt>API 限流</dt><dd>每个令牌 <?= (int)API_RATE_LIMIT ?> 次 / 分钟</dd></div>
    <div class="info-item"><dt>时区</dt><dd>Asia/Shanghai（UTC+8）</dd></div>
  </dl>
</section>
