<?php
declare(strict_types=1);

/**
 * ZBR X LIKE (zbrlike.com/ghostxlike) - Free Fire "Likes" provider.
 *
 * It works exactly like the Bay2Game / Free Unipin integrations:
 *   services.provider_name      = 'zbrlike'
 *   products.provider_pack      = ZBR X LIKE package code ("pkgorder", e.g. "200lk"). Leave the
 *                                  product's provider_pack EMPTY to use their default package
 *                                  (220 LIKE INSTANT) instead of sending pkgorder at all.
 *   orders.provider_name        = 'zbrlike'
 * provider_submit_order() (config.php) routes every order of a ZBR X LIKE product here, so checkout,
 * wallet, gifts and the admin "Submit/Recheck" buttons keep working unchanged.
 *
 * Endpoint (documented, GET only), base https://zbrlike.com/ghostxlike :
 *   ?region=BD&uid={uid}&pkgorder={code}&userkey=YOUR_KEY
 *
 * The call is fully synchronous: within one HTTP request (allow up to ~120s) ZBR X LIKE either
 * delivers the likes and charges your wallet (status 1), reports the UID already received likes
 * today and refunds you automatically (status 2), or fails/refunds (402/502/4xx). There is no
 * separate "check order" endpoint and no webhook - the one response IS the final word, which also
 * means it is safe to call again for the same order: a same-day repeat simply comes back as
 * status 2 (nothing charged, nothing re-delivered), it never double-delivers or double-charges.
 */

defined('ZBRLIKE_API_KEY')  || define('ZBRLIKE_API_KEY',  getenv('ZBRLIKE_API_KEY') ?: '');
defined('ZBRLIKE_BASE_URL') || define('ZBRLIKE_BASE_URL', 'https://zbrlike.com/ghostxlike');

// ZBR X LIKE's own region server codes (used as the drop-down for products.requires_server_id,
// and as the fallback when an order carries no server/region at all).
const ZBRLIKE_REGIONS = ['BD','IND','SG','ID','TH','PK','ME','BR','SAC','NA','EU','VN','TW','RU'];
const ZBRLIKE_DEFAULT_REGION = 'BD';

function zbrlike_configured(): bool {
    return ZBRLIKE_API_KEY !== '' && strpos(ZBRLIKE_API_KEY, 'PASTE_') !== 0;
}

/**
 * One API call. Always returns an array with at least ['success'=>bool, 'http_code'=>int].
 * 'network' => true means we do not know whether the provider processed the request (timeout /
 * unreadable response / 5xx) - the caller must treat that as "unknown", never as a plain failure.
 */
function zbrlike_request(string $uid, string $region, string $pkgorder = ''): array {
    if (!zbrlike_configured()) return ['success' => false, 'http_code' => 0, 'message' => 'ZBR X LIKE API key is not configured', 'status' => 0];
    $region = strtoupper(trim($region)) ?: ZBRLIKE_DEFAULT_REGION;
    $query = ['region' => $region, 'uid' => $uid, 'userkey' => ZBRLIKE_API_KEY];
    if ($pkgorder !== '') $query['pkgorder'] = $pkgorder;
    $url = rtrim(ZBRLIKE_BASE_URL, '/') . '?' . http_build_query($query);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPGET        => true,
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        // The provider documents requests taking up to ~1 minute; give it real headroom.
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 115,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
    ]);
    $raw = curl_exec($ch);
    $error = curl_error($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($error) return ['success' => false, 'http_code' => $http, 'message' => $error, 'network' => true, 'status' => 0];
    $data = json_decode((string)$raw, true);
    if (!is_array($data)) return ['success' => false, 'http_code' => $http, 'message' => 'Invalid ZBR X LIKE response (HTTP ' . $http . ')', 'network' => true, 'status' => 0];

    $data['http_code'] = $http;
    $status = (int)($data['status'] ?? 0);
    $data['status'] = $status;
    // status 1 = likes delivered. status 2 = already received today (not charged) - not a delivery,
    // so it is NOT treated as success here; zbrlike_submit_order() turns it into a clean local failure.
    $data['success'] = $http === 200 && $status === 1;
    // 5xx/0 with a readable body is still "we don't know for sure" from our side; the caller decides.
    if ($http >= 500 || $http === 0) $data['network'] = true;
    return $data;
}

