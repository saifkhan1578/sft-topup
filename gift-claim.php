<?php
require 'config.php';
require_once __DIR__ . '/includes/uid_checker.php';

$code = trim((string)($_GET['code'] ?? $_POST['code'] ?? ''));
if ($code === '') { redirect('index.php'); }

$gift = gift_get_by_code($code);
$user = get_user();

// ---- What is this gift for? Same field rules the shop page uses. ----
$product_row = $gift ? (db()->query('SELECT * FROM products WHERE id=' . (int)$gift['product_id'])->fetch() ?: null) : null;
$service_row = $gift ? (db()->query('SELECT * FROM services WHERE id=' . (int)$gift['service_id'])->fetch() ?: []) : [];
$gm = $product_row ? topup_input_meta($product_row, $service_row) : ['requires_user_id'=>1,'requires_server_id'=>0,'requires_char_name'=>0,'user_id_label'=>'Player ID / UID','user_id_placeholder'=>'Enter Player ID / UID','server_id_label'=>'Server / Zone ID','server_id_placeholder'=>'Enter Server / Zone ID','char_name_label'=>'Character Name','char_name_placeholder'=>'Enter Character Name'];
$requires_user = (int)$gm['requires_user_id'];
$requires_server = (int)$gm['requires_server_id'];
$requires_char = (int)$gm['requires_char_name'];
$game_name = (string)($service_row['name'] ?? ($gift['service_name'] ?? ''));
$game_code = (string)($service_row['provider_game_code'] ?? '');
$pack_name = $product_row ? sft_package_display_name($game_name, $game_code, (string)($product_row['name'] ?? ''), (string)($product_row['provider_pack'] ?? '')) : '';
$uid_check_enabled = $game_code !== '' && function_exists('uid_check_available') && uid_check_available($game_code, $game_name);
$game_img = img_src($service_row['image'] ?? null, $service_row['provider_image'] ?? null, $game_code) ?: 'assets/icon-192.png';

$error = '';
$result = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!$user) {
        redirect('login.php?redirect=' . rawurlencode('gift-claim.php?code=' . $code));
    }
    $player_id = trim((string)($_POST['player_id'] ?? ''));
    $server_id = trim((string)($_POST['server_id'] ?? ''));
    $char_name = trim((string)($_POST['char_name'] ?? ''));
    $force_uid = !empty($_POST['force_uid']);

    if ($requires_user && $player_id === '') {
        $error = $gm['user_id_label'] . ' is required.';
    } elseif ($requires_server && $server_id === '') {
        $error = $gm['server_id_label'] . ' is required.';
    } elseif ($requires_char && $char_name === '') {
        $error = $gm['char_name_label'] . ' is required.';
    } elseif ($requires_user && $uid_check_enabled && !$force_uid) {
        // Verify the ID with the provider BEFORE the gift is used up, so a typo
        // cannot burn the gift.
        $chk = check_player_uid($player_id, $game_code, $game_name, $server_id);
        if (!($chk['success'] ?? false)) {
            $error = 'This ID could not be verified: ' . (string)($chk['message'] ?? 'unknown error') . ' — please re-check your ID. Your gift is still safe.';
        }
    }

    if ($error === '') {
        $result = gift_claim($code, (int)$user['id'], $player_id, $server_id, $char_name);
        if ($result['success'] ?? false) {
            if ($result['provider_ok']) {
                flash_set('success', 'Gift claimed! Order No: ' . $result['order_no'] . ' — your top-up is being delivered.');
            } else {
                flash_set('error', 'Gift claimed (Order ' . $result['order_no'] . ') but the provider could not deliver it: ' . ($result['provider_message'] ?: 'rejected') . '. The amount was returned to the sender.');
            }
            redirect('history.php');
        } else {
            $error = (string)($result['message'] ?? 'Could not claim this gift.');
            $gift = gift_get_by_code($code); // refresh status for the message below
        }
    }
}

