<?php
require 'config.php';
require_login();
$user = get_user();
$uid = (int)$user['id'];

check_and_award_badges($uid);
$key = (string)($_GET['p'] ?? 'month');
if (!in_array($key, ['month', 'last', 'year'], true)) $key = 'month';
$w = wrapped_stats($uid, $key);
$tier = player_tier_for(get_completed_order_totals($uid)['spent']);
$badge_count = count(user_badges($uid));
$share_link = social_share_link($uid);
$site_name = get_setting('site_name', 'SFT TOPUP');

$card = [
    'name' => (string)$user['name'],
    'period' => $w['period']['label'],
    'orders' => $w['orders'],
    'spent' => $w['spent'],
    'biggest' => $w['biggest'],
    'game' => $w['favorite_game'],
    'rank' => $w['rank'],
    'players' => $w['players'],
    'tier' => $tier['name'],
    'badges' => $badge_count,
    'site' => $site_name,
    'host' => preg_replace('#^https?://#', '', rtrim(SITE_URL, '/')),
    'link' => $share_link,
    'key' => $key,
];

require 'includes/header.php';
?>
<link rel="stylesheet" href="assets/sft-premium.css?v=9">
<section class="animate-fade-in wr-page">
    <div class="wr-intro">
        <div class="wr-intro-copy">
            <span class="wr-kicker"><i class="fas fa-sparkles"></i> YOUR GAMING RECAP</span>
            <h1>SFT Wrapped</h1>
            <p>তোমার টপ-আপ, প্রিয় গেম আর অর্জনের গল্প—একটি কার্ডে।</p>
        </div>
        <span class="wr-intro-mark" aria-hidden="true"><i class="fas fa-chart-simple"></i></span>
    </div>

    <nav class="wr-tabs" aria-label="রিক্যাপের সময়কাল">
        <a href="wrapped.php?p=month" class="<?= $key === 'month' ? 'on' : '' ?>" <?= $key === 'month' ? 'aria-current="page"' : '' ?>>এই মাস</a>
        <a href="wrapped.php?p=last" class="<?= $key === 'last' ? 'on' : '' ?>" <?= $key === 'last' ? 'aria-current="page"' : '' ?>>গত মাস</a>
        <a href="wrapped.php?p=year" class="<?= $key === 'year' ? 'on' : '' ?>" <?= $key === 'year' ? 'aria-current="page"' : '' ?>>এই বছর</a>
    </nav>

    <?php if ($w['orders'] === 0): ?>
    <div class="glass wr-empty text-center">
        <span class="wr-empty-icon"><i class="fas fa-gamepad"></i></span>
        <h2><?= e($w['period']['label']) ?>-এর রিক্যাপ এখনো তৈরি হয়নি</h2>
        <p>এই সময়ে কোনো সম্পন্ন অর্ডার পাওয়া যায়নি। একটি টপ-আপ সম্পন্ন হলেই তোমার নিজের Wrapped কার্ড তৈরি হবে।</p>
        <a href="index.php" class="inline-block btn-glow text-slate-800 px-5 py-2.5 rounded-xl font-bold text-xs no-underline"><i class="fas fa-bolt mr-1"></i> টপ-আপ দেখুন</a>
    </div>
    <?php else: ?>
    <div class="wr-frame"><canvas id="wr-canvas" width="1080" height="1920" aria-label="তোমার SFT Wrapped কার্ড"></canvas></div>
    <div class="wr-actions">
        <button type="button" id="wr-share" class="pm-go"><i class="fas fa-share-nodes mr-1"></i> স্টোরিতে শেয়ার করুন</button>
        <button type="button" id="wr-save" class="pm-alt"><i class="fas fa-download mr-1"></i> ছবি সেভ</button>
    </div>
    <p class="wr-share-note"><i class="fas fa-circle-info"></i><span>কার্ডটি বন্ধুদের সঙ্গে শেয়ার বা ফোনে সেভ করতে পারো। ছবির সঙ্গে তোমার রেফারেল লিংকও যুক্ত হবে।</span></p>
    <?php endif; ?>
