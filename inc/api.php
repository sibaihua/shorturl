<?php
declare(strict_types=1);

if (!defined('APP')) {
    http_response_code(403);
    exit;
}

/* ============================================================
 * REST API v1
 * 鉴权：Authorization: Bearer <token> 或 X-API-Key: <token>
 * ============================================================ */

require_once __DIR__ . '/qr.php';

function api_cors_headers(): void
{
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, HEAD, POST, PATCH, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Authorization, Content-Type, X-API-Key');
    header('Access-Control-Max-Age: 86400');
}

function api_error(string $code, string $message, int $status, array $extraHeaders = []): never
{
    json_response(['error' => ['code' => $code, 'message' => $message]], $status, $extraHeaders);
}

function api_handle(string $method, string $path): void
{
    api_cors_headers();
    $method = strtoupper($method);

    if ($method === 'OPTIONS') {
        http_response_code(204);
        header('Content-Length: 0');
        exit;
    }

    $path = rtrim($path, '/');
    if ($path === '') {
        $path = '/';
    }

    /* ---------- 公开接口：健康检查 ---------- */
    if (in_array($path, ['/api', '/api/v1', '/api/v1/health'], true)) {
        if ($method === 'GET' || $method === 'HEAD') {
            json_response([
                'status'  => 'ok',
                'service' => 'Short URL API',
                'version' => APP_VERSION,
                'time'    => date('c'),
            ]);
        }
        api_error('method_not_allowed', '该接口仅支持 GET', 405, ['Allow: GET, OPTIONS']);
    }

    /* ---------- 以下接口均需要令牌 ---------- */
    $token = api_authenticate();

    if (!str_starts_with($path, '/api/v1/')) {
        api_error('not_found', '接口不存在', 404);
    }
    $route = substr($path, strlen('/api/v1')); // 例如 /links、/me

    try {
        if ($route === '/me') {
            if ($method !== 'GET') {
                api_error('method_not_allowed', '该接口仅支持 GET', 405, ['Allow: GET, OPTIONS']);
            }
            api_me($token);
        }

        if ($route === '/links' || $route === '/shorten') {
            if ($method === 'GET' && $route === '/links') {
                api_list_links();
            }
            if ($method === 'POST') {
                api_create_link();
            }
            $allow = $route === '/links' ? 'GET, POST, OPTIONS' : 'POST, OPTIONS';
            api_error('method_not_allowed', '不支持的请求方法', 405, ['Allow: ' . $allow]);
        }

        if (preg_match('#^/links/([^/]+)/qr$#', $route, $m)) {
            if ($method !== 'GET' && $method !== 'HEAD') {
                api_error('method_not_allowed', '该接口仅支持 GET', 405, ['Allow: GET, HEAD, OPTIONS']);
            }
            api_link_qr(rawurldecode($m[1]));
        }

        if (preg_match('#^/links/([^/]+)/stats$#', $route, $m)) {
            if ($method !== 'GET') {
                api_error('method_not_allowed', '该接口仅支持 GET', 405, ['Allow: GET, OPTIONS']);
            }
            api_link_stats(rawurldecode($m[1]));
        }

        if (preg_match('#^/links/([^/]+)$#', $route, $m)) {
            $code = rawurldecode($m[1]);
            match ($method) {
                'GET'                => api_get_link($code),
                'PATCH', 'PUT'       => api_update_link($code),
                'DELETE'             => api_delete_link($code),
                default              => api_error('method_not_allowed', '不支持的请求方法', 405, ['Allow: GET, PATCH, PUT, DELETE, OPTIONS']),
            };
        }

        api_error('not_found', '接口不存在', 404);
    } catch (AppError $e) {
        api_error($e->errorCode, $e->getMessage(), $e->status);
    } catch (Throwable $e) {
        error_log('[shorturl-api] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        api_error('internal_error', '服务器内部错误，请稍后重试', 500);
    }
}

/**
 * 校验令牌并执行限流，成功返回令牌记录。
 */
function api_authenticate(): array
{
    $raw = '';
    $auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if ($auth === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) {
            if (strcasecmp((string)$k, 'Authorization') === 0) {
                $auth = (string)$v;
                break;
            }
        }
    }
    if (preg_match('/^\s*Bearer\s+(\S+)\s*$/i', $auth, $m)) {
        $raw = $m[1];
    } elseif (!empty($_SERVER['HTTP_X_API_KEY'])) {
        $raw = trim((string)$_SERVER['HTTP_X_API_KEY']);
    }

    if ($raw === '') {
        api_error('missing_token', '缺少 API 令牌，请在请求头中提供 Authorization: Bearer <token> 或 X-API-Key: <token>', 401, ['WWW-Authenticate: Bearer realm="shorturl"']);
    }

    $hash = hash('sha256', $raw);
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM api_tokens WHERE token_hash = ? AND revoked_at IS NULL');
    $st->execute([$hash]);
    $row = $st->fetch();
    if (!$row) {
        api_error('invalid_token', 'API 令牌无效或已被吊销', 401, ['WWW-Authenticate: Bearer realm="shorturl", error="invalid_token"']);
    }

    /* 固定窗口限流：每个令牌每分钟最多 API_RATE_LIMIT 次 */
    $now = time();
    $window = intdiv($now, 60);
    $limit = API_RATE_LIMIT;

    $pdo->prepare(
        'UPDATE api_tokens
            SET rl_count = CASE WHEN rl_window = ? THEN rl_count + 1 ELSE 1 END,
                rl_window = ?, last_used_at = ?, last_used_ip = ?
          WHERE id = ?'
    )->execute([$window, $window, $now, client_ip(), $row['id']]);

    $st = $pdo->prepare('SELECT rl_count FROM api_tokens WHERE id = ?');
    $st->execute([$row['id']]);
    $used = (int)$st->fetchColumn();

    header('X-RateLimit-Limit: ' . $limit);

    if ($used > $limit) {
        $retry = max(1, 60 - ($now % 60));
        header('X-RateLimit-Remaining: 0');
        api_error('rate_limited', '请求过于频繁，每分钟最多 ' . $limit . ' 次请求，请稍后重试', 429, ['Retry-After: ' . $retry]);
    }

    header('X-RateLimit-Remaining: ' . max(0, $limit - $used));
    $row['rl_count'] = $used;
    $row['last_used_at'] = $now;
    return $row;
}

