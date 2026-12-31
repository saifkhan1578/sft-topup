<?php
// Polled by usdt-pay.php every few seconds. Asks the blockchain (server-side, public RPC) whether the
// exact USDT amount arrived; credits the wallet on a match. Owner or admin only.
require 'config.php';
require_ajax_post();
header('Content-Type: application/json; charset=utf-8');

$ref = trim((string)($_POST['ref'] ?? ''));
if (!preg_match('/^DEP[A-Za-z0-9]{6,40}$/', $ref)) { echo json_encode(['state' => 'error', 'message' => 'Bad reference']); exit; }

$is_admin = !empty($_SESSION['admin_id']);
$uid = (int)($_SESSION['user_id'] ?? 0);
$friend_code = strtolower(trim((string)($_POST['c'] ?? '')));     // friend paying through a /pay/CODE link (no login)
if (!$is_admin && $uid <= 0 && $friend_code === '') { http_response_code(401); echo json_encode(['state' => 'error', 'message' => 'Please log in']); exit; }

if (!throttle_allowed('usdt_poll', 120, 300)) { http_response_code(429); echo json_encode(['state' => 'error', 'message' => 'Too many checks, slow down']); exit; }
throttle_hit('usdt_poll', 300);

usdt_payreq_schema_ready();
$stmt = db()->prepare("SELECT * FROM deposits WHERE reference=? AND pay_method=? LIMIT 1");
$stmt->execute([$ref, USDT_METHOD]);
$dep = $stmt->fetch();
$friend_ok = $dep && $friend_code !== '' && (int)($dep['target_order_id'] ?? 0) > 0 && hash_equals(strtolower((string)($dep['pay_request_code'] ?? '')), $friend_code);
if (!$dep || (!$is_admin && !$friend_ok && (int)$dep['user_id'] !== $uid)) { echo json_encode(['state' => 'error', 'message' => 'Deposit not found']); exit; }

$res = usdt_check_one($dep);
if ($res['state'] === 'paid') {
    $res['credit_bdt'] = (float)($dep['amount_bdt'] ?? 0);
}
echo json_encode($res);
