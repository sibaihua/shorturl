<?php
/** @var array|null $flash */
if (!defined('APP')) { http_response_code(403); exit; }
require_once __DIR__ . '/icons.php';
$returnTab = (string)($_GET['return'] ?? '');
$loginHref = './?oauth=start' . ($returnTab !== '' ? '&return=' . rawurlencode($returnTab) : '');
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>登录 · <?= e(SITE_NAME) ?></title>
<link rel="icon" type="image/svg+xml" href="./assets/favicon.svg">
<link rel="stylesheet" href="./assets/admin.css?v=<?= e(APP_VERSION) ?>">
</head>
<body class="auth-body">
<div class="auth-wrap">
  <div class="auth-card auth-card-login">
    <h1><?= e(SITE_NAME) ?> 管理后台</h1>
    <p class="auth-sub"><?= e(request_host()) ?> · 使用 OAuth 单点登录后管理短链与 API 令牌</p>

    <?php if (!empty($flash)): ?>
      <?php $isOk = ($flash['type'] ?? '') === 'ok'; ?>
      <div class="alert alert-<?= $isOk ? 'ok' : 'error' ?>" role="status">
        <span class="alert-icon"><?= svg_icon($isOk ? 'check' : 'alert', 18) ?></span>
        <div class="alert-body"><?= e((string)($flash['msg'] ?? '')) ?></div>
      </div>
    <?php endif; ?>

    <a class="btn btn-primary btn-lg btn-block sso-btn" href="<?= e($loginHref) ?>">使用 OAuth 登录</a>
    <p class="auth-alt"><a href="./docs">查看 API 文档</a></p>

    <div class="auth-foot">
      <?= svg_icon('lock', 15) ?>
      <span>仅支持通过 OAuth 2.0 单点登录，已关闭密码登录</span>
    </div>
  </div>
  <p class="auth-copy"><?= e(SITE_NAME) ?> · v<?= e(APP_VERSION) ?></p>
</div>
</body>
</html>
