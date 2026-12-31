<?php /** One UID-checker provider card. Expects $i (index) and $p (provider array), and $field. */
$fld = $field ?? 'w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm';
$n = 'p[' . $i . ']';
?>
<div class="card p-4 prov-card">
    <div class="flex items-center justify-between gap-2 mb-3">
        <label class="flex items-center gap-2 text-sm font-bold text-slate-700">
            <input type="checkbox" name="<?= $n ?>[enabled]" value="1" <?= !empty($p['enabled']) ? 'checked' : '' ?> class="w-4 h-4"> Enabled
        </label>
        <button type="button" class="prov-remove text-xs font-bold text-rose-600 bg-rose-50 border border-rose-100 rounded-lg px-3 py-1.5"><i class="fas fa-trash mr-1"></i> Remove</button>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div>
            <label class="block text-xs font-bold text-slate-500 mb-1 uppercase tracking-wide">Name</label>
            <input type="text" name="<?= $n ?>[name]" value="<?= e((string)$p['name']) ?>" placeholder="e.g. GamesKinbo Free Fire" class="<?= $fld ?>">
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-500 mb-1 uppercase tracking-wide">Games (keywords, comma separated)</label>
            <input type="text" name="<?= $n ?>[games]" value="<?= e((string)$p['games']) ?>" placeholder="freefire, free fire, ff  (use * for every game)" class="<?= $fld ?>">
        </div>
        <div class="md:col-span-2">
            <label class="block text-xs font-bold text-slate-500 mb-1 uppercase tracking-wide">API URL</label>
            <input type="text" data-f="url" name="<?= $n ?>[url]" value="<?= e((string)$p['url']) ?>" placeholder="https://api.example.com/check?uid={uid}&server={server}" class="<?= $fld ?> font-mono">
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-500 mb-1 uppercase tracking-wide">Method</label>
            <select data-f="method" name="<?= $n ?>[method]" class="<?= $fld ?>">
                <option value="GET" <?= ($p['method'] ?? 'GET') === 'GET' ? 'selected' : '' ?>>GET</option>
                <option value="POST" <?= ($p['method'] ?? 'GET') === 'POST' ? 'selected' : '' ?>>POST (JSON: uid, server)</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-500 mb-1 uppercase tracking-wide">Key header name</label>
            <input type="text" data-f="header" name="<?= $n ?>[header]" value="<?= e((string)$p['header']) ?>" placeholder="x-api-key  ·  authorization  ·  query:apikey  ·  empty = no key" class="<?= $fld ?>">
        </div>
        <div class="md:col-span-2">
            <label class="block text-xs font-bold text-slate-500 mb-1 uppercase tracking-wide">API keys (one per line — unlimited)</label>
            <textarea data-f="keys" name="<?= $n ?>[keys]" rows="4" placeholder="key-1&#10;key-2&#10;key-3 …" class="<?= $fld ?> font-mono"><?= e((string)$p['keys']) ?></textarea>
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-500 mb-1 uppercase tracking-wide">Nickname path in JSON</label>
            <input type="text" data-f="name_path" name="<?= $n ?>[name_path]" value="<?= e((string)$p['name_path']) ?>" placeholder="AccountInfo.AccountName" class="<?= $fld ?> font-mono">
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-500 mb-1 uppercase tracking-wide">Region path in JSON (optional)</label>
            <input type="text" data-f="region_path" name="<?= $n ?>[region_path]" value="<?= e((string)$p['region_path']) ?>" placeholder="AccountInfo.AccountRegion" class="<?= $fld ?> font-mono">
        </div>
    </div>
    <div class="mt-3 pt-3 border-t border-slate-100">
        <p class="text-xs font-bold text-slate-500 mb-2"><i class="fas fa-vial mr-1"></i> Test this API</p>
        <div class="flex flex-wrap gap-2">
            <input type="text" data-f="uid" placeholder="Test UID" class="flex-1 min-w-[120px] border border-slate-200 rounded-lg px-3 py-2 text-sm">
            <input type="text" data-f="server" placeholder="Server (optional)" class="flex-1 min-w-[100px] border border-slate-200 rounded-lg px-3 py-2 text-sm">
            <button type="button" class="prov-test bg-slate-800 text-white px-4 py-2 rounded-lg text-xs font-bold">Test</button>
        </div>
        <p class="prov-result mt-2 text-xs text-slate-500"></p>
    </div>
</div>
