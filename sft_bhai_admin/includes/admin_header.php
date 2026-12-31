<?php
// Expects $page_title and $page_icon to be set before including this file.
$admin_username = $_SESSION['admin_username'] ?? 'Admin';
$site_name_adm = get_setting('site_name', 'SFT TOPUP');
$flash_adm = flash_get();
$nav_items = [
    ['index.php',      'fa-gauge-high',        'Dashboard'],
    ['orders.php',     'fa-cart-shopping',     'Orders'],
    ['deposits.php',   'fa-money-bill-wave',   'Deposits'],
    ['usdt-test.php',  'fa-coins',             'USDT (Crypto)'],
    ['users.php',      'fa-users',             'Users'],
    ['banned-users.php','fa-user-slash',        'Ban List'],
    ['categories.php', 'fa-layer-group',       'Categories'],
    ['banners.php',    'fa-images',            'Banners'],
    ['services.php',   'fa-gamepad',           'Games'],
    ['provider-prices.php', 'fa-tags',         'Provider Prices'],
    ['price-manager.php', 'fa-bolt',           'Quick Prices'],
    ['products.php',   'fa-box',               'Products'],
    ['bay2game-sync.php', 'fa-arrows-rotate',  'Bay2Game Sync'],
    ['freeunipin.php', 'fa-bolt-lightning',    'Free Unipin'],
    ['zbrlike.php',    'fa-thumbs-up',         'ZBR X LIKE'],
    ['image-check.php', 'fa-image',            'Logo Check'],
    ['reports.php',   'fa-chart-line',        'Profit Reports'],
    ['profit-manager.php', 'fa-calculator',   'Profit Manager'],
    ['growth.php',     'fa-gift',              'Growth Tools'],
    ['tutorials.php',  'fa-circle-play',       'Tutorials'],
    ['music.php',      'fa-music',             'Music'],
    ['uid-api.php',    'fa-id-card',           'UID Checker API'],
    ['pwa.php',        'fa-mobile-screen',     'App Icon (PWA)'],
    ['flash-sales.php', 'fa-bolt',             'Flash Sales'],
    ['fraud.php',      'fa-shield-halved',     'Fraud Review'],
    ['settings.php',   'fa-gear',              'Settings'],
];
$current_admin_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($page_title ?? 'Admin') ?> — <?= e($site_name_adm) ?> Admin</title>
    <meta name="theme-color" content="#0a1420">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        tailwind.config = { theme: { extend: {
            fontFamily: { display: ["'Outfit'", 'sans-serif'], sans: ["'Inter'", 'sans-serif'] },
            boxShadow: { glow: '0 0 30px -5px rgba(16,185,129,0.5)' },
            colors: {
                gold: { 50: '#ecfdf5', 400: '#34d399', 500: '#10b981', 600: '#047857' },
                sapphire: { 50: '#fffbeb', 400: '#fbbf24', 500: '#f59e0b', 600: '#b45309' },
                violet: { 50: '#ecfdf5', 400: '#34d399', 500: '#10b981', 600: '#047857' },
            }
        } } }
    </script>
    <style>
        * { font-family: 'Inter', sans-serif; -webkit-tap-highlight-color: transparent; }
        .font-display { font-family: 'Outfit', sans-serif; }
        body {
            background:
                radial-gradient(45% 30% at 8% 0%, rgba(16,185,129,0.08), transparent 60%),
                radial-gradient(40% 26% at 100% 0%, rgba(245,158,11,0.07), transparent 60%),
                #f3f6f8;
        }
        .sidebar {
            background:
                radial-gradient(120% 55% at 0% 0%, rgba(16,185,129,0.28), transparent 55%),
                radial-gradient(90% 50% at 100% 100%, rgba(245,158,11,0.30), transparent 55%),
                linear-gradient(180deg, #0d1522 0%, #0a1420 60%, #08101a 100%);
            border-right: 1px solid rgba(255,255,255,0.05);
        }
        .side-link { color: #93a3ba; transition: all .18s ease; position: relative; }
        .side-link:hover { color: #fff; background: rgba(255,255,255,0.06); }
        .side-link.active {
            color: #fff;
            background: linear-gradient(90deg, rgba(16,185,129,0.22), rgba(245,158,11,0.14) 70%, transparent);
            box-shadow: inset 0 0 0 1px rgba(255,255,255,0.06);
        }
        .side-link.active::before {
            content: ''; position: absolute; left: -16px; top: 50%; transform: translateY(-50%);
            width: 3px; height: 60%; border-radius: 3px;
            background: linear-gradient(180deg,#34d399,#047857);
            box-shadow: 0 0 10px rgba(16,185,129,0.7);
        }
        .card {
            background: #fff;
            border: 1px solid #eaedf1;
            border-radius: 18px;
            box-shadow: 0 1px 2px rgba(10,20,30,0.02), 0 10px 24px -18px rgba(10,20,30,0.14);
            transition: box-shadow .2s ease, border-color .2s ease, transform .15s ease;
        }
        .card:hover { border-color: #d9f0ee; box-shadow: 0 2px 6px rgba(10,20,30,0.03), 0 16px 30px -18px rgba(10,20,30,0.18); }
        .grad-brand { background: linear-gradient(135deg,#6ee7b7 0%,#10b981 45%,#047857 100%); }
        .grad-text { background: linear-gradient(135deg,#047857,#b45309); -webkit-background-clip: text; background-clip: text; color: transparent; }
        .btn-glow {
            background: linear-gradient(135deg,#6ee7b7,#10b981 55%,#047857);
            box-shadow: 0 8px 20px -6px rgba(16,185,129,0.55), 0 1px 0 0 rgba(255,255,255,0.4) inset;
            transition: all .2s;
        }
        .btn-glow:hover { filter: brightness(1.06); box-shadow: 0 10px 24px -6px rgba(16,185,129,0.65), 0 1px 0 0 rgba(255,255,255,0.4) inset; }
        .btn-glow:active { transform: scale(0.97); }
        .badge-dot { width: 6px; height: 6px; border-radius: 50%; display: inline-block; margin-right: 5px; }
        .badge-active { color: #05966950; }
        .badge-pill { display: inline-flex; align-items: center; padding: 2px 9px; border-radius: 999px; font-weight: 700; font-size: 11px; }
        .badge-pill.on { background: #ecfdf5; color: #059669; }
        .badge-pill.on .badge-dot { background: #10b981; box-shadow: 0 0 6px rgba(16,185,129,0.6); }
        .badge-pill.off { background: #fff1f2; color: #e11d48; }
        .badge-pill.off .badge-dot { background: #f43f5e; }
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-thumb { background: #d3dbe0; border-radius: 10px; }
        input, select, textarea { transition: all .15s; }
        input:focus, select:focus, textarea:focus { outline: none; border-color: #10b981 !important; box-shadow: 0 0 0 3px rgba(16,185,129,0.14); }
        #mobileSidebar { transition: transform .25s ease; height: 100vh; height: 100dvh; max-height: 100dvh; overflow-y: auto; overscroll-behavior: contain; -webkit-overflow-scrolling: touch; }
        #mobileSidebar > * { flex-shrink: 0; }
        #mobileSidebar nav { padding-bottom: 1rem; }
        .sidebar-last-spacer { height: calc(84px + env(safe-area-inset-bottom, 0px)); flex-shrink: 0; }
        @media (min-width:1024px) { aside.sidebar.sticky { height: 100vh; height: 100dvh; } }
        body.sb-lock { overflow: hidden; }
        .sidebar::-webkit-scrollbar { width: 0; }
        html { scroll-behavior: auto; }

        /* ==== Save overlay + scroll-restore support (see admin_footer.php) ==== */
        #admin-save-overlay {
            position: fixed; inset: 0; z-index: 9999; display: none;
            align-items: center; justify-content: center;
            background: rgba(10,20,30,0.35); backdrop-filter: blur(2px);
        }
        #admin-save-overlay.show { display: flex; }
        #admin-save-overlay .box {
            background: #fff; border-radius: 16px; padding: 18px 26px;
            display: flex; align-items: center; gap: 12px;
            box-shadow: 0 20px 50px -12px rgba(10,20,30,0.35);
        }
        #admin-save-overlay .spinner {
            width: 20px; height: 20px; border-radius: 50%;
            border: 3px solid #ffe3cf; border-top-color: #10b981;
            animation: admin-spin .7s linear infinite;
        }
        @keyframes admin-spin { to { transform: rotate(360deg); } }
    </style>
</head>

<body class="min-h-screen text-slate-800">
<div id="admin-save-overlay"><div class="box"><span class="spinner"></span><span class="text-sm font-semibold text-slate-700">Saving changes…</span></div></div>
<div class="flex min-h-screen">

    <!-- Desktop Sidebar -->
    <aside class="sidebar w-64 flex-shrink-0 hidden lg:flex flex-col py-6 px-4 sticky top-0 h-screen overflow-y-auto">
        <a href="index.php" class="flex items-center gap-2.5 px-2 mb-8 no-underline">
            <div class="w-9 h-9 rounded-xl grad-brand flex items-center justify-center shadow-glow flex-shrink-0">
                <i class="fas fa-bolt text-[#ffffff] text-sm"></i>
            </div>
            <div class="min-w-0">
                <p class="font-display font-bold text-white text-sm leading-tight truncate"><?= e($site_name_adm) ?></p>
                <p class="text-[10px] text-slate-400 tracking-wide uppercase">Admin Panel</p>
            </div>
        </a>
        <nav class="flex-1 space-y-1 pb-2">
            <?php foreach ($nav_items as [$href, $icon, $label]): ?>
            <a href="<?= e(admin_url($href)) ?>" class="side-link flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold no-underline <?= $current_admin_page === $href ? 'active' : '' ?>">
                <i class="fas <?= $icon ?> w-4 text-center text-[13px]"></i> <?= $label ?>
            </a>
            <?php endforeach; ?>
        </nav>
        <div class="border-t border-white/10 pt-4 mt-4">
            <div class="flex items-center gap-2.5 px-2 mb-3">
                <div class="w-8 h-8 rounded-full bg-white/10 flex items-center justify-center flex-shrink-0">
                    <i class="fas fa-user-shield text-slate-300 text-xs"></i>
                </div>
                <p class="text-xs font-semibold text-slate-200 truncate"><?= e($admin_username) ?></p>
            </div>
            <a href="<?= e(admin_url('logout.php')) ?>?t=<?= urlencode(csrf_token()) ?>" class="flex items-center gap-2 px-3 py-2.5 rounded-xl text-sm font-semibold text-rose-300 hover:bg-rose-500/10 transition no-underline">
                <i class="fas fa-right-from-bracket w-4 text-center text-[13px]"></i> Logout
            </a>
            <a href="<?= e(SITE_URL . '/index.php') ?>" target="_blank" class="flex items-center gap-2 px-3 py-2 rounded-xl text-xs font-semibold text-slate-400 hover:text-white transition no-underline mt-1">
                <i class="fas fa-arrow-up-right-from-square w-4 text-center text-[11px]"></i> View Site
            </a>
        </div>
    </aside>

    <!-- Mobile Sidebar -->
    <div id="mobileOverlay" class="fixed inset-0 bg-black/50 z-40 hidden lg:hidden" onclick="toggleSidebar()"></div>
    <aside id="mobileSidebar" class="sidebar w-64 fixed inset-y-0 left-0 z-50 flex flex-col py-6 px-4 -translate-x-full lg:hidden overflow-y-auto overscroll-contain" style="padding-bottom:0">
        <div class="flex items-center justify-between mb-8 px-2">
            <a href="index.php" class="flex items-center gap-2.5 no-underline">
                <div class="w-9 h-9 rounded-xl grad-brand flex items-center justify-center shadow-glow flex-shrink-0">
                    <i class="fas fa-bolt text-[#ffffff] text-sm"></i>
                </div>
                <p class="font-display font-bold text-white text-sm truncate"><?= e($site_name_adm) ?></p>
            </a>
            <button onclick="toggleSidebar()" class="text-slate-400 w-8 h-8 flex items-center justify-center"><i class="fas fa-xmark"></i></button>
        </div>
        <nav class="flex-1 space-y-1 pb-2">
            <?php foreach ($nav_items as [$href, $icon, $label]): ?>
            <a href="<?= e(admin_url($href)) ?>" class="side-link flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold no-underline <?= $current_admin_page === $href ? 'active' : '' ?>">
                <i class="fas <?= $icon ?> w-4 text-center text-[13px]"></i> <?= $label ?>
            </a>
            <?php endforeach; ?>
        </nav>
        <a href="logout.php?t=<?= urlencode(csrf_token()) ?>" class="flex items-center gap-2 px-3 py-2.5 rounded-xl text-sm font-semibold text-rose-300 hover:bg-rose-500/10 transition no-underline">
            <i class="fas fa-right-from-bracket w-4 text-center text-[13px]"></i> Logout
        </a>
        <div class="sidebar-last-spacer"></div>
    </aside>

    <!-- Main content -->
    <div class="flex-1 min-w-0">
        <!-- Topbar -->
        <header class="bg-white border-b border-slate-100 px-4 lg:px-8 py-4 flex items-center justify-between sticky top-0 z-30">
            <div class="flex items-center gap-3 min-w-0">
                <button onclick="toggleSidebar()" class="lg:hidden w-9 h-9 rounded-lg bg-slate-100 flex items-center justify-center flex-shrink-0">
                    <i class="fas fa-bars text-slate-600"></i>
                </button>
                <div class="min-w-0">
                    <h1 class="font-display font-bold text-lg text-slate-800 flex items-center gap-2 truncate">
                        <i class="fas <?= e($page_icon ?? 'fa-gauge-high') ?> grad-text text-base"></i>
                        <?= e($page_title ?? 'Dashboard') ?>
                    </h1>
                </div>
            </div>
            <a href="logout.php?t=<?= urlencode(csrf_token()) ?>" class="lg:hidden w-9 h-9 rounded-lg bg-rose-50 flex items-center justify-center flex-shrink-0">
                <i class="fas fa-right-from-bracket text-rose-500 text-sm"></i>
            </a>
        </header>

        <div class="p-4 lg:p-8 max-w-5xl">
            <?php if ($flash_adm): ?>
            <div class="mb-4 p-3.5 rounded-xl text-sm font-medium flex items-center gap-2 <?= $flash_adm['type'] === 'success' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' ?>">
                <i class="fas <?= $flash_adm['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
                <?= e($flash_adm['message']) ?>
            </div>
            <?php endif; ?>
            <?php if (!empty($msg)): ?>
            <div class="mb-4 p-3.5 rounded-xl text-sm font-medium flex items-center gap-2 bg-emerald-50 text-emerald-700">
                <i class="fas fa-circle-check"></i> <?= e($msg) ?>
            </div>
            <?php endif; ?>
