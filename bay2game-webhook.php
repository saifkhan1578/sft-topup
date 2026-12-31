<?php
require 'config.php';
header('Content-Type: application/json; charset=utf-8');

// Bay2Game pushes the order status to this URL. The payload format is not documented and the callback is not
// signed, so: (1) the URL carries a secret token only we know, and (2) nothing in the body is trusted - we only
// look for the order reference in it and ask Bay2Game's check_order API for the real status.
$token = (string)($_GET['k'] ?? '');
if (!bay2game_configured() || $token === '' || !hash_equals(bay2game_webhook_token(), $token)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$raw = file_get_contents('php://input') ?: '';
if (strlen($raw) > 20000) { http_response_code(413); echo json_encode(['success' => false, 'message' => 'Too large']); exit; }
$data = json_decode($raw, true);
if (!is_array($data) || !$data) $data = $_POST ?: $_GET;
rupantor_log('bay2game-webhook', $data);

try {
    if (!throttle_allowed('b2g_webhook', 120, 300)) { http_response_code(429); echo json_encode(['success' => false, 'message' => 'Too many requests']); exit; }
    throttle_hit('b2g_webhook', 300);
} catch (Throwable $e) {}

// The reference we sent is our order number; accept it under any of the usual names (also inside a nested block).
$flat = $data;
foreach (['order', 'data'] as $k) if (isset($data[$k]) && is_array($data[$k])) $flat = array_merge($flat, $data[$k]);
$order_no = '';
foreach (['reference', 'transaction_id', 'order_id', 'orderid'] as $k) {
    if (!empty($flat[$k]) && is_string($flat[$k])) { $order_no = trim($flat[$k]); break; }
}
if (!preg_match('/^[A-Za-z0-9_\-]{6,50}$/', $order_no)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Bad reference']);
    exit;
}

$stmt = db()->prepare("SELECT * FROM orders WHERE order_no=? AND provider_name='bay2game' LIMIT 1");
$stmt->execute([$order_no]);
$order = $stmt->fetch();
if (!$order) { http_response_code(404); echo json_encode(['success' => false, 'message' => 'Order not found']); exit; }

$result = bay2game_recheck_order($order);
if (!empty($result['success'])) {
    db()->prepare('UPDATE orders SET webhook_received_at=NOW() WHERE id=?')->execute([(int)$order['id']]);
    echo json_encode(['success' => true, 'status' => $result['status'] ?? '']);
} else {
    // Could not confirm right now; the cron poller / admin "Recheck" will pick it up. 200 stops retry storms.
    echo json_encode(['success' => true, 'message' => 'Queued for verification']);
}
