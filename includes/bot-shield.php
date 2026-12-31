<?php
declare(strict_types=1);

// ============================================================================
// SFT BOT SHIELD — invisible proof-of-work verification
// ----------------------------------------------------------------------------
// Replaces the old "press & hold the shield" captcha. There is nothing for a
// real visitor to solve, click, or hold: the browser silently does a small
// amount of cryptographic work (a few thousand SHA-256 hashes, well under a
// second on any modern phone) before the submit button unlocks. A scripted
// bot posting the form directly - without running that JS - can never
// produce a valid answer, and doing the work in bulk to spam the endpoint
// is deliberately made too slow to be worth it.
//
// This sits alongside (not instead of) the existing honeypot field,
// timing check and per-IP throttle already used across the site.
// ============================================================================

require_once __DIR__ . '/../config.php';

// Number of leading hex-zero characters required in the resulting hash.
// Each extra character roughly multiplies the average work by 16x.
// 4 -> ~65,536 attempts on average (well under a second in JS on a phone).
// Raise to 5 if you ever see determined bots getting through.
const BOT_SHIELD_DIFFICULTY = 4;
const BOT_SHIELD_TTL = 300; // seconds a challenge stays valid

function bot_shield_fingerprint(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    return hash('sha256', session_id() . '|' . $ip);
}

function bot_shield_state(): ?array
{
    $state = $_SESSION['sft_bot_shield'] ?? null;
    return is_array($state) ? $state : null;
}

function bot_shield_create(): array
{
    $state = [
        'value' => bin2hex(random_bytes(20)),
        'difficulty' => BOT_SHIELD_DIFFICULTY,
        'issued_at' => time(),
        'expires_at' => time() + BOT_SHIELD_TTL,
        'fingerprint' => bot_shield_fingerprint(),
    ];
    $_SESSION['sft_bot_shield'] = $state;
    return $state;
}

function bot_shield_get_or_create(): array
{
    $state = bot_shield_state();
    if (!$state || (int)($state['expires_at'] ?? 0) <= time()) {
        return bot_shield_create();
    }
    return $state;
}

/**
 * Verifies a client-submitted proof-of-work answer. Always consumes the
 * current challenge (one-time use) so a captured answer can't be replayed.
 */
function bot_shield_verify(string $challenge, string $nonce): array
{
    if (!throttle_allowed('bot_shield', 40, 600)) {
        return ['success' => false, 'message' => 'Too many attempts. Please wait a moment and try again.'];
    }
    throttle_hit('bot_shield', 600);

    $state = bot_shield_state();
    unset($_SESSION['sft_bot_shield']); // one-time use, win or lose

    if (!$state) {
        return ['success' => false, 'message' => 'Your session expired. Please reload the page and try again.'];
    }
    if ((int)($state['expires_at'] ?? 0) <= time()) {
        return ['success' => false, 'message' => 'That took too long. Please reload the page and try again.'];
    }
    if (!hash_equals((string)$state['fingerprint'], bot_shield_fingerprint())) {
        return ['success' => false, 'message' => 'Your session expired. Please reload the page and try again.'];
    }
    if (!hash_equals((string)$state['value'], $challenge)) {
        return ['success' => false, 'message' => 'Please reload the page and try again.'];
    }
    if (!ctype_digit($nonce) || strlen($nonce) > 20) {
        return ['success' => false, 'message' => 'Verification failed. Please reload the page and try again.'];
    }

    $difficulty = (int)$state['difficulty'];
    $hash = hash('sha256', $challenge . ':' . $nonce);
    if (substr($hash, 0, $difficulty) !== str_repeat('0', $difficulty)) {
        return ['success' => false, 'message' => 'Verification failed. Please reload the page and try again.'];
    }

    return ['success' => true];
}

/**
 * Renders the hidden fields + the invisible "Verifying your browser…" state.
 * The JS at the bottom of the page (bot_shield_script()) does the actual work
 * and flips the submit button on once solved.
 */
function bot_shield_render(): void
{
    $state = bot_shield_get_or_create();
    ?>
    <div class="bot-shield" id="bot-shield" data-difficulty="<?= (int)$state['difficulty'] ?>">
        <input type="hidden" name="bot_shield_challenge" id="bot-shield-challenge" value="<?= e((string)$state['value']) ?>">
        <input type="hidden" name="bot_shield_nonce" id="bot-shield-nonce" value="">
        <div class="bot-shield-row" id="bot-shield-row">
            <i class="fas fa-shield-halved bot-shield-ic"></i>
            <span id="bot-shield-text">Securing this form…</span>
        </div>
    </div>
    <?php
}

/**
 * Outputs the shared client-side script. Include this once, near the bottom
 * of any page that calls bot_shield_render(). $submit_selector is the
 * submit button to disable until the proof is solved.
 */
