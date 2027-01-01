<?php
require '../config.php';

if (!empty($_SESSION['admin_id'])) {
    admin_redirect('index.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    
    // Simple Brute-Force Protection
    $ip = $_SERVER['REMOTE_ADDR'];
    $max_attempts = 5;
    $lockout_time = 15 * 60; // 15 minutes
    
    // Ensure the login_attempts table exists (or create it on the fly if not for ease of deployment)
    db()->exec("CREATE TABLE IF NOT EXISTS login_attempts (
        ip_address VARCHAR(45) PRIMARY KEY,
        attempts INT NOT NULL DEFAULT 1,
        last_attempt DATETIME NOT NULL
    )");
    
    $stmt = db()->prepare("SELECT attempts, last_attempt FROM login_attempts WHERE ip_address = ?");
    $stmt->execute([$ip]);
    $attempt_data = $stmt->fetch();
    
    if ($attempt_data && $attempt_data['attempts'] >= $max_attempts && (time() - strtotime($attempt_data['last_attempt'])) < $lockout_time) {
        $error = 'Too many failed attempts. Please try again after 15 minutes.';
    } else {
        $stmt = db()->prepare("SELECT * FROM admins WHERE username = ?");
        $stmt->execute([$username]);
        $admin = $stmt->fetch();

        if ($admin && password_verify($password, $admin['password'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = $admin['id'];
            $_SESSION['admin_last_seen'] = time();
            $_SESSION['admin_username'] = $admin['username'];
            remember_admin_login((int)$admin['id'], (string)$admin['username']);
            db()->prepare("DELETE FROM login_attempts WHERE ip_address = ?")->execute([$ip]);
            admin_redirect('index.php');
        } else {
            $error = 'Invalid username or password.';
            if ($attempt_data) {
                db()->prepare("UPDATE login_attempts SET attempts = attempts + 1, last_attempt = NOW() WHERE ip_address = ?")->execute([$ip]);
            } else {
                db()->prepare("INSERT INTO login_attempts (ip_address, attempts, last_attempt) VALUES (?, 1, NOW())")->execute([$ip]);
            }
        }
    }
}
$site_name_adm = get_setting('site_name', 'SFT TOPUP');
require '../includes/auth-rgb.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Login — <?= e($site_name_adm) ?></title>
<?php rg_styles(); ?>
<style>
    body { margin:0; }
    .rg { display:flex; align-items:center; justify-content:center; min-height:100svh; }
    .rg-inner { width:min(100%,440px); padding:38px 26px !important; text-align:center; }
    .rg1-logo { width:64px; height:64px; margin:0 auto 16px; border-radius:20px; display:grid; place-items:center;
        color:#fff; font-size:26px; font-weight:900; background:linear-gradient(140deg,#20c995,#067457);
        box-shadow:0 14px 30px -12px rgba(5,112,83,.7); }
    .rg1-brand { font-size:13px; font-weight:800; letter-spacing:.14em; color:#087d5d; text-transform:uppercase; }
    .rg h1 { margin:12px 0 8px !important; font-size:27px !important; letter-spacing:-.03em !important; }
    .rg-sub { margin:0 auto; max-width:none; font-size:13px; line-height:1.55; }
    .rg-google { min-height:54px; margin:28px 0 14px; border-radius:15px !important; font-size:14.5px !important;
        box-shadow:0 10px 24px -16px rgba(29,75,67,.55) !important; }
    .rg1-terms { margin:0; font-size:10.5px; color:#93a3a7; line-height:1.5; }
    .rg1-error { margin:14px 0 0; padding:10px 12px; border-radius:12px; font-size:12.5px; color:#8a263c; background:#fff1f3; border:1px solid #ffd2da; }
</style>
</head>
<body>
<main class="rg">
    <div class="rg-strip" aria-hidden="true"></div>
    <div class="rg-orbit" aria-hidden="true"><i class="rg-dot-red"></i><i class="rg-dot-green"></i><i class="rg-dot-blue"></i></div>
    <div class="rg-inner">
        <div class="rg1-logo" aria-hidden="true">S</div>
        <div class="rg1-brand"><?= e($site_name_adm) ?></div>
        <h1>Admin Login</h1>
        <p class="rg-sub">Control panel, one tap login.<br>Authorized account only.</p>
        <button type="button" id="google-admin-btn" class="rg-google" data-admin="1" data-endpoint="../firebase-login.php"><?php rg_google_icon(); ?> Continue with Google</button>
        <?php if (!empty($error)): ?><p class="rg1-error"><?= e($error) ?></p><?php endif; ?>
        <p class="rg1-terms">Only the owner's Google account can enter.</p>
    </div>
</main>
<?php require '../includes/google-auth-client.php'; ?>
</body>
</html>
