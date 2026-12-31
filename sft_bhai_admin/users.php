<?php
require '../config.php';
require_admin();

user_account_schema_ready();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['account_action'])) {
    verify_csrf(); $uid=(int)($_POST['account_user_id'] ?? 0); $act=(string)$_POST['account_action'];
    $st=db()->prepare('SELECT id,name,email FROM users WHERE id=?'); $st->execute([$uid]); $target=$st->fetch();
    if (!$target) flash_set('error','User not found.');
    elseif ($act === 'ban') { $reason=trim((string)($_POST['ban_reason'] ?? '')); db()->prepare('UPDATE users SET account_status=0,ban_reason=?,banned_at=NOW() WHERE id=?')->execute([$reason !== '' ? $reason : 'Banned by admin',$uid]); flash_set('success',$target['name'].' has been banned.'); }
    elseif ($act === 'unban') { db()->prepare('UPDATE users SET account_status=1,ban_reason=NULL,banned_at=NULL WHERE id=?')->execute([$uid]); flash_set('success',$target['name'].' has been unbanned.'); }
    elseif ($act === 'reset_password') { $new=trim((string)($_POST['new_password'] ?? '')); if (strlen($new)<8) $new=bin2hex(random_bytes(6)); db()->prepare('UPDATE users SET password=?,password_reset_at=NOW() WHERE id=?')->execute([password_hash($new,PASSWORD_DEFAULT),$uid]); flash_set('success','Password reset for '.$target['name'].'. Temporary password: '.$new); }
    redirect('users.php'.(!empty($_GET['q'])?'?q='.urlencode($_GET['q']):''));
}

// ---- Give Bonus (credits wallet, logs to the ledger, and notifies the user) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bonus_user_id'], $_POST['bonus_amount'])) {
    verify_csrf();
    $user_id = (int)$_POST['bonus_user_id'];
    $amount = round((float)$_POST['bonus_amount'], 2);
    $reason = trim((string)($_POST['bonus_reason'] ?? ''));
    $wallet_action_id = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($_POST['wallet_action_id'] ?? ''));
    if ($wallet_action_id === '') $wallet_action_id = bin2hex(random_bytes(16));

    if ($amount <= 0) {
        flash_set('error', 'Bonus amount must be greater than 0.');
    } else {
        $stmt = db()->prepare('SELECT id, name FROM users WHERE id = ?');
        $stmt->execute([$user_id]);
        $target = $stmt->fetch();
        if (!$target) {
            flash_set('error', 'User not found.');
        } else {
            // Uses the existing 'adjustment' ledger type (same one the balance
            // correction below uses) so this doesn't depend on the wallet_transactions
            // schema having a dedicated 'bonus' type — the note below is what
            // distinguishes a bonus from a plain correction in the history list.
            $note = $reason !== '' ? 'Bonus: ' . $reason : 'Bonus from admin';
            $pdo = db();
            $pdo->beginTransaction();
            try {
                wallet_ledger($pdo, $user_id, null, $amount, 'adjustment', $note, null, 'admin:' . $wallet_action_id . ':bonus');
                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                flash_set('error', 'Could not send bonus. Please try again.');
                redirect('users.php' . (!empty($_GET['q']) ? '?q=' . urlencode($_GET['q']) : ''));
            }
            if (function_exists('growth_notify')) {
                $msg = $reason !== ''
                    ? 'You received a ৳' . number_format($amount, 2) . ' bonus — ' . $reason
                    : 'You received a ৳' . number_format($amount, 2) . ' bonus from the SFT TOPUP team.';
                growth_notify($user_id, 'bonus', 'You got a bonus! 🎁', $msg, 'history.php');
            }
            flash_set('success', '৳' . number_format($amount, 2) . ' bonus sent to ' . $target['name'] . '.');
        }
    }
    $redirect_url = 'users.php' . (!empty($_GET['q']) ? '?q=' . urlencode($_GET['q']) : '');
    redirect($redirect_url);
}