function bot_shield_script(string $form_selector, string $submit_selector): void
{
    ?>
    <script>
    (() => {
        const form = document.querySelector(<?= json_encode($form_selector) ?>);
        const submitBtn = document.querySelector(<?= json_encode($submit_selector) ?>);
        const row = document.getElementById('bot-shield-row');
        const label = document.getElementById('bot-shield-text');
        const nonceField = document.getElementById('bot-shield-nonce');
        const challengeField = document.getElementById('bot-shield-challenge');
        const shieldWrap = document.getElementById('bot-shield');
        if (!form || !submitBtn || !nonceField || !challengeField) return;

        // Minimal, self-contained SHA-256 - fast enough for a short PoW loop
        // and avoids the per-call overhead of the async Web Crypto API.
        function sha256Hex(message) {
            const K = [
                0x428a2f98,0x71374491,0xb5c0fbcf,0xe9b5dba5,0x3956c25b,0x59f111f1,0x923f82a4,0xab1c5ed5,
                0xd807aa98,0x12835b01,0x243185be,0x550c7dc3,0x72be5d74,0x80deb1fe,0x9bdc06a7,0xc19bf174,
                0xe49b69c1,0xefbe4786,0x0fc19dc6,0x240ca1cc,0x2de92c6f,0x4a7484aa,0x5cb0a9dc,0x76f988da,
                0x983e5152,0xa831c66d,0xb00327c8,0xbf597fc7,0xc6e00bf3,0xd5a79147,0x06ca6351,0x14292967,
                0x27b70a85,0x2e1b2138,0x4d2c6dfc,0x53380d13,0x650a7354,0x766a0abb,0x81c2c92e,0x92722c85,
                0xa2bfe8a1,0xa81a664b,0xc24b8b70,0xc76c51a3,0xd192e819,0xd6990624,0xf40e3585,0x106aa070,
                0x19a4c116,0x1e376c08,0x2748774c,0x34b0bcb5,0x391c0cb3,0x4ed8aa4a,0x5b9cca4f,0x682e6ff3,
                0x748f82ee,0x78a5636f,0x84c87814,0x8cc70208,0x90befffa,0xa4506ceb,0xbef9a3f7,0xc67178f2
            ];
            let h0=0x6a09e667,h1=0xbb67ae85,h2=0x3c6ef372,h3=0xa54ff53a,h4=0x510e527f,h5=0x9b05688c,h6=0x1f83d9ab,h7=0x5be0cd19;

            const bytes = new TextEncoder().encode(message);
            const bitLen = bytes.length * 8;
            let padLen = ((bytes.length + 8) >> 6) + 1;
            const buf = new Uint8Array(padLen * 64);
            buf.set(bytes);
            buf[bytes.length] = 0x80;
            const view = new DataView(buf.buffer);
            view.setUint32(buf.length - 4, bitLen >>> 0);
            view.setUint32(buf.length - 8, Math.floor(bitLen / 4294967296));

            const w = new Uint32Array(64);
            const rotr = (x, n) => (x >>> n) | (x << (32 - n));

            for (let chunk = 0; chunk < buf.length; chunk += 64) {
                for (let i = 0; i < 16; i++) w[i] = view.getUint32(chunk + i * 4);
                for (let i = 16; i < 64; i++) {
                    const s0 = rotr(w[i-15],7) ^ rotr(w[i-15],18) ^ (w[i-15] >>> 3);
                    const s1 = rotr(w[i-2],17) ^ rotr(w[i-2],19) ^ (w[i-2] >>> 10);
                    w[i] = (w[i-16] + s0 + w[i-7] + s1) | 0;
                }
                let a=h0,b=h1,c=h2,d=h3,e=h4,f=h5,g=h6,h=h7;
                for (let i = 0; i < 64; i++) {
                    const S1 = rotr(e,6) ^ rotr(e,11) ^ rotr(e,25);
                    const ch = (e & f) ^ (~e & g);
                    const t1 = (h + S1 + ch + K[i] + w[i]) | 0;
                    const S0 = rotr(a,2) ^ rotr(a,13) ^ rotr(a,22);
                    const maj = (a & b) ^ (a & c) ^ (b & c);
                    const t2 = (S0 + maj) | 0;
                    h=g; g=f; f=e; e=(d+t1)|0; d=c; c=b; b=a; a=(t1+t2)|0;
                }
                h0=(h0+a)|0; h1=(h1+b)|0; h2=(h2+c)|0; h3=(h3+d)|0;
                h4=(h4+e)|0; h5=(h5+f)|0; h6=(h6+g)|0; h7=(h7+h)|0;
            }
            const toHex = (n) => (n >>> 0).toString(16).padStart(8, '0');
            return toHex(h0)+toHex(h1)+toHex(h2)+toHex(h3)+toHex(h4)+toHex(h5)+toHex(h6)+toHex(h7);
        }

        function solve(challenge, difficulty) {
            return new Promise((resolve) => {
                const prefix = '0'.repeat(difficulty);
                let nonce = 0;
                function step() {
                    const budget = Date.now() + 25; // yield periodically so the UI stays smooth
                    while (Date.now() < budget) {
                        if (sha256Hex(challenge + ':' + nonce).startsWith(prefix)) {
                            resolve(String(nonce));
                            return;
                        }
                        nonce++;
                    }
                    setTimeout(step, 0);
                }
                step();
            });
        }

        submitBtn.disabled = true;
        const originalLabel = submitBtn.innerHTML;

        solve(challengeField.value, parseInt(shieldWrap.dataset.difficulty, 10) || 4).then((nonce) => {
            nonceField.value = nonce;
            submitBtn.disabled = false;
            if (label) label.textContent = 'Protected — ready to go';
            if (row) row.classList.add('bot-shield-done');
        });

        form.addEventListener('submit', (e) => {
            if (!nonceField.value) {
                e.preventDefault();
            }
        });
    })();
    </script>
    <?php
}
