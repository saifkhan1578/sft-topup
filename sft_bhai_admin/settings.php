<?php
require '../config.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['test_securepay'])) {
    // "Test SecurePay" button: asks SecurePay to create a ৳10 checkout link (nothing is charged,
    // nothing is saved) and shows the real reply, so any key/network problem is visible at once.
    verify_csrf();
    $typed = trim((string)($_POST['securepay_api_key'] ?? ''));
    $key = $typed !== '' ? $typed : securepay_api_key();
    $r = securepay_request(SECUREPAY_CREATE_URL, [
        'amount' => '10', 'currency' => 'BDT',
        'success_url' => rtrim(SITE_URL, '/') . '/success.php?test=1',
        'cancel_url' => rtrim(SITE_URL, '/') . '/cancel.php?test=1',
        'metadata' => ['order_id' => 'TEST'],
    ], $key);
    $ok = (string)($r['status'] ?? '') === '1' && !empty($r['payment_url']);
    $detail = 'HTTP ' . (int)($r['_http'] ?? 0) . ' | ' . mb_substr(json_encode($r, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 0, 400);
    $detail = str_replace($key, '***', $detail);
    flash_set($ok ? 'success' : 'error', ($ok ? 'SecurePay connection OK ✓ — ' : 'SecurePay test FAILED — ') . $detail);
    redirect('settings.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['test_omnipay'])) {
    // "Test OmniPay" button: creates a ৳10 test invoice (nothing is charged,
    // nothing is saved) and shows the real reply.
    verify_csrf();
    $typed = trim((string)($_POST['omnipay_api_key'] ?? ''));
    $key = $typed !== '' ? $typed : omnipay_api_key();
    $r = omnipay_request('POST', OMNIPAY_CREATE_URL, [
        'amount' => 10, 'currency' => 'BDT',
        'customer_name' => 'Test', 'customer_email' => 'test@sft.topup',
        'callback_url' => rtrim(SITE_URL, '/') . '/webhook.php?order_id=TEST',
        'cancel_url' => rtrim(SITE_URL, '/') . '/cancel.php?test=1',
        'meta_data' => ['order_id' => 'TEST'],
    ], $key);
    $ok = !empty($r['success']) && !empty($r['payment_link']);
    $detail = 'HTTP ' . (int)($r['_http'] ?? 0) . ' | ' . mb_substr(json_encode($r, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 0, 400);
    $detail = str_replace($key, '***', $detail);
    flash_set($ok ? 'success' : 'error', ($ok ? 'OmniPay connection OK ✓ — ' : 'OmniPay test FAILED — ') . $detail);
    redirect('settings.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $settings = [
        'site_name' => trim($_POST['site_name'] ?? ''),
        'notice' => trim($_POST['notice'] ?? ''),
        'min_deposit' => max(1, (float)($_POST['min_deposit'] ?? 10)),
        'payment_gateway' => in_array(($_POST['payment_gateway'] ?? ''), ['omnipay', 'securepay', 'zinupay'], true) ? (string)$_POST['payment_gateway'] : '',
        'usd_rate' => max(0.0001, (float)($_POST['usd_rate'] ?? 120)),
        'usdt_rate' => max(0.0001, (float)($_POST['usdt_rate'] ?? 120)),
        'whatsapp_link' => trim($_POST['whatsapp_link'] ?? ''),
        'telegram_link' => trim($_POST['telegram_link'] ?? ''),
        'pay_wa_number' => preg_replace('/[^0-9]/', '', (string)($_POST['pay_wa_number'] ?? '')),
        'pay_telegram' => trim((string)($_POST['pay_telegram'] ?? '')),
        'pay_notice_text' => trim((string)($_POST['pay_notice_text'] ?? '')),
        'community_telegram_link' => trim($_POST['community_telegram_link'] ?? ''),
        'facebook_link' => trim($_POST['facebook_link'] ?? ''),
        'youtube_link' => trim($_POST['youtube_link'] ?? ''),
        'tiktok_link' => trim($_POST['tiktok_link'] ?? ''),
        'referral_bonus_referrer' => max(0, (float)($_POST['referral_bonus_referrer'] ?? 20)),
        'referral_bonus_referred' => max(0, (float)($_POST['referral_bonus_referred'] ?? 20)),
        'referral_bonus_referrer_mode' => ($_POST['referral_bonus_referrer_mode'] ?? 'fixed') === 'percent' ? 'percent' : 'fixed',
        'referral_bonus_referrer_percent' => max(0, min(100, (float)($_POST['referral_bonus_referrer_percent'] ?? 5))),
        'referral_bonus_referred_mode' => ($_POST['referral_bonus_referred_mode'] ?? 'fixed') === 'percent' ? 'percent' : 'fixed',
        'referral_bonus_referred_percent' => max(0, min(100, (float)($_POST['referral_bonus_referred_percent'] ?? 5))),
        'referral_min_order' => max(0, (float)($_POST['referral_min_order'] ?? 20)),
        'spin_enabled' => isset($_POST['spin_enabled']) ? '1' : '0',
        'telegram_bot_token' => trim($_POST['telegram_bot_token'] ?? ''),
        'telegram_chat_id' => trim($_POST['telegram_chat_id'] ?? ''),
        'fraud_enforce' => isset($_POST['fraud_enforce']) ? '1' : '0',
        'fraud_medium_threshold' => max(1, min(99, (int)($_POST['fraud_medium_threshold'] ?? 40))),
        'fraud_high_threshold' => max(1, min(100, (int)($_POST['fraud_high_threshold'] ?? 70))),
        'fraud_new_account_hours' => max(0, (float)($_POST['fraud_new_account_hours'] ?? 2)),
        'fraud_new_account_amount' => max(0, (float)($_POST['fraud_new_account_amount'] ?? 1000)),
        'maintenance_mode' => isset($_POST['maintenance_mode']) ? '1' : '0',
        'maintenance_title' => trim($_POST['maintenance_title'] ?? ''),
        'maintenance_message' => trim($_POST['maintenance_message'] ?? ''),
    ];

    // USDT on an EVM network (default BEP20): enable, network, receiving 0x address, crypto minimum, optional custom RPC URL.
    $settings['usdt_enabled'] = isset($_POST['usdt_enabled']) ? '1' : '0';
    $chain_in = trim((string)($_POST['usdt_chain'] ?? 'bsc'));
    $all_chains = usdt_chains();
    $settings['usdt_chain'] = (isset($all_chains[$chain_in]) && empty($all_chains[$chain_in]['testnet'])) ? $chain_in : 'bsc';
    $new_addr = trim((string)($_POST['usdt_evm_address'] ?? ''));
    if ($new_addr !== '') {
        $chk = evm_address_check($new_addr);
        if ($chk['ok']) $settings['usdt_evm_address'] = $chk['addr'];
        else { flash_set('error', 'USDT address is not valid - nothing was saved. ' . $chk['note']); redirect('settings.php'); }
    }
    $settings['usdt_min_crypto'] = (string)max(1, round((float)($_POST['usdt_min_crypto'] ?? 5), 2));
    $typed_rpc = trim((string)($_POST['evm_rpc_url'] ?? ''));
    if ($typed_rpc === '-') $settings['evm_rpc_url'] = '';
    elseif ($typed_rpc !== '') {
        if (!usdt_rpc_url_ok($typed_rpc)) { flash_set('error', 'Custom RPC URL must start with https:// - nothing was saved.'); redirect('settings.php'); }
        $settings['evm_rpc_url'] = $typed_rpc;
    }

    // SecurePay API key typed in the panel (blank = keep the saved one; "-" = remove it).
    $typed_key = trim((string)($_POST['securepay_api_key'] ?? ''));
    if ($typed_key === '-') $settings['securepay_api_key'] = '';
    elseif ($typed_key !== '') $settings['securepay_api_key'] = $typed_key;

    // OmniPay API key typed in the panel (blank = keep the saved one; "-" = remove it).
    $typed_omni = trim((string)($_POST['omnipay_api_key'] ?? ''));
    if ($typed_omni === '-') $settings['omnipay_api_key'] = '';
    elseif ($typed_omni !== '') $settings['omnipay_api_key'] = $typed_omni;

    // Logo: a submitted file takes priority; a failed upload must not silently clear the current logo.
    $logo_upload = upload_image('logo_file', 'site');
    if ($logo_upload === false) {
        flash_set('error', 'Logo upload failed. Use a real JPG, PNG, WEBP, or GIF image under 5MB and make sure uploads/site is writable.');
        redirect('settings.php');
    }
    if ($logo_upload !== null) {
        $settings['logo_url'] = $logo_upload;
    } elseif (array_key_exists('logo_url', $_POST)) {
        $settings['logo_url'] = trim($_POST['logo_url'] ?? '');
    }

    try {
        $old_notice = get_setting('notice', '');
        $stmt = db()->prepare("INSERT INTO settings (setting_key, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)");
        foreach ($settings as $key => $value) $stmt->execute([$key, $value]);
        $flash_msg = 'Settings saved successfully!';
        // A new / changed notice is automatically pushed to every user's notifications
        if ($settings['notice'] !== '' && $settings['notice'] !== $old_notice && !empty($_POST['notify_users_notice'])) {
            $sent = growth_broadcast('notice', '📢 Important Notice', $settings['notice'], 'index.php');
            $flash_msg .= ' Notice sent to ' . $sent . ' users.';
        }
        flash_set('success', $flash_msg);
    } catch (Throwable $e) {
        error_log('SFT settings save failed: ' . $e->getMessage());
        flash_set('error', 'Settings could not be saved. Confirm the settings table exists and database user has write permission.');
    }
    redirect('settings.php');
}

// Load current settings
$all_settings = db()->query("SELECT * FROM settings")->fetchAll();
$s = [];
foreach ($all_settings as $row) {
    $s[$row['setting_key']] = $row['value'];
}

$page_title = 'Settings';
$page_icon = 'fa-gear';
require 'includes/admin_header.php';
?>

<form method="POST" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <button type="submit" name="save_settings" value="1" tabindex="-1" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0;">Save</button>

    <div class="card p-4 mb-5 bg-violet-50 border-violet-100 text-violet-700">
        <p class="font-display font-bold text-sm mb-1"><i class="fas fa-house mr-1"></i> Homepage Content</p>
        <p class="text-xs text-violet-600/80 mb-3">Use the Notice field and Site Logo below. Use Banners to add the homepage slider images, title, link, order, and on/off status.</p>
        <a href="banners.php" class="inline-flex items-center gap-2 bg-white text-violet-700 px-3 py-2 rounded-lg text-xs font-bold no-underline border border-violet-100"><i class="fas fa-images"></i> Manage Homepage Banners</a>
    </div>

    <!-- USDT (EVM / BEP20) -->
    <div class="card p-5 mb-5">
        <h3 class="font-display font-bold text-slate-800 mb-4 pb-3 border-b border-slate-100"><i class="fas fa-coins mr-1 text-sky-500"></i> USDT (BEP20 / EVM) · USD / USDT deposits</h3>
        <div class="space-y-3">
            <label class="flex items-center gap-2 text-sm font-semibold text-slate-700"><input type="checkbox" name="usdt_enabled" value="1" <?= (($s['usdt_enabled'] ?? '1') === '1') ? 'checked' : '' ?>> Enable auto-verified USDT payments (USD &amp; USDT currency). BDT always uses the Bangladeshi gateway.</label>
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide">Network customers pay on</label>
                <select name="usdt_chain" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
                    <?php foreach (usdt_chains() as $ck => $cc): if (!empty($cc['testnet'])) continue; ?>
                    <option value="<?= e($ck) ?>" <?= (($s['usdt_chain'] ?? 'bsc') === $ck) ? 'selected' : '' ?>><?= e($cc['label']) ?> - token decimals <?= (int)$cc['decimals'] ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="text-xs text-slate-400 mt-1">Default is BNB Smart Chain (BEP20). Compare the withdrawal fee on Gate.io (or your exchange) before switching. Payments already started keep their own network.</p>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide">Receiving address (Trust Wallet, starts with 0x)</label>
                <input type="text" name="usdt_evm_address" value="<?= e($s['usdt_evm_address'] ?? '') ?>" placeholder="0x..." autocomplete="off" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm font-mono">
                <p class="text-xs text-slate-400 mt-1">Use the Copy button in Trust Wallet (open the Smart Chain / BNB wallet &rarr; Receive) - do not type it. It is checked on save (0x + 40 hex, EIP-55 checksum). The same 0x address works on every EVM network.</p>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide">Minimum USD / USDT deposit (in USDT)</label>
                <input type="number" name="usdt_min_crypto" min="1" step="0.01" value="<?= e($s['usdt_min_crypto'] ?? '5') ?>" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
                <p class="text-xs text-slate-400 mt-1">Default 5. Applies only when the customer picks USD or USDT. The BDT minimum is the separate &ldquo;Minimum Deposit&rdquo; setting.</p>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide">Custom RPC URL (optional)</label>
                <input type="text" name="evm_rpc_url" value="" autocomplete="off" placeholder="<?= !empty($s['evm_rpc_url']) ? 'Saved - leave blank to keep, type - to remove' : 'Optional: https://... (your own free node URL). Not needed.' ?>" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm font-mono">
                <p class="text-xs text-slate-400 mt-1">Not needed - free public nodes are used by default. If you have your own free RPC URL (NodeReal, dRPC, Alchemy...), it is tried first; if it is rejected (401/403) the system silently falls back to the public nodes. You can also test it on the USDT test page.</p>
            </div>
            <a href="usdt-test.php" class="inline-flex items-center gap-2 bg-sky-600 text-white px-3 py-2 rounded-lg text-xs font-bold no-underline"><i class="fas fa-vial"></i> Test USDT connection &amp; run free tests</a>
        </div>
    </div>

    <!-- Payment Gateway -->
    <div class="card p-5 mb-5">
        <h3 class="font-display font-bold text-slate-800 mb-4 pb-3 border-b border-slate-100"><i class="fas fa-credit-card mr-1 text-emerald-500"></i> Payment Gateway</h3>
        <?php $gw_choice = (string)($s['payment_gateway'] ?? ''); ?>
        <div class="space-y-3">
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide">Active gateway</label>
                <select name="payment_gateway" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm bg-white">
                    <option value="" <?= $gw_choice === '' ? 'selected' : '' ?>>Auto (OmniPay if its API key is set, else SecurePay BD, else ZinuPay)</option>
                    <option value="omnipay" <?= $gw_choice === 'omnipay' ? 'selected' : '' ?>>OmniPay (your own gateway)</option>
                    <option value="securepay" <?= $gw_choice === 'securepay' ? 'selected' : '' ?>>SecurePay BD</option>
                    <option value="zinupay" <?= $gw_choice === 'zinupay' ? 'selected' : '' ?>>ZinuPay (old)</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide">OmniPay API Key (your gateway)</label>
                <input type="text" name="omnipay_api_key" value="" autocomplete="off" placeholder="<?= !empty($s['omnipay_api_key']) ? 'Saved (' . e(substr((string)$s['omnipay_api_key'], 0, 4)) . '…) — leave blank to keep, type - to remove' : 'Paste your OmniPay store API key here' ?>" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm font-mono">
                <p class="text-xs text-slate-400 mt-1">From your OmniPay dashboard → Stores → your store → API key. Save settings first, then press Test.</p>
                <button type="submit" name="test_omnipay" value="1" class="mt-2 inline-flex items-center gap-2 bg-purple-600 text-white px-3 py-2 rounded-lg text-xs font-bold"><i class="fas fa-plug"></i> Test OmniPay connection</button>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide">SecurePay BD API Key</label>
                <input type="text" name="securepay_api_key" value="" autocomplete="off" placeholder="<?= !empty($s['securepay_api_key']) ? 'Saved (' . e(substr((string)$s['securepay_api_key'], 0, 4)) . '…) — leave blank to keep, type - to remove' : 'Paste your SecurePay API key here' ?>" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm font-mono">
                <p class="text-xs text-slate-400 mt-1">Alternative to editing config.secrets.php. Save settings first, then press Test.</p>
                <button type="submit" name="test_securepay" value="1" class="mt-2 inline-flex items-center gap-2 bg-emerald-600 text-white px-3 py-2 rounded-lg text-xs font-bold"><i class="fas fa-plug"></i> Test SecurePay connection</button>
            </div>
            <div class="grid grid-cols-3 gap-2 text-xs font-semibold">
                <div class="rounded-xl border p-2.5 <?= omnipay_configured() ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-slate-200 bg-slate-50 text-slate-500' ?>">OmniPay key: <?= omnipay_configured() ? 'set ✓' : 'not set' ?></div>
                <div class="rounded-xl border p-2.5 <?= securepay_configured() ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-rose-200 bg-rose-50 text-rose-700' ?>">SecurePay BD key: <?= securepay_configured() ? 'set ✓' : 'NOT set (paste it above, or in config.secrets.php)' ?></div>
                <div class="rounded-xl border p-2.5 <?= zinupay_configured() ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-slate-200 bg-slate-50 text-slate-500' ?>">ZinuPay keys: <?= zinupay_configured() ? 'set ✓' : 'not set' ?></div>
            </div>
            <?php $gw_live = payment_gateway(); ?>
            <p class="text-xs text-slate-500">Live right now: <b><?= e($gw_live === 'omnipay' ? 'OmniPay (your gateway)' : ($gw_live === 'securepay' ? 'SecurePay BD' : 'ZinuPay')) ?></b>. The webhook URL is added to every payment automatically, so there is nothing to paste in the gateway dashboard. Webhook endpoint: <code><?= e(rtrim(SITE_URL, '/') . '/webhook.php') ?></code></p>
        </div>
    </div>

    <!-- General Settings -->
    <div class="card p-5 mb-5">
        <h3 class="font-display font-bold text-slate-800 mb-4 pb-3 border-b border-slate-100">General Settings</h3>
        <div class="space-y-4">
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide">Site Name</label>
                <input type="text" name="site_name" value="<?= e($s['site_name'] ?? 'SFT TOPUP') ?>" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide">Notice / Announcement</label>
                <textarea name="notice" rows="3" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm"><?= e($s['notice'] ?? '') ?></textarea>
                <label class="flex items-center gap-2 text-xs text-slate-600 font-semibold mt-2"><input type="checkbox" name="notify_users_notice" value="1" checked class="w-4 h-4"> When I change the notice, also send it to all users as a notification</label>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide">Minimum Deposit (৳)</label>
                <input type="number" name="min_deposit" min="1" step="0.01" value="<?= e($s['min_deposit'] ?? '10') ?>" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide">USD Exchange Rate (1 USD = ৳)</label>
                <input type="number" name="usd_rate" min="0.0001" step="0.0001" value="<?= e($s['usd_rate'] ?? '120') ?>" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
                <p class="text-xs text-slate-400 mt-1">Used for USD deposits and USD gateway payments. Existing transactions keep their saved rate.</p>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide">USDT Exchange Rate (1 USDT = ৳)</label>
                <input type="number" name="usdt_rate" min="0.0001" step="0.0001" value="<?= e($s['usdt_rate'] ?? '120') ?>" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
                <p class="text-xs text-slate-400 mt-1">Used for USDT deposits and gateway payments. Enable USDT only if your gateway account supports it.</p>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide">Site Logo</label>
                <div class="flex items-center gap-3 mb-2">
                    <?php if (!empty($s['logo_url'])): ?>
                    <img src="<?= strpos($s['logo_url'], 'uploads/') === 0 ? '../' . e($s['logo_url']) : e($s['logo_url']) ?>" class="w-12 h-12 rounded-xl object-cover bg-slate-100">
                    <?php endif; ?>
                    <input type="file" name="logo_file" accept="image/png,image/jpeg,image/webp,image/gif" class="flex-1 text-sm border border-dashed border-slate-300 rounded-xl px-3 py-2.5 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-gold-50 file:text-gold-600 file:text-xs file:font-bold">
                </div>
                <input type="url" name="logo_url" value="<?= strpos($s['logo_url'] ?? '', 'uploads/') === 0 ? '' : e($s['logo_url'] ?? '') ?>" placeholder="or paste an external logo URL" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
                <p class="text-xs text-slate-400 mt-1">Upload a file, or paste a URL. Uploading a file takes priority.</p>
            </div>
        </div>
    </div>

    <!-- Maintenance Mode -->
    <div class="card p-5 mb-5 border-rose-100 bg-rose-50/40">
        <h3 class="font-display font-bold text-slate-800 mb-1 pb-3 border-b border-rose-100"><i class="fas fa-screwdriver-wrench text-rose-600 mr-1"></i> Website Maintenance Mode</h3>
        <p class="text-xs text-slate-500 mb-4">When enabled, customers will see a maintenance screen and cannot place orders, add money, or use account actions. Admin panel remains available so you can turn it off.</p>
        <label class="flex items-center gap-2 text-sm font-bold text-rose-700"><input type="checkbox" name="maintenance_mode" value="1" <?= ($s['maintenance_mode'] ?? '0') === '1' ? 'checked' : '' ?> class="w-5 h-5"> Enable maintenance mode</label>
        <div class="grid md:grid-cols-2 gap-3 mt-4"><div><label class="block text-xs font-bold text-slate-500 mb-1.5">Maintenance heading (optional)</label><input type="text" name="maintenance_title" value="<?= e($s['maintenance_title'] ?? '') ?>" placeholder="Website Maintenance" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm"></div><div><label class="block text-xs font-bold text-slate-500 mb-1.5">Maintenance message (optional)</label><input type="text" name="maintenance_message" value="<?= e($s['maintenance_message'] ?? '') ?>" placeholder="We will be back shortly." class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm"></div></div>
    </div>

    <!-- Support messaging -->
    <div class="card p-5 mb-5">
        <h3 class="font-display font-bold text-slate-800 mb-1 pb-3 border-b border-slate-100"><i class="fas fa-headset text-emerald-600 mr-1"></i>Support Messaging</h3>
        <p class="text-xs text-slate-400 mb-4">Only direct-help channels shown on the Support page. Use WhatsApp and Telegram for order messages.</p>
        <div class="space-y-4">
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide"><i class="fab fa-whatsapp text-emerald-500 mr-1"></i>WhatsApp Link</label>
                <input type="url" name="whatsapp_link" value="<?= e($s['whatsapp_link'] ?? '') ?>" placeholder="https://wa.me/..." class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide"><i class="fab fa-telegram text-sky-500 mr-1"></i>Telegram Link</label>
                <input type="url" name="telegram_link" value="<?= e($s['telegram_link'] ?? '') ?>" placeholder="https://t.me/..." class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            </div>
        </div>
    </div>


    <!-- Friend pay page (/pay/CODE) contact box -->
    <div class="card p-5 mb-5">
        <h3 class="font-display font-bold text-slate-800 mb-1 pb-3 border-b border-slate-100"><i class="fas fa-hand-holding-heart text-emerald-600 mr-1"></i>Friend Pay Page &mdash; Help Box</h3>
        <p class="text-xs text-slate-400 mb-4">&ldquo;বন্ধুকে পেমেন্ট করতে বলুন&rdquo; পেজের (pay/CODE) উপরে যে WhatsApp / Telegram সাহায্য বক্স দেখায়, সেটা এখান থেকে বদলান। ফাঁকা রাখলে উপরের Support Messaging-এর লিংক ব্যবহার হবে।</p>
        <div class="space-y-4">
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide"><i class="fab fa-whatsapp text-emerald-500 mr-1"></i>WhatsApp Number</label>
                <input type="text" name="pay_wa_number" inputmode="numeric" value="<?= e($s['pay_wa_number'] ?? '') ?>" placeholder="8801XXXXXXXXX (country code সহ, + ছাড়া)" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
                <p class="text-xs text-slate-400 mt-1">শুধু নাম্বার দিন, যেমন 8801712345678। লিংক নিজে থেকে তৈরি হবে (wa.me/...)।</p>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide"><i class="fab fa-telegram text-sky-500 mr-1"></i>Telegram (username বা লিংক)</label>
                <input type="text" name="pay_telegram" value="<?= e($s['pay_telegram'] ?? '') ?>" placeholder="@your_username  অথবা  https://t.me/your_username" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide">Help box message</label>
                <input type="text" name="pay_notice_text" maxlength="200" value="<?= e($s['pay_notice_text'] ?? '') ?>" placeholder="পেমেন্ট ভেরিফাই করার সময় কোন সমস্যা হলে WhatsApp এ মেসেজ দিন" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
                <p class="text-xs text-slate-400 mt-1">ফাঁকা রাখলে ডিফল্ট লেখা দেখাবে।</p>
            </div>
        </div>
    </div>

    <!-- Community channels -->
    <div class="card p-5 mb-5">
        <h3 class="font-display font-bold text-slate-800 mb-1 pb-3 border-b border-slate-100"><i class="fas fa-users text-violet-600 mr-1"></i>Join Community Channels</h3>
        <p class="text-xs text-slate-400 mb-4">These links appear only in the Community section as group/channel destinations, not as Support buttons.</p>
        <div class="space-y-4">
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide"><i class="fab fa-telegram text-sky-500 mr-1"></i>Telegram Group / Channel Link</label>
                <input type="url" name="community_telegram_link" value="<?= e($s['community_telegram_link'] ?? ($s['telegram_link'] ?? '')) ?>" placeholder="https://t.me/your-group" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide"><i class="fab fa-facebook text-blue-600 mr-1"></i>Facebook Link</label>
                <input type="url" name="facebook_link" value="<?= e($s['facebook_link'] ?? '') ?>" placeholder="https://facebook.com/..." class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide"><i class="fab fa-youtube text-red-500 mr-1"></i>YouTube Link</label>
                <input type="url" name="youtube_link" value="<?= e($s['youtube_link'] ?? '') ?>" placeholder="https://youtube.com/..." class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide"><i class="fab fa-tiktok text-slate-800 mr-1"></i>TikTok Link</label>
                <input type="url" name="tiktok_link" value="<?= e($s['tiktok_link'] ?? '') ?>" placeholder="https://tiktok.com/@..." class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            </div>
        </div>
    </div>

    <!-- Growth: Referral & Spin -->
    <div class="card p-5 mb-5">
        <h3 class="font-display font-bold text-slate-800 mb-4 pb-3 border-b border-slate-100"><i class="fas fa-gift text-emerald-600 mr-1"></i> Referral & Spin Settings</h3>
        <div class="space-y-4">
            <div class="rounded-xl bg-slate-50 border border-slate-200 p-3">
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide">Referrer Bonus (the person who shared the link)</label>
                <div class="grid grid-cols-2 gap-2 mb-2">
                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-600 border border-slate-200 rounded-lg px-3 py-2 cursor-pointer bg-white">
                        <input type="radio" name="referral_bonus_referrer_mode" value="fixed" <?= ($s['referral_bonus_referrer_mode'] ?? 'fixed') === 'fixed' ? 'checked' : '' ?>> Fixed amount (৳)
                    </label>
                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-600 border border-slate-200 rounded-lg px-3 py-2 cursor-pointer bg-white">
                        <input type="radio" name="referral_bonus_referrer_mode" value="percent" <?= ($s['referral_bonus_referrer_mode'] ?? 'fixed') === 'percent' ? 'checked' : '' ?>> Percent of order (%)
                    </label>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <input type="number" name="referral_bonus_referrer" min="0" step="0.01" value="<?= e($s['referral_bonus_referrer'] ?? '20') ?>" placeholder="৳ amount" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
                        <p class="text-[10px] text-slate-400 mt-1">Used when "Fixed amount" is selected</p>
                    </div>
                    <div>
                        <input type="number" name="referral_bonus_referrer_percent" min="0" max="100" step="0.01" value="<?= e($s['referral_bonus_referrer_percent'] ?? '5') ?>" placeholder="% of order" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
                        <p class="text-[10px] text-slate-400 mt-1">Used when "Percent of order" is selected</p>
                    </div>
                </div>
                <p class="text-xs text-slate-400 mt-2">Credited to the person who shared the referral link, based on their friend's first order amount.</p>
            </div>
            <div class="rounded-xl bg-slate-50 border border-slate-200 p-3">
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide">New User Bonus (the person who joined)</label>
                <div class="grid grid-cols-2 gap-2 mb-2">
                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-600 border border-slate-200 rounded-lg px-3 py-2 cursor-pointer bg-white">
                        <input type="radio" name="referral_bonus_referred_mode" value="fixed" <?= ($s['referral_bonus_referred_mode'] ?? 'fixed') === 'fixed' ? 'checked' : '' ?>> Fixed amount (৳)
                    </label>
                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-600 border border-slate-200 rounded-lg px-3 py-2 cursor-pointer bg-white">
                        <input type="radio" name="referral_bonus_referred_mode" value="percent" <?= ($s['referral_bonus_referred_mode'] ?? 'fixed') === 'percent' ? 'checked' : '' ?>> Percent of order (%)
                    </label>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <input type="number" name="referral_bonus_referred" min="0" step="0.01" value="<?= e($s['referral_bonus_referred'] ?? '20') ?>" placeholder="৳ amount" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
                        <p class="text-[10px] text-slate-400 mt-1">Used when "Fixed amount" is selected</p>
                    </div>
                    <div>
                        <input type="number" name="referral_bonus_referred_percent" min="0" max="100" step="0.01" value="<?= e($s['referral_bonus_referred_percent'] ?? '5') ?>" placeholder="% of order" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
                        <p class="text-[10px] text-slate-400 mt-1">Used when "Percent of order" is selected</p>
                    </div>
                </div>
                <p class="text-xs text-slate-400 mt-2">Credited to the new user for their first completed top-up.</p>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide">Minimum Order Amount to Trigger Referral Bonus (৳)</label>
                <input type="number" name="referral_min_order" min="0" step="0.01" value="<?= e($s['referral_min_order'] ?? '20') ?>" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            </div>
            <label class="flex items-center gap-2 text-sm font-semibold text-slate-600">
                <input type="checkbox" name="spin_enabled" value="1" <?= ($s['spin_enabled'] ?? '1') === '1' ? 'checked' : '' ?> class="w-4 h-4">
                Give 1 free Spin & Win chance per completed order
            </label>
            <a href="growth.php" class="inline-flex items-center gap-2 bg-emerald-50 text-emerald-700 px-3 py-2 rounded-lg text-xs font-bold no-underline border border-emerald-100"><i class="fas fa-tag"></i> Manage Coupons & Spin Rewards</a>
        </div>
    </div>

    <div class="card p-4 mb-5 bg-fuchsia-50 border-fuchsia-100">
        <p class="font-display font-bold text-sm text-fuchsia-700 mb-1"><i class="fas fa-mobile-screen mr-1"></i> App Logo, Music &amp; Videos</p>
        <p class="text-xs text-fuchsia-600/80 mb-3">Change the installable app icon, add or delete songs, and manage tutorial videos.</p>
        <div class="flex flex-wrap gap-2">
            <a href="uid-api.php" class="inline-flex items-center gap-2 bg-white text-fuchsia-700 px-3 py-2 rounded-lg text-xs font-bold no-underline border border-fuchsia-100"><i class="fas fa-id-card"></i> UID Checker API</a>
            <a href="pwa.php" class="inline-flex items-center gap-2 bg-white text-fuchsia-700 px-3 py-2 rounded-lg text-xs font-bold no-underline border border-fuchsia-100"><i class="fas fa-mobile-screen"></i> App Icon (PWA)</a>
            <a href="music.php" class="inline-flex items-center gap-2 bg-white text-fuchsia-700 px-3 py-2 rounded-lg text-xs font-bold no-underline border border-fuchsia-100"><i class="fas fa-music"></i> Music</a>
            <a href="tutorials.php" class="inline-flex items-center gap-2 bg-white text-fuchsia-700 px-3 py-2 rounded-lg text-xs font-bold no-underline border border-fuchsia-100"><i class="fas fa-circle-play"></i> Tutorials</a>
        </div>
    </div>

    <div class="card p-4 mb-5 bg-rose-50 border-rose-100">
        <p class="font-display font-bold text-sm text-rose-700 mb-1"><i class="fas fa-shield-halved mr-1"></i> Fraud Risk Score</p>
        <p class="text-xs text-rose-600/80 mb-3">Every order and deposit is scored automatically. Full review list, approve/reject: <a href="fraud.php" class="underline font-semibold">Fraud Review</a>.</p>
        <label class="flex items-center gap-2 text-sm font-semibold text-slate-600 mb-3">
            <input type="checkbox" name="fraud_enforce" value="1" <?= ($s['fraud_enforce'] ?? '0') === '1' ? 'checked' : '' ?> class="w-4 h-4">
            Enforce — automatically hold high-risk orders for my approval (leave unchecked to only watch &amp; log for now)
        </label>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
            <div>
                <label class="block text-[11px] font-bold text-slate-500 mb-1">Medium score ≥</label>
                <input type="number" name="fraud_medium_threshold" min="1" max="99" value="<?= e($s['fraud_medium_threshold'] ?? '40') ?>" class="w-full border border-slate-200 rounded-xl px-2.5 py-2 text-sm">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-500 mb-1">High score ≥</label>
                <input type="number" name="fraud_high_threshold" min="1" max="100" value="<?= e($s['fraud_high_threshold'] ?? '70') ?>" class="w-full border border-slate-200 rounded-xl px-2.5 py-2 text-sm">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-500 mb-1">New account (hrs)</label>
                <input type="number" name="fraud_new_account_hours" min="0" step="0.5" value="<?= e($s['fraud_new_account_hours'] ?? '2') ?>" class="w-full border border-slate-200 rounded-xl px-2.5 py-2 text-sm">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-500 mb-1">Big order ৳ ≥</label>
                <input type="number" name="fraud_new_account_amount" min="0" step="50" value="<?= e($s['fraud_new_account_amount'] ?? '1000') ?>" class="w-full border border-slate-200 rounded-xl px-2.5 py-2 text-sm">
            </div>
        </div>
        <p class="text-[11px] text-rose-500/80 mt-2"><i class="fas fa-circle-info mr-1"></i>Tip: keep "Enforce" off for 1–2 weeks first so nothing gets wrongly blocked — you'll still see every flagged order/deposit in Fraud Review, it just won't be held yet.</p>
    </div>

    <div class="card p-4 mb-5 bg-sky-50 border-sky-100">
        <p class="font-display font-bold text-sm text-sky-700 mb-1"><i class="fab fa-telegram mr-1"></i> Telegram Alerts</p>
        <p class="text-xs text-sky-600/80 mb-3">Get a Telegram message the moment a high-risk order or deposit appears. Message <a href="https://t.me/BotFather" target="_blank" rel="noopener" class="underline font-semibold">@BotFather</a> to create a bot and get a token; message <a href="https://t.me/userinfobot" target="_blank" rel="noopener" class="underline font-semibold">@userinfobot</a> to get your chat ID.</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
            <div>
                <label class="block text-[11px] font-bold text-slate-500 mb-1">Bot Token</label>
                <input type="text" name="telegram_bot_token" value="<?= e($s['telegram_bot_token'] ?? '') ?>" placeholder="123456:ABC-DEF..." class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-500 mb-1">Chat ID</label>
                <input type="text" name="telegram_chat_id" value="<?= e($s['telegram_chat_id'] ?? '') ?>" placeholder="123456789" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            </div>
        </div>
    </div>

    <div class="card p-4 mb-5 bg-amber-50 border-amber-100">
        <p class="font-display font-bold text-sm text-amber-700 mb-1"><i class="fas fa-bolt mr-1"></i> Flash Sales &amp; Gifts</p>
        <p class="text-xs text-amber-600/80 mb-3">Schedule time-limited discounts, and see gift links customers have sent.</p>
        <div class="flex flex-wrap gap-2">
            <a href="flash-sales.php" class="inline-flex items-center gap-2 bg-white text-amber-700 px-3 py-2 rounded-lg text-xs font-bold no-underline border border-amber-100"><i class="fas fa-bolt"></i> Flash Sales</a>
            <a href="fraud.php" class="inline-flex items-center gap-2 bg-white text-amber-700 px-3 py-2 rounded-lg text-xs font-bold no-underline border border-amber-100"><i class="fas fa-shield-halved"></i> Fraud Review</a>
        </div>
    </div>

    <button type="submit" class="w-full btn-glow text-[#ffffff] px-6 py-3 rounded-xl text-sm font-semibold">
        <i class="fas fa-floppy-disk mr-1"></i> Save Settings
    </button>
</form>

<?php require 'includes/admin_footer.php'; ?>
