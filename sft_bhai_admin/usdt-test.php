<?php
require '../config.php';
require_admin();

$report = null;
$active_key = usdt_active_chain();
$active_cfg = usdt_chain_cfg($active_key);
$chains_all = usdt_chains();

// ---- Simple test (no user, no wallet credit): is the exact test amount visible on-chain? ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['poll_test'])) {
    verify_csrf();
    header('Content-Type: application/json; charset=utf-8');
    $t = json_decode(get_setting('usdt_test_session', ''), true);
    if (!is_array($t) || empty($t['exact'])) { echo json_encode(['state' => 'none']); exit; }
    $tk = isset($chains_all[$t['chain'] ?? '']) ? (string)$t['chain'] : $active_key;
    $tc = usdt_chain_cfg($tk);
    $inc = usdt_incoming($tk, (int)$t['created'] - 120, true, usdt_address(), (string)($t['contract'] ?? ''));
    if (!$inc['ok']) { echo json_encode(['state' => 'error', 'message' => $inc['error']]); exit; }
    $want = usdt_units($t['exact'], (int)$tc['decimals']);
    foreach ($inc['transfers'] as $tr) {
        if ((string)$tr['units'] === $want) {
            $enough = (int)$tr['conf'] >= (int)$tc['confirmations'];
            echo json_encode(['state' => $enough ? 'found' : 'seen', 'txid' => $tr['txid'], 'from' => $tr['from'], 'conf' => (int)$tr['conf'], 'need' => (int)$tc['confirmations']]);
            exit;
        }
    }
    echo json_encode(['state' => 'waiting']); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['start_test'])) {
    verify_csrf();
    $addr_chk = evm_address_check(usdt_address());
    if (!$addr_chk['ok']) { flash_set('error', 'The receiving address is empty or invalid. Save it in Settings first.'); redirect('usdt-test.php'); }
    $base = max(0.5, min(50, round((float)($_POST['base_amount'] ?? 1), 2)));
    $exact = round($base + 0.1 + random_int(1, 99) / 1000, 3);
    $net = (string)($_POST['net'] ?? 'active');
    $tk = ($net === 'bsc_test') ? 'bsc_test' : $active_key;
    $contract = '';
    if ($tk === 'bsc_test') {
        $c_in = trim((string)($_POST['test_contract'] ?? ''));
        if ($c_in !== '') {
            if (!preg_match('/^0x[0-9a-fA-F]{40}$/', $c_in)) { flash_set('error', 'The test token contract must be 0x followed by 40 hex characters.'); redirect('usdt-test.php#test'); }
            $contract = strtolower($c_in);
        }
    }
    db()->prepare("INSERT INTO settings (setting_key, value) VALUES ('usdt_test_session', ?) ON DUPLICATE KEY UPDATE value=VALUES(value)")
        ->execute([json_encode(['exact' => number_format($exact, 3, '.', ''), 'created' => time(), 'chain' => $tk, 'contract' => $contract])]);
    redirect('usdt-test.php#test');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    // Optional custom RPC URL: save here (own mini form) and test it.
    if (isset($_POST['save_rpc']) || isset($_POST['test_rpc'])) {
        $k = trim((string)($_POST['rpc_url'] ?? ''));
        if (isset($_POST['save_rpc'])) {
            if ($k === '-') { db()->prepare("INSERT INTO settings (setting_key, value) VALUES ('evm_rpc_url','') ON DUPLICATE KEY UPDATE value=''")->execute(); flash_set('success', 'Custom RPC URL removed. Public nodes are used.'); redirect('usdt-test.php#key'); }
            if ($k !== '') {
                if (!usdt_rpc_url_ok($k)) { flash_set('error', 'That does not look like a valid URL. It must start with https:// - copy it again.'); redirect('usdt-test.php#key'); }
                db()->prepare("INSERT INTO settings (setting_key, value) VALUES ('evm_rpc_url', ?) ON DUPLICATE KEY UPDATE value=VALUES(value)")->execute([$k]);
            }
        }
        $use = ($k !== '' && $k !== '-') ? $k : usdt_rpc_custom();
        $report = ['type' => 'rpc', 'saved' => isset($_POST['save_rpc']) && $k !== '' && $k !== '-', 'has' => $use !== '', 'probe' => $use !== '' ? usdt_probe_endpoint($active_key, $use, usdt_address()) : null, 'raw' => $use !== '' ? evm_rpc_post($use, 'eth_chainId', []) : null];
    }

    // FREE full simulation (works with just the account email, e.g. your Gmail).
    if (isset($_POST['simulate'])) {
        $em = trim((string)($_POST['sim_email'] ?? ''));
        $q = db()->prepare('SELECT id, name, email, balance FROM users WHERE email=? LIMIT 1');
        $q->execute([$em]);
        $su = $q->fetch();
        if (!$su) { flash_set('error', 'No site account with that email. Use the email you registered on your website with.'); redirect('usdt-test.php#sim'); }
        $base = max(0.5, min(50, round((float)($_POST['sim_amount'] ?? 1), 2)));
        $report = ['type' => 'sim', 'user' => $su, 'res' => usdt_simulate($su, $base)];
    }

    // 1) Connection test: check every RPC node, then read the latest incoming USDT transfers.
    if (isset($_POST['test_conn'])) {
        $ck = (string)($_POST['conn_chain'] ?? 'active');
        $ck = ($ck !== 'active' && isset($chains_all[$ck])) ? $ck : $active_key;
        $cc = usdt_chain_cfg($ck);
        $urls = [];
        if (empty($cc['testnet']) && $ck === $active_key && usdt_rpc_custom() !== '' && usdt_rpc_url_ok(usdt_rpc_custom())) $urls[] = usdt_rpc_custom();
        foreach ($cc['rpcs'] as $u) $urls[] = $u;
        $probes = [];
        foreach (array_unique($urls) as $u) $probes[] = usdt_probe_endpoint($ck, $u, usdt_address());
        $inc = usdt_incoming($ck, time() - (USDT_PAY_WINDOW + USDT_GRACE), true);
        $report = ['type' => 'conn', 'chain' => $ck, 'probes' => $probes, 'inc' => $inc];
    }

    // 2) Scan every pending USDT deposit now (same job the cron runs).
    if (isset($_POST['scan_now'])) {
        $report = ['type' => 'scan', 'res' => usdt_scan_pending(true)];
    }

    // 3) Create a real test payment on the ACTIVE mainnet (credited to the chosen user's wallet if the transfer arrives).
    if (isset($_POST['create_test'])) {
        $uid = (int)($_POST['user_id'] ?? 0);
        $em = trim((string)($_POST['user_email'] ?? ''));
        if ($uid <= 0 && $em !== '') { $q = db()->prepare('SELECT id FROM users WHERE email=? LIMIT 1'); $q->execute([$em]); $uid = (int)$q->fetchColumn(); }
        $base = round((float)($_POST['base_amount'] ?? 1), 2);
        $u = db()->prepare('SELECT id, name, email FROM users WHERE id=?');
        $u->execute([$uid]);
        $user = $u->fetch();
        if (!usdt_enabled()) { flash_set('error', 'USDT is not enabled or the address is invalid. Save a valid address first.'); redirect('usdt-test.php'); }
        if (!$user) { flash_set('error', 'User ID not found.'); redirect('usdt-test.php'); }
        if ($base < 0.5 || $base > 50) { flash_set('error', 'Test amount must be between 0.50 and 50 USDT.'); redirect('usdt-test.php'); }
        $rate = currency_rate('USDT');
        $amount_bdt = to_bdt($base, 'USDT', $rate);
        $reference = 'DEP' . date('ymd') . strtoupper(bin2hex(random_bytes(6)));
        db()->prepare("INSERT INTO deposits (user_id, amount, currency, amount_bdt, exchange_rate, reference, status, coupon_bonus, ip_address, fraud_score, fraud_reasons, created_at) VALUES (?, ?, 'USDT', ?, ?, ?, 'awaiting_payment', 0, ?, 0, 'admin test', NOW())")
            ->execute([$uid, $base, $amount_bdt, $rate, $reference, fraud_client_ip()]);
        $dep_id = (int)db()->lastInsertId();
        usdt_attach($dep_id, $base, true, $active_key);
        redirect('../usdt-pay.php?ref=' . urlencode($reference));
    }
}

