<?php
declare(strict_types=1);

/**
 * Bay2Game (api.bay2game.xyz) - top-up provider that replaces provider.
 *
 * It works exactly like the provider / Free Unipin integrations:
 *   services.provider_name      = 'bay2game'
 *   services.provider_game_code = 'b2g_' + Bay2Game game_code     (prefix keeps codes apart from other providers)
 *   products.provider_pack      = Bay2Game product_code           (what selects the package on their side)
 *   orders.provider_name        = 'bay2game'
 * provider_submit_order() (config.php) routes every order of a Bay2Game game here, so checkout, wallet,
 * gateway webhook, gifts and the admin buttons keep working unchanged.
 *
 * Documented endpoints (api_key as query parameter), base https://api.bay2game.xyz/api :
 *   /profile  /categories  /products?game_code=  /create_order  /check_order?reference=
 * create_order is processed instantly: the answer is SUCCESS (delivered, balance deducted) or FAILED (nothing
 * delivered, nothing charged). The unique `reference` we send is our own order number.
 */

defined('BAY2GAME_API_KEY')  || define('BAY2GAME_API_KEY',  getenv('BAY2GAME_API_KEY') ?: '');
defined('BAY2GAME_BASE_URL') || define('BAY2GAME_BASE_URL', 'https://api.bay2game.xyz/api');

const BAY2GAME_CODE_PREFIX = 'b2g_';

function bay2game_configured(): bool {
    return BAY2GAME_API_KEY !== '' && strpos(BAY2GAME_API_KEY, 'PASTE_') !== 0;
}

// Bay2Game pushes status changes to a callback URL. The payload format is not documented, so the URL
// carries a secret token and the body is never trusted: we only read the order reference from it and
// re-verify through /check_order.
function bay2game_webhook_token(): string {
    return substr(hash_hmac('sha256', 'bay2game-webhook', BAY2GAME_API_KEY), 0, 24);
}

function bay2game_webhook_url(): string {
    return rtrim(SITE_URL, '/') . '/bay2game-webhook.php?k=' . bay2game_webhook_token();
}

// 'b2g_mlbb_exclusive' -> 'mlbb_exclusive' (the code Bay2Game itself uses)
function bay2game_real_game_code(string $local_code): string {
    return strpos($local_code, BAY2GAME_CODE_PREFIX) === 0 ? substr($local_code, strlen(BAY2GAME_CODE_PREFIX)) : $local_code;
}

/**
 * One API call. Always returns an array: ['success'=>bool, 'http_code'=>int, ...decoded JSON...].
 * 'network' => true means we do not know whether the provider processed the request.
 */
function bay2game_request(string $path, array $query = []): array {
    if (!bay2game_configured()) return ['success' => false, 'http_code' => 0, 'message' => 'Bay2Game API key is not configured'];
    $query = ['api_key' => BAY2GAME_API_KEY] + $query;
    $url = rtrim(BAY2GAME_BASE_URL, '/') . '/' . ltrim($path, '/') . '?' . http_build_query($query);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPGET        => true,
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_TIMEOUT        => 25,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
    ]);
    $raw = curl_exec($ch);
    $error = curl_error($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($error) return ['success' => false, 'http_code' => $http, 'message' => $error, 'network' => true];
    $data = json_decode((string)$raw, true);
    if (!is_array($data)) return ['success' => false, 'http_code' => $http, 'message' => 'Invalid Bay2Game response (HTTP ' . $http . ')', 'network' => true];
    $data['http_code'] = $http;
    $data['success'] = strtoupper((string)($data['status'] ?? '')) === 'SUCCESS';
    return $data;
}

function bay2game_profile(): array    { return bay2game_request('/profile'); }
function bay2game_categories(): array { return bay2game_request('/categories'); }
function bay2game_products(string $game_code): array { return bay2game_request('/products', ['game_code' => $game_code]); }
function bay2game_check_order(string $reference): array { return bay2game_request('/check_order', ['reference' => $reference]); }

