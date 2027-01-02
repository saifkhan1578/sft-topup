<?php
require 'config.php';
require_login();
$user = get_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $code = trim((string)($_POST['code'] ?? ''));
    if (gift_cancel((int)$user['id'], $code)) {
        flash_set('success', 'Gift cancelled — the amount is back in your wallet.');
    } else {
        flash_set('error', 'Could not cancel this gift (it may already be claimed or expired).');
    }
    redirect('gifts.php');
}

$gifts = gift_list_sent((int)$user['id']);
require 'includes/header.php';
?>
<style>
    .gift-card { position: relative; overflow: visible; } .gift-card .fa-gift{color:#d946ef}
    .gift-card.status-pending { border-left: 3px solid #a855f7; }
    .gift-card.status-claimed { border-left: 3px solid #10b981; }
    .gift-card.status-expired, .gift-card.status-refunded, .gift-card.status-cancelled { border-left: 3px solid #94a3b8; opacity: .85; }
</style>
<section class="animate-fade-in">
    <div class="glass rounded-2xl overflow-hidden mb-4">
        <div class="px-4 py-3.5 border-b border-slate-200">
            <h2 class="text-lg font-display font-bold text-slate-800"><i class="fas fa-gift text-fuchsia-500 mr-1.5"></i>My Gift Links</h2>
            <p class="text-xs text-slate-500">গত ৩০ দিনে পাঠানো gift। কেউ না নিলে ৭ দিন পর টাকা নিজে থেকেই ফেরত আসে।</p>
        </div>
        <div class="divide-y divide-white/5">
            <?php if (empty($gifts)): ?>
            <div class="p-10 text-center">
                <i class="fas fa-gift text-slate-300 text-4xl mb-3"></i>
                <p class="text-slate-500 text-sm">You haven't sent any gifts yet.</p>
                <a href="index.php" class="inline-block mt-3 text-sm font-bold text-violet-600 no-underline">Browse games →</a>
            </div>
            <?php else: ?>
            <?php foreach ($gifts as $g):
                $badge = match($g['status']) {
                    'pending' => ['bg-violet-50 text-violet-600', 'অন্য জন এখনো পায়নি'],
                    'claimed' => ['bg-emerald-50 text-emerald-600', 'Claimed'],
                    'expired' => ['bg-slate-100 text-slate-500', 'পায়নি — টাকা ফেরত'],
                    'refunded' => ['bg-slate-100 text-slate-500', 'Refunded'],
                    'cancelled' => ['bg-slate-100 text-slate-500', 'Cancelled — refunded'],
                    default => ['bg-slate-100 text-slate-500', ucfirst($g['status'])],
                };
                $occasion = match((string)($g['gift_type'] ?? 'custom')) {
                    'birthday' => 'জন্মদিনের Gift',
                    'girlfriend' => 'Special Gift',
                    'friend' => 'বন্ধুর Gift',
                    'puja' => 'পূজার Gift',
                    'diwali' => 'দীপাবলি Gift',
                    'eid' => 'ঈদ Gift',
                    'eid_adha' => 'ঈদুল আযহা Gift',
                    default => 'Custom Gift',
                };
                $link = rtrim(SITE_URL, '/') . '/gift-claim.php?code=' . rawurlencode($g['code']);
            ?>
            <div class="p-4 gift-card status-<?= e($g['status']) ?>">
                <div class="flex justify-between items-start gap-2 mb-1.5">
                    <div class="min-w-0">
                        <p class="font-bold text-slate-700 text-sm truncate"><?= e($g['service_name']) ?> — <?= e($g['product_name']) ?></p>
                        <p class="text-[11px] font-bold text-fuchsia-500 mt-0.5"><i class="fas fa-gift mr-1"></i><?= e($occasion) ?></p>
                        <p class="text-xs text-slate-400"><?= date('d M Y, h:i A', strtotime($g['created_at'])) ?></p>
                    </div>
                    <div class="text-right flex-shrink-0">
                        <p class="font-display font-bold text-slate-700 js-currency-money" data-bdt="<?= e((string)$g['amount_bdt']) ?>">৳<?= number_format((float)$g['amount_bdt'], 2) ?></p>
                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full <?= $badge[0] ?>"><?= e($badge[1]) ?></span>
                    </div>
                </div>
                <?php if ($g['status'] === 'pending'): ?>
                <div class="flex gap-1.5 mt-2">
                    <input type="text" readonly value="<?= e($link) ?>" class="flex-1 min-w-0 text-[11px] border border-slate-200 rounded-lg px-2 py-1.5 bg-slate-50">
                    <button type="button" class="gift-copy-link px-3 rounded-lg bg-violet-600 text-white text-xs font-bold" data-link="<?= e($link) ?>">Copy</button>
                    <form method="POST" onsubmit="return confirm('Cancel this gift and refund it to your wallet?')">
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="code" value="<?= e($g['code']) ?>">
                        <button type="submit" class="px-3 rounded-lg bg-rose-50 text-rose-600 text-xs font-bold">Cancel</button>
                    </form>
                </div>
                <p class="text-[10px] text-slate-400 mt-1.5">Expires <?= date('d M, h:i A', strtotime($g['expires_at'])) ?></p>
                <?php elseif ($g['status'] === 'claimed'): ?>
                <p class="text-[11px] text-emerald-600 mt-1.5"><i class="fas fa-circle-check mr-1"></i>Claimed on <?= date('d M Y, h:i A', strtotime($g['claimed_at'])) ?></p>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</section>
<script>
document.querySelectorAll('.gift-copy-link').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var link = btn.getAttribute('data-link');
        var input = btn.parentNode.querySelector('input[type=text]');
        var finish = function (ok) {
            btn.textContent = ok ? 'Copied!' : 'Press & hold to copy';
            setTimeout(function () { btn.textContent = 'Copy'; }, 1800);
        };
        var legacy = function () {
            var ok = false;
            try { input.focus(); input.select(); input.setSelectionRange(0, 99999); ok = document.execCommand('copy'); } catch (e) {}
            finish(ok);
        };
        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(link).then(function () { finish(true); }, legacy);
        else legacy();
    });
});
</script>
<?php require 'includes/footer.php'; ?>
