<?php
require 'config.php';

$order_no = trim((string)($_GET['order'] ?? $_POST['order'] ?? ''));
$order = null;
$not_found = false;

if ($order_no !== '' && !throttle_allowed('track', 30, 600)) { $order_no = ''; $not_found = true; }
if ($order_no !== '') {
    throttle_hit('track', 600);
    $stmt = db()->prepare("SELECT o.*, s.name AS service_name, p.name AS product_name, p.provider_pack
        FROM orders o JOIN services s ON s.id = o.service_id JOIN products p ON p.id = o.product_id
        WHERE o.order_no = ? LIMIT 1");
    $stmt->execute([$order_no]);
    $order = $stmt->fetch();
    if (!$order) $not_found = true;
}

$user = get_user();
require 'includes/header.php';

function mask_pid(string $pid): string {
    $len = mb_strlen($pid);
    if ($len <= 4) return str_repeat('*', $len);
    return mb_substr($pid, 0, 2) . str_repeat('*', max(2, $len - 4)) . mb_substr($pid, -2);
}
?>
<style>
    .track-hero { border-radius: 22px; padding: 22px 18px; background: linear-gradient(135deg,#0f172a,#1e293b);
        text-align: center; box-shadow: 0 16px 30px -16px rgba(15,23,42,.5); }
    .track-search { display: flex; gap: 8px; margin-top: 14px; }
    .track-search input { flex: 1; background: rgba(255,255,255,.08); border: 1px solid rgba(255,255,255,.2); color: #fff;
        border-radius: 12px; padding: 12px 14px; font-size: 13px; font-weight: 700; text-transform: uppercase; }
    .track-search input::placeholder { color: rgba(255,255,255,.4); text-transform: none; }
    .track-search button { background: #10b981; color: #fff; font-weight: 800; font-size: 12px; padding: 0 18px; border-radius: 12px; }
    .track-step { display: flex; gap: 12px; padding-bottom: 20px; position: relative; }
    .track-step:last-child { padding-bottom: 0; }
    .track-step::before { content: ''; position: absolute; left: 13px; top: 28px; bottom: 0; width: 2px; background: rgba(20,20,30,.1); }
    .track-step:last-child::before { display: none; }
    .track-dot { width: 28px; height: 28px; border-radius: 50%; flex-shrink: 0; display: flex; align-items: center; justify-content: center;
        font-size: 11px; z-index: 1; background: #e2e8f0; color: #94a3b8; }
    .track-dot.done { background: linear-gradient(135deg,#10b981,#059669); color: #fff; }
    .track-dot.failed { background: linear-gradient(135deg,#ef4444,#dc2626); color: #fff; }
    .track-step-title { font-size: 13px; font-weight: 800; color: #1b1d27; }
    .track-step-time { font-size: 10px; color: #94a3b8; margin-top: 1px; }
</style>

<section class="animate-fade-in">
    <div class="track-hero mb-4">
        <i class="fas fa-truck-fast text-3xl text-emerald-400 mb-2"></i>
        <h2 class="text-xl font-display font-extrabold text-white">Track Your Order</h2>
        <p class="text-xs text-white/60 mt-1">Check your order status anytime with your order number — no login needed</p>
        <form method="GET" class="track-search">
            <input type="text" name="order" value="<?= e($order_no) ?>" placeholder="e.g. SFT2510XXXX" required>
            <button type="submit"><i class="fas fa-magnifying-glass"></i></button>
        </form>
    </div>

    <?php if ($not_found): ?>
    <div class="glass rounded-2xl p-8 text-center text-slate-500 text-sm">
        <i class="fas fa-circle-question text-3xl text-slate-300 mb-2 block"></i>
        No order found with this order number. Please check the number again.
    </div>
    <?php elseif ($order): ?>
    <?php
        $label = sft_package_display_name((string)$order['service_name'], '', (string)$order['product_name'], (string)($order['provider_pack'] ?? ''));
        $is_failed = in_array($order['status'], ['failed', 'cancelled', 'refunded'], true);
        $is_paid = ($order['payment_status'] ?? '') === 'paid';
        $is_processing = in_array($order['status'], ['pending', 'processing'], true) && $is_paid;
        $is_completed = $order['status'] === 'completed';
    ?>
    <div class="glass rounded-2xl p-4 mb-4">
        <div class="flex justify-between items-start mb-1">
            <div>
                <p class="text-[11px] text-slate-400 font-bold">Order #<?= e($order['order_no']) ?></p>
                <h3 class="text-sm font-bold text-slate-700 mt-0.5"><?= e($label) ?></h3>
            </div>
            <?php
            $status_class = match($order['status']) {
                'completed' => 'bg-emerald-50 text-emerald-600',
                'pending', 'processing' => 'bg-amber-50 text-amber-600',
                'failed', 'cancelled' => 'bg-rose-50 text-rose-600',
                default => 'bg-slate-100 text-slate-500'
            };
            ?>
            <span class="text-[10px] font-bold px-2.5 py-1 rounded-full <?= $status_class ?>"><?= e(ucfirst($order['status'])) ?></span>
        </div>
        <?php if (!empty($order['player_id'])): ?>
        <p class="text-xs text-slate-500 mt-2">Player ID: <span class="font-bold text-slate-700"><?= e(mask_pid((string)$order['player_id'])) ?></span></p>
        <?php endif; ?>
        <p class="text-xs text-slate-500 mt-1">Order time: <?= date('d M Y, h:i A', strtotime($order['created_at'])) ?></p>
    </div>

    <div class="glass rounded-2xl p-5">
        <div class="track-step">
            <div class="track-dot done"><i class="fas fa-check"></i></div>
            <div><p class="track-step-title">Order Received</p><p class="track-step-time"><?= date('d M, h:i A', strtotime($order['created_at'])) ?></p></div>
        </div>
        <div class="track-step">
            <div class="track-dot <?= $is_paid ? 'done' : '' ?>"><i class="fas <?= $is_paid ? 'fa-check' : 'fa-clock' ?>"></i></div>
            <div><p class="track-step-title">Payment Confirmed</p><?php if (!empty($order['paid_at'])): ?><p class="track-step-time"><?= date('d M, h:i A', strtotime($order['paid_at'])) ?></p><?php endif; ?></div>
        </div>
        <div class="track-step">
            <div class="track-dot <?= $is_processing || $is_completed ? 'done' : ($is_failed ? 'failed' : '') ?>">
                <i class="fas <?= $is_failed ? 'fa-xmark' : (($is_processing || $is_completed) ? 'fa-check' : 'fa-clock') ?>"></i>
            </div>
            <div><p class="track-step-title"><?= $order['status'] === 'refunded' ? 'Payment Refunded' : ($is_failed ? 'Order Failed' : 'Processing') ?></p></div>
        </div>
        <div class="track-step">
            <div class="track-dot <?= $is_completed ? 'done' : '' ?>"><i class="fas <?= $is_completed ? 'fa-flag-checkered' : 'fa-clock' ?>"></i></div>
            <div><p class="track-step-title">Completed</p><?php if (!empty($order['completed_at'])): ?><p class="track-step-time"><?= date('d M, h:i A', strtotime($order['completed_at'])) ?></p><?php endif; ?></div>
        </div>
    </div>

    <div class="mt-4 text-center">
        <button type="button" onclick="navigator.share ? navigator.share({title:'Order Tracking', url: window.location.href}) : (navigator.clipboard.writeText(window.location.href), window.Swal && Swal.fire({icon:'success',title:'Link copied',timer:1200,showConfirmButton:false}))" class="text-xs font-bold text-emerald-600"><i class="fas fa-share-nodes mr-1"></i> Share this tracking link</button>
    </div>
    <?php endif; ?>
</section>

<?php require 'includes/footer.php'; ?>
