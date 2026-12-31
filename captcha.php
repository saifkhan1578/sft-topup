<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

const SFT_CAPTCHA_TTL = 180;
const SFT_CAPTCHA_MAX_ATTEMPTS = 5;
// The captcha is a simple "press and hold" shield button. The ring visually
// fills over SFT_CAPTCHA_HOLD_TARGET_MS on the client. We accept a slightly
// lower value from the client to stay forgiving of timer/frame-rate jitter
// across devices, while still requiring a real, sustained press - a script
// that just fires one POST can't manufacture a plausible hold duration
// alongside a plausible "time since challenge was issued".
const SFT_CAPTCHA_HOLD_TARGET_MS = 850;
const SFT_CAPTCHA_MIN_HOLD_MS = 550;
const SFT_CAPTCHA_MAX_HOLD_MS = 20000;

function captcha_fingerprint(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    return hash('sha256', session_id() . '|' . $ip);
}

function captcha_state(): ?array
{
    $state = $_SESSION['sft_slider_captcha'] ?? null;
    return is_array($state) ? $state : null;
}

function captcha_create_challenge(): array
{
    $state = [
        'id' => bin2hex(random_bytes(18)),
        'issued_at' => time(),
        'expires_at' => time() + SFT_CAPTCHA_TTL,
        'attempts' => 0,
        'fingerprint' => captcha_fingerprint(),
    ];
    $_SESSION['sft_slider_captcha'] = $state;
    unset($_SESSION['sft_captcha_token']);
    return $state;
}

function captcha_get_or_create(): array
{
    $state = captcha_state();
    if (!$state || (int)($state['expires_at'] ?? 0) <= time()) {
        return captcha_create_challenge();
    }
    return $state;
}

function captcha_issue_token(): string
{
    $token = bin2hex(random_bytes(32));
    $_SESSION['sft_captcha_token'] = [
        'hash' => hash('sha256', $token),
        'issued_at' => time(),
        'expires_at' => time() + 120,
        'fingerprint' => captcha_fingerprint(),
    ];
    return $token;
}

function captcha_verify_hold(string $challenge_id, $hold_ms): array
{
    // Independent per-IP throttle: even if a bot keeps requesting fresh
    // challenges, it cannot hammer the verify endpoint indefinitely.
    if (!throttle_allowed('captcha', 25, 600)) {
        return ['success' => false, 'code' => 'throttled', 'message' => 'Too many attempts. Please wait a moment and try again.'];
    }
    throttle_hit('captcha', 600);

    $state = captcha_state();
    $now = time();

    if (!$state) {
        return ['success' => false, 'code' => 'missing', 'message' => 'Challenge expired. Please try again.'];
    }

    // A genuine human needs a beat to notice the button and press it. A
    // script that reads the challenge id straight off the page and
    // immediately posts a "hold" finishes in a few milliseconds - reject
    // anything implausibly fast relative to when the challenge was issued.
    $solve_seconds = $now - (int)($state['issued_at'] ?? $now);
    if ($solve_seconds < 1) {
        unset($_SESSION['sft_slider_captcha']);
        return ['success' => false, 'code' => 'too_fast', 'message' => 'Please try again.'];
    }

    $valid_id = $challenge_id !== ''
        && hash_equals((string)($state['id'] ?? ''), $challenge_id);
    $valid_session = hash_equals((string)($state['fingerprint'] ?? ''), captcha_fingerprint());
    $expires_at = (int)($state['expires_at'] ?? 0);
    $hold_value = is_numeric($hold_ms) ? (float)$hold_ms : -1;

    if (!$valid_id || !$valid_session || $expires_at <= $now) {
        unset($_SESSION['sft_slider_captcha']);
        return ['success' => false, 'code' => 'expired', 'message' => 'Challenge expired. A new one is ready.'];
    }

    $state['attempts'] = (int)($state['attempts'] ?? 0) + 1;
    $within_range = $hold_value >= SFT_CAPTCHA_MIN_HOLD_MS && $hold_value <= SFT_CAPTCHA_MAX_HOLD_MS;

    if (!$within_range || $state['attempts'] > SFT_CAPTCHA_MAX_ATTEMPTS) {
        unset($_SESSION['sft_slider_captcha']);
        return ['success' => false, 'code' => 'failed', 'message' => 'Please hold the shield a little longer.'];
    }

    unset($_SESSION['sft_slider_captcha']);
    return [
        'success' => true,
        'token' => captcha_issue_token(),
        'message' => 'Verified',
    ];
}

function captcha_consume_token(string $token): bool
{
    $stored = $_SESSION['sft_captcha_token'] ?? null;
    if (!is_array($stored) || $token === '') return false;

    $valid = hash_equals((string)($stored['hash'] ?? ''), hash('sha256', $token))
        && hash_equals((string)($stored['fingerprint'] ?? ''), captcha_fingerprint())
        && (int)($stored['expires_at'] ?? 0) > time();

    unset($_SESSION['sft_captcha_token']);
    return $valid;
}

function captcha_render(): void
{
    $state = captcha_get_or_create();
    ?>
    <div class="hold-captcha" id="hold-captcha" aria-labelledby="hold-captcha-title">
        <div class="hold-captcha-row">
            <button type="button" class="hold-btn" id="hold-btn" aria-label="Press and hold to verify you are human">
                <svg class="hold-ring" viewBox="0 0 64 64" aria-hidden="true">
                    <circle class="hold-ring-bg" cx="32" cy="32" r="28"></circle>
                    <circle class="hold-ring-fg" id="hold-ring-fg" cx="32" cy="32" r="28"></circle>
                </svg>
                <i class="fas fa-shield-halved hold-icon" id="hold-icon" aria-hidden="true"></i>
            </button>
            <div class="hold-captcha-text">
                <p class="hold-captcha-title" id="hold-captcha-title">Press &amp; hold to verify</p>
                <p class="hold-captcha-sub" id="hold-captcha-sub">Hold the shield for a second — that's it</p>
            </div>
        </div>
        <input type="hidden" name="captcha_id" id="captcha-id" value="<?= e((string)$state['id']) ?>">
        <input type="hidden" name="captcha_token" id="captcha-token" value="">
    </div>
    <?php
}
