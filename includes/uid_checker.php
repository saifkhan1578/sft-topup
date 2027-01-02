<?php
declare(strict_types=1);

/**
 * Player-ID (UID) nickname checker — multi-provider.
 *
 * Providers are managed in Admin → UID Checker API (stored as JSON in the
 * settings table under `uid_providers`). Each provider has:
 *   name, enabled, games (comma separated keywords matched against the game
 *   code / name), url (with {uid} and optional {server}), method (GET/POST),
 *   header (auth header name, e.g. x-api-key; empty = none), keys (many keys,
 *   one per line — tried in order, the next one is used when a key is
 *   rate-limited), name_path / region_path (where to read the nickname and
 *   region in the JSON, dot notation such as AccountInfo.AccountName).
 *
 * Saif's own SFTFF API (https://sftuid.onrender.com) is always
 * offered FIRST for Free Fire: uid_load_providers() prepends it whenever
 * the saved list does not already contain it. Paste a key from the SFTFF
 * dashboard into its Keys field in Admin → UID Checker API, OR set the
 * SFTFF_API_KEY constant in config.secrets.php (a key saved in admin
 * always wins over the constant).
 *
 * Old installs that still had keys typed into the array below keep working:
 * they are used as a default GamesKinbo Free Fire provider until a provider
 * is saved in the admin panel.
 */

// Optional legacy keys (leave empty; use the admin page instead).
$uid_api_keys = ['', '', '', '', '', '', '', ''];

function uid_default_provider(): array {
    global $uid_api_keys;
    return [
        'name' => 'GamesKinbo (Free Fire)',
        'enabled' => 1,
        'games' => 'freefire,free fire,ff',
        'url' => 'https://api.gameskinbo.com/ff-info/get?uid={uid}',
        'method' => 'GET',
        'header' => 'x-api-key',
        'keys' => implode("\n", array_filter(array_map('trim', $uid_api_keys))),
        'name_path' => 'AccountInfo.AccountName',
        'region_path' => 'AccountInfo.AccountRegion',
    ];
}

/** FreeUniPin UID validation (reseller docs section 7): no auth, 5 req/min/IP. */
function uid_freeunipin_provider(): array {
    return [
        'name' => 'FreeUniPin CheckUID',
        'enabled' => 1,
        'games' => 'freefire,free fire,ff,uid topup,weekly lite,weekly membership,level up pass,lavel up pass,ff like',
        'url' => 'https://freeunipin.com/api/checkuid?uid={uid}',
        'method' => 'GET',
        'header' => '',
        'keys' => '',
        'name_path' => 'message',
        'region_path' => '',
    ];
}

/** Saif's own SFTFF API — primary provider for Free Fire (BD). */
function uid_ffchecker_provider(): array {
    return [
        'name' => 'SFTFF (নিজের API)',
        'enabled' => 1,
        'games' => 'freefire,free fire,ff,uid topup,weekly lite,weekly membership,level up pass,lavel up pass,ff like',
        'url' => 'https://sftuid.onrender.com/api/v1/lookup?uid={uid}',
        'method' => 'GET',
        'header' => 'X-API-KEY',
        'keys' => (defined('SFTFF_API_KEY') && trim((string)SFTFF_API_KEY) !== '' ? (string)SFTFF_API_KEY : (function_exists('get_setting') ? trim((string)get_setting('sftff_api_key','')) : '')),
        'name_path' => 'data.nickname',
        'region_path' => 'data.region',
    ];
}

