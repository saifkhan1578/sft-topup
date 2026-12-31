<?php
declare(strict_types=1);

/*
 * ============================================================================
 *  mail_pool.php - Multi Mail API pool (OTP / password reset)
 * ============================================================================
 *  Reads the provider list from MAIL_PROVIDERS (config.secrets.php).
 *
 *  MAIL_MODE = 'failover'    -> Always try providers in list order. If one fails
 *                               or its limit is over, the next one is used
 *                               automatically.
 *  MAIL_MODE = 'round_robin' -> Emails are spread across ALL providers one after
 *                               another (1st mail -> A, 2nd -> B, 3rd -> C ...).
 *                               If the chosen one fails, the next one is tried.
 *
 *  Limit handling:
 *   - Optional 'daily_limit' per provider: after that many mails today (UTC day)
 *     the provider is skipped until the next day.
 *   - If a provider answers "limit / quota / credits over" (HTTP 429 / 402 ...)
 *     it is rested until the next UTC midnight (or a short time for rate limit).
 *   - Bad API key (401/403) -> rested for 1 hour. Server error -> 2 minutes.
 *
 *  Supported types: mailjet, brevo, sendgrid, resend
 * ============================================================================
 */

const MAIL_POOL_STATE_HEADER = "<?php http_response_code(404); exit; ?>\n";

/* ---------- provider list ------------------------------------------------ */

function mail_pool_providers(): array {
    $list = [];
    if (defined('MAIL_PROVIDERS') && is_array(MAIL_PROVIDERS)) {
        $list = MAIL_PROVIDERS;
    } elseif (defined('MAILJET_API_KEY')) {
        // Backward compatibility: old single Mailjet constants.
        $list = [[
            'type'         => 'mailjet',
            'name'         => 'mailjet-1',
            'api_key'      => MAILJET_API_KEY,
            'secret_key'   => defined('MAILJET_SECRET_KEY') ? MAILJET_SECRET_KEY : '',
            'sender_email' => defined('MAILJET_SENDER_EMAIL') ? MAILJET_SENDER_EMAIL : '',
            'sender_name'  => defined('MAILJET_SENDER_NAME') ? MAILJET_SENDER_NAME : 'SFT TOPUP',
        ]];
    }

    $out = [];
    $i = 0;
    foreach ($list as $p) {
        $i++;
        if (!is_array($p)) continue;
        if (array_key_exists('enabled', $p) && !$p['enabled']) continue;

        $type = strtolower(trim((string)($p['type'] ?? '')));
        if (!in_array($type, ['mailjet', 'brevo', 'sendgrid', 'resend'], true)) continue;

        $p['type']         = $type;
        $p['api_key']      = trim((string)($p['api_key'] ?? ''));
        $p['secret_key']   = trim((string)($p['secret_key'] ?? ''));
        $p['sender_email'] = trim((string)($p['sender_email'] ?? ''));
        $p['sender_name']  = trim((string)($p['sender_name'] ?? '')) ?: 'SFT TOPUP';
        $p['daily_limit']  = max(0, (int)($p['daily_limit'] ?? 0));
        $p['name']         = trim((string)($p['name'] ?? '')) ?: ($type . '-' . $i);

        if ($p['api_key'] === '') continue;
        if ($type === 'mailjet' && $p['secret_key'] === '') continue;
        if (!filter_var($p['sender_email'], FILTER_VALIDATE_EMAIL)) continue;

        $p['id'] = $p['name']; // state key - keep names unique
        $out[] = $p;
    }
    return $out;
}

function mail_pool_is_configured(): bool {
    return count(mail_pool_providers()) > 0;
}

/* ---------- shared state (round robin pointer, counters, cooldowns) ------ */

function mail_pool_state_path(): string {
    $root = dirname(__DIR__);
    $fallback = rtrim(sys_get_temp_dir(), '/\\') . '/sft-mail-pool-' . substr(hash('sha256', $root), 0, 16);
    $dirs = [$root . '/uploads/cache', $fallback];
    foreach ($dirs as $i => $dir) {
        if (!is_dir($dir)) @mkdir($dir, $i === 0 ? 0755 : 0700, true);
        $path = $dir . '/mail_pool_state.php';
        if (is_dir($dir) && is_writable($dir) && (!file_exists($path) || is_writable($path))) {
            return $path;
        }
    }
    return $fallback . '/mail_pool_state.php';
}

/**
 * Runs $fn(array $state): array under an exclusive file lock and stores the
 * returned state. Falls back to an in-memory state if the file is not writable.
 */
