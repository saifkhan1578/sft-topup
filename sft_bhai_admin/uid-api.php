<?php
require '../config.php';
require '../includes/uid_checker.php';
require_admin();


// ---- Quick save: SFTFF (sftuid) API key ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'save_sftff_key') {
    verify_csrf();
    $k = trim((string)($_POST['sftff_api_key'] ?? ''));
    if ($k !== '') {
        db()->prepare("INSERT INTO settings (setting_key, value) VALUES ('sftff_api_key', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)")->execute([$k]);
        flash_set('success', 'SFTFF UID checker key saved. Free Fire pages now show the Check button.');
    }
    redirect('uid-api.php');
}

// ---- Save all providers ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'save') {
    verify_csrf();
    $rows = $_POST['p'] ?? [];
    $list = [];
    if (is_array($rows)) {
        foreach ($rows as $r) {
            if (!is_array($r)) continue;
            $url = trim((string)($r['url'] ?? ''));
            $name = trim((string)($r['name'] ?? ''));
            if ($url === '' && $name === '') continue;               // empty row
            if ($url !== '' && !preg_match('#^https?://#i', $url)) {
                flash_set('error', 'API URL must start with https:// (provider: ' . ($name ?: 'unnamed') . ').');
                redirect('uid-api.php');
            }
            if (!empty($r['delete'])) continue;
            $list[] = [
                'name' => mb_substr($name !== '' ? $name : 'Provider ' . (count($list) + 1), 0, 80),
                'enabled' => !empty($r['enabled']) ? 1 : 0,
                'games' => mb_substr(trim((string)($r['games'] ?? '')), 0, 300),
                'url' => mb_substr($url, 0, 500),
                'method' => strtoupper((string)($r['method'] ?? 'GET')) === 'POST' ? 'POST' : 'GET',
                'header' => mb_substr(trim((string)($r['header'] ?? '')), 0, 60),
                'keys' => mb_substr(trim((string)($r['keys'] ?? '')), 0, 8000),
                'name_path' => mb_substr(trim((string)($r['name_path'] ?? '')), 0, 120),
                'region_path' => mb_substr(trim((string)($r['region_path'] ?? '')), 0, 120),
            ];
        }
    }
    try {
        db()->prepare("INSERT INTO settings (setting_key, value) VALUES ('uid_providers', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)")
            ->execute([json_encode($list, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        flash_set('success', 'UID checker APIs saved (' . count($list) . ' provider' . (count($list) === 1 ? '' : 's') . ').');
    } catch (Throwable $e) {
        flash_set('error', 'Could not save. Confirm the settings table exists and is writable.');
    }
    redirect('uid-api.php');
}

// ---- Test one provider (AJAX) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'test') {
    verify_csrf();
    header('Content-Type: application/json');
    $p = array_merge(uid_default_provider(), [
        'url' => trim((string)($_POST['url'] ?? '')),
        'method' => strtoupper((string)($_POST['method'] ?? 'GET')) === 'POST' ? 'POST' : 'GET',
        'header' => trim((string)($_POST['header'] ?? '')),
        'keys' => (string)($_POST['keys'] ?? ''),
        'name_path' => trim((string)($_POST['name_path'] ?? '')),
        'region_path' => trim((string)($_POST['region_path'] ?? '')),
    ]);
    $uid = trim((string)($_POST['uid'] ?? ''));
    if (!preg_match('#^https?://#i', $p['url']) || $uid === '') {
        echo json_encode(['success' => false, 'message' => 'Enter the API URL and a test UID first.']);
        exit;
    }
    echo json_encode(uid_call_provider($p, $uid, trim((string)($_POST['server'] ?? ''))));
    exit;
}

$providers = uid_load_providers();
$blank = ['name' => '', 'enabled' => 1, 'games' => '', 'url' => '', 'method' => 'GET', 'header' => 'x-api-key', 'keys' => '', 'name_path' => '', 'region_path' => ''];
$page_title = 'UID Checker API';
$page_icon = 'fa-id-card';
require 'includes/admin_header.php';
$field = 'w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm';
?>

<div class="card p-4 mb-5 bg-sky-50 border-sky-100 text-sky-800 text-xs leading-relaxed">
    <p class="font-display font-bold text-sm mb-1"><i class="fas fa-circle-info mr-1"></i> How it works</p>
    <p>Add as many UID-check APIs as you want. When a game's name or code matches a provider's <b>Games</b> keywords, the <b>Check</b> button appears next to the Player ID on that game's page and shows the nickname. Put <b>many keys</b> in one provider (one per line): if a key hits its limit, the next one is used automatically.</p>
    <p class="mt-1">In the <b>URL</b> use <code>{uid}</code> for the Player ID (and <code>{server}</code> if the API needs the server/zone). <b>Nickname path</b> is where the name is inside the JSON, with dots, e.g. <code>AccountInfo.AccountName</code>. Use the <b>Test</b> button before saving.</p>
</div>


<div class="card p-4 mb-5">
  <p class="font-display font-bold text-sm mb-1">SFTFF UID Check (নিজের API)</p>
  <p class="text-xs text-slate-500 mb-3">Status: <?= trim((string)get_setting('sftff_api_key','')) !== '' || (defined('SFTFF_API_KEY') && trim((string)SFTFF_API_KEY) !== '') ? '<b class="text-emerald-600">Key set — Free Fire UID check ON</b>' : '<b class="text-rose-500">Key missing</b> — sftuid.onrender.com dashboard থেকে API key বানিয়ে এখানে paste করো' ?></p>
  <form method="POST" class="flex gap-2">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="form_action" value="save_sftff_key">
    <input type="password" name="sftff_api_key" placeholder="Paste SFTFF API key (ffk_...)" class="flex-1 border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
    <button class="bg-emerald-600 text-white px-4 rounded-xl text-sm font-bold">Save key</button>
  </form>
</div>
<form method="POST" id="uid-form">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <input type="hidden" name="form_action" value="save">
    <div id="prov-list" class="space-y-4">
        <?php foreach ($providers as $i => $p): ?>
        <?php include __DIR__ . '/includes/uid_provider_card.php'; ?>
        <?php endforeach; ?>
    </div>

    <div class="flex flex-wrap gap-2 mt-4">
        <button type="button" id="add-prov" class="inline-flex items-center gap-2 bg-white text-slate-700 px-4 py-2.5 rounded-xl text-sm font-bold border border-slate-200"><i class="fas fa-plus"></i> Add another API</button>
        <button type="submit" class="flex-1 btn-glow text-[#ffffff] px-6 py-2.5 rounded-xl text-sm font-semibold"><i class="fas fa-floppy-disk mr-1"></i> Save All</button>
    </div>
</form>

<template id="prov-template">
    <?php $i = '__IDX__'; $p = $blank; include __DIR__ . '/includes/uid_provider_card.php'; ?>
</template>

<script>
(function() {
    const list = document.getElementById('prov-list');
    const tpl = document.getElementById('prov-template');
    const csrf = document.querySelector('#uid-form input[name="csrf_token"]').value;
    let next = <?= (int)count($providers) + 100 ?>;

    document.getElementById('add-prov').addEventListener('click', function() {
        const html = tpl.innerHTML.replace(/__IDX__/g, String(next++));
        list.insertAdjacentHTML('beforeend', html);
        list.lastElementChild.scrollIntoView({behavior: 'smooth', block: 'center'});
    });

    list.addEventListener('click', function(ev) {
        const rm = ev.target.closest('.prov-remove');
        if (rm) {
            const card = rm.closest('.prov-card');
            if (confirm('Remove this API? (Press Save All to apply)')) card.remove();
            return;
        }
        const tb = ev.target.closest('.prov-test');
        if (!tb) return;
        const card = tb.closest('.prov-card');
        const q = (n) => { const el = card.querySelector('[data-f="' + n + '"]'); return el ? el.value : ''; };
        const out = card.querySelector('.prov-result');
        out.className = 'prov-result mt-2 text-xs text-slate-500';
        out.textContent = 'Testing…';
        const fd = new FormData();
        fd.append('csrf_token', csrf);
        fd.append('form_action', 'test');
        ['url', 'method', 'header', 'keys', 'name_path', 'region_path', 'uid', 'server'].forEach(n => fd.append(n, q(n)));
        fetch('uid-api.php', {method: 'POST', body: fd}).then(r => r.json()).then(d => {
            if (d.success) {
                out.className = 'prov-result mt-2 text-xs font-bold text-emerald-600';
                out.textContent = '✔ Nickname: ' + d.nickname + '  ·  Region: ' + d.region;
            } else {
                out.className = 'prov-result mt-2 text-xs font-bold text-rose-600';
                out.textContent = '✘ ' + (d.message || 'Failed');
            }
        }).catch(() => { out.className = 'prov-result mt-2 text-xs font-bold text-rose-600'; out.textContent = '✘ Request failed'; });
    });
})();
</script>

<?php require 'includes/admin_footer.php'; ?>
