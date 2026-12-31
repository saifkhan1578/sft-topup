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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login — <?= e($site_name_adm) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { font-family: 'Inter', sans-serif; }
        .font-display { font-family: 'Outfit', sans-serif; }
        body {
            background:
                radial-gradient(60% 40% at 15% 0%, rgba(16,185,129,0.22), transparent 60%),
                radial-gradient(50% 35% at 100% 10%, rgba(245,158,11,0.2), transparent 60%),
                #05070d;
            min-height: 100vh;
        }
        .glass { background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.09); backdrop-filter: blur(18px); }
        .grad-brand { background: linear-gradient(135deg,#6ee7b7 0%,#10b981 45%,#047857 100%); }
        .btn-glow { background: linear-gradient(135deg,#6ee7b7,#10b981 55%,#047857); box-shadow: 0 8px 24px -6px rgba(16,185,129,0.55); color:#ffffff; }
        .shadow-glow { box-shadow: 0 0 30px -5px rgba(16,185,129,0.5); }
        input { background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.14); color: #e6e9f5; }
        input:focus { outline: none; border-color: #10b981; box-shadow: 0 0 0 3px rgba(16,185,129,0.18); }
        input::placeholder { color: #6b7280; }
    </style>
</head>
<body class="flex items-center justify-center p-4">
<div class="w-full max-w-sm">
    <div class="glass rounded-2xl p-8">
        <div class="text-center mb-6">
            <div class="w-16 h-16 grad-brand rounded-2xl flex items-center justify-center mx-auto mb-3 shadow-glow">
                <i class="fas fa-shield-halved text-[#ffffff] text-2xl"></i>
            </div>
            <h1 class="text-xl font-display font-bold text-white">Admin Login</h1>
            <p class="text-sm text-slate-400 mt-1"><?= e($site_name_adm) ?> Control Panel</p>
        </div>

        <?php if (!empty($error)): ?>
        <div class="bg-rose-500/15 text-rose-300 p-3 rounded-xl text-sm mb-4 flex items-center gap-2">
            <i class="fas fa-circle-exclamation"></i> <?= e($error) ?>
        </div>
        <?php endif; ?>

        <form method="POST" action="<?= e(admin_url('login.php')) ?>" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <div>
                <label class="block text-slate-300 text-xs font-bold mb-2 uppercase tracking-wide">Username</label>
                <input type="text" name="username" required class="w-full px-4 py-3 rounded-xl text-sm" placeholder="admin">
            </div>
            <div>
                <label class="block text-slate-300 text-xs font-bold mb-2 uppercase tracking-wide">Password</label>
                <input type="password" name="password" required class="w-full px-4 py-3 rounded-xl text-sm" placeholder="••••••••">
            </div>
            <button type="submit" class="w-full btn-glow text-[#ffffff] font-bold py-3 rounded-xl transition">
                <i class="fas fa-right-to-bracket mr-1"></i> Login
            </button>
        </form>
    </div>
    <p class="text-center text-xs text-slate-600 mt-4">Authorized personnel only</p>
</div>
</body>
</html>
