<?php
require 'config.php';
require_ajax_post();
verify_csrf();
header('Content-Type: application/json; charset=utf-8');

$user = get_user();
if (!$user) { echo json_encode(['success' => false, 'message' => 'আগে লগইন করুন।']); exit; }

// A user can't spam-create reserved orders.
if (!throttle_allowed('payreq_create', 10, 600)) { echo json_encode(['success' => false, 'message' => 'অনেকগুলো অনুরোধ হয়ে গেছে। কিছুক্ষণ পর চেষ্টা করুন।']); exit; }
throttle_hit('payreq_create', 600);

$result = pay_request_create((int)$user['id'], $_POST);
if (!($result['success'] ?? false)) { echo json_encode($result); exit; }

echo json_encode([
    'success' => true,
    'code'    => $result['code'],
    'link'    => $result['link'],
    'amount'  => $result['amount'],
    'expires_hours' => PAYREQ_TTL_HOURS,
]);
