<?php
// =====================================================================
//  SFT TOPUP — extra features
//   1. PWA app icon (admin-changeable)
//   2. Background music library (admin add / delete songs)
//   3. Tutorial video helpers (YouTube / Facebook / TikTok)
//  Loaded from config.php. Everything here is self-installing: tables are
//  created automatically the first time the site runs.
// =====================================================================

// ------------------------------------------------------------------
// Schema
// ------------------------------------------------------------------
function features_schema_ready(): void {
    static $done = false;
    if ($done) return;
    if (is_file(rtrim(sys_get_temp_dir(), '/\\') . '/sft_schema_ready_' . md5(dirname(__DIR__)) . '.flag')) return;
    $done = true;
    try {
        $pdo = db();
        $pdo->exec("CREATE TABLE IF NOT EXISTS music_tracks (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(150) NOT NULL,
            file_path VARCHAR(500) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            status TINYINT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // One-time: move the 3 songs that shipped with the site into the
        // database, so the admin can delete or reorder them like any other.
        $seeded = $pdo->prepare("SELECT value FROM settings WHERE setting_key='music_seeded'");
        $seeded->execute();
        if ($seeded->fetchColumn() === false) {
            $defaults = [
                ['Mann Mera — Slowed + Reverb', 'assets/background-music.mp3', 1],
                ['Tujhe Pyaar Kiya — Slowed + Reverb', 'assets/background-music-2.mp3', 2],
                ['Main Hi To Tere Dil Mein Hoon — Slowed + Reverb', 'assets/background-music-3.mp3', 3],
            ];
            $count = (int)$pdo->query("SELECT COUNT(*) FROM music_tracks")->fetchColumn();
            if ($count === 0) {
                $ins = $pdo->prepare("INSERT INTO music_tracks (title, file_path, sort_order, status) VALUES (?,?,?,1)");
                foreach ($defaults as $d) $ins->execute($d);
            }
            $pdo->prepare("INSERT INTO settings (setting_key, value) VALUES ('music_seeded','1') ON DUPLICATE KEY UPDATE value='1'")->execute();
        }
    } catch (Throwable $e) {
        error_log('SFT features schema: ' . $e->getMessage());
    }
}

// ------------------------------------------------------------------
// 1) PWA ICON
// ------------------------------------------------------------------
// Sizes generated from the icon the admin uploads.
function pwa_icon_files(): array {
    return [
        '48'       => 'pwa-48.png',
        '180'      => 'pwa-180.png',
        '192'      => 'pwa-192.png',
        '512'      => 'pwa-512.png',
        'maskable' => 'pwa-512-maskable.png',
    ];
}

function pwa_icon_defaults(): array {
    return [
        '48'       => 'assets/favicon-48.png',
        '180'      => 'assets/apple-touch-icon.png',
        '192'      => 'assets/icon-192.png',
        '512'      => 'assets/icon-512.png',
        'maskable' => 'assets/icon-maskable-512.png',
    ];
}

function pwa_icon_version(): string {
    try { return preg_replace('/[^0-9a-z]/i', '', get_setting('pwa_icon_ver', '1')) ?: '1'; }
    catch (Throwable $e) { return '1'; }
}

function pwa_icon_is_custom(): bool {
    return is_file(__DIR__ . '/../uploads/site/' . pwa_icon_files()['512']);
}

// URL of an icon size (served through pwa-icon.php so it always works and can be cache-busted).
function pwa_icon_url(string $size = '192'): string {
    return 'pwa-icon.php?s=' . rawurlencode($size) . '&v=' . pwa_icon_version();
}

// Resolves the file that pwa-icon.php should serve: custom upload, else built-in default.
function pwa_icon_resolve_path(string $size): ?string {
    $files = pwa_icon_files();
    $defaults = pwa_icon_defaults();
    if (!isset($files[$size])) return null;
    $custom = __DIR__ . '/../uploads/site/' . $files[$size];
    if (is_file($custom)) return $custom;
    $fallback = __DIR__ . '/../' . $defaults[$size];
    return is_file($fallback) ? $fallback : null;
}

// Decode any uploaded image (jpg/png/webp/gif) into a GD image.
function pwa_load_gd_image(string $path, string $mime) {
    if (!function_exists('imagecreatetruecolor')) return false;
    switch ($mime) {
        case 'image/jpeg': return function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($path) : false;
        case 'image/png':  return function_exists('imagecreatefrompng')  ? @imagecreatefrompng($path)  : false;
        case 'image/webp': return function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false;
        case 'image/gif':  return function_exists('imagecreatefromgif')  ? @imagecreatefromgif($path)  : false;
    }
    return false;
}

// Centre-crops the source to a square and resizes it to $size x $size (keeps transparency).
function pwa_square_resize($src, int $size) {
    $w = imagesx($src); $h = imagesy($src);
    $side = min($w, $h);
    $sx = (int)floor(($w - $side) / 2);
    $sy = (int)floor(($h - $side) / 2);
    $dst = imagecreatetruecolor($size, $size);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    $clear = imagecolorallocatealpha($dst, 0, 0, 0, 127);
    imagefill($dst, 0, 0, $clear);
    imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $size, $size, $side, $side);
    return $dst;
}

