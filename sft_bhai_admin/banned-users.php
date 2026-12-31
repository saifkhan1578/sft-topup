<?php
require '../config.php';
require_admin();
user_account_schema_ready();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['unban_user_id'])) {
    verify_csrf();
    $uid = (int)$_POST['unban_user_id'];
    $st = db()->prepare('SELECT id,name,email FROM users WHERE id=? AND account_status=0');
    $st->execute([$uid]);
    $target = $st->fetch();
    if (!$target) flash_set('error', 'Banned user not found.');
    else {
        db()->prepare('UPDATE users SET account_status=1,ban_reason=NULL,banned_at=NULL WHERE id=?')->execute([$uid]);
        flash_set('success', $target['name'] . ' has been unbanned and can log in again.');
    }
    redirect('banned-users.php');
}
$search = trim((string)($_GET['q'] ?? ''));
if ($search !== '') {
    $like = '%' . $search . '%';
    $st = db()->prepare('SELECT * FROM users WHERE account_status=0 AND (name LIKE ? OR email LIKE ? OR phone LIKE ?) ORDER BY banned_at DESC, id DESC LIMIT 100');
    $st->execute([$like,$like,$like]);
} else {
    $st = db()->query('SELECT * FROM users WHERE account_status=0 ORDER BY banned_at DESC, id DESC LIMIT 100');
}
$banned_users = $st->fetchAll();
$page_title = 'Ban List';
$page_icon = 'fa-user-slash';
require 'includes/admin_header.php';
?>
<div class="card p-5 mb-5 bg-rose-50 border-rose-100">
    <div class="flex items-start gap-3">
        <div class="w-10 h-10 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center flex-shrink-0"><i class="fas fa-user-slash"></i></div>
        <div><h2 class="font-display font-bold text-rose-800">Banned Users</h2><p class="text-xs text-rose-700/80 mt-1">These accounts cannot log in or use the website until you unban them.</p></div>
    </div>
</div>
<form method="GET" class="mb-5 flex gap-2"><input type="search" name="q" value="<?= e($search) ?>" placeholder="Search banned users by name, email, phone..." class="flex-1 border border-slate-200 rounded-xl px-4 py-2.5 text-sm"><button class="btn-glow text-white px-5 py-2.5 rounded-xl text-sm font-semibold">Search</button></form>
<div class="space-y-3">
<?php if (!$banned_users): ?><div class="card p-8 text-center text-slate-400">No banned users found.</div><?php endif; ?>
<?php foreach ($banned_users as $u): ?>
<div class="card p-4 border-l-4 border-l-rose-500">
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
    <div class="min-w-0"><p class="font-semibold text-slate-800 truncate"><?= e($u['name']) ?></p><p class="text-xs text-slate-500 truncate"><?= e($u['email']) ?> · <?= e($u['phone'] ?? 'N/A') ?></p><p class="text-xs text-rose-600 mt-1"><strong>Reason:</strong> <?= e($u['ban_reason'] ?? 'Banned by admin') ?></p><p class="text-[11px] text-slate-400 mt-1">Banned: <?= !empty($u['banned_at']) ? e(date('d M Y, h:i A', strtotime($u['banned_at']))) : 'Date unavailable' ?></p></div>
    <form method="POST" onsubmit="return confirm('Unban <?= e(addslashes((string)$u['name'])) ?>? This user will be able to log in again.')" class="flex-shrink-0"><input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="unban_user_id" value="<?= (int)$u['id'] ?>"><button class="bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2 rounded-xl text-xs font-bold"><i class="fas fa-user-check mr-1"></i> Unban User</button></form>
  </div>
</div>
<?php endforeach; ?>
</div>
<?php require 'includes/admin_footer.php'; ?>