function zbrlike_create_order(array $order): array {
    $uid = trim((string)$order['player_id']);
    $region = trim((string)($order['server_id'] ?? '')) ?: ZBRLIKE_DEFAULT_REGION;
    $pkgorder = trim((string)($order['provider_pack'] ?? ''));
    return zbrlike_request($uid, $region, $pkgorder);
}

// Writes a provider result onto the local order (same locked, idempotent updater every provider
// uses, including the automatic wallet refund to the customer when the provider failed).
function zbrlike_apply_result(int $order_id, string $status, $provider_order_id, string $note): void {
    $data = ['status' => $status];
    if ($provider_order_id !== null && $provider_order_id !== '') $data['provider_order_id'] = (string)$provider_order_id;
    provider_update_from_response($order_id, $data, false);
    if ($note !== '') {
        db()->prepare('UPDATE orders SET provider_last_error=? WHERE id=?')->execute([mb_substr($note, 0, 500), $order_id]);
    }
}

/**
 * Sends one paid local order to ZBR X LIKE. Mirrors bay2game_submit_order(): atomic claim, never
 * submits twice, refunds the customer on a definite rejection, and keeps the order in "processing"
 * (never auto-refunds) only while the outcome is genuinely unknown (timeout / 5xx).
 */
function zbrlike_submit_order(int $order_id): array {
    $stmt = db()->prepare('SELECT o.*, p.provider_pack, s.provider_game_code, p.cost_usd, p.dollar_rate, p.gateway_fee, p.other_cost FROM orders o JOIN products p ON p.id=o.product_id JOIN services s ON s.id=o.service_id WHERE o.id=?');
    $stmt->execute([$order_id]);
    $order = $stmt->fetch();
    if (!$order) return ['success' => false, 'message' => 'Order not found'];
    if ($order['provider_order_id'] || in_array($order['fulfillment_status'], ['completed', 'processing', 'refunded'], true)) return ['success' => true, 'message' => 'Already submitted', 'data' => $order];
    if (trim((string)$order['player_id']) === '') return ['success' => false, 'message' => 'Order has no Free Fire UID'];
    if (!zbrlike_configured()) return ['success' => false, 'message' => 'ZBR X LIKE API is not configured'];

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
        $pdo->prepare("UPDATE orders SET status='processing', fulfillment_status='processing', provider_name='zbrlike', provider_attempts=provider_attempts+1, provider_last_error=NULL, provider_cost_usd=?, cost_dollar_rate=?, gateway_fee=?, other_cost=?, total_cost_bdt=?, gross_profit=?, profit_margin=?, submitted_at=NOW() WHERE id=?")
            ->execute([$snapshot['provider_cost_usd'], $snapshot['cost_dollar_rate'], $snapshot['gateway_fee'], $snapshot['other_cost'], $snapshot['total_cost_bdt'], $snapshot['gross_profit'], $snapshot['profit_margin'], $order_id]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['success' => false, 'message' => 'Could not claim provider submission'];
    }

    $response = zbrlike_create_order($order);
    $status = (int)($response['status'] ?? 0);

    // Timeout / 5xx / unreadable body: we genuinely do not know if the likes were sent and the
    // provider wallet charged. There is no check-order endpoint, so leave it "processing" for a
    // human (or zbrlike_poll_processing(), see below) to resolve with a safe resubmit later.
    if (!empty($response['network'])) {
        $msg = 'ZBR X LIKE did not answer (' . (string)($response['message'] ?? 'unknown') . '). Order kept in processing - use "Recheck/Submit" in the admin orders page to try again safely.';
        db()->prepare('UPDATE orders SET provider_last_error=? WHERE id=?')->execute([mb_substr($msg, 0, 500), $order_id]);
        return ['success' => true, 'message' => $msg, 'response' => $response];
    }

    // status 1: delivered and charged - done.
    if ($status === 1) {
        zbrlike_apply_result($order_id, 'successful', (string)($response['OrderNo'] ?? $order['order_no']), '');
        return ['success' => true, 'response' => $response];
    }

    // status 2: this UID already received its likes today. Nothing was charged on the provider
    // side (it auto-refunds itself), so this local order simply cannot be fulfilled right now.
    if ($status === 2) {
        $message = 'This Free Fire UID already received likes today from ZBR X LIKE. Try again after the daily reset, or refund.';
        db()->prepare('UPDATE orders SET provider_last_error=?, status="failed", fulfillment_status="failed" WHERE id=?')->execute([$message, $order_id]);
        if (($order['payment_method'] ?? '') === 'wallet' && ($order['payment_status'] ?? '') === 'paid') {
            refund_order_to_wallet($order_id, $message . ' — automatic wallet refund');
        } else {
            db()->prepare("UPDATE orders SET refund_note='UID already received likes today; manual gateway refund required' WHERE id=?")->execute([$order_id]);
        }
        return ['success' => false, 'message' => $message, 'response' => $response];
    }

    // Anything else (402 insufficient_balance, 502 delivery_failed, 401/403/400/409/429 ...):
    // a definite rejection. The provider refunds its own wallet automatically for 402/502, so the
    // only thing left to do here is fail the local order and refund the customer.
    $message = (string)($response['message'] ?? $response['error'] ?? 'ZBR X LIKE rejected the order');
    if ((stripos($message, 'insufficient') !== false || stripos($message, 'balance') !== false || (int)($response['http_code'] ?? 0) === 402) && function_exists('telegram_notify_admin')) {
        try { telegram_notify_admin("⚠️ <b>ZBR X LIKE balance problem</b>\nOrder " . $order['order_no'] . " was refunded to the customer. Check/top up your ZBR X LIKE wallet.\n" . $message); } catch (Throwable $e) {}
    }
    if ((int)($response['http_code'] ?? 0) === 401 || (int)($response['http_code'] ?? 0) === 403) {
        if (function_exists('telegram_notify_admin')) {
            try { telegram_notify_admin("⚠️ <b>ZBR X LIKE API key problem</b>\nOrder " . $order['order_no'] . " was refunded to the customer. The API key is invalid/revoked or not enabled.\n" . $message); } catch (Throwable $e) {}
        }
    }
    db()->prepare('UPDATE orders SET provider_last_error=?, status="failed", fulfillment_status="failed" WHERE id=?')->execute([mb_substr($message, 0, 500), $order_id]);
    if (($order['payment_method'] ?? '') === 'wallet' && ($order['payment_status'] ?? '') === 'paid') {
        refund_order_to_wallet($order_id, $message . ' — automatic wallet refund');
    } else {
        db()->prepare("UPDATE orders SET refund_note='Provider rejected order; manual gateway refund required' WHERE id=?")->execute([$order_id]);
    }
    return ['success' => false, 'message' => $message, 'response' => $response];
}

