<?php
require 'config.php';
require_login();

$user = get_user();
$uid = (int)$user['id'];

district_close_finished_weeks();

// ---- choose / change district ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    [$ok, $msg] = district_set_for_user($uid, trim((string)($_POST['district'] ?? '')));
    flash_set($ok ? 'success' : 'error', $msg);
    redirect('districts.php');
}

$user = get_user();
$myDistrict = trim((string)($user['district'] ?? ''));
$waitDays = district_change_wait_days($user);

$start = district_week_start();
$end = district_week_end($start);
$boards = district_boards($start, $end);
$badgeBoard = district_badge_board();
$secsLeft = max(0, $end->getTimestamp() - time());
$members = district_member_counts();

$myRow = null;
foreach ($boards['all'] as $r) if ($r['district'] === $myDistrict) $myRow = $r;
$myFairRank = $myDistrict !== '' ? district_rank_of($boards['fair'], $myDistrict) : null;
$myTotalRank = $myDistrict !== '' ? district_rank_of($boards['total'], $myDistrict) : null;
$myJoinedCount = $myDistrict !== '' ? (int)($members[$myDistrict] ?? 0) : 0;

// heat grid intensity
$maxFair = 0.0; $maxTotal = 0.0;
foreach ($boards['all'] as $r) { $maxFair = max($maxFair, $r['per_member']); $maxTotal = max($maxTotal, $r['spent']); }
$scoreByDistrict = [];
foreach ($boards['all'] as $r) $scoreByDistrict[$r['district']] = $r;

$winners = district_last_winners(1);
$myBadgeCount = 0;
foreach (user_badges($uid) as $ub) if (strpos((string)$ub['code'], 'district_') === 0) $myBadgeCount += max(1, (int)($ub['times_earned'] ?? 1));