function mail_pool_state_run(callable $fn): array {
    $path = mail_pool_state_path();
    $fp = @fopen($path, 'c+');
    if (!$fp) {
        return $fn(['rr' => 0, 'p' => []]);
    }
    flock($fp, LOCK_EX);
    $raw = stream_get_contents($fp);
    $state = ['rr' => 0, 'p' => []];
    if (is_string($raw) && strpos($raw, "\n") !== false) {
        $json = json_decode(substr($raw, strlen(MAIL_POOL_STATE_HEADER)), true);
        if (is_array($json)) $state = array_merge($state, $json);
    }
    $new = $fn($state);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, MAIL_POOL_STATE_HEADER . json_encode($new));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return $new;
}

function mail_pool_today(): string {
    return gmdate('Y-m-d');
}

function mail_pool_next_midnight(): int {
    return (int)strtotime('tomorrow 00:00:00 UTC');
}

/** Is this provider usable right now? */
function mail_pool_available(array $p, array $state): bool {
    $s = $state['p'][$p['id']] ?? [];
    if ((int)($s['cool_until'] ?? 0) > time()) return false;
    if ($p['daily_limit'] > 0) {
        $day = (string)($s['day'] ?? '');
        $cnt = (int)($s['count'] ?? 0);
        if ($day === mail_pool_today() && $cnt >= $p['daily_limit']) return false;
    }
    return true;
}

function mail_pool_mark_success(string $id): void {
    mail_pool_state_run(function (array $st) use ($id) {
        $s = $st['p'][$id] ?? [];
        if (($s['day'] ?? '') !== mail_pool_today()) {
            $s['day'] = mail_pool_today();
            $s['count'] = 0;
        }
        $s['count'] = (int)($s['count'] ?? 0) + 1;
        unset($s['cool_until'], $s['last_error']);
        $st['p'][$id] = $s;
        return $st;
    });
}

function mail_pool_mark_failure(string $id, int $cool_seconds, string $reason): void {
    mail_pool_state_run(function (array $st) use ($id, $cool_seconds, $reason) {
        $s = $st['p'][$id] ?? [];
        if ($cool_seconds > 0) $s['cool_until'] = time() + $cool_seconds;
        $s['last_error'] = substr($reason, 0, 200);
        $s['last_error_at'] = time();
        $st['p'][$id] = $s;
        return $st;
    });
}

/* ---------- HTTP -------------------------------------------------------- */

function mail_pool_http_post(string $url, array $headers, array $payload, ?string $userpwd = null): array {
    $ch = curl_init($url);
    $opts = [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => array_merge(['Content-Type: application/json', 'Accept: application/json'], $headers),
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT        => 15,
    ];
    if ($userpwd !== null) {
        $opts[CURLOPT_HTTPAUTH] = CURLAUTH_BASIC;
        $opts[CURLOPT_USERPWD]  = $userpwd;
    }
    curl_setopt_array($ch, $opts);
    $body   = curl_exec($ch);
    $err    = curl_error($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$status, is_string($body) ? $body : '', $err];
}

/* ---------- one send per provider type ---------------------------------- */

/** @return array{0:int,1:string,2:string} [status, body, curl_error] */
function mail_pool_dispatch(array $p, string $to, string $to_name, string $subject, string $html, string $text): array {
    $to_name = $to_name !== '' ? $to_name : $to;

    switch ($p['type']) {
        case 'mailjet':
            return mail_pool_http_post('https://api.mailjet.com/v3.1/send', [], [
                'Messages' => [[
                    'From'     => ['Email' => $p['sender_email'], 'Name' => $p['sender_name']],
                    'To'       => [['Email' => $to, 'Name' => $to_name]],
                    'Subject'  => $subject,
                    'HTMLPart' => $html,
                    'TextPart' => $text,
                ]],
            ], $p['api_key'] . ':' . $p['secret_key']);

        case 'brevo':
            return mail_pool_http_post('https://api.brevo.com/v3/smtp/email', ['api-key: ' . $p['api_key']], [
                'sender'      => ['name' => $p['sender_name'], 'email' => $p['sender_email']],
                'to'          => [['email' => $to, 'name' => $to_name]],
                'subject'     => $subject,
                'htmlContent' => $html,
                'textContent' => $text,
            ]);

        case 'sendgrid':
            return mail_pool_http_post('https://api.sendgrid.com/v3/mail/send', ['Authorization: Bearer ' . $p['api_key']], [
                'personalizations' => [['to' => [['email' => $to, 'name' => $to_name]]]],
                'from'             => ['email' => $p['sender_email'], 'name' => $p['sender_name']],
                'subject'          => $subject,
                'content'          => [
                    ['type' => 'text/plain', 'value' => $text],
                    ['type' => 'text/html',  'value' => $html],
                ],
            ]);

        case 'resend':
            $from = str_replace(['"', "\r", "\n"], '', $p['sender_name']) . ' <' . $p['sender_email'] . '>';
            return mail_pool_http_post('https://api.resend.com/emails', ['Authorization: Bearer ' . $p['api_key']], [
                'from'    => $from,
                'to'      => [$to],
                'subject' => $subject,
                'html'    => $html,
                'text'    => $text,
            ]);
    }
    return [0, '', 'Unknown provider type'];
}