// Admin "Recheck" button / cron poller: for ZBR X LIKE there is no separate check-order endpoint,
// so "rechecking" means safely calling the same endpoint again. Because the provider itself treats
// a same-UID same-day repeat as "already received" (status 2, never a double delivery or charge),
// this is always safe to call, even if the first attempt actually succeeded.
function zbrlike_recheck_order(array $order): array {
    if (($order['fulfillment_status'] ?? '') !== 'processing') return ['success' => true, 'message' => 'Order is not pending with ZBR X LIKE'];
    db()->prepare("UPDATE orders SET fulfillment_status='pending', provider_order_id=NULL WHERE id=? AND fulfillment_status='processing'")->execute([(int)$order['id']]);
    return zbrlike_submit_order((int)$order['id']);
}

// Cron helper: orders that were sent but got stuck "processing" because ZBR X LIKE's answer
// timed out or the host restarted mid-request.
function zbrlike_poll_processing(int $limit = 15): int {
    if (!zbrlike_configured()) return 0;
    $stmt = db()->prepare("SELECT * FROM orders WHERE provider_name='zbrlike' AND fulfillment_status='processing' AND submitted_at < (NOW() - INTERVAL 3 MINUTE) ORDER BY id ASC LIMIT " . (int)$limit);
    $stmt->execute();
    $n = 0;
    foreach ($stmt->fetchAll() as $order) {
        $r = zbrlike_recheck_order($order);
        if (!empty($r['success'])) $n++;
    }
    return $n;
}
