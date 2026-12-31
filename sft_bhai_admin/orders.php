<?php
require '../config.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_id'], $_POST['status'])) {
    verify_csrf();
    $order_id = (int)$_POST['order_id'];
    $allowed_status = ['pending', 'processing', 'completed', 'cancelled', 'failed'];
    $status = in_array($_POST['status'], $allowed_status, true) ? $_POST['status'] : '';
    $pdo = db();
    $message = '';
    $ok = false;
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT payment_status, refunded_at, fulfillment_status FROM orders WHERE id=? FOR UPDATE');
        $stmt->execute([$order_id]);
        $state = $stmt->fetch();
        if (!$state) {
            $message = 'Order not found.';
        } elseif ($status === '') {
            $message = 'Invalid order status.';
        } elseif ($status === 'completed' && (($state['payment_status'] ?? '') !== 'paid' || !empty($state['refunded_at']) || ($state['fulfillment_status'] ?? '') === 'refunded')) {
            // Never make an unpaid/refunded order look delivered. The old plain UPDATE
            // allowed a refunded order to become a free, double-settled completion.
            $message = 'Cannot complete this order: payment is not currently paid or the order was already refunded.';
        } else {
            if ($status === 'completed') {
                $stmt = $pdo->prepare("UPDATE orders SET status='completed', fulfillment_status='completed', completed_at=COALESCE(completed_at,NOW()) WHERE id=? AND payment_status='paid' AND refunded_at IS NULL AND fulfillment_status <> 'refunded'");
                $stmt->execute([$order_id]);
            } else {
                $stmt = $pdo->prepare('UPDATE orders SET status=? WHERE id=? AND refunded_at IS NULL');
                $stmt->execute([$status, $order_id]);
            }
            $ok = $stmt->rowCount() === 1;
            $message = $ok ? ('Order #' . $order_id . ' updated to ' . $status) : 'Order was not changed; it may have been refunded or changed by another request.';
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $message = 'Could not update the order safely.';
    }
    if ($ok && $status === 'completed') { try { growth_on_order_completed($order_id); } catch (Throwable $e) {} }
    flash_set($ok ? 'success' : 'error', $message);
    $redirect_url = 'orders.php' . (!empty($_GET['status']) ? '?status=' . urlencode($_GET['status']) : '');
    redirect($redirect_url);
}

// Fetch orders
$filter = $_GET['status'] ?? '';
$sql = "SELECT o.*, u.name as user_name, u.email as user_email, p.name as product_name, p.provider_pack, s.name as service_name, s.provider_game_code FROM orders o JOIN users u ON u.id = o.user_id JOIN products p ON p.id = o.product_id JOIN services s ON s.id = o.service_id";
$q = trim((string)($_GET['q'] ?? ''));
$where = []; $args = [];
if ($filter) { $where[] = 'o.status = ?'; $args[] = $filter; }
if ($q !== '') { $where[] = '(o.order_no LIKE ? OR o.player_id LIKE ? OR u.email LIKE ?)'; $like = '%' . $q . '%'; array_push($args, $like, $like, $like); }
if ($where) { $sql .= ' WHERE ' . implode(' AND ', $where); }
$sql .= " ORDER BY o.created_at DESC LIMIT 100";
$stmt = db()->prepare($sql);
$stmt->execute($args);
$orders = $stmt->fetchAll();

$page_title = 'Orders';
$page_icon = 'fa-cart-shopping';
require 'includes/admin_header.php';
?>

<!-- Search (also where the order QR "open in admin" button lands) -->
<form method="GET" class="flex gap-2 mb-3">
    <?php if ($filter): ?><input type="hidden" name="status" value="<?= e($filter) ?>"><?php endif; ?>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="অর্ডার নম্বর, প্লেয়ার আইডি বা ইমেইল দিয়ে খোঁজো" class="flex-1 min-w-0 px-3 py-2.5 rounded-xl border border-slate-200 text-sm">
    <button type="submit" class="px-4 rounded-xl bg-slate-800 text-white text-sm font-bold"><i class="fas fa-magnifying-glass"></i></button>
</form>
<!-- Filter -->
<div class="flex gap-2 mb-5 flex-wrap">
    <a href="orders.php" class="px-3.5 py-1.5 rounded-full text-xs font-bold no-underline <?= !$filter ? 'btn-glow text-[#ffffff]' : 'bg-white border border-slate-200 text-slate-600' ?>">All</a>
    <a href="orders.php?status=pending" class="px-3.5 py-1.5 rounded-full text-xs font-bold no-underline <?= $filter === 'pending' ? 'bg-amber-500 text-white' : 'bg-white border border-slate-200 text-slate-600' ?>">Pending</a>
    <a href="orders.php?status=processing" class="px-3.5 py-1.5 rounded-full text-xs font-bold no-underline <?= $filter === 'processing' ? 'bg-sky-500 text-white' : 'bg-white border border-slate-200 text-slate-600' ?>">Processing</a>
    <a href="orders.php?status=completed" class="px-3.5 py-1.5 rounded-full text-xs font-bold no-underline <?= $filter === 'completed' ? 'bg-emerald-500 text-white' : 'bg-white border border-slate-200 text-slate-600' ?>">Completed</a>
    <a href="orders.php?status=cancelled" class="px-3.5 py-1.5 rounded-full text-xs font-bold no-underline <?= $filter === 'cancelled' ? 'bg-rose-500 text-white' : 'bg-white border border-slate-200 text-slate-600' ?>">Cancelled</a>
