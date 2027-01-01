<?php
require 'config.php';

// Buffer everything so a stray PHP notice / whitespace can never corrupt the JSON the browser expects.
ob_start();

function fb_json(array $payload, int $status = 200): void {
    while (ob_get_level() > 0) { ob_end_clean(); }
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($payload);
    exit;
}

function fb_base64url_decode(string $data): string {
    $b64 = strtr($data, '-_', '+/');
    $pad = strlen($b64) % 4;
    if ($pad) $b64 .= str_repeat('=', 4 - $pad);
    $out = base64_decode($b64, true);
    return $out === false ? '' : $out;
}

// Google's signing keys change rarely; cache them so a login does not depend on an outbound
// request every single time (many free hosts block or slow down outbound connections).
function fb_public_keys(): ?array {
    $urls = [
        'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com',
        'https://www.googleapis.com/service_accounts/v1/metadata/x509/securetoken@system.gserviceaccount.com',
    ];
    // Two cache locations: the system temp dir may be wiped by the host at any time,
    // so a copy also lives next to the code (includes/ is protected by .htaccess).
    $cacheFiles = [
        rtrim(sys_get_temp_dir(), '/\\') . '/sft_firebase_keys_' . md5(__DIR__) . '.json',
        __DIR__ . '/includes/.fb_keys_cache.json',
    ];

    $cached = null;
    foreach ($cacheFiles as $cacheFile) {
        if (!is_file($cacheFile)) continue;
        $decoded = json_decode((string)@file_get_contents($cacheFile), true);
        if (is_array($decoded) && isset($decoded['keys'], $decoded['at']) && is_array($decoded['keys'])) {
            if (!$cached || (int)$decoded['at'] > (int)$cached['at']) $cached = $decoded;
        }
    }
    if ($cached && time() - (int)$cached['at'] < 6 * 3600) return $cached['keys'];

    $keys = null;
    foreach ($urls as $url) {
        $body = '';
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10, CURLOPT_FOLLOWLOCATION => true,
            ]);
            $body = (string)curl_exec($ch);
            curl_close($ch);
        }
        if ($body === '' && ini_get('allow_url_fopen')) {
            $ctx = stream_context_create(['http' => ['timeout' => 10]]);
            $body = (string)@file_get_contents($url, false, $ctx);
        }
        $decodedKeys = json_decode($body, true);
        if (is_array($decodedKeys) && $decodedKeys) { $keys = $decodedKeys; break; }
    }
    if ($keys) {
        $payload = json_encode(['at' => time(), 'keys' => $keys]);
        foreach ($cacheFiles as $cacheFile) { @file_put_contents($cacheFile, $payload, LOCK_EX); }
        return $keys;
    }
    // Could not refresh: an older cached copy is still valid for verifying signatures.
    return $cached ? $cached['keys'] : null;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    fb_json(['success' => false, 'message' => 'Invalid request method'], 405);
}

// Per-IP throttle (separate from the password-login throttle).
try {
    if (!throttle_allowed('google_login', 20, 600)) {
        fb_json(['success' => false, 'message' => 'Too many attempts. Please wait a few minutes and try again.'], 429);
    }
    throttle_hit('google_login', 600);
} catch (Throwable $e) { /* throttle table problems must not block login */ }

$input = json_decode((string)file_get_contents('php://input'), true);
$idToken = is_array($input) ? (string)($input['idToken'] ?? '') : '';
if ($idToken === '') {
    fb_json(['success' => false, 'message' => 'Token is missing']);
}

// Where to send the user afterwards (same whitelist pattern as safe_redirect_target()).
$redirectTo = 'account.php';
$wantedRedirect = is_array($input) ? (string)($input['redirect'] ?? '') : '';
if ($wantedRedirect !== '' && preg_match('~^[a-zA-Z0-9_\-]+\.php(\?[a-zA-Z0-9_\-\.=&%]*)?$~', $wantedRedirect)) {
    $redirectTo = $wantedRedirect;
}

