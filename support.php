<?php
require 'config.php';

$user = get_user();
$whatsapp = get_setting('whatsapp_link', '#');
$telegram = get_setting('telegram_link', '#');

require 'includes/header.php';
?>

<section class="animate-fade-in">
    <div class="support-hero rounded-3xl p-5 mb-4 overflow-hidden">
        <div class="relative flex items-center gap-4">
            <div class="support-hero-icon"><i class="fas fa-headset"></i></div>
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-white/75 mb-1">Support center</p>
                <h2 class="text-xl font-display font-bold text-white">How can we help?</h2>
                <p class="text-sm text-white/80 mt-1">Fast, friendly help for your orders and wallet.</p>
            </div>
        </div>
        <div class="support-response"><i class="fas fa-clock"></i><span>Typical response time: under 15 minutes</span></div>
    </div>

    <?php if ($user): ?>
    <div class="support-pin-card glass rounded-2xl p-4 mb-4">
        <div class="flex items-center gap-3">
            <span class="support-pin-icon"><i class="fas fa-key"></i></span>
            <div>
                <p class="text-xs text-slate-500">Your support PIN</p>
                <p class="text-lg font-display font-bold grad-text" id="support-pin-value"><?= e($user['support_pin']) ?></p>
            </div>
        </div>
        <button type="button" onclick="copySupportPin(this)" class="copy-pin-btn" aria-label="Copy support PIN"><i class="fas fa-copy"></i><span>Copy</span></button>
    </div>
    <script>
    function copySupportPin(btn) {
        const val = document.getElementById('support-pin-value').textContent.trim();
        navigator.clipboard.writeText(val).then(() => {
            btn.classList.add('copied');
            btn.innerHTML = '<i class="fas fa-check"></i><span>Copied</span>';
            setTimeout(() => { btn.classList.remove('copied'); btn.innerHTML = '<i class="fas fa-copy"></i><span>Copy</span>'; }, 1600);
        });
    }
    </script>
    <?php endif; ?>

    <div class="support-label"><span>Message support</span><small>Only direct help channels are shown here</small></div>
    <div class="space-y-3 mb-5">
        <a href="<?= e($whatsapp) ?>" target="_blank" rel="noopener noreferrer" class="support-channel glass rounded-2xl p-4 no-underline">
            <span class="channel-icon channel-whatsapp"><i class="fab fa-whatsapp"></i></span><span class="flex-1"><strong>WhatsApp</strong><small>Fastest response for urgent order help</small></span><span class="channel-arrow"><i class="fas fa-arrow-up-right-from-square"></i></span>
        </a>
        <a href="<?= e($telegram) ?>" target="_blank" rel="noopener noreferrer" class="support-channel glass rounded-2xl p-4 no-underline">
            <span class="channel-icon channel-telegram"><i class="fab fa-telegram-plane"></i></span><span class="flex-1"><strong>Telegram</strong><small>Order updates and support chat</small></span><span class="channel-arrow"><i class="fas fa-arrow-up-right-from-square"></i></span>
        </a>
    </div>

    <div class="support-label"><span>Before you message</span><small>Help us resolve it faster</small></div>
    <div class="glass rounded-3xl p-4 mb-5">
        <div class="support-check"><span>1</span><p><strong>Order ID</strong><small>Find it in your order history.</small></p></div>
        <div class="support-check"><span>2</span><p><strong>Support PIN</strong><small><?= $user ? 'Your PIN is shown above.' : 'Log in to find your account PIN.' ?></small></p></div>
        <div class="support-check"><span>3</span><p><strong>Short description</strong><small>Add a screenshot or payment reference if available.</small></p></div>
    </div>

    <div class="glass rounded-3xl overflow-hidden mb-4">
        <div class="account-section-title"><div><p class="text-xs text-slate-500 uppercase tracking-[0.14em] font-bold">Quick answers</p><h3 class="font-display font-bold text-slate-800 text-base">Frequently asked questions</h3></div><span class="section-mark"><i class="fas fa-circle-question"></i></span></div>
        <div class="divide-y divide-slate-100">
            <details class="support-faq"><summary>How long does delivery take?<i class="fas fa-chevron-down"></i></summary><p>Most orders are delivered within 1–30 minutes. During high traffic it can take a little longer, and we will keep you updated.</p></details>
            <details class="support-faq"><summary>I entered the wrong Player ID<i class="fas fa-chevron-down"></i></summary><p>Contact us immediately with your Order ID. If the order has not been processed yet, we can try to correct it.</p></details>
            <details class="support-faq"><summary>My payment was deducted but balance did not update<i class="fas fa-chevron-down"></i></summary><p>Send your transaction ID and amount. Our team will verify the payment and assist you as quickly as possible.</p></details>
            <details class="support-faq"><summary>How do I place an order?<i class="fas fa-chevron-down"></i></summary><p>Follow the step-by-step <a href="tutorial.php" class="text-brand font-semibold underline">tutorial guide</a> for ordering and adding money.</p></details>
        </div>
    </div>
</section>

<?php require 'includes/footer.php'; ?>
