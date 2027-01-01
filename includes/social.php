<?php
declare(strict_types=1);

// =====================================================================
//  SFT TOPUP — SOCIAL & SHARE FEATURES (V3)
//    1. "Ask a friend to pay" link   (pay_requests)      -> pay.php
//    4. Squad Wallet                 (squads + ledger)   -> squad.php
//    6. Wrapped recap card           (computed)          -> wrapped.php
//   11. Player card                  (computed)          -> player-card.php
//
//  Self-installing, exactly like includes/pro.php: every table/column is
//  created the first time this file runs. Nothing to run in phpMyAdmin.
//
//  MONEY RULES (same as the rest of the app):
//   * Every wallet change goes through wallet_ledger() inside a DB transaction
//     with a deterministic idempotency key.
//   * Every squad-balance change goes through squad_ledger_apply(), which locks
//     the squad row first, so two people spending at once can never overdraw it.
//   * Lock order is always  squad row -> user row, so the two can't deadlock.
// =====================================================================

defined('PAYREQ_TTL_HOURS')        || define('PAYREQ_TTL_HOURS', 24);
defined('PAYREQ_MAX_OPEN')         || define('PAYREQ_MAX_OPEN', 5);
defined('PAYREQ_LOCK_MINUTES')     || define('PAYREQ_LOCK_MINUTES', 10);
defined('SQUAD_MAX_MEMBERS')       || define('SQUAD_MAX_MEMBERS', 8);
defined('SQUAD_MAX_OWNED')         || define('SQUAD_MAX_OWNED', 3);
defined('SQUAD_MIN_CONTRIBUTION')  || define('SQUAD_MIN_CONTRIBUTION', 10);
defined('SQUAD_MAX_CONTRIBUTION')  || define('SQUAD_MAX_CONTRIBUTION', 50000);