</div>

<!-- Orders List -->
<div class="space-y-3">
    <?php if (empty($orders)): ?>
    <div class="card p-8 text-center text-slate-400">No orders found</div>
    <?php endif; ?>
    <?php foreach ($orders as $order): ?>
    <?php $admin_product_label = sft_package_display_name((string)($order['service_name'] ?? ''), (string)($order['provider_game_code'] ?? ''), (string)($order['product_name'] ?? ''), (string)($order['provider_pack'] ?? '')); ?>
    <div class="card p-4">
        <div class="flex justify-between items-start mb-2 gap-3">
            <div class="min-w-0">
                <p class="font-semibold text-slate-800 text-sm truncate"><?= e($order['service_name']) ?> — <?= e($admin_product_label) ?></p>
                <p class="text-xs text-slate-400 mt-0.5"><?= e($order['user_name']) ?> (<?= e($order['user_email']) ?>)</p>
                <p class="text-xs text-slate-400 mt-1">Order: <?= e($order['order_no']) ?> &middot; Player ID: <b class="text-slate-600"><?= e($order['player_id']) ?></b><?php if (!empty($order['server_id'])): ?> &middot; Server: <b class="text-slate-600"><?= e($order['server_id']) ?></b><?php endif; ?></p>
                <?php $order_currency = currency_name((string)($order['payment_currency'] ?? 'BDT')); ?>
                <p class="text-xs text-slate-400">Payment: <b><?= e($order['payment_status'] ?? 'unknown') ?></b> &middot; Provider: <b><?= e($order['provider_status'] ?? 'not submitted') ?></b> &middot; Gateway: <?= e(money((float)($order['payment_amount'] ?? $order['amount']), $order_currency)) ?> &middot; Cost: ৳<?= number_format((float)($order['total_cost_bdt'] ?? 0), 2) ?> &middot; Profit: <b class="<?= (float)($order['gross_profit'] ?? 0) >= 0 ? 'text-emerald-600' : 'text-rose-600' ?>">৳<?= number_format((float)($order['gross_profit'] ?? 0), 2) ?></b></p>
                <?php if (!empty($order['provider_last_error'])): ?><p class="mt-1 text-xs text-rose-600 break-words"><b>Provider response:</b> <?= e($order['provider_last_error']) ?></p><?php endif; ?>
                <p class="text-xs text-slate-400"><?= date('d M Y, h:i A', strtotime($order['created_at'])) ?></p>
            </div>
            <p class="text-lg font-display font-bold text-gold-600 flex-shrink-0"><?= e(money((float)($order['payment_amount'] ?? $order['amount']), $order_currency, 2)) ?></p>
        </div>
        <form method="POST" class="flex items-center gap-2 mt-3 pt-3 border-t border-slate-100">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
            <select name="status" class="flex-1 border border-slate-200 rounded-lg px-3 py-2 text-sm">
                <option value="pending" <?= $order['status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                <option value="processing" <?= $order['status'] === 'processing' ? 'selected' : '' ?>>Processing</option>
                <option value="completed" <?= $order['status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
                <option value="cancelled" <?= $order['status'] === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                <option value="failed" <?= $order['status'] === 'failed' ? 'selected' : '' ?>>Failed</option>
            </select>
            <button type="submit" class="btn-glow text-[#ffffff] px-4 py-2 rounded-lg text-sm font-semibold">Update</button>
        </form>
        <div class="flex flex-wrap gap-2 mt-2">
            <?php foreach ([['submit','Submit to provider'],['recheck','Recheck Provider'],['refund',($order['payment_method'] ?? '') === 'gateway' ? 'Mark gateway refund done' : 'Refund to Wallet']] as [$action,$label]): ?>
            <form method="POST" action="order-action.php" class="inline" onsubmit="return <?= $action === 'refund' ? 'confirm(\'Refund this order to the customer wallet?\')' : 'true' ?>">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="order_id" value="<?= $order['id'] ?>"><input type="hidden" name="provider_action" value="<?= $action ?>">
                <button type="submit" class="text-xs px-3 py-1.5 rounded-lg font-semibold <?= $action === 'refund' ? 'bg-rose-50 text-rose-600' : 'bg-sapphire-50 text-sapphire-600' ?>"><?= $label ?></button>
            </form>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<?php require 'includes/admin_footer.php'; ?>
