<?php
require 'config.php';
require_ajax_post();
header('Content-Type: application/json');

$user = get_user();
if (!$user) {
    echo json_encode(['success' => false, 'message' => 'Please login first.']);
    exit;
}

$product_id = (int)($_POST['product_id'] ?? 0);
$action = $_POST['action'] ?? 'add';
if (!$product_id) {
    echo json_encode(['success' => false, 'message' => 'Invalid product.']);
    exit;
}

if ($action === 'remove') {
    wishlist_remove((int)$user['id'], $product_id);
    echo json_encode(['success' => true, 'active' => false]);
} else {
    $ok = wishlist_add((int)$user['id'], $product_id);
    echo json_encode(['success' => $ok, 'active' => $ok]);
}
