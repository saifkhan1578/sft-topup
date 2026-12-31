<?php
require '../config.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $order_id = (int)($_POST['order_id'] ?? 0);
    $action = $_POST['fraud_action'] ?? '';
    $stmt = db()->prepare('SELECT * FROM orders WHERE id=?');
    $stmt->execute([$order_id]);
    $order = $stmt->fetch();
    if (!$order) { flash_set('error', 'Order not found.'); redirect('fraud.php'); }

    if ($action === 'approve') {
        db()->prepare('UPDATE orders SET fraud_hold=0 WHERE id=?')->execute([$order_id]);
        $result = provider_submit_order($order_id);
        flash_set(($result['success'] ?? false) ? 'success' : 'error', 'Order #' . $order_id . ' approved and ' . (($result['success'] ?? false) ? 'sent to the provider.' : ('could not be sent: ' . (string)($result['message'] ?? ''))));
    } elseif ($action === 'reject') {
        db()->prepare('UPDATE orders SET fraud_hold=0 WHERE id=?')->execute([$order_id]);
        $ok = refund_order_to_wallet($order_id, 'Rejected in Fraud Review — amount returned to wallet');
        flash_set($ok ? 'success' : 'error', $ok ? ('Order #' . $order_id . ' rejected and refunded to the customer\'s wallet.') : 'Could not refund this order (it may already be refunded).');
    }
    redirect('fraud.php');
}

