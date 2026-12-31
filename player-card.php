<?php
require 'config.php';
require_login();
$user = get_user();
$uid = (int)$user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if ((string)($_POST['action'] ?? '') === 'nick') {
        player_card_set_nickname($uid, (string)($_POST['nickname'] ?? ''));
        flash_set('success', 'গেমের নিকনেম সেভ হয়েছে।');
    }
    redirect('player-card.php');
}

check_and_award_badges($uid);
$pc = player_card_data($uid);
if (!$pc) { redirect('account.php'); }
$site_name = get_setting('site_name', 'SFT TOPUP');
$card = $pc + [
    'site' => $site_name,
    'host' => preg_replace('#^https?://#', '', rtrim(SITE_URL, '/')),
    'link' => social_share_link($uid),
    'initial' => mb_strtoupper(mb_substr((string)$pc['name'], 0, 1)),
];

require 'includes/header.php';
?>
<link rel="stylesheet" href="assets/sft-premium.css?v=9">
<section class="animate-fade-in pc-page">
    <div class="pc-hero">
        <div class="pc-hero-copy">
            <span class="pc-hero-kicker"><i class="fas fa-shield-halved"></i> YOUR GAMER ID</span>
            <h1>Player Card</h1>
            <p>তোমার গেমার পরিচয়, অর্জন আর র‍্যাংক—একটি শেয়ারযোগ্য কার্ডে।</p>
        </div>
        <span class="pc-hero-mark" aria-hidden="true"><i class="fas fa-id-card"></i></span>
    </div>

    <div class="pc-prevbar" id="pc-prevbar" role="status" aria-live="polite">
        <span id="pc-prevtxt"></span>
        <button type="button" id="pc-prevback">আমার কার্ডে ফিরুন</button>
    </div>
    <div class="pc-card-shell">
        <canvas id="pc-canvas" width="1080" height="680" aria-label="তোমার প্লেয়ার কার্ড"></canvas>
    </div>
    <div class="pc-actions">
        <button type="button" id="pc-share" class="pc-share-btn"><i class="fas fa-share-nodes"></i> Share Card</button>
        <button type="button" id="pc-save" class="pc-save-btn"><i class="fas fa-download"></i> ছবি সেভ</button>
    </div>
    <p class="pc-privacy"><i class="fas fa-lock"></i><span>গোপনীয়তা সুরক্ষিত: কার্ডে ফোন, ইমেইল বা ব্যালেন্স দেখানো হয় না। শেয়ার/সেভ করলে সবসময় তোমার আসল র‍্যাংকই থাকবে—প্রিভিউ নয়।</span></p>

    <div class="pc-panel">
        <div class="pc-panel-head">
            <span class="pc-panel-icon"><i class="fas fa-ranking-star"></i></span>
            <div><h2>তোমার পরের র‍্যাংক কেমন হবে?</h2><p>যেকোনো টিয়ারে ট্যাপ করে কার্ডের লুক প্রিভিউ করো।</p></div>
        </div>
        <div class="pc-tiers" id="pc-tiers"></div>
    </div>

    <div class="pc-nick">
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="nick">
            <label for="pc-nickname">গেমের নিকনেম <span>· কার্ডে দেখাবে</span></label>
            <div class="pc-nick-row">
                <input id="pc-nickname" type="text" name="nickname" maxlength="30" value="<?= e($pc['nickname']) ?>" placeholder="যেমন: RafiGamingYT" autocomplete="nickname">
                <button type="submit"><i class="fas fa-check"></i> সেভ</button>
            </div>
            <?php if (!empty($pc['tier']['next_name'])): ?><p class="pc-next"><i class="fas fa-arrow-up"></i> <?= e($pc['tier']['next_name']) ?> র‍্যাংকে যেতে আরও ৳<?= number_format(max(0, (float)$pc['tier']['next_at'] - (float)$pc['spent']), 0) ?> খরচ করতে হবে।</p><?php else: ?><p class="pc-next"><i class="fas fa-crown"></i> সর্বোচ্চ র‍্যাংক আনলক—তোমার অর্জন শেয়ার করো!</p><?php endif; ?>
        </form>
    </div>
</section>

