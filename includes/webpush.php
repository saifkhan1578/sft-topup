<?php
// ============================================================================
// Web Push (works when the site is CLOSED)
// ----------------------------------------------------------------------------
// - Pure PHP, no Composer. Needs only the openssl + curl extensions.
// - VAPID keys are generated once, on first use, and kept in the `settings` table.
// - The push message carries NO payload. It only wakes the service worker, which
//   then asks notifications.php?ajax=push_feed for the real text. That avoids the
//   payload-encryption code that most shared hosts cannot run, and it keeps the
//   notification text out of the push provider's servers.
// - If anything is missing (openssl/curl, no subscriptions) every function
//   quietly does nothing, so the normal in-site alerts keep working.
// ============================================================================

function push_b64u(string $bin): string {
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function push_b64u_decode(string $s): string {
    return (string)base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4));
}

function push_supported(): bool {
    return function_exists('openssl_pkey_new') && function_exists('openssl_sign') && function_exists('curl_init');
}

function push_ensure_tables(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS push_subscriptions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            endpoint_hash CHAR(64) NOT NULL,
            endpoint TEXT NOT NULL,
            user_agent VARCHAR(190) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            last_ok_at DATETIME NULL,
            fail_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
            UNIQUE KEY uq_endpoint (endpoint_hash),
            KEY idx_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) { error_log('push_ensure_tables: ' . $e->getMessage()); }
}

function push_setting_save(string $key, string $value): void {
    db()->prepare("INSERT INTO settings (setting_key, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)")
        ->execute([$key, $value]);
}

// Returns ['pub' => base64url 65-byte public key, 'pem' => private key PEM] or null.
function push_vapid_keys(): ?array {
    static $cache = null;
    if ($cache !== null) return $cache ?: null;
    if (!push_supported()) { $cache = false; return null; }
    try {
        $pub = get_setting('vapid_public', '');
        $pem = get_setting('vapid_private_pem', '');
        if ($pub !== '' && $pem !== '') { $cache = ['pub' => $pub, 'pem' => $pem]; return $cache; }

        $res = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if (!$res) { $cache = false; return null; }
        $details = openssl_pkey_get_details($res);
        if (empty($details['ec']['x']) || empty($details['ec']['y'])) { $cache = false; return null; }
        openssl_pkey_export($res, $pem_out);
        $x = str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT);
        $y = str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);
        $pub = push_b64u("\x04" . $x . $y);
        push_setting_save('vapid_public', $pub);
        push_setting_save('vapid_private_pem', (string)$pem_out);
        $cache = ['pub' => $pub, 'pem' => (string)$pem_out];
        return $cache;
    } catch (Throwable $e) {
        error_log('push_vapid_keys: ' . $e->getMessage());
        $cache = false;
        return null;
    }
}

function push_public_key(): string {
    $k = push_vapid_keys();
    return $k ? $k['pub'] : '';
}

// DER-encoded ECDSA signature -> raw 64 byte R||S that JWT ES256 requires.
function push_der_to_raw(string $der): string {
    $pos = 2;
    if (ord($der[1]) & 0x80) $pos += (ord($der[1]) & 0x7f);
    $pos++; $rLen = ord($der[$pos++]); $r = substr($der, $pos, $rLen); $pos += $rLen;
    $pos++; $sLen = ord($der[$pos++]); $s = substr($der, $pos, $sLen);
    $r = str_pad(ltrim($r, "\0"), 32, "\0", STR_PAD_LEFT);
    $s = str_pad(ltrim($s, "\0"), 32, "\0", STR_PAD_LEFT);
    return substr($r, -32) . substr($s, -32);
}

function push_vapid_headers(string $endpoint): ?array {
    $keys = push_vapid_keys();
    if (!$keys) return null;
    $parts = parse_url($endpoint);
    if (empty($parts['scheme']) || empty($parts['host'])) return null;
    $aud = $parts['scheme'] . '://' . $parts['host'] . (!empty($parts['port']) ? ':' . $parts['port'] : '');
    $header = push_b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
    $claims = push_b64u(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => 'mailto:' . (get_setting('support_email', '') ?: 'admin@' . (parse_url(SITE_URL, PHP_URL_HOST) ?: 'example.com'))]));
    $input = $header . '.' . $claims;
    $pkey = openssl_pkey_get_private($keys['pem']);
    if (!$pkey) return null;
    $sig = '';
    if (!openssl_sign($input, $sig, $pkey, OPENSSL_ALGO_SHA256)) return null;
    $jwt = $input . '.' . push_b64u(push_der_to_raw($sig));
    return [
        'Authorization: vapid t=' . $jwt . ', k=' . $keys['pub'],
        'TTL: 86400',
        'Urgency: high',
        'Content-Length: 0',
    ];
}

