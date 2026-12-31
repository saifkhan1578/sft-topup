<?php
declare(strict_types=1);
require 'config.php';

if (is_logged_in()) {
    redirect('account.php');
}

unset($_SESSION['password_reset_user_id'], $_SESSION['password_reset_email']);
flash_set('error', 'Password reset by email code is unavailable. Please contact support for help resetting your password.');
redirect('login.php');
