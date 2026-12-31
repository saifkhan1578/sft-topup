<?php
require 'config.php';
require 'includes/bot-shield.php';
require 'includes/verify-slider.php';

if (is_logged_in()) {
    redirect(safe_redirect_target());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    // Honeypot: a real visitor never sees or fills this field. Bots that
    // auto-fill every input on the form give themselves away here.
    if (trim((string)($_POST['website'] ?? '')) !== '') {
        flash_set('error', 'Login could not be completed. Please try again.');
        redirect('login.php' . (!empty($_REQUEST['redirect']) ? '?redirect=' . urlencode((string)$_REQUEST['redirect']) : ''));
    }

    // Reject submissions that arrive faster than a human could possibly
    // type an email and password.
    if (!form_timing_ok((string)($_POST['form_ts'] ?? ''))) {
        flash_set('error', 'Please try again.');
        redirect('login.php' . (!empty($_REQUEST['redirect']) ? '?redirect=' . urlencode((string)$_REQUEST['redirect']) : ''));
    }

    // Per-IP brute-force throttle, independent of which account is being
    // targeted, so credential-stuffing bots can't just rotate emails.
    if (!throttle_allowed('login', 8, 600)) {
        flash_set('error', 'Too many login attempts. Please wait a few minutes and try again.');
        redirect('login.php' . (!empty($_REQUEST['redirect']) ? '?redirect=' . urlencode((string)$_REQUEST['redirect']) : ''));
    }

    // Verify the server-checked proof-of-work bound to the visible slider.
    $bot_check = bot_shield_verify(
        (string)($_POST['bot_shield_challenge'] ?? ''),
        (string)($_POST['bot_shield_nonce'] ?? '')
    );
    if (!$bot_check['success']) {
        flash_set('error', $bot_check['message']);
        redirect('login.php' . (!empty($_REQUEST['redirect']) ? '?redirect=' . urlencode((string)$_REQUEST['redirect']) : ''));
    }

    $email = strtolower((string)preg_replace('/\s+/', '', trim((string)($_POST['email'] ?? ''))));
    $password = (string)($_POST['password'] ?? '');

    if (empty($email) || empty($password)) {
        flash_set('error', 'Please fill in all fields.');
        redirect('login.php' . (!empty($_REQUEST['redirect']) ? '?redirect=' . urlencode((string)$_REQUEST['redirect']) : ''));
    }

    $stmt = db()->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password'])) {
        if ((int)($user['account_status'] ?? 1) !== 1) { flash_set('error', 'Your account is currently blocked. Please contact support.'); redirect('login.php'); }
        throttle_reset('login');
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['show_login_welcome'] = true;
        unset($_SESSION['reg_credentials'], $_SESSION['reg_user_id']);
        flash_set('success', 'Logged in successfully!');
        redirect(safe_redirect_target());
    } else {
        throttle_hit('login', 600);
        $_SESSION['old_login_email'] = $email;
        flash_set('error', 'Incorrect email or password.');
        redirect('login.php' . (!empty($_REQUEST['redirect']) ? '?redirect=' . urlencode((string)$_REQUEST['redirect']) : ''));
    }
}

$old_login_email = (string)($_SESSION['old_login_email'] ?? '');
unset($_SESSION['old_login_email']);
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
        <h1>Welcome back</h1>
        <p class="rg-sub">Log in to top up your games in seconds.</p>

        <?php rg_tabs('login', $redirect_qs); ?>

        <button type="button" id="google-login-btn" class="rg-google"><?php rg_google_icon(); ?> Continue with Google</button>
        <p class="rg-note">By continuing you agree to our <a href="privacy-policy.php" target="_blank" rel="noopener">Privacy Policy</a>.</p>

        <div class="rg-or">or log in with email</div>

        <form method="POST" id="login-form" action="login.php<?= e($redirect_qs) ?>">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="redirect" value="<?= e($_GET['redirect'] ?? '') ?>">
            <input type="hidden" name="form_ts" value="<?= e(form_timing_token()) ?>">
            <div class="honeypot" aria-hidden="true">
                <label for="login-website">Website</label>
                <input type="text" name="website" id="login-website" tabindex="-1" autocomplete="off">
            </div>

            <div class="rg-field">
                <label for="login-email">Email</label>
                <div class="rg-input"><input type="email" name="email" id="login-email" required inputmode="email" autocomplete="email" autocapitalize="none" spellcheck="false" placeholder="you@gmail.com" value="<?= e($old_login_email) ?>"></div>
            </div>

            <div class="rg-field">
                <label for="login-pass">Password</label>
                <div class="rg-input has-toggle">
                    <input type="password" name="password" id="login-pass" required autocomplete="current-password" placeholder="Your password">
                    <button type="button" class="rg-toggle" data-target="login-pass" onclick="rgTogglePass(this)" aria-label="Show password">Show</button>
                </div>
            </div>

            <?php verify_slider_render('login'); ?>

            <button type="submit" id="login-submit" class="rg-btn">Log in</button>
        </form>

        <p class="rg-foot">New here? <a href="register.php<?= e($redirect_qs) ?>">Create an account</a></p>
    </div>
</main>

<?php rg_toggle_script(); ?>

<?php verify_slider_script('#login-form', '#login-submit', 'login'); ?>

<?php require 'includes/google-auth-client.php'; ?>

<?php require 'includes/footer.php'; ?>