// Maps Bay2Game's order status words (documented: success, failed) to the three states the shop uses.
function bay2game_normalize_status(?string $status): string {
    $s = strtolower(trim((string)$status));
    if (in_array($s, ['success', 'successful', 'completed', 'complete', 'delivered', 'done'], true)) return 'successful';
    if (in_array($s, ['failed', 'fail', 'failure', 'cancelled', 'canceled', 'rejected', 'refunded', 'error'], true)) return 'failed';
    return 'pending'; // pending / processing / anything unknown: keep waiting
}

/**
 * Create Order (documented): GET/POST /create_order with api_key, product_code, game_user_id, reference (unique,
 * required) and game_zone_id (optional). Response is flat: {status: SUCCESS|FAILED, message, reference, amount, ...}.
 */
function bay2game_create_order(array $order): array {
    $query = [
        'product_code' => (string)$order['provider_pack'],
        'game_user_id' => (string)$order['player_id'],
        'reference'    => (string)$order['order_no'],
    ];
    $zone = trim((string)($order['server_id'] ?? ''));
    if ($zone !== '') $query['game_zone_id'] = $zone;
    return bay2game_request('/create_order', $query);
}

// Writes a provider result onto the local order (the same locked, idempotent updater provider uses,
// including the automatic wallet refund when the provider reports a failure).
function bay2game_apply_result(int $order_id, string $status, $provider_order_id, string $note): void {
    $data = ['status' => $status];
    if ($provider_order_id !== null && $provider_order_id !== '') $data['provider_order_id'] = (string)$provider_order_id;
    provider_update_from_response($order_id, $data, false);
    if ($note !== '') {
        db()->prepare('UPDATE orders SET provider_last_error=? WHERE id=?')->execute([mb_substr($note, 0, 500), $order_id]);
    }
}

// Reads the order block out of a create_order / check_order response.
function bay2game_order_block(array $response): array {
    foreach (['order', 'data', 'result'] as $k) {
        if (isset($response[$k]) && is_array($response[$k])) return $response[$k];
    }
    return [];
}

function bay2game_is_not_found(array $r): bool {
    return stripos((string)($r['message'] ?? ''), 'not found') !== false || (int)($r['http_code'] ?? 0) === 404;
}

/**
 * Sends one paid local order to Bay2Game. Mirrors provider_submit_order(): atomic claim, never submits
 * twice, refunds the customer on a definite rejection, and keeps the order in "processing" (never
 * refunds) while the outcome is unknown.
 */
