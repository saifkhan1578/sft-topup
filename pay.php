<?php
// Public "your friend asked you to pay" page. No login needed: the friend only
// sees the game, the package, the price and the LAST 4 characters of the player
// ID, then pays in BDT (bKash / Nagad / Rocket / card via the gateway) or in USDT (on-chain).
require 'config.php';
// The link looks like /pay/CODE, so every relative URL on this page (css, images,
// links) needs an absolute base, otherwise it would resolve to /pay/index.php etc.
define('SFT_BASE_HREF', rtrim(SITE_URL, '/') . '/');
$pay_code = (string)($_GET['c'] ?? '');

$pr = pay_request_get_by_code($pay_code);

if (empty($_SESSION['payreq_token'])) $_SESSION['payreq_token'] = bin2hex(random_bytes(16));
$token = (string)$_SESSION['payreq_token'];

// Back from the gateway with "Cancel": free the slot again for this same browser.
if ($pr && !empty($_GET['cancelled'])) { pay_request_release_slot($pay_code, $token); $pr = pay_request_get_by_code($pay_code); }

$state = 'ok';
if (!$pr) $state = 'missing';
elseif ($pr['status'] === 'paid' || $pr['order_payment_status'] === 'paid') $state = 'paid';
elseif ($pr['status'] === 'cancelled') $state = 'cancelled';
elseif ($pr['status'] === 'expired' || strtotime((string)$pr['expires_at']) < time()) $state = 'expired';
elseif ((int)$pr['product_active'] !== 1) $state = 'unavailable';

$error = '';
if ($state === 'ok' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!throttle_allowed('payreq_pay', 15, 600)) {
        $error = 'অনেকবার চেষ্টা করা হয়েছে। কিছুক্ষণ পর আবার চেষ্টা করুন।';
    } else {
        throttle_hit('payreq_pay', 600);
        $method = strtolower((string)($_POST['method'] ?? 'bdt'));
        $payer = (string)($_POST['payer_name'] ?? '');
        $res = pay_request_start_payment($pay_code, $payer, $token); // SFT PAY gateway only (Binance inside checkout)
        if (!empty($res['success'])) { header('Location: ' . $res['url']); exit; }
        $error = (string)($res['message'] ?? 'পেমেন্ট শুরু করা যায়নি।');
        $pr = pay_request_get_by_code($pay_code);
    }
}

$requester = $pr ? social_first_name((string)$pr['requester_name']) : '';
$game = $pr ? (string)$pr['service_name'] : '';
$pack = $pr ? sft_package_display_name($game, (string)($pr['provider_game_code'] ?? ''), (string)$pr['product_name'], (string)($pr['provider_pack'] ?? '')) : '';
$game_img = $pr ? (img_src($pr['service_image'] ?? null, $pr['provider_image'] ?? null, (string)($pr['provider_game_code'] ?? '')) ?: 'assets/icon-192.png') : 'assets/icon-192.png';
$busy = $pr && $pr['status'] === 'paying' && !empty($pr['paying_started_at']) && ($pr['paying_token'] ?? '') !== $token
        && strtotime((string)$pr['paying_started_at']) > time() - PAYREQ_LOCK_MINUTES * 60;

$contacts = sft_pay_contacts();
$wa_link = $contacts['wa'];
$wa_has = $wa_link !== '';
$tg_link = $contacts['tg'];
$wa_text = "আসসালামু আলাইকুম, পে-লিংকে পেমেন্ট ভেরিফাই নিয়ে সমস্যা হচ্ছে।\nলিংক কোড: " . $pay_code . ($pr ? "\nঅর্ডার: " . (string)$pr['order_no'] . "\nপরিমাণ: ৳" . number_format((float)$pr['amount_bdt'], 2) : '');
$wa_url = $wa_has ? sft_help_wa_url($wa_link, $wa_text) : '';
$pick = 'bdt';

