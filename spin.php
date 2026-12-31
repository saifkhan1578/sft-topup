<?php
require 'config.php';
require_login();

$user = get_user();
$rewards = get_active_spin_rewards();
$free_spins = user_free_spins((int)$user['id']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'spin') {
    header('Content-Type: application/json; charset=utf-8');
    // verify_csrf() may redirect on failure; for this AJAX call answer in JSON instead.
    $sent = (string)($_POST['csrf_token'] ?? '');
    if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
        echo json_encode(['success' => false, 'message' => 'Session expired. Please refresh the page and try again.']);
        exit;
    }
    if (!throttle_allowed('spin_click', 30, 60)) {
        echo json_encode(['success' => false, 'message' => 'Too fast! Please wait a moment.']);
        exit;
    }
    throttle_hit('spin_click', 60);
    $result = redeem_spin((int)$user['id']);
    if (!empty($result['success']) && !empty($result['reward'])) {
        $idx = 0;
        foreach ($rewards as $i => $r) if ((int)$r['id'] === (int)$result['reward']['id']) { $idx = $i; break; }
        $result['index'] = $idx;
        $result['label'] = $result['reward']['label'];
        $result['type']  = $result['reward']['type'];
        unset($result['reward']);
    }
    echo json_encode($result);
    exit;
}

$stmt = db()->prepare('SELECT sh.*, sr.color FROM spin_history sh LEFT JOIN spin_rewards sr ON sr.id=sh.reward_id WHERE sh.user_id=? ORDER BY sh.created_at DESC LIMIT 15');
$stmt->execute([$user['id']]);
$history = $stmt->fetchAll();
$my_coupons = function_exists('growth_user_coupons') ? growth_user_coupons((int)$user['id']) : [];

