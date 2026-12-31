<?php
require 'config.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('history.php');
verify_csrf();

$order_id = (int)($_POST['order_id'] ?? 0);
$rating = (int)($_POST['rating'] ?? 0);
$review_text = trim((string)($_POST['review_text'] ?? ''));

if ($order_id <= 0 || $rating < 1 || $rating > 5 || mb_strlen($review_text) > 1000) {
    flash_set('error', 'Please choose a rating from 1 to 5 and keep the review under 1000 characters.');
    redirect('history.php');
}

$stmt = db()->prepare("SELECT id, user_id, product_id FROM orders WHERE id=? AND user_id=? AND status='completed' AND fulfillment_status='completed' AND payment_status='paid' LIMIT 1");
$stmt->execute([$order_id, $_SESSION['user_id']]);
$order = $stmt->fetch();
if (!$order) {
    flash_set('error', 'Only your completed and paid orders can be reviewed.');
    redirect('history.php');
}

try {
    $stmt = db()->prepare('INSERT INTO reviews (order_id, user_id, product_id, rating, review_text, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, \'published\', NOW(), NOW())');
    $stmt->execute([$order['id'], $order['user_id'], $order['product_id'], $rating, $review_text]);
    try { check_and_award_badges((int)$order['user_id']); } catch (Throwable $e) {}
    flash_set('success', 'Thank you. Your product review was submitted.');
} catch (PDOException $e) {
    if ((string)$e->getCode() === '23000') {
        flash_set('error', 'You have already reviewed this order.');
    } else {
        flash_set('error', 'Your review could not be saved. Please try again.');
    }
}
redirect('history.php');
