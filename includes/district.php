<?php
declare(strict_types=1);

// =====================================================================
// DISTRICT WAR — every user picks a district; each week (Mon–Sun, Dhaka
// time) the districts compete on completed top-up spend.
//
//   • "Total"  board: all spend of the district.
//   • "Fair"   board: spend per member, so small districts can win too.
//
// The podium (top 3 of the badge board) earns a BADGE ONLY — no bonus.
// Everything is self-migrating (see growth_schema_ready()).
// =====================================================================

const DISTRICT_CHANGE_DAYS   = 30;  // a user can change district once per N days
const DISTRICT_MIN_MEMBERS   = 3;   // a district needs this many members to rank on the Fair board
const DISTRICT_MIN_BUYERS    = 2;   // ...and this many different buyers that week

// 64 districts grouped by division.
function district_catalog(): array {
    return [
        'Dhaka'      => ['Dhaka','Gazipur','Narayanganj','Narsingdi','Manikganj','Munshiganj','Tangail','Kishoreganj','Faridpur','Gopalganj','Madaripur','Rajbari','Shariatpur'],
        'Chattogram' => ['Chattogram','Cox\'s Bazar','Cumilla','Feni','Noakhali','Lakshmipur','Chandpur','Brahmanbaria','Rangamati','Khagrachhari','Bandarban'],
        'Rajshahi'   => ['Rajshahi','Bogura','Joypurhat','Naogaon','Natore','Chapainawabganj','Pabna','Sirajganj'],
        'Khulna'     => ['Khulna','Bagerhat','Chuadanga','Jashore','Jhenaidah','Kushtia','Magura','Meherpur','Narail','Satkhira'],
        'Barishal'   => ['Barishal','Barguna','Bhola','Jhalokathi','Patuakhali','Pirojpur'],
        'Sylhet'     => ['Sylhet','Habiganj','Moulvibazar','Sunamganj'],
        'Rangpur'    => ['Rangpur','Dinajpur','Gaibandha','Kurigram','Lalmonirhat','Nilphamari','Panchagarh','Thakurgaon'],
        'Mymensingh' => ['Mymensingh','Jamalpur','Netrokona','Sherpur'],
    ];
}

function district_all(): array {
    $out = [];
    foreach (district_catalog() as $list) foreach ($list as $d) $out[] = $d;
    return $out;
}

function district_division(string $district): string {
    foreach (district_catalog() as $div => $list) if (in_array($district, $list, true)) return $div;
    return '';
}

function district_valid(string $d): bool { return in_array($d, district_all(), true); }

// ---- weeks (Monday 00:00 → next Monday 00:00, Asia/Dhaka) ----
function district_week_start(?int $ts = null): DateTimeImmutable {
    $dt = (new DateTimeImmutable('@' . ($ts ?? time())))->setTimezone(new DateTimeZone('Asia/Dhaka'));
    return $dt->modify('monday this week')->setTime(0, 0, 0);
}
function district_week_end(DateTimeImmutable $start): DateTimeImmutable { return $start->modify('+7 days'); }

function district_badge_board(): string {
    return get_setting('district_badge_board', 'fair') === 'total' ? 'total' : 'fair';
}