function push_save_subscription(int $user_id, string $endpoint, string $ua = ''): bool {
    if ($endpoint === '' || strlen($endpoint) > 2000 || stripos($endpoint, 'https://') !== 0) return false;
    push_ensure_tables();
    try {
        db()->prepare("INSERT INTO push_subscriptions (user_id, endpoint_hash, endpoint, user_agent, fail_count)
                       VALUES (?, ?, ?, ?, 0)
                       ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), endpoint = VALUES(endpoint), user_agent = VALUES(user_agent), fail_count = 0")
            ->execute([$user_id, hash('sha256', $endpoint), $endpoint, mb_substr($ua, 0, 190)]);
        return true;
    } catch (Throwable $e) { error_log('push_save_subscription: ' . $e->getMessage()); return false; }
}

function push_delete_by_hash(string $hash): void {
    if (!preg_match('/^[a-f0-9]{64}$/', $hash)) return;
    push_ensure_tables();
    try { db()->prepare("DELETE FROM push_subscriptions WHERE endpoint_hash = ?")->execute([$hash]); } catch (Throwable $e) {}
}

// Send the wake-up ping to a list of subscription rows (id, endpoint). Parallel, time-boxed.
function push_dispatch(array $rows, int $budget_seconds = 15): int {
    if (!$rows || !push_supported()) return 0;
    $sent = 0;
    $started = time();
    foreach (array_chunk($rows, 40) as $batch) {
        if (time() - $started > $budget_seconds) break;
        $mh = curl_multi_init();
        $handles = [];
        foreach ($batch as $row) {
            $headers = push_vapid_headers((string)$row['endpoint']);
            if (!$headers) continue;
            $ch = curl_init((string)$row['endpoint']);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => '',
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT => 8,
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[(int)$row['id']] = $ch;
        }
        do { $status = curl_multi_exec($mh, $running); if ($running) curl_multi_select($mh, 1.0); } while ($running && $status === CURLM_OK && (time() - $started) < $budget_seconds + 8);
        foreach ($handles as $id => $ch) {
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($code >= 200 && $code < 300) {
                $sent++;
                try { db()->prepare("UPDATE push_subscriptions SET last_ok_at = NOW(), fail_count = 0 WHERE id = ?")->execute([$id]); } catch (Throwable $e) {}
            } elseif ($code === 404 || $code === 410) {
                try { db()->prepare("DELETE FROM push_subscriptions WHERE id = ?")->execute([$id]); } catch (Throwable $e) {}
            } else {
                try { db()->prepare("UPDATE push_subscriptions SET fail_count = LEAST(fail_count + 1, 250) WHERE id = ?")->execute([$id]); } catch (Throwable $e) {}
            }
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);
    }
    return $sent;
}

function push_notify_user(int $user_id): int {
    if (!push_supported() || push_public_key() === '') return 0;
    push_ensure_tables();
    try {
        $st = db()->prepare("SELECT id, endpoint FROM push_subscriptions WHERE user_id = ? AND fail_count < 8");
        $st->execute([$user_id]);
        return push_dispatch($st->fetchAll(), 8);
    } catch (Throwable $e) { return 0; }
}

function push_notify_all(): int {
    if (!push_supported() || push_public_key() === '') return 0;
    push_ensure_tables();
    try {
        $rows = db()->query("SELECT id, endpoint FROM push_subscriptions WHERE fail_count < 8 ORDER BY last_ok_at DESC LIMIT 1500")->fetchAll();
        return push_dispatch($rows, 25);
    } catch (Throwable $e) { return 0; }
}

// Run after the HTTP response has been sent, so the visitor never waits for push providers.
function push_defer(callable $job): void {
    static $queue = [];
    static $registered = false;
    $queue[] = $job;
    if ($registered) return;
    $registered = true;
    register_shutdown_function(function () use (&$queue) {
        if (function_exists('fastcgi_finish_request')) { @fastcgi_finish_request(); }
        ignore_user_abort(true);
        @set_time_limit(40);
        foreach ($queue as $j) { try { $j(); } catch (Throwable $e) {} }
    });
}
