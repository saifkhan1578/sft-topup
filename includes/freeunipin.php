<?php
declare(strict_types=1);

/**
 * Free Unipin (freeunipin.com) - second top-up provider, next to provider.
 *
 * How products are kept separate from provider:
 *   services.provider_name = 'freeunipin'   (a "game" that is fulfilled by Free Unipin)
 *   products.provider_pack = Free Unipin tag_line   (what selects the package on their side)
 * Any service whose provider_name is 'freeunipin' is routed here by provider_submit_order()
 * (see config.php), so every existing caller (checkout, wallet, gateway webhook, gifts,
 * admin buttons) works for both providers without changes.
 */

defined('FREEUNIPIN_API_KEY')  || define('FREEUNIPIN_API_KEY',  getenv('FREEUNIPIN_API_KEY') ?: '');
defined('FREEUNIPIN_BASE_URL') || define('FREEUNIPIN_BASE_URL', 'https://freeunipin.com');

freeunipin_ensure_live_columns();

function freeunipin_api_key(): string {
    $env = trim((string)FREEUNIPIN_API_KEY);
    if ($env !== '' && strpos($env, 'PASTE_') !== 0) return $env;
    try { return trim(get_setting('freeunipin_api_key', '')); } catch (Throwable $e) { return ''; }
}
function freeunipin_user_id(): string {
    $env = trim((string)(getenv('FREEUNIPIN_USER_ID') ?: ''));
    if ($env !== '') return $env;
    try { return trim(get_setting('freeunipin_user_id', '')); } catch (Throwable $e) { return ''; }
}
function freeunipin_configured(): bool {
    $k = freeunipin_api_key();
    return $k !== '' && strpos($k, 'PASTE_') !== 0;
}

// Free Unipin does not sign its callbacks, so the callback URL carries a secret token that is
// derived from the API key (nobody can guess it) and the callback is re-verified through the
// status API anyway.
function freeunipin_webhook_token(): string {
    return substr(hash_hmac('sha256', 'freeunipin-webhook', freeunipin_api_key()), 0, 24);
}

function freeunipin_webhook_url(): string {
    return rtrim(SITE_URL, '/') . '/freeunipin-webhook.php?k=' . freeunipin_webhook_token();
}

function freeunipin_request(string $method, string $path, ?array $payload = null, array $query = []): array {
    if (!freeunipin_configured()) return ['success' => false, 'http_code' => 0, 'message' => 'Free Unipin API key is not configured'];
    $url = rtrim(FREEUNIPIN_BASE_URL, '/') . '/' . ltrim($path, '/');
    if ($query) $url .= '?' . http_build_query($query);
    $headers = ['Accept: application/json', 'Authorization: Bearer ' . freeunipin_api_key()];
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_POSTREDIR      => 7, // keep POST (and its body) if the host redirects http -> https
    ];
    if ($payload !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $headers[] = 'Content-Type: application/json';
    }
    $opts[CURLOPT_HTTPHEADER] = $headers;
    $ch = curl_init($url);
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $error = curl_error($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($error) return ['success' => false, 'http_code' => $http, 'message' => $error, 'network' => true];
    $data = json_decode((string)$raw, true);
    if (!is_array($data)) return ['success' => false, 'http_code' => $http, 'message' => 'Invalid Free Unipin response (HTTP ' . $http . ')', 'network' => true];
    $data['http_code'] = $http;
    return $data;
}

function freeunipin_balance(): array {
    return freeunipin_request('GET', '/api/resaleorder/balance');
}

function freeunipin_get_status(string $order_no): array {
    return freeunipin_request('GET', '/api/resaleorder/status', null, ['order_id' => $order_no]);
}

// Maps Free Unipin's order status words to the three states the rest of the shop understands.
function freeunipin_normalize_status(?string $status, ?string $payment = null): string {
    $s = strtolower(trim((string)$status));
    $p = strtolower(trim((string)$payment));
    if (in_array($s, ['complete', 'completed', 'success', 'successful', 'delivered'], true)) return 'successful';
    if (in_array($s, ['cancel', 'cancelled', 'canceled', 'failed', 'failure', 'rejected', 'refunded'], true) || $p === 'refound' || $p === 'refunded') return 'failed';
    return 'pending'; // pending | looking | anything unknown: keep waiting
}

// Writes a provider result onto the local order (reuses the locked, idempotent updater used for provider,
// including the automatic wallet refund when the provider reports a failure).
function freeunipin_apply_result(int $order_id, string $status, $provider_order_id, string $code, string $note): void {
    $data = ['status' => $status];
    if ($provider_order_id !== null && $provider_order_id !== '') $data['provider_order_id'] = (string)$provider_order_id;
    if ($code !== '') $data['reference'] = mb_substr($code, 0, 150);
    provider_update_from_response($order_id, $data, false);
    if ($note !== '') {
        db()->prepare('UPDATE orders SET provider_last_error=? WHERE id=?')->execute([mb_substr($note, 0, 500), $order_id]);
    }
}

// Pulls the delivered code(s) out of either an order response, a status response or a webhook body.
function freeunipin_extract_code(array $row, bool $is_voucher): string {
    if (!$is_voucher) return '';
    foreach (['digicode'] as $k) {
        if (!empty($row[$k]) && is_string($row[$k])) return trim($row[$k]);
    }
    if (!empty($row['codes']) && is_array($row['codes'])) {
        return trim(implode(', ', array_map('strval', $row['codes'])));
    }
    if (!empty($row['content']) && is_string($row['content'])) {
        return trim(preg_replace('/\s*[\r\n]+\s*/', ', ', $row['content']));
    }
    return '';
}

/**
 * Sends one paid local order to Free Unipin. Mirrors provider_submit_order(): atomic claim, never
 * submits twice, refunds the customer on a definite rejection.
 */