$addr = usdt_address();
$addr_chk = evm_address_check($addr);
$addr_ok = $addr_chk['ok'];
$rpc_src = usdt_rpc_custom_source();
$recent_st = db()->prepare("SELECT d.*, u.name AS user_name FROM deposits d JOIN users u ON u.id=d.user_id WHERE d.pay_method IN (?, 'usdt_trc20') ORDER BY d.id DESC LIMIT 15");
$recent_st->execute([USDT_METHOD]);
$pending = $recent_st->fetchAll();

$page_title = 'USDT Test';
$page_icon = 'fa-coins';
require 'includes/admin_header.php';
?>
<div class="space-y-4">

  <div class="card p-5">
    <h3 class="font-display font-bold text-slate-800 mb-3"><i class="fas fa-circle-info text-sky-500 mr-1"></i> Status</h3>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-2 text-xs font-semibold">
      <div class="rounded-xl border p-2.5 <?= usdt_enabled() ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-rose-200 bg-rose-50 text-rose-700' ?>">USDT payments: <?= usdt_enabled() ? 'ON ✓' : 'OFF (check settings)' ?></div>
      <div class="rounded-xl border p-2.5 <?= $addr_ok ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-rose-200 bg-rose-50 text-rose-700' ?>">Address: <?= $addr_ok ? 'valid ✓' : ($addr === '' ? 'NOT SET' : 'INVALID') ?></div>
      <div class="rounded-xl border p-2.5 border-emerald-200 bg-emerald-50 text-emerald-700">Network: <?= e($active_cfg['label']) ?></div>
      <div class="rounded-xl border p-2.5 border-slate-200 bg-slate-50 text-slate-700">Token decimals: <?= (int)$active_cfg['decimals'] ?> · Confirmations: <?= (int)$active_cfg['confirmations'] ?></div>
      <div class="rounded-xl border p-2.5 border-slate-200 bg-slate-50 text-slate-700">Min USD/USDT deposit: <?= e(rtrim(rtrim(number_format(usdt_min_crypto(), 2, '.', ''), '0'), '.')) ?> USDT</div>
      <div class="rounded-xl border p-2.5 <?= $rpc_src ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-slate-200 bg-slate-50 text-slate-700' ?>">RPC: <?= $rpc_src ? 'custom URL set ✓ (' . e($rpc_src) . ')' : 'public nodes (no key needed)' ?></div>
    </div>
    <p class="text-xs text-slate-500 mt-3 break-all">Receiving address: <code><?= e($addr ?: '— not set —') ?></code> · <a href="settings.php" class="text-violet-600">change in Settings</a></p>
    <?php if ($addr !== ''): ?><p class="text-[11px] <?= $addr_ok ? 'text-slate-400' : 'text-rose-600 font-bold' ?> mt-1"><?= e($addr_chk['note']) ?></p><?php endif; ?>
    <p class="text-[11px] text-slate-400 mt-1 break-all">Token contract (<?= e($active_cfg['key']) ?>): <code><?= e($active_cfg['contract']) ?></code> · Address checksum engine: <?= evm_keccak_ok() ? 'self-test OK ✓' : '<span class="text-amber-700 font-bold">self-test failed (format-only check is used)</span>' ?></p>
  </div>

  <div class="card p-5" id="key">
    <h3 class="font-display font-bold text-slate-800 mb-3"><i class="fas fa-key text-amber-500 mr-1"></i> Custom RPC URL / key (optional)</h3>
    <p class="text-xs font-bold <?= $rpc_src ? 'text-emerald-700' : 'text-slate-600' ?>"><?= $rpc_src ? 'Custom URL is set ✓ (from ' . e($rpc_src) . ')' : 'Nothing set — that is fine. Free public nodes are used and no key is needed.' ?></p>
    <form method="POST" class="mt-2">
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
      <input type="text" name="rpc_url" autocomplete="off" placeholder="Optional: paste your own node URL (https://...) here" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm font-mono">
      <div class="flex gap-2 mt-2">
        <button name="save_rpc" value="1" class="bg-amber-600 text-white px-4 py-2 rounded-lg text-xs font-bold">Save &amp; test key</button>
        <button name="test_rpc" value="1" class="bg-slate-200 text-slate-700 px-4 py-2 rounded-lg text-xs font-bold">Test saved key</button>
      </div>
      <p class="text-[11px] text-slate-400 mt-1">Type - and press Save to remove it. You can also put it in <code>config.secrets.php</code> (EVM_RPC_URL) with your other keys. If the URL/key is wrong (401/403) the system ignores it and uses the public nodes.</p>
    </form>
    <?php if ($report && $report['type'] === 'rpc'): ?>
      <?php if (!$report['has']): ?>
        <p class="mt-3 text-sm font-bold text-slate-600">No custom URL to test.</p>
      <?php else: $pr = $report['probe']; $raw = $report['raw']; ?>
        <?php if (!$raw['ok'] && ($raw['kind'] ?? '') === 'auth'): ?>
          <p class="mt-3 text-sm font-bold text-rose-600"><?= $report['saved'] ? 'Saved, but the node rejected it (HTTP ' . (int)$raw['http'] . '). ' : 'The node rejected it (HTTP ' . (int)$raw['http'] . '). ' ?>The system will skip it and use the public nodes automatically.</p>
        <?php elseif ($pr['ok']): ?>
          <p class="mt-3 text-sm font-bold text-emerald-700"><?= $report['saved'] ? 'Saved ✓ — ' : '' ?>Custom node works ✓ (all checks passed)</p>
        <?php else: ?>
          <p class="mt-3 text-sm font-bold text-rose-600"><?= $report['saved'] ? 'Saved, but ' : '' ?>this URL did not pass every check (public nodes are used as backup):</p>
        <?php endif; ?>
        <?php foreach ($pr['steps'] as $st): ?><p class="text-xs font-semibold <?= $st[0] ? 'text-emerald-700' : 'text-rose-600' ?>"><?= $st[0] ? '✅' : '❌' ?> <?= e($st[1]) ?></p><?php endforeach; ?>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <div class="card p-5" id="sim">
    <h3 class="font-display font-bold text-slate-800 mb-1"><i class="fas fa-flask text-emerald-600 mr-1"></i> Free simulation (fake USDT, no real money)</h3>
    <p class="text-xs text-slate-500 mb-3">Enter the email of your site account (your Gmail). The system creates a test deposit, feeds in FAKE transfers (wrong amount, too few confirmations, then the right one), runs the real match + wallet-credit code, checks the replay protection, then reverses the credit so your balance stays the same.</p>
    <form method="POST" class="grid grid-cols-2 gap-3 items-end">
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
      <div class="col-span-2"><label class="block text-xs font-bold text-slate-500 mb-1">Site account email (e.g. yourname@gmail.com)</label><input type="email" name="sim_email" required class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm" placeholder="yourname@gmail.com"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Fake amount (USDT)</label><input type="number" name="sim_amount" min="0.5" max="50" step="0.01" value="1" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm"></div>
      <div><button name="simulate" value="1" class="bg-emerald-600 text-white px-4 py-2.5 rounded-lg text-xs font-bold w-full">Run free simulation</button></div>
    </form>
    <?php if ($report && $report['type'] === 'sim'): $r = $report['res']; ?>
      <div class="mt-3 space-y-1">
        <?php foreach ($r['steps'] as $st): ?>
          <p class="text-xs font-semibold <?= $st[0] ? 'text-emerald-700' : 'text-rose-600' ?>"><?= $st[0] ? '✅' : '❌' ?> <?= e($st[1]) ?></p>
        <?php endforeach; ?>
        <?php if (!$r['ok']): ?><p class="text-xs font-bold text-rose-600">Stopped: <?= e($r['error']) ?></p>
        <?php else: $allok = !in_array(false, array_column($r['steps'], 0), true); ?>
          <p class="text-sm font-bold <?= $allok ? 'text-emerald-700' : 'text-rose-600' ?> mt-2"><?= $allok ? '🎉 All checks passed — matching, confirmations, wallet credit and replay protection work.' : 'Some checks failed — send me this result.' ?></p>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="card p-5">
    <h3 class="font-display font-bold text-slate-800 mb-3"><i class="fas fa-plug text-emerald-500 mr-1"></i> 1) Check connection</h3>
    <p class="text-xs text-slate-500 mb-2">Tests every RPC node: correct network, token decimals, and whether <code>eth_getLogs</code> (what auto-verify needs) is allowed. Then reads the latest incoming USDT transfers.</p>
    <form method="POST" class="flex items-end gap-2 flex-wrap">
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Network</label>
        <select name="conn_chain" class="border border-slate-200 rounded-xl px-2 py-2 text-sm">
          <option value="active"><?= e($active_cfg['label']) ?> (live)</option>
          <option value="bsc_test"><?= e($chains_all['bsc_test']['label']) ?></option>
        </select></div>
      <button name="test_conn" value="1" class="bg-emerald-600 text-white px-4 py-2.5 rounded-lg text-xs font-bold">Check connection</button>
    </form>
    <?php if ($report && $report['type'] === 'conn'): $inc = $report['inc']; $cc = usdt_chain_cfg($report['chain']); $good = count(array_filter($report['probes'], fn($p) => $p['ok'])); ?>
      <p class="mt-3 text-sm font-bold <?= $good ? 'text-emerald-700' : 'text-rose-600' ?>"><?= $good ? 'Connection OK ✓ — ' . $good . ' of ' . count($report['probes']) . ' node(s) pass every check.' : 'No node passed every check.' ?></p>
      <?php foreach ($report['probes'] as $p): ?>
        <div class="mt-2 rounded-xl border <?= $p['ok'] ? 'border-emerald-200' : 'border-slate-200' ?> p-2.5">
          <p class="text-xs font-bold <?= $p['ok'] ? 'text-emerald-700' : 'text-slate-700' ?>"><?= $p['ok'] ? '✅' : '⚠️' ?> <?= e($p['host']) ?></p>
          <?php foreach ($p['steps'] as $st): ?><p class="text-[11px] <?= $st[0] ? 'text-slate-500' : 'text-rose-600 font-semibold' ?>"><?= $st[0] ? '✓' : '✗' ?> <?= e($st[1]) ?></p><?php endforeach; ?>
        </div>
      <?php endforeach; ?>
      <?php if (!$good): ?><p class="text-xs text-slate-500 mt-2">If every node fails <code>eth_getLogs</code>, paste your own free node URL in the box above (NodeReal / dRPC / Alchemy). If every node fails to connect, your hosting may block outgoing HTTPS (cURL).</p><?php endif; ?>
      <?php if (!$inc['ok']): ?>
        <p class="mt-3 text-sm text-rose-600 font-bold">Reading transfers FAILED: <?= e($inc['error']) ?></p>
      <?php else: ?>
        <p class="mt-3 text-sm text-emerald-700 font-bold">Reading transfers works ✓ — <?= count($inc['transfers']) ?> incoming USDT transfer(s) to your address in the last <?= round((USDT_PAY_WINDOW + USDT_GRACE) / 3600, 1) ?> hours.</p>
        <?php if ($inc['transfers']): ?>
        <div class="overflow-x-auto mt-2"><table class="text-xs w-full"><tr class="text-left text-slate-400"><th class="py-1">Block</th><th>Amount</th><th>Confirmations</th><th>From</th><th>TxID</th></tr>
          <?php foreach (array_slice(array_reverse($inc['transfers']), 0, 8) as $t): ?>
          <tr class="border-t border-slate-100"><td class="py-1"><?= e((string)$t['bn']) ?></td><td class="font-bold"><?= e(usdt_units_to_str((string)$t['units'], (int)$cc['decimals'], 4)) ?></td><td><?= (int)$t['conf'] ?></td><td><?= e(substr($t['from'], 0, 8) . '…' . substr($t['from'], -4)) ?></td><td><a href="<?= e($cc['tx_url'] . $t['txid']) ?>" target="_blank" rel="noopener" class="text-sky-600"><?= e(substr($t['txid'], 0, 12)) ?>…</a></td></tr>
          <?php endforeach; ?></table></div>
        <?php else: ?><p class="text-xs text-slate-500 mt-1">No transfers yet — that's normal for a new wallet. The connection itself works.</p><?php endif; ?>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <div class="card p-5" id="test">
    <h3 class="font-display font-bold text-slate-800 mb-1"><i class="fas fa-vial text-violet-500 mr-1"></i> 2) Test a payment (no User ID needed, no wallet credit)</h3>
    <p class="text-xs text-slate-500 mb-3">This only checks that the system can SEE your payment on the blockchain. It does not touch any wallet. Choose the <b>free BSC Testnet</b> (fake tokens, costs nothing) or a tiny real payment on the live network.</p>
    <?php
      $ts = json_decode(get_setting('usdt_test_session', ''), true);
      $ts_live = is_array($ts) && !empty($ts['exact']) && (time() - (int)$ts['created']) < 7200;
      $ts_chain = $ts_live && isset($chains_all[$ts['chain'] ?? '']) ? (string)$ts['chain'] : $active_key;
      $ts_cfg = usdt_chain_cfg($ts_chain);
      $ts_contract = $ts_live && !empty($ts['contract']) ? (string)$ts['contract'] : (string)$ts_cfg['contract'];
    ?>
    <?php if ($ts_live): ?>
      <div class="rounded-xl bg-violet-50 border border-violet-200 p-3 text-center">
        <p class="text-xs text-violet-700 font-bold">Send EXACTLY</p>
        <p class="text-3xl font-black text-violet-700 tabular-nums"><?= e($ts['exact']) ?> USDT</p>
        <button type="button" class="mt-1 text-xs font-bold bg-violet-600 text-white rounded-lg px-3 py-1.5" onclick="cp('<?= e($ts['exact']) ?>',this)">Copy amount</button>
        <p class="text-xs text-slate-600 mt-3 break-all">To: <code><?= e($addr) ?></code></p>
        <button type="button" class="mt-1 text-xs font-bold bg-slate-700 text-white rounded-lg px-3 py-1.5" onclick="cp('<?= e($addr) ?>',this)">Copy address</button>
        <?php if (!empty($ts_cfg['testnet'])): ?>
        <p class="text-[11px] text-rose-700 font-bold mt-2">TESTNET test: send fake test USDT on <u>BSC Testnet</u> (chain 97). Test token contract: <?= e($ts_contract) ?>. Never use this for real customers.</p>
        <?php else: ?>
        <p class="text-[11px] text-amber-700 font-bold mt-2">Network: <?= e($ts_cfg['label']) ?> only</p>
        <?php endif; ?>
      </div>
      <p id="tst" class="mt-3 text-sm font-bold text-amber-600">⏳ Waiting for your payment… (checking every 6 seconds)</p>
      <p id="tsub" class="text-xs text-slate-500">Takes a minute or two after you send. When it turns green, the blockchain reading works.</p>
    <?php endif; ?>
    <form method="POST" class="flex items-end gap-2 mt-3 flex-wrap">
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Test amount (USDT)</label><input type="number" name="base_amount" min="0.5" max="50" step="0.01" value="1" class="border border-slate-200 rounded-xl px-3 py-2 text-sm" style="width:110px"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Network</label><select name="net" class="border border-slate-200 rounded-xl px-2 py-2 text-sm"><option value="bsc_test">BSC Testnet (FREE fake USDT)</option><option value="active"><?= e($active_cfg['label']) ?> (real USDT)</option></select></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Test token contract (testnet only, optional)</label><input type="text" name="test_contract" placeholder="<?= e($chains_all['bsc_test']['contract']) ?>" class="border border-slate-200 rounded-xl px-2 py-2 text-xs font-mono" style="width:290px"></div>
      <button name="start_test" value="1" class="bg-violet-600 text-white px-4 py-2.5 rounded-lg text-xs font-bold"><?= $ts_live ? 'Start a new test' : 'Start test' ?></button>
    </form>

    <details class="mt-4">
      <summary class="text-xs font-bold text-slate-500 cursor-pointer">How to get FREE test tokens (BSC Testnet)</summary>
      <ol class="text-xs text-slate-600 mt-2 space-y-1 list-decimal pl-5">
        <li>Use <b>MetaMask</b> (Chrome extension or phone app) as the SENDER wallet — Trust Wallet is only the receiver and does not need to know the testnet. Never share your recovery phrase with anyone.</li>
        <li>In MetaMask add the network <b>BNB Smart Chain Testnet</b> (chainlist.org → search “BNB Smart Chain Testnet” → Add): Chain ID <b>97</b>, symbol <b>tBNB</b>, RPC <code>https://bsc-testnet-rpc.publicnode.com</code>.</li>
        <li>Open the official faucet <b>bnbchain.org/en/testnet-faucet</b>, paste your MetaMask address, and claim <b>tBNB</b> (for gas) and test <b>USDT</b>. The faucet says it needs a small amount (0.002 BNB) on BSC mainnet in that address; if you cannot meet that, try the free QuickNode or Chainstack tBNB faucets for gas.</li>
        <li>In MetaMask choose “Import token” and paste the test USDT contract shown above (default <code><?= e($chains_all['bsc_test']['contract']) ?></code>). <b>If the faucet shows a different test-USDT contract, paste that contract in the box above instead.</b></li>
        <li>Press <b>Start test</b> here, then in MetaMask send EXACTLY the amount shown to the address shown (network: BSC Testnet). This page turns green when the blockchain reading works.</li>
      </ol>
      <p class="text-[11px] text-slate-400 mt-2">If you cannot get testnet tokens, the <b>Free simulation</b> above already tests matching, confirmations, wallet credit and replay protection with no blockchain at all. Testnet tokens are never accepted for real customer payments and never credit a wallet.</p>
    </details>

    <details class="mt-4">
      <summary class="text-xs font-bold text-slate-500 cursor-pointer">Advanced: real test deposit on <?= e($active_cfg['label']) ?> that also credits a user's wallet (real USDT)</summary>
      <form method="POST" class="grid grid-cols-2 gap-3 items-end mt-3">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <div><label class="block text-xs font-bold text-slate-500 mb-1">User email</label><input type="email" name="user_email" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm" placeholder="your site-account email"></div>
        <div><label class="block text-xs font-bold text-slate-500 mb-1">or User ID</label><input type="number" name="user_id" min="1" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm"></div>
        <div><label class="block text-xs font-bold text-slate-500 mb-1">Amount (USDT)</label><input type="number" name="base_amount" min="0.5" max="50" step="0.01" value="1" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm"></div>
        <div><button name="create_test" value="1" class="bg-slate-700 text-white px-4 py-2.5 rounded-lg text-xs font-bold w-full">Create real test deposit</button></div>
      </form>
    </details>
  </div>

  <script>
  function cp(v,b){ (navigator.clipboard?navigator.clipboard.writeText(v):Promise.reject()).catch(function(){var t=document.createElement('textarea');t.value=v;document.body.appendChild(t);t.select();try{document.execCommand('copy')}catch(e){}t.remove()}); var o=b.textContent;b.textContent='Copied ✓';setTimeout(function(){b.textContent=o},1300); }
  <?php if ($ts_live): ?>
  (function(){
    var done=false;
    function poll(){
      if(done)return;
      var fd=new URLSearchParams();fd.set('poll_test','1');fd.set('csrf_token',<?= json_encode(csrf_token()) ?>);
      fetch('usdt-test.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:fd.toString()})
      .then(function(r){return r.json()}).then(function(j){
        var st=document.getElementById('tst'),sub=document.getElementById('tsub');
        if(j.state==='found'){done=true;st.className='mt-3 text-sm font-bold text-emerald-600';st.textContent='✅ Payment detected and confirmed! Everything works.';sub.textContent='TxID: '+j.txid;}
        else if(j.state==='seen'){st.className='mt-3 text-sm font-bold text-sky-600';st.textContent='👀 Payment seen — waiting for confirmations ('+j.conf+'/'+j.need+')';sub.textContent='TxID: '+j.txid;}
        else if(j.state==='error'){st.className='mt-3 text-sm font-bold text-rose-600';st.textContent='❌ Blockchain check failed: '+(j.message||'unknown');}
      }).catch(function(){var st=document.getElementById('tst');st.className='mt-3 text-sm font-bold text-rose-600';st.textContent='❌ Page error — reload this page and try again.';});
    }
    poll();setInterval(poll,6000);
  })();
  <?php endif; ?>
  </script>

  <div class="card p-5">
    <h3 class="font-display font-bold text-slate-800 mb-3"><i class="fas fa-rotate text-sky-500 mr-1"></i> 3) Scan pending USDT deposits now</h3>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
      <button name="scan_now" value="1" class="bg-sky-600 text-white px-4 py-2 rounded-lg text-xs font-bold">Scan now</button>
    </form>
    <?php if ($report && $report['type'] === 'scan'): $r = $report['res']; ?>
      <p class="mt-3 text-sm <?= $r['ok'] ? 'text-emerald-700' : 'text-rose-600' ?> font-bold"><?= $r['ok'] ? 'Scan OK ✓ — pending: ' . (int)$r['pending'] . ', credited now: ' . (int)$r['credited'] . ', waiting for confirmations: ' . (int)$r['confirming'] : 'Scan failed: ' . e($r['error']) ?></p>
    <?php endif; ?>
  </div>

  <div class="card p-5">
    <h3 class="font-display font-bold text-slate-800 mb-3">Recent USDT deposits</h3>
    <?php if (!$pending): ?><p class="text-xs text-slate-400">None yet.</p><?php endif; ?>
    <?php foreach ($pending as $d): $dc = usdt_chain_cfg((string)($d['usdt_chain'] ?? '') ?: 'bsc'); $is_evm = (($d['pay_method'] ?? '') === USDT_METHOD); ?>
      <div class="flex justify-between items-center border-t border-slate-100 py-2 text-xs gap-2">
        <div class="min-w-0"><b><?= e($d['user_name']) ?></b> · <?= e(number_format((float)$d['usdt_exact'], 3)) ?> USDT · <span class="text-sky-600 font-bold"><?= $is_evm ? e($dc['label']) : 'old method' ?></span> <?= !empty($d['is_test']) ? '<span class="text-violet-600 font-bold">[TEST]</span>' : '' ?><br><span class="text-slate-400 break-all"><?= e($d['reference']) ?><?php if ($d['transaction_id']): ?> · <?php if ($is_evm): ?><a href="<?= e($dc['tx_url'] . $d['transaction_id']) ?>" target="_blank" rel="noopener" class="text-sky-600"><?= e(substr($d['transaction_id'], 0, 14)) ?>…</a><?php else: ?><?= e(substr($d['transaction_id'], 0, 14)) ?>…<?php endif; ?><?php endif; ?></span></div>
        <span class="font-bold flex-shrink-0 <?= $d['status'] === 'paid' ? 'text-emerald-600' : ($d['status'] === 'awaiting_payment' ? 'text-amber-600' : 'text-rose-600') ?>"><?= e(ucfirst(str_replace('_', ' ', $d['status']))) ?></span>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<?php require 'includes/admin_footer.php'; ?>