// Builds the "maskable" icon: the logo shrunk to ~70% on an opaque background
// so Android's circle / squircle masks never cut off the artwork.
function pwa_build_maskable($src, int $size = 512) {
    $sq = pwa_square_resize($src, 96);
    // Background colour = average of the 4 edge midpoints of the logo.
    $pts = [[48, 1], [48, 94], [1, 48], [94, 48]];
    $r = $g = $b = 0;
    foreach ($pts as [$x, $y]) {
        $c = imagecolorat($sq, $x, $y);
        $a = ($c >> 24) & 0x7F;
        if ($a > 100) { $r += 8; $g += 8; $b += 20; continue; } // transparent edge -> dark navy
        $r += ($c >> 16) & 0xFF; $g += ($c >> 8) & 0xFF; $b += $c & 0xFF;
    }
    imagedestroy($sq);
    $r = (int)round($r / 4); $g = (int)round($g / 4); $b = (int)round($b / 4);

    $canvas = imagecreatetruecolor($size, $size);
    $bg = imagecolorallocate($canvas, $r, $g, $b);
    imagefill($canvas, 0, 0, $bg);
    $inner = (int)round($size * 0.70);
    $logo = pwa_square_resize($src, $inner);
    imagealphablending($canvas, true);
    $off = (int)floor(($size - $inner) / 2);
    imagecopy($canvas, $logo, $off, $off, 0, 0, $inner, $inner);
    imagedestroy($logo);
    return $canvas;
}

// Takes an uploaded image file and writes all PWA icon sizes into uploads/site/.
// Returns [true, ''] on success or [false, 'reason'].
function pwa_generate_icons(string $tmp_path, string $mime): array {
    if (!function_exists('imagecreatetruecolor')) return [false, 'This server has no GD image library, so icons cannot be generated.'];
    $src = pwa_load_gd_image($tmp_path, $mime);
    if (!$src) return [false, 'Could not read that image. Use a real PNG, JPG or WEBP file.'];
    if (imagesx($src) < 192 || imagesy($src) < 192) { imagedestroy($src); return [false, 'Image is too small. Use at least 512×512 pixels (192×192 minimum).']; }

    $dir = __DIR__ . '/../uploads/site';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) { imagedestroy($src); return [false, 'uploads/site folder is missing and could not be created.']; }
    if (!is_writable($dir)) { imagedestroy($src); return [false, 'uploads/site folder is not writable (set permission 755 or 775).']; }

    $files = pwa_icon_files();
    $ok = true;
    foreach (['48', '180', '192', '512'] as $key) {
        $img = pwa_square_resize($src, (int)$key);
        $ok = @imagepng($img, $dir . '/' . $files[$key], 8) && $ok;
        imagedestroy($img);
    }
    $mask = pwa_build_maskable($src, 512);
    $ok = @imagepng($mask, $dir . '/' . $files['maskable'], 8) && $ok;
    imagedestroy($mask);
    imagedestroy($src);
    if (!$ok) return [false, 'Icons could not be written to uploads/site.'];

    foreach ($files as $f) @chmod($dir . '/' . $f, 0644);
    db()->prepare("INSERT INTO settings (setting_key, value) VALUES ('pwa_icon_ver', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)")
        ->execute([(string)time()]);
    return [true, ''];
}

function pwa_reset_icons(): void {
    $dir = __DIR__ . '/../uploads/site/';
    foreach (pwa_icon_files() as $f) { if (is_file($dir . $f)) @unlink($dir . $f); }
    db()->prepare("INSERT INTO settings (setting_key, value) VALUES ('pwa_icon_ver', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)")
        ->execute([(string)time()]);
}

