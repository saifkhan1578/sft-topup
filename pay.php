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
        if ($method === 'usdt') $res = pay_request_start_usdt($pay_code, $payer, $token);
        else                    $res = pay_request_start_payment($pay_code, $payer, $token);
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

$usdt_ok = false; $usdt_amount = 0.0; $usdt_why = '';
if ($pr && $state === 'ok') { try { [$usdt_ok, $usdt_amount, $usdt_why] = pay_request_usdt_quote($pr); } catch (Throwable $e) { $usdt_ok = false; } }
$contacts = sft_pay_contacts();
$wa_link = $contacts['wa'];
$wa_has = $wa_link !== '';
$tg_link = $contacts['tg'];
$wa_text = "আসসালামু আলাইকুম, পে-লিংকে পেমেন্ট ভেরিফাই নিয়ে সমস্যা হচ্ছে।\nলিংক কোড: " . $pay_code . ($pr ? "\nঅর্ডার: " . (string)$pr['order_no'] . "\nপরিমাণ: ৳" . number_format((float)$pr['amount_bdt'], 2) : '');
$wa_url = $wa_has ? sft_help_wa_url($wa_link, $wa_text) : '';
$pick = (isset($_POST['method']) && strtolower((string)$_POST['method']) === 'usdt' && $usdt_ok) ? 'usdt' : 'bdt';

