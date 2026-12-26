<?php
declare(strict_types=1);

if (!defined('APP')) {
    http_response_code(403);
    exit;
}

/* ============================================================
 * 短链跳转（全站最高频路径）
 *
 * 性能要点：
 *  1. 只依赖 bootstrap.php，不加载后台 / OAuth / 视图等代码；
 *  2. 读取走 APCu 共享内存缓存（未命中才查一次 SQLite 主键）；
 *  3. 先把 302 响应发给客户端，再在后台记录点击（共享内存原子累加 + 批量落库），
 *     跳转请求不等待、也不触碰 SQLite 写锁。
 * ============================================================ */
function redirect_handle(string $code, bool $countClick): never
{
    $link = fetch_link_cached($code);
    if ($link === null) {
        render_public_error(404, '404', '短链不存在', '这条短链不存在，可能已被删除或输入有误。');
    }
    if ($link['expires_at'] !== null && $link['expires_at'] <= time()) {
        render_public_error(410, '410', '短链已过期', '这条短链已超过有效期，无法继续访问。');
    }

    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: no-referrer');
    header('Location: ' . $link['url'], true, 302);
    header('Content-Length: 0');

    if ($countClick) {
        click_record($code, true);
    }
    exit;
}