function social_schema_ready(): void {
    static $ready = false;
    if ($ready) return;
    if (is_file(rtrim(sys_get_temp_dir(), '/\\') . '/sft_schema_ready_' . md5(dirname(__DIR__)) . '.flag')) return;
    // Table/column creation only needs to happen once; remember that in settings
    // so normal page loads don't pay for it (matters on free shared hosting).
    try { if (get_setting('social_schema_v', '') === '5') { $ready = true; return; } } catch (Throwable $e) {}
    $pdo = db();

    // ---- 1. Pay-for-me requests ----
    $pdo->exec("CREATE TABLE IF NOT EXISTS pay_requests (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(16) NOT NULL,
        user_id INT NOT NULL,
        order_id INT NOT NULL,
        amount_bdt DECIMAL(12,2) NOT NULL,
        note VARCHAR(200) NOT NULL DEFAULT '',
        status VARCHAR(16) NOT NULL DEFAULT 'open',
        payer_name VARCHAR(80) NULL,
        paying_token VARCHAR(64) NULL,
        paying_started_at DATETIME NULL,
        attempts INT NOT NULL DEFAULT 0,
        payment_url VARCHAR(500) NULL,
        paid_at DATETIME NULL,
        expires_at DATETIME NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_payreq_code (code),
        UNIQUE KEY uq_payreq_order (order_id),
        INDEX idx_payreq_user (user_id, created_at),
        INDEX idx_payreq_status (status, expires_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // ---- 4. Squad wallet ----
    $pdo->exec("CREATE TABLE IF NOT EXISTS squads (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(60) NOT NULL,
        owner_user_id INT NOT NULL,
        invite_code VARCHAR(16) NOT NULL,
        balance DECIMAL(12,2) NOT NULL DEFAULT 0,
        spend_mode VARCHAR(12) NOT NULL DEFAULT 'everyone',
        status VARCHAR(12) NOT NULL DEFAULT 'active',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_squad_invite (invite_code),
        INDEX idx_squad_owner (owner_user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS squad_members (
        id INT AUTO_INCREMENT PRIMARY KEY,
        squad_id INT NOT NULL,
        user_id INT NOT NULL,
        role VARCHAR(10) NOT NULL DEFAULT 'member',
        joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_squad_member (squad_id, user_id),
        INDEX idx_squad_member_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS squad_ledger (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        squad_id INT NOT NULL,
        user_id INT NULL,
        type VARCHAR(20) NOT NULL,
        amount DECIMAL(12,2) NOT NULL,
        balance_after DECIMAL(12,2) NOT NULL,
        order_id INT NULL,
        note VARCHAR(200) NOT NULL DEFAULT '',
        idem_key VARCHAR(120) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_squad_idem (idem_key),
        INDEX idx_squad_feed (squad_id, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS squad_order_links (
        order_id INT NOT NULL PRIMARY KEY,
        squad_id INT NOT NULL,
        user_id INT NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_sol_squad (squad_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // ---- 11. Player card nickname ----
    if (function_exists('pro_add_missing_columns')) {
        pro_add_missing_columns($pdo, 'users', ['game_nickname' => 'VARCHAR(40) NULL']);
        // per-order QR (order-verify.php): a secret random code for every finished order
        pro_add_missing_columns($pdo, 'orders', ['public_code' => 'VARCHAR(16) NULL']);
    }
    try {
        $has = $pdo->query("SHOW INDEX FROM orders WHERE Key_name='uq_orders_public_code'")->fetch();
        if (!$has) $pdo->exec('ALTER TABLE orders ADD UNIQUE KEY uq_orders_public_code (public_code)');
    } catch (Throwable $e) { error_log('social: orders.public_code index failed: ' . $e->getMessage()); }

    // wallet_transactions.type must accept the new types (older installs had a fixed ENUM).
    try {
        $c = $pdo->query("SHOW COLUMNS FROM wallet_transactions LIKE 'type'")->fetch();
        if ($c && stripos((string)$c['Type'], 'enum') === 0) {
            $pdo->exec("ALTER TABLE wallet_transactions MODIFY COLUMN type VARCHAR(40) NOT NULL");
        }
    } catch (Throwable $e) { error_log('social: wallet_transactions.type widen failed: ' . $e->getMessage()); }

    try {
        $pdo->prepare("INSERT INTO settings (setting_key, value) VALUES ('social_schema_v', '5') ON DUPLICATE KEY UPDATE value=VALUES(value)")->execute();
    } catch (Throwable $e) { error_log('social: could not store schema version: ' . $e->getMessage()); }
    $ready = true;
}
social_schema_ready();

// ---------------------------------------------------------------------
// Small shared helpers
// ---------------------------------------------------------------------
function social_clean_text(string $s, int $max): string {
    $s = preg_replace('/[\x00-\x1F\x7F]/u', '', $s) ?? '';
    $s = trim(preg_replace('/\s+/u', ' ', $s) ?? '');
    return mb_substr($s, 0, $max);
}

function social_random_code(int $length, string $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789'): string {
    $out = '';
    $max = strlen($alphabet) - 1;
    for ($i = 0; $i < $length; $i++) $out .= $alphabet[random_int(0, $max)];
    return $out;
}

function social_first_name(string $name): string {
    $name = trim($name);
    if ($name === '') return 'A friend';
    $parts = preg_split('/\s+/u', $name);
    return mb_substr((string)($parts[0] ?? $name), 0, 20);
}

function social_mask_tail(string $value, int $show = 4): string {
    $value = trim($value);
    $len = mb_strlen($value);
    if ($len <= $show) return str_repeat('•', max(0, $len));
    return str_repeat('•', min(6, $len - $show)) . mb_substr($value, -$show);
}

// =====================================================================
//  1. ASK A FRIEND TO PAY
// =====================================================================

function pay_request_link(string $code): string {
    return rtrim(SITE_URL, '/') . '/pay/' . rawurlencode($code);
}

// Reserves an order (unpaid, awaiting_payment) for the requester and gives back
// a link a friend can pay without logging in. The price is locked right now.
function pay_request_create(int $user_id, array $in): array {
    $pdo = db();
    $service_id = (int)($in['service_id'] ?? 0);
    $product_id = (int)($in['product_id'] ?? 0);
    $player_id  = social_clean_text((string)($in['player_id'] ?? ''), 120);
    $server_id  = social_clean_text((string)($in['server_id'] ?? ''), 120);
    $char_name  = social_clean_text((string)($in['char_name'] ?? ''), 150);
    $note       = social_clean_text((string)($in['note'] ?? ''), 200);
    $coupon_code = trim((string)($in['coupon_code'] ?? ''));
    if ($service_id <= 0 || $product_id <= 0) return ['success' => false, 'message' => 'আগে একটা প্যাকেজ বেছে নিন।'];

    $q = $pdo->prepare("SELECT COUNT(*) FROM pay_requests WHERE user_id=? AND status IN ('open','paying') AND expires_at > NOW()");
    $q->execute([$user_id]);
    if ((int)$q->fetchColumn() >= PAYREQ_MAX_OPEN) {
        return ['success' => false, 'message' => 'আপনার ' . PAYREQ_MAX_OPEN . 'টা লিংক এখনো খোলা আছে। আগেরগুলো শেষ হলে বা বাতিল করলে নতুন বানাতে পারবেন।'];
    }

    $stmt = $pdo->prepare('SELECT p.*, s.provider_game_code FROM products p JOIN services s ON s.id=p.service_id WHERE p.id=? AND p.service_id=? AND p.status=1 AND s.status=1');
    $stmt->execute([$product_id, $service_id]);
    $product = $stmt->fetch();
    if (!$product) return ['success' => false, 'message' => 'এই প্যাকেজটি এখন পাওয়া যাচ্ছে না।'];

    $svc = $pdo->prepare('SELECT * FROM services WHERE id=?');
    $svc->execute([$service_id]);
    $service_row = $svc->fetch() ?: [];
    $meta = topup_input_meta($product, $service_row);
    if ((int)$meta['requires_user_id'] === 1 && $player_id === '') return ['success' => false, 'message' => $meta['user_id_label'] . ' দিতে হবে।'];
    if ((int)$meta['requires_server_id'] === 1 && $server_id === '') return ['success' => false, 'message' => $meta['server_id_label'] . ' দিতে হবে।'];
    if ((int)$meta['requires_char_name'] === 1 && $char_name === '') return ['success' => false, 'message' => $meta['char_name_label'] . ' দিতে হবে।'];

    $priced = flash_sale_effective_price((int)$product['id'], (float)$product['price']);
    $amount_bdt = (float)$priced['price'];
    $applied_coupon = null;
    $coupon_discount = 0.0;
    if ($coupon_code !== '') {
        $validation = validate_coupon($coupon_code, 'order', $user_id, $amount_bdt);
        if (!$validation['valid']) return ['success' => false, 'message' => (string)$validation['message']];
        $coupon_discount = (float)$validation['discount'];
        $applied_coupon = $validation['coupon'];
        $amount_bdt = round($amount_bdt - $coupon_discount, 2);
    }
    if ($amount_bdt <= 0) return ['success' => false, 'message' => 'অর্ডারের পরিমাণ ঠিক নেই।'];

    $snapshot = order_snapshot_from_product($product);
    $order_no = generate_order_no();
    $ip = fraud_client_ip();

    $pdo->beginTransaction();
    try {
        $ins = $pdo->prepare("INSERT INTO orders (order_no,user_id,service_id,product_id,player_id,server_id,char_name,amount,payment_currency,payment_amount,payment_exchange_rate,payment_method,payment_status,status,provider_name,fulfillment_status,provider_cost_usd,cost_dollar_rate,gateway_fee,other_cost,total_cost_bdt,gross_profit,profit_margin,coupon_code,coupon_discount,ip_address) VALUES (?,?,?,?,?,?,?,?, 'BDT', ?, 1, 'gateway','unpaid','awaiting_payment','manual','pending',?,?,?,?,?,?,?,?,?,?)");
        $ins->execute([$order_no, $user_id, $service_id, $product_id, $player_id, $server_id ?: null, $char_name ?: null, $amount_bdt, $amount_bdt, $snapshot['provider_cost_usd'], $snapshot['cost_dollar_rate'], $snapshot['gateway_fee'], $snapshot['other_cost'], $snapshot['total_cost_bdt'], $snapshot['gross_profit'], $snapshot['profit_margin'], $applied_coupon ? $applied_coupon['code'] : null, $coupon_discount, $ip]);
        $order_id = (int)$pdo->lastInsertId();

        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $try = social_random_code(10);
            try {
                $pdo->prepare("INSERT INTO pay_requests (code,user_id,order_id,amount_bdt,note,status,expires_at) VALUES (?,?,?,?,?, 'open', DATE_ADD(NOW(), INTERVAL " . (int)PAYREQ_TTL_HOURS . " HOUR))")
                    ->execute([$try, $user_id, $order_id, number_format($amount_bdt, 2, '.', ''), $note]);
                $code = $try;
                break;
            } catch (PDOException $e) {
                if ((string)$e->getCode() !== '23000') throw $e;
            }
        }
        if ($code === '') throw new RuntimeException('could not allocate a unique pay code');
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('pay_request_create failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'লিংক বানানো যায়নি। আবার চেষ্টা করুন।'];
    }
    try { save_game_id($user_id, $service_id, $player_id, $server_id, $char_name, ''); } catch (Throwable $e) {}
    return ['success' => true, 'code' => $code, 'link' => pay_request_link($code), 'amount' => $amount_bdt, 'order_no' => $order_no, 'order_id' => $order_id];
}

function pay_request_get_by_code(string $code): ?array {
    if (!preg_match('/^[a-z0-9]{6,16}$/i', $code)) return null;
    $stmt = db()->prepare("SELECT pr.*, o.order_no, o.player_id, o.payment_status AS order_payment_status, o.status AS order_status,
            p.name AS product_name, p.provider_pack, p.status AS product_active, s.name AS service_name, s.provider_game_code, s.image AS service_image, s.provider_image,
            u.name AS requester_name, u.email AS requester_email
        FROM pay_requests pr
        JOIN orders o ON o.id=pr.order_id
        JOIN products p ON p.id=o.product_id
        JOIN services s ON s.id=o.service_id
        JOIN users u ON u.id=pr.user_id
        WHERE pr.code=? LIMIT 1");
    $stmt->execute([strtolower($code)]);
    return $stmt->fetch() ?: null;
}

// Friend pressed "Pay". Atomically takes a short exclusive "I'm paying" slot
// (so two friends can't both pay the same order), then asks the payment gateway for a
// checkout URL. Returns ['success'=>true,'url'=>...] or ['success'=>false,'message'=>...].
function pay_request_start_payment(string $code, string $payer_name, string $token): array {
    $pr = pay_request_get_by_code($code);
    if (!$pr) return ['success' => false, 'message' => 'লিংকটি পাওয়া যায়নি।'];
    if ($pr['status'] === 'paid' || $pr['order_payment_status'] === 'paid') return ['success' => false, 'message' => 'এই অর্ডারের পেমেন্ট আগেই হয়ে গেছে।'];
    if (!in_array($pr['status'], ['open', 'paying'], true)) return ['success' => false, 'message' => 'এই লিংকটি আর চালু নেই।'];
    if (strtotime((string)$pr['expires_at']) < time()) return ['success' => false, 'message' => 'এই লিংকের মেয়াদ শেষ হয়ে গেছে।'];
    if ((int)$pr['product_active'] !== 1) return ['success' => false, 'message' => 'এই প্যাকেজটি এখন আর পাওয়া যাচ্ছে না।'];
    if ($pr['order_payment_status'] !== 'unpaid') return ['success' => false, 'message' => 'এই অর্ডারটি আর পেমেন্টযোগ্য নয়।'];

    $payer_name = social_clean_text($payer_name, 80);
    $claim = db()->prepare("UPDATE pay_requests SET status='paying', paying_token=?, paying_started_at=NOW(), payer_name=?, attempts=attempts+1
        WHERE id=? AND expires_at > NOW()
          AND (status='open' OR (status='paying' AND (paying_token=? OR paying_started_at < DATE_SUB(NOW(), INTERVAL " . (int)PAYREQ_LOCK_MINUTES . " MINUTE))))");
    $claim->execute([$token, $payer_name !== '' ? $payer_name : null, $pr['id'], $token]);
    if ($claim->rowCount() !== 1) {
        return ['success' => false, 'message' => 'অন্য একজন এই মুহূর্তে পেমেন্ট করছেন। ' . PAYREQ_LOCK_MINUTES . ' মিনিট পর আবার চেষ্টা করুন।'];
    }

    $gw = gateway_create_payment([
        'amount_bdt'  => (float)$pr['amount_bdt'],
        'name'        => $payer_name !== '' ? $payer_name : 'SFT Friend',
        'email'       => (string)$pr['requester_email'],
        'phone'       => '',
        'order_ref'   => (string)$pr['order_no'],
        'success_url' => rtrim(SITE_URL, '/') . '/success.php?order=' . urlencode((string)$pr['order_no']) . '&pr=' . urlencode((string)$pr['code']),
        'cancel_url'  => pay_request_link((string)$pr['code']) . '?cancelled=1',
    ]);
    $response = $gw['raw'];
    $url = $gw['url'];
    if (!$url || !preg_match('#^https://#i', $url)) {
        rupantor_log('payreq-create-failed:' . $pr['order_no'], $response);
        db()->prepare("UPDATE pay_requests SET status='open', paying_token=NULL, paying_started_at=NULL WHERE id=? AND status='paying'")->execute([$pr['id']]);
        return ['success' => false, 'message' => 'পেমেন্ট গেটওয়ে এখন কাজ করছে না। একটু পর আবার চেষ্টা করুন।'];
    }
    db()->prepare("UPDATE pay_requests SET payment_url=? WHERE id=?")->execute([mb_substr($url, 0, 500), $pr['id']]);
    // Remember the SFT PAY invoice id: the success page needs it to verify,
    // because the gateway appends no transaction id to the return URL.
    if (!empty($gw['raw']['_omnipay_invoice_id'])) { gateway_invoice_ref_save((string)$pr['order_no'], (string)$gw['raw']['_omnipay_invoice_id']); }
    return ['success' => true, 'url' => $url];
}

// Friend came back from the gateway with "Cancel": free the slot again (only for the same browser).
function pay_request_release_slot(string $code, string $token): void {
    try {
        db()->prepare("UPDATE pay_requests SET status='open', paying_token=NULL, paying_started_at=NULL WHERE code=? AND status='paying' AND paying_token=?")
            ->execute([strtolower($code), $token]);
    } catch (Throwable $e) {}
}

// Called by mark_gateway_order_paid() after the payment is confirmed and committed.
// Safe to call twice: only the first call flips the status and sends the notification.
function pay_request_after_paid(int $order_id): void {
    $stmt = db()->prepare("SELECT * FROM pay_requests WHERE order_id=? LIMIT 1");
    $stmt->execute([$order_id]);
    $pr = $stmt->fetch();
    if (!$pr) return;
    $upd = db()->prepare("UPDATE pay_requests SET status='paid', paid_at=NOW() WHERE id=? AND status IN ('open','paying','expired','cancelled')");
    $upd->execute([$pr['id']]);
    if ($upd->rowCount() !== 1) return;
    $who = trim((string)($pr['payer_name'] ?? ''));
    growth_notify((int)$pr['user_id'], 'payreq', 'বন্ধু পেমেন্ট করে দিয়েছে 🎉',
        ($who !== '' ? $who . ' ' : 'আপনার বন্ধু ') . '৳' . number_format((float)$pr['amount_bdt'], 2) . ' পেমেন্ট করেছে। আপনার অর্ডার এখন প্রসেস হচ্ছে।', 'history.php');
}

function pay_request_list(int $user_id): array {
    $stmt = db()->prepare("SELECT pr.*, o.order_no, o.status AS order_status, p.name AS product_name, p.provider_pack, s.name AS service_name
        FROM pay_requests pr JOIN orders o ON o.id=pr.order_id JOIN products p ON p.id=o.product_id JOIN services s ON s.id=o.service_id
        WHERE pr.user_id=? AND pr.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) ORDER BY pr.id DESC LIMIT 100");
    $stmt->execute([$user_id]);
    return $stmt->fetchAll();
}

// Requester changes their mind. Only while nobody is mid-payment.
function pay_request_cancel(int $user_id, string $code): bool {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT * FROM pay_requests WHERE code=? AND user_id=? FOR UPDATE");
        $stmt->execute([strtolower($code), $user_id]);
        $pr = $stmt->fetch();
        $paying_now = $pr && $pr['status'] === 'paying' && !empty($pr['paying_started_at']) && strtotime((string)$pr['paying_started_at']) > time() - PAYREQ_LOCK_MINUTES * 60;
        $cancellable = $pr && ($pr['status'] === 'open' || ($pr['status'] === 'paying' && !$paying_now));
        if (!$cancellable) { $pdo->rollBack(); return false; }
        $pdo->prepare("UPDATE pay_requests SET status='cancelled' WHERE id=?")->execute([$pr['id']]);
        $pdo->prepare("UPDATE orders SET status='cancelled' WHERE id=? AND payment_status='unpaid' AND status='awaiting_payment'")->execute([$pr['order_id']]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return false;
    }
}

// Unpaid links past their expiry are closed (and the reserved order cancelled).
// Throttled to once per 5 minutes; safe to call on any page load.
function pay_request_expire_stale(): void {
    $last = (int)get_setting('last_payreq_expiry_scan', '0');
    if (time() - $last < 300) return;
    db()->prepare("INSERT INTO settings (setting_key, value) VALUES ('last_payreq_expiry_scan', ?) ON DUPLICATE KEY UPDATE value=VALUES(value)")->execute([(string)time()]);
    try {
        $rows = db()->query("SELECT id, user_id, order_id FROM pay_requests WHERE status IN ('open','paying') AND expires_at < NOW() AND (paying_started_at IS NULL OR paying_started_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)) LIMIT 100")->fetchAll();
        foreach ($rows as $r) {
            $u = db()->prepare("UPDATE pay_requests SET status='expired' WHERE id=? AND status IN ('open','paying')");
            $u->execute([$r['id']]);
            if ($u->rowCount() === 1) {
                db()->prepare("UPDATE orders SET status='cancelled' WHERE id=? AND payment_status='unpaid' AND status='awaiting_payment'")->execute([$r['order_id']]);
                growth_notify((int)$r['user_id'], 'payreq', 'পেমেন্ট লিংকের মেয়াদ শেষ ⌛', 'আপনার "বন্ধুকে পে করতে বলো" লিংকে কেউ পেমেন্ট করেনি, তাই এটা বন্ধ হয়ে গেছে। চাইলে নতুন লিংক বানান।', 'pay-requests.php');
            }
        }
    } catch (Throwable $e) { error_log('pay_request_expire_stale: ' . $e->getMessage()); }
}

// =====================================================================
//  4. SQUAD WALLET
// =====================================================================

function squad_user_role(int $squad_id, int $user_id): ?string {
    $stmt = db()->prepare('SELECT role FROM squad_members WHERE squad_id=? AND user_id=?');
    $stmt->execute([$squad_id, $user_id]);
    $r = $stmt->fetchColumn();
    return $r === false ? null : (string)$r;
}

function squad_list_for_user(int $user_id): array {
    $stmt = db()->prepare("SELECT s.*, m.role,
            (SELECT COUNT(*) FROM squad_members x WHERE x.squad_id=s.id) AS member_count
        FROM squad_members m JOIN squads s ON s.id=m.squad_id
        WHERE m.user_id=? AND s.status='active' ORDER BY s.id DESC");
    $stmt->execute([$user_id]);
    return $stmt->fetchAll();
}

function squad_get_for_member(int $squad_id, int $user_id): ?array {
    $stmt = db()->prepare("SELECT s.*, m.role, u.name AS owner_name FROM squads s
        JOIN squad_members m ON m.squad_id=s.id AND m.user_id=? JOIN users u ON u.id=s.owner_user_id WHERE s.id=?");
    $stmt->execute([$user_id, $squad_id]);
    return $stmt->fetch() ?: null;
}

function squad_get_by_invite(string $code): ?array {
    if (!preg_match('/^[a-z0-9]{6,16}$/i', $code)) return null;
    $stmt = db()->prepare("SELECT s.*, u.name AS owner_name, (SELECT COUNT(*) FROM squad_members x WHERE x.squad_id=s.id) AS member_count
        FROM squads s JOIN users u ON u.id=s.owner_user_id WHERE s.invite_code=?");
    $stmt->execute([strtolower($code)]);
    return $stmt->fetch() ?: null;
}

function squad_members_with_totals(int $squad_id): array {
    $stmt = db()->prepare("SELECT m.user_id, m.role, m.joined_at, u.name,
            COALESCE((SELECT SUM(l.amount) FROM squad_ledger l WHERE l.squad_id=m.squad_id AND l.user_id=m.user_id AND l.type='contribute'),0) AS contributed,
            COALESCE((SELECT -SUM(l.amount) FROM squad_ledger l WHERE l.squad_id=m.squad_id AND l.user_id=m.user_id AND l.type='purchase'),0) AS spent
        FROM squad_members m JOIN users u ON u.id=m.user_id WHERE m.squad_id=? ORDER BY contributed DESC, m.id ASC");
    $stmt->execute([$squad_id]);
    return $stmt->fetchAll();
}

function squad_feed(int $squad_id, int $limit = 60): array {
    $limit = max(1, min(200, $limit));
    $stmt = db()->prepare("SELECT l.*, u.name AS user_name FROM squad_ledger l LEFT JOIN users u ON u.id=l.user_id WHERE l.squad_id=? ORDER BY l.id DESC LIMIT " . $limit);
    $stmt->execute([$squad_id]);
    return $stmt->fetchAll();
}

function squad_create(int $owner_id, string $name): array {
    $name = social_clean_text($name, 40);
    if (mb_strlen($name) < 3) return ['success' => false, 'message' => 'স্কোয়াডের নাম অন্তত ৩ অক্ষরের হতে হবে।'];
    $pdo = db();
    $q = $pdo->prepare("SELECT COUNT(*) FROM squads WHERE owner_user_id=? AND status='active'");
    $q->execute([$owner_id]);
    if ((int)$q->fetchColumn() >= SQUAD_MAX_OWNED) return ['success' => false, 'message' => 'আপনি সর্বোচ্চ ' . SQUAD_MAX_OWNED . 'টা স্কোয়াড বানাতে পারবেন।'];

    $pdo->beginTransaction();
    try {
        $squad_id = 0;
        for ($i = 0; $i < 6 && !$squad_id; $i++) {
            try {
                $pdo->prepare("INSERT INTO squads (name, owner_user_id, invite_code) VALUES (?,?,?)")->execute([$name, $owner_id, social_random_code(8)]);
                $squad_id = (int)$pdo->lastInsertId();
            } catch (PDOException $e) { if ((string)$e->getCode() !== '23000') throw $e; }
        }
        if (!$squad_id) throw new RuntimeException('no invite code');
        $pdo->prepare("INSERT INTO squad_members (squad_id, user_id, role) VALUES (?,?, 'owner')")->execute([$squad_id, $owner_id]);
        $pdo->commit();
        return ['success' => true, 'squad_id' => $squad_id];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('squad_create failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'স্কোয়াড বানানো যায়নি। আবার চেষ্টা করুন।'];
    }
}

function squad_join(int $user_id, string $invite_code): array {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT * FROM squads WHERE invite_code=? FOR UPDATE");
        $stmt->execute([strtolower($invite_code)]);
        $squad = $stmt->fetch();
        if (!$squad || $squad['status'] !== 'active') { $pdo->rollBack(); return ['success' => false, 'message' => 'এই স্কোয়াড লিংকটি সঠিক নয় বা স্কোয়াড বন্ধ হয়ে গেছে।']; }
        $exists = $pdo->prepare('SELECT 1 FROM squad_members WHERE squad_id=? AND user_id=?');
        $exists->execute([$squad['id'], $user_id]);
        if ($exists->fetchColumn()) { $pdo->rollBack(); return ['success' => true, 'squad_id' => (int)$squad['id'], 'already' => true]; }
        $cnt = $pdo->prepare('SELECT COUNT(*) FROM squad_members WHERE squad_id=?');
        $cnt->execute([$squad['id']]);
        if ((int)$cnt->fetchColumn() >= SQUAD_MAX_MEMBERS) { $pdo->rollBack(); return ['success' => false, 'message' => 'স্কোয়াড পূর্ণ (সর্বোচ্চ ' . SQUAD_MAX_MEMBERS . ' জন)।']; }
        $pdo->prepare("INSERT INTO squad_members (squad_id, user_id, role) VALUES (?,?, 'member')")->execute([$squad['id'], $user_id]);
        $pdo->commit();
        growth_notify((int)$squad['owner_user_id'], 'squad', 'স্কোয়াডে নতুন সদস্য 👥', 'একজন নতুন সদস্য "' . $squad['name'] . '" স্কোয়াডে যোগ দিয়েছে।', 'squad.php?id=' . (int)$squad['id']);
        return ['success' => true, 'squad_id' => (int)$squad['id']];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('squad_join failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'যোগ দেওয়া যায়নি। আবার চেষ্টা করুন।'];
    }
}

// Locks the squad row and returns it. MUST be called inside an open transaction.
function squad_lock(PDO $pdo, int $squad_id): array {
    if (!$pdo->inTransaction()) throw new RuntimeException('Squad changes must run inside a database transaction');
    $stmt = $pdo->prepare('SELECT * FROM squads WHERE id=? FOR UPDATE');
    $stmt->execute([$squad_id]);
    $squad = $stmt->fetch();
    if (!$squad) throw new RuntimeException('Squad: not found');
    return $squad;
}

// The only function allowed to change squads.balance. Returns false if this
// idempotency key was already applied (so a retried request is a harmless no-op).
function squad_ledger_apply(PDO $pdo, int $squad_id, ?int $user_id, float $amount, string $type, string $note, ?int $order_id, string $idem_key): bool {
    $amount = round($amount, 2);
    if ($amount == 0.0 || !is_finite($amount) || $type === '' || $idem_key === '' || strlen($idem_key) > 120) throw new InvalidArgumentException('Invalid squad transaction');
    $squad = squad_lock($pdo, $squad_id);
    $dup = $pdo->prepare('SELECT 1 FROM squad_ledger WHERE idem_key=?');
    $dup->execute([$idem_key]);
    if ($dup->fetchColumn()) return false;
    $before = round((float)$squad['balance'], 2);
    $after = round($before + $amount, 2);
    if ($after < 0) throw new RuntimeException('Insufficient balance in the squad wallet.');
    $pdo->prepare('UPDATE squads SET balance=? WHERE id=?')->execute([number_format($after, 2, '.', ''), $squad_id]);
    $pdo->prepare('INSERT INTO squad_ledger (squad_id,user_id,type,amount,balance_after,order_id,note,idem_key) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$squad_id, $user_id, $type, number_format($amount, 2, '.', ''), number_format($after, 2, '.', ''), $order_id, mb_substr($note, 0, 200), $idem_key]);
    return true;
}

// Member puts money from their own wallet into the squad pool.
// $request_id is a random token minted when the form was rendered: a double tap
// or a browser retry carries the same token, so the money moves only once.
function squad_contribute(int $user_id, int $squad_id, float $amount, string $request_id): array {
    $amount = round($amount, 2);
    if (!preg_match('/^[A-Za-z0-9]{16,64}$/', $request_id)) return ['success' => false, 'message' => 'পেজটি রিফ্রেশ করে আবার চেষ্টা করুন।'];
    if ($amount < SQUAD_MIN_CONTRIBUTION) return ['success' => false, 'message' => 'সর্বনিম্ন ' . SQUAD_MIN_CONTRIBUTION . ' টাকা দিতে হবে।'];
    if ($amount > SQUAD_MAX_CONTRIBUTION) return ['success' => false, 'message' => 'একবারে সর্বোচ্চ ' . number_format(SQUAD_MAX_CONTRIBUTION) . ' টাকা দেওয়া যাবে।'];
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $squad = squad_lock($pdo, $squad_id);               // squad row first, then the user's wallet
        if ($squad['status'] !== 'active') { $pdo->rollBack(); return ['success' => false, 'message' => 'এই স্কোয়াড বন্ধ হয়ে গেছে।']; }
        $m = $pdo->prepare('SELECT 1 FROM squad_members WHERE squad_id=? AND user_id=?');
        $m->execute([$squad_id, $user_id]);
        if (!$m->fetchColumn()) { $pdo->rollBack(); return ['success' => false, 'message' => 'আপনি এই স্কোয়াডের সদস্য নন।']; }
        // A retry of a request that already went through must answer "done", not "not enough money".
        $key = 'squad:' . $squad_id . ':contrib:' . $user_id . ':' . $request_id;
        $seen = $pdo->prepare('SELECT 1 FROM squad_ledger WHERE idem_key=?');
        $seen->execute([$key]);
        if ($seen->fetchColumn()) { $pdo->rollBack(); return ['success' => true, 'duplicate' => true]; }
        $bal = $pdo->prepare('SELECT balance FROM users WHERE id=? FOR UPDATE');
        $bal->execute([$user_id]);
        if (round((float)$bal->fetchColumn(), 2) < $amount) { $pdo->rollBack(); return ['success' => false, 'message' => 'আপনার ওয়ালেটে এত টাকা নেই। আগে Add Money করুন।']; }
        if (!wallet_ledger($pdo, $user_id, null, -$amount, 'squad_contribute', 'Squad contribution: ' . $squad['name'], 'SQUAD' . $squad_id, 'w:' . $key)) {
            $pdo->rollBack();
            return ['success' => true, 'duplicate' => true];
        }
        squad_ledger_apply($pdo, $squad_id, $user_id, $amount, 'contribute', 'Added to the squad wallet', null, $key);
        $pdo->commit();
        return ['success' => true, 'amount' => $amount];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('squad_contribute failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'টাকা যোগ করা যায়নি। আবার চেষ্টা করুন।'];
    }
}

// Called by process-order.php INSIDE its transaction, after the order row exists.
// Throws (so the whole order rolls back) when the member may not spend or the pool is short.
function squad_charge_for_order(PDO $pdo, int $squad_id, int $user_id, int $order_id, float $amount, string $note): void {
    $squad = squad_lock($pdo, $squad_id);
    if ($squad['status'] !== 'active') throw new RuntimeException('Squad: this squad is closed.');
    $m = $pdo->prepare('SELECT role FROM squad_members WHERE squad_id=? AND user_id=?');
    $m->execute([$squad_id, $user_id]);
    $role = $m->fetchColumn();
    if ($role === false) throw new RuntimeException('Squad: you are not a member of this squad.');
    if ($squad['spend_mode'] === 'owner' && $role !== 'owner') throw new RuntimeException('Squad: only the squad owner can spend from this wallet.');
    if (round((float)$squad['balance'], 2) < round($amount, 2)) throw new RuntimeException('Insufficient balance in the squad wallet. Add money to the squad first.');
    $pdo->prepare('INSERT INTO squad_order_links (order_id, squad_id, user_id) VALUES (?,?,?)')->execute([$order_id, $squad_id, $user_id]);
    if (!squad_ledger_apply($pdo, $squad_id, $user_id, -$amount, 'purchase', $note, $order_id, 'order:' . $order_id . ':squad_purchase')) {
        throw new RuntimeException('Squad charge was already applied');
    }
}

// Which squad (if any) paid for this order, and is it still open for a refund?
function squad_for_order(PDO $pdo, int $order_id): ?array {
    try {
        $stmt = $pdo->prepare("SELECT s.* FROM squad_order_links l JOIN squads s ON s.id=l.squad_id WHERE l.order_id=? LIMIT 1");
        $stmt->execute([$order_id]);
        return $stmt->fetch() ?: null;
    } catch (Throwable $e) { return null; }
}

function squad_set_spend_mode(int $owner_id, int $squad_id, string $mode): bool {
    if (!in_array($mode, ['everyone', 'owner'], true)) return false;
    if (squad_user_role($squad_id, $owner_id) !== 'owner') return false;
    db()->prepare("UPDATE squads SET spend_mode=? WHERE id=? AND owner_user_id=? AND status='active'")->execute([$mode, $squad_id, $owner_id]);
    return true;
}

// A member who never put money in can leave. Anyone with contributions asks the owner to close the squad.
function squad_leave(int $user_id, int $squad_id): array {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $squad = squad_lock($pdo, $squad_id);
        $role = squad_user_role($squad_id, $user_id);
        if ($role === null) { $pdo->rollBack(); return ['success' => false, 'message' => 'আপনি এই স্কোয়াডের সদস্য নন।']; }
        if ($role === 'owner') { $pdo->rollBack(); return ['success' => false, 'message' => 'মালিক স্কোয়াড ছাড়তে পারে না। স্কোয়াডটি বন্ধ করে টাকা ভাগ করে নিন।']; }
        $c = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM squad_ledger WHERE squad_id=? AND user_id=? AND type='contribute'");
        $c->execute([$squad_id, $user_id]);
        if ((float)$c->fetchColumn() > 0) { $pdo->rollBack(); return ['success' => false, 'message' => 'আপনি এই স্কোয়াডে টাকা দিয়েছেন, তাই এখন ছাড়া যাবে না। মালিককে স্কোয়াড বন্ধ করে টাকা ভাগ করে দিতে বলুন।']; }
        $pdo->prepare('DELETE FROM squad_members WHERE squad_id=? AND user_id=?')->execute([$squad_id, $user_id]);
        $pdo->commit();
        return ['success' => true];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['success' => false, 'message' => 'স্কোয়াড ছাড়া যায়নি।'];
    }
}

// Owner closes the squad. What is left in the pool goes back to the members'
// wallets in proportion to what each one put in. Cents that don't divide evenly
// go to the biggest contributor so the pool ends at exactly 0.00.
function squad_close(int $owner_id, int $squad_id): array {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $squad = squad_lock($pdo, $squad_id);
        if ((int)$squad['owner_user_id'] !== $owner_id) { $pdo->rollBack(); return ['success' => false, 'message' => 'শুধু স্কোয়াডের মালিক এটা করতে পারবে।']; }
        if ($squad['status'] !== 'active') { $pdo->rollBack(); return ['success' => false, 'message' => 'স্কোয়াড আগেই বন্ধ হয়ে গেছে।']; }
        $busy = $pdo->prepare("SELECT COUNT(*) FROM squad_order_links l JOIN orders o ON o.id=l.order_id WHERE l.squad_id=? AND o.status IN ('awaiting_payment','pending','processing')");
        $busy->execute([$squad_id]);
        if ((int)$busy->fetchColumn() > 0) { $pdo->rollBack(); return ['success' => false, 'message' => 'স্কোয়াডের কিছু অর্ডার এখনো চলছে। সেগুলো শেষ হলে আবার চেষ্টা করুন।']; }

        $balance = round((float)$squad['balance'], 2);
        $payouts = [];
        if ($balance > 0) {
            $c = $pdo->prepare("SELECT user_id, ROUND(SUM(amount) * 100) AS cents FROM squad_ledger WHERE squad_id=? AND type='contribute' GROUP BY user_id HAVING cents > 0 ORDER BY cents DESC, user_id ASC");
            $c->execute([$squad_id]);
            $contribs = $c->fetchAll();
            // Whole-cent integer maths only: floats could be off by one cent and make the close fail.
            $total_cents = 0;
            foreach ($contribs as $row) $total_cents += (int)$row['cents'];
            if ($total_cents <= 0) throw new RuntimeException('no contributions to refund');
            $pool_cents = (int)round($balance * 100);
            $given = 0;
            $cent_payouts = [];
            foreach ($contribs as $row) {
                $share = intdiv($pool_cents * (int)$row['cents'], $total_cents);
                $cent_payouts[(int)$row['user_id']] = $share;
                $given += $share;
            }
            $first = array_key_first($cent_payouts);
            if ($first !== null) $cent_payouts[$first] += ($pool_cents - $given);   // leftover cents -> biggest contributor
            foreach ($cent_payouts as $uid => $cents) $payouts[$uid] = round($cents / 100, 2);
            foreach ($payouts as $uid => $p) {
                if ($p <= 0) continue;
                squad_ledger_apply($pdo, $squad_id, $uid, -$p, 'payout', 'Squad closed: share returned to wallet', null, 'squad:' . $squad_id . ':close:' . $uid);
                wallet_ledger($pdo, $uid, null, $p, 'squad_payout', 'Squad closed: ' . $squad['name'], 'SQUAD' . $squad_id, 'w:squad:' . $squad_id . ':close:' . $uid);
            }
        }
        $pdo->prepare("UPDATE squads SET status='closed' WHERE id=?")->execute([$squad_id]);
        $pdo->commit();
        foreach ($payouts as $uid => $p) {
            if ($p > 0) growth_notify($uid, 'squad', 'স্কোয়াড বন্ধ হয়েছে', '"' . $squad['name'] . '" বন্ধ হয়েছে। আপনার ভাগের ৳' . number_format($p, 2) . ' ওয়ালেটে ফেরত এসেছে।', 'account.php');
        }
        return ['success' => true, 'payouts' => $payouts];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('squad_close failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'স্কোয়াড বন্ধ করা যায়নি। আবার চেষ্টা করুন।'];
    }
}

// =====================================================================
//  6. WRAPPED  +  11. PLAYER CARD  (read-only, computed from orders)
// =====================================================================

const SOCIAL_BN_MONTHS = ['', 'জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];

// 'month' = this month, 'last' = last month, 'year' = this year
function wrapped_period(string $key): array {
    $now = new DateTimeImmutable('now');
    if ($key === 'year') {
        $start = $now->setDate((int)$now->format('Y'), 1, 1)->setTime(0, 0, 0);
        $end = $start->modify('+1 year');
        return ['key' => 'year', 'start' => $start->format('Y-m-d H:i:s'), 'end' => $end->format('Y-m-d H:i:s'), 'label' => $now->format('Y') . ' সাল', 'short' => $now->format('Y')];
    }
    $first = $now->setDate((int)$now->format('Y'), (int)$now->format('n'), 1)->setTime(0, 0, 0);
    if ($key === 'last') $first = $first->modify('-1 month');
    $end = $first->modify('+1 month');
    $label = SOCIAL_BN_MONTHS[(int)$first->format('n')] . ' ' . $first->format('Y');
    return ['key' => $key === 'last' ? 'last' : 'month', 'start' => $first->format('Y-m-d H:i:s'), 'end' => $end->format('Y-m-d H:i:s'), 'label' => $label, 'short' => $label];
}

const SOCIAL_DONE_SQL = "o.payment_status='paid' AND o.status='completed' AND o.fulfillment_status='completed'";

function wrapped_stats(int $user_id, string $period_key): array {
    $p = wrapped_period($period_key);
    $pdo = db();
    $stmt = $pdo->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(o.amount),0) AS spent, COALESCE(MAX(o.amount),0) AS biggest
        FROM orders o WHERE o.user_id=? AND " . SOCIAL_DONE_SQL . " AND o.created_at >= ? AND o.created_at < ?");
    $stmt->execute([$user_id, $p['start'], $p['end']]);
    $t = $stmt->fetch() ?: ['n' => 0, 'spent' => 0, 'biggest' => 0];
    $orders = (int)$t['n'];
    $spent = round((float)$t['spent'], 2);

    $fav = null;
    $favorite_orders = 0;
    $rank = null;
    $players = 0;
    if ($orders > 0) {
        $g = $pdo->prepare("SELECT s.name, COUNT(*) AS n FROM orders o JOIN services s ON s.id=o.service_id
            WHERE o.user_id=? AND " . SOCIAL_DONE_SQL . " AND o.created_at >= ? AND o.created_at < ?
            GROUP BY s.id, s.name ORDER BY n DESC, SUM(o.amount) DESC, s.id ASC LIMIT 1");
        $g->execute([$user_id, $p['start'], $p['end']]);
        $row = $g->fetch();
        if ($row) { $fav = (string)$row['name']; $favorite_orders = (int)$row['n']; }

        $r = $pdo->prepare("SELECT COUNT(*) + 1 FROM (SELECT o.user_id, SUM(o.amount) AS s FROM orders o WHERE " . SOCIAL_DONE_SQL . " AND o.created_at >= ? AND o.created_at < ? GROUP BY o.user_id HAVING s > ?) t");
        $r->execute([$p['start'], $p['end'], $spent]);
        $rank = (int)$r->fetchColumn();
        $n = $pdo->prepare("SELECT COUNT(DISTINCT o.user_id) FROM orders o WHERE " . SOCIAL_DONE_SQL . " AND o.created_at >= ? AND o.created_at < ?");
        $n->execute([$p['start'], $p['end']]);
        $players = (int)$n->fetchColumn();
    }
    return [
        'period' => $p, 'orders' => $orders, 'spent' => $spent, 'biggest' => round((float)$t['biggest'], 2),
        'favorite_game' => $fav, 'favorite_orders' => $favorite_orders, 'rank' => $rank, 'players' => $players,
    ];
}

function player_tiers(): array {
    // [name, from_spent_bdt, colour A, colour B]
    return [
        ['Rookie',   0,     '#94a3b8', '#64748b'],
        ['Bronze',   500,   '#fbbf77', '#b45309'],
        ['Silver',   2000,  '#e2e8f0', '#94a3b8'],
        ['Gold',     5000,  '#fde047', '#f59e0b'],
        ['Platinum', 15000, '#a5f3fc', '#06b6d4'],
        ['Diamond',  30000, '#c4b5fd', '#7c3aed'],
        ['Legend',   60000, '#fda4af', '#e11d48'],
    ];
}

function player_tier_for(float $spent): array {
    $tiers = player_tiers();
    $cur = $tiers[0];
    $next = null;
    $idx = 0;
    foreach ($tiers as $i => $t) {
        if ($spent >= $t[1]) { $cur = $t; $idx = $i; $next = $tiers[$i + 1] ?? null; }
    }
    return ['name' => $cur[0], 'c1' => $cur[2], 'c2' => $cur[3], 'index' => $idx, 'next_name' => $next ? $next[0] : null, 'next_at' => $next ? (float)$next[1] : null];
}

// Every rank with its spend threshold: drives the "what will my card look like" preview.
function player_tier_list(): array {
    $out = [];
    foreach (player_tiers() as $t) $out[] = ['name' => (string)$t[0], 'from' => (float)$t[1], 'c1' => (string)$t[2], 'c2' => (string)$t[3]];
    return $out;
}

// ---------------------------------------------------------------------
// Per-order QR  (order-verify.php, link looks like /o/CODE)
// Every FINISHED order (completed, cancelled, failed, refunded) gets its own secret code.
// Scanning the QR opens a read-only receipt that proves what happened to that order, so a
// "I paid but got nothing" fight can be settled in seconds. Logged-in admins also see the
// full details and a shortcut to the order in the admin panel.
// ---------------------------------------------------------------------
function order_public_code_valid(string $code): bool {
    return (bool)preg_match('/^[A-Za-z0-9]{6,16}$/', $code);
}

function order_verify_link(string $code): string {
    return rtrim(SITE_URL, '/') . '/o/' . rawurlencode($code);
}

function order_is_final(string $status): bool {
    return in_array($status, ['completed', 'cancelled', 'failed', 'refunded'], true);
}

// label / look of an order status for the receipt page
function order_status_view(string $status): array {
    switch ($status) {
        case 'completed': return ['label' => 'সম্পন্ন',   'kind' => 'ok',   'note' => 'ডায়মন্ড/টপ-আপ সফলভাবে ডেলিভারি হয়েছে।'];
        case 'cancelled': return ['label' => 'বাতিল',     'kind' => 'bad',  'note' => 'এই অর্ডার বাতিল হয়েছে। ডেলিভারি হয়নি।'];
        case 'failed':    return ['label' => 'ব্যর্থ',    'kind' => 'bad',  'note' => 'এই অর্ডার ব্যর্থ হয়েছে। ডেলিভারি হয়নি।'];
        case 'refunded':  return ['label' => 'রিফান্ড',   'kind' => 'bad',  'note' => 'এই অর্ডারের টাকা ফেরত দেওয়া হয়েছে।'];
        default:          return ['label' => 'প্রসেসিং',  'kind' => 'wait', 'note' => 'অর্ডারটি এখনো প্রসেস হচ্ছে।'];
    }
}

// Returns the order's public code, creating it the first time it is needed ('' on failure).
function order_public_code(int $order_id): string {
    try {
        $pdo = db();
        $st = $pdo->prepare('SELECT public_code FROM orders WHERE id=?');
        $st->execute([$order_id]);
        $code = trim((string)$st->fetchColumn());
        if (order_public_code_valid($code)) return $code;
        for ($i = 0; $i < 8; $i++) {
            $code = social_random_code(10);
            try {
                $up = $pdo->prepare("UPDATE orders SET public_code=? WHERE id=? AND (public_code IS NULL OR public_code='')");
                $up->execute([$code, $order_id]);
                if ($up->rowCount() > 0) return $code;
                // somebody else just created it
                $st->execute([$order_id]);
                $again = trim((string)$st->fetchColumn());
                if (order_public_code_valid($again)) return $again;
            } catch (Throwable $e) { /* duplicate code: try another one */ }
        }
    } catch (Throwable $e) { error_log('order_public_code: ' . $e->getMessage()); }
    return '';
}

// Everything the receipt page may show; the page decides what a visitor (not admin) gets to see.
function order_verify_data(string $code): ?array {
    if (!order_public_code_valid($code)) return null;
    $st = db()->prepare('SELECT o.id, o.order_no, o.status, o.payment_status, o.fulfillment_status, o.player_id, o.server_id, o.char_name,
            o.amount, o.created_at, p.name AS product_name, p.provider_pack, s.name AS service_name, u.name AS user_name, u.email AS user_email
        FROM orders o JOIN products p ON p.id=o.product_id JOIN services s ON s.id=o.service_id JOIN users u ON u.id=o.user_id
        WHERE o.public_code=? LIMIT 1');
    $st->execute([$code]);
    $o = $st->fetch();
    if (!$o) return null;
    return [
        'id' => (int)$o['id'], 'order_no' => (string)$o['order_no'], 'status' => (string)$o['status'],
        'payment_status' => (string)$o['payment_status'], 'fulfillment_status' => (string)$o['fulfillment_status'],
        'game' => (string)$o['service_name'],
        'package' => sft_package_display_name((string)$o['service_name'], '', (string)$o['product_name'], (string)($o['provider_pack'] ?? '')),
        'player_id' => (string)$o['player_id'], 'server_id' => (string)($o['server_id'] ?? ''), 'char_name' => (string)($o['char_name'] ?? ''),
        'amount' => (float)$o['amount'], 'created_at' => (string)$o['created_at'],
        'buyer' => social_first_name((string)$o['user_name']), 'buyer_full' => (string)$o['user_name'], 'buyer_email' => (string)$o['user_email'],
    ];
}

function player_card_data(int $user_id): ?array {
    $pdo = db();
    $u = $pdo->prepare('SELECT id, name, avatar_url, created_at, game_nickname FROM users WHERE id=?');
    $u->execute([$user_id]);
    $user = $u->fetch();
    if (!$user) return null;

    $totals = get_completed_order_totals($user_id);
    $rank = null;
    if ($totals['orders'] > 0) {
        $r = $pdo->prepare("SELECT COUNT(*) + 1 FROM (SELECT o.user_id, SUM(o.amount) AS s FROM orders o WHERE " . SOCIAL_DONE_SQL . " GROUP BY o.user_id HAVING s > ?) t");
        $r->execute([$totals['spent']]);
        $rank = (int)$r->fetchColumn();
    }
    $nick = trim((string)($user['game_nickname'] ?? ''));
    if ($nick === '') {
        $n = $pdo->prepare("SELECT char_name FROM saved_game_ids WHERE user_id=? AND char_name <> '' ORDER BY last_used_at DESC LIMIT 1");
        $n->execute([$user_id]);
        $nick = trim((string)$n->fetchColumn());
    }
    $badges = [];
    try { $badges = user_badges($user_id); } catch (Throwable $e) {}
    $tier = player_tier_for((float)$totals['spent']);
    return [
        'id' => (int)$user['id'],
        'name' => (string)$user['name'],
        'nickname' => $nick,
        'member_no' => 'SFT-' . str_pad((string)$user['id'], 5, '0', STR_PAD_LEFT),
        'since' => (string)date('Y', strtotime((string)$user['created_at'])),
        'avatar' => !empty($user['avatar_url']) ? image_url((string)$user['avatar_url']) : null,
        'orders' => (int)$totals['orders'],
        'spent' => (float)$totals['spent'],
        'rank' => $rank,
        'tier' => $tier,
        'tiers' => player_tier_list(),
        'badges' => array_map(static fn($b) => ['name' => (string)$b['name'], 'icon' => (string)$b['icon']], array_slice($badges, 0, 8)),
    ];
}

function player_card_set_nickname(int $user_id, string $nick): bool {
    $nick = social_clean_text(strip_tags($nick), 30);
    $stmt = db()->prepare('UPDATE users SET game_nickname=? WHERE id=?');
    $stmt->execute([$nick !== '' ? $nick : null, $user_id]);
    return true;
}

// The text people send along with the shared picture. Includes the user's own
// referral link, so every share that brings a friend also earns the user a bonus.
function social_share_link(int $user_id): string {
    try {
        $code = ensure_user_referral_code($user_id);
        if ($code !== '') return referral_link($code);
    } catch (Throwable $e) {}
    return rtrim(SITE_URL, '/');
}