// ---- Give Deposit (credits wallet AND is recorded as a real, paid deposit) ----
// Unlike "Give Bonus" (a wallet gift), this creates a row in `deposits` with status
// "paid", so it shows up in the user's deposit history / admin deposit list /
// totals exactly like a deposit that came through a payment gateway.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['deposit_user_id'], $_POST['deposit_amount'])) {
    verify_csrf();
    $user_id = (int)$_POST['deposit_user_id'];
    $amount = round((float)$_POST['deposit_amount'], 2);
    $reason = trim((string)($_POST['deposit_reason'] ?? ''));
    $wallet_action_id = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($_POST['wallet_action_id'] ?? ''));
    if ($wallet_action_id === '') $wallet_action_id = bin2hex(random_bytes(16));
    $redirect_url = 'users.php' . (!empty($_GET['q']) ? '?q=' . urlencode($_GET['q']) : '');

    if ($amount <= 0) {
        flash_set('error', 'Deposit amount must be greater than 0.');
        redirect($redirect_url);
    }
    $stmt = db()->prepare('SELECT id, name FROM users WHERE id = ?');
    $stmt->execute([$user_id]);
    $target = $stmt->fetch();
    if (!$target) {
        flash_set('error', 'User not found.');
        redirect($redirect_url);
    }
    // Make sure the pay_method column exists (it is created by the USDT module).
    if (function_exists('usdt_schema_ready')) { try { usdt_schema_ready(); } catch (Throwable $e) {} }

    $pdo = db();
    $reference = 'DEPADM' . date('ymd') . strtoupper(bin2hex(random_bytes(5)));
    $txn = 'ADMIN-' . strtoupper(bin2hex(random_bytes(6)));
    $pdo->beginTransaction();
    try {
        // Same wallet_action_id => same idempotency key, so a double-click / refresh never credits twice.
        $claim = $pdo->prepare('SELECT 1 FROM wallet_action_claims WHERE idempotency_key=? LIMIT 1');
        $claim->execute(['admin:' . $wallet_action_id . ':deposit']);
        if ($claim->fetchColumn()) { $pdo->rollBack(); flash_set('error', 'This deposit was already added.'); redirect($redirect_url); }

        $ins = $pdo->prepare("INSERT INTO deposits (user_id, amount, currency, amount_bdt, exchange_rate, reference, transaction_id, status, paid_at, pay_method, created_at) VALUES (?, ?, 'BDT', ?, 1, ?, ?, 'paid', NOW(), 'admin', NOW())");
        $ins->execute([$user_id, number_format($amount, 2, '.', ''), number_format($amount, 2, '.', ''), $reference, $txn]);
        $dep_id = (int)$pdo->lastInsertId();
        $note = $reason !== '' ? 'Deposit added by admin: ' . $reason : 'Deposit added by admin';
        if (!wallet_ledger($pdo, $user_id, null, $amount, 'deposit', mb_substr($note, 0, 250), $reference, 'admin:' . $wallet_action_id . ':deposit')) {
            throw new RuntimeException('already applied');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('admin give deposit failed: ' . $e->getMessage());
        flash_set('error', 'Could not add the deposit. Please try again.');
        redirect($redirect_url);
    }
    if (function_exists('growth_notify')) {
        growth_notify($user_id, 'deposit', 'Deposit received 💰', '৳' . number_format($amount, 2) . ' has been added to your wallet as a deposit.' . ($reason !== '' ? ' (' . $reason . ')' : ''), 'add-money.php');
    }
    flash_set('success', '৳' . number_format($amount, 2) . ' deposit added for ' . $target['name'] . ' (shown as a paid deposit).');
    redirect($redirect_url);
}

