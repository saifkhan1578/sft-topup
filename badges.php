<?php
require 'config.php';
require_login();

$user = get_user();
try { district_close_finished_weeks(); } catch (Throwable $e) {}
check_and_award_badges((int)$user['id']); // catch up in case something changed since last check
$badges = all_badges_with_status((int)$user['id']);
$earned_count = count(array_filter($badges, fn($b) => $b['earned']));

require 'includes/header.php';

$achievements = array_values(array_filter($badges, fn($b) => empty($b['special'])));
$district_badges = array_values(array_filter($badges, fn($b) => !empty($b['special'])));
$tiers = ['district_gold' => 'gold', 'district_silver' => 'silver', 'district_bronze' => 'bronze'];
?>
<style>
    .bd { --ink:#1b1d27; --mut:#94a3b8; --card:#fff; --line:rgba(20,20,30,.08); }
    html[data-theme="dark"] .bd { --ink:#eef2f5; --mut:#8a98a6; --card:rgba(22,28,30,.92); --line:rgba(255,255,255,.1); }
    @keyframes bdRise { from { opacity:0; transform:translateY(10px); } to { opacity:1; transform:none; } }
    @keyframes bdShine { 0% { transform:translateX(-150%) skewX(-20deg); } 60%,100% { transform:translateX(450%) skewX(-20deg); } }
    @keyframes bdFill { from { width:0; } }
    .bd-sec { margin:16px 2px 9px; font-size:10.5px; font-weight:800; letter-spacing:.14em; text-transform:uppercase; color:var(--mut); }
    .bd-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:11px; }
    .badge-card { background:var(--card); border:1px solid var(--line); border-radius:18px; padding:16px 10px 13px; text-align:center; position:relative; overflow:hidden; opacity:0; animation:bdRise .45s ease forwards; animation-delay:calc(var(--i,0) * 45ms); }
    .badge-card.locked .badge-icon { background:#cbd5e1; box-shadow:none; }
    .badge-card.locked .badge-name, .badge-card.locked .badge-desc { opacity:.75; }
    .badge-card.locked .badge-icon { filter:grayscale(1); opacity:.7; }
    .badge-icon { width:54px; height:54px; border-radius:50%; margin:0 auto 9px; display:flex; align-items:center; justify-content:center; background:linear-gradient(135deg,#10b981,#7c3aed); color:#fff; font-size:21px; box-shadow:0 8px 18px -8px rgba(124,58,237,.55); position:relative; overflow:hidden; }
    .badge-card:not(.locked) .badge-icon::after { content:''; position:absolute; top:-20%; left:0; width:35%; height:140%; background:linear-gradient(90deg,transparent,rgba(255,255,255,.55),transparent); transform:translateX(-150%) skewX(-20deg); animation:bdShine 3.4s ease-in-out infinite; }
    .badge-name { font-size:12.5px; font-weight:800; color:var(--ink); line-height:1.3; }
    .badge-desc { font-size:10px; color:var(--mut); margin-top:3px; line-height:1.4; }
    .badge-check { position:absolute; top:8px; right:8px; color:#10b981; font-size:14px; }
    .bd-bar { height:6px; border-radius:99px; margin:10px 6px 0; background:rgba(148,163,184,.25); overflow:hidden; }
    .bd-bar i { display:block; height:100%; border-radius:inherit; background:linear-gradient(90deg,#10b981,#7c3aed); animation:bdFill .9s ease-out both; }
    .bd-pg { margin-top:5px; font-size:9.5px; font-weight:700; color:var(--mut); }
    .bd-date { margin-top:7px; font-size:9.5px; font-weight:800; color:#10b981; }
    .bd-times { position:absolute; top:8px; left:8px; padding:1px 7px; border-radius:99px; font-size:10px; font-weight:800; color:#fff; background:linear-gradient(135deg,#f59e0b,#dc2626); }
    .badge-card.gold:not(.locked) .badge-icon { background:linear-gradient(135deg,#fde68a,#f5b301 55%,#b37a00); color:#5a3d00; box-shadow:0 8px 20px -6px rgba(245,179,1,.8); }
    .badge-card.silver:not(.locked) .badge-icon { background:linear-gradient(135deg,#f8fafc,#aeb8c4 55%,#738090); color:#2f3a46; box-shadow:0 8px 20px -6px rgba(115,128,144,.7); }
    .badge-card.bronze:not(.locked) .badge-icon { background:linear-gradient(135deg,#fcd5b0,#cd7f32 55%,#8a4f14); color:#3f2308; box-shadow:0 8px 20px -6px rgba(205,127,50,.7); }
    .bd-link { display:block; margin-top:12px; padding:12px; text-align:center; border-radius:15px; font-size:12.5px; font-weight:800; color:#fff; text-decoration:none; background:linear-gradient(135deg,#059669,#6d28d9); box-shadow:0 12px 22px -14px rgba(109,40,217,.9); }
    @media (prefers-reduced-motion:reduce) { .badge-card { animation-duration:.45s !important; } .badge-card:not(.locked) .badge-icon::after { animation-duration:3.4s !important; animation-iteration-count:infinite !important; } .bd-bar i { animation-duration:.9s !important; } }
</style>

<section class="bd">
    <div class="section-heading">
        <div><span class="eyebrow"><?= $earned_count ?> / <?= count($badges) ?> Earned</span><h3>My Badges</h3></div>
        <span class="heading-icon"><i class="fas fa-medal"></i></span>
    </div>

    <p class="bd-sec">Achievements</p>
    <div class="bd-grid">
        <?php foreach ($achievements as $n => $b): ?>
        <div class="badge-card <?= $b['earned'] ? '' : 'locked' ?>" style="--i:<?= (int)$n ?>">
            <?php if ($b['earned']): ?><i class="fas fa-circle-check badge-check"></i><?php endif; ?>
            <div class="badge-icon"><i class="fas <?= e($b['icon']) ?>"></i></div>
            <p class="badge-name"><?= e($b['name']) ?></p>
            <p class="badge-desc"><?= e($b['description']) ?></p>
            <?php if ($b['earned']): ?>
                <p class="bd-date"><?= date('d M Y', strtotime($b['earned_at'])) ?></p>
            <?php else:
                $isMoney = $b['criteria_type'] === 'spent_amount';
                $haveTxt = $isMoney ? '৳' . number_format($b['have']) : number_format($b['have']);
                $tgtTxt  = $isMoney ? '৳' . number_format($b['target']) : number_format($b['target']); ?>
                <div class="bd-bar"><i style="width:<?= (int)$b['pct'] ?>%"></i></div>
                <p class="bd-pg"><?= e($haveTxt) ?> / <?= e($tgtTxt) ?></p>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>

    <?php if ($district_badges): ?>
    <p class="bd-sec">District War awards</p>
    <div class="bd-grid">
        <?php foreach ($district_badges as $n => $b): $tier = $tiers[$b['code']] ?? ''; ?>
        <div class="badge-card <?= $tier ?> <?= $b['earned'] ? '' : 'locked' ?>" style="--i:<?= (int)$n ?>">
            <?php if ($b['earned'] && $b['times'] > 1): ?><span class="bd-times">×<?= (int)$b['times'] ?></span><?php endif; ?>
            <?php if ($b['earned']): ?><i class="fas fa-circle-check badge-check"></i><?php endif; ?>
            <div class="badge-icon"><i class="fas <?= e($b['icon']) ?>"></i></div>
            <p class="badge-name"><?= e($b['name']) ?></p>
            <p class="badge-desc"><?= e($b['description']) ?></p>
            <?php if ($b['earned']): ?><p class="bd-date"><?= date('d M Y', strtotime($b['earned_at'])) ?></p>
            <?php else: ?><p class="bd-pg">Help your district reach the podium</p><?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <a href="districts.php" class="bd-link"><i class="fas fa-trophy"></i>&nbsp; Go to District War</a>
    <?php endif; ?>
</section>

<?php require 'includes/footer.php'; ?>