function api_body(): array
{
    $ct = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    if (str_contains($ct, 'application/json')) {
        $raw = (string)file_get_contents('php://input');
        if (trim($raw) === '') {
            return [];
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            api_error('invalid_json', '请求体不是有效的 JSON 对象', 400);
        }
        return $data;
    }

    if (!empty($_POST)) {
        return $_POST;
    }

    $raw = (string)file_get_contents('php://input');
    if (trim($raw) !== '') {
        $data = json_decode($raw, true);
        if (is_array($data)) {
            return $data;
        }
        parse_str($raw, $parsed);
        if (is_array($parsed) && $parsed) {
            return $parsed;
        }
    }
    return [];
}

function api_me(array $token): never
{
    $used = (int)$token['rl_count'];
    json_response([
        'id'            => (int)$token['id'],
        'name'          => (string)$token['name'],
        'prefix'        => (string)$token['token_prefix'],
        'created_at'    => date('c', (int)$token['created_at']),
        'last_used_at'  => date('c', (int)$token['last_used_at']),
        'rate_limit'    => [
            'limit'          => API_RATE_LIMIT,
            'window_seconds' => 60,
            'used'           => $used,
            'remaining'      => max(0, API_RATE_LIMIT - $used),
        ],
    ]);
}

function api_create_link(): never
{
    $body = api_body();
    $link = create_link([
        'url'        => $body['url'] ?? '',
        'code'       => $body['code'] ?? '',
        'expires_at' => $body['expires_at'] ?? null,
        'note'       => $body['note'] ?? '',
    ]);
    $pub = link_public($link);
    json_response($pub, 201, ['Location: ' . $pub['short_url']]);
}