// ---- Adjust balance (a plain correction — no "you got a bonus" notification) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['user_id'], $_POST['amount'], $_POST['action'])) {
    verify_csrf();
    $user_id = (int)$_POST['user_id'];
    $amount = round((float)$_POST['amount'], 2);
    $action = $_POST['action'];
    $deduct_reason = trim((string)($_POST['reason'] ?? ''));
    $deduct_notify = !empty($_POST['notify']);
    $wallet_action_id = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($_POST['wallet_action_id'] ?? ''));
    if ($wallet_action_id === '') $wallet_action_id = bin2hex(random_bytes(16));

    if ($amount <= 0) {
        flash_set('error', 'Amount must be greater than 0.');
    } else {
        if ($action === 'add') {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                wallet_ledger($pdo, $user_id, null, $amount, 'adjustment', 'Manual balance correction (admin)', null, 'admin:' . $wallet_action_id . ':add');
                $pdo->commit();
                flash_set('success', "৳$amount added successfully.");
            } catch (Throwable $e) {
                $pdo->rollBack();
                flash_set('error', 'Could not add balance. Please try again.');
            }
        } elseif ($action === 'deduct') {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare('SELECT balance FROM users WHERE id = ? FOR UPDATE');
                $stmt->execute([$user_id]);
                $current = (float)$stmt->fetchColumn();
                if ($current >= $amount) {
                    wallet_ledger($pdo, $user_id, null, -$amount, 'adjustment', $deduct_reason !== '' ? 'Deduction: ' . $deduct_reason : 'Balance deducted by admin', null, 'admin:' . $wallet_action_id . ':deduct');
                    $pdo->commit();
                    if ($deduct_notify && function_exists('growth_notify')) {
                        growth_notify($user_id, 'adjustment', 'Balance updated', '৳' . number_format($amount, 2) . ' was deducted from your wallet' . ($deduct_reason !== '' ? ' — ' . $deduct_reason : '.'), 'history.php');
                    }
                    flash_set('success', "৳$amount deducted successfully.");
                } else {
                    $pdo->rollBack();
                    flash_set('error', 'User has less balance than the amount you tried to deduct.');
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                flash_set('error', 'Could not deduct balance. Please try again.');
            }
        }
    }
    $redirect_url = 'users.php' . (!empty($_GET['q']) ? '?q=' . urlencode($_GET['q']) : '');
    redirect($redirect_url);
}

// Search
$search = trim($_GET['q'] ?? '');
if ($search) {
    $stmt = db()->prepare("SELECT * FROM users WHERE account_status=1 AND (name LIKE ? OR email LIKE ? OR phone LIKE ?) ORDER BY id DESC LIMIT 50");
    $like = "%$search%";
    $stmt->execute([$like, $like, $like]);
} else {
    $stmt = db()->query("SELECT * FROM users WHERE account_status=1 ORDER BY id DESC LIMIT 50");
}
$users = $stmt->fetchAll();

