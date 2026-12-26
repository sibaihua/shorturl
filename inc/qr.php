<?php
declare(strict_types=1);

if (!defined('APP')) {
    http_response_code(403);
    exit;
}

/* ============================================================
 * 短链二维码
 * 编码：inc/qrlib/phpqrcode.php（纯 PHP，已适配 PHP 8.4）
 * 渲染：本文件自行输出 SVG / PNG（GD），保证硬边缘、无模糊
 * ============================================================ */

require_once __DIR__ . '/qrlib/phpqrcode.php';

const QR_DEFAULT_SIZE   = 512;
const QR_MIN_SIZE       = 64;
const QR_MAX_SIZE       = 2048;
const QR_DEFAULT_MARGIN = 4;
const QR_MAX_MARGIN     = 10;
const QR_ECC_LEVEL      = QR_ECLEVEL_M;
const QR_CACHE_SECONDS  = 3600;

/**
 * 取得二维码模块矩阵（不含静区）。
 *
 * @return array<int, string> 每行一个由 '0'/'1' 组成的字符串
 */
function qr_matrix(string $text): array
{
    if ($text === '') {
        throw new RuntimeException('二维码内容不能为空');
    }
    $enc = QRencode::factory(QR_ECC_LEVEL, 1, 0);
    $frame = $enc->encode($text);
    if (!is_array($frame) || !$frame || !isset($frame[0][0])) {
        throw new RuntimeException('二维码生成失败');
    }
    return $frame;
}

/**
 * 渲染为 SVG 字符串。$size 为输出边长（像素），$margin 为静区宽度（模块数）。
 */
function qr_svg(string $text, int $size = QR_DEFAULT_SIZE, int $margin = QR_DEFAULT_MARGIN): string
{
    $rows  = qr_matrix($text);
    $n     = count($rows);
    $total = $n + 2 * $margin;

    /* 每行把连续的深色模块合并成一条路径，SVG 体积更小 */
    $d = '';
    for ($y = 0; $y < $n; $y++) {
        $row = $rows[$y];
        $x = 0;
        while ($x < $n) {
            if ($row[$x] === '1') {
                $start = $x;
                while ($x < $n && $row[$x] === '1') {
                    $x++;
                }
                $w = $x - $start;
                $d .= 'M' . ($start + $margin) . ' ' . ($y + $margin) . 'h' . $w . 'v1h-' . $w . 'z';
            } else {
                $x++;
            }
        }
    }

    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $total . ' ' . $total . '"'
        . ' width="' . $size . '" height="' . $size . '" shape-rendering="crispEdges" role="img" aria-label="QR Code">'
        . '<rect width="' . $total . '" height="' . $total . '" fill="#ffffff"/>'
        . '<path d="' . $d . '" fill="#000000"/>'
        . '</svg>';
}

/**
 * 渲染为 PNG 二进制数据（黑白、硬边缘，不缩放插值）。
 */
function qr_png(string $text, int $size = QR_DEFAULT_SIZE, int $margin = QR_DEFAULT_MARGIN): string
{
    $rows  = qr_matrix($text);
    $n     = count($rows);
    $total = $n + 2 * $margin;

    $img = imagecreatetruecolor($size, $size);
    if ($img === false) {
        throw new RuntimeException('GD 初始化失败');
    }
    $white = imagecolorallocate($img, 255, 255, 255);
    $black = imagecolorallocate($img, 0, 0, 0);
    if ($white === false || $black === false) {
        imagedestroy($img);
        throw new RuntimeException('GD 分配颜色失败');
    }
    imagefilledrectangle($img, 0, 0, $size - 1, $size - 1, $white);

    /* 模块边界按整数像素取整：模块宽度最多相差 1px，但边缘始终锐利 */
    for ($y = 0; $y < $n; $y++) {
        $row = $rows[$y];
        $y0 = intdiv(($y + $margin) * $size, $total);
        $y1 = intdiv(($y + $margin + 1) * $size, $total) - 1;
        if ($y1 < $y0) {
            continue;
        }
        $x = 0;
        while ($x < $n) {
            if ($row[$x] === '1') {
                $start = $x;
                while ($x < $n && $row[$x] === '1') {
                    $x++;
                }
                $x0 = intdiv(($start + $margin) * $size, $total);
                $x1 = intdiv(($x + $margin) * $size, $total) - 1;
                if ($x1 >= $x0) {
                    imagefilledrectangle($img, $x0, $y0, $x1, $y1, $black);
                }
            } else {
                $x++;
            }
        }
    }

    ob_start();
    imagepng($img, null, 9);
    $data = (string)ob_get_clean();
    imagedestroy($img);
    if ($data === '') {
        throw new RuntimeException('PNG 输出失败');
    }
    return $data;
}

