<?php
// Dynamic web-app manifest: the app icon and name follow Admin settings.
// Anything config.php prints (warnings, a die() message) must never end up
// inside the JSON, otherwise the browser rejects the manifest.
ob_start();
$name = 'SFT TOPUP';
$ver = '1';
try {
    require __DIR__ . '/config.php';
    $name = get_setting('site_name', 'SFT TOPUP') ?: 'SFT TOPUP';
    $ver = pwa_icon_version();
} catch (Throwable $e) {
    // Database problem: still serve a valid manifest with the default icons.
}
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

$icon = function (string $size, string $px, string $purpose) use ($ver) {
    return ['src' => 'pwa-icon.php?s=' . $size . '&v=' . $ver, 'sizes' => $px, 'type' => 'image/png', 'purpose' => $purpose];
};

$manifest = [
    'id' => './index.php',
    'name' => $name,
    'short_name' => function_exists('mb_substr') ? mb_substr($name, 0, 12) : substr($name, 0, 12),
    'description' => 'Fast and secure game diamond top-up service.',
    'start_url' => './index.php',
    'scope' => './',
    'display' => 'standalone',
    'background_color' => '#050814',
    'theme_color' => '#5648c8',
    'orientation' => 'portrait',
    'lang' => 'en',
    'dir' => 'ltr',
    'categories' => ['shopping', 'games'],
    'prefer_related_applications' => false,
    'icons' => [
        $icon('192', '192x192', 'any'),
        $icon('512', '512x512', 'any'),
        $icon('maskable', '512x512', 'maskable'),
    ],
    'shortcuts' => [
        ['name' => 'Add Money', 'url' => './add-money.php', 'icons' => [$icon('192', '192x192', 'any')]],
        ['name' => 'My Orders', 'url' => './history.php', 'icons' => [$icon('192', '192x192', 'any')]],
    ],
];

while (ob_get_level() > 0) ob_end_clean();
header_remove('Cache-Control');
header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: no-cache');
header_remove('Pragma');
header_remove('Expires');
echo json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
