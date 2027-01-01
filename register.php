<?php
require 'config.php';

// Google-only sign-in: registration and login are the same one-tap flow.
// Referral ?ref= is captured into a cookie by config.php before this runs.
if (is_logged_in()) {
    redirect(safe_redirect_target());
}

$redirect = (string)($_GET['redirect'] ?? '');
redirect('login.php' . ($redirect !== '' ? '?redirect=' . urlencode($redirect) : ''));
