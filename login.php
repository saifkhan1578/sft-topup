<?php
require 'config.php';

if (is_logged_in()) {
    redirect(safe_redirect_target());
}

require 'includes/header.php';
require 'includes/auth-rgb.php';
rg_styles();
?>
<style>
    /* Design #1 (Saif's pick): centered white card, Google only.
       Background animation stays exactly as rg_styles() provides. */
    .rg { display:flex; align-items:center; justify-content:center; min-height:calc(100svh - 120px); }
    .rg-inner { width:min(100%,440px); padding:38px 26px !important; text-align:center; }
    .rg1-logo { width:64px; height:64px; margin:0 auto 16px; border-radius:20px; display:grid; place-items:center;
        color:#fff; font-size:26px; font-weight:900; letter-spacing:-.02em;
        background:linear-gradient(140deg,#20c995,#067457); box-shadow:0 14px 30px -12px rgba(5,112,83,.7); }
    .rg1-brand { font-size:13px; font-weight:800; letter-spacing:.14em; color:#087d5d; text-transform:uppercase; }
    .rg h1 { margin:12px 0 8px !important; font-size:27px !important; letter-spacing:-.03em !important; }
    .rg-sub { margin:0 auto; max-width:none; font-size:13px; line-height:1.55; }
    .rg-google { min-height:54px; margin:28px 0 14px; border-radius:15px !important; font-size:14.5px !important;
        box-shadow:0 10px 24px -16px rgba(29,75,67,.55) !important; }
    .rg1-terms { margin:0; font-size:10.5px; color:#93a3a7; line-height:1.5; }
    .rg1-terms a { color:#087d5d; font-weight:700; text-decoration:none; }
    .rg1-terms a:hover { text-decoration:underline; text-underline-offset:2px; }
    @media (max-width:380px) { .rg-inner { padding:32px 20px !important; } }
</style>

<main class="rg">
    <div class="rg-strip" aria-hidden="true"></div>
    <div class="rg-orbit" aria-hidden="true"><i class="rg-dot-red"></i><i class="rg-dot-green"></i><i class="rg-dot-blue"></i></div>
    <div class="rg-inner">
        <div class="rg1-logo" aria-hidden="true">S</div>
        <div class="rg1-brand"><?= e((string)get_setting('site_name', 'SFT TOPUP')) ?></div>
        <h1>Welcome</h1>
        <p class="rg-sub">Instant game top-up, one tap login.<br>No password needed.</p>

        <button type="button" id="google-login-btn" class="rg-google"><?php rg_google_icon(); ?> Continue with Google</button>

        <p class="rg1-terms">By continuing, you agree to our <a href="privacy-policy.php#terms" target="_blank" rel="noopener">Terms</a> &amp; <a href="privacy-policy.php" target="_blank" rel="noopener">Privacy Policy</a></p>
    </div>
</main>

<?php require 'includes/google-auth-client.php'; ?>

<?php require 'includes/footer.php'; ?>
