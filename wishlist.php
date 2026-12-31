<?php
require 'config.php';
require_login();

$user = get_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $product_id = (int)($_POST['product_id'] ?? 0);
    if ($product_id) wishlist_remove((int)$user['id'], $product_id);
    redirect('wishlist.php');
}

$items = wishlist_list((int)$user['id']);
$wl_total = 0.0; $wl_drops = 0; $wl_saved = 0.0;
foreach ($items as $it) {
    $wl_total += (float)$it['price'];
    if ((float)$it['price'] < (float)$it['notified_price']) { $wl_drops++; $wl_saved += (float)$it['notified_price'] - (float)$it['price']; }
}
require 'includes/header.php';
?>
<link rel="stylesheet" href="assets/sft-premium.css?v=9">
<section class="animate-fade-in wl-page">
    <div class="pm-hero wl-hero mb-4">
        <span class="pm-sheen" aria-hidden="true"></span>
        <div class="wl-hero-top">
            <div class="wl-hero-copy">
                <span class="wl-kicker"><i class="fas fa-bookmark"></i> YOUR SAVED PICKS</span>
                <h1 class="pm-big">My Wishlist</h1>
                <p class="pm-sub">পছন্দের প্যাকেজগুলো এক জায়গায় রাখো—দাম কমলেই আমরা জানাব।</p>
            </div>
            <span class="wl-hero-icon" aria-hidden="true"><i class="fas fa-heart"></i></span>
        </div>
        <div class="pm-stats wl-stats">
            <div class="pm-stat"><span class="wl-stat-icon"><i class="fas fa-box-open"></i></span><b><?= count($items) ?></b><span>সেভ করা</span></div>
            <div class="pm-stat"><span class="wl-stat-icon"><i class="fas fa-wallet"></i></span><b class="js-currency-money" data-bdt="<?= e((string)$wl_total) ?>"></b><span>বর্তমান মোট দাম</span></div>
            <div class="pm-stat"><span class="wl-stat-icon"><i class="fas fa-arrow-trend-down"></i></span><b><?= (int)$wl_drops ?></b><span>দাম কমেছে</span></div>
        </div>
        <div class="wl-hero-foot"><i class="fas fa-bell"></i><span>প্রাইস ড্রপ হলে তোমার অ্যাকাউন্টে নোটিফিকেশন যাবে</span></div>
    </div>

    <?php if (empty($items)): ?>
    <div class="pm-empty wl-empty">
        <div class="wl-empty-art" aria-hidden="true"><span><i class="far fa-heart"></i></span><i class="fas fa-sparkles"></i></div>
        <span class="wl-empty-kicker">এখান থেকেই শুরু</span>
        <h2>তোমার উইশলিস্ট এখনো খালি</h2>
        <p>গেমের প্যাকেজে থাকা হার্ট আইকনে ট্যাপ করলে পছন্দের জিনিসগুলো এখানে সেভ হবে। দাম কমলে তুমি আগে জানতে পারবে।</p>
        <a href="index.php" class="pm-btn wl-empty-btn"><i class="fas fa-gamepad"></i> প্যাকেজ ঘুরে দেখো <i class="fas fa-arrow-right"></i></a>
    </div>
    <?php else: ?>
    <div class="wl-section-head">
        <div><span class="wl-section-kicker">তোমার কালেকশন</span><h2>সেভ করা প্যাকেজ</h2></div>
        <span class="wl-count"><?= count($items) ?> <small>প্যাকেজ</small></span>
    </div>
    <?php if ($wl_drops > 0): ?>
    <div class="wl-savings" role="status">
        <span class="wl-savings-icon"><i class="fas fa-arrow-down"></i></span>
        <span class="wl-savings-copy"><b>দারুণ খবর—<?= (int)$wl_drops ?>টি প্যাকেজে দাম কমেছে</b><small>এখন কিনলে মোট সাশ্রয় <strong class="js-currency-money" data-bdt="<?= e((string)$wl_saved) ?>"></strong></small></span>
        <i class="fas fa-sparkles wl-savings-sparkle" aria-hidden="true"></i>
    </div>
    <?php endif; ?>
    <div class="wl-list">
    <?php foreach ($items as $i => $item): ?>
    <?php
        $price_dropped = (float)$item['price'] < (float)$item['notified_price'];
        $img = img_src($item['image'] ?? null, $item['provider_image'] ?? null, $item['provider_game_code'] ?? null) ?: 'assets/icon-192.png';
        $off = (int)($item['product_status'] ?? 1) !== 1;
    ?>
    <article class="wl2 wl-card<?= $price_dropped ? ' drop' : '' ?>" style="animation-delay:<?= min($i, 8) * 0.05 ?>s">
        <div class="wl2-img wl-card-art"><img src="<?= e($img) ?>" alt="<?= e($item['service_name']) ?>" loading="lazy" onerror="this.onerror=null;this.src='assets/icon-192.png'"></div>
        <div class="wl-card-main">
            <div class="wl-card-topline">
                <span class="wl2-game"><i class="fas fa-gamepad"></i> <?= e($item['service_name']) ?></span>
                <?php if ($price_dropped): ?><span class="wl-live-drop"><i class="fas fa-arrow-down"></i> PRICE DROP</span><?php endif; ?>
            </div>
            <h3 class="wl2-name"><?= e($item['name']) ?></h3>
            <div class="wl-card-price-row">
                <span class="wl2-price js-currency-money" data-bdt="<?= e((string)$item['price']) ?>"></span>
                <?php if ($price_dropped): ?><span class="wl2-old js-currency-money" data-bdt="<?= e((string)$item['notified_price']) ?>"></span><?php endif; ?>
            </div>
            <?php if ($price_dropped): ?><span class="wl2-tag up"><i class="fas fa-circle-check"></i> দাম কমেছে</span><?php endif; ?>
            <?php if ($off): ?><span class="wl2-tag off"><i class="fas fa-circle-exclamation"></i> এখন স্টকে নেই</span><?php endif; ?>
        </div>
        <div class="wl2-act wl-card-actions">
            <a href="topup.php?id=<?= (int)$item['service_id'] ?>" class="wl2-buy"><i class="fas fa-bolt"></i><span>এখন কিনুন</span><i class="fas fa-arrow-right wl-buy-arrow"></i></a>
            <form method="POST" onsubmit="return confirm('এই প্যাকেজটি উইশলিস্ট থেকে সরাবেন?')">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="product_id" value="<?= (int)$item['product_id'] ?>">
                <button type="submit" class="wl2-del"><i class="far fa-trash-can"></i> উইশলিস্ট থেকে সরান</button>
            </form>
        </div>
    </article>
    <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>

<?php require 'includes/footer.php'; ?>
