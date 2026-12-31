<?php
declare(strict_types=1);

require 'config.php';
require 'captcha.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

if (!hash_equals($_SESSION['csrf_token'] ?? '', (string)($_POST['csrf_token'] ?? ''))) {
    http_response_code(419);
    echo json_encode(['success' => false, 'message' => 'Security token expired']);
    exit;
}

$result = captcha_verify_hold(
    (string)($_POST['captcha_id'] ?? ''),
    $_POST['captcha_hold_ms'] ?? ''
);

if (!$result['success']) {
    http_response_code($result['code'] === 'expired' ? 410 : 422);
    echo json_encode(['success' => false, 'message' => $result['message']]);
    exit;
}

echo json_encode([
    'success' => true,
    'token' => $result['token'],
    'message' => 'Verified',
]);
