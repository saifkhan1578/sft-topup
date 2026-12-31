<?php
require 'config.php';

// Used by the service worker after a push wake-up. It must answer even when the
// session has ended, so it is handled before require_login().
if (($_GET['ajax'] ?? '') === 'push_feed') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (!is_logged_in()) { echo json_encode(['success' => false, 'items' => []]); exit; }
    try {
        $st = db()->prepare("SELECT id, title, message, link FROM notifications WHERE user_id=? AND is_read=0 AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE) ORDER BY id DESC LIMIT 3");
        $st->execute([(int)$_SESSION['user_id']]);
        echo json_encode(['success' => true, 'items' => array_reverse($st->fetchAll())], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) { echo json_encode(['success' => false, 'items' => []]); }
    exit;
}

require_login();
$user = get_user();

$ajax = $_GET['ajax'] ?? '';
if ($ajax !== '') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        if ($ajax === 'count') {
            $stmt = db()->prepare("SELECT id, title, message, link FROM notifications WHERE user_id=? AND is_read=0 ORDER BY id DESC LIMIT 5");
            $stmt->execute([(int)$user['id']]);
            echo json_encode([
                'success' => true,
                'unread' => growth_notif_unread_count((int)$user['id']),
                'latest' => array_reverse($stmt->fetchAll()),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'list') {
            $items = array_map(function ($n) {
                return [
                    'title' => (string)($n['title'] ?? ''),
                    'message' => (string)($n['message'] ?? ''),
                    'link' => $n['link'] ?: '#',
                    'is_read' => (int)($n['is_read'] ?? 0) === 1,
                    'time_ago' => growth_time_ago((string)($n['created_at'] ?? 'now')),
                ];
            }, growth_notif_list((int)$user['id']));
            echo json_encode(['success' => true, 'items' => $items], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'mark_read' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_ajax_post();
            growth_notif_mark_all_read((int)$user['id']);
            echo json_encode(['success' => true]);
            exit;
        }
        if ($ajax === 'dismiss_banner' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_ajax_post();
            $nid = (int)($_POST['id'] ?? 0);
            if ($nid > 0) growth_banner_dismiss((int)$user['id'], $nid);
            echo json_encode(['success' => true]);
            exit;
        }
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_action']);
    } catch (Throwable $e) {
        error_log('notifications.php AJAX failed: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'notification_service_unavailable']);
    }
    exit;
}

growth_notif_mark_all_read((int)$user['id']);
$items = growth_notif_list((int)$user['id'], 300);
require 'includes/header.php';
?>
<style>
    .notif-page-row { background: #fff; border: 1px solid rgba(20,20,30,.08); border-radius: 14px; padding: 12px 14px; margin-bottom: 8px; display: block; }
    .notif-page-row .n-title { font-size: 12.5px; font-weight: 800; color: #1b1d27; }
    .notif-page-row .n-msg { font-size: 11.5px; color: #64748b; margin-top: 2px; }
    .notif-page-row .n-time { font-size: 10px; color: #cbd5e1; margin-top: 4px; }
</style>
<section class="animate-fade-in">
    <div class="section-heading">
        <div><span class="eyebrow">Updates</span><h3>Notifications</h3></div>
        <span class="heading-icon"><i class="fas fa-bell"></i></span>
    </div>
    <?php if (empty($items)): ?>
    <div class="glass rounded-2xl p-10 text-center text-slate-500 text-sm">
        <i class="fas fa-bell-slash text-3xl text-slate-300 mb-3 block"></i>No notifications.
    </div>
    <?php else: ?>
    <?php foreach ($items as $n): ?>
    <a href="<?= e($n['link'] ?: '#') ?>" class="notif-page-row">
        <p class="n-title"><?= e($n['title']) ?></p>
        <p class="n-msg js-currency-text"><?= e($n['message']) ?></p>
        <p class="n-time"><?= date('d M Y, h:i A', strtotime($n['created_at'])) ?></p>
    </a>
    <?php endforeach; ?>
    <?php endif; ?>
</section>
<?php require 'includes/footer.php'; ?>
