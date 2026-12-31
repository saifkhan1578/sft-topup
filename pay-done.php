<?php
// Where a friend lands after paying through a "pay for me" link. The status is read
// from the database (never from the URL), so it can't be faked by editing the link.
require 'config.php';
define('SFT_BASE_HREF', rtrim(SITE_URL, '/') . '/');

$code = (string)($_GET['c'] ?? '');
$pr = pay_request_get_by_code($code);
$paid = $pr && ($pr['status'] === 'paid' || $pr['order_payment_status'] === 'paid');
$requester = $pr ? social_first_name((string)$pr['requester_name']) : '';
$tries = max(0, min(12, (int)($_GET['t'] ?? 0)));
$refresh = $pr && !$paid && $tries < 12;   // gateway confirmation can take a few seconds

require 'includes/header.php';
?>
<?php if ($refresh): ?>
<script>setTimeout(function () { location.replace('pay-done.php?c=<?= e(urlencode($code)) ?>&t=<?= $tries + 1 ?>'); }, 5000);</script>
<?php endif; ?>
<section class="animate-fade-in pt-6">
    <div class="glass rounded-2xl p-8 text-center">
    <?php if (!$pr): ?>
        <i class="fas fa-circle-exclamation text-5xl text-rose-400 mb-3"></i>
        <h2 class="text-xl font-display font-bold text-slate-800 mb-2">লিংকটি পাওয়া যায়নি</h2>
    <?php elseif ($paid): ?>
        <div class="w-20 h-20 rounded-full flex items-center justify-center mx-auto mb-4 bg-emerald-50 pulse-glow"><i class="fas fa-circle-check text-emerald-400 text-4xl"></i></div>
        <h2 class="text-xl font-display font-bold text-slate-800 mb-2">ধন্যবাদ! পেমেন্ট সফল 🎉</h2>
        <p class="text-slate-500 mb-6 text-sm"><?= e($requester) ?>-এর <b><?= e($pr['service_name']) ?></b> টপ-আপ এখন প্রসেস হচ্ছে। আপনার আর কিছু করতে হবে না।</p>
    <?php else: ?>
        <div class="w-20 h-20 rounded-full flex items-center justify-center mx-auto mb-4 bg-amber-50 pulse-glow"><i class="fas fa-clock text-amber-400 text-4xl"></i></div>
        <h2 class="text-xl font-display font-bold text-slate-800 mb-2">পেমেন্ট যাচাই হচ্ছে…</h2>
        <p class="text-slate-500 mb-4 text-sm">টাকা কেটে থাকলে কয়েক সেকেন্ডের মধ্যে এখানে নিশ্চিত হয়ে যাবে। পেজটি নিজে থেকেই আপডেট হবে।</p>
        <p class="text-[11px] text-slate-400 mb-4">অনেকক্ষণ পরও না হলে <a href="support.php" class="font-bold text-emerald-600">Support</a>-এ জানান, সাথে অর্ডার নম্বর: <?= e($pr['order_no']) ?></p>
    <?php endif; ?>
        <div class="space-y-3 mt-2">
            <a href="index.php" class="block w-full btn-glow text-slate-800 font-bold py-3 rounded-xl no-underline"><i class="fas fa-bolt mr-1"></i> নিজের জন্য টপ-আপ করুন</a>
            <?php if (!is_logged_in()): ?><a href="register.php" class="block w-full bg-slate-50 border border-slate-200 text-slate-700 font-bold py-3 rounded-xl hover:bg-slate-100 transition no-underline"><i class="fas fa-user-plus mr-1"></i> ফ্রি অ্যাকাউন্ট খুলুন</a><?php endif; ?>
        </div>
    </div>
    <?php if ($pr && !$paid) echo sft_pay_help_block($pr, $code); ?>
</section>
<?php $hide_site_credit = true; require 'includes/footer.php'; ?>