// ------------------------------------------------------------------
// 2) MUSIC LIBRARY
// ------------------------------------------------------------------
function music_allowed_exts(): array {
    return ['mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'aac' => 'audio/aac', 'ogg' => 'audio/ogg', 'wav' => 'audio/wav'];
}

// Browser-usable URL for a stored track path.
function music_track_url(string $path): string {
    if (preg_match('#^https?://#i', $path)) return $path;
    if (preg_match('#^uploads/music/([a-f0-9]{32}\.(?:mp3|m4a|aac|ogg|wav))$#', $path, $m)) {
        return 'music-file.php?f=' . $m[1];
    }
    return $path; // built-in assets/… file
}

function music_active_tracks(): array {
    try {
        $rows = db()->query("SELECT id, title, file_path FROM music_tracks WHERE status=1 ORDER BY sort_order ASC, id ASC")->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
    $out = [];
    foreach ($rows as $r) {
        $out[] = ['id' => (int)$r['id'], 'title' => (string)$r['title'], 'url' => music_track_url((string)$r['file_path'])];
    }
    return $out;
}

// Quick signature check so only real audio files are stored (never a disguised script).
function music_sniff_ok(string $path, string $ext): bool {
    $fh = @fopen($path, 'rb');
    if (!$fh) return false;
    $head = (string)fread($fh, 16);
    fclose($fh);
    if (strlen($head) < 4) return false;
    switch ($ext) {
        case 'mp3':
            return substr($head, 0, 3) === 'ID3' || (ord($head[0]) === 0xFF && (ord($head[1]) & 0xE0) === 0xE0);
        case 'aac':
            return (ord($head[0]) === 0xFF && (ord($head[1]) & 0xF0) === 0xF0) || substr($head, 0, 4) === 'ADIF';
        case 'm4a':
            return substr($head, 4, 4) === 'ftyp';
        case 'ogg':
            return substr($head, 0, 4) === 'OggS';
        case 'wav':
            return substr($head, 0, 4) === 'RIFF' && substr($head, 8, 4) === 'WAVE';
    }
    return false;
}

// Handles <input type=file name=$field>. Returns [path|null, error|''].
function music_upload(string $field): array {
    if (empty($_FILES[$field]) || (int)($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [null, ''];
    $f = $_FILES[$field];
    $err = (int)$f['error'];
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) return [null, 'File is bigger than your hosting upload limit. Use a smaller file, or paste a direct song link instead.'];
    if ($err !== UPLOAD_ERR_OK) return [null, 'Upload failed (error code ' . $err . ').'];
    if (!is_uploaded_file($f['tmp_name'])) return [null, 'Upload failed.'];
    if ((int)$f['size'] <= 0 || (int)$f['size'] > 25 * 1024 * 1024) return [null, 'Song must be under 25 MB.'];

    $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
    if (!isset(music_allowed_exts()[$ext])) return [null, 'Allowed formats: MP3, M4A, AAC, OGG, WAV.'];
    if (!music_sniff_ok($f['tmp_name'], $ext)) return [null, 'That file is not a valid ' . strtoupper($ext) . ' audio file.'];

    $dir = __DIR__ . '/../uploads/music';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) return [null, 'uploads/music folder could not be created.'];
    if (!is_writable($dir)) return [null, 'uploads/music folder is not writable (set permission 755 or 775).'];
    // Make sure the folder can never execute scripts.
    $ht = $dir . '/.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "Options -Indexes\n<FilesMatch \"\\.(php|php[0-9]|phtml|phar|sh|pl|cgi|py|jsp|asp|aspx)$\">\n    Require all denied\n</FilesMatch>\n<IfModule mod_php.c>\n    php_flag engine off\n</IfModule>\n");
    }
    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!@move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) return [null, 'Could not save the file.'];
    @chmod($dir . '/' . $name, 0644);
    return ['uploads/music/' . $name, ''];
}

function music_delete_file(?string $path): void {
    if ($path && preg_match('#^uploads/music/[a-f0-9]{32}\.(?:mp3|m4a|aac|ogg|wav)$#', $path)) {
        $full = __DIR__ . '/../' . $path;
        if (is_file($full)) @unlink($full);
    }
}

