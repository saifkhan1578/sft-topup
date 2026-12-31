<?php
require 'config.php';
require_ajax_post();
header('Content-Type: application/json');

$user = get_user();
if (!$user) {
    echo json_encode(['valid' => false, 'message' => 'Please log in first.']);
    exit;
}

$code = trim((string)($_POST['code'] ?? ''));
$context = ($_POST['context'] ?? 'order') === 'deposit' ? 'deposit' : 'order';
$amount = (float)($_POST['amount'] ?? 0);

if ($code === '' || $amount <= 0) {
    echo json_encode(['valid' => false, 'message' => 'Please provide a valid coupon code and amount.']);
    exit;
}

$result = validate_coupon($code, $context, (int)$user['id'], $amount);
echo json_encode($result);
