<?php
declare(strict_types=1);

if (!defined('APP')) {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/views/icons.php';
require_once __DIR__ . '/oauth.php';

/* ============================================================
 * 管理后台控制器
 * ============================================================ */
function admin_handle(string $method, string $path): void
{
    admin_session_start();

    /* 后台固定在主域名下访问，保证 OAuth 回调地址（OAUTH_REDIRECT_URI）与会话一致 */
    $hostOnly = preg_replace('/:\d+$/', '', request_host());
    if ($hostOnly !== OAUTH_CANONICAL_HOST) {
        $qs = (string)($_SERVER['QUERY_STRING'] ?? '');
        header('Cache-Control: no-store');
        header('Location: https://' . OAUTH_CANONICAL_HOST . '/' . ($qs !== '' ? '?' . $qs : ''), true, 302);
        exit;
    }

    if ($method === 'GET' || $method === 'HEAD') {
        $oauthAction = (string)($_GET['oauth'] ?? '');
        if ($oauthAction === 'start') {
            oauth_start();
        }
        if (oauth_is_callback()) {
            admin_no_cache();
            oauth_handle_callback();
        }
    }

    if ($method === 'POST') {
        admin_handle_post();
        exit;
    }
    if ($method !== 'GET' && $method !== 'HEAD') {
        http_response_code(405);
        header('Allow: GET, POST');
        exit('Method Not Allowed');
    }

    $loggedIn = !empty($_SESSION['login']);
    $tab = oauth_safe_tab((string)($_GET['tab'] ?? 'links'));

    $flash = flash_get();

    if (!$loggedIn) {
        if ($tab === 'docs') {
            admin_render_docs(true);
            return;
        }
        admin_no_cache();
        require APP_ROOT . '/inc/views/login.php';
        return;
    }

    $viewData = ['tab' => $tab, 'flash' => $flash, 'admin' => current_admin()];

    switch ($tab) {
        case 'links':
            $q = trim((string)($_GET['q'] ?? ''));
            $page = max(1, (int)($_GET['p'] ?? 1));
            [$rows, $total, $page, $totalPages] = query_links($q, $page, 10);
            $qrAuto = null;
            $qrReq = trim((string)($_GET['qr'] ?? ''));
            if ($qrReq !== '' && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $qrReq)) {
                $qrRow = fetch_link($qrReq);
                if ($qrRow !== null) {
                    $qrAuto = link_public($qrRow);
                }
            }
            $viewData += [
                'q' => $q, 'rows' => $rows, 'total' => $total,
                'page' => $page, 'totalPages' => $totalPages,
                'stats' => dashboard_stats(),
                'qrAuto' => $qrAuto,
            ];
            break;
        case 'tokens':
            $viewData += ['tokens' => list_api_tokens()];
            break;
        case 'docs':
            break;
        case 'settings':
            $viewData += ['stats' => dashboard_stats()];
            break;
    }

    $title = ['links' => '短链管理', 'tokens' => 'API 令牌', 'docs' => 'API 文档', 'settings' => '系统设置'][$tab];

    admin_no_cache();
    extract($viewData, EXTR_SKIP);
    require APP_ROOT . '/inc/views/header.php';
    require APP_ROOT . '/inc/views/' . $tab . '.php';
    require APP_ROOT . '/inc/views/footer.php';
}

/**
 * 公开 API 文档页（GET /docs）：无需登录即可访问。
 */
function admin_public_docs(string $method): void
{
    admin_session_start();

    $hostOnly = preg_replace('/:\d+$/', '', request_host());
    if ($hostOnly !== OAUTH_CANONICAL_HOST) {
        header('Cache-Control: no-store');
        header('Location: https://' . OAUTH_CANONICAL_HOST . '/docs', true, 302);
        exit;
    }
    if ($method !== 'GET' && $method !== 'HEAD') {
        http_response_code(405);
        header('Allow: GET, HEAD');
        exit('Method Not Allowed');
    }

    admin_render_docs(empty($_SESSION['login']));
}