function api_list_links(): never
{
    $page = max(1, (int)($_GET['page'] ?? 1));
    $per  = (int)($_GET['per_page'] ?? 20);
    if ($per < 1) {
        $per = 20;
    }
    if ($per > 100) {
        $per = 100;
    }
    $q     = trim((string)($_GET['q'] ?? ''));
    $sort  = (string)($_GET['sort'] ?? 'created_at');
    $order = strtolower((string)($_GET['order'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';

    clicks_flush(true);
    [$rows, $total, $page, $totalPages] = query_links($q, $page, $per, $sort, $order);

    json_response([
        'data'       => array_map('link_public', $rows),
        'pagination' => [
            'page'        => $page,
            'per_page'    => $per,
            'total'       => $total,
            'total_pages' => $totalPages,
        ],
    ]);
}

function api_require_link(string $code): array
{
    clicks_flush(true);
    $link = fetch_link($code);
    if ($link === null) {
        api_error('not_found', '短链不存在', 404);
    }
    return $link;
}

function api_get_link(string $code): never
{
    $link = api_require_link($code);
    json_response(link_public($link));
}

function api_update_link(string $code): never
{
    api_require_link($code);
    $body = api_body();

    $in = [];
    foreach (['url', 'code', 'expires_at', 'note'] as $key) {
        if (array_key_exists($key, $body)) {
            $in[$key] = $body[$key];
        }
    }
    if (!$in) {
        api_error('empty_body', '请求体至少要包含 url、code、expires_at、note 中的一个字段', 400);
    }

    $link = update_link($code, $in);
    json_response(link_public($link));
}

function api_delete_link(string $code): never
{
    if (!delete_link($code)) {
        api_error('not_found', '短链不存在', 404);
    }
    json_response(['deleted' => true, 'code' => $code]);
}

/**
 * 生成短链二维码：默认返回 PNG 二进制，?format=svg 返回 SVG 矢量图。
 * 参数：format=png|svg、size=64–2048（默认 512）、margin=0–10（默认 4）、download=1。
 */
function api_link_qr(string $code): never
{
    $link = api_require_link($code);
    try {
        $opts = qr_request_options();
    } catch (AppError $e) {
        api_error($e->errorCode, $e->getMessage(), $e->status);
    }
    /* 带令牌的接口响应不做共享缓存 */
    qr_send((string)$link['code'], short_url_for((string)$link['code']), $opts, false, ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD');
}

function api_link_stats(string $code): never
{
    $link = api_require_link($code);

    $days = (int)($_GET['days'] ?? 14);
    if ($days < 1) {
        $days = 14;
    }
    if ($days > 90) {
        $days = 90;
    }

    $start = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
    $st = db()->prepare('SELECT day, clicks FROM click_daily WHERE code = ? AND day >= ? ORDER BY day ASC');
    $st->execute([$code, $start]);
    $map = [];
    foreach ($st->fetchAll() as $r) {
        $map[(string)$r['day']] = (int)$r['clicks'];
    }

    $daily = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime('-' . $i . ' days'));
        $daily[] = ['date' => $d, 'clicks' => $map[$d] ?? 0];
    }

    $pub = link_public($link);
    json_response([
        'code'            => $pub['code'],
        'short_url'       => $pub['short_url'],
        'url'             => $pub['url'],
        'clicks'          => $pub['clicks'],
        'today_clicks'    => $map[date('Y-m-d')] ?? 0,
        'last_clicked_at' => $pub['last_clicked_at'],
        'created_at'      => $pub['created_at'],
        'expires_at'      => $pub['expires_at'],
        'expired'         => $pub['expired'],
        'daily'           => $daily,
    ]);
}
