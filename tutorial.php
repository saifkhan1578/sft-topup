<?php
require 'config.php';
$video_tutorials = db()->query("SELECT * FROM tutorials WHERE status=1 ORDER BY sort_order ASC, id DESC")->fetchAll();

// Group by platform so we can show counts + filter chips.
$plat_counts = ['youtube' => 0, 'facebook' => 0, 'tiktok' => 0, 'other' => 0];
foreach ($video_tutorials as $k => $vt) {
    $p = tutorial_video_platform((string)$vt['video_url']);
    if ($p === 'file') $p = 'other';
    $video_tutorials[$k]['_platform'] = $p;
    $plat_counts[$p]++;
}
$channel_links = [
    'youtube'  => trim(get_setting('youtube_link', '')),
    'facebook' => trim(get_setting('facebook_link', '')),
    'tiktok'   => trim(get_setting('tiktok_link', '')),
];
require 'includes/header.php';
?>
<style>
    .tutorial-video-frame { position: relative; width: 100%; padding-top: 56.25%; border-radius: 14px; overflow: hidden; background: #0f172a; }
    .tutorial-video-frame iframe, .tutorial-video-frame video { position: absolute; inset: 0; width: 100%; height: 100%; border: 0; }
    .tutorial-video-tall { width: 100%; max-width: 325px; margin: 0 auto; height: 620px; border-radius: 14px; overflow: hidden; background: #0f172a; }
    .tutorial-video-tall iframe { width: 100%; height: 100%; border: 0; }
    .tutorial-video-fallback {
        display: flex; align-items: center; gap: 8px; justify-content: center;
        padding: 16px; border-radius: 12px; background: var(--pc, #0f172a); color: #fff;
        font-weight: 700; font-size: 13px; text-decoration: none;
    }
    .tutorial-video-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 18px; padding: 12px; margin-bottom: 14px;
        box-shadow: 0 10px 24px -18px rgba(15,23,42,.35); }
    .tutorial-video-card .tv-title { font-weight: 700; font-size: 13.5px; color: #1e293b; margin: 10px 0 2px; }
    .tutorial-video-card .tv-desc { font-size: 12px; color: #64748b; }

    /* Animated intro */
    .tut-hero { position: relative; overflow: hidden; border-radius: 22px; padding: 22px 18px; color: #fff;
        background: linear-gradient(120deg,#0f766e,#4c1d95,#be185d,#0f766e); background-size: 300% 300%; animation: tutGrad 12s ease infinite; }
    @keyframes tutGrad { 0% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } 100% { background-position: 0% 50%; } }
    .tut-hero .play { width: 46px; height: 46px; border-radius: 15px; background: rgba(255,255,255,.18); border: 1px solid rgba(255,255,255,.25);
        display:flex; align-items:center; justify-content:center; font-size: 18px; animation: tutPulse 2.4s ease-in-out infinite; }
    @keyframes tutPulse { 0%,100% { transform: scale(1); box-shadow: 0 0 0 0 rgba(255,255,255,.35); } 50% { transform: scale(1.06); box-shadow: 0 0 0 10px rgba(255,255,255,0); } }

    /* Platform tiles */
    .plat-tiles { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin: 14px 0; }
    .plat-tile { position: relative; display:flex; flex-direction:column; align-items:center; gap: 6px; padding: 14px 6px 12px; border-radius: 18px;
        background:#fff; border:1px solid #e2e8f0; text-decoration:none; color:#334155; font-size: 11px; font-weight: 700;
        transition: transform .18s ease, box-shadow .18s ease; animation: tutUp .5s ease both; }
    .plat-tile:active { transform: scale(.95); }
    .plat-tile:hover { transform: translateY(-3px); box-shadow: 0 14px 24px -16px var(--pc); }
    .plat-tile .logo { width: 44px; height: 44px; border-radius: 14px; display:flex; align-items:center; justify-content:center; color:#fff; font-size: 21px; background: var(--pc); }
    .plat-tile small { font-size: 10px; font-weight: 600; color:#94a3b8; }
    .plat-tile:nth-child(2) { animation-delay: .08s; } .plat-tile:nth-child(3) { animation-delay: .16s; }

    /* Filter chips */
    .tut-chips { display:flex; gap:8px; overflow-x:auto; padding: 2px 2px 10px; scrollbar-width: none; }
    .tut-chips::-webkit-scrollbar { display:none; }
    .tut-chip { flex-shrink:0; display:inline-flex; align-items:center; gap:6px; padding: 8px 14px; border-radius: 999px; font-size: 12px; font-weight: 700;
        background:#fff; border:1px solid #e2e8f0; color:#475569; transition: all .18s ease; }
    .tut-chip.active { background:#0f172a; color:#fff; border-color:#0f172a; transform: translateY(-1px); }
    .plat-badge { display:inline-flex; align-items:center; gap:5px; font-size:10px; font-weight:800; padding:3px 9px; border-radius:999px; color:#fff; background: var(--pc); }

    .tut-anim { animation: tutUp .5s ease both; }
    .tut-anim.hide { display:none; }
    @keyframes tutUp { from { opacity:0; transform: translateY(14px); } to { opacity:1; transform:none; } }
    @media (prefers-reduced-motion: reduce) { .tut-hero, .tut-hero .play, .plat-tile, .tut-anim { animation: none !important; } }
</style>

<section class="animate-fade-in">
    <div class="tut-hero mb-1">
        <div class="flex items-center gap-3 relative">
            <div class="play"><i class="fas fa-play"></i></div>
            <div>
                <h2 class="font-display font-bold text-xl leading-tight">Watch &amp; Learn</h2>
                <p class="text-xs" style="color:rgba(255,255,255,.85);">Video guides on YouTube, Facebook &amp; TikTok</p>
            </div>
        </div>
    </div>

    <?php
    $tiles = [
        'youtube'  => ['YouTube',  'fab fa-youtube',  '#ff0033'],
        'facebook' => ['Facebook', 'fab fa-facebook-f', '#1877f2'],
        'tiktok'   => ['TikTok',   'fab fa-tiktok',   '#111827'],
    ];
    ?>
    <div class="plat-tiles">
        <?php foreach ($tiles as $key => [$label, $icon, $color]):
            $link = $channel_links[$key];
            $has_link = preg_match('#^https?://#i', $link) === 1;
        ?>
        <<?= $has_link ? 'a href="' . e($link) . '" target="_blank" rel="noopener"' : 'div' ?> class="plat-tile" style="--pc:<?= e($color) ?>;">
            <span class="logo"><i class="<?= e($icon) ?>"></i></span>
            <?= e($label) ?>
            <small><?= (int)$plat_counts[$key] ?> video<?= $plat_counts[$key] === 1 ? '' : 's' ?></small>
        </<?= $has_link ? 'a' : 'div' ?>>
        <?php endforeach; ?>
    </div>

    <?php if (!empty($video_tutorials)): ?>
    <div class="glass rounded-2xl overflow-hidden mb-4">
        <div class="p-4 pb-1">
            <div class="tut-chips" id="tut-chips">
                <button type="button" class="tut-chip active" data-filter="all"><i class="fas fa-layer-group"></i> All <span style="opacity:.6;"><?= count($video_tutorials) ?></span></button>
                <?php foreach ($tiles as $key => [$label, $icon, $color]): if ($plat_counts[$key] < 1) continue; ?>
                <button type="button" class="tut-chip" data-filter="<?= e($key) ?>"><i class="<?= e($icon) ?>" style="color:<?= e($color) ?>"></i> <?= e($label) ?> <span style="opacity:.6;"><?= (int)$plat_counts[$key] ?></span></button>
                <?php endforeach; ?>
                <?php if ($plat_counts['other'] > 0): ?>
                <button type="button" class="tut-chip" data-filter="other"><i class="fas fa-film" style="color:#059669"></i> Other <span style="opacity:.6;"><?= (int)$plat_counts['other'] ?></span></button>
                <?php endif; ?>
            </div>
        </div>
        <div class="p-4 pt-2" id="tut-list">
            <?php foreach ($video_tutorials as $i => $vt):
                $pm = tutorial_platform_meta($vt['_platform']);
            ?>
            <div class="tutorial-video-card tut-anim" data-platform="<?= e($vt['_platform']) ?>" style="animation-delay: <?= min($i, 8) * 70 ?>ms">
                <div class="flex items-center justify-between mb-2">
                    <span class="plat-badge" style="--pc:<?= e($pm['color']) ?>;"><i class="<?= e($pm['icon']) ?>"></i> <?= e($pm['label']) ?></span>
                    <a href="<?= e($vt['video_url']) ?>" target="_blank" rel="noopener" class="text-[11px] font-bold text-slate-400 no-underline"><i class="fas fa-arrow-up-right-from-square mr-1"></i>Open</a>
                </div>
                <?= render_tutorial_video_embed($vt['video_url']) ?>
                <p class="tv-title"><?= e($vt['title']) ?></p>
                <?php if (!empty($vt['description'])): ?><p class="tv-desc"><?= e($vt['description']) ?></p><?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <script>
    (function(){
        var chips = document.querySelectorAll('#tut-chips .tut-chip');
        var cards = document.querySelectorAll('#tut-list .tutorial-video-card');
        chips.forEach(function(chip){
            chip.addEventListener('click', function(){
                chips.forEach(function(c){ c.classList.toggle('active', c === chip); });
                var f = chip.getAttribute('data-filter');
                var n = 0;
                cards.forEach(function(card){
                    var show = f === 'all' || card.getAttribute('data-platform') === f;
                    card.classList.toggle('hide', !show);
                    if (show) { card.style.animation = 'none'; void card.offsetWidth; card.style.animation = ''; card.style.animationDelay = (Math.min(n, 6) * 60) + 'ms'; n++; }
                });
            });
        });
    })();
    </script>
    <?php else: ?>
    <div class="glass rounded-2xl p-6 text-center text-slate-400 text-sm mb-4"><i class="fas fa-circle-play text-2xl mb-2 block"></i>Video guides are coming soon.</div>
    <?php endif; ?>

    <div class="glass rounded-2xl overflow-hidden">
        <div class="p-6 border-b border-slate-200">
            <h2 class="font-display font-bold text-xl text-slate-800 mb-1">Video Tutorials</h2>
            <p class="text-sm text-slate-500">How to use our service</p>
        </div>
        <div class="p-4 space-y-6">
            <!-- Tutorial 1: How to Order -->
            <div>
                <h3 class="font-display font-bold text-slate-700 text-sm mb-2"><i class="fas fa-circle-play text-rose-400 mr-1"></i> How to Place an Order</h3>
                <div class="bg-slate-50 rounded-xl p-4 space-y-3 border border-slate-100">
                    <div class="flex items-start gap-3">
                        <span class="grad-brand text-[#ffffff] w-6 h-6 flex items-center justify-center rounded-full text-xs font-bold flex-shrink-0">1</span>
                        <p class="text-sm text-slate-500">Select your game from the home page</p>
                    </div>
                    <div class="flex items-start gap-3">
                        <span class="grad-brand text-[#ffffff] w-6 h-6 flex items-center justify-center rounded-full text-xs font-bold flex-shrink-0">2</span>
                        <p class="text-sm text-slate-500">Choose a package</p>
                    </div>
                    <div class="flex items-start gap-3">
                        <span class="grad-brand text-[#ffffff] w-6 h-6 flex items-center justify-center rounded-full text-xs font-bold flex-shrink-0">3</span>
                        <p class="text-sm text-slate-500">Enter your Player ID</p>
                    </div>
                    <div class="flex items-start gap-3">
                        <span class="grad-brand text-[#ffffff] w-6 h-6 flex items-center justify-center rounded-full text-xs font-bold flex-shrink-0">4</span>
                        <p class="text-sm text-slate-500">Select Wallet Pay or Instant Pay</p>
                    </div>
                    <div class="flex items-start gap-3">
                        <span class="grad-brand text-[#ffffff] w-6 h-6 flex items-center justify-center rounded-full text-xs font-bold flex-shrink-0">5</span>
                        <p class="text-sm text-slate-500">Click the Buy Now button</p>
                    </div>
                </div>
            </div>

            <!-- Tutorial 2: How to Add Money -->
            <div>
                <h3 class="font-display font-bold text-slate-700 text-sm mb-2"><i class="fas fa-wallet text-amber-400 mr-1"></i> How to Add Money</h3>
                <div class="bg-slate-50 rounded-xl p-4 space-y-3 border border-slate-100">
                    <div class="flex items-start gap-3">
                        <span class="bg-amber-500 text-slate-800 w-6 h-6 flex items-center justify-center rounded-full text-xs font-bold flex-shrink-0">1</span>
                        <p class="text-sm text-slate-500">Tap "Add Money" from the bottom menu</p>
                    </div>
                    <div class="flex items-start gap-3">
                        <span class="bg-amber-500 text-slate-800 w-6 h-6 flex items-center justify-center rounded-full text-xs font-bold flex-shrink-0">2</span>
                        <p class="text-sm text-slate-500">Enter the amount you want to add (minimum ৳<?= e(rtrim(rtrim(number_format((float)get_setting('min_deposit', '10'), 2, '.', ''), '0'), '.')) ?>)</p>
                    </div>
                    <div class="flex items-start gap-3">
                        <span class="bg-amber-500 text-slate-800 w-6 h-6 flex items-center justify-center rounded-full text-xs font-bold flex-shrink-0">3</span>
                        <p class="text-sm text-slate-500">Click Proceed to Payment</p>
                    </div>
                    <div class="flex items-start gap-3">
                        <span class="bg-amber-500 text-slate-800 w-6 h-6 flex items-center justify-center rounded-full text-xs font-bold flex-shrink-0">4</span>
                        <p class="text-sm text-slate-500">Complete the payment — your balance updates automatically</p>
                    </div>
                </div>
            </div>

            <!-- Important Notes -->
            <div class="bg-amber-50 border border-amber-100 rounded-xl p-4">
                <h3 class="font-display font-bold text-amber-600 text-sm mb-2"><i class="fas fa-triangle-exclamation mr-1"></i> Important</h3>
                <ul class="text-xs text-amber-700 space-y-1.5">
                    <li>• Enter the correct Player ID — diamonds sent to a wrong ID cannot be refunded</li>
                    <li>• Delivery happens within 1–30 minutes after ordering</li>
                    <li>• Contact us on WhatsApp if you run into any issue</li>
                </ul>
            </div>
        </div>
    </div>
</section>

<?php require 'includes/footer.php'; ?>
