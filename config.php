<?php
declare(strict_types=1);

// Some shared hosts do not enable mbstring. Keep the UI functional there;
// full Unicode behavior is used automatically when mbstring is available.
if (!function_exists('mb_strtoupper')) { function mb_strtoupper($value, $encoding = null) { return strtoupper((string)$value); } }
if (!function_exists('mb_strtolower')) { function mb_strtolower($value, $encoding = null) { return strtolower((string)$value); } }
if (!function_exists('mb_substr')) { function mb_substr($value, $start, $length = null, $encoding = null) { return $length === null ? substr((string)$value, $start) : substr((string)$value, $start, $length); } }

// Core constants must be defined before any session/header code uses them.
define('SITE_NAME', 'SFT TOPUP');
define('SITE_URL', rtrim((string)(getenv('SITE_URL') ?: 'https://sft.kesug.com'), '/'));
define('MIN_DEPOSIT', 10);
define('ADMIN_DIR', 'sft_bhai_admin');

// Keep the PHP session across normal browser restarts and add a rotating,
// database-backed remember token as a fallback when the server session expires.
define('SESSION_LIFETIME_SECONDS', 60 * 60 * 24 * 30);
define('REMEMBER_COOKIE_NAME', 'sft_remember');
define('REMEMBER_LIFETIME_SECONDS', 60 * 60 * 24 * 30);
function sft_request_is_https(): bool {
    $forwarded = strtolower(trim((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
    return (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') || $forwarded === 'https';
}
$secure_cookie = array_key_exists('HTTP_HOST', $_SERVER) ? sft_request_is_https() : (stripos(SITE_URL, 'https://') === 0);
ini_set('session.use_strict_mode', '1');
ini_set('session.gc_maxlifetime', (string)SESSION_LIFETIME_SECONDS);
session_set_cookie_params([
    'lifetime' => SESSION_LIFETIME_SECONDS,
    'path' => '/',
    'secure' => $secure_cookie,
    'httponly' => true,
    'samesite' => 'Lax',
]);
date_default_timezone_set('Asia/Dhaka');
// Session is started further down, after db() exists: sessions live in the
// database (see SftDbSessionHandler), not in container files that Render
// wipes on every deploy/restart/sleep-wake -- that wipe was logging
// everyone (user + admin) out again and again.

// Authentication-sensitive pages must not be served from a stale browser/PWA
// cache after login or logout. Static assets remain cacheable by the worker.
if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    if ($secure_cookie) header('Strict-Transport-Security: max-age=31536000');
    header_remove('X-Powered-By');
    if (strpos($_SERVER['SCRIPT_NAME'] ?? '', '/' . ADMIN_DIR . '/') !== false) {
        header('X-Robots-Tag: noindex, nofollow');
    }
}

// ==================== SECRETS (kept OUT of this file) ====================
// Render/TiDB: DB credentials from environment variables (never commit real values)
foreach (['DB_HOST','DB_NAME','DB_USER','DB_PASS'] as $__k) {
    if (!defined($__k) && getenv($__k)) define($__k, getenv($__k));
}
// All passwords / API keys live only in config.secrets.php (blocked from the web by .htaccess).
// Do not write any password or key in this file.
// The secrets file is normally  config.secrets.php  next to this file. Browsers/FTP clients sometimes
// rename a re-downloaded copy ("config.secrets (1).php", "config.secrets-1.php") or it ends up one
// folder up, so look in those places too instead of failing with a blank "not configured" page.
(function () {
    $dirs = [__DIR__, dirname(__DIR__)];
    $candidates = [];
    foreach ($dirs as $d) {
        $candidates[] = $d . '/config.secrets.php';
        foreach ((array)@glob($d . '/config.secrets*.php') as $g) { if (is_string($g)) $candidates[] = $g; }
    }
    foreach (array_unique($candidates) as $f) {
        if (defined('DB_HOST') && defined('DB_NAME') && defined('DB_USER') && defined('DB_PASS')) return;
        if (is_file($f) && is_readable($f)) { require_once $f; }
    }
})();
if (!defined('DB_HOST') || !defined('DB_NAME') || !defined('DB_USER') || !defined('DB_PASS')) {
    http_response_code(500);
    $secrets = __DIR__ . '/config.secrets.php';
    $why = !file_exists($secrets)
        ? 'config.secrets.php was NOT FOUND next to config.php.'
        : (!is_readable($secrets) ? 'config.secrets.php exists but is NOT READABLE (set its file permission to 644).'
            : 'config.secrets.php was found but DB_HOST / DB_NAME / DB_USER / DB_PASS are not defined inside it.');
    $near = array_map('basename', (array)@glob(__DIR__ . '/config*'));
    exit('Server not configured: set DB_HOST, DB_NAME, DB_USER and DB_PASS in config.secrets.php' . "\n\n" . $why . "\nFolder: " . __DIR__ . "\nconfig files seen here: " . ($near ? implode(', ', $near) : '(none)'));
}

// SITE_NAME, SITE_URL, MIN_DEPOSIT and ADMIN_DIR are defined above
// before session/header initialization to avoid PHP 8+ undefined-constant errors.

// ==================== ZINUPAY CONFIG ====================
// Per your ZinuPay account: no separate API Key — your Brand Key itself
// serves as the API key, sent alongside the Device Key. Paste both below.
// ZinuPay's create-payment API takes a plain BDT amount only (no currency
// field), so every gateway charge below is sent in BDT.
defined('ZINU_BRAND_KEY')  || define('ZINU_BRAND_KEY',  getenv('ZINU_BRAND_KEY')  ?: '');
defined('ZINU_DEVICE_KEY') || define('ZINU_DEVICE_KEY', getenv('ZINU_DEVICE_KEY') ?: '');
define('ZINU_CREATE_URL', 'https://pay.zinupay.com/api/payment/create');
define('ZINU_VERIFY_URL', 'https://pay.zinupay.com/api/payment/verify');

// ==================== SECUREPAY BD CONFIG (new gateway) ====================
// Docs: https://securepaybd.xyz/developers/docs
// Only ONE key is needed: the API key of your SecurePay "Website" (dashboard ->
// Websites / Brands -> API Key). Put it in config.secrets.php as SECUREPAY_API_KEY.
// Which gateway is used is chosen in Admin > Settings > Payment Gateway.
defined('SECUREPAY_API_KEY') || define('SECUREPAY_API_KEY', getenv('SECUREPAY_API_KEY') ?: '');
define('SECUREPAY_CREATE_URL', 'https://pay.securepaybd.xyz/api/create');
define('SECUREPAY_VERIFY_URL', 'https://pay.securepaybd.xyz/api/verify');

// ==================== OMNIPAY GATEWAY (your own gateway) ====================
// OmniPay = your own multi-merchant payment gateway (Laravel).
// API docs: POST /api/v1/payment (X-API-KEY header) creates an invoice and
// returns a payment_link; GET /api/v1/invoices/{invoice_id} verifies it.
// The API key is your OmniPay STORE's API key (dashboard -> Stores -> API key).
// Put it in config.secrets.php as OMNIPAY_API_KEY, or paste it in
// Admin > Settings > Payment Gateway. Base URL defaults to your Render deploy
// but can be overridden if you move the gateway.
defined('OMNIPAY_API_KEY') || define('OMNIPAY_API_KEY', getenv('OMNIPAY_API_KEY') ?: '');
defined('OMNIPAY_BASE_URL') || define('OMNIPAY_BASE_URL', getenv('OMNIPAY_BASE_URL') ?: 'https://sftpay.onrender.com');
// The old gateway host omnipay-v00g.onrender.com is dead (404). If an older
// config.secrets.php still points there, route to the live gateway instead,
// so payments keep working even without touching the secrets file.
$sftpay_base = rtrim((string)OMNIPAY_BASE_URL, '/');
if (stripos($sftpay_base, 'omnipay-v00g.onrender.com') !== false) {
    $sftpay_base = 'https://sftpay.onrender.com';
}
define('OMNIPAY_CREATE_URL', $sftpay_base . '/api/v1/payment');
define('OMNIPAY_VERIFY_URL', $sftpay_base . '/api/v1/invoices');
unset($sftpay_base);


// ==================== FREE UNIPIN PROVIDER CONFIG (second provider) ====================
// API key goes in config.secrets.php:  define('FREEUNIPIN_API_KEY', 'rsk_...');
defined('FREEUNIPIN_API_KEY')  || define('FREEUNIPIN_API_KEY',  getenv('FREEUNIPIN_API_KEY') ?: '');
defined('FREEUNIPIN_BASE_URL') || define('FREEUNIPIN_BASE_URL', 'https://freeunipin.com');
// Bay2Game (replaces provider). API key goes in config.secrets.php:  define('BAY2GAME_API_KEY', '...');
defined('BAY2GAME_API_KEY')  || define('BAY2GAME_API_KEY',  getenv('BAY2GAME_API_KEY') ?: '');
defined('BAY2GAME_BASE_URL') || define('BAY2GAME_BASE_URL', 'https://api.bay2game.xyz/api');
// ZBR X LIKE (Free Fire Likes provider). API key goes in config.secrets.php: define('ZBRLIKE_API_KEY', '...');
defined('ZBRLIKE_API_KEY')  || define('ZBRLIKE_API_KEY',  getenv('ZBRLIKE_API_KEY') ?: '');
defined('ZBRLIKE_BASE_URL') || define('ZBRLIKE_BASE_URL', 'https://zbrlike.com/ghostxlike');

// ==================== DATABASE CONNECTION ====================
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';port=' . (getenv('DB_PORT') ?: '3306') . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 10
            ] + (getenv('DB_SSL_CA') ? [PDO::MYSQL_ATTR_SSL_CA => getenv('DB_SSL_CA'), PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true] : [])
        );
        // Make NOW() the same clock the admin types times in (Bangladesh, UTC+6).
        try { $pdo->exec("SET time_zone = '+06:00', innodb_lock_wait_timeout = 10, max_execution_time = 30000"); } catch (Throwable $e) {}
    }
    return $pdo;
}


