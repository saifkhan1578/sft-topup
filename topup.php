<?php
require 'config.php';

$service_id = (int)($_GET['id'] ?? 0);
if (!$service_id) {
    redirect('index.php');
}

$stmt = db()->prepare("SELECT * FROM services WHERE id = ? AND status = 1");
$stmt->execute([$service_id]);
$service = $stmt->fetch();

if (!$service) {
    redirect('index.php');
}

// Fetch products for this service
$stmt = db()->prepare("SELECT * FROM products WHERE service_id = ? AND status = 1 ORDER BY sort_order ASC, price ASC");
$stmt->execute([$service_id]);
$products = $stmt->fetchAll();

// Flash Sale Scheduler — computed per product at read time, product.price is never touched.
$flash_prices = [];
foreach ($products as $p) {
    $flash_prices[(int)$p['id']] = flash_sale_effective_price((int)$p['id'], (float)$p['price']);
}

// Distinct package group tabs (e.g. "UID Topup", "Weekly", "Monthly"), in the
// order they first appear among active, sorted products.
$product_groups = [];
foreach ($products as $p) {
    $g = trim((string)($p['group_label'] ?? ''));
    if ($g !== '' && !in_array($g, $product_groups, true)) $product_groups[] = $g;
}

require_once __DIR__ . '/includes/uid_checker.php';
$uid_check_enabled = uid_check_available((string)($service['provider_game_code'] ?? ''), (string)($service['name'] ?? ''));
$user = get_user();
$my_squads = $user ? squad_list_for_user((int)$user['id']) : [];
$usd_rate = usd_rate(); $usdt_rate = usdt_rate();
$wishlist_ids = $user ? wishlist_ids((int)$user['id']) : [];
$stock_notify_ids = $user ? stock_notify_product_ids((int)$user['id'], array_column($products, 'id')) : [];

