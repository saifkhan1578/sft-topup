<?php
declare(strict_types=1);

// =====================================================================
//  SFT TOPUP — PRO FEATURES
//   9. One-Tap Reorder + Saved Player IDs
//   8. Fraud Risk Score (orders + deposits)
//   7. Flash Sale Scheduler (time-limited % off, computed, never stored)
//   6. Price Drop Alert — already lived in includes/growth.php
//      (wishlist_scan_price_drops / growth_notify); nothing to add here.
//   5. Gift Link (send a top-up to a friend via a one-time link)
//
// Self-installing: pro_schema_ready() creates every table/column it needs
// the first time it runs, the same way includes/growth.php does. Nothing
// needs to be run by hand in phpMyAdmin.
// =====================================================================

function pro_add_missing_columns(PDO $pdo, string $table, array $columns): void {
    try {
        $have = [];
        foreach ($pdo->query('SHOW COLUMNS FROM `' . $table . '`')->fetchAll() as $row) $have[strtolower((string)$row['Field'])] = true;
        foreach ($columns as $name => $def) {
            if (isset($have[strtolower($name)])) continue;
            try { $pdo->exec('ALTER TABLE `' . $table . '` ADD COLUMN `' . $name . '` ' . $def); }
            catch (Throwable $e) { error_log("pro: add {$table}.{$name} failed: " . $e->getMessage()); }
        }
    } catch (Throwable $e) { error_log("pro: inspect {$table} failed: " . $e->getMessage()); }
}

// An older version of these tables may contain extra columns our code never fills
// (e.g. gift_links.`token` with a UNIQUE index). Every new row then gets the same
// empty value and the 2nd insert fails with "Duplicate entry '' for key ...".
// Make such leftover columns optional and turn empty strings into NULL
// (a UNIQUE index allows any number of NULLs).
function pro_relax_legacy_columns(PDO $pdo, string $table, array $known): void {
    try {
        $known = array_map('strtolower', $known);
        foreach ($pdo->query('SHOW COLUMNS FROM `' . $table . '`')->fetchAll() as $col) {
            $name = (string)$col['Field'];
            if (in_array(strtolower($name), $known, true)) continue;
            if (stripos((string)($col['Extra'] ?? ''), 'auto_increment') !== false) continue;
            if (($col['Key'] ?? '') === 'PRI') continue;
            if (($col['Null'] ?? '') === 'NO') {
                try { $pdo->exec('ALTER TABLE `' . $table . '` MODIFY COLUMN `' . $name . '` ' . $col['Type'] . ' NULL DEFAULT NULL'); }
                catch (Throwable $e) { error_log("pro: relax {$table}.{$name} failed: " . $e->getMessage()); }
            }
            if (($col['Key'] ?? '') === 'UNI' && preg_match('/char|text/i', (string)$col['Type'])) {
                try { $pdo->exec('UPDATE `' . $table . '` SET `' . $name . '` = NULL WHERE `' . $name . "` = ''"); }
                catch (Throwable $e) { error_log("pro: clean {$table}.{$name} failed: " . $e->getMessage()); }
            }
        }
    } catch (Throwable $e) { error_log("pro: relax inspect {$table} failed: " . $e->getMessage()); }
}

