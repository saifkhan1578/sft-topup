<?php
require 'config.php';
require_login();
usdt_payreq_schema_ready();   // adds deposits.target_order_id (friend-paid USDT orders)

$user = get_user();
$min_deposit_bdt = max(1, (float)get_setting('min_deposit', '10'));
$usd_rate = usd_rate(); $usdt_rate = usdt_rate();
$usdt_on = usdt_enabled();
$usdt_chain_cfg = usdt_chain_cfg(usdt_active_chain());
$usdt_net_label = (string)$usdt_chain_cfg['label'];     // e.g. "BNB Smart Chain (BEP20)"
$usdt_min = usdt_min_crypto();                           // crypto-only minimum (USDT); BDT keeps min_deposit

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $requested_currency = strtoupper(trim((string)($_POST['currency'] ?? 'BDT')));
    // USD is intentionally not offered here: crypto deposits are USDT on BSC.
    // Reject forged USD POSTs instead of silently treating USD as USDT.
    if ($requested_currency === 'USD') {
        flash_set('error', 'USD option is unavailable. Please select USDT and pay USDT on BNB Smart Chain (BEP20).');
        redirect('add-money.php');
    }
    $currency = currency_name($requested_currency);
    $rate = currency_rate($currency);
    $amount = round((float)($_POST['amount'] ?? 0), 2);
    $is_crypto_post = ($currency !== 'BDT' && usdt_enabled());
    if ($is_crypto_post)         $minimum = $usdt_min;                                  // USD/USDT paid on-chain: own minimum (default 5)
    elseif ($currency === 'BDT') $minimum = $min_deposit_bdt;
    else                         $minimum = round($min_deposit_bdt / $rate, 2);

    if ($amount <= 0 || $amount < $minimum) {
        flash_set('error', 'Minimum deposit is ' . money($minimum, $currency) . '.');
        redirect('add-money.php');
    }

    $amount_bdt = to_bdt($amount, $currency, $rate);

    // Do not create unlimited unpaid crypto pages. Reuse only the latest active
    // USDT deposit for the SAME requested amount. If the user changes 10 USDT
    // to 100 USDT, a new exact payment page is created instead of opening the
    // old 10 USDT page again.
    if ($currency === 'USDT' && usdt_enabled()) {
        $pending = db()->prepare("SELECT reference FROM deposits WHERE user_id=? AND currency='USDT' AND amount=? AND pay_method=? AND status='awaiting_payment' AND usdt_expires_ts >= ? AND target_order_id IS NULL ORDER BY id DESC LIMIT 1");
        $pending->execute([(int)$user['id'], number_format($amount, 2, '.', ''), USDT_METHOD, time() - USDT_GRACE]);
        $pending_ref = (string)$pending->fetchColumn();
        if ($pending_ref !== '') {
            redirect('usdt-pay.php?ref=' . urlencode($pending_ref));
        }

        // A new amount is allowed only five times in a rolling 15-minute
        // window. Reopening the same amount above does not consume a slot.
        $attempts = db()->prepare("SELECT COUNT(*) FROM deposits WHERE user_id=? AND currency='USDT' AND target_order_id IS NULL AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)");
        $attempts->execute([(int)$user['id']]);
        if ((int)$attempts->fetchColumn() >= 5) {
            $oldest_q = db()->prepare("SELECT MIN(created_at) FROM deposits WHERE user_id=? AND currency='USDT' AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)");
            $oldest_q->execute([(int)$user['id']]);
            $wait_seconds = max(1, ((int)strtotime((string)$oldest_q->fetchColumn()) + 900) - time());
            $wait_label = intdiv($wait_seconds, 60) . 'm ' . ($wait_seconds % 60) . 's';
            flash_set('error', 'USDT attempt limit reached. Please try again after ' . $wait_label . ' (১৫ মিনিটে সর্বোচ্চ ৫টি নতুন attempt)।');
            redirect('add-money.php');
        }
    }

    // ---- Coupon (deposit_bonus) ----
    $coupon_code = trim((string)($_POST['coupon_code'] ?? ''));
    $coupon_bonus = 0.0;
    if ($coupon_code !== '') {
        $validation = validate_coupon($coupon_code, 'deposit', (int)$user['id'], $amount_bdt);
        if (!$validation['valid']) {
            flash_set('error', $validation['message']);
            redirect('add-money.php');
        }
        $coupon_bonus = $validation['discount'];
        $coupon_code = $validation['coupon']['code'];
    }

    // Fraud Risk Score — checked before the money ever leaves the customer's
    // card/wallet. In observe-only mode (the default) nothing is blocked, the
    // score is just logged for Admin > Fraud Review and a Telegram alert is
    // sent on a high score. Enforcement only kicks in once turned on in Settings.
    $fraud = fraud_score_signal((int)$user['id'], $amount_bdt, 'deposit');
    $fraud_cfg = fraud_settings();
    if ($fraud_cfg['enforce'] && $fraud['level'] === 'high') {
        telegram_notify_admin("⚠️ <b>Deposit blocked (high risk)</b>\nUser: " . $user['name'] . " (#" . $user['id'] . ")\nAmount: ৳ " . number_format($amount_bdt, 2) . "\nScore: " . $fraud['score'] . "\nReasons: " . implode('; ', $fraud['reasons']));
        flash_set('error', 'This deposit could not be started right now. Please contact support so we can verify your account.');
        redirect('add-money.php');
    }

    $reference = 'DEP' . date('ymd') . strtoupper(bin2hex(random_bytes(6)));
    $stmt = db()->prepare("INSERT INTO deposits (user_id, amount, currency, amount_bdt, exchange_rate, reference, status, coupon_code, coupon_bonus, ip_address, fraud_score, fraud_reasons, created_at) VALUES (?, ?, ?, ?, ?, ?, 'awaiting_payment', ?, ?, ?, ?, ?, NOW())");
    $stmt->execute([$user['id'], $amount, $currency, $amount_bdt, $rate, $reference, $coupon_code ?: null, $coupon_bonus, fraud_client_ip(), $fraud['score'], implode('; ', $fraud['reasons'])]);
    if ($fraud['level'] === 'high') {
        telegram_notify_admin("⚠️ <b>High-risk deposit started</b>\nRef: " . $reference . "\nUser: " . $user['name'] . "\nAmount: ৳ " . number_format($amount_bdt, 2) . "\nScore: " . $fraud['score'] . "\nReasons: " . implode('; ', $fraud['reasons']) . "\n\n(Observe-only mode: not blocked.)");
    }

    // ---- USD / USDT -> on-chain USDT (EVM network chosen in Admin, default BEP20), auto-verified. BDT keeps using the Bangladeshi gateway. ----
    if ($currency !== 'BDT' && usdt_enabled()) {
        if (!throttle_allowed('usdt_create', 8, 3600)) {
            db()->prepare("UPDATE deposits SET status='rejected' WHERE reference=? AND status='awaiting_payment'")->execute([$reference]);
            flash_set('error', 'Too many USDT payments started. Please wait a while and try again.');
            redirect('add-money.php');
        }
        throttle_hit('usdt_create', 3600);
        $q = db()->prepare('SELECT id FROM deposits WHERE reference=? LIMIT 1'); $q->execute([$reference]);
        $dep_id = (int)$q->fetchColumn();
        usdt_attach($dep_id, $amount, false);
        redirect('usdt-pay.php?ref=' . urlencode($reference));
    }

    // The gateway is always charged a plain BDT amount, so the
    // gateway is always charged in BDT — amount/currency above are only
    // for what the user picked to display; amount_bdt is what's actually paid.
    $gw = gateway_create_payment([
        'amount_bdt'  => $amount_bdt,
        'name'        => $user['name'],
        'email'       => $user['email'],
        'phone'       => $user['phone'] ?? '',
        'order_ref'   => $reference,
        'success_url' => SITE_URL . '/success.php?deposit=' . urlencode($reference),
        'cancel_url'  => SITE_URL . '/cancel.php?deposit=' . urlencode($reference),
    ]);
    $response = $gw['raw'];
    if ($gw['success']) {
        // Remember the SFT PAY invoice id: the success page needs it to verify,
        // because the gateway appends no transaction id to the return URL.
        if (!empty($gw['raw']['_omnipay_invoice_id'])) { gateway_invoice_ref_save($reference, (string)$gw['raw']['_omnipay_invoice_id']); }
        header('Location: ' . $gw['url']);
        exit;
    }

    rupantor_log('deposit-create-failed:' . $reference, $response);
    db()->prepare("UPDATE deposits SET status='rejected' WHERE reference=? AND status='awaiting_payment'")->execute([$reference]);
    flash_set('error', 'Payment gateway error. Please try again later.');
    redirect('add-money.php');
}