// Seasonal gift occasions. The windows are intentionally generous around the
// festival period so the card is available throughout the celebration; Hindu
// occasions are kept before Eid occasions as requested. Update these windows
// yearly if the official lunar/religious dates shift significantly.
$gift_seasonal_occasions = [];
$gift_md = (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->format('m-d');
$gift_in_window = static function (string $start, string $end) use ($gift_md): bool {
    return $gift_md >= $start && $gift_md <= $end;
};
if ($gift_in_window('10-01', '11-15')) {
    $gift_seasonal_occasions[] = ['type' => 'puja', 'emoji' => '🙏', 'label' => 'পূজার Gift', 'message' => 'শুভ দুর্গাপূজা! মা দুর্গার আশীর্বাদে তোমার জীবন আনন্দ, শান্তি আর সমৃদ্ধিতে ভরে উঠুক 🙏🎁'];
    $gift_seasonal_occasions[] = ['type' => 'diwali', 'emoji' => '🪔', 'label' => 'দীপাবলি Gift', 'message' => 'শুভ দীপাবলি! আলোর উৎসবে তোমার ঘর ও মন আনন্দে ভরে উঠুক 🪔🎁'];
}
if ($gift_in_window('03-01', '04-20')) {
    $gift_seasonal_occasions[] = ['type' => 'eid', 'emoji' => '🌙', 'label' => 'ঈদ Gift', 'message' => 'ঈদ মোবারক! তোমার ও তোমার পরিবারের জন্য রইল ভালোবাসা, শান্তি ও আনন্দের শুভেচ্ছা 🌙🎁'];
}
if ($gift_in_window('05-01', '06-20')) {
    $gift_seasonal_occasions[] = ['type' => 'eid_adha', 'emoji' => '🌙', 'label' => 'ঈদুল আযহা Gift', 'message' => 'ঈদুল আযহা মোবারক! ত্যাগ ও ভালোবাসার এই দিনে তোমার জন্য রইল আন্তরিক শুভেচ্ছা 🌙🎁'];
}

// 9. One-Tap Reorder + Saved Player IDs
$saved_ids = $user ? list_saved_game_ids((int)$user['id'], $service_id) : [];
$reorder = null;
if ($user && !empty($_GET['reorder'])) {
    $reorder = reorder_source((int)$user['id'], (int)$_GET['reorder']);
    if ($reorder && (int)$reorder['service_id'] !== $service_id) $reorder = null; // stale/mismatched link, ignore quietly
}
$review_stmt = db()->prepare("SELECT COUNT(*) review_count, COALESCE(AVG(r.rating),0) average_rating FROM reviews r JOIN orders o ON o.id=r.order_id JOIN products p ON p.id=o.product_id WHERE p.service_id=? AND r.status='published'");
$review_stmt->execute([$service_id]); $review_summary = $review_stmt->fetch() ?: ['review_count'=>0,'average_rating'=>0];
$public_review_stmt = db()->prepare("SELECT r.rating,r.review_text,r.created_at,u.name FROM reviews r JOIN orders o ON o.id=r.order_id JOIN products p ON p.id=o.product_id JOIN users u ON u.id=r.user_id WHERE p.service_id=? AND r.status='published' ORDER BY r.created_at DESC LIMIT 4");
$public_review_stmt->execute([$service_id]); $public_reviews = $public_review_stmt->fetchAll();
require 'includes/header.php';
?>

<section class="animate-fade-in">
    <!-- Game Info -->
    <?php $tp_rt = max(0,min(5,(int)round((float)$review_summary['average_rating']))); ?>
    <div class="glass tp-hero">
        <?php $srv_img_src = img_src($service['image'] ?? null, $service['provider_image'] ?? null, $service['provider_game_code'] ?? null); ?>
        <?php if ($srv_img_src): ?>
        <img src="<?= e($srv_img_src) ?>" width="56" height="56" decoding="async" alt="" class="tp-hero-img" onerror="this.onerror=null;this.style.visibility='hidden'">
        <?php else: ?>
        <div class="tp-hero-img tp-hero-ph grad-brand"><i class="fas fa-gamepad"></i></div>
        <?php endif; ?>
        <div class="tp-hero-text">
            <h3 class="font-display"><?= e($service['name']) ?></h3>
            <p><?= e($service['description'] ?? 'Game top-up') ?></p>
            <div class="tp-rating"><span class="review-stars"><?= str_repeat('★',$tp_rt) . str_repeat('☆',5-$tp_rt) ?></span><span><?= number_format((float)$review_summary['average_rating'],1) ?> · <?= (int)$review_summary['review_count'] ?> reviews</span></div>
        </div>
        <button type="button" onclick="goBackToGames()" class="tp-back" aria-label="Back to games"><i class="fas fa-arrow-left"></i><span>Back to Games</span></button>
    </div>

    <form id="topup-form" action="process-order.php" method="POST" data-gamecode="<?= e($service['provider_game_code'] ?? '') ?>">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="service_id" value="<?= $service_id ?>">
        <input type="hidden" name="product_id" id="selected-product-id" value="">
        <input type="hidden" name="payment_method" id="selected-payment" value="wallet">
        <input type="hidden" name="payment_currency" id="selected-payment-currency" value="BDT">

        <!-- Step 1: Select Package -->
        <div class="glass tp-card">
            <div class="tp-step-head"><span class="tp-step-n">1</span><h3 class="tp-step-t">Select Package</h3></div>
            <p class="text-[11px] text-slate-500 mb-2.5"><i class="fas fa-hand-pointer text-emerald-500 mr-1"></i>Tap one package below to see exactly what you are buying and its current price.</p>
            <?php if (!empty($product_groups)): ?>
            <div class="tp-chips">
                <button type="button" class="cat-chip active flex-shrink-0 px-3 py-1 rounded-full text-[11px] font-bold" data-group-filter="">All</button>
                <?php foreach ($product_groups as $g): ?>
                <button type="button" class="cat-chip flex-shrink-0 px-3 py-1 rounded-full text-[11px] font-bold" data-group-filter="<?= e($g) ?>"><?= e($g) ?></button>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <div id="products-grid" class="grid grid-cols-2 gap-2 items-stretch">
                <?php if (empty($products)): ?>
                <div class="col-span-2 text-center text-slate-500 py-4 text-sm">No packages available</div>
                <?php else: ?>
                    <?php foreach ($products as $product): ?>
                    <?php
                        $pack_label = trim((string)($product['provider_pack'] ?? ''));
                        $input_meta = topup_input_meta($product, $service);
                        $requires_user = (int)$input_meta['requires_user_id'];
                        $requires_server = (int)$input_meta['requires_server_id'];
                        $requires_char = (int)$input_meta['requires_char_name'];
                        // Render the synchronized provider name without changing
                        // its unit, quantity, region, or package wording.
                        $product_name = sft_package_display_name(
                            (string)($service['name'] ?? ''),
                            (string)($service['provider_game_code'] ?? ''),
                            (string)($product['name'] ?? ''),
                            $pack_label
                        );
                        
                        $group_label = trim((string)($product['group_label'] ?? ''));
                        $fs = $flash_prices[(int)$product['id']];
                        $on_sale = $fs['original'] !== null;
                        // The buyer needs to see the exact package quantity/unit first
                        // (for example "100 Diamonds"), not the repeated game name.
                        // Keep the full synchronized name in the tooltip and summary.
                        $visible_package_label = sft_package_short_name((string)($service['name'] ?? ''), $product_name);
                        if ($visible_package_label === '') $visible_package_label = $pack_label !== '' ? sft_pretty_pack_label($pack_label) : 'Package';
                    ?>
                    <div class="product-card <?= $on_sale ? 'on-flash-sale' : '' ?>" data-product-price="<?= e((string)$fs['price']) ?>" role="button" tabindex="0" aria-label="Select <?= e($product_name) ?> package"
                         data-group="<?= e($group_label) ?>"
                         data-product-id="<?= (int)$product['id'] ?>"
                         data-requires-user="<?= $requires_user ?>"
                         data-requires-server="<?= $requires_server ?>"
                         data-requires-char="<?= $requires_char ?>"
                         data-user-label="<?= e($input_meta['user_id_label']) ?>"
                         data-user-placeholder="<?= e($input_meta['user_id_placeholder']) ?>"
                         data-server-label="<?= e($input_meta['server_id_label']) ?>"
                         data-server-placeholder="<?= e($input_meta['server_id_placeholder']) ?>"
                         data-char-label="<?= e($input_meta['char_name_label']) ?>"
                         data-char-placeholder="<?= e($input_meta['char_name_placeholder']) ?>">
                        <?php if ($user): ?>
                        <button type="button" class="wishlist-heart-btn <?= in_array((int)$product['id'], $wishlist_ids ?? [], true) ? 'active' : '' ?>" data-product-id="<?= (int)$product['id'] ?>" onclick="event.stopPropagation(); toggleWishlist(this, <?= (int)$product['id'] ?>);" aria-label="Wishlist">
                            <i class="fa-heart <?= in_array((int)$product['id'], $wishlist_ids ?? [], true) ? 'fas' : 'far' ?>"></i>
                        </button>
                        <?php endif; ?>
                        <div class="product-card-top">
                            <?php $prod_img_candidates = array_values(array_unique(array_filter([
                                img_src($product['image'] ?? null, null, $service['provider_game_code'] ?? null),
                                img_src($service['image'] ?? null, null, $service['provider_game_code'] ?? null),
                                img_src($service['provider_image'] ?? null, null, $service['provider_game_code'] ?? null),
                                img_src(null, null, $service['provider_game_code'] ?? null)
                            ]))); $prod_img_src = $prod_img_candidates[0] ?? null; ?>
                            <?php if ($prod_img_src): ?>
                            <img src="<?= e($prod_img_src) ?>" data-fallbacks="<?= e(json_encode($prod_img_candidates, JSON_UNESCAPED_SLASHES)) ?>" class="product-card-icon" loading="lazy" decoding="async" alt="" onerror="(function(img){var a=[];try{a=JSON.parse(img.getAttribute('data-fallbacks')||'[]')}catch(e){};var n=+(img.dataset.r||0)+1;if(a[n]){img.dataset.r=n;img.src=a[n];}else{img.onerror=null;img.style.visibility='hidden';}})(this)">
                            <?php else: ?>
                            <div class="product-bullet"></div>
                            <?php endif; ?>
                            <div class="min-w-0 flex-1">
                                <span class="product-card-name" title="<?= e($product_name) ?>"><?= e($visible_package_label) ?></span>
                                <?php if ($group_label !== ''): ?><span class="product-card-pack"><?= e($group_label) ?></span><?php endif; ?>
                                <?php if (array_key_exists('provider_stock_count', $product) && $product['provider_stock_count'] !== null): ?>
                                <?php $is_out = (int)$product['provider_stock_count'] <= 0; $is_subscribed = in_array((int)$product['id'], $stock_notify_ids ?? [], true); ?>
                                <span class="product-card-pack <?= $is_out ? 'text-rose-500' : 'text-emerald-600' ?>"><i class="fas fa-boxes-stacked mr-1"></i><?= e(freeunipin_live_stock_label((int)$product['provider_stock_count'], (string)($product['provider_stock_status'] ?? ''))) ?></span>
                                <?php if ($is_out): ?>
                                    <?php if ($user): ?>
                                    <button type="button" class="mt-1 text-[10px] font-bold <?= $is_subscribed ? 'text-emerald-600' : 'text-amber-700' ?> underline" data-stock-notify="<?= (int)$product['id'] ?>" data-subscribed="<?= $is_subscribed ? '1' : '0' ?>" onclick="event.stopPropagation(); stockNotify(this, <?= (int)$product['id'] ?>);"><i class="fas <?= $is_subscribed ? 'fa-check' : 'fa-bell' ?> mr-1"></i><?= $is_subscribed ? "You'll be notified" : 'Notify Me' ?></button>
                                    <?php else: ?><a href="login.php" class="mt-1 text-[10px] font-bold text-amber-700 underline" onclick="event.stopPropagation();"><i class="fas fa-bell mr-1"></i>Notify Me</a><?php endif; ?>
                                <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if ($on_sale): ?>
                        <span class="flash-sale-badge"><i class="fas fa-bolt"></i> -<?= rtrim(rtrim(number_format($fs['percent'], 1), '0'), '.') ?>%</span>
                        <span class="product-card-price-row">
                            <span class="product-card-price-old js-currency-money" data-bdt="<?= e((string)$fs['original']) ?>"></span>
                            <span class="product-card-price js-currency-money" data-bdt="<?= e((string)$fs['price']) ?>"></span>
                        </span>
                        <span class="flash-sale-countdown" data-ends="<?= e($fs['ends_at']) ?>"><i class="fas fa-clock"></i> <span class="fs-cd-text">--:--:--</span></span>
                        <?php else: ?>
                        <span class="product-card-price js-currency-money" data-bdt="<?= e((string)$product['price']) ?>"></span>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Step 2: Product-specific account information -->
        <div class="glass tp-card" id="account-card">
            <div class="tp-step-head"><span class="tp-step-n">2</span><h3 class="tp-step-t">Account Info</h3></div>
            <div class="rounded-xl bg-emerald-50 border border-emerald-100 px-2.5 py-2 mb-1.5 hidden" id="selected-package-summary">
                <p class="text-[10px] font-bold uppercase tracking-wide text-emerald-600 mb-1"><i class="fas fa-circle-check mr-1"></i> You're buying</p>
                <div class="flex items-center justify-between gap-3">
                    <span id="summary-package-name" class="text-sm font-bold text-slate-800 leading-snug"></span>
                    <span id="summary-package-price" class="text-sm font-bold text-emerald-700 whitespace-nowrap js-currency-money"></span>
                </div>
            </div>
            <?php if ($reorder): ?>
            <div class="rounded-xl bg-violet-50 border border-violet-100 p-2.5 mb-2 flex items-start gap-2" id="reorder-banner">
                <i class="fas fa-rotate-right text-violet-500 mt-0.5"></i>
                <p class="text-xs text-violet-700"><b>Reordering</b> your saved ID from a previous order. Pick the package below (or your usual one is pre-selected) — today's price will be used, not the old one.</p>
            </div>
            <?php endif; ?>
            <?php if (!empty($saved_ids)): ?>
            <div class="mb-2" id="saved-ids-box">
                <p class="text-[11px] font-bold text-slate-500 mb-1.5"><i class="fas fa-bookmark text-violet-400 mr-1"></i>Your saved IDs for this game — tap to fill</p>
                <div class="flex gap-1.5 flex-wrap">
                    <?php foreach ($saved_ids as $sid): ?>
                    <button type="button" class="saved-id-chip" data-player="<?= e($sid['player_id']) ?>" data-server="<?= e($sid['server_id']) ?>" data-char="<?= e($sid['char_name']) ?>">
                        <i class="fas fa-user text-[9px]"></i> <?= e($sid['label'] !== '' ? $sid['label'] : $sid['player_id']) ?>
                        <span class="saved-id-x" data-del-id="<?= (int)$sid['id'] ?>" title="Remove">&times;</span>
                    </button>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
            <p id="account-info-empty" class="text-xs text-slate-500">Select a package to see the exact information required for that product.</p>
            <div id="account-fields" class="hidden space-y-1">
                <div id="user-id-wrap" class="hidden">
                    <label id="user-id-label" class="block text-[11px] font-bold text-slate-500 mb-0.5">Player ID / UID</label>
                    <div class="flex gap-2">
                        <input type="text" name="player_id" id="game-player-id" disabled placeholder="Enter Player ID / UID" class="w-full px-3 py-2 rounded-lg focus:outline-none text-sm border border-slate-200">
                        <button type="button" id="check-uid-btn" class="hidden bg-slate-800 text-white px-4 rounded-lg text-sm font-bold whitespace-nowrap hover:bg-slate-700 transition-colors">
                            Check
                        </button>
                    </div>
                    <div id="uid-check-result" class="mt-2 text-xs hidden p-2 rounded-lg bg-slate-50 border border-slate-100"></div>
                </div>
                <input type="hidden" name="server_id" id="server-id-value" value="">
                <div id="server-id-wrap" class="hidden">
                    <label id="server-id-label" class="block text-[11px] font-bold text-slate-500 mb-0.5">Server / Zone ID</label>
                    <select id="server-id-field" disabled class="w-full px-3 py-2 rounded-lg focus:outline-none text-sm"><option value="">Select Server / Zone ID</option></select>
                    <input type="text" id="server-id-manual-field" disabled placeholder="Enter Server / Zone ID" class="hidden w-full p-2.5 rounded-lg focus:outline-none text-sm border border-slate-200 mt-2">
                    <p id="server-id-status" class="text-[11px] text-slate-500 mt-1"></p>
                </div>
                <div id="char-name-wrap" class="hidden">
                    <label id="char-name-label" class="block text-[11px] font-bold text-slate-500 mb-0.5">Character Name</label>
                    <input type="text" name="char_name" id="char-name-field" disabled placeholder="Enter Character Name" class="w-full px-3 py-2 rounded-lg focus:outline-none text-sm">
                </div>
                <?php if ($user): ?>
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 mb-0.5">Save this ID as <span class="font-normal text-slate-400">(optional nickname, e.g. "My Main")</span></label>
                    <input type="text" name="save_id_label" id="save-id-label" maxlength="80" placeholder="e.g. My Main ID" class="w-full px-3 py-2 rounded-lg focus:outline-none text-sm border border-slate-200">
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Step 3: Payment Option -->
        <div class="glass tp-card">
            <div class="tp-step-head"><span class="tp-step-n">3</span><h3 class="tp-step-t">Select Payment</h3></div>
            <div class="tp-pay-grid">
                <div onclick="selectPayment('wallet')" id="opt-wallet" class="pay-option-card selected" role="button" tabindex="0" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}">
                    <span class="tp-pay-ic tp-ic-wallet"><i class="fas fa-wallet"></i></span>
                    <span class="tp-pay-tx"><b>Wallet Pay</b><small>Use BDT Balance</small></span>
                    <i class="fas fa-circle-check tp-pay-check"></i>
                </div>
                <div onclick="selectPayment('gateway')" id="opt-gateway" class="pay-option-card" role="button" tabindex="0" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}">
                    <span class="tp-pay-ic tp-ic-gw"><i class="fas fa-credit-card"></i></span>
                    <span class="tp-pay-tx"><b>Instant Pay</b><small>BDT / USDT Gateway</small></span>
                    <i class="fas fa-circle-check tp-pay-check"></i>
                </div>
                <?php if (!empty($my_squads)): ?>
                <div onclick="selectPayment('squad')" id="opt-squad" class="pay-option-card col-span-2" role="button" tabindex="0" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}">
                    <span class="tp-pay-ic tp-ic-squad"><i class="fas fa-people-group"></i></span>
                    <span class="tp-pay-tx"><b>Squad Wallet</b><small>Pay from your team's shared balance</small></span>
                    <i class="fas fa-circle-check tp-pay-check"></i>
                </div>
                <?php endif; ?>
            </div>

            <?php if (!empty($my_squads)): ?>
            <div id="squad-select-box" class="hidden rounded-xl bg-fuchsia-50 border border-fuchsia-200 p-2.5 mb-1.5">
                <p class="text-xs font-bold text-fuchsia-700 mb-2">Which squad pays?</p>
                <select name="squad_id" id="squad-select" class="w-full border border-fuchsia-200 bg-white rounded-lg px-3 py-2 text-sm font-semibold text-slate-700" onchange="updateSquadHint()">
                    <?php foreach ($my_squads as $sq): ?>
                    <option value="<?= (int)$sq['id'] ?>" data-balance="<?= e((string)$sq['balance']) ?>"><?= e($sq['name']) ?> — ৳<?= number_format((float)$sq['balance'], 2) ?></option>
                    <?php endforeach; ?>
                </select>
                <p id="squad-hint" class="text-[11px] text-fuchsia-700 mt-2"></p>
                <p class="text-[10px] text-slate-400 mt-1">Every member of the squad can see this purchase. <a href="squad.php" class="underline font-semibold">Manage squads</a></p>
            </div>
            <?php endif; ?>

            <div id="gateway-currency-options" class="hidden rounded-xl bg-slate-50 border border-slate-200 p-2.5 mb-1.5">
                <p class="text-xs font-bold text-slate-600 mb-2">Gateway currency</p>
                <div class="grid grid-cols-2 gap-2">
                    <button type="button" id="currency-bdt" onclick="selectGatewayCurrency('BDT')" class="gateway-currency-btn border border-violet-400 bg-violet-50 text-violet-700 rounded-lg py-2 text-xs font-bold">৳ BDT</button>
                    <button type="button" id="currency-usdt" onclick="selectGatewayCurrency('USDT')" class="gateway-currency-btn border border-slate-200 bg-white text-slate-600 rounded-lg py-2 text-xs font-bold">₮ USDT</button>
                </div>
                <p id="gateway-price-hint" data-no-currency class="text-[11px] text-slate-500 mt-2">Gateway charge will use the selected currency equivalent.</p>
            </div>

            <?php if ($user): ?>
            <div class="tp-balance">
                <i class="fas fa-wallet"></i>
                <p>Your wallet balance: <span class="js-currency-money" data-bdt="<?= e((string)$user['balance']) ?>"></span></p>
            </div>
            <details class="rounded-xl bg-amber-50 border border-amber-200 px-2.5 py-2 mt-2" id="coupon-details">
                <summary class="text-[12px] font-bold text-amber-800 cursor-pointer select-none"><i class="fas fa-ticket mr-1"></i> Have a coupon code? · কুপন থাকলে এখানে চাপো</summary>
                <div class="flex gap-2 mt-2">
                    <input type="text" id="coupon-input" placeholder="Enter coupon code" class="flex-1 min-w-0 border border-amber-200 bg-white rounded-lg px-3 py-2 text-sm uppercase" style="text-transform:uppercase;" maxlength="40" autocomplete="off">
                    <button type="button" id="coupon-apply-btn" onclick="applyCoupon()" class="px-4 rounded-lg bg-slate-800 text-white text-xs font-bold whitespace-nowrap">Apply</button>
                </div>
                <p id="coupon-msg" class="text-[11px] mt-1"></p>
                <input type="hidden" name="coupon_code" id="coupon-code-hidden" value="">
                <div id="order-summary" class="hidden mt-2 pt-2 border-t border-slate-200 text-xs space-y-1">
                    <div class="flex justify-between text-slate-500"><span>Subtotal</span><span id="summary-subtotal">৳0</span></div>
                    <div class="flex justify-between text-emerald-600 font-bold"><span>Coupon Discount</span><span id="summary-discount">-৳0</span></div>
                    <div class="flex justify-between text-slate-800 font-bold text-sm pt-1"><span>Payable</span><span id="summary-total">৳0</span></div>
                </div>
            </details>
            <?php endif; ?>
        </div>

        <!-- Buy Now: sits right under payment and stays pinned on screen while scrolling -->
        <div id="buy-bar" class="buy-bar">
            <div class="buy-bar-info">
                <span id="buy-bar-name" class="buy-bar-name">Select a package first</span>
                <span id="buy-bar-total" class="buy-bar-total"></span>
            </div>
            <button type="submit" id="buy-btn" class="btn-glow text-slate-800 px-5 py-2.5 rounded-xl font-bold text-sm relative overflow-hidden whitespace-nowrap">
                <span id="buy-btn-label"><i class="fas fa-bolt mr-1"></i> Buy Now</span>
                <span id="buy-btn-spinner" class="hidden absolute inset-0 flex items-center justify-center gap-2"><i class="fas fa-circle-notch fa-spin"></i> Processing…</span>
            </button>
        </div>

        <?php if ($user): ?>
        <!-- Other ways to buy: two buttons side by side, right under Buy Now -->
        <div class="glass tp-card">
            <p class="tp-sub-title"><i class="fas fa-users"></i>অন্য উপায়ে কিনতে চান? · Other ways</p>
            <div class="grid grid-cols-2 gap-2">
                <button type="button" id="friendpay-btn" class="hidden w-full py-2 rounded-xl font-bold text-[12px] border-2 border-dashed border-emerald-300 text-emerald-700 bg-emerald-50 hover:bg-emerald-100 transition relative overflow-hidden">
                    <span id="friendpay-label"><i class="fas fa-hand-holding-heart mr-1"></i> বন্ধুকে পে করতে বলো</span>
                    <span id="friendpay-spinner" class="hidden absolute inset-0 flex items-center justify-center gap-2"><i class="fas fa-circle-notch fa-spin"></i> লিংক বানানো হচ্ছে…</span>
                </button>
                <button type="button" id="gift-btn" class="hidden w-full py-2 rounded-xl font-bold text-[12px] border-2 border-dashed border-fuchsia-300 text-fuchsia-600 bg-fuchsia-50 hover:bg-fuchsia-100 transition relative overflow-hidden">
                    <span id="gift-btn-label"><i class="fas fa-gift mr-1"></i> Gift to a Friend</span>
                    <span id="gift-btn-spinner" class="hidden absolute inset-0 flex items-center justify-center gap-2"><i class="fas fa-circle-notch fa-spin"></i> Creating link…</span>
                </button>
            </div>
            <p id="other-ways-empty" class="text-[11px] text-slate-400">প্যাকেজ সিলেক্ট করলে এখানে অপশন আসবে।</p>
            <details class="hidden mt-2" id="other-ways-notes">
                <summary class="text-[11px] font-bold text-slate-500 cursor-pointer select-none">✎ মেসেজ লিখুন (ঐচ্ছিক) · Add a note</summary>
                <input type="text" id="friendpay-note" maxlength="200" class="hidden w-full mt-2 border border-emerald-200 bg-white rounded-xl px-3 py-2 text-xs" placeholder="বন্ধুর জন্য ছোট মেসেজ (ঐচ্ছিক) — যেমন: ভাই, পে করে দে প্লিজ 🙏">
            </details>
            <div id="friendpay-result" class="hidden mt-2 rounded-xl bg-emerald-50 border border-emerald-200 p-3">
                <p class="text-xs font-bold text-emerald-700 mb-1.5"><i class="fas fa-circle-check mr-1"></i> লিংক তৈরি! বন্ধুকে পাঠান:</p>
                <div class="flex gap-1.5">
                    <input type="text" id="friendpay-link" readonly class="flex-1 min-w-0 border border-emerald-200 bg-white rounded-lg px-2.5 py-2 text-[11px]" onclick="this.select()">
                    <button type="button" id="friendpay-copy" class="px-3 rounded-lg bg-emerald-600 text-white text-xs font-bold whitespace-nowrap">Copy</button>
                </div>
                <div class="flex gap-1.5 mt-1.5">
                    <a id="friendpay-wa" href="#" target="_blank" rel="noopener" class="flex-1 text-center py-2 rounded-lg text-[11px] font-bold text-white no-underline" style="background:#25d366;"><i class="fab fa-whatsapp mr-1"></i>WhatsApp</a>
                    <a id="friendpay-ms" href="#" class="flex-1 text-center py-2 rounded-lg text-[11px] font-bold text-white no-underline" style="background:#0084ff;"><i class="fab fa-facebook-messenger mr-1"></i>Messenger</a>
                </div>
                <p id="friendpay-info" class="text-[10px] text-emerald-700 mt-1.5"></p>
            </div>
            <div id="gift-result" class="hidden mt-2 rounded-xl bg-fuchsia-50 border border-fuchsia-200 p-3">
                <p class="text-xs font-bold text-fuchsia-700 mb-1.5"><i class="fas fa-circle-check mr-1"></i> Gift link created! Send it to your friend:</p>
                <p id="gift-summary" class="text-[11px] text-fuchsia-800 mb-1.5"></p>
                <div class="flex gap-1.5">
                    <input type="text" id="gift-link-input" readonly class="flex-1 min-w-0 border border-fuchsia-200 bg-white rounded-lg px-2.5 py-2 text-[11px]">
                    <button type="button" id="gift-copy-btn" class="px-3 rounded-lg bg-fuchsia-600 text-white text-xs font-bold whitespace-nowrap">Copy</button>
                </div>
                <div class="grid grid-cols-3 gap-1.5 mt-2">
                    <a id="gift-share-wa" href="#" target="_blank" rel="noopener" class="text-center rounded-lg bg-[#25D366] text-white py-2 text-[11px] font-bold no-underline"><i class="fab fa-whatsapp mr-1"></i>WhatsApp</a>
                    <a id="gift-share-ms" href="#" target="_blank" rel="noopener" class="text-center rounded-lg bg-[#0084FF] text-white py-2 text-[11px] font-bold no-underline"><i class="fab fa-facebook-messenger mr-1"></i>Messenger</a>
                    <a id="gift-share-fb" href="#" target="_blank" rel="noopener" class="text-center rounded-lg bg-[#1877F2] text-white py-2 text-[11px] font-bold no-underline"><i class="fab fa-facebook mr-1"></i>Facebook</a>
                    <a id="gift-share-tg" href="#" target="_blank" rel="noopener" class="text-center rounded-lg bg-[#229ED9] text-white py-2 text-[11px] font-bold no-underline"><i class="fab fa-telegram mr-1"></i>Telegram</a>
                    <a id="gift-share-sms" href="#" class="text-center rounded-lg bg-slate-600 text-white py-2 text-[11px] font-bold no-underline"><i class="fas fa-comment-sms mr-1"></i>SMS</a>
                    <button type="button" id="gift-share-native" class="rounded-lg bg-slate-800 text-white py-2 text-[11px] font-bold"><i class="fas fa-share-nodes mr-1"></i>More</button>
                </div>
                <p class="text-[10px] text-fuchsia-600 mt-1.5">Valid for 7 days. Unclaimed gifts are refunded to your wallet automatically. <a href="gifts.php" class="underline font-semibold">View your gifts</a></p>
            </div>
        </div>
        <div id="gift-occasion-modal" class="hidden fixed inset-0 z-50 items-end sm:items-center justify-center bg-slate-950/60 p-0 sm:p-4">
            <div class="w-full max-w-md overflow-y-auto rounded-t-3xl sm:rounded-3xl bg-white p-5 shadow-2xl" style="max-height:90vh" role="dialog" aria-modal="true" aria-labelledby="gift-modal-title">
                <div class="flex items-start justify-between gap-3 mb-4">
                    <div><p class="text-xs font-bold uppercase tracking-wide text-fuchsia-500">Make it special</p><h3 id="gift-modal-title" class="text-xl font-display font-extrabold text-slate-800">কোন উপলক্ষে Gift?</h3><p class="text-xs text-slate-500 mt-1">একটি সুন্দর মেসেজ বেছে নিন, অথবা নিজের মতো লিখুন।</p></div>
                    <button type="button" id="gift-modal-close" class="w-9 h-9 rounded-full bg-slate-100 text-slate-500 font-bold">×</button>
                </div>
                <div class="grid grid-cols-3 gap-2 mb-3">
                    <button type="button" class="gift-occasion-option rounded-2xl border-2 border-slate-200 p-3 text-center text-xs font-bold text-slate-600" data-gift-type="girlfriend" data-gift-message="তোমার জন্য ছোট্ট একটা surprise gift! তুমি আমার কাছে অনেক special — সবসময় হাসিখুশি থেকো 💖🎁"><span class="flex items-center justify-center w-11 h-11 mx-auto mb-2 rounded-full text-lg text-white" style="background:#e11d48"><i class="fas fa-heart"></i></span>প্রিয়জনকে Gift</button>
                    <button type="button" class="gift-occasion-option rounded-2xl border-2 border-slate-200 p-3 text-center text-xs font-bold text-slate-600" data-gift-type="friend" data-gift-message="বন্ধুত্বের জন্য ছোট্ট একটা উপহার। পাশে থাকার জন্য ধন্যবাদ, enjoy করো বন্ধু! 🤝🎁"><span class="flex items-center justify-center w-11 h-11 mx-auto mb-2 rounded-full text-lg text-white" style="background:#7c3aed"><i class="fas fa-user-group"></i></span>বন্ধুকে Gift</button>
                    <button type="button" class="gift-occasion-option rounded-2xl border-2 border-slate-200 p-3 text-center text-xs font-bold text-slate-600" data-gift-type="birthday" data-gift-message="শুভ জন্মদিন! তোমার দিনটা আনন্দ, হাসি আর সাফল্যে ভরে উঠুক। এই ছোট্ট গিফটটা ভালোবাসা দিয়ে নাও 🎂🎁"><span class="flex items-center justify-center w-11 h-11 mx-auto mb-2 rounded-full text-lg text-white" style="background:#d97706"><i class="fas fa-cake-candles"></i></span>জন্মদিন</button>
                    <?php foreach ($gift_seasonal_occasions as $occasion): ?>
                    <button type="button" class="gift-occasion-option rounded-2xl border-2 border-amber-200 bg-amber-50/40 p-3 text-center text-xs font-bold text-amber-700" data-gift-type="<?= e($occasion['type']) ?>" data-gift-message="<?= e($occasion['message']) ?>"><span class="flex items-center justify-center w-11 h-11 mx-auto mb-2 rounded-full text-lg text-white" style="background:#047857"><i class="fas <?= in_array($occasion['type'], ['eid', 'eid_adha'], true) ? 'fa-moon' : ($occasion['type'] === 'diwali' ? 'fa-fire' : 'fa-om') ?>"></i></span><?= e($occasion['label']) ?></button>
                    <?php endforeach; ?>
                </div>
                <input type="hidden" id="gift-type" value="custom">
                <label class="block text-xs font-bold text-slate-600 mb-1" for="gift-modal-note">তোমার মেসেজ <span class="font-normal text-slate-400">(ঐচ্ছিক)</span></label>
                <textarea id="gift-modal-note" maxlength="200" rows="3" class="w-full rounded-2xl border border-fuchsia-200 bg-fuchsia-50/30 px-3 py-2.5 text-sm resize-none" placeholder="যেমন: তোমার জন্য ভালোবাসা রইল…"></textarea>
                <div class="flex gap-2 mt-4"><button type="button" id="gift-modal-cancel" class="flex-1 rounded-xl bg-slate-100 py-3 text-sm font-bold text-slate-600">পরে করব</button><button type="button" id="gift-modal-create" class="flex-1 rounded-xl bg-fuchsia-600 py-3 text-sm font-bold text-white"><i class="fas fa-gift mr-1"></i> Gift Link বানাও</button></div>
            </div>
        </div>
        <?php endif; ?>

        <div class="tp-notice" role="note">
            <div class="tp-notice-head">
                <span class="tp-notice-ic"><i class="fas fa-triangle-exclamation"></i></span>
                <div>
                    <p class="tp-notice-title">গুরুত্বপূর্ণ নোটিশ · Important Notice</p>
                    <p class="tp-notice-line">পেমেন্টের আগে Player ID / UID মিলিয়ে নিন · Double-check your Player ID / UID before paying.</p>
                </div>
            </div>
            <details class="tp-notice-more">
                <summary>পুরো নোটিশ পড়ুন · Read full notice</summary>
                <p>পেমেন্টের আগে আপনার Player ID / UID ভালো করে দেখে নিন। ব্যবহারকারীর ভুলের কারণে ভুল ID তে টপ-আপ চলে গেলে SFT TOPUP দায়ী থাকবে না। কোনো সন্দেহ থাকলে অর্ডার করার আগে সাপোর্টে যোগাযোগ করুন।</p>
                <p><i class="fas fa-shield-halved"></i> আপনার টপ-আপ না পৌঁছালে বা অন্য কোনো সমস্যা হলে আমাদের সাপোর্ট টিমের সাথে যোগাযোগ করুন — আমরা যাচাই করে দ্রুত সমাধান করে দেব। আমাদের সাথে থাকার জন্য ধন্যবাদ! ❤️</p>
                <hr>
                <p>Please double-check your Player ID / UID before payment. SFT TOPUP is not responsible for top-ups sent to the wrong ID due to user error. Contact support before ordering if you have any doubts.</p>
                <p><i class="fas fa-shield-halved"></i> If your top-up hasn't arrived or you're facing any other issue, contact our support team — we'll verify and resolve it quickly. Thanks for being with us! ❤️</p>
            </details>
        </div>
    </form>