function bay2game_submit_order(int $order_id): array {
    $stmt = db()->prepare('SELECT o.*, p.provider_pack, s.provider_game_code, p.cost_usd, p.dollar_rate, p.gateway_fee, p.other_cost FROM orders o JOIN products p ON p.id=o.product_id JOIN services s ON s.id=o.service_id WHERE o.id=?');
    $stmt->execute([$order_id]);
    $order = $stmt->fetch();
    if (!$order) return ['success' => false, 'message' => 'Order not found'];
    if ($order['provider_order_id'] || in_array($order['fulfillment_status'], ['completed', 'processing', 'refunded'], true)) return ['success' => true, 'message' => 'Already submitted', 'data' => $order];
    if (trim((string)$order['provider_pack']) === '') return ['success' => false, 'message' => 'Product has no Bay2Game product_code'];
    if (!bay2game_configured()) return ['success' => false, 'message' => 'Bay2Game API is not configured'];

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
        $pdo->prepare("UPDATE orders SET status='processing', fulfillment_status='processing', provider_name='bay2game', provider_attempts=provider_attempts+1, provider_last_error=NULL, provider_cost_usd=?, cost_dollar_rate=?, gateway_fee=?, other_cost=?, total_cost_bdt=?, gross_profit=?, profit_margin=?, submitted_at=NOW() WHERE id=?")
            ->execute([$snapshot['provider_cost_usd'], $snapshot['cost_dollar_rate'], $snapshot['gateway_fee'], $snapshot['other_cost'], $snapshot['total_cost_bdt'], $snapshot['gross_profit'], $snapshot['profit_margin'], $order_id]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['success' => false, 'message' => 'Could not claim provider submission'];
    }

    $response = bay2game_create_order($order);

    // Timeout / garbage / server error: the order MAY have been placed. Ask check_order before deciding.
    $unknown = !empty($response['network']) || (int)($response['http_code'] ?? 0) >= 500 || (int)($response['http_code'] ?? 0) === 0;
    if ($unknown) {
        $check = bay2game_check_order((string)$order['order_no']);
        if (!empty($check['success'])) {
            $o = bay2game_order_block($check);
            $st = bay2game_normalize_status((string)($o['status'] ?? ''));
            bay2game_apply_result($order_id, $st, $o['transaction_id'] ?? null, $st === 'failed' ? 'Bay2Game reported failure' : '');
            return ['success' => true, 'message' => 'Existing provider order recovered', 'response' => $check];
        }
        if (!bay2game_is_not_found($check)) {
            $msg = 'Bay2Game did not answer (' . (string)($response['message'] ?? 'unknown') . '). Order kept in processing - use "Recheck" in the admin orders page.';
            db()->prepare('UPDATE orders SET provider_last_error=? WHERE id=?')->execute([mb_substr($msg, 0, 500), $order_id]);
            return ['success' => true, 'message' => $msg, 'response' => $response];
        }
        // "not found" on the check = Bay2Game never saw the order: fall through to a normal failure.
    }

    if (empty($response['success'])) {
        $message = (string)($response['message'] ?? 'Bay2Game rejected the order');
        // "reference must be unique": this order may already exist at Bay2Game (e.g. a retry). Ask before failing it.
        if (preg_match('/reference|duplicate|already/i', $message)) {
            $check = bay2game_check_order((string)$order['order_no']);
            if (!empty($check['success'])) {
                $o = bay2game_order_block($check);
                $st = bay2game_normalize_status((string)($o['status'] ?? ''));
                bay2game_apply_result($order_id, $st, $o['transaction_id'] ?? (string)$order['order_no'], $st === 'failed' ? 'Bay2Game reported failure' : '');
                return ['success' => true, 'message' => 'Existing provider order recovered', 'response' => $check];
            }
        }
        if ((stripos($message, 'insufficient') !== false || stripos($message, 'balance') !== false) && function_exists('telegram_notify_admin')) {
            try { telegram_notify_admin("⚠️ <b>Bay2Game balance problem</b>\nOrder " . $order['order_no'] . " was refunded to the customer. Check/top up your Bay2Game balance.\n" . $message); } catch (Throwable $e) {}
        }
        db()->prepare('UPDATE orders SET provider_last_error=?, status="failed", fulfillment_status="failed" WHERE id=?')->execute([mb_substr($message, 0, 500), $order_id]);
        if (($order['payment_method'] ?? '') === 'wallet' && ($order['payment_status'] ?? '') === 'paid') {
            refund_order_to_wallet($order_id, $message . ' — automatic wallet refund');
        } else {
            db()->prepare("UPDATE orders SET refund_note='Provider rejected order; manual gateway refund required' WHERE id=?")->execute([$order_id]);
        }
        return ['success' => false, 'message' => $message, 'response' => $response];
    }

    // SUCCESS = delivered instantly (documented: "Top-up is processed instantly").
    bay2game_apply_result($order_id, 'successful', (string)($response['reference'] ?? $order['order_no']), '');
    return ['success' => true, 'response' => $response];
}

// Re-reads the order from Bay2Game and updates the local order. Used by the callback, the admin
// "Recheck" button and the cron poller.
function bay2game_recheck_order(array $order): array {
    $check = bay2game_check_order((string)$order['order_no']);
    if (empty($check['success'])) {
        return ['success' => false, 'message' => (string)($check['message'] ?? 'Bay2Game has no such order'), 'response' => $check];
    }
    $o = bay2game_order_block($check);
    $st = bay2game_normalize_status((string)($o['status'] ?? ''));
    bay2game_apply_result((int)$order['id'], $st, $o['transaction_id'] ?? null, $st === 'failed' ? 'Bay2Game reported failure' : '');
    return ['success' => true, 'status' => $st, 'response' => $check];
}