// ==================== DB-BACKED SESSIONS ====================
// Render's filesystem is ephemeral: file sessions vanished on every deploy,
// restart and sleep-wake, so users/admin were logged out repeatedly and
// CSRF tokens died mid-form ("website problem"). Sessions now live in TiDB.
class SftDbSessionHandler implements SessionHandlerInterface {
    private ?string $lock = null;
    private function ensure(): void {
        static $done = false; if ($done) return; $done = true;
        $flag = rtrim(sys_get_temp_dir(), '/\\') . '/sft_sessions_ready_' . md5(__DIR__) . '.flag';
        if (is_file($flag)) return;
        db()->exec("CREATE TABLE IF NOT EXISTS php_sessions (
            id VARCHAR(128) NOT NULL PRIMARY KEY,
            data MEDIUMTEXT NOT NULL,
            expires_at INT NOT NULL,
            KEY idx_sess_exp (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        foreach ([
            "ALTER TABLE admins ADD COLUMN remember_token_hash VARCHAR(64) NULL",
            "ALTER TABLE admins ADD COLUMN remember_expires_at DATETIME NULL",
        ] as $sql) { try { db()->exec($sql); } catch (Throwable $e) {} }
        @file_put_contents($flag, '1');
    }
    public function open(string $path, string $name): bool { try { $this->ensure(); } catch (Throwable $e) {} return true; }
    public function close(): bool {
        if ($this->lock !== null) { try { db()->prepare('SELECT RELEASE_LOCK(?)')->execute([$this->lock]); } catch (Throwable $e) {} $this->lock = null; }
        return true;
    }
    public function read(string $id): string|false {
        try {
            $this->lock = 'sft_sess_' . md5($id);
            try { db()->prepare('SELECT GET_LOCK(?,5)')->execute([$this->lock]); } catch (Throwable $e) {}
            $st = db()->prepare('SELECT data FROM php_sessions WHERE id=? AND expires_at>?');
            $st->execute([$id, time()]);
            $d = $st->fetchColumn();
            return $d === false ? '' : (string)$d;
        } catch (Throwable $e) { return ''; }
    }
    public function write(string $id, string $data): bool {
        try {
            db()->prepare('INSERT INTO php_sessions (id,data,expires_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE data=VALUES(data), expires_at=VALUES(expires_at)')
                ->execute([$id, $data, time() + SESSION_LIFETIME_SECONDS]);
            return true;
        } catch (Throwable $e) { return false; }
    }
    public function destroy(string $id): bool {
        try { db()->prepare('DELETE FROM php_sessions WHERE id=?')->execute([$id]); } catch (Throwable $e) {}
        return true;
    }
    public function gc(int $max_lifetime): int|false {
        try { $st = db()->prepare('DELETE FROM php_sessions WHERE expires_at<=?'); $st->execute([time()]); return $st->rowCount(); }
        catch (Throwable $e) { return 0; }
    }
}
if (session_status() !== PHP_SESSION_ACTIVE) {
    try { session_set_save_handler(new SftDbSessionHandler(), true); } catch (Throwable $e) {}
    session_start();
    // Sliding renewal: keep the 30-day cookie fresh on real page loads so an
    // active user/admin is never logged out by cookie age either.
    if (!headers_sent() && (($_SERVER['HTTP_SEC_FETCH_DEST'] ?? 'document') === 'document') && PHP_SAPI !== 'cli') {
        setcookie(session_name(), session_id(), [
            'expires' => time() + SESSION_LIFETIME_SECONDS, 'path' => '/',
            'secure' => sft_request_is_https(), 'httponly' => true, 'samesite' => 'Lax',
        ]);
    }
}

// ==================== PERSISTENT LOGIN ====================
function remember_user_login(int $user_id): void {
    if ($user_id <= 0) return;
    $raw = bin2hex(random_bytes(32));
    $hash = hash('sha256', $raw);
    $expires = date('Y-m-d H:i:s', time() + REMEMBER_LIFETIME_SECONDS);
    db()->prepare('UPDATE users SET remember_token_hash=?, remember_expires_at=? WHERE id=?')
        ->execute([$hash, $expires, $user_id]);
    setcookie(REMEMBER_COOKIE_NAME, $raw, [
        'expires' => time() + REMEMBER_LIFETIME_SECONDS,
        'path' => '/',
        'secure' => sft_request_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function forget_remembered_user(): void {
    $raw = (string)($_COOKIE[REMEMBER_COOKIE_NAME] ?? '');
    if (preg_match('/^[a-f0-9]{64}$/', $raw)) {
        db()->prepare('UPDATE users SET remember_token_hash=NULL, remember_expires_at=NULL WHERE remember_token_hash=?')
            ->execute([hash('sha256', $raw)]);
    }
    setcookie(REMEMBER_COOKIE_NAME, '', [
        'expires' => time() - 3600,
        'path' => '/',
        'secure' => sft_request_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function restore_remembered_user(): void {
    if (!empty($_SESSION['user_id'])) return;
    $raw = (string)($_COOKIE[REMEMBER_COOKIE_NAME] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $raw)) return;
    $stmt = db()->prepare('SELECT id FROM users WHERE remember_token_hash=? AND remember_expires_at IS NOT NULL AND remember_expires_at > NOW() LIMIT 1');
    $stmt->execute([hash('sha256', $raw)]);
    $user_id = (int)$stmt->fetchColumn();
    if ($user_id <= 0) {
        // Only a real page load may clear the cookie. Images, manifest, service-worker and AJAX
        // requests fire in parallel with the page; letting them delete it used to log people out.
        if (($_SERVER['HTTP_SEC_FETCH_DEST'] ?? 'document') === 'document') forget_remembered_user();
        return;
    }
    session_regenerate_id(true);
    $_SESSION['user_id'] = $user_id;
    // The token is no longer rotated here: parallel requests carrying the same cookie
    // invalidated each other, which produced random logouts and half-logged-in pages.
}

restore_remembered_user();

// Admin remember token (30 days, DB-backed): even if a session row is lost,
// Saif's admin login restores itself instead of asking Google again.
define('ADMIN_REMEMBER_COOKIE_NAME', 'sft_admin_remember');
function remember_admin_login(int $admin_id, string $username): void {
    if ($admin_id <= 0) return;
    try {
        $raw = bin2hex(random_bytes(32));
        db()->prepare('UPDATE admins SET remember_token_hash=?, remember_expires_at=? WHERE id=?')
            ->execute([hash('sha256', $raw), date('Y-m-d H:i:s', time() + REMEMBER_LIFETIME_SECONDS), $admin_id]);
        setcookie(ADMIN_REMEMBER_COOKIE_NAME, $raw, [
            'expires' => time() + REMEMBER_LIFETIME_SECONDS, 'path' => '/',
            'secure' => sft_request_is_https(), 'httponly' => true, 'samesite' => 'Lax',
        ]);
    } catch (Throwable $e) {}
}
function forget_remembered_admin(): void {
    $raw = (string)($_COOKIE[ADMIN_REMEMBER_COOKIE_NAME] ?? '');
    if (preg_match('/^[a-f0-9]{64}$/', $raw)) {
        try { db()->prepare('UPDATE admins SET remember_token_hash=NULL, remember_expires_at=NULL WHERE remember_token_hash=?')->execute([hash('sha256', $raw)]); } catch (Throwable $e) {}
    }
    setcookie(ADMIN_REMEMBER_COOKIE_NAME, '', [
        'expires' => time() - 3600, 'path' => '/',
        'secure' => sft_request_is_https(), 'httponly' => true, 'samesite' => 'Lax',
    ]);
}
function restore_remembered_admin(): void {
    if (!empty($_SESSION['admin_id'])) return;
    $raw = (string)($_COOKIE[ADMIN_REMEMBER_COOKIE_NAME] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $raw)) return;
    try {
        $st = db()->prepare('SELECT id, username FROM admins WHERE remember_token_hash=? AND remember_expires_at IS NOT NULL AND remember_expires_at > NOW() LIMIT 1');
        $st->execute([hash('sha256', $raw)]);
        $admin = $st->fetch();
    } catch (Throwable $e) { return; }
    if (!$admin) {
        if (($_SERVER['HTTP_SEC_FETCH_DEST'] ?? 'document') === 'document') forget_remembered_admin();
        return;
    }
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int)$admin['id'];
    $_SESSION['admin_username'] = (string)$admin['username'];
    $_SESSION['admin_last_seen'] = time();
}
restore_remembered_admin();

// ==================== HELPER FUNCTIONS ====================

function user_account_schema_ready(): void {
    static $ready = false; if ($ready) return; $ready = true;
    foreach ([
        "ALTER TABLE users ADD COLUMN account_status TINYINT NOT NULL DEFAULT 1",
        "ALTER TABLE users ADD COLUMN ban_reason VARCHAR(255) NULL",
        "ALTER TABLE users ADD COLUMN banned_at DATETIME NULL",
        "ALTER TABLE users ADD COLUMN password_reset_at DATETIME NULL",
    ] as $sql) { try { db()->exec($sql); } catch (Throwable $e) {} }
}
function stock_notify_schema_ready(): void {
    static $ready = false; if ($ready) return; $ready = true;
    db()->exec("CREATE TABLE IF NOT EXISTS stock_notifications (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED NOT NULL,
        product_id BIGINT UNSIGNED NOT NULL,
        active TINYINT NOT NULL DEFAULT 1,
        notified_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_stock_notify_user_product (user_id, product_id),
        KEY idx_stock_notify_product (product_id, active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
function stock_notify_product_ids(int $user_id, array $product_ids): array {
    stock_notify_schema_ready(); if ($user_id <= 0 || !$product_ids) return [];
    $ids = array_values(array_filter(array_map('intval', $product_ids), fn($v) => $v > 0)); if (!$ids) return [];
    $ph = implode(',', array_fill(0, count($ids), '?')); $st=db()->prepare("SELECT product_id FROM stock_notifications WHERE user_id=? AND active=1 AND product_id IN ($ph)"); $st->execute(array_merge([$user_id],$ids));
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}
function stock_notify_subscribe(int $user_id, int $product_id): bool {
    stock_notify_schema_ready(); if ($user_id <= 0 || $product_id <= 0) return false;
    $st=db()->prepare("SELECT id FROM products WHERE id=? AND status=1 AND provider_stock_count IS NOT NULL AND provider_stock_count<=0"); $st->execute([$product_id]); if (!$st->fetchColumn()) return false;
    db()->prepare("INSERT INTO stock_notifications (user_id,product_id,active,notified_at) VALUES (?,?,1,NULL) ON DUPLICATE KEY UPDATE active=1,notified_at=NULL")->execute([$user_id,$product_id]); return true;
}
function stock_notify_restock(int $product_id): void {
    stock_notify_schema_ready(); if ($product_id <= 0) return;
    $st=db()->prepare("SELECT sn.id,sn.user_id,p.name,s.id AS service_id,s.name AS service_name FROM stock_notifications sn JOIN products p ON p.id=sn.product_id JOIN services s ON s.id=p.service_id WHERE sn.product_id=? AND sn.active=1"); $st->execute([$product_id]); $rows=$st->fetchAll();
    foreach ($rows as $r) {
        if (function_exists('growth_notify')) { try { growth_notify((int)$r['user_id'], 'stock', 'Package back in stock', ($r['service_name'] ?? 'Game') . ' — ' . ($r['name'] ?? 'Package') . ' is available again.', 'topup.php?id=' . (int)$r['service_id']); } catch (Throwable $e) {} }
        db()->prepare('UPDATE stock_notifications SET active=0,notified_at=NOW() WHERE id=?')->execute([(int)$r['id']]);
    }
}

function e(string $str): string {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

/**
 * Return the provider's own product name without guessing or translating its unit.
 *
 * The provider is the source of truth. For example, if the API sends
 * "Telegram 100 Stars", the storefront must not infer "100 Members" from the
 * service name. A sync writes the provider name into products.name; this helper
 * preserves that value everywhere it is shown to buyers or in order history.
 */
function sft_pretty_pack_label(string $pack): string {
    $pack = trim((string)preg_replace('/\s+/u', ' ', $pack));
    if ($pack === '') return '';
    if (preg_match('/[_-]/', $pack)) {
        $pack = preg_replace('/[_-]+/', ' ', $pack);
        $pack = trim((string)preg_replace('/\s+/u', ' ', $pack));
        $pack = ucwords(strtolower($pack));
        $pack = str_ireplace(
            ['Freefire', 'Ff', 'Pubg', 'Bgmi', 'Mlbb', 'Uc', 'Id', 'Us', 'Usd', 'Usdt', 'Api', 'Vip', 'Xp'],
            ['Free Fire', 'FF', 'PUBG', 'BGMI', 'MLBB', 'UC', 'ID', 'US', 'USD', 'USDT', 'API', 'VIP', 'XP'],
            $pack
        );
    }
    return $pack;
}

function sft_package_display_name(string $service_name, string $service_code, string $raw_name, string $provider_pack = ''): string {
    $label = trim((string)preg_replace('/\s+/u', ' ', $raw_name));
    $pack = trim((string)$provider_pack);
    if ($label === '') return $pack !== '' ? sft_pretty_pack_label($pack) : 'Package';

    // Existing databases may contain a stale label from an older sync. If the
    // provider pack code clearly contains a unit that the stored label omits or
    // contradicts, prefer the readable provider-pack label until the next sync.
    $units = ['star', 'stars', 'member', 'members', 'diamond', 'diamonds', 'uc', 'coin', 'coins', 'gem', 'gems', 'point', 'points', 'credit', 'credits', 'voucher', 'pass', 'subscription', 'membership'];
    $pack_lower = strtolower($pack);
    $label_lower = strtolower($label);
    $pack_has_unit = false;
    $label_matches_pack_unit = false;
    foreach ($units as $unit) {
        $in_pack = strpos($pack_lower, $unit) !== false;
        $in_label = strpos($label_lower, $unit) !== false;
        if ($in_pack) $pack_has_unit = true;
        if ($in_pack && $in_label) $label_matches_pack_unit = true;
    }
    if ($pack !== '' && $pack_has_unit && !$label_matches_pack_unit) {
        return sft_pretty_pack_label($pack);
    }

    // Normalize transport whitespace only. Do not otherwise translate or
    // rewrite provider words, numbers, units, regions, punctuation, or case.
    return $label;
}

/**
 * Short, buyer-friendly package label for the package grid.
 *
 * Provider names are often long ("Free Fire Top Up 100 Diamonds Bangladesh
 * Server UID Package"). This removes only repeated/filler words (the game name
 * the buyer is already inside, "Top Up", "Recharge", "Package", "Via UID"...)
 * and keeps every number, unit and region so the meaning never changes.
 * The full original name is still used for the tooltip, the "You're buying"
 * summary and order history.
 */
function sft_package_short_name(string $service_name, string $full_name): string {
    $name = trim((string)preg_replace('/\s+/u', ' ', $full_name));
    if ($name === '') return $name;
    $short = $name;

    // Drop the game/service name when it prefixes or repeats in the label.
    $svc = trim((string)preg_replace('/\s+/u', ' ', $service_name));
    if ($svc !== '') {
        $short = preg_replace('/^' . preg_quote($svc, '/') . '\s*[-:|–—]*\s*/iu', '', $short) ?? $short;
        $short = preg_replace('/\s*[-:|–—(]*\s*' . preg_quote($svc, '/') . '\s*[)]*/iu', ' ', $short) ?? $short;
    }

    // Filler words that do not help a buyer choose.
    $filler = [
        '/\b(top[\s-]?up|topup|recharge|reload)\b/iu',
        '/\b(package|pack|bundle|offer|deal)\b/iu',
        '/\b(via|by|using|with)\s+(player\s*)?(uid|id|login|link)\b/iu',
        '/\b(player\s*id|uid)\s*(only|based|required)?\b/iu',
        '/\b(instant|auto|automatic|fast|official)\b/iu',
    ];
    foreach ($filler as $re) $short = preg_replace($re, ' ', $short) ?? $short;

    // Remove doubled words ("Diamonds Diamonds") and stray punctuation.
    $short = preg_replace('/\b(\w+)(\s+\1\b)+/iu', '$1', $short) ?? $short;
    $short = preg_replace('/\(\s*\)|\[\s*\]/u', ' ', $short) ?? $short;
    $short = trim((string)preg_replace('/\s+/u', ' ', $short), " -:|–—,");

    // Never return something emptier than the original.
    if ($short === '' || mb_strlen($short) < 3 || !preg_match('/\d|[[:alpha:]]{3}/u', $short)) return $name;
    return $short;
}

// Wallet balances and product prices remain in BDT. Gateway payments can be
// requested in BDT or USDT, with the exact rate snapshotted per transaction.
function usd_rate(): float {
    $rate = (float)get_setting('usd_rate', '120');
    return $rate > 0 ? $rate : 120.0;
}

function usdt_rate(): float {
    $rate = (float)get_setting('usdt_rate', '120');
    return $rate > 0 ? $rate : 120.0;
}

function supported_gateway_currencies(): array {
    return ['BDT', 'USDT'];
}

function currency_symbol(string $currency): string {
    $currency = strtoupper(trim($currency));
    if ($currency === 'USD') return '$';
    if ($currency === 'USDT') return '₮';
    return '৳';
}

function currency_name(string $currency): string {
    $currency = strtoupper(trim($currency));
    return in_array($currency, supported_gateway_currencies(), true) ? $currency : 'BDT';
}

function currency_rate(string $currency): float {
    $currency = currency_name($currency);
    if ($currency === 'USD') return usd_rate();
    if ($currency === 'USDT') return usdt_rate();
    return 1.0;
}

function to_bdt(float $amount, string $currency, ?float $rate = null): float {
    $currency = currency_name($currency);
    return $currency === 'BDT' ? round($amount, 2) : round($amount * ($rate ?: currency_rate($currency)), 2);
}

function from_bdt(float $amount_bdt, string $currency, ?float $rate = null): float {
    $currency = currency_name($currency);
    return $currency === 'BDT' ? round($amount_bdt, 2) : round($amount_bdt / ($rate ?: currency_rate($currency)), 2);
}

function money(float $amount, string $currency = 'BDT', int $decimals = 2): string {
    return currency_symbol($currency) . number_format($amount, $decimals);
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void {
    $sent = (string)($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), $sent)) {
        http_response_code(403);
        die('Invalid CSRF token.');
    }
}

// CSRF guard for small fetch() endpoints: browsers will not let another
// website add a custom header without CORS permission, so requiring it
// (plus POST) blocks cross-site forged requests.
function require_ajax_post(): void {
    $ok = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
        && strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
    if (!$ok) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'valid' => false, 'message' => 'Forbidden']);
        exit;
    }
}

// ==================== PAYMENT SECURITY SCHEMA ====================
// A gateway transaction ID is globally single-use.  This table is deliberately
// separate from deposits/orders so a transaction cannot be claimed twice even
// when two requests hit the site at exactly the same time.
function payment_security_schema_ready(): void {
    static $ready = false;
    if ($ready) return;
    db()->exec("CREATE TABLE IF NOT EXISTS gateway_payment_claims (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        transaction_id VARCHAR(128) NOT NULL,
        target_type VARCHAR(16) NOT NULL,
        target_id BIGINT UNSIGNED NOT NULL,
        claimed_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_gateway_transaction (transaction_id),
        KEY idx_gateway_target (target_type, target_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    db()->exec("CREATE TABLE IF NOT EXISTS sft_action_claims (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        action_type VARCHAR(32) NOT NULL,
        target_id BIGINT UNSIGNED NOT NULL,
        claimed_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_sft_action_target (action_type, target_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    db()->exec("CREATE TABLE IF NOT EXISTS wallet_action_claims (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        idempotency_key VARCHAR(191) NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL,
        action_type VARCHAR(40) NOT NULL,
        claimed_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_wallet_idempotency (idempotency_key),
        KEY idx_wallet_claim_user (user_id, action_type)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

// Must be called INSIDE an open InnoDB transaction. The unique key is the
// authoritative replay/race-condition guard, not a preceding SELECT.
function claim_sft_action(PDO $pdo, string $action_type, int $target_id): bool {
    if ($action_type === '' || $target_id <= 0) return false;
    try {
        $stmt = $pdo->prepare('INSERT INTO sft_action_claims (action_type,target_id,claimed_at) VALUES (?,?,NOW())');
        $stmt->execute([$action_type, $target_id]);
        return true;
    } catch (PDOException $e) {
        if ((string)$e->getCode() !== '23000') throw $e;
        return false;
    }
}

function claim_gateway_transaction(PDO $pdo, string $transaction_id, string $target_type, int $target_id): bool {
    payment_security_schema_ready();
    $transaction_id = trim($transaction_id);
    if ($transaction_id === '' || !in_array($target_type, ['deposit', 'order'], true) || $target_id <= 0) return false;

    try {
        $stmt = $pdo->prepare('INSERT INTO gateway_payment_claims (transaction_id,target_type,target_id,claimed_at) VALUES (?,?,?,NOW())');
        $stmt->execute([$transaction_id, $target_type, $target_id]);
        return true;
    } catch (PDOException $e) {
        // Duplicate transaction: it is idempotent only when it belongs to the
        // exact same local record. A transaction can never pay another record.
        if ((string)$e->getCode() !== '23000') throw $e;
        $stmt = $pdo->prepare('SELECT target_type,target_id FROM gateway_payment_claims WHERE transaction_id=? FOR UPDATE');
        $stmt->execute([$transaction_id]);
        $claim = $stmt->fetch();
        return $claim && (string)$claim['target_type'] === $target_type && (int)$claim['target_id'] === $target_id;
    }
}

// ==================== BOT / BRUTE-FORCE THROTTLE ====================
// Generic per-IP rate limiter shared by login, registration and the captcha
// endpoint. Each "purpose" (e.g. 'login', 'register', 'captcha') gets its
// own independent counter so a burst on one form never locks out another.
function throttle_table_ready(): void {
    static $ready = false;
    if ($ready) return;
    db()->exec("CREATE TABLE IF NOT EXISTS request_throttle (
        ip_address VARCHAR(45) NOT NULL,
        purpose VARCHAR(40) NOT NULL,
        attempts INT NOT NULL DEFAULT 1,
        window_start DATETIME NOT NULL,
        PRIMARY KEY (ip_address, purpose)
    )");
    $ready = true;
}

function throttle_client_ip(): string {
    return (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

// Returns true when the request is allowed to proceed. Automatically resets
// the counter once the time window has elapsed.
function throttle_allowed(string $purpose, int $max_attempts, int $window_seconds): bool {
    throttle_table_ready();
    $ip = throttle_client_ip();
    $stmt = db()->prepare("SELECT attempts, window_start FROM request_throttle WHERE ip_address = ? AND purpose = ?");
    $stmt->execute([$ip, $purpose]);
    $row = $stmt->fetch();
    if (!$row) return true;
    $elapsed = time() - strtotime((string)$row['window_start']);
    if ($elapsed >= $window_seconds) return true; // window expired, fresh start
    return (int)$row['attempts'] < $max_attempts;
}

// Records one attempt for this purpose/IP. Call this on every submission
// (success or failure) so sustained bursts get throttled either way.
function throttle_hit(string $purpose, int $window_seconds): void {
    throttle_table_ready();
    $ip = throttle_client_ip();
    $stmt = db()->prepare("SELECT attempts, window_start FROM request_throttle WHERE ip_address = ? AND purpose = ?");
    $stmt->execute([$ip, $purpose]);
    $row = $stmt->fetch();
    if ($row && (time() - strtotime((string)$row['window_start'])) < $window_seconds) {
        db()->prepare("UPDATE request_throttle SET attempts = attempts + 1 WHERE ip_address = ? AND purpose = ?")->execute([$ip, $purpose]);
    } else {
        db()->prepare("REPLACE INTO request_throttle (ip_address, purpose, attempts, window_start) VALUES (?, ?, 1, NOW())")->execute([$ip, $purpose]);
    }
}

function throttle_reset(string $purpose): void {
    throttle_table_ready();
    db()->prepare("DELETE FROM request_throttle WHERE ip_address = ? AND purpose = ?")->execute([throttle_client_ip(), $purpose]);
}

// A hidden timestamp minted when a form is rendered. Real visitors always
// take at least a second or two to fill a form; scripted bots that POST
// immediately after fetching the page get caught by form_timing_ok().
function form_timing_token(): string {
    return sprintf('%.6f', microtime(true));
}
function form_timing_ok(string $issued_at, float $min_seconds = 0.75): bool {
    if (!is_numeric($issued_at)) return false;
    $elapsed = microtime(true) - (float)$issued_at;
    return $elapsed >= $min_seconds && $elapsed < 3600;
}
function is_logged_in(): bool {
    if (empty($_SESSION['user_id'])) return false;
    // A session can outlive its account (deleted user, database reset, restored backup).
    // Without this check the site thinks you are logged in (login.php sends you to
    // account.php) while every page shows the "Login" button and renders half-empty -
    // exactly the blank "MY ACCOUNT" loop, and only in browsers that still hold the old
    // session cookie (a private tab has none, so it worked there).
    static $verified = null;
    if ($verified === null) {
        try {
            $stmt = db()->prepare('SELECT id, account_status FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([(int)$_SESSION['user_id']]);
            $row = $stmt->fetch();
            $verified = (bool)$row && (int)($row['account_status'] ?? 1) === 1;
        } catch (Throwable $e) {
            return true; // database hiccup: do not log anyone out because of it
        }
        if (!$verified) {
            unset($_SESSION['user_id']);
            forget_remembered_user();
        }
    }
    return $verified;
}

function require_login(): void {
    if (!is_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

function get_user(): ?array {
    if (!is_logged_in()) return null;
    $stmt = db()->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch() ?: null;
}

function get_completed_order_totals(int $user_id): array {
    $stmt = db()->prepare("SELECT COUNT(*) AS completed_orders, COALESCE(SUM(amount), 0) AS completed_spent FROM orders WHERE user_id = ? AND status = 'completed' AND fulfillment_status = 'completed' AND payment_status = 'paid'");
    $stmt->execute([$user_id]);
    $totals = $stmt->fetch() ?: ['completed_orders' => 0, 'completed_spent' => 0];
    return [
        'orders' => (int)$totals['completed_orders'],
        'spent' => (float)$totals['completed_spent'],
    ];
}

function get_setting(string $key, string $default = ''): string {
    // Load all settings once per request instead of one TiDB round-trip per call.
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (db()->query("SELECT setting_key, value FROM settings") as $row) {
                $cache[(string)$row['setting_key']] = (string)$row['value'];
            }
        } catch (Throwable $e) { $cache = []; }
    }
    return $cache[$key] ?? $default;
}

function flash_set(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function flash_get(): ?array {
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

function redirect(string $url): void {
    header("Location: $url");
    exit;
}

// A relative, same-site "come back here after login" target — never an
// absolute URL or protocol-relative "//host" (which would send the user off
// this site). Used by login.php / register.php for links like gift-claim.php.
function safe_redirect_target(string $fallback = 'account.php'): string {
    $target = (string)($_REQUEST['redirect'] ?? '');
    if ($target === '') return $fallback;
    if (preg_match('~^[a-zA-Z0-9_\-]+\.php(\?[a-zA-Z0-9_\-\.=&%]*)?$~', $target)) return $target;
    return $fallback;
}

function admin_url(string $path = 'index.php'): string {
    return rtrim(SITE_URL, '/') . '/' . ADMIN_DIR . '/' . ltrim($path, '/');
}

function admin_redirect(string $path = 'index.php'): void {
    header('Location: ' . admin_url($path));
    exit;
}

// Format a number for ZinuPay's `amount` field: docs ask to skip trailing
// zeros (e.g. 10, 10.5, 10.6 — not 10.00 / 10.50).
function zinu_amount(float $amount): string {
    $formatted = rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.');
    return $formatted === '' ? '0' : $formatted;
}

// ZinuPay API Request (Brand Key doubles as the API key + Device Key —
// no separate Secret Key or API Key, per your ZinuPay account)
function zinupay_request(string $url, array $data): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'API-KEY: ' . ZINU_BRAND_KEY,
            'BRAND-KEY: ' . ZINU_BRAND_KEY,
            'DEVICE-KEY: ' . ZINU_DEVICE_KEY
        ],
        CURLOPT_TIMEOUT => 30,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2
    ]);
    $response = curl_exec($ch);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error) {
        return ['status' => false, 'message' => $error];
    }
    $result = json_decode($response, true);
    return is_array($result) ? $result : ['status' => false, 'message' => 'Invalid response'];
}

// Pull the payment redirect URL out of a ZinuPay create-payment response.
function zinupay_checkout_url(array $response): ?string {
    return $response['payment_url'] ?? null;
}

// ==================== SECUREPAY BD + GATEWAY SWITCH ====================
// The SecurePay API key: config.secrets.php (SECUREPAY_API_KEY) wins; if that is empty,
// the key saved in Admin > Settings > Payment Gateway is used. So the owner can either
// edit the file OR just paste the key in the admin panel.
function securepay_api_key(): string {
    static $k = null;
    if ($k !== null) return $k;
    $k = trim((string)SECUREPAY_API_KEY);
    if ($k === '') {
        try { $k = trim(get_setting('securepay_api_key', '')); } catch (Throwable $e) { $k = ''; }
    }
    return $k;
}

// SecurePay BD API request. Auth = API-KEY header (+ the same key as an api_key JSON field,
// which the docs say works the same; sending both survives proxies that strip custom headers).
// The result always carries _http (HTTP status) and, when the reply was not JSON, _raw (first
// part of the body) so a failure can be diagnosed from webhook_log.php / the admin Test button.
function securepay_request(string $url, array $data, ?string $key_override = null): array {
    $key = $key_override !== null ? trim($key_override) : securepay_api_key();
    if ($key === '') return ['status' => 0, 'message' => 'SecurePay API key is not set', '_http' => 0];
    $data['api_key'] = $key;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
            'API-KEY: ' . $key
        ],
        // Many gateways sit behind Cloudflare, which blocks requests with no User-Agent (PHP's default).
        CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; SFT-Topup/1.0; +' . SITE_URL . ')',
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2
    ]);
    $response = curl_exec($ch);
    $error = curl_error($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($error) {
        return ['status' => 0, 'message' => 'cURL: ' . $error, '_http' => $http];
    }
    $result = json_decode((string)$response, true);
    if (is_array($result)) { $result['_http'] = $http; return $result; }
    return ['status' => 0, 'message' => 'Invalid response (HTTP ' . $http . ')', '_http' => $http, '_raw' => mb_substr(trim(strip_tags((string)$response)), 0, 300)];
}

function securepay_configured(): bool { return securepay_api_key() !== ''; }
function zinupay_configured(): bool { return ZINU_BRAND_KEY !== ''; }

// The OmniPay API key: config.secrets.php (OMNIPAY_API_KEY) wins; if that is empty,
// the key saved in Admin > Settings > Payment Gateway is used.
function omnipay_api_key(): string {
    static $k = null;
    if ($k !== null) return $k;
    $k = trim((string)OMNIPAY_API_KEY);
    if ($k === '') {
        try { $k = trim(get_setting('omnipay_api_key', '')); } catch (Throwable $e) { $k = ''; }
    }
    return $k;
}
function omnipay_configured(): bool { return omnipay_api_key() !== ''; }

// OmniPay API request. Auth = X-API-KEY header with the STORE's API key.
// $method: 'POST' or 'GET'. For GET, $data is appended as query string.
// Returns the decoded JSON array, always with _http (HTTP status).
function omnipay_request(string $method, string $url, array $data = [], ?string $key_override = null): array {
    $key = $key_override !== null ? trim($key_override) : omnipay_api_key();
    if ($key === '') return ['status' => 0, 'message' => 'OmniPay API key is not set', '_http' => 0];
    $method = strtoupper($method);
    if ($method === 'GET' && !empty($data)) {
        $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($data);
    }
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'X-API-KEY: ' . $key,
        ],
        CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; SFT-Topup/1.0; +' . SITE_URL . ')',
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];
    if ($method === 'POST') {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $opts[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json';
    }
    curl_setopt_array($ch, $opts);
    $response = curl_exec($ch);
    $error = curl_error($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($error) {
        return ['status' => 0, 'message' => 'cURL: ' . $error, '_http' => $http];
    }
    $result = json_decode((string)$response, true);
    if (is_array($result)) { $result['_http'] = $http; return $result; }
    return ['status' => 0, 'message' => 'Invalid response (HTTP ' . $http . ')', '_http' => $http, '_raw' => mb_substr(trim(strip_tags((string)$response)), 0, 300)];
}

// Which gateway is live right now: 'omnipay', 'securepay' or 'zinupay'.
// Admin > Settings > Payment Gateway decides. If it is left on "Auto", OmniPay
// is used whenever its API key is present, then SecurePay, otherwise ZinuPay.
function payment_gateway(): string {
    static $gw = null;
    if ($gw !== null) return $gw;
    $choice = '';
    try { $choice = strtolower(trim(get_setting('payment_gateway', ''))); } catch (Throwable $e) { $choice = ''; }
    if ($choice === 'zinupay' && zinupay_configured()) $gw = 'zinupay';
    elseif ($choice === 'securepay' && securepay_configured()) $gw = 'securepay';
    elseif ($choice === 'omnipay' && omnipay_configured()) $gw = 'omnipay';
    elseif (omnipay_configured()) $gw = 'omnipay';
    elseif (securepay_configured()) $gw = 'securepay';
    else $gw = 'zinupay';
    return $gw;
}

// Start a payment on the active gateway. Always charged in BDT.
// $a: amount_bdt, name, email, phone, order_ref (our DEP.../SFT... reference),
//     success_url, cancel_url
// Returns ['success'=>bool, 'url'=>?string, 'raw'=>array(gateway response, for logs)]
function gateway_create_payment(array $a): array {
    $amount = zinu_amount((float)($a['amount_bdt'] ?? 0));
    $ref    = (string)($a['order_ref'] ?? '');
    $name   = trim((string)($a['name'] ?? ''));
    $email  = trim((string)($a['email'] ?? ''));
    $phone  = trim((string)($a['phone'] ?? ''));

    if (payment_gateway() === 'omnipay') {
        // OmniPay: POST /api/v1/payment with X-API-KEY header.
        // Returns {success, invoice_id, payment_link}. The customer pays on the
        // OmniPay checkout page (bKash/Nagad via your store's SMS sync).
        $payload = [
            'amount'        => $amount,
            'currency'      => 'BDT',
            'customer_name' => $name !== '' ? $name : 'SFT Customer',
            'customer_email'=> ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) ? $email : 'customer@sft.topup',
            'callback_url'  => rtrim(SITE_URL, '/') . '/webhook.php?order_id=' . urlencode($ref),
            'cancel_url'    => (string)$a['cancel_url'],
            'success_url'   => (string)$a['success_url'],
            'meta_data'     => ['order_id' => $ref, 'phone' => $phone],
        ];
        $raw = omnipay_request('POST', OMNIPAY_CREATE_URL, $payload);
        $url = (!empty($raw['success']) && !empty($raw['payment_link'])) ? (string)$raw['payment_link'] : null;
        // Stash the invoice id so verify can find it (webhook may only send invoice_id).
        if ($url !== null && !empty($raw['invoice_id'])) {
            $raw['_omnipay_invoice_id'] = (string)$raw['invoice_id'];
        }
    } elseif (payment_gateway() === 'securepay') {
        $payload = [
            'amount'      => $amount,
            'currency'    => 'BDT',
            'success_url' => (string)$a['success_url'],
            'cancel_url'  => (string)$a['cancel_url'],
            // The webhook body has no order id, so the reference also rides on the
            // URL and in metadata (metadata comes back from the Verify API).
            'webhook_url' => rtrim(SITE_URL, '/') . '/webhook.php?order_id=' . urlencode($ref),
            'metadata'    => ['order_id' => $ref, 'phone' => $phone],
        ];
        if ($name !== '')  $payload['cus_name']  = $name;
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) $payload['cus_email'] = $email;
        if ($phone !== '') $payload['cus_phone'] = $phone;
        $raw = securepay_request(SECUREPAY_CREATE_URL, $payload);
        $url = (isset($raw['status']) && (string)$raw['status'] === '1' && !empty($raw['payment_url'])) ? (string)$raw['payment_url'] : null;
    } else {
        $payload = [
            'cus_name'    => $name,
            'cus_email'   => $email,
            'amount'      => $amount,
            'success_url' => (string)$a['success_url'],
            'cancel_url'  => (string)$a['cancel_url'],
            'meta_data'   => ['order_id' => $ref, 'phone' => $phone]
        ];
        $raw = zinupay_request(ZINU_CREATE_URL, $payload);
        $url = zinupay_checkout_url($raw);
    }

    if ($url !== null && !preg_match('#^https?://#i', $url)) $url = null;
    return ['success' => $url !== null, 'url' => $url, 'raw' => $raw];
}

// Ask the gateway (server-to-server) about a transaction. Uses the active gateway
// first; if that does not say "paid" and another gateway is also configured, it
// is asked too, so payments started just before switching gateways still confirm.
// For OmniPay, $transaction_id is the invoice_id (e.g. "INV-XXXXXXXXXX").
function gateway_verify_payment(string $transaction_id): array {
    $active = payment_gateway();
    $order = [$active];
    foreach (['omnipay', 'securepay', 'zinupay'] as $gw) {
        if ($gw !== $active) $order[] = $gw;
    }
    $last = ['status' => 0, 'message' => 'no gateway configured'];
    foreach ($order as $gw) {
        if ($gw === 'omnipay') {
            if (!omnipay_configured()) continue;
            $r = omnipay_request('GET', OMNIPAY_VERIFY_URL . '/' . urlencode($transaction_id));
            // Normalize OmniPay's invoice response so the shared helpers understand it.
            if (!empty($r['invoice']) && is_array($r['invoice'])) {
                $inv = $r['invoice'];
                $r['status'] = (string)($inv['status'] ?? '');
                $r['metadata'] = $inv['meta_data'] ?? ($inv['metadata'] ?? null);
                $r['amount'] = $inv['amount'] ?? null;
            }
        } elseif ($gw === 'securepay') {
            if (!securepay_configured()) continue;
            $r = securepay_request(SECUREPAY_VERIFY_URL, ['transaction_id' => $transaction_id]);
        } else {
            if (!zinupay_configured()) continue;
            $r = zinupay_request(ZINU_VERIFY_URL, ['transaction_id' => $transaction_id]);
        }
        $last = $r;
        if (rupantor_is_paid($r)) return $r;
    }
    return $last;
}

// The Verify response echoes back the metadata we sent at create time. If it names a
// different order than the one being credited, the payment belongs to someone else
// (e.g. a cheap payment replayed against another order of the same price) - reject it.
function gateway_verify_ref_ok(array $verify, string $ref): bool {
    $meta = $verify['metadata'] ?? ($verify['meta_data'] ?? ($verify['data']['metadata'] ?? ($verify['data']['meta_data'] ?? null)));
    if (is_string($meta)) { $d = json_decode($meta, true); if (is_array($d)) $meta = $d; }
    if (is_array($meta) && isset($meta['order_id']) && (string)$meta['order_id'] !== '') {
        return hash_equals((string)$meta['order_id'], $ref);
    }
    return true;
}

// Order/deposit reference stored in the Verify response metadata (or '').
function gateway_verify_order_ref(array $verify): string {
    $meta = $verify['metadata'] ?? ($verify['meta_data'] ?? ($verify['data']['metadata'] ?? ($verify['data']['meta_data'] ?? null)));
    if (is_string($meta)) { $d = json_decode($meta, true); if (is_array($d)) $meta = $d; }
    return (is_array($meta) && isset($meta['order_id'])) ? (string)$meta['order_id'] : '';
}

// ==================== OMNIPAY (SFT PAY) INVOICE REFERENCES ====================
// SFT PAY appends no transaction id to the success_url redirect, so the invoice
// id (INV-...) must be remembered at create time. These helpers store it in a
// tiny self-creating table and resolve it back on the success page. The API
// scan is the fallback for payments created before this fix: it finds a paid
// invoice whose metadata names this order/deposit reference.
function gateway_invoice_refs_ready(): void {
    static $ready = false;
    if ($ready) return;
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS sft_gateway_invoices (
            ref VARCHAR(40) NOT NULL,
            invoice_id VARCHAR(64) NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (ref)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) {}
    $ready = true;
}

function gateway_invoice_ref_save(string $ref, string $invoice_id): void {
    $ref = trim($ref); $invoice_id = trim($invoice_id);
    if ($ref === '' || !preg_match('/^[A-Za-z0-9_\-]{4,64}$/', $invoice_id)) return;
    try {
        gateway_invoice_refs_ready();
        $stmt = db()->prepare('INSERT INTO sft_gateway_invoices (ref, invoice_id, created_at) VALUES (?,?,NOW()) ON DUPLICATE KEY UPDATE invoice_id=VALUES(invoice_id), created_at=NOW()');
        $stmt->execute([$ref, $invoice_id]);
    } catch (Throwable $e) {}
}

function gateway_invoice_ref_find(string $ref): string {
    $ref = trim($ref);
    if ($ref === '') return '';
    try {
        gateway_invoice_refs_ready();
        $stmt = db()->prepare('SELECT invoice_id FROM sft_gateway_invoices WHERE ref=? LIMIT 1');
        $stmt->execute([$ref]);
        $id = (string)($stmt->fetchColumn() ?: '');
        return preg_match('/^[A-Za-z0-9_\-]{4,64}$/', $id) ? $id : '';
    } catch (Throwable $e) { return ''; }
}

// Fallback: scan the gateway's recent PAID invoices for one whose metadata
// names this reference. Bounded (3 pages x 100) and never fatal.
function gateway_invoice_find_by_ref_via_api(string $ref): string {
    $ref = trim($ref);
    if ($ref === '' || !function_exists('omnipay_request') || !omnipay_configured()) return '';
    try {
        for ($page = 1; $page <= 3; $page++) {
            $r = omnipay_request('GET', OMNIPAY_VERIFY_URL, ['status' => 'paid', 'per_page' => 100, 'page' => $page]);
            $items = $r['data'] ?? null;
            if (!is_array($items) || !$items) return '';
            foreach ($items as $inv) {
                if (!is_array($inv)) continue;
                if (strtolower(trim((string)($inv['status'] ?? ''))) !== 'paid') continue;
                $meta = $inv['meta_data'] ?? ($inv['metadata'] ?? null);
                if (is_string($meta)) { $d = json_decode($meta, true); if (is_array($d)) $meta = $d; }
                if (is_array($meta) && isset($meta['order_id']) && hash_equals((string)$meta['order_id'], $ref)) {
                    $id = trim((string)($inv['invoice_id'] ?? ''));
                    if (preg_match('/^[A-Za-z0-9_\-]{4,64}$/', $id)) return $id;
                }
            }
            $last = (int)($r['last_page'] ?? $page);
            if ($page >= $last) return '';
        }
    } catch (Throwable $e) { return ''; }
    return '';
}

// Generate unique order number
function generate_order_no(): string {
    return 'SFT' . date('ymd') . strtoupper(bin2hex(random_bytes(3)));
}

// ==================== ADMIN AUTH HELPER ====================
function require_admin(): void {
    if (empty($_SESSION['admin_id'])) {
        admin_redirect('login.php');
    }
    // No short idle logout: DB session + 30-day remember token keep the
    // owner signed in across deploys/restarts (explicit Logout still works).
    $_SESSION['admin_last_seen'] = time();
}

function detect_image_mime(string $path): ?string {
    if (function_exists('finfo_open')) {
        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) { $mime = @finfo_file($finfo, $path); @finfo_close($finfo); if (is_string($mime)) return $mime; }
    }
    if (function_exists('mime_content_type')) { $mime = @mime_content_type($path); if (is_string($mime)) return $mime; }
    $info = @getimagesize($path);
    return is_array($info) && isset($info['mime']) ? (string)$info['mime'] : null;
}

// ==================== IMAGE UPLOAD HELPER ====================
// Handles a single <input type="file" name="$field"> upload, validates it,
// stores it under /uploads/$subdir/ with a random-safe filename, and returns
// the relative path to store in the DB (e.g. "uploads/products/abc123.webp").
// Returns null if no file was submitted (so callers can fall back to "keep existing").
// Returns false on validation failure (caller should show an error).
function upload_image(string $field, string $subdir) {
    if (empty($_FILES[$field]) || (int)($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    $file = $_FILES[$field];
    if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return false;
    if (!isset($file['tmp_name'], $file['size']) || !is_uploaded_file($file['tmp_name'])) return false;
    if ((int)$file['size'] <= 0 || (int)$file['size'] > 5 * 1024 * 1024) return false;

    $allowed = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
    $mime = detect_image_mime($file['tmp_name']);
    if (!isset($allowed[$mime]) || @getimagesize($file['tmp_name']) === false) return false;

    $safe_subdir = trim($subdir, '/');
    if ($safe_subdir === '' || preg_match('/[^a-zA-Z0-9_-]/', $safe_subdir)) return false;
    $dir = __DIR__ . '/uploads/' . $safe_subdir;
    if (!is_dir($dir) && (!@mkdir($dir, 0755, true) || !is_dir($dir))) return false;
    if (!is_writable($dir)) return false;
    $destination = $dir . '/' . bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    if (!@move_uploaded_file($file['tmp_name'], $destination)) return false;
    @chmod($destination, 0644);
    return 'uploads/' . $safe_subdir . '/' . basename($destination);
}

// Profile photos use a narrower allow-list than general admin imagery: only
// JPEG/PNG/WebP files are accepted, and the stored filename is always generated
// by the server. No user-provided filename or extension is ever trusted.
//
// On top of the MIME/getimagesize checks, the file is fully DECODED and
// RE-ENCODED with GD before it ever touches disk. This is the strongest
// practical defense against disguised uploads (e.g. a PHP payload appended
// to a valid-looking JPEG, or a file with a spoofed extension): GD only
// understands real pixel data, so anything that isn't a genuine image
// simply fails to decode and is rejected, and only the freshly re-drawn
// pixels - never the original bytes - are written out. This also strips
// any EXIF/metadata and shrinks large photos, which keeps uploads fast.
function upload_profile_image(string $field) {
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return null;
    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024) return false;
    if (!is_uploaded_file($file['tmp_name'])) return false;

    $mime = detect_image_mime($file['tmp_name']);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($allowed[$mime]) || @getimagesize($file['tmp_name']) === false) return false;

    $dir = __DIR__ . '/uploads/avatars';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) return false;

    $destination = $dir . '/' . bin2hex(random_bytes(16)) . '.jpg';
    if (!image_reencode_to_jpeg($file['tmp_name'], $mime, $destination, 640)) {
        return false;
    }
    @chmod($destination, 0644);
    return 'uploads/avatars/' . basename($destination);
}

// Decodes an uploaded image with GD and re-saves it as a clean JPEG capped
// at $max_dimension on its longest side. Returns false if GD cannot decode
// it as a genuine image (which is exactly what a disguised/malicious file
// would fail at) or if the GD extension isn't available on this server.
function image_reencode_to_jpeg(string $source_path, string $mime, string $destination, int $max_dimension = 640): bool {
    if (!function_exists('imagecreatetruecolor')) return false; // GD not installed

    $image = null;
    if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
        $image = @imagecreatefromjpeg($source_path);
    } elseif ($mime === 'image/png' && function_exists('imagecreatefrompng')) {
        $image = @imagecreatefrompng($source_path);
    } elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
        $image = @imagecreatefromwebp($source_path);
    }
    if (!$image) return false;

    $width = imagesx($image);
    $height = imagesy($image);
    if ($width < 1 || $height < 1) { imagedestroy($image); return false; }

    $scale = min(1, $max_dimension / max($width, $height));
    $new_w = max(1, (int)round($width * $scale));
    $new_h = max(1, (int)round($height * $scale));

    $canvas = imagecreatetruecolor($new_w, $new_h);
    $white = imagecolorallocate($canvas, 255, 255, 255);
    imagefill($canvas, 0, 0, $white); // flatten any transparency onto white
    imagecopyresampled($canvas, $image, 0, 0, 0, 0, $new_w, $new_h, $width, $height);
    imagedestroy($image);

    $ok = imagejpeg($canvas, $destination, 85);
    imagedestroy($canvas);
    return $ok;
}

// Deletes a previously uploaded image (only files under our own uploads/ dir).
function delete_uploaded_image(?string $relative_path): void {
    if (!$relative_path) return;
    if (strpos($relative_path, 'uploads/') !== 0) return; // never delete external URLs
    $full = __DIR__ . '/' . $relative_path;
    if (is_file($full)) {
        @unlink($full);
    }
}

// Resolves a stored image value (either an "uploads/..." relative path or a
// full external URL) into something usable directly in an <img src="">.
function admin_image_url(?string $path): ?string {
    $url = image_url($path);
    if (!$url) return null;
    return preg_match('#^https?://#i', $url) ? $url : '../' . ltrim($url, '/');
}

// One place that decides the final <img src> for a game / package logo.
// Order: own image -> provider image -> provider image by game code. provider-hosted files go through
// image-proxy.php (hotlink protection). Returns null only when nothing is known at all.
function img_src(?string $path, ?string $fallback = null, ?string $game_code = null, string $prefix = ''): ?string {
    $u = image_url($path, $fallback);
    // Free Unipin has no image API, so every fu_ game gets a bundled logo automatically (assets/fu-logos/<code>.svg)
    // until you upload your own in Games. A logo you upload always wins (it is handled above).
    if (!$u && $game_code && preg_match('/^fu_[a-z0-9_]+$/', $game_code) && is_file(__DIR__ . '/assets/fu-logos/' . $game_code . '.svg')) {
        $u = 'assets/fu-logos/' . $game_code . '.svg';
    }
    if (!$u) return null;
    if (preg_match('#^https?://#i', $u)) {
        // Keep remote logos on the same origin. The proxy validates public hosts,
        // caches successful images, and avoids browser hotlink/referrer failures.
        return $prefix . 'image-proxy.php?url=' . urlencode($u);
    }
    return $prefix . ltrim($u, '/');
}

function image_url(?string $path, ?string $provider_fallback = null): ?string {
    $final_path = $path ?: $provider_fallback;
    if (!$final_path) return null;
    
    // If it's an external URL, just return it
    if (preg_match('#^https?://#i', $final_path)) return $final_path;
    
    
    // Check if the image path is missing the uploads/ prefix (sometimes happens on manual input)
    if (strpos($final_path, '/') === false && strpos($final_path, '.') !== false) {
        return 'uploads/services/' . $final_path;
    }

    // Profile photos are served through a small PHP proxy rather than a
    // direct static-file URL — see avatar-image.php for why (InfinityFree's
    // hotlink protection otherwise silently blocks the image).
    if (strpos($final_path, 'uploads/avatars/') === 0) {
        return 'avatar-image.php?f=' . rawurlencode(basename($final_path));
    }

    // Banners, game/product images and the site logo are also served through a
    // PHP script: static /uploads/ files can be blocked by the host's browser
    // check / hotlink protection in some browsers (image shows in one browser only).
    if (preg_match('#^uploads/(banners|services|products|site)/([^/\\\\?\#]+\.(?:jpg|jpeg|png|webp|gif))$#i', $final_path, $m) && strpos($m[2], '..') === false) {
        $full = __DIR__ . '/' . $final_path;
        $v = is_file($full) ? (int)@filemtime($full) : 0;
        return 'site-image.php?f=' . $m[1] . '/' . rawurlencode($m[2]) . ($v ? '&v=' . $v : '');
    }

    return $final_path; // relative path from site root, works from any page at root level
}

// Banner image source that never depends on how the host serves image files.
// Small local images are embedded straight into the page (data URI), so every
// browser shows them exactly like the HTML itself. Big files fall back to the
// site-image.php proxy; external URLs are used as they are.
function banner_image_src(?string $path): string {
    $path = trim((string)$path);
    if ($path === '') return '';
    if (preg_match('#^https?://#i', $path)) return $path;
    $rel = ltrim($path, '/');
    if (strpos($rel, 'uploads/') === 0 && strpos($rel, '..') === false) {
        $full = __DIR__ . '/' . $rel;
        $uploads = realpath(__DIR__ . '/uploads');
        $real = is_file($full) ? realpath($full) : false;
        if ($real && $uploads && strpos($real, $uploads) === 0) {
            $size = (int)@filesize($real);
            $mime = detect_image_mime($real);
            if ($size > 0 && $size <= 900 * 1024 && in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
                $data = @file_get_contents($real);
                if ($data !== false) return 'data:' . $mime . ';base64,' . base64_encode($data);
            }
        }
    }
    return (string)image_url($path);
}

// ==================== IMAGE: FILE UPLOAD OR PASTED URL ====================
// Copies a pasted remote image into our own uploads directory, so banners and
// other admin-managed images do not disappear when a temporary external URL
// expires or blocks hotlinking.
function download_image_url(string $url, string $subdir) {
    if (!preg_match('#^https?://#i', $url)) return false;
    $parts = parse_url($url);
    $host = strtolower((string)($parts['host'] ?? ''));
    if ($host === '') return false;

    $resolved_ip = gethostbyname($host);
    if (filter_var($resolved_ip, FILTER_VALIDATE_IP)) {
        $is_public = filter_var($resolved_ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        if (!$is_public) return false;
    }

    $body = false;
    $content_type = '';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'SFT-Topup-Banner/1.0',
            CURLOPT_HEADER => false,
        ]);
        $body = curl_exec($ch);
        $content_type = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);
    } else {
        $context = stream_context_create(['http' => ['timeout' => 20, 'follow_location' => 1, 'user_agent' => 'SFT-Topup-Banner/1.0']]);
        $body = @file_get_contents($url, false, $context);
    }

    if (!is_string($body) || $body === '' || strlen($body) > 5 * 1024 * 1024) return false;
    $tmp = tempnam(sys_get_temp_dir(), 'sft_img_');
    if (!$tmp || @file_put_contents($tmp, $body) === false) {
        if ($tmp) @unlink($tmp);
        return false;
    }

    $mime = detect_image_mime($tmp);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    if (!isset($allowed[$mime])) {
        @unlink($tmp);
        return false;
    }

    $dir = __DIR__ . '/uploads/' . trim($subdir, '/');
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        @unlink($tmp);
        return false;
    }
    $filename = bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
    $destination = $dir . '/' . $filename;
    if (!@rename($tmp, $destination)) {
        if (!@copy($tmp, $destination)) {
            @unlink($tmp);
            return false;
        }
        @unlink($tmp);
    }
    return 'uploads/' . trim($subdir, '/') . '/' . $filename;
}

