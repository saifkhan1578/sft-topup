<?php
// Serves the PWA / app icon. Uses the icon the admin uploaded (Admin -> App Icon),
// or the built-in SFT TOPUP logo when none has been uploaded.
// Kept independent of the session so it is fast and cache friendly.
$size = (string)($_GET['s'] ?? '192');
if (!in_array($size, ['48', '180', '192', '512', 'maskable'], true)) $size = '192';

$files = [
    '48' => 'pwa-48.png', '180' => 'pwa-180.png', '192' => 'pwa-192.png',
    '512' => 'pwa-512.png', 'maskable' => 'pwa-512-maskable.png',
];
$defaults = [
    '48' => 'assets/favicon-48.png', '180' => 'assets/apple-touch-icon.png', '192' => 'assets/icon-192.png',
    '512' => 'assets/icon-512.png', 'maskable' => 'assets/icon-maskable-512.png',
];

$path = __DIR__ . '/uploads/site/' . $files[$size];
if (!is_file($path)) $path = __DIR__ . '/' . $defaults[$size];
if (!is_file($path)) { http_response_code(404); exit; }

header('Content-Type: image/png');
header('Content-Length: ' . filesize($path));
header('Cache-Control: public, max-age=604800');
header('X-Content-Type-Options: nosniff');
readfile($path);