// Cron helper: orders that were sent but whose callback never arrived.
function bay2game_poll_processing(int $limit = 15): int {
    if (!bay2game_configured()) return 0;
    $stmt = db()->prepare("SELECT * FROM orders WHERE provider_name='bay2game' AND fulfillment_status='processing' AND submitted_at < (NOW() - INTERVAL 2 MINUTE) ORDER BY id ASC LIMIT " . (int)$limit);
    $stmt->execute();
    $n = 0;
    foreach ($stmt->fetchAll() as $order) {
        $r = bay2game_recheck_order($order);
        if (!empty($r['success'])) { $n++; continue; }
        // Bay2Game has no record for 30+ minutes: tell the admin once, never auto-refund a maybe-delivered order.
        $age = time() - strtotime((string)$order['submitted_at']);
        if ($age > 1800 && bay2game_is_not_found($r['response'] ?? []) && strpos((string)$order['provider_last_error'], 'NOT FOUND at Bay2Game') === false) {
            $msg = 'NOT FOUND at Bay2Game after 30 min - check their dashboard, then Refund or Submit manually.';
            db()->prepare('UPDATE orders SET provider_last_error=? WHERE id=?')->execute([$msg, (int)$order['id']]);
            if (function_exists('telegram_notify_admin')) {
                try { telegram_notify_admin("⚠️ <b>Bay2Game order not found</b>\nOrder: " . $order['order_no'] . "\nIt has been 'processing' for 30+ min and Bay2Game has no record of it. Check and refund/resubmit."); } catch (Throwable $e) {}
            }
        }
    }
    return $n;
}

// ---------------------------------------------------------------------------------------------
// Catalog sync (games = /categories, packages = /products?game_code=)
// ---------------------------------------------------------------------------------------------

function bay2game_group_label(string $code, string $name): string {
    $text = strtolower($code . ' ' . $name);
    if (preg_match('/\blevel\s*-?\s*up\b|\blvl\s*-?\s*up\b|\blevelup\b/', $text)) return 'Level Up Pass';
    if (preg_match('/\bweek(ly)?\b|\b7\s*-?\s*day/', $text)) return 'Weekly';
    if (preg_match('/\bmonth(ly)?\b|\b30\s*-?\s*day/', $text)) return 'Monthly';
    if (preg_match('/\bdaily\b|\b1\s*-?\s*day\b/', $text)) return 'Daily';
    if (preg_match('/\byear(ly)?\b|\bannual\b/', $text)) return 'Yearly';
    if (preg_match('/\bpass\b|\bmembership\b|\bsubscription\b/', $text)) return 'Special Pass';
    return 'UID Topup';
}

function bay2game_list_games(): array {
    $r = bay2game_categories();
    if (empty($r['success'])) return ['success' => false, 'message' => (string)($r['message'] ?? 'Bay2Game API request failed'), 'games' => []];
    $games = [];
    foreach ((array)($r['categories'] ?? []) as $g) {
        if (is_array($g) && !empty($g['game_code'])) $games[] = $g;
    }
    return ['success' => true, 'message' => '', 'games' => $games];
}

