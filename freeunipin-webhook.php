<?php
require 'config.php';
header('Content-Type: application/json; charset=utf-8');

// Free Unipin POSTs {orderid, status, content, codes} here when an order is delivered or fails.
// The callback is NOT signed, so: (1) the URL carries a secret token only we know, and (2) nothing in
// the body is trusted - we only read the order number from it and ask Free Unipin's status API.
$token = (string)($_GET['k'] ?? '');
if (!freeunipin_configured() || $token === '' || !hash_equals(freeunipin_webhook_token(), $token)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$raw = file_get_contents('php://input') ?: '';
if (strlen($raw) > 20000) { http_response_code(413); echo json_encode(['success' => false, 'message' => 'Too large']); exit; }
$data = json_decode($raw, true);
if (!is_array($data) || !$data) $data = $_POST;
rupantor_log('freeunipin-webhook', $data);

try {
    if (!throttle_allowed('fu_webhook', 120, 300)) { http_response_code(429); echo json_encode(['success' => false, 'message' => 'Too many requests']); exit; }
    throttle_hit('fu_webhook', 300);
} catch (Throwable $e) {}

$order_no = trim((string)($data['orderid'] ?? $data['order_id'] ?? ''));
if (!preg_match('/^[A-Za-z0-9_\-]{6,50}$/', $order_no)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Bad orderid']);
    exit;
}

$stmt = db()->prepare("SELECT * FROM orders WHERE order_no=? AND provider_name='freeunipin' LIMIT 1");
$stmt->execute([$order_no]);
$order = $stmt->fetch();
if (!$order) { http_response_code(404); echo json_encode(['success' => false, 'message' => 'Order not found']); exit; }

$result = freeunipin_recheck_order($order);
if (!empty($result['success'])) {
    db()->prepare('UPDATE orders SET webhook_received_at=NOW() WHERE id=?')->execute([(int)$order['id']]);
    echo json_encode(['success' => true, 'status' => $result['status'] ?? '']);
} else {
    // Could not confirm right now; the cron poller / admin "Recheck" will pick it up. 200 stops retries storms.
    echo json_encode(['success' => true, 'message' => 'Queued for verification']);
}