require 'includes/header.php';

$dep_stmt = db()->prepare("SELECT * FROM deposits WHERE user_id = ? AND target_order_id IS NULL AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) ORDER BY created_at DESC LIMIT 200");
$dep_stmt->execute([$user['id']]);
$deposits = $dep_stmt->fetchAll();
?>
<style>
    #am-root { --g1:#059669; --g2:#0f766e; --p1:#7c3aed; --ink:#0f172a; }
    /* ---------- Hero wallet ---------- */
    .am-hero { position:relative; overflow:hidden; border-radius:26px; padding:20px 20px 18px; color:#fff; isolation:isolate;
        background:linear-gradient(135deg,#064e3b 0%,#0f766e 48%,#5b21b6 100%); box-shadow:0 26px 46px -24px rgba(15,118,110,.75); }
    .am-blob { position:absolute; border-radius:50%; filter:blur(34px); opacity:.55; z-index:-1; will-change:transform; }
    .am-blob.b1 { width:170px; height:170px; background:#34d399; top:-60px; left:-40px; animation:amFloatA 9s ease-in-out infinite; }
    .am-blob.b2 { width:190px; height:190px; background:#a855f7; bottom:-80px; right:-50px; animation:amFloatB 11s ease-in-out infinite; }
    @keyframes amFloatA { 50% { transform:translate(40px,26px); } }
    @keyframes amFloatB { 50% { transform:translate(-36px,-22px); } }
    .am-shine { position:absolute; inset:0; z-index:-1; pointer-events:none; overflow:hidden; border-radius:inherit; }
    .am-shine::after { content:''; position:absolute; top:-30%; bottom:-30%; width:46px; left:-80px; background:linear-gradient(90deg,transparent,rgba(255,255,255,.24),transparent); transform:rotate(18deg); animation:amShine 5.5s ease-in-out infinite; }
    @keyframes amShine { 0% { transform:translateX(0) rotate(18deg); } 55%,100% { transform:translateX(620px) rotate(18deg); } }
    .am-coin { position:absolute; top:0; width:24px; height:24px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:11px; color:#78350f;
        background:radial-gradient(circle at 30% 30%,#fde68a,#f59e0b); box-shadow:0 6px 12px -4px rgba(0,0,0,.4); opacity:0; animation:amCoin 6s ease-in infinite; will-change:transform,opacity; }
    .am-coin.c1 { right:16%; } .am-coin.c2 { right:7%; animation-delay:2s; } .am-coin.c3 { right:28%; animation-delay:4s; }
    @keyframes amCoin { 0% { transform:translateY(-20px) rotateY(0); opacity:0; } 14% { opacity:.95; } 80% { opacity:.9; } 100% { transform:translateY(130px) rotateY(540deg); opacity:0; } }
    .am-chip { display:inline-flex; align-items:center; gap:6px; padding:5px 11px; border-radius:999px; font-size:11px; font-weight:700; background:rgba(255,255,255,.15); border:1px solid rgba(255,255,255,.25); backdrop-filter:blur(6px); }
    .am-chip .dot { width:7px; height:7px; border-radius:50%; background:#4ade80; animation:amBlink 1.8s ease-in-out infinite; }
    @keyframes amBlink { 50% { transform:scale(1.7); opacity:.45; } }
    .am-balance { display:inline-block; transition:opacity .2s ease, transform .2s ease; letter-spacing:-.01em; }
    .am-balance.rolling { opacity:0; transform:translateY(8px); }

    /* ---------- Cards ---------- */
    .am-card { background:#fff; border:1px solid rgba(15,118,110,.10); border-radius:24px; padding:18px; box-shadow:0 18px 36px -28px rgba(15,23,42,.5); }
    .am-reveal { opacity:0; transform:translateY(18px); animation:amUp .6s cubic-bezier(.2,.8,.2,1) forwards; }
    .am-reveal.d1 { animation-delay:.07s; } .am-reveal.d2 { animation-delay:.15s; } .am-reveal.d3 { animation-delay:.23s; } .am-reveal.d4 { animation-delay:.31s; }
    @keyframes amUp { to { opacity:1; transform:none; } }
    .am-label { display:flex; align-items:center; gap:6px; margin-bottom:8px; font-size:11px; font-weight:800; letter-spacing:.06em; text-transform:uppercase; color:#64748b; }
    .am-label b { display:inline-flex; width:20px; height:20px; border-radius:50%; align-items:center; justify-content:center; font-size:10px; color:#fff; background:linear-gradient(135deg,#10b981,#0f766e); }

    /* ---------- Currency picker ---------- */
    .curr-pillbar { position:relative; display:flex; width:100%; gap:4px; background:#f1f5f4; border:1px solid rgba(15,118,110,.14); border-radius:18px; padding:4px; }
    .curr-pill { position:relative; z-index:2; flex:1 1 50%; min-width:0; text-align:center; padding:10px 4px 9px; border-radius:14px; cursor:pointer; user-select:none; color:#6b7c79; transition:color .25s ease,background .25s ease,box-shadow .25s ease; -webkit-tap-highlight-color:transparent; }
    .curr-pill .sym { display:block; font-size:19px; font-weight:900; line-height:1.1; transition:transform .35s cubic-bezier(.2,1.7,.4,1); }
    .curr-pill .cod { display:block; margin-top:2px; font-size:10.5px; font-weight:800; letter-spacing:.05em; }
    .curr-pill.active { color:#fff; background:linear-gradient(135deg,#10b981,#0f766e); box-shadow:0 10px 18px -8px rgba(15,118,110,.85); }
    .curr-pill.active .sym { transform:scale(1.22) rotate(-6deg); }
    .curr-indicator { display:none !important; }
    .am-rate { display:flex; align-items:center; gap:6px; margin-top:8px; font-size:11px; color:#64748b; }
    .am-rate i { color:#0f766e; animation:amSpinSlow 6s linear infinite; }
    @keyframes amSpinSlow { to { transform:rotate(360deg); } }

    /* ---------- Amount ---------- */
    .dep-amount-wrap { position:relative; border-radius:20px; transition:transform .2s ease; }
    .dep-amount-wrap::before { content:''; position:absolute; inset:-3px; border-radius:23px; z-index:0; opacity:0; transition:opacity .25s ease; background:linear-gradient(120deg,#10b981,#a855f7,#0ea5e9,#10b981); background-size:300% 300%; animation:amGrad 4s linear infinite; }
    .dep-amount-wrap:focus-within::before { opacity:1; }
    .dep-amount-wrap:focus-within { transform:scale(1.012); }
    @keyframes amGrad { to { background-position:300% 50%; } }
    .dep-amount-wrap input { position:relative; z-index:1; width:100%; font-size:28px !important; font-weight:800; letter-spacing:-.01em; border:1.5px solid #e2e8e6; background:#fff; border-radius:20px; padding:14px 46px 14px 48px !important; }
    .dep-amount-wrap input:focus { outline:none; border-color:transparent !important; }
    .dep-amount-symbol { position:absolute; z-index:2; left:16px; top:50%; transform:translateY(-50%); font-size:24px; font-weight:900; color:#94a3a1; transition:color .2s ease, transform .3s cubic-bezier(.2,1.7,.4,1); }
    .dep-amount-wrap:focus-within .dep-amount-symbol { color:#0f766e; transform:translateY(-50%) scale(1.15); }
    .dep-amount-wrap-check { position:absolute; z-index:2; right:16px; top:50%; color:#10b981; font-size:20px; opacity:0; transform:translateY(-50%) scale(.3); transition:opacity .2s ease, transform .4s cubic-bezier(.2,1.9,.4,1); pointer-events:none; }
    .dep-amount-wrap.is-valid .dep-amount-wrap-check { opacity:1; transform:translateY(-50%) scale(1); }
    .dep-amount-wrap.shake { animation:amShake .4s ease; }
    @keyframes amShake { 20%,60% { transform:translateX(-7px); } 40%,80% { transform:translateX(7px); } }
    .qa-chip { position:relative; overflow:hidden; background:#fff; border:1.5px solid #e2e8e6; color:#445a56; font-weight:800; padding:10px 0; border-radius:14px; font-size:13px; opacity:0; animation:amUp .4s ease forwards; transition:transform .15s ease, border-color .2s, background .2s, color .2s, box-shadow .2s; }
    .qa-chip:active { transform:scale(.92); }
    .qa-chip.picked { border-color:#0f766e; background:linear-gradient(135deg,#ecfdf5,#ccfbf1); color:#0f766e; box-shadow:0 10px 18px -12px rgba(15,118,110,.7); transform:scale(1.05); }
    .qa-chip .ripple { position:absolute; border-radius:50%; background:rgba(15,118,110,.28); transform:scale(0); animation:qaRipple .5s ease-out forwards; pointer-events:none; }
    @keyframes qaRipple { to { transform:scale(5); opacity:0; } }

    /* ---------- Coupon ---------- */
    .am-confetti { position:absolute; left:50%; top:50%; width:8px; height:8px; border-radius:2px; pointer-events:none; opacity:0; animation:amConf .9s ease-out forwards; }
    @keyframes amConf { 0% { transform:translate(0,0) rotate(0); opacity:1; } 100% { transform:translate(var(--x),var(--y)) rotate(var(--r)); opacity:0; } }

    /* ---------- Summary ---------- */
    .am-summary { border-radius:18px; padding:12px 15px; background:linear-gradient(135deg,#f0fdf4,#ecfeff); border:1px dashed rgba(15,118,110,.38); }
    .am-summary .row { display:flex; justify-content:space-between; align-items:center; font-size:12.5px; color:#475569; padding:3px 0; }
    .am-summary .row b { color:#0f172a; font-variant-numeric:tabular-nums; }
    .am-summary .total { margin-top:5px; padding-top:8px; border-top:1px dashed rgba(15,118,110,.38); font-size:14px; }
    .am-summary .total b { color:#0f766e; font-size:18px; }
    .am-bump { animation:amBump .35s ease; }
    @keyframes amBump { 40% { transform:scale(1.14); } }

    /* ---------- Pay button ---------- */
    .dep-submit { position:relative; overflow:hidden; width:100%; border:0; color:#fff; font-weight:800; border-radius:18px; padding:16px 0; font-size:15px; cursor:pointer;
        background:linear-gradient(120deg,#059669,#0f766e,#7c3aed,#059669) !important; background-size:300% 100% !important; animation:amBtn 6s linear infinite; box-shadow:0 20px 30px -16px rgba(15,118,110,.9) !important; transition:transform .15s ease; }
    .dep-submit:active { transform:scale(.97); }
    @keyframes amBtn { to { background-position:300% 0; } }
    .dep-submit::after { content:''; position:absolute; top:0; bottom:0; width:60px; left:-90px; background:linear-gradient(90deg,transparent,rgba(255,255,255,.38),transparent); transform:skewX(-20deg); animation:amBtnShine 3.2s ease-in-out infinite; }
    @keyframes amBtnShine { 0% { transform:translateX(0) skewX(-20deg); } 60%,100% { transform:translateX(560px) skewX(-20deg); } }
    .dep-submit .dep-submit-spinner { display:none; position:absolute; inset:0; align-items:center; justify-content:center; gap:8px; }
    .dep-submit.is-loading .dep-submit-label { opacity:0; }
    .dep-submit.is-loading .dep-submit-spinner { display:flex; }
    .am-trust { display:grid; grid-template-columns:repeat(3,1fr); gap:8px; margin-top:14px; }
    .am-trust div { text-align:center; padding:9px 4px; border-radius:14px; background:#f8fafc; border:1px solid #e2e8f0; font-size:10px; font-weight:700; color:#475569; }
    .am-trust i { display:block; font-size:16px; margin-bottom:3px; color:#0f766e; }
    .am-trust div:nth-child(1) i { animation:amPulse 2.2s ease-in-out infinite; }
    @keyframes amPulse { 50% { transform:scale(1.25); } }

    /* ---------- Confirm sheet ---------- */
    #dep-sheet { position:fixed; inset:0; z-index:80; display:none; align-items:flex-end; justify-content:center; background:rgba(6,10,20,.6); backdrop-filter:blur(3px); }
    #dep-sheet.show { display:flex; animation:amFade .25s ease; }
    @keyframes amFade { from { opacity:0; } }
    .dep-sheet-card { width:100%; max-width:480px; background:#fff; border-radius:28px 28px 0 0; padding:22px 20px calc(22px + env(safe-area-inset-bottom,0px)); transform:translateY(100%); animation:amSheet .45s cubic-bezier(.2,1.1,.3,1) forwards; }
    @keyframes amSheet { to { transform:none; } }
    .dep-sheet-grip { width:42px; height:5px; border-radius:5px; background:#e2e8f0; margin:-8px auto 14px; }
    .dep-sheet-amt { text-align:center; font-size:34px; font-weight:900; color:#0f766e; letter-spacing:-.02em; }
    .dep-sheet-row { display:flex; justify-content:space-between; padding:9px 0; border-bottom:1px dashed #e2e8f0; font-size:13px; color:#475569; }
    .dep-sheet-row:last-of-type { border-bottom:0; }
    .dep-sheet-row b { color:#0f172a; }
    .dep-sheet-cancel { width:100%; margin-top:8px; padding:12px; border-radius:16px; font-weight:800; font-size:13px; background:#f1f5f9; color:#475569; }
    #dep-overlay { position:fixed; inset:0; z-index:90; display:none; align-items:center; justify-content:center; background:rgba(6,10,20,.92); }
    #dep-overlay.show { display:flex; animation:amFade .25s ease; }
    .dep-overlay-card { text-align:center; color:#fff; padding:30px 28px; max-width:290px; }
    .dep-orbit { position:relative; width:84px; height:84px; margin:0 auto 18px; }
    .dep-ring { position:absolute; inset:0; border-radius:50%; border:3px solid rgba(255,255,255,.14); border-top-color:#34d399; border-right-color:#a855f7; animation:depSpin .9s linear infinite; }
    .dep-orbit i { position:absolute; inset:0; display:flex; align-items:center; justify-content:center; font-size:26px; color:#fbbf24; animation:amPulse 1.4s ease-in-out infinite; }
    @keyframes depSpin { to { transform:rotate(360deg); } }
    .dep-overlay-dots span { display:inline-block; animation:amBlink 1.2s infinite; }
    .dep-overlay-dots span:nth-child(2) { animation-delay:.2s; } .dep-overlay-dots span:nth-child(3) { animation-delay:.4s; }

    /* ---------- History ---------- */
    .dep-hist-row { position:relative; padding-left:12px !important; border-left:3px solid transparent; opacity:0; animation:amSlide .5s ease forwards; }
    @keyframes amSlide { from { opacity:0; transform:translateX(-14px); } to { opacity:1; transform:none; } }
    .dep-hist-row.st-paid { border-left-color:#10b981; } .dep-hist-row.st-pending { border-left-color:#f59e0b; } .dep-hist-row.st-rejected { border-left-color:#ef4444; }
    .dep-status-dot { width:7px; height:7px; border-radius:50%; display:inline-block; margin-right:5px; }
    .dep-status-dot.pending { background:#d97706; animation:amBlink 1.6s infinite; } .dep-status-dot.paid { background:#0f766e; } .dep-status-dot.rejected { background:#dc2626; }


    /* ================= COMPACT LAYOUT — small, close together, minimal scrolling ================= */
    .am-hero { padding:11px 15px; border-radius:18px; box-shadow:0 14px 26px -18px rgba(15,118,110,.8); }
    .am-hero-lbl { font-size:10px; font-weight:800; letter-spacing:.06em; text-transform:uppercase; color:rgba(255,255,255,.78); margin:0; }
    .am-hero .am-balance { font-size:1.55rem; line-height:1.15; margin:0; }
    .am-hero .am-chip { padding:3px 9px; font-size:10px; }
    .am-coin { width:18px; height:18px; font-size:9px; }
    .am-card { padding:12px; border-radius:18px; }
    .am-label { margin-bottom:5px; font-size:10px; gap:5px; }
    .am-label b { width:17px; height:17px; font-size:9px; }
    .am-rate-inline { margin-left:auto; text-transform:none; letter-spacing:0; font-size:10.5px; font-weight:700; color:#0f766e; }
    .curr-pillbar { border-radius:14px; padding:3px; }
    .curr-pill { padding:6px 2px; border-radius:11px; display:flex; align-items:center; justify-content:center; gap:5px; }
    .curr-pill .sym { display:inline; font-size:15px; }
    .curr-pill .cod { display:inline; margin:0; font-size:11px; }
    .curr-pill.active .sym { transform:scale(1.15) rotate(-6deg); }
    .curr-indicator { top:3px; bottom:3px; left:3px; width:calc(33.333% - 2px); border-radius:11px; }
    .dep-amount-wrap { border-radius:15px; }
    .dep-amount-wrap::before { border-radius:18px; }
    .dep-amount-wrap input { font-size:20px !important; padding:8px 40px 8px 38px !important; border-radius:15px; }
    .dep-amount-symbol { left:13px; font-size:18px; }
    .dep-amount-wrap-check { right:13px; font-size:17px; }
    .qa-chip { padding:6px 0; font-size:12px; border-radius:11px; }
    .am-summary { padding:7px 12px; border-radius:13px; }
    .am-summary .row { font-size:12px; padding:1px 0; }
    .am-summary .total { margin-top:3px; padding-top:5px; font-size:13px; }
    .am-summary .total b { font-size:15px; }
    .dep-submit { padding:12px 0; font-size:14px; border-radius:14px; }
    #am-root .space-y-1 > * { padding-top:7px !important; padding-bottom:7px !important; }
    #am-root .am-card h3 { margin-bottom:6px !important; }


    /* ---- merged look: wallet strip + form are one block, everything tight ---- */
    .am-hero { border-radius:18px 18px 0 0; margin-bottom:0; padding:9px 14px; }
    .am-hero .am-balance { font-size:1.4rem; }
    #am-root > .am-card.mt-2 { margin-top:0 !important; margin-bottom:8px !important; border-radius:0 0 18px 18px; border-top:0; padding:10px 12px 10px; }
    #am-root .mb-2 { margin-bottom:6px !important; }
    #am-root .mb-1\.5 { margin-bottom:6px !important; }
    .am-summary { padding:5px 11px; }
    .dep-amount-wrap input { padding-top:7px !important; padding-bottom:7px !important; }
    .qa-chip { padding:5px 0; }
    .dep-submit { padding:11px 0; }
    #am-root { padding-bottom:88px; }

    .am-paused *, .am-paused *::before, .am-paused *::after { animation-play-state:paused !important; }
    @media (prefers-reduced-motion:reduce) {
        #am-root *, #am-root *::before, #am-root *::after { animation:none !important; }
        .am-reveal, .qa-chip, .dep-hist-row { opacity:1 !important; transform:none !important; }
        .dep-sheet-card { transform:none !important; }
    }
</style>

<section id="am-root">
    <div class="am-hero am-reveal">
        <span class="am-blob b1"></span><span class="am-blob b2"></span><div class="am-shine"></div>
        <span class="am-coin c1"><i class="fas fa-dollar-sign"></i></span><span class="am-coin c2"><i class="fas fa-dollar-sign"></i></span>
        <div class="flex items-center justify-between relative">
            <div>
                <p class="am-hero-lbl">Wallet Balance</p>
                <p class="font-display font-bold am-balance" id="dep-balance" data-balance="<?= e((string)$user['balance']) ?>"><?= e(money((float)$user['balance'], 'BDT')) ?></p>
            </div>
            <div class="flex flex-col items-end gap-1.5">
                <span class="am-chip"><span class="dot"></span> Secure</span>
                <i class="fas fa-wallet" style="opacity:.9;font-size:18px;"></i>
            </div>
        </div>
    </div>

    <div class="am-card mt-2 mb-2 am-reveal d1">

        <form method="POST" id="deposit-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="currency" id="deposit-currency-hidden" value="BDT">

            <div class="mb-2">
                <div class="am-label"><b>1</b> Currency <span id="am-rate-line" class="am-rate-inline"></span></div>
                <div class="curr-pillbar" id="curr-pillbar">
                    <div class="curr-indicator" id="curr-indicator"></div>
                    <div class="curr-pill active" data-currency="BDT"><span class="sym">৳</span><span class="cod">BDT</span></div>
                    <div class="curr-pill" data-currency="USDT"><span class="sym">₮</span><span class="cod">USDT</span></div>
                </div>
            </div>

            <div class="mb-2">
                <div class="am-label"><b>2</b> <span id="amount-label">Amount (BDT)</span> <span id="minimum-label" class="am-rate-inline"></span></div>
                <div class="dep-amount-wrap" id="dep-amount-wrap">
                    <span id="amount-symbol" class="dep-amount-symbol">৳</span>
                    <input type="number" inputmode="decimal" name="amount" id="deposit-amount" min="<?= e((string)$min_deposit_bdt) ?>" step="0.01" required placeholder="<?= e((string)$min_deposit_bdt) ?>">
                    <i class="fas fa-circle-check dep-amount-wrap-check" aria-hidden="true"></i>
                </div>
            </div>

            <div class="grid grid-cols-4 gap-1.5 mb-2" id="quick-amounts"></div>

            <details class="rounded-xl bg-amber-50 border border-amber-200 p-2.5 mb-1.5" id="am-coupon-box">
                <summary class="text-[12px] font-bold text-amber-800 cursor-pointer select-none"><i class="fas fa-ticket mr-1"></i> Have a coupon code? · কুপন থাকলে এখানে চাপো</summary>
                <div class="flex gap-2 mt-2">
                    <input type="text" id="dep-coupon-input" placeholder="Enter coupon code" class="flex-1 min-w-0 border border-amber-200 bg-white rounded-lg px-3 py-2 text-sm uppercase" style="text-transform:uppercase;" maxlength="40" autocomplete="off">
                    <button type="button" id="dep-coupon-apply-btn" class="px-4 rounded-lg bg-slate-800 text-white text-xs font-bold whitespace-nowrap">Apply</button>
                </div>
                <p id="dep-coupon-msg" class="text-[11px] mt-1"></p>
                <input type="hidden" name="coupon_code" id="dep-coupon-code-hidden" value="">
            </details>

            <div id="am-usdt-note" class="rounded-xl bg-sky-50 border border-sky-200 p-2.5 mb-2 text-[11.5px] text-sky-800" style="display:none;">
                <i class="fas fa-bolt mr-1"></i><b>USDT · <?= e($usdt_net_label) ?> · Auto verified.</b> Next step shows our wallet address and the exact amount to receive. A tiny unique amount is added so we can match your payment automatically. Wallet credit is based on the amount you enter.
                <br><b>Minimum: <?= e(rtrim(rtrim(number_format($usdt_min, 2, '.', ''), '0'), '.')) ?> USDT.</b> Send only on the <b><?= e((string)$usdt_chain_cfg['name']) ?></b> network.
                <br><span class="text-[10.5px]">Same amount opens the same pending page; a different amount opens a new page. Maximum 5 new USDT attempts in 15 minutes. · একই amount হলে আগের pending page খুলবে, amount বদলালে নতুন page হবে; ১৫ মিনিটে সর্বোচ্চ ৫টি নতুন attempt।</span>
            </div>
            <div class="am-summary mb-2" id="am-summary">
                <div class="row"><span>You pay</span><b id="sum-pay">—</b></div>
                <div class="row" id="sum-bonus-row" style="display:none;"><span><i class="fas fa-gift mr-1" style="color:#a855f7;"></i>Coupon bonus</span><b id="sum-bonus" style="color:#7c3aed;"></b></div>
                <div class="row total"><span>Wallet credit</span><b id="sum-credit"></b></div>
            </div>

            <button type="submit" class="dep-submit" id="dep-submit-btn">
                <span class="dep-submit-label"><i class="fas fa-shield-halved mr-1.5"></i> Proceed to Secure Payment</span>
                <span class="dep-submit-spinner"><i class="fas fa-circle-notch fa-spin"></i> Please wait…</span>
            </button>
            <p class="text-center text-[10px] text-slate-400 mt-1"><i class="fas fa-lock mr-1"></i>Secure checkout · <i class="fas fa-bolt mx-1"></i>Instant credit</p>
        </form>

            </div>

    <?php if (!empty($deposits)): ?>
    <div class="am-card am-reveal d2">
        <h3 class="font-display font-bold text-slate-700 text-sm mb-3"><i class="fas fa-clock-rotate-left mr-1.5" style="color:#0f766e;"></i>Deposits · last 30 days</h3>
        <div class="space-y-1">
            <?php foreach ($deposits as $i => $dep): ?>
            <?php
                $dep_bdt = (float)($dep['amount_bdt'] ?? $dep['amount']);
                $dot = $dep['status'] === 'paid' ? 'paid' : ($dep['status'] === 'awaiting_payment' ? 'pending' : 'rejected');
                $badge = $dep['status'] === 'paid' ? 'bg-emerald-50 text-emerald-600' : ($dep['status'] === 'awaiting_payment' ? 'bg-amber-50 text-amber-600' : 'bg-rose-50 text-rose-600');
            ?>
            <div class="dep-hist-row st-<?= e($dot) ?> flex justify-between items-center py-2.5 border-b border-slate-100 last:border-0" style="animation-delay:<?= 200 + min($i, 12) * 80 ?>ms">
                <div>
                    <p class="text-sm font-bold text-slate-700 js-currency-money" data-bdt="<?= e((string)$dep_bdt) ?>"><?= e(money($dep_bdt, 'BDT')) ?></p>
                    <p class="text-xs text-slate-500"><?= date('d M Y, h:i A', strtotime($dep['created_at'])) ?></p>
                </div>
                <?php if (($dep['pay_method'] ?? '') === USDT_METHOD && $dep['status'] === 'awaiting_payment'): ?>
                <a href="usdt-pay.php?ref=<?= urlencode((string)$dep['reference']) ?>" class="text-[10px] font-bold px-2.5 py-1 rounded-full bg-sky-50 text-sky-600 no-underline mr-1">Pay / Check</a>
                <?php endif; ?>
                <span class="text-[10px] font-bold px-2.5 py-1 rounded-full <?= $badge ?>">
                    <span class="dep-status-dot <?= $dot ?>"></span><?= e(ucfirst(str_replace('_', ' ', $dep['status']))) ?>
                </span>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</section>

<div id="dep-sheet" aria-hidden="true">
    <div class="dep-sheet-card">
        <div class="dep-sheet-grip"></div>
        <p class="text-center text-[11px] font-bold uppercase tracking-wide text-slate-400">Confirm payment</p>
        <p class="dep-sheet-amt" id="sheet-amt">—</p>
        <div class="mt-3">
            <div class="dep-sheet-row"><span>Payment currency</span><b id="sheet-cur">—</b></div>
            <div class="dep-sheet-row"><span>Exchange rate</span><b id="sheet-rate">—</b></div>
            <div class="dep-sheet-row" id="sheet-bonus-row" style="display:none;"><span>Coupon bonus</span><b id="sheet-bonus" style="color:#7c3aed;">—</b></div>
            <div class="dep-sheet-row"><span>Wallet credit</span><b id="sheet-credit" style="color:#0f766e;">—</b></div>
        </div>
        <button type="button" id="sheet-confirm" class="dep-submit mt-3"><span class="dep-submit-label" id="sheet-confirm-label"><i class="fas fa-lock mr-1.5"></i> Confirm &amp; Pay</span></button>
        <button type="button" id="sheet-cancel" class="dep-sheet-cancel">Edit amount</button>
    </div>
</div>

<div id="dep-overlay">
    <div class="dep-overlay-card">
        <div class="dep-orbit"><div class="dep-ring"></div><i class="fas fa-coins"></i></div>
        <p class="font-display font-bold text-lg mb-1">Redirecting to Payment</p>
        <p class="text-sm" style="color:rgba(255,255,255,.78);">Taking you to the secure gateway<span class="dep-overlay-dots"><span>.</span><span>.</span><span>.</span></span></p>
    </div>
</div>

<script>
(() => {
    const rates = {BDT:1, USD:<?= json_encode($usd_rate) ?>, USDT:<?= json_encode($usdt_rate) ?>};
    const minBdt = <?= json_encode($min_deposit_bdt) ?>;
    const usdtOn = <?= json_encode($usdt_on) ?>;
    const usdtMin = <?= json_encode($usdt_min) ?>;
    const usdtNet = <?= json_encode($usdt_net_label) ?>;
    const order = ['BDT','USDT'];
    const sym = {BDT:'৳', USDT:'₮'};
    const $ = (id) => document.getElementById(id);
    const fmt = (n) => Number(n).toLocaleString('en-US', {minimumFractionDigits:2, maximumFractionDigits:2});
    const money = (bdt, code) => sym[code] + fmt(bdt / (rates[code] || 1));
    const pillbar = $('curr-pillbar'), indicator = $('curr-indicator'), currencyHidden = $('deposit-currency-hidden');
    const amount = $('deposit-amount'), amountWrap = $('dep-amount-wrap'), quick = $('quick-amounts');
    const pills = Array.from(pillbar.querySelectorAll('.curr-pill'));
    const form = $('deposit-form');
    let couponBonusBdt = 0;

    const getSaved = () => { try { const c = localStorage.getItem('sft_currency'); return order.includes(c) ? c : 'BDT'; } catch (e) { return window.__sftCur || 'BDT'; } };
    const setSaved = (c) => { window.__sftCur = c; try { localStorage.setItem('sft_currency', c); } catch (e) {} };
    const current = () => currencyHidden.value;

    const root = $('am-root');
    document.addEventListener('visibilitychange', () => root && root.classList.toggle('am-paused', document.visibilityState === 'hidden'));

    /* ---- wallet balance in the chosen currency ---- */
    const balEl = $('dep-balance');
    const balBdt = parseFloat(balEl.dataset.balance || '0') || 0;
    function showBalance(code, animate) {
        const set = () => { balEl.textContent = money(balBdt, code); balEl.classList.remove('rolling'); };
        if (!animate) return set();
        balEl.classList.add('rolling'); setTimeout(set, 190);
    }

    /* ---- summary ---- */
    const sumPay = $('sum-pay'), sumCredit = $('sum-credit'), sumBonus = $('sum-bonus'), sumBonusRow = $('sum-bonus-row');
    const bump = (el) => { el.classList.remove('am-bump'); void el.offsetWidth; el.classList.add('am-bump'); };
    function updateSummary() {
        const code = current(), rate = rates[code] || 1;
        const v = parseFloat(amount.value), min = parseFloat(amount.min || '0');
        amountWrap.classList.toggle('is-valid', !isNaN(v) && v > 0 && v >= min);
        if (isNaN(v) || v <= 0) {
            sumPay.textContent = '—'; sumCredit.textContent = sym[code] + '0.00'; sumBonusRow.style.display = 'none'; return;
        }
        const bdt = v * rate;
        sumPay.textContent = sym[code] + fmt(v);
        sumCredit.textContent = money(bdt + couponBonusBdt, code);
        bump(sumCredit);
        if (couponBonusBdt > 0) { sumBonusRow.style.display = 'flex'; sumBonus.textContent = '+' + money(couponBonusBdt, code); }
        else sumBonusRow.style.display = 'none';
    }

    function moveIndicator(code) {
        indicator.style.transform = 'translateX(' + (order.indexOf(code) * 100) + '%)';
        pills.forEach(p => p.classList.toggle('active', p.dataset.currency === code));
    }

    function render(code) {
        const rate = rates[code] || 1;
        const crypto = usdtOn && code !== 'BDT';
        const min = crypto ? usdtMin : (code === 'BDT' ? minBdt : Math.ceil((minBdt / rate) * 100) / 100);
        $('amount-symbol').textContent = sym[code];
        $('amount-label').textContent = 'Amount (' + code + ')';
        amount.min = min.toFixed(2); amount.placeholder = min.toFixed(2);
        $('minimum-label').textContent = 'Min ' + sym[code] + min.toFixed(2);
        $('am-rate-line').textContent = code === 'BDT'
            ? '1 : 1'
            : '1 ' + code + ' = ৳' + fmt(rate);
        // Quick amounts always follow the admin minimum (never offer a chip below it).
        const nice = (code === 'BDT') ? [50,100,200,500,1000,2000,5000] : [5,10,20,50,100,200,500];
        let values = nice.filter(v => v >= min).slice(0, 4);
        while (values.length < 4) { const last = values.length ? values[values.length - 1] : min / 2; values.push(Math.round(Math.max(last * 2, min) * 100) / 100); }
        if (crypto) { values = [usdtMin, usdtMin * 2, usdtMin * 4, usdtMin * 10].map(v => Math.round(v * 100) / 100); }
        quick.innerHTML = values.map((v, i) => '<button type="button" class="qa-chip" style="animation-delay:' + (i * 60) + 'ms" data-value="' + v + '">' + sym[code] + v + '</button>').join('');
        quick.querySelectorAll('.qa-chip').forEach(btn => btn.addEventListener('click', (e) => {
            quick.querySelectorAll('.qa-chip').forEach(b => b.classList.remove('picked'));
            btn.classList.add('picked'); amount.value = btn.dataset.value;
            updateSummary(); scheduleCouponRecheck();
            const r = document.createElement('span'); r.className = 'ripple';
            const rc = btn.getBoundingClientRect();
            r.style.left = (e.clientX - rc.left - 10) + 'px'; r.style.top = (e.clientY - rc.top - 10) + 'px'; r.style.width = r.style.height = '20px';
            btn.appendChild(r); setTimeout(() => r.remove(), 550);
        }));
        const isCrypto = usdtOn && code !== 'BDT';
        const note = $('am-usdt-note'); if (note) note.style.display = isCrypto ? 'block' : 'none';
        const lbl = document.querySelector('#dep-submit-btn .dep-submit-label');
        if (lbl) lbl.innerHTML = isCrypto ? '<i class="fab fa-bitcoin mr-1.5"></i> Pay with USDT (' + usdtNet + ')' : '<i class="fas fa-shield-halved mr-1.5"></i> Proceed to Secure Payment';
        updateSummary();
    }

    amount.addEventListener('input', () => {
        quick.querySelectorAll('.qa-chip').forEach(b => b.classList.toggle('picked', b.dataset.value === amount.value));
        updateSummary(); scheduleCouponRecheck();
    });

    function selectCurrency(code, fromGlobal) {
        currencyHidden.value = code; moveIndicator(code); amount.value = '';
        render(code); showBalance(code, !!fromGlobal || true);
        if (!fromGlobal) {
            setSaved(code);
            const gs = $('global-currency-switch'); if (gs) gs.value = code;
            if (window.SFT_apply_currency) window.SFT_apply_currency(document);
            document.dispatchEvent(new CustomEvent('sft:currency-change', { detail: { currency: code } }));
            try { amount.focus({ preventScroll: true }); } catch (e) {}
        }
        scheduleCouponRecheck();
    }
    pills.forEach(p => p.addEventListener('click', () => { if (p.dataset.currency !== current()) selectCurrency(p.dataset.currency, false); }));
    // Header currency switch changes this page too (payment currency always follows it)
    document.addEventListener('sft:currency-change', (e) => {
        const code = e.detail && order.includes(e.detail.currency) ? e.detail.currency : getSaved();
        if (code !== current()) selectCurrency(code, true);
    });

    const start = getSaved();
    currencyHidden.value = start; moveIndicator(start); render(start); showBalance(start, false);

    /* ---- confirm sheet -> gateway ---- */
    const sheet = $('dep-sheet');
    function openSheet() {
        const code = current(), v = parseFloat(amount.value), rate = rates[code] || 1;
        $('sheet-amt').textContent = sym[code] + fmt(v);
        $('sheet-cur').textContent = (usdtOn && code !== 'BDT') ? 'USDT · ' + usdtNet : code;
        $('sheet-rate').textContent = code === 'BDT' ? '1 BDT = ৳1.00' : '1 ' + code + ' = ৳' + fmt(rate);
        $('sheet-credit').textContent = money(v * rate + couponBonusBdt, code);
        $('sheet-bonus-row').style.display = couponBonusBdt > 0 ? 'flex' : 'none';
        $('sheet-bonus').textContent = '+' + money(couponBonusBdt, code);
        $('sheet-confirm-label').innerHTML = '<i class="fas fa-lock mr-1.5"></i> Pay ' + sym[code] + fmt(v);
        sheet.classList.add('show'); sheet.setAttribute('aria-hidden', 'false');
    }
    function closeSheet() { sheet.classList.remove('show'); sheet.setAttribute('aria-hidden', 'true'); }
    $('sheet-cancel').addEventListener('click', closeSheet);
    sheet.addEventListener('click', (e) => { if (e.target === sheet) closeSheet(); });
    let confirmed = false;
    form.addEventListener('submit', (ev) => {
        const v = parseFloat(amount.value), min = parseFloat(amount.min || '0');
        if (isNaN(v) || v < min) {
            ev.preventDefault();
            amountWrap.classList.remove('shake'); void amountWrap.offsetWidth; amountWrap.classList.add('shake');
            return;
        }
        if (confirmed) return;
        ev.preventDefault(); openSheet();
    });
    $('sheet-confirm').addEventListener('click', () => {
        confirmed = true; closeSheet();
        $('dep-submit-btn').classList.add('is-loading');
        setTimeout(() => $('dep-overlay').classList.add('show'), 250);
        form.submit();
    });

    /* ---- coupon ---- */
    const cBtn = $('dep-coupon-apply-btn'), cInput = $('dep-coupon-input'), cMsg = $('dep-coupon-msg'), cHidden = $('dep-coupon-code-hidden');
    let recheckTimer = null;
    function burst(host) {
        const colors = ['#a855f7','#10b981','#f59e0b','#0ea5e9','#ec4899'];
        for (let i = 0; i < 16; i++) {
            const c = document.createElement('span'); c.className = 'am-confetti';
            const a = (Math.PI * 2 * i) / 16 + Math.random() * .4, d = 50 + Math.random() * 60;
            c.style.setProperty('--x', Math.cos(a) * d + 'px'); c.style.setProperty('--y', Math.sin(a) * d + 'px'); c.style.setProperty('--r', (Math.random() * 540 - 270) + 'deg');
            c.style.background = colors[i % colors.length]; host.appendChild(c); setTimeout(() => c.remove(), 950);
        }
    }
    function applyCoupon(silent) {
        const code = (cInput.value || '').trim();
        const bdtAmount = (parseFloat(amount.value) || 0) * (rates[current()] || 1);
        if (!code) return;
        if (!bdtAmount) { cMsg.textContent = 'Please enter an amount first.'; cMsg.className = 'text-[11px] mt-1.5 text-rose-500'; return; }
        if (!silent) { cMsg.textContent = 'Verifying…'; cMsg.className = 'text-[11px] mt-1.5 text-slate-400'; }
        fetch('apply-coupon.php', { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded','X-Requested-With':'XMLHttpRequest'},
            body:'context=deposit&code=' + encodeURIComponent(code) + '&amount=' + encodeURIComponent(bdtAmount) })
        .then(r => r.json()).then(data => {
            if (data.valid) {
                cHidden.value = code.toUpperCase(); couponBonusBdt = parseFloat(data.discount) || 0;
                cMsg.textContent = data.message + ' (+' + money(couponBonusBdt, current()) + ' bonus)'; cMsg.className = 'text-[11px] mt-1.5 text-emerald-600 font-bold';
                if (!silent) burst(cBtn.parentElement);
            } else {
                cHidden.value = ''; couponBonusBdt = 0;
                cMsg.textContent = data.message || 'Could not apply coupon.'; cMsg.className = 'text-[11px] mt-1.5 text-rose-500';
            }
            updateSummary();
        }).catch(() => { cMsg.textContent = 'Something went wrong, please try again.'; cMsg.className = 'text-[11px] mt-1.5 text-rose-500'; });
    }
    function scheduleCouponRecheck() { if (!cHidden.value) return; clearTimeout(recheckTimer); recheckTimer = setTimeout(() => applyCoupon(true), 600); }
    cBtn.addEventListener('click', () => { applyCoupon(false); });
    cInput.addEventListener('keydown', (ev) => { if (ev.key === 'Enter') { ev.preventDefault(); applyCoupon(false); } });
})();
</script>

<?php $hide_footer_copyright = true; $hide_site_credit = true; require 'includes/footer.php'; ?>
