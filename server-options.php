<?php
require 'config.php';
header('Content-Type: application/json; charset=utf-8');
// Remaining providers do not expose a server-list endpoint; the checkout form accepts a manual zone/server value.
echo json_encode(['success' => true, 'servers' => [], 'message' => ''], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
