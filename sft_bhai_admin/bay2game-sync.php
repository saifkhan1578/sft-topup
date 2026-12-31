<?php
require '../config.php';
require_admin();

$result = null;
$games = [];

// Ajax: add / re-sync ONE game (used by the picker buttons)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax'] ?? '') === '1') {
    header('Content-Type: application/json; charset=utf-8');
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        echo json_encode(['success' => false, 'message' => 'Session expired. Reload the page once.']); exit;
    }
    @set_time_limit(100);
    try {
        $code = trim($_POST['game_code'] ?? '');
        $cached = (array)($_SESSION['b2g_games_cache'] ?? []);
        $override = (!empty($_SESSION['b2g_games_cache_at']) && (time() - (int)$_SESSION['b2g_games_cache_at']) < 300 && $cached) ? $cached : null;
        $r = $code ? sync_one_bay2game_game($code, $override) : ['success' => false, 'message' => 'No game code'];
        echo json_encode(['success' => (bool)($r['success'] ?? false), 'message' => (string)($r['message'] ?? ''), 'count' => (int)($r['count'] ?? 0)]);
    } catch (Throwable $ex) {
        echo json_encode(['success' => false, 'message' => $ex->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['form_action'] ?? '';
    if ($action === 'sync_all') {
        set_time_limit(100);
        $r = bay2game_sync_all_games(90);
        $msg = "Catalog sync: {$r['processed']}/{$r['games_total']} games processed, {$r['total']} products, {$r['added']} added, {$r['updated']} updated" . ($r['failed'] ? "; {$r['failed']} failed" : '') . '.';
        if (!empty($r['errors'])) $msg .= ' ' . implode(' | ', array_slice($r['errors'], 0, 3));
        if ($r['processed'] < $r['games_total']) $msg .= ' Large catalog - click Sync All again (or wait for the cron job) to continue the rest.';
        flash_set($r['failed'] ? 'error' : 'success', $msg);
        redirect('bay2game-sync.php');
    }
}

$profile = null;
if (bay2game_configured()) {
    $list = bay2game_list_games();
    $games = $list['games'];
    if ($games) {
        $_SESSION['b2g_games_cache'] = $games;
        $_SESSION['b2g_games_cache_at'] = time();
    }
    if (!$list['success']) $result = ['success' => false, 'message' => $list['message']];
    $pr = bay2game_profile();
    if (!empty($pr['success']) && is_array($pr['user'] ?? null)) $profile = $pr['user'];
} else {
    $result = ['success' => false, 'message' => "Add BAY2GAME_API_KEY in config.secrets.php before syncing (get it from @Bay2GameBot -> /profile)."];
}

$added_codes = [];
try { foreach (db()->query("SELECT provider_game_code FROM services WHERE provider_name='bay2game'")->fetchAll(PDO::FETCH_COLUMN) as $c) $added_codes[(string)$c] = true; } catch (Throwable $e) {}
$b2g_list = [];
foreach ($games as $g) {
    $code = (string)$g['game_code'];
    $img = trim((string)($g['image_url'] ?? ''));
    if ($img !== '' && preg_match('#^https://#i', $img)) $img = '../image-proxy.php?url=' . urlencode($img); else $img = '';
    $b2g_list[] = ['code' => $code, 'name' => (string)($g['name'] ?? $code), 'img' => $img, 'added' => isset($added_codes[BAY2GAME_CODE_PREFIX . $code])];
}
$page_title = 'Bay2Game Provider Sync';
$page_icon = 'fa-arrows-rotate';
require 'includes/admin_header.php';
?>
<div class="card p-5 mb-5">
    <div class="flex items-start justify-between gap-4 flex-wrap">
        <div><h3 class="font-display font-bold text-slate-800">Provider Catalog Sync</h3><p class="text-xs text-slate-500 mt-1">Games and packages are read from Bay2Game and added to your site. Prices come in USD and are converted with the <a href="provider-prices.php?provider=bay2game" class="underline font-bold">Bay2Game rule on Provider Prices</a>.</p></div>
        <span class="text-xs font-bold px-3 py-1.5 rounded-full <?= bay2game_configured() ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' ?>"><?= bay2game_configured() ? 'API configured' : 'API not configured' ?></span>
    </div>
    <?php if ($profile): ?>
    <div class="mt-4 grid grid-cols-2 sm:grid-cols-4 gap-3 text-sm">
        <div class="rounded-xl bg-slate-50 p-3"><p class="text-[11px] font-semibold text-slate-400 uppercase">Bay2Game balance</p><p class="font-display font-bold text-lg text-emerald-700">$<?= e(number_format((float)($profile['balance'] ?? 0), 2)) ?></p></div>
        <div class="rounded-xl bg-slate-50 p-3"><p class="text-[11px] font-semibold text-slate-400 uppercase">Account</p><p class="font-bold text-slate-700 truncate"><?= e((string)($profile['username'] ?? '-')) ?></p></div>
        <div class="rounded-xl bg-slate-50 p-3"><p class="text-[11px] font-semibold text-slate-400 uppercase">Total orders</p><p class="font-bold text-slate-700"><?= (int)($profile['total_orders'] ?? 0) ?></p></div>
        <div class="rounded-xl bg-slate-50 p-3"><p class="text-[11px] font-semibold text-slate-400 uppercase">Total spent</p><p class="font-bold text-slate-700">$<?= e(number_format((float)($profile['total_spent'] ?? 0), 2)) ?></p></div>
    </div>
    <?php endif; ?>
    <?php if ($result): ?><div class="mt-4 p-3 rounded-xl text-sm <?= $result['success'] ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' ?>"><?= e($result['message']) ?></div><?php endif; ?>
    <!-- Bay2Game game picker: same order as Bay2Game, scroll down and add what you want -->
    <div class="mt-5">
        <div class="flex items-center gap-2 mb-2">
            <input type="search" id="al-search" placeholder="Search Bay2Game games..." autocomplete="off" class="flex-1 min-w-0 border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <button type="button" id="al-search-btn" class="btn-glow text-[#ffffff] px-4 py-2.5 rounded-xl text-sm font-semibold flex-shrink-0"><i class="fas fa-magnifying-glass"></i></button>
            <button type="button" id="al-search-clear" class="bg-slate-100 text-slate-600 px-3 py-2.5 rounded-xl text-sm font-semibold flex-shrink-0"><i class="fas fa-xmark"></i></button>
        </div>
        <div class="flex flex-wrap items-center gap-2 mb-3 text-xs font-bold">
            <button type="button" class="al-tab active" data-f="all">All (<?= count($b2g_list) ?>)</button>
            <button type="button" class="al-tab" data-f="new">Not added</button>
            <button type="button" class="al-tab" data-f="added">Added</button>
            <span id="al-count" class="text-slate-400 font-semibold ml-auto"></span>
        </div>
        <div class="flex flex-wrap items-center gap-2 mb-3">
            <label class="flex items-center gap-2 text-xs font-bold text-slate-600 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2"><input type="checkbox" id="al-all" class="w-4 h-4"> Select all shown</label>
            <button type="button" id="al-add-sel" class="btn-glow text-[#ffffff] px-4 py-2 rounded-lg text-xs font-bold hidden"><i class="fas fa-cloud-arrow-down mr-1"></i><span>Add selected</span></button>
        </div>
        <div id="al-progress" class="hidden mb-3 p-3 rounded-xl bg-amber-50 border border-amber-100 text-xs font-semibold text-amber-800"></div>
        <?php if (!$b2g_list): ?><div class="p-6 text-center text-sm text-slate-400 border border-dashed border-slate-200 rounded-xl">No games returned from Bay2Game.</div><?php endif; ?>
        <div id="al-list" class="space-y-2">
            <?php foreach ($b2g_list as $g): ?>
            <div class="al-row flex items-center gap-3 p-2.5 rounded-xl border border-slate-100 bg-white" data-code="<?= e($g['code']) ?>" data-name="<?= e(mb_strtolower($g['name'] . ' ' . $g['code'])) ?>" data-added="<?= $g['added'] ? '1' : '0' ?>">
                <input type="checkbox" class="al-chk w-4 h-4 flex-shrink-0">
                <?php if ($g['img']): ?><img src="<?= e($g['img']) ?>" loading="lazy" decoding="async" width="44" height="44" alt="" class="w-11 h-11 rounded-lg object-cover bg-slate-100 flex-shrink-0" onerror="this.onerror=null;this.style.display='none';this.nextElementSibling.classList.remove('hidden')"><div class="hidden w-11 h-11 rounded-lg grad-brand items-center justify-center flex-shrink-0"><i class="fas fa-gamepad text-[#ffffff]"></i></div>
                <?php else: ?><div class="w-11 h-11 rounded-lg grad-brand flex items-center justify-center flex-shrink-0"><i class="fas fa-gamepad text-[#ffffff]"></i></div><?php endif; ?>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold text-slate-800 truncate"><?= e($g['name']) ?></p>
                    <p class="text-[11px] text-slate-400 truncate"><?= e($g['code']) ?> <span class="al-status ml-1 font-bold <?= $g['added'] ? 'text-emerald-600' : 'text-slate-400' ?>"><?= $g['added'] ? '✓ Added' : '' ?></span></p>
                </div>
                <button type="button" class="al-add flex-shrink-0 text-xs font-bold px-3 py-2 rounded-lg" style="background:#ecfdf5;color:#047857;"><?= $g['added'] ? 'Re-sync' : 'Add' ?></button>
            </div>
            <?php endforeach; ?>
        </div>
        <div id="al-empty" class="hidden p-6 text-center text-sm text-slate-400">No games found.</div>
    </div>
    <form method="POST" action="<?= e(admin_url('bay2game-sync.php')) ?>" class="mt-3">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="form_action" value="sync_all">
        <button class="border border-slate-300 text-slate-700 px-5 py-2.5 rounded-xl text-sm font-bold" type="submit" onclick="return confirm('Sync all games and packages from Bay2Game now?')"><i class="fas fa-arrows-rotate mr-1"></i> Sync All Games & Packages</button>
    </form>
</div>

<div class="card p-5 mb-5">
    <h3 class="font-display font-bold text-slate-800 mb-1">Automatic Sync (Cron)</h3>
    <p class="text-xs text-slate-500 mb-3">Same cron job as before: <span class="font-mono"><?= e(rtrim(SITE_URL, '/')) ?>/cron-sync.php?secret=YOUR_SECRET</span> (every 15-60 min). It now syncs Bay2Game games/prices and re-checks Bay2Game orders that are still processing. The secret is the existing <code>cron_secret</code> setting.</p>
    <p class="text-xs text-slate-500">Callback URL (sent automatically with every order): <span class="font-mono break-all"><?= e(bay2game_configured() ? bay2game_webhook_url() : '-') ?></span></p>
</div>
<style>
.al-tab { padding:6px 12px; border-radius:999px; background:#f1f5f9; color:#475569; }
.al-tab.active { background:linear-gradient(135deg,#6ee7b7,#10b981 55%,#047857); color:#fff; }
.al-row.is-busy { opacity:.6; }
</style>
<script>
(function () {
    var CSRF = <?= json_encode(csrf_token()) ?>;
    var $ = function (id) { return document.getElementById(id); };
    var rows = Array.prototype.slice.call(document.querySelectorAll('#al-list .al-row'));
    if (!rows.length) return;
    var filter = 'all', busy = false;

    function toast(msg, ok) { if (window.Swal) Swal.fire({ toast: true, position: 'top', icon: ok ? 'success' : 'error', title: msg, showConfirmButton: false, timer: 1800 }); }
    function visibleRows() { return rows.filter(function (r) { return r.style.display !== 'none'; }); }

    function apply() {
        var q = $('al-search').value.trim().toLowerCase(), shown = 0;
        rows.forEach(function (r) {
            var added = r.getAttribute('data-added') === '1';
            var ok = (!q || r.getAttribute('data-name').indexOf(q) !== -1) &&
                     (filter === 'all' || (filter === 'added' ? added : !added));
            r.style.display = ok ? '' : 'none';
            if (ok) shown++;
        });
        $('al-count').textContent = shown + ' / ' + rows.length;
        $('al-empty').classList.toggle('hidden', shown > 0);
        refreshSel();
    }
    function refreshSel() {
        var n = visibleRows().filter(function (r) { return r.querySelector('.al-chk').checked; }).length;
        $('al-add-sel').classList.toggle('hidden', n === 0);
        $('al-add-sel').querySelector('span').textContent = 'Add selected (' + n + ')';
    }

    function syncOne(row) {
        var fd = new FormData();
        fd.append('ajax', '1'); fd.append('csrf_token', CSRF); fd.append('form_action', 'sync_game');
        fd.append('game_code', row.getAttribute('data-code'));
        row.classList.add('is-busy');
        var btn = row.querySelector('.al-add'); var old = btn.textContent;
        btn.innerHTML = '<i class="fas fa-circle-notch fa-spin"></i>';
        return fetch(location.pathname, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .catch(function () { return { success: false, message: 'Network problem. Try again.' }; })
            .then(function (r) {
                row.classList.remove('is-busy');
                if (r.success) {
                    row.setAttribute('data-added', '1');
                    var st = row.querySelector('.al-status'); st.textContent = '✓ Added' + (r.count ? ' (' + r.count + ' packages)' : ''); st.className = 'al-status ml-1 font-bold text-emerald-600';
                    btn.textContent = 'Re-sync';
                } else {
                    btn.textContent = old;
                    var st2 = row.querySelector('.al-status'); st2.textContent = '✕ ' + (r.message || 'Failed'); st2.className = 'al-status ml-1 font-bold text-rose-600';
                }
                return r;
            });
    }

    rows.forEach(function (row) {
        row.querySelector('.al-add').addEventListener('click', function () {
            if (busy) return toast('Wait — another sync is running', false);
            busy = true;
            syncOne(row).then(function (r) { busy = false; toast(r.success ? 'Done' : (r.message || 'Failed'), !!r.success); });
        });
        row.querySelector('.al-chk').addEventListener('change', refreshSel);
    });

    $('al-add-sel').addEventListener('click', function () {
        if (busy) return;
        var todo = visibleRows().filter(function (r) { return r.querySelector('.al-chk').checked; });
        if (!todo.length) return;
        busy = true;
        var box = $('al-progress'), ok = 0, fail = 0, i = 0;
        box.classList.remove('hidden');
        (function next() {
            if (i >= todo.length) {
                busy = false;
                box.textContent = 'Finished: ' + ok + ' added' + (fail ? ', ' + fail + ' failed' : '') + '.';
                todo.forEach(function (r) { r.querySelector('.al-chk').checked = false; });
                $('al-all').checked = false; refreshSel(); return;
            }
            var row = todo[i++];
            box.textContent = 'Adding ' + i + ' / ' + todo.length + ' — ' + row.querySelector('p').textContent + ' …';
            syncOne(row).then(function (r) { if (r.success) ok++; else fail++; next(); });
        })();
    });

    $('al-all').addEventListener('change', function (e) {
        visibleRows().forEach(function (r) { r.querySelector('.al-chk').checked = e.target.checked; });
        refreshSel();
    });
    document.querySelectorAll('.al-tab').forEach(function (t) {
        t.addEventListener('click', function () {
            document.querySelectorAll('.al-tab').forEach(function (x) { x.classList.remove('active'); });
            t.classList.add('active'); filter = t.getAttribute('data-f'); apply();
        });
    });
    $('al-search').addEventListener('input', apply);
    $('al-search').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); apply(); } });
    $('al-search-btn').addEventListener('click', apply);
    $('al-search-clear').addEventListener('click', function () { $('al-search').value = ''; apply(); $('al-search').focus(); });
    apply();
})();
</script>