function uid_load_providers(): array {
    $raw = '';
    try { $raw = get_setting('uid_providers', ''); } catch (Throwable $e) { $raw = ''; }
    $list = $raw !== '' ? json_decode($raw, true) : null;
    if (!is_array($list)) $list = [uid_default_provider()];
    $out = [];
    foreach ($list as $p) {
        if (!is_array($p)) continue;
        $p = array_merge(uid_default_provider(), $p);
        // Moved host: rewrite any saved SFTFF URL to the new sftuid host.
        if (strpos((string)($p['url'] ?? ''), 'sftff.onrender.com') !== false) {
            $p['url'] = str_replace('sftff.onrender.com', 'sftuid.onrender.com', (string)$p['url']);
        }
        // Moved host: rewrite any saved FF Checker URL/name to SFTFF.
        if (strpos((string)($p['url'] ?? ''), 'ff-checker.onrender.com') !== false) {
            $p['url'] = str_replace('ff-checker.onrender.com', 'sftuid.onrender.com', (string)$p['url']);
        }
        if (($p['name'] ?? '') === 'FF Checker (নিজের API)') {
            $p['name'] = 'SFTFF (নিজের API)';
        }
        // FreeUniPin catalog names its Free Fire services without the words
        // "Free Fire" (UID TOPUP (BD), WEEKLY LITE, LAVEL UP PASS, FF LIKE),
        // so always add those aliases to the SFTFF provider's match list —
        // otherwise the Check button never appears on those pages.
        if (strpos((string)($p['url'] ?? ''), 'sftuid.onrender.com/api/v1/lookup') !== false) {
            $aliases = 'uid topup,weekly lite,weekly membership,level up pass,lavel up pass,ff like';
            $have = strtolower((string)($p['games'] ?? ''));
            foreach (explode(',', $aliases) as $a) {
                if (strpos($have, $a) === false) $p['games'] = trim((string)($p['games'] ?? '') . ',' . $a, ',');
            }
        }
        // Config fallback: a key in config.secrets.php (SFTFF_API_KEY)
        // fills the SFTFF provider when no key was saved in admin.
        if (strpos((string)($p['url'] ?? ''), 'sftuid.onrender.com/api/v1/lookup') !== false
            && trim((string)($p['keys'] ?? '')) === ''
            && ((defined('SFTFF_API_KEY') && trim((string)SFTFF_API_KEY) !== '') || trim((string)get_setting('sftff_api_key','')) !== '')) {
            $p['keys'] = (defined('SFTFF_API_KEY') && trim((string)SFTFF_API_KEY) !== '') ? (string)SFTFF_API_KEY : trim((string)get_setting('sftff_api_key',''));
        }
        $out[] = $p;
    }
    // Always offer the SFTFF API first (idempotent: skipped when the
    // saved list already contains it). Without a key it is skipped at
    // runtime, so existing setups keep working unchanged.
    $has_checker = false;
    foreach ($out as $p) {
        if (strpos((string)($p['url'] ?? ''), 'sftuid.onrender.com/api/v1/lookup') !== false) {
            $has_checker = true;
            break;
        }
    }
    if (!$has_checker) {
        array_unshift($out, array_merge(uid_default_provider(), uid_ffchecker_provider()));
    }
    // FreeUniPin CheckUID (docs section 7, no auth) is fallback only.
    $has_fu = false;
    foreach ($out as $p) {
        if (strpos((string)($p['url'] ?? ''), 'freeunipin.com/api/checkuid') !== false) { $has_fu = true; break; }
    }
    if (!$has_fu) {
        $out[] = array_merge(uid_default_provider(), uid_freeunipin_provider());
    }
    // Saif's order: SFTFF first, FreeUniPin fallback, others after —
    // regardless of the order saved in admin.
    $rank = function (array $p): int {
        $u = (string)($p['url'] ?? '');
        if (strpos($u, 'sftuid.onrender.com/api/v1/lookup') !== false) return 0;
        if (strpos($u, 'freeunipin.com/api/checkuid') !== false) return 1;
        return 2;
    };
    usort($out, fn($a, $b) => $rank($a) <=> $rank($b));
    return $out;
}

function uid_provider_keys(array $p): array {
    $keys = preg_split('/[\r\n,]+/', (string)($p['keys'] ?? '')) ?: [];
    return array_values(array_filter(array_map('trim', $keys), fn($k) => $k !== ''));
}

