<?php
declare(strict_types=1);
require 'config.php';

if (is_logged_in()) {
    redirect(safe_redirect_target('account.php'));
}

unset($_SESSION['pending_email_user_id']);
flash_set('error', 'Email OTP verification has been removed. Sign in with your email and password.');
redirect('login.php');
