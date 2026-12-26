<?php
/** @var int $status */
/** @var string $badge */
/** @var string $title */
/** @var string $message */
if (!defined('APP')) { http_response_code(403); exit; }
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title) ?> · <?= e(SITE_NAME) ?></title>
<link rel="icon" type="image/svg+xml" href="./assets/favicon.svg">
<link rel="stylesheet" href="./assets/admin.css?v=<?= e(APP_VERSION) ?>">
</head>
<body class="auth-body">
<div class="auth-wrap">
  <div class="auth-card error-card">
    <div class="error-code"><?= e($badge) ?></div>
    <h1><?= e($title) ?></h1>
    <p class="auth-sub"><?= e($message) ?></p>
    <a class="btn btn-primary btn-lg btn-block" href="/">返回首页</a>
  </div>
  <p class="auth-copy"><?= e(SITE_NAME) ?> · v<?= e(APP_VERSION) ?></p>
</div>
</body>
</html>
