<?php
declare(strict_types=1);

require_once __DIR__ . '/mail_pool.php';

// Backward-compatible adapter for transactional email integrations.
// Login/signup/recovery OTP routes are disabled; the legacy OTP template below
// is retained for compatibility but is not called by the current auth pages.
// Sending still uses the multi-provider pool (config.secrets.php -> MAIL_PROVIDERS).
function mailjet_is_configured(): bool {
    return mail_pool_is_configured();
}

function mailjet_send_email(string $to_email, string $to_name, string $subject, string $html, string $text = ''): array {
    return mail_pool_send($to_email, $to_name, $subject, $html, $text);
}

function email_otp_template(string $site_name, string $otp, string $purpose): array {
    if ($purpose === 'registration') {
        $title = 'Verify your SFT TOPUP account';
        $intro = 'Use the verification code below to finish creating your account.';
    } elseif ($purpose === 'login') {
        $title = 'Your SFT TOPUP login code';
        $intro = 'Use this one-time code to finish signing in to your account.';
    } else {
        $title = 'Reset your SFT TOPUP password';
        $intro = 'Use the code below to continue resetting your password.';
    }
    $safe_site = htmlspecialchars($site_name, ENT_QUOTES, 'UTF-8');
    $safe_otp = htmlspecialchars($otp, ENT_QUOTES, 'UTF-8');
    $html = '<!doctype html><html><body style="margin:0;background:#f8fafc;font-family:Arial,sans-serif;color:#0f172a;padding:24px">'
        . '<div style="max-width:520px;margin:auto;background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:28px">'
        . '<h2 style="margin:0 0 10px">' . $safe_site . '</h2>'
        . '<p style="color:#475569">' . htmlspecialchars($intro, ENT_QUOTES, 'UTF-8') . '</p>'
        . '<div style="font-size:32px;font-weight:800;letter-spacing:8px;text-align:center;padding:18px;background:#f1f5f9;border-radius:14px;margin:22px 0">' . $safe_otp . '</div>'
        . '<p style="font-size:13px;color:#64748b">This code expires in 10 minutes. If you did not request this, you can ignore this email.</p>'
        . '</div></body></html>';
    return [$title, $html, $title . "\n\nYour code is: " . $otp . "\n\nThis code expires in 10 minutes."];
}