</section>

<div id="order-overlay" class="fixed inset-0 z-[70] hidden items-center justify-center" style="background:linear-gradient(160deg, rgba(20,14,50,.72), rgba(10,8,30,.86)); backdrop-filter:blur(6px); -webkit-backdrop-filter:blur(6px);">
    <div class="text-center text-white px-8" style="max-width:280px;">
        <div class="mx-auto mb-5" style="width:68px;height:68px;border-radius:50%;border:3px solid rgba(255,255,255,.18);border-top-color:#6ee7b7;animation:orderSpin .9s linear infinite;display:flex;align-items:center;justify-content:center;">
            <i class="fas fa-bolt" style="font-size:22px;animation:orderSpin .9s linear infinite reverse;"></i>
        </div>
        <p class="font-display font-bold text-lg mb-1">Placing Your Order</p>
        <p class="text-sm" style="color:rgba(255,255,255,.75);">Sending your top-up request securely…</p>
    </div>
</div>
<style>
@keyframes orderSpin{to{transform:rotate(360deg);}}
.saved-id-chip { display:inline-flex; align-items:center; gap:5px; background:#fff; border:1.5px solid #ddd6fe; color:#5b21b6; font-size:11px; font-weight:700;
    padding:6px 8px 6px 10px; border-radius:999px; cursor:pointer; transition: background .15s ease, transform .1s ease; }
