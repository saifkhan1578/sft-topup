<?php
require 'config.php';
require_ajax_post();
header('Content-Type: application/json');

$user = get_user();
if (!$user) { echo json_encode(['success' => false, 'message' => 'Please login first.']); exit; }

$ok = delete_saved_game_id((int)$user['id'], (int)($_POST['id'] ?? 0));
echo json_encode(['success' => $ok]);
