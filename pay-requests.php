<?php
require 'config.php';
require_login();
$user = get_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (($_POST['action'] ?? '') === 'cancel') {
        $ok = pay_request_cancel((int)$user['id'], (string)($_POST['code'] ?? ''));
        flash_set($ok ? 'success' : 'error', $ok ? 'অনুরোধটি বাতিল করা হয়েছে।' : 'এটা এখন বাতিল করা যাচ্ছে না (হয়তো কেউ পেমেন্ট করছে বা আগেই শেষ হয়ে গেছে)।');
    }
    redirect('pay-requests.php');
}

$requests = pay_request_list((int)$user['id']);
$status_meta = [
    'open'      => ['অপেক্ষায়', 'open', 'fa-hourglass-half'],
    'paying'    => ['পেমেন্ট চলছে', 'paying', 'fa-spinner'],
    'paid'      => ['পেমেন্ট হয়েছে', 'paid', 'fa-circle-check'],
    'expired'   => ['মেয়াদ শেষ', 'expired', 'fa-clock'],
    'cancelled' => ['বাতিল', 'cancelled', 'fa-circle-xmark'],
];

require 'includes/header.php';
?>
<link rel="stylesheet" href="assets/sft-premium.css?v=9">
<section class="animate-fade-in pr-page">
    <div class="pr-hero">
        <div class="pr-hero-top">
            <div><span class="pr-hero-kicker">FRIEND-POWERED CHECKOUT</span><h1>Ask a Friend to Pay</h1><p>নিজের অর্ডারের payment link বন্ধুকে পাঠাও—সে pay করলেই অর্ডার এগিয়ে যাবে।</p></div>
            <span class="pr-hero-icon" aria-hidden="true"><i class="fas fa-hand-holding-heart"></i></span>
        </div>
        <div class="pr-how" aria-label="কীভাবে কাজ করে">
            <span><b>১ · বেছে নাও</b>প্যাকেজ ও player ID</span>
            <span><b>২ · শেয়ার করো</b>বন্ধুকে payment link</span>
            <span><b>৩ · সম্পন্ন</b>payment হলে অর্ডার</span>
        </div>
        <a href="index.php" class="pr-new-link"><i class="fas fa-plus"></i> নতুন payment link তৈরি করো <i class="fas fa-arrow-right"></i></a>
    </div>

    <?php if (empty($requests)): ?>
    <div class="pr-empty">
        <span class="pr-empty-icon"><i class="fas fa-link"></i></span>
        <h2>এখনো কোনো payment link নেই</h2>
        <p>প্যাকেজ বেছে checkout-এ “বন্ধুকে পে করতে বলো” অপশন নিলে তোমার share করার link এখানে দেখা যাবে।</p>
        <a href="index.php" class="pm-btn wl-empty-btn"><i class="fas fa-gamepad"></i> প্যাকেজ বেছে নাও</a>
    </div>
    <?php else: ?>
    <div class="wl-section-head">
        <div><span class="wl-section-kicker">তোমার payment request</span><h2>শেয়ার করা লিংক</h2></div>
        <span class="wl-count"><?= count($requests) ?> <small>লিংক</small></span>
    </div>
    <div class="pr-list">
        <?php foreach ($requests as $r):
            $label = sft_package_display_name((string)$r['service_name'], '', (string)$r['product_name'], (string)($r['provider_pack'] ?? ''));
            [$st_text, $st_cls, $st_icon] = $status_meta[$r['status']] ?? [$r['status'], 'expired', 'fa-circle-info'];
            $link = pay_request_link((string)$r['code']);
            $msg = 'ভাই, আমার ' . $r['service_name'] . ' (' . $label . ') কেনার জন্য ৳' . number_format((float)$r['amount_bdt'], 0) . ' পেমেন্ট করে দিবি? এই লিংকে ঢুকে bKash/Nagad দিয়ে পে করলেই হবে, লগইন লাগবে না: ' . $link;
            $live = in_array($r['status'], ['open', 'paying'], true) && strtotime((string)$r['expires_at']) > time();
        ?>
        <article class="pr-card">
            <div class="pr-card-head">
                <div class="pr-product">
                    <small><i class="fas fa-gamepad"></i> <?= e($r['service_name']) ?></small>
                    <h2><?= e($label) ?></h2>
                    <div class="pr-order"><?= e($r['order_no']) ?> <span aria-hidden="true">·</span> <?= date('d M Y, h:i A', strtotime((string)$r['created_at'])) ?></div>
                </div>
                <div class="pr-total">
                    <strong>৳<?= number_format((float)$r['amount_bdt'], 2) ?></strong>
                    <span class="pr-status <?= e($st_cls) ?>"><i class="fas <?= e($st_icon) ?>"></i> <?= e($st_text) ?></span>
                </div>
            </div>

            <?php if ($r['status'] === 'paid' && !empty($r['payer_name'])): ?>
            <div class="pr-paid-note"><i class="fas fa-heart"></i> <?= e($r['payer_name']) ?> তোমার হয়ে পেমেন্ট করেছেন—ধন্যবাদ!</div>
            <?php endif; ?>

            <?php if ($live): ?>
            <div class="pr-link-panel">
                <label class="pr-link-label" for="pr-link-<?= e((string)$r['code']) ?>">বন্ধুকে পাঠানোর payment link</label>
                <div class="pr-link-row">
                    <input id="pr-link-<?= e((string)$r['code']) ?>" type="text" readonly value="<?= e($link) ?>" onclick="this.select()" aria-label="Payment link">
                    <button type="button" class="pr-copy" onclick="prCopy(this, <?= e(json_encode($link)) ?>)"><i class="fas fa-copy"></i> Copy</button>
                </div>
                <div class="pr-share-actions">
                    <a href="https://wa.me/?text=<?= e(rawurlencode($msg)) ?>" target="_blank" rel="noopener noreferrer" class="pr-wa"><i class="fab fa-whatsapp"></i> WhatsApp</a>
                    <a href="fb-messenger://share/?link=<?= e(rawurlencode($link)) ?>" class="pr-msg"><i class="fab fa-facebook-messenger"></i> Messenger</a>
                    <button type="button" class="pr-native-share" aria-label="আরও share options" onclick="prShare(<?= e(json_encode($msg)) ?>, <?= e(json_encode($link)) ?>)"><i class="fas fa-share-nodes"></i></button>
                </div>
            </div>
            <div class="pr-expiry"><i class="fas fa-clock"></i> মেয়াদ শেষ হবে <?= date('d M, h:i A', strtotime((string)$r['expires_at'])) ?>-এ</div>
            <form method="POST" onsubmit="return confirm('এই payment link বাতিল করবেন?');">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="cancel"><input type="hidden" name="code" value="<?= e($r['code']) ?>">
                <button type="submit" class="pr-cancel"><i class="fas fa-xmark"></i> এই অনুরোধ বাতিল করুন</button>
            </form>
            <?php endif; ?>
        </article>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>
<script>
function prCopy(btn, text) {
    var original = btn.innerHTML;
    function done(ok) { btn.innerHTML = ok ? '<i class="fas fa-check"></i> কপি হয়েছে' : 'আবার চেষ্টা করুন'; setTimeout(function () { btn.innerHTML = original; }, 1600); }
    if (window.sftCopyText) { window.sftCopyText(text, btn.parentElement.querySelector('input'), done); return; }
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(function () { done(true); }, function () { done(false); }); }
    else { var i = btn.parentElement.querySelector('input'); if (i) { i.select(); try { done(document.execCommand('copy')); } catch (e) { done(false); } } else done(false); }
}
function prShare(text, url) {
    if (navigator.share) { navigator.share({ text: text, url: url }).catch(function () {}); }
    else { window.open('https://wa.me/?text=' + encodeURIComponent(text), '_blank', 'noopener'); }
}
</script>
<?php require 'includes/footer.php'; ?>