$held_orders = db()->query("SELECT o.*, u.name AS user_name, u.email AS user_email, p.name AS product_name, s.name AS service_name
    FROM orders o JOIN users u ON u.id=o.user_id JOIN products p ON p.id=o.product_id JOIN services s ON s.id=o.service_id
    WHERE o.fraud_hold=1 ORDER BY o.created_at DESC LIMIT 100")->fetchAll();

$watch_orders = db()->query("SELECT o.*, u.name AS user_name, p.name AS product_name, s.name AS service_name
    FROM orders o JOIN users u ON u.id=o.user_id JOIN products p ON p.id=o.product_id JOIN services s ON s.id=o.service_id
    WHERE o.fraud_hold=0 AND o.fraud_score >= 40 AND o.created_at > DATE_SUB(NOW(), INTERVAL 14 DAY)
    ORDER BY o.fraud_score DESC, o.created_at DESC LIMIT 60")->fetchAll();

$watch_deposits = db()->query("SELECT d.*, u.name AS user_name
    FROM deposits d JOIN users u ON u.id=d.user_id
    WHERE d.fraud_score >= 40 AND d.created_at > DATE_SUB(NOW(), INTERVAL 14 DAY)
    ORDER BY d.fraud_score DESC, d.created_at DESC LIMIT 60")->fetchAll();

$cfg = fraud_settings();
$page_title = 'Fraud Review';
$page_icon = 'fa-shield-halved';
require 'includes/admin_header.php';
?>
<style>
    .risk-pill { display:inline-flex; align-items:center; gap:5px; font-size:10px; font-weight:800; padding:3px 10px; border-radius:999px; }
    .risk-high { background:#fee2e2; color:#dc2626; } .risk-medium { background:#fef3c7; color:#b45309; } .risk-low { background:#f1f5f9; color:#64748b; }
    .risk-bar { height:6px; border-radius:6px; background:#f1f5f9; overflow:hidden; }
    .risk-bar i { display:block; height:100%; background:linear-gradient(90deg,#f59e0b,#dc2626); }
</style>

<div class="card p-4 mb-5 <?= $cfg['enforce'] ? 'bg-emerald-50 border-emerald-100' : 'bg-amber-50 border-amber-100' ?>">
    <p class="font-display font-bold text-sm <?= $cfg['enforce'] ? 'text-emerald-700' : 'text-amber-700' ?> mb-1">
        <i class="fas <?= $cfg['enforce'] ? 'fa-shield-halved' : 'fa-eye' ?> mr-1"></i>
        Mode: <?= $cfg['enforce'] ? 'Enforcing (high-risk orders are held automatically)' : 'Observe-only (nothing is blocked — scores are just logged)' ?>
    </p>
    <p class="text-xs <?= $cfg['enforce'] ? 'text-emerald-600/80' : 'text-amber-600/80' ?>">Thresholds — Medium: <?= (int)$cfg['medium'] ?>+, High: <?= (int)$cfg['high'] ?>+. Change these anytime in <a href="settings.php" class="underline font-semibold">Settings</a>.</p>
</div>

<?php if (empty($held_orders)): ?>
<div class="card p-8 text-center text-slate-400 mb-6"><i class="fas fa-circle-check text-2xl mb-2 block text-emerald-400"></i>No orders are currently held for review.</div>
<?php else: ?>
<h3 class="font-display font-bold text-slate-700 text-sm mb-2 px-1"><i class="fas fa-triangle-exclamation text-rose-500 mr-1"></i> Held for Review (<?= count($held_orders) ?>)</h3>
<div class="space-y-3 mb-6">
    <?php foreach ($held_orders as $o): ?>
    <div class="card p-4">
        <div class="flex justify-between items-start gap-2 mb-2">
            <div class="min-w-0">
                <p class="font-semibold text-slate-800 truncate"><?= e($o['user_name']) ?> <span class="text-slate-400 font-normal">&middot; <?= e($o['user_email']) ?></span></p>
                <p class="text-xs text-slate-500"><?= e($o['service_name']) ?> — <?= e($o['product_name']) ?> &middot; Order <?= e($o['order_no']) ?></p>
            </div>
            <span class="risk-pill risk-high flex-shrink-0">Score <?= (int)$o['fraud_score'] ?></span>
        </div>
        <div class="risk-bar mb-2"><i style="width:<?= (int)$o['fraud_score'] ?>%"></i></div>
        <p class="text-xs text-slate-500 mb-3"><?= e($o['fraud_reasons']) ?: 'No reasons recorded.' ?></p>
        <div class="flex items-center justify-between gap-2">
            <p class="text-sm font-bold text-slate-700">৳<?= number_format((float)$o['amount'], 2) ?></p>
            <div class="flex gap-2">
                <form method="POST"><input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>"><input type="hidden" name="fraud_action" value="reject">
                    <button type="submit" class="bg-rose-50 text-rose-600 px-3.5 py-2 rounded-lg text-xs font-bold hover:bg-rose-100 transition" onclick="return confirm('Reject and refund this order?')"><i class="fas fa-xmark mr-1"></i>Reject &amp; Refund</button></form>
                <form method="POST"><input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>"><input type="hidden" name="fraud_action" value="approve">
                    <button type="submit" class="bg-emerald-600 text-white px-3.5 py-2 rounded-lg text-xs font-bold hover:bg-emerald-700 transition"><i class="fas fa-check mr-1"></i>Approve &amp; Deliver</button></form>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<h3 class="font-display font-bold text-slate-700 text-sm mb-2 px-1"><i class="fas fa-eye text-amber-500 mr-1"></i> Watchlist — Orders (score 40+, last 14 days)</h3>
<div class="space-y-2 mb-6">
    <?php if (empty($watch_orders)): ?><div class="card p-6 text-center text-slate-400 text-sm">Nothing flagged.</div><?php endif; ?>
    <?php foreach ($watch_orders as $o): ?>
    <div class="card p-3 flex items-center justify-between gap-3">
        <div class="min-w-0">
            <p class="text-sm font-semibold text-slate-700 truncate"><?= e($o['user_name']) ?> — <?= e($o['service_name']) ?></p>
            <p class="text-[11px] text-slate-400 truncate"><?= e($o['fraud_reasons']) ?: '—' ?></p>
        </div>
        <span class="risk-pill <?= (int)$o['fraud_score'] >= $cfg['high'] ? 'risk-high' : 'risk-medium' ?> flex-shrink-0"><?= (int)$o['fraud_score'] ?></span>
    </div>
    <?php endforeach; ?>
</div>

<h3 class="font-display font-bold text-slate-700 text-sm mb-2 px-1"><i class="fas fa-eye text-amber-500 mr-1"></i> Watchlist — Deposits (score 40+, last 14 days)</h3>
<div class="space-y-2">
    <?php if (empty($watch_deposits)): ?><div class="card p-6 text-center text-slate-400 text-sm">Nothing flagged.</div><?php endif; ?>
    <?php foreach ($watch_deposits as $d): ?>
    <div class="card p-3 flex items-center justify-between gap-3">
        <div class="min-w-0">
            <p class="text-sm font-semibold text-slate-700 truncate"><?= e($d['user_name']) ?> — ৳<?= number_format((float)$d['amount_bdt'], 2) ?></p>
            <p class="text-[11px] text-slate-400 truncate"><?= e($d['fraud_reasons']) ?: '—' ?></p>
        </div>
        <span class="risk-pill <?= (int)$d['fraud_score'] >= $cfg['high'] ? 'risk-high' : 'risk-medium' ?> flex-shrink-0"><?= (int)$d['fraud_score'] ?></span>
    </div>
    <?php endforeach; ?>
</div>

<?php require 'includes/admin_footer.php'; ?>