function freeunipin_submit_order(int $order_id): array {
    $stmt = db()->prepare('SELECT o.*, p.provider_pack, p.requires_user_id AS p_requires_user, p.cost_usd, p.dollar_rate, p.gateway_fee, p.other_cost, p.price AS p_price FROM orders o JOIN products p ON p.id=o.product_id WHERE o.id=?');
    $stmt->execute([$order_id]);
    $order = $stmt->fetch();
    if (!$order) return ['success' => false, 'message' => 'Order not found'];
    if ($order['provider_order_id'] || in_array($order['fulfillment_status'], ['completed', 'processing', 'refunded'], true)) return ['success' => true, 'message' => 'Already submitted', 'data' => $order];
    if (trim((string)$order['provider_pack']) === '') return ['success' => false, 'message' => 'Product has no Free Unipin tag_line'];
    if (!freeunipin_configured()) return ['success' => false, 'message' => 'Free Unipin API is not configured'];

    $is_voucher = ((int)$order['p_requires_user'] === 0);
    $snapshot = order_snapshot_from_product(['cost_usd' => $order['cost_usd'], 'dollar_rate' => $order['dollar_rate'], 'gateway_fee' => $order['gateway_fee'], 'other_cost' => $order['other_cost'], 'price' => $order['amount']]);

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare('SELECT fulfillment_status,provider_order_id,submitted_at FROM orders WHERE id=? FOR UPDATE');
        $lock->execute([$order_id]);
        $current = $lock->fetch();
        if (!$current) { $pdo->rollBack(); return ['success' => false, 'message' => 'Order not found']; }
        if ($current['provider_order_id'] || in_array($current['fulfillment_status'], ['completed', 'refunded'], true)) { $pdo->commit(); return ['success' => true, 'message' => 'Already submitted']; }
        if ($current['fulfillment_status'] === 'processing' && !empty($current['submitted_at']) && strtotime((string)$current['submitted_at']) > time() - 300) { $pdo->commit(); return ['success' => true, 'message' => 'Submission already in progress']; }
        $pdo->prepare("UPDATE orders SET status='processing', fulfillment_status='processing', provider_name='freeunipin', provider_attempts=provider_attempts+1, provider_last_error=NULL, provider_cost_usd=?, cost_dollar_rate=?, gateway_fee=?, other_cost=?, total_cost_bdt=?, gross_profit=?, profit_margin=?, submitted_at=NOW() WHERE id=?")
            ->execute([$snapshot['provider_cost_usd'], $snapshot['cost_dollar_rate'], $snapshot['gateway_fee'], $snapshot['other_cost'], $snapshot['total_cost_bdt'], $snapshot['gross_profit'], $snapshot['profit_margin'], $order_id]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['success' => false, 'message' => 'Could not claim provider submission'];
    }

    $payload = [
        'account_info'    => ['player_id' => $is_voucher ? 'noplayerid' : (string)$order['player_id']],
        'selectedPackage' => ['id' => 1, 'tag_line' => (string)$order['provider_pack']], // only tag_line is used by Free Unipin
        'quantity'        => 1,
        'order_id'        => (string)$order['order_no'],
        'url'             => freeunipin_webhook_url(),
    ];
    if (freeunipin_user_id() !== '') $payload['user_id'] = freeunipin_user_id();
    $response = freeunipin_request('POST', '/api/resaleorder', $payload);

    // Timeout / garbage / server error: the order MAY have been placed. Ask the status API before
    // deciding; never refund (and risk delivering for free) while the outcome is unknown.
    $unknown = !empty($response['network']) || (int)($response['http_code'] ?? 0) >= 500 || (int)($response['http_code'] ?? 0) === 0;
    if ($unknown) {
        $check = freeunipin_get_status((string)$order['order_no']);
        if ((int)($check['http_code'] ?? 0) === 200 && isset($check['status'])) {
            $st = freeunipin_normalize_status((string)$check['status'], (string)($check['payment'] ?? ''));
            freeunipin_apply_result($order_id, $st, $check['platform_order_id'] ?? null, freeunipin_extract_code($check, $is_voucher), $st === 'failed' ? (string)($check['content'] ?? 'Free Unipin reported failure') : '');
            return ['success' => true, 'message' => 'Existing provider order recovered', 'response' => $check];
        }
        if ((int)($check['http_code'] ?? 0) !== 404) {
            $msg = 'Free Unipin did not answer (' . (string)($response['message'] ?? 'unknown') . '). Order kept in processing - use "Recheck" in the admin orders page.';
            db()->prepare('UPDATE orders SET provider_last_error=? WHERE id=?')->execute([mb_substr($msg, 0, 500), $order_id]);
            return ['success' => true, 'message' => $msg, 'response' => $response];
        }
        // 404 on the status check = Free Unipin never saw the order: fall through to a normal failure.
    }

    $placed = ($response['success'] ?? false) === true && isset($response['order']) && is_array($response['order']);
    if (!$placed) {
        $message = (string)($response['message'] ?? 'Free Unipin rejected the order');
        if (stripos($message, 'insufficient balance') !== false && function_exists('telegram_notify_admin')) {
            try { telegram_notify_admin("⚠️ <b>Free Unipin wallet is empty</b>\nOrder " . $order['order_no'] . " was refunded to the customer. Add balance on freeunipin.com."); } catch (Throwable $e) {}
        }
        db()->prepare('UPDATE orders SET provider_last_error=?, status="failed", fulfillment_status="failed" WHERE id=?')->execute([mb_substr($message, 0, 500), $order_id]);
        if (($order['payment_method'] ?? '') === 'wallet' && ($order['payment_status'] ?? '') === 'paid') {
            refund_order_to_wallet($order_id, $message . ' — automatic wallet refund');
        } else {
            db()->prepare("UPDATE orders SET refund_note='Provider rejected order; manual gateway refund required' WHERE id=?")->execute([$order_id]);
        }
        return ['success' => false, 'message' => $message, 'response' => $response];
    }

    $o = $response['order'];
    $st = freeunipin_normalize_status((string)($o['status'] ?? ''), (string)($o['payment'] ?? ''));
    freeunipin_apply_result($order_id, $st, $o['id'] ?? null, freeunipin_extract_code($o, $is_voucher), $st === 'failed' ? (string)($o['content'] ?? 'Free Unipin reported failure') : '');
    return ['success' => true, 'response' => $response];
}