function uid_provider_matches(array $p, string $gamecode, string $service_name = ''): bool {
    if (empty($p['enabled'])) return false;
    $gamecode = strtolower(trim($gamecode));
    $hay = strtolower(trim($gamecode . ' ' . $service_name));
    if ($hay === '') return false;
    // Punctuation-insensitive comparison: 'free-fire', 'free_fire' and
    // 'free fire' all normalize to 'freefire', so provider codes with
    // hyphens/underscores still match their game's keywords.
    $hay_norm = (string)preg_replace('/[^a-z0-9]+/', '', $hay);
    $code_tokens = preg_split('/[^a-z0-9]+/', $gamecode) ?: [];
    $games = preg_split('/[\r\n,]+/', strtolower((string)($p['games'] ?? ''))) ?: [];
    foreach ($games as $g) {
        $g = trim($g);
        if ($g === '') continue;
        if ($g === '*') return true;
        $g_norm = (string)preg_replace('/[^a-z0-9]+/', '', $g);
        if ($g_norm === '') continue;
        if (strlen($g_norm) <= 3) {
            // Very short words must match a whole token of the game code:
            // 'ff' matches 'ff-bd' but not 'officer' or 'staff'.
            if (in_array($g_norm, $code_tokens, true)) return true;
            continue;
        }
        if (strpos($hay_norm, $g_norm) !== false) return true;
    }
    return false;
}

/** Providers that can check this game and have at least one key (or need none). */
function uid_matching_providers(string $gamecode, string $service_name = ''): array {
    $res = [];
    foreach (uid_load_providers() as $p) {
        if (!uid_provider_matches($p, $gamecode, $service_name)) continue;
        if (trim((string)$p['header']) !== '' && !uid_provider_keys($p)) continue;
        if (trim((string)$p['url']) === '') continue;
        $res[] = $p;
    }
    return $res;
}

function uid_check_available(string $gamecode, string $service_name = ''): bool {
    try { return !empty(uid_matching_providers($gamecode, $service_name)); }
    catch (Throwable $e) { return false; }
}

function uid_json_path($data, string $path) {
    if ($path === '') return null;
    foreach (explode('.', $path) as $seg) {
        if (is_array($data) && array_key_exists($seg, $data)) { $data = $data[$seg]; continue; }
        return null;
    }
    return is_scalar($data) ? (string)$data : null;
}

