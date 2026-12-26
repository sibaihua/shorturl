<?php
declare(strict_types=1);

define('APP', true);

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require __DIR__ . '/inc/bootstrap.php';

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$uri    = (string)($_SERVER['REQUEST_URI'] ?? '/');
$path   = parse_url($uri, PHP_URL_PATH);
if (!is_string($path) || $path === '') {
    $path = '/';
}
$path = rawurldecode($path);
if (str_contains($path, "\0")) {
    http_response_code(400);
    exit('Bad Request');
}

/* ---------- REST API ---------- */
if ($path === '/api' || str_starts_with($path, '/api/')) {
    require __DIR__ . '/inc/api.php';
    api_handle($method, $path);
    exit;
}

/* ---------- 公开二维码 /qr/{code}.png|svg ---------- */
if (preg_match('#^/qr/([A-Za-z0-9_-]{1,64})(?:\.(png|svg))?$#', $path, $m)) {
    require __DIR__ . '/inc/qr.php';
    qr_handle_public($method, $m[1], strtolower($m[2] ?? ''));
}

/* ---------- 短链跳转 /{code}：全站最高频路径，仅加载 bootstrap + redirect ---------- */
if (($method === 'GET' || $method === 'HEAD') && $path !== '/docs' && preg_match('#^/([A-Za-z0-9_-]{1,64})$#', $path, $m)) {
    $code = $m[1];
    if (in_array(strtolower($code), reserved_codes(), true)) {
        render_public_error(404, '404', '页面不存在', '你访问的页面不存在或已被移除。');
    }
    require __DIR__ . '/inc/redirect.php';
    redirect_handle($code, $method === 'GET');
}

require __DIR__ . '/inc/admin.php';

/* ---------- 公开的 API 文档 /docs ---------- */
if ($path === '/docs' || $path === '/docs/') {
    admin_public_docs($method);
    exit;
}

/* ---------- 管理后台 ---------- */
if ($path === '/' || $path === '/index.php') {
    admin_handle($method, $path);
    exit;
}

/* ---------- 其他路径 ---------- */
render_public_error(404, '404', '页面不存在', '你访问的页面不存在或已被移除。');
