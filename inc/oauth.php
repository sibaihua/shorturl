<?php
declare(strict_types=1);

if (!defined('APP')) {
    http_response_code(403);
    exit;
}

/* ============================================================
 * 后台登录：OAuth 2.0 授权码模式（兼容 Cloudreve 等 OAuth 实现）
 * 后台已关闭密码登录，仅允许通过 OAuth 单点登录进入。
 * ============================================================ */

function oauth_allowed_tabs(): array
{
    return ['links', 'tokens', 'docs', 'settings'];
}

function oauth_safe_tab(string $tab): string
{
    return in_array($tab, oauth_allowed_tabs(), true) ? $tab : 'links';
}

function current_admin(): array
{
    $a = $_SESSION['admin'] ?? [];
    if (!is_array($a)) {
        $a = [];
    }
    return [
        'sub'     => (string)($a['sub'] ?? ''),
        'name'    => (string)($a['name'] ?? ''),
        'email'   => (string)($a['email'] ?? ''),
        'avatar'  => (string)($a['avatar'] ?? ''),
        'login_at'=> (int)($a['login_at'] ?? 0),
    ];
}

function oauth_redirect(string $url): never
{
    header('Cache-Control: no-store');
    header('Location: ' . $url, true, 302);
    exit;
}

/**
 * 发起授权：生成一次性 state 并跳转到授权端点。
 */
function oauth_start(): never
{
    if (!OAUTH_ENABLED || OAUTH_CLIENT_ID === '' || OAUTH_CLIENT_SECRET === '') {
        flash_set('error', '未配置 OAuth 登录参数，暂时无法登录');
        admin_redirect([]);
    }

    $state = bin2hex(random_bytes(24));
    $_SESSION['oauth_state']    = $state;
    $_SESSION['oauth_state_at'] = time();
    $_SESSION['oauth_return']   = oauth_safe_tab((string)($_GET['return'] ?? 'links'));

    $query = http_build_query([
        'client_id'     => OAUTH_CLIENT_ID,
        'redirect_uri'  => OAUTH_REDIRECT_URI,
        'response_type' => 'code',
        'scope'         => OAUTH_SCOPES,
        'state'         => $state,
    ], '', '&', PHP_QUERY_RFC3986);

    oauth_redirect(OAUTH_AUTHORIZE_ENDPOINT . '?' . $query);
}

/**
 * 当前请求是否是从身份提供方回调回来的授权响应。
 */
function oauth_is_callback(): bool
{
    if (empty($_SESSION['oauth_state'])) {
        return false;
    }
    return (isset($_GET['code']) || isset($_GET['error'])) && isset($_GET['state']);
}

/**
 * 处理授权回调：校验 state → 用 code 换令牌 → 读取用户信息 → 校验绑定账号 → 建立会话。
 */
function oauth_handle_callback(): void
{
    $state  = (string)($_GET['state'] ?? '');
    $saved  = (string)($_SESSION['oauth_state'] ?? '');
    $sentAt = (int)($_SESSION['oauth_state_at'] ?? 0);
    $return = oauth_safe_tab((string)($_SESSION['oauth_return'] ?? 'links'));
    unset($_SESSION['oauth_state'], $_SESSION['oauth_state_at'], $_SESSION['oauth_return']);

    if ($saved === '' || $state === '' || !hash_equals($saved, $state) || time() - $sentAt > OAUTH_STATE_TTL) {
        oauth_fail('登录请求已过期或状态校验失败，请重新登录');
    }

    if (isset($_GET['error'])) {
        $desc = trim((string)($_GET['error_description'] ?? ''));
        $desc = preg_replace('/\s+/', ' ', strip_tags($desc));
        oauth_fail('授权未完成' . ($desc !== '' ? '：' . mb_substr($desc, 0, 100) : '') . '，请重试');
    }

    $code = trim((string)($_GET['code'] ?? ''));
    if ($code === '') {
        oauth_fail('未获取到授权码，请重试');
    }

    try {
        $token   = oauth_exchange_code($code);
        $profile = oauth_fetch_userinfo((string)$token['access_token']);
    } catch (Throwable $e) {
        error_log('[shorturl-oauth] login failed: ' . $e->getMessage());
        oauth_fail('OAuth 登录失败：' . $e->getMessage());
    }

    $sub = trim((string)($profile['sub'] ?? ''));
    if ($sub === '') {
        oauth_fail('身份提供方未返回有效的用户标识，无法登录');
    }

    $email  = trim((string)($profile['email'] ?? ''));
    $name   = trim((string)($profile['name'] ?? ''));
    $avatar = trim((string)($profile['picture'] ?? ''));
    if ($name === '') {
        $name = $email !== '' ? $email : '用户 ' . substr($sub, 0, 8);
    }

    /* 首次登录自动绑定管理员账号，之后仅该账号可通过 OAuth 登录 */
    $bound = (string)setting_get('oauth_admin_sub', '');
    if ($bound === '') {
        setting_set('oauth_admin_sub', $sub);
        $bound = $sub;
    }
    if (!hash_equals($bound, $sub)) {
        $who = $email !== '' ? $email : $sub;
        oauth_fail('账号 ' . $who . ' 未被授权登录本站后台');
    }

    setting_set('oauth_admin_email', $email);
    setting_set('oauth_admin_name', $name);
    setting_set('oauth_admin_avatar', $avatar);
    setting_set('oauth_admin_seen_at', (string)time());

    session_regenerate_id(true);
    $_SESSION['login'] = true;
    $_SESSION['csrf']  = bin2hex(random_bytes(32));
    $_SESSION['admin'] = [
        'sub'      => $sub,
        'name'     => $name,
        'email'    => $email,
        'avatar'   => $avatar,
        'login_at' => time(),
    ];

    flash_set('ok', '登录成功，欢迎回来' . ($name !== '' ? '，' . $name : ''));
    admin_redirect($return === 'links' ? ['tab' => 'links'] : ['tab' => $return]);
}

