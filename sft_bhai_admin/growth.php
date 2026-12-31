<?php
require '../config.php';
require_admin();
growth_schema_ready();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['form_action'] ?? '';

    // ---- Coupons ----
    if ($action === 'coupon_add') {
        $code = normalize_coupon_code((string)($_POST['code'] ?? ''));
        $type = ($_POST['type'] ?? 'order_discount') === 'deposit_bonus' ? 'deposit_bonus' : 'order_discount';
        $value_type = ($_POST['value_type'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
        $value = round((float)($_POST['value'] ?? 0), 2);
        $min_amount = round((float)($_POST['min_amount'] ?? 0), 2);
        $max_discount = $_POST['max_discount'] !== '' ? round((float)$_POST['max_discount'], 2) : null;
        $max_uses = $_POST['max_uses'] !== '' ? (int)$_POST['max_uses'] : null;
        $per_user_limit = max(1, (int)($_POST['per_user_limit'] ?? 1));
        $expires_at = $_POST['expires_at'] !== '' ? ($_POST['expires_at'] . ' 23:59:59') : null;
        if ($code && $value > 0) {
            try {
                db()->prepare("INSERT INTO coupons (code,type,value_type,value,min_amount,max_discount,max_uses,per_user_limit,expires_at,status) VALUES (?,?,?,?,?,?,?,?,?,1)")
                    ->execute([$code, $type, $value_type, $value, $min_amount, $max_discount, $max_uses, $per_user_limit, $expires_at]);
                $msg = 'Coupon created: ' . $code;
                // Auto-notify every user about the new coupon (untick the box to skip)
                if (!empty($_POST['notify_users'])) {
                    $off = $value_type === 'percent' ? rtrim(rtrim(number_format($value, 2), '0'), '.') . '%' : '৳' . rtrim(rtrim(number_format($value, 2), '0'), '.');
                    if ($type === 'deposit_bonus') {
                        $n_title = '🎁 New Coupon: ' . $code;
                        $n_msg = 'Add money with code ' . $code . ' and get ' . $off . ' bonus in your wallet.';
                        $n_link = 'add-money.php';
                    } else {
                        $n_title = '🎟️ New Coupon: ' . $code;
                        $n_msg = 'Use code ' . $code . ' on your top-up order and get ' . $off . ' discount.';
                        $n_link = 'index.php';
                    }
                    if ($min_amount > 0) $n_msg .= ' Min ৳' . rtrim(rtrim(number_format($min_amount, 2), '0'), '.') . '.';
                    if ($expires_at) $n_msg .= ' Valid till ' . date('d M Y', strtotime($expires_at)) . '.';
                    $sent = growth_broadcast('coupon', $n_title, $n_msg, $n_link);
                    $msg .= ' — notification sent to ' . $sent . ' users.';
                }
                flash_set('success', $msg);
            } catch (Throwable $e) { flash_set('error', 'This coupon code already exists.'); }
        } else {
            flash_set('error', 'Code and a value greater than 0 are required.');
        }
    } elseif ($action === 'coupon_toggle') {
        db()->prepare("UPDATE coupons SET status = IF(status=1,0,1) WHERE id=?")->execute([(int)($_POST['coupon_id'] ?? 0)]);
        flash_set('success', 'Coupon status updated.');
    } elseif ($action === 'coupon_delete') {
        db()->prepare("DELETE FROM coupons WHERE id=?")->execute([(int)($_POST['coupon_id'] ?? 0)]);
        flash_set('success', 'Coupon deleted.');
    }

    // ---- Broadcast notice to all users ----
    elseif ($action === 'broadcast_send') {
        $b_title = trim((string)($_POST['b_title'] ?? ''));
        $b_msg = trim((string)($_POST['b_message'] ?? ''));
        $b_link = trim((string)($_POST['b_link'] ?? ''));
        if ($b_link !== '' && !preg_match('#^(https?://|[A-Za-z0-9_\-./?=&]+$)#', $b_link)) $b_link = '';
        if ($b_title === '' || $b_msg === '') {
            flash_set('error', 'Title and message are required.');
        } else {
            $sent = growth_broadcast('notice', $b_title, $b_msg, $b_link !== '' ? $b_link : null);
            if ($sent > 0) flash_set('success', 'Notice sent to ' . $sent . ' users.');
            else flash_set('error', 'Could not send the notice. Please try again.');
        }
    }

    // ---- Spin rewards ----
    elseif ($action === 'spin_add') {
        $label = trim((string)($_POST['label'] ?? ''));
        $type = in_array($_POST['stype'] ?? '', ['cashback', 'coupon', 'nothing'], true) ? $_POST['stype'] : 'cashback';
        $amount = round((float)($_POST['samount'] ?? 0), 2);
        $coupon_value_type = ($_POST['scoupon_value_type'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
        $weight = max(1, (int)($_POST['sweight'] ?? 10));
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($_POST['scolor'] ?? '')) ? $_POST['scolor'] : '#7c3aed';
        if ($label) {
            db()->prepare("INSERT INTO spin_rewards (label,type,amount,coupon_value_type,weight,color,status,sort_order) VALUES (?,?,?,?,?,?,1,99)")
                ->execute([$label, $type, $amount, $coupon_value_type, $weight, $color]);
            flash_set('success', 'Spin reward added.');
        }
    } elseif ($action === 'spin_edit') {
        $reward_id = (int)($_POST['reward_id'] ?? 0);
        $label = trim((string)($_POST['label'] ?? ''));
        $type = in_array($_POST['stype'] ?? '', ['cashback', 'coupon', 'nothing'], true) ? $_POST['stype'] : 'cashback';
        $amount = round((float)($_POST['samount'] ?? 0), 2);
        $coupon_value_type = ($_POST['scoupon_value_type'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
        $weight = max(1, (int)($_POST['sweight'] ?? 10));
        $sort_order = (int)($_POST['ssort'] ?? 99);
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($_POST['scolor'] ?? '')) ? $_POST['scolor'] : '#7c3aed';
        if ($label && $reward_id > 0) {
            db()->prepare("UPDATE spin_rewards SET label=?, type=?, amount=?, coupon_value_type=?, weight=?, color=?, sort_order=? WHERE id=?")
                ->execute([$label, $type, $amount, $coupon_value_type, $weight, $color, $sort_order, $reward_id]);
            flash_set('success', 'Spin reward updated.');
        }
    } elseif ($action === 'spin_toggle') {
        db()->prepare("UPDATE spin_rewards SET status = IF(status=1,0,1) WHERE id=?")->execute([(int)($_POST['reward_id'] ?? 0)]);
        flash_set('success', 'Reward status updated.');
    } elseif ($action === 'spin_delete') {
        db()->prepare("DELETE FROM spin_rewards WHERE id=?")->execute([(int)($_POST['reward_id'] ?? 0)]);
        flash_set('success', 'Reward deleted.');
    }

    redirect('growth.php');
}

$coupons = db()->query("SELECT * FROM coupons ORDER BY id DESC")->fetchAll();
$spin_rewards = db()->query("SELECT * FROM spin_rewards ORDER BY sort_order ASC, id ASC")->fetchAll();

$page_title = 'Growth Tools';
$page_icon = 'fa-gift';
require 'includes/admin_header.php';
?>

<!-- ===================== BROADCAST NOTICE ===================== -->
<div class="card p-5 mb-5">
    <h3 class="font-display font-bold text-slate-800 mb-1 flex items-center gap-2"><i class="fas fa-bullhorn text-amber-500"></i> Send Notice to All Users</h3>
    <p class="text-[11px] text-slate-400 mb-3">Every user gets it in the bell icon, and as a popup if they have the site open.</p>
    <form method="POST" class="grid grid-cols-1 gap-2" onsubmit="return confirm('Send this notice to ALL users?')">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="form_action" value="broadcast_send">
        <input type="text" name="b_title" required maxlength="150" placeholder="Title e.g. ⚠️ Important Notice" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <textarea name="b_message" required maxlength="500" rows="3" placeholder="Message..." class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm"></textarea>
        <input type="text" name="b_link" maxlength="255" placeholder="Link when tapped (optional) e.g. add-money.php" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <button type="submit" class="btn-glow text-[#ffffff] px-6 py-2.5 rounded-xl text-sm font-semibold"><i class="fas fa-paper-plane mr-1"></i> Send to All Users</button>
    </form>
</div>

<!-- ===================== COUPONS ===================== -->
<div class="card p-5 mb-5">
    <h3 class="font-display font-bold text-slate-800 mb-4 flex items-center gap-2"><i class="fas fa-tag text-emerald-600"></i> Create Coupon</h3>
    <form method="POST" class="grid grid-cols-2 sm:grid-cols-3 gap-2">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="form_action" value="coupon_add">
        <input type="text" name="code" required placeholder="CODE e.g. SFT50" class="col-span-2 sm:col-span-1 border border-slate-200 rounded-xl px-3 py-2.5 text-sm uppercase">
        <select name="type" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <option value="order_discount">Order discount</option>
            <option value="deposit_bonus">Deposit bonus</option>
        </select>
        <select name="value_type" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <option value="percent">Percent (%)</option>
            <option value="fixed">Fixed (৳)</option>
        </select>
        <input type="number" step="0.01" name="value" required placeholder="Value (e.g. 10)" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <input type="number" step="0.01" name="min_amount" placeholder="Min amount (৳)" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <input type="number" step="0.01" name="max_discount" placeholder="Max discount (৳, optional)" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <input type="number" name="max_uses" placeholder="Total use limit (optional)" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <input type="number" name="per_user_limit" value="1" placeholder="Per-user limit" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <input type="date" name="expires_at" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <label class="col-span-2 sm:col-span-3 flex items-center gap-2 text-xs text-slate-600 font-semibold"><input type="checkbox" name="notify_users" value="1" checked class="w-4 h-4"> Send notification to all users about this coupon</label>
        <button type="submit" class="col-span-2 sm:col-span-1 btn-glow text-[#ffffff] px-6 py-2.5 rounded-xl text-sm font-semibold">Create Coupon</button>
    </form>
</div>

<div class="space-y-2 mb-6">
    <?php if (empty($coupons)): ?>
    <div class="card p-8 text-center text-slate-400">No coupons yet — create your first one above.</div>
    <?php endif; ?>
    <?php foreach ($coupons as $c): ?>
    <div class="card p-4 flex justify-between items-center flex-wrap gap-3">
        <div>
            <p class="font-semibold text-slate-800"><?= e($c['code']) ?> <span class="text-[10px] font-bold px-2 py-0.5 rounded-full <?= $c['type'] === 'deposit_bonus' ? 'bg-violet-50 text-violet-600' : 'bg-sky-50 text-sky-600' ?>"><?= $c['type'] === 'deposit_bonus' ? 'Deposit Bonus' : 'Order Discount' ?></span></p>
            <p class="text-xs text-slate-400 mt-0.5">
                <?= $c['value_type'] === 'percent' ? number_format((float)$c['value'], 2) . '%' : '৳' . number_format((float)$c['value'], 2) ?>
                &middot; Min ৳<?= number_format((float)$c['min_amount'], 2) ?>
                <?php if ($c['max_discount']): ?>&middot; Max ৳<?= number_format((float)$c['max_discount'], 2) ?><?php endif; ?>
                &middot; Used <?= (int)$c['used_count'] ?><?= $c['max_uses'] ? '/' . (int)$c['max_uses'] : '' ?>
                &middot; <?= (int)$c['per_user_limit'] ?>/user
                <?php if ($c['expires_at']): ?>&middot; Expires <?= date('d M Y', strtotime($c['expires_at'])) ?><?php endif; ?>
                &middot; <?= $c['status'] ? '<span class="badge-pill on"><span class="badge-dot"></span>Active</span>' : '<span class="badge-pill off"><span class="badge-dot"></span>Disabled</span>' ?>
            </p>
        </div>
        <div class="flex gap-2">
            <form method="POST" class="inline">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="form_action" value="coupon_toggle">
                <input type="hidden" name="coupon_id" value="<?= (int)$c['id'] ?>">
                <button type="submit" class="text-xs bg-amber-50 text-amber-600 px-3 py-1.5 rounded-lg font-semibold hover:bg-amber-100 transition"><?= $c['status'] ? 'Disable' : 'Enable' ?></button>
            </form>
            <form method="POST" class="inline" onsubmit="return confirm('Delete this coupon?')">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="form_action" value="coupon_delete">
                <input type="hidden" name="coupon_id" value="<?= (int)$c['id'] ?>">
                <button type="submit" class="text-xs bg-rose-50 text-rose-600 px-3 py-1.5 rounded-lg font-semibold hover:bg-rose-100 transition">Delete</button>
            </form>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- ===================== SPIN REWARDS ===================== -->
<div class="card p-5 mb-5">
    <h3 class="font-display font-bold text-slate-800 mb-4 flex items-center gap-2"><i class="fas fa-dharmachakra text-fuchsia-600"></i> Add Spin Wheel Reward</h3>
    <form method="POST" class="grid grid-cols-2 sm:grid-cols-3 gap-2">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="form_action" value="spin_add">
        <input type="text" name="label" required placeholder="Label e.g. ৳10 Cashback" class="col-span-2 border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <select name="stype" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <option value="cashback">Cashback</option>
            <option value="coupon">Coupon prize</option>
            <option value="nothing">Nothing / Try again</option>
        </select>
        <input type="number" step="0.01" name="samount" placeholder="Amount / value" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <select name="scoupon_value_type" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <option value="percent">Coupon: Percent</option>
            <option value="fixed">Coupon: Fixed ৳</option>
        </select>
        <input type="number" name="sweight" value="10" placeholder="Weight (odds)" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <input type="color" name="scolor" value="#7c3aed" class="border border-slate-200 rounded-xl px-2 py-1.5 h-[42px] w-full">
        <button type="submit" class="col-span-2 sm:col-span-1 btn-glow text-[#ffffff] px-6 py-2.5 rounded-xl text-sm font-semibold">Add Reward</button>
    </form>
    <p class="text-[11px] text-slate-400 mt-2">Higher weight = higher chance of landing on that segment. Users get 1 free spin per completed order.</p>
</div>

<div class="space-y-2">
    <?php foreach ($spin_rewards as $r): ?>
    <div class="card p-4 flex justify-between items-center flex-wrap gap-3">
        <div class="flex items-center gap-3">
            <span class="w-6 h-6 rounded-full inline-block flex-shrink-0" style="background:<?= e($r['color']) ?>"></span>
            <div>
                <p class="font-semibold text-slate-800"><?= e($r['label']) ?></p>
                <p class="text-xs text-slate-400 mt-0.5">Type: <?= e(ucfirst($r['type'])) ?> &middot; Weight: <?= (int)$r['weight'] ?> &middot; <?= $r['status'] ? '<span class="badge-pill on"><span class="badge-dot"></span>Active</span>' : '<span class="badge-pill off"><span class="badge-dot"></span>Disabled</span>' ?></p>
            </div>
        </div>
        <div class="flex gap-2">
            <form method="POST" class="inline">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="form_action" value="spin_toggle">
                <input type="hidden" name="reward_id" value="<?= (int)$r['id'] ?>">
                <button type="submit" class="text-xs bg-amber-50 text-amber-600 px-3 py-1.5 rounded-lg font-semibold hover:bg-amber-100 transition"><?= $r['status'] ? 'Disable' : 'Enable' ?></button>
            </form>
            <button type="button" class="text-xs bg-sky-50 text-sky-600 px-3 py-1.5 rounded-lg font-semibold hover:bg-sky-100 transition" onclick="document.getElementById('edit-reward-<?= (int)$r['id'] ?>').classList.toggle('hidden')">Edit</button>
            <form method="POST" class="inline" onsubmit="return confirm('Delete this reward?')">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="form_action" value="spin_delete">
                <input type="hidden" name="reward_id" value="<?= (int)$r['id'] ?>">
                <button type="submit" class="text-xs bg-rose-50 text-rose-600 px-3 py-1.5 rounded-lg font-semibold hover:bg-rose-100 transition">Delete</button>
            </form>
        </div>
    </div>
    <form method="POST" id="edit-reward-<?= (int)$r['id'] ?>" class="hidden card p-4 -mt-2 grid grid-cols-2 sm:grid-cols-3 gap-2">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="form_action" value="spin_edit">
        <input type="hidden" name="reward_id" value="<?= (int)$r['id'] ?>">
        <input type="text" name="label" required value="<?= e($r['label']) ?>" placeholder="Label e.g. ৳10 Cashback" class="col-span-2 border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <select name="stype" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <option value="cashback" <?= $r['type'] === 'cashback' ? 'selected' : '' ?>>Cashback</option>
            <option value="coupon" <?= $r['type'] === 'coupon' ? 'selected' : '' ?>>Coupon prize</option>
            <option value="nothing" <?= $r['type'] === 'nothing' ? 'selected' : '' ?>>Nothing / Try again</option>
        </select>
        <input type="number" step="0.01" name="samount" value="<?= e((string)$r['amount']) ?>" placeholder="Amount / value" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <select name="scoupon_value_type" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <option value="percent" <?= $r['coupon_value_type'] === 'percent' ? 'selected' : '' ?>>Coupon: Percent</option>
            <option value="fixed" <?= $r['coupon_value_type'] === 'fixed' ? 'selected' : '' ?>>Coupon: Fixed ৳</option>
        </select>
        <input type="number" name="sweight" value="<?= (int)$r['weight'] ?>" placeholder="Weight (odds)" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <input type="number" name="ssort" value="<?= (int)$r['sort_order'] ?>" placeholder="Sort order" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <input type="color" name="scolor" value="<?= e($r['color']) ?>" class="border border-slate-200 rounded-xl px-2 py-1.5 h-[42px] w-full">
        <button type="submit" class="col-span-2 sm:col-span-1 btn-glow text-[#ffffff] px-6 py-2.5 rounded-xl text-sm font-semibold">Save Changes</button>
    </form>
    <?php endforeach; ?>
</div>

<?php require 'includes/admin_footer.php'; ?>
