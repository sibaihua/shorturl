<?php
/** @var string $title */
/** @var string $tab */
/** @var array|null $flash */
if (!defined('APP')) { http_response_code(403); exit; }
require_once __DIR__ . '/icons.php';
$v = APP_VERSION;
$admin = $admin ?? current_admin();
$isPublic = !empty($isPublic);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> · <?= e(SITE_NAME) ?></title>
<link rel="icon" type="image/svg+xml" href="./assets/favicon.svg">
<link rel="stylesheet" href="./assets/admin.css?v=<?= e($v) ?>">
</head>
<body class="app">
<header class="topbar">
  <div class="topbar-inner">
    <a class="brand" href="./">
      <span class="brand-text"><strong><?= e(SITE_NAME) ?></strong><small><?= e(request_host()) ?></small></span>
    </a>
    <?php if (!$isPublic): ?>
    <nav class="nav" aria-label="主导航">
      <a class="nav-item<?= $tab === 'links' ? ' active' : '' ?>" href="./?tab=links">短链管理</a>
      <a class="nav-item<?= $tab === 'tokens' ? ' active' : '' ?>" href="./?tab=tokens">API 令牌</a>
      <a class="nav-item<?= $tab === 'docs' ? ' active' : '' ?>" href="./?tab=docs">API 文档</a>
      <a class="nav-item<?= $tab === 'settings' ? ' active' : '' ?>" href="./?tab=settings">系统设置</a>
    </nav>
    <div class="topbar-right">
      <?php if ($admin['name'] !== ''): ?>
        <span class="who" title="<?= e($admin['email'] !== '' ? $admin['email'] : $admin['sub']) ?>"><?= e($admin['name']) ?></span>
      <?php endif; ?>
      <form method="post" class="logout-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="logout">
        <button class="btn btn-ghost btn-sm" type="submit"><?= svg_icon('logout', 16) ?><span>退出</span></button>
      </form>
    </div>
    <?php else: ?>
    <div class="topbar-right">
      <a class="btn btn-primary btn-sm" href="./?tab=links">登录后台</a>
    </div>
    <?php endif; ?>
  </div>
</header>

<main class="container">
<?php if (!empty($flash)): ?>
  <?php $isOk = ($flash['type'] ?? '') === 'ok'; ?>
  <div class="alert alert-<?= $isOk ? 'ok' : 'error' ?>" role="status">
    <span class="alert-icon"><?= svg_icon($isOk ? 'check' : 'alert', 18) ?></span>
    <div class="alert-body">
      <div><?= e((string)($flash['msg'] ?? '')) ?></div>
      <?php if (!empty($flash['new_token'])): ?>
        <div class="token-reveal">
          <code><?= e((string)$flash['new_token']) ?></code>
          <button type="button" class="btn btn-sm btn-primary copy-btn" data-copy="<?= e((string)$flash['new_token']) ?>"><?= svg_icon('copy', 14) ?>复制令牌</button>
        </div>
        <div class="token-warn">完整令牌已保存，可随时前往「API 令牌」页面查看或复制。</div>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>
