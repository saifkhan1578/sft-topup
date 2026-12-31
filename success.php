<?php
require 'config.php';

$order_no = $_GET['order'] ?? '';
$deposit_ref = $_GET['deposit'] ?? '';

// The gateway (SecurePay BD / ZinuPay) appends its OWN transaction id + status directly onto the
// success_url redirect (e.g. ?transactionId=OVKPXW165414&status=success&paymentAmount=120).
// The verify API needs THIS transaction id, not our own DEP/SFT reference.
$gw_transaction_id = $_GET['transactionId'] ?? '';
$gw_status = strtolower(trim($_GET['status'] ?? ''));
$gw_amount = isset($_GET['paymentAmount']) ? (float)$_GET['paymentAmount'] : null;

$message = '';
$success = false;

if ($deposit_ref) {
    // Deposit success
    $stmt = db()->prepare("SELECT * FROM deposits WHERE reference = ?");
    $stmt->execute([$deposit_ref]);
    $deposit = $stmt->fetch();

    if ($deposit && $deposit['status'] === 'awaiting_payment') {
        $deposit_currency = currency_name((string)($deposit['currency'] ?? 'BDT'));
        $deposit_gateway_amount = (float)$deposit['amount'];
        $deposit_credit_bdt = (float)($deposit['amount_bdt'] ?? to_bdt($deposit_gateway_amount, $deposit_currency, (float)($deposit['exchange_rate'] ?? usd_rate())));

        // OmniPay (SFT PAY) appends no transaction id to the return URL: resolve
        // the invoice id saved at create time (or scan recent paid invoices).
        if ($gw_transaction_id === '') {
            $gw_transaction_id = gateway_invoice_ref_find($deposit_ref) ?: gateway_invoice_find_by_ref_via_api($deposit_ref);
        }
        // The gateway only ever charges BDT, so what it verifies/reports back is
        // always the BDT amount (deposit_credit_bdt), not the display amount.
        $verify_id = $gw_transaction_id ?: $deposit_ref;
        $verify = gateway_verify_payment($verify_id);
        rupantor_log('deposit-verify:' . $deposit_ref, $verify);

        $verified_paid = zinupay_is_paid($verify) && gateway_verify_ref_ok($verify, (string)$deposit_ref) && rupantor_payload_matches_expected($verify, $deposit_credit_bdt, 'BDT');

        if ($verified_paid && $gw_transaction_id !== '' && !gateway_txn_in_use($gw_transaction_id, 'deposit', (int)$deposit['id'])) {
            $credit_result = credit_deposit_to_wallet((int)$deposit['id'], $gw_transaction_id ?: null);
            if ($credit_result['success']) {
                $success = true;
                $message = money($deposit_credit_bdt, 'BDT') . " has been added to your wallet successfully!";
            } else { $message = "Something went wrong. Please contact support."; }
        } else {
            $message = "Payment verification pending. Please check again shortly.";
        }
    } elseif ($deposit && $deposit['status'] === 'paid') {
        $success = true;
        $message = "This deposit has already been completed.";
    } else {
        $message = "Deposit not found.";
    }
} elseif ($order_no) {
    // Order success
    $stmt = db()->prepare("SELECT * FROM orders WHERE order_no = ?");
    $stmt->execute([$order_no]);
    $order = $stmt->fetch();

    if ($order && $order['status'] === 'awaiting_payment') {
        // The gateway only ever charges BDT — the product's real BDT price
        // (orders.amount) is what was actually sent to and verified by the gateway.
        $order_charged_bdt = (float)$order['amount'];

        // OmniPay (SFT PAY) appends no transaction id to the return URL: resolve
        // the invoice id saved at create time (or scan recent paid invoices).
        if ($gw_transaction_id === '') {
            $gw_transaction_id = gateway_invoice_ref_find($order_no) ?: gateway_invoice_find_by_ref_via_api($order_no);
        }
        $verify_id = $gw_transaction_id ?: $order_no;
        $verify = gateway_verify_payment($verify_id);
        rupantor_log('order-verify:' . $order_no, $verify);

        $verified_paid = zinupay_is_paid($verify) && gateway_verify_ref_ok($verify, (string)$order_no) && rupantor_payload_matches_expected($verify, $order_charged_bdt, 'BDT');

        if ($verified_paid && $gw_transaction_id !== '' && !gateway_txn_in_use($gw_transaction_id, 'order', (int)$order['id'])) {
            try {
                $submit = mark_gateway_order_paid((int)$order['id'], $gw_transaction_id ?: null);
                if ($submit) {
                    $fraud = fraud_apply_order((int)$order['id'], (int)$order['user_id'], $order_charged_bdt);
                    if (!$fraud['hold']) provider_submit_order((int)$order['id']);
                }
                $success = true;
                $message = $submit && fraud_order_is_held((int)$order['id'])
                    ? ("Payment received. Order No: " . $order_no . " was flagged for a quick manual review and will be delivered shortly.")
                    : ("Order placed successfully and is being processed. Order No: " . $order_no);
            } catch (Throwable $e) { $message = "Payment was received but order processing needs admin review."; }
        } else {
            $message = "Payment verification pending.";
        }
    } elseif ($order && in_array($order['status'], ['pending', 'processing', 'completed'], true) && ($order['payment_status'] ?? '') === 'paid') {
        $success = true;
        $message = "Order successful! Paid " . money((float)$order['amount'], 'BDT') . ". Order No: " . $order_no;
    } elseif ($order && $order['status'] === 'refunded') {
        $message = "This order was refunded. Please place a new order if you still need the top-up.";
    } else {
        $message = "Order not found.";
    }
}

// A friend paid through a "pay for me" link: show the friend page instead of the account page.
$pay_request_code = (string)($_GET['pr'] ?? '');
if ($order_no && preg_match('/^[A-Za-z0-9]{6,16}$/', $pay_request_code)) {
    redirect('pay-done.php?c=' . urlencode($pay_request_code));
}

require 'includes/header.php';
?>

<section class="animate-fade-in pt-6">
    <div class="glass rounded-2xl p-8 text-center">
        <?php if ($success): ?>
        <div class="w-20 h-20 rounded-full flex items-center justify-center mx-auto mb-4 bg-emerald-50 pulse-glow">
            <i class="fas fa-circle-check text-emerald-400 text-4xl"></i>
        </div>
        <h2 class="text-xl font-display font-bold text-slate-800 mb-2">Success!</h2>
        <?php else: ?>
        <div class="w-20 h-20 rounded-full flex items-center justify-center mx-auto mb-4 bg-amber-50 pulse-glow">
            <i class="fas fa-clock text-amber-400 text-4xl"></i>
        </div>
        <h2 class="text-xl font-display font-bold text-slate-800 mb-2">Processing</h2>
        <?php endif; ?>

        <p class="text-slate-500 mb-6 text-sm js-currency-text"><?= e($message) ?></p>

        <div class="space-y-3">
            <a href="index.php" class="block w-full btn-glow text-slate-800 font-bold py-3 rounded-xl no-underline">
                <i class="fas fa-house mr-1"></i> Go to Home
            </a>
            <a href="history.php" class="block w-full bg-slate-50 border border-slate-200 text-slate-700 font-bold py-3 rounded-xl hover:bg-slate-100 transition no-underline">
                <i class="fas fa-clock-rotate-left mr-1"></i> Order History
            </a>
        </div>
    </div>
</section>

<?php require 'includes/footer.php'; ?>