</section>

<?php if ($w['orders'] > 0): require 'includes/share-helpers.php'; ?>
<script>
(function () {
    var D = <?= json_encode($card, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    var S = window.SFTShare, W = 1080, H = 1920, F = S.FONT, rendered = false;
    var canvas = document.getElementById('wr-canvas'), ctx = canvas.getContext('2d');

    function glow(x, y, r, color, a) {
        var g = ctx.createRadialGradient(x, y, 0, x, y, r);
        g.addColorStop(0, color); g.addColorStop(1, 'rgba(0,0,0,0)');
        ctx.globalAlpha = a; ctx.fillStyle = g; ctx.fillRect(x - r, y - r, r * 2, r * 2); ctx.globalAlpha = 1;
    }
    function label(t, x, y, size, color, weight, align) {
        ctx.textAlign = align || 'left'; ctx.fillStyle = color; ctx.font = (weight || 600) + ' ' + size + 'px ' + F; ctx.fillText(t, x, y);
    }

    function draw() {
        ctx.clearRect(0, 0, W, H);
        var bg = ctx.createLinearGradient(0, 0, W * .6, H);
        bg.addColorStop(0, '#061713'); bg.addColorStop(.46, '#0b3b30'); bg.addColorStop(1, '#123c48');
        ctx.fillStyle = bg; ctx.fillRect(0, 0, W, H);
        glow(160, 240, 560, '#34d399', .34); glow(1000, 760, 600, '#0e7490', .48); glow(260, 1560, 640, '#10b981', .42); glow(900, 1900, 500, '#a3e635', .24);
        // stars
        for (var i = 0; i < 44; i++) {
            var sx = (i * 389 % 1000) + 40, sy = (i * 733 % 1860) + 30, sz = 2 + (i % 4);
            ctx.globalAlpha = .12 + (i % 5) * .07; ctx.fillStyle = '#ffffff'; ctx.fillRect(sx, sy, sz, sz);
        }
        ctx.globalAlpha = 1;
        // giant outline watermark
        ctx.save(); ctx.translate(W - 40, 1000); ctx.rotate(-Math.PI / 2);
        ctx.font = '800 230px ' + F; ctx.textAlign = 'center'; ctx.lineWidth = 3; ctx.strokeStyle = 'rgba(255,255,255,.07)'; ctx.strokeText('RECAP', 0, 0); ctx.restore();
        ctx.textBaseline = 'alphabetic';

        // header: logo + site, period pill
        var lg = ctx.createLinearGradient(80, 70, 150, 140); lg.addColorStop(0, '#a3e635'); lg.addColorStop(1, '#34d399');
        S.rr(ctx, 80, 74, 72, 72, 22); ctx.fillStyle = lg; ctx.fill();
        label('★', 116, 126, 46, '#06392b', 800, 'center');
        label(D.site.toUpperCase(), 172, 128, 44, '#ffffff', 800);
        var pw = Math.min(380, ctx.measureText(D.period).width + 70); ctx.font = '700 34px ' + F; pw = Math.min(400, ctx.measureText(D.period).width + 70);
        S.rr(ctx, W - 80 - pw, 78, pw, 64, 32); ctx.fillStyle = 'rgba(255,255,255,.14)'; ctx.fill(); ctx.lineWidth = 2; ctx.strokeStyle = 'rgba(255,255,255,.3)'; ctx.stroke();
        ctx.fillStyle = '#bef264'; ctx.textAlign = 'center'; S.fitText(ctx, D.period, W - 80 - pw / 2, 122, pw - 40, 34, 20, 700);

        // title + name
        label('SFT  /  PLAYER RECAP', 80, 290, 30, 'rgba(167,243,208,.78)', 800);
        ctx.fillStyle = '#ffffff'; ctx.textAlign = 'left'; S.fitText(ctx, D.name, 80, 385, W - 160, 96, 44, 800);
        label('এই সময়ের তোমার গেমিং রিক্যাপ', 80, 450, 38, 'rgba(255,255,255,.76)', 600);

        // hero ring
        var cx = W / 2, cy = 780, R = 235;
        ctx.save(); ctx.shadowColor = '#10b981'; ctx.shadowBlur = 60;
        ctx.beginPath(); ctx.arc(cx, cy, R + 34, 0, Math.PI * 2); ctx.fillStyle = 'rgba(255,255,255,.06)'; ctx.fill(); ctx.restore();
        ctx.lineWidth = 3; ctx.strokeStyle = 'rgba(255,255,255,.16)';
        for (var t = 0; t < 48; t++) {
            var an = t / 48 * Math.PI * 2, r1 = R + 52, r2 = R + (t % 6 === 0 ? 76 : 64);
            ctx.beginPath(); ctx.moveTo(cx + Math.cos(an) * r1, cy + Math.sin(an) * r1); ctx.lineTo(cx + Math.cos(an) * r2, cy + Math.sin(an) * r2); ctx.stroke();
        }
        var rg = ctx.createLinearGradient(cx - R, cy - R, cx + R, cy + R); rg.addColorStop(0, '#a3e635'); rg.addColorStop(.5, '#10b981'); rg.addColorStop(1, '#22d3ee');
        ctx.lineWidth = 30; ctx.lineCap = 'round'; ctx.strokeStyle = rg; ctx.shadowColor = '#10b981'; ctx.shadowBlur = 28;
        ctx.beginPath(); ctx.arc(cx, cy, R, -Math.PI / 2, Math.PI * 1.5); ctx.stroke(); ctx.shadowBlur = 0;
        ctx.beginPath(); ctx.arc(cx, cy, R - 34, 0, Math.PI * 2); ctx.fillStyle = 'rgba(4,22,17,.72)'; ctx.fill();
        label('তুমি করেছ', cx, cy - 132, 38, 'rgba(255,255,255,.75)', 600, 'center');
        ctx.fillStyle = '#ffffff'; ctx.textAlign = 'center'; S.fitText(ctx, String(D.orders), cx, cy + 70, 330, 210, 100, 800);
        label('টা অর্ডার', cx, cy + 135, 48, '#bef264', 800, 'center');

        // tiles: spent + biggest
        var ty = 1090, tw = (W - 160 - 30) / 2, th = 230;
        function tile(x, y, w, h, col) {
            S.rr(ctx, x, y, w, h, 44);
            var g = ctx.createLinearGradient(x, y, x, y + h); g.addColorStop(0, 'rgba(255,255,255,.17)'); g.addColorStop(1, 'rgba(255,255,255,.05)');
            ctx.fillStyle = g; ctx.fill(); ctx.lineWidth = 2; ctx.strokeStyle = 'rgba(255,255,255,.24)'; ctx.stroke();
            S.rr(ctx, x + 36, y + 30, 54, 8, 4); ctx.fillStyle = col; ctx.fill();
        }
        tile(80, ty, tw, th, '#34d399'); tile(80 + tw + 30, ty, tw, th, '#a3e635');
        label('মোট খরচ', 116, ty + 92, 36, 'rgba(255,255,255,.75)', 600);
        ctx.fillStyle = '#34d399'; ctx.textAlign = 'left'; S.fitText(ctx, S.money(D.spent), 116, ty + 180, tw - 70, 76, 34, 800);
        label('সবচেয়ে বড় অর্ডার', 80 + tw + 66, ty + 92, 36, 'rgba(255,255,255,.75)', 600);
        ctx.fillStyle = '#bef264'; ctx.textAlign = 'left'; S.fitText(ctx, S.money(D.biggest), 80 + tw + 66, ty + 180, tw - 70, 76, 34, 800);

        // favourite game
        var gy = 1350;
        tile(80, gy, W - 160, 200, '#22d3ee');
        var ig = ctx.createLinearGradient(116, gy + 62, 196, gy + 142); ig.addColorStop(0, '#34d399'); ig.addColorStop(1, '#0e7490');
        ctx.beginPath(); ctx.arc(160, gy + 112, 50, 0, Math.PI * 2); ctx.fillStyle = ig; ctx.fill();
        label('🎮', 160, gy + 132, 52, '#ffffff', 600, 'center');
        label('প্রিয় গেম', 240, gy + 92, 34, 'rgba(255,255,255,.72)', 600);
        ctx.fillStyle = '#ffffff'; ctx.textAlign = 'left'; S.fitText(ctx, D.game || '—', 240, gy + 158, W - 160 - 200, 66, 34, 800);

        // rank + percentile
        var ry = 1590;
        tile(80, ry, W - 160, 230, '#22d3ee');
        label('সাইটে তোমার অবস্থান', 116, ry + 92, 34, 'rgba(255,255,255,.72)', 600);
        if (D.rank) {
            var rt = (D.rank === 1 ? '👑 ' : '') + '#' + D.rank;
            ctx.fillStyle = '#bef264'; ctx.textAlign = 'left'; ctx.font = '800 120px ' + F; ctx.fillText(rt, 116, ry + 196);
            var rw = ctx.measureText(rt).width;
            label(D.players + ' জনের মধ্যে', 116 + rw + 26, ry + 160, 38, 'rgba(255,255,255,.88)', 600);
            var top = Math.max(1, Math.round(D.rank / Math.max(1, D.players) * 100)), bx = 116 + rw + 26, bw = W - 116 - 36 - bx;
            S.rr(ctx, bx, ry + 180, bw, 16, 8); ctx.fillStyle = 'rgba(255,255,255,.16)'; ctx.fill();
            var pg = ctx.createLinearGradient(bx, 0, bx + bw, 0); pg.addColorStop(0, '#34d399'); pg.addColorStop(1, '#a3e635');
            S.rr(ctx, bx, ry + 180, Math.max(24, bw * (1 - (D.rank - 1) / Math.max(1, D.players))), 16, 8); ctx.fillStyle = pg; ctx.fill();
            label('সেরা ' + top + '%', W - 116, ry + 92, 34, '#bef264', 800, 'right');
        } else { label('—', 116, ry + 190, 110, '#bef264', 800); }

        // footer
        S.rr(ctx, 80, 1848, 330, 0.1, 1);
        S.rr(ctx, 80, 1838, 270, 56, 28); ctx.fillStyle = 'rgba(255,255,255,.14)'; ctx.fill();
        label('🏅 ' + D.tier, 215, 1877, 30, '#d1fae5', 800, 'center');
        label(D.host, W - 80, 1877, 34, '#ffffff', 800, 'right');
    }

    var shareText = 'আমার ' + D.period + '-এর SFT Wrapped 🎮 ' + D.orders + 'টা অর্ডার, মোট ' + S.money(D.spent) + (D.rank ? ', সাইটে #' + D.rank : '') + '। তুমিও জয়েন করো: ' + D.link;
    function renderCard() { draw(); rendered = true; }
    function ensureRendered() { if (!rendered) renderCard(); }
    // Show a system-font version quickly; redraw once if the preferred fonts load.
    if ('requestIdleCallback' in window) requestIdleCallback(ensureRendered, { timeout: 500 });
    else setTimeout(ensureRendered, 30);
    S.loadFonts().then(renderCard);
    document.getElementById('wr-share').addEventListener('click', function () { ensureRendered(); S.share(canvas, 'sft-wrapped.png', 'SFT Wrapped', shareText); });
    document.getElementById('wr-save').addEventListener('click', function () { ensureRendered(); S.save(canvas, 'sft-wrapped.png'); });
})();
</script>
<?php endif; ?>
<?php require 'includes/footer.php'; ?>
