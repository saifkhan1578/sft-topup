<?php
$current_page = basename($_SERVER['PHP_SELF']);
// Pages that must stay free of notification pop-ups / permission sheets / toasts.
$sft_quiet = ($current_page === 'developer.php') || !empty($sft_quiet_page);
$user = get_user();
if (function_exists('wishlist_scan_price_drops')) { try { wishlist_scan_price_drops(); } catch (Throwable $e) {} }
if (function_exists('gift_expire_stale')) { try { gift_expire_stale(); } catch (Throwable $e) {} }
if (function_exists('pay_request_expire_stale')) { try { pay_request_expire_stale(); } catch (Throwable $e) {} }
$site_name = get_setting('site_name', 'SFT TOPUP');
$site_logo = get_setting('logo_url', '');
$usd_display_rate = usd_rate();
$usdt_display_rate = usdt_rate();
$flash = flash_get();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <?php if (defined('SFT_BASE_HREF')) { echo '<base href="' . e(SFT_BASE_HREF) . '">'; } ?>
    <title><?= e($site_name) ?> — Instant Game Top-Up</title>
    <meta name="theme-color" content="#fbfaf7" id="meta-theme-color">
    <script>
    // Apply saved theme before first paint (no white flash in dark mode)
    (function(){
        try {
            var t = localStorage.getItem('sft_theme');
            if (t === 'dark') {
                document.documentElement.setAttribute('data-theme','dark');
                var m = document.getElementById('meta-theme-color'); if (m) m.setAttribute('content','#0b1210');
            }
        } catch(e) {}
    })();
    </script>
    
    <!-- PWA Meta Tags -->
    <link rel="manifest" href="manifest.php?v=<?= e(pwa_icon_version()) ?>" crossorigin="use-credentials">
    <link rel="icon" type="image/png" sizes="48x48" href="<?= e(pwa_icon_url('48')) ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= e(pwa_icon_url('180')) ?>">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="<?= e($site_name) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sora:wght@600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        base: '#fbfaf7',
                        surface: '#ffffff',
                        gold: { 400: '#10b981', 500: '#059669', 600: '#047857' },
                        sapphire: { 400: '#fbbf24', 500: '#f59e0b' },
                    },
                    fontFamily: {
                        display: ["'Sora'", 'sans-serif'],
                        sans: ["'Plus Jakarta Sans'", 'sans-serif'],
                    },
                    boxShadow: {
                        glow: '0 12px 30px -10px rgba(5,150,105,0.42)',
                        glowBlue: '0 12px 30px -10px rgba(245,158,11,0.30)',
                    }
                }
            }
        }
    </script>
    <style>
        * { font-family: 'Plus Jakarta Sans', sans-serif; margin: 0; padding: 0; box-sizing: border-box; -webkit-tap-highlight-color: transparent; }
        .font-display { font-family: 'Sora', sans-serif; letter-spacing: -0.01em; }
        html { background: #f6faf8; height: 100%; }
        html, body { overscroll-behavior-y: none; }
        body {
            overflow-x: hidden;
            background:
                radial-gradient(58% 42% at 8% -8%, rgba(110,231,183,0.25), transparent 64%),
                radial-gradient(52% 38% at 104% 4%, rgba(253,230,138,0.28), transparent 62%),
                radial-gradient(44% 34% at 50% 108%, rgba(16,185,129,0.12), transparent 62%),
                #f6faf8;
            min-height: 100vh;
            min-height: 100dvh;
            color: #1b1d27;
            position: relative;
        }
        body::before {
            content: '';
            position: absolute; inset: 0; pointer-events: none; z-index: 0;
            opacity: 0.55;
            background-image:
                linear-gradient(115deg, transparent 48%, rgba(20,20,30,0.02) 49%, rgba(20,20,30,0.02) 50%, transparent 51%),
                linear-gradient(25deg, transparent 48%, rgba(20,20,30,0.018) 49%, rgba(20,20,30,0.018) 50%, transparent 51%);
            background-size: 140px 140px, 90px 90px;
        }
        .app-shell { max-width: 460px; width: 100%; margin: 0 auto; min-height: 100vh; min-height: 100dvh; position: relative; z-index: 1; overflow-x: clip; }

        .glass {
            background: rgba(255,255,255,0.86);
            border: 1px solid rgba(20,20,30,0.06);
            border-top-color: rgba(255,255,255,0.9);
            
            -webkit-
            box-shadow: 0 1px 0 0 rgba(255,255,255,0.6) inset, 0 14px 30px -20px rgba(30,25,10,0.18);
        }
        .glass-strong {
            background: rgba(255,255,255,0.94);
            border: 1px solid rgba(20,20,30,0.07);
            border-top-color: rgba(255,255,255,0.95);
            
            -webkit-
            transform: translateZ(0);
            -webkit-transform: translateZ(0);
            backface-visibility: hidden;
            -webkit-backface-visibility: hidden;
            will-change: transform;
            contain: layout style paint;
        }
        .grad-brand { background: linear-gradient(135deg,#6ee7b7 0%,#10b981 48%,#047857 100%); }
        .grad-blue { background: linear-gradient(135deg,#fde68a 0%,#fbbf24 100%); }
        .grad-text {
            background: linear-gradient(135deg,#059669,#3a74c9);
            -webkit-background-clip: text; background-clip: text; color: transparent;
        }
        .text-brand { color: #047857; }
        .btn-glow {
            background: linear-gradient(135deg,#6ee7b7,#10b981 55%,#047857);
            color: #ffffff;
            box-shadow: 0 12px 28px -10px rgba(5,150,105,0.55), 0 1px 0 0 rgba(255,255,255,0.42) inset;
            transition: transform .16s ease, box-shadow .16s ease, filter .16s ease;
        }
        .btn-glow:active { transform: scale(0.97); filter: brightness(0.97); }
        .btn-outline { border: 1px solid rgba(4,120,87,0.32); color: #047857; background: rgba(16,185,129,0.08); }

        .notice-scroll { animation: scroll-left 18s linear infinite; display: inline-block; white-space: nowrap; }
        @keyframes scroll-left { 0% { transform: translateX(100%); } 100% { transform: translateX(-100%); } }
        @keyframes fadeInUp { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        .animate-fade-in { animation: fadeInUp 0.45s ease-out forwards; }
        @keyframes floaty { 0%,100% { transform: translateY(0px); } 50% { transform: translateY(-6px); } }
        .float { animation: floaty 4.5s ease-in-out infinite; }
        @keyframes pulseGlow { 0%,100% { opacity: .55; } 50% { opacity: 1; } }
        .pulse-glow { animation: pulseGlow 2.2s ease-in-out infinite; }

        .product-card {
            background: #ffffff;
            border: 1px solid rgba(20,20,30,0.08);
            border-radius: 14px; padding: 8px 10px;
            height: 84px;
            display: flex; flex-direction: column; justify-content: space-between;
            cursor: pointer; transition: border-color 0.18s ease, background 0.18s ease, box-shadow 0.18s ease, transform 0.12s ease;
            overflow: hidden;
            position: relative;
            box-shadow: 0 2px 10px -6px rgba(30,25,10,0.12);
        }
        .product-card:active { transform: scale(0.98); }
        .product-card:hover { border-color: rgba(4,120,87,0.45); }
        .wishlist-heart-btn {
            position: absolute; top: 6px; right: 6px; z-index: 3;
            width: 22px; height: 22px; border-radius: 50%; border: none;
            background: rgba(255,255,255,0.85); backdrop-filter: blur(2px);
            display: flex; align-items: center; justify-content: center;
            color: #cbd5e1; font-size: 10px; box-shadow: 0 1px 4px rgba(0,0,0,0.12);
            transition: transform .15s ease, color .15s ease;
        }
        .wishlist-heart-btn:active { transform: scale(0.85); }
        .wishlist-heart-btn.active, .wishlist-heart-btn.active i { color: #f43f5e; }
        .wishlist-heart-btn.bump { animation: heartBump .35s ease; }
        @keyframes heartBump { 0%{transform:scale(1);} 40%{transform:scale(1.35);} 100%{transform:scale(1);} }
        .product-card-top { display: flex; align-items: flex-start; gap: 8px; min-width: 0; flex: 1; overflow: hidden; }
        .product-card-icon { width: 26px; height: 26px; border-radius: 8px; object-fit: cover; flex-shrink: 0; }
        .product-card-name {
            display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;
            overflow: hidden; text-overflow: ellipsis;
            font-size: 12px; font-weight: 700; line-height: 1.3; color: #1b1d27;
            word-break: break-word; overflow-wrap: break-word;
        }
        .product-card-pack {
            display: -webkit-box; -webkit-line-clamp: 1; -webkit-box-orient: vertical;
            overflow: hidden; text-overflow: ellipsis;
            font-size: 10px; color: #8a8f9e; margin-top: 3px; word-break: break-word;
        }
        .product-card-price {
            font-size: 13px; font-weight: 800; color: #047857;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
            margin-top: 3px; letter-spacing: -0.01em;
        }
        #products-grid { align-items: stretch; grid-auto-rows: minmax(84px, auto); }
        .product-card.on-flash-sale { border-color: rgba(245,158,11,.55); background: linear-gradient(135deg, rgba(245,158,11,.08), rgba(220,38,38,.04)), #ffffff; }
        .product-card.on-flash-sale.selected { border-color: #10b981; }
        .flash-sale-badge {
            position: absolute; top: 6px; left: 6px; z-index: 3;
            background: linear-gradient(135deg,#f59e0b,#dc2626); color: #fff; font-size: 9px; font-weight: 800;
            padding: 2px 7px; border-radius: 999px; display: flex; align-items: center; gap: 3px;
            box-shadow: 0 2px 6px rgba(220,38,38,.35); animation: fsBadgePulse 1.8s ease-in-out infinite;
        }
        @keyframes fsBadgePulse { 0%,100% { transform: scale(1); } 50% { transform: scale(1.07); } }
        .product-card-price-row { display: flex; align-items: baseline; gap: 6px; margin-top: 3px; flex-wrap: wrap; }
        .product-card-price-old { font-size: 10px; color: #94a3b8; text-decoration: line-through; white-space: nowrap; }
        .product-card-price-row .product-card-price { margin-top: 0; color: #dc2626; }
        .flash-sale-countdown {
            display: inline-flex; align-items: center; gap: 4px; margin-top: 2px; font-size: 9px; font-weight: 700;
            color: #b45309; background: #fffbeb; border: 1px solid #fde68a; border-radius: 6px; padding: 1px 6px; width: fit-content;
        }
        @media (prefers-reduced-motion: reduce) { .flash-sale-badge { animation: none; } }
        @media (max-width: 340px) {
            #products-grid { grid-template-columns: minmax(0, 1fr); grid-auto-rows: auto; }
        }
        .product-card.selected {
            border: 1.5px solid #10b981;
            background: linear-gradient(135deg, rgba(16,185,129,0.14), rgba(245,158,11,0.06)), #ffffff;
            box-shadow: 0 0 0 3px rgba(16,185,129,0.15);
        }
        .product-card.selected::after {
            content: '\f00c'; font-family: 'Font Awesome 6 Free'; font-weight: 900;
            position: absolute; top: 6px; right: 7px; font-size: 9px; color: #ffffff;
            background: linear-gradient(135deg,#6ee7b7,#10b981); width: 15px; height: 15px;
            border-radius: 50%; display: flex; align-items: center; justify-content: center;
            box-shadow: 0 0 8px rgba(16,185,129,0.6);
        }
        .product-bullet { height: 8px; width: 8px; background-color: rgba(20,20,30,0.12); border-radius: 50%; flex-shrink:0; margin-top: 2px; }
        .product-card.selected .product-bullet { background: linear-gradient(135deg,#6ee7b7,#10b981); box-shadow: 0 0 8px rgba(16,185,129,0.7); }

        .pay-option-card { border: 1px solid rgba(20,20,30,0.08); border-radius: 14px; overflow: hidden; background: #ffffff; cursor: pointer; position: relative; transition: all 0.2s; box-shadow: 0 2px 10px -6px rgba(30,25,10,0.1); }
        .pay-option-card.selected { border: 1.5px solid #f59e0b; box-shadow: 0 0 0 3px rgba(245,158,11,0.14); }

        .auth-hero {
            position: relative; overflow: hidden; border-radius: 26px;
            padding: 34px 20px 26px;
            background:
                radial-gradient(60% 80% at 50% -10%, rgba(16,185,129,0.22), transparent 65%),
                radial-gradient(50% 60% at 100% 100%, rgba(245,158,11,0.14), transparent 60%),
                #ffffff;
            border: 1px solid rgba(20,20,30,0.07);
            box-shadow: 0 14px 30px -18px rgba(30,25,10,0.18);
        }
        .auth-hero::before {
            content: ''; position: absolute; inset: 0; pointer-events: none; opacity: 0.7;
            background-image: radial-gradient(rgba(20,20,30,0.07) 1px, transparent 1px);
            background-size: 20px 20px;
            -webkit-mask-image: radial-gradient(60% 60% at 50% 20%, #000, transparent 75%);
            mask-image: radial-gradient(60% 60% at 50% 20%, #000, transparent 75%);
        }
        .auth-gem { position: absolute; color: rgba(4,120,87,0.3); filter: drop-shadow(0 0 6px rgba(4,120,87,0.2)); }
        .auth-orb { position: absolute; border-radius: 999px; pointer-events: none; filter: blur(2px); animation: authOrbDrift 7s ease-in-out infinite; }
        @keyframes authOrbDrift { 0%,100% { transform: translate(0,0) scale(1); } 50% { transform: translate(6px,-8px) scale(1.08); } }
        .auth-badge {
            width: 68px; height: 68px; border-radius: 20px; position: relative;
            display: flex; align-items: center; justify-content: center;
            background: linear-gradient(135deg,#6ee7b7 0%,#10b981 45%,#047857 100%);
            box-shadow: 0 14px 34px -10px rgba(16,185,129,0.55), 0 0 0 1px rgba(255,255,255,0.4) inset;
        }
        .auth-badge::after {
            content: ''; position: absolute; inset: -7px; border-radius: 24px;
            border: 1.5px solid rgba(4,120,87,0.3);
            animation: authBadgeRing 2.4s ease-in-out infinite;
        }
        @keyframes authBadgeRing { 0%,100% { transform: scale(1); opacity: .55; } 50% { transform: scale(1.08); opacity: 1; } }
        form.space-y-4 > div:nth-child(2) { animation: fadeInUp 0.4s ease-out both; animation-delay: .06s; }
        form.space-y-4 > div:nth-child(3) { animation: fadeInUp 0.4s ease-out both; animation-delay: .12s; }
        form.space-y-4 > div:nth-child(4) { animation: fadeInUp 0.4s ease-out both; animation-delay: .18s; }
        form.space-y-4 button[type="submit"] { animation: fadeInUp 0.4s ease-out both; animation-delay: .24s; }
        .input-icon-wrap { position: relative; }
        .input-icon-wrap i.field-ic {
            position: absolute; left: 13px; top: 50%; transform: translateY(-50%);
            color: #97a0b3; font-size: 13px; pointer-events: none;
        }
        .input-icon-wrap input { padding-left: 38px !important; }
        .input-icon-wrap .toggle-pass {
            position: absolute; right: 12px; top: 50%; transform: translateY(-50%);
            color: #97a0b3; font-size: 13px; cursor: pointer; background: none; border: none; padding: 4px;
        }
        .input-icon-wrap input:focus ~ i.field-ic { color: #047857; }
        .trust-strip { display: flex; justify-content: space-between; gap: 8px; }
        .trust-strip > div { flex: 1; text-align: center; }
        .trust-strip i { display: block; margin: 0 auto 5px; color: #047857; font-size: 15px; }

        .honeypot { position: absolute !important; left: -10000px !important; top: auto !important; width: 1px !important; height: 1px !important; overflow: hidden !important; opacity: 0 !important; pointer-events: none !important; }

        /* ===== Auth tab switcher (Login / Register pill) ===== */
        .auth-tabs { position: relative; display: grid; grid-template-columns: repeat(2,1fr); gap: 0;
            background: rgba(20,20,30,0.05); border: 1px solid rgba(20,20,30,0.06); border-radius: 16px; padding: 4px; margin-bottom: 18px; }
        .auth-tab { position: relative; z-index: 2; text-align: center; padding: 10px 4px; font-size: 13px; font-weight: 800;
            color: #6b7280; border-radius: 12px; text-decoration: none; transition: color .25s ease; }
        .auth-tab.active { color: #ffffff; }
        .auth-tab-indicator { position: absolute; top: 4px; bottom: 4px; left: 4px; width: calc(50% - 4px);
            border-radius: 12px; background: linear-gradient(135deg,#6ee7b7,#10b981 55%,#047857);
            box-shadow: 0 8px 18px -8px rgba(4,120,87,.65); z-index: 1;
            transition: transform .32s cubic-bezier(.34,1.56,.64,1); }

        /* ===== Captcha: "Press & Hold" shield =====
           A single press-and-hold button instead of a drag puzzle - quicker,
           friendlier, and visually consistent with the app's own light,
           brand-colored surfaces rather than a mismatched dark jigsaw theme. */
        .hold-captcha { position: relative; border-radius: 18px; padding: 14px 16px; overflow: visible;
            background: linear-gradient(160deg, rgba(16,185,129,0.07), rgba(16,185,129,0.02)), #ffffff;
            border: 1px solid rgba(16,185,129,0.18);
            box-shadow: 0 10px 24px -18px rgba(30,25,10,.2); transition: border-color .25s ease, background .25s ease; }
        .hold-captcha.verified { border-color: rgba(16,185,129,.4); background: linear-gradient(160deg, rgba(16,185,129,0.12), rgba(16,185,129,0.03)), #ffffff; }
        .hold-captcha-row { display: flex; align-items: center; gap: 14px; }
        .hold-btn { position: relative; flex-shrink: 0; width: 58px; height: 58px; border-radius: 50%; border: 0; padding: 0;
            background: linear-gradient(135deg,#ecfdf5,#d1fae5); cursor: pointer; touch-action: none; -webkit-tap-highlight-color: transparent;
            display: flex; align-items: center; justify-content: center;
            box-shadow: 0 8px 18px -10px rgba(16,185,129,.4); transition: transform .15s ease, box-shadow .2s ease, background .2s ease; }
        .hold-btn:active { transform: scale(.95); }
        .hold-btn:focus-visible { outline: 2px solid #10b981; outline-offset: 3px; }
        .hold-ring { position: absolute; inset: 0; width: 100%; height: 100%; transform: rotate(-90deg); }
        .hold-ring-bg { fill: none; stroke: rgba(16,185,129,.16); stroke-width: 4; }
        .hold-ring-fg { fill: none; stroke: #10b981; stroke-width: 4; stroke-linecap: round;
            stroke-dasharray: 175.93; stroke-dashoffset: 175.93; }
        .hold-icon { position: relative; z-index: 2; font-size: 19px; color: #059669; transition: color .2s ease, transform .2s ease; }
        .hold-btn.holding { background: linear-gradient(135deg,#d1fae5,#a7f3d0); }
        .hold-btn.holding .hold-icon { transform: scale(1.08); }
        .hold-btn.success { background: linear-gradient(135deg,#6ee7b7,#10b981); box-shadow: 0 0 0 6px rgba(16,185,129,.15), 0 10px 24px -8px rgba(16,185,129,.6); animation: holdPop .4s ease; }
        .hold-btn.success .hold-icon { color: #ffffff; }
        .hold-btn.success .hold-ring-fg { stroke: #ffffff; }
        .hold-btn.error { animation: captchaShake .36s ease-out; }
        .hold-btn.error .hold-ring-fg { stroke: #f43f5e; }
        .hold-btn.error .hold-icon { color: #f43f5e; }
        .hold-captcha-text { flex: 1; min-width: 0; }
        .hold-captcha-title { font-size: 13px; font-weight: 800; color: #1b1d27; margin-bottom: 2px; transition: color .2s ease; }
        .hold-captcha-sub { font-size: 11.5px; color: #8a8f9e; transition: color .2s ease; }
        .hold-captcha.verified .hold-captcha-title { color: #047857; }
        .hold-captcha-sparkle { position: absolute; top: 50%; left: 29px; width: 6px; height: 6px; border-radius: 999px;
            background: #10b981; pointer-events: none; opacity: 0; transform: translate(-50%,-50%);
            animation: holdSparkle .6s ease-out forwards; }
        @keyframes holdSparkle {
            0% { opacity: 1; transform: translate(-50%,-50%) translate(var(--sx,0), var(--sy,0)) scale(1); }
            100% { opacity: 0; transform: translate(-50%,-50%) translate(calc(var(--sx,0) * 3), calc(var(--sy,0) * 3)) scale(.3); }
        }
        @keyframes holdPop { 0% { transform: scale(1); } 45% { transform: scale(1.16); } 100% { transform: scale(1); } }
        @keyframes captchaShake { 0%,100% { transform: translateX(0); } 25% { transform: translateX(-5px); } 75% { transform: translateX(5px); } }
        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation-duration: .01ms !important; animation-iteration-count: 1 !important; scroll-behavior: auto !important; transition-duration: .01ms !important; } }

        .account-hero, .support-hero { position: relative; background: linear-gradient(135deg,#6ee7b7 0%,#10b981 48%,#047857 100%); box-shadow: 0 18px 34px -18px rgba(4,120,87,.55); }
        .account-hero::after, .support-hero::after { content: ''; position: absolute; width: 180px; height: 180px; right: -62px; top: -88px; border-radius: 999px; background: rgba(255,255,255,.15); box-shadow: -90px 130px 0 -30px rgba(253,230,138,.18); }
        .account-avatar, .support-hero-icon { width: 50px; height: 50px; border-radius: 16px; display:flex; align-items:center; justify-content:center; flex-shrink:0; color:#047857; background: rgba(255,255,255,.92); box-shadow: 0 10px 22px -12px rgba(38,42,108,.48); font-size: 22px; }
        .account-balance { display:flex; align-items:center; justify-content:space-between; padding: 10px 12px; border-radius: 14px; background: rgba(255,255,255,.18); border: 1px solid rgba(255,255,255,.24); }
        .balance-action { width: 32px; height: 32px; border-radius: 11px; display:flex; align-items:center; justify-content:center; color:#047857; background:#ffffff; box-shadow: 0 8px 18px -10px rgba(38,42,108,.5); text-decoration:none; transition: transform .18s ease; }
        .balance-action:active { transform: scale(.92); }
        .account-stat { min-height: 92px; border-color: rgba(255,255,255,.76); }
        .stat-icon, .action-icon, .support-pin-icon { width: 29px; height: 29px; border-radius: 10px; display:inline-flex; align-items:center; justify-content:center; }
        .stat-blue, .action-blue { color:#f59e0b; background:#fffbeb; }
        .stat-violet, .action-violet { color:#059669; background:#ecfdf5; }
        .stat-sky, .action-sky { color:#d97706; background:#fffbeb; }
        .action-rose { color:#d04f72; background:#fff0f4; }
        .action-emerald { color:#059669; background:#ecfdf5; }
        .action-fuchsia { color:#a21caf; background:#fdf4ff; }
        .action-amber { color:#b45309; background:#fffbeb; }
        .account-section-title { display:flex; align-items:center; justify-content:space-between; padding: 12px 13px; border-bottom: 1px solid #edf1f8; }
        .section-mark { width: 30px; height: 30px; display:flex; align-items:center; justify-content:center; border-radius: 12px; color:#047857; background: linear-gradient(135deg,#ecfdf5,#ecfdf5); }
        .account-row { display:flex; align-items:center; justify-content:space-between; gap: 10px; padding: 10px 13px; }
        .action-row, .support-channel { display:flex; align-items:center; gap: 12px; border-color: rgba(255,255,255,.75); transition: transform .18s ease, border-color .18s ease, box-shadow .18s ease; }
        .action-row:hover, .support-channel:hover { transform: translateY(-2px); border-color: rgba(16,185,129,.28); box-shadow: 0 14px 26px -20px rgba(4,120,87,.55); }
        .action-row strong, .support-channel strong { display:block; color:#33415b; font-size: 12px; font-weight: 800; }
        .action-row small, .support-channel small { display:block; color:#8995aa; font-size: 10px; margin-top: 2px; }
        .action-arrow, .channel-arrow { color:#a1aec2; font-size: 12px; }
        .support-response { position: relative; display:flex; align-items:center; gap: 7px; margin-top: 18px; padding: 9px 11px; border-radius: 12px; background: rgba(255,255,255,.16); color: rgba(255,255,255,.86); font-size: 11px; font-weight: 700; }
        .support-pin-card { display:flex; align-items:center; justify-content:space-between; gap: 12px; border-color: rgba(255,255,255,.8); }
        .support-pin-icon { color:#047857; background:linear-gradient(135deg,#e9ecff,#e7f8ff); }
        .copy-pin-btn { display:flex; align-items:center; gap:6px; border:1px solid rgba(4,120,87,.16); border-radius: 11px; padding: 8px 11px; color:#047857; background:#f7f8ff; font-size:11px; font-weight:800; cursor:pointer; transition: all .18s ease; }
        .copy-pin-btn.copied { color:#159477; border-color: rgba(21,148,119,.22); background:#effcf8; }
        .support-label { display:flex; align-items:baseline; justify-content:space-between; gap: 10px; margin: 0 2px 10px; }
        .support-label span { color:#33415b; font-size: 13px; font-weight: 800; }
        .support-label small { color:#97a2b4; font-size:10px; }
        .channel-icon { width: 44px; height: 44px; border-radius: 15px; display:flex; align-items:center; justify-content:center; font-size: 20px; }
        .channel-whatsapp { color:#16a078; background:#e8fbf4; }
        .channel-telegram { color:#2d91c8; background:#e8f7ff; }
        .channel-facebook { color:#4c76cf; background:#edf1ff; }
        .support-check { display:flex; align-items:flex-start; gap: 11px; padding: 9px 0; }
        .support-check + .support-check { border-top: 1px solid #edf1f8; }
        .support-check > span { width: 23px; height: 23px; display:flex; align-items:center; justify-content:center; border-radius:8px; color:#047857; background:#ecfdf5; font-size:10px; font-weight:800; flex-shrink:0; }
        .support-check strong { display:block; color:#42516b; font-size:12px; }
        .support-check small { display:block; color:#8a97aa; font-size:11px; margin-top: 3px; }
        .support-faq { padding: 15px 16px; }
        .support-faq summary { display:flex; align-items:center; justify-content:space-between; gap: 10px; list-style:none; cursor:pointer; color:#42516b; font-size:12px; font-weight:800; }
        .support-faq summary::-webkit-details-marker { display:none; }
        .support-faq summary i { color:#9aa6b8; font-size:10px; transition: transform .18s ease; }
        .support-faq[open] summary i { transform: rotate(180deg); color:#059669; }
        .support-faq p { color:#8793a7; font-size:11px; line-height:1.65; margin-top: 9px; }

        .site-header { position: relative; display: flex; align-items: center; justify-content: space-between; gap: 6px; padding: 12px 12px; min-width: 0; overflow: hidden; }
        .site-header > a:first-child { display: flex; align-items: center; gap: 8px; min-width: 0; flex: 1 1 0; overflow: hidden; text-decoration: none; }
        .site-header > a:first-child span { min-width: 0; max-width: none !important; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .site-header > a:first-child img { flex-shrink: 0; }
        .site-header-actions { display: flex; align-items: center; gap: 5px; flex: 0 0 auto; min-width: 0; }
        .site-header-actions > * { flex-shrink: 0; }
        .site-header-actions .hdr-icon-btn { width: 32px; height: 32px; }
        .site-header-actions .hdr-wallet { display: inline-flex; align-items: center; gap: 5px; padding: 8px 11px; white-space: nowrap; min-width: 64px; justify-content: center; font-variant-numeric: tabular-nums; }
        /* Currency label ("Currency") always hidden in header: saves ~50px so wallet never gets cut off */
        .global-currency-wrap > span { display: none !important; }
        .global-currency-wrap { padding: 3px 4px 3px 6px; }
        .global-currency-wrap select { min-width: 54px; }
        @media (max-width: 400px) {
            .site-header { padding: 10px 8px; gap: 4px; }
            .site-header-actions { gap: 4px; }
            .site-header-actions .hdr-icon-btn { width: 30px; height: 30px; }
            .site-header-actions .hdr-wallet { padding: 8px 9px; font-size: 11px; }
            .global-currency-wrap select { min-width: 48px; }
        }
        /* Brand name must never be cut ("SFT TO..."): on phones the secondary tools
           (currency / language / theme / install) drop to a slim second row. */
        .hdr-tools { display: contents; }
        @media (max-width: 460px) {
            .site-header { flex-wrap: wrap; row-gap: 6px; overflow: visible; }
            .site-header > a:first-child { flex: 1 1 auto; min-width: max-content; overflow: visible; }
            .site-header > a:first-child span { overflow: visible; text-overflow: clip; max-width: none !important; }
            .site-header-actions { display: contents; }
            .site-header > a:first-child { order: 1; }
            .site-header-actions > a, .site-header-actions > button { order: 2; }
            .hdr-tools { order: 3; display: flex; flex: 0 0 100%; align-items: center; justify-content: flex-end; gap: 6px; padding-top: 2px; border-top: 1px solid rgba(100,116,139,.12); }
        }
        .site-header::after {
            content: ''; position: absolute; left: 14px; right: 14px; bottom: 0; height: 1px;
            background: linear-gradient(90deg, transparent, rgba(4,120,87,0.5), transparent);
        }

        .bottom-nav {
            position: fixed;
            bottom: max(14px, env(safe-area-inset-bottom));
            left: 50%;
            transform: translate3d(-50%,0,0);
            max-width: 420px; width: calc(100% - 24px);
            z-index: 50;
            backface-visibility: hidden;
            -webkit-backface-visibility: hidden;
            will-change: transform;
            contain: layout style paint;
            box-shadow: 0 18px 36px -16px rgba(30,25,10,0.28), 0 1px 0 0 rgba(255,255,255,0.6) inset;
        }
        .nav-item { color: #96a0b8; transition: color .2s ease; position: relative; }
        .nav-item.active { color: #1b1d27; }
        .nav-item.active .nav-ic { background: linear-gradient(135deg,#6ee7b7,#10b981); box-shadow: 0 0 16px rgba(16,185,129,0.4), 0 2px 6px rgba(30,25,10,0.18); transform: translateY(-1px); }
        .nav-item.active .nav-ic i { color: #ffffff; }
        .nav-ic { width: 34px; height: 34px; border-radius: 10px; display:flex; align-items:center; justify-content:center; transition: background .2s ease, box-shadow .2s ease, transform .2s ease; }

        .banner-track { display: flex; overflow-x: auto; scroll-snap-type: x mandatory; -webkit-overflow-scrolling: touch; scrollbar-width: none; }
        .banner-track::-webkit-scrollbar { display: none; }
        .banner-slide { flex: 0 0 100%; scroll-snap-align: start; }
        .banner-dot { width: 6px; height: 6px; border-radius: 999px; background: rgba(20,20,30,0.16); transition: all .25s ease; }
        .banner-dot.active { width: 18px; background: linear-gradient(135deg,#6ee7b7,#10b981); }

        .cat-chip { border: 1px solid rgba(20,20,30,0.08); background: #ffffff; color: #55596b; transition: all .18s ease; }
        .cat-chip.active { border-color: transparent; background: linear-gradient(135deg,#6ee7b7,#10b981); color: #ffffff; box-shadow: 0 8px 18px -8px rgba(16,185,129,0.55); }

        input[type=number]::-webkit-inner-spin-button, input[type=number]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
        input, select, textarea { background: #ffffff; border: 1px solid rgba(20,20,30,0.12); color: #1b1d27; }
        input::placeholder, textarea::placeholder { color: #9aa0b2; }
        input:focus, select:focus, textarea:focus { outline: none; border-color: #10b981; box-shadow: 0 0 0 3px rgba(16,185,129,0.15); }
        ::-webkit-scrollbar { width: 5px; height: 5px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: rgba(20,20,30,0.15); border-radius: 10px; }

        /* Authenticated-only floating background music player */
        .music-player {
            position: fixed;
            right: max(14px, calc((100vw - 460px) / 2 + 14px));
            bottom: max(86px, calc(env(safe-area-inset-bottom) + 78px));
            z-index: 60;
            width: 48px;
            min-height: 48px;
            border: 1px solid rgba(255,255,255,.82);
            border-radius: 18px;
            background: rgba(255,255,255,.92);
            box-shadow: 0 14px 32px -12px rgba(38,42,108,.34), 0 1px 0 rgba(255,255,255,.9) inset;
            
            -webkit-
            transition: width .25s ease, border-radius .25s ease, background .25s ease;
        }
        .music-player.open { width: min(258px, calc(100vw - 28px)); border-radius: 20px; }
        .music-player-toggle {
            width: 48px; height: 48px; border: 0; border-radius: 17px; cursor: pointer;
            display: flex; align-items: center; justify-content: center;
            color: #ffffff; background: linear-gradient(135deg,#34d399,#10b981 55%,#0d9488);
            box-shadow: 0 8px 18px -8px rgba(13,148,136,.7);
        }
        .music-player-toggle:active, .music-control:active { transform: scale(.92); }
        .music-player-toggle i { font-size: 16px; }
        .music-player-panel { display: none; align-items: center; gap: 7px; padding: 8px 9px 8px 6px; }
        .music-player.open .music-player-panel { display: flex; }
        .music-player-info { min-width: 0; flex: 1; }
        .music-player-title { display: block; color: #33415b; font-size: 11px; font-weight: 800; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .music-player-status { display: block; color: #929caf; font-size: 9px; margin-top: 2px; }
        .music-control {
            flex-shrink: 0; border: 0; cursor: pointer; display: inline-flex; align-items: center; justify-content: center;
            transition: transform .15s ease, box-shadow .15s ease, filter .15s ease;
        }
        .music-control#music-play {
            width: 32px; height: 32px; border-radius: 11px; color: #ffffff;
            background: linear-gradient(135deg,#a78bfa,#8b5cf6 55%,#6d28d9);
            box-shadow: 0 6px 14px -6px rgba(4,120,87,.65);
        }
        .music-control#music-play:hover { filter: brightness(1.08); }
        .music-control.stop {
            width: 22px; height: 22px; border-radius: 8px; color: #ffffff;
            background: linear-gradient(135deg,#fbbf24,#f59e0b 60%,#d97706);
            box-shadow: 0 5px 12px -5px rgba(217,119,6,.6);
            font-size: 10px;
        }
        .music-control.stop:hover { filter: brightness(1.08); }
        .music-volume { width: 52px; accent-color: #10b981; cursor: pointer; }
        @media (max-width: 360px) {
            .music-player.open { width: calc(100vw - 20px); right: 10px; }
            .music-volume { width: 40px; }
        }
    .global-currency-wrap { display:flex; align-items:center; gap:4px; padding:3px 5px 3px 7px; border:1px solid rgba(5,150,105,.14); border-radius:999px; background:rgba(255,255,255,.86); color:#8a95ab; font-size:8px; font-weight:800; letter-spacing:.04em; }
    .global-currency-wrap select { border:0; outline:0; box-shadow:none; background:transparent; color:#4c3bb0; font-size:10px; font-weight:900; padding:2px 0; min-width:56px; }
    .global-currency-wrap select:focus { box-shadow:none; }
    .quick-tile { border:1px solid rgba(5,150,105,.11); min-height:84px; }
    .quick-tile > span:last-child { color:#42516b; font-size:10px; font-weight:800; }
    .quick-tile-icon { width:38px; height:38px; display:flex; align-items:center; justify-content:center; border-radius:14px; font-size:15px; }
    .tone-violet { color:#6654db; background:#efedff; } .tone-green { color:#0b9a82; background:#e8fbf5; }
    .tone-amber { color:#c37a08; background:#fff6dc; } .tone-cyan { color:#138ca4; background:#e5f9fc; }
    .section-heading { display:flex; align-items:center; justify-content:space-between; gap:12px; margin:18px 2px 10px; }
    .section-heading h3 { color:#24304b; font-family:'Sora',sans-serif; font-size:15px; font-weight:800; }
    .eyebrow { display:block; color:#8b96ac; font-size:9px; font-weight:800; letter-spacing:.14em; text-transform:uppercase; margin-bottom:3px; }
    .heading-icon { width:32px; height:32px; border-radius:12px; display:flex; align-items:center; justify-content:center; color:#6654db; background:#efedff; }
    .review-card { border-color:rgba(245,158,11,.14); } .review-stars { letter-spacing:.08em; font-size:13px; white-space:nowrap; }
    .leaderboard-hero { background:linear-gradient(135deg,#21184e 0%,#4c3bb0 50%,#0e9b91 100%); box-shadow:0 20px 42px -22px rgba(6,95,70,.7); }
    .leaderboard-hero::before { content:''; position:absolute; width:180px; height:180px; right:-52px; top:-82px; border-radius:999px; background:rgba(255,255,255,.16); box-shadow:-90px 140px 0 -26px rgba(94,234,212,.18); }
    .leaderboard-hero-trophy { position:absolute; right:28px; bottom:18px; font-size:72px; color:rgba(255,255,255,.16); transform:rotate(9deg); }
    .podium-grid { display:grid; grid-template-columns:1fr 1.12fr 1fr; align-items:end; gap:8px; }
    .podium-card { min-width:0; text-align:center; padding:12px 7px; border-radius:20px; position:relative; }
    .podium-card.rank-1 { padding-top:20px; border-color:rgba(245,158,11,.35); box-shadow:0 18px 34px -22px rgba(245,158,11,.48); }
    .podium-card.rank-2 { transform:translateY(8px); } .podium-card.rank-3 { transform:translateY(14px); }
    .rank-medal { display:block; color:#b67a0a; font-size:10px; font-weight:900; margin-bottom:7px; } .rank-1 .rank-medal { color:#e6a81a; font-size:19px; }
    .leader-avatar,.leader-row-avatar { display:flex; align-items:center; justify-content:center; border-radius:999px; color:#fff; font-family:'Sora',sans-serif; font-weight:800; background:linear-gradient(135deg,#10b981,#18ae9f); margin:0 auto 7px; box-shadow:0 8px 16px -10px rgba(4,120,87,.7); }
    .leader-avatar { width:42px; height:42px; font-size:15px; } .rank-1 .leader-avatar { width:54px; height:54px; font-size:19px; background:linear-gradient(135deg,#fbbf24,#ee8e15); }
    .leader-name { display:block; color:#33415b; font-size:11px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .leader-orders { display:block; color:#98a3b7; font-size:9px; margin-top:3px; } .leader-spend { display:block; color:#6654db; font-size:12px; margin-top:7px; }
    .rank-pill { min-width:31px; height:27px; display:inline-flex; align-items:center; justify-content:center; border-radius:10px; color:#6654db; background:#efedff; font-size:10px; font-weight:900; }
    .rank-pill.rank-me { background:linear-gradient(135deg,#10b981,#18ae9f); color:#fff; }
    .leader-row { display:flex; align-items:center; gap:10px; padding:11px 13px; border-bottom:1px solid #edf1f8; } .leader-row:last-child { border-bottom:0; }
    .leader-row-avatar { width:30px; height:30px; font-size:11px; margin:0; } .leader-row strong { display:block; color:#33415b; font-size:12px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .leader-row small { display:block; color:#9aa5b8; font-size:9px; margin-top:2px; } .leader-row > b { color:#6654db; font-size:12px; white-space:nowrap; }
    @media (max-width:380px) { .global-currency-wrap > span { display:none; } .global-currency-wrap select { min-width:52px; } .quick-tile { min-height:78px; padding:10px 5px; } .quick-tile-icon { width:34px; height:34px; } }
    </style>
    <script>
        // Register Service Worker for PWA exactly once. The app uses PJAX page
        // swaps, so adding another load listener on every page would be wasteful
        // and could leave install state out of sync.
        if ('serviceWorker' in navigator && !window.__sftSwRegisterStarted) {
            window.__sftSwRegisterStarted = true;
            const registerSftWorker = () => navigator.serviceWorker.register('./sw.php', {scope: './', updateViaCache: 'none'}).catch(err => console.log('SW Reg Failed', err));
            if (document.readyState === 'complete') registerSftWorker();
            else window.addEventListener('load', registerSftWorker, {once:true});
        }
        
        // ---- PWA Install: persistent header button + bottom sheet ----
        // Always-available install entry point instead of a one-shot banner
        // that disappears after a single dismiss. Handles three cases:
        //  1. Browser has fired beforeinstallprompt -> real native install.
        //  2. iOS Safari (never fires that event) -> manual steps.
        //  3. Any other browser before the event fires yet -> manual steps
        //     for that browser, so the button never does nothing.
        function pwaIsStandalone() {
            return window.matchMedia('(display-mode: standalone)').matches
                || window.navigator.standalone === true; // iOS Safari flag
        }
        function pwaIsIOS() {
            return /iphone|ipad|ipod/i.test(navigator.userAgent)
                || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        }
        function pwaIsAndroid() {
            return /android/i.test(navigator.userAgent);
        }

        let deferredPrompt = null;

        window.addEventListener('beforeinstallprompt', (e) => {
            e.preventDefault();
            deferredPrompt = e;
        });

        window.addEventListener('appinstalled', () => {
            deferredPrompt = null;
            const btn = document.getElementById('pwa-install-icon-btn');
            if (btn) btn.classList.add('hidden');
            closePwaSheet();
        });

        function openPwaSheet() {
            const backdrop = document.getElementById('pwa-sheet-backdrop');
            const body = document.getElementById('pwa-sheet-body');
            const action = document.getElementById('pwa-sheet-action');
            const subtitle = document.getElementById('pwa-sheet-subtitle');
            if (!backdrop || !body || !action) return;

            if (deferredPrompt) {
                subtitle.textContent = 'One tap, no browser tabs';
                body.innerHTML = '<p>Add <?= e($site_name) ?> to your home screen for instant, app-like access.</p>';
                action.textContent = 'Install Now';
                action.onclick = async () => {
                    const promptEvent = deferredPrompt;
                    if (!promptEvent) { closePwaSheet(); return; }
                    // prompt() must run inside this tap, before anything async.
                    try {
                        promptEvent.prompt();
                        await promptEvent.userChoice;
                    } catch (err) { console.log('Install prompt failed', err); }
                    deferredPrompt = null;
                    closePwaSheet();
                };
            } else if (pwaIsIOS()) {
                subtitle.textContent = 'Add to Home Screen';
                body.innerHTML = `
                    <div class="flex items-start gap-3"><span class="font-display font-bold text-slate-400">1</span><p>Tap the <b>Share</b> icon <i class="fas fa-arrow-up-from-bracket"></i> in Safari's toolbar.</p></div>
                    <div class="flex items-start gap-3"><span class="font-display font-bold text-slate-400">2</span><p>Scroll down and tap <b>Add to Home Screen</b>.</p></div>
                    <div class="flex items-start gap-3"><span class="font-display font-bold text-slate-400">3</span><p>Tap <b>Add</b> at the top right.</p></div>`;
                action.textContent = 'Got it';
                action.onclick = closePwaSheet;
            } else if (pwaIsAndroid()) {
                subtitle.textContent = 'Add to Home Screen';
                body.innerHTML = `
                    <div class="flex items-start gap-3"><span class="font-display font-bold text-slate-400">1</span><p>Open this site in <b>Chrome</b> (other browsers may not offer install).</p></div>
                    <div class="flex items-start gap-3"><span class="font-display font-bold text-slate-400">2</span><p>Tap the <b>⋮</b> menu, then <b>Install app</b> or <b>Add to Home screen</b>.</p></div>
                    <div class="flex items-start gap-3"><span class="font-display font-bold text-slate-400">3</span><p>Confirm to finish. If you don't see it, reload the page once and try again.</p></div>`;
                action.textContent = 'Got it';
                action.onclick = closePwaSheet;
            } else {
                subtitle.textContent = 'Add to Home Screen';
                body.innerHTML = '<p>Look for an <b>install</b> icon in your browser\'s address bar, or check its menu for <b>Install app</b>.</p>';
                action.textContent = 'Got it';
                action.onclick = closePwaSheet;
            }

            backdrop.classList.remove('hidden');
        }

        function closePwaSheet() {
            const backdrop = document.getElementById('pwa-sheet-backdrop');
            if (backdrop) backdrop.classList.add('hidden');
        }

        function initPwaInstallButton() {
            const iconBtn = document.getElementById('pwa-install-icon-btn');
            const closeBtn = document.getElementById('pwa-sheet-close');
            const backdrop = document.getElementById('pwa-sheet-backdrop');

            if (iconBtn && !pwaIsStandalone()) {
                iconBtn.classList.remove('hidden');
                iconBtn.classList.add('flex');
                if (iconBtn.dataset.pwaBound !== '1') { iconBtn.addEventListener('click', openPwaSheet); iconBtn.dataset.pwaBound = '1'; }
            }
            if (closeBtn && closeBtn.dataset.pwaBound !== '1') { closeBtn.addEventListener('click', closePwaSheet); closeBtn.dataset.pwaBound = '1'; }
            if (backdrop && backdrop.dataset.pwaBound !== '1') { backdrop.addEventListener('click', (e) => { if (e.target === backdrop) closePwaSheet(); }); backdrop.dataset.pwaBound = '1'; }
        }
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initPwaInstallButton, {once:true});
        else initPwaInstallButton();
        document.addEventListener('sft:page-ready', initPwaInstallButton);
    
        // ---- Dark / Light mode toggle ----
        function sftApplyTheme(mode) {
            var dark = mode === 'dark';
            if (dark) document.documentElement.setAttribute('data-theme','dark');
            else document.documentElement.removeAttribute('data-theme');
            try { localStorage.setItem('sft_theme', dark ? 'dark' : 'light'); } catch(e) {}
            var m = document.getElementById('meta-theme-color'); if (m) m.setAttribute('content', dark ? '#0b1210' : '#fbfaf7');
            var ic = document.getElementById('theme-toggle-icon');
            if (ic) ic.className = 'fas ' + (dark ? 'fa-sun' : 'fa-moon') + ' text-xs';
        }
        if (!window.__sftThemeToggleBound) {
            window.__sftThemeToggleBound = true;
            document.addEventListener('click', function(e) {
                var b = e.target.closest && e.target.closest('#theme-toggle-btn');
                if (!b) return;
                sftApplyTheme(document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark');
            });
        }
        // Icon must be right after every page (the shell is swapped on navigation)
        function sftSyncThemeIcon() {
            var ic = document.getElementById('theme-toggle-icon');
            if (ic) ic.className = 'fas ' + (document.documentElement.getAttribute('data-theme') === 'dark' ? 'fa-sun' : 'fa-moon') + ' text-xs';
        }
        document.addEventListener('DOMContentLoaded', sftSyncThemeIcon);
        document.addEventListener('sft:page-ready', sftSyncThemeIcon);
    </script>
    <?php require __DIR__ . '/dark-theme.php'; ?>
<style>
    .sft-lang-btn{display:inline-flex;align-items:center;gap:0;height:32px;padding:3px;border-radius:999px;border:1px solid rgba(5,150,105,.14);background:rgba(255,255,255,.86);cursor:pointer;flex-shrink:0;font-family:inherit}
    .sft-lang-btn span{display:inline-flex;align-items:center;justify-content:center;min-width:22px;height:24px;padding:0 5px;border-radius:999px;font-size:10px;font-weight:800;color:#8a95ab;line-height:1;transition:background .2s,color .2s}
    .sft-lang-btn span.on{background:linear-gradient(135deg,#6ee7b7,#10b981 60%,#047857);color:#fff;box-shadow:0 4px 10px -5px rgba(4,120,87,.7)}
    html[data-theme="dark"] .sft-lang-btn{background:rgba(255,255,255,.06);border-color:rgba(255,255,255,.12)}
    @media (max-width:400px){.sft-lang-btn{height:30px}.sft-lang-btn span{min-width:20px;height:22px;padding:0 4px;font-size:9.5px}}
    html[data-lang="bn"] body,html[data-lang="bn"] body *{font-family:'Plus Jakarta Sans','Hind Siliguri','Noto Sans Bengali',sans-serif}
    html[data-lang="bn"] .font-display,html[data-lang="bn"] .font-display *{font-family:'Sora','Hind Siliguri','Noto Sans Bengali',sans-serif}
    html[data-lang="bn"] .fas,html[data-lang="bn"] .fa,html[data-lang="bn"] .fa-solid{font-family:"Font Awesome 6 Free" !important}
</style>
<script src="assets/i18n.js?v=1"></script>
</head>
<body class="select-none">
    <?php $music_tracks = $user ? music_active_tracks() : []; ?>
    <?php if ($user && !empty($music_tracks)): ?>
    <!-- AUTHENTICATED-ONLY FLOATING BACKGROUND MUSIC PLAYER (lives outside #app-shell so page
         navigation never touches it — the audio element is never destroyed/recreated) -->
    <div class="music-player" id="music-player" aria-label="Background music player">
        <button type="button" class="music-player-toggle" id="music-player-toggle" aria-label="Open music player" aria-expanded="false">
            <i class="fas fa-music"></i>
        </button>
        <div class="music-player-panel">
            <div class="music-player-info">
                <span class="music-player-title" id="music-player-title"><?= e($music_tracks[0]['title']) ?></span>
                <span class="music-player-status" id="music-player-status">Starting music…</span>
            </div>
            <button type="button" class="music-control" id="music-play" aria-label="Play music" title="Play/Pause">
                <i class="fas fa-play"></i>
            </button>
            <button type="button" class="music-control stop" id="music-stop" aria-label="Stop music" title="Stop">
                <i class="fas fa-stop"></i>
            </button>
            <input class="music-volume" id="music-volume" type="range" min="0" max="1" step="0.05" value="0.3" aria-label="Music volume" title="Volume">
        </div>
    </div>
    <audio id="bg-music" playsinline preload="auto"></audio>
    <script>
    (function() {
        if (window.__sftMusicPlayerBound) return;
        window.__sftMusicPlayerBound = true;
        const player = document.getElementById('music-player');
        const toggle = document.getElementById('music-player-toggle');
        const audio = document.getElementById('bg-music');
        const playBtn = document.getElementById('music-play');
        const stopBtn = document.getElementById('music-stop');
        const volume = document.getElementById('music-volume');
        const status = document.getElementById('music-player-status');
        const title = document.getElementById('music-player-title');
        if (!player || !toggle || !audio || !playBtn || !stopBtn || !volume || !status) return;

        // Playlist comes from the database (Admin -> Music): add / delete songs there.
        const tracks = <?= json_encode($music_tracks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        if (!tracks.length) return;
        const playlist = tracks.map(function(t){ return t.url; });
        const trackTitles = tracks.map(function(t){ return t.title; });
        const trackIds = tracks.map(function(t){ return String(t.id); });
        const timeKey = function(i){ return 'sft_music_time_id_' + trackIds[i]; };
        let trackIndex = trackIds.indexOf(String(localStorage.getItem('sft_music_track_id') || ''));
        if (trackIndex < 0) trackIndex = 0;
        const savedVolume = localStorage.getItem('sft_music_volume');
        let musicStopped = localStorage.getItem('sft_music_stopped') === 'true';
        const savedTime = parseFloat(localStorage.getItem(timeKey(trackIndex)) || '0');
        audio.volume = savedVolume !== null ? Math.min(1, Math.max(0, Number(savedVolume))) : 0.3;
        audio.src = playlist[trackIndex];
        audio.load();
        if (title) title.textContent = trackTitles[trackIndex];
        volume.value = audio.volume;

        function updateUI() {
            const isPlaying = !audio.paused;
            playBtn.innerHTML = '<i class="fas fa-' + (isPlaying ? 'pause' : 'play') + '"></i>';
            playBtn.setAttribute('aria-label', isPlaying ? 'Pause music' : 'Play music');
            status.textContent = isPlaying ? 'Playing now' : (audio.currentTime > 0 ? 'Paused' : 'Tap play to start');
            toggle.innerHTML = '<i class="fas fa-' + (isPlaying ? 'volume-high' : 'music') + '"></i>';
        }

        let playAttempt = null;
        function loadTrack(index, shouldPlay) {
            trackIndex = (index + playlist.length) % playlist.length;
            localStorage.setItem('sft_music_track_id', trackIds[trackIndex]);
            localStorage.setItem(timeKey(trackIndex), '0');
            if (title) title.textContent = trackTitles[trackIndex];
            audio.src = playlist[trackIndex];
            audio.load();
            if (shouldPlay && !musicStopped) startMusic();
        }
        function startMusic() {
            if (musicStopped || !audio.paused) { updateUI(); return; }
            if (playAttempt) return;
            playAttempt = audio.play().then(function() {
                musicStopped = false; localStorage.setItem('sft_music_stopped', 'false');
                updateUI();
            }).catch(function() {
                status.textContent = 'Tap play to start';
                updateUI();
            }).finally(function() { playAttempt = null; });
        }

        toggle.addEventListener('click', function() {
            const open = player.classList.toggle('open');
            toggle.setAttribute('aria-expanded', String(open));
            toggle.setAttribute('aria-label', open ? 'Close music player' : 'Open music player');
        });
        playBtn.addEventListener('click', function() {
            if (audio.paused) {
                // Bug fix: after Stop, musicStopped stayed true so startMusic() returned
                // immediately and the song could never be started again.
                musicStopped = false;
                localStorage.setItem('sft_music_stopped', 'false');
                if (audio.error || !audio.src) { audio.src = playlist[trackIndex]; audio.load(); }
                startMusic();
            } else { audio.pause(); musicStopped = true; localStorage.setItem('sft_music_stopped', 'true'); updateUI(); }
        });
        stopBtn.addEventListener('click', function() {
            audio.pause();
            audio.currentTime = 0;
            musicStopped = true;
            localStorage.setItem('sft_music_stopped', 'true');
            localStorage.setItem(timeKey(trackIndex), '0');
            updateUI();
        });
        volume.addEventListener('input', function() {
            audio.volume = Number(volume.value);
            localStorage.setItem('sft_music_volume', volume.value);
        });
        audio.addEventListener('play', updateUI);
        audio.addEventListener('pause', updateUI);
        audio.addEventListener('error', function() {
            status.textContent = 'Music file unavailable';
            if (playlist.length > 1 && !musicStopped) setTimeout(function(){ loadTrack(trackIndex + 1, true); }, 800);
        });
        audio.addEventListener('ended', function() {
            localStorage.setItem(timeKey(trackIndex), '0');
            loadTrack(trackIndex + 1, true);
        });
        audio.addEventListener('timeupdate', function() {
            if (Math.floor(audio.currentTime * 2) % 2 === 0) localStorage.setItem(timeKey(trackIndex), String(audio.currentTime));
        });
        audio.addEventListener('loadedmetadata', function() {
            if (savedTime > 0 && Number.isFinite(audio.duration) && savedTime < audio.duration) audio.currentTime = savedTime;
            if (!musicStopped) startMusic();
        });
        audio.addEventListener('canplay', function() { if (!musicStopped && audio.paused) startMusic(); });

        function persistPosition() {
            if (!audio.paused) {
                localStorage.setItem(timeKey(trackIndex), String(audio.currentTime));
                localStorage.setItem('sft_music_stopped', 'false');
            }
        }
        window.addEventListener('pagehide', persistPosition);
        window.addEventListener('beforeunload', persistPosition);
        document.addEventListener('visibilitychange', function() {
            if (document.visibilityState === 'hidden') persistPosition();
        });

        function retryMusic() { if (!musicStopped && audio.paused) startMusic(); }
        document.addEventListener('pointerdown', retryMusic, {passive:true});
        document.addEventListener('keydown', retryMusic, {passive:true});
        document.addEventListener('visibilitychange', function(){ if(document.visibilityState==='visible') retryMusic(); });
        if (!musicStopped) startMusic(); else updateUI();
    })();
    </script>
    <?php endif; ?>

<div class="app-shell pb-28" id="app-shell" data-page="<?= e($current_page) ?>" data-authenticated="<?= $user ? '1' : '0' ?>">
    <header class="glass-strong site-header z-40">
        <a href="index.php" class="flex items-center gap-2 no-underline">
            <?php if ($site_logo): ?>
            <img src="<?= e(image_url($site_logo)) ?>" alt="<?= e($site_name) ?>" class="w-8 h-8 rounded-lg object-cover shadow-sm" onerror="this.hidden=true;">
            <?php endif; ?>
            <span class="font-display font-bold text-base text-slate-800 tracking-tight truncate" style="max-width:110px;"><?= e($site_name) ?></span>
        </a>
        <div class="site-header-actions">
        <div class="hdr-tools">
        <label class="global-currency-wrap" title="Preferred payment currency"><span>Currency</span><select id="global-currency-switch" aria-label="Preferred payment currency"><option value="BDT">৳ BDT</option><option value="USDT">₮ USDT</option></select></label>
        <button type="button" class="sft-lang-btn" aria-label="Language / ভাষা" title="Language / ভাষা" data-no-i18n><span data-l="en" class="on">EN</span><span data-l="bn">বাং</span></button>
        <button type="button" id="theme-toggle-btn" class="hdr-icon-btn rounded-full flex items-center justify-center flex-shrink-0" style="background:rgba(16,185,129,.12);color:#047857;" aria-label="Toggle dark mode" title="Dark / Light mode">
            <i class="fas fa-moon text-xs" id="theme-toggle-icon"></i>
        </button>
        <button type="button" id="pwa-install-icon-btn" class="hidden hdr-icon-btn rounded-full items-center justify-center flex-shrink-0" style="background:linear-gradient(135deg,#10b981,#047857); color:#fff; box-shadow:0 5px 12px -6px rgba(4,120,87,.7);" aria-label="Install app" title="Install App">
            <i class="fas fa-download text-xs"></i>
        </button>
        </div>
        <?php if ($user): ?>
        <?php $growth_unread = function_exists('growth_notif_unread_count') ? growth_notif_unread_count((int)$user['id']) : 0; ?>
        <button type="button" id="notif-bell-btn" class="relative hdr-icon-btn rounded-full flex items-center justify-center flex-shrink-0" style="background:rgba(16,185,129,.12);color:#047857;" aria-label="Notifications">
            <i class="fas fa-bell text-xs"></i>
            <span id="notif-badge" class="<?= $growth_unread > 0 ? '' : 'hidden' ?> absolute -top-1 -right-1 min-w-[16px] h-4 px-1 rounded-full bg-rose-500 text-white text-[9px] font-bold flex items-center justify-center"><?= $growth_unread > 9 ? '9+' : $growth_unread ?></span>
        </button>
        <a href="add-money.php" class="grad-brand hdr-wallet rounded-full text-xs font-bold text-[#ffffff] shadow-glow no-underline">
            <i class="fas fa-wallet"></i> <span class="js-currency-money" data-bdt="<?= e((string)$user['balance']) ?>">৳<?= number_format((float)$user['balance'], 2) ?></span>
        </a>
        <?php else: ?>
        <a href="login.php" class="grad-brand text-[#ffffff] px-3 py-2 rounded-full text-xs font-bold shadow-glow no-underline whitespace-nowrap">
            <i class="fas fa-sign-in-alt mr-1"></i> Login
        </a>
        <?php endif; ?>
        </div>
    </header>
    <script>
    (function(){
        const select=document.getElementById('global-currency-switch');
        if(!select) return;
        const supported=['BDT','USDT'];
        const rates={BDT:1,USDT:<?= json_encode($usdt_display_rate) ?>};
        const symbols={BDT:'৳',USDT:'₮'};
        function getCode(){ try{ const c=localStorage.getItem('sft_currency'); return supported.includes(c)?c:'BDT'; }catch(e){ return window.__sftCur||'BDT'; } }
        function setCode(c){ window.__sftCur=c; try{ localStorage.setItem('sft_currency',c); }catch(e){} }
        window.SFT_apply_currency=function(root){
            const code=getCode();
            const rate=rates[code]||1, symbol=symbols[code]||'৳';
            const sel=document.getElementById('global-currency-switch'); if(sel) sel.value=code;
            (root||document).querySelectorAll('.js-currency-money[data-bdt]').forEach(function(el){
                const bdt=Number(el.getAttribute('data-bdt')||0), converted=bdt/rate;
                el.textContent=symbol+converted.toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});
            });
            (root||document).querySelectorAll('[data-currency-code]').forEach(function(el){el.textContent=code;});
            // Site-wide: any remaining plain "৳123.45" text (wallet, orders,
            // history, refer, squad, flash messages...) follows the selected
            // currency. Original BDT text is remembered per text node so
            // switching back restores it exactly. Excluded: elements already
            // converted (.js-currency-money/.js-currency-text), real BDT
            // equivalents/rates marked data-no-currency, scripts/styles/inputs.
            try{
                const walker=document.createTreeWalker(root||document.body,NodeFilter.SHOW_TEXT,{acceptNode:function(n){
                    if(!n.nodeValue||n.nodeValue.indexOf('৳')===-1) return NodeFilter.FILTER_REJECT;
                    let el=n.parentElement;
                    while(el){ if(el.hasAttribute&&el.hasAttribute('data-no-currency')) return NodeFilter.FILTER_REJECT;
                        if(el.classList&&(el.classList.contains('js-currency-money')||el.classList.contains('js-currency-text'))) return NodeFilter.FILTER_REJECT;
                        if(['SCRIPT','STYLE','TEXTAREA','INPUT','SELECT'].includes(el.tagName)) return NodeFilter.FILTER_REJECT;
                        el=el.parentElement; }
                    return NodeFilter.FILTER_ACCEPT;
                }});
                const nodes=[]; let nd; while(nd=walker.nextNode()) nodes.push(nd);
                nodes.forEach(function(n){
                    if(!window.__sftOrigText) window.__sftOrigText=new WeakMap();
                    if(!window.__sftOrigText.has(n)) window.__sftOrigText.set(n,n.nodeValue);
                    const orig=window.__sftOrigText.get(n);
                    n.nodeValue = code==='BDT' ? orig : orig.replace(/৳\s?([0-9][0-9,]*(?:\.[0-9]+)?)/g,function(_,num){
                        const v=parseFloat(String(num).replace(/,/g,''))/rate;
                        return symbol+v.toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});
                    });
                });
            }catch(e){}
            // Free text that contains BDT amounts (notifications, messages): every "৳123.45" is
            // converted to the chosen currency. The original sentence is kept so it can be re-converted.
            (root||document).querySelectorAll('.js-currency-text').forEach(function(el){
                if(!el.hasAttribute('data-orig')) el.setAttribute('data-orig', el.textContent);
                const orig=el.getAttribute('data-orig')||'';
                el.textContent = code==='BDT' ? orig : orig.replace(/৳\s?([0-9][0-9,]*(?:\.[0-9]+)?)/g,function(_,n){
                    const v=parseFloat(String(n).replace(/,/g,''))/rate;
                    return symbol+v.toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});
                });
            });
        };
        window.SFT_fmt=function(bdt){
            const code=getCode(), rate=rates[code]||1, sym=symbols[code]||'৳';
            return sym+(Number(bdt||0)/rate).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});
        };
        select.value=getCode();
        select.addEventListener('change',function(){ setCode(select.value); window.SFT_apply_currency(document); document.dispatchEvent(new CustomEvent('sft:currency-change',{detail:{currency:select.value}})); });
        if(!window.SFT_currency_listener_bound){
            document.addEventListener('sft:currency-change',function(){ if(window.SFT_apply_currency) window.SFT_apply_currency(document); });
            // The header script runs BEFORE the page body exists on a full load, so re-apply
            // as soon as the DOM is parsed (not only after images finish) and after every PJAX page swap.
            document.addEventListener('DOMContentLoaded',function(){ window.SFT_apply_currency(document); });
            document.addEventListener('sft:page-ready',function(){ window.SFT_apply_currency(document); });
            window.addEventListener('load',function(){ window.SFT_apply_currency(document); });
            window.addEventListener('pageshow',function(){ window.SFT_apply_currency(document); });
            window.SFT_currency_listener_bound=true;
        }
        window.SFT_apply_currency(document);
    })();
    </script>

    <script>
    // Flash Sale Scheduler — ticking countdown for any element carrying
    // data-ends="Y-m-d H:i:s". Safari parses "Y-m-d H:i:s" unreliably, so the
    // string is normalised to ISO 8601 first. Cards for sales that just ended
    // fade out; the real price switch already happened server-side on reload.
    (function () {
        function tick() {
            document.querySelectorAll('[data-ends]').forEach(function (el) {
                var raw = el.getAttribute('data-ends');
                if (!raw) return;
                var iso = raw.indexOf('T') === -1 ? raw.replace(' ', 'T') : raw;
                var end = new Date(iso).getTime();
                if (isNaN(end)) return;
                var diff = end - Date.now();
                var textEl = el.querySelector('.fs-cd-text') || el;
                if (diff <= 0) { textEl.textContent = 'Ended'; el.style.opacity = '.5'; return; }
                var h = Math.floor(diff / 3600000);
                var m = Math.floor((diff % 3600000) / 60000);
                var s = Math.floor((diff % 60000) / 1000);
                var pad = function (n) { return String(n).padStart(2, '0'); };
                textEl.textContent = (h > 0 ? h + 'h ' : '') + pad(m) + 'm ' + pad(s) + 's';
            });
        }
        if (document.querySelector('[data-ends]')) { tick(); setInterval(tick, 1000); }
        document.addEventListener('sft:content-updated', tick);
    })();
    </script>

    <!-- Install App bottom sheet: opened by the persistent header button.
         Always available regardless of whether the browser's own
         beforeinstallprompt has fired yet, so there's always a working
         way to install. -->
    <div id="pwa-sheet-backdrop" class="hidden fixed inset-0 z-[60]" style="background:rgba(15,12,40,.5);">
        <div id="pwa-sheet" class="absolute left-0 right-0 bottom-0 rounded-t-3xl p-6" style="background:#ffffff; max-width:480px; margin:0 auto; box-shadow:0 -12px 40px -8px rgba(15,12,40,.35);">
            <div class="w-10 h-1.5 rounded-full mx-auto mb-5" style="background:#e2e8f0;"></div>
            <div class="flex items-center gap-3 mb-4">
                <div class="w-12 h-12 rounded-2xl overflow-hidden flex-shrink-0" style="box-shadow:0 8px 20px -8px rgba(124,58,237,.55);">
                    <img src="<?= e(pwa_icon_url('192')) ?>" alt="<?= e($site_name) ?>" class="w-full h-full object-cover">
                </div>
                <div>
                    <p class="font-display font-bold text-slate-800" id="pwa-sheet-title">Install App</p>
                    <p class="text-xs text-slate-500" id="pwa-sheet-subtitle">One tap, no browser tabs</p>
                </div>
            </div>
            <div id="pwa-sheet-body" class="text-sm text-slate-600 space-y-3 mb-5"></div>
            <button type="button" id="pwa-sheet-action" class="w-full btn-glow text-white font-bold py-3.5 rounded-xl text-sm mb-2">Install Now</button>
            <button type="button" id="pwa-sheet-close" class="w-full py-3 rounded-xl text-sm font-bold text-slate-500">Close</button>
        </div>
    </div>

    <?php if ($user): ?>
    <!-- Push permission prompt: a calm, dismissable ask (not shown again for
         30 days if declined) so instant browser alerts can fire for coupons,
         bonuses, price drops and referral rewards. -->
    <style>
        /* Notification permission sheet — moved to <body> by script so page transforms / PJAX can never make it jitter */
        #push-perm-backdrop { position:fixed; left:0; right:0; top:0; height:100%; height:100dvh; z-index:2147483000; display:none; align-items:flex-end; justify-content:center;
            background:rgba(12,10,36,.55); backdrop-filter:blur(4px); -webkit-backdrop-filter:blur(4px); overscroll-behavior:contain; touch-action:none; }
        #push-perm-backdrop.show { display:flex; animation:ppFade .28s ease both; }
        @keyframes ppFade { from { opacity:0; } }
        .pp-sheet { position:relative; width:100%; max-width:480px; overflow:hidden; border-radius:30px 30px 0 0; padding:14px 22px calc(22px + env(safe-area-inset-bottom,0px)); background:#fff; color:#14112b;
            box-shadow:0 -24px 50px -18px rgba(20,17,60,.55); transform:translate3d(0,100%,0); will-change:transform; touch-action:auto; }
        #push-perm-backdrop.show .pp-sheet { animation:ppUp .5s cubic-bezier(.16,1,.3,1) .04s forwards; }
        #push-perm-backdrop.closing { animation:ppOut .22s ease forwards; }
        #push-perm-backdrop.closing .pp-sheet { animation:ppDown .24s ease-in forwards; }
        @keyframes ppUp { to { transform:translate3d(0,0,0); } }
        @keyframes ppDown { from { transform:translate3d(0,0,0); } to { transform:translate3d(0,100%,0); } }
        @keyframes ppOut { to { opacity:0; } }
        .pp-glow { position:absolute; left:50%; top:-70px; width:280px; height:180px; transform:translateX(-50%); border-radius:50%; filter:blur(38px); opacity:.55; pointer-events:none;
            background:radial-gradient(circle,#a78bfa,#22d3ee 60%,transparent 72%); }
        .pp-grip { position:relative; width:42px; height:5px; border-radius:5px; margin:0 auto 18px; background:#e4e2f3; }
        .pp-bellwrap { position:relative; width:78px; height:78px; margin:0 auto 14px; }
        .pp-bell { position:absolute; inset:0; border-radius:26px; display:flex; align-items:center; justify-content:center; font-size:31px; color:#fff;
            background:linear-gradient(135deg,#7c3aed,#db2777); box-shadow:0 18px 28px -12px rgba(124,58,237,.85); }
        .pp-bell i { transform-origin:50% 8%; animation:ppRing 2.6s ease-in-out .6s infinite; }
        @keyframes ppRing { 0%,55%,100% { transform:rotate(0); } 8% { transform:rotate(16deg); } 16% { transform:rotate(-14deg); } 24% { transform:rotate(10deg); } 32% { transform:rotate(-8deg); } 40% { transform:rotate(4deg); } }
        .pp-wave { position:absolute; inset:0; border-radius:26px; border:2px solid rgba(124,58,237,.45); animation:ppWave 2.4s ease-out infinite; }
        .pp-wave.w2 { animation-delay:1.2s; }
        @keyframes ppWave { from { transform:scale(1); opacity:.9; } to { transform:scale(1.7); opacity:0; } }
        .pp-title { position:relative; text-align:center; font-family:'Sora',sans-serif; font-weight:800; font-size:20px; letter-spacing:-.01em; }
        .pp-sub { position:relative; text-align:center; margin:4px 0 16px; font-size:13px; color:#6f6b8f; }
        .pp-list { position:relative; display:grid; gap:9px; margin-bottom:18px; }
        .pp-item { display:flex; align-items:center; gap:12px; padding:10px 12px; border-radius:16px; background:#f6f4ff; border:1px solid rgba(124,58,237,.10); opacity:0; transform:translateY(10px); animation:ppItem .5s ease forwards; }
        .pp-item:nth-child(1) { animation-delay:.28s; } .pp-item:nth-child(2) { animation-delay:.38s; } .pp-item:nth-child(3) { animation-delay:.48s; }
        @keyframes ppItem { to { opacity:1; transform:none; } }
        .pp-item .ic { width:36px; height:36px; border-radius:12px; flex-shrink:0; display:flex; align-items:center; justify-content:center; color:#fff; font-size:15px; }
        .pp-item b { display:block; font-size:13.5px; font-weight:700; }
        .pp-item small { display:block; font-size:11.5px; color:#6f6b8f; margin-top:1px; }
        .pp-btn { position:relative; overflow:hidden; width:100%; border:0; cursor:pointer; padding:15px; border-radius:17px; font-size:15px; font-weight:800; color:#fff; -webkit-tap-highlight-color:transparent;
            background:linear-gradient(120deg,#7c3aed,#db2777,#7c3aed); background-size:250% 100%; animation:ppBtn 6s linear infinite; box-shadow:0 18px 26px -14px rgba(124,58,237,.95); transition:transform .15s ease, opacity .15s; }
        @keyframes ppBtn { to { background-position:250% 0; } }
        .pp-btn:active { transform:scale(.97); } .pp-btn:disabled { opacity:.65; }
        .pp-skip { width:100%; margin-top:6px; padding:12px; border:0; background:none; border-radius:14px; font-size:13.5px; font-weight:700; color:#8a86a8; cursor:pointer; }
        .pp-state { display:none; position:relative; text-align:center; padding:6px 0 4px; }
        .pp-sheet.is-ok .pp-main, .pp-sheet.is-denied .pp-main, .pp-sheet.is-ios .pp-main { display:none; }
        .pp-sheet.is-ok .pp-state.ok, .pp-sheet.is-denied .pp-state.denied, .pp-sheet.is-ios .pp-state.ios { display:block; }
        .pp-check { width:76px; height:76px; margin:4px auto 12px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:32px; color:#fff; background:linear-gradient(135deg,#34d399,#059669); box-shadow:0 18px 28px -12px rgba(5,150,105,.85); animation:ppPop .55s cubic-bezier(.2,1.9,.4,1) both; }
        .pp-check.warn { background:linear-gradient(135deg,#fbbf24,#f97316); box-shadow:0 18px 28px -12px rgba(249,115,22,.85); }
        @keyframes ppPop { from { transform:scale(.2); opacity:0; } }
        .pp-state h4 { font-family:'Sora',sans-serif; font-weight:800; font-size:18px; }
        .pp-state p { margin:5px 0 14px; font-size:12.5px; color:#6f6b8f; line-height:1.5; }
        html[data-theme="dark"] .pp-sheet { background:#15122b; color:#efeaff; }
        html[data-theme="dark"] .pp-grip { background:#2c2750; }
        html[data-theme="dark"] .pp-item { background:#1d1938; border-color:rgba(167,139,250,.16); }
        html[data-theme="dark"] .pp-sub, html[data-theme="dark"] .pp-item small, html[data-theme="dark"] .pp-state p { color:#a29cc8; }
        @media (prefers-reduced-motion:reduce) { .pp-sheet, .pp-sheet *, #push-perm-backdrop { animation-duration:.01ms !important; animation-iteration-count:1 !important; } .pp-sheet { transform:none; } }
    </style>
    <div id="push-perm-backdrop" role="dialog" aria-modal="true" aria-labelledby="pp-title">
        <div class="pp-sheet" id="pp-sheet">
            <div class="pp-glow"></div>
            <div class="pp-grip"></div>
            <div class="pp-main">
                <div class="pp-bellwrap"><span class="pp-wave"></span><span class="pp-wave w2"></span><div class="pp-bell"><i class="fas fa-bell"></i></div></div>
                <p class="pp-title" id="pp-title">Turn on notifications</p>
        <p class="pp-sub">Get alerts on this device, even when the site is closed</p>
                <div class="pp-list">
                    <div class="pp-item"><span class="ic" style="background:linear-gradient(135deg,#f59e0b,#ef4444);"><i class="fas fa-ticket"></i></span><span><b>Coupons &amp; bonuses</b><small>The moment one lands in your wallet</small></span></div>
                    <div class="pp-item"><span class="ic" style="background:linear-gradient(135deg,#f472b6,#db2777);"><i class="fas fa-heart"></i></span><span><b>Wishlist price drops</b><small>Never miss a cheaper package</small></span></div>
                    <div class="pp-item"><span class="ic" style="background:linear-gradient(135deg,#34d399,#059669);"><i class="fas fa-user-plus"></i></span><span><b>Referral rewards</b><small>Know when a friend joins</small></span></div>
                </div>
                <button type="button" id="push-perm-enable" class="pp-btn"><i class="fas fa-bell mr-1.5"></i> Enable Notifications</button>
                <button type="button" id="push-perm-skip" class="pp-skip">Not now</button>
            </div>
            <div class="pp-state ok"><div class="pp-check"><i class="fas fa-check"></i></div><h4>You're all set!</h4><p>Alerts will reach this device even when the site is closed.</p></div>
            <div class="pp-state ios"><div class="pp-check warn"><i class="fas fa-mobile-screen"></i></div><h4>Add the app to your Home Screen</h4><p>iPhone and iPad only allow alerts for installed apps. Tap <b>Share</b>, choose <b>Add to Home Screen</b>, open the app from there, then turn on notifications.</p><button type="button" id="push-perm-close-ios" class="pp-btn" style="animation:none;background:#4f46e5;">Got it</button></div>
            <div class="pp-state denied"><div class="pp-check warn"><i class="fas fa-bell-slash"></i></div><h4>Notifications are blocked</h4><p>Open your browser's site settings for this website, set <b>Notifications</b> to <b>Allow</b>, then reload the page.</p><button type="button" id="push-perm-close" class="pp-btn" style="animation:none;background:#4f46e5;">Got it</button></div>
        </div>
    </div>
    <script>
    (function(){
        window.__sftQuiet = <?= $sft_quiet ? 'true' : 'false' ?>;
        if (window.__sftQuiet) {
            clearTimeout(window.__sftPushTimer); window.__sftPushScheduled = false; window.__sftPushPromptScheduled = false;
            var __t = document.getElementById('sft-toast'); if (__t) __t.classList.remove('show');
        }

        var VAPID = <?= json_encode(push_public_key()) ?>;      // empty when the server cannot do background push
        var USER_ID = <?= (int)$user['id'] ?>;
        var ICON = <?= json_encode(pwa_icon_url('192')) ?>;
        var LAST_ID_KEY = 'sft_push_last_id';
        var SNOOZE_KEY = 'sft_push_snooze_until';
        var hasNotif = 'Notification' in window;
        var ua = navigator.userAgent || '';
        var isIOS = /iphone|ipad|ipod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        var standalone = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true;
        var needsInstall = isIOS && !standalone;                 // iPhone/iPad only allow alerts for the installed app
        var canPush = !!(VAPID && 'serviceWorker' in navigator && 'PushManager' in window);

        function ls(get, key, val) {
            try { if (get) return localStorage.getItem(key); if (val === null) localStorage.removeItem(key); else localStorage.setItem(key, val); } catch (e) {}
            return null;
        }

        // Keep exactly one copy of the sheet, attached to <body> (outside any transformed page container).
        var stale = document.querySelectorAll('body > #push-perm-backdrop');
        var local = document.querySelector('#push-perm-backdrop');
        stale.forEach(function(el){ if (el !== local) el.remove(); });
        var backdrop = document.getElementById('push-perm-backdrop');
        if (backdrop && backdrop.parentNode !== document.body) document.body.appendChild(backdrop);
        var sheet = document.getElementById('pp-sheet');

        function lockScroll(on) { document.body.style.overflow = on ? 'hidden' : ''; }
        function showPushSheet() {
            if (!backdrop || window.__sftPushOpen) return;
            window.__sftPushOpen = true;
            sheet.classList.remove('is-ok', 'is-denied', 'is-ios');
            if (!hasNotif && needsInstall) sheet.classList.add('is-ios');
            else if (hasNotif && Notification.permission === 'denied') sheet.classList.add('is-denied');
            backdrop.classList.remove('closing'); backdrop.classList.add('show');
            lockScroll(true);
        }
        function hidePushSheet() {
            if (!backdrop) return;
            backdrop.classList.add('closing');
            setTimeout(function(){ backdrop.classList.remove('show', 'closing'); lockScroll(false); window.__sftPushOpen = false; }, 240);
        }
        window.__sftOpenPushPermission = showPushSheet;
        window.__sftPushState = function() {
            if (!hasNotif) return needsInstall ? 'install' : 'unsupported';
            return Notification.permission;                        // default | granted | denied
        };

        // The service worker can take a while (or fail) to become ready. Never wait forever.
        function swReady(ms) {
            if (!('serviceWorker' in navigator)) return Promise.reject(new Error('no sw'));
            var ready = navigator.serviceWorker.getRegistration().then(function(r){
                return r || navigator.serviceWorker.register('./sw.php', { scope: './', updateViaCache: 'none' });
            }).then(function(){ return navigator.serviceWorker.ready; });
            var timeout = new Promise(function(_, rej){ setTimeout(function(){ rej(new Error('sw timeout')); }, ms || 6000); });
            return Promise.race([ready, timeout]);
        }

        function showBrowserNotification(n) {
            if (!hasNotif || Notification.permission !== 'granted') return;
            var options = { body: n.message || '', icon: ICON, badge: ICON, tag: n.id ? 'sft-n-' + n.id : 'sft-local', data: { link: n.link || './' } };
            swReady(6000).then(function(reg){ return reg.showNotification(n.title || '', options); })
                .catch(function(){ try { new Notification(n.title || '', options); } catch (e) {} });
        }

        // Called from the notification-bell poll while the site is open.
        window.__sftHandlePushCandidates = function(latest) {
            if (window.__sftQuiet || !hasNotif || Notification.permission !== 'granted' || !latest || !latest.length) return;
            if (ls(true, LAST_ID_KEY) === null) { ls(false, LAST_ID_KEY, String(latest[latest.length - 1].id || 0)); return; }
            var lastId = parseInt(ls(true, LAST_ID_KEY) || '0', 10);
            latest.forEach(function(n) { if (n.id > lastId) { showBrowserNotification(n); lastId = n.id; } });
            ls(false, LAST_ID_KEY, String(lastId));
        };

        function setBaseline() {
            if (ls(true, LAST_ID_KEY)) return;
            fetch('notifications.php?ajax=count', { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function(r){ if (!r.ok) throw new Error('count ' + r.status); return r.json(); })
                .then(function(data) { var l = data.latest || []; ls(false, LAST_ID_KEY, String(l.length ? l[l.length - 1].id : 0)); })
                .catch(function(){});
        }

        function b64uToBytes(s) {
            var pad = '='.repeat((4 - s.length % 4) % 4), b = (s + pad).replace(/-/g, '+').replace(/_/g, '/');
            var raw = atob(b), out = new Uint8Array(raw.length);
            for (var i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i);
            return out;
        }

        // Registers this device with the server so alerts arrive even when the site is closed.
        function subscribePush(welcome) {
            if (!canPush || !hasNotif || Notification.permission !== 'granted') return Promise.resolve(false);
            return swReady(8000).then(function(reg){
                return reg.pushManager.getSubscription().then(function(sub){
                    if (sub) return sub;
                    return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64uToBytes(VAPID) });
                }).catch(function(){
                    // An old subscription made with a different key blocks a new one: drop it and retry once.
                    return reg.pushManager.getSubscription().then(function(old){ return old ? old.unsubscribe() : true; })
                        .then(function(){ return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64uToBytes(VAPID) }); });
                });
            }).then(function(sub){
                var body = sub.toJSON(); body.action = 'subscribe'; body.welcome = !!welcome;
                return fetch('push-subscribe.php', { method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(body) });
            }).then(function(r){ return r.ok; }).catch(function(){ return false; });
        }
        window.__sftSubscribePush = subscribePush;

        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.addEventListener('message', function(ev){ if (ev.data && ev.data.type === 'sft-resubscribe') subscribePush(false); });
        }

        function onResult(permission) {
            var btn = document.getElementById('push-perm-enable'); if (btn) btn.disabled = false;
            if (permission === 'granted') {
                ls(false, SNOOZE_KEY, null);
                sheet.classList.add('is-ok');
                setBaseline();
                (canPush ? subscribePush(true) : Promise.resolve(false)).then(function(ok){
                    if (!ok) showBrowserNotification({ title: 'Notifications are on 🎉', message: 'You will now get alerts from <?= e(SITE_NAME) ?> while the site is open.', link: './' });
                });
                setTimeout(hidePushSheet, 1900);
            } else if (permission === 'denied') {
                sheet.classList.add('is-denied');
            } else {
                hidePushSheet();
            }
            if (window.__sftRefreshAlertBanner) window.__sftRefreshAlertBanner();
        }

        var enableBtn = document.getElementById('push-perm-enable');
        var skipBtn = document.getElementById('push-perm-skip');
        var closeBtn = document.getElementById('push-perm-close');
        var closeBtn2 = document.getElementById('push-perm-close-ios');
        if (enableBtn) enableBtn.onclick = function() {
            if (!hasNotif) { sheet.classList.add(needsInstall ? 'is-ios' : 'is-denied'); return; }
            enableBtn.disabled = true;
            var done = false;
            var finish = function(p){ if (done) return; done = true; onResult(p); };
            try {
                var r = Notification.requestPermission(finish);
                if (r && typeof r.then === 'function') r.then(finish, function(){ finish(Notification.permission); });
            } catch (e) { finish(Notification.permission); }
            setTimeout(function(){ finish(Notification.permission); }, 60000);
        };
        // "Not now" hides the sheet for one day instead of nagging on every page.
        if (skipBtn) skipBtn.onclick = function() { ls(false, SNOOZE_KEY, String(Date.now() + 86400000)); hidePushSheet(); if (window.__sftRefreshAlertBanner) window.__sftRefreshAlertBanner(); };
        if (closeBtn) closeBtn.onclick = hidePushSheet;
        if (closeBtn2) closeBtn2.onclick = hidePushSheet;
        if (backdrop) backdrop.onclick = function(e){ if (e.target === backdrop && !sheet.classList.contains('is-ok')) hidePushSheet(); };

        if (window.__sftQuiet || (!hasNotif && !needsInstall)) {
            // nothing to ask on this page / browser
        } else if (hasNotif && Notification.permission === 'default') {
            var snoozed = parseInt(ls(true, SNOOZE_KEY) || '0', 10) > Date.now();
            if (!snoozed && !window.__sftPushPromptScheduled && !window.__sftPushOpen) {
                window.__sftPushPromptScheduled = true;
                clearTimeout(window.__sftPushTimer);
                window.__sftPushTimer = setTimeout(showPushSheet, 1500);
            }
        } else if (hasNotif && Notification.permission === 'granted') {
            setBaseline();
            // Once per tab session, make sure this device is registered for this account.
            var syncKey = 'sft_push_synced_' + USER_ID;
            var already = false; try { already = sessionStorage.getItem(syncKey) === '1'; } catch (e) {}
            if (!already) { try { sessionStorage.setItem(syncKey, '1'); } catch (e) {} subscribePush(false); }
        }
    })();
    </script>
    <?php endif; ?>

    <?php if ($user): ?>
    <div id="notif-sheet-backdrop" class="hidden fixed inset-0 z-[60]" style="background:rgba(15,12,40,.5);">
        <div id="notif-sheet" class="absolute left-0 right-0 bottom-0 rounded-t-3xl p-6" style="background:#ffffff; max-width:480px; margin:0 auto; max-height:75vh; overflow-y:auto; box-shadow:0 -12px 40px -8px rgba(15,12,40,.35);">
            <div class="w-10 h-1.5 rounded-full mx-auto mb-5" style="background:#e2e8f0;"></div>
            <div class="flex items-center justify-between mb-4">
                <p class="font-display font-bold text-slate-800"><i class="fas fa-bell text-emerald-500 mr-1.5"></i>Notifications</p>
                <button type="button" id="notif-sheet-close" class="text-slate-400 text-sm"><i class="fas fa-xmark"></i></button>
            </div>
            <div id="notif-alert-banner"></div>
            <div id="notif-list"></div>
        </div>
    </div>
    <script>
    (function(){
        const btn = document.getElementById('notif-bell-btn');
        if (!btn) return;
        const badge = document.getElementById('notif-badge');
        const backdrop = document.getElementById('notif-sheet-backdrop');
        const list = document.getElementById('notif-list');
        function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
        // In-app toast: a new coupon / important notice pops up for every user
        // who has the site open (the current system is polling, not server push).
        function showToast(n) {
            var t = document.getElementById('sft-toast');
            if (!t) {
                t = document.createElement('div'); t.id = 'sft-toast';
                t.innerHTML = '<span class="t-ic"><i class="fas fa-bell"></i></span><div style="min-width:0;flex:1"><p class="t-title"></p><p class="t-msg"></p></div><button type="button" class="t-x" aria-label="Close"><i class="fas fa-xmark"></i></button>';
                document.body.appendChild(t);
                t.addEventListener('click', function(ev){ if (ev.target.closest('.t-x')) { ev.stopPropagation(); clearTimeout(t._hide); t.classList.remove('show'); return; } t.classList.remove('show'); if (t.dataset.link && t.dataset.link !== '#') window.location.href = t.dataset.link; else openPanel(); });
            }
            t.querySelector('.t-title').textContent = n.title || '';
            t.querySelector('.t-msg').textContent = n.message || '';
            t.dataset.link = n.link || '#';
            void t.offsetWidth; t.classList.add('show');
            clearTimeout(t._hide); t._hide = setTimeout(function(){ t.classList.remove('show'); }, 7000);
        }
        function handleToasts(latest) {
            if (window.__sftQuiet || !latest || !latest.length) return;
            var KEY = 'sft_toast_last_id';
            var maxId = latest.reduce(function(m, n){ return Math.max(m, parseInt(n.id, 10) || 0); }, 0);
            var last = localStorage.getItem(KEY);
            if (last === null) { localStorage.setItem(KEY, String(maxId)); return; } // first visit: no burst
            var skip = window.__sftHomeAlertIds || [];
            var fresh = latest.filter(function(n){ var id = parseInt(n.id, 10) || 0; return id > parseInt(last, 10) && skip.indexOf(id) === -1; });
            if (fresh.length) { showToast(fresh[fresh.length - 1]); localStorage.setItem(KEY, String(maxId)); }
        }
        function renderBadge(n) {
            if (!badge) return;
            if (n > 0) { badge.textContent = n > 9 ? '9+' : n; badge.classList.remove('hidden'); }
            else { badge.classList.add('hidden'); }
        }
        function poll() {
            fetch('notifications.php?ajax=count', { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Cache-Control': 'no-cache' } })
                .then(r => { if (!r.ok) throw new Error('notification count ' + r.status); return r.json(); }).then(data => {
                    renderBadge(data.unread || 0);
                    handleToasts(data.latest || []);
                    if (window.__sftHandlePushCandidates) window.__sftHandlePushCandidates(data.latest || []);
                }).catch(() => {});
        }
        function openPanel() {
            backdrop.classList.remove('hidden'); backdrop.classList.add('flex');
            list.innerHTML = '<div class="text-center text-slate-400 text-xs py-6"><i class="fas fa-spinner fa-spin"></i></div>';
            fetch('notifications.php?ajax=list', { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Cache-Control': 'no-cache' } })
                .then(r => { if (!r.ok) throw new Error('notification list ' + r.status); return r.json(); }).then(data => {
                    if (!data.items || !data.items.length) {
                        list.innerHTML = '<div class="text-center text-slate-400 text-xs py-6">No notifications</div>';
                    } else {
                        list.innerHTML = data.items.map(function(n){
                            return '<a href="' + esc(n.link || '#') + '" class="block p-3 rounded-xl mb-2 no-underline" style="background:' + (n.is_read ? '#f8fafc' : '#ecfdf5') + ';">' +
                                '<p class="text-xs font-bold text-slate-700">' + esc(n.title) + '</p>' +
                                '<p class="text-[11px] text-slate-500 mt-0.5 js-currency-text">' + esc(n.message) + '</p>' +
                                '<p class="text-[10px] text-slate-400 mt-1">' + esc(n.time_ago) + '</p></a>';
                        }).join('');
                        if (window.SFT_apply_currency) window.SFT_apply_currency(list);
                    }
                    fetch('notifications.php?ajax=mark_read', { method: 'POST', credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                    renderBadge(0);
                }).catch(() => { list.innerHTML = '<div class="text-center text-rose-400 text-xs py-6">Failed to load</div>'; });
        }
        function closePanel() { backdrop.classList.add('hidden'); backdrop.classList.remove('flex'); }
        // The bell ALWAYS opens the list. Turning on alerts is offered inside the panel,
        // so skipping the permission sheet never locks people out of their notifications.
        function refreshAlertBanner() {
            var box = document.getElementById('notif-alert-banner');
            if (!box) return;
            var st = window.__sftPushState ? window.__sftPushState() : 'unsupported';
            var html = '';
            if (!window.__sftQuiet && (st === 'default' || st === 'install')) {
                html = '<button type="button" id="notif-alert-enable" class="w-full flex items-center gap-3 text-left p-3 rounded-xl mb-3" style="background:linear-gradient(135deg,#7c3aed,#db2777);color:#fff;border:0;">' +
                    '<span style="width:34px;height:34px;border-radius:11px;background:rgba(255,255,255,.2);display:flex;align-items:center;justify-content:center;flex:none;"><i class="fas fa-bell"></i></span>' +
                    '<span style="min-width:0;"><b style="display:block;font-size:12.5px;">Turn on alerts</b><small style="font-size:11px;opacity:.85;">Get coupons and order updates even when the site is closed</small></span></button>';
            } else if (!window.__sftQuiet && st === 'denied') {
                html = '<p class="text-[11px] p-3 rounded-xl mb-3" style="background:#fff7ed;color:#9a3412;"><i class="fas fa-bell-slash mr-1"></i>Alerts are blocked in your browser. Open site settings, set Notifications to Allow, then reload.</p>';
            }
            box.innerHTML = html;
            var b = document.getElementById('notif-alert-enable');
            if (b) b.addEventListener('click', function(){ closePanel(); if (window.__sftOpenPushPermission) window.__sftOpenPushPermission(); });
        }
        window.__sftRefreshAlertBanner = refreshAlertBanner;
        btn.addEventListener('click', function(){ refreshAlertBanner(); openPanel(); });
        const closeBtn = document.getElementById('notif-sheet-close');
        if (closeBtn) closeBtn.addEventListener('click', closePanel);
        backdrop.addEventListener('click', function(e){ if (e.target === backdrop) closePanel(); });
        poll();
        // Poll only while the tab is visible. This avoids background requests and
        // duplicate browser alerts on mobile while keeping foreground alerts fast.
        if (!window.__sftNotifPoll) {
            window.__sftNotifPoll = true;
            var schedulePoll = function() {
                if (document.visibilityState === 'visible') poll();
                window.__sftNotifTimer = setTimeout(schedulePoll, document.visibilityState === 'visible' ? 15000 : 60000);
            };
            window.addEventListener('visibilitychange', function(){
                if (document.visibilityState === 'visible') { clearTimeout(window.__sftNotifTimer); poll(); schedulePoll(); }
            });
            window.__sftNotifTimer = setTimeout(schedulePoll, 15000);
        }
    })();
    </script>
    <?php endif; ?>

    <?php
    $notice = get_setting('notice', '');
    if ($notice && $current_page === 'index.php' && !$sft_quiet):
    ?>
    <div class="px-3 mt-3">
        <div class="glass rounded-xl p-3 relative overflow-hidden border-l-2" style="border-left-color:#10b981;">
            <div class="font-display font-bold text-xs mb-1 text-brand"><i class="fas fa-bullhorn mr-1"></i> Notice</div>
            <div class="text-sm overflow-hidden text-slate-600"><span class="notice-scroll"><?= e($notice) ?></span></div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($flash): ?>
    <div class="px-3 mt-3">
        <div class="glass rounded-xl p-3 text-sm flex items-center gap-2 <?= $flash['type'] === 'success' ? 'text-emerald-600' : 'text-rose-600' ?>">
            <i class="fas <?= $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
            <?= e($flash['message']) ?>
        </div>
    </div>
    <?php endif; ?>

    <main class="p-3">
    <?php
    // ---- Back bar for inner pages (everything opened from Account / the menu) ----
    $back_pages = [
        'history.php'       => ['Order History',  'account.php'],
        'add-money.php'     => ['Add Money',      'account.php'],
        'refer.php'         => ['Refer & Earn',   'account.php'],
        'wishlist.php'      => ['My Wishlist',    'account.php'],
        'gifts.php'         => ['My Gifts',       'account.php'],
        'gift-claim.php'    => ['Claim Gift',     'gifts.php'],
        'player-card.php'   => ['Player Card',    'account.php'],
        'wrapped.php'       => ['SFT Wrapped',    'account.php'],
        'squad.php'         => ['Squad Wallet',   'account.php'],
        'pay-requests.php'  => ['Ask a Friend',   'account.php'],
        'spin.php'          => ['Spin & Win',     'account.php'],
        'badges.php'        => ['My Badges',      'account.php'],
        'districts.php'     => ['District War',   'account.php'],
        'support.php'       => ['Help & Support', 'account.php'],
        'leaderboard.php'   => ['Leaderboard',    'index.php'],
        'tutorial.php'      => ['Tutorial',       'index.php'],
        'track.php'         => ['Track Order',    'history.php'],
        'privacy-policy.php'=> ['Privacy Policy', 'index.php'],
    ];
    if ($user && isset($back_pages[$current_page])):
        [$back_title, $back_fallback] = $back_pages[$current_page]; ?>
    <style>
        .pg-back { display:flex; align-items:center; gap:11px; margin:-2px 0 10px; animation:pgBackIn .45s cubic-bezier(.2,.9,.25,1) both; }
        @keyframes pgBackIn { from { opacity:0; transform:translateX(-14px); } to { opacity:1; transform:none; } }
        .pg-back-btn { position:relative; width:42px; height:42px; flex-shrink:0; border-radius:15px; display:flex; align-items:center; justify-content:center; text-decoration:none; font-size:15px; color:#fff;
            background:linear-gradient(135deg,#10b981,#0f766e); box-shadow:0 14px 22px -12px rgba(15,118,110,.95); transition:transform .18s cubic-bezier(.2,1.6,.4,1); -webkit-tap-highlight-color:transparent; }
        .pg-back-btn::after { content:''; position:absolute; inset:0; border-radius:inherit; background:linear-gradient(135deg,rgba(255,255,255,.35),transparent 55%); pointer-events:none; }
        .pg-back-btn:active { transform:scale(.86) translateX(-2px); }
        .pg-back-btn i { transition:transform .2s ease; }
        .pg-back-btn:active i { transform:translateX(-3px); }
        .pg-back-title { min-width:0; font-family:'Sora',sans-serif; font-weight:800; font-size:17px; letter-spacing:-.01em; color:#0f2f28; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .pg-back-crumb { display:block; font-family:inherit; font-size:10.5px; font-weight:800; letter-spacing:.1em; text-transform:uppercase; color:#6b8079; margin-bottom:1px; }
        html[data-theme="dark"] .pg-back-title { color:#e7f5ef; }
        html[data-theme="dark"] .pg-back-crumb { color:#8fb0a4; }
        @media (prefers-reduced-motion:reduce) { .pg-back { animation:none; } }
    </style>
    <div class="pg-back">
        <a href="<?= e($back_fallback) ?>" class="pg-back-btn" aria-label="Go back"
           onclick="(function(e){var st=history.state||{},same=false;try{same=document.referrer&&new URL(document.referrer).origin===location.origin;}catch(x){}if(history.length>1&&(st.pjax||same)){e.preventDefault();history.back();}})(event)"><i class="fas fa-arrow-left"></i></a>
        <div class="min-w-0"><span class="pg-back-crumb"><?= $back_fallback === 'account.php' ? 'Account' : 'Back' ?></span><h1 class="pg-back-title"><?= e($back_title) ?></h1></div>
    </div>
    <?php endif; ?>
