<?php
require 'config.php';
require_ajax_post();
verify_csrf();
header('Content-Type: application/json');

$user = get_user();
if (!$user) { echo json_encode(['success' => false, 'message' => 'Please login first.']); exit; }

$service_id = (int)($_POST['service_id'] ?? 0);
$product_id = (int)($_POST['product_id'] ?? 0);
if (!$service_id || !$product_id) { echo json_encode(['success' => false, 'message' => 'Please select a package first.']); exit; }

$gift_type = strtolower(trim((string)($_POST['gift_type'] ?? 'custom')));
$gift_type = in_array($gift_type, ['birthday', 'girlfriend', 'friend', 'puja', 'diwali', 'eid', 'eid_adha', 'custom'], true) ? $gift_type : 'custom';
$note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 200);
$result = gift_create((int)$user['id'], $service_id, $product_id, 0, $note, $gift_type);
if (!($result['success'] ?? false)) { echo json_encode($result); exit; }

echo json_encode([
    'success' => true,
    'code'    => $result['code'],
    'amount'  => $result['amount'],
    'gift_type' => $gift_type,
    'link'    => rtrim(SITE_URL, '/') . '/gift-claim.php?code=' . rawurlencode($result['code']),
]);