function oauth_fail(string $message): never
{
    flash_set('error', $message);
    admin_redirect([]);
}

/**
 * 用授权码换取访问令牌（client_secret_post）。
 */
function oauth_exchange_code(string $code): array
{
    $body = http_build_query([
        'grant_type'    => 'authorization_code',
        'code'          => $code,
        'redirect_uri'  => OAUTH_REDIRECT_URI,
        'client_id'     => OAUTH_CLIENT_ID,
        'client_secret' => OAUTH_CLIENT_SECRET,
    ]);
    [$status, $raw] = oauth_http('POST', OAUTH_TOKEN_ENDPOINT, [
        'Content-Type: application/x-www-form-urlencoded',
        'Accept: application/json',
    ], $body);

    $json = json_decode($raw, true);
    if ($status < 200 || $status >= 300 || !is_array($json) || empty($json['access_token'])) {
        $err = '';
        if (is_array($json)) {
            $err = (string)($json['error_description'] ?? '');
            if ($err === '') {
                $err = (string)($json['error'] ?? $json['msg'] ?? '');
            }
        }
        throw new RuntimeException('令牌交换失败（HTTP ' . $status . ($err !== '' ? '：' . mb_substr(strip_tags($err), 0, 80) : '') . '）');
    }
    return $json;
}

/**
 * 读取用户信息，兼容 Cloudreve 风格 {code:0,data:{...}} 与标准 OIDC 顶层字段。
 */
function oauth_fetch_userinfo(string $accessToken): array
{
    [$status, $raw] = oauth_http('GET', OAUTH_USERINFO_ENDPOINT, [
        'Authorization: Bearer ' . $accessToken,
        'Accept: application/json',
    ]);

    $json = json_decode($raw, true);
    if ($status < 200 || $status >= 300 || !is_array($json)) {
        throw new RuntimeException('获取用户信息失败（HTTP ' . $status . '）');
    }
    if (isset($json['code']) && (int)$json['code'] !== 0) {
        $msg = (string)($json['msg'] ?? $json['error_description'] ?? $json['error'] ?? '未知错误');
        throw new RuntimeException('获取用户信息失败：' . mb_substr(strip_tags($msg), 0, 80));
    }
    if (isset($json['error'])) {
        $msg = (string)($json['error_description'] ?? $json['error']);
        throw new RuntimeException('获取用户信息失败：' . mb_substr(strip_tags($msg), 0, 80));
    }
    if (isset($json['data']) && is_array($json['data'])) {
        $json = $json['data'];
    }

    return oauth_normalize_profile($json);
}

function oauth_normalize_profile(array $d): array
{
    // 有些实现会把用户对象再包一层 user
    if (isset($d['user']) && is_array($d['user'])) {
        $d = $d['user'] + $d;
    }
    $sub = (string)($d['sub'] ?? $d['id'] ?? $d['user_id'] ?? $d['uid'] ?? '');
    $email = (string)($d['email'] ?? '');
    $name = (string)($d['name'] ?? $d['preferred_username'] ?? $d['nickname'] ?? $d['username'] ?? '');
    $picture = (string)($d['picture'] ?? $d['avatar'] ?? '');
    return ['sub' => $sub, 'email' => $email, 'name' => $name, 'picture' => $picture];
}

/**
 * 轻量 HTTP 客户端（cURL），返回 [HTTP 状态码, 响应体]。
 */
function oauth_http(string $method, string $url, array $headers = [], ?string $body = null): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('服务器缺少 cURL 扩展');
    }
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 12,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER     => array_merge(['User-Agent: shorturl/' . APP_VERSION], $headers),
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
    ];
    if (defined('CURLOPT_PROTOCOLS_STR')) {
        $opts[CURLOPT_PROTOCOLS_STR] = 'https';
    } else {
        $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
    }
    if ($body !== null) {
        $opts[CURLOPT_POSTFIELDS] = $body;
    }
    curl_setopt_array($ch, $opts);
    $resp = curl_exec($ch);
    if ($resp === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException('无法连接认证服务（' . mb_substr($err, 0, 80) . '）');
    }
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$status, (string)$resp];
}