// Shared helper for every admin form that lets the operator EITHER upload a
// file OR paste an image link (used by Products, Services, Banners).
// A file upload always takes priority. Returns a local uploads path, null when
// nothing was submitted, or false on validation/download failure.
function resolve_image_input(string $file_field, string $url_field, string $subdir) {
    $uploaded = upload_image($file_field, $subdir);
    if ($uploaded === false) {
        return false; // bad file (wrong type / too big)
    }
    if ($uploaded !== null) {
        return $uploaded; // a file was uploaded successfully
    }
    // No file uploaded — fall back to the pasted URL field, if any.
    $url = trim($_POST[$url_field] ?? '');
    if ($url === '') {
        return null; // nothing changed
    }
    return download_image_url($url, $subdir);
}

// ==================== RUPANTORPAY STATUS HELPER ====================
// RupantorPay's actual API response does not always match the exact
// lowercase strings ('success' / 'completed') that were hard-coded in
// success.php / webhook.php, so payments that WERE successful were being
// treated as still pending. This helper checks every place the status
// could appear, case-insensitively, against every value RupantorPay is
// known to send (COMPLETED, SUCCESS, SUCCESSFUL, PAID, etc).
function rupantor_is_paid(array $response): bool {
    $candidates = [
        $response['status'] ?? null,
        $response['payment_status'] ?? null,
        $response['transaction_status'] ?? null,
        $response['data']['status'] ?? null,
        $response['data']['payment_status'] ?? null,
    ];

    $success_values = ['success', 'completed', 'successful', 'paid', 'complete'];

    foreach ($candidates as $val) {
        if (is_string($val) && in_array(strtolower(trim($val)), $success_values, true)) {
            return true;
        }
    }
    return false;
}
// Alias kept so any legacy/RupantorPay-named references keep working.
function zinupay_is_paid(array $response): bool { return rupantor_is_paid($response); }

