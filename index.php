<?php
require 'config.php';

// Fetch active banners for the homepage slider
$banners = db()->query("SELECT * FROM banners WHERE status = 1 ORDER BY sort_order ASC, id ASC")->fetchAll();

// Fetch categories
$categories = db()->query("SELECT * FROM categories WHERE status = 1 ORDER BY sort_order ASC, id ASC")->fetchAll();

// Fetch services/games
$services = db()->query("SELECT s.*, c.name as category_name FROM services s JOIN categories c ON c.id = s.category_id WHERE s.status = 1 ORDER BY s.sort_order ASC, s.id ASC")->fetchAll();

// Fetch latest orders — public live feed hides only unpaid Instant Pay
// attempts (awaiting_payment): no payment was made, so it is not an order
// yet. Paid/processing/completed plus cancelled and refunded orders show.
$latest_orders = db()->query("SELECT o.*, u.name as user_name, p.name as product_name, p.provider_pack, s.name as service_name, s.provider_game_code FROM orders o JOIN users u ON u.id = o.user_id JOIN products p ON p.id = o.product_id JOIN services s ON s.id = o.service_id WHERE o.status <> 'awaiting_payment' ORDER BY o.created_at DESC LIMIT 10")->fetchAll();

require 'includes/header.php';
?>

