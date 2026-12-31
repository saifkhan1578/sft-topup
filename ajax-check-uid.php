<?php
require 'config.php';
require 'includes/uid_checker.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}
if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
    exit;
}

$uid = trim($_POST['uid'] ?? '');
$gamecode = trim($_POST['gamecode'] ?? '');
$server = trim($_POST['server'] ?? '');
$service_name = trim($_POST['service_name'] ?? '');

if ($uid === '') {
    echo json_encode(['success' => false, 'message' => 'UID is required']);
    exit;
}

$last_check = $_SESSION['last_uid_check_time'] ?? 0;
if (time() - $last_check < 3) {
    echo json_encode(['success' => false, 'message' => 'Please wait a few seconds before checking again']);
    exit;
}
$_SESSION['last_uid_check_time'] = time();

echo json_encode(check_player_uid($uid, $gamecode, $service_name, $server));