// True when this gateway transaction id was already used for a DIFFERENT
// deposit/order (stops one real payment being replayed to credit many).
function gateway_txn_in_use(string $txn, string $kind, int $self_id): bool {
    payment_security_schema_ready();
    $txn = trim($txn);
    if ($txn === '') return false;
    $q = db()->prepare('SELECT target_type,target_id FROM gateway_payment_claims WHERE transaction_id=? LIMIT 1');
    $q->execute([$txn]);
    $claim = $q->fetch();
    if (!$claim) return false;
    return !((string)$claim['target_type'] === $kind && (int)$claim['target_id'] === $self_id);
}

function rupantor_payload_matches_expected(array $response, float $expected_amount, string $expected_currency): bool {
    $expected_currency = strtoupper(trim($expected_currency)); $amounts=[]; $currencies=[];
    $walk=function($value) use (&$walk,&$amounts,&$currencies): void { if(!is_array($value))return; foreach($value as $key=>$item){$key_l=strtolower((string)$key); if(in_array($key_l,['paymentamount','payment_amount','amount','paid_amount'],true)&&is_numeric($item))$amounts[]=(float)$item; if(in_array($key_l,['currency','payment_currency','paymentcurrency'],true)&&is_string($item))$currencies[]=strtoupper(trim($item)); if(is_array($item))$walk($item);} };
    $walk($response);
    foreach($currencies as $currency) if($currency!==''&&$currency!==$expected_currency)return false;
    if(!$amounts)return false; // a payment confirmation with no amount is never trusted
    foreach($amounts as $amount) if(abs($amount-$expected_amount)>0.01)return false;
    return true;
}