// Re-reads the order from Free Unipin and updates the local order. Used by the callback, the admin
// "Recheck" button and the cron poller.
function freeunipin_recheck_order(array $order): array {
    $is_voucher = false;
    try {
        $q = db()->prepare('SELECT requires_user_id FROM products WHERE id=?');
        $q->execute([(int)$order['product_id']]);
        $is_voucher = ((int)$q->fetchColumn() === 0);
    } catch (Throwable $e) {}
    $check = freeunipin_get_status((string)$order['order_no']);
    if ((int)($check['http_code'] ?? 0) !== 200 || !isset($check['status'])) {
        return ['success' => false, 'message' => (string)($check['message'] ?? 'Free Unipin has no such order'), 'response' => $check];
    }
    $st = freeunipin_normalize_status((string)$check['status'], (string)($check['payment'] ?? ''));
    freeunipin_apply_result((int)$order['id'], $st, $check['platform_order_id'] ?? null, freeunipin_extract_code($check, $is_voucher), $st === 'failed' ? (string)($check['content'] ?? 'Free Unipin reported failure') : '');
    return ['success' => true, 'status' => $st, 'response' => $check];
}

// Cron helper: orders that were sent but whose callback never arrived.
function freeunipin_poll_processing(int $limit = 15): int {
    if (!freeunipin_configured()) return 0;
    $stmt = db()->prepare("SELECT * FROM orders WHERE provider_name='freeunipin' AND fulfillment_status='processing' AND submitted_at < (NOW() - INTERVAL 2 MINUTE) ORDER BY id ASC LIMIT " . (int)$limit);
    $stmt->execute();
    $n = 0;
    foreach ($stmt->fetchAll() as $order) {
        $r = freeunipin_recheck_order($order);
        if (!empty($r['success'])) { $n++; continue; }
        // Free Unipin explicitly has no such order for 30+ minutes: tell the admin once (never auto-refund
        // a maybe-delivered order). The admin can then press Refund on the Orders page.
        $age = time() - strtotime((string)$order['submitted_at']);
        if ($age > 1800 && (int)($r['response']['http_code'] ?? 0) === 404 && strpos((string)$order['provider_last_error'], 'NOT FOUND at Free Unipin') === false) {
            $msg = 'NOT FOUND at Free Unipin after 30 min - check their site, then Refund or Submit manually.';
            db()->prepare('UPDATE orders SET provider_last_error=? WHERE id=?')->execute([$msg, (int)$order['id']]);
            if (function_exists('telegram_notify_admin')) {
                try { telegram_notify_admin("⚠️ <b>Free Unipin order not found</b>\nOrder: " . $order['order_no'] . "\nIt has been 'processing' for 30+ min and Free Unipin has no record of it. Check and refund/resubmit."); } catch (Throwable $e) {}
            }
        }
    }
    return $n;
}

// ---------------------------------------------------------------------------------------------
// Catalog import (the package list from Free Unipin's reseller documentation)
// ---------------------------------------------------------------------------------------------
function freeunipin_catalog(): array {
    static $catalog = null;
    if ($catalog === null) $catalog = (array)(require __DIR__ . '/freeunipin_catalog.php');
    return $catalog;
}


/**
 * Live public catalog sync.
 *
 * Free Unipin's reseller order API does not expose a product-list endpoint, while
 * its public top-up pages expose the current public packages, prices, logos and
 * stock count in their server-rendered payload. This importer reads those pages,
 * keeps the provider's names/quantities intact and stores the stock snapshot.
 * Unknown tag_line values are kept visible but marked unavailable_tag_line so a
 * package can never be sold until its reseller API mapping is confirmed.
 */
function freeunipin_ensure_live_columns(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $cols=[]; try { foreach (db()->query('SHOW COLUMNS FROM products') as $r) $cols[(string)$r['Field']]=true; } catch (Throwable $e) {}
    if (!isset($cols['provider_stock_count'])) { try { db()->exec('ALTER TABLE products ADD COLUMN provider_stock_count BIGINT NULL DEFAULT NULL'); } catch (Throwable $e) {} }
    if (!isset($cols['provider_source_id'])) { try { db()->exec('ALTER TABLE products ADD COLUMN provider_source_id VARCHAR(80) NULL DEFAULT NULL'); } catch (Throwable $e) {} }
}
function freeunipin_public_fetch(string $url): string {
    if (!preg_match('#^https://freeunipin\.com/#i', $url)) return '';
    if (!function_exists('curl_init')) {
        $ctx = stream_context_create(['http'=>['method'=>'GET','timeout'=>25,'follow_location'=>1,'header'=>"Accept: text/html\r\nUser-Agent: SFT-Topup-FreeUnipin-Sync/1.0\r\n"]]);
        $body = @file_get_contents($url, false, $ctx);
        return is_string($body) ? $body : '';
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
        CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 12, CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_USERAGENT => 'SFT-Topup-FreeUnipin-Sync/1.0',
        CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml'],
    ]);
    $body = curl_exec($ch); $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return ($http >= 200 && $http < 300 && is_string($body)) ? $body : '';
}

