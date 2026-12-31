<?php
require 'config.php';

// Gateway cancel redirects are GET requests and must never mutate account state.
// They only show a cancellation page. A real cancellation action is POST+CSRF.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_login();
    verify_csrf();
    $user = get_user();
    $user_id = (int)($user['id'] ?? 0);
    $order_no = trim((string)($_POST['order'] ?? ''));
    $deposit_ref = trim((string)($_POST['deposit'] ?? ''));
    if ($order_no !== '') {
        db()->prepare("UPDATE orders SET status='cancelled' WHERE order_no=? AND user_id=? AND status='awaiting_payment' AND payment_status='unpaid'")->execute([$order_no, $user_id]);
    }
    if ($deposit_ref !== '') {
        db()->prepare("UPDATE deposits SET status='cancelled' WHERE reference=? AND user_id=? AND status='awaiting_payment'")->execute([$deposit_ref, $user_id]);
    }
} elseif (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Method Not Allowed');
}

require 'includes/header.php';
?>

<section class="animate-fade-in pt-6">
    <div class="glass rounded-2xl p-8 text-center">
        <div class="w-20 h-20 rounded-full flex items-center justify-center mx-auto mb-4 bg-rose-50">
            <i class="fas fa-circle-xmark text-rose-400 text-4xl"></i>
        </div>
        <h2 class="text-xl font-display font-bold text-slate-800 mb-2">Payment Cancelled</h2>
        <p class="text-slate-500 mb-6 text-sm">Your payment was cancelled. No wallet balance was changed by this page.</p>
        <div class="space-y-3">
            <a href="index.php" class="block w-full btn-glow text-slate-800 font-bold py-3 rounded-xl no-underline"><i class="fas fa-house mr-1"></i> Go to Home</a>
            <a href="add-money.php" class="block w-full bg-slate-50 border border-slate-200 text-slate-700 font-bold py-3 rounded-xl hover:bg-slate-100 transition no-underline"><i class="fas fa-rotate-right mr-1"></i> Try Again</a>
        </div>
    </div>
</section>
<?php require 'includes/footer.php'; ?>