function sync_one_bay2game_game(string $game_code, ?array $games_override = null): array {
    $pdo = db();
    $games = $games_override;
    if ($games === null) {
        $list = bay2game_list_games();
        if (!$list['success']) return ['success' => false, 'message' => $list['message'], 'count' => 0];
        $games = $list['games'];
    }
    $game = [];
    foreach ($games as $g) if ((string)($g['game_code'] ?? '') === $game_code) { $game = $g; break; }
    if (!$game) return ['success' => false, 'message' => 'Game not found at Bay2Game', 'count' => 0];

    $game_name = trim((string)($game['name'] ?? $game_code));
    $image = trim((string)($game['image_url'] ?? ''));
    if ($image !== '' && !preg_match('#^https://#i', $image)) $image = '';
    $fields = array_map('strtolower', array_map('strval', (array)($game['game_fields'] ?? ['userid'])));
    $needs_user = in_array('userid', $fields, true) || !$fields ? 1 : 0;
    $needs_server = in_array('serverid', $fields, true) || in_array('zoneid', $fields, true) ? 1 : 0;
    $local_code = BAY2GAME_CODE_PREFIX . $game_code;

    $products_response = bay2game_products($game_code);
    if (empty($products_response['success'])) {
        return ['success' => false, 'message' => (string)($products_response['message'] ?? 'Could not fetch products'), 'count' => 0];
    }
    $items = array_values(array_filter((array)($products_response['products'] ?? []), 'is_array'));
    if (!$items) return ['success' => false, 'message' => 'No products returned by Bay2Game for this game', 'count' => 0];

    $cat = $pdo->query("SELECT id FROM categories WHERE name='Provider Games' LIMIT 1")->fetchColumn();
    if (!$cat) {
        $pdo->prepare("INSERT INTO categories (name, sort_order, status) VALUES ('Provider Games', 99, 1)")->execute();
        $cat = (int)$pdo->lastInsertId();
    }
    $stmt = $pdo->prepare('SELECT * FROM services WHERE provider_game_code = ? LIMIT 1');
    $stmt->execute([$local_code]);
    $service = $stmt->fetch();
    if ($service) {
        $service_id = (int)$service['id'];
        // Admin edits (name, description, own logo) are never overwritten; only the provider link is refreshed.
        $pdo->prepare('UPDATE services SET provider_name="bay2game", provider_image=COALESCE(NULLIF(?, ""), provider_image), image=CASE WHEN image IS NULL OR image = "" THEN NULLIF(?, "") ELSE image END, provider_synced_at=NOW() WHERE id=?')
            ->execute([$image, $image, $service_id]);
    } else {
        $desc = trim((string)($game['description'] ?? ''));
        $pdo->prepare('INSERT INTO services (category_id, name, description, image, provider_name, provider_game_code, provider_image, provider_synced_at, status, requires_user_id, requires_server_id) VALUES (?, ?, ?, ?, "bay2game", ?, ?, NOW(), 1, ?, ?)')
            ->execute([$cat, $game_name, $desc, $image, $local_code, $image, $needs_user, $needs_server]);
        $service_id = (int)$pdo->lastInsertId();
    }

    $__rule = provider_pricing_rule('bay2game');
    $rate = $__rule['rate']; $mode = $__rule['mode']; $markup = $__rule['value'];
    $gateway_fee = $__rule['gateway']; $other_cost = $__rule['other'];

    $existing_products = [];
    $ex = $pdo->prepare('SELECT id, provider_pack, price_locked FROM products WHERE service_id=?');
    $ex->execute([$service_id]);
    while ($row = $ex->fetch(PDO::FETCH_ASSOC)) $existing_products[(string)$row['provider_pack']] = $row;

    $meta = [
        'requires_user_id' => $needs_user, 'requires_server_id' => $needs_server, 'requires_char_name' => 0,
        'user_id_label' => 'Player ID / UID', 'user_id_placeholder' => 'Enter Player ID / UID',
        'server_id_label' => 'Server / Zone ID', 'server_id_placeholder' => 'Enter Server / Zone ID',
        'char_name_label' => 'Character Name', 'char_name_placeholder' => 'Enter Character Name',
    ];
    $input_schema = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $added = 0; $updated = 0; $seen = [];
    foreach ($items as $item) {
        $pack = trim((string)($item['product_code'] ?? ''));
        $name = trim((string)($item['name'] ?? $pack));
        $cost_usd = (float)($item['sell_price'] ?? 0); // documented: "Sell price is in USD"
        if ($pack === '' || $cost_usd <= 0) continue;
        $seen[$pack] = true;
        $provider_id = (string)($item['id'] ?? $pack);
        $stock = strtolower((string)($item['status'] ?? 'active')) === 'active' ? 'available' : 'out_of_stock';
        $group_label = bay2game_group_label($pack, $name);
        $total_cost = pricing_total_cost($cost_usd, $rate, $gateway_fee, $other_cost);
        $selling = max(1, pricing_selling_price($total_cost, $mode, $markup));
        $existing = $existing_products[$pack] ?? null;
        if ($existing) {
            $locked = (int)$existing['price_locked'] === 1;
            $sql = 'UPDATE products SET provider_name="bay2game", provider_product_id=?, name=?, group_label=?, provider_price=?, provider_currency="USD", cost_usd=?, dollar_rate=?, gateway_fee=?, other_cost=?, provider_stock_status=?, provider_updated_at=NOW()'
                . ($locked ? '' : ', pricing_mode=?, markup_value=?, price=?') . ' WHERE id=?';
            $params = [$provider_id, $name, $group_label, $cost_usd, $cost_usd, $rate, $gateway_fee, $other_cost, $stock];
            if (!$locked) array_push($params, $mode, $markup, $selling);
            $params[] = (int)$existing['id'];
            $pdo->prepare($sql)->execute($params);
            $updated++;
        } else {
            $pdo->prepare('INSERT INTO products (service_id, name, group_label, price, image, sort_order, status, provider_name, provider_product_id, provider_pack, provider_price, provider_currency, cost_usd, dollar_rate, gateway_fee, other_cost, pricing_mode, markup_value, price_locked, provider_stock_status, requires_user_id, requires_server_id, requires_char_name, user_id_label, user_id_placeholder, server_id_label, server_id_placeholder, char_name_label, char_name_placeholder, input_schema, provider_updated_at) VALUES (?, ?, ?, ?, ?, ?, 1, "bay2game", ?, ?, ?, "USD", ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())')
                ->execute([$service_id, $name, $group_label, $selling, $image ?: null, $added + 1, $provider_id, $pack, $cost_usd, $cost_usd, $rate, $gateway_fee, $other_cost, $mode, $markup, $stock,
                    $meta['requires_user_id'], $meta['requires_server_id'], $meta['requires_char_name'], $meta['user_id_label'], $meta['user_id_placeholder'], $meta['server_id_label'], $meta['server_id_placeholder'], $meta['char_name_label'], $meta['char_name_placeholder'], $input_schema]);
            $existing_products[$pack] = ['id' => (int)$pdo->lastInsertId(), 'price_locked' => 0];
            $added++;
        }
    }
    // Bay2Game only lists ACTIVE products. A package that vanished from the list is marked out of stock
    // (checkout refuses it) but stays in the shop so you can see and decide.
    $gone = $pdo->prepare('UPDATE products SET provider_stock_status="out_of_stock" WHERE id=?');
    foreach ($existing_products as $pack => $row) if (!isset($seen[$pack])) $gone->execute([(int)$row['id']]);

    $pdo->prepare("INSERT INTO settings (setting_key,value) VALUES ('bay2game_last_sync',?) ON DUPLICATE KEY UPDATE value=VALUES(value)")->execute([date('Y-m-d H:i:s')]);
    return ['success' => true, 'message' => "$game_name synced", 'count' => $added + $updated, 'added' => $added, 'updated' => $updated];
}

