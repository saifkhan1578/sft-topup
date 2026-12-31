<?php
// Order receipt opened by scanning an order's QR.   Link:  /o/CODE   (or order-verify.php?c=CODE)
//
// Every finished order (completed / cancelled / failed / refunded) has its own secret code, shown as a
// QR in Order History. This page proves what happened to that one order, so "I paid but got nothing"
// can be settled by a single scan.
//
// Visitors see : game, package, status, date, last 4 characters of the player ID, order number, buyer first name.
// Admin (logged in to the admin panel) additionally sees: full player ID, amount, buyer name/e-mail,
//                payment/fulfilment state and a shortcut to the order in the admin panel.
// Never shown  : phone, balance, voucher codes, gateway or provider references.
require 'config.php';
// The link looks like /o/CODE, so relative URLs (css, images, links) need an absolute base.
define('SFT_BASE_HREF', rtrim(SITE_URL, '/') . '/');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

$code = (string)($_GET['c'] ?? '');
$is_admin = !empty($_SESSION['admin_id']);
$throttled = false;
$o = null;
// Only wrong codes count towards the limit, so real visitors on a busy mobile-network IP are never
// blocked while somebody guessing codes is stopped quickly.
if (!throttle_allowed('order_verify_miss', 30, 600)) {
    $throttled = true;
} else {
    try { $o = order_verify_data($code); }
    catch (Throwable $e) { error_log('order-verify: ' . $e->getMessage()); $o = null; }
    if (!$o) throttle_hit('order_verify_miss', 600);
}
$view = $o ? order_status_view($o['status']) : ['label' => '', 'kind' => 'wait', 'note' => ''];

