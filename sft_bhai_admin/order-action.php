<?php
require '../config.php';
require_admin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('orders.php');
verify_csrf();
$order_id = (int)($_POST['order_id'] ?? 0);
$action = $_POST['provider_action'] ?? '';
$stmt = db()->prepare('SELECT * FROM orders WHERE id=?');
$stmt->execute([$order_id]);
$order = $stmt->fetch();
if (!$order) { flash_set('error', 'Order not found.'); redirect('orders.php'); }

if ($action === 'submit') {
    $result = provider_submit_order($order_id, false);
    flash_set(($result['success'] ?? false) ? 'success' : 'error', ($result['success'] ?? false) ? 'Provider order submitted.' : (string)($result['message'] ?? 'Provider submit failed.'));
} elseif ($action === 'recheck') {
    if (($order['provider_name'] ?? '') === 'bay2game') {
        $r = bay2game_recheck_order($order);
        flash_set(!empty($r['success']) ? 'success' : 'error', !empty($r['success']) ? 'Bay2Game status checked and local order updated.' : ('Bay2Game check failed: ' . (string)($r['message'] ?? 'unknown error')));
    } elseif (($order['provider_name'] ?? '') === 'freeunipin') {
        $r = freeunipin_recheck_order($order);
        flash_set(!empty($r['success']) ? 'success' : 'error', !empty($r['success']) ? 'Free Unipin status checked and local order updated.' : ('Free Unipin check failed: ' . (string)($r['message'] ?? 'unknown error')));
    } else {
        $response = provider_get_order($order['order_no']);
        if (($response['success'] ?? true) === false) $response = provider_track_order($order['order_no']);
        provider_update_from_response($order_id, $response, false);
        flash_set('success', 'Provider status checked and local order updated.');
    }
} elseif ($action === 'refund') {
    if (($order['payment_status'] ?? '') !== 'paid') { flash_set('error', 'This order was never paid, so there is nothing to refund.'); redirect('orders.php'); }
    if (($order['payment_method'] ?? '') === 'gateway') {
        $ok = mark_gateway_order_refunded($order_id, 'External gateway refund completed by admin after provider issue');
        flash_set($ok ? 'success' : 'error', $ok ? 'Gateway refund recorded. No wallet credit was added.' : 'Gateway refund was not recorded; verify that the external refund is complete and the order is not already refunded.');
    } else {
        $ok = refund_order_to_wallet($order_id, 'Manual admin refund after provider issue');
        flash_set($ok ? 'success' : 'error', $ok ? 'Amount returned to the customer wallet.' : 'Wallet refund was not completed; the order may already be refunded or is not a wallet-paid order.');
    }
} else {
    flash_set('error', 'Unknown provider action.');
}
redirect('orders.php');