<?php require 'includes/share-helpers.php'; ?>
<script>
(function () {
    var D = <?= json_encode($card, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    var S = window.SFTShare, W = 1080, H = 680;
    var TIERS = D.tiers || [], CUR = (D.tier && D.tier.index) || 0;
    var canvas = document.getElementById('pc-canvas'), ctx = canvas.getContext('2d');
    var avatar = null, running = true, faOK = false, previewTi = null;
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var RGB = ['#34d399', '#a3e635', '#22d3ee', '#fbbf24', '#818cf8', '#34d399'];

    // One look per rank. More spending = a richer, brighter card.
    var LOOKS = [
        { label: 'রুকি: ডার্ক এমেরাল্ড থিম, মিনিমাল ফ্রেম',                        bg: ['#071713', '#12372d', '#06120f'], glow: '#34d399', border: 'solid',  frameGlow: 0,  pattern: 0, shine: 0, sparks: 0,  embers: 0,  corners: 0, holo: 0, icon: '' },
        { label: 'ব্রোঞ্জ: উষ্ণ কপার থিম, মেটাল ফ্রেম ও সফট গ্লো',                 bg: ['#1a1008', '#4a2c13', '#120805'], glow: '#fb923c', border: 'metal',  frameGlow: 14, pattern: 1, shine: 0, sparks: 0,  embers: 0,  corners: 0, holo: 0, icon: 'star' },
        { label: 'সিলভার: স্টিল ব্লু থিম, প্রিমিয়াম শাইন',                         bg: ['#0d1720', '#26394a', '#0a1018'], glow: '#e2e8f0', border: 'metal',  frameGlow: 18, pattern: 1, shine: 1, sparks: 0,  embers: 0,  corners: 0, holo: 0, icon: 'star' },
        { label: 'গোল্ড: সোনালি থিম, অলংকৃত ফ্রেম ও ঝিকিমিকি তারা',                bg: ['#191202', '#4b3907', '#0e0900'], glow: '#facc15', border: 'metal',  frameGlow: 26, pattern: 1, shine: 1, sparks: 6,  embers: 0,  corners: 1, holo: 0, icon: 'star' },
        { label: 'প্ল্যাটিনাম: বরফ-নীল থিম, ক্রিস্টাল বর্ডার',                     bg: ['#041b20', '#0c4550', '#02131a'], glow: '#22d3ee', border: 'conic2', frameGlow: 30, pattern: 2, shine: 1, sparks: 9,  embers: 0,  corners: 1, holo: 0, icon: 'gem' },
        { label: 'ডায়মন্ড: রয়্যাল ব্লু থিম, হলোগ্রাম ও ঝলমলে বর্ডার',               bg: ['#080c24', '#1d3473', '#060919'], glow: '#a78bfa', border: 'conic3', frameGlow: 36, pattern: 2, shine: 1, sparks: 14, embers: 0,  corners: 1, holo: 1, icon: 'gem' },
        { label: 'লিজেন্ড: ক্রিমসন থিম, RGB বর্ডার, আগুনের স্ফুলিঙ্গ ও মুকুট',      bg: ['#19050a', '#4d1020', '#0c0508'], glow: '#fb7185', border: 'rgb',    frameGlow: 44, pattern: 2, shine: 1, sparks: 12, embers: 24, corners: 1, holo: 1, icon: 'crown' }
    ];
    function lookFor(ti) {
        var n = TIERS.length;
        var i = n <= 1 ? 0 : Math.round(ti * (LOOKS.length - 1) / (n - 1));
        return LOOKS[Math.max(0, Math.min(LOOKS.length - 1, i))];
    }

    function txt(c, t, x, y, size, color, weight, align) {
        c.textAlign = align || 'left'; c.fillStyle = color; c.font = (weight || 600) + ' ' + size + 'px ' + S.FONT; c.fillText(t, x, y);
    }
    function poly(c, pts) { c.beginPath(); pts.forEach(function (p, i) { c[i ? 'lineTo' : 'moveTo'](p[0], p[1]); }); c.closePath(); }
    function star(c, cx, cy, r) {
        var pts = []; for (var i = 0; i < 10; i++) { var rad = i % 2 === 0 ? r : r * 0.42, ang = -Math.PI / 2 + i * Math.PI / 5; pts.push([cx + Math.cos(ang) * rad, cy + Math.sin(ang) * rad]); }
        poly(c, pts); c.fill();
    }
    function sparkle(c, cx, cy, r) {
        var pts = []; for (var i = 0; i < 8; i++) { var rad = i % 2 === 0 ? r : r * 0.26, ang = -Math.PI / 2 + i * Math.PI / 4; pts.push([cx + Math.cos(ang) * rad, cy + Math.sin(ang) * rad]); }
        poly(c, pts); c.fill();
    }
    function gem(c, cx, cy, r, facets) {
        poly(c, [[cx - r * .55, cy - r * .7], [cx + r * .55, cy - r * .7], [cx + r, cy - r * .1], [cx, cy + r], [cx - r, cy - r * .1]]); c.fill();
        if (facets === false) return;
        c.save(); c.strokeStyle = 'rgba(255,255,255,.55)'; c.lineWidth = Math.max(1.5, r / 9); c.beginPath();
        c.moveTo(cx - r, cy - r * .1); c.lineTo(cx + r, cy - r * .1);
        c.moveTo(cx - r * .3, cy - r * .7); c.lineTo(cx - r * .5, cy - r * .1); c.lineTo(cx, cy + r);
        c.moveTo(cx + r * .3, cy - r * .7); c.lineTo(cx + r * .5, cy - r * .1); c.lineTo(cx, cy + r);
        c.stroke(); c.restore();
    }
    function crown(c, cx, cy, r) {
        poly(c, [[cx - r, cy + r * .7], [cx - r, cy - r * .5], [cx - r * .5, cy + r * .1], [cx, cy - r * .8], [cx + r * .5, cy + r * .1], [cx + r, cy - r * .5], [cx + r, cy + r * .7]]); c.fill();
    }
    function hex(c, cx, cy, r) {
        var pts = []; for (var i = 0; i < 6; i++) { var ang = Math.PI / 6 + i * Math.PI / 3; pts.push([cx + Math.cos(ang) * r, cy + Math.sin(ang) * r]); }
        poly(c, pts);
    }
    function rnd(i, k) { var x = Math.sin(i * 127.1 + k * 311.7) * 43758.5453; return x - Math.floor(x); }
    function conic(c, a, cx, cy, colors, fb) {
        var g = c.createConicGradient ? c.createConicGradient(a, cx, cy) : c.createLinearGradient(fb[0], fb[1], fb[2], fb[3]);
        colors.forEach(function (col, i) { g.addColorStop(i / (colors.length - 1), col); });
        return g;
    }
    function borderColors(L, T) {
        if (L.border === 'rgb') return RGB;
        if (L.border === 'conic3') return [T.c1, '#22d3ee', T.c2, '#f0abfc', T.c1];
        if (L.border === 'conic2') return [T.c1, T.c2, '#ffffff', T.c2, T.c1];
        return null;
    }

    // ---- one function draws every card: the big one, the previews and the thumbnails ----
    // o: { ti, a (ring angle), t (time ms), spent, ribbon (text or '') }
    function spaced(c, t, x, y, size, color, weight, align, ls) {
        var has = ('letterSpacing' in c);
        if (has) c.letterSpacing = (ls || 0) + 'px';
        txt(c, t, x, y, size, color, weight, align);
        if (has) c.letterSpacing = '0px';
    }
    function mark(c, icon, cx, cy, r) {          // the little rank mark used in the logo and the pill
        if (icon === 'star') star(c, cx, cy, r); else if (icon === 'gem') gem(c, cx, cy, r); else if (icon === 'crown') crown(c, cx, cy, r);
        else { hex(c, cx, cy, r); c.fill(); }
    }
    function chip(c, x, y, T) {                  // a card chip, like a real bank / membership card
        var g = c.createLinearGradient(x, y, x + 64, y + 48); g.addColorStop(0, T.c1); g.addColorStop(.5, '#ffffff'); g.addColorStop(1, T.c2);
        S.rr(c, x, y, 64, 48, 10); c.fillStyle = g; c.fill();
        c.save(); c.strokeStyle = 'rgba(11,16,32,.5)'; c.lineWidth = 1.6;
        c.beginPath(); c.moveTo(x, y + 16); c.lineTo(x + 64, y + 16); c.moveTo(x, y + 32); c.lineTo(x + 64, y + 32);
        c.moveTo(x + 22, y); c.lineTo(x + 22, y + 48); c.moveTo(x + 42, y); c.lineTo(x + 42, y + 48); c.stroke();
        S.rr(c, x + 22, y + 16, 20, 16, 4); c.fillStyle = 'rgba(11,16,32,.18)'; c.fill(); c.stroke(); c.restore();
    }
    function statIcon(c, kind, cx, cy, col) {
        c.save(); c.fillStyle = col; c.strokeStyle = col; c.lineWidth = 3;
        if (kind === 0) { crown(c, cx, cy - 1, 11); }
        else if (kind === 1) { S.rr(c, cx - 10, cy - 5, 20, 16, 4); c.fill(); c.beginPath(); c.arc(cx, cy - 5, 6, Math.PI, 0); c.stroke(); }
        else { c.beginPath(); c.arc(cx, cy, 11, 0, Math.PI * 2); c.fill(); txt(c, '৳', cx, cy + 6, 15, '#0b1020', 800, 'center'); }
        c.restore();
    }

    function drawCard(c, o) {
        var T = TIERS[o.ti] || D.tier, L = lookFor(o.ti), a = o.a, t = o.t;
        var ax = 192, ay = 298, ar = 106;
        c.clearRect(0, 0, W, H);

        // ---------- body ----------
        S.rr(c, 0, 0, W, H, 54);
        var bg = c.createLinearGradient(0, 0, W, H);
        bg.addColorStop(0, L.bg[0]); bg.addColorStop(.55, L.bg[1]); bg.addColorStop(1, L.bg[2]);
        c.fillStyle = bg; c.fill();
        c.save(); S.rr(c, 0, 0, W, H, 54); c.clip();
        var g1 = c.createRadialGradient(W - 100, 40, 0, W - 100, 40, 560); g1.addColorStop(0, T.c1 + 'b0'); g1.addColorStop(1, 'rgba(0,0,0,0)');
        c.fillStyle = g1; c.fillRect(0, 0, W, H);
        var g2 = c.createRadialGradient(60, H + 20, 0, 60, H + 20, 480); g2.addColorStop(0, L.glow + '66'); g2.addColorStop(1, 'rgba(0,0,0,0)');
        c.fillStyle = g2; c.fillRect(0, 0, W, H);

        // glass gloss on the top half
        var gl = c.createLinearGradient(0, 0, 0, H * .55); gl.addColorStop(0, 'rgba(255,255,255,.11)'); gl.addColorStop(1, 'rgba(255,255,255,0)');
        c.fillStyle = gl; c.fillRect(0, 0, W, H * .55);

        // big faint rank emblem + hex rings on the right
        c.save(); c.globalAlpha = .08; c.fillStyle = L.glow; c.strokeStyle = L.glow;
        var ex = W - 205, ey = 430;
        if (L.icon === 'star') star(c, ex, ey, 215); else if (L.icon === 'gem') gem(c, ex, ey, 200, false); else if (L.icon === 'crown') crown(c, ex, ey, 210);
        else { c.lineWidth = 16; hex(c, ex, ey, 190); c.stroke(); }
        c.globalAlpha = .05; c.lineWidth = 2;
        for (var hr = 0; hr < 3; hr++) { hex(c, ex, ey, 250 + hr * 46); c.stroke(); }
        c.restore();

        // dot grid + diagonal lines (richer ranks get more texture)
        if (L.pattern) {
            c.fillStyle = 'rgba(255,255,255,' + (L.pattern === 1 ? '.05' : '.075') + ')';
            for (var dy = 26; dy < H; dy += 34) for (var dx = 26; dx < W; dx += 34) c.fillRect(dx, dy, 2, 2);
            c.strokeStyle = 'rgba(255,255,255,' + (L.pattern === 1 ? '.025' : '.04') + ')'; c.lineWidth = 2; c.beginPath();
            var x;
            for (x = -H; x < W; x += 52) { c.moveTo(x, H); c.lineTo(x + H, 0); }
            if (L.pattern === 2) { for (x = 0; x < W + H; x += 52) { c.moveTo(x, H); c.lineTo(x - H, 0); } }
            c.stroke();
        }
        // hologram wash (top ranks)
        if (L.holo) {
            var hx = ((t * .05) % (W * 2)) - W * .5;
            var hg = c.createLinearGradient(hx, 0, hx + W, H);
            ['#ff2d6f', '#ffb020', '#22e65a', '#22e6ff', '#7c3aed', '#ff2d6f'].forEach(function (col, i) { hg.addColorStop(i / 5, col); });
            c.globalAlpha = .075; c.fillStyle = hg; c.fillRect(0, 0, W, H); c.globalAlpha = 1;
        }
        // embers (top rank)
        for (var e = 0; e < L.embers; e++) {
            var sp = .035 + rnd(e, 7) * .055, yy = H + 24 - ((t * sp + rnd(e, 8) * H * 1.4) % (H * 1.1));
            var xx = rnd(e, 6) * W + Math.sin(t * .002 + e) * 14, rd = 2 + rnd(e, 9) * 4;
            c.fillStyle = (e % 2 ? T.c1 : T.c2); c.globalAlpha = Math.max(0, Math.min(1, yy / H)) * .8;
            c.beginPath(); c.arc(xx, yy, rd, 0, Math.PI * 2); c.fill();
        }
        c.globalAlpha = 1;
        // sparkles
        for (var s = 0; s < L.sparks; s++) {
            var px = 60 + rnd(s, 1) * (W - 120), py = 50 + rnd(s, 2) * (H - 100);
            if (px > 380 && py > 185 && py < 575) py = 30 + (py % 110);   // keep sparkles off the name / stats area
            var tw = (Math.sin(t * (.0012 + rnd(s, 4) * .0012) + rnd(s, 3) * 6.28) + 1) / 2;
            if (tw < .12) continue;
            c.fillStyle = s % 3 === 0 ? T.c1 : '#ffffff'; c.globalAlpha = tw * .9;
            sparkle(c, px, py, 5 + tw * (8 + rnd(s, 5) * 8));
        }
        c.globalAlpha = 1;
        c.restore();

        // ---------- frame ----------
        var cols = borderColors(L, T), border;
        if (cols) border = conic(c, a, W / 2, H / 2, cols, [0, 0, W, H]);
        else if (L.border === 'metal') {
            border = c.createLinearGradient(0, 0, W, H);
            border.addColorStop(0, T.c1); border.addColorStop(.3, '#ffffff'); border.addColorStop(.45, T.c2); border.addColorStop(.7, T.c1); border.addColorStop(1, T.c2);
        } else { border = 'rgba(148,163,184,.5)'; }
        c.save();
        if (L.frameGlow) { c.shadowColor = T.c1; c.shadowBlur = L.frameGlow; }
        S.rr(c, 6, 6, W - 12, H - 12, 50); c.lineWidth = L.border === 'solid' ? 4 : 8; c.strokeStyle = border; c.stroke();
        c.restore();
        S.rr(c, 20, 20, W - 40, H - 40, 38); c.lineWidth = 1.5; c.strokeStyle = 'rgba(255,255,255,.10)'; c.stroke();
        if (L.corners) {
            c.save(); c.strokeStyle = T.c1; c.globalAlpha = .8; c.lineWidth = 4; c.lineCap = 'round';
            var m = 34, ln = 52;
            [[m, m, 1, 1], [W - m, m, -1, 1], [m, H - m, 1, -1], [W - m, H - m, -1, -1]].forEach(function (k) {
                c.beginPath(); c.moveTo(k[0] + k[2] * ln, k[1]); c.lineTo(k[0], k[1]); c.lineTo(k[0], k[1] + k[3] * ln); c.stroke();
            });
            c.restore();
        }

        // ---------- header: logo mark, site name, rank pill ----------
        var lg0 = c.createLinearGradient(70, 62, 126, 118); lg0.addColorStop(0, T.c1); lg0.addColorStop(1, T.c2);
        c.save(); c.shadowColor = T.c1; c.shadowBlur = 18; S.rr(c, 70, 62, 56, 56, 16); c.fillStyle = lg0; c.fill(); c.restore();
        c.fillStyle = '#0b1020'; mark(c, L.icon || 'hex', 98, 90, L.icon ? 15 : 14);
        spaced(c, D.site.toUpperCase(), 142, 94, 36, '#ffffff', 800, 'left', 1);
        spaced(c, 'PLAYER CARD', 142, 122, 18, 'rgba(255,255,255,.55)', 700, 'left', 5);
        var pw = 300, px0 = W - 70 - pw;
        c.save(); c.shadowColor = T.c1; c.shadowBlur = 16 + L.frameGlow * .3;
        S.rr(c, px0, 62, pw, 62, 31);
        var tg2 = c.createLinearGradient(px0, 0, px0 + pw, 0); tg2.addColorStop(0, T.c1); tg2.addColorStop(1, T.c2);
        c.fillStyle = tg2; c.fill(); c.restore();
        S.rr(c, px0 + 3, 65, pw - 6, 26, 26); c.fillStyle = 'rgba(255,255,255,.22)'; c.fill();
        c.fillStyle = '#0b1020';
        if (L.icon) { mark(c, L.icon, px0 + 42, 93, 17); }
        c.textAlign = 'center'; S.fitText(c, T.name.toUpperCase(), L.icon ? px0 + 70 + (pw - 90) / 2 : px0 + pw / 2, 106, pw - 100, 32, 20, 800);

        // preview ribbon (only when the person taps a higher rank to try it)
        if (o.ribbon) {
            c.font = '700 22px ' + S.FONT; var rw = Math.min(W - 70 - 392, c.measureText(o.ribbon).width + 36);
            S.rr(c, 392, 152, rw, 38, 19); c.fillStyle = 'rgba(0,0,0,.55)'; c.fill();
            c.textAlign = 'left'; c.fillStyle = '#fde68a'; S.fitText(c, o.ribbon, 410, 178, rw - 36, 22, 14, 700);
        }

        // ---------- left glass panel: avatar, chip, member no ----------
        S.rr(c, 44, 160, 298, 414, 38);
        var pg0 = c.createLinearGradient(0, 160, 0, 574); pg0.addColorStop(0, 'rgba(255,255,255,.10)'); pg0.addColorStop(1, 'rgba(255,255,255,.03)');
        c.fillStyle = pg0; c.fill(); c.lineWidth = 1.5; c.strokeStyle = 'rgba(255,255,255,.13)'; c.stroke();
        // orbit ring around the avatar
        c.save(); c.strokeStyle = T.c1; c.globalAlpha = .38; c.lineWidth = 3; c.setLineDash([4, 16]); c.lineDashOffset = -a * 40;
        c.beginPath(); c.arc(ax, ay, ar + 34, 0, Math.PI * 2); c.stroke(); c.restore();

        var ring;
        if (cols) ring = conic(c, a, ax, ay, cols, [ax - ar, ay - ar, ax + ar, ay + ar]);
        else { ring = c.createLinearGradient(ax - ar, ay - ar, ax + ar, ay + ar); ring.addColorStop(0, T.c1); ring.addColorStop(1, T.c2); }
        c.save(); c.shadowColor = T.c1; c.shadowBlur = 18 + L.frameGlow * .6;
        c.beginPath(); c.arc(ax, ay, ar + 15, 0, Math.PI * 2); c.fillStyle = ring; c.fill(); c.restore();
        c.beginPath(); c.arc(ax, ay, ar + 4, 0, Math.PI * 2); c.fillStyle = '#0b1020'; c.fill();
        c.save(); c.beginPath(); c.arc(ax, ay, ar - 3, 0, Math.PI * 2); c.clip();
        if (avatar) {
            var sc = Math.max((ar * 2) / avatar.width, (ar * 2) / avatar.height);
            c.drawImage(avatar, ax - avatar.width * sc / 2, ay - avatar.height * sc / 2, avatar.width * sc, avatar.height * sc);
        } else {
            var ag = c.createLinearGradient(ax - ar, ay - ar, ax + ar, ay + ar); ag.addColorStop(0, '#4f46e5'); ag.addColorStop(1, '#c026d3');
            c.fillStyle = ag; c.fillRect(ax - ar, ay - ar, ar * 2, ar * 2);
            txt(c, D.initial, ax, ay + 36, 108, '#ffffff', 800, 'center');
        }
        c.restore();
        // level medallion (hexagon)
        var lx = ax + ar * .8, ly = ay + ar * .8;
        c.save(); c.shadowColor = T.c1; c.shadowBlur = 14;
        hex(c, lx, ly, 40); c.fillStyle = '#0b1020'; c.fill(); c.restore();
        hex(c, lx, ly, 34); var lg = c.createLinearGradient(lx - 34, ly - 34, lx + 34, ly + 34); lg.addColorStop(0, T.c1); lg.addColorStop(1, T.c2); c.fillStyle = lg; c.fill();
        txt(c, 'LV', lx, ly - 6, 13, 'rgba(11,16,32,.7)', 800, 'center');
        txt(c, String(o.ti + 1), lx, ly + 19, 27, '#0b1020', 800, 'center');
        // chip + member number
        chip(c, 80, 470, T);
        c.fillStyle = '#ffffff'; c.textAlign = 'left'; S.fitText(c, D.member_no, 162, 500, 160, 26, 16, 800);
        c.fillStyle = 'rgba(255,255,255,.58)'; c.textAlign = 'left'; S.fitText(c, D.since + ' থেকে সদস্য', 162, 530, 160, 19, 13, 600);

        // ---------- identity ----------
        var tx = 392, idW = W - 70 - tx;
        c.fillStyle = '#ffffff'; c.textAlign = 'left'; S.fitText(c, D.name, tx, 262, idW, 68, 34, 800);
        var my = 312;
        if (D.nickname) {
            c.font = '700 26px ' + S.FONT; var nw = Math.min(idW, c.measureText('🎮  ' + D.nickname).width + 40);
            S.rr(c, tx, 282, nw, 44, 22); c.fillStyle = 'rgba(103,232,249,.14)'; c.fill();
            c.lineWidth = 1.5; c.strokeStyle = 'rgba(103,232,249,.4)'; c.stroke();
            c.fillStyle = '#67e8f9'; c.textAlign = 'left'; S.fitText(c, '🎮  ' + D.nickname, tx + 20, 313, nw - 40, 26, 18, 700);
            my = 366;
        }
        c.fillStyle = 'rgba(255,255,255,.62)'; c.textAlign = 'left';
        S.fitText(c, D.rank ? 'সাইটে র‍্যাংক #' + D.rank + '  ·  ' + T.name + ' সদস্য' : 'নতুন প্লেয়ার  ·  ' + T.name + ' সদস্য', tx, my, idW, 24, 16, 600);

        // ---------- next-rank progress ----------
        var nxt = TIERS[o.ti + 1] || null, frac = 1, py2 = 412;
        if (nxt) { var base = T.from, span = Math.max(1, nxt.from - base); frac = Math.max(.05, Math.min(1, (o.spent - base) / span)); }
        spaced(c, nxt ? 'NEXT RANK  ·  ' + nxt.name.toUpperCase() : 'MAX RANK REACHED', tx, py2, 19, 'rgba(255,255,255,.66)', 700, 'left', 1.5);
        txt(c, nxt ? S.money(Math.max(0, nxt.from - o.spent)) + ' বাকি' : '★ সর্বোচ্চ র‍্যাংক', W - 70, py2, 20, T.c1, 800, 'right');
        var bw = W - 70 - tx, byy = 424, fw = Math.max(18, bw * frac);
        S.rr(c, tx, byy, bw, 18, 9); c.fillStyle = 'rgba(255,255,255,.12)'; c.fill();
        c.save(); S.rr(c, tx, byy, bw, 18, 9); c.clip();
        var pg = c.createLinearGradient(tx, 0, tx + bw, 0); pg.addColorStop(0, T.c2); pg.addColorStop(1, T.c1);
        c.shadowColor = T.c1; c.shadowBlur = 14; c.fillStyle = pg; S.rr(c, tx, byy, fw, 18, 9); c.fill();
        c.shadowBlur = 0; c.fillStyle = 'rgba(255,255,255,.28)'; S.rr(c, tx + 4, byy + 3, Math.max(8, fw - 8), 5, 3); c.fill();
        c.strokeStyle = 'rgba(11,16,32,.35)'; c.lineWidth = 2; c.beginPath();
        [.25, .5, .75].forEach(function (q) { c.moveTo(tx + bw * q, byy); c.lineTo(tx + bw * q, byy + 18); }); c.stroke();
        c.restore();
        if (nxt) { c.beginPath(); c.arc(tx + fw, byy + 9, 11, 0, Math.PI * 2); c.fillStyle = '#ffffff'; c.shadowColor = T.c1; c.shadowBlur = 14; c.fill(); c.shadowBlur = 0; }

        // ---------- stats ----------
        var stats = [['RANK', D.rank ? '#' + D.rank : 'NEW'], ['ORDERS', String(D.orders)], ['SPENT', S.money(o.spent)]];
        var sw = (bw - 28) / 3, sy = 462;
        stats.forEach(function (st, i) {
            var sx = tx + i * (sw + 14);
            S.rr(c, sx, sy, sw, 96, 24);
            var sg = c.createLinearGradient(sx, sy, sx, sy + 96); sg.addColorStop(0, 'rgba(255,255,255,.15)'); sg.addColorStop(1, 'rgba(255,255,255,.04)');
            c.fillStyle = sg; c.fill(); c.lineWidth = 1.5; c.strokeStyle = 'rgba(255,255,255,.14)'; c.stroke();
            statIcon(c, i, sx + 28, sy + 27, i === 0 ? T.c1 : 'rgba(255,255,255,.75)');
            spaced(c, st[0], sx + 50, sy + 33, 17, 'rgba(255,255,255,.58)', 700, 'left', 1.5);
            c.fillStyle = i === 0 ? T.c1 : '#ffffff'; c.textAlign = 'left'; S.fitText(c, st[1], sx + 20, sy + 80, sw - 36, 40, 22, 800);
        });

        // ---------- badges + footer ----------
        var by = 612;
        (D.badges || []).slice(0, 8).forEach(function (b, i) {
            var cx0 = 96 + i * 62;
            c.save(); c.shadowColor = T.c1; c.shadowBlur = 8;
            hex(c, cx0, by, 28);
            var bgx = c.createLinearGradient(cx0 - 28, by - 28, cx0 + 28, by + 28); bgx.addColorStop(0, '#10b981'); bgx.addColorStop(1, '#7c3aed');
            c.fillStyle = bgx; c.fill(); c.restore();
            hex(c, cx0, by, 28); c.lineWidth = 2; c.strokeStyle = 'rgba(255,255,255,.5)'; c.stroke();
            c.fillStyle = '#ffffff';
            if (faOK) { c.textAlign = 'center'; c.font = '900 21px "Font Awesome 6 Free", ' + S.FONT; c.fillText(S.faGlyph(b.icon), cx0, by + 8); }
            else { star(c, cx0, by, 12); }   // icon font did not load: draw a star instead of a broken box
        });
        if (!(D.badges || []).length) txt(c, 'এখনো কোনো ব্যাজ নেই', 70, by + 8, 24, 'rgba(255,255,255,.45)', 600);
        txt(c, 'SFT Topup Member', W - 70, 606, 28, '#ffffff', 800, 'right');
        txt(c, D.host, W - 70, 640, 21, 'rgba(255,255,255,.55)', 600, 'right');

        // ---------- moving shine ----------
        if (L.shine) {
            c.save(); S.rr(c, 0, 0, W, H, 54); c.clip();
            var p = ((t * .0004) % 2.2) - .6, sx0 = p * W;
            var shg = c.createLinearGradient(sx0 - 110, 0, sx0 + 110, 0);
            shg.addColorStop(0, 'rgba(255,255,255,0)'); shg.addColorStop(.5, 'rgba(255,255,255,.15)'); shg.addColorStop(1, 'rgba(255,255,255,0)');
            c.fillStyle = shg; c.beginPath();
            c.moveTo(sx0 - 40, 0); c.lineTo(sx0 + 170, 0); c.lineTo(sx0 + 40, H); c.lineTo(sx0 - 170, H); c.closePath(); c.fill();
            c.restore();
        }
    }

    function spentFor(ti) { return ti === CUR ? D.spent : (TIERS[ti] ? TIERS[ti].from : D.spent); }
    function mainOpts(a, t) {
        var ti = previewTi !== null ? previewTi : CUR, ribbon = '';
        if (previewTi !== null) ribbon = 'PREVIEW · ' + S.money(TIERS[ti].from) + ' খরচ করলে';
        return { ti: ti, a: a, t: t, spent: spentFor(ti), ribbon: ribbon };
    }
    function draw(a, t) { drawCard(ctx, mainOpts(a, t)); }

    var last = 0;
    function loop(ts) {
        if (!running) return;
        ts = ts || 0;
        if (ts - last >= 32) { last = ts; draw(((ts / 4500) * Math.PI * 2) % (Math.PI * 2), ts); }   // ~30 fps is plenty and saves battery
        requestAnimationFrame(loop);
    }
    function redrawNow() { if (!running) draw(0.6, 2000); }
    document.addEventListener('visibilitychange', function () {
        var want = !document.hidden && !reduce;
        if (want && !running) { running = true; requestAnimationFrame(loop); } else if (!want) running = false;
    });

    // ---- tier preview list ----
    var cells = [];
    function buildTiers() {
        var host = document.getElementById('pc-tiers');
        if (!host) return;
        TIERS.forEach(function (t, i) {
            var b = document.createElement('button'); b.type = 'button'; b.className = 'pc-tier' + (i === CUR ? ' is-cur' : '');
            var cv = document.createElement('canvas'); cv.width = 540; cv.height = 340; cv.setAttribute('aria-hidden', 'true');
            var n = document.createElement('div'); n.className = 'n';
            var nm = document.createElement('span'); nm.textContent = t.name; n.appendChild(nm);
            if (i === CUR) { var em = document.createElement('em'); em.textContent = 'তুমি এখানে'; n.appendChild(em); }
            var s = document.createElement('div'); s.className = 's';
            s.textContent = t.from > 0 ? S.money(t.from) + ' খরচে' : 'শুরুতেই পাবে';
            var l = document.createElement('div'); l.className = 'l'; l.textContent = lookFor(i).label;
            b.appendChild(cv); b.appendChild(n); b.appendChild(s); b.appendChild(l);
            var st = document.createElement('div'); st.className = 'l';
            if (i < CUR) { st.textContent = '✓ তুমি এটা পেরিয়ে এসেছ'; b.appendChild(st); }
            else if (i > CUR) {
                st.textContent = 'আনলক করতে আরও ' + S.money(Math.max(0, t.from - D.spent)) + ' লাগবে'; b.appendChild(st);
                if (i === CUR + 1) {
                    var base = TIERS[CUR].from, span = Math.max(1, t.from - base);
                    var bar = document.createElement('div'); bar.className = 'bar';
                    var fill = document.createElement('i'); fill.style.width = Math.max(4, Math.min(100, (D.spent - base) / span * 100)) + '%';
                    bar.appendChild(fill); b.appendChild(bar);
                }
            }
            b.addEventListener('click', function () { setPreview(i); try { canvas.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'center' }); } catch (e) {} });
            host.appendChild(b); cells.push({ btn: b, cv: cv });
        });
    }
    function drawThumbs() {
        cells.forEach(function (cell, i) {
            var c = cell.cv.getContext('2d');
            c.setTransform(0.5, 0, 0, 0.5, 0, 0);
            drawCard(c, { ti: i, a: 0.6, t: 1800, spent: spentFor(i), ribbon: '' });
        });
    }
    function setPreview(i) {
        previewTi = (i === null || i === CUR) ? null : i;
        cells.forEach(function (cell, k) { cell.btn.classList.toggle('is-sel', previewTi === k); });
        var bar = document.getElementById('pc-prevbar'), tx = document.getElementById('pc-prevtxt');
        if (previewTi === null) { bar.classList.remove('on'); }
        else {
            var t = TIERS[previewTi];
            tx.textContent = 'প্রিভিউ: ' + t.name + ' (' + S.money(t.from) + ' খরচে)' + (previewTi < CUR ? ' · এটা তুমি আগেই পেরিয়ে এসেছ।' : ' · আনলক করতে আরও ' + S.money(Math.max(0, t.from - D.spent)) + ' লাগবে।');
            bar.classList.add('on');
        }
        redrawNow();
    }
    document.getElementById('pc-prevback').addEventListener('click', function () { setPreview(null); });

    var shareText = 'আমার SFT Topup Player Card 🎮 (' + D.tier.name + (D.rank ? ', সাইটে #' + D.rank : '') + ')। তোমারটা বানাও: ' + D.link;
    buildTiers();
    Promise.all([S.loadFonts(), S.loadImage(D.avatar)]).then(function (r) {
        avatar = r[1];
        faOK = false;   // trust the icon font only if it is really loaded, otherwise badges would show empty boxes
        try { if (document.fonts) document.fonts.forEach(function (f) { if (/Font Awesome/i.test(f.family) && f.status === 'loaded') faOK = true; }); } catch (e) { faOK = false; }
        drawThumbs();
        if (reduce) { running = false; draw(0.6, 2000); } else { requestAnimationFrame(loop); }
        // Share / Save always use the REAL card, never a preview of a higher rank.
        function freeze(fn) { setPreview(null); draw(0.6, 2000); fn(); }
        document.getElementById('pc-share').addEventListener('click', function () { freeze(function () { S.share(canvas, 'sft-player-card.png', 'SFT Player Card', shareText); }); });
        document.getElementById('pc-save').addEventListener('click', function () { freeze(function () { S.save(canvas, 'sft-player-card.png'); }); });
    });
})();
</script>
<?php require 'includes/footer.php'; ?>
