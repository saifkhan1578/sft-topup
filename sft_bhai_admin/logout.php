<?php
require '../config.php';

// Same CSRF-token requirement as the customer-facing logout.php — see the
// comment there for why a bare GET link is no longer enough on its own.
$token_ok = isset($_GET['t']) && hash_equals((string)($_SESSION['csrf_token'] ?? ''), (string)$_GET['t']);
if (!$token_ok) {
    $safe_token = csrf_token();
    ?>
    <!doctype html>
    <html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Confirm Logout</title>
    <style>body{font-family:system-ui,sans-serif;background:#0f172a;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0;padding:20px;}
    .box{background:#1e293b;border-radius:18px;padding:28px 24px;max-width:340px;text-align:center;box-shadow:0 20px 40px -24px rgba(0,0,0,.5);}
    .box i{font-size:30px;color:#fb7185;margin-bottom:10px;display:block;}
    a.btn{display:inline-block;margin-top:16px;background:#fb7185;color:#1e1b2e;text-decoration:none;font-weight:700;padding:11px 22px;border-radius:12px;font-size:14px;}
    a.cancel{display:block;margin-top:10px;color:#94a3b8;font-size:13px;text-decoration:none;}</style>
    </head><body><div class="box">
        <i>&#9888;</i>
        <p style="font-weight:700;color:#f1f5f9;margin:0 0 4px;">Log out of Admin Panel?</p>
        <a class="btn" href="logout.php?t=<?= urlencode($safe_token) ?>">Yes, log me out</a>
        <a class="cancel" href="index.php">Cancel</a>
    </div></body></html>
    <?php
    exit;
}

forget_remembered_admin();
unset($_SESSION['admin_id'], $_SESSION['admin_username'], $_SESSION['admin_last_seen']);
admin_redirect('login.php');
