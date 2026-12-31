<?php
require 'config.php';
header('Content-Type: application/json; charset=utf-8');

// SECURITY: this endpoint is public, so NOTHING in the incoming body is trusted.
// We only use it to learn which order/transaction to look at, then ask the
// gateway directly (server-to-server, with our secret keys) whether it was paid.
$input = file_get_contents('php://input') ?: '';
if (strlen($input) > 20000) { http_response_code(413); echo json_encode(['status'=>'error','message'=>'Too large']); exit; }
$data = json_decode($input, true);
if (!is_array($data) || !$data) $data = $_POST;
rupantor_log('payment-webhook', $data);
if (empty($data)) { http_response_code(400); echo json_encode(['status'=>'error','message'=>'No data received']); exit; }

if (!throttle_allowed('webhook', 60, 300)) { http_response_code(429); echo json_encode(['status'=>'error','message'=>'Too many requests']); exit; }
throttle_hit('webhook', 300);

// SecurePay BD's webhook body only has transactionId/paymentAmount/status (no order id),
// so the order reference comes from the webhook URL (?order_id=...) we registered at
// create time, or - as the most trusted source - from the metadata the gateway echoes
// back on Verify. ZinuPay-style bodies that carry order_id directly still work.
$order_id = (string)($data['order_id'] ?? $data['reference'] ?? $data['merchant_order_id'] ?? $data['deposit'] ?? $data['order'] ?? ($_GET['order_id'] ?? ''));
$transaction_id = trim((string)($data['transaction_id'] ?? $data['trx_id'] ?? $data['transactionId'] ?? $data['invoice_id'] ?? ''));
if (!preg_match('/^[A-Za-z0-9_\-]{4,64}$/', $transaction_id)) { http_response_code(400); echo json_encode(['status'=>'error','message'=>'transaction_id required']); exit; }

// Ask the gateway itself — never believe the webhook body.
$verify = gateway_verify_payment($transaction_id);
rupantor_log('webhook-verify:' . ($order_id !== '' ? $order_id : $transaction_id), $verify);
if (!zinupay_is_paid($verify)) { echo json_encode(['status'=>'ignored','message'=>'Payment not confirmed by gateway']); exit; }

if ($order_id === '') $order_id = gateway_verify_order_ref($verify);
if (!preg_match('/^[A-Za-z0-9_\-]{6,40}$/', $order_id)) { http_response_code(400); echo json_encode(['status'=>'error','message'=>'Bad order_id']); exit; }
// The payment must belong to the order/deposit we are about to credit.
if (!gateway_verify_ref_ok($verify, $order_id)) { echo json_encode(['status'=>'ignored','message'=>'Payment belongs to a different order']); exit; }

if (strpos($order_id, 'DEP') === 0) {
    $stmt = db()->prepare("SELECT * FROM deposits WHERE reference=? AND status='awaiting_payment' LIMIT 1");
    $stmt->execute([$order_id]);
    $deposit = $stmt->fetch();
    if (!$deposit) { echo json_encode(['status'=>'ignored','message'=>'Deposit not found or already processed']); exit; }
    $expected = (float)($deposit['amount_bdt'] ?? $deposit['amount']);
    if (!rupantor_payload_matches_expected($verify, $expected, 'BDT') || gateway_txn_in_use($transaction_id, 'deposit', (int)$deposit['id'])) {
        echo json_encode(['status'=>'ignored','message'=>'Amount mismatch or transaction already used']); exit;
    }
    $result = credit_deposit_to_wallet((int)$deposit['id'], $transaction_id);
    if (!$result['success']) { http_response_code(500); echo json_encode(['status'=>'error','message'=>'DB error']); exit; }
    echo json_encode(['status'=>'success','message'=>'Deposit confirmed']); exit;
}

if (strpos($order_id, 'SFT') === 0) {
    $stmt = db()->prepare('SELECT * FROM orders WHERE order_no=? LIMIT 1');
    $stmt->execute([$order_id]);
    $order = $stmt->fetch();
    if (!$order) { http_response_code(404); echo json_encode(['status'=>'error','message'=>'Order not found']); exit; }
    if (($order['payment_status'] ?? '') !== 'unpaid') {
        // Two people paid the same "pay for me" order (e.g. a second friend after the 10-minute slot lapsed).
        // The money is real, so tell the admin to refund the extra payment by hand.
        if (!empty($order['transaction_id']) && !hash_equals((string)$order['transaction_id'], $transaction_id) && function_exists('pay_request_get_by_code')) {
            try {
                $dup = db()->prepare('SELECT 1 FROM pay_requests WHERE order_id=? LIMIT 1');
                $dup->execute([(int)$order['id']]);
                if ($dup->fetchColumn()) telegram_notify_admin("⚠️ <b>Duplicate payment on a pay-link order</b>\nOrder: " . $order['order_no'] . "\nNew txn: " . $transaction_id . "\nAmount: ৳" . number_format((float)$order['amount'], 2) . "\nThis order was already paid (txn " . $order['transaction_id'] . "). Please refund the extra payment.");
            } catch (Throwable $e) {}
        }
        echo json_encode(['status'=>'ignored','message'=>'Already processed']); exit;
    }
    $expected = (float)$order['amount'];
    if (!rupantor_payload_matches_expected($verify, $expected, 'BDT') || gateway_txn_in_use($transaction_id, 'order', (int)$order['id'])) {
        echo json_encode(['status'=>'ignored','message'=>'Amount mismatch or transaction already used']); exit;
    }
    $submit = mark_gateway_order_paid((int)$order['id'], $transaction_id);
    if ($submit) {
        $fraud = fraud_apply_order((int)$order['id'], (int)$order['user_id'], (float)$order['amount']);
        if (!$fraud['hold']) provider_submit_order((int)$order['id']);
    }
    echo json_encode(['status'=>'success','message'=>'Order confirmed']); exit;
}

http_response_code(400);
echo json_encode(['status'=>'error','message'=>'Unknown order type']);