function pro_schema_ready(): void {
    static $ready = false;
    if ($ready) return;
    if (is_file(rtrim(sys_get_temp_dir(), '/\\') . '/sft_schema_ready_' . md5(dirname(__DIR__)) . '.flag')) return;
    $pdo = db();

    // ---- 9. Saved player IDs (reorder + quick-pick) ----
    $pdo->exec("CREATE TABLE IF NOT EXISTS saved_game_ids (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        service_id INT NOT NULL,
        player_id VARCHAR(120) NOT NULL,
        server_id VARCHAR(120) NOT NULL DEFAULT '',
        char_name VARCHAR(150) NOT NULL DEFAULT '',
        label VARCHAR(80) NOT NULL DEFAULT '',
        use_count INT NOT NULL DEFAULT 1,
        last_used_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_saved_id (user_id, service_id, player_id, server_id),
        INDEX (user_id, service_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // ---- 7. Flash sales ----
    // The product's real price in the `products` table is never touched —
    // the discount is only ever computed at read-time (flash_sale_effective_price),
    // so a sale that gets deleted or expires can never leave a "stuck" price.
    $pdo->exec("CREATE TABLE IF NOT EXISTS flash_sales (
        id INT AUTO_INCREMENT PRIMARY KEY,
        product_id INT NOT NULL,
        title VARCHAR(120) NOT NULL DEFAULT '',
        discount_percent DECIMAL(5,2) NOT NULL,
        starts_at DATETIME NOT NULL,
        ends_at DATETIME NOT NULL,
        status TINYINT NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX (product_id),
        INDEX (status, starts_at, ends_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // ---- 5. Gift links ----
    $pdo->exec("CREATE TABLE IF NOT EXISTS gift_links (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(32) NOT NULL UNIQUE,
        sender_user_id INT NOT NULL,
        service_id INT NOT NULL,
        product_id INT NOT NULL,
        amount_bdt DECIMAL(12,2) NOT NULL,
        gift_type VARCHAR(20) NOT NULL DEFAULT 'custom',
        note VARCHAR(200) NOT NULL DEFAULT '',
        status ENUM('pending','claimed','expired','refunded','cancelled') NOT NULL DEFAULT 'pending',
        claimed_by_user_id INT NULL,
        claimed_order_id INT NULL,
        expires_at DATETIME NOT NULL,
        claimed_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX (sender_user_id),
        INDEX (status, expires_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Tables created by an older version may lack columns the current code needs
    // ("CREATE TABLE IF NOT EXISTS" never touches an existing table). Add whatever is missing.
    pro_add_missing_columns($pdo, 'flash_sales', [
        'product_id'       => 'INT NOT NULL DEFAULT 0',
        'title'            => "VARCHAR(120) NOT NULL DEFAULT ''",
        'discount_percent' => 'DECIMAL(5,2) NOT NULL DEFAULT 0',
        'starts_at'        => 'DATETIME NULL',
        'ends_at'          => 'DATETIME NULL',
        'status'           => 'TINYINT NOT NULL DEFAULT 1',
        'created_at'       => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
    ]);
    pro_add_missing_columns($pdo, 'gift_links', [
        'code'               => "VARCHAR(32) NOT NULL DEFAULT ''",
        'sender_user_id'     => 'INT NOT NULL DEFAULT 0',
        'service_id'         => 'INT NOT NULL DEFAULT 0',
        'product_id'         => 'INT NOT NULL DEFAULT 0',
        'amount_bdt'         => 'DECIMAL(12,2) NOT NULL DEFAULT 0',
        'gift_type'          => "VARCHAR(20) NOT NULL DEFAULT 'custom'",
        'note'               => "VARCHAR(200) NOT NULL DEFAULT ''",
        'status'             => "VARCHAR(20) NOT NULL DEFAULT 'pending'",
        'claimed_by_user_id' => 'INT NULL',
        'claimed_order_id'   => 'INT NULL',
        'expires_at'         => 'DATETIME NULL',
        'claimed_at'         => 'DATETIME NULL',
        'reminded_at'        => 'DATETIME NULL',
        'created_at'         => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
    ]);
    pro_add_missing_columns($pdo, 'saved_game_ids', [
        'server_id'    => "VARCHAR(120) NOT NULL DEFAULT ''",
        'char_name'    => "VARCHAR(150) NOT NULL DEFAULT ''",
        'label'        => "VARCHAR(80) NOT NULL DEFAULT ''",
        'use_count'    => 'INT NOT NULL DEFAULT 1',
        'last_used_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
        'created_at'   => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
    ]);
    pro_relax_legacy_columns($pdo, 'gift_links', ['id','code','sender_user_id','service_id','product_id','amount_bdt','gift_type','note','status','claimed_by_user_id','claimed_order_id','expires_at','claimed_at','created_at']);
    pro_relax_legacy_columns($pdo, 'flash_sales', ['id','product_id','title','discount_percent','starts_at','ends_at','status','created_at']);
    // Row locking (SELECT ... FOR UPDATE) only works on InnoDB; an old MyISAM table would not be safe.
    foreach (['gift_links', 'flash_sales', 'saved_game_ids'] as $t) {
        try {
            $e = $pdo->query("SHOW TABLE STATUS LIKE '" . $t . "'")->fetch();
            if ($e && strcasecmp((string)($e['Engine'] ?? ''), 'InnoDB') !== 0) $pdo->exec('ALTER TABLE `' . $t . '` ENGINE=InnoDB');
        } catch (Throwable $ex) { error_log('engine check ' . $t . ': ' . $ex->getMessage()); }
    }
    // An old gift_links.status ENUM without every value would reject 'cancelled' etc.
    try {
        $c = $pdo->query("SHOW COLUMNS FROM gift_links LIKE 'status'")->fetch();
        if ($c && stripos((string)$c['Type'], 'enum') === 0) {
            $pdo->exec("ALTER TABLE gift_links MODIFY COLUMN status VARCHAR(20) NOT NULL DEFAULT 'pending'");
        }
    } catch (Throwable $e) { error_log('gift_links.status widen failed: ' . $e->getMessage()); }

    // ---- 8. Fraud risk score: guarded ALTERs on existing tables ----
    $alters = [
        "ALTER TABLE users   ADD COLUMN reg_ip VARCHAR(45) NULL",
        "ALTER TABLE orders  ADD COLUMN ip_address VARCHAR(45) NULL",
        "ALTER TABLE orders  ADD COLUMN fraud_score INT NOT NULL DEFAULT 0",
        "ALTER TABLE orders  ADD COLUMN fraud_reasons VARCHAR(500) NOT NULL DEFAULT ''",
        "ALTER TABLE orders  ADD COLUMN fraud_hold TINYINT NOT NULL DEFAULT 0",
        "ALTER TABLE deposits ADD COLUMN ip_address VARCHAR(45) NULL",
        "ALTER TABLE deposits ADD COLUMN fraud_score INT NOT NULL DEFAULT 0",
        "ALTER TABLE deposits ADD COLUMN fraud_reasons VARCHAR(500) NOT NULL DEFAULT ''",
        "ALTER TABLE deposits ADD COLUMN fraud_hold TINYINT NOT NULL DEFAULT 0",
    ];
    foreach ($alters as $sql) {
        try { $pdo->exec($sql); } catch (Throwable $e) { /* column already exists — fine */ }
    }

    // wallet_transactions.type may have been created as a fixed ENUM that does not
    // know 'gift_hold' / 'gift_received' -- every gift INSERT would then fail.
    // Widen it to a plain VARCHAR once (safe: existing values are kept).
    try {
        $c = $pdo->query("SHOW COLUMNS FROM wallet_transactions LIKE 'type'")->fetch();
        if ($c && stripos((string)$c['Type'], 'enum') === 0) {
            $pdo->exec("ALTER TABLE wallet_transactions MODIFY COLUMN type VARCHAR(40) NOT NULL");
        }
    } catch (Throwable $e) { error_log('wallet_transactions.type widen failed: ' . $e->getMessage()); }

    $ready = true;
}
pro_schema_ready();

// =====================================================================
// 9. ONE-TAP REORDER + SAVED PLAYER IDs
// =====================================================================

// Called right after an order row is inserted (both wallet & gateway paths).
// Upserts the ID so the next order pre-fills it and bumps its "last used" so
// the most recently played ID for that game surfaces first.
function save_game_id(int $user_id, int $service_id, string $player_id, string $server_id, string $char_name, string $label = ''): void {
    $player_id = trim($player_id);
    if ($player_id === '') return;
    $server_id = trim($server_id);
    $char_name = mb_substr(trim($char_name), 0, 150);
    $label = mb_substr(trim($label), 0, 80);
    try {
        $stmt = db()->prepare("INSERT INTO saved_game_ids (user_id, service_id, player_id, server_id, char_name, label, use_count, last_used_at)
            VALUES (?,?,?,?,?,?,1,NOW())
            ON DUPLICATE KEY UPDATE
                char_name = IF(VALUES(char_name) <> '', VALUES(char_name), char_name),
                label = IF(? <> '' AND label = '', VALUES(label), label),
                use_count = use_count + 1,
                last_used_at = NOW()");
        $stmt->execute([$user_id, $service_id, $player_id, $server_id, $char_name, $label, $label]);
    } catch (Throwable $e) { /* never block an order over this */ }
}

// IDs saved for one game, most recently used first — the quick-pick chips on topup.php.
function list_saved_game_ids(int $user_id, int $service_id): array {
    $stmt = db()->prepare("SELECT * FROM saved_game_ids WHERE user_id=? AND service_id=? ORDER BY last_used_at DESC LIMIT 8");
    $stmt->execute([$user_id, $service_id]);
    return $stmt->fetchAll();
}

function delete_saved_game_id(int $user_id, int $id): bool {
    $stmt = db()->prepare("DELETE FROM saved_game_ids WHERE id=? AND user_id=?");
    $stmt->execute([$id, $user_id]);
    return $stmt->rowCount() > 0;
}

function rename_saved_game_id(int $user_id, int $id, string $label): bool {
    $stmt = db()->prepare("UPDATE saved_game_ids SET label=? WHERE id=? AND user_id=?");
    $stmt->execute([mb_substr(trim($label), 0, 80), $id, $user_id]);
    return $stmt->rowCount() > 0;
}

// One order the "Reorder" button on history.php may reuse — must belong to
// the requesting user and still point at an active product/service.
function reorder_source(int $user_id, int $order_id): ?array {
    $stmt = db()->prepare("SELECT o.id, o.service_id, o.product_id, o.player_id, o.server_id, o.char_name
        FROM orders o JOIN products p ON p.id=o.product_id JOIN services s ON s.id=o.service_id
        WHERE o.id=? AND o.user_id=? AND o.payment_status='paid' AND p.status=1 AND s.status=1");
    $stmt->execute([$order_id, $user_id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

// =====================================================================
// 8. FRAUD RISK SCORE
// =====================================================================
// Heuristic, not a guarantee — this runs on a small shared-hosting stack with
// no device-fingerprinting SDK, so "same device" is approximated by IP address
// only. Treat a high score as "worth a human look", not as proof of fraud.

function fraud_client_ip(): string {
    return function_exists('throttle_client_ip') ? throttle_client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

// 0 (safe) — enforcement thresholds are read from Settings so the admin can
// tune them without a code change. Everything defaults to a sane value.
function fraud_settings(): array {
    return [
        'enforce'          => get_setting('fraud_enforce', '0') === '1',
        'medium'           => max(1, (int)get_setting('fraud_medium_threshold', '40')),
        'high'             => max(1, (int)get_setting('fraud_high_threshold', '70')),
        'new_account_hours'  => max(0, (float)get_setting('fraud_new_account_hours', '2')),
        'new_account_amount' => max(0, (float)get_setting('fraud_new_account_amount', '1000')),
        'telegram_token'   => trim(get_setting('telegram_bot_token', '')),
        'telegram_chat_id' => trim(get_setting('telegram_chat_id', '')),
    ];
}

// Returns ['score'=>int, 'reasons'=>string[], 'level'=>'low'|'medium'|'high'].
function fraud_score_signal(int $user_id, float $amount_bdt, string $context): array {
    $cfg = fraud_settings();
    $ip = fraud_client_ip();
    $score = 0;
    $reasons = [];

    try {
        // Signal 1: many different accounts placing orders/deposits from this same IP recently.
        $stmt = db()->prepare("SELECT COUNT(DISTINCT user_id) FROM (
                SELECT user_id FROM orders WHERE ip_address=? AND created_at > DATE_SUB(NOW(), INTERVAL 14 DAY)
                UNION ALL
                SELECT user_id FROM deposits WHERE ip_address=? AND created_at > DATE_SUB(NOW(), INTERVAL 14 DAY)
            ) x");
        $stmt->execute([$ip, $ip]);
        $shared_accounts = (int)$stmt->fetchColumn();
        if ($shared_accounts >= 5) { $score += 40; $reasons[] = 'একই IP থেকে ' . $shared_accounts . 'টি অ্যাকাউন্ট সক্রিয়'; }
        elseif ($shared_accounts >= 3) { $score += 20; $reasons[] = 'একই IP থেকে একাধিক (' . $shared_accounts . ') অ্যাকাউন্ট'; }
    } catch (Throwable $e) {}

    try {
        // Signal 2: this IP had several failed / rejected payments in the last hour — card testing pattern.
        $stmt = db()->prepare("SELECT
                (SELECT COUNT(*) FROM orders WHERE ip_address=? AND status='failed' AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)) +
                (SELECT COUNT(*) FROM deposits WHERE ip_address=? AND status IN ('rejected') AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR))");
        $stmt->execute([$ip, $ip]);
        $failures = (int)$stmt->fetchColumn();
        if ($failures >= 5) { $score += 30; $reasons[] = 'অল্প সময়ে ' . $failures . 'টি ব্যর্থ পেমেন্ট'; }
        elseif ($failures >= 3) { $score += 15; $reasons[] = $failures . 'টি সাম্প্রতিক ব্যর্থ পেমেন্ট'; }
    } catch (Throwable $e) {}

    try {
        // Signal 3: brand-new account placing an unusually large order/deposit.
        $stmt = db()->prepare('SELECT created_at, reg_ip, referred_by FROM users WHERE id=?');
        $stmt->execute([$user_id]);
        $u = $stmt->fetch();
        if ($u) {
            $age_hours = (time() - strtotime((string)$u['created_at'])) / 3600;
            if ($age_hours <= $cfg['new_account_hours'] && $amount_bdt >= $cfg['new_account_amount']) {
                $score += 25;
                $reasons[] = 'নতুন অ্যাকাউন্ট (' . round($age_hours, 1) . ' ঘণ্টা) থেকে বড় ' . ($context === 'deposit' ? 'ডিপোজিট' : 'অর্ডার');
            }
            // Signal 4: referral/registration farming — this account and its referrer registered from the same IP.
            if (!empty($u['referred_by']) && !empty($u['reg_ip'])) {
                $r = db()->prepare('SELECT reg_ip FROM users WHERE id=?');
                $r->execute([(int)$u['referred_by']]);
                $ref_ip = $r->fetchColumn();
                if ($ref_ip && $ref_ip === $u['reg_ip']) { $score += 20; $reasons[] = 'রেফারেল ও রেফারার একই IP থেকে নিবন্ধিত (সম্ভাব্য অপব্যবহার)'; }
            }
        }
    } catch (Throwable $e) {}

    try {
        // Signal 5: a burst of spins/coupon redemptions from this account very recently.
        $stmt = db()->prepare("SELECT COUNT(*) FROM spin_history WHERE user_id=? AND created_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)");
        $stmt->execute([$user_id]);
        if ((int)$stmt->fetchColumn() >= 5) { $score += 15; $reasons[] = 'অল্প সময়ে বহুবার স্পিন'; }
    } catch (Throwable $e) {}

    $score = min(100, $score);
    $level = $score >= $cfg['high'] ? 'high' : ($score >= $cfg['medium'] ? 'medium' : 'low');
    return ['score' => $score, 'reasons' => $reasons, 'level' => $level];
}

function telegram_notify_admin(string $text): void {
    $cfg = fraud_settings();
    if ($cfg['telegram_token'] === '' || $cfg['telegram_chat_id'] === '') return;
    $url = 'https://api.telegram.org/bot' . rawurlencode($cfg['telegram_token']) . '/sendMessage';
    $payload = ['chat_id' => $cfg['telegram_chat_id'], 'text' => $text, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true];
    try {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => http_build_query($payload),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 6,
                CURLOPT_CONNECTTIMEOUT => 4,
            ]);
            curl_exec($ch);
            curl_close($ch);
        } else {
            $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/x-www-form-urlencoded\r\n", 'content' => http_build_query($payload), 'timeout' => 6]]);
            @file_get_contents($url, false, $ctx);
        }
    } catch (Throwable $e) { /* never block the caller over a notification */ }
}

// Scores + (optionally) writes the result onto an already-inserted order row.
// Returns the signal array so process-order.php can decide whether to hold it.
function fraud_apply_order(int $order_id, int $user_id, float $amount_bdt): array {
    $signal = fraud_score_signal($user_id, $amount_bdt, 'order');
    $cfg = fraud_settings();
    $hold = $cfg['enforce'] && $signal['level'] === 'high';
    try {
        db()->prepare('UPDATE orders SET ip_address=?, fraud_score=?, fraud_reasons=?, fraud_hold=? WHERE id=?')
            ->execute([fraud_client_ip(), $signal['score'], implode('; ', $signal['reasons']), $hold ? 1 : 0, $order_id]);
    } catch (Throwable $e) {}
    if ($signal['level'] === 'high') {
        $stmt = db()->prepare('SELECT order_no FROM orders WHERE id=?');
        $stmt->execute([$order_id]);
        $order_no = (string)$stmt->fetchColumn();
        telegram_notify_admin("⚠️ <b>High-risk order</b>\nOrder: {$order_no}\nAmount: ৳" . number_format($amount_bdt, 2) . "\nScore: {$signal['score']}\nReasons: " . implode('; ', $signal['reasons']) . ($hold ? "\n\nHeld for review — approve/reject in Admin ▸ Fraud Review." : "\n\n(Observe-only mode: not blocked.)"));
    }
    $signal['hold'] = $hold;
    return $signal;
}

// Read-only check used right where a paid gateway order would normally be
// auto-submitted to the provider (success.php / webhook.php) -- payment
// verification itself is never touched, only whether fulfillment proceeds now.
function fraud_order_is_held(int $order_id): bool {
    try {
        $stmt = db()->prepare('SELECT fraud_hold FROM orders WHERE id=?');
        $stmt->execute([$order_id]);
        return (int)$stmt->fetchColumn() === 1;
    } catch (Throwable $e) { return false; }
}

function fraud_apply_deposit(int $deposit_id, int $user_id, float $amount_bdt): array {
    $signal = fraud_score_signal($user_id, $amount_bdt, 'deposit');
    $cfg = fraud_settings();
    $hold = $cfg['enforce'] && $signal['level'] === 'high';
    try {
        db()->prepare('UPDATE deposits SET ip_address=?, fraud_score=?, fraud_reasons=?, fraud_hold=? WHERE id=?')
            ->execute([fraud_client_ip(), $signal['score'], implode('; ', $signal['reasons']), $hold ? 1 : 0, $deposit_id]);
    } catch (Throwable $e) {}
    if ($signal['level'] === 'high') {
        $stmt = db()->prepare('SELECT reference FROM deposits WHERE id=?');
        $stmt->execute([$deposit_id]);
        $ref = (string)$stmt->fetchColumn();
        telegram_notify_admin("⚠️ <b>High-risk deposit</b>\nRef: {$ref}\nAmount: ৳" . number_format($amount_bdt, 2) . "\nScore: {$signal['score']}\nReasons: " . implode('; ', $signal['reasons']) . ($hold ? "\n\nBlocked before payment — customer was asked to contact support." : "\n\n(Observe-only mode: not blocked.)"));
    }
    $signal['hold'] = $hold;
    return $signal;
}

// =====================================================================
// 7. FLASH SALE SCHEDULER
// =====================================================================

// The single currently-active sale for a product, or null. If more than one
// somehow overlaps, the biggest discount wins.
function flash_sale_for_product(int $product_id): ?array {
    static $cache = [];
    if (array_key_exists($product_id, $cache)) return $cache[$product_id];
    $stmt = db()->prepare("SELECT * FROM flash_sales WHERE product_id=? AND status=1 AND NOW() BETWEEN starts_at AND ends_at ORDER BY discount_percent DESC LIMIT 1");
    $stmt->execute([$product_id]);
    return $cache[$product_id] = ($stmt->fetch() ?: null);
}

// ['price'=>float effective price, 'original'=>float|null, 'percent'=>float|null, 'ends_at'=>string|null, 'sale_id'=>int|null]
function flash_sale_effective_price(int $product_id, float $list_price): array {
    $sale = flash_sale_for_product($product_id);
    if (!$sale) return ['price' => round($list_price, 2), 'original' => null, 'percent' => null, 'ends_at' => null, 'sale_id' => null];
    $discounted = round($list_price * (1 - ((float)$sale['discount_percent'] / 100)), 2);
    $discounted = max(0.01, $discounted);
    return ['price' => $discounted, 'original' => round($list_price, 2), 'percent' => (float)$sale['discount_percent'], 'ends_at' => $sale['ends_at'], 'sale_id' => (int)$sale['id']];
}

// Every product currently on flash sale (homepage strip), soonest-ending first.
function flash_sale_active_list(int $limit = 8): array {
    $stmt = db()->prepare("SELECT f.*, p.name AS product_name, p.price AS list_price, p.provider_pack, p.image AS product_image,
            s.id AS service_id, s.name AS service_name, s.image AS service_image, s.provider_image, s.provider_game_code
        FROM flash_sales f
        JOIN products p ON p.id=f.product_id AND p.status=1
        JOIN services s ON s.id=p.service_id AND s.status=1
        WHERE f.status=1 AND NOW() BETWEEN f.starts_at AND f.ends_at
        ORDER BY f.ends_at ASC LIMIT " . (int)$limit);
    $stmt->execute();
    $rows = $stmt->fetchAll();
    foreach ($rows as &$r) {
        $r['sale_price'] = round((float)$r['list_price'] * (1 - ((float)$r['discount_percent'] / 100)), 2);
        $r['display_image'] = img_src($r['service_image'] ?? null, $r['provider_image'] ?? null, $r['provider_game_code'] ?? null) ?: 'assets/icon-192.png';
    }
    return $rows;
}

// =====================================================================
// 5. GIFT LINK
// =====================================================================

function gift_generate_code(): string {
    return rtrim(strtr(base64_encode(random_bytes(15)), '+/', '-_'), '=');
}

function gift_default_message(string $gift_type): string {
    return match ($gift_type) {
        'birthday'   => 'শুভ জন্মদিন! তোমার দিনটা আনন্দ, হাসি আর সাফল্যে ভরে উঠুক। এই ছোট্ট গিফটটা ভালোবাসা দিয়ে নাও 🎂🎁',
        'girlfriend' => 'তোমার জন্য ছোট্ট একটা surprise gift! তুমি আমার কাছে অনেক special — সবসময় হাসিখুশি থেকো 💖🎁',
        'friend'     => 'বন্ধুত্বের জন্য ছোট্ট একটা উপহার। পাশে থাকার জন্য ধন্যবাদ, enjoy করো বন্ধু! 🤝🎁',
        'puja'       => 'শুভ দুর্গাপূজা! মা দুর্গার আশীর্বাদে তোমার জীবন আনন্দ, শান্তি আর সমৃদ্ধিতে ভরে উঠুক 🙏🎁',
        'diwali'     => 'শুভ দীপাবলি! আলোর উৎসবে তোমার ঘর ও মন আনন্দে ভরে উঠুক 🪔🎁',
        'eid'        => 'ঈদ মোবারক! তোমার ও তোমার পরিবারের জন্য রইল ভালোবাসা, শান্তি ও আনন্দের শুভেচ্ছা 🌙🎁',
        'eid_adha'   => 'ঈদুল আযহা মোবারক! ত্যাগ ও ভালোবাসার এই দিনে তোমার জন্য রইল আন্তরিক শুভেচ্ছা 🌙🎁',
        default      => '',
    };
}

// Holds the sender's wallet balance immediately and creates a one-time claim
// link. Reuses the same wallet_ledger()/idempotency-key pattern as every
// other wallet debit in this app, so a double form-submit cannot double-charge.
function gift_create(int $sender_user_id, int $service_id, int $product_id, float $amount_bdt, string $note, string $gift_type = 'custom'): array {
    $gift_type = in_array($gift_type, ['birthday', 'girlfriend', 'friend', 'puja', 'diwali', 'eid', 'eid_adha', 'custom'], true) ? $gift_type : 'custom';
    $note = mb_substr(trim($note !== '' ? $note : gift_default_message($gift_type)), 0, 200);
    $pdo = db();
    $stmt = $pdo->prepare('SELECT p.id, p.price, p.status, s.status AS service_status FROM products p JOIN services s ON s.id=p.service_id WHERE p.id=? AND p.service_id=?');
    $stmt->execute([$product_id, $service_id]);
    $product = $stmt->fetch();
    if (!$product || (int)$product['status'] !== 1 || (int)$product['service_status'] !== 1) {
        return ['success' => false, 'message' => 'Package not found.'];
    }
    $priced = flash_sale_effective_price((int)$product['id'], (float)$product['price']);
    $amount_bdt = $priced['price'];

    $code = gift_generate_code();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT balance FROM users WHERE id=? FOR UPDATE');
        $stmt->execute([$sender_user_id]);
        $balance = (float)$stmt->fetchColumn();
        if ($balance < $amount_bdt) { $pdo->rollBack(); return ['success' => false, 'message' => 'Insufficient wallet balance. Please add money first.']; }

        $ins = $pdo->prepare('INSERT INTO gift_links (code, sender_user_id, service_id, product_id, amount_bdt, gift_type, note, status, expires_at) VALUES (?,?,?,?,?,?,?,\'pending\', DATE_ADD(NOW(), INTERVAL 7 DAY))');
        $ins->execute([$code, $sender_user_id, $service_id, $product_id, $amount_bdt, $gift_type, $note]);
        $gift_id = (int)$pdo->lastInsertId();

        if (!wallet_ledger($pdo, $sender_user_id, null, -$amount_bdt, 'gift_hold', 'Gift link created: ' . $code, $code, 'gift:' . $code . ':hold')) {
            throw new RuntimeException('Wallet hold already applied');
        }
        $pdo->commit();
        return ['success' => true, 'code' => $code, 'gift_id' => $gift_id, 'amount' => $amount_bdt];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('gift_create failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Could not create the gift link. Please try again.'];
    }
}

function gift_get_by_code(string $code): ?array {
    $stmt = db()->prepare("SELECT g.*, p.name AS product_name, p.provider_pack, p.image AS product_image, s.name AS service_name, s.id AS service_id, s.provider_image, u.name AS sender_name
        FROM gift_links g JOIN products p ON p.id=g.product_id JOIN services s ON s.id=g.service_id JOIN users u ON u.id=g.sender_user_id
        WHERE g.code=?");
    $stmt->execute([$code]);
    return $stmt->fetch() ?: null;
}

function gift_list_sent(int $user_id): array {
    $stmt = db()->prepare("SELECT g.*, p.name AS product_name, s.name AS service_name
        FROM gift_links g JOIN products p ON p.id=g.product_id JOIN services s ON s.id=g.service_id
        WHERE g.sender_user_id=? AND g.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) ORDER BY g.created_at DESC LIMIT 300");
    $stmt->execute([$user_id]);
    return $stmt->fetchAll();
}

// A pending gift the sender changes their mind about — refunds immediately.
function gift_cancel(int $user_id, string $code): bool {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT * FROM gift_links WHERE code=? AND sender_user_id=? AND status='pending' FOR UPDATE");
        $stmt->execute([$code, $user_id]);
        $gift = $stmt->fetch();
        if (!$gift) { $pdo->rollBack(); return false; }
        if (!wallet_ledger($pdo, $user_id, null, (float)$gift['amount_bdt'], 'refund', 'Gift link cancelled: ' . $code, $code, 'gift:' . $gift['code'] . ':refund')) throw new RuntimeException('already refunded');
        $pdo->prepare("UPDATE gift_links SET status='cancelled' WHERE id=?")->execute([$gift['id']]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return false;
    }
}

// Expired, never-claimed gifts refund themselves back to the sender.
// Throttled the same way wishlist_scan_price_drops() is, safe to call on any page load.
function gift_expire_stale(): void {
    $last = (int)get_setting('last_gift_expiry_scan', '0');
    if (time() - $last < 300) return;
    db()->prepare("INSERT INTO settings (setting_key, value) VALUES ('last_gift_expiry_scan', ?) ON DUPLICATE KEY UPDATE value=VALUES(value)")->execute([(string)time()]);

    // Still unclaimed after 24 hours: tell the sender once that the friend has NOT received it yet.
    try {
        $rem = db()->query("SELECT id, code, sender_user_id, amount_bdt FROM gift_links WHERE status='pending' AND reminded_at IS NULL AND expires_at >= NOW() AND created_at < DATE_SUB(NOW(), INTERVAL 24 HOUR) LIMIT 50");
        foreach ($rem->fetchAll() as $r) {
            $mark = db()->prepare("UPDATE gift_links SET reminded_at=NOW() WHERE id=? AND reminded_at IS NULL");
            $mark->execute([$r['id']]);
            if ($mark->rowCount() === 1) {
                growth_notify((int)$r['sender_user_id'], 'gift', 'Gift এখনো পৌঁছায়নি ⏳', 'আপনার gift (৳' . number_format((float)$r['amount_bdt'], 2) . ') অন্য জন এখনো নেয়নি (Claim করেনি)। লিংকটা আবার পাঠান। ৭ দিনের মধ্যে না নিলে টাকা আপনার wallet-এ ফেরত আসবে।', 'gifts.php');
            }
        }
    } catch (Throwable $e) {}

    $stmt = db()->query("SELECT id FROM gift_links WHERE status='pending' AND expires_at < NOW() LIMIT 50");
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $gift_id) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $s = $pdo->prepare("SELECT * FROM gift_links WHERE id=? AND status='pending' FOR UPDATE");
            $s->execute([$gift_id]);
            $gift = $s->fetch();
            if (!$gift) { $pdo->rollBack(); continue; }
            wallet_ledger($pdo, (int)$gift['sender_user_id'], null, (float)$gift['amount_bdt'], 'refund', 'Gift link expired (unclaimed after 7 days)', $gift['code'], 'gift:' . $gift['code'] . ':refund');
            $pdo->prepare("UPDATE gift_links SET status='expired' WHERE id=?")->execute([$gift['id']]);
            $pdo->commit();
            growth_notify((int)$gift['sender_user_id'], 'gift', 'Gift পাওয়া যায়নি ❌', 'আপনার gift অন্য জন ৭ দিনেও নেয়নি (পায়নি)। তাই ৳' . number_format((float)$gift['amount_bdt'], 2) . ' আপনার wallet-এ ফেরত দেওয়া হয়েছে।', 'gifts.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
        }
    }
}

// Claims a pending gift for the logged-in recipient: turns the held amount
// into a real paid order using the account information they just entered.
// One-time by construction — sft_action_claims makes a second simultaneous
// claim attempt on the same gift impossible, exactly like every other
// one-time wallet action in this app.
function gift_claim(string $code, int $claimant_user_id, string $player_id, string $server_id, string $char_name): array {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT * FROM gift_links WHERE code=? FOR UPDATE");
        $stmt->execute([$code]);
        $gift = $stmt->fetch();
        if (!$gift) { $pdo->rollBack(); return ['success' => false, 'message' => 'Gift link not found.']; }
        if ($gift['status'] === 'claimed') { $pdo->rollBack(); return ['success' => false, 'message' => 'This gift link has already been used.']; }
        if ($gift['status'] !== 'pending') { $pdo->rollBack(); return ['success' => false, 'message' => 'This gift link is no longer available (' . $gift['status'] . ').']; }
        if (strtotime((string)$gift['expires_at']) < time()) { $pdo->rollBack(); return ['success' => false, 'message' => 'This gift link has expired.']; }
        if ((int)$gift['sender_user_id'] === $claimant_user_id) { $pdo->rollBack(); return ['success' => false, 'message' => 'You cannot claim your own gift link.']; }

        $stmt = $pdo->prepare('SELECT p.*, s.provider_game_code FROM products p JOIN services s ON s.id=p.service_id WHERE p.id=?');
        $stmt->execute([$gift['product_id']]);
        $product = $stmt->fetch();
        if (!$product) { $pdo->rollBack(); return ['success' => false, 'message' => 'Package is no longer available.']; }

        $order_no = generate_order_no();
        $snapshot = order_snapshot_from_product($product);
        $amount = (float)$gift['amount_bdt'];
        $stmt = $pdo->prepare("INSERT INTO orders (order_no,user_id,service_id,product_id,player_id,server_id,char_name,amount,payment_currency,payment_amount,payment_exchange_rate,payment_method,payment_status,status,provider_name,fulfillment_status,provider_cost_usd,cost_dollar_rate,gateway_fee,other_cost,total_cost_bdt,gross_profit,profit_margin,paid_at)
            VALUES (?,?,?,?,?,?,?,?, 'BDT', ?, 1, 'wallet','paid','pending','manual','pending',?,?,?,?,?,?,?,NOW())");
        $stmt->execute([$order_no, $claimant_user_id, $gift['service_id'], $gift['product_id'], trim($player_id), trim($server_id) ?: null, trim($char_name) ?: null, $amount, $amount, $snapshot['provider_cost_usd'], $snapshot['cost_dollar_rate'], $snapshot['gateway_fee'], $snapshot['other_cost'], $snapshot['total_cost_bdt'], $snapshot['gross_profit'], $snapshot['profit_margin']]);
        $order_id = (int)$pdo->lastInsertId();

        // The money already left the sender's wallet when the link was created,
        // so nothing moves here; an audit row is written after the commit below.

        $pdo->prepare("UPDATE gift_links SET status='claimed', claimed_by_user_id=?, claimed_order_id=?, claimed_at=NOW() WHERE id=?")
            ->execute([$claimant_user_id, $order_id, $gift['id']]);
        $pdo->commit();

        // Audit-trail row for the claimant (no balance movement). Written after the
        // commit and best-effort, so it can never undo a successful claim.
        try {
            $bal = db()->prepare('SELECT balance FROM users WHERE id=?');
            $bal->execute([$claimant_user_id]);
            $b = number_format((float)$bal->fetchColumn(), 2, '.', '');
            db()->prepare('INSERT INTO wallet_transactions (user_id,order_id,type,amount,balance_before,balance_after,note,reference) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$claimant_user_id, $order_id, 'gift_received', '0.00', $b, $b, 'Gift claimed: ' . $code, $order_no]);
        } catch (Throwable $e) {}

        try { save_game_id($claimant_user_id, (int)$gift['service_id'], $player_id, $server_id, $char_name); } catch (Throwable $e) {}
        try {
            $provider = provider_submit_order($order_id);
        } catch (Throwable $e) {
            error_log('gift_claim provider submit failed: ' . $e->getMessage());
            $provider = ['success' => false, 'message' => 'Provider error'];
        }
        try {
            if (!empty($provider['success'])) {
                growth_notify((int)$gift['sender_user_id'], 'gift', 'Gift পৌঁছে গেছে 🎁', 'অন্য জন আপনার gift নিয়েছে এবং অর্ডার (' . $order_no . ') চলছে/সম্পন্ন হয়েছে।', 'gifts.php');
            } else {
                growth_notify((int)$gift['sender_user_id'], 'gift', 'Gift নিয়েছে, কিন্তু ডেলিভারি হয়নি ⚠️', 'অন্য জন gift নিয়েছে, কিন্তু অর্ডার (' . $order_no . ') এখনো ডেলিভারি হয়নি। আমরা দেখছি — দরকার হলে Support-এ জানান।', 'gifts.php');
            }
        } catch (Throwable $e) {}
        return ['success' => true, 'order_id' => $order_id, 'order_no' => $order_no, 'provider_ok' => (bool)($provider['success'] ?? false), 'provider_message' => (string)($provider['message'] ?? '')];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('gift_claim failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Could not claim this gift. Please try again.'];
    }
}

// =====================================================================
// Shared: which account fields a product needs. Used by topup.php (what the
// customer SEES) and process-order.php / gift-claim.php (what the server
// REQUIRES) so the two can never disagree again.
// =====================================================================
if (!function_exists('topup_input_meta')) {
/**
 * Return product-specific account input metadata.
 * Priority: the product's own settings (editable in Admin > Products) win first.
 * If a product has never been configured, it falls back to its game's default
 * (Admin > Games), then finally to a name-based guess as a last resort so a
 * freshly-synced catalog is still usable before anyone touches the admin panel.
 */
function topup_input_meta(array $product, array $service): array {
    $schema = [];
    if (!empty($product['input_schema'])) {
        $decoded = json_decode((string)$product['input_schema'], true);
        if (is_array($decoded)) $schema = $decoded;
    }
    $flag = static function ($value, int $fallback = 0): int {
        if ($value === null || $value === '') return $fallback;
        if (is_bool($value)) return $value ? 1 : 0;
        return in_array(strtolower(trim((string)$value)), ['1', 'true', 'yes', 'required', 'on'], true) ? 1 : 0;
    };

    // Was this product ever explicitly configured (in admin, or via a synced
    // schema), or is it still sitting at the raw column defaults? Raw defaults
    // mean "not configured yet" and get one automatic name-based guess.
    $explicitly_configured = !empty($product['group_label']) || !empty($schema)
        || (int)($product['requires_server_id'] ?? 0) === 1
        || (int)($product['requires_char_name'] ?? 0) === 1
        || !empty($product['user_id_label']) && $product['user_id_label'] !== 'Player ID / UID';

    $meta = [
        'requires_user_id' => isset($schema['requires_user_id']) ? $flag($schema['requires_user_id'], 1) : (int)($product['requires_user_id'] ?? 1),
        'requires_server_id' => isset($schema['requires_server_id']) ? $flag($schema['requires_server_id'], 0) : (int)($product['requires_server_id'] ?? 0),
        'requires_char_name' => isset($schema['requires_char_name']) ? $flag($schema['requires_char_name'], 0) : (int)($product['requires_char_name'] ?? 0),
        'user_id_label' => (string)($product['user_id_label'] ?? $schema['user_id_label'] ?? 'Player ID / UID'),
        'user_id_placeholder' => (string)($product['user_id_placeholder'] ?? $schema['user_id_placeholder'] ?? 'Enter Player ID / UID'),
        'server_id_label' => (string)($product['server_id_label'] ?? $schema['server_id_label'] ?? 'Server / Zone ID'),
        'server_id_placeholder' => (string)($product['server_id_placeholder'] ?? $schema['server_id_placeholder'] ?? 'Select or enter Server / Zone ID'),
        'char_name_label' => (string)($product['char_name_label'] ?? $schema['char_name_label'] ?? 'Character Name'),
        'char_name_placeholder' => (string)($product['char_name_placeholder'] ?? $schema['char_name_placeholder'] ?? 'Enter Character Name'),
    ];

    if (!$explicitly_configured) {
        // Not configured anywhere yet — fall back to the game's own default toggles.
        if (isset($service['requires_user_id'])) $meta['requires_user_id'] = (int)$service['requires_user_id'];
        if (isset($service['requires_server_id'])) $meta['requires_server_id'] = (int)$service['requires_server_id'];
        if (isset($service['requires_char_name'])) $meta['requires_char_name'] = (int)$service['requires_char_name'];

        // Last-resort name guess, only used until the operator (or the next provider
        // sync) sets it explicitly — see Admin > Games and Admin > Products.
        $combined = strtolower(trim((string)($service['name'] ?? '') . ' ' . (string)($service['provider_game_code'] ?? '') . ' ' . (string)($product['name'] ?? '') . ' ' . (string)($product['provider_pack'] ?? '')));
        if (strpos($combined, 'telegram') !== false) {
            $meta['requires_user_id'] = 1; $meta['requires_server_id'] = 0; $meta['requires_char_name'] = 0;
            $meta['user_id_label'] = 'Telegram Username / ID';
            $meta['user_id_placeholder'] = '@username or numeric Telegram ID';
        } elseif (strpos($combined, 'freefire') !== false || strpos($combined, 'free fire') !== false) {
            $meta['requires_user_id'] = 1; $meta['requires_server_id'] = 0;
            $meta['user_id_label'] = 'Free Fire UID';
            $meta['user_id_placeholder'] = 'Enter Free Fire UID';
        } elseif (strpos($combined, 'mlbb') !== false || strpos($combined, 'mobile legends') !== false) {
            $meta['requires_user_id'] = 1; $meta['requires_server_id'] = 1;
            $meta['user_id_label'] = 'Mobile Legends User ID';
            $meta['user_id_placeholder'] = 'Enter Mobile Legends User ID';
            $meta['server_id_label'] = 'Mobile Legends Zone ID';
            $meta['server_id_placeholder'] = 'Select or enter Zone ID';
        } elseif (strpos($combined, 'pubg') !== false || strpos($combined, 'bgmi') !== false) {
            $meta['requires_user_id'] = 1;
            $meta['user_id_label'] = 'PUBG/BGMI Player ID';
            $meta['user_id_placeholder'] = 'Enter PUBG/BGMI Player ID';
        } elseif (preg_match('/\\b(voucher|gift\\s*card|redeem|recharge\\s*code|pin\\s*code|subscription|membership)\\b/i', $combined)) {
            $meta['requires_user_id'] = 0; $meta['requires_server_id'] = 0; $meta['requires_char_name'] = 0;
        }
    }
    return $meta;
}
}