/**
 * 输出 API 文档视图。$public 为 true 时显示匿名访问的顶栏（仅品牌 + 登录入口）。
 */
function admin_render_docs(bool $public): void
{
    admin_no_cache();
    $tab     = 'docs';
    $title   = 'API 文档';
    $flash   = $public ? null : flash_get();
    $admin   = current_admin();
    $isPublic = $public;
    require APP_ROOT . '/inc/views/header.php';
    require APP_ROOT . '/inc/views/docs.php';
    require APP_ROOT . '/inc/views/footer.php';
}

function admin_no_cache(): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
}

function admin_redirect(array $params = []): never
{
    $qs = http_build_query($params);
    header('Cache-Control: no-store');
    header('Location: ' . ($qs !== '' ? './?' . $qs : './'), true, 302);
    exit;
}

function admin_handle_post(): void
{
    $action = (string)($_POST['action'] ?? '');
    $loggedIn = !empty($_SESSION['login']);

    /* ---------- 密码登录已关闭，仅允许 OAuth 单点登录 ---------- */
    if ($action === 'login') {
        flash_set('error', '后台已关闭密码登录，请使用 OAuth 登录');
        admin_redirect([]);
    }

    /* ---------- 退出 ---------- */
    if ($action === 'logout') {
        verify_csrf();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $p['path'],
                'domain'   => $p['domain'],
                'secure'   => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => $p['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
        admin_redirect([]);
    }

    if (!$loggedIn) {
        http_response_code(403);
        exit('未登录');
    }
    verify_csrf();

    switch ($action) {
        /* ---------- 新建短链 ---------- */
        case 'create':
            try {
                $link = create_link([
                    'url'        => $_POST['url'] ?? '',
                    'code'       => $_POST['code'] ?? '',
                    'expires_at' => $_POST['expires_at'] ?? null,
                    'note'       => $_POST['note'] ?? '',
                ]);
                flash_set('ok', '短链已生成：' . short_url_for($link['code']));
            } catch (AppError $e) {
                flash_set('error', $e->getMessage());
                admin_redirect(['tab' => 'links']);
            } catch (Throwable $e) {
                error_log('[shorturl-admin] create: ' . $e->getMessage());
                flash_set('error', '生成失败，请稍后重试');
                admin_redirect(['tab' => 'links']);
            }
            /* 生成成功后自动打开二维码弹窗，方便直接保存分享 */
            admin_redirect(['tab' => 'links', 'qr' => (string)$link['code']]);

        /* ---------- 编辑短链 ---------- */
        case 'update':
            $oldCode = trim((string)($_POST['old_code'] ?? ''));
            try {
                $link = update_link($oldCode, [
                    'code'       => $_POST['new_code'] ?? '',
                    'url'        => $_POST['url'] ?? '',
                    'expires_at' => $_POST['expires_at'] ?? null,
                    'note'       => $_POST['note'] ?? '',
                ]);
                flash_set('ok', '短链已更新：' . short_url_for($link['code']));
            } catch (AppError $e) {
                flash_set('error', $e->getMessage());
            } catch (Throwable $e) {
                error_log('[shorturl-admin] update: ' . $e->getMessage());
                flash_set('error', '更新失败，请稍后重试');
            }
            admin_redirect(admin_back_params('links'));

        /* ---------- 删除短链 ---------- */
        case 'delete':
            $code = trim((string)($_POST['code'] ?? ''));
            try {
                if (delete_link($code)) {
                    flash_set('ok', '短链 /' . $code . ' 已删除');
                } else {
                    flash_set('error', '短链不存在或已被删除');
                }
            } catch (Throwable $e) {
                error_log('[shorturl-admin] delete: ' . $e->getMessage());
                flash_set('error', '删除失败，请稍后重试');
            }
            admin_redirect(admin_back_params('links'));

        /* ---------- 短链字符规则设置 ---------- */
        case 'settings_save':
            $genRaw = trim((string)($_POST['code_gen_length'] ?? ''));
            $minRaw = trim((string)($_POST['code_min_length'] ?? ''));
            if (!ctype_digit($genRaw) || !ctype_digit($minRaw)) {
                flash_set('error', '字符长度必须是整数');
                admin_redirect(['tab' => 'settings']);
            }
            $gen = (int)$genRaw;
            $min = (int)$minRaw;
            if ($min < 1 || $min > CODE_MAX_LENGTH) {
                flash_set('error', '自定义最短长度必须在 1–' . CODE_MAX_LENGTH . ' 位之间');
                admin_redirect(['tab' => 'settings']);
            }
            if ($gen < 1 || $gen > CODE_MAX_LENGTH) {
                flash_set('error', '随机生成长度必须在 1–' . CODE_MAX_LENGTH . ' 位之间');
                admin_redirect(['tab' => 'settings']);
            }
            if ($gen < $min) {
                flash_set('error', '随机生成长度不能小于自定义最短长度');
                admin_redirect(['tab' => 'settings']);
            }
            setting_set('code_min_length', (string)$min);
            setting_set('code_gen_length', (string)$gen);
            flash_set('ok', '字符规则已保存：随机生成长度 ' . $gen . ' 位，自定义最短 ' . $min . ' 位（仅对之后新建 / 修改的短链生效）');
            admin_redirect(['tab' => 'settings']);

        /* ---------- 创建令牌 ---------- */
        case 'token_create':
            try {
                $t = create_api_token((string)($_POST['name'] ?? ''));
                flash_set('ok', 'API 令牌「' . $t['name'] . '」已创建', ['new_token' => $t['token']]);
            } catch (AppError $e) {
                flash_set('error', $e->getMessage());
            } catch (Throwable $e) {
                error_log('[shorturl-admin] token_create: ' . $e->getMessage());
                flash_set('error', '创建令牌失败，请稍后重试');
            }
            admin_redirect(['tab' => 'tokens']);

        /* ---------- 吊销令牌 ---------- */
        case 'token_revoke':
            $id = (int)($_POST['id'] ?? 0);
            db()->prepare('UPDATE api_tokens SET revoked_at = ? WHERE id = ? AND revoked_at IS NULL')->execute([time(), $id]);
            flash_set('ok', '令牌已吊销，使用该令牌的请求将立即失效');
            admin_redirect(['tab' => 'tokens']);

        /* ---------- 删除令牌 ---------- */
        case 'token_delete':
            $id = (int)($_POST['id'] ?? 0);
            db()->prepare('DELETE FROM api_tokens WHERE id = ?')->execute([$id]);
            flash_set('ok', '令牌记录已删除');
            admin_redirect(['tab' => 'tokens']);

        default:
            flash_set('error', '未知操作');
            admin_redirect([]);
    }
}

function admin_back_params(string $tab): array
{
    $params = ['tab' => $tab];
    $q = trim((string)($_POST['return_q'] ?? ''));
    if ($q !== '') {
        $params['q'] = $q;
    }
    $page = max(1, (int)($_POST['return_page'] ?? 1));
    if ($page > 1) {
        $params['p'] = $page;
    }
    return $params;
}

/* ============================================================
 * 视图辅助
 * ============================================================ */
function links_page_url(int $page, string $q = ''): string
{
    $params = ['tab' => 'links'];
    if ($page > 1) {
        $params['p'] = $page;
    }
    if ($q !== '') {
        $params['q'] = $q;
    }
    return './?' . http_build_query($params);
}

function page_window(int $page, int $totalPages): array
{
    if ($totalPages <= 7) {
        return range(1, $totalPages);
    }
    $pages = [1];
    $start = max(2, $page - 1);
    $end = min($totalPages - 1, $page + 1);
    if ($start > 2) {
        $pages[] = '…';
    }
    for ($i = $start; $i <= $end; $i++) {
        $pages[] = $i;
    }
    if ($end < $totalPages - 1) {
        $pages[] = '…';
    }
    $pages[] = $totalPages;
    return $pages;
}