require 'includes/header.php';
$segCount = max(1, count($rewards));
$segDeg = 360 / $segCount;
?>
<style>
    .spin-hero { position: relative; overflow: hidden; border-radius: 26px; padding: 20px 20px 26px; text-align: center;
        background: linear-gradient(135deg,#7c3aed 0%,#c026d3 55%,#f97316 100%); box-shadow: 0 20px 40px -18px rgba(124,58,237,.55); }
    .spin-wheel-wrap { position: relative; width: min(300px, 80vw); aspect-ratio: 1; margin: 18px auto 8px; --r: 140px; }
    .spin-wheel { width: 100%; height: 100%; border-radius: 50%; position: relative; border: 6px solid rgba(255,255,255,.95); overflow: hidden;
        box-shadow: 0 12px 30px -10px rgba(0,0,0,.45), inset 0 0 0 3px rgba(0,0,0,.08); transition: transform 5s cubic-bezier(.12,.6,.1,1); will-change: transform; }
    .spin-pointer { position: absolute; top: -4px; left: 50%; transform: translateX(-50%); width: 0; height: 0; z-index: 7;
        border-left: 14px solid transparent; border-right: 14px solid transparent; border-top: 26px solid #fff; filter: drop-shadow(0 3px 3px rgba(0,0,0,.4)); }
    .spin-seg { position: absolute; left: 50%; top: 50%; width: 0; height: 0; }
    .spin-seg span { position: absolute; left: -48px; width: 96px; top: calc(var(--r) * -0.86); text-align: center; font-size: 11px; line-height: 1.15; font-weight: 800; color: #fff;
        text-shadow: 0 1px 3px rgba(0,0,0,.55); overflow-wrap: anywhere; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    .spin-center-btn { position: absolute; top: 50%; left: 50%; transform: translate(-50%,-50%); width: 64px; height: 64px; border-radius: 50%; cursor: pointer;
        background: #fff; color: #7c3aed; font-weight: 800; font-size: 11px; display: flex; align-items: center; justify-content: center;
        box-shadow: 0 6px 16px -4px rgba(0,0,0,.4); z-index: 6; border: 3px solid rgba(124,58,237,.25); }
    .spin-center-btn:active { transform: translate(-50%,-50%) scale(.92); }
    .spin-center-btn:disabled { opacity: .6; cursor: not-allowed; }
    .spin-hist-row { display: flex; justify-content: space-between; align-items: center; padding: 8px 0; border-bottom: 1px solid rgba(20,20,30,.06); font-size: 12px; }
    .spin-hist-row:last-child { border-bottom: none; }
    .cp-row { display:flex; align-items:center; gap:10px; padding:10px 12px; margin-bottom:8px; border-radius:14px; border:1px dashed rgba(245,158,11,.55); background:rgba(255,251,235,.8); }
    .cp-row.is-used, .cp-row.is-expired, .cp-row.is-inactive { opacity:.6; border-color:rgba(148,163,184,.6); background:rgba(241,245,249,.8); }
    .cp-code { font:800 13px 'Sora',monospace; letter-spacing:.06em; color:#92400e; }
    .cp-row.is-used .cp-code, .cp-row.is-expired .cp-code, .cp-row.is-inactive .cp-code { color:#64748b; text-decoration:line-through; }
    .cp-meta { font-size:10.5px; color:#64748b; margin-top:2px; }
    .cp-badge { margin-left:auto; flex-shrink:0; font-size:10px; font-weight:800; padding:3px 9px; border-radius:99px; }
    .cp-badge.active { background:#d1fae5; color:#047857; } .cp-badge.used { background:#e2e8f0; color:#475569; } .cp-badge.expired { background:#fee2e2; color:#b91c1c; } .cp-badge.inactive { background:#e2e8f0; color:#475569; }
    .cp-copy { flex-shrink:0; border:0; border-radius:10px; padding:6px 10px; font-size:11px; font-weight:800; color:#fff; background:#7c3aed; }
</style>

<section class="animate-fade-in">
    <div class="spin-hero mb-4">
        <span class="eyebrow text-white/70">Free Spin On Every Order</span>
        <h2 class="text-2xl font-display font-extrabold text-white mt-1">Spin & Win 🎡</h2>
        <p class="text-xs text-white/85 mt-1">Your Free Spins: <b id="spin-count-label"><?= (int)$free_spins ?></b></p>

        <?php if (empty($rewards)): ?>
        <p class="text-sm text-white/90 py-10">Spin rewards are not set up yet. স্পিনের পুরস্কার এখনো যোগ করা হয়নি।</p>
        <?php else: ?>
        <?php
            $stops = []; $cur = 0.0;
            foreach ($rewards as $i => $r) {
                $col = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string)$r['color']) ? $r['color'] : '#7c3aed';
                $stops[] = $col . ' ' . round($cur, 4) . 'deg ' . round($cur + $segDeg, 4) . 'deg';
                $cur += $segDeg;
            }
        ?>
        <div class="spin-wheel-wrap" id="spin-wrap">
            <div class="spin-pointer"></div>
            <div class="spin-wheel" id="spin-wheel" style="background: conic-gradient(from 0deg, <?= implode(', ', $stops) ?>);">
                <?php foreach ($rewards as $i => $r): $mid = $i * $segDeg + $segDeg / 2; ?>
                <div class="spin-seg" style="transform: rotate(<?= round($mid, 3) ?>deg);"><span><?= e($r['label']) ?></span></div>
                <?php endforeach; ?>
            </div>
            <button type="button" class="spin-center-btn" id="spin-btn" onclick="doSpin()">
                <span id="spin-btn-label"><?= $free_spins > 0 ? 'SPIN' : 'NO SPIN' ?></span>
            </button>
        </div>
        <?php endif; ?>
        <p class="text-[11px] text-white/70 mt-2">You'll get 1 free spin after every successful order</p>
    </div>

    <div class="glass rounded-2xl p-4 mb-4">
        <h3 class="font-display font-bold text-slate-700 text-sm mb-2"><i class="fas fa-ticket mr-1.5 text-amber-500"></i>My Coupons <span class="text-[10px] font-semibold text-slate-400">· আমার কুপন</span></h3>
        <?php if (empty($my_coupons)): ?>
        <p class="text-center text-slate-400 text-xs py-5">No coupons yet. Win one on the wheel!</p>
        <?php else: foreach ($my_coupons as $c):
            $off = $c['value_type'] === 'percent' ? rtrim(rtrim(number_format((float)$c['value'], 2), '0'), '.') . '% OFF' : '৳' . rtrim(rtrim(number_format((float)$c['value'], 2), '0'), '.') . ' OFF';
            $labels = ['active' => 'Active', 'used' => 'Used', 'expired' => 'Expired', 'inactive' => 'Off']; ?>
        <div class="cp-row is-<?= e($c['state']) ?>">
            <div style="min-width:0">
                <div class="cp-code"><?= e($c['code']) ?></div>
                <div class="cp-meta"><?= e($off) ?> · <?= !empty($c['expires_at']) ? 'till ' . date('d M Y', strtotime((string)$c['expires_at'])) : 'no expiry' ?> · one-time</div>
            </div>
            <?php if ($c['state'] === 'active'): ?>
            <button type="button" class="cp-copy ml-auto" onclick="copyCoupon('<?= e($c['code']) ?>', this)">Copy</button>
            <?php else: ?>
            <span class="cp-badge <?= e($c['state']) ?>"><?= e($labels[$c['state']] ?? '') ?></span>
            <?php endif; ?>
        </div>
        <?php endforeach; endif; ?>
        <p class="text-[10.5px] text-slate-400 mt-1">Use a coupon on the top-up page ("Have a coupon code?"). Each coupon works only once.</p>
    </div>

    <div class="glass rounded-2xl p-4">
        <h3 class="font-display font-bold text-slate-700 text-sm mb-2"><i class="fas fa-clock-rotate-left mr-1.5 text-violet-500"></i>Spin History</h3>
        <?php if (empty($history)): ?>
        <p class="text-center text-slate-400 text-xs py-6">You haven't spun yet.</p>
        <?php else: ?>
        <?php foreach ($history as $h): ?>
        <div class="spin-hist-row">
            <span class="text-slate-600 font-semibold"><?= e($h['label']) ?><?php if (!empty($h['coupon_code'])): ?> <span class="text-amber-600" style="font-family:monospace">· <?= e($h['coupon_code']) ?></span><?php endif; ?></span>
            <span class="text-slate-400"><?= date('d M, h:i A', strtotime($h['created_at'])) ?></span>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>

<script>
const rewards = <?= json_encode(array_values(array_map(fn($r) => ['id' => (int)$r['id'], 'label' => $r['label']], $rewards))) ?>;
const segDeg = 360 / Math.max(1, rewards.length);
let spinning = false;
let currentRotation = 0;
const wheelEl = document.getElementById('spin-wheel');
const wrapEl = document.getElementById('spin-wrap');
if (wrapEl) wrapEl.style.setProperty('--r', (wrapEl.clientWidth / 2) + 'px');
window.addEventListener('resize', function () { if (wrapEl) wrapEl.style.setProperty('--r', (wrapEl.clientWidth / 2) + 'px'); });

function setSpinUI(count) {
    document.getElementById('spin-count-label').textContent = count;
    document.getElementById('spin-btn-label').textContent = count > 0 ? 'SPIN' : 'NO SPIN';
}
function copyCoupon(code, btn) {
    var done = function(){ if (btn) { var t = btn.textContent; btn.textContent = 'Copied ✓'; setTimeout(function(){ btn.textContent = t; }, 1500); } };
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(code).then(done, function(){ prompt('Copy your coupon:', code); });
    else prompt('Copy your coupon:', code);
}
function notify(opts) {
    if (window.Swal) return Swal.fire(opts);
    alert((opts.title || '') + (opts.text ? '\n' + opts.text : ''));
    return Promise.resolve();
}
function doSpin() {
    if (spinning || !wheelEl) return;
    const freeSpins = parseInt(document.getElementById('spin-count-label').textContent, 10) || 0;
    if (freeSpins <= 0) { notify({ icon: 'info', title: 'No Free Spins', text: 'Complete an order to earn a free spin.' }); return; }
    spinning = true;
    document.getElementById('spin-btn').disabled = true;
    document.getElementById('spin-btn-label').textContent = '...';
    fetch('spin.php', {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
        body: 'action=spin&csrf_token=<?= urlencode(csrf_token()) ?>'
    }).then(function (r) { return r.text(); }).then(function (txt) {
        var data; try { data = JSON.parse(txt); } catch (e) { data = { success: false, message: 'Server error. Please refresh and try again.' }; }
        if (!data.success) {
            spinning = false; document.getElementById('spin-btn').disabled = false;
            setSpinUI(freeSpins);
            notify({ icon: 'info', title: data.message || 'Could not spin' });
            return;
        }
        const idx = Math.min(Math.max(0, parseInt(data.index, 10) || 0), rewards.length - 1);
        // land somewhere inside the winning segment (not always dead centre)
        const jitter = (Math.random() - 0.5) * segDeg * 0.6;
        const target = idx * segDeg + segDeg / 2 + jitter;           // angle of the prize, measured clockwise from the top
        const base = currentRotation - (((currentRotation % 360) + 360) % 360);
        const finalRotation = base + 6 * 360 + (360 - target);
        wheelEl.style.transform = 'rotate(' + finalRotation + 'deg)';
        currentRotation = finalRotation;
        var finished = false;
        function finish() {
            if (finished) return; finished = true;
            spinning = false;
            document.getElementById('spin-btn').disabled = false;
            setSpinUI(typeof data.free_spins === 'number' ? data.free_spins : Math.max(0, freeSpins - 1));
            var icon = data.type === 'nothing' ? 'info' : 'success';
            notify({ icon: icon, title: data.label || 'Result', text: data.message, confirmButtonText: 'OK' })
                .then(function () { window.location.reload(); });
        }
        wheelEl.addEventListener('transitionend', finish, { once: true });
        setTimeout(finish, 5400);
    }).catch(function () {
        spinning = false; document.getElementById('spin-btn').disabled = false; setSpinUI(freeSpins);
        notify({ icon: 'error', title: 'Network problem', text: 'Please check your internet and try again.' });
    });
}
</script>

<?php require 'includes/footer.php'; ?>