// SQL fragment: a completed+paid order that counts for the user's CURRENT
// district only if it was completed after the user joined that district.
function district_scores(DateTimeImmutable $start, DateTimeImmutable $end): array {
    $s = $start->format('Y-m-d H:i:s');
    $e = $end->format('Y-m-d H:i:s');
    $pdo = db();

    $stmt = $pdo->prepare("SELECT u.district, COUNT(DISTINCT u.id) AS buyers, COALESCE(SUM(o.amount),0) AS spent, COUNT(o.id) AS orders
        FROM orders o JOIN users u ON u.id = o.user_id
        WHERE u.district IS NOT NULL AND u.district <> ''
          AND o.status='completed' AND o.fulfillment_status='completed' AND o.payment_status='paid'
          AND COALESCE(o.completed_at, o.updated_at) >= ? AND COALESCE(o.completed_at, o.updated_at) < ?
          AND COALESCE(o.completed_at, o.updated_at) >= u.district_changed_at
        GROUP BY u.district");
    $stmt->execute([$s, $e]);
    $spend = [];
    foreach ($stmt->fetchAll() as $r) $spend[$r['district']] = $r;

    $m = $pdo->prepare("SELECT district, COUNT(*) AS members FROM users WHERE district IS NOT NULL AND district <> '' AND district_changed_at < ? GROUP BY district");
    $m->execute([$e]);
    $members = [];
    foreach ($m->fetchAll() as $r) $members[$r['district']] = (int)$r['members'];

    $rows = [];
    foreach (array_unique(array_merge(array_keys($members), array_keys($spend))) as $d) {
        $mem = max(1, $members[$d] ?? 0);
        $sp = (float)($spend[$d]['spent'] ?? 0);
        $by = (int)($spend[$d]['buyers'] ?? 0);
        $rows[] = [
            'district' => $d, 'division' => district_division((string)$d),
            'spent' => $sp, 'buyers' => $by, 'orders' => (int)($spend[$d]['orders'] ?? 0),
            'members' => $members[$d] ?? 0, 'per_member' => $sp / $mem,
            'eligible' => ($members[$d] ?? 0) >= DISTRICT_MIN_MEMBERS && $by >= DISTRICT_MIN_BUYERS && $sp > 0,
        ];
    }
    return $rows;
}

// Sorted boards: 'total' (all districts with spend) and 'fair' (eligible only).
function district_boards(DateTimeImmutable $start, DateTimeImmutable $end): array {
    $rows = district_scores($start, $end);
    $total = array_values(array_filter($rows, fn($r) => $r['spent'] > 0));
    usort($total, fn($a, $b) => [$b['spent'], $a['district']] <=> [$a['spent'], $b['district']]);
    $fair = array_values(array_filter($rows, fn($r) => $r['eligible']));
    usort($fair, fn($a, $b) => [$b['per_member'], $a['district']] <=> [$a['per_member'], $b['district']]);
    foreach ($total as $i => &$r) $r['rank'] = $i + 1; unset($r);
    foreach ($fair as $i => &$r) $r['rank'] = $i + 1; unset($r);
    return ['total' => $total, 'fair' => $fair, 'all' => $rows];
}

function district_rank_of(array $board, string $district): ?int {
    foreach ($board as $r) if ($r['district'] === $district) return (int)$r['rank'];
    return null;
}

// ---- joining / changing district ----
function district_set_for_user(int $user_id, string $district): array {
    if (!district_valid($district)) return [false, 'Please choose a valid district.'];
    $stmt = db()->prepare('SELECT district, district_changed_at FROM users WHERE id=?');
    $stmt->execute([$user_id]);
    $cur = $stmt->fetch();
    if (!$cur) return [false, 'Account not found.'];
    if ((string)$cur['district'] === $district) return [true, 'You are already in ' . $district . '.'];
    if (!empty($cur['district']) && !empty($cur['district_changed_at'])) {
        $left = strtotime((string)$cur['district_changed_at']) + DISTRICT_CHANGE_DAYS * 86400 - time();
        if ($left > 0) return [false, 'You can change your district again in ' . max(1, (int)ceil($left / 86400)) . ' day(s).'];
    }
    db()->prepare('UPDATE users SET district=?, district_changed_at=NOW() WHERE id=?')->execute([$district, $user_id]);
    return [true, 'Welcome to ' . $district . '! Orders you complete from now on count for your district.'];
}

function district_change_wait_days(array $user): int {
    if (empty($user['district']) || empty($user['district_changed_at'])) return 0;
    $left = strtotime((string)$user['district_changed_at']) + DISTRICT_CHANGE_DAYS * 86400 - time();
    return $left > 0 ? (int)ceil($left / 86400) : 0;
}

// ---- weekly closing: awards the podium BADGES (no bonus) ----
// Lazy + throttled: runs from normal page loads, no cron needed. The unique
// (week_key, rank_no) key guarantees a week can never be awarded twice.
function district_close_finished_weeks(): void {
    $last = (int)get_setting('district_last_scan', '0');
    if (time() - $last < 300) return;
    db()->prepare("INSERT INTO settings (setting_key, value) VALUES ('district_last_scan', ?) ON DUPLICATE KEY UPDATE value=VALUES(value)")->execute([(string)time()]);

    $thisWeek = district_week_start();
    $lastClosed = get_setting('district_last_closed', '');
    if ($lastClosed === '') {
        // First run: start fresh — nothing to award for weeks that were never played.
        $lastClosed = $thisWeek->modify('-7 days')->format('Y-m-d');
        db()->prepare("INSERT INTO settings (setting_key, value) VALUES ('district_last_closed', ?) ON DUPLICATE KEY UPDATE value=VALUES(value)")->execute([$lastClosed]);
    }

    $next = (new DateTimeImmutable($lastClosed, new DateTimeZone('Asia/Dhaka')))->modify('+7 days')->setTime(0, 0, 0);
    $guard = 0;
    while ($next < $thisWeek && $guard++ < 8) {
        district_award_week($next);
        db()->prepare("INSERT INTO settings (setting_key, value) VALUES ('district_last_closed', ?) ON DUPLICATE KEY UPDATE value=VALUES(value)")->execute([$next->format('Y-m-d')]);
        $next = $next->modify('+7 days');
    }
}

function district_award_week(DateTimeImmutable $start): void {
    $end = district_week_end($start);
    $boards = district_boards($start, $end);
    $boardName = district_badge_board();
    $board = $boards[$boardName];
    $weekKey = $start->format('Y-m-d');
    $pdo = db();

    $badgeIds = [];
    foreach (['district_gold' => 1, 'district_silver' => 2, 'district_bronze' => 3] as $code => $rank) {
        $q = $pdo->prepare('SELECT id, name FROM badges WHERE code=?');
        $q->execute([$code]);
        if ($row = $q->fetch()) $badgeIds[$rank] = $row;
    }

    foreach (array_slice($board, 0, 3) as $i => $row) {
        $rank = $i + 1;
        if (!isset($badgeIds[$rank])) continue;
        try {
            $ins = $pdo->prepare('INSERT IGNORE INTO district_awards (week_key, rank_no, district, board, score, buyers, members) VALUES (?,?,?,?,?,?,?)');
            $score = $boardName === 'fair' ? $row['per_member'] : $row['spent'];
            $ins->execute([$weekKey, $rank, $row['district'], $boardName, $score, $row['buyers'], $row['members']]);
            if ($ins->rowCount() < 1) continue; // already awarded by another request

            // Badge goes to every member who actually contributed a completed order that week.
            $u = $pdo->prepare("SELECT DISTINCT u.id FROM users u JOIN orders o ON o.user_id=u.id
                WHERE u.district=? AND o.status='completed' AND o.fulfillment_status='completed' AND o.payment_status='paid'
                  AND COALESCE(o.completed_at,o.updated_at) >= ? AND COALESCE(o.completed_at,o.updated_at) < ?
                  AND COALESCE(o.completed_at,o.updated_at) >= u.district_changed_at");
            $u->execute([$row['district'], $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')]);
            $count = 0;
            $badge = $badgeIds[$rank];
            $medal = [1 => '🥇', 2 => '🥈', 3 => '🥉'][$rank];
            foreach ($u->fetchAll(PDO::FETCH_COLUMN) as $uid) {
                $pdo->prepare('INSERT INTO user_badges (user_id, badge_id, times_earned, last_earned_at) VALUES (?,?,1,NOW())
                    ON DUPLICATE KEY UPDATE times_earned = times_earned + 1, last_earned_at = NOW()')->execute([(int)$uid, (int)$badge['id']]);
                // In-app notification only (no phone push).
                $pdo->prepare('INSERT INTO notifications (user_id, type, title, message, link) VALUES (?,?,?,?,?)')
                    ->execute([(int)$uid, 'badge', 'District War ' . $medal, $row['district'] . ' finished #' . $rank . ' last week! You earned the "' . $badge['name'] . '" badge.', 'districts.php']);
                $count++;
            }
            $pdo->prepare('UPDATE district_awards SET awarded_users=? WHERE week_key=? AND rank_no=?')->execute([$count, $weekKey, $rank]);
        } catch (Throwable $e) { /* never break a page over this */ }
    }
}

function district_last_winners(int $limit_weeks = 1): array {
    try {
        $stmt = db()->prepare('SELECT * FROM district_awards ORDER BY week_key DESC, rank_no ASC LIMIT ' . (int)($limit_weeks * 3));
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $e) { return []; }
}

// Count of members per district (for the picker / heat grid).
function district_member_counts(): array {
    try {
        $rows = db()->query("SELECT district, COUNT(*) c FROM users WHERE district IS NOT NULL AND district <> '' GROUP BY district")->fetchAll();
        return array_column($rows, 'c', 'district');
    } catch (Throwable $e) { return []; }
}