function init_uid_cache_table(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS uid_nickname_cache (
            uid VARCHAR(80) PRIMARY KEY,
            nickname VARCHAR(255) NOT NULL,
            region VARCHAR(50) NOT NULL,
            checked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    try { $pdo->exec("ALTER TABLE uid_nickname_cache MODIFY uid VARCHAR(80) NOT NULL"); } catch (Throwable $e) {}
}

function get_cached_nickname(PDO $pdo, string $cache_key): ?array {
    init_uid_cache_table($pdo);
    $stmt = $pdo->prepare("SELECT nickname, region FROM uid_nickname_cache WHERE uid = ? AND checked_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)");
    $stmt->execute([$cache_key]);
    $r = $stmt->fetch();
    return $r ? ['nickname' => $r['nickname'], 'region' => $r['region']] : null;
}

function save_nickname_cache(PDO $pdo, string $cache_key, string $nickname, string $region): void {
    init_uid_cache_table($pdo);
    $stmt = $pdo->prepare("INSERT INTO uid_nickname_cache (uid, nickname, region, checked_at) VALUES (?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE nickname = VALUES(nickname), region = VALUES(region), checked_at = NOW()");
    $stmt->execute([$cache_key, $nickname, mb_substr($region, 0, 50)]);
}

/** Call one provider, trying each of its keys in turn. */
function uid_call_provider(array $p, string $uid, string $server = ''): array {
    $url = str_replace(['{uid}', '{server}'], [rawurlencode($uid), rawurlencode($server)], (string)$p['url']);
    if (!preg_match('#^https?://#i', $url)) return ['success' => false, 'message' => 'Provider URL is invalid'];

    $method = strtoupper((string)($p['method'] ?? 'GET')) === 'POST' ? 'POST' : 'GET';
    $header = trim((string)($p['header'] ?? ''));
    $keys = uid_provider_keys($p);
    if ($header === '' || !$keys) $keys = [''];   // no auth needed

    $last_message = 'API limits exceeded or unavailable';
    foreach ($keys as $key) {
        $hdrs = ['Accept: application/json'];
        $call_url = $url;
        if ($header !== '' && $key !== '') {
            if (strcasecmp($header, 'query:key') === 0 || stripos($header, 'query:') === 0) {
                $qname = substr($header, 6) ?: 'key';
                $call_url .= (strpos($call_url, '?') === false ? '?' : '&') . rawurlencode($qname) . '=' . rawurlencode($key);
            } elseif (strcasecmp($header, 'authorization') === 0) {
                $hdrs[] = 'Authorization: Bearer ' . $key;
            } else {
                $hdrs[] = $header . ': ' . $key;
            }
        }
        $ch = curl_init($call_url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $hdrs,
            CURLOPT_CONNECTTIMEOUT => 8,
            // SFTFF primary, but cap at 18s so a 429-hung bot login does
            // not leave the user stuck — FreeUniPin fallback runs after.
            CURLOPT_TIMEOUT => strpos($call_url, 'sftuid.onrender.com') !== false ? 18 : 15,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 2,
            CURLOPT_SSL_VERIFYPEER => true,
        ];
        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = json_encode(['uid' => $uid, 'server' => $server]);
            $opts[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json';
        }
        curl_setopt_array($ch, $opts);
        $response = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code === 200 && is_string($response) && $response !== '') {
            $data = json_decode($response, true);
            if (is_array($data)) {
                $nick = uid_json_path($data, trim((string)$p['name_path']));
                if ($nick !== null && strtoupper(trim($nick)) === 'UID INVALID') {
                    return ['success' => false, 'message' => 'Invalid UID', 'final' => true];
                }
                if ($nick !== null && trim($nick) !== '') {
                    $region = uid_json_path($data, trim((string)$p['region_path']));
                    return ['success' => true, 'nickname' => trim($nick), 'region' => $region !== null && $region !== '' ? $region : 'Unknown'];
                }
            }
            return ['success' => false, 'message' => 'Invalid UID']; // not final: let fallback provider try
        }
        if ($code === 429 || $code === 401 || $code === 403) { $last_message = 'API limit reached, trying next key'; continue; }
        if ($code === 400 || $code === 402 || $code === 404) return ['success' => false, 'message' => 'Invalid UID']; // not final: fallback may still find it
        $last_message = $code === 0 ? 'Name check is taking long — please tap Check again in a moment' : 'Provider unavailable (HTTP ' . $code . ')';
    }
    return ['success' => false, 'message' => $last_message];
}

/** Main entry: check a UID for a game using every matching provider. */
function check_player_uid(string $uid, string $gamecode, string $service_name = '', string $server = ''): array {
    $uid = trim($uid);
    if (!preg_match('/^[A-Za-z0-9_\-]{4,40}$/', $uid)) return ['success' => false, 'message' => 'Invalid UID format'];
    $providers = uid_matching_providers($gamecode, $service_name);
    if (!$providers) return ['success' => false, 'message' => 'Nickname check is not available for this game'];

    $pdo = db();
    $last = ['success' => false, 'message' => 'API limits exceeded or unavailable'];
    foreach ($providers as $p) {
        $cache_key = substr(md5(strtolower((string)$p['name'] . '|' . (string)$p['games'])), 0, 10) . ':' . $uid . ($server !== '' ? '@' . $server : '');
        $cached = get_cached_nickname($pdo, $cache_key);
        if ($cached) return ['success' => true, 'nickname' => $cached['nickname'], 'region' => $cached['region'], 'source' => 'cache', 'provider' => (string)$p['name']];
        $r = uid_call_provider($p, $uid, $server);
        if ($r['success']) {
            save_nickname_cache($pdo, $cache_key, $r['nickname'], (string)$r['region']);
            $r['source'] = 'api';
            $r['provider'] = (string)$p['name'];
            return $r;
        }
        $last = $r;
        if (!empty($r['final'])) break;     // provider said the UID itself is wrong
    }
    unset($last['final']);
    return $last;
}

/** Backwards-compatible wrapper used by older code. */
function check_freefire_uid(string $uid): array {
    return check_player_uid($uid, 'freefire', 'Free Fire');
}
