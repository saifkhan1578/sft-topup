<?php
// Image proxy for approved public game/logo images (bypasses hotlink/referrer blocks).
// Speed fixes: long browser cache + ETag/304, stale-cache fallback when the host is
// slow/down, short timeouts, failures are never cached as a blank image.
$url = (string)($_GET['url'] ?? '');
$parts = parse_url($url);
$host = strtolower((string)($parts['host'] ?? ''));
$scheme = strtolower((string)($parts['scheme'] ?? ''));
require_once __DIR__ . '/includes/image_fetch.php';
if ($url === '' || strlen($url) > 500 || $scheme !== 'https' || isset($parts['user']) || isset($parts['port'])
    || !sft_host_is_public($host)) {
    http_response_code(400);
    exit('Invalid image URL');
}

$cache_dir = __DIR__ . '/uploads/cache';
if (!is_dir($cache_dir)) { @mkdir($cache_dir, 0755, true); }
$cache_file = $cache_dir . '/' . md5($url);
$FRESH = 7 * 86400;   // treat cache as fresh for 7 days
$OKMIMES = ['image/jpeg','image/png','image/webp','image/gif'];

function sft_send_cached(string $file, array $okmimes, int $maxAge): bool {
    if (!is_file($file) || filesize($file) < 50) return false;
    $mime = function_exists('mime_content_type') ? @mime_content_type($file) : (function_exists('finfo_open') ? (function ($f) { $i = finfo_open(FILEINFO_MIME_TYPE); $m = $i ? finfo_file($i, $f) : false; if ($i) finfo_close($i); return $m; })($file) : false);
    if (!$mime || !in_array($mime, $okmimes, true)) return false;
    $mtime = (int)filemtime($file);
    $etag = '"' . md5($file . $mtime . filesize($file)) . '"';
    header('Content-Type: ' . $mime);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=' . $maxAge . ', stale-while-revalidate=86400');
    header('ETag: ' . $etag);
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); return true; }
    header('Content-Length: ' . filesize($file));
    readfile($file);
    return true;
}

// 1) Fresh cache -> serve immediately (no call to provider at all)
if (is_file($cache_file) && (time() - filemtime($cache_file)) < $FRESH) {
    if (sft_send_cached($cache_file, $OKMIMES, 604800)) exit;
}

// 2) Fetch the remote image (follows redirects, validates each hop, checks bytes)
$fetched = sft_fetch_remote_image($url);
if ($fetched['ok']) {
    $tmp = $cache_file . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $fetched['body']) !== false) { @rename($tmp, $cache_file); } else { @unlink($tmp); }
    header('Content-Type: ' . $fetched['mime']);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=604800, stale-while-revalidate=86400');
    header('Content-Length: ' . strlen($fetched['body']));
    echo $fetched['body'];
    exit;
}
error_log('image-proxy failed for ' . $url . ' -> ' . $fetched['error'] . ' (HTTP ' . $fetched['http'] . ')');

// If fetching fails, serve an OLD cached copy if we have one (better than blank)
if (sft_send_cached($cache_file, $OKMIMES, 3600)) exit;

// 4) Nothing available: tiny placeholder, NOT cached so it retries next visit
http_response_code(404);
header('Content-Type: image/png');
header('Cache-Control: no-store');
echo base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
exit;