/**
 * Decide what a response means.
 * @return array{0:bool,1:int,2:string} [ok, cooldown_seconds, reason]
 */
function mail_pool_classify(int $status, string $body, string $curl_err): array {
    if ($curl_err !== '' || $status === 0) return [false, 120, 'network: ' . $curl_err];
    if ($status >= 200 && $status < 300) return [true, 0, ''];

    $b = strtolower($body);
    $quota_words = (strpos($b, 'quota') !== false || strpos($b, 'limit') !== false
        || strpos($b, 'exceed') !== false || strpos($b, 'credit') !== false
        || strpos($b, 'too many') !== false);
    $reason = 'HTTP ' . $status . ' ' . substr(trim($body), 0, 150);

    if ($status === 402) return [false, mail_pool_next_midnight() - time(), $reason];
    if ($status === 429) {
        // Daily/monthly quota -> rest until tomorrow; plain rate limit -> 60 sec.
        return [false, $quota_words && strpos($b, 'rate') === false ? max(60, mail_pool_next_midnight() - time()) : 60, $reason];
    }
    if ($status === 401 || $status === 403) {
        // Some providers use 403 for "credits over".
        return [false, $quota_words ? max(60, mail_pool_next_midnight() - time()) : 3600, $reason];
    }
    if ($status >= 500) return [false, 120, $reason];
    // 400 / 422 etc: usually a bad request, not the provider's fault -> just try the next one.
    return [false, 0, $reason];
}

/* ---------- public API -------------------------------------------------- */

function mail_pool_send(string $to_email, string $to_name, string $subject, string $html, string $text = ''): array {
    if (!filter_var($to_email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'message' => 'Invalid recipient email.'];
    }
    $providers = mail_pool_providers();
    if (!$providers) {
        return ['success' => false, 'message' => 'Mail service is not configured.'];
    }
    if ($text === '') $text = trim(strip_tags($html));

    $mode = defined('MAIL_MODE') ? strtolower((string)MAIL_MODE) : 'failover';
    $n = count($providers);

    // Pick the start position and remember the pointer for round robin.
    $start = 0;
    $state = mail_pool_state_run(function (array $st) use ($mode, $n, &$start) {
        if ($mode === 'round_robin') {
            $start = ((int)$st['rr']) % $n;
            $st['rr'] = ($start + 1) % $n;
        }
        return $st;
    });

    $errors = [];
    for ($k = 0; $k < $n; $k++) {
        $p = $providers[($start + $k) % $n];
        if (!mail_pool_available($p, $state)) {
            $errors[] = $p['name'] . ': resting/limit reached';
            continue;
        }
        [$status, $body, $curl_err] = mail_pool_dispatch($p, $to_email, $to_name, $subject, $html, $text);
        [$ok, $cool, $reason] = mail_pool_classify($status, $body, $curl_err);

        if ($ok) {
            mail_pool_mark_success($p['id']);
            return ['success' => true, 'provider' => $p['name']];
        }
        mail_pool_mark_failure($p['id'], $cool, $reason);
        error_log('Mail provider [' . $p['name'] . '] failed: ' . $reason);
        $errors[] = $p['name'] . ': ' . $reason;
        // Refresh so the next loop sees the new cooldown.
        $state = mail_pool_state_run(function (array $st) { return $st; });
    }

    // Everyone was resting/limited: last chance, ignore cooldowns and try once.
    if (count($errors) === $n && strpos(implode('|', $errors), 'resting/limit reached') !== false
        && substr_count(implode('|', $errors), 'resting/limit reached') === $n) {
        foreach ($providers as $p) {
            if ($p['daily_limit'] > 0) continue; // our own local cap: respect it
            [$status, $body, $curl_err] = mail_pool_dispatch($p, $to_email, $to_name, $subject, $html, $text);
            [$ok, $cool, $reason] = mail_pool_classify($status, $body, $curl_err);
            if ($ok) {
                mail_pool_mark_success($p['id']);
                return ['success' => true, 'provider' => $p['name']];
            }
            mail_pool_mark_failure($p['id'], $cool, $reason);
        }
    }

    error_log('All mail providers failed: ' . implode(' | ', $errors));
    return ['success' => false, 'message' => 'All mail providers failed or reached their limit.'];
}