// Log any gateway payload/response to a file for debugging (never fails silently)
function rupantor_log(string $label, $data): void {
    $json = json_encode($data);
    if (is_string($json) && strlen($json) > 4000) $json = substr($json, 0, 4000) . '…';
    $label = preg_replace('/[^A-Za-z0-9:_\-]/', '', $label);
    // .php extension + die() header: even if .htaccess is ignored the log cannot be read.
    $file = __DIR__ . '/webhook_log.php';
    if (!is_file($file)) @file_put_contents($file, "<?php http_response_code(404); exit; ?>\n");
    @file_put_contents($file, date('Y-m-d H:i:s') . " | $label | " . str_replace(["\r","\n"], ' ', (string)$json) . "\n", FILE_APPEND | LOCK_EX);
}

function sft_normalize_server_options(array $response): array {
    $servers = [];
    $seen = [];
    $collection_keys = [
        'servers', 'serveroptions', 'server_options', 'serverlist', 'server_list',
        'zones', 'zoneoptions', 'zone_options', 'regions', 'regionoptions',
        'options', 'choices', 'items', 'data'
    ];
    $meta_keys = ['success', 'message', 'status', 'http_code', 'error', 'errors'];
    $value_keys = [
        'value', 'serverid', 'server_id', 'servercode', 'server_code',
        'zoneid', 'zone_id', 'zonecode', 'zone_code', 'regionid',
        'region_id', 'regioncode', 'region_code', 'code', 'id', 'key', 'slug', 'server', 'zone', 'region'
    ];
    $label_keys = [
        'label', 'name', 'servername', 'server_name', 'zonename', 'zone_name',
        'regionname', 'region_name', 'title', 'description', 'displayname',
        'display_name', 'value', 'server', 'zone', 'region'
    ];

    $get_scalar = static function (array $row, array $keys) {
        foreach ($keys as $wanted) {
            foreach ($row as $actual => $value) {
                if (strcasecmp((string)$actual, $wanted) === 0 && is_scalar($value) && trim((string)$value) !== '') {
                    return trim((string)$value);
                }
            }
        }
        return '';
    };

    $append = static function ($value, $label) use (&$servers, &$seen): void {
        if (!is_scalar($value)) return;
        $value = trim((string)$value);
        $label = is_scalar($label) ? trim((string)$label) : '';
        if ($value === '') return;
        if ($label === '') $label = $value;
        $key = $value . "\0" . $label;
        if (isset($seen[$key])) return;
        $seen[$key] = true;
        $servers[] = ['value' => $value, 'label' => $label];
    };

    $walk = function ($node, string $map_key = '') use (&$walk, $collection_keys, $meta_keys, $value_keys, $label_keys, $get_scalar, $append): void {
        if (is_scalar($node)) {
            // Supports both keyed maps ({"1":"Asia"}) and arrays of plain
            // values (["Asia", "Europe"]).
            $append($map_key !== '' ? $map_key : (string)$node, (string)$node);
            return;
        }
        if (!is_array($node)) return;

        $is_list = function_exists('array_is_list') ? array_is_list($node) : (array_keys($node) === range(0, count($node) - 1));
        $direct_value = $get_scalar($node, $value_keys);
        $direct_label = $get_scalar($node, $label_keys);
        $has_direct_identity = $direct_value !== '' || $direct_label !== '';
        $has_container = false;

        foreach ($node as $key => $child) {
            $normalized = strtolower((string)$key);
            if (in_array($normalized, $collection_keys, true) && is_array($child)) {
                $has_container = true;
                $walk($child);
            }
        }

        if ($has_direct_identity && !$has_container) {
            $value = $direct_value !== '' ? $direct_value : ($map_key !== '' ? $map_key : $direct_label);
            $label = $direct_label !== '' ? $direct_label : $value;
            $append($value, $label);
            return;
        }

        if ($is_list) {
            foreach ($node as $child) $walk($child);
            return;
        }

        foreach ($node as $key => $child) {
            $key = (string)$key;
            $normalized_key = strtolower($key);
            if (in_array($normalized_key, $collection_keys, true) || in_array($normalized_key, $meta_keys, true)) continue;
            if (is_scalar($child)) {
                $append($key, (string)$child);
            } elseif (is_array($child)) {
                $walk($child, $key);
            }
        }
    };

    $walk($response);
    return $servers;
}