/**
 * Sync every game Bay2Game offers right now (new games appear by themselves, prices are re-pulled and
 * re-applied to every product that is not price_locked). $time_budget_seconds works like provider's: on free
 * hosting the run stops before the host kills it and continues from a saved cursor next time.
 */
function bay2game_sync_all_games(?int $time_budget_seconds = null): array {
    $start = microtime(true);
    $list = bay2game_list_games();
    $games = $list['games'];
    $codes = array_map(static fn($g) => (string)$g['game_code'], $games);
    $count_games = count($codes);
    if (!$list['success'] || $count_games === 0) {
        return ['success' => false, 'total' => 0, 'added' => 0, 'updated' => 0, 'failed' => 0, 'errors' => [$list['message']], 'processed' => 0, 'games_total' => 0];
    }
    $total = 0; $added_all = 0; $updated_all = 0; $failed = 0; $messages = []; $processed = 0;
    $cursor = (int)get_setting('bay2game_sync_cursor', '0');
    if ($cursor < 0 || $cursor >= $count_games) $cursor = 0;
    $i = $cursor;
    do {
        if ($time_budget_seconds !== null && (microtime(true) - $start) >= $time_budget_seconds) break;
        $one = sync_one_bay2game_game($codes[$i], $games);
        $processed++;
        if ($one['success'] ?? false) {
            $total += (int)($one['count'] ?? 0); $added_all += (int)($one['added'] ?? 0); $updated_all += (int)($one['updated'] ?? 0);
        } else {
            $failed++; $messages[] = $codes[$i] . ': ' . ($one['message'] ?? 'failed');
        }
        $i = ($i + 1) % $count_games;
    } while ($i !== $cursor);
    db()->prepare("INSERT INTO settings (setting_key,value) VALUES ('bay2game_sync_cursor',?) ON DUPLICATE KEY UPDATE value=VALUES(value)")->execute([(string)$i]);
    return ['success' => $failed === 0, 'total' => $total, 'added' => $added_all, 'updated' => $updated_all, 'failed' => $failed, 'errors' => $messages, 'processed' => $processed, 'games_total' => $count_games];
}