// Expand transaction history for at most one user at a time (?history=ID)
$history_user_id = (int)($_GET['history'] ?? 0);
$history_rows = [];
if ($history_user_id > 0) {
    $stmt = db()->prepare("SELECT * FROM wallet_transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
    $stmt->execute([$history_user_id]);
    $history_rows = $stmt->fetchAll();
}

$page_title = 'Users';
$page_icon = 'fa-users';
require 'includes/admin_header.php';
?>

<!-- Search -->
<div class="flex flex-wrap items-center justify-between gap-3 mb-4"><p class="text-xs text-slate-500">Showing active users only.</p><a href="banned-users.php" class="inline-flex items-center gap-2 bg-rose-50 text-rose-700 border border-rose-100 px-3 py-2 rounded-xl text-xs font-bold no-underline"><i class="fas fa-user-slash"></i> Ban List</a></div>
<form method="GET" class="mb-5">
    <div class="flex gap-2">
        <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search by name, email, phone..." class="flex-1 border border-slate-200 rounded-xl px-4 py-2.5 text-sm">
        <button type="submit" class="btn-glow text-[#ffffff] px-5 py-2.5 rounded-xl text-sm font-semibold">Search</button>
    </div>
</form>

<!-- Users List -->
<div class="space-y-3">
    <?php if (empty($users)): ?>
    <div class="card p-8 text-center text-slate-400">No users found</div>
    <?php endif; ?>
    <?php foreach ($users as $u): ?>
    <div class="card p-4">
        <div class="flex justify-between items-start mb-3 gap-3">
            <div class="min-w-0">
                <p class="font-semibold text-slate-800 truncate"><?= e($u['name']) ?></p>
                <p class="text-xs text-slate-400 truncate"><?= e($u['email']) ?> &middot; <?= e($u['phone'] ?? 'N/A') ?></p>
                <p class="text-xs text-slate-400">PIN: <?= e($u['support_pin']) ?> &middot; Joined: <?= date('d M Y', strtotime($u['created_at'])) ?></p>
            </div>
            <div class="text-right flex-shrink-0">
                <p class="text-lg font-display font-bold text-gold-600">৳<?= number_format($u['balance'], 2) ?></p>
                <p class="text-xs text-slate-400">Orders: <?= (int)$u['total_orders'] ?></p>
            </div>
        </div>

        <!-- Give Bonus: the easy, one-step way to reward a user. Credits the
             wallet, writes a ledger row, and notifies the user automatically. -->
        <form method="POST" class="bonus-form rounded-xl bg-teal-50 border border-teal-100 p-3 mb-2">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="bonus_user_id" value="<?= $u['id'] ?>">
            <input type="hidden" name="wallet_action_id" value="<?= e(bin2hex(random_bytes(16))) ?>">
            <p class="text-xs font-bold text-teal-700 mb-2"><i class="fas fa-gift mr-1"></i> Give Bonus</p>
            <div class="grid grid-cols-4 gap-1.5 mb-2 bonus-chips">
                <?php foreach ([20, 50, 100, 200] as $preset): ?>
                <button type="button" class="bonus-chip border border-teal-200 bg-white text-teal-700 rounded-lg py-1.5 text-xs font-bold" data-value="<?= $preset ?>">৳<?= $preset ?></button>
                <?php endforeach; ?>
            </div>
            <div class="flex items-center gap-2 mb-2">
                <input type="number" name="bonus_amount" step="0.01" min="1" placeholder="Custom amount" required class="bonus-amount-input flex-1 border border-teal-200 rounded-lg px-3 py-2 text-sm">
                <input type="text" name="bonus_reason" maxlength="120" placeholder="Reason (optional)" class="flex-[1.4] border border-teal-200 rounded-lg px-3 py-2 text-sm">
            </div>
            <button type="submit" class="w-full bg-teal-700 text-white px-3 py-2 rounded-lg text-xs font-bold hover:bg-teal-800 transition"><i class="fas fa-paper-plane mr-1"></i> Send Bonus</button>
        </form>

        <!-- Give Deposit: credits the wallet and records a PAID DEPOSIT (not a bonus). -->
        <form method="POST" class="deposit-form rounded-xl bg-sky-50 border border-sky-100 p-3 mb-2" onsubmit="return confirm('Add this amount as a DEPOSIT for <?= e(addslashes($u['name'])) ?>?');">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="deposit_user_id" value="<?= $u['id'] ?>">
            <input type="hidden" name="wallet_action_id" value="<?= e(bin2hex(random_bytes(16))) ?>">
            <p class="text-xs font-bold text-sky-700 mb-2"><i class="fas fa-wallet mr-1"></i> Give Deposit <span class="font-normal text-sky-500">(deposit হিসেবে জমা হবে)</span></p>
            <div class="grid grid-cols-4 gap-1.5 mb-2 deposit-chips">
                <?php foreach ([100, 200, 500, 1000] as $preset): ?>
                <button type="button" class="deposit-chip border border-sky-200 bg-white text-sky-700 rounded-lg py-1.5 text-xs font-bold" data-value="<?= $preset ?>">৳<?= $preset ?></button>
                <?php endforeach; ?>
            </div>
            <div class="flex items-center gap-2 mb-2">
                <input type="number" name="deposit_amount" step="0.01" min="1" placeholder="Deposit amount" required class="deposit-amount-input flex-1 border border-sky-200 rounded-lg px-3 py-2 text-sm">
                <input type="text" name="deposit_reason" maxlength="120" placeholder="Note (optional)" class="flex-[1.4] border border-sky-200 rounded-lg px-3 py-2 text-sm">
            </div>
            <button type="submit" class="w-full bg-sky-600 text-white px-3 py-2 rounded-lg text-xs font-bold hover:bg-sky-700 transition"><i class="fas fa-plus mr-1"></i> Add Deposit</button>
        </form>

        <!-- Deduct balance: always visible (wrong bonus, refund, penalty...) -->
        <form method="POST" class="rounded-xl bg-rose-50 border border-rose-100 p-3 mb-2" onsubmit="return confirm('Deduct this amount from <?= e(addslashes($u['name'])) ?>?');">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
            <input type="hidden" name="action" value="deduct">
            <input type="hidden" name="wallet_action_id" value="<?= e(bin2hex(random_bytes(16))) ?>">
            <p class="text-xs font-bold text-rose-700 mb-2"><i class="fas fa-minus-circle mr-1"></i> Deduct Balance</p>
            <div class="flex items-center gap-2 mb-2">
                <input type="number" name="amount" step="0.01" min="1" placeholder="Amount" required class="flex-1 border border-rose-200 rounded-lg px-3 py-2 text-sm">
                <input type="text" name="reason" maxlength="120" placeholder="Reason (optional)" class="flex-[1.4] border border-rose-200 rounded-lg px-3 py-2 text-sm">
            </div>
            <label class="flex items-center gap-2 text-[11px] text-rose-700 mb-2"><input type="checkbox" name="notify" value="1"> Notify the user</label>
            <button type="submit" class="w-full bg-rose-600 text-white px-3 py-2 rounded-lg text-xs font-bold hover:bg-rose-700 transition"><i class="fas fa-minus mr-1"></i> Deduct</button>
        </form>

        <!-- Adjust balance: add-only correction, no notification -->
        <details class="mb-2">
            <summary class="text-xs font-semibold text-slate-400 cursor-pointer select-none py-1">Add balance (correction, no notification)</summary>
            <form method="POST" class="flex items-center gap-2 pt-2">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                <input type="hidden" name="wallet_action_id" value="<?= e(bin2hex(random_bytes(16))) ?>">
                <input type="number" name="amount" step="0.01" min="1" placeholder="Amount" required class="flex-1 border border-slate-200 rounded-lg px-3 py-2 text-sm">
                <button type="submit" name="action" value="add" class="bg-emerald-500 text-white px-3 py-2 rounded-lg text-xs font-bold hover:bg-emerald-600 transition">+ Add</button>
            </form>
        </details>

        <div class="rounded-xl bg-slate-50 border border-slate-200 p-3 mb-2">
            <p class="text-xs font-bold text-slate-600 mb-2"><i class="fas fa-user-shield mr-1"></i> Account controls <?php if ((int)($u['account_status'] ?? 1) !== 1): ?><span class="text-rose-600">· BANNED</span><?php endif; ?></p>
            <div class="flex flex-wrap gap-2">
                <?php if ((int)($u['account_status'] ?? 1) === 1): ?>
                <form method="POST" class="flex gap-1" onsubmit="return confirm('Ban this user from logging in?')"><input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="account_action" value="ban"><input type="hidden" name="account_user_id" value="<?= (int)$u['id'] ?>"><input type="text" name="ban_reason" maxlength="255" placeholder="Ban reason" class="w-36 border border-rose-200 rounded-lg px-2 py-1.5 text-xs"><button class="bg-rose-600 text-white px-2.5 py-1.5 rounded-lg text-xs font-bold">Ban</button></form>
                <?php else: ?><form method="POST"><input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="account_action" value="unban"><input type="hidden" name="account_user_id" value="<?= (int)$u['id'] ?>"><button class="bg-emerald-600 text-white px-2.5 py-1.5 rounded-lg text-xs font-bold">Unban</button></form><?php endif; ?>
                <form method="POST" class="flex gap-1" onsubmit="return confirm('Reset this user password? If left blank, a random temporary password will be generated.')"><input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="account_action" value="reset_password"><input type="hidden" name="account_user_id" value="<?= (int)$u['id'] ?>"><input type="password" name="new_password" minlength="8" placeholder="New password (optional)" class="w-44 border border-violet-200 rounded-lg px-2 py-1.5 text-xs"><button class="bg-violet-600 text-white px-2.5 py-1.5 rounded-lg text-xs font-bold">Reset Password</button></form>
            </div>
        </div>

        <?php
            $history_open = $history_user_id === (int)$u['id'];
            $history_params = [];
            if (!empty($search)) $history_params['q'] = $search;
            if (!$history_open) $history_params['history'] = (int)$u['id'];
            $history_href = 'users.php' . (!empty($history_params) ? '?' . http_build_query($history_params) : '') . '#u' . (int)$u['id'];
        ?>
        <a href="<?= e($history_href) ?>" id="u<?= (int)$u['id'] ?>" class="text-xs font-semibold text-slate-400 hover:text-slate-600">
            <i class="fas fa-clock-rotate-left mr-1"></i><?= $history_open ? 'Hide transaction history' : 'View transaction history' ?>
        </a>

        <?php if ($history_open): ?>
        <div class="mt-2 pt-2 border-t border-slate-100">
            <?php if (empty($history_rows)): ?>
            <p class="text-xs text-slate-400">No wallet transactions yet.</p>
            <?php else: ?>
            <div class="space-y-1.5">
                <?php foreach ($history_rows as $row): ?>
                <div class="flex justify-between items-center text-xs">
                    <div class="min-w-0">
                        <p class="font-semibold text-slate-600 truncate"><?= e(ucfirst($row['type'])) ?> — <?= e($row['note'] ?? '') ?></p>
                        <p class="text-slate-400"><?= date('d M Y, h:i A', strtotime($row['created_at'])) ?></p>
                    </div>
                    <span class="font-bold flex-shrink-0 <?= (float)$row['amount'] >= 0 ? 'text-emerald-600' : 'text-rose-500' ?>">
                        <?= (float)$row['amount'] >= 0 ? '+' : '' ?>৳<?= number_format((float)$row['amount'], 2) ?>
                    </span>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>

<script>
document.querySelectorAll('.deposit-form').forEach(function(form) {
    const input = form.querySelector('.deposit-amount-input');
    form.querySelectorAll('.deposit-chip').forEach(function(chip) {
        chip.addEventListener('click', function() {
            form.querySelectorAll('.deposit-chip').forEach(function(c) { c.classList.remove('bg-sky-600', 'text-white'); c.classList.add('bg-white', 'text-sky-700'); });
            chip.classList.remove('bg-white', 'text-sky-700');
            chip.classList.add('bg-sky-600', 'text-white');
            input.value = chip.dataset.value;
        });
    });
});
document.querySelectorAll('.bonus-form').forEach(function(form) {
    const input = form.querySelector('.bonus-amount-input');
    form.querySelectorAll('.bonus-chip').forEach(function(chip) {
        chip.addEventListener('click', function() {
            form.querySelectorAll('.bonus-chip').forEach(function(c) { c.classList.remove('bg-teal-700', 'text-white'); c.classList.add('bg-white', 'text-teal-700'); });
            chip.classList.remove('bg-white', 'text-teal-700');
            chip.classList.add('bg-teal-700', 'text-white');
            input.value = chip.dataset.value;
        });
    });
});
</script>

<?php require 'includes/admin_footer.php'; ?>