// 1. Parse the JWT
$tokenParts = explode('.', $idToken);
if (count($tokenParts) !== 3) {
    fb_json(['success' => false, 'message' => 'Invalid token format']);
}
$header  = json_decode(fb_base64url_decode($tokenParts[0]), true);
$payload = json_decode(fb_base64url_decode($tokenParts[1]), true);
if (!is_array($header) || !is_array($payload)) {
    fb_json(['success' => false, 'message' => 'Invalid token format']);
}
if (($header['alg'] ?? '') !== 'RS256') {
    fb_json(['success' => false, 'message' => 'Invalid token algorithm']);
}

// 2. Public keys (cached)
$publicKeys = fb_public_keys();
if (!$publicKeys) {
    error_log('firebase-login: could not fetch Google public keys (outbound HTTPS blocked?)');
    fb_json(['success' => false, 'message' => 'Server could not reach Google to verify your login. Please try again in a minute.']);
}
$kid = (string)($header['kid'] ?? '');
if ($kid === '' || !isset($publicKeys[$kid])) {
    fb_json(['success' => false, 'message' => 'Invalid token signature key']);
}

// 3. Signature
$verified = openssl_verify($tokenParts[0] . '.' . $tokenParts[1], fb_base64url_decode($tokenParts[2]), $publicKeys[$kid], OPENSSL_ALGO_SHA256);
if ($verified !== 1) {
    fb_json(['success' => false, 'message' => 'Invalid token signature']);
}

// 4. Claims
$projectId = 'sft-topup';
$now = time();
if (!isset($payload['exp']) || (int)$payload['exp'] < $now) {
    fb_json(['success' => false, 'message' => 'Token has expired']);
}
if (!isset($payload['iat']) || (int)$payload['iat'] > $now + 300) {
    fb_json(['success' => false, 'message' => 'Token issued in the future. Check your phone date/time.']);
}
if (($payload['aud'] ?? '') !== $projectId) {
    fb_json(['success' => false, 'message' => 'Invalid audience']);
}
if (($payload['iss'] ?? '') !== 'https://securetoken.google.com/' . $projectId) {
    fb_json(['success' => false, 'message' => 'Invalid issuer']);
}
if (empty($payload['sub'])) {
    fb_json(['success' => false, 'message' => 'Invalid subject (UID)']);
}
if (empty($payload['email']) || !is_string($payload['email'])) {
    fb_json(['success' => false, 'message' => 'Email not found in Google account']);
}
// Only trust an email Google has verified (prevents account takeover through unverified sign-ups).
if (($payload['email_verified'] ?? false) !== true) {
    fb_json(['success' => false, 'message' => 'Your Google email is not verified.']);
}

$email = strtolower(trim($payload['email']));

// Admin Google sign-in: only Saif's main Gmail may enter the admin panel.
if (!empty($input['admin'])) {
    $allowed = array_filter(array_map(fn($v) => strtolower(trim($v)), explode(',', (string)(getenv('ADMIN_GOOGLE_EMAILS') ?: 'saifkhan1363.com@gmail.com'))));
    if (!in_array($email, $allowed, true)) {
        fb_json(['success' => false, 'message' => 'This Google account is not allowed in the admin panel.'], 403);
    }
    try {
        $admin = db()->query("SELECT id, username FROM admins ORDER BY id ASC LIMIT 1")->fetch();
        if (!$admin) fb_json(['success' => false, 'message' => 'No admin account exists yet.'], 500);
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int)$admin['id'];
        $_SESSION['admin_last_seen'] = time();
        $_SESSION['admin_username'] = (string)$admin['username'];
        remember_admin_login((int)$admin['id'], (string)$admin['username']);
        fb_json(['success' => true, 'message' => 'Admin logged in', 'redirect' => '/' . ADMIN_DIR . '/index.php']);
    } catch (Throwable $e) {
        error_log('firebase admin login failed: ' . $e->getMessage());
        fb_json(['success' => false, 'message' => 'Admin login failed. Please try again.'], 500);
    }
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
    fb_json(['success' => false, 'message' => 'Invalid email address']);
}
$name = trim((string)($payload['name'] ?? ''));
if ($name === '') $name = 'Google User';
$name = mb_substr($name, 0, 80);