require 'includes/header.php';
?>
<style>
    .pr-hero { position:relative; overflow:hidden; border-radius:26px; padding:22px 18px; color:#fff; text-align:center;
        background:linear-gradient(135deg,#0f766e,#059669 45%,#7c3aed); box-shadow:0 26px 46px -24px rgba(15,118,110,.7); }
    .pr-hero i.pr-ic { font-size:34px; display:block; margin-bottom:8px; animation:prBob 2s ease-in-out infinite; }
    @keyframes prBob { 0%,100%{ transform:translateY(0) rotate(-4deg);} 50%{ transform:translateY(-7px) rotate(4deg);} }
    @media (prefers-reduced-motion: reduce) { .pr-hero i.pr-ic { animation:none; } }
    .pr-what { display:flex; align-items:center; gap:12px; background:rgba(255,255,255,.16); border-radius:16px; padding:10px 12px; margin-top:14px; text-align:left; }
    .pr-what img { width:52px; height:52px; border-radius:12px; object-fit:cover; background:rgba(255,255,255,.2); flex-shrink:0; }
    .pr-wa { flex-wrap:wrap; display:flex; align-items:center; gap:10px; border-radius:16px; padding:11px 13px; margin-bottom:12px; font-size:12.5px; font-weight:700; line-height:1.5;
        background:#ecfdf5; border:1px solid #a7f3d0; color:#065f46; }
    html[data-theme="dark"] .pr-wa { background:rgba(16,185,129,.12); border-color:rgba(16,185,129,.35); color:#a7f3d0; }
    .pr-wa i.fa-whatsapp { font-family:'Font Awesome 6 Brands'; font-style:normal; font-weight:400; font-size:26px; color:#16a34a; flex:none; }
    .pr-wa span { flex:1 1 150px; min-width:0; }
    .pr-wa a:first-of-type { margin-left:auto; }
    .pr-wa a { flex:none; background:#16a34a; color:#fff; text-decoration:none; font-weight:800; font-size:12px; padding:8px 13px; border-radius:11px; }
    .pr-opts { display:grid; grid-template-columns:1fr 1fr; gap:10px; margin:2px 0 14px; }
    .pr-opt { position:relative; display:block; cursor:pointer; }
    .pr-opt input { position:absolute; opacity:0; pointer-events:none; }
    .pr-opt .box { display:flex; flex-direction:column; gap:2px; border:2px solid #e2e8f0; border-radius:16px; padding:11px 12px; background:#fff; transition:border-color .15s, box-shadow .15s; min-height:78px; }
    html[data-theme="dark"] .pr-opt .box { background:#111b17; border-color:rgba(255,255,255,.12); color:#e8f3ee; }
    .pr-opt input:checked + .box { border-color:#059669; box-shadow:0 0 0 3px rgba(5,150,105,.18); }
    .pr-opt input:disabled + .box { opacity:.5; cursor:not-allowed; }
    .pr-opt .t { font-weight:800; font-size:13.5px; } .pr-opt .a { font-weight:800; font-size:16px; color:#059669; } .pr-opt .d { font-size:10.5px; color:#64748b; }
    .pr-opt .tag { position:absolute; top:-8px; right:10px; background:#059669; color:#fff; font-size:9.5px; font-weight:800; padding:2px 8px; border-radius:999px; }
</style>
<section class="animate-fade-in pt-2">
<?php if ($state === 'ok'): ?>
    <div class="pr-wa">
        <i class="fab fa-whatsapp"></i>
        <span><?= e($contacts['notice']) ?></span>
        <?php if ($wa_has): ?><a href="<?= e($wa_url) ?>" target="_blank" rel="noopener noreferrer">WhatsApp</a><?php endif; ?>
        <?php if ($tg_link !== ''): ?><a href="<?= e($tg_link) ?>" target="_blank" rel="noopener noreferrer" style="background:#229ed9;margin-left:<?= $wa_has ? '6px' : 'auto' ?>">Telegram</a><?php endif; ?>
    </div>
<?php endif; ?>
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
    <div class="pr-hero mb-4">
        <i class="fas fa-hand-holding-heart pr-ic"></i>
        <p class="text-xs uppercase tracking-wide" style="color:rgba(255,255,255,.8);">একটা ছোট সাহায্য চাই</p>
        <p class="font-display font-bold text-lg mt-1"><?= e($requester) ?> আপনাকে পেমেন্ট করতে বলেছে</p>
        <div class="pr-what">
            <img src="<?= e($game_img) ?>" alt="" onerror="this.src='assets/icon-192.png'">
            <div class="min-w-0">
                <p class="text-[11px]" style="color:rgba(255,255,255,.75);">গেম</p>
                <p class="font-bold text-base truncate"><?= e($game) ?></p>
                <p class="text-sm font-semibold"><?= e($pack) ?></p>
            </div>
            <div class="ml-auto text-right flex-shrink-0">
                <p class="text-[11px]" style="color:rgba(255,255,255,.75);">পরিমাণ</p>
                <p class="font-display font-bold text-xl" data-no-currency>৳<?= number_format((float)$pr['amount_bdt'], 2) ?></p>
            </div>
        </div>
        <?php if (!empty($pr['note'])): ?><p class="text-xs mt-3 italic" style="color:rgba(255,255,255,.92);">"<?= e($pr['note']) ?>"</p><?php endif; ?>
        <p class="text-[10px] mt-3" style="color:rgba(255,255,255,.7);">Player ID: <?= e(social_mask_tail((string)$pr['player_id'])) ?> · মেয়াদ <?= date('d M, h:i A', strtotime((string)$pr['expires_at'])) ?> পর্যন্ত</p>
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
    <form method="POST" class="glass rounded-2xl p-4" action="">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <label class="block text-xs font-bold text-slate-600 mb-1">আপনার নাম <span class="font-normal text-slate-400">(ঐচ্ছিক — <?= e($requester) ?> জানতে পারবে কে পে করল)</span></label>
        <input type="text" name="payer_name" maxlength="80" placeholder="যেমন: রাফির ভাইয়া" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 text-sm mb-3">
        <p class="block text-xs font-bold text-slate-600 mb-2">কিভাবে পেমেন্ট করবেন?</p>
        <div class="pr-opts">
            <label class="pr-opt">
                <input type="radio" name="method" value="bdt" <?= $pick === 'bdt' ? 'checked' : '' ?>>
                <span class="box"><span class="t">BDT ৳</span><span class="a" data-no-currency>৳<?= number_format((float)$pr['amount_bdt'], 2) ?></span><span class="d">বিকাশ, নগদ, রকেট, কার্ড</span></span>
                <span class="tag">সাজেস্টেড</span>
            </label>
            <label class="pr-opt">
                <input type="radio" name="method" value="usdt" <?= $pick === 'usdt' ? 'checked' : '' ?> <?= $usdt_ok ? '' : 'disabled' ?>>
                <span class="box"><span class="t">USDT ₮</span><span class="a"><?= $usdt_ok ? number_format($usdt_amount, 2) . ' USDT' : '—' ?></span><span class="d"><?= $usdt_ok ? 'ক্রিপ্টো (BEP20 / অটো ভেরিফাই)' : e($usdt_why ?: 'এখন চালু নেই') ?></span></span>
            </label>
        </div>
        <button type="submit" class="w-full btn-glow text-slate-800 py-3 rounded-xl font-bold text-sm" id="pr-pay-btn">
            <i class="fas fa-lock mr-1"></i> <span id="pr-pay-lbl" data-no-currency>৳<?= number_format((float)$pr['amount_bdt'], 2) ?> পেমেন্ট করুন</span>
        </button>
        <script>
        (function () {
            var lbl = document.getElementById('pr-pay-lbl');
            var bdt = <?= json_encode('৳' . number_format((float)$pr['amount_bdt'], 2) . ' পেমেন্ট করুন') ?>;
            var usdt = <?= json_encode(number_format($usdt_amount, 2) . ' USDT পেমেন্ট করুন') ?>;
            function sync() { var c = document.querySelector('input[name=method]:checked'); lbl.textContent = (c && c.value === 'usdt') ? usdt : bdt; }
            document.querySelectorAll('input[name=method]').forEach(function (r) { r.addEventListener('change', sync); });
            sync();
        })();
        </script>
        <p class="text-[11px] text-slate-400 text-center mt-3">লগইন বা অ্যাকাউন্ট লাগবে না। পেমেন্ট নিরাপদ গেটওয়ে দিয়ে হয়, আর টাকা কাটার পর <?= e($requester) ?>-এর অর্ডার নিজে থেকেই প্রসেস হয়ে যাবে।</p>
    </form>
    <?php endif; ?>
<?php endif; ?>
<?php if ($pr && $state !== 'paid') echo sft_pay_help_block($pr, $pay_code); ?>
</section>
<?php $hide_site_credit = true; require 'includes/footer.php'; ?>