/**
 * Extract server-related fragments embedded in a game/product response. Some
 * provider revisions expose server choices from /server-options; others put
 * them inside the game or product payload. Never normalize an entire product
 * row as a server because that would turn price/name fields into fake options.
 */
function sft_extract_embedded_server_payloads(array $response): array {
    $payloads = [];
    $container_keys = [
        'servers', 'serveroptions', 'server_options', 'serverlist', 'server_list',
        'zones', 'zoneoptions', 'zone_options', 'regions', 'regionoptions',
        'region_options', 'serverchoices', 'server_choices'
    ];
    $server_field_keys = [
        'server', 'serverid', 'server_id', 'servercode', 'server_code',
        'servername', 'server_name', 'zone', 'zoneid', 'zone_id',
        'zonecode', 'zone_code', 'zonename', 'zone_name', 'region',
        'regionid', 'region_id', 'regioncode', 'region_code',
        'regionname', 'region_name'
    ];
    $walk = function ($node) use (&$walk, &$payloads, $container_keys, $server_field_keys): void {
        if (!is_array($node)) return;
        foreach ($node as $key => $child) {
            $normalized = strtolower((string)$key);
            if (in_array($normalized, $container_keys, true)) {
                $payloads[] = $child;
                continue;
            }
            if (is_array($child)) {
                $keys = array_map(static fn($value): string => strtolower((string)$value), array_keys($child));
                if (array_intersect($keys, $server_field_keys)) $payloads[] = $child;
                $walk($child);
            }
        }
    };
    $walk($response);
    return $payloads;
}

function sft_merge_server_options(array $groups): array {
    $merged = [];
    $seen = [];
    foreach ($groups as $group) {
        if (!is_array($group)) continue;
        foreach ($group as $server) {
            if (!is_array($server)) continue;
            $value = trim((string)($server['value'] ?? ''));
            $label = trim((string)($server['label'] ?? $value));
            if ($value === '') continue;
            $key = $value . "\0" . $label;
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            $merged[] = ['value' => $value, 'label' => $label];
        }
    }
    return $merged;
}

function pricing_total_cost(float $cost_usd, float $usd_rate, float $gateway_fee = 0, float $other_cost = 0): float {
    return round(($cost_usd * $usd_rate) + $gateway_fee + $other_cost, 2);
}

function pricing_selling_price(float $total_cost, string $mode, float $value): float {
    if ($mode === 'markup_percent') return round($total_cost * (1 + ($value / 100)), 2);
    if ($mode === 'profit_fixed') return round($total_cost + $value, 2);
    return round($value, 2);
}

/**
 * Pricing rule of ONE provider ('freeunipin' or 'bay2game'). Each provider can have its own dollar rate / markup;
 * anything not set for the provider falls back to the shared default_* settings (old behaviour).
 * Returns ['rate'=>, 'mode'=>, 'value'=>, 'gateway'=>, 'other'=>].
 */
function provider_pricing_rule(string $provider): array {
    $p = preg_replace('/[^a-z0-9_]/', '', strtolower($provider));
    $pick = function (string $suffix, string $fallback_key, string $fallback) use ($p): string {
        $v = get_setting('pp_' . $p . '_' . $suffix, '');
        return $v !== '' ? $v : get_setting($fallback_key, $fallback);
    };
    $mode = $pick('mode', 'default_pricing_mode', 'markup_percent');
    if (!in_array($mode, ['markup_percent', 'profit_fixed', 'fixed', 'price_fixed'], true)) $mode = 'markup_percent';
    return [
        'rate'    => max(0.0001, (float)$pick('rate', 'usd_rate', '120')),
        'mode'    => $mode,
        'value'   => max(0, (float)$pick('value', 'default_markup_value', '10')),
        'gateway' => max(0, (float)$pick('gateway', 'default_gateway_fee', '0')),
        'other'   => max(0, (float)$pick('other', 'default_other_cost', '0')),
    ];
}