require 'includes/header.php';
?>
<style>
    .ov-card { border-radius:26px; overflow:hidden; background:rgba(255,255,255,.92); border:1px solid rgba(100,116,139,.18); box-shadow:0 26px 46px -30px rgba(15,23,42,.8); }
    .ov-head { padding:22px 18px 20px; text-align:center; color:#fff; }
    .ov-head.ok { background:radial-gradient(90% 120% at 50% 0%, #34d399, transparent 70%), linear-gradient(135deg,#064e3b,#047857); }
    .ov-head.bad { background:radial-gradient(90% 120% at 50% 0%, #fb7185, transparent 70%), linear-gradient(135deg,#4c0519,#be123c); }
    .ov-head.wait { background:radial-gradient(90% 120% at 50% 0%, #fbbf24, transparent 70%), linear-gradient(135deg,#78350f,#b45309); }
    .ov-seal { width:70px; height:70px; margin:0 auto 10px; border-radius:50%; display:grid; place-items:center; font-size:30px; background:rgba(255,255,255,.18); border:2px solid rgba(255,255,255,.55); }
    .ov-st { font:800 24px 'Sora',sans-serif; letter-spacing:-.02em; }
    .ov-note { margin-top:4px; font-size:12px; opacity:.85; }
    .ov-body { padding:6px 16px 4px; }
    .ov-row { display:flex; justify-content:space-between; gap:12px; padding:11px 0; border-bottom:1px dashed rgba(100,116,139,.28); font-size:13px; }
    .ov-row:last-child { border-bottom:0; }
    .ov-row span { color:#64748b; font-weight:600; flex:none; }
    .ov-row b { color:#0f172a; text-align:right; word-break:break-word; }
    .ov-foot { padding:12px 16px 16px; text-align:center; font-size:11px; color:#64748b; line-height:1.6; }
    .ov-admin { margin:0 16px 16px; padding:12px; border-radius:16px; background:#eef2ff; border:1px solid #c7d2fe; }
    .ov-admin h4 { font-size:11px; font-weight:800; color:#4338ca; letter-spacing:.05em; margin-bottom:4px; }
    .ov-admin .ov-row { padding:7px 0; font-size:12px; }
    html[data-theme="dark"] .ov-card { background:rgba(18,27,24,.92); border-color:rgba(255,255,255,.1); }
    html[data-theme="dark"] .ov-row b { color:#e8f3ee; }
    html[data-theme="dark"] .ov-admin { background:rgba(79,70,229,.16); border-color:rgba(165,180,252,.35); }
</style>
<section class="animate-fade-in pt-2">
<?php if ($throttled): ?>
    <div class="glass rounded-2xl p-8 text-center">
        <i class="fas fa-hourglass-half text-4xl text-amber-500 mb-3"></i>
        <p class="font-bold text-slate-800 text-lg mb-1">কিছুক্ষণ পর আবার চেষ্টা করো</p>
        <p class="text-sm text-slate-500">অনেকবার ভুল লিংক খোলা হয়েছে।</p>
    </div>
<?php elseif (!$o): ?>
    <div class="glass rounded-2xl p-8 text-center">
        <i class="fas fa-circle-question text-4xl text-slate-400 mb-3"></i>
        <p class="font-bold text-slate-800 text-lg mb-1">এই অর্ডার খুঁজে পাওয়া যায়নি</p>
        <p class="text-sm text-slate-500">QR বা লিংকটা ঠিক আছে কিনা দেখো। কপি করার সময় অক্ষর বাদ পড়তে পারে।</p>
        <a href="index.php" class="inline-flex mt-4 px-4 py-2.5 rounded-xl btn-glow text-slate-800 text-xs font-bold no-underline"><i class="fas fa-gamepad mr-1.5"></i> হোমে যাও</a>
    </div>
<?php else:
    $icon = $view['kind'] === 'ok' ? 'fa-check' : ($view['kind'] === 'bad' ? 'fa-xmark' : 'fa-clock');
    $uid_show = $o['player_id'] === '' ? '' : ($is_admin ? $o['player_id'] : social_mask_tail($o['player_id'], 4));
?>
    <div class="ov-card">
        <div class="ov-head <?= e($view['kind']) ?>">
            <div class="ov-seal"><i class="fas <?= e($icon) ?>"></i></div>
            <div class="ov-st"><?= e($view['label']) ?></div>
            <div class="ov-note"><?= e($view['note']) ?></div>
        </div>
        <div class="ov-body">
            <div class="ov-row"><span>গেম</span><b><?= e($o['game']) ?></b></div>
            <div class="ov-row"><span>প্যাকেজ</span><b><?= e($o['package']) ?></b></div>
            <?php if ($uid_show !== ''): ?><div class="ov-row"><span>প্লেয়ার আইডি</span><b><?= e($uid_show) ?></b></div><?php endif; ?>
            <div class="ov-row"><span>অর্ডার নম্বর</span><b><?= e($o['order_no']) ?></b></div>
            <div class="ov-row"><span>তারিখ</span><b><?= e(date('d M Y, h:i A', strtotime($o['created_at']))) ?></b></div>
            <div class="ov-row"><span>ক্রেতা</span><b><?= e($o['buyer']) ?></b></div>
        </div>
        <?php if ($is_admin): ?>
        <div class="ov-admin">
            <h4><i class="fas fa-user-shield mr-1"></i> শুধু অ্যাডমিন দেখছে</h4>
            <div class="ov-row"><span>ক্রেতা</span><b><?= e($o['buyer_full']) ?> (<?= e($o['buyer_email']) ?>)</b></div>
            <div class="ov-row"><span>টাকা</span><b><?= e(money($o['amount'], 'BDT', 2)) ?></b></div>
            <div class="ov-row"><span>পেমেন্ট / ডেলিভারি</span><b><?= e($o['payment_status']) ?> / <?= e($o['fulfillment_status']) ?></b></div>
            <?php if ($o['server_id'] !== ''): ?><div class="ov-row"><span>সার্ভার</span><b><?= e($o['server_id']) ?></b></div><?php endif; ?>
            <?php if ($o['char_name'] !== ''): ?><div class="ov-row"><span>ক্যারেক্টার</span><b><?= e($o['char_name']) ?></b></div><?php endif; ?>
            <a href="<?= e(admin_url('orders.php?q=' . rawurlencode($o['order_no']))) ?>" class="block text-center mt-2 py-2.5 rounded-xl bg-indigo-600 text-white text-xs font-bold no-underline"><i class="fas fa-up-right-from-square mr-1"></i> অ্যাডমিন প্যানেলে অর্ডার খোলো</a>
        </div>
        <?php endif; ?>
        <div class="ov-foot">
            <i class="fas fa-shield-halved text-emerald-500 mr-1"></i> এটি <?= e(get_setting('site_name', 'SFT TOPUP')) ?>-এর রেকর্ডে থাকা আসল অর্ডার।<br>
            ফোন, ব্যালেন্স বা ভাউচার কোড এই পেজে দেখানো হয় না।
        </div>
    </div>
<?php endif; ?>
</section>
<?php $hide_site_credit = true; require 'includes/footer.php'; ?>
