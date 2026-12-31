<?php
// Saves / removes this browser's push subscription for the logged-in user.
require 'config.php';
header('Content-Type: application/json; charset=utf-8');
if (!is_logged_in()) { http_response_code(401); echo json_encode(['success' => false, 'error' => 'login_required']); exit; }
require_ajax_post();

$user = get_user();
$raw  = file_get_contents('php://input');
$body = json_decode((string)$raw, true);
if (!is_array($body)) { http_response_code(400); echo json_encode(['success' => false, 'error' => 'bad_request']); exit; }

$action   = (string)($body['action'] ?? 'subscribe');
$endpoint = (string)($body['endpoint'] ?? '');

if ($action === 'unsubscribe') {
    if ($endpoint !== '') push_delete_by_hash(hash('sha256', $endpoint));
    setcookie('sft_push_h', '', time() - 3600, '/');
    echo json_encode(['success' => true]);
    exit;
}

if (!throttle_allowed('push_subscribe', 20, 3600)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'too_many']);
    exit;
}
throttle_hit('push_subscribe', 3600);

$ok = push_save_subscription((int)$user['id'], $endpoint, (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
if (!$ok) { http_response_code(422); echo json_encode(['success' => false, 'error' => 'invalid_subscription']); exit; }

setcookie('sft_push_h', hash('sha256', $endpoint), [
    'expires' => time() + 86400 * 90, 'path' => '/',
    'secure' => sft_request_is_https(), 'httponly' => true, 'samesite' => 'Lax',
]);

// First-time confirmation: also proves the whole pipeline works on this device.
$welcome = !empty($body['welcome']);
if ($welcome) {
    growth_notify((int)$user['id'], 'system', 'Notifications are on 🎉', 'You will now get alerts from ' . SITE_NAME . ' even when the site is closed.', 'account.php');
}
echo json_encode(['success' => true, 'welcome' => $welcome]);