function order_snapshot_from_product(array $product): array {
    $cost_usd = (float)($product['cost_usd'] ?? $product['provider_price'] ?? 0);
    $rate = (float)($product['dollar_rate'] ?? get_setting('usd_rate', '120'));
    $gateway_fee = (float)($product['gateway_fee'] ?? get_setting('default_gateway_fee', '0'));
    $other_cost = (float)($product['other_cost'] ?? get_setting('default_other_cost', '0'));
    $total = pricing_total_cost($cost_usd, $rate, $gateway_fee, $other_cost);
    return [
        'provider_cost_usd' => $cost_usd,
        'cost_dollar_rate' => $rate,
        'gateway_fee' => $gateway_fee,
        'other_cost' => $other_cost,
        'total_cost_bdt' => $total,
        'gross_profit' => round((float)$product['price'] - $total, 2),
        'profit_margin' => (float)$product['price'] > 0 ? round(((float)$product['price'] - $total) / (float)$product['price'] * 100, 4) : 0,
    ];
}

function wallet_ledger(PDO $pdo, int $user_id, ?int $order_id, float $amount, string $type, string $note, ?string $reference = null, ?string $idempotency_key = null): bool {
    if (!$pdo->inTransaction()) throw new RuntimeException('Wallet changes must run inside a database transaction');
    $amount = round($amount, 2);
    if ($user_id <= 0 || !is_finite($amount) || $amount == 0.0 || $type === '') throw new InvalidArgumentException('Invalid wallet transaction');
    if ($idempotency_key !== null) {
        $idempotency_key = trim($idempotency_key);
        if ($idempotency_key === '' || strlen($idempotency_key) > 191) throw new InvalidArgumentException('Invalid wallet idempotency key');
        try {
            $claim = $pdo->prepare('INSERT INTO wallet_action_claims (idempotency_key,user_id,action_type,claimed_at) VALUES (?,?,?,NOW())');
            $claim->execute([$idempotency_key, $user_id, $type]);
        } catch (PDOException $e) {
            if ((string)$e->getCode() === '23000') return false;
            throw $e;
        }
    }
    $stmt = $pdo->prepare('SELECT balance FROM users WHERE id=? FOR UPDATE');
    $stmt->execute([$user_id]);
    $before_raw = $stmt->fetchColumn();
    if ($before_raw === false) throw new RuntimeException('Wallet owner not found');
    $before = round((float)$before_raw, 2);
    $after = round($before + $amount, 2);
    if ($after < 0) throw new RuntimeException('Insufficient wallet balance');
    $stmt = $pdo->prepare('UPDATE users SET balance=ROUND(balance + ?, 2) WHERE id=?');
    $stmt->execute([number_format($amount, 2, '.', ''), $user_id]);
    if ($stmt->rowCount() !== 1) throw new RuntimeException('Wallet update failed');
    $stmt = $pdo->prepare('SELECT balance FROM users WHERE id=? FOR UPDATE');
    $stmt->execute([$user_id]);
    $after = round((float)$stmt->fetchColumn(), 2);
    $stmt = $pdo->prepare('INSERT INTO wallet_transactions (user_id,order_id,type,amount,balance_before,balance_after,note,reference) VALUES (?,?,?,?,?,?,?,?)');
    $stmt->execute([$user_id,$order_id,$type,number_format($amount,2,'.',''),number_format($before,2,'.',''),number_format($after,2,'.',''),$note,$reference]);
    return true;
}

function credit_deposit_to_wallet(int $deposit_id, ?string $transaction_id = null): array {
    $transaction_id = trim((string)$transaction_id);
    if (!preg_match('/^[A-Za-z0-9_\-]{4,128}$/', $transaction_id)) {
        return ['success'=>false,'message'=>'Missing or invalid gateway transaction ID'];
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM deposits WHERE id=? FOR UPDATE');
        $stmt->execute([$deposit_id]);
        $deposit = $stmt->fetch();
        if (!$deposit) { $pdo->rollBack(); return ['success'=>false,'message'=>'Deposit not found']; }
        if (($deposit['status'] ?? '') === 'paid') {
            // Never accept a different transaction for an already-paid deposit.
            if (!empty($deposit['transaction_id']) && !hash_equals((string)$deposit['transaction_id'], $transaction_id)) {
                $pdo->commit();
                return ['success'=>false,'message'=>'Deposit already paid with another transaction'];
            }
            $pdo->commit();
            return ['success'=>true,'already_paid'=>true,'deposit'=>$deposit];
        }
        if (($deposit['status'] ?? '') !== 'awaiting_payment') {
            $pdo->commit();
            return ['success'=>false,'message'=>'Deposit is not payable'];
        }

        // Atomic, database-enforced single-use claim. This closes the replay
        // race between a pre-check and the actual wallet credit.
        if (!claim_gateway_transaction($pdo, $transaction_id, 'deposit', $deposit_id)) {
            $pdo->commit();
            return ['success'=>false,'message'=>'Gateway transaction already used'];
        }

        $stmt = $pdo->prepare("UPDATE deposits SET status='paid', transaction_id=?, paid_at=COALESCE(paid_at,NOW()) WHERE id=? AND status='awaiting_payment'");
        $stmt->execute([$transaction_id, $deposit_id]);
        if ($stmt->rowCount() !== 1) {
            $pdo->rollBack();
            return ['success'=>false,'message'=>'Deposit state changed; please retry'];
        }
        $currency = currency_name((string)($deposit['currency'] ?? 'BDT'));
        $credit_bdt = round((float)($deposit['amount_bdt'] ?? to_bdt((float)$deposit['amount'], $currency, (float)($deposit['exchange_rate'] ?? currency_rate($currency)))), 2);
        if ($credit_bdt <= 0) {
            $pdo->rollBack();
            return ['success'=>false,'message'=>'Invalid deposit amount'];
        }

        // A friend paid a "pay for me" order with USDT: this deposit is tied to that ORDER,
        // so mark the order paid instead of crediting the wallet. If the order can no longer
        // be paid (e.g. it was paid another way meanwhile), fall back to crediting the
        // requester's wallet so the friend's money is never lost.
        $paid_order_id = 0;
        $target_order = (int)($deposit['target_order_id'] ?? 0);
        if ($target_order > 0) {
            $o = $pdo->prepare('SELECT id,payment_status,amount FROM orders WHERE id=? FOR UPDATE');
            $o->execute([$target_order]);
            $order_row = $o->fetch();
            if ($order_row && ($order_row['payment_status'] ?? '') === 'unpaid' && abs((float)$order_row['amount'] - $credit_bdt) < 0.015) {
                $u = $pdo->prepare("UPDATE orders SET status='pending',payment_status='paid',transaction_id=?,paid_at=COALESCE(paid_at,NOW()) WHERE id=? AND payment_status='unpaid'");
                $u->execute([$transaction_id, $target_order]);
                if ($u->rowCount() === 1) $paid_order_id = $target_order;
            }
        }
        if ($paid_order_id === 0) {
            if (!wallet_ledger($pdo, (int)$deposit['user_id'], null, $credit_bdt, 'deposit', 'Gateway deposit ('.$currency.')', (string)$deposit['reference'], 'deposit:' . $deposit_id . ':credit')) throw new RuntimeException('Deposit wallet credit already applied');
        }
        $pdo->commit();

        if ($paid_order_id > 0) {
            if (function_exists('growth_redeem_order_coupon_if_any')) { try { growth_redeem_order_coupon_if_any($paid_order_id); } catch (Throwable $e) {} }
            if (function_exists('pay_request_after_paid')) { try { pay_request_after_paid($paid_order_id); } catch (Throwable $e) {} }
            try {
                $ou = $pdo->prepare('SELECT user_id,amount FROM orders WHERE id=?');
                $ou->execute([$paid_order_id]);
                $orow = $ou->fetch();
                if ($orow) {
                    $hold = false;
                    if (function_exists('fraud_apply_order')) { $fr = fraud_apply_order($paid_order_id, (int)$orow['user_id'], (float)$orow['amount']); $hold = !empty($fr['hold']); }
                    if (!$hold) provider_submit_order($paid_order_id);
                }
            } catch (Throwable $e) { error_log('usdt friend order submit: ' . $e->getMessage()); }
            return ['success'=>true,'credited'=>true,'order_paid'=>true,'credit_bdt'=>$credit_bdt,'deposit'=>$deposit];
        }
        if ($target_order > 0 && function_exists('telegram_notify_admin')) {
            try { telegram_notify_admin("⚠️ <b>USDT payment for an already-paid pay-link order</b>\nDeposit: " . $deposit['reference'] . "\nAmount: ৳" . number_format($credit_bdt, 2) . "\nIt was credited to the requester's wallet instead. Please check/refund if needed."); } catch (Throwable $e) {}
        }
        if (function_exists('growth_apply_deposit_bonus')) { try { growth_apply_deposit_bonus($deposit_id); } catch (Throwable $e) {} }
        return ['success'=>true,'credited'=>true,'credit_bdt'=>$credit_bdt,'deposit'=>$deposit];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['success'=>false,'message'=>'Wallet credit failed'];
    }
}

function mark_gateway_order_paid(int $order_id, ?string $transaction_id = null): bool {
    $transaction_id = trim((string)$transaction_id);
    if (!preg_match('/^[A-Za-z0-9_\-]{4,128}$/', $transaction_id)) return false;
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT id,payment_status,transaction_id FROM orders WHERE id=? FOR UPDATE');
        $stmt->execute([$order_id]);
        $order = $stmt->fetch();
        if (!$order) { $pdo->rollBack(); return false; }
        if (($order['payment_status'] ?? '') === 'paid') {
            $ok = !empty($order['transaction_id']) && hash_equals((string)$order['transaction_id'], $transaction_id);
            $pdo->commit();
            return $ok;
        }
        if (($order['payment_status'] ?? '') !== 'unpaid') { $pdo->commit(); return false; }
        if (!claim_gateway_transaction($pdo, $transaction_id, 'order', $order_id)) {
            $pdo->commit();
            return false;
        }
        $stmt = $pdo->prepare("UPDATE orders SET status='pending',payment_status='paid',transaction_id=?,paid_at=COALESCE(paid_at,NOW()) WHERE id=? AND payment_status='unpaid'");
        $stmt->execute([$transaction_id, $order_id]);
        if ($stmt->rowCount() !== 1) { $pdo->rollBack(); return false; }
        $pdo->commit();
        if (function_exists('growth_redeem_order_coupon_if_any')) { try { growth_redeem_order_coupon_if_any($order_id); } catch (Throwable $e) {} }
        // A friend paid through a "pay for me" link: mark the request paid + tell the requester.
        if (function_exists('pay_request_after_paid')) { try { pay_request_after_paid($order_id); } catch (Throwable $e) {} }
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return false;
    }
}

function refund_order_to_wallet(int $order_id, string $reason): bool {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
        $stmt->execute([$order_id]);
        $order = $stmt->fetch();
        if (!$order || $order['refunded_at']) { $pdo->commit(); return false; }
        // Gateway/card/USDT payments were collected outside our wallet. Never
        // credit the wallet for those orders: the external payment must be
        // reversed separately, otherwise the customer gets a double refund.
        if (!in_array((string)($order['payment_method'] ?? ''), ['wallet', 'squad'], true)) {
            $pdo->commit();
            return false;
        }
        // A squad order was paid from the squad's shared pool, so a failed delivery
        // puts the money back in the pool (not in the buyer's own wallet).
        $squad = function_exists('squad_for_order') ? squad_for_order($pdo, $order_id) : null;
        if ($squad && ($squad['status'] ?? '') === 'active') {
            if (!squad_ledger_apply($pdo, (int)$squad['id'], (int)$order['user_id'], (float)$order['amount'], 'refund', 'Order refunded: ' . $order['order_no'], $order_id, 'order:' . $order_id . ':squad_refund')) { $pdo->rollBack(); return false; }
            $stmt = $pdo->prepare("UPDATE orders SET status='refunded', fulfillment_status='refunded', refunded_at=NOW(), refund_note=? WHERE id=?");
            $stmt->execute([$reason, $order_id]);
            $pdo->commit();
            return true;
        }
        // A gift order was paid by the SENDER's wallet, so a failed delivery must
        // return the money to the sender -- not to the friend who claimed it.
        $refund_to = (int)$order['user_id'];
        $gift_sender = 0;
        try {
            $g = $pdo->prepare('SELECT sender_user_id FROM gift_links WHERE claimed_order_id = ? LIMIT 1');
            $g->execute([$order_id]);
            $gift_sender = (int)$g->fetchColumn();
        } catch (Throwable $e) { $gift_sender = 0; }
        if ($gift_sender > 0) { $refund_to = $gift_sender; $reason = 'Gift order failed - returned to sender. ' . $reason; }
        if (!wallet_ledger($pdo, $refund_to, $order_id, (float)$order['amount'], 'refund', $reason, $order['order_no'], 'order:' . $order_id . ':refund')) { $pdo->rollBack(); return false; }
        $stmt = $pdo->prepare("UPDATE orders SET status='refunded', fulfillment_status='refunded', refunded_at=NOW(), refund_note=? WHERE id=?");
        $stmt->execute([$reason, $order_id]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return false;
    }
}