// Parallel fetch of many public catalog pages (sequential 25s timeouts made one
// sync run for many minutes and hold the cron lock). Returns [url=>html].
function freeunipin_public_fetch_multi(array $urls): array {
    $out = [];
    if (!function_exists('curl_multi_init')) { foreach ($urls as $u) $out[$u] = freeunipin_public_fetch($u); return $out; }
    $mh = curl_multi_init(); $handles = [];
    foreach ($urls as $u) {
        if (!preg_match('#^https://freeunipin\.com/#i', $u)) { $out[$u]=''; continue; }
        $ch = curl_init($u);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>true, CURLOPT_MAXREDIRS=>3,
            CURLOPT_CONNECTTIMEOUT=>6, CURLOPT_TIMEOUT=>15, CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_USERAGENT=>'SFT-Topup-FreeUnipin-Sync/1.0', CURLOPT_HTTPHEADER=>['Accept: text/html,application/xhtml+xml']]);
        curl_multi_add_handle($mh, $ch); $handles[$u] = $ch;
    }
    $deadline=microtime(true)+40; do { $st = curl_multi_exec($mh, $active); if ($active) curl_multi_select($mh, 1.0); } while ($active && $st === CURLM_OK && microtime(true)<$deadline);
    foreach ($handles as $u => $ch) {
        $body = curl_multi_getcontent($ch); $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $out[$u] = ($http >= 200 && $http < 300 && is_string($body)) ? $body : '';
        curl_multi_remove_handle($mh, $ch); curl_close($ch);
    }
    curl_multi_close($mh);
    return $out;
}
function freeunipin_original_image_url(string $src): string {
    $src = html_entity_decode(trim($src), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if (strpos($src, '//') === 0) $src = 'https:' . $src;
    $p = parse_url($src);
    if (!empty($p['query'])) {
        parse_str($p['query'], $q);
        if (!empty($q['url']) && preg_match('#^https://#i', (string)$q['url'])) return (string)$q['url'];
    }
    return preg_match('#^https://admin\.freeunipin\.com/uploads/[^?#]+#i', $src) ? $src : '';
}
function freeunipin_live_page_links(string $html): array {
    $out = [];
    if (class_exists('DOMDocument')) {
        $old = libxml_use_internal_errors(true); $dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="UTF-8">' . $html); libxml_clear_errors(); libxml_use_internal_errors($old);
        foreach ($dom->getElementsByTagName('a') as $a) {
            $href = trim((string)$a->getAttribute('href'));
            if (!preg_match('#^/topup/[0-9]+(?:/[^?#]*)?$#i', $href)) continue;
            $name = trim((string)$a->getAttribute('data-name'));
            $img = $a->getElementsByTagName('img')->item(0);
            if ($img) { if ($name === '') $name = trim((string)$img->getAttribute('alt')); }
            if ($name === '') $name = trim(preg_replace('/\s+/', ' ', $a->textContent));
            $out['https://freeunipin.com' . $href] = ['name'=>$name, 'url'=>'https://freeunipin.com' . $href, 'image'=>$img ? freeunipin_original_image_url((string)$img->getAttribute('src')) : ''];
        }
    }
    if (!$out) {
        preg_match_all('~<a[^>]+href=[\"\'](/topup/[0-9]+(?:/[^\"\x27<>]+)?)[\"\'][^>]*>(.*?)</a>~is', $html, $mm, PREG_SET_ORDER);
        foreach ($mm as $row) {
            $name = ''; $image=''; if (preg_match('~<img[^>]+alt=[\"\']([^\"\']+)[\"\'][^>]*src=[\"\']([^\"\']+)~i', $row[2], $im)) { $name=trim(html_entity_decode($im[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')); $image=freeunipin_original_image_url($im[2]); } if ($name==='') $name = trim(preg_replace('/\s+/', ' ', strip_tags($row[2]))); $url='https://freeunipin.com' . html_entity_decode($row[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $out[$url]=['name'=>$name,'url'=>$url,'image'=>$image];
        }
    }
    return array_values($out);
}
function freeunipin_live_page_meta(string $html, string $fallback_name = '', string $fallback_image = ''): array {
    $name = $fallback_name; $image = $fallback_image;
    if (class_exists('DOMDocument')) {
        $old = libxml_use_internal_errors(true); $dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="UTF-8">' . $html); libxml_clear_errors(); libxml_use_internal_errors($old);
        $h1 = $dom->getElementsByTagName('h1')->item(0); if ($h1 && trim($h1->textContent) !== '') $name = trim(preg_replace('/\s+/', ' ', $h1->textContent));
        foreach ($dom->getElementsByTagName('img') as $img) { if (strcasecmp((string)$img->getAttribute('alt'), 'Product image') === 0) { $image = freeunipin_original_image_url((string)$img->getAttribute('src')); break; } }
    }
    if ($name === $fallback_name && preg_match('~<h1[^>]*>(.*?)</h1>~is', $html, $hm)) $name=trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode($hm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
    if ($image === $fallback_image && preg_match('~<img[^>]+alt=[\"\']Product image[\"\'][^>]+src=[\"\']([^\"\']+)~i', $html, $im)) $image=freeunipin_original_image_url($im[1]);
    // Next.js RSC serializes the live package list as \"packages\":[...].
    $packages = [];
    if (preg_match('~\\\\"packages\\\\":(\[.*?\]),\\\\"user\\\\":~s', $html, $m)) {
        $serialized = json_decode('"' . $m[1] . '"');
        $decoded = is_string($serialized) ? json_decode($serialized, true) : null;
        if (is_array($decoded)) $packages = $decoded;
    }
    return ['name'=>$name, 'image'=>$image, 'packages'=>$packages];
}
function freeunipin_live_tag_map(): array {
    $map = [];
    foreach (freeunipin_catalog() as $code => $group) foreach ((array)($group['items'] ?? []) as $item) {
        $key = strtolower(trim((string)($item[0] ?? '')));
        $tag = trim((string)($item[1] ?? ''));
        if ($key !== '' && $tag !== '') $map[$key][] = ['tag'=>$tag, 'code'=>$code];
    }
    return $map;
}
function freeunipin_group_by_alias(string $page_name): string {
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (freeunipin_catalog() as $code => $group) foreach ((array)($group['aliases'] ?? []) as $a) $map[strtolower(trim((string)$a))] = $code;
    }
    return $map[strtolower(trim($page_name))] ?? '';
}
function freeunipin_unipin_tag_by_price(float $usd): string {
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach ((array)(freeunipin_catalog()['fu_unipin_bd']['items'] ?? []) as $it) {
            if (!empty($it[3]) || !empty($it[4])) continue; // skip duplicate / hidden tag_lines
            $map[number_format((float)$it[2], 2, '.', '')] = (string)$it[1];
        }
    }
    return $map[number_format($usd, 2, '.', '')] ?? '';
}
function freeunipin_live_slug_code(string $url): string {
    if (preg_match('#/topup/([0-9]+)#', $url, $m)) return 'fu_web_' . $m[1];
    return 'fu_web_' . substr(sha1($url), 0, 12);
}
function freeunipin_live_stock_label(?int $stock, string $status = ''): string {
    if ($status === 'unavailable_tag_line') return 'Unavailable — API mapping needed';
    if ($stock === null) return 'Stock unknown';
    if ($stock <= 0) return 'Out of stock';
    if ($stock >= 1000000) return number_format($stock / 1000000, 1) . 'M pcs available';
    if ($stock >= 1000) return rtrim(rtrim(number_format($stock / 1000, 1), '0'), '.') . 'k pcs available';
    return number_format($stock) . ' pcs available';
}
// Tag_lines straight from the Reseller API (GET /api/resaleorder/packages). The public website
// hides tag_line for some games (e.g. Mobile Legends: every package tag_line is null there),
// which left those products "Unavailable — API mapping needed". The API always carries the
// tag_line, so sync resolves missing tags from here first.
// Returns ['by_id'=>[package_id=>tag], 'by_product'=>["product|name"=>tag], 'by_name_price'=>["name|price"=>tag]]
// (only unambiguous entries are kept in the name maps).
function freeunipin_api_tag_map(): array {
    $by_id = []; $by_product = []; $by_name_price = []; $dup_product = []; $dup_np = []; $cost_by_tag = [];
    if (!freeunipin_configured()) return ['by_id'=>$by_id, 'by_product'=>$by_product, 'by_name_price'=>$by_name_price, 'cost_by_tag'=>$cost_by_tag];
    for ($page = 1; $page <= 10; $page++) {
        $res = freeunipin_request('GET', '/api/resaleorder/packages', null, ['page'=>$page, 'limit'=>500]);
        $pkgs = (array)($res['packages'] ?? []);
        if (!$pkgs) break;
        foreach ($pkgs as $p) {
            if (!is_array($p)) continue;
            $tag = trim((string)($p['tag_line'] ?? ''));
            if ($tag === '' || strtolower($tag) === 'null') continue;
            $pid = trim((string)($p['package_id'] ?? ''));
            if ($pid !== '') $by_id[$pid] = $tag;
            $cost_by_tag[$tag] = ['price'=>(float)($p['price'] ?? 0), 'base_price'=>(float)($p['base_price'] ?? 0)];
            $name = strtolower(trim((string)($p['name'] ?? '')));
            $product = strtolower(trim((string)($p['product_name'] ?? '')));
            if ($name !== '' && $product !== '') {
                $k = $product . '|' . $name;
                if (isset($by_product[$k]) && $by_product[$k] !== $tag) $dup_product[$k] = true; else $by_product[$k] = $tag;
            }
            if ($name !== '') {
                foreach (['price', 'base_price'] as $field) {
                    if (!isset($p[$field]) || (float)$p[$field] <= 0) continue;
                    $k = $name . '|' . number_format((float)$p[$field], 2, '.', '');
                    if (isset($by_name_price[$k]) && $by_name_price[$k] !== $tag) $dup_np[$k] = true; else $by_name_price[$k] = $tag;
                }
            }
        }
        $total = (int)($res['total'] ?? 0);
        if ($total > 0 && $page * 500 >= $total) break;
        if (count($pkgs) < 500) break;
    }
    foreach (array_keys($dup_product) as $k) unset($by_product[$k]);
    foreach (array_keys($dup_np) as $k) unset($by_name_price[$k]);
    return ['by_id'=>$by_id, 'by_product'=>$by_product, 'by_name_price'=>$by_name_price, 'cost_by_tag'=>$cost_by_tag];
}
function freeunipin_sync_live_catalog(): array {
    $t0=microtime(true); $stage=function($m) use($t0){ $line='[fu-sync] '.$m.' +'.round(microtime(true)-$t0,1).'s'; error_log($line); if(!empty($GLOBALS['fu_stage_echo'])){ echo $line."\n"; @ob_flush(); flush(); } try{ db()->prepare("INSERT INTO settings (setting_key,value) VALUES ('fu_sync_stage',?) ON DUPLICATE KEY UPDATE value=VALUES(value)")->execute([$line.' '.date('H:i:s')]); }catch(Throwable $e){} };
    $stage('start'); freeunipin_ensure_live_columns(); $stage('ensure');
    $category = freeunipin_public_fetch('https://freeunipin.com/category/1');
    if ($category === '') throw new RuntimeException('Could not read Free Unipin public catalog page.');
    $links = freeunipin_live_page_links($category);
    if (!$links) throw new RuntimeException('No public Free Unipin top-up pages were found.');
    $stage('category links '.count($links)); $tag_map = freeunipin_live_tag_map();
    $api_tags = freeunipin_api_tag_map(); $stage('api tags '.count($api_tags['by_id']));
    $source_codes = ['18'=>'fu_uid_bd','90'=>'fu_unipin_bd','91'=>'fu_imo','71'=>'fu_ff_bd','81'=>'fu_ff_bd','92'=>'fu_uid_tw','97'=>'fu_bigo','96'=>'fu_roblox_us','95'=>'fu_ff_sgmy','79'=>'fu_shell_sg','77'=>'fu_ff_like','74'=>'fu_pubg_uc','73'=>'fu_ff_id'];
    $pdo = db(); $cat = $pdo->prepare('SELECT id FROM categories WHERE name=? LIMIT 1'); $cat->execute(['Free Unipin']); $cat_id = (int)$cat->fetchColumn();
    if (!$cat_id) { $pdo->prepare('INSERT INTO categories (name, sort_order, status) VALUES (?,50,1)')->execute(['Free Unipin']); $cat_id=(int)$pdo->lastInsertId(); }
    $__r=provider_pricing_rule('freeunipin'); $rate=$__r['rate']; $mode=$__r['mode']; $markup=$__r['value']; $gw=$__r['gateway']; $other=$__r['other'];
    $result=['games'=>0,'packages_added'=>0,'packages_updated'=>0,'unknown'=>0,'pages'=>count($links)]; $sort=0;
    $stage('fetching pages'); $pages_html = freeunipin_public_fetch_multi(array_map(fn($l)=>(string)$l['url'], array_values($links)));
    $stage('pages fetched '.count(array_filter($pages_html)));
    // Preload existing rows: per-item SELECTs to TiDB made sync take minutes.
    $svc_by_code=[]; foreach($pdo->query("SELECT * FROM services WHERE provider_name='freeunipin'")->fetchAll() as $r) $svc_by_code[(string)$r['provider_game_code']]=$r;
    $prod_by_key=[]; foreach($pdo->query("SELECT * FROM products WHERE provider_name='freeunipin'")->fetchAll() as $r){ foreach(['provider_source_id','provider_pack','name'] as $f){ $v=trim((string)($r[$f]??'')); if($v!=='') $prod_by_key[$r['service_id'].'|'.$v] ??= $r; } }
    $stage('preloaded svc '.count($svc_by_code).' prod '.count($prod_by_key));
    foreach ($links as $link) {
        $html=$pages_html[$link['url']] ?? ''; if ($html==='') continue;
        $meta=freeunipin_live_page_meta($html,(string)$link['name'],(string)$link['image']); $name=trim((string)$meta['name']); if ($name==='') continue;
        $code=freeunipin_live_slug_code($link['url']); $image=(string)$meta['image'];
        $service=$svc_by_code[$code] ?? null;
        if (!$service) { $pdo->prepare("INSERT INTO services (category_id,name,description,image,sort_order,status,requires_user_id,requires_server_id,requires_char_name,provider_name,provider_game_code) VALUES (?,?,?, ?,?,?,1,0,0,'freeunipin',?)")->execute([$cat_id,$name,'Live Free Unipin catalog',$image,$sort+=10,1, $code]); $service_id=(int)$pdo->lastInsertId(); $result['games']++; }
        else { $service_id=(int)$service['id']; $pdo->prepare("UPDATE services SET name=?, image=COALESCE(NULLIF(?,''),image), status=1 WHERE id=?")->execute([$name,$image,$service_id]); }
        $items=(array)($meta['packages'] ?? []); $order=0;
        foreach ($items as $item) {
            if (!is_array($item)) continue; $source_id=trim((string)($item['id'] ?? '')); $pname=trim((string)($item['name'] ?? '')); if ($source_id==='' || $pname==='') continue;
            $usd=(float)($item['sale_price'] ?? 0); if ($usd<=0) continue; $stock=array_key_exists('stock',$item) ? (int)$item['stock'] : null; $hidden=!empty($item['is_hide']);
            $tag=trim((string)($item['tag_line'] ?? '')); if ($tag==='' || strtolower($tag)==='null') $tag='';
            $page_id = ''; if (preg_match('#/topup/([0-9]+)#', $link['url'], $pm)) $page_id=(string)$pm[1];
            if ($tag==='') {
                // Reseller API first: exact package id, then product+name, then name+price.
                $tag = $api_tags['by_id'][$source_id]
                    ?? $api_tags['by_product'][strtolower($name) . '|' . strtolower($pname)]
                    ?? $api_tags['by_name_price'][strtolower($pname) . '|' . number_format($usd, 2, '.', '')]
                    ?? '';
            }
            if ($tag==='') {
                $choices=$tag_map[strtolower($pname)] ?? [];
                $source_code=freeunipin_group_by_alias($name) ?: ($source_codes[$page_id] ?? '');
                if ($source_code !== '') {
                    $first='';
                    foreach ((array)(freeunipin_catalog()[$source_code]['items'] ?? []) as $known) if (strcasecmp(trim((string)$known[0]),$pname)===0) {
                        if ($first==='') $first=(string)$known[1];
                        if (abs((float)$known[2]-$usd) <= 0.0051) { $tag=(string)$known[1]; break; } // website shows 2 decimals
                    }
                    if ($tag==='') $tag=$first;
                }
                if ($tag==='' && count($choices)===1) $tag=(string)$choices[0]['tag'];
                // Free Unipin told us: packages that show no tag_line on the website are ordered with the Unipin (BD) tag_line of the same price.
                if ($tag==='') $tag=freeunipin_unipin_tag_by_price($usd); // support confirmed: packages without a tag_line are ordered with the Unipin (BD) tag_line of the same price
            }
            // Website sale_price is capped/wrong for some new games (Yalla 300/500 priced as 100,
            // Xbox 25/50/100 all the same). If our real API cost is above the website price, price
            // from the API base price instead so a mapped package can never sell at a loss.
            if ($tag !== '' && isset($api_tags['cost_by_tag'][$tag])) {
                $api_cost = $api_tags['cost_by_tag'][$tag];
                if ($api_cost['price'] > $usd && $api_cost['base_price'] > $usd) $usd = $api_cost['base_price'];
            }
            $provider_pack=$tag!=='' ? $tag : 'live:' . $source_id; $stock_status=($tag===''?'unavailable_tag_line':(($stock!==null && $stock<=0)?'out_of_stock':'available')); if ($tag==='') $result['unknown']++;
            $old_stock = null;
            $total=pricing_total_cost($usd,$rate,$gw,$other); $price=pricing_selling_price($total,$mode,$markup); $group=freeunipin_group_label($pname,'topup'); $requires_user=preg_match('/voucher|gift card|unipin|uc kh/i',$name) ? 0 : 1; $order+=10;
            $old=$prod_by_key[$service_id.'|'.$source_id] ?? $prod_by_key[$service_id.'|'.$provider_pack] ?? $prod_by_key[$service_id.'|'.$pname] ?? null;
            if ($old) {
                $old_stock = array_key_exists('provider_stock_count',$old) && $old['provider_stock_count'] !== null ? (int)$old['provider_stock_count'] : null;
                $price_sql=((int)($old['price_locked']??0)===1)?'price':'?';
                $sql="UPDATE products SET name=?,group_label=?,provider_name='freeunipin',provider_product_id=?,provider_pack=?,provider_price=?,provider_currency='USD',cost_usd=?,dollar_rate=?,gateway_fee=?,other_cost=?,pricing_mode=?,markup_value=?,price=".$price_sql.",provider_stock_status=?,provider_stock_count=?,provider_source_id=?,requires_user_id=?,status=?,provider_updated_at=NOW(),image=COALESCE(NULLIF(?,''),image) WHERE id=?";
                $args=[$pname,$group,$source_id,$provider_pack,$usd,$usd,$rate,$gw,$other,$mode,$markup]; if ($price_sql!=='price') $args[]=$price; $args=array_merge($args,[$stock_status,$stock,$source_id,$requires_user,($hidden||$tag==='')?0:1,$image,(int)$old['id']]); $pdo->prepare($sql)->execute($args); if ($old_stock !== null && $old_stock <= 0 && $stock !== null && $stock > 0) stock_notify_restock((int)$old['id']); $result['packages_updated']++;
            } else {
                $pdo->prepare("INSERT INTO products (service_id,name,group_label,price,image,sort_order,status,provider_name,provider_product_id,provider_pack,provider_price,provider_currency,cost_usd,dollar_rate,gateway_fee,other_cost,pricing_mode,markup_value,price_locked,provider_stock_status,provider_stock_count,provider_source_id,requires_user_id,requires_server_id,requires_char_name,provider_updated_at) VALUES (?,?,?,?,?,?,?,'freeunipin',?,?,?,'USD',?,?,?,?,?,?,0,?,?,?,?,0,0,NOW())")->execute([$service_id,$pname,$group,$price,$image,$order,($hidden||$tag==='')?0:1,$source_id,$provider_pack,$usd,$usd,$rate,$gw,$other,$mode,$markup,$stock_status,$stock,$source_id,$requires_user]); $result['packages_added']++;
            }
        }
    }
    try { $pdo->exec("UPDATE services s SET s.status=0 WHERE s.provider_name='freeunipin' AND NOT EXISTS (SELECT 1 FROM products p WHERE p.service_id=s.id AND p.status=1)"); $pdo->exec("UPDATE services s SET s.status=1 WHERE s.provider_name='freeunipin' AND EXISTS (SELECT 1 FROM products p WHERE p.service_id=s.id AND p.status=1)"); } catch (Throwable $e) {}
    $stage('done'); return $result;
}

function freeunipin_logo_map(): array {
    static $m = null;
    if ($m === null) $m = (array)(require __DIR__ . '/freeunipin_logos.php');
    return $m;
}

// Best logo for a game: Free Unipin's own picture if we know it, else the bundled badge, else ''.
function freeunipin_logo_for(string $code, string $name = ''): string {
    $m = freeunipin_logo_map();
    if (isset($m['codes'][$code])) return (string)$m['codes'][$code];
    $key = strtolower(trim($name));
    if ($key !== '' && isset($m['names'][$key])) return (string)$m['names'][$key];
    if (preg_match('/^fu_[a-z0-9_]+$/', $code) && is_file(__DIR__ . '/../assets/fu-logos/' . $code . '.svg')) return 'assets/fu-logos/' . $code . '.svg';
    return '';
}

function freeunipin_group_label(string $name, string $kind): string {
    if (stripos($name, 'level up') !== false) return 'Level Up Pass';
    if (preg_match('/weekly|monthly/i', $name)) return 'Memberships';
    if ($kind === 'voucher') return 'Vouchers';
    if (stripos($name, 'like') !== false) return 'Likes';
    return 'Top Up';
}

/**
 * Creates (or tops up) the Free Unipin games and packages. Re-running never overwrites a package
 * you already edited - it only adds the ones that are missing.
 * Returns [services_added, products_added, products_disabled_for_duplicate_tag].
 */
function freeunipin_import_catalog(): array {
    $pdo = db();
    $cat = $pdo->prepare('SELECT id FROM categories WHERE name=? LIMIT 1');
    $cat->execute(['Free Unipin']);
    $cat_id = (int)$cat->fetchColumn();
    if (!$cat_id) {
        $pdo->prepare('INSERT INTO categories (name, sort_order, status) VALUES (?, 50, 1)')->execute(['Free Unipin']);
        $cat_id = (int)$pdo->lastInsertId();
    }
    $__r     = provider_pricing_rule('freeunipin');
    $rate    = $__r['rate'];
    $mode    = $__r['mode'];
    $markup  = $__r['value'];
    $gw_fee  = $__r['gateway'];
    $other   = $__r['other'];

    $svc_added = $prod_added = $prod_disabled = 0;
    $sort = 0;
    foreach (freeunipin_catalog() as $code => $group) {
        $sort += 10;
        $kind = (string)$group['kind'];
        $find = $pdo->prepare("SELECT id FROM services WHERE provider_name='freeunipin' AND provider_game_code=? LIMIT 1");
        $find->execute([$code]);
        $service_id = (int)$find->fetchColumn();
        // A game whose every package is hidden at Free Unipin would show up as an empty page, so keep it off the shop.
        $sellable = 0;
        foreach ($group['items'] as $it) { if (empty($it[3]) && empty($it[4])) $sellable++; }
        if (!$service_id) {
            $logo = freeunipin_logo_for($code, (string)$group['name']);
            $pdo->prepare("INSERT INTO services (category_id, name, description, image, sort_order, status, requires_user_id, requires_server_id, requires_char_name, provider_name, provider_game_code) VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0, 'freeunipin', ?)")
                ->execute([$cat_id, $group['name'], 'Fast & reliable delivery', $logo, $sort, $sellable > 0 ? 1 : 0, $kind === 'voucher' ? 0 : 1, $code]);
            $service_id = (int)$pdo->lastInsertId();
            $svc_added++;
        }
        $order_no = 0;
        foreach ($group['items'] as $item) {
            $name = $item[0]; $tag = $item[1]; $usd = $item[2]; $dup = !empty($item[3]); $hidden = !empty($item[4]);
            $order_no += 10;
            $exists = $pdo->prepare('SELECT id FROM products WHERE service_id=? AND provider_pack=? LIMIT 1');
            $exists->execute([$service_id, $tag]);
            if ($exists->fetchColumn()) continue;
            $total = pricing_total_cost((float)$usd, $rate, $gw_fee, $other);
            $price = pricing_selling_price($total, $mode, $markup);
            $status = ($dup || $hidden) ? 0 : 1; // duplicate tag_line or hidden at Free Unipin: stay off until you confirm
            $pdo->prepare("INSERT INTO products (service_id, name, group_label, price, sort_order, status, provider_name, provider_product_id, provider_pack, provider_price, provider_currency, cost_usd, dollar_rate, gateway_fee, other_cost, pricing_mode, markup_value, price_locked, provider_stock_status, requires_user_id, requires_server_id, requires_char_name, provider_updated_at) VALUES (?, ?, ?, ?, ?, ?, 'freeunipin', ?, ?, ?, 'USD', ?, ?, ?, ?, ?, ?, 0, 'available', ?, 0, 0, NOW())")
                ->execute([$service_id, $name, $hidden ? 'Hidden - verify price' : freeunipin_group_label($name, $kind), $price, $order_no, $status, $tag, $tag, $usd, $usd, $rate, $gw_fee, $other, $mode, $markup, $kind === 'voucher' ? 0 : 1]);
            $prod_added++;
            if ($dup || $hidden) $prod_disabled++;
        }
    }
    return [$svc_added, $prod_added, $prod_disabled];
}

/**
 * Gives every Free Unipin game its logo. Fills empty logos and upgrades the bundled placeholder badge to
 * Free Unipin's own picture when we know it. A logo you uploaded or pasted yourself is never touched.
 * Returns the number of games updated.
 */
function freeunipin_fix_logos(): int {
    $n = 0;
    $rows = db()->query("SELECT id, name, provider_game_code, image FROM services WHERE provider_name='freeunipin'")->fetchAll();
    foreach ($rows as $r) {
        $cur = trim((string)$r['image']);
        if ($cur !== '' && strpos($cur, 'assets/fu-logos/') !== 0) continue; // your own logo: leave it
        $logo = freeunipin_logo_for((string)$r['provider_game_code'], (string)$r['name']);
        if ($logo === '' || $logo === $cur) continue;
        db()->prepare('UPDATE services SET image=? WHERE id=?')->execute([$logo, (int)$r['id']]);
        $n++;
    }
    return $n;
}

/**
 * Bulk add: one package per line, "Name | tag_line | USD price" (separator can be | or TAB; a leading $ is fine).
 * Adds to an existing Free Unipin game ($service_id) or creates a new game ($new_game_name + $kind).
 * Never overwrites an existing package. A tag_line already used by another game comes in DISABLED.
 * Returns ['games' => n, 'added' => n, 'skipped' => n, 'disabled' => n, 'bad' => [lines that could not be read]].
 */
function freeunipin_bulk_add(int $service_id, string $new_game_name, string $kind, string $lines, bool $enable): array {
    $pdo = db();
    $res = ['games' => 0, 'added' => 0, 'skipped' => 0, 'disabled' => 0, 'bad' => []];
    if ($service_id <= 0) {
        $new_game_name = trim($new_game_name);
        if ($new_game_name === '') throw new RuntimeException('Choose a game or type a new game name.');
        $cat = $pdo->prepare('SELECT id FROM categories WHERE name=? LIMIT 1');
        $cat->execute(['Free Unipin']);
        $cat_id = (int)$cat->fetchColumn();
        if (!$cat_id) {
            $pdo->prepare('INSERT INTO categories (name, sort_order, status) VALUES (?, 50, 1)')->execute(['Free Unipin']);
            $cat_id = (int)$pdo->lastInsertId();
        }
        $code = 'fu_x_' . substr(preg_replace('/[^a-z0-9]+/', '_', strtolower($new_game_name)), 0, 40);
        $find = $pdo->prepare("SELECT id FROM services WHERE provider_name='freeunipin' AND provider_game_code=? LIMIT 1");
        $find->execute([$code]);
        $service_id = (int)$find->fetchColumn();
        if (!$service_id) {
            $pdo->prepare("INSERT INTO services (category_id, name, description, image, sort_order, status, requires_user_id, requires_server_id, requires_char_name, provider_name, provider_game_code) VALUES (?, ?, 'Fast & reliable delivery', ?, 900, 1, ?, 0, 0, 'freeunipin', ?)")
                ->execute([$cat_id, $new_game_name, freeunipin_logo_for($code, $new_game_name), $kind === 'voucher' ? 0 : 1, $code]);
            $service_id = (int)$pdo->lastInsertId();
            $res['games']++;
        }
    }
    $chk = $pdo->prepare("SELECT * FROM services WHERE id=? AND provider_name='freeunipin'");
    $chk->execute([$service_id]);
    $svc = $chk->fetch();
    if (!$svc) throw new RuntimeException('That game is not a Free Unipin game.');
    $needs_user = (int)$svc['requires_user_id'];
    $kind_label = $needs_user ? 'topup' : 'voucher';

    $__r    = provider_pricing_rule('freeunipin');
    $rate   = $__r['rate'];
    $mode   = $__r['mode'];
    $markup = $__r['value'];
    $gw_fee = $__r['gateway'];
    $other  = $__r['other'];

    $sort = (int)$pdo->query('SELECT COALESCE(MAX(sort_order),0) FROM products WHERE service_id=' . (int)$service_id)->fetchColumn();
    foreach (preg_split('/\r\n|\r|\n/', $lines) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        $parts = preg_split('/\s*\|\s*|\t+/', $line);
        if (count($parts) < 3) { $res['bad'][] = $line; continue; }
        $price_txt = str_replace(['$', ',', ' '], '', array_pop($parts));
        $tag  = trim((string)array_pop($parts));
        $name = trim(implode(' ', $parts));
        $usd  = (float)$price_txt;
        if ($name === '' || $tag === '' || $usd <= 0 || strlen($tag) > 100) { $res['bad'][] = $line; continue; }
        $ex = $pdo->prepare('SELECT id FROM products WHERE service_id=? AND provider_pack=? LIMIT 1');
        $ex->execute([$service_id, $tag]);
        if ($ex->fetchColumn()) { $res['skipped']++; continue; }
        $dupe = $pdo->prepare('SELECT COUNT(*) FROM products WHERE provider_pack=? AND service_id<>?');
        $dupe->execute([$tag, $service_id]);
        $is_dup = ((int)$dupe->fetchColumn() > 0);
        $total = pricing_total_cost($usd, $rate, $gw_fee, $other);
        $price = pricing_selling_price($total, $mode, $markup);
        $status = ($enable && !$is_dup) ? 1 : 0;
        $sort += 10;
        $pdo->prepare("INSERT INTO products (service_id, name, group_label, price, sort_order, status, provider_name, provider_product_id, provider_pack, provider_price, provider_currency, cost_usd, dollar_rate, gateway_fee, other_cost, pricing_mode, markup_value, price_locked, provider_stock_status, requires_user_id, requires_server_id, requires_char_name, provider_updated_at) VALUES (?, ?, ?, ?, ?, ?, 'freeunipin', ?, ?, ?, 'USD', ?, ?, ?, ?, ?, ?, 0, 'available', ?, 0, 0, NOW())")
            ->execute([$service_id, mb_substr($name, 0, 150), freeunipin_group_label($name, $kind_label), $price, $sort, $status, $tag, $tag, $usd, $usd, $rate, $gw_fee, $other, $mode, $markup, $needs_user]);
        $res['added']++;
        if ($status === 0) $res['disabled']++;
    }
    return $res;
}