try {
    $stmt = db()->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && (int)($user['account_status'] ?? 1) !== 1) {
        fb_json(['success' => false, 'message' => 'Your account is currently blocked. Please contact support.'], 403);
    }

    if ($user && array_key_exists('email_verified', $user) && (int)$user['email_verified'] !== 1) {
        // Email sign-up that never finished verifying: Google has now proven ownership, so claim it.
        // The old password was typed by whoever filled the form (maybe someone else) -> replace it.
        $claim_pw = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
        db()->prepare("UPDATE users SET email_verified = 1, password = ?, remember_token_hash = NULL, remember_expires_at = NULL WHERE id = ?")
            ->execute([$claim_pw, (int)$user['id']]);
        try {
            db()->prepare("UPDATE email_auth_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL")->execute([(int)$user['id']]);
        } catch (Throwable $e) { error_log('firebase-login tokens: ' . $e->getMessage()); }
        try {
            ensure_user_referral_code((int)$user['id']);
            attach_referral_on_signup((int)$user['id']);
            if (function_exists('growth_notify')) {
                growth_notify((int)$user['id'], 'welcome', 'Welcome to ' . (string)get_setting('site_name', 'SFT TOPUP') . '! 🎉', 'Your account is now verified. Add money to your wallet and top up your favourite games instantly.', 'index.php');
            }
        } catch (Throwable $e) { error_log('firebase-login claim extras: ' . $e->getMessage()); }
        $user['email_verified'] = 1;
    }

    if ($user) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['show_login_welcome'] = true;
        remember_user_login((int)$user['id']);
        unset($_SESSION['reg_credentials'], $_SESSION['reg_user_id']);
        if (empty($user['name']) && $name !== 'Google User') {
            db()->prepare("UPDATE users SET name = ? WHERE id = ?")->execute([$name, $user['id']]);
        }
        fb_json(['success' => true, 'message' => 'Logged in successfully', 'redirect' => $redirectTo]);
    }

    // New account. users.support_pin is CHAR(4), so it must be exactly 4 digits
    // (the old 6-digit value was silently truncated, or rejected on strict MySQL).
    $hashed = password_hash(bin2hex(random_bytes(10)), PASSWORD_DEFAULT);
    $support_pin = str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    $new_user_id = 0;
    try {
        db()->prepare("INSERT INTO users (name, phone, email, password, support_pin, balance, created_at, reg_ip, email_verified) VALUES (?, '', ?, ?, ?, 0, NOW(), ?, 1)")
            ->execute([$name, $email, $hashed, $support_pin, fraud_client_ip()]);
        $new_user_id = (int)db()->lastInsertId();
    } catch (PDOException $e) {
        // Two quick taps can race: if the account now exists, simply log into it.
        if ((string)$e->getCode() === '23000') {
            $stmt = db()->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $new_user_id = (int)$stmt->fetchColumn();
        }
        if ($new_user_id <= 0) throw $e;
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = $new_user_id;
    $_SESSION['show_login_welcome'] = true;
    remember_user_login($new_user_id);
    unset($_SESSION['reg_credentials'], $_SESSION['reg_user_id']);
    try {
        ensure_user_referral_code($new_user_id);
        attach_referral_on_signup($new_user_id);
        if (function_exists('growth_notify')) {
            growth_notify($new_user_id, 'welcome', 'Welcome to ' . (string)get_setting('site_name', 'SFT TOPUP') . '! 🎉', 'Hi ' . $name . ', your account is ready. Add money to your wallet and top up your favourite games instantly. Need help? Our support team is always here for you.', 'index.php');
        }
    } catch (Throwable $e) { error_log('firebase-login new-user extras: ' . $e->getMessage()); }

    fb_json(['success' => true, 'message' => 'Account created successfully', 'redirect' => $redirectTo]);
} catch (Throwable $e) {
    error_log('firebase-login failed: ' . $e->getMessage());
    fb_json(['success' => false, 'message' => 'Something went wrong. Please try again in a moment.']);
}