// Record an external gateway refund without adding money to the SFT wallet.
// The actual gateway refund must be completed by the merchant/admin first.
function mark_gateway_order_refunded(int $order_id, string $reason): bool {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT payment_method, payment_status, refunded_at FROM orders WHERE id=? FOR UPDATE');
        $stmt->execute([$order_id]);
        $order = $stmt->fetch();
        if (!$order || ($order['payment_method'] ?? '') !== 'gateway' || ($order['payment_status'] ?? '') !== 'paid' || !empty($order['refunded_at'])) {
            $pdo->commit();
            return false;
        }
        $stmt = $pdo->prepare("UPDATE orders SET status='refunded', payment_status='refunded', fulfillment_status='refunded', refunded_at=NOW(), refund_note=? WHERE id=? AND payment_method='gateway' AND payment_status='paid' AND refunded_at IS NULL");
        $stmt->execute([mb_substr($reason, 0, 1000), $order_id]);
        if ($stmt->rowCount() !== 1) { $pdo->rollBack(); return false; }
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return false;
    }
}

function provider_update_from_response(int $order_id, array $response, bool $final_callback = false): void {
    $data = $response;
    foreach (['data', 'result', 'response', 'payload'] as $container) {
        $is_list = function_exists('array_is_list') ? array_is_list($response[$container] ?? []) : false;
        if (isset($response[$container]) && is_array($response[$container]) && !$is_list) {
            $data = $response[$container];
            break;
        }
    }
    $field = static function (array $row, array $keys, $default = null) {
        foreach ($keys as $wanted) {
            foreach ($row as $actual => $value) {
                if (strcasecmp((string)$actual, (string)$wanted) === 0 && $value !== '') return $value;
            }
        }
        return $default;
    };
    $status = provider_normalize_status((string)$field($data, ['status', 'state', 'order_status', 'fulfillment_status'], $field($response, ['status', 'state'], 'pending')));
    $provider_order_id = $field($data, ['provider_order_id', 'providerOrderId', 'order_id', 'orderId', 'job_id', 'jobId', '_id']);
    if ($provider_order_id === '') $provider_order_id = null;
    $reference = $field($data, ['reference', 'provider_reference', 'providerReference', 'transaction_id', 'transactionId']);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Lock the order so duplicate/late provider callbacks cannot race.
        $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
        $stmt->execute([$order_id]);
        $order = $stmt->fetch();
        if (!$order) { $pdo->rollBack(); return; }

        $local_status = $status === 'successful' ? 'completed' : ($status === 'failed' ? 'failed' : 'processing');
        $current = (string)($order['fulfillment_status'] ?? 'pending');
        // A provider callback/recheck cannot turn an unpaid or refunded order
        // into a completed delivery, even if the provider reports success.
        if ($local_status === 'completed' && (($order['payment_status'] ?? '') !== 'paid' || !empty($order['refunded_at']))) {
            $pdo->commit();
            return;
        }
        // Never let a late/duplicate failure move an already completed order
        // backwards. A successful callback may still recover a prior failure.
        if ($current === 'completed' && $local_status !== 'completed') {
            $pdo->commit();
            return;
        }
        if ($current === 'refunded') {
            $pdo->commit();
            return;
        }

        $stmt = $pdo->prepare('UPDATE orders SET provider_status=?, provider_order_id=COALESCE(?, provider_order_id), provider_reference=COALESCE(?, provider_reference), fulfillment_status=?, status=?, completed_at=IF(?="completed", NOW(), completed_at), webhook_received_at=IF(?, NOW(), webhook_received_at) WHERE id=?');
        $stmt->execute([$status, $provider_order_id, $reference, $local_status, $local_status, $local_status, $final_callback ? 1 : 0, $order_id]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return;
    }
    if ($local_status === 'completed' && function_exists('growth_on_order_completed')) {
        try { growth_on_order_completed($order_id); } catch (Throwable $e) {}
    }
    if ($status === 'failed' && !$order['refunded_at']) {
        if (($order['payment_method'] ?? '') === 'wallet' && ($order['payment_status'] ?? '') === 'paid') {
            refund_order_to_wallet($order_id, 'Top-up failed at the provider; amount returned to wallet automatically');
        } else {
            db()->prepare("UPDATE orders SET refund_note='Provider failed; manual gateway refund required' WHERE id=?")->execute([$order_id]);
        }
    }
}

function provider_submit_order_raw(int $order_id): array {
    $stmt = db()->prepare('SELECT o.*, p.provider_product_id, p.provider_pack, s.provider_game_code, s.provider_name AS service_provider, p.cost_usd, p.dollar_rate, p.gateway_fee, p.other_cost FROM orders o JOIN products p ON p.id=o.product_id JOIN services s ON s.id=o.service_id WHERE o.id=?');
    $stmt->execute([$order_id]);
    $order = $stmt->fetch();
    if (!$order) return ['success' => false, 'message' => 'Order not found'];
    // Games that belong to the second provider (Free Unipin) are fulfilled there; every caller of
    // this function therefore keeps working unchanged for both providers.
    // Safety net: an order that is not paid (e.g. an unpaid gateway order, or a wrong click in admin) is never sent to a provider.
    if (($order['payment_status'] ?? '') !== 'paid') return ['success' => false, 'message' => 'Order is not paid yet, so it was not sent to the provider'];
    if (($order['service_provider'] ?? '') === 'freeunipin') return freeunipin_submit_order($order_id);
    if (($order['service_provider'] ?? '') === 'bay2game') return bay2game_submit_order($order_id);
    if (($order['service_provider'] ?? '') === 'zbrlike') return zbrlike_submit_order($order_id);
    if ($order['provider_order_id'] || in_array($order['fulfillment_status'], ['completed', 'processing', 'refunded'], true)) return ['success' => true, 'message' => 'Already submitted', 'data' => $order];
    return ['success' => false, 'message' => 'Product has no supported provider'];
}


// Public entry point used everywhere. Runs the real submit, and when the provider definitively
// did NOT take the order (rejected / not configured / could not be claimed) it makes sure the
// customer is never left charged for nothing:
//   - wallet / squad orders  -> automatic refund (so the user can safely retry, no double charge)
//   - gateway orders         -> flagged for the admin (manual gateway refund) + Telegram alert
// "Unknown" outcomes (timeouts) are NOT touched: the provider.php code keeps them in "processing".
// Pass $auto_refund=false for an admin pressing "Submit" by hand.
function provider_submit_order(int $order_id, bool $auto_refund = true): array {
    $res = provider_submit_order_raw($order_id);
    if (!empty($res['success']) || !$auto_refund) return $res;
    try { provider_handle_submit_failure($order_id, (string)($res['message'] ?? 'Provider error')); } catch (Throwable $e) { error_log('provider_handle_submit_failure: ' . $e->getMessage()); }
    return $res;
}

function provider_handle_submit_failure(int $order_id, string $message): void {
    $st = db()->prepare('SELECT * FROM orders WHERE id=?');
    $st->execute([$order_id]);
    $o = $st->fetch();
    if (!$o || !empty($o['refunded_at']) || ($o['payment_status'] ?? '') !== 'paid') return;
    // Possibly delivered / being delivered: never refund these automatically.
    if (!empty($o['provider_order_id']) || in_array((string)($o['fulfillment_status'] ?? ''), ['completed', 'processing', 'refunded'], true)) return;
    // Product handled by hand (no API provider): leave it for the admin, it is not a failure.
    if (stripos($message, 'no supported provider') !== false) return;

    $short = mb_substr($message, 0, 480);
    if (($o['payment_method'] ?? '') === 'wallet') {
        db()->prepare("UPDATE orders SET status='failed', fulfillment_status='failed', provider_last_error=? WHERE id=? AND refunded_at IS NULL AND fulfillment_status NOT IN ('completed','processing')")
            ->execute([$short, $order_id]);
        refund_order_to_wallet($order_id, $short . ' - automatic refund');
        return;
    }
    // Gateway-paid (incl. friend pay links): the money is outside the wallet, so tell the admin once.
    if (trim((string)($o['refund_note'] ?? '')) === '') {
        db()->prepare("UPDATE orders SET provider_last_error=?, refund_note='Provider could not take the order; resubmit it or refund the gateway payment manually' WHERE id=?")->execute([$short, $order_id]);
        if (function_exists('telegram_notify_admin')) {
            try { telegram_notify_admin("⚠️ <b>Paid order not delivered</b>\nOrder: " . $o['order_no'] . "\nAmount: ৳" . number_format((float)$o['amount'], 2) . "\nReason: " . $short . "\nResubmit it or refund the gateway payment."); } catch (Throwable $e) {}
        }
    }
}

// ==================== TUTORIAL VIDEO EMBEDS ====================
// Renders a YouTube / Facebook / TikTok (or any other) video link as an
// embedded player where a clean public embed exists, falling back to a
// plain "Watch Video" link card for anything else. No API keys needed.
function render_tutorial_video_embed(string $url): string {
    // Implemented in includes/features.php (YouTube / Facebook / TikTok / direct video / fallback card).
    return tutorial_embed_html($url);
}

// Schema DDL runs once per container (flag in temp dir), not on every
// request: dozens of ALTER/CREATE round-trips to TiDB made pages ~2s slower.
$sft_schema_flag = rtrim(sys_get_temp_dir(), '/\\') . '/sft_schema_ready_' . md5(__DIR__) . '.flag';
$sft_schema_done = is_file($sft_schema_flag);
if (!$sft_schema_done) {
    user_account_schema_ready();
    stock_notify_schema_ready();
    payment_security_schema_ready();
}

// ==================== GROWTH FEATURES (referral / coupon / wishlist / badges / spin) ====================
require_once __DIR__ . '/includes/growth.php';
if (!$sft_schema_done) growth_schema_ready();
capture_referral_cookie();

// ==================== PWA ICON / MUSIC LIBRARY / VIDEO HELPERS ====================
require_once __DIR__ . '/includes/features.php';
require_once __DIR__ . '/includes/pro.php';
require_once __DIR__ . '/includes/social.php';
require_once __DIR__ . '/includes/freeunipin.php';
require_once __DIR__ . '/includes/bay2game.php';
require_once __DIR__ . '/includes/zbrlike.php';
require_once __DIR__ . '/includes/usdt.php';
require_once __DIR__ . '/includes/webpush.php';
require_once __DIR__ . '/includes/pay-logos.php';
require_once __DIR__ . '/includes/pay-help.php';
try { if (!$sft_schema_done) usdt_schema_ready(); if (!$sft_schema_done) @file_put_contents($sft_schema_flag, (string)time()); } catch (Throwable $e) { error_log('usdt schema: ' . $e->getMessage()); }

// ==================== WEBSITE MAINTENANCE MODE ====================
function maintenance_mode_enabled(): bool {
    static $enabled = null;
    if ($enabled !== null) return $enabled;
    try { $enabled = get_setting('maintenance_mode', '0') === '1'; }
    catch (Throwable $e) { $enabled = false; }
    return $enabled;
}
function enforce_maintenance_mode(): void {
    if (!maintenance_mode_enabled()) return;
    $script = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $path = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    // Admin stays available so the owner can turn the site back on. Webhooks,
    // cron and essential PWA metadata also remain available during a shutdown.
    $admin_request = strpos($path, '/' . ADMIN_DIR . '/') !== false;
    $allowed = $admin_request || in_array($script, [
        'maintenance.php', 'webhook.php', 'freeunipin-webhook.php', 'bay2game-webhook.php',
        'cron-sync.php', 'sw.php', 'manifest.php', 'site-image.php', 'image-proxy.php',
        'pwa-icon.php', 'music-file.php', 'captcha.php'
    ], true);
    if ($allowed || headers_sent()) return;
    http_response_code(503);
    header('Retry-After: 3600');
    header('Content-Type: text/html; charset=utf-8');
    require __DIR__ . '/maintenance.php';
    exit;
}
enforce_maintenance_mode();
?>
