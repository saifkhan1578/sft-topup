<?php
// Streams an admin-uploaded song with HTTP Range support (needed for seeking / mobile playback).
// No session, no database: only files that match the exact random name pattern are served.
$f = (string)($_GET['f'] ?? '');
if (!preg_match('/^[a-f0-9]{32}\.(mp3|m4a|aac|ogg|wav)$/', $f, $m)) { http_response_code(404); exit; }
$path = __DIR__ . '/uploads/music/' . $f;
if (!is_file($path)) { http_response_code(404); exit; }

$types = ['mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'aac' => 'audio/aac', 'ogg' => 'audio/ogg', 'wav' => 'audio/wav'];
$size = filesize($path);
$start = 0;
$end = $size - 1;

header('Content-Type: ' . $types[$m[1]]);
header('Accept-Ranges: bytes');
header('Cache-Control: public, max-age=86400');
header('X-Content-Type-Options: nosniff');

if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $r)) {
    if ($r[1] === '' && $r[2] !== '') {
        $start = max(0, $size - (int)$r[2]);
    } else {
        $start = (int)$r[1];
        if ($r[2] !== '') $end = min((int)$r[2], $size - 1);
    }
    if ($start > $end || $start >= $size) {
        http_response_code(416);
        header('Content-Range: bytes */' . $size);
        exit;
    }
    http_response_code(206);
    header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
}
header('Content-Length: ' . ($end - $start + 1));

if (function_exists('ob_get_level')) { while (ob_get_level() > 0) ob_end_clean(); }
$fh = fopen($path, 'rb');
fseek($fh, $start);
$left = $end - $start + 1;
while ($left > 0 && !feof($fh)) {
    $chunk = fread($fh, min(65536, $left));
    if ($chunk === false || $chunk === '') break;
    echo $chunk;
    $left -= strlen($chunk);
    if (connection_aborted()) break;
}
fclose($fh);
