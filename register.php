<?php
require 'config.php';
require 'includes/bot-shield.php';
require 'includes/verify-slider.php';

// Sends the visitor back to the form (keeping ?redirect=) with name / phone / email already filled in.
function sft_register_back(): void {
    $_SESSION['old_register'] = [
        'name'  => trim((string)($_POST['name'] ?? '')),
        'phone' => trim((string)($_POST['phone'] ?? '')),
        'email' => strtolower((string)preg_replace('/\s+/', '', trim((string)($_POST['email'] ?? '')))),
    ];
    $r = (string)($_REQUEST['redirect'] ?? '');
    redirect('register.php' . ($r !== '' ? '?redirect=' . urlencode($r) : ''));
}

if (is_logged_in()) {
    redirect(safe_redirect_target());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    // Honeypot: legitimate users never see or fill this field.
    if (trim((string)($_POST['website'] ?? '')) !== '') {
        flash_set('error', 'Registration could not be completed. Please try again.');
        sft_register_back();
    }

    if (!form_timing_ok((string)($_POST['form_ts'] ?? ''))) {
        flash_set('error', 'Please try again.');
        sft_register_back();
    }

    if (!throttle_allowed('register', 10, 900)) {
        flash_set('error', 'Too many attempts. Please wait a while and try again.');
        sft_register_back();
    }
    throttle_hit('register', 900);

    $bot_check = bot_shield_verify(
        (string)($_POST['bot_shield_challenge'] ?? ''),
        (string)($_POST['bot_shield_nonce'] ?? '')
    );
    if (!$bot_check['success']) {
        flash_set('error', $bot_check['message']);
        sft_register_back();
    }

    $name = trim((string)($_POST['name'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $email = strtolower((string)preg_replace('/\s+/', '', trim((string)($_POST['email'] ?? ''))));
    $password = (string)($_POST['password'] ?? '');

    if (empty($_POST['accept_policy'])) {
        flash_set('error', 'Please read and accept the Privacy Policy to create an account.');
        sft_register_back();
    }

    if ($name === '' || $phone === '' || $email === '' || $password === '') {
        flash_set('error', 'Please fill in all fields.');
        sft_register_back();
    }

    if (mb_strlen($name) < 2 || mb_strlen($name) > 80 || !preg_match('/^\+?[0-9][0-9\s().-]{6,29}$/', $phone) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash_set('error', 'Please enter a valid name, phone and email address.');
        sft_register_back();
    }

    if (strlen($password) < 8) {
        flash_set('error', 'Password must be at least 8 characters.');
        sft_register_back();
    }

    $stmt = db()->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $existing = $stmt->fetch();
    if ($existing) {
        flash_set('error', 'An account already exists with this email. Please log in instead.');
        sft_register_back();
    }

    $hashed = password_hash($password, PASSWORD_BCRYPT);
    $support_pin = str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("INSERT INTO users (name, phone, email, password, support_pin, balance, created_at, reg_ip, email_verified) VALUES (?, ?, ?, ?, ?, 0, NOW(), ?, 0)");
        $stmt->execute([$name, $phone, $email, $hashed, $support_pin, fraud_client_ip()]);
        $user_id = (int)$pdo->lastInsertId();
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Registration transaction failed: ' . $e->getMessage());
        flash_set('error', 'Registration could not be completed. Please try again.');
        sft_register_back();
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = $user_id;
    $_SESSION['reg_user_id'] = $user_id;
    $_SESSION['reg_redirect_after'] = safe_redirect_target('account.php');
    $_SESSION['reg_credentials'] = [
        'name' => $name,
        'email' => $email,
        'phone' => $phone,
        'support_pin' => $support_pin,
        'issued_at' => time(),
    ];
    $_SESSION['show_login_welcome'] = true;
    unset($_SESSION['pending_email_user_id'], $_SESSION['old_register']);
    ensure_user_referral_code($user_id);
    attach_referral_on_signup($user_id);
    if (function_exists('growth_notify')) {
        growth_notify($user_id, 'welcome', 'Welcome to ' . (string)get_setting('site_name', 'SFT TOPUP') . '!', 'Your account is ready. Add money and top up your favourite games.', 'index.php');
    }
    throttle_reset('register');
    flash_set('success', 'Account created successfully. Welcome aboard!');
    redirect('registration-success.php');
}

$old = $_SESSION['old_register'] ?? [];
unset($_SESSION['old_register']);
$redirect_qs = !empty($_GET['redirect']) ? '?redirect=' . urlencode((string)$_GET['redirect']) : '';

require 'includes/header.php';
require 'includes/auth-rgb.php';
rg_styles();
?>

<main class="rg">
    <div class="rg-strip" aria-hidden="true"></div>
    <div class="rg-orbit" aria-hidden="true"><i class="rg-dot-red"></i><i class="rg-dot-green"></i><i class="rg-dot-blue"></i></div>
    <div class="rg-inner">
        <span class="rg-brand"><i class="fas fa-bolt"></i><?= e((string)get_setting('site_name', 'SFT TOPUP')) ?></span>
        <h1>Create your account</h1>
        <p class="rg-sub">It takes about a minute. Top up right after.</p>

        <?php rg_tabs('register', $redirect_qs); ?>

        <button type="button" id="google-register-btn" class="rg-google"><?php rg_google_icon(); ?> Continue with Google</button>
        <p class="rg-note">By continuing with Google you agree to our <a href="privacy-policy.php" target="_blank" rel="noopener">Privacy Policy</a>.</p>

        <div class="rg-or">or sign up with email</div>

        <form method="POST" id="registration-form" novalidate action="register.php<?= e($redirect_qs) ?>">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="redirect" value="<?= e($_GET['redirect'] ?? '') ?>">
            <input type="hidden" name="form_ts" value="<?= e(form_timing_token()) ?>">
            <div class="honeypot" aria-hidden="true">
                <label for="website">Website</label>
                <input type="text" name="website" id="website" tabindex="-1" autocomplete="off">
            </div>

            <div class="rg-row">
                <div class="rg-field">
                    <label for="reg-name">Name</label>
                    <div class="rg-input"><input id="reg-name" type="text" name="name" required maxlength="80" autocomplete="name" placeholder="Full name" value="<?= e((string)($old['name'] ?? '')) ?>"></div>
                </div>
                <div class="rg-field">
                    <label for="reg-phone">Phone</label>
                    <div class="rg-input"><input id="reg-phone" type="tel" name="phone" required maxlength="30" autocomplete="tel" inputmode="tel" placeholder="01XXXXXXXXX" value="<?= e((string)($old['phone'] ?? '')) ?>"></div>
                </div>
            </div>

            <div class="rg-field">
                <label for="reg-email">Email</label>
                <div class="rg-input"><input id="reg-email" type="email" name="email" required autocomplete="email" autocapitalize="none" spellcheck="false" placeholder="you@gmail.com" value="<?= e((string)($old['email'] ?? '')) ?>"></div>
                <p class="rg-hint">Use an email address you can access for account updates.</p>
            </div>

            <div class="rg-field">
                <label for="reg-pass">Password</label>
                <div class="rg-input has-toggle">
                    <input type="password" name="password" id="reg-pass" required minlength="8" autocomplete="new-password" placeholder="At least 8 characters">
                    <button type="button" class="rg-toggle" data-target="reg-pass" onclick="rgTogglePass(this)" aria-label="Show password">Show</button>
                </div>
                <div class="rg-meter" id="pw-meter" data-s="0" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
                <p class="rg-hint" id="pw-hint">Use 8 or more characters.</p>
            </div>

            <label class="rg-check">
                <input type="checkbox" name="accept_policy" id="accept-policy" value="1" required>
                <span>I have read and agree to the <a href="privacy-policy.php" target="_blank" rel="noopener">Privacy Policy</a>.</span>
            </label>

            <?php verify_slider_render('register'); ?>

            <button type="submit" id="register-submit" class="rg-btn">Create account</button>
        </form>

        <p class="rg-foot">Already have an account? <a href="login.php<?= e($redirect_qs) ?>">Log in</a></p>
    </div>
</main>

<?php rg_toggle_script(); ?>
<script>
(() => {
    // Simple strength hint: length + mix of letters, numbers and symbols.
    const pass = document.getElementById('reg-pass');
    const meter = document.getElementById('pw-meter');
    const hint = document.getElementById('pw-hint');
    if (!pass || !meter || !hint) return;
    const words = ['Use 8 or more characters.', 'Too short or too simple.', 'Okay. Add more to make it stronger.', 'Good password.', 'Strong password.'];
    pass.addEventListener('input', () => {
        const v = pass.value;
        let score = 0;
        if (v.length >= 8) score++;
        if (v.length >= 12) score++;
        if (/[a-z]/.test(v) && /[A-Z]/.test(v)) score++;
        if (/\d/.test(v) && /[^A-Za-z0-9]/.test(v)) score++;
        if (v.length === 0) score = -1;
        else if (v.length < 8) score = 0;
        const level = score < 0 ? 0 : Math.max(1, Math.min(4, score));
        meter.dataset.s = String(level);
        hint.textContent = words[score < 0 ? 0 : (score === 0 ? 1 : Math.min(score + 1, 4))];
    });
})();
</script>

<?php verify_slider_script('#registration-form', '#register-submit', 'register'); ?>
<script>
(() => {
    // Keep the typed email + password in THIS browser tab only (never on the server), so the
    // success page can offer an optional "Save as file". Cleared on every fresh load of this page.
    try { sessionStorage.removeItem('sft_reg_creds'); } catch (e) {}
    const form = document.getElementById('registration-form');
    if (!form) return;
    form.addEventListener('submit', () => {
        try {
            const em = document.getElementById('reg-email').value.trim().toLowerCase();
            const pw = document.getElementById('reg-pass').value;
            if (em && pw) sessionStorage.setItem('sft_reg_creds', JSON.stringify({ email: em, password: pw }));
        } catch (e) {}
    });
})();
</script>

<?php require 'includes/google-auth-client.php'; ?>

<?php require 'includes/footer.php'; ?>
