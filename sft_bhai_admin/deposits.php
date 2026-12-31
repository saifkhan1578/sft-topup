<?php
require '../config.php';
require_admin();

// Handle manual approval
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['deposit_id'], $_POST['action'])) {
    verify_csrf();
    $deposit_id = (int)$_POST['deposit_id'];
    $action = $_POST['action'];

    $stmt = db()->prepare("SELECT * FROM deposits WHERE id = ?");
    $stmt->execute([$deposit_id]);
    $deposit = $stmt->fetch();

    if ($deposit && $deposit['status'] === 'awaiting_payment') {
        if ($action === 'approve') {
            $txid_in = trim((string)($_POST['txid'] ?? ''));
            $pm = (string)($deposit['pay_method'] ?? '');
            if ($pm === USDT_METHOD) {
                // Manual fallback for on-chain USDT: admin pastes the blockchain TxID (0x + 64 hex).
                $txid_in = strtolower($txid_in);
                if (!preg_match('/^0x[0-9a-f]{64}$/', $txid_in)) {
                    flash_set('error', 'Paste the full TxID (0x followed by 64 letters/numbers) from the blockchain explorer.');
                    redirect('deposits.php');
                }
                $deposit['transaction_id'] = $txid_in;
            }
            $credit_result = credit_deposit_to_wallet($deposit_id, (string)($deposit['transaction_id'] ?? ''));
            if ($credit_result['success']) {
                $deposit_currency = currency_name((string)($deposit['currency'] ?? 'BDT'));
                $credit_bdt = (float)($credit_result['credit_bdt'] ?? $deposit['amount_bdt'] ?? $deposit['amount']);
                flash_set('success', "Deposit #$deposit_id approved! " . money((float)$deposit['amount'], $deposit_currency) . " received; ৳" . number_format($credit_bdt, 2) . " added to wallet.");
            } else { flash_set('error', "Error: " . ($credit_result['message'] ?? 'Deposit could not be approved.')); }
        } elseif ($action === 'reject') {
            $stmt = db()->prepare("UPDATE deposits SET status = 'rejected' WHERE id = ?");
            $stmt->execute([$deposit_id]);
            flash_set('success', "Deposit #$deposit_id rejected.");
        }
    }
    redirect('deposits.php');
}

$deposits = db()->query("SELECT d.*, u.name as user_name, u.email as user_email FROM deposits d JOIN users u ON u.id = d.user_id ORDER BY d.created_at DESC LIMIT 100")->fetchAll();

$page_title = 'Deposits';
$page_icon = 'fa-money-bill-wave';
require 'includes/admin_header.php';
?>

<div class="space-y-3">
    <?php if (empty($deposits)): ?>
    <div class="card p-8 text-center text-slate-400">No deposits found</div>
    <?php endif; ?>
    <?php foreach ($deposits as $dep): ?>
    <div class="card p-4">
        <div class="flex justify-between items-start mb-2 gap-3">
            <div class="min-w-0">
                <p class="font-semibold text-slate-800 truncate"><?= e($dep['user_name']) ?></p>
                <p class="text-xs text-slate-400"><?= e($dep['user_email']) ?></p>
                <?php if (($dep['pay_method'] ?? '') === USDT_METHOD): $dcfg = usdt_chain_cfg((string)($dep['usdt_chain'] ?? '') ?: 'bsc'); ?><p class="text-xs text-sky-600 font-bold mt-1">USDT · <?= e($dcfg['label']) ?> · exact <?= e(number_format((float)$dep['usdt_exact'], 3)) ?><?= !empty($dep['is_test']) ? ' · TEST' : '' ?></p>
                <?php elseif (($dep['pay_method'] ?? '') === 'usdt_trc20'): ?><p class="text-xs text-slate-500 font-bold mt-1">USDT · old method (before V40, no auto-check)</p><?php endif; ?>
                <p class="text-xs text-slate-400 mt-1">Ref: <?= e($dep['reference']) ?> &middot; <?= date('d M Y, h:i A', strtotime($dep['created_at'])) ?></p>
                <?php if ($dep['transaction_id']): ?>
                <p class="text-xs text-slate-400 break-all">TrxID: <?php if (($dep['pay_method'] ?? '') === USDT_METHOD): ?><a href="<?= e(usdt_chain_cfg((string)($dep['usdt_chain'] ?? '') ?: 'bsc')['tx_url'] . $dep['transaction_id']) ?>" target="_blank" rel="noopener" class="text-sky-600"><?= e($dep['transaction_id']) ?></a><?php else: ?><?= e($dep['transaction_id']) ?><?php endif; ?></p>
                <?php endif; ?>
            </div>
            <div class="text-right flex-shrink-0">
                <?php $dep_currency = currency_name((string)($dep['currency'] ?? 'BDT')); ?>
                <p class="text-lg font-display font-bold text-emerald-600"><?= e(money((float)$dep['amount'], $dep_currency)) ?></p>
                <p class="text-[10px] text-slate-400">Wallet credit: ৳<?= number_format((float)($dep['amount_bdt'] ?? $dep['amount']), 2) ?></p>
                <?php
                $status_class = match($dep['status']) {
                    'paid' => 'bg-emerald-50 text-emerald-600',
                    'awaiting_payment' => 'bg-amber-50 text-amber-600',
                    'rejected' => 'bg-rose-50 text-rose-600',
                    default => 'bg-slate-100 text-slate-600'
                };
                ?>
                <span class="text-xs font-bold px-2 py-0.5 rounded-full <?= $status_class ?>"><?= e(ucfirst(str_replace('_', ' ', $dep['status']))) ?></span>
            </div>
        </div>
        <?php if ($dep['status'] === 'awaiting_payment'): ?>
        <div class="flex gap-2 mt-3 pt-3 border-t border-slate-100">
            <form method="POST" class="inline">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="deposit_id" value="<?= $dep['id'] ?>">
                <?php if (($dep['pay_method'] ?? '') === USDT_METHOD): ?><input type="text" name="txid" required placeholder="Paste TxID 0x… (manual approve)" class="border border-slate-200 rounded-lg px-2 py-1 text-xs mr-1" style="width:230px"><?php endif; ?>
                <button type="submit" name="action" value="approve" class="bg-emerald-500 text-white px-4 py-1.5 rounded-lg text-xs font-bold hover:bg-emerald-600 transition">Approve</button>
            </form>
            <form method="POST" class="inline">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="deposit_id" value="<?= $dep['id'] ?>">
                <button type="submit" name="action" value="reject" class="bg-rose-500 text-white px-4 py-1.5 rounded-lg text-xs font-bold hover:bg-rose-600 transition">Reject</button>
            </form>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>

<?php require 'includes/admin_footer.php'; ?>
