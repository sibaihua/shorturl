<?php
declare(strict_types=1);

if (!defined('APP')) {
    http_response_code(403);
    exit;
}

/* ============================================================
 * 基础常量
 * ============================================================ */
define('APP_ROOT', dirname(__DIR__));
define('STORAGE_DIR', APP_ROOT . '/storage');
define('DB_FILE', STORAGE_DIR . '/shorturl.sqlite');
define('DB_READY_FLAG', STORAGE_DIR . '/.schema-ready');
define('APP_VERSION', '2.6.0');

/* ============================================================
 * 站点与 OAuth 配置
 * 优先读取 inc/config.local.php（本地私有，不提交版本库），
 * 其次读取环境变量，最后使用下方默认值。
 * ============================================================ */
function env_or(string $key, string $default = ''): string
{
    $v = getenv($key);
    return $v === false || $v === '' ? $default : (string)$v;
}

if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

defined('SITE_NAME') || define('SITE_NAME', env_or('SHORTURL_SITE_NAME', 'Should We'));

/* 后台登录：仅允许 OAuth 2.0 单点登录（授权码模式，兼容 Cloudreve 等 OAuth 服务） */
defined('OAUTH_ENABLED') || define('OAUTH_ENABLED', true);
defined('OAUTH_CANONICAL_HOST') || define('OAUTH_CANONICAL_HOST', env_or('SHORTURL_CANONICAL_HOST', 's.example.com'));
defined('OAUTH_REDIRECT_URI') || define('OAUTH_REDIRECT_URI', 'https://' . OAUTH_CANONICAL_HOST);
defined('OAUTH_CLIENT_ID') || define('OAUTH_CLIENT_ID', env_or('SHORTURL_OAUTH_CLIENT_ID', ''));
defined('OAUTH_CLIENT_SECRET') || define('OAUTH_CLIENT_SECRET', env_or('SHORTURL_OAUTH_CLIENT_SECRET', ''));
defined('OAUTH_AUTHORIZE_ENDPOINT') || define('OAUTH_AUTHORIZE_ENDPOINT', env_or('SHORTURL_OAUTH_AUTHORIZE_ENDPOINT', 'https://id.example.com/session/authorize'));
defined('OAUTH_TOKEN_ENDPOINT') || define('OAUTH_TOKEN_ENDPOINT', env_or('SHORTURL_OAUTH_TOKEN_ENDPOINT', 'https://id.example.com/api/v4/session/oauth/token'));
defined('OAUTH_USERINFO_ENDPOINT') || define('OAUTH_USERINFO_ENDPOINT', env_or('SHORTURL_OAUTH_USERINFO_ENDPOINT', 'https://id.example.com/api/v4/session/oauth/userinfo'));
defined('OAUTH_SCOPES') || define('OAUTH_SCOPES', env_or('SHORTURL_OAUTH_SCOPES', 'openid email profile'));
defined('OAUTH_STATE_TTL') || define('OAUTH_STATE_TTL', 600);

defined('API_RATE_LIMIT') || define('API_RATE_LIMIT', 120);          // 每个令牌每分钟最多请求次数
defined('MAX_URL_LENGTH') || define('MAX_URL_LENGTH', 2048);
defined('MAX_NOTE_LENGTH') || define('MAX_NOTE_LENGTH', 200);
define('CODE_MIN_LENGTH_DEFAULT', 1);   // 自定义字符最短长度默认值（管理员可在后台调整）
define('CODE_GEN_LENGTH_DEFAULT', 4);   // 随机生成字符长度默认值（管理员可在后台调整）
define('CODE_MAX_LENGTH', 64);
/* 额外允许指向本站自身的域名别名（当前请求域名会自动识别，无需重复填写） */
defined('SELF_HOSTS') || define('SELF_HOSTS', []);

date_default_timezone_set('Asia/Shanghai');
mb_internal_encoding('UTF-8');

/* ============================================================
 * 异常
 * ============================================================ */