.saved-id-chip:active { transform: scale(.94); }
.saved-id-chip.picked { background:#ede9fe; border-color:#a78bfa; }
.saved-id-x { width:16px; height:16px; border-radius:50%; background:#f1f5f9; color:#94a3b8; font-size:12px; line-height:16px; text-align:center; margin-left:2px; }
.saved-id-x:hover { background:#fee2e2; color:#dc2626; }

/* ---- compact account-info form: fields sit close, server + character side by side ---- */
#account-card { scroll-margin-top:72px; }
#account-fields:not(.hidden) { display:grid; grid-template-columns:1fr 1fr; gap:6px 8px; }
#account-fields.space-y-1 > * { margin-top:0; }
#account-fields > * { grid-column:1 / -1; }
#server-id-wrap:not(.hidden) + #char-name-wrap:not(.hidden),
#server-id-wrap:not(.hidden):has(+ #char-name-wrap:not(.hidden)) { grid-column:auto; }
#account-fields label { margin-bottom:2px; }
#account-fields input, #account-fields select { min-height:38px; }
#uid-check-result { margin-top:4px; }
#selected-package-summary { margin-top:0; }

/* ---- Buy Now bar: right under payment, pinned above the bottom nav while scrolling ---- */
.buy-bar { position:sticky; bottom:calc(max(14px, env(safe-area-inset-bottom)) + 78px); z-index:40; display:flex; align-items:center; gap:10px;
    padding:8px 8px 8px 12px; margin:0 0 6px; border-radius:16px; background:rgba(255,255,255,.96); border:1px solid rgba(20,20,30,.08);
    box-shadow:0 10px 24px -12px rgba(30,25,10,.35); -webkit-backdrop-filter:blur(14px); backdrop-filter:blur(14px); }
.buy-bar-info { flex:1; min-width:0; display:flex; flex-direction:column; line-height:1.25; }
.buy-bar-name { font-size:11px; font-weight:700; color:#475569; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.buy-bar-total { font-size:15px; font-weight:800; color:#047857; }
.buy-bar-total:empty { display:none; }
#buy-btn { min-width:128px; }
#topup-form .pay-option-card .h-11 { height:40px; }
/* ---- flat icons: no glow, no gradient sheen ---- */
.grad-brand.shadow-glow { box-shadow:none; }
#topup-form .pay-option-card i { font-size:17px; }
#topup-form .pay-option-card .fa-wallet, #topup-form .pay-option-card .fa-credit-card, #topup-form .pay-option-card .fa-people-group { filter:none; text-shadow:none; }
#topup-form .btn-glow { box-shadow:none; }
#gift-btn.is-loading #gift-btn-label { opacity:0; } #gift-btn.is-loading #gift-btn-spinner { display:flex; }

/* ================= Topup redesign: compact, calm, one clear Buy bar ================= */
#topup-form{--tp-ink:#0f2f28;--tp-mut:#5f746d;--tp-line:rgba(15,47,40,.12);}
.tp-hero{display:flex;align-items:center;gap:12px;padding:12px;border-radius:20px;margin-bottom:10px;}
.tp-hero-img{width:56px;height:56px;border-radius:16px;object-fit:cover;flex-shrink:0;background:#e2e8f0;}
.tp-hero-ph{display:flex;align-items:center;justify-content:center;color:#fff;font-size:22px;}
.tp-hero-text{min-width:0;flex:1;}
.tp-hero h3{font-weight:800;font-size:16px;line-height:1.2;color:var(--tp-ink,#0f2f28);}
.tp-hero p{font-size:11.5px;color:#5f746d;margin-top:2px;display:-webkit-box;-webkit-line-clamp:1;-webkit-box-orient:vertical;overflow:hidden;}
.tp-rating{display:flex;align-items:center;gap:6px;margin-top:5px;font-size:11px;color:#5f746d;}
.tp-rating .review-stars{color:#f59e0b;letter-spacing:1px;}
.tp-back{display:inline-flex;align-items:center;gap:6px;align-self:flex-start;height:32px;padding:0 11px;border-radius:11px;background:#ecfdf5;color:#047857;border:1px solid rgba(4,120,87,.16);font-size:11px;font-weight:800;white-space:nowrap;flex-shrink:0;}
.tp-back:active{transform:scale(.96);}
.tp-card{padding:12px;border-radius:18px;margin-bottom:10px;}
.tp-step-head{display:flex;align-items:center;gap:8px;margin-bottom:10px;}
.tp-step-n{width:22px;height:22px;border-radius:50%;background:#047857;color:#fff;font:800 11px/22px 'Sora',sans-serif;text-align:center;flex-shrink:0;}
.tp-step-t{font-family:'Sora',sans-serif;font-weight:800;font-size:14px;color:#0f2f28;}
.tp-sub-title{font-size:12px;font-weight:800;color:#3d554d;margin-bottom:8px;}
.tp-sub-title i{margin-right:6px;color:#10b981;}

/* package chips + cards */
.tp-chips{display:flex;gap:6px;overflow-x:auto;padding-bottom:2px;margin-bottom:10px;scrollbar-width:none;}
.tp-chips::-webkit-scrollbar{display:none;}
#topup-form .cat-chip{padding:7px 14px;font-size:12px;border-radius:999px;white-space:nowrap;box-shadow:none;}
#topup-form .cat-chip.active{box-shadow:none;}
#topup-form #products-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;grid-auto-rows:auto;}
#topup-form .product-card{height:auto;min-height:92px;padding:10px;border-radius:16px;gap:8px;border:1.5px solid var(--tp-line);box-shadow:none;}
#topup-form .product-card-top{flex:0 0 auto;padding-right:22px;gap:8px;align-items:center;}
#topup-form .product-card.on-flash-sale .product-card-top{padding-top:16px;}
#topup-form .product-card-icon{width:30px;height:30px;border-radius:9px;}
#topup-form .product-card-name{font-size:12.5px;line-height:1.3;font-weight:800;}
#topup-form .product-card-pack{display:inline-block;margin-top:4px;padding:2px 6px;border-radius:999px;background:#f0fdf4;color:#047857;font-size:9px;font-weight:800;line-height:1.2;}
#topup-form .product-card-price{display:block;font-family:'Sora',sans-serif;font-size:15px;line-height:1.2;margin-top:3px;color:#047857;white-space:nowrap;}
#topup-form .product-card-price-row{display:flex;align-items:baseline;gap:5px;flex-wrap:wrap;margin-top:3px;}
#topup-form .product-card-price-row .product-card-price{margin-top:0;}
#topup-form .product-card-price-old{font-size:9px;}
#topup-form .product-card.selected{border-color:#10b981;background:#ecfdf5;box-shadow:0 0 0 3px rgba(16,185,129,.16);}
#topup-form .product-card.selected::after{top:auto;bottom:9px;right:9px;width:18px;height:18px;font-size:10px;box-shadow:none;}
#topup-form .wishlist-heart-btn{top:7px;right:7px;width:26px;height:26px;font-size:12px;box-shadow:none;border:1px solid var(--tp-line);}
#topup-form .flash-sale-badge{top:8px;left:8px;animation:none;box-shadow:none;}
#topup-form .product-card .flash-sale-countdown{margin-top:4px;display:inline-flex;max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}

/* account fields */
#topup-form #account-fields input,#topup-form #account-fields select{min-height:44px;padding:0 12px;border:1.5px solid var(--tp-line);border-radius:12px;background:#fff;font-size:14px;}
#topup-form #account-fields input:focus,#topup-form #account-fields select:focus,#topup-form #coupon-input:focus{border-color:#10b981;box-shadow:0 0 0 3px rgba(16,185,129,.16);outline:none;}
#topup-form #account-fields label{font-size:12px;font-weight:700;color:#3d554d;margin-bottom:4px;}
#topup-form #check-uid-btn{min-height:44px;border-radius:12px;background:#0f2f28;}
#topup-form #selected-package-summary{border-radius:14px;}

/* payment */
.tp-pay-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:8px;}
#topup-form .pay-option-card{display:flex;align-items:center;gap:10px;padding:10px;min-height:58px;border-radius:14px;border:1.5px solid var(--tp-line);box-shadow:none;}
#topup-form .pay-option-card.selected{border-color:#10b981;background:#ecfdf5;box-shadow:0 0 0 3px rgba(16,185,129,.14);}
.tp-pay-ic{width:34px;height:34px;border-radius:10px;display:grid;place-items:center;flex-shrink:0;}
.tp-ic-wallet{background:#d1fae5;color:#047857;} .tp-ic-gw{background:#fef3c7;color:#b45309;} .tp-ic-squad{background:#fae8ff;color:#a21caf;}
#topup-form .pay-option-card .tp-pay-ic i{font-size:15px;}
.tp-pay-tx{display:flex;flex-direction:column;min-width:0;line-height:1.25;}
.tp-pay-tx b{font-size:12.5px;color:#0f2f28;}
.tp-pay-tx small{font-size:10.5px;color:#6b7f78;}
#topup-form .pay-option-card .tp-pay-check{margin-left:auto;font-size:15px;color:#d3ddd9;}
#topup-form .pay-option-card.selected .tp-pay-check{color:#10b981;}
#topup-form .pay-option-card:focus-visible,#topup-form .product-card:focus-visible{outline:2px solid #047857;outline-offset:2px;}
#topup-form #gateway-currency-options,#topup-form #squad-select-box{border-radius:14px;padding:10px;}
#topup-form .gateway-currency-btn{min-height:40px;border-radius:12px;}
#topup-form .gateway-currency-btn.border-violet-400{border-color:#10b981 !important;background:#ecfdf5 !important;color:#047857 !important;}
.tp-balance{display:flex;align-items:center;gap:8px;padding:2px 2px 8px;font-size:12px;color:#5f746d;}
.tp-balance i{color:#10b981;} .tp-balance p{font-size:12px;} .tp-balance .js-currency-money{font-weight:800;color:#047857;}
#topup-form #coupon-details{border-radius:14px;background:#fffbeb;border:1px dashed #f1c36b;padding:10px 12px;margin-top:0;}
#topup-form #coupon-details summary{font-size:12px;}

/* Buy bar: the one bold element */
#topup-form .buy-bar{padding:10px 10px 10px 16px;margin:0 0 10px;border-radius:20px;background:#0f2f28;border:0;box-shadow:0 14px 30px -12px rgba(5,40,30,.6);}
#topup-form .buy-bar-name{color:#a9c9be;font-size:11.5px;}
#topup-form .buy-bar-total{color:#fff;font-family:'Sora',sans-serif;font-size:18px;}
#topup-form #buy-btn{min-width:132px;min-height:46px;padding:0 20px;border-radius:14px;background:linear-gradient(135deg,#6ee7b7,#10b981);color:#04251c;font-weight:800;font-size:14px;}

/* other ways */
#topup-form #friendpay-btn:not(.hidden),#topup-form #gift-btn:not(.hidden){display:flex;align-items:center;justify-content:center;text-align:center;min-height:46px;padding:6px 8px;border-style:solid;border-width:1.5px;border-radius:14px;line-height:1.25;}
#topup-form #other-ways-empty{font-size:11.5px;}
#topup-form #other-ways-notes{margin-top:8px;}

/* notice */
.tp-notice{border-radius:18px;padding:12px;margin-bottom:10px;background:#fffbeb;border:1px solid #fde4a8;}
.tp-notice-head{display:flex;gap:10px;align-items:flex-start;}
.tp-notice-ic{width:32px;height:32px;border-radius:50%;background:#fef3c7;color:#b45309;display:grid;place-items:center;flex-shrink:0;font-size:14px;}
.tp-notice-title{font-size:12.5px;font-weight:800;color:#78350f;}
.tp-notice-line{font-size:12px;line-height:1.5;color:#7c4a0a;margin-top:2px;}
.tp-notice-more{margin-top:8px;}
.tp-notice-more summary{font-size:11.5px;font-weight:800;color:#b45309;cursor:pointer;list-style:none;padding:4px 0;}
.tp-notice-more summary::-webkit-details-marker{display:none;}
.tp-notice-more summary::after{content:' ▾';}
.tp-notice-more[open] summary::after{content:' ▴';}
.tp-notice-more p{font-size:11.5px;line-height:1.65;color:#6b4a1a;margin-top:6px;}
.tp-notice-more hr{border:0;border-top:1px solid #f6dca0;margin:10px 0 4px;}

@media (max-width:360px){.tp-back span{display:none;}.tp-pay-grid{grid-template-columns:1fr;}}
@media (prefers-reduced-motion:reduce){#topup-form *{transition:none !important;}}

/* dark mode */
html[data-theme="dark"] .tp-hero h3,html[data-theme="dark"] .tp-step-t,html[data-theme="dark"] .tp-pay-tx b{color:#f1f7f4;}
html[data-theme="dark"] .tp-hero p,html[data-theme="dark"] .tp-rating,html[data-theme="dark"] .tp-pay-tx small,html[data-theme="dark"] .tp-balance,html[data-theme="dark"] .tp-sub-title{color:#9db3ab;}
html[data-theme="dark"] .tp-back{background:rgba(16,185,129,.14);color:#6ee7b7;border-color:rgba(110,231,183,.2);}
html[data-theme="dark"] #topup-form .pay-option-card.selected{border-color:#10b981 !important;background:rgba(16,185,129,.14) !important;}
html[data-theme="dark"] #topup-form #account-fields input,html[data-theme="dark"] #topup-form #account-fields select{background:#0f1815;color:#eef6f2;border-color:rgba(255,255,255,.12);}
html[data-theme="dark"] #topup-form #account-fields label{color:#b7c7c0;}
html[data-theme="dark"] #topup-form .product-card.selected{background:rgba(16,185,129,.18) !important;}
html[data-theme="dark"] #topup-form .product-card-name{color:#eef6f2;}
html[data-theme="dark"] #topup-form .product-card-pack{background:rgba(16,185,129,.14);color:#6ee7b7;}
html[data-theme="dark"] #topup-form .product-card-price{color:#6ee7b7;}
html[data-theme="dark"] .tp-notice{background:rgba(245,158,11,.1);border-color:rgba(245,158,11,.28);}
html[data-theme="dark"] .tp-notice-title{color:#fcd34d;} html[data-theme="dark"] .tp-notice-line,html[data-theme="dark"] .tp-notice-more p{color:#e8cf9a;}
html[data-theme="dark"] .tp-notice-more hr{border-color:rgba(245,158,11,.25);}
html[data-theme="dark"] #topup-form .buy-bar{background:#0a1411;border:1px solid rgba(255,255,255,.08);}
</style>
<?php if (!empty($public_reviews)): ?><section class="mt-4"><div class="section-heading"><div><span class="eyebrow">Community feedback</span><h3>What buyers say</h3></div><span class="heading-icon"><i class="fas fa-comments"></i></span></div><div class="space-y-2"><?php foreach($public_reviews as $review): ?><article class="review-card glass rounded-2xl p-3"><div class="flex items-center justify-between gap-2"><strong class="text-sm text-slate-700"><?= e($review['name']) ?></strong><span class="review-stars text-amber-400"><?= str_repeat('★',(int)$review['rating']).str_repeat('☆',5-(int)$review['rating']) ?></span></div><?php if(trim((string)$review['review_text'])!==''): ?><p class="text-xs text-slate-500 mt-1.5 leading-relaxed"><?= e($review['review_text']) ?></p><?php endif; ?></article><?php endforeach; ?></div></section><?php endif; ?>
<script>
let selectedProductId = null;
let selectedPrice = 0;

function goBackToGames() {
    // Always return to the list at the exact scroll position (never the top).
    if (typeof window.sftBackTo === 'function') { window.sftBackTo('index.php'); return; }
    window.location.href = 'index.php';
}
let selectedGatewayCurrency = ['BDT','USDT'].includes(localStorage.getItem('sft_currency')) ? localStorage.getItem('sft_currency') : 'BDT';
const usdRate = <?= json_encode($usd_rate) ?>;
const usdtRate = <?= json_encode($usdt_rate) ?>;

function setAccountField(wrapperId, inputId, labelId, required, label, placeholder) {
    const wrapper = document.getElementById(wrapperId);
    const input = document.getElementById(inputId);
    const labelEl = document.getElementById(labelId);
    if (!wrapper || !input || !labelEl) return;
    const isSelect = input.tagName === 'SELECT';
    labelEl.textContent = label || labelEl.textContent;
    if (!isSelect && placeholder) input.placeholder = placeholder;
    if (placeholder) input.setAttribute('aria-label', placeholder);
    wrapper.classList.toggle('hidden', !required);
    input.disabled = !required;
    input.required = !!required;
    if (!required) {
        input.value = '';
        if (isSelect) input.innerHTML = '<option value="">Select an option</option>';
    }
}

let serverRequestToken = 0;
let serverNeedsValue = false;

function refreshAccountFieldsVisibility(requiresUser, requiresChar, serverShown) {
    const emptyMessage = document.getElementById('account-info-empty');
    const fields = document.getElementById('account-fields');
    const hasAccountFields = requiresUser || requiresChar || serverShown;
    emptyMessage.textContent = hasAccountFields ? '' : 'This product does not require account information.';
    emptyMessage.classList.toggle('hidden', hasAccountFields);
    fields.classList.toggle('hidden', !hasAccountFields);
}

function setServerFieldState(state, label, placeholder, message) {
    const wrapper = document.getElementById('server-id-wrap');
    const labelEl = document.getElementById('server-id-label');
    const select = document.getElementById('server-id-field');
    const manual = document.getElementById('server-id-manual-field');
    const hidden = document.getElementById('server-id-value');
    const status = document.getElementById('server-id-status');
    if (!wrapper || !labelEl || !select || !manual || !hidden) return;
    labelEl.textContent = label || 'Server / Zone ID';
    manual.placeholder = placeholder || 'Enter Server / Zone ID';
    manual.setAttribute('aria-label', manual.placeholder);
    hidden.value = '';
    serverNeedsValue = false;
    select.disabled = true;
    select.required = false;
    manual.disabled = true;
    manual.required = false;
    select.classList.add('hidden');
    manual.classList.add('hidden');
    wrapper.classList.toggle('hidden', state === 'hidden');
    if (status) status.textContent = message || '';
    if (state === 'loading') {
        select.classList.remove('hidden');
        select.innerHTML = '<option value="">Loading provider server options...</option>';
        select.disabled = true;
        serverNeedsValue = false;
    } else if (state === 'select') {
        select.classList.remove('hidden');
        select.disabled = false;
        serverNeedsValue = true;
    } else if (state === 'manual') {
        manual.classList.remove('hidden');
        manual.disabled = false;
        serverNeedsValue = true;
    }
}

function sftJumpToAccountInfo() {
    // Package picked -> bring the UID / server / name fields into view so nobody has to hunt for them.
    var target = document.getElementById('account-fields');
    if (!target || target.classList.contains('hidden')) target = document.getElementById('account-info-empty');
    var box = target && (target.closest('.glass') || target);
    if (!box) return;
    var top = box.getBoundingClientRect().top + (window.pageYOffset || 0) - 70;
    window.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
    setTimeout(function () {
        var f = ['game-player-id','server-id-field','char-name-field'].map(function (id) { return document.getElementById(id); }).filter(function (x) { return x && !x.disabled && x.offsetParent !== null; })[0];
        if (f && !f.value) { try { f.focus({ preventScroll: true }); } catch (e) { f.focus(); } }
    }, 450);
}
function stockNotify(btn, productId) {
    if (!btn || btn.dataset.subscribed === '1') return;
    btn.disabled = true;
    var fd = new FormData(); fd.append('csrf_token', '<?= csrf_token() ?>'); fd.append('product_id', productId);
    fetch('stock-notify.php', {method:'POST', body:fd, headers:{'Accept':'application/json'}}).then(function(r){return r.json();}).then(function(x){
        if (!x.ok) throw new Error(x.error || 'Could not subscribe');
        btn.dataset.subscribed='1'; btn.classList.remove('text-amber-700'); btn.classList.add('text-emerald-600');
        btn.innerHTML='<i class="fas fa-check mr-1"></i>You\'ll be notified';
    }).catch(function(e){ btn.disabled=false; if (window.Swal) Swal.fire('Notify Me', e.message, 'error'); else alert(e.message); });
}

function selectProduct(el, productId, price, fromUser) {
    document.querySelectorAll('.product-card').forEach(c => c.classList.remove('selected'));
    el.classList.add('selected');
    selectedProductId = productId;
    selectedPrice = price;
    resetCoupon();
    updateOrderSummary();
    document.getElementById('selected-product-id').value = productId;
    updateGatewayPriceHint();
    if (document.getElementById('selected-payment').value === 'squad') updateSquadHint();
    const friendBtn = document.getElementById('friendpay-btn');
    if (friendBtn) friendBtn.classList.remove('hidden');
    const friendNote = document.getElementById('friendpay-note');
    if (friendNote) friendNote.classList.remove('hidden');
    const friendRes = document.getElementById('friendpay-result');
    if (friendRes) friendRes.classList.add('hidden');
    const giftBtn = document.getElementById('gift-btn');
    if (giftBtn) giftBtn.classList.remove('hidden');
    const giftNoteBox = document.getElementById('gift-note');
    if (giftNoteBox) giftNoteBox.classList.remove('hidden');
    const giftResult = document.getElementById('gift-result');
    if (giftResult) giftResult.classList.add('hidden');

    const summaryBox = document.getElementById('selected-package-summary');
    if (summaryBox) {
        const nameEl = el.querySelector('.product-card-name');
        const packEl = el.querySelector('.product-card-pack');
        const packText = packEl ? packEl.textContent.trim() : '';
        const nameText = (nameEl ? (nameEl.getAttribute('title') || nameEl.textContent).trim() : '') + (packText ? ' — ' + packText : '');
        document.getElementById('summary-package-name').textContent = nameText;
        const priceEl = document.getElementById('summary-package-price');
        priceEl.setAttribute('data-bdt', price);
        if (window.SFT_apply_currency) window.SFT_apply_currency(summaryBox);
        summaryBox.classList.remove('hidden');
        const barName = document.getElementById('buy-bar-name');
        if (barName) barName.textContent = nameText;
    }
    const otherEmpty = document.getElementById('other-ways-empty');
    if (otherEmpty) otherEmpty.classList.add('hidden');
    const notesBox = document.getElementById('other-ways-notes');
    if (notesBox) notesBox.classList.remove('hidden');

    const readData = (name, fallback = '') => el.getAttribute('data-' + name) || fallback;
    const requiresUser = readData('requires-user') === '1';
    const requiresServer = readData('requires-server') === '1';
    const requiresChar = readData('requires-char') === '1';
    setAccountField('user-id-wrap', 'game-player-id', 'user-id-label', requiresUser, readData('user-label'), readData('user-placeholder'));
    setAccountField('char-name-wrap', 'char-name-field', 'char-name-label', requiresChar, readData('char-label'), readData('char-placeholder'));

    const serverLabel = readData('server-label', 'Server / Zone ID');
    const serverPlaceholder = readData('server-placeholder', 'Select or enter Server / Zone ID');
    setServerFieldState(requiresServer ? 'loading' : 'hidden', serverLabel, serverPlaceholder, requiresServer ? 'Checking provider server list...' : '');
    refreshAccountFieldsVisibility(requiresUser, requiresChar, requiresServer);
    if (fromUser && (requiresUser || requiresServer || requiresChar)) {
        const infoCard = document.getElementById('account-card');
        if (infoCard) setTimeout(() => infoCard.scrollIntoView({behavior: 'smooth', block: 'start'}), 80);
    }

    const gamecode = document.getElementById('topup-form').getAttribute('data-gamecode') || '';
    const isFreeFire = <?= $uid_check_enabled ? 'true' : 'false' ?>; // UID check available for this game (set in Admin > UID Checker API)
    
    const checkBtn = document.getElementById('check-uid-btn');
    const checkResult = document.getElementById('uid-check-result');
    if (checkBtn) {
        checkBtn.classList.toggle('hidden', !(requiresUser && isFreeFire));
        checkResult.classList.add('hidden');
        checkResult.innerHTML = '';
    }

    const requestToken = ++serverRequestToken;
    const serverField = document.getElementById('server-id-field');
    const serverValue = document.getElementById('server-id-value');
    const manualServerField = document.getElementById('server-id-manual-field');
    if (serverField && serverValue && manualServerField && requiresServer) {
        fetch('server-options.php?gamecode=' + encodeURIComponent(gamecode), {headers: {'Accept': 'application/json'}})
            .then(r => r.json()).then(payload => {
                if (requestToken !== serverRequestToken) return;
                const options = Array.isArray(payload.servers) ? payload.servers.filter(server => server && String(server.value || '').trim() !== '') : [];
                if (options.length) {
                    setServerFieldState('select', serverLabel, serverPlaceholder, 'Select a server supplied by the provider.');
                    serverField.innerHTML = '<option value="">Select Server / Zone</option>';
                    options.forEach(server => {
                        const option = document.createElement('option');
                        option.value = String(server.value || '');
                        option.textContent = String(server.label || server.value || '');
                        serverField.appendChild(option);
                    });
                    refreshAccountFieldsVisibility(requiresUser, requiresChar, true);
                } else if (requiresServer) {
                    setServerFieldState('manual', serverLabel, serverPlaceholder, 'Provider list unavailable; enter the server value manually.');
                    refreshAccountFieldsVisibility(requiresUser, requiresChar, true);
                } else {
                    setServerFieldState('hidden', serverLabel, serverPlaceholder, '');
                    refreshAccountFieldsVisibility(requiresUser, requiresChar, false);
                }
            }).catch(() => {
                if (requestToken !== serverRequestToken) return;
                if (requiresServer) {
                    setServerFieldState('manual', serverLabel, serverPlaceholder, 'Provider list could not be loaded; enter the server value manually.');
                    refreshAccountFieldsVisibility(requiresUser, requiresChar, true);
                } else {
                    setServerFieldState('hidden', serverLabel, serverPlaceholder, '');
                    refreshAccountFieldsVisibility(requiresUser, requiresChar, false);
                }
            });
    }

    if (serverField) serverField.onchange = function() {
        serverValue.value = serverField.value || '';
    };
    if (fromUser) sftJumpToAccountInfo();
    if (manualServerField) manualServerField.oninput = function() {
        serverValue.value = manualServerField.value.trim();
    };
}

// Bind package cards from JavaScript instead of relying only on inline onclick
// attributes. This survives the site's PJAX swaps and makes keyboard/touch
// activation consistent even when another overlay or script is present.
function bindProductCards() {
    document.querySelectorAll('#products-grid .product-card[data-product-id]').forEach(function(card) {
        if (card.dataset.selectBound === '1') return;
        var choose = function() {
            selectProduct(card, Number(card.getAttribute('data-product-id') || 0), Number(card.getAttribute('data-product-price') || 0), true);
        };
        card.addEventListener('click', function(e) {
            if (e.target.closest && e.target.closest('.wishlist-heart-btn')) return;
            choose();
        });
        card.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); choose(); }
        });
        card.dataset.selectBound = '1';
    });
}
bindProductCards();

document.querySelectorAll('[data-group-filter]').forEach(function(chip) {
    chip.addEventListener('click', function() {
        document.querySelectorAll('[data-group-filter]').forEach(c => c.classList.remove('active'));
        chip.classList.add('active');
        var group = chip.getAttribute('data-group-filter');
        document.querySelectorAll('#products-grid .product-card').forEach(function(card) {
            var show = !group || card.getAttribute('data-group') === group;
            card.style.display = show ? '' : 'none';
        });
    });
});

function selectPayment(method) {
    document.querySelectorAll('.pay-option-card').forEach(c => c.classList.remove('selected'));
    document.getElementById('opt-' + method).classList.add('selected');
    document.getElementById('selected-payment').value = method;
    const currencyBox = document.getElementById('gateway-currency-options');
    if (currencyBox) currencyBox.classList.toggle('hidden', method !== 'gateway');
    const squadBox = document.getElementById('squad-select-box');
    if (squadBox) squadBox.classList.toggle('hidden', method !== 'squad');
    if (method === 'squad') updateSquadHint();
    updateGatewayPriceHint();
}

function updateSquadHint() {
    const sel = document.getElementById('squad-select');
    const hint = document.getElementById('squad-hint');
    if (!sel || !hint) return;
    const opt = sel.options[sel.selectedIndex];
    const bal = opt ? parseFloat(opt.getAttribute('data-balance') || '0') : 0;
    if (!selectedPrice) { hint.textContent = 'Squad balance: ' + (window.SFT_fmt ? window.SFT_fmt(bal) : '৳' + bal.toFixed(2)); hint.style.color = ''; return; }
    if (bal < selectedPrice) { const F = window.SFT_fmt || ((n) => '৳' + Number(n).toFixed(2)); hint.textContent = 'Not enough in this squad (' + F(bal) + ' < ' + F(selectedPrice) + '). Ask a teammate to add money first.'; hint.style.color = '#e11d48'; }
    else { const F = window.SFT_fmt || ((n) => '৳' + Number(n).toFixed(2)); hint.textContent = F(selectedPrice) + ' will be taken from the squad (balance ' + F(bal) + ').'; hint.style.color = ''; }
}

function selectGatewayCurrency(currency) {
    selectedGatewayCurrency = ['BDT','USDT'].includes(currency) ? currency : 'BDT';
    try { localStorage.setItem('sft_currency', selectedGatewayCurrency); } catch (e) {}
    document.getElementById('selected-payment-currency').value = selectedGatewayCurrency;
    document.querySelectorAll('.gateway-currency-btn').forEach(button => {
        const active = button.id === 'currency-' + selectedGatewayCurrency.toLowerCase();
        button.classList.toggle('border-violet-400', active);
        button.classList.toggle('bg-violet-50', active);
        button.classList.toggle('text-violet-700', active);
        button.classList.toggle('border-slate-200', !active);
        button.classList.toggle('bg-white', !active);
        button.classList.toggle('text-slate-600', !active);
    });
    updateGatewayPriceHint();
    // keep header switch + every price on the page in sync with this choice
    if (window.SFT_apply_currency) window.SFT_apply_currency(document);
}

function updateGatewayPriceHint() {
    const hint = document.getElementById('gateway-price-hint');
    if (!hint || !selectedPrice) return;
    const rate = selectedGatewayCurrency === 'USDT' ? usdtRate : 1;
    const symbol = selectedGatewayCurrency === 'USDT' ? '₮' : '৳';
    const display = symbol + (selectedPrice / rate).toFixed(2) + ' ' + selectedGatewayCurrency;
    hint.textContent = 'Gateway charge: ' + display + ' · 1 USDT = ৳' + usdtRate.toFixed(4);
}

const topupForm = document.getElementById('topup-form');
selectGatewayCurrency(selectedGatewayCurrency);
document.addEventListener('sft:currency-change', function () { try { updateOrderSummary(); } catch (e) {} });
document.addEventListener('sft:currency-change', function (e) {
    var c = e && e.detail && e.detail.currency;
    if (['BDT','USDT'].includes(c) && c !== selectedGatewayCurrency) selectGatewayCurrency(c);
});

const checkBtn = document.getElementById('check-uid-btn');
if (checkBtn) {
    checkBtn.addEventListener('click', function() {
        const uid = document.getElementById('game-player-id').value.trim();
        const gamecode = document.getElementById('topup-form').getAttribute('data-gamecode') || '';
        const resultDiv = document.getElementById('uid-check-result');
        const csrf = document.querySelector('input[name="csrf_token"]').value;
        
        if (!uid) {
            Swal.fire('Error', 'Please enter a UID first', 'error');
            return;
        }
        
        checkBtn.disabled = true;
        checkBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
        resultDiv.classList.remove('hidden');
        resultDiv.innerHTML = '<span class="text-slate-500"><i class="fas fa-circle-notch fa-spin mr-1"></i> Checking...</span>';
        
        const formData = new FormData();
        formData.append('uid', uid);
        formData.append('gamecode', gamecode);
        formData.append('service_name', <?= json_encode((string)($service['name'] ?? '')) ?>);
        const srvEl = document.getElementById('server-id-value');
        formData.append('server', srvEl ? srvEl.value : '');
        formData.append('csrf_token', csrf);
        
        fetch('ajax-check-uid.php', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            checkBtn.disabled = false;
            checkBtn.innerHTML = 'Check';
            
            if (data.success) {
                resultDiv.textContent = '';
                const ok = document.createElement('div');
                ok.className = 'flex items-center gap-2 text-emerald-600';
                const icon = document.createElement('i');
                icon.className = 'fas fa-check-circle';
                const details = document.createElement('div');
                const name = document.createElement('div');
                name.className = 'font-bold';
                name.textContent = 'Name: ' + (data.nickname || 'Unknown');
                const region = document.createElement('div');
                region.className = 'text-[10px] text-slate-500';
                region.textContent = 'Region: ' + (data.region || 'Unknown');
                details.appendChild(name);
                details.appendChild(region);
                ok.appendChild(icon);
                ok.appendChild(details);
                resultDiv.appendChild(ok);
            } else {
                resultDiv.textContent = '';
                const error = document.createElement('div');
                error.className = 'flex items-center gap-2 text-rose-500';
                const icon = document.createElement('i');
                icon.className = 'fas fa-circle-exclamation';
                const text = document.createElement('span');
                text.textContent = data.message || 'UID verification unavailable';
                error.appendChild(icon);
                error.appendChild(text);
                resultDiv.appendChild(error);
            }
        })
        .catch(err => {
            checkBtn.disabled = false;
            checkBtn.innerHTML = 'Check';
            resultDiv.textContent = '';
            const error = document.createElement('div');
            error.className = 'flex items-center gap-2 text-rose-500';
            const icon = document.createElement('i');
            icon.className = 'fas fa-circle-exclamation';
            const text = document.createElement('span');
            text.textContent = 'Verification service unavailable';
            error.appendChild(icon);
            error.appendChild(text);
            resultDiv.appendChild(error);
        });
    });
}


// Auto UID check: typing a full UID checks the player name by itself (debounced).
(function(){
    const input = document.getElementById('game-player-id');
    if (!input || !checkBtn) return;
    let t = null, last = '';
    input.addEventListener('input', function(){
        clearTimeout(t);
        const uid = input.value.trim();
        if (!/^\d{6,}$/.test(uid) || uid === last || checkBtn.classList.contains('hidden')) return;
        t = setTimeout(function(){ last = uid; checkBtn.click(); }, 900);
    });
})();

topupForm.addEventListener('submit', function(e) {
    if (serverNeedsValue && !document.getElementById('server-id-value').value.trim()) {
        e.preventDefault();
        Swal.fire('Select Server', 'Please select or enter the server/zone supplied by the provider.', 'warning');
        return;
    }
    if (!selectedProductId) {
        e.preventDefault();
        Swal.fire('Select Package', 'Please select a package first.', 'warning');
        return;
    }
    <?php if (!$user): ?>
    e.preventDefault();
    Swal.fire({
        title: 'Login Required',
        text: 'Please login to place an order.',
        icon: 'info',
        confirmButtonText: 'Login',
        showCancelButton: true,
        cancelButtonText: 'Back to Games'
    }).then((result) => {
        if (result.isConfirmed) window.location.href = 'login.php';
        else if (result.dismiss === Swal.DismissReason.cancel) goBackToGames();
    });
    <?php endif; ?>
});

topupForm.addEventListener('submit', function(e) {
    if (e.defaultPrevented || topupForm.querySelector(':invalid')) return;
    document.getElementById('buy-btn-label').classList.add('hidden');
    document.getElementById('buy-btn-spinner').classList.remove('hidden');
    document.getElementById('buy-btn').setAttribute('disabled', 'disabled');
    setTimeout(function () {
        document.getElementById('order-overlay').classList.remove('hidden');
        document.getElementById('order-overlay').classList.add('flex');
    }, 300);
});

// ===== Wishlist heart toggle =====
function toggleWishlist(btn, productId) {
    const icon = btn.querySelector('i');
    const wasActive = btn.classList.contains('active');
    fetch('wishlist-toggle.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
        body: 'product_id=' + productId + '&action=' + (wasActive ? 'remove' : 'add')
    }).then(r => r.json()).then(data => {
        if (!data.success) return;
        btn.classList.toggle('active', data.active);
        icon.classList.toggle('fas', data.active);
        icon.classList.toggle('far', !data.active);
        btn.classList.add('bump');
        setTimeout(() => btn.classList.remove('bump'), 350);
    }).catch(() => {});
}

// ===== Coupon =====
let appliedCouponDiscount = 0;
function resetCoupon() {
    appliedCouponDiscount = 0;
    // The coupon block renders only for logged-in users; guests have no
    // #coupon-code-hidden element. Without this guard, selecting any
    // package threw a TypeError here and the account-info fields never
    // rendered for logged-out visitors.
    const hidden = document.getElementById('coupon-code-hidden');
    if (hidden) hidden.value = '';
    const msg = document.getElementById('coupon-msg');
    if (msg) { msg.textContent = ''; msg.className = 'text-[11px] mt-1.5'; }
}
function updateBuyBar() {
    const t = document.getElementById('buy-bar-total');
    if (!t) return;
    const F = window.SFT_fmt || function (n) { return '৳' + Number(n).toFixed(2); };
    t.textContent = selectedPrice ? F(Math.max(0, selectedPrice - (typeof appliedCouponDiscount !== 'undefined' ? appliedCouponDiscount : 0))) : '';
}
function updateOrderSummary() {
    updateBuyBar();
    const box = document.getElementById('order-summary');
    if (!box) return;
    if (!selectedPrice) { box.classList.add('hidden'); return; }
    box.classList.remove('hidden');
    const payable = Math.max(0, selectedPrice - appliedCouponDiscount);
    const F = window.SFT_fmt || function (n) { return '৳' + Number(n).toFixed(2); };
    document.getElementById('summary-subtotal').textContent = F(selectedPrice);
    document.getElementById('summary-discount').textContent = '-' + F(appliedCouponDiscount);
    document.getElementById('summary-total').textContent = F(payable);
}
function applyCoupon() {
    var cd = document.getElementById("coupon-details"); if (cd) cd.open = true;
    const input = document.getElementById('coupon-input');
    const msg = document.getElementById('coupon-msg');
    const code = (input.value || '').trim();
    if (!selectedProductId) { msg.textContent = 'Please select a package first.'; msg.className = 'text-[11px] mt-1.5 text-rose-500'; return; }
    if (!code) return;
    msg.textContent = 'Verifying…'; msg.className = 'text-[11px] mt-1.5 text-slate-400';
    fetch('apply-coupon.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
        body: 'context=order&code=' + encodeURIComponent(code) + '&amount=' + encodeURIComponent(selectedPrice)
    }).then(r => r.json()).then(data => {
        if (data.valid) {
            appliedCouponDiscount = parseFloat(data.discount) || 0;
            document.getElementById('coupon-code-hidden').value = code.toUpperCase();
            msg.textContent = data.message; msg.className = 'text-[11px] mt-1.5 text-emerald-600 font-bold';
        } else {
            appliedCouponDiscount = 0;
            document.getElementById('coupon-code-hidden').value = '';
            msg.textContent = data.message || 'Could not apply coupon.'; msg.className = 'text-[11px] mt-1.5 text-rose-500';
        }
        updateOrderSummary();
    }).catch(() => { msg.textContent = 'Something went wrong, please try again.'; msg.className = 'text-[11px] mt-1.5 text-rose-500'; });
}

// ===== 9. Saved Player IDs — tap a chip to fill the form =====
function fillAccountFrom(playerId, serverId, charName) {
    var pf = document.getElementById('game-player-id');
    if (pf) pf.value = playerId || '';
    var cf = document.getElementById('char-name-field');
    if (cf) cf.value = charName || '';
    if (serverId) {
        var tries = 0;
        var iv = setInterval(function () {
            tries++;
            var select = document.getElementById('server-id-field');
            var manual = document.getElementById('server-id-manual-field');
            var hidden = document.getElementById('server-id-value');
            var filled = false;
            if (select && !select.disabled && !select.classList.contains('hidden')) {
                for (var i = 0; i < select.options.length; i++) {
                    if (select.options[i].value === serverId) { select.value = serverId; hidden.value = serverId; filled = true; break; }
                }
            }
            if (!filled && manual && !manual.disabled && !manual.classList.contains('hidden')) {
                manual.value = serverId; hidden.value = serverId; filled = true;
            }
            if (filled || tries > 25) clearInterval(iv); // ~5s max wait for the provider server list
        }, 200);
    }
}
document.querySelectorAll('.saved-id-chip').forEach(function (chip) {
    chip.addEventListener('click', function (e) {
        if (e.target.classList.contains('saved-id-x')) return;
        if (!selectedProductId) { Swal.fire('Select a Package First', 'Please choose a package, then tap the saved ID again.', 'info'); return; }
        document.querySelectorAll('.saved-id-chip').forEach(function (c) { c.classList.remove('picked'); });
        chip.classList.add('picked');
        fillAccountFrom(chip.getAttribute('data-player'), chip.getAttribute('data-server'), chip.getAttribute('data-char'));
    });
});
document.querySelectorAll('.saved-id-x').forEach(function (x) {
    x.addEventListener('click', function (e) {
        e.stopPropagation();
        var id = x.getAttribute('data-del-id');
        Swal.fire({ title: 'Remove this saved ID?', icon: 'question', showCancelButton: true, confirmButtonText: 'Remove' }).then(function (res) {
            if (!res.isConfirmed) return;
            fetch('delete-saved-id.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
                body: 'csrf_token=<?= urlencode(csrf_token()) ?>&id=' + encodeURIComponent(id)
            }).then(function () { x.closest('.saved-id-chip').remove(); }).catch(function () {});
        });
    });
});

<?php if ($reorder): ?>
// ===== 9. One-Tap Reorder — auto-select the same package & fill the same ID =====
(function () {
    var card = document.querySelector('.product-card[data-product-id="<?= (int)$reorder['product_id'] ?>"]');
    if (card) card.click();
    fillAccountFrom(<?= json_encode($reorder['player_id']) ?>, <?= json_encode($reorder['server_id']) ?>, <?= json_encode($reorder['char_name']) ?>);
    setTimeout(function () {
        var banner = document.getElementById('reorder-banner');
        if (banner) banner.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }, 300);
})();
<?php endif; ?>

// Copy that also works on plain-http pages / in-app browsers where navigator.clipboard is missing.
function sftCopyText(text, inputEl, done) {
    var legacy = function () {
        var ok = false;
        try {
            var el = inputEl || document.createElement('textarea');
            if (!inputEl) { el.value = text; el.style.position = 'fixed'; el.style.opacity = '0'; document.body.appendChild(el); }
            el.focus(); el.select(); el.setSelectionRange(0, 99999);
            ok = document.execCommand('copy');
            if (!inputEl) document.body.removeChild(el);
        } catch (e) { ok = false; }
        done(ok);
    };
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(function () { done(true); }, legacy);
    } else { legacy(); }
}
window.sftCopyText = sftCopyText;

// ===== 1. Ask a friend to pay =====
var friendBtnEl = document.getElementById('friendpay-btn');
if (friendBtnEl) {
    friendBtnEl.addEventListener('click', function () {
        if (!selectedProductId) { Swal.fire('Select a Package', 'Please select a package first.', 'warning'); return; }
        if (typeof serverNeedsValue !== 'undefined' && serverNeedsValue && !document.getElementById('server-id-value').value.trim()) { Swal.fire('Select Server', 'Please select or enter the server/zone first.', 'warning'); return; }
        if (!topupForm.checkValidity()) { topupForm.reportValidity(); return; }
        var fd = new URLSearchParams(new FormData(topupForm));
        fd.set('note', (document.getElementById('friendpay-note') || { value: '' }).value);
        friendBtnEl.classList.add('is-loading');
        friendBtnEl.setAttribute('disabled', 'disabled');
        document.getElementById('friendpay-label').classList.add('hidden');
        document.getElementById('friendpay-spinner').classList.remove('hidden');
        function reset() {
            friendBtnEl.classList.remove('is-loading');
            friendBtnEl.removeAttribute('disabled');
            document.getElementById('friendpay-label').classList.remove('hidden');
            document.getElementById('friendpay-spinner').classList.add('hidden');
        }
        fetch('pay-request-create.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' }, body: fd.toString() })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                reset();
                if (!data.success) { Swal.fire('লিংক বানানো যায়নি', data.message || 'আবার চেষ্টা করুন।', 'error'); return; }
                var pkgEl = document.getElementById('summary-package-name');
                var pkg = pkgEl ? pkgEl.textContent.trim() : '';
                var msg = 'ভাই, আমার ' + <?= json_encode((string)$service['name']) ?> + (pkg ? ' (' + pkg + ')' : '') + ' কেনার জন্য ৳' + Number(data.amount).toFixed(0) + ' পেমেন্ট করে দিবি? এই লিংকে ঢুকে bKash/Nagad দিয়ে পে করলেই হবে, লগইন লাগবে না: ' + data.link;
                document.getElementById('friendpay-link').value = data.link;
                document.getElementById('friendpay-wa').href = 'https://wa.me/?text=' + encodeURIComponent(msg);
                document.getElementById('friendpay-ms').href = 'fb-messenger://share/?link=' + encodeURIComponent(data.link);
                document.getElementById('friendpay-info').innerHTML = 'দাম ' + (window.SFT_fmt ? window.SFT_fmt(data.amount) : '৳' + Number(data.amount).toFixed(2)) + ' এখনকার মতো আটকানো আছে। লিংকটি ' + data.expires_hours + ' ঘণ্টা চলবে। বন্ধু পে করলে অর্ডার নিজে থেকে প্রসেস হবে। <a href="pay-requests.php" class="underline font-semibold">আমার লিংকগুলো</a>';
                document.getElementById('friendpay-result').classList.remove('hidden');
                document.getElementById('friendpay-result').scrollIntoView({ behavior: 'smooth', block: 'center' });
            })
            .catch(function () { reset(); Swal.fire('Network Error', 'Please try again.', 'error'); });
    });
    var friendCopy = document.getElementById('friendpay-copy');
    if (friendCopy) friendCopy.addEventListener('click', function () {
        var input = document.getElementById('friendpay-link');
        sftCopyText(input.value, input, function (ok) {
            friendCopy.textContent = ok ? 'Copied!' : 'Press & hold to copy';
            setTimeout(function () { friendCopy.textContent = 'Copy'; }, 1800);
        });
    });
}

// ===== 5. Gift Link =====
var giftBtnEl = document.getElementById('gift-btn');
if (giftBtnEl) {
    var giftModal = document.getElementById('gift-occasion-modal');
    var giftTypeEl = document.getElementById('gift-type');
    var giftModalNote = document.getElementById('gift-modal-note');
    var giftNoteEl = document.getElementById('gift-note');
    var openGiftModal = function () {
        if (!selectedProductId) { Swal.fire('Select a Package', 'Please select a package first.', 'warning'); return; }
        giftModal.classList.remove('hidden'); giftModal.classList.add('flex');
    };
    var closeGiftModal = function () { giftModal.classList.add('hidden'); giftModal.classList.remove('flex'); };
    giftBtnEl.addEventListener('click', openGiftModal);
    document.getElementById('gift-modal-close').addEventListener('click', closeGiftModal);
    document.getElementById('gift-modal-cancel').addEventListener('click', closeGiftModal);
    giftModal.addEventListener('click', function (e) { if (e.target === giftModal) closeGiftModal(); });
    document.querySelectorAll('.gift-occasion-option').forEach(function (option) {
        option.addEventListener('click', function () {
            document.querySelectorAll('.gift-occasion-option').forEach(function (o) { o.classList.remove('border-fuchsia-500', 'bg-fuchsia-50', 'text-fuchsia-700'); o.classList.add('border-slate-200', 'text-slate-600'); });
            option.classList.remove('border-slate-200', 'text-slate-600'); option.classList.add('border-fuchsia-500', 'bg-fuchsia-50', 'text-fuchsia-700');
            giftTypeEl.value = option.getAttribute('data-gift-type') || 'custom';
            giftModalNote.value = option.getAttribute('data-gift-message') || '';
        });
    });
    document.getElementById('gift-modal-create').addEventListener('click', function () {
        if (!selectedProductId) { closeGiftModal(); Swal.fire('Select a Package', 'Please select a package first.', 'warning'); return; }
        if (giftNoteEl) giftNoteEl.value = giftModalNote.value.trim();
        var createBtn = this;
        createBtn.disabled = true; createBtn.innerHTML = '<i class="fas fa-circle-notch fa-spin mr-1"></i> তৈরি হচ্ছে…';
        giftBtnEl.classList.add('is-loading');
        giftBtnEl.setAttribute('disabled', 'disabled');
        fetch('gift-create.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: 'csrf_token=<?= urlencode(csrf_token()) ?>&service_id=<?= (int)$service_id ?>&product_id=' + encodeURIComponent(selectedProductId) + '&gift_type=' + encodeURIComponent(giftTypeEl.value) + '&note=' + encodeURIComponent(giftModalNote.value.trim())
        }).then(function (r) { return r.json(); }).then(function (data) {
            giftBtnEl.classList.remove('is-loading');
            giftBtnEl.removeAttribute('disabled');
            createBtn.disabled = false; createBtn.innerHTML = '<i class="fas fa-gift mr-1"></i> Gift Link বানাও';
            if (data.success) {
                closeGiftModal();
                var input = document.getElementById('gift-link-input');
                input.value = data.link;
                var shareMessage = (giftModalNote.value.trim() || 'তোমার জন্য একটি Gift পাঠালাম 🎁') + '\n\n' + data.link;
                var shareEncoded = encodeURIComponent(shareMessage);
                document.getElementById('gift-share-wa').href = 'https://wa.me/?text=' + shareEncoded;
                document.getElementById('gift-share-ms').href = 'https://www.facebook.com/dialog/send?link=' + encodeURIComponent(data.link) + '&redirect_uri=' + encodeURIComponent(window.location.href);
                document.getElementById('gift-share-fb').href = 'https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(data.link);
                document.getElementById('gift-share-tg').href = 'https://t.me/share/url?url=' + encodeURIComponent(data.link) + '&text=' + encodeURIComponent(shareMessage.split('\n\n')[0]);
                document.getElementById('gift-share-sms').href = 'sms:?&body=' + shareEncoded;
                window.sftGiftSharePayload = { title: 'তোমার জন্য Gift 🎁', text: shareMessage, url: data.link };
                var sumEl = document.getElementById('gift-summary');
                var pkgEl = document.getElementById('summary-package-name');
                if (sumEl) sumEl.textContent = '🎁 ' + <?= json_encode((string)$service['name']) ?> + ' — ' + (pkgEl ? pkgEl.textContent.trim() : '') + ' (' + (window.SFT_fmt ? window.SFT_fmt(data.amount) : '৳' + Number(data.amount).toFixed(2)) + '). Your friend will enter their own game ID.';
                document.getElementById('gift-result').classList.remove('hidden');
                document.getElementById('gift-result').scrollIntoView({ behavior: 'smooth', block: 'center' });
            } else {
                Swal.fire('Could not create gift link', data.message || 'Please try again.', 'error');
            }
        }).catch(function () {
            giftBtnEl.classList.remove('is-loading');
            giftBtnEl.removeAttribute('disabled');
            createBtn.disabled = false; createBtn.innerHTML = '<i class="fas fa-gift mr-1"></i> Gift Link বানাও';
            Swal.fire('Network Error', 'Please try again.', 'error');
        });
    });
    var giftCopyBtn = document.getElementById('gift-copy-btn');
    if (giftCopyBtn) giftCopyBtn.addEventListener('click', function () {
        var input = document.getElementById('gift-link-input');
        sftCopyText(input.value, input, function (ok) {
            giftCopyBtn.textContent = ok ? 'Copied!' : 'Press & hold to copy';
            setTimeout(function () { giftCopyBtn.textContent = 'Copy'; }, 1800);
        });
    });
    var nativeShareBtn = document.getElementById('gift-share-native');
    if (nativeShareBtn) nativeShareBtn.addEventListener('click', function () {
        var payload = window.sftGiftSharePayload || { title: 'Gift 🎁', text: 'তোমার জন্য একটি Gift পাঠালাম 🎁', url: document.getElementById('gift-link-input').value };
        if (navigator.share) navigator.share(payload).catch(function () {});
        else if (navigator.clipboard) navigator.clipboard.writeText(payload.text).then(function () { nativeShareBtn.textContent = 'Copied!'; setTimeout(function () { nativeShareBtn.innerHTML = '<i class="fas fa-share-nodes mr-1"></i>More'; }, 1500); });
        else Swal.fire('Share link', payload.url, 'info');
    });
}
</script>

<?php $hide_site_credit = true; require 'includes/footer.php'; ?>
