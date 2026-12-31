<?php
require 'config.php';
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_logged_in()) { http_response_code(401); echo json_encode(['ok'=>false,'error'=>'Please log in first.']); exit; }
if (!hash_equals($_SESSION['csrf_token'] ?? '', (string)($_POST['csrf_token'] ?? ''))) { http_response_code(419); echo json_encode(['ok'=>false,'error'=>'Session expired. Reload the page.']); exit; }
$product_id=(int)($_POST['product_id'] ?? 0); $user=get_user();
if (!$user || !stock_notify_subscribe((int)$user['id'],$product_id)) { http_response_code(422); echo json_encode(['ok'=>false,'error'=>'This package is not currently out of stock or could not be subscribed.']); exit; }
echo json_encode(['ok'=>true]);