// ------------------------------------------------------------------
// 3) TUTORIAL VIDEO HELPERS
// ------------------------------------------------------------------
function tutorial_video_platform(string $url): string {
    $u = strtolower($url);
    if (preg_match('~youtu\.be/|youtube\.com/|youtube-nocookie\.com/~', $u)) return 'youtube';
    if (preg_match('~facebook\.com|fb\.watch|fb\.com~', $u)) return 'facebook';
    if (preg_match('~tiktok\.com~', $u)) return 'tiktok';
    if (preg_match('~\.(mp4|webm|ogv|m4v)(\?|$)~', $u)) return 'file';
    return 'other';
}

function tutorial_platform_meta(string $platform): array {
    $map = [
        'youtube'  => ['label' => 'YouTube',  'icon' => 'fab fa-youtube',  'color' => '#ff0033'],
        'facebook' => ['label' => 'Facebook', 'icon' => 'fab fa-facebook', 'color' => '#1877f2'],
        'tiktok'   => ['label' => 'TikTok',   'icon' => 'fab fa-tiktok',   'color' => '#111827'],
        'file'     => ['label' => 'Video',    'icon' => 'fas fa-film',     'color' => '#059669'],
        'other'    => ['label' => 'Video',    'icon' => 'fas fa-circle-play', 'color' => '#059669'],
    ];
    return $map[$platform] ?? $map['other'];
}

// TikTok share links (vm.tiktok.com/xxxx, tiktok.com/t/xxxx) hide the video id.
// Follow the redirect once when the admin saves, and store the full link.
function tutorial_resolve_short_url(string $url): string {
    if (!preg_match('~^https?://(?:(?:vm|vt)\.tiktok\.com/|(?:www\.)?tiktok\.com/t/)~i', $url)) return $url;
    if (preg_match('~tiktok\.com/@[^/]+/video/\d+~i', $url)) return $url;
    if (!function_exists('curl_init')) return $url;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_NOBODY => false,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Linux; Android 13) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120 Mobile Safari/537.36',
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
    ]);
    @curl_exec($ch);
    $final = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);
    if ($final !== '' && preg_match('~tiktok\.com/@[^/]+/video/\d+~i', $final)) {
        return preg_replace('~\?.*$~', '', $final);
    }
    return $url;
}

// Full embed HTML for a tutorial video.
function tutorial_embed_html(string $url): string {
    $url = trim($url);
    if ($url === '') return '';
    $platform = tutorial_video_platform($url);
    $meta = tutorial_platform_meta($platform);

    if ($platform === 'youtube' && preg_match('~(?:youtu\.be/|youtube\.com/(?:watch\?(?:[^#]*&)?v=|shorts/|embed/|live/|v/))([A-Za-z0-9_-]{11})~', $url, $m)) {
        $src = 'https://www.youtube.com/embed/' . $m[1] . '?rel=0&modestbranding=1&playsinline=1';
        return '<div class="tutorial-video-frame"><iframe src="' . e($src) . '" title="YouTube video" loading="lazy" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></div>';
    }

    if ($platform === 'facebook') {
        $src = 'https://www.facebook.com/plugins/video.php?height=314&href=' . rawurlencode($url) . '&show_text=false&t=0';
        return '<div class="tutorial-video-frame"><iframe src="' . e($src) . '" title="Facebook video" loading="lazy" scrolling="no" allow="autoplay; clipboard-write; encrypted-media; picture-in-picture; web-share" allowfullscreen></iframe></div>';
    }

    if ($platform === 'tiktok' && preg_match('~/video/(\d{8,})~', $url, $m)) {
        $src = 'https://www.tiktok.com/embed/v2/' . $m[1];
        return '<div class="tutorial-video-tall"><iframe src="' . e($src) . '" title="TikTok video" loading="lazy" scrolling="no" allow="encrypted-media; fullscreen" allowfullscreen></iframe></div>';
    }

    if ($platform === 'file') {
        return '<div class="tutorial-video-frame"><video src="' . e($url) . '" controls playsinline preload="metadata"></video></div>';
    }

    // Anything else (or a TikTok share link that could not be resolved): a branded "Watch" button.
    return '<a href="' . e($url) . '" target="_blank" rel="noopener" class="tutorial-video-fallback" style="--pc:' . e($meta['color']) . ';"><i class="' . e($meta['icon']) . '"></i> Watch on ' . e($meta['label'] === 'Video' ? 'the web' : $meta['label']) . '</a>';
}

features_schema_ready();
