<?php
require 'config.php';
require_login();

// Registration metadata stays tied to the currently authenticated user. The
// password is intentionally one-time/session-only; the saved profile fields
// are re-read from the database after a reload.
$registration_user_id = (int)($_SESSION['reg_user_id'] ?? 0);
if (!$registration_user_id || $registration_user_id !== (int)$_SESSION['user_id']) {
    redirect('account.php');
}

$user = get_user();
if (!$user) redirect('account.php');

$creds = $_SESSION['reg_credentials'] ?? null;
unset($_SESSION['reg_credentials']);
$show_password = false;
$continue_target = safe_redirect_target('account.php');
if (isset($_SESSION['reg_redirect_after'])) { $continue_target = (string)$_SESSION['reg_redirect_after']; unset($_SESSION['reg_redirect_after']); }
$name = (string)$user['name'];
$email = (string)$user['email'];
$phone = (string)($user['phone'] ?? '');
$support_pin = (string)($user['support_pin'] ?? '');
$password = $show_password ? (string)$creds['password'] : '';

require 'includes/header.php';
?>

<section class="animate-fade-in pt-3">
    <div class="auth-hero mb-5 text-center">
        <div class="relative">
            <div class="auth-badge mx-auto mb-4">
                <i class="fas fa-circle-check text-white text-2xl"></i>
            </div>
            <h2 class="text-2xl font-display font-extrabold text-slate-800">Account Created!</h2>
            <p class="text-sm text-slate-500 mt-1.5">Your account is ready to use</p>
        </div>
    </div>

    <div class="glass rounded-3xl p-6">
        <div class="rounded-2xl p-4 mb-4" style="background: rgba(16,185,129,.10); border: 1px solid rgba(16,185,129,.22);">
            <p class="text-xs text-emerald-700 leading-relaxed m-0"><i class="fas fa-shield-halved mr-1"></i>Your account was created successfully. Your password is stored securely and is never shown on this page.</p>
        </div>
<dl class="space-y-3 text-sm mb-5">
            <div class="flex justify-between gap-3 border-b border-slate-100 pb-2">
                <dt class="text-slate-500 font-semibold">Name</dt>
                <dd class="text-slate-800 font-bold text-right"><?= e($name) ?></dd>
            </div>
            <div class="flex justify-between gap-3 border-b border-slate-100 pb-2">
                <dt class="text-slate-500 font-semibold">Email</dt>
                <dd class="text-slate-800 font-bold text-right break-all"><?= e($email) ?></dd>
            </div>
            <div class="flex justify-between gap-3 border-b border-slate-100 pb-2">
                <dt class="text-slate-500 font-semibold">Phone</dt>
                <dd class="text-slate-800 font-bold text-right"><?= e($phone) ?></dd>
            </div>
<div class="flex justify-between gap-3">
                <dt class="text-slate-500 font-semibold">Support PIN</dt>
                <dd class="text-slate-800 font-bold text-right font-mono"><?= e($support_pin) ?></dd>
            </div>
        </dl>

        <div id="save-box" class="hidden rounded-2xl p-4 mb-4" style="background:rgba(79,70,229,.07); border:1px solid rgba(79,70,229,.18);">
            <p class="text-sm font-bold text-slate-800 m-0 mb-1"><i class="fas fa-file-arrow-down mr-1" style="color:#4f46e5;"></i>Save your login details? <span class="text-slate-400 font-semibold">(optional)</span></p>
            <p class="text-xs text-slate-500 leading-relaxed m-0 mb-3">Download a small file with your email, password and Support PIN. Keep it somewhere private, and do not share it with anyone.</p>
            <button type="button" id="save-creds-btn" class="w-full py-3 rounded-2xl text-sm font-extrabold text-white" style="background:linear-gradient(120deg,#4f46e5,#7c3aed); border:0; cursor:pointer;">
                <i class="fas fa-download mr-1"></i> Save as file
            </button>
            <p id="save-done" class="hidden text-xs font-bold text-emerald-600 text-center m-0 mt-2"><i class="fas fa-circle-check mr-1"></i> File saved. Keep it safe.</p>
        </div>

        <a href="<?= e($continue_target) ?>" id="continue-btn" class="block w-full text-center py-3.5 rounded-2xl text-sm font-extrabold no-underline" style="color:#4f46e5; background:#fff; border:1.5px solid rgba(79,70,229,.25);">
            Continue to Dashboard <i class="fas fa-arrow-right ml-1"></i>
        </a>
    </div>
</section>

<script>
(() => {
    // The password never touches the server again. It was kept in this browser tab only
    // (sessionStorage) while you registered, and is wiped as soon as you leave this page.
    let creds = null;
    try { creds = JSON.parse(sessionStorage.getItem('sft_reg_creds') || 'null'); } catch (e) {}
    try { sessionStorage.removeItem('sft_reg_creds'); } catch (e) {}

    const box = document.getElementById('save-box');
    const btn = document.getElementById('save-creds-btn');
    const done = document.getElementById('save-done');
    if (!creds || !creds.password || !box || !btn) return;
    box.classList.remove('hidden');

    const site = <?= json_encode((string)get_setting('site_name', 'SFT TOPUP')) ?>;
    const pin  = <?= json_encode($support_pin) ?>;
    const name = <?= json_encode($name) ?>;

    btn.addEventListener('click', () => {
        const lines = [
            site + ' - Login Details',
            '==============================',
            'Name        : ' + name,
            'Login ID    : ' + (creds.email || <?= json_encode($email) ?>),
            'Password    : ' + creds.password,
            'Support PIN : ' + pin,
            '==============================',
            'Saved on    : ' + new Date().toLocaleString(),
            '',
            'Keep this file private. Delete it if you no longer need it.'
        ];
        const blob = new Blob([lines.join('\r\n')], { type: 'text/plain;charset=utf-8' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = site.replace(/[^a-z0-9]+/gi, '_') + '_login.txt';
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(() => URL.revokeObjectURL(a.href), 2000);
        creds = null;
        btn.disabled = true; btn.style.opacity = '.6';
        if (done) done.classList.remove('hidden');
    });
})();
</script>

<?php require 'includes/footer.php'; ?>