require 'includes/header.php';
$medals = [1 => '🥇', 2 => '🥈', 3 => '🥉'];
?>
<style>
    .dw { --ink:#12352b; --mut:#71837c; --line:rgba(18,53,43,.1); --card:rgba(255,255,255,.92); --g1:#064e3b; --g2:#059669; --v:#6d28d9; --gold:#f5b301; }
    html[data-theme="dark"] .dw { --ink:#e8f5ef; --mut:#8fa89e; --line:rgba(255,255,255,.1); --card:rgba(20,28,26,.9); }
    .dw * { box-sizing:border-box; }
    @keyframes dwRise { from { opacity:0; transform:translateY(12px); } to { opacity:1; transform:none; } }
    @keyframes dwGlow { 0%,100% { box-shadow:0 0 0 0 rgba(245,179,1,.45); } 50% { box-shadow:0 0 0 7px rgba(245,179,1,0); } }
    @keyframes dwSweep { 0% { transform:translateX(-160%) skewX(-22deg); } 55%,100% { transform:translateX(640%) skewX(-22deg); } }
    .dw .rv { opacity:0; animation:dwRise .5s cubic-bezier(.2,.7,.2,1) forwards; animation-delay:calc(var(--i,0) * 70ms); }
    .dw-hero { position:relative; overflow:hidden; border-radius:26px; padding:20px 18px 18px; color:#fff;
        background:radial-gradient(90% 100% at 100% 0%,rgba(245,179,1,.28),transparent 55%),linear-gradient(135deg,#064e3b 0%,#059669 52%,#6d28d9 100%); box-shadow:0 22px 40px -22px rgba(5,150,105,.7); }
    .dw-hero::after { content:''; position:absolute; top:-30%; left:0; width:20%; height:160%; background:linear-gradient(90deg,transparent,rgba(255,255,255,.28),transparent); transform:translateX(-160%) skewX(-22deg); animation:dwSweep 4.2s ease-in-out infinite; pointer-events:none; }
    .dw-kick { font-size:10px; font-weight:800; letter-spacing:.16em; text-transform:uppercase; color:rgba(255,255,255,.72); }
    .dw-title { margin-top:5px; font:800 24px/1.15 'Sora',sans-serif; letter-spacing:-.02em; }
    .dw-sub { margin-top:6px; font-size:12px; line-height:1.55; color:rgba(255,255,255,.85); max-width:330px; }
    .dw-stats { display:grid; grid-template-columns:repeat(3,1fr); gap:8px; margin-top:15px; }
    .dw-st { padding:10px 8px; border-radius:15px; background:rgba(255,255,255,.14); border:1px solid rgba(255,255,255,.2); text-align:center; }
    .dw-st b { display:block; font:800 18px 'Sora',sans-serif; }
    .dw-st span { display:block; margin-top:2px; font-size:9.5px; color:rgba(255,255,255,.75); }
    .dw-timer { display:inline-flex; align-items:center; gap:7px; margin-top:13px; padding:6px 12px; border-radius:999px; font-size:11px; font-weight:700; background:rgba(0,0,0,.25); border:1px solid rgba(255,255,255,.22); }
    .dw-panel { margin-top:12px; padding:14px; border-radius:22px; border:1px solid var(--line); background:var(--card); box-shadow:0 12px 28px -24px rgba(18,53,43,.6); }
    .dw-ph { display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:10px; }
    .dw-pt { font:800 14px 'Sora',sans-serif; color:var(--ink); }
    .dw-note { font-size:11px; color:var(--mut); line-height:1.5; }
    .dw-tabs { display:inline-flex; padding:3px; border-radius:12px; background:rgba(18,53,43,.07); }
    html[data-theme="dark"] .dw-tabs { background:rgba(255,255,255,.07); }
    .dw-tab { border:0; background:none; padding:6px 12px; border-radius:9px; font-size:11px; font-weight:800; color:var(--mut); cursor:pointer; }
    .dw-tab.on { background:#fff; color:#047857; box-shadow:0 4px 10px -6px rgba(0,0,0,.4); }
    html[data-theme="dark"] .dw-tab.on { background:#0f766e; color:#fff; }
    .dw-list { display:none; } .dw-list.on { display:block; }
    .dw-row { display:flex; align-items:center; gap:11px; padding:10px 6px; border-top:1px solid var(--line); border-radius:12px; }
    .dw-row:first-child { border-top:0; }
    .dw-row.me { background:rgba(5,150,105,.1); border-color:transparent; }
    .dw-rk { width:32px; height:32px; flex-shrink:0; display:grid; place-items:center; border-radius:11px; font:800 13px 'Sora',sans-serif; color:var(--mut); background:rgba(18,53,43,.06); }
    html[data-theme="dark"] .dw-rk { background:rgba(255,255,255,.07); }
    .dw-row.p1 .dw-rk { background:linear-gradient(135deg,#fde68a,#f5b301); color:#5a3d00; font-size:16px; animation:dwGlow 2.2s infinite; }
    .dw-row.p2 .dw-rk { background:linear-gradient(135deg,#f1f5f9,#aeb8c4); color:#3b4652; font-size:16px; }
    .dw-row.p3 .dw-rk { background:linear-gradient(135deg,#fcd5b0,#cd7f32); color:#4a2a08; font-size:16px; }
    .dw-nm { flex:1; min-width:0; }
    .dw-nm b { display:block; font-size:14px; font-weight:700; color:var(--ink); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .dw-nm small { display:block; margin-top:1px; font-size:10.5px; color:var(--mut); }
    .dw-sc { text-align:right; font:800 14px 'Sora',sans-serif; color:#047857; }
    html[data-theme="dark"] .dw-sc { color:#34e3a4; }
    .dw-sc small { display:block; font:600 9.5px 'Plus Jakarta Sans',sans-serif; color:var(--mut); }
    .dw-empty { padding:18px 6px; text-align:center; font-size:12px; color:var(--mut); line-height:1.6; }
    .dw-grid { display:grid; grid-template-columns:repeat(8,1fr); gap:5px; }
    .dw-cell { aspect-ratio:1; border-radius:8px; display:grid; place-items:center; font-size:8.5px; font-weight:800; letter-spacing:.02em; color:rgba(0,0,0,.55); cursor:pointer; border:1px solid transparent; background:rgba(18,53,43,.08); transition:transform .15s; }
    html[data-theme="dark"] .dw-cell { background:rgba(255,255,255,.08); color:rgba(255,255,255,.6); }
    .dw-cell:active { transform:scale(.9); }
    .dw-cell.mine { border-color:#f5b301; box-shadow:0 0 0 2px rgba(245,179,1,.35); }
    .dw-cell.hot { color:#fff; }
    .dw-tip { margin-top:10px; min-height:34px; padding:8px 11px; border-radius:12px; font-size:11.5px; color:var(--ink); background:rgba(18,53,43,.05); }
    html[data-theme="dark"] .dw-tip { background:rgba(255,255,255,.06); }
    .dw-pick { display:flex; gap:8px; }
    .dw select { flex:1; min-width:0; padding:11px 12px; border-radius:13px; border:1px solid var(--line); background:var(--card); color:var(--ink); font-size:13px; font-weight:600; }
    .dw-btn { flex-shrink:0; border:0; border-radius:13px; padding:11px 16px; font-size:13px; font-weight:800; color:#fff; cursor:pointer; background:linear-gradient(135deg,#059669,#6d28d9); box-shadow:0 12px 20px -12px rgba(109,40,217,.8); }
    .dw-btn:disabled { opacity:.5; }
    .dw-win { display:flex; align-items:center; gap:10px; padding:9px 4px; border-top:1px solid var(--line); }
    .dw-win:first-of-type { border-top:0; }
    .dw-win .m { font-size:20px; } .dw-win b { color:var(--ink); font-size:13.5px; } .dw-win small { display:block; color:var(--mut); font-size:10.5px; }
    .dw-rules { margin:0; padding-left:16px; font-size:11.5px; line-height:1.75; color:var(--mut); }
    .dw-rules b { color:var(--ink); }
    @media (prefers-reduced-motion:reduce) { .dw .rv { animation-duration:.5s !important; } .dw-hero::after { animation-duration:4.2s !important; animation-iteration-count:infinite !important; } .dw-row.p1 .dw-rk { animation-duration:2.2s !important; animation-iteration-count:infinite !important; } }
</style>

<section class="dw">
<?php if ($myDistrict === ''): ?>
    <div class="dw-hero rv" style="--i:0">
        <p class="dw-kick">Weekly competition</p>
        <h2 class="dw-title">District War ⚔️</h2>
        <p class="dw-sub">Pick your district and top up for it. Every week the top 3 districts earn a podium badge — and a small district can win too.</p>
    </div>
    <div class="dw-panel rv" style="--i:1">
        <div class="dw-ph"><span class="dw-pt">Choose your district</span></div>
        <form method="POST" class="dw-pick">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <select name="district" required>
                <option value="">Select district…</option>
                <?php foreach (district_catalog() as $div => $list): ?>
                <optgroup label="<?= e($div) ?>">
                    <?php foreach ($list as $d): ?><option value="<?= e($d) ?>"><?= e($d) ?></option><?php endforeach; ?>
                </optgroup>
                <?php endforeach; ?>
            </select>
            <button class="dw-btn" type="submit">Join</button>
        </form>
        <p class="dw-note" style="margin-top:9px">You can change your district once every <?= (int)DISTRICT_CHANGE_DAYS ?> days. Only the district name is saved — never your real location.</p>
    </div>
<?php else: ?>
    <div class="dw-hero rv" style="--i:0">
        <p class="dw-kick">Your district · <?= e(district_division($myDistrict)) ?></p>
        <h2 class="dw-title"><?= e($myDistrict) ?> <span style="font-size:18px">⚔️</span></h2>
        <p class="dw-sub"><?= $myFairRank && $myFairRank <= 3 ? 'You are on the podium this week — keep it up! 🔥' : 'Every completed top-up you make adds to your district’s score.' ?></p>
        <div class="dw-stats">
            <div class="dw-st"><b><?= $myFairRank ? '#' . $myFairRank : '—' ?></b><span>Fair rank</span></div>
            <div class="dw-st"><b><?= $myTotalRank ? '#' . $myTotalRank : '—' ?></b><span>Total rank</span></div>
            <div class="dw-st"><b><?= (int)$myBadgeCount ?></b><span>District badges</span></div>
        </div>
        <span class="dw-timer"><i class="fas fa-hourglass-half"></i> Week ends in <span id="dw-left" data-left="<?= (int)$secsLeft ?>">…</span></span>
    </div>

    <div class="dw-panel rv" style="--i:1">
        <div class="dw-ph"><span class="dw-pt">Leaderboard</span>
            <div class="dw-tabs"><button type="button" class="dw-tab <?= $badgeBoard === 'fair' ? 'on' : '' ?>" data-t="fair">Fair</button><button type="button" class="dw-tab <?= $badgeBoard === 'total' ? 'on' : '' ?>" data-t="total">Total</button></div>
        </div>
        <?php foreach (['fair' => 'Spend per member — small districts can win', 'total' => 'All spend of the district'] as $key => $desc): $list = array_slice($boards[$key], 0, 10); ?>
        <div class="dw-list <?= $badgeBoard === $key ? 'on' : '' ?>" id="dw-<?= $key ?>">
            <p class="dw-note" style="margin:0 0 6px"><?= e($desc) ?><?= $badgeBoard === $key ? ' · <b>this board decides the badges</b>' : '' ?></p>
            <?php if (!$list): ?>
            <div class="dw-empty"><?= $key === 'fair' ? 'No district qualifies yet — a district needs at least ' . (int)DISTRICT_MIN_MEMBERS . ' members and ' . (int)DISTRICT_MIN_BUYERS . ' buyers this week.' : 'No completed top-ups yet this week. Be the first!' ?></div>
            <?php endif; ?>
            <?php foreach ($list as $r): $rk = (int)$r['rank']; ?>
            <div class="dw-row <?= $rk <= 3 ? 'p' . $rk : '' ?> <?= $r['district'] === $myDistrict ? 'me' : '' ?>">
                <span class="dw-rk"><?= $rk <= 3 ? $medals[$rk] : $rk ?></span>
                <span class="dw-nm"><b><?= e($r['district']) ?><?= $r['district'] === $myDistrict ? ' · You' : '' ?></b><small><?= (int)$r['members'] ?> members · <?= (int)$r['buyers'] ?> buyers</small></span>
                <span class="dw-sc"><?= money($key === 'fair' ? $r['per_member'] : $r['spent']) ?><small><?= $key === 'fair' ? 'per member' : 'total' ?></small></span>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="dw-panel rv" style="--i:2">
        <div class="dw-ph"><span class="dw-pt">Bangladesh heat grid</span><span class="dw-note">tap a tile</span></div>
        <div class="dw-grid" id="dw-grid">
            <?php foreach (district_catalog() as $div => $list): foreach ($list as $d):
                $row = $scoreByDistrict[$d] ?? null;
                $val = $row ? ($badgeBoard === 'fair' ? $row['per_member'] : $row['spent']) : 0;
                $max = $badgeBoard === 'fair' ? $maxFair : $maxTotal;
                $int = ($max > 0 && $val > 0) ? max(.18, min(1, $val / $max)) : 0;
                $bg = $int > 0 ? 'background:rgba(5,150,105,' . number_format(.25 + $int * .75, 2, '.', '') . ')' : '';
                $line = $d . ' · ' . ($row ? money($val) . ($badgeBoard === 'fair' ? ' per member' : ' total') . ' · ' . (int)$row['members'] . ' members' : (int)($members[$d] ?? 0) . ' members');
            ?>
            <div class="dw-cell <?= $int > .45 ? 'hot' : '' ?> <?= $d === $myDistrict ? 'mine' : '' ?>" style="<?= $bg ?>" data-tip="<?= e($line) ?>"><?= e(mb_strtoupper(mb_substr($d, 0, 3))) ?></div>
            <?php endforeach; endforeach; ?>
        </div>
        <div class="dw-tip" id="dw-tip">Brighter tile = stronger district this week.</div>
    </div>

    <?php if ($winners): ?>
    <div class="dw-panel rv" style="--i:3">
        <div class="dw-ph"><span class="dw-pt">Last podium</span><span class="dw-note">week of <?= e(date('d M', strtotime($winners[0]['week_key']))) ?></span></div>
        <?php foreach ($winners as $w): $rk = (int)$w['rank_no']; ?>
        <div class="dw-win"><span class="m"><?= $medals[$rk] ?? '' ?></span><div><b><?= e($w['district']) ?></b><small><?= (int)$w['awarded_users'] ?> members earned the badge</small></div></div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="dw-panel rv" style="--i:4">
        <div class="dw-ph"><span class="dw-pt">How it works</span></div>
        <ul class="dw-rules">
            <li>Each week (Mon–Sun) every <b>completed top-up</b> adds to your district.</li>
            <li>The <b>Fair</b> board ranks spend per member, so small districts can beat big ones. A district needs <?= (int)DISTRICT_MIN_MEMBERS ?>+ members and <?= (int)DISTRICT_MIN_BUYERS ?>+ buyers to rank.</li>
            <li>The <b>top 3</b> districts earn a podium <b>badge only</b> (no bonus). Members who topped up that week get it.</li>
            <li>Only orders completed <b>after</b> you join a district count, so hopping districts gives no advantage.</li>
        </ul>
    </div>

    <div class="dw-panel rv" style="--i:5">
        <div class="dw-ph"><span class="dw-pt">Change district</span></div>
        <?php if ($waitDays > 0): ?>
            <p class="dw-note">You can change your district again in <b><?= (int)$waitDays ?></b> day(s).</p>
        <?php else: ?>
        <form method="POST" class="dw-pick">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <select name="district" required>
                <?php foreach (district_catalog() as $div => $list): ?>
                <optgroup label="<?= e($div) ?>"><?php foreach ($list as $d): ?><option value="<?= e($d) ?>" <?= $d === $myDistrict ? 'selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?></optgroup>
                <?php endforeach; ?>
            </select>
            <button class="dw-btn" type="submit" onclick="return confirm('Change district? You can change again only after <?= (int)DISTRICT_CHANGE_DAYS ?> days.');">Save</button>
        </form>
        <?php endif; ?>
    </div>
<?php endif; ?>
</section>

<script>
(function(){
    document.querySelectorAll('.dw-tab').forEach(function(t){
        t.addEventListener('click', function(){
            document.querySelectorAll('.dw-tab').forEach(function(x){ x.classList.toggle('on', x === t); });
            document.querySelectorAll('.dw-list').forEach(function(l){ l.classList.toggle('on', l.id === 'dw-' + t.dataset.t); });
        });
    });
    var tip = document.getElementById('dw-tip');
    document.querySelectorAll('.dw-cell').forEach(function(c){ c.addEventListener('click', function(){ if (tip) tip.textContent = c.dataset.tip; }); });
    var left = document.getElementById('dw-left');
    if (left) {
        var s = parseInt(left.dataset.left, 10) || 0;
        (function tick(){
            var d = Math.floor(s / 86400), h = Math.floor(s % 86400 / 3600), m = Math.floor(s % 3600 / 60);
            left.textContent = d + 'd ' + h + 'h ' + m + 'm';
            if (s > 0) { s -= 30; setTimeout(tick, 30000); }
        })();
    }
})();
</script>

<?php require 'includes/footer.php'; ?>
