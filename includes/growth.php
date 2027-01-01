<?php
declare(strict_types=1);

// =====================================================================
// GROWTH FEATURES ENGINE — referral system, coupons, wishlist/price-drop
// alerts, achievement badges, spin-the-wheel, and in-app notifications.
//
// Self-migrating: growth_schema_ready() creates every table/column it
// needs the first time it runs (CREATE TABLE IF NOT EXISTS + guarded
// ALTER TABLE), so nothing needs to be run by hand in phpMyAdmin.
// =====================================================================

function growth_schema_ready(): void {
    static $ready = false;
    if ($ready) return;
    if (is_file(rtrim(sys_get_temp_dir(), '/\\') . '/sft_schema_ready_' . md5(dirname(__DIR__)) . '.flag')) return;
    $pdo = db();

    $pdo->exec("CREATE TABLE IF NOT EXISTS coupons (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(40) NOT NULL UNIQUE,
        type ENUM('deposit_bonus','order_discount') NOT NULL DEFAULT 'order_discount',
        value_type ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
        value DECIMAL(12,2) NOT NULL DEFAULT 0,
        min_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
        max_discount DECIMAL(12,2) NULL,
        max_uses INT NULL,
        per_user_limit INT NOT NULL DEFAULT 1,
        used_count INT NOT NULL DEFAULT 0,
        expires_at DATETIME NULL,
        status TINYINT NOT NULL DEFAULT 1,
        owner_user_id INT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS coupon_redemptions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        coupon_id INT NOT NULL,
        user_id INT NOT NULL,
        order_id INT NULL,
        deposit_id INT NULL,
        discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX(coupon_id), INDEX(user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS wishlist (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        product_id INT NOT NULL,
        target_price DECIMAL(12,2) NULL,
        notified_price DECIMAL(12,2) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_user_product (user_id, product_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS badges (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(40) NOT NULL UNIQUE,
        name VARCHAR(100) NOT NULL,
        description VARCHAR(255) NOT NULL DEFAULT '',
        icon VARCHAR(40) NOT NULL DEFAULT 'fa-medal',
        criteria_type VARCHAR(30) NOT NULL,
        criteria_value DECIMAL(12,2) NOT NULL DEFAULT 0,
        sort_order INT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS user_badges (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        badge_id INT NOT NULL,
        earned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_user_badge (user_id, badge_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // District War: one row per (week, podium rank) so a week can only ever be awarded once.
    $pdo->exec("CREATE TABLE IF NOT EXISTS district_awards (
        id INT AUTO_INCREMENT PRIMARY KEY,
        week_key CHAR(10) NOT NULL,
        rank_no TINYINT NOT NULL,
        district VARCHAR(40) NOT NULL,
        board VARCHAR(10) NOT NULL DEFAULT 'fair',
        score DECIMAL(14,2) NOT NULL DEFAULT 0,
        buyers INT NOT NULL DEFAULT 0,
        members INT NOT NULL DEFAULT 0,
        awarded_users INT NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_week_rank (week_key, rank_no)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS spin_rewards (
        id INT AUTO_INCREMENT PRIMARY KEY,
        label VARCHAR(100) NOT NULL,
        type ENUM('cashback','coupon','nothing') NOT NULL DEFAULT 'cashback',
        amount DECIMAL(12,2) NOT NULL DEFAULT 0,
        coupon_value_type ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
        weight INT NOT NULL DEFAULT 10,
        color VARCHAR(20) NOT NULL DEFAULT '#7c3aed',
        status TINYINT NOT NULL DEFAULT 1,
        sort_order INT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS spin_history (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        reward_id INT NULL,
        label VARCHAR(100) NOT NULL,
        amount DECIMAL(12,2) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX(user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS notifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        type VARCHAR(30) NOT NULL DEFAULT 'info',
        title VARCHAR(150) NOT NULL,
        message VARCHAR(500) NOT NULL DEFAULT '',
        link VARCHAR(255) NULL,
        is_read TINYINT NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX(user_id, is_read)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Admin-managed video tutorials (YouTube / Facebook / TikTok / any link),
    // shown on tutorial.php alongside the existing static how-to steps.
    $pdo->exec("CREATE TABLE IF NOT EXISTS tutorials (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(150) NOT NULL,
        description VARCHAR(300) NOT NULL DEFAULT '',
        video_url VARCHAR(500) NOT NULL,
        status TINYINT NOT NULL DEFAULT 1,
        sort_order INT NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Guarded ALTERs: each wrapped so an existing column never fatals the request.
    $alters = [
        "ALTER TABLE users ADD COLUMN referral_code VARCHAR(12) NULL",
        "ALTER TABLE users ADD COLUMN referred_by INT NULL",
        "ALTER TABLE users ADD COLUMN referral_bonus_awarded TINYINT NOT NULL DEFAULT 0",
        "ALTER TABLE users ADD COLUMN free_spins INT NOT NULL DEFAULT 0",
        "ALTER TABLE users ADD UNIQUE INDEX referral_code_unique (referral_code)",
        "ALTER TABLE orders ADD COLUMN coupon_code VARCHAR(40) NULL",
        "ALTER TABLE orders ADD COLUMN coupon_discount DECIMAL(12,2) NOT NULL DEFAULT 0",
        "ALTER TABLE orders ADD COLUMN growth_processed TINYINT NOT NULL DEFAULT 0",
        "ALTER TABLE deposits ADD COLUMN coupon_code VARCHAR(40) NULL",
        "ALTER TABLE deposits ADD COLUMN coupon_bonus DECIMAL(12,2) NOT NULL DEFAULT 0",
        // Home-page admin banner: each user can dismiss a banner once, for good.
        "ALTER TABLE notifications ADD COLUMN banner_dismissed TINYINT NOT NULL DEFAULT 0",
        "ALTER TABLE notifications ADD INDEX idx_notif_banner (user_id, banner_dismissed, type)",
        // Spin prizes are kept forever (coupon code + type) so they never "disappear".
        "ALTER TABLE spin_history ADD COLUMN coupon_code VARCHAR(40) NULL",
        "ALTER TABLE spin_history ADD COLUMN reward_type VARCHAR(20) NULL",
        // District War + repeatable district badges.
        "ALTER TABLE users ADD COLUMN district VARCHAR(40) NULL",
        "ALTER TABLE users ADD COLUMN district_changed_at DATETIME NULL",
        "ALTER TABLE users ADD INDEX idx_users_district (district)",
        "ALTER TABLE user_badges ADD COLUMN times_earned INT NOT NULL DEFAULT 1",
        "ALTER TABLE user_badges ADD COLUMN last_earned_at DATETIME NULL",
    ];
    foreach ($alters as $sql) {
        try { $pdo->exec($sql); } catch (Throwable $e) { /* column/index already exists — fine */ }
    }

    growth_seed_badges();
    growth_seed_spin_rewards();
    $ready = true;
}

// ==================== REFERRAL SYSTEM ====================

function growth_generate_code(int $length = 7): string {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no 0/O/1/I ambiguity
    $out = '';
    for ($i = 0; $i < $length; $i++) $out .= $chars[random_int(0, strlen($chars) - 1)];
    return $out;
}

function ensure_user_referral_code(int $user_id): string {
    $stmt = db()->prepare('SELECT referral_code FROM users WHERE id=?');
    $stmt->execute([$user_id]);
    $existing = (string)$stmt->fetchColumn();
    if ($existing !== '') return $existing;
    for ($attempt = 0; $attempt < 8; $attempt++) {
        $code = growth_generate_code();
        try {
            db()->prepare('UPDATE users SET referral_code=? WHERE id=?')->execute([$code, $user_id]);
            return $code;
        } catch (Throwable $e) { continue; } // collision — retry with a new code
    }
    return $existing;
}

function referral_link(string $code): string {
    return rtrim(SITE_URL, '/') . '/register.php?ref=' . urlencode($code);
}

// Called once near the top of config.php on every request. First-touch
// attribution: a code already stored in the cookie is never overwritten.
function capture_referral_cookie(): void {
    $ref = trim((string)($_GET['ref'] ?? ''));
    if ($ref === '' || !empty($_COOKIE['sft_ref'])) return;
    if (!preg_match('/^[A-Z0-9]{4,12}$/i', $ref)) return;
    setcookie('sft_ref', strtoupper($ref), [
        'expires' => time() + 60 * 60 * 24 * 30,
        'path' => '/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => false,
        'samesite' => 'Lax',
    ]);
}

// Called right after a brand-new user row is inserted (register.php,
// firebase-login.php). Links the new account to whoever referred them.
function attach_referral_on_signup(int $new_user_id): void {
    $code = strtoupper(trim((string)($_COOKIE['sft_ref'] ?? '')));
    if ($code === '') return;
    $stmt = db()->prepare('SELECT id FROM users WHERE referral_code=? LIMIT 1');
    $stmt->execute([$code]);
    $referrer_id = (int)$stmt->fetchColumn();
    if ($referrer_id <= 0 || $referrer_id === $new_user_id) return;
    db()->prepare('UPDATE users SET referred_by=? WHERE id=? AND referred_by IS NULL')->execute([$referrer_id, $new_user_id]);
    growth_notify($referrer_id, 'referral', 'New Referral! 🎉', 'A new user signed up using your link. The bonus is added once they complete their first top-up.', 'refer.php');
}

function referral_stats(int $user_id): array {
    $stmt = db()->prepare("SELECT COUNT(*) total, SUM(referral_bonus_awarded=1) converted FROM users WHERE referred_by=?");
    $stmt->execute([$user_id]);
    $row = $stmt->fetch() ?: ['total' => 0, 'converted' => 0];
    $stmt2 = db()->prepare("SELECT name, created_at, referral_bonus_awarded FROM users WHERE referred_by=? ORDER BY created_at DESC LIMIT 30");
    $stmt2->execute([$user_id]);
    return [
        'total' => (int)($row['total'] ?? 0),
        'converted' => (int)($row['converted'] ?? 0),
        'list' => $stmt2->fetchAll(),
    ];
}

// ==================== COUPONS ====================

function normalize_coupon_code(string $code): string {
    return strtoupper(trim($code));
}

function get_coupon(string $code): ?array {
    $code = normalize_coupon_code($code);
    if ($code === '') return null;
    $stmt = db()->prepare('SELECT * FROM coupons WHERE code=? LIMIT 1');
    $stmt->execute([$code]);
    return $stmt->fetch() ?: null;
}

// $context: 'order' (order_discount coupons) or 'deposit' (deposit_bonus coupons)
function validate_coupon(string $code, string $context, int $user_id, float $base_amount): array {
    $coupon = get_coupon($code);
    if (!$coupon) return ['valid' => false, 'message' => 'This coupon code is not valid.'];
    if ((int)$coupon['status'] !== 1) return ['valid' => false, 'message' => 'This coupon is not active right now.'];
    if (!empty($coupon['expires_at']) && strtotime((string)$coupon['expires_at']) < time()) {
        return ['valid' => false, 'message' => 'This coupon has expired.'];
    }
    $expected_type = $context === 'deposit' ? 'deposit_bonus' : 'order_discount';
    if ($coupon['type'] !== $expected_type) {
        return ['valid' => false, 'message' => $context === 'deposit' ? 'This coupon is for orders, not for deposits.' : 'This coupon is for deposits, not for orders.'];
    }
    if ($coupon['owner_user_id'] !== null && (int)$coupon['owner_user_id'] !== $user_id) {
        return ['valid' => false, 'message' => 'This coupon does not apply to your account.'];
    }
    if ($coupon['max_uses'] !== null && (int)$coupon['used_count'] >= (int)$coupon['max_uses']) {
        return ['valid' => false, 'message' => 'This coupon has reached its usage limit.'];
    }
    if ((float)$coupon['min_amount'] > $base_amount) {
        return ['valid' => false, 'message' => 'Minimum ' . money((float)$coupon['min_amount']) . ' is required for this coupon.'];
    }
    $stmt = db()->prepare('SELECT COUNT(*) FROM coupon_redemptions WHERE coupon_id=? AND user_id=?');
    $stmt->execute([$coupon['id'], $user_id]);
    if ((int)$stmt->fetchColumn() >= (int)$coupon['per_user_limit']) {
        return ['valid' => false, 'message' => 'You have already used this coupon.'];
    }
    // One-time-use guard: a coupon that is already attached to an unpaid payment
    // (gateway order / deposit started in the last 15 minutes) cannot be attached to a
    // second one. Without this, two pending payments could both claim the same coupon.
    try {
        if ($context === 'deposit') {
            $hold = db()->prepare("SELECT COUNT(*) FROM deposits WHERE user_id=? AND coupon_code=? AND status='awaiting_payment' AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)");
        } else {
            $hold = db()->prepare("SELECT COUNT(*) FROM orders WHERE user_id=? AND coupon_code=? AND payment_status='unpaid' AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)");
        }
        $hold->execute([$user_id, $coupon['code']]);
        if ((int)$hold->fetchColumn() >= (int)$coupon['per_user_limit']) {
            return ['valid' => false, 'message' => 'This coupon is already attached to a payment in progress. Finish that payment, or try again in 15 minutes.'];
        }
    } catch (Throwable $e) { /* never block checkout over the guard itself */ }

    $discount = $coupon['value_type'] === 'percent'
        ? round($base_amount * (float)$coupon['value'] / 100, 2)
        : (float)$coupon['value'];
    if (!empty($coupon['max_discount'])) $discount = min($discount, (float)$coupon['max_discount']);
    if ($context !== 'deposit') $discount = min($discount, max(0, $base_amount - 1));
    $discount = max(0, round($discount, 2));

    return ['valid' => true, 'message' => 'Coupon applied!', 'coupon' => $coupon, 'discount' => $discount];
}

// Atomic, one-time redemption. Locks the coupon row and re-checks the limits at the
// moment of use, so even two simultaneous requests can never use a coupon twice.
// Returns false (and records nothing) when the coupon is already used up.
function redeem_coupon(array $coupon, int $user_id, ?int $order_id, ?int $deposit_id, float $discount): bool {
    $pdo = db();
    $own_tx = !$pdo->inTransaction();
    if ($own_tx) $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare('SELECT id, max_uses, used_count, per_user_limit FROM coupons WHERE id=? FOR UPDATE');
        $lock->execute([$coupon['id']]);
        $row = $lock->fetch();
        if (!$row) { if ($own_tx) $pdo->rollBack(); return false; }
        if ($row['max_uses'] !== null && (int)$row['used_count'] >= (int)$row['max_uses']) { if ($own_tx) $pdo->rollBack(); return false; }
        $cnt = $pdo->prepare('SELECT COUNT(*) FROM coupon_redemptions WHERE coupon_id=? AND user_id=?');
        $cnt->execute([$coupon['id'], $user_id]);
        if ((int)$cnt->fetchColumn() >= (int)$row['per_user_limit']) { if ($own_tx) $pdo->rollBack(); return false; }
        $pdo->prepare('INSERT INTO coupon_redemptions (coupon_id,user_id,order_id,deposit_id,discount_amount) VALUES (?,?,?,?,?)')
            ->execute([$coupon['id'], $user_id, $order_id, $deposit_id, $discount]);
        $pdo->prepare('UPDATE coupons SET used_count = used_count + 1 WHERE id=?')->execute([$coupon['id']]);
        if ($own_tx) $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($own_tx && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

// The user's own coupons (spin prizes / coupons issued to them) with a live status,
// plus coupons they have already used. Used by the "My Coupons" history on spin.php.
function growth_user_coupons(int $user_id): array {
    $stmt = db()->prepare("SELECT c.*, (SELECT COUNT(*) FROM coupon_redemptions r WHERE r.coupon_id=c.id AND r.user_id=?) AS my_uses
        FROM coupons c WHERE c.owner_user_id=? ORDER BY c.id DESC LIMIT 50");
    $stmt->execute([$user_id, $user_id]);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$c) {
        $used = (int)$c['my_uses'] >= max(1, (int)$c['per_user_limit']) || ($c['max_uses'] !== null && (int)$c['used_count'] >= (int)$c['max_uses']);
        $expired = !empty($c['expires_at']) && strtotime((string)$c['expires_at']) < time();
        $c['state'] = $used ? 'used' : ($expired ? 'expired' : ((int)$c['status'] === 1 ? 'active' : 'inactive'));
    }
    unset($c);
    return $rows;
}

// Called once an order is actually paid for (wallet: immediately at
// creation; gateway: once the payment webhook confirms it) so a coupon is
// never marked "used" for an order that was never paid.
function growth_redeem_order_coupon_if_any(int $order_id): void {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT id, user_id, coupon_code, coupon_discount, payment_status FROM orders WHERE id=? FOR UPDATE');
        $stmt->execute([$order_id]);
        $order = $stmt->fetch();
        if (!$order || ($order['payment_status'] ?? '') !== 'paid' || empty($order['coupon_code']) || (float)$order['coupon_discount'] <= 0) {
            $pdo->commit(); return;
        }
        if (!claim_sft_action($pdo, 'order_coupon', $order_id)) {
            $pdo->commit(); return;
        }
        $coupon = get_coupon((string)$order['coupon_code']);
        if (!$coupon) { $pdo->rollBack(); return; }
        if (!redeem_coupon($coupon, (int)$order['user_id'], $order_id, null, (float)$order['coupon_discount'])) {
            error_log('coupon ' . $coupon['code'] . ' was already used up when order ' . $order_id . ' was paid');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
    }
}

// Deposit coupons are validated+locked in at add-money.php time and stored
// on the deposit row; this actually credits the bonus once payment clears.
function growth_apply_deposit_bonus(int $deposit_id): void {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM deposits WHERE id=? FOR UPDATE');
        $stmt->execute([$deposit_id]);
        $deposit = $stmt->fetch();
        if (!$deposit || ($deposit['status'] ?? '') !== 'paid' || (float)($deposit['coupon_bonus'] ?? 0) <= 0 || empty($deposit['coupon_code'])) {
            $pdo->commit(); return;
        }
        if (!claim_sft_action($pdo, 'deposit_bonus', $deposit_id)) {
            $pdo->commit(); return;
        }
        $bonus = round((float)$deposit['coupon_bonus'], 2);
        if ($bonus <= 0) { $pdo->rollBack(); return; }
        $coupon = get_coupon((string)$deposit['coupon_code']);
        // Use the coupon FIRST: if it is already used up, no bonus is paid.
        if ($coupon && !redeem_coupon($coupon, (int)$deposit['user_id'], null, $deposit_id, $bonus)) { $pdo->rollBack(); return; }
        if (!wallet_ledger($pdo, (int)$deposit['user_id'], null, $bonus, 'coupon_bonus', 'Coupon bonus: ' . $deposit['coupon_code'], (string)$deposit['reference'], 'deposit:' . $deposit_id . ':bonus')) { $pdo->rollBack(); return; }
        $pdo->commit();
        growth_notify((int)$deposit['user_id'], 'coupon', 'Coupon bonus added!', money($bonus) . ' bonus has been added to your wallet.', 'history.php');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
    }
}

// ==================== WISHLIST ====================

function wishlist_add(int $user_id, int $product_id): bool {
    $stmt = db()->prepare('SELECT price FROM products WHERE id=?');
    $stmt->execute([$product_id]);
    $price = $stmt->fetchColumn();
    if ($price === false) return false;
    try {
        db()->prepare('INSERT INTO wishlist (user_id, product_id, notified_price) VALUES (?,?,?) ON DUPLICATE KEY UPDATE id=id')
            ->execute([$user_id, $product_id, (float)$price]);
        return true;
    } catch (Throwable $e) { return false; }
}

function wishlist_remove(int $user_id, int $product_id): void {
    db()->prepare('DELETE FROM wishlist WHERE user_id=? AND product_id=?')->execute([$user_id, $product_id]);
}

function wishlist_ids(int $user_id): array {
    $stmt = db()->prepare('SELECT product_id FROM wishlist WHERE user_id=?');
    $stmt->execute([$user_id]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function wishlist_list(int $user_id): array {
    $stmt = db()->prepare("SELECT w.*, p.name, p.price, p.image, p.status AS product_status, p.provider_pack, s.name AS service_name, s.id AS service_id, s.provider_game_code, s.provider_image
        FROM wishlist w JOIN products p ON p.id=w.product_id JOIN services s ON s.id=p.service_id
        WHERE w.user_id=? ORDER BY w.created_at DESC");
    $stmt->execute([$user_id]);
    return $stmt->fetchAll();
}

// Throttled site-wide scan: runs at most once every 5 minutes (tracked in
// the settings table) so it's safe to call from a normal page load with
// no cron job required. Notifies every wishlisted user whose product's
// price has dropped below the price last seen when they wishlisted it.
function wishlist_scan_price_drops(): void {
    $last = (int)get_setting('last_wishlist_scan', '0');
    if (time() - $last < 300) return;
    db()->prepare("INSERT INTO settings (setting_key, value) VALUES ('last_wishlist_scan', ?) ON DUPLICATE KEY UPDATE value=VALUES(value)")
        ->execute([(string)time()]);

    $stmt = db()->query("SELECT w.id, w.user_id, w.product_id, w.notified_price, w.target_price, p.price, p.name, p.status
        FROM wishlist w JOIN products p ON p.id=w.product_id
        WHERE p.status=1 AND p.price < w.notified_price");
    foreach ($stmt->fetchAll() as $row) {
        if ($row['target_price'] !== null && (float)$row['price'] > (float)$row['target_price']) continue;
        db()->prepare('UPDATE wishlist SET notified_price=? WHERE id=?')->execute([$row['price'], $row['id']]);
        growth_notify((int)$row['user_id'], 'wishlist', 'Price Drop! 📉', $row['name'] . ' price is now ' . money((float)$row['price']) . ' — check it in your wishlist.', 'wishlist.php');
    }
}

// ==================== BADGES ====================

function growth_badge_defs(): array {
    return [
        ['code' => 'first_order',  'name' => 'First Order',    'description' => 'Completed first top-up',              'icon' => 'fa-bolt',          'criteria_type' => 'order_count',    'criteria_value' => 1,     'sort_order' => 1],
        ['code' => 'orders_10',    'name' => 'Regular Buyer',  'description' => 'Completed 10 orders',              'icon' => 'fa-star',          'criteria_type' => 'order_count',    'criteria_value' => 10,    'sort_order' => 2],
        ['code' => 'orders_50',    'name' => 'Power Buyer',    'description' => 'Completed 50 orders',              'icon' => 'fa-crown',         'criteria_type' => 'order_count',    'criteria_value' => 50,    'sort_order' => 3],
        ['code' => 'big_spender',  'name' => 'Big Spender',    'description' => 'Spent ৳5,000+',                     'icon' => 'fa-gem',           'criteria_type' => 'spent_amount',   'criteria_value' => 5000,  'sort_order' => 4],
        ['code' => 'top_spender',  'name' => 'VIP Spender',    'description' => 'Spent ৳20,000+',                    'icon' => 'fa-award',         'criteria_type' => 'spent_amount',   'criteria_value' => 20000, 'sort_order' => 5],
        ['code' => 'reviewer',     'name' => 'Trusted Reviewer', 'description' => 'Left 5 product reviews',          'icon' => 'fa-comment-dots',  'criteria_type' => 'review_count',   'criteria_value' => 5,     'sort_order' => 6],
        ['code' => 'referrer',     'name' => 'Community Builder', 'description' => 'Successfully referred a friend',   'icon' => 'fa-user-plus',     'criteria_type' => 'referral_count', 'criteria_value' => 1,     'sort_order' => 7],
        // Awarded by the weekly District War (never by check_and_award_badges). No bonus — badge only.
        ['code' => 'district_gold',   'name' => 'District Champion',  'description' => 'Your district finished #1 in a weekly District War',  'icon' => 'fa-trophy', 'criteria_type' => 'district_rank', 'criteria_value' => 1, 'sort_order' => 20],
        ['code' => 'district_silver', 'name' => 'District Runner-up', 'description' => 'Your district finished #2 in a weekly District War',  'icon' => 'fa-medal',  'criteria_type' => 'district_rank', 'criteria_value' => 2, 'sort_order' => 21],
        ['code' => 'district_bronze', 'name' => 'District Podium',    'description' => 'Your district finished #3 in a weekly District War',  'icon' => 'fa-award',  'criteria_type' => 'district_rank', 'criteria_value' => 3, 'sort_order' => 22],
    ];
}

function growth_seed_badges(): void {
    $stmt = db()->prepare('INSERT IGNORE INTO badges (code,name,description,icon,criteria_type,criteria_value,sort_order) VALUES (?,?,?,?,?,?,?)');
    foreach (growth_badge_defs() as $b) {
        $stmt->execute([$b['code'], $b['name'], $b['description'], $b['icon'], $b['criteria_type'], $b['criteria_value'], $b['sort_order']]);
    }
}

// Current progress values for every auto-awarded badge type.
function badge_progress_values(int $user_id): array {
    $totals = get_completed_order_totals($user_id);
    $stmt = db()->prepare("SELECT COUNT(*) FROM reviews WHERE user_id=?");
    $stmt->execute([$user_id]);
    $review_count = (int)$stmt->fetchColumn();
    $stmt = db()->prepare("SELECT COUNT(*) FROM users WHERE referred_by=? AND referral_bonus_awarded=1");
    $stmt->execute([$user_id]);
    $referral_count = (int)$stmt->fetchColumn();
    return [
        'order_count' => $totals['orders'],
        'spent_amount' => $totals['spent'],
        'review_count' => $review_count,
        'referral_count' => $referral_count,
    ];
}

function check_and_award_badges(int $user_id): void {
    $values = badge_progress_values($user_id);

    $badges = db()->query('SELECT * FROM badges')->fetchAll();
    foreach ($badges as $badge) {
        // Only badges with a measurable counter are auto-awarded here. Special
        // ones (district_rank, ...) are handed out by their own feature.
        if (!array_key_exists($badge['criteria_type'], $values)) continue;
        $have = $values[$badge['criteria_type']];
        if ((float)$badge['criteria_value'] <= 0 || (float)$have < (float)$badge['criteria_value']) continue;
        try {
            $ins = db()->prepare('INSERT IGNORE INTO user_badges (user_id, badge_id) VALUES (?,?)');
            $ins->execute([$user_id, $badge['id']]);
            if ($ins->rowCount() > 0) {
                growth_notify($user_id, 'badge', 'New Badge Earned! 🏅', 'You earned the "' . $badge['name'] . '" badge.', 'badges.php');
            }
        } catch (Throwable $e) { /* ignore */ }
    }
}

function user_badges(int $user_id): array {
    $stmt = db()->prepare('SELECT b.*, ub.earned_at, ub.times_earned FROM user_badges ub JOIN badges b ON b.id=ub.badge_id WHERE ub.user_id=? ORDER BY ub.earned_at DESC');
    $stmt->execute([$user_id]);
    return $stmt->fetchAll();
}

// Every badge with earned flag, how many times it was earned, and progress
// toward it (have / target / percent) so locked badges can show a bar.
function all_badges_with_status(int $user_id): array {
    $mine = [];
    foreach (user_badges($user_id) as $ub) $mine[$ub['code']] = $ub;
    $values = badge_progress_values($user_id);
    $rows = db()->query('SELECT * FROM badges ORDER BY sort_order ASC')->fetchAll();
    foreach ($rows as &$row) {
        $row['earned'] = isset($mine[$row['code']]);
        $row['earned_at'] = $mine[$row['code']]['earned_at'] ?? null;
        $row['times'] = (int)($mine[$row['code']]['times_earned'] ?? 0);
        $row['special'] = !array_key_exists($row['criteria_type'], $values);
        $target = (float)$row['criteria_value'];
        $have = $row['special'] ? 0.0 : (float)$values[$row['criteria_type']];
        $row['have'] = $have;
        $row['target'] = $target;
        $row['pct'] = $row['earned'] ? 100 : ($row['special'] || $target <= 0 ? 0 : (int)max(0, min(99, floor($have / $target * 100))));
    }
    unset($row);
    return $rows;
}

// ==================== SPIN THE WHEEL ====================

function growth_seed_spin_rewards(): void {
    $count = (int)db()->query('SELECT COUNT(*) FROM spin_rewards')->fetchColumn();
    if ($count > 0) return;
    $defaults = [
        ['label' => '৳5 Cashback',  'type' => 'cashback', 'amount' => 5,  'weight' => 30, 'color' => '#10b981', 'sort_order' => 1],
        ['label' => '৳10 Cashback', 'type' => 'cashback', 'amount' => 10, 'weight' => 22, 'color' => '#059669', 'sort_order' => 2],
        ['label' => 'Try Again', 'type' => 'nothing', 'amount' => 0,  'weight' => 22, 'color' => '#94a3b8', 'sort_order' => 3],
        ['label' => '৳20 Cashback', 'type' => 'cashback', 'amount' => 20, 'weight' => 12, 'color' => '#7c3aed', 'sort_order' => 4],
        ['label' => '5% Discount Coupon',   'type' => 'coupon',   'amount' => 5,  'weight' => 10, 'color' => '#f59e0b', 'sort_order' => 5],
        ['label' => '৳50 Jackpot',   'type' => 'cashback', 'amount' => 50, 'weight' => 4,  'color' => '#dc2626', 'sort_order' => 6],
    ];
    $stmt = db()->prepare('INSERT INTO spin_rewards (label,type,amount,weight,color,sort_order) VALUES (?,?,?,?,?,?)');
    foreach ($defaults as $r) $stmt->execute([$r['label'], $r['type'], $r['amount'], $r['weight'], $r['color'], $r['sort_order']]);
}

function get_active_spin_rewards(): array {
    return db()->query('SELECT * FROM spin_rewards WHERE status=1 ORDER BY sort_order ASC')->fetchAll();
}

function pick_weighted_reward(array $rewards): ?array {
    $total = 0;
    foreach ($rewards as $r) $total += max(0, (int)$r['weight']);
    if ($total <= 0) return null;
    $roll = random_int(1, $total);
    $running = 0;
    foreach ($rewards as $r) {
        $running += max(0, (int)$r['weight']);
        if ($roll <= $running) return $r;
    }
    return $rewards[array_key_last($rewards)] ?? null;
}

function user_free_spins(int $user_id): int {
    $stmt = db()->prepare('SELECT free_spins FROM users WHERE id=?');
    $stmt->execute([$user_id]);
    return max(0, (int)$stmt->fetchColumn());
}

function redeem_spin(int $user_id): array {
    if ((string)get_setting('spin_enabled', '1') === '0') {
        return ['success'=>false,'message'=>'Spin is turned off right now. স্পিন এখন বন্ধ আছে।'];
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT free_spins FROM users WHERE id=? FOR UPDATE');
        $stmt->execute([$user_id]);
        if ((int)$stmt->fetchColumn() <= 0) { $pdo->commit(); return ['success'=>false,'message'=>'You have no free spins. Complete an order to earn a spin.']; }
        $rewards = get_active_spin_rewards();
        $reward = pick_weighted_reward($rewards);
        // Nothing to win (no active segments / all weights 0): do NOT burn the user's spin.
        if (!$reward) { $pdo->commit(); return ['success'=>false,'message'=>'Spin is not available right now. Please try again later.']; }
        $upd=$pdo->prepare('UPDATE users SET free_spins=free_spins-1 WHERE id=? AND free_spins>0');
        $upd->execute([$user_id]);
        if ($upd->rowCount()!==1) throw new RuntimeException('Spin was already consumed');
        $cashback=$reward['type']==='cashback'?round((float)$reward['amount'],2):0.0;
        $pdo->prepare('INSERT INTO spin_history (user_id,reward_id,label,amount) VALUES (?,?,?,?)')->execute([$user_id,$reward['id'],$reward['label'],$cashback]);
        $spin_id=(int)$pdo->lastInsertId();
        $coupon_code=null;
        try{$pdo->prepare('UPDATE spin_history SET reward_type=? WHERE id=?')->execute([(string)$reward['type'],$spin_id]);}catch(Throwable $e){}
        if($cashback>0){
            if(!wallet_ledger($pdo,$user_id,null,$cashback,'spin_reward','Spin the Wheel reward: '.$reward['label'],'SPIN'.$spin_id,'spin:'.$spin_id.':reward')) throw new RuntimeException('Spin reward already applied');
        } elseif($reward['type']==='coupon' && (float)$reward['amount']>0){
            $coupon_code='SPIN'.growth_generate_code(6);
            $pdo->prepare("INSERT INTO coupons (code,type,value_type,value,min_amount,per_user_limit,max_uses,owner_user_id,expires_at,status) VALUES (?, 'order_discount', ?, ?, 0, 1, 1, ?, DATE_ADD(NOW(), INTERVAL 7 DAY), 1)")->execute([$coupon_code,$reward['coupon_value_type'],$reward['amount'],$user_id]);
            try{$pdo->prepare('UPDATE spin_history SET coupon_code=? WHERE id=?')->execute([$coupon_code,$spin_id]);}catch(Throwable $e){}
        }
        $pdo->commit();
        $message=$reward['type']==='cashback'?('Congratulations! You won '.$reward['label'].'. It was added to your wallet.'):($reward['type']==='coupon'?('Congratulations! You won a '.$reward['label'].' coupon: '.$coupon_code):'No luck this time — try again on your next order!');
        growth_notify($user_id,'spin','Spin Result 🎡',$message,'spin.php');
        return ['success'=>true,'reward'=>$reward,'coupon_code'=>$coupon_code,'message'=>$message,'free_spins'=>user_free_spins($user_id)];
    } catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        error_log('redeem_spin failed: '.$e->getMessage());
        return ['success'=>false,'message'=>'Could not complete the spin. Please try again.'];
    }
}

// ==================== NOTIFICATIONS ====================

function growth_notify(int $user_id, string $type, string $title, string $message, ?string $link = null): void {
    try {
        db()->prepare('INSERT INTO notifications (user_id, type, title, message, link) VALUES (?,?,?,?,?)')
            ->execute([$user_id, $type, $title, $message, $link]);
        // Wake the user's phone/browser even when the site is closed.
        if (function_exists('push_defer')) { push_defer(function () use ($user_id) { push_notify_user($user_id); }); }
    } catch (Throwable $e) { /* never block the caller over a notification */ }
}

// Send one notification to EVERY user (new coupon, important notice, ...).
// One INSERT ... SELECT so it stays fast even with thousands of users.
function growth_broadcast(string $type, string $title, string $message, ?string $link = null): int {
    try {
        $st = db()->prepare('INSERT INTO notifications (user_id, type, title, message, link) SELECT id, ?, ?, ?, ? FROM users');
        $st->execute([$type, mb_substr($title, 0, 150), mb_substr($message, 0, 500), $link]);
        $n = (int)$st->rowCount();
        if ($n > 0 && function_exists('push_defer')) { push_defer(function () { push_notify_all(); }); }
        return $n;
    } catch (Throwable $e) { return 0; }
}

// ==================== HOME-PAGE ADMIN BANNERS ====================
// What the admin sends (notice / new coupon / bonus) is shown at the top of the
// user's Home page with a close (X) button. Closing is stored per user, so it never
// comes back; the item stays in the bell list and history.
function growth_home_banners(int $user_id, int $limit = 3): array {
    try {
        $stmt = db()->prepare("SELECT id, type, title, message, link, created_at FROM notifications
            WHERE user_id=? AND banner_dismissed=0 AND type IN ('notice','coupon','bonus')
              AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            ORDER BY id DESC LIMIT " . (int)$limit);
        $stmt->execute([$user_id]);
        return $stmt->fetchAll();
    } catch (Throwable $e) { return []; }
}

function growth_banner_dismiss(int $user_id, int $notification_id): void {
    db()->prepare('UPDATE notifications SET banner_dismissed=1 WHERE id=? AND user_id=?')->execute([$notification_id, $user_id]);
}

function growth_notif_unread_count(int $user_id): int {
    $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0');
    $stmt->execute([$user_id]);
    return (int)$stmt->fetchColumn();
}

function growth_notif_list(int $user_id, int $limit = 30): array {
    $stmt = db()->prepare('SELECT * FROM notifications WHERE user_id=? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) ORDER BY created_at DESC LIMIT ' . (int)$limit);
    $stmt->execute([$user_id]);
    return $stmt->fetchAll();
}

function growth_notif_mark_all_read(int $user_id): void {
    db()->prepare('UPDATE notifications SET is_read=1 WHERE user_id=? AND is_read=0')->execute([$user_id]);
}

function growth_time_ago(string $datetime): string {
    $diff = time() - strtotime($datetime);
    if ($diff < 60) return 'Just now';
    if ($diff < 3600) return floor($diff / 60) . ' min ago';
    if ($diff < 86400) return floor($diff / 3600) . ' hr ago';
    if ($diff < 2592000) return floor($diff / 86400) . ' d ago';
    return date('d M Y', strtotime($datetime));
}

// ==================== ORDER-COMPLETION HOOK ====================
// The single choke point for every "an order just became completed" side
// effect: free spin, referral bonus, badge checks, buyer notification.
// Guarded by orders.growth_processed so it is safe to call more than once
// for the same order (webhook retries, manual admin status changes, etc).
function growth_on_order_completed(int $order_id): void {
    $pdo = db();
    $order = null;
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT * FROM orders WHERE id=? FOR UPDATE');
        $stmt->execute([$order_id]);
        $order = $stmt->fetch();
        if (!$order || (int)($order['growth_processed'] ?? 0) === 1) {
            $pdo->commit();
            return;
        }
        $pdo->prepare('UPDATE orders SET growth_processed=1 WHERE id=?')->execute([$order_id]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return;
    }
    if (!$order) return;

    $user_id = (int)$order['user_id'];

    // 1 free spin per completed order.
    if ((string)get_setting('spin_enabled', '1') !== '0') {
        db()->prepare('UPDATE users SET free_spins = free_spins + 1 WHERE id=?')->execute([$user_id]);
        growth_notify($user_id, 'spin', 'Free Spin Earned! 🎡', 'You earned 1 free spin for completing an order.', 'spin.php');
    }

    // Referral bonus — only on the buyer's first-ever completed order.
    $totals = get_completed_order_totals($user_id);
    if ($totals['orders'] === 1) {
        $u = db()->prepare('SELECT referred_by, referral_bonus_awarded FROM users WHERE id=?');
        $u->execute([$user_id]);
        $urow = $u->fetch();
        if ($urow && !empty($urow['referred_by']) && (int)$urow['referral_bonus_awarded'] === 0) {
            $min_order = (float)get_setting('referral_min_order', '20');
            if ((float)$order['amount'] >= $min_order) {
                $referrer_id = (int)$urow['referred_by'];
                $order_amount = (float)$order['amount'];

                $referrer_mode = (string)get_setting('referral_bonus_referrer_mode', 'fixed');
                $referrer_bonus = $referrer_mode === 'percent'
                    ? round($order_amount * ((float)get_setting('referral_bonus_referrer_percent', '5') / 100), 2)
                    : (float)get_setting('referral_bonus_referrer', '20');

                $referred_mode = (string)get_setting('referral_bonus_referred_mode', 'fixed');
                $referred_bonus = $referred_mode === 'percent'
                    ? round($order_amount * ((float)get_setting('referral_bonus_referred_percent', '5') / 100), 2)
                    : (float)get_setting('referral_bonus_referred', '20');
                $pdo2 = db();
                try {
                    $pdo2->beginTransaction();
                    if ($referrer_bonus > 0) wallet_ledger($pdo2, $referrer_id, null, $referrer_bonus, 'referral_bonus', 'Referral reward: your friend completed their first top-up', null, 'referral:' . $order_id . ':referrer');
                    if ($referred_bonus > 0) wallet_ledger($pdo2, $user_id, null, $referred_bonus, 'referral_bonus', 'Referral reward: your first top-up bonus', null, 'referral:' . $order_id . ':referred');
                    $pdo2->prepare('UPDATE users SET referral_bonus_awarded=1 WHERE id=?')->execute([$user_id]);
                    $pdo2->commit();
                    growth_notify($referrer_id, 'referral', 'Referral Bonus! 🎉', 'Your referred friend completed their first top-up. You received ৳' . number_format($referrer_bonus, 2) . '.', 'refer.php');
                    growth_notify($user_id, 'referral', 'Welcome Bonus! 🎉', 'You received ৳' . number_format($referred_bonus, 2) . ' for completing your first top-up via a referral link.', 'history.php');
                } catch (Throwable $e) {
                    if ($pdo2->inTransaction()) $pdo2->rollBack();
                }
            }
        }
    }

    check_and_award_badges($user_id);
    growth_notify($user_id, 'order', 'Order Completed ✅', 'Order #' . $order['order_no'] . ' has been completed successfully.', 'history.php');
}

require_once __DIR__ . '/district.php';