<?php
$home_social = [
    ['key' => 'community_telegram_link', 'fallback' => 'telegram_link', 'name' => 'Telegram', 'default' => 'https://t.me/saifbhai1111', 'handle' => 'Join the live community', 'icon' => 'fa-telegram-plane', 'class' => 'home-social-telegram', 'accent' => 'Community updates, offers & instant support'],
    ['key' => 'community_facebook_link', 'fallback' => 'facebook_link', 'name' => 'Facebook', 'handle' => 'Follow our official page', 'icon' => 'fa-facebook-f', 'class' => 'home-social-facebook', 'accent' => 'New offers, announcements & gaming posts'],
    ['key' => 'community_youtube_link', 'fallback' => 'youtube_link', 'name' => 'YouTube', 'default' => 'https://www.youtube.com/@sftteambd', 'handle' => 'Watch and subscribe', 'icon' => 'fa-youtube', 'class' => 'home-social-youtube', 'accent' => 'Top-up tutorials, tips & new videos'],
    ['key' => 'community_tiktok_link', 'fallback' => 'tiktok_link', 'name' => 'TikTok', 'handle' => 'Follow for quick tips', 'icon' => 'fa-tiktok', 'class' => 'home-social-tiktok', 'accent' => 'Short gaming tips, offers & highlights'],
];
$home_social_active = $home_social;
?>
<style>
    .home-page { --home-ink:#12352b; --home-muted:#71837c; --home-line:rgba(18,53,43,.09); }
    .home-trustbar { display:flex; align-items:center; gap:9px; padding:9px 12px; margin-bottom:12px; border:1px solid rgba(16,185,129,.16); border-radius:15px; background:rgba(236,253,245,.72); color:#047857; font-size:10px; font-weight:800; }
    .home-trustbar .pulse { width:7px; height:7px; flex-shrink:0; border-radius:50%; background:#10b981; box-shadow:0 0 0 5px rgba(16,185,129,.12); animation:homePulse 1.8s ease-in-out infinite; }
    @keyframes homePulse { 0%,100%{opacity:1} 50%{opacity:.45} }
    .home-community { position:relative; overflow:visible; margin:0 0 18px; padding:16px; border-radius:24px; background:radial-gradient(70% 100% at 100% 0%,rgba(251,191,36,.2),transparent 55%),linear-gradient(135deg,#0f2f28 0%,#047857 60%,#312e81 100%); box-shadow:0 20px 38px -24px rgba(4,120,87,.72); }
    .home-community::after { content:''; position:absolute; width:180px; height:180px; right:-80px; top:-85px; border:1px solid rgba(255,255,255,.15); border-radius:50%; box-shadow:0 0 0 17px rgba(255,255,255,.04),0 0 0 35px rgba(255,255,255,.025); pointer-events:none; }
    .home-community > * { position:relative; z-index:1; }
    .home-community-head { display:flex; align-items:flex-start; justify-content:space-between; gap:10px; margin-bottom:12px; color:#fff; }
    .home-community-kicker { color:rgba(255,255,255,.68); font-size:9px; font-weight:800; letter-spacing:.15em; text-transform:uppercase; }
    .home-community-title { margin-top:4px; font:800 18px 'Sora',sans-serif; letter-spacing:-.03em; }
    .home-community-sub { margin-top:5px; max-width:270px; color:rgba(255,255,255,.76); font-size:10.5px; line-height:1.5; }
    .home-community-mark { display:grid; place-items:center; width:39px; height:39px; flex-shrink:0; border-radius:14px; color:#fff; background:rgba(255,255,255,.14); border:1px solid rgba(255,255,255,.2); font-size:16px; }
    .home-social-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:10px; }
    .home-social-card { display:flex; flex-direction:row; align-items:center; gap:10px; min-width:0; min-height:0; padding:14px 12px; overflow:visible; border:1px solid rgba(255,255,255,.18); border-radius:16px; color:#fff; text-decoration:none; background:rgba(255,255,255,.1); transition:transform .18s ease,background .18s ease; }
    .home-social-card:hover { color:#fff; background:rgba(255,255,255,.18); transform:translateY(-2px); }
    .home-social-card:active { transform:scale(.96); }
    .home-social-icon { display:grid; place-items:center; width:42px; height:42px; margin-bottom:0; flex:none; border-radius:12px; color:#fff; background:var(--social-bg); font-size:18px; line-height:1; overflow:visible; } .home-social-icon i{line-height:1}
    .home-social-name { font-size:14px; font-weight:800; width:auto; }
    .home-social-handle { display:none; width:100%; margin-top:3px; color:rgba(255,255,255,.75); font-size:9.5px; line-height:1.45; overflow-wrap:normal; word-break:normal; writing-mode:horizontal-tb; } .home-social-name,.home-social-arrow{width:100%;word-break:normal;overflow-wrap:normal;writing-mode:horizontal-tb} .home-social-card>*{flex:none}
    .home-social-arrow { display:none; margin-top:auto; padding-top:7px; color:rgba(255,255,255,.8); font-size:9px; font-weight:800; }
    .home-social-telegram { --social-bg:#229ed9; } .home-social-facebook { --social-bg:#1877f2; } .home-social-youtube { --social-bg:#ff0033; } .home-social-tiktok { --social-bg:#111827; }
    .home-community-empty { padding:12px; border-radius:15px; color:rgba(255,255,255,.78); background:rgba(255,255,255,.1); font-size:10.5px; line-height:1.5; }
    .home-section-heading { display:flex; align-items:end; justify-content:space-between; gap:10px; margin-bottom:10px; }
    .home-section-heading h3 { color:var(--home-ink); font:800 16px 'Sora',sans-serif; letter-spacing:-.02em; }
    .home-section-heading p { color:var(--home-muted); font-size:10px; }
    html[data-theme="dark"] .home-page { --home-ink:#e8f5ef; --home-muted:#91a89e; --home-line:rgba(255,255,255,.09); }
    html[data-theme="dark"] .home-trustbar { background:rgba(16,185,129,.12); color:#6ee7b7; border-color:rgba(16,185,129,.25); }
    .home-social-card.is-disabled { opacity:.72; }
    @media(max-width:360px){ .home-social-card{min-height:0;flex-direction:row;align-items:center;gap:8px}.home-social-icon{margin:0}.home-social-arrow{margin-left:auto;padding:0} }
</style>
<div class="home-page">

<?php
// Admin messages (notice / new coupon / bonus) pop up over the top of Home, so the
// page content never moves. They slide away by themselves after a few seconds, the
// user can close one earlier with the X, and either way it is not shown again.
$home_alerts = !empty($user) ? growth_home_banners((int)$user['id'], 3) : [];
if (!empty($home_alerts)): ?>
<style>
    #home-alerts { position:fixed; left:0; right:0; top:calc(env(safe-area-inset-top,0px) + 10px); z-index:9990; display:flex; flex-direction:column; align-items:center; gap:8px; padding:0 12px; pointer-events:none; }
    .home-alert { position:relative; overflow:hidden; pointer-events:auto; width:100%; max-width:420px; display:flex; align-items:flex-start; gap:10px; padding:12px 40px 14px 12px; border-radius:18px; color:#fff; cursor:pointer; background:linear-gradient(135deg,#0f766e,#047857 55%,#4338ca); box-shadow:0 18px 36px -14px rgba(0,0,0,.55); transform:translateY(-130%); opacity:0; transition:transform .45s cubic-bezier(.2,1.1,.3,1), opacity .35s ease; }
    .home-alert.show { transform:none; opacity:1; }
    .home-alert.hide { transform:translateY(-130%); opacity:0; }
    .home-alert.t-coupon { background:linear-gradient(135deg,#b45309,#d97706 55%,#be185d); }
    .home-alert.t-bonus { background:linear-gradient(135deg,#7c3aed,#c026d3 55%,#f97316); }
    .home-alert .ha-ic { flex:0 0 34px; width:34px; height:34px; border-radius:12px; display:grid; place-items:center; background:rgba(255,255,255,.2); font-size:15px; }
    .home-alert .ha-body { min-width:0; flex:1; }
    .home-alert .ha-title { font:800 13px 'Sora',sans-serif; margin:0; }
    .home-alert .ha-msg { font-size:11.5px; line-height:1.5; margin:2px 0 0; color:rgba(255,255,255,.9); word-break:break-word; display:-webkit-box; -webkit-line-clamp:3; -webkit-box-orient:vertical; overflow:hidden; }
    .home-alert .ha-x { position:absolute; top:8px; right:8px; width:28px; height:28px; border:0; border-radius:50%; background:rgba(255,255,255,.22); color:#fff; font-size:12px; display:grid; place-items:center; cursor:pointer; }
    .home-alert .ha-x:active { transform:scale(.88); }
    .home-alert .ha-bar { position:absolute; left:0; bottom:0; height:3px; width:100%; background:rgba(255,255,255,.75); transform-origin:left; animation:haBar var(--ha-ms,8000ms) linear forwards; }
    @keyframes haBar { to { transform:scaleX(0); } }
    @media (prefers-reduced-motion:reduce){ .home-alert{transition:opacity .2s} .home-alert .ha-bar{animation:none} }
</style>
<div id="home-alerts" aria-live="polite">
<?php foreach ($home_alerts as $al): ?>
    <div class="home-alert t-<?= e((string)$al['type']) ?>" data-id="<?= (int)$al['id'] ?>" data-link="<?= e((string)($al['link'] ?: '')) ?>">
        <span class="ha-ic"><i class="fas <?= $al['type'] === 'coupon' ? 'fa-ticket' : ($al['type'] === 'bonus' ? 'fa-gift' : 'fa-bullhorn') ?>"></i></span>
        <div class="ha-body">
            <p class="ha-title"><?= e((string)$al['title']) ?></p>
            <p class="ha-msg js-currency-text"><?= e((string)$al['message']) ?></p>
        </div>
        <button type="button" class="ha-x" aria-label="Close"><i class="fas fa-xmark"></i></button>
        <span class="ha-bar"></span>
    </div>
<?php endforeach; ?>
</div>
<script>
(function(){
    var box = document.getElementById('home-alerts');
    if (!box) return;
    var SHOW_MS = 8000;
    var cards = Array.prototype.slice.call(box.querySelectorAll('.home-alert'));
    // The bell toast must not repeat what is already popping up here.
    window.__sftHomeAlertIds = cards.map(function(c){ return parseInt(c.getAttribute('data-id'), 10) || 0; });
    if (window.SFT_apply_currency) window.SFT_apply_currency(box);

    function save(id) {
        fetch('notifications.php?ajax=dismiss_banner', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' }, body: 'id=' + encodeURIComponent(id) }).catch(function(){});
    }
    function close(card) {
        if (!card || card.__closed) return;
        card.__closed = true; clearTimeout(card.__t);
        card.classList.remove('show'); card.classList.add('hide');
        save(card.getAttribute('data-id'));
        setTimeout(function(){ if (card.parentNode) card.remove(); }, 450);
    }
    cards.forEach(function(card, i) {
        card.style.setProperty('--ha-ms', SHOW_MS + 'ms');
        // one after another (not a pile): small stagger between the cards
        setTimeout(function(){
            if (!document.body.contains(card)) return;   // user left Home meanwhile
            card.classList.add('show');
            card.__t = setTimeout(function(){ close(card); }, SHOW_MS);
        }, 500 + i * 900);
    });
    box.addEventListener('click', function(ev){
        var card = ev.target.closest('.home-alert'); if (!card) return;
        if (ev.target.closest('.ha-x')) { ev.stopPropagation(); close(card); return; }
        var link = card.getAttribute('data-link');
        close(card);
        if (link && link !== '#') window.location.href = link;
    });
    // Leaving Home (in-app navigation) removes the cards with the page; stop the timers.
    document.addEventListener('sft:page-ready', function(){ cards.forEach(function(c){ clearTimeout(c.__t); }); }, { once: true });
})();
</script>
<?php endif; ?>

<!-- BANNER SLIDER -->
<?php if (!empty($banners)): ?>
<section class="relative rounded-2xl overflow-hidden mb-4 shadow-glow animate-fade-in">
    <div id="banner-track" class="banner-track rounded-2xl">
        <?php foreach ($banners as $b): ?>
        <div class="banner-slide">
            <?php if (!empty($b['link_url'])): ?><a href="<?= e($b['link_url']) ?>" target="_blank" class="no-underline block"><?php endif; ?>
                <div class="relative w-full aspect-[16/8]">
                    <img src="<?= e(banner_image_src($b['image'])) ?>" alt="<?= e($b['title'] ?? $site_name) ?>" class="w-full h-full object-cover" onerror="if(!this.dataset.f){this.dataset.f=1;this.src=<?= e(json_encode((string)image_url($b['image']))) ?>;}">
                    <?php if (!empty($b['title'])): ?>
                    <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 to-transparent p-3">
                        <p class="text-white font-display font-bold text-sm drop-shadow"><?= e($b['title']) ?></p>
                    </div>
                    <?php endif; ?>
                </div>
            <?php if (!empty($b['link_url'])): ?></a><?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php if (count($banners) > 1): ?>
    <div id="banner-dots" class="absolute bottom-2.5 left-1/2 -translate-x-1/2 flex gap-1.5 z-10">
        <?php foreach ($banners as $i => $b): ?>
        <span class="banner-dot <?= $i === 0 ? 'active' : '' ?>"></span>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>
<script>
(function() {
    const track = document.getElementById('banner-track');
    const dots = document.querySelectorAll('#banner-dots .banner-dot');
    if (!track || !dots.length) return;
    let index = 0;
    const total = dots.length;
    function goTo(i) {
        index = (i + total) % total;
        track.scrollTo({ left: track.clientWidth * index, behavior: 'smooth' });
        dots.forEach((d, di) => d.classList.toggle('active', di === index));
    }
    let timer = setInterval(() => goTo(index + 1), 4200);
    track.addEventListener('scroll', () => {
        clearTimeout(track._t);
        track._t = setTimeout(() => {
            const i = Math.round(track.scrollLeft / track.clientWidth);
            index = i;
            dots.forEach((d, di) => d.classList.toggle('active', di === i));
        }, 100);
    });
    track.addEventListener('touchstart', () => clearInterval(timer));
})();
</script>
<?php else: ?>
<!-- Fallback hero when no banners are configured yet -->
<section class="relative rounded-2xl grad-brand text-[#ffffff] p-6 mb-4 shadow-glow overflow-hidden animate-fade-in">
    <div class="absolute -top-8 -right-8 w-32 h-32 bg-white/30 rounded-full blur-2xl float"></div>
    <div class="absolute -bottom-10 -left-6 w-28 h-28 bg-white/30 rounded-full blur-2xl"></div>
    <div class="relative">
        <p class="text-xs font-bold tracking-widest uppercase opacity-80">Fast • Secure • Simple</p>
        <h1 class="text-2xl font-display font-extrabold mt-1">Game Diamond Top-Up</h1>
        <p class="mt-2 text-sm opacity-80">Instant top-up for your favorite games, delivered in minutes.</p>
    </div>
</section>
<?php endif; ?>

<div class="home-trustbar animate-fade-in"><span class="pulse"></span><span>Secure checkout</span><span class="opacity-40">•</span><span>Fast delivery</span><span class="opacity-40">•</span><span>24/7 support</span></div>

<!-- QUICK LINKS -->
<div class="grid grid-cols-4 gap-2.5 mb-5">
    <a href="support.php" class="quick-tile glass rounded-2xl p-3 flex flex-col items-center gap-2 active:scale-95 transition no-underline"><span class="quick-tile-icon tone-violet"><i class="fas fa-headset"></i></span><span>Support</span></a>
    <a href="add-money.php" class="quick-tile glass rounded-2xl p-3 flex flex-col items-center gap-2 active:scale-95 transition no-underline"><span class="quick-tile-icon tone-green"><i class="fas fa-wallet"></i></span><span>Add Money</span></a>
    <a href="leaderboard.php" class="quick-tile glass rounded-2xl p-3 flex flex-col items-center gap-2 active:scale-95 transition no-underline"><span class="quick-tile-icon tone-amber"><i class="fas fa-trophy"></i></span><span>Leaders</span></a>
    <a href="tutorial.php" class="quick-tile glass rounded-2xl p-3 flex flex-col items-center gap-2 active:scale-95 transition no-underline"><span class="quick-tile-icon tone-cyan"><i class="fas fa-circle-play"></i></span><span>Tutorial</span></a>
</div>

<!-- FLASH SALES -->
<?php $home_flash_sales = flash_sale_active_list(8); ?>
<?php if (!empty($home_flash_sales)): ?>
<section class="mb-5 animate-fade-in">
    <div class="flash-strip rounded-2xl p-4 relative overflow-hidden">
        <span class="flash-strip-blob b1"></span><span class="flash-strip-blob b2"></span>
        <div class="flex items-center justify-between mb-3 relative">
            <h3 class="font-display font-bold text-white flex items-center gap-2"><i class="fas fa-bolt" style="color:#fde047;"></i> Flash Sale</h3>
            <span class="flash-strip-live"><span class="dot"></span>Live now</span>
        </div>
        <div class="flex gap-2.5 overflow-x-auto pb-1 relative flash-strip-track">
            <?php foreach ($home_flash_sales as $fp): ?>
            <a href="topup.php?id=<?= (int)$fp['service_id'] ?>" class="flash-strip-card no-underline">
                <span class="flash-strip-badge">-<?= rtrim(rtrim(number_format((float)$fp['discount_percent'], 1), '0'), '.') ?>%</span>
                <img src="<?= e($fp['display_image']) ?>" alt="<?= e($fp['service_name']) ?>" loading="lazy" onerror="this.src='assets/icon-192.png'">
                <p class="fsc-name"><?= e($fp['service_name']) ?></p>
                <p class="fsc-pack"><?= e($fp['provider_pack'] ?: $fp['product_name']) ?></p>
                <p class="fsc-price"><span class="old js-currency-money" data-bdt="<?= e((string)$fp['list_price']) ?>">৳<?= number_format((float)$fp['list_price'], 2) ?></span> <span class="js-currency-money" data-bdt="<?= e((string)$fp['sale_price']) ?>">৳<?= number_format($fp['sale_price'], 2) ?></span></p>
                <p class="flash-sale-countdown" data-ends="<?= e($fp['ends_at']) ?>" style="background:rgba(255,255,255,.15);border-color:rgba(255,255,255,.25);color:#fff;"><i class="fas fa-clock"></i> <span class="fs-cd-text">--:--:--</span></p>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<style>
    .flash-strip { background: linear-gradient(135deg,#7c2d12,#9a3412 40%,#7c3aed); isolation: isolate; }
    .flash-strip-blob { position:absolute; border-radius:50%; filter:blur(30px); opacity:.5; z-index:-1; }
    .flash-strip-blob.b1 { width:120px; height:120px; background:#f59e0b; top:-40px; right:10%; }
    .flash-strip-blob.b2 { width:140px; height:140px; background:#a855f7; bottom:-50px; left:-20px; }
    .flash-strip-live { display:inline-flex; align-items:center; gap:5px; font-size:10px; font-weight:800; color:#fff; background:rgba(255,255,255,.16); padding:4px 10px; border-radius:999px; }
    .flash-strip-live .dot { width:6px; height:6px; border-radius:50%; background:#4ade80; animation: fsLiveBlink 1.6s ease-in-out infinite; }
    @keyframes fsLiveBlink { 0%,100% { opacity:1; } 50% { opacity:.3; } }
    .flash-strip-track { scrollbar-width: none; } .flash-strip-track::-webkit-scrollbar { display:none; }
    .flash-strip-card { position:relative; flex:0 0 auto; width:118px; background:rgba(255,255,255,.08); border:1px solid rgba(255,255,255,.16); border-radius:16px; padding:8px; backdrop-filter: blur(2px); }
    .flash-strip-card img { width:100%; height:60px; object-fit:cover; border-radius:10px; margin-bottom:6px; background:#1e1b4b; }
    .flash-strip-badge { position:absolute; top:6px; left:6px; z-index:2; background:linear-gradient(135deg,#f59e0b,#dc2626); color:#fff; font-size:9px; font-weight:800; padding:2px 6px; border-radius:999px; }
    .fsc-name { font-size:10px; font-weight:800; color:#fff; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .fsc-pack { font-size:9px; color:rgba(255,255,255,.7); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; margin-bottom:2px; }
    .fsc-price { font-size:11px; font-weight:800; color:#fde047; }
    .fsc-price .old { font-size:9px; color:rgba(255,255,255,.55); text-decoration:line-through; font-weight:600; margin-right:3px; }
    @media (prefers-reduced-motion: reduce) { .flash-strip-live .dot { animation: none; } }
</style>
<?php endif; ?>
<div class="glass rounded-2xl p-1.5 flex items-center gap-2 mb-4">
    <i class="fas fa-magnifying-glass text-slate-500 text-sm ml-2.5"></i>
    <input type="text" id="game-search" placeholder="Search games... (e.g. Free Fire)" autocomplete="off" class="flex-1 bg-transparent border-0 focus:ring-0 focus:outline-none text-sm py-2.5 px-1" style="box-shadow:none;">
    <button type="button" id="game-search-clear" class="hidden w-7 h-7 mr-1 rounded-full bg-slate-100 text-slate-500 items-center justify-center flex-shrink-0">
        <i class="fas fa-xmark text-xs"></i>
    </button>
</div>

<!-- GAMES LIST BY CATEGORY -->
<?php $__gi = 0; ?>
<script>
// Retry a failed game image up to 2 times (cache-busted), then show a gamepad icon.
function sftImgRetry(img){
    var list = []; try { list = JSON.parse(img.getAttribute('data-fallbacks') || '[]'); } catch(e) {}
    var n = parseInt(img.dataset.r || "0", 10);
    if (list[n + 1]) { img.dataset.r = n + 1; img.src = list[n + 1]; return; }
    if (n < 2) { img.dataset.r = n + 1; var u = img.getAttribute("src").replace(/([&?])_r=\d+/, ""); setTimeout(function(){ img.src = u + (u.indexOf("?") > -1 ? "&" : "?") + "_r=" + (n + 1); }, 500 * (n + 1)); return; }
    img.onerror = null; var t = document.createElement("div"); t.className = img.className; t.style.cssText = "display:flex;align-items:center;justify-content:center;color:#fff;font-weight:800;font-size:22px;background:linear-gradient(135deg,#34d399,#0f766e)"; t.textContent = (img.alt || "?").trim().charAt(0).toUpperCase(); if (img.parentNode) img.parentNode.replaceChild(t, img);
}
</script>
<section class="mb-6" id="games-section">
    <div class="home-section-heading"><div><p>Choose your game</p><h3>Top-up games</h3></div><span class="text-[10px] font-bold text-emerald-600"><i class="fas fa-gamepad mr-1"></i><?= count($services) ?> available</span></div>
    <?php foreach ($categories as $cat): ?>
    <div class="game-cat-block" data-cat-block>
    <h3 class="text-sm font-display font-bold text-slate-700 mb-3 mt-5 flex items-center gap-2" data-cat-heading>
        <span class="w-1.5 h-4 rounded-full grad-brand shadow-glow"></span> <?= e($cat['name']) ?>
    </h3>
    <div class="grid grid-cols-3 gap-3">
        <?php foreach ($services as $service): ?>
            <?php if ($service['category_id'] == $cat['id']): ?>
            <a href="topup.php?id=<?= $service['id'] ?>" data-game-card data-game-name="<?= e(mb_strtolower($service['name'])) ?>" class="glass rounded-2xl p-3 hover:border-gold-400/50 active:scale-95 transition text-center block no-underline group">
                <?php $img_candidates = array_values(array_unique(array_filter([
                    img_src($service['image'] ?? null, null, $service['provider_game_code'] ?? null),
                    img_src($service['provider_image'] ?? null, null, $service['provider_game_code'] ?? null),
                    img_src(null, null, $service['provider_game_code'] ?? null)
                ]))); $img_src = $img_candidates[0] ?? null; ?>
                <?php if ($img_src): ?>
                <img src="<?= e($img_src) ?>" data-fallbacks="<?= e(json_encode($img_candidates, JSON_UNESCAPED_SLASHES)) ?>" width="56" height="56" loading="<?= $__gi++ < 9 ? 'eager' : 'lazy' ?>" decoding="async" alt="<?= e($service['name']) ?>" class="w-14 h-14 rounded-xl mx-auto object-cover mb-2 shadow-lg bg-slate-100" style="border:1px solid rgba(255,255,255,0.08);" onerror="sftImgRetry(this)">
                <?php else: ?>
                <div class="w-14 h-14 rounded-xl grad-brand flex items-center justify-center mx-auto mb-2 shadow-glow">
                    <i class="fas fa-gamepad text-[#ffffff] text-xl"></i>
                </div>
                <?php endif; ?>
                <div class="text-[11px] font-bold text-slate-700 leading-tight" style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;word-break:break-word;"><?= e($service['name']) ?></div>
            </a>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
    </div>
    <?php endforeach; ?>
    <?php if (empty($services)): ?>
    <div class="glass rounded-2xl p-8 text-center text-slate-500 text-sm mt-3">
        <i class="fas fa-gamepad text-2xl mb-2 block"></i>
        No games available yet — check back soon.
    </div>
    <?php endif; ?>
    <div id="game-search-empty" class="hidden glass rounded-2xl p-8 text-center text-slate-500 text-sm mt-3">
        <i class="fas fa-magnifying-glass text-2xl mb-2 block"></i>
        No games found
    </div>
</section>
<script>
(function() {
    const input = document.getElementById('game-search');
    const clearBtn = document.getElementById('game-search-clear');
    const cards = document.querySelectorAll('[data-game-card]');
    const catBlocks = document.querySelectorAll('[data-cat-block]');
    const emptyState = document.getElementById('game-search-empty');
    // Scroll and Back restoration is handled once by includes/footer.php.
    (function restoreSearchOnly() {
        const savedSearch = sessionStorage.getItem('sft_search_query');
        if (savedSearch && input) { input.value = savedSearch; runFilter(); }
    })();

    if (!input) return;

    function runFilter() {
        const q = input.value.trim().toLowerCase();
        sessionStorage.setItem('sft_search_query', q);
        
        clearBtn.classList.toggle('hidden', q === '');
        clearBtn.classList.toggle('flex', q !== '');
        let anyVisible = false;
        
        // When searching, we want to ignore categories and just show matching games
        if (q !== '') {
            // Hide all category headers when searching
            document.querySelectorAll('[data-cat-heading]').forEach(h => h.style.display = 'none');
            
            catBlocks.forEach(block => {
                block.style.display = ''; // Show block to hold the grid
                block.querySelectorAll('[data-game-card]').forEach(card => {
                    // Match against the game name attribute (which is already lowercase)
                    const gameName = (card.getAttribute('data-game-name') || '');
                    const match = gameName.includes(q);
                    card.style.display = match ? '' : 'none';
                    if (match) { anyVisible = true; }
                });
            });
        } else {
            // Restore normal category view
            document.querySelectorAll('[data-cat-heading]').forEach(h => h.style.display = '');
            
            catBlocks.forEach(block => {
                let blockHasMatch = false;
                block.querySelectorAll('[data-game-card]').forEach(card => {
                    card.style.display = '';
                    blockHasMatch = true;
                    anyVisible = true;
                });
                block.style.display = blockHasMatch ? '' : 'none';
            });
        }
        
        emptyState.classList.toggle('hidden', anyVisible || q === '');
    }

    input.addEventListener('input', runFilter);
    clearBtn.addEventListener('click', function() {
        input.value = '';
        runFilter();
        input.focus();
    });
})();
</script>

<!-- LATEST ORDERS -->
<section class="mb-6">
    <div class="home-section-heading"><div><p>Real-time activity</p><h3><i class="fas fa-fire text-orange-400 mr-1"></i>Latest Orders</h3></div><span class="text-[10px] font-bold text-slate-400">Live feed</span></div>
    <div class="space-y-2">
        <?php if (empty($latest_orders)): ?>
        <div class="glass p-4 rounded-2xl text-center text-slate-500 text-sm">No orders yet</div>
        <?php else: ?>
            <?php foreach ($latest_orders as $order): ?>
            <?php $latest_product_label = sft_package_display_name((string)($order['service_name'] ?? ''), (string)($order['provider_game_code'] ?? ''), (string)($order['product_name'] ?? ''), (string)($order['provider_pack'] ?? '')); ?>
            <div class="glass p-3 rounded-2xl flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-full grad-brand flex items-center justify-center flex-shrink-0">
                        <i class="fas fa-gamepad text-[#ffffff] text-sm"></i>
                    </div>
                    <div>
                        <div class="text-sm font-semibold text-slate-700"><?= e($order['service_name']) ?></div>
                        <div class="text-xs text-slate-500"><?= e($latest_product_label) ?> • ****<?= e(substr($order['player_id'], -3)) ?></div>
                    </div>
                </div>
                <span class="text-[10px] font-bold px-2.5 py-1 rounded-full <?= $order['status'] === 'completed' ? 'bg-emerald-50 text-emerald-600' : (in_array($order['status'], ['cancelled','refunded','failed'], true) ? 'bg-rose-50 text-rose-600' : 'bg-amber-50 text-amber-600') ?>">
                    <?= e(ucfirst($order['status'])) ?>
                </span>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>

<?php if ($home_social_active): ?>
<script>
(function(){document.addEventListener('click',function(e){var card=e.target.closest('[data-social-channel]');if(!card)return;try{localStorage.setItem('sft_last_social_channel',card.dataset.socialChannel||'');localStorage.setItem('sft_last_social_at',String(Date.now()));}catch(err){}});})();
</script>
<?php endif; ?>

<!-- COMMUNITY GROWTH HUB: placed below shopping content so it never interrupts package discovery -->
<section class="home-community animate-fade-in" aria-labelledby="community-title">
    <div class="home-community-head">
        <div><div class="home-community-kicker"><i class="fas fa-users mr-1"></i> Stay connected</div><h2 id="community-title" class="home-community-title">Join our gaming community</h2><p class="home-community-sub">নতুন অফার, টিউটোরিয়াল আর জরুরি আপডেট সবার আগে পেতে আমাদের official channels-এ যুক্ত থাকুন।</p></div>
        <span class="home-community-mark"><i class="fas fa-bolt"></i></span>
    </div>
    <?php if ($home_social_active): ?>
    <div class="home-social-grid">
        <?php foreach ($home_social_active as $social): $social_url = trim((string)get_setting($social['key'], get_setting($social['fallback'] ?? '', ''))); if ($social_url === '' || $social_url === '#') $social_url = $social['default'] ?? ''; $social_ready = $social_url !== '' && $social_url !== '#'; $social_href = $social_ready ? $social_url : '#'; ?>
        <a href="<?= e($social_href) ?>" <?= $social_ready ? 'target="_blank" rel="noopener noreferrer"' : 'data-no-pjax onclick="event.preventDefault();"' ?> class="home-social-card <?= e($social['class']) ?> <?= $social_ready ? '' : 'is-disabled' ?>" data-social-channel="<?= e(strtolower($social['name'])) ?>">
            <span class="home-social-icon"><i class="fab <?= e($social['icon']) ?>"></i></span><span class="home-social-name"><?= e($social['name']) ?></span><span class="home-social-handle"><?= e($social_ready ? $social['handle'] : 'Channel link not set') ?></span><span class="home-social-arrow"><?= $social_ready ? 'Open channel' : 'Channel unavailable' ?> <i class="fas <?= $social_ready ? 'fa-arrow-up-right-from-square' : 'fa-link-slash' ?> ml-1"></i></span>
        </a>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="home-community-empty"><i class="fas fa-circle-info mr-1"></i> Social links are coming soon. Admin can add Telegram, Facebook and YouTube links from Settings.</div>
    <?php endif; ?>
</section>

<!-- ABOUT / FOOTER SECTION -->
<section class="glass p-4 rounded-2xl mb-4">
    <div class="text-center mb-4">
        <h2 class="text-lg font-display font-bold text-slate-800"><?= e($site_name) ?></h2>
        <p class="text-sm text-slate-500 mt-1">Game Diamond Top-Up<br>The largest top-up platform in Bangladesh</p>
    </div>

    <p class="text-xs text-center text-slate-500 mb-4 leading-relaxed">
        <b class="text-slate-500">Notice:</b> For any order issue, message us on WhatsApp with your order screenshot and payment transaction ID. Ordering by anyone under 18 without a guardian's permission is strictly prohibited.
    </p>

</section>

</div>

<?php require 'includes/footer.php'; ?>