require 'includes/header.php';
?>
<style>
    .pr-ticket { border-radius:22px; background:#fff; color:#10241d; border:1px solid #dbe7e1; box-shadow:0 18px 36px -26px rgba(6,46,34,.55); margin-bottom:14px; }
    .pr-top { display:flex; align-items:center; gap:12px; padding:16px; border-radius:21px 21px 0 0; background:#065f46; color:#fff; }
    .pr-av { display:grid; place-items:center; flex:none; width:46px; height:46px; border-radius:50%; background:#fbbf24; color:#3b2a00; font-size:18px; }
    .pr-top b { display:block; font-size:16px; line-height:1.4; } .pr-top small { display:block; font-size:12px; opacity:.85; }
    .pr-item { display:flex; align-items:center; gap:12px; padding:14px 16px; }
    .pr-item img { width:56px; height:56px; flex:none; border-radius:14px; object-fit:cover; }
    .pr-item div { min-width:0; overflow-wrap:anywhere; }
    .pr-cut { position:relative; border-top:2px dashed #cbdcd3; margin:0 16px; }
    .pr-total { text-align:center; padding:14px 16px 16px; }
    .pr-total strong { display:block; font-size:36px; line-height:1.2; color:#047857; }
    .pr-muted { font-size:12px; color:#647a71; }
    .pr-note { margin:0 16px 12px; padding:10px 12px; border-radius:12px; background:#fef7e0; color:#6b4e00; font-size:13px; overflow-wrap:anywhere; }
    .pr-form { border-radius:22px; background:#fff; border:1px solid #dbe7e1; padding:16px; color:#10241d; }
    .pr-form input[type="text"] { width:100%; padding:12px; margin:6px 0 12px; border-radius:12px; border:1.5px solid #cbdcd3; background:transparent; color:inherit; font-size:14px; }
    .pr-methods { display:flex; flex-wrap:wrap; gap:6px; margin-bottom:12px; }
    .pr-methods span { padding:5px 10px; border-radius:999px; background:#eef6f2; color:#1f4d3d; font-size:11.5px; font-weight:700; }
    .pr-pay { width:100%; min-height:52px; border:0; border-radius:15px; background:#047857; color:#fff; font-weight:800; font-size:16px; cursor:pointer; }
    html[data-theme="dark"] .pr-ticket, html[data-theme="dark"] .pr-form { background:#111b17; color:#e8f3ee; border-color:rgba(255,255,255,.12); }
    html[data-theme="dark"] .pr-muted { color:#9bb5aa; }
    html[data-theme="dark"] .pr-total strong { color:#34d399; }
    html[data-theme="dark"] .pr-methods span { background:#1b2b24; color:#cde5da; }
    .pr-wa { flex-wrap:wrap; display:flex; align-items:center; gap:10px; border-radius:16px; padding:11px 13px; margin-bottom:12px; font-size:12.5px; font-weight:700; line-height:1.5;
        background:#ecfdf5; border:1px solid #a7f3d0; color:#065f46; }
    html[data-theme="dark"] .pr-wa { background:rgba(16,185,129,.12); border-color:rgba(16,185,129,.35); color:#a7f3d0; }
    .pr-wa i.fa-whatsapp { font-family:'Font Awesome 6 Brands'; font-style:normal; font-weight:400; font-size:26px; color:#16a34a; flex:none; }
    .pr-wa span { flex:1 1 150px; min-width:0; }
    .pr-wa a:first-of-type { margin-left:auto; }
    .pr-wa a { flex:none; background:#16a34a; color:#fff; text-decoration:none; font-weight:800; font-size:12px; padding:8px 13px; border-radius:11px; }
</style>
<section class="animate-fade-in pt-2">
<?php if ($state !== 'ok'): ?>
    <div class="glass rounded-2xl p-8 text-center">
        <?php if ($state === 'paid'): ?>
            <i class="fas fa-circle-check text-5xl text-emerald-500 mb-3"></i>
            <p class="font-bold text-slate-800 text-lg mb-1">পেমেন্ট হয়ে গেছে ✅</p>
            <p class="text-sm text-slate-500">এই অর্ডারের টাকা আগেই দেওয়া হয়েছে। ধন্যবাদ!</p>
        <?php elseif ($state === 'expired'): ?>
            <i class="fas fa-hourglass-end text-5xl text-amber-400 mb-3"></i>
            <p class="font-bold text-slate-800 text-lg mb-1">লিংকের মেয়াদ শেষ</p>
            <p class="text-sm text-slate-500"><?= e($requester ?: 'আপনার বন্ধু') ?>-কে নতুন লিংক পাঠাতে বলুন।</p>
        <?php elseif ($state === 'cancelled'): ?>
            <i class="fas fa-ban text-5xl text-rose-400 mb-3"></i>
            <p class="font-bold text-slate-800 text-lg mb-1">এই অনুরোধ বাতিল করা হয়েছে</p>
            <p class="text-sm text-slate-500">এখন আর পেমেন্ট করার দরকার নেই।</p>
        <?php elseif ($state === 'unavailable'): ?>
            <i class="fas fa-box-open text-5xl text-amber-400 mb-3"></i>
            <p class="font-bold text-slate-800 text-lg mb-1">প্যাকেজটি এখন নেই</p>
            <p class="text-sm text-slate-500">এই প্যাকেজটি বর্তমানে পাওয়া যাচ্ছে না। বন্ধুকে অন্য প্যাকেজ বেছে নিতে বলুন।</p>
        <?php else: ?>
            <i class="fas fa-circle-exclamation text-5xl text-rose-400 mb-3"></i>
            <p class="font-bold text-slate-800 text-lg mb-1">লিংকটি পাওয়া যায়নি</p>
            <p class="text-sm text-slate-500">লিংকটি ঠিকভাবে কপি হয়েছে কিনা দেখুন।</p>
        <?php endif; ?>
        <a href="index.php" class="inline-block mt-5 text-sm font-bold text-emerald-600 no-underline">← হোমে যান</a>
    </div>
<?php else: ?>
    <div class="pr-ticket">
        <div class="pr-top">
            <span class="pr-av"><i class="fas fa-hand-holding-heart"></i></span>
            <div class="min-w-0"><b><?= e($requester) ?> আপনাকে পেমেন্ট করতে বলেছে</b><small>লগইন ছাড়াই পে করতে পারবেন</small></div>
        </div>
        <div class="pr-item">
            <img src="<?= e($game_img) ?>" alt="" onerror="this.src='assets/icon-192.png'">
            <div><p class="font-bold"><?= e($game) ?></p><p class="text-sm font-semibold"><?= e($pack) ?></p><p class="pr-muted">Player ID: <?= e(social_mask_tail((string)$pr['player_id'])) ?></p></div>
        </div>
        <?php if (!empty($pr['note'])): ?><p class="pr-note"><i class="fas fa-comment-dots mr-1"></i> <?= e($pr['note']) ?></p><?php endif; ?>
        <div class="pr-cut"></div>
        <div class="pr-total">
            <span class="pr-muted">দিতে হবে</span>
            <strong data-no-currency>৳<?= number_format((float)$pr['amount_bdt'], 2) ?></strong>
            <span class="pr-muted"><i class="far fa-clock"></i> <?= date('d M, h:i A', strtotime((string)$pr['expires_at'])) ?> পর্যন্ত</span>
        </div>
    </div>

    <?php if ($error !== ''): ?>
    <div class="rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm font-semibold p-3 mb-3"><i class="fas fa-circle-exclamation mr-1"></i> <?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($busy): ?>
    <div class="glass rounded-2xl p-6 text-center">
        <i class="fas fa-user-clock text-4xl text-amber-400 mb-3"></i>
        <p class="font-bold text-slate-700 mb-1">অন্য একজন পেমেন্ট করছেন</p>
        <p class="text-sm text-slate-500">একই অর্ডারে দুইবার টাকা কাটা ঠেকাতে লিংকটি কিছুক্ষণের জন্য আটকানো আছে। <?= (int)PAYREQ_LOCK_MINUTES ?> মিনিট পর আবার চেষ্টা করুন।</p>
    </div>
    <?php else: ?>
    <form method="POST" class="pr-form" action="">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="method" value="bdt">
        <label class="text-sm font-bold" for="pr-name">আপনার নাম <span class="pr-muted">(ঐচ্ছিক)</span></label>
        <input type="text" id="pr-name" name="payer_name" maxlength="80" placeholder="যেমন: রাফির ভাইয়া">
        <div class="pr-methods"><span>বিকাশ</span><span>নগদ</span><span>রকেট</span><span>Binance</span></div>
        <button type="submit" class="pr-pay" id="pr-pay-btn"><i class="fas fa-lock mr-1"></i> <span id="pr-pay-lbl" data-no-currency>৳<?= number_format((float)$pr['amount_bdt'], 2) ?> পেমেন্ট করুন</span></button>
        <p class="pr-muted text-center mt-3">পেমেন্ট হলে <?= e($requester) ?>-এর অর্ডার প্রসেস শুরু হবে।</p>
    </form>
    <?php endif; ?>
<?php endif; ?>
<?php if ($state === 'ok'): ?>
    <div class="pr-wa">
        <i class="fab fa-whatsapp"></i>
        <span><?= e($contacts['notice']) ?></span>
        <?php if ($wa_has): ?><a href="<?= e($wa_url) ?>" target="_blank" rel="noopener noreferrer">WhatsApp</a><?php endif; ?>
        <?php if ($tg_link !== ''): ?><a href="<?= e($tg_link) ?>" target="_blank" rel="noopener noreferrer" style="background:#229ed9;margin-left:<?= $wa_has ? '6px' : 'auto' ?>">Telegram</a><?php endif; ?>
    </div>
<?php endif; ?>
<?php if ($pr && $state !== 'paid') echo sft_pay_help_block($pr, $pay_code); ?>
</section>
<?php $hide_site_credit = true; require 'includes/footer.php'; ?>