/**
 * 解析二维码请求参数：format（png|svg）、size（64–2048）、margin（0–10）、download。
 *
 * @param ?string $forcedFormat 路由后缀指定的格式（/qr/{code}.svg）；为 null 时读取 ?format=
 * @return array{format: string, size: int, margin: int, download: bool}
 * @throws AppError 参数非法
 */
function qr_request_options(?string $forcedFormat = null): array
{
    $format = $forcedFormat !== null
        ? strtolower($forcedFormat)
        : strtolower(trim((string)($_GET['format'] ?? 'png')));
    if (!in_array($format, ['png', 'svg'], true)) {
        throw new AppError('invalid_format', 'format 仅支持 png 或 svg', 422);
    }

    $size = QR_DEFAULT_SIZE;
    if (isset($_GET['size']) && $_GET['size'] !== '') {
        $raw = (string)$_GET['size'];
        if (!preg_match('/^\d{1,5}$/', $raw) || (int)$raw < QR_MIN_SIZE || (int)$raw > QR_MAX_SIZE) {
            throw new AppError('invalid_size', 'size 必须是 ' . QR_MIN_SIZE . '–' . QR_MAX_SIZE . ' 之间的整数', 422);
        }
        $size = (int)$raw;
    }

    $margin = QR_DEFAULT_MARGIN;
    if (isset($_GET['margin']) && $_GET['margin'] !== '') {
        $raw = (string)$_GET['margin'];
        if (!preg_match('/^\d{1,2}$/', $raw) || (int)$raw > QR_MAX_MARGIN) {
            throw new AppError('invalid_margin', 'margin 必须是 0–' . QR_MAX_MARGIN . ' 之间的整数', 422);
        }
        $margin = (int)$raw;
    }

    $dl = strtolower((string)($_GET['download'] ?? ''));
    $download = in_array($dl, ['1', 'true', 'yes', 'on'], true);

    return ['format' => $format, 'size' => $size, 'margin' => $margin, 'download' => $download];
}

function qr_filename(string $code, string $format): string
{
    $safe = preg_replace('/[^A-Za-z0-9_-]/', '', $code) ?: 'shorturl';
    return $safe . '-qr.' . ($format === 'svg' ? 'svg' : 'png');
}

/**
 * 输出二维码图片响应并结束请求。
 *
 * @param array{format: string, size: int, margin: int, download: bool} $opts
 */
function qr_send(string $code, string $text, array $opts, bool $cacheable = false, bool $headOnly = false): never
{
    $isSvg = $opts['format'] === 'svg';
    $body  = $isSvg
        ? qr_svg($text, $opts['size'], $opts['margin'])
        : qr_png($text, $opts['size'], $opts['margin']);

    $etag = '"' . substr(hash('sha256', $text . '|' . $opts['format'] . '|' . $opts['size'] . '|' . $opts['margin']), 0, 24) . '"';
    $useCache = $cacheable && !$opts['download'];

    header('Content-Type: ' . ($isSvg ? 'image/svg+xml' : 'image/png'));
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex');
    header('Referrer-Policy: no-referrer');

    if ($opts['download']) {
        header('Cache-Control: private, no-store, max-age=0');
        header('Content-Disposition: attachment; filename="' . qr_filename($code, $opts['format']) . '"');
    } elseif ($useCache) {
        header('Cache-Control: public, max-age=' . QR_CACHE_SECONDS);
        header('ETag: ' . $etag);
        $ifNoneMatch = trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
        if ($ifNoneMatch !== '' && $ifNoneMatch === $etag) {
            http_response_code(304);
            exit;
        }
    } else {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    }

    header('Content-Length: ' . strlen($body));
    if (!$headOnly) {
        echo $body;
    }
    exit;
}

/**
 * 公开二维码路由：GET /qr/{code}.png、GET /qr/{code}.svg、GET /qr/{code}
 * 谁都可访问（短网址本身即公开信息），不要求登录，也不计入 API 限流。
 */
function qr_handle_public(string $method, string $code, string $ext): never
{
    if ($method !== 'GET' && $method !== 'HEAD') {
        http_response_code(405);
        header('Allow: GET, HEAD');
        exit('Method Not Allowed');
    }

    $link = fetch_link($code);
    if ($link === null) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        exit('短链不存在');
    }

    try {
        $opts = qr_request_options($ext !== '' ? $ext : null);
    } catch (AppError $e) {
        http_response_code($e->status);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        exit($e->getMessage());
    }

    qr_send($code, short_url_for($code), $opts, true, $method === 'HEAD');
}