require 'includes/header.php';
?>
<style>
    .gift-hero { position:relative; overflow:hidden; border-radius:24px; padding:26px 18px 18px; text-align:center; color:#fff; background:#6d28d9; }
    .gift-hero::before { content:''; position:absolute; top:0; bottom:0; left:24px; width:16px; background:#fbbf24; opacity:.9; }
    .gift-hero::after { content:''; position:absolute; left:0; right:0; top:20px; height:16px; background:#fbbf24; opacity:.9; }
    .gift-hero > * { position:relative; z-index:1; }
    .gift-hero i.gift-icon { display:grid; place-items:center; width:66px; height:66px; margin:0 auto 12px; border-radius:50%; background:#fff; color:#6d28d9; font-size:28px; box-shadow:0 0 0 6px #fbbf24; }
    .gift-what { display:flex; align-items:center; gap:12px; background:#fff; color:#2e1065; border-radius:16px; padding:11px 12px; margin-top:16px; text-align:left; }
    .gift-what p { color:#2e1065 !important; overflow-wrap:anywhere; }
    .gift-what img { width:52px; height:52px; border-radius:12px; object-fit:cover; flex-shrink:0; }
</style>
<section class="animate-fade-in">
    <?php if (!$gift): ?>
    <div class="glass rounded-2xl p-8 text-center">
        <i class="fas fa-circle-exclamation text-4xl text-rose-400 mb-3"></i>
        <p class="font-bold text-slate-700 mb-1">Gift Link Not Found</p>
        <p class="text-sm text-slate-500">This link may be mistyped. Please check it with the sender.</p>
        <a href="index.php" class="inline-block mt-4 text-sm font-bold text-violet-600 no-underline">← Back to Home</a>
    </div>
    <?php elseif ($gift['status'] !== 'pending'): ?>
    <div class="glass rounded-2xl p-8 text-center">
        <i class="fas fa-circle-info text-4xl text-amber-400 mb-3"></i>
        <p class="font-bold text-slate-700 mb-1">
            <?= $gift['status'] === 'claimed' ? 'This gift has already been claimed.' : 'This gift link is no longer available (' . e($gift['status']) . ').' ?>
        </p>
        <a href="index.php" class="inline-block mt-4 text-sm font-bold text-violet-600 no-underline">← Back to Home</a>
    </div>
    <?php else: ?>
    <div class="gift-hero mb-4">
        <i class="fas fa-gift gift-icon"></i>
        <p class="text-xs uppercase tracking-wide" style="color:rgba(255,255,255,.8);">You've received a gift!</p>
        <p class="font-display font-bold text-lg mt-1"><?= e($gift['sender_name']) ?> sent you a top-up</p>
        <div class="gift-what">
            <img src="<?= e($game_img) ?>" alt="" onerror="this.src='assets/icon-192.png'">
            <div class="min-w-0">
                <p class="text-[11px]" style="color:rgba(255,255,255,.75);">Game</p>
                <p class="font-bold text-base"><?= e($game_name) ?></p>
                <p class="text-sm font-semibold"><?= e($pack_name) ?></p>
            </div>
            <div class="ml-auto text-right flex-shrink-0">
                <p class="text-[11px]" style="color:rgba(255,255,255,.75);">Worth</p>
                <p class="font-display font-bold text-lg js-currency-money" data-bdt="<?= e((string)$gift['amount_bdt']) ?>">৳<?= number_format((float)$gift['amount_bdt'], 2) ?></p>
            </div>
        </div>
        <?php if (!empty($gift['note'])): ?><p class="text-xs mt-3 italic" style="color:rgba(255,255,255,.9);">"<?= e($gift['note']) ?>"</p><?php endif; ?>
        <p class="text-[10px] mt-3" style="color:rgba(255,255,255,.65);">Expires <?= date('d M Y, h:i A', strtotime($gift['expires_at'])) ?></p>
    </div>

    <?php if (!$user): ?>
    <div class="glass rounded-2xl p-6 text-center">
        <p class="text-sm text-slate-600 mb-3">Login or create a free account to claim this gift.</p>
        <a href="login.php?redirect=<?= rawurlencode('gift-claim.php?code=' . $code) ?>" class="inline-block btn-glow text-slate-800 px-6 py-2.5 rounded-xl font-bold text-sm no-underline">Login to Claim</a>
        <p class="text-xs text-slate-400 mt-3">No account? <a href="register.php?redirect=<?= rawurlencode('gift-claim.php?code=' . $code) ?>" class="text-violet-600 font-bold no-underline">Sign up free</a></p>
    </div>
    <?php else: ?>
    <div class="glass rounded-2xl p-5">
        <h3 class="font-display font-bold text-slate-800 mb-1">Enter your <?= e($game_name) ?> account</h3>
        <p class="text-[11px] text-slate-500 mb-3">The <?= e($pack_name) ?> will be delivered to this account. <br><b>The gift is sent to this exact ID — if you enter a wrong ID it cannot be refunded.</b><br><span class="text-slate-400">এই আইডিতেই গিফট যাবে — ভুল আইডি দিলে ফেরত পাওয়া যাবে না।</span></p>
        <?php if ($error !== ''): ?><div class="rounded-xl bg-rose-50 border border-rose-100 p-3 text-sm text-rose-600 mb-3"><?= e($error) ?></div><?php endif; ?>
        <form method="POST" id="gift-claim-form">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="code" value="<?= e($code) ?>">
            <?php if ($requires_user): ?>
            <div class="mb-3">
                <label class="block text-[11px] font-bold text-slate-500 mb-1"><?= e($gm['user_id_label']) ?></label>
                <div class="flex gap-2">
                    <input type="text" name="player_id" id="gc-player" required value="<?= e($_POST['player_id'] ?? '') ?>" class="flex-1 min-w-0 px-3 py-2.5 rounded-lg text-sm border border-slate-200" placeholder="<?= e($gm['user_id_placeholder']) ?>" autocomplete="off">
                    <?php if ($uid_check_enabled): ?>
                    <button type="button" id="gc-check-btn" class="px-4 rounded-lg bg-violet-600 text-white text-xs font-bold">Check</button>
                    <?php endif; ?>
                </div>
                <div id="gc-check-result" class="hidden mt-2 text-xs"></div>
                <?php if ($uid_check_enabled): ?>
                <label id="gc-force-wrap" class="hidden mt-2 flex items-start gap-2 text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded-lg p-2">
                    <input type="checkbox" name="force_uid" id="gc-force" value="1" class="mt-0.5">
                    <span>Verification is not working, but I am sure my ID is correct. I understand a wrong ID cannot be refunded to me.</span>
                </label>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php if ($requires_server): ?>
            <div class="mb-3" id="gc-server-wrap">
                <label class="block text-[11px] font-bold text-slate-500 mb-1"><?= e($gm['server_id_label']) ?></label>
                <select id="gc-server-select" class="hidden w-full px-3 py-2.5 rounded-lg text-sm border border-slate-200"><option value="">Loading server list…</option></select>
                <input type="text" id="gc-server-manual" class="hidden w-full px-3 py-2.5 rounded-lg text-sm border border-slate-200" placeholder="<?= e($gm['server_id_placeholder']) ?>">
                <input type="hidden" name="server_id" id="gc-server-value" value="<?= e($_POST['server_id'] ?? '') ?>">
            </div>
            <?php endif; ?>
            <?php if ($requires_char): ?>
            <div class="mb-3">
                <label class="block text-[11px] font-bold text-slate-500 mb-1"><?= e($gm['char_name_label']) ?></label>
                <input type="text" name="char_name" required value="<?= e($_POST['char_name'] ?? '') ?>" class="w-full px-3 py-2.5 rounded-lg text-sm border border-slate-200" placeholder="<?= e($gm['char_name_placeholder']) ?>">
            </div>
            <?php endif; ?>
            <button type="submit" id="gc-claim-btn" class="w-full btn-glow text-slate-800 py-3 rounded-xl font-bold text-sm"><i class="fas fa-gift mr-1"></i> Claim My Gift</button>
            <?php if ($requires_user && $uid_check_enabled): ?>
            <p id="gc-hint" class="text-[10px] text-slate-400 text-center mt-2">Tap “Check” to confirm your account name before claiming.</p>
            <?php endif; ?>
        </form>
    </div>
    <script>
    (function () {
        var gameCode = <?= json_encode($game_code) ?>;
        var gameName = <?= json_encode($game_name) ?>;
        var packName = <?= json_encode($pack_name) ?>;
        var csrf = <?= json_encode(csrf_token()) ?>;
        var needUidCheck = <?= ($requires_user && $uid_check_enabled) ? 'true' : 'false' ?>;
        var needServer = <?= $requires_server ? 'true' : 'false' ?>;
        var form = document.getElementById('gift-claim-form');
        var player = document.getElementById('gc-player');
        var checkBtn = document.getElementById('gc-check-btn');
        var resultBox = document.getElementById('gc-check-result');
        var forceWrap = document.getElementById('gc-force-wrap');
        var force = document.getElementById('gc-force');
        var claimBtn = document.getElementById('gc-claim-btn');
        var hint = document.getElementById('gc-hint');
        var srvSel = document.getElementById('gc-server-select');
        var srvMan = document.getElementById('gc-server-manual');
        var srvVal = document.getElementById('gc-server-value');
        var verified = false;
        var verifiedName = '';
        var confirmed = false;

        var refreshClaim = function () {
            if (!needUidCheck) { claimBtn.disabled = false; return; }
            var ok = verified || (force && force.checked);
            claimBtn.disabled = !ok;
            claimBtn.style.opacity = ok ? '1' : '.5';
        };
        var setResult = function (ok, html) {
            resultBox.classList.remove('hidden');
            resultBox.className = 'mt-2 text-xs ' + (ok ? 'text-emerald-600' : 'text-rose-500');
            resultBox.innerHTML = html;
        };
        var esc = function (s) { var d = document.createElement('div'); d.textContent = String(s == null ? '' : s); return d.innerHTML; };

        if (needUidCheck) { refreshClaim(); }
        if (force) force.addEventListener('change', refreshClaim);

        if (player && needUidCheck) {
            player.addEventListener('input', function () {
                verified = false; verifiedName = '';
                resultBox.classList.add('hidden');
                if (forceWrap) forceWrap.classList.add('hidden');
                if (force) force.checked = false;
                refreshClaim();
            });
        }

        if (checkBtn) checkBtn.addEventListener('click', function () {
            var uid = player.value.trim();
            if (!uid) { setResult(false, 'Enter your ID first.'); return; }
            checkBtn.disabled = true; checkBtn.textContent = '…';
            setResult(true, '<span class="text-slate-500">Checking…</span>');
            var fd = new FormData();
            fd.append('uid', uid);
            fd.append('gamecode', gameCode);
            fd.append('service_name', gameName);
            fd.append('server', srvVal ? srvVal.value : '');
            fd.append('csrf_token', csrf);
            fetch('ajax-check-uid.php', { method: 'POST', body: fd })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    checkBtn.disabled = false; checkBtn.textContent = 'Check';
                    if (d.success) {
                        verified = true; verifiedName = d.nickname || '';
                        setResult(true, '<i class="fas fa-check-circle mr-1"></i><b>Name: ' + esc(d.nickname || 'Unknown') + '</b>' + (d.region ? ' <span class="text-slate-500">· Region: ' + esc(d.region) + '</span>' : ''));
                        if (forceWrap) forceWrap.classList.add('hidden');
                    } else {
                        verified = false;
                        setResult(false, '<i class="fas fa-circle-exclamation mr-1"></i>' + esc(d.message || 'Could not verify this ID.'));
                        if (forceWrap) forceWrap.classList.remove('hidden');
                    }
                    refreshClaim();
                })
                .catch(function () {
                    checkBtn.disabled = false; checkBtn.textContent = 'Check';
                    verified = false;
                    setResult(false, 'Verification service unavailable.');
                    if (forceWrap) forceWrap.classList.remove('hidden');
                    refreshClaim();
                });
        });

        // Server / zone list straight from the provider, same as the shop page.
        if (needServer && srvSel && srvMan && srvVal) {
            var showManual = function () {
                srvSel.classList.add('hidden'); srvMan.classList.remove('hidden');
                srvMan.oninput = function () { srvVal.value = srvMan.value.trim(); };
                srvMan.required = true;
            };
            fetch('server-options.php?gamecode=' + encodeURIComponent(gameCode), { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (p) {
                    var opts = Array.isArray(p.servers) ? p.servers.filter(function (s) { return s && String(s.value || '').trim() !== ''; }) : [];
                    if (!opts.length) { showManual(); return; }
                    srvSel.innerHTML = '<option value="">Select Server / Zone</option>';
                    opts.forEach(function (s) {
                        var o = document.createElement('option');
                        o.value = String(s.value || ''); o.textContent = String(s.label || s.value || '');
                        srvSel.appendChild(o);
                    });
                    srvSel.classList.remove('hidden'); srvSel.required = true;
                    srvSel.onchange = function () { srvVal.value = srvSel.value || ''; };
                })
                .catch(function () { showManual(); });
        }

        // Final "are you sure" — this cannot be undone.
        form.addEventListener('submit', function (e) {
            if (confirmed) return;
            e.preventDefault();
            if (needServer && !srvVal.value.trim()) {
                Swal.fire('Select Server', 'Please select or enter your server / zone.', 'warning');
                return;
            }
            if (!form.reportValidity()) return;
            var lines = '<div style="text-align:left;font-size:14px;line-height:1.7">' +
                '<b>Game:</b> ' + esc(gameName) + '<br><b>Package:</b> ' + esc(packName) + '<br>' +
                (player ? '<b>ID:</b> ' + esc(player.value.trim()) + '<br>' : '') +
                (verifiedName ? '<b>Account name:</b> ' + esc(verifiedName) + '<br>' : '') +
                (srvVal && srvVal.value ? '<b>Server:</b> ' + esc(srvVal.value) + '<br>' : '') +
                '</div><p style="margin-top:10px;font-size:12px;color:#b91c1c">Please double-check. A wrong ID cannot be refunded to you.</p>';
            Swal.fire({ title: 'Confirm your gift', html: lines, icon: 'question', showCancelButton: true, confirmButtonText: 'Yes, claim it', cancelButtonText: 'Edit' })
                .then(function (r) { if (r.isConfirmed) { confirmed = true; claimBtn.disabled = true; form.submit(); } });
        });
    })();
    </script>
    <?php endif; ?>
    <?php endif; ?>
</section>
<?php require 'includes/footer.php'; ?>