class AppError extends Exception
{
    public function __construct(
        public string $errorCode,
        string $message,
        public int $status = 400
    ) {
        parent::__construct($message);
    }
}

/* ============================================================
 * 数据库
 * ============================================================ */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    if (!is_dir(STORAGE_DIR) && !@mkdir(STORAGE_DIR, 0750, true) && !is_dir(STORAGE_DIR)) {
        throw new RuntimeException('无法创建存储目录');
    }
    $pdo = new PDO('sqlite:' . DB_FILE, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    /* 连接级 PRAGMA（不落盘，开销极低）。journal_mode=WAL 已持久化在库文件里，无需每次设置 */
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('PRAGMA synchronous = NORMAL');
    /* 仅在首次部署或库文件被重建时执行建表 DDL，避免每次请求都跑一遍 CREATE TABLE IF NOT EXISTS */
    if (!is_file(DB_READY_FLAG) || !is_file(DB_FILE) || filesize(DB_FILE) === 0) {
        $pdo->exec('PRAGMA journal_mode = WAL');
        init_schema($pdo);
        @file_put_contents(DB_READY_FLAG, (string)time());
    }
    return $pdo;
}

function init_schema(PDO $pdo): void
{
    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS links (
    code            TEXT PRIMARY KEY,
    url             TEXT NOT NULL,
    note            TEXT NOT NULL DEFAULT '',
    created_at      INTEGER NOT NULL,
    updated_at      INTEGER NOT NULL,
    clicks          INTEGER NOT NULL DEFAULT 0,
    last_clicked_at INTEGER,
    expires_at      INTEGER
);
CREATE INDEX IF NOT EXISTS idx_links_created ON links (created_at DESC);
CREATE INDEX IF NOT EXISTS idx_links_updated ON links (updated_at DESC);
CREATE INDEX IF NOT EXISTS idx_links_clicks  ON links (clicks DESC);

CREATE TABLE IF NOT EXISTS click_daily (
    code   TEXT NOT NULL,
    day    TEXT NOT NULL,
    clicks INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY (code, day)
);
CREATE INDEX IF NOT EXISTS idx_click_daily_day ON click_daily (day);

CREATE TABLE IF NOT EXISTS api_tokens (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    name         TEXT NOT NULL,
    token_prefix TEXT NOT NULL,
    token_hash   TEXT NOT NULL UNIQUE,
    token_plain  TEXT NOT NULL DEFAULT '',
    created_at   INTEGER NOT NULL,
    last_used_at INTEGER,
    last_used_ip TEXT,
    revoked_at   INTEGER,
    rl_window    INTEGER NOT NULL DEFAULT 0,
    rl_count     INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS settings (
    key   TEXT PRIMARY KEY,
    value TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS login_attempts (
    ip TEXT NOT NULL,
    ts INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_login_attempts ON login_attempts (ip, ts);
SQL);

    /* 兼容旧库：为 API 令牌补充明文存储列（用于后台永久查看/复制令牌） */
    $tokenCols = array_column($pdo->query('PRAGMA table_info(api_tokens)')->fetchAll(), 'name');
    if (!in_array('token_plain', $tokenCols, true)) {
        $pdo->exec("ALTER TABLE api_tokens ADD COLUMN token_plain TEXT NOT NULL DEFAULT ''");
    }
}

function setting_get(string $key, ?string $default = null): ?string
{
    $st = db()->prepare('SELECT value FROM settings WHERE key = ?');
    $st->execute([$key]);
    $v = $st->fetchColumn();
    return $v === false ? $default : (string)$v;
}

function setting_set(string $key, string $value): void
{
    db()->prepare('INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value')
        ->execute([$key, $value]);
}

/* ============================================================
 * 通用工具
 * ============================================================ */
function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
        return true;
    }
    return (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

function request_host(): string
{
    $host = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? OAUTH_CANONICAL_HOST)));
    if (!preg_match('/^[a-z0-9.-]+(:\d{1,5})?$/', $host)) {
        return OAUTH_CANONICAL_HOST;
    }
    return $host;
}

