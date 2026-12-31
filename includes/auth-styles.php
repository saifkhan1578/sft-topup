<?php
declare(strict_types=1);

/**
 * Scoped styles for the auth pages (login.php / register.php).
 * "nauth-" prefixed visual system — indigo / violet with a rose accent, soft lavender
 * background. Kept separate from includes/header.php so nothing else on the site changes.
 * The verify-slider widget (.vs-*) keeps its markup and behaviour; only its colours and
 * extra captions are changed here (see includes/verify-slider.php).
 */
function auth_styles(): void { ?>
<style>
    .nauth-wrap { position: relative; padding: 4px 14px 24px; --n1:#4f46e5; --n2:#7c3aed; --n3:#f43f5e; --nink:#1e1b4b; --nmut:#6b6f92; }
    .nauth-wrap::before, .nauth-wrap::after { content:''; position:absolute; border-radius:50%; z-index:-1; filter:blur(46px); pointer-events:none; }
    .nauth-wrap::before { width:220px; height:220px; top:-30px; left:-70px; background:rgba(124,58,237,.30); animation:nDrift 11s ease-in-out infinite; }
    .nauth-wrap::after  { width:200px; height:200px; top:170px; right:-80px; background:rgba(244,63,94,.20); animation:nDrift 13s ease-in-out infinite reverse; }
    @keyframes nDrift { 50% { transform:translate(26px,22px); } }

    /* ============================ BRAND ============================ */
    .nauth-top { text-align:center; padding:8px 6px 0; animation:nFadeUp .45s ease both; }
    .nauth-badge {
        width:54px; height:54px; margin:0 auto 10px; border-radius:18px; position:relative;
        display:flex; align-items:center; justify-content:center; color:#fff; font-size:22px;
        background:linear-gradient(135deg,var(--n1),var(--n2) 60%,var(--n3));
        box-shadow:0 18px 30px -14px rgba(79,70,229,.85);
        animation:nFloat 4.5s ease-in-out infinite;
    }
    .nauth-badge::after { content:''; position:absolute; inset:-5px; border-radius:22px; border:1.5px solid rgba(124,58,237,.28); }
    @keyframes nFloat { 50% { transform:translateY(-4px); } }
    .nauth-top h1 { font-family:'Sora',sans-serif; font-size:23px; font-weight:800; letter-spacing:-.02em; color:var(--nink); }
    .nauth-top p { font-size:12.5px; color:var(--nmut); margin-top:4px; }
    @keyframes nFadeUp { from { opacity:0; transform:translateY(8px); } to { opacity:1; transform:none; } }

    /* ============================ TABS ============================ */
    .nauth-tabs { position:relative; display:grid; grid-template-columns:1fr 1fr; margin:14px 2px 12px; padding:4px; border-radius:16px; background:rgba(255,255,255,.75); border:1px solid rgba(79,70,229,.14); backdrop-filter:blur(8px); }
    .nauth-tab { position:relative; text-align:center; padding:10px 4px; border-radius:12px; font-size:13.5px; font-weight:800; color:#8285a8; text-decoration:none; transition:color .2s ease; }
    .nauth-tab.active { color:#fff; background:linear-gradient(120deg,var(--n1),var(--n2)); box-shadow:0 12px 20px -12px rgba(79,70,229,.9); }

    /* ============================ CARD ============================ */
    .nauth-card { background:#fff; border-radius:26px; padding:18px 16px 14px; border:1px solid rgba(79,70,229,.10); box-shadow:0 30px 50px -34px rgba(49,46,129,.55); animation:nCardIn .5s cubic-bezier(.2,.8,.2,1) .05s both; }
    @keyframes nCardIn { from { opacity:0; transform:translateY(14px); } to { opacity:1; transform:none; } }

    .nauth-field { margin-bottom:11px; }
    .nauth-field label { display:block; font-size:11px; font-weight:800; letter-spacing:.05em; text-transform:uppercase; color:#8b8fb3; margin-bottom:6px; }
    .nauth-field-wrap { position:relative; display:flex; align-items:center; background:#f6f6fd; border:1.5px solid #e6e7f5; border-radius:15px; transition:border-color .2s, box-shadow .2s, background .2s, transform .2s; }
    .nauth-field-wrap:focus-within { border-color:var(--n1); background:#fff; box-shadow:0 0 0 4px rgba(79,70,229,.12); transform:translateY(-1px); }
    .nauth-field-wrap i.nauth-ic { width:42px; text-align:center; color:#a3a6c7; font-size:14px; transition:color .2s, transform .3s cubic-bezier(.2,1.7,.4,1); }
    .nauth-field-wrap:focus-within i.nauth-ic { color:var(--n1); transform:scale(1.18); }
    .nauth-field-wrap input { flex:1; min-width:0; border:0; background:transparent; outline:none; padding:12px 12px 12px 0; font-size:14.5px; color:var(--nink); }
    .nauth-field-wrap input::placeholder { color:#b8bad6; }
    .nauth-toggle-pass { background:transparent; border:0; color:#a3a6c7; padding:0 14px; cursor:pointer; font-size:14px; }
    .nauth-toggle-pass:active { color:var(--n1); }

    .nauth-btn-primary { position:relative; overflow:hidden; width:100%; border:0; cursor:pointer; padding:15px; border-radius:16px; margin-top:4px; font-size:15px; font-weight:800; color:#fff;
        background:linear-gradient(120deg,var(--n1),var(--n2),var(--n3),var(--n1)); background-size:300% 100%; animation:nBtn 7s linear infinite;
        box-shadow:0 18px 28px -16px rgba(79,70,229,.95); transition:transform .15s ease, opacity .15s ease; }
    @keyframes nBtn { to { background-position:300% 0; } }
    .nauth-btn-primary::after { content:''; position:absolute; top:0; bottom:0; width:56px; left:-90px; background:linear-gradient(90deg,transparent,rgba(255,255,255,.4),transparent); transform:skewX(-20deg); animation:nShine 3.4s ease-in-out infinite; }
    @keyframes nShine { 0% { transform:translateX(0) skewX(-20deg); } 60%,100% { transform:translateX(560px) skewX(-20deg); } }
    .nauth-btn-primary:active:not(:disabled) { transform:scale(.97); }
    .nauth-btn-primary:disabled { opacity:.5; cursor:not-allowed; animation-play-state:paused; }

    .nauth-btn-google { width:100%; display:flex; align-items:center; justify-content:center; gap:10px; padding:13px; border-radius:16px; font-weight:800; font-size:14px; background:#fff; color:#33365c; border:1.5px solid #e6e7f5; cursor:pointer; transition:transform .15s ease, border-color .2s, box-shadow .2s; }
    .nauth-btn-google:hover { border-color:#c7c9ee; box-shadow:0 12px 20px -16px rgba(49,46,129,.6); }
    .nauth-btn-google:active { transform:scale(.98); }

    .nauth-divider { display:flex; align-items:center; gap:12px; margin:13px 0; }
    .nauth-divider::before, .nauth-divider::after { content:''; flex:1; height:1px; background:#e6e7f5; }
    .nauth-divider span { font-size:11px; color:#a3a6c7; font-weight:800; text-transform:uppercase; letter-spacing:.08em; }

    .nauth-switch { text-align:center; font-size:13px; color:var(--nmut); margin-top:13px; }
    .nauth-switch a { color:var(--n1); font-weight:800; text-decoration:none; }

    .nauth-trust { display:none; }
    .nauth-policy-note { text-align:center; font-size:11px; color:#a3a6c7; margin-top:9px; }
    .nauth-policy-note a { color:var(--n1); font-weight:800; text-decoration:underline; }

    .nauth-policy { display:flex; align-items:flex-start; gap:9px; margin:2px 0 11px; font-size:12px; color:var(--nmut); cursor:pointer; }
    .nauth-policy input { margin-top:1px; width:17px; height:17px; accent-color:var(--n1); flex-shrink:0; }
    .nauth-policy a { color:var(--n1); font-weight:800; text-decoration:underline; }

    .nauth-flash { margin:10px 2px 0; padding:10px 13px; border-radius:14px; font-size:12.5px; display:flex; align-items:center; gap:8px; font-weight:700; }
    .nauth-flash.error { background:#fff1f3; color:#be123c; }
    .nauth-flash.success { background:#eef2ff; color:#4338ca; }

    /* ===================== VERIFY SLIDER (indigo card) — only the version caption is hidden ===================== */
    .vs-card { position:relative; overflow:hidden; margin:2px 0 12px; padding:12px 14px 12px; border-radius:20px; text-align:center;
        background:linear-gradient(160deg,#1e1b4b,#2e2a78); border:1px solid rgba(165,180,252,.18); }
    .vs-shield { position:relative; z-index:1; margin:0 auto 8px; width:38px; height:38px; border-radius:12px; display:flex; align-items:center; justify-content:center;
        background:rgba(165,180,252,.14); border:1px solid rgba(165,180,252,.35); color:#c7d2fe; font-size:15px; }
    .vs-title { position:relative; z-index:1; color:#e0e7ff; font-size:13px; font-weight:800; margin-bottom:12px; }
    .vs-sub { display:none !important; }
    .vs-track { position:relative; z-index:1; height:46px; border-radius:999px; margin:0 2px; background:rgba(255,255,255,.07); border:1px solid rgba(255,255,255,.16); display:flex; align-items:center; overflow:hidden; cursor:pointer; outline:none; }
    .vs-fill { position:absolute; left:0; top:0; bottom:0; width:0; background:linear-gradient(90deg,rgba(99,102,241,.55),rgba(167,139,250,.7)); border-radius:999px; }
    .vs-track-label { position:relative; z-index:1; width:100%; text-align:center; font-size:12.5px; font-weight:800; color:rgba(224,231,255,.85); letter-spacing:.02em; pointer-events:none; padding-left:30px; transition:color .2s; }
    .vs-knob { position:absolute; left:3px; top:3px; width:40px; height:40px; border-radius:50%; display:flex; align-items:center; justify-content:center; color:#312e81; font-size:13px; background:linear-gradient(135deg,#fff,#c7d2fe); box-shadow:0 10px 16px -6px rgba(0,0,0,.5); cursor:grab; z-index:2; touch-action:none; }
    .vs-card.vs-dragging .vs-knob { cursor:grabbing; }
    .vs-card.vs-done .vs-track { border-color:rgba(110,231,183,.5); }
    .vs-card.vs-done .vs-fill { background:linear-gradient(90deg,rgba(16,185,129,.55),rgba(52,211,153,.7)); }
    .vs-card.vs-done .vs-knob { background:linear-gradient(135deg,#6ee7b7,#10b981); color:#064e3b; }
    .vs-card.vs-done .vs-track-label { color:#a7f3d0; }
    .vs-card.vs-done .vs-shield { color:#a7f3d0; border-color:rgba(110,231,183,.5); }


    /* ===================== COMPACT LAYOUT (login / register) ===================== */
    .bot-shield { display:none !important; }
    .nauth-compact .nauth-top p { display:none; }
    .nauth-compact .nauth-badge { width:44px; height:44px; font-size:18px; border-radius:15px; margin-bottom:6px; }
    .nauth-compact .nauth-top h1 { font-size:20px; }
    .nauth-compact .nauth-tabs { margin:10px 2px 10px; }
    .nauth-compact .nauth-card { padding:14px 14px 12px; }
    .nauth-compact .nauth-field { margin-bottom:8px; }
    .nauth-compact .nauth-field-wrap input { padding:10px 10px 10px 0; font-size:14px; }
    .nauth-compact .nauth-btn-primary { margin-top:2px; padding:13px; }
    .nauth-compact .nauth-divider { margin:10px 0; }
    .nauth-compact .nauth-switch { margin-top:10px; }
    .nauth-forgot { text-align:right; margin-top:5px; }
    .nauth-forgot a { font-size:12px; font-weight:800; color:var(--n1); text-decoration:none; }
    .nauth-forgot a:active { opacity:.6; }

    /* ============================ OTP BOXES ============================ */
    .otp-label { display:block; text-align:center; font-size:11px; font-weight:800; letter-spacing:.05em; text-transform:uppercase; color:#8b8fb3; margin-bottom:10px; }
    .otp-boxes { display:flex; justify-content:center; gap:8px; margin-bottom:14px; }
    .otp-boxes input { width:100%; max-width:46px; height:54px; text-align:center; font-size:22px; font-weight:800; color:var(--nink); background:#f6f6fd; border:1.5px solid #e6e7f5; border-radius:14px; outline:none; padding:0; transition:border-color .2s, box-shadow .2s, background .2s, transform .15s; }
    .otp-boxes input:focus { border-color:var(--n1); background:#fff; box-shadow:0 0 0 4px rgba(79,70,229,.12); transform:translateY(-2px); }
    .otp-boxes input.filled { border-color:var(--n2); background:#fff; }
    .otp-boxes.shake { animation:otpShake .35s ease; }
    @keyframes otpShake { 20%,60% { transform:translateX(-6px); } 40%,80% { transform:translateX(6px); } }
    .nauth-btn-ghost { width:100%; margin-top:8px; padding:12px; border-radius:16px; font-size:13.5px; font-weight:800; color:#4b4f80; background:#fff; border:1.5px solid #e6e7f5; cursor:pointer; transition:transform .15s, opacity .2s; }
    .nauth-btn-ghost:active:not(:disabled) { transform:scale(.98); }
    .nauth-btn-ghost:disabled { opacity:.55; cursor:not-allowed; }
    html[data-theme="dark"] .otp-boxes input { background:#1c1c3a; border-color:#2b2b52; color:#eceaff; }
    html[data-theme="dark"] .otp-boxes input:focus, html[data-theme="dark"] .otp-boxes input.filled { background:#20203f; }
    html[data-theme="dark"] .nauth-btn-ghost { background:#1c1c3a; color:#e6e6ff; border-color:#2b2b52; }


    /* ===================== OTP NOTICE + BACK ===================== */
    .otp-note { display:flex; gap:11px; align-items:flex-start; margin:0 0 16px; padding:12px 13px; border-radius:16px; background:linear-gradient(135deg,#eef2ff,#f5f3ff); border:1px solid rgba(79,70,229,.16); }
    .otp-note-ic { flex-shrink:0; width:34px; height:34px; border-radius:11px; display:flex; align-items:center; justify-content:center; color:#fff; font-size:14px; background:linear-gradient(135deg,var(--n1),var(--n2)); box-shadow:0 10px 16px -10px rgba(79,70,229,.9); }
    .otp-note-txt { font-size:12.5px; line-height:1.5; color:#4b4f80; }
    .otp-note-txt b { display:block; color:var(--nink); font-size:13px; margin-bottom:1px; }
    .otp-note-txt em { font-style:normal; font-weight:800; color:var(--n1); }
    .nauth-back { display:flex; align-items:center; justify-content:center; gap:7px; margin-top:14px; font-size:13px; font-weight:800; color:var(--n1); text-decoration:none; }
    .nauth-back:active { opacity:.6; }
    html[data-theme="dark"] .otp-note { background:rgba(99,102,241,.12); border-color:rgba(129,140,248,.25); }
    html[data-theme="dark"] .otp-note-txt { color:#c7c9ee; }

    html[data-theme="dark"] .nauth-top h1, html[data-theme="dark"] .nauth-wrap { --nink:#eceaff; --nmut:#a5a8cf; }
    html[data-theme="dark"] .nauth-card { background:#14142b; border-color:rgba(129,140,248,.18); }
    html[data-theme="dark"] .nauth-tabs { background:rgba(20,20,43,.8); }
    html[data-theme="dark"] .nauth-field-wrap { background:#1c1c3a; border-color:#2b2b52; }
    html[data-theme="dark"] .nauth-field-wrap:focus-within { background:#20203f; }
    html[data-theme="dark"] .nauth-btn-google { background:#1c1c3a; color:#e6e6ff; border-color:#2b2b52; }
    @media (prefers-reduced-motion:reduce) { .nauth-wrap *, .nauth-wrap::before, .nauth-wrap::after { animation:none !important; } }
</style>
<?php }

/**
 * 6-box OTP input. Renders the boxes plus one hidden <input name="otp"> that the
 * server already reads, so no backend change is needed.
 */
function otp_input_render(string $label = 'Enter 6-digit code'): void { ?>
    <div class="otp-wrap" data-otp>
        <span class="otp-label"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
        <div class="otp-boxes">
            <?php for ($i = 0; $i < 6; $i++): ?>
                <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" autocomplete="<?= $i === 0 ? 'one-time-code' : 'off' ?>" aria-label="Digit <?= $i + 1 ?>">
            <?php endfor; ?>
        </div>
        <input type="hidden" name="otp" value="">
    </div>
<?php }

/** Script for otp_input_render(): auto-advance, backspace, paste, submit guard. */
function otp_input_script(): void { ?>
<script>
(() => {
    document.querySelectorAll('[data-otp]').forEach((wrap) => {
        const boxes = Array.from(wrap.querySelectorAll('.otp-boxes input'));
        const hidden = wrap.querySelector('input[name="otp"]');
        const form = wrap.closest('form');
        const sync = () => {
            hidden.value = boxes.map((b) => b.value).join('');
            boxes.forEach((b) => b.classList.toggle('filled', b.value !== ''));
        };
        const fill = (digits, from) => {
            for (let i = 0; i < digits.length && from + i < boxes.length; i++) boxes[from + i].value = digits[i];
            sync();
            boxes[Math.min(from + digits.length, boxes.length - 1)].focus();
        };
        boxes.forEach((box, i) => {
            box.addEventListener('input', () => {
                const d = box.value.replace(/\D/g, '');
                if (d.length > 1) { box.value = ''; fill(d, i); return; }
                box.value = d;
                sync();
                if (d && i < boxes.length - 1) boxes[i + 1].focus();
            });
            box.addEventListener('keydown', (e) => {
                if (e.key === 'Backspace' && !box.value && i > 0) { boxes[i - 1].value = ''; boxes[i - 1].focus(); sync(); }
                else if (e.key === 'ArrowLeft' && i > 0) boxes[i - 1].focus();
                else if (e.key === 'ArrowRight' && i < boxes.length - 1) boxes[i + 1].focus();
            });
            box.addEventListener('paste', (e) => {
                const d = ((e.clipboardData || window.clipboardData).getData('text') || '').replace(/\D/g, '');
                if (d) { e.preventDefault(); fill(d, 0); }
            });
            box.addEventListener('focus', () => box.select());
        });
        if (form) form.addEventListener('submit', (e) => {
            if (hidden.value.length !== 6) {
                e.preventDefault();
                const row = wrap.querySelector('.otp-boxes');
                row.classList.remove('shake'); void row.offsetWidth; row.classList.add('shake');
                (boxes.find((b) => !b.value) || boxes[0]).focus();
            }
        });
        boxes[0].focus();
    });

    // Resend cooldown (60s) so people don't hammer the button.
    document.querySelectorAll('[data-resend]').forEach((btn) => {
        const label = btn.dataset.label || btn.textContent;
        let left = 60;
        btn.disabled = true;
        const tick = () => {
            if (left <= 0) { btn.disabled = false; btn.textContent = label; return; }
            btn.textContent = label + ' (' + left + 's)';
            left--; setTimeout(tick, 1000);
        };
        tick();
    });
})();
</script>
<?php }

/** Friendly "check your Spam folder" notice shown above the OTP boxes. */
function otp_spam_note(): void { ?>
    <div class="otp-note">
        <div class="otp-note-ic"><i class="fas fa-inbox"></i></div>
        <div class="otp-note-txt">
            <b>Code not in your inbox?</b>
            Please check your <em>Spam / Junk</em> folder too. It can take up to a minute to arrive.
        </div>
    </div>
<?php }