function base_url(): string
{
    return (is_https() ? 'https' : 'http') . '://' . request_host();
}

function short_url_for(string $code): string
{
    return base_url() . '/' . $code;
}

function client_ip(): string
{
    foreach (['HTTP_EO_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $key) {
        if (!empty($_SERVER[$key])) {
            $ip = trim(explode(',', (string)$_SERVER[$key])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }
    return '0.0.0.0';
}

function json_response(mixed $data, int $status = 200, array $headers = []): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('X-Content-Type-Options: nosniff');
    foreach ($headers as $h) {
        header($h);
    }
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    if (!empty($_GET['pretty'])) {
        $flags |= JSON_PRETTY_PRINT;
    }
    echo json_encode($data, $flags);
    exit;
}

/* ============================================================
 * 短链校验与业务逻辑
 * ============================================================ */
function reserved_codes(): array
{
    return [
        'api', 'admin', 'login', 'logout', 'assets', 'inc', 'storage', 'static',
        'health', 'docs', 'help', 'about', 'index', 'index.php', 'favicon.ico',
        'robots.txt', '404.html', 'data.json', 'sitemap.xml', 'well-known',
        'edit', 'new', 'create', 'delete', 'links', 'link', 'stats', 'me',
        'shorten', 'tokens', 'token', 'settings', 'system', 'panel', 'dashboard',
        'oauth', 'auth', 'sso', 'callback', 'qr', 'qrcode',
    ];
}

/** 自定义短链字符的最短长度（后台可配置，默认 1） */
function code_min_length(): int
{
    static $len = null;
    if ($len === null) {
        $raw = setting_get('code_min_length');
        $v = $raw === null || $raw === '' ? CODE_MIN_LENGTH_DEFAULT : (int)$raw;
        $len = max(1, min(CODE_MAX_LENGTH, $v));
    }
    return $len;
}

/** 留空自动生成时的随机字符长度（后台可配置，默认 4，且不小于自定义最短长度） */
function code_gen_length(): int
{
    static $len = null;
    if ($len === null) {
        $raw = setting_get('code_gen_length');
        $v = $raw === null || $raw === '' ? CODE_GEN_LENGTH_DEFAULT : (int)$raw;
        $len = max(code_min_length(), min(CODE_MAX_LENGTH, $v));
    }
    return $len;
}

function check_code_format(string $code): ?string
{
    $min = code_min_length();
    if ($code === '') {
        return '短链字符不能为空';
    }
    if (!preg_match('/^[A-Za-z0-9_-]{' . $min . ',' . CODE_MAX_LENGTH . '}$/', $code)) {
        return '短链字符只能包含字母、数字、下划线和连字符，长度 ' . $min . '–' . CODE_MAX_LENGTH . ' 位';
    }
    if (in_array(strtolower($code), reserved_codes(), true)) {
        return '该字符为系统保留字，请更换';
    }
    return null;
}

function check_url(string $url): ?string
{
    if ($url === '') {
        return '网址不能为空';
    }
    if (strlen($url) > MAX_URL_LENGTH) {
        return '网址长度不能超过 ' . MAX_URL_LENGTH . ' 个字符';
    }
    if (preg_match('/[\x00-\x1F\x7F\s]/', $url)) {
        return '网址不能包含空白或控制字符';
    }
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return '网址格式无效';
    }
    $p = parse_url($url);
    $scheme = strtolower((string)($p['scheme'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true)) {
        return '仅支持 http:// 或 https:// 开头的网址';
    }
    $host = strtolower((string)($p['host'] ?? ''));
    if ($host === '') {
        return '网址缺少域名';
    }
    $selfHosts = SELF_HOSTS;
    $selfHosts[] = preg_replace('/:\d+$/', '', request_host());
    if (in_array($host, $selfHosts, true)) {
        return '不能指向短网址自身，避免循环跳转';
    }
    return null;
}

/**
 * 解析过期时间输入：null / '' 表示永不过期；支持 ISO 8601 字符串或 Unix 时间戳。
 *
 * @return array{0: ?int, 1: ?string} [时间戳, 错误信息]
 */
function parse_expires_input(mixed $raw): array
{
    if ($raw === null) {
        return [null, null];
    }
    if (is_string($raw)) {
        $raw = trim($raw);
        if ($raw === '') {
            return [null, null];
        }
    }
    if (is_int($raw) || (is_string($raw) && ctype_digit($raw))) {
        $ts = (int)$raw;
        if ($ts <= 0) {
            return [null, '过期时间无效'];
        }
    } elseif (is_string($raw)) {
        try {
            $dt = new DateTimeImmutable($raw);
        } catch (Throwable) {
            return [null, '过期时间格式无效，请使用 ISO 8601 格式'];
        }
        $ts = $dt->getTimestamp();
    } else {
        return [null, '过期时间格式无效，请使用 ISO 8601 格式'];
    }
    if ($ts <= time()) {
        return [null, '过期时间必须晚于当前时间'];
    }
    if ($ts > 253402300799) {
        return [null, '过期时间超出允许范围'];
    }
    return [$ts, null];
}

function generate_code(?int $len = null): string
{
    $len = max(1, min(CODE_MAX_LENGTH, $len ?? code_gen_length()));
    $chars = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $max = strlen($chars) - 1;
    $code = '';
    for ($i = 0; $i < $len; $i++) {
        $code .= $chars[random_int(0, $max)];
    }
    return $code;
}

function fetch_link(string $code): ?array
{
    $st = db()->prepare('SELECT * FROM links WHERE code = ?');
    $st->execute([$code]);
    $row = $st->fetch();
    return $row ?: null;
}

/* ============================================================
 * 热点缓存（APCu 共享内存）与点击计数缓冲
 *
 *  - 短链跳转只读共享内存，不再每请求打开 SQLite；
 *  - 创建 / 修改 / 删除短链时立即失效对应缓存，数据一致性不受 TTL 影响；
 *  - 点击先在共享内存里原子累加，再由后台按秒批量落库，
 *    高并发下跳转请求完全不触碰 SQLite 写锁。
 * ============================================================ */
define('LINK_CACHE_PREFIX', 'lk:');
define('LINK_CACHE_TTL', 600);          // 正向缓存兜底 TTL（秒），写操作会即时失效
define('LINK_CACHE_MISS_TTL', 30);      // 不存在的短链短缓存，抵挡 404 扫描
define('CLICK_BUF_PREFIX', 'ck:');
define('CLICK_FLUSH_INTERVAL', 1);      // 点击批量落库的最小间隔（秒）

function apcu_ready(): bool
{
    return function_exists('apcu_fetch')
        && function_exists('apcu_inc')
        && (bool)ini_get('apc.enabled')
        && (PHP_SAPI !== 'cli' || (bool)ini_get('apc.enable_cli'));
}

/**
 * 跳转专用：带共享内存缓存的短链读取。
 * 仅缓存跳转需要的字段，返回值形如 ['url' => string, 'expires_at' => ?int] 或 null。
 */
function fetch_link_cached(string $code): ?array
{
    if (!apcu_ready()) {
        $row = fetch_link($code);
        if ($row === null) {
            return null;
        }
        return [
            'url'        => (string)$row['url'],
            'expires_at' => $row['expires_at'] !== null ? (int)$row['expires_at'] : null,
        ];
    }
    $key = LINK_CACHE_PREFIX . $code;
    $hit = false;
    $cached = apcu_fetch($key, $hit);
    if ($hit) {
        return is_array($cached) ? $cached : null;
    }
    $row = fetch_link($code);
    if ($row === null) {
        apcu_store($key, false, LINK_CACHE_MISS_TTL);
        return null;
    }
    $data = [
        'url'        => (string)$row['url'],
        'expires_at' => $row['expires_at'] !== null ? (int)$row['expires_at'] : null,
    ];
    apcu_store($key, $data, LINK_CACHE_TTL);
    return $data;
}

function invalidate_link_cache(string ...$codes): void
{
    if (!function_exists('apcu_delete')) {
        return;
    }
    foreach ($codes as $c) {
        if ($c !== '') {
            apcu_delete(LINK_CACHE_PREFIX . $c);
        }
    }
}

/**
 * 点击计数：共享内存原子自增（无锁、微秒级）。返回 false 表示 APCu 不可用。
 */
function click_buffer_inc(string $code): bool
{
    if (!apcu_ready()) {
        return false;
    }
    $key = CLICK_BUF_PREFIX . date('Y-m-d') . ':' . $code;
    /* 先 add 再 inc，避免多个 worker 同时首次创建计数器时丢计数 */
    if (apcu_add($key, 1, 172800)) {
        return true;
    }
    if (apcu_inc($key, 1) !== false) {
        return true;
    }
    if (apcu_add($key, 1, 172800)) {
        return true;
    }
    return apcu_inc($key, 1) !== false;
}

/**
 * 把共享内存中的点击计数批量写入 SQLite。
 * $force = true 时忽略最小间隔（后台查看统计 / API 查询前调用，保证数据即时可见）。
 */
function clicks_flush(bool $force = false): void
{
    if (!apcu_ready() || !function_exists('apcu_cas') || !function_exists('apcu_cache_info')) {
        return;
    }
    $now = time();
    if (!$force) {
        $last = apcu_fetch('clicks_flushed_at');
        if ($last !== false && $now - (int)$last < CLICK_FLUSH_INTERVAL) {
            return;
        }
    }
    /* 同一时刻只允许一个 worker 执行落库，其余请求直接返回 */
    if (!apcu_add('clicks_flush_lock', 1, 10)) {
        return;
    }
    $pdo = null;
    try {
        /* 注意：apcu_cache_info() 的参数是 bool $limited（不是 'user'），不传参才返回 cache_list */
        $info = apcu_cache_info();
        $items = is_array($info) ? ($info['cache_list'] ?? []) : [];
        $staleBefore = date('Y-m-d', time() - 172800); // 两天前的计数 key 可以安全清理
        $batch = []; // day => [code => clicks]
        foreach ($items as $item) {
            $key = (string)($item['info'] ?? '');
            if (!str_starts_with($key, CLICK_BUF_PREFIX)) {
                continue;
            }
            $rest = substr($key, strlen(CLICK_BUF_PREFIX));
            $sep = strpos($rest, ':');
            if ($sep === false) {
                continue;
            }
            $day  = substr($rest, 0, $sep);
            $code = substr($rest, $sep + 1);
            /* CAS 把计数器从 n 原子清零：清零后到达的新点击会继续累加到同一个 key，不会丢 */
            for ($try = 0; $try < 6; $try++) {
                $val = apcu_fetch($key);
                if ($val === false) {
                    break;
                }
                $n = (int)$val;
                if ($n <= 0) {
                    if ($day < $staleBefore) {
                        apcu_delete($key);
                    }
                    break;
                }
                if (apcu_cas($key, $n, 0)) {
                    $batch[$day][$code] = ($batch[$day][$code] ?? 0) + $n;
                    break;
                }
            }
        }
        if ($batch) {
            $pdo = db();
            $pdo->exec('BEGIN IMMEDIATE');
            $upLink = $pdo->prepare('UPDATE links SET clicks = clicks + ?, last_clicked_at = ? WHERE code = ?');
            $upDay  = $pdo->prepare('INSERT INTO click_daily (code, day, clicks) VALUES (?, ?, ?) ON CONFLICT(code, day) DO UPDATE SET clicks = clicks + excluded.clicks');
            foreach ($batch as $day => $codes) {
                foreach ($codes as $code => $n) {
                    $upLink->execute([$n, $now, $code]);
                    /* 短链已被删除时不再写入每日统计，避免残留孤儿数据 */
                    if ($upLink->rowCount() > 0) {
                        $upDay->execute([$code, $day, $n]);
                    }
                }
            }
            $pdo->exec('COMMIT');
        }
        apcu_store('clicks_flushed_at', $now);
    } catch (Throwable $ex) {
        if ($pdo instanceof PDO) {
            try {
                $pdo->exec('ROLLBACK');
            } catch (Throwable) {
            }
        }
        error_log('[shorturl] clicks_flush failed: ' . $ex->getMessage());
    } finally {
        apcu_delete('clicks_flush_lock');
    }
}

/**
 * 记录一次点击：优先走共享内存缓冲；APCu 不可用时回退到同步写库。
 */
function click_record(string $code, bool $afterResponse): void
{
    if (click_buffer_inc($code)) {
        if ($afterResponse && function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        clicks_flush(false);
        return;
    }
    if ($afterResponse && function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    record_click($code);
}

function link_public(array $row): array
{
    $now = time();
    $expires = $row['expires_at'] !== null ? (int)$row['expires_at'] : null;
    return [
        'code'           => (string)$row['code'],
        'short_url'      => short_url_for((string)$row['code']),
        'qr_png'         => base_url() . '/qr/' . rawurlencode((string)$row['code']) . '.png',
        'qr_svg'         => base_url() . '/qr/' . rawurlencode((string)$row['code']) . '.svg',
        'url'            => (string)$row['url'],
        'note'           => (string)$row['note'],
        'clicks'         => (int)$row['clicks'],
        'created_at'     => date('c', (int)$row['created_at']),
        'updated_at'     => date('c', (int)$row['updated_at']),
        'last_clicked_at'=> $row['last_clicked_at'] ? date('c', (int)$row['last_clicked_at']) : null,
        'expires_at'     => $expires !== null ? date('c', $expires) : null,
        'expired'        => $expires !== null && $expires <= $now,
    ];
}

function create_link(array $in): array
{
    $url  = trim((string)($in['url'] ?? ''));
    $note = trim((string)($in['note'] ?? ''));
    $code = trim((string)($in['code'] ?? ''));

    if (($err = check_url($url)) !== null) {
        throw new AppError('invalid_url', $err, 422);
    }
    if (mb_strlen($note) > MAX_NOTE_LENGTH) {
        throw new AppError('invalid_note', '备注不能超过 ' . MAX_NOTE_LENGTH . ' 个字符', 422);
    }
    [$expiresAt, $expErr] = parse_expires_input($in['expires_at'] ?? null);
    if ($expErr !== null) {
        throw new AppError('invalid_expires_at', $expErr, 422);
    }

    if ($code !== '') {
        if (($err = check_code_format($code)) !== null) {
            throw new AppError('invalid_code', $err, 422);
        }
        if (fetch_link($code) !== null) {
            throw new AppError('code_exists', '该短链字符已被占用', 409);
        }
    }

    $now = time();
    $st = db()->prepare('INSERT INTO links (code, url, note, created_at, updated_at, expires_at) VALUES (?, ?, ?, ?, ?, ?)');

    if ($code === '') {
        for ($i = 0; $i < 10; $i++) {
            $code = generate_code();
            try {
                $st->execute([$code, $url, $note, $now, $now, $expiresAt]);
                invalidate_link_cache($code);
                return fetch_link($code);
            } catch (PDOException $ex) {
                if ($ex->getCode() !== '23000' || $i === 9) {
                    throw $ex;
                }
            }
        }
        throw new RuntimeException('生成短链字符失败');
    }

    try {
        $st->execute([$code, $url, $note, $now, $now, $expiresAt]);
    } catch (PDOException $ex) {
        if ($ex->getCode() === '23000') {
            throw new AppError('code_exists', '该短链字符已被占用', 409);
        }
        throw $ex;
    }
    invalidate_link_cache($code);
    return fetch_link($code);
}

function update_link(string $oldCode, array $in): array
{
    $old = fetch_link($oldCode);
    if ($old === null) {
        throw new AppError('not_found', '短链不存在', 404);
    }
    /* 先落库尚未写入的点击，重命名短链字符时点击数据才能一并迁移 */
    clicks_flush(true);

    $newCode = array_key_exists('code', $in) || array_key_exists('new_code', $in)
        ? trim((string)($in['code'] ?? $in['new_code'] ?? ''))
        : $oldCode;

    if (($err = check_code_format($newCode)) !== null) {
        throw new AppError('invalid_code', $err, 422);
    }

    $url = array_key_exists('url', $in) ? trim((string)$in['url']) : (string)$old['url'];
    if (($err = check_url($url)) !== null) {
        throw new AppError('invalid_url', $err, 422);
    }

    $note = array_key_exists('note', $in) ? trim((string)($in['note'] ?? '')) : (string)$old['note'];
    if (mb_strlen($note) > MAX_NOTE_LENGTH) {
        throw new AppError('invalid_note', '备注不能超过 ' . MAX_NOTE_LENGTH . ' 个字符', 422);
    }

    $expiresAt = $old['expires_at'] !== null ? (int)$old['expires_at'] : null;
    if (array_key_exists('expires_at', $in)) {
        [$expiresAt, $expErr] = parse_expires_input($in['expires_at']);
        if ($expErr !== null) {
            throw new AppError('invalid_expires_at', $expErr, 422);
        }
    }

    if ($newCode !== $oldCode && fetch_link($newCode) !== null) {
        throw new AppError('code_exists', '该短链字符已被占用', 409);
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('UPDATE links SET code = ?, url = ?, note = ?, expires_at = ?, updated_at = ? WHERE code = ?');
        $st->execute([$newCode, $url, $note, $expiresAt, time(), $oldCode]);
        if ($newCode !== $oldCode) {
            $pdo->prepare('UPDATE click_daily SET code = ? WHERE code = ?')->execute([$newCode, $oldCode]);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    invalidate_link_cache($oldCode, $newCode);
    return fetch_link($newCode);
}

function delete_link(string $code): bool
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM click_daily WHERE code = ?')->execute([$code]);
        $st = $pdo->prepare('DELETE FROM links WHERE code = ?');
        $st->execute([$code]);
        $deleted = $st->rowCount() > 0;
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    invalidate_link_cache($code);
    return $deleted;
}

function record_click(string $code): void
{
    $pdo = null;
    try {
        $pdo = db();
        /* BEGIN IMMEDIATE 直接拿写锁，配合 busy_timeout 排队等待，避免 WAL 下读升级写导致的 SQLITE_BUSY_SNAPSHOT */
        $pdo->exec('BEGIN IMMEDIATE');
        $now = time();
        $pdo->prepare('UPDATE links SET clicks = clicks + 1, last_clicked_at = ? WHERE code = ?')->execute([$now, $code]);
        $pdo->prepare('INSERT INTO click_daily (code, day, clicks) VALUES (?, ?, 1) ON CONFLICT(code, day) DO UPDATE SET clicks = clicks + 1')
            ->execute([$code, date('Y-m-d', $now)]);
        $pdo->exec('COMMIT');
    } catch (Throwable $ex) {
        if ($pdo instanceof PDO) {
            try {
                $pdo->exec('ROLLBACK');
            } catch (Throwable) {
            }
        }
        error_log('[shorturl] record_click failed: ' . $ex->getMessage());
    }
}

/**
 * @return array{0: array<int, array>, 1: int, 2: int, 3: int} [rows, total, page, totalPages]
 */
function query_links(string $q, int $page, int $perPage, string $sort = 'created_at', string $order = 'DESC'): array
{
    clicks_flush(true);
    $sortMap = ['created_at' => 'created_at', 'updated_at' => 'updated_at', 'clicks' => 'clicks', 'code' => 'code'];
    $sortCol = $sortMap[$sort] ?? 'created_at';
    $order = strtoupper($order) === 'ASC' ? 'ASC' : 'DESC';
    $perPage = max(1, min(100, $perPage));
    $page = max(1, $page);

    $where = '';
    $params = [];
    if ($q !== '') {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $where = "WHERE code LIKE ? ESCAPE '\\' OR url LIKE ? ESCAPE '\\' OR note LIKE ? ESCAPE '\\'";
        $params = [$like, $like, $like];
    }

    $pdo = db();
    $st = $pdo->prepare("SELECT COUNT(*) FROM links $where");
    $st->execute($params);
    $total = (int)$st->fetchColumn();
    $totalPages = $total > 0 ? (int)ceil($total / $perPage) : 0;
    if ($totalPages > 0 && $page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $sql = "SELECT * FROM links $where ORDER BY $sortCol $order, code ASC LIMIT $perPage OFFSET $offset";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return [$st->fetchAll(), $total, $page, $totalPages];
}

function dashboard_stats(): array
{
    clicks_flush(true);
    $pdo = db();
    $now = time();
    $links = (int)$pdo->query('SELECT COUNT(*) FROM links')->fetchColumn();
    $clicks = (int)$pdo->query('SELECT COALESCE(SUM(clicks), 0) FROM links')->fetchColumn();
    $st = $pdo->prepare('SELECT COALESCE(SUM(clicks), 0) FROM click_daily WHERE day = ?');
    $st->execute([date('Y-m-d')]);
    $today = (int)$st->fetchColumn();
    $tokens = (int)$pdo->query('SELECT COUNT(*) FROM api_tokens WHERE revoked_at IS NULL')->fetchColumn();
    $st = $pdo->prepare('SELECT COUNT(*) FROM links WHERE expires_at IS NULL OR expires_at > ?');
    $st->execute([$now]);
    $active = (int)$st->fetchColumn();
    return [
        'links'  => $links,
        'active' => $active,
        'expired'=> max(0, $links - $active),
        'clicks' => $clicks,
        'today'  => $today,
        'tokens' => $tokens,
    ];
}

/* ============================================================
 * API 令牌
 * ============================================================ */
function create_api_token(string $name): array
{
    $name = trim($name);
    if ($name === '') {
        $name = '未命名令牌';
    }
    if (mb_strlen($name) > 40) {
        throw new AppError('invalid_name', '令牌名称不能超过 40 个字符', 422);
    }
    $plain = 'su_' . bin2hex(random_bytes(20));
    $hash = hash('sha256', $plain);
    $prefix = substr($plain, 0, 11) . '…';
    $st = db()->prepare('INSERT INTO api_tokens (name, token_prefix, token_hash, token_plain, created_at) VALUES (?, ?, ?, ?, ?)');
    $st->execute([$name, $prefix, $hash, $plain, time()]);
    return [
        'id'     => (int)db()->lastInsertId(),
        'name'   => $name,
        'prefix' => $prefix,
        'token'  => $plain,
    ];
}

function list_api_tokens(): array
{
    return db()->query('SELECT * FROM api_tokens ORDER BY created_at DESC, id DESC')->fetchAll();
}

/* ============================================================
 * 会话 / CSRF / 提示
 * ============================================================ */
function admin_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('SURLSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $sent = (string)($_POST['csrf'] ?? '');
    if ($sent === '' || empty($_SESSION['csrf']) || !hash_equals((string)$_SESSION['csrf'], $sent)) {
        http_response_code(419);
        header('Content-Type: text/html; charset=utf-8');
        exit('页面已过期，请返回刷新后重试。');
    }
}

function flash_set(string $type, string $message, array $extra = []): void
{
    $_SESSION['flash'] = ['type' => $type, 'msg' => $message] + $extra;
}

function flash_get(): ?array
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($f) ? $f : null;
}

/**
 * 公开错误页（404 / 410）。放在 bootstrap 中，短链跳转路径无需加载后台/OAuth 代码。
 */
function render_public_error(int $status, string $badge, string $title, string $message): never
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    require APP_ROOT . '/inc/views/error.php';
    exit;
}
