<?php
require '../config.php';
require_admin();

// ==================== AJAX API (JSON, no page reload) ====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax'] ?? '') === '1') {
    header('Content-Type: application/json; charset=utf-8');
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        echo json_encode(['ok' => false, 'error' => 'Session expired. Reload the page once.']);
        exit;
    }
    $act = $_POST['act'] ?? '';
    try {
        if ($act === 'save_price') {
            $id = (int)($_POST['id'] ?? 0);
            $price = (float)($_POST['price'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            if (!$id || $price <= 0) throw new Exception('Enter a valid price.');
            if ($name !== '') {
                $st = db()->prepare("UPDATE products SET price = ?, name = ?, price_locked = 1 WHERE id = ?");
                $st->execute([$price, $name, $id]);
            } else {
                $st = db()->prepare("UPDATE products SET price = ?, price_locked = 1 WHERE id = ?");
                $st->execute([$price, $id]);
            }
            echo json_encode(['ok' => true, 'price' => $price]);
        } elseif ($act === 'adjust_all') {
            // Raise/lower every package price of one game by % or fixed ৳.
            $sid = (int)($_POST['service_id'] ?? 0);
            $mode = ($_POST['mode'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
            $val = (float)($_POST['value'] ?? 0);
            if (!$sid || $val == 0) throw new Exception('Enter a value.');
            $st = db()->prepare("SELECT id, price FROM products WHERE service_id = ?");
            $st->execute([$sid]);
            $out = [];
            $up = db()->prepare("UPDATE products SET price = ?, price_locked = 1 WHERE id = ?");
            foreach ($st->fetchAll() as $r) {
                $new = $mode === 'percent' ? $r['price'] * (1 + $val / 100) : $r['price'] + $val;
                $new = max(1, round($new, 2));
                $up->execute([$new, $r['id']]);
                $out[(int)$r['id']] = $new;
            }
            echo json_encode(['ok' => true, 'prices' => $out]);
        } elseif ($act === 'add_package') {
            $sid = (int)($_POST['service_id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $price = (float)($_POST['price'] ?? 0);
            $group = trim($_POST['group_label'] ?? '') ?: null;
            if (!$sid || $name === '' || $price <= 0) throw new Exception('Package name and price are required.');
            $st = db()->prepare("SELECT * FROM services WHERE id = ?");
            $st->execute([$sid]);
            $svc = $st->fetch();
            if (!$svc) throw new Exception('Game not found.');
            $st = db()->prepare("SELECT COALESCE(MAX(sort_order),0)+1 FROM products WHERE service_id = ?");
            $st->execute([$sid]);
            $sort = (int)$st->fetchColumn();
            $st = db()->prepare("INSERT INTO products
                (service_id, name, group_label, price, image, sort_order, status,
                 requires_user_id, requires_server_id, requires_char_name,
                 user_id_label, user_id_placeholder, server_id_label, server_id_placeholder, char_name_label, char_name_placeholder)
                VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, ?, 'Player ID / UID', 'Enter Player ID / UID', 'Server / Zone ID', 'Select or enter Server / Zone ID', 'Character Name', 'Enter Character Name')");
            $st->execute([$sid, $name, $group, $price, $svc['image'] ?: null, $sort,
                (int)($svc['requires_user_id'] ?? 1), (int)($svc['requires_server_id'] ?? 0), (int)($svc['requires_char_name'] ?? 0)]);
            echo json_encode(['ok' => true, 'package' => [
                'id' => (int)db()->lastInsertId(), 'name' => $name, 'price' => $price,
                'group_label' => $group ?: '', 'status' => 1,
            ]]);
        } elseif ($act === 'add_packages_bulk') {
            // One line per package:  name , price [, tab]   (separator: comma, | or tab)
            $sid = (int)($_POST['service_id'] ?? 0);
            if (!$sid) throw new Exception('Select a game first.');
            $st = db()->prepare("SELECT * FROM services WHERE id = ?");
            $st->execute([$sid]);
            $svc = $st->fetch();
            if (!$svc) throw new Exception('Game not found.');
            $st = db()->prepare("SELECT COALESCE(MAX(sort_order),0) FROM products WHERE service_id = ?");
            $st->execute([$sid]);
            $sort = (int)$st->fetchColumn();
            $ins = db()->prepare("INSERT INTO products
                (service_id, name, group_label, price, image, sort_order, status,
                 requires_user_id, requires_server_id, requires_char_name,
                 user_id_label, user_id_placeholder, server_id_label, server_id_placeholder, char_name_label, char_name_placeholder)
                VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, ?, 'Player ID / UID', 'Enter Player ID / UID', 'Server / Zone ID', 'Select or enter Server / Zone ID', 'Character Name', 'Enter Character Name')");
            $added = []; $skipped = 0;
            foreach (preg_split('/\r\n|\r|\n/', (string)($_POST['lines'] ?? '')) as $line) {
                $line = trim($line);
                if ($line === '') continue;
                $parts = preg_split('/\s*[|\t,]\s*/', $line);
                $pname = trim($parts[0] ?? '');
                $pprice = (float)str_replace([' ', '৳'], '', (string)($parts[1] ?? 0));
                $pgroup = trim($parts[2] ?? '') ?: null;
                if ($pname === '' || $pprice <= 0) { $skipped++; continue; }
                $sort++;
                $ins->execute([$sid, $pname, $pgroup, $pprice, $svc['image'] ?: null, $sort,
                    (int)($svc['requires_user_id'] ?? 1), (int)($svc['requires_server_id'] ?? 0), (int)($svc['requires_char_name'] ?? 0)]);
                $added[] = ['id' => (int)db()->lastInsertId(), 'name' => $pname, 'price' => $pprice, 'group_label' => $pgroup ?: '', 'status' => 1];
            }
            if (!$added) throw new Exception('No valid lines. Format: Package name, price  (one per line).');
            echo json_encode(['ok' => true, 'packages' => $added, 'skipped' => $skipped]);
        } elseif ($act === 'add_games_bulk') {
            $cid = (int)($_POST['category_id'] ?? 0);
            if (!$cid) throw new Exception('Select a category.');
            $ins = db()->prepare("INSERT INTO services (category_id, name, description, image, sort_order, status, requires_user_id, requires_server_id, requires_char_name) VALUES (?, ?, '', '', 0, 1, 1, 0, 0)");
            $added = [];
            foreach (preg_split('/\r\n|\r|\n/', (string)($_POST['lines'] ?? '')) as $line) {
                $gname = trim($line);
                if ($gname === '') continue;
                $ins->execute([$cid, $gname]);
                $added[] = ['id' => (int)db()->lastInsertId(), 'name' => $gname, 'status' => 1, 'count' => 0];
            }
            if (!$added) throw new Exception('Type at least one game name (one per line).');
            echo json_encode(['ok' => true, 'games' => $added]);
        } elseif ($act === 'toggle_package') {
            $id = (int)($_POST['id'] ?? 0);
            db()->prepare("UPDATE products SET status = IF(status=1,0,1) WHERE id = ?")->execute([$id]);
            $st = db()->prepare("SELECT status FROM products WHERE id = ?");
            $st->execute([$id]);
            echo json_encode(['ok' => true, 'status' => (int)$st->fetchColumn()]);
        } elseif ($act === 'delete_package') {
            $id = (int)($_POST['id'] ?? 0);
            $st = db()->prepare("SELECT image FROM products WHERE id = ?");
            $st->execute([$id]);
            $img = $st->fetchColumn();
            db()->prepare("DELETE FROM products WHERE id = ?")->execute([$id]);
            delete_uploaded_image($img ?: null);
            echo json_encode(['ok' => true]);
        } elseif ($act === 'add_game') {
            $name = trim($_POST['name'] ?? '');
            $cid = (int)($_POST['category_id'] ?? 0);
            if ($name === '' || !$cid) throw new Exception('Game name and category are required.');
            // Do not download a pasted remote logo inside the Add Game request.
            // Store the validated URL immediately; img_src() serves it through the
            // same-origin cached proxy so the first page load can warm the cache.
            $img = upload_image('image', 'services');
            if ($img === false) throw new Exception('Logo upload failed. Use a JPG/PNG/WEBP/GIF file under 5MB.');
            if ($img === null) {
                $remote = trim((string)($_POST['image_url'] ?? ''));
                if ($remote !== '' && (!filter_var($remote, FILTER_VALIDATE_URL) || !preg_match('#^https://#i', $remote))) {
                    throw new Exception('Logo link must be a valid HTTPS URL.');
                }
                $img = $remote;
            }
            $st = db()->prepare("INSERT INTO services (category_id, name, description, image, sort_order, status, requires_user_id, requires_server_id, requires_char_name) VALUES (?, ?, '', ?, 0, 1, 1, 0, 0)");
            $st->execute([$cid, $name, $img ?: '']);
            echo json_encode(['ok' => true, 'game' => ['id' => (int)db()->lastInsertId(), 'name' => $name, 'count' => 0]]);
        } else {
            throw new Exception('Unknown action.');
        }
    } catch (Throwable $ex) {
        echo json_encode(['ok' => false, 'error' => $ex->getMessage()]);
    }
    exit;
}

// ==================== Page data ====================
$categories = db()->query("SELECT id, name FROM categories ORDER BY name")->fetchAll();
$games = db()->query("SELECT s.id, s.name, s.status, (SELECT COUNT(*) FROM products p WHERE p.service_id = s.id) AS cnt FROM services s ORDER BY s.name")->fetchAll();
$pk = db()->query("SELECT id, service_id, name, price, group_label, status FROM products ORDER BY service_id, sort_order ASC, price ASC")->fetchAll();
$by_game = [];
foreach ($pk as $p) {
    $by_game[(int)$p['service_id']][] = [
        'id' => (int)$p['id'], 'name' => $p['name'], 'price' => (float)$p['price'],
        'group_label' => $p['group_label'] ?? '', 'status' => (int)$p['status'],
    ];
}
$games_js = array_map(fn($g) => ['id' => (int)$g['id'], 'name' => $g['name'], 'status' => (int)$g['status'], 'count' => (int)$g['cnt']], $games);
$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;

$page_title = 'Quick Price Editor';
$page_icon = 'fa-bolt';
require 'includes/admin_header.php';
?>

<div class="card p-4 mb-4">
    <p class="text-sm text-slate-600"><i class="fas fa-bolt text-gold-600 mr-1"></i>
        গেম সার্চ করে সিলেক্ট করো → দাম বদলাও → <b>Enter</b> বা অন্য ঘরে ক্লিক করলেই সেভ হয়ে যাবে। পেজ রিলোড হয় না, তাই স্ক্রল উপরে চলে যায় না।</p>
</div>

<!-- Game search / pick / add -->
<div class="card p-4 mb-4">
    <div class="flex items-center gap-2 mb-3">
        <i class="fas fa-magnifying-glass text-gold-600"></i>
        <input type="search" id="pm-search" placeholder="গেম সার্চ করো... (যেমন: free fire)" autocomplete="off"
               class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <button type="button" id="pm-search-btn" class="btn-glow text-[#ffffff] px-4 py-2.5 rounded-xl text-sm font-semibold flex-shrink-0"><i class="fas fa-magnifying-glass mr-1"></i>Search</button>
        <button type="button" id="pm-search-clear" class="bg-slate-100 text-slate-600 px-3 py-2.5 rounded-xl text-sm font-semibold flex-shrink-0" title="Clear"><i class="fas fa-xmark"></i></button>
    </div>
    <div id="pm-games" class="flex flex-wrap gap-2 max-h-48 overflow-y-auto"></div>

    <!-- Shown when the search finds nothing (or on demand): add it as a new game -->
    <div id="pm-addgame" class="hidden mt-3 p-3 rounded-xl bg-amber-50 border border-amber-100">
        <p class="text-xs font-bold text-amber-700 mb-2"><i class="fas fa-circle-plus mr-1"></i>নতুন গেম যোগ করো</p>
        <div class="flex flex-wrap gap-2">
            <input type="text" id="pm-newgame-name" placeholder="Game name" class="flex-1 min-w-[140px] border border-slate-200 rounded-lg px-3 py-2 text-sm">
            <select id="pm-newgame-cat" class="border border-slate-200 rounded-lg px-3 py-2 text-sm">
                <?php foreach ($categories as $c): ?>
                <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="button" id="pm-newgame-btn" class="btn-glow text-[#ffffff] px-4 py-2 rounded-lg text-sm font-semibold">Add Game</button>
        </div>
        <div class="grid sm:grid-cols-2 gap-2 mt-2">
            <input type="file" id="pm-newgame-file" accept="image/png,image/jpeg,image/webp,image/gif" class="w-full text-xs border border-dashed border-slate-300 rounded-lg px-2 py-2">
            <input type="url" id="pm-newgame-url" placeholder="or logo link (https://...jpg)" class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm">
        </div>
        <p class="text-[11px] text-slate-400 mt-1">Game logo (optional) — file or link.</p>
        <p class="text-[11px] text-amber-700 mt-3 mb-1 font-bold">একসাথে অনেক গেম (প্রতি লাইনে একটা নাম):</p>
        <textarea id="pm-bulkgames" rows="4" placeholder="Free Fire&#10;PUBG Mobile&#10;Mobile Legends" class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm"></textarea>
        <button type="button" id="pm-bulkgames-btn" class="btn-glow text-[#ffffff] px-4 py-2 rounded-lg text-sm font-semibold mt-2">Add All Games</button>
        <?php if (empty($categories)): ?><p class="text-xs text-rose-600 mt-2">আগে <a href="categories.php" class="underline font-bold">একটা Category</a> বানাও।</p><?php endif; ?>
    </div>
    <button type="button" id="pm-showadd" class="mt-3 text-xs font-bold text-amber-700 underline">+ নতুন গেম যোগ করো</button>
</div>

<!-- Packages of the selected game -->
<div id="pm-panel" class="card p-4 hidden">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
        <h3 id="pm-title" class="font-display font-bold text-slate-800"></h3>
        <div class="flex items-center gap-2 flex-wrap">
            <input type="number" id="pm-adj-val" step="0.01" placeholder="±" class="w-20 border border-slate-200 rounded-lg px-2 py-1.5 text-sm text-right">
            <select id="pm-adj-mode" class="border border-slate-200 rounded-lg px-2 py-1.5 text-xs">
                <option value="percent">%</option>
                <option value="fixed">৳</option>
            </select>
            <button type="button" id="pm-adj-btn" class="text-xs px-3 py-1.5 rounded-lg font-bold" style="background:#fffbeb;color:#b45309;">সব দামে যোগ/বিয়োগ</button>
        </div>
    </div>
    <p class="text-[11px] text-slate-400 mb-3">Adjust: 10 লিখে % সিলেক্ট করলে সব দাম ১০% বাড়বে। -20 লিখে ৳ সিলেক্ট করলে সব দাম ২০ টাকা কমবে।</p>

    <div id="pm-rows" class="space-y-2"></div>

    <div class="mt-4 pt-4 border-t border-slate-100">
        <p class="text-xs font-bold text-slate-500 mb-2 uppercase tracking-wide">নতুন প্যাকেজ যোগ করো</p>
        <div class="flex flex-wrap gap-2">
            <input type="text" id="pm-new-name" placeholder="Package name (e.g. 100 Diamonds)" class="flex-1 min-w-[160px] border border-slate-200 rounded-lg px-3 py-2 text-sm">
            <input type="text" id="pm-new-group" placeholder="Tab (optional)" class="w-32 border border-slate-200 rounded-lg px-3 py-2 text-sm">
            <input type="number" id="pm-new-price" step="0.01" min="1" placeholder="Price ৳" class="w-28 border border-slate-200 rounded-lg px-3 py-2 text-sm text-right">
            <button type="button" id="pm-new-btn" class="btn-glow text-[#ffffff] px-4 py-2 rounded-lg text-sm font-semibold">Add</button>
        </div>
        <p class="text-xs font-bold text-slate-500 mt-4 mb-1 uppercase tracking-wide">একসাথে অনেক প্যাকেজ যোগ করো</p>
        <textarea id="pm-bulk-lines" rows="5" placeholder="100 Diamonds, 85&#10;310 Diamonds, 250, Diamond&#10;Weekly Membership, 165, Membership" class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm"></textarea>
        <p class="text-[11px] text-slate-400 mt-1">প্রতি লাইনে: <b>নাম, দাম, ট্যাব (optional)</b></p>
        <button type="button" id="pm-bulk-btn" class="btn-glow text-[#ffffff] px-4 py-2 rounded-lg text-sm font-semibold mt-2">Add All Packages</button>
    </div>
</div>

<script>
(function() {
    var CSRF = <?= json_encode(csrf_token()) ?>;
    var games = <?= json_encode($games_js, $flags) ?>;
    var pkgs = <?= json_encode((object)$by_game, $flags) ?>;
    var current = 0;

    var $ = function(id) { return document.getElementById(id); };
    function toast(msg, ok) {
        if (window.Swal) Swal.fire({ toast: true, position: 'top', icon: ok ? 'success' : 'error', title: msg, showConfirmButton: false, timer: 1600 });
    }
    function api(data) {
        var fd = new FormData();
        fd.append('ajax', '1'); fd.append('csrf_token', CSRF);
        Object.keys(data).forEach(function(k) { fd.append(k, data[k]); });
        return fetch(location.pathname, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r) { return r.json(); })
            .catch(function() { return { ok: false, error: 'Network problem. Try again.' }; });
    }

    // ---- game chips + search ----
    function renderGames() {
        var q = $('pm-search').value.trim().toLowerCase();
        var box = $('pm-games'); box.innerHTML = '';
        var shown = 0;
        games.forEach(function(g) {
            if (q && g.name.toLowerCase().indexOf(q) === -1) return;
            shown++;
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'px-3 py-1.5 rounded-full text-xs font-bold border ' + (g.id === current ? 'btn-glow text-[#ffffff]' : 'bg-white border-slate-200 text-slate-700');
            b.textContent = g.name + ' (' + g.count + ')';
            b.onclick = function() { selectGame(g.id); };
            box.appendChild(b);
        });
        if (!shown) {
            box.innerHTML = '<p class="text-xs text-slate-400">কোনো গেম পাওয়া যায়নি।</p>';
            $('pm-addgame').classList.remove('hidden');
            $('pm-newgame-name').value = $('pm-search').value.trim();
        }
    }
    $('pm-search').addEventListener('input', renderGames);
    $('pm-search-btn').onclick = renderGames;
    $('pm-search').addEventListener('keydown', function(e) { if (e.key === 'Enter') { e.preventDefault(); renderGames(); } });
    $('pm-search-clear').onclick = function() { $('pm-search').value = ''; renderGames(); $('pm-search').focus(); };
    $('pm-bulkgames-btn').onclick = function() {
        api({ act: 'add_games_bulk', category_id: $('pm-newgame-cat').value, lines: $('pm-bulkgames').value }).then(function(r) {
            if (!r.ok) return toast(r.error, false);
            r.games.forEach(function(g) { games.push(g); pkgs[g.id] = []; });
            games.sort(function(a, b) { return a.name.localeCompare(b.name); });
            $('pm-bulkgames').value = ''; $('pm-search').value = ''; $('pm-addgame').classList.add('hidden');
            toast(r.games.length + ' games added', true); selectGame(r.games[0].id);
        });
    };
    $('pm-bulk-btn').onclick = function() {
        api({ act: 'add_packages_bulk', service_id: current, lines: $('pm-bulk-lines').value }).then(function(r) {
            if (!r.ok) return toast(r.error, false);
            pkgs[current] = (pkgs[current] || []).concat(r.packages);
            $('pm-bulk-lines').value = '';
            renderRows(); renderGames();
            toast(r.packages.length + ' packages added' + (r.skipped ? ' (' + r.skipped + ' skipped)' : ''), true);
        });
    };
    $('pm-showadd').onclick = function() { $('pm-addgame').classList.toggle('hidden'); $('pm-newgame-name').focus(); };
    $('pm-newgame-btn').onclick = function() {
        var name = $('pm-newgame-name').value.trim();
        var payload = { act: 'add_game', name: name, category_id: $('pm-newgame-cat').value, image_url: $('pm-newgame-url').value.trim() };
        var f = $('pm-newgame-file').files && $('pm-newgame-file').files[0];
        if (f) payload.image = f;
        api(payload).then(function(r) {
            if (!r.ok) return toast(r.error, false);
            games.push(r.game); games.sort(function(a, b) { return a.name.localeCompare(b.name); });
            pkgs[r.game.id] = [];
            $('pm-search').value = ''; $('pm-addgame').classList.add('hidden');
            $('pm-newgame-file').value = ''; $('pm-newgame-url').value = '';
            toast('Game added', true); selectGame(r.game.id);
        });
    };

    function selectGame(id) {
        current = id;
        try { localStorage.setItem('sft_pm_game', String(id)); } catch (e) {}
        renderGames(); renderRows();
    }

    // ---- package rows ----
    function renderRows() {
        var g = games.filter(function(x) { return x.id === current; })[0];
        if (!g) { $('pm-panel').classList.add('hidden'); return; }
        $('pm-panel').classList.remove('hidden');
        $('pm-title').textContent = g.name + ' — packages';
        var list = pkgs[current] || [], box = $('pm-rows');
        box.innerHTML = '';
        if (!list.length) box.innerHTML = '<p class="text-sm text-slate-400 py-4 text-center">এই গেমে এখনো কোনো প্যাকেজ নেই। নিচে যোগ করো।</p>';
        list.forEach(function(p) { box.appendChild(buildRow(p)); });
        g.count = list.length;
    }

    function buildRow(p) {
        var row = document.createElement('div');
        row.className = 'flex items-center gap-2 flex-wrap p-2 rounded-xl border border-slate-100' + (p.status ? '' : ' opacity-60');
        var name = document.createElement('input');
        name.type = 'text'; name.value = p.name;
        name.className = 'flex-1 min-w-[140px] border border-slate-200 rounded-lg px-2.5 py-2 text-sm';
        var price = document.createElement('input');
        price.type = 'number'; price.step = '0.01'; price.min = '1'; price.value = p.price; price.inputMode = 'decimal';
        price.className = 'w-24 border border-slate-200 rounded-lg px-2.5 py-2 text-sm text-right font-bold';
        var mark = document.createElement('span');
        mark.className = 'w-5 text-center text-sm';
        var tog = document.createElement('button');
        tog.type = 'button'; tog.className = 'text-xs bg-amber-50 text-amber-600 px-2.5 py-1.5 rounded-lg font-semibold';
        tog.textContent = p.status ? 'Off' : 'On';
        var del = document.createElement('button');
        del.type = 'button'; del.className = 'text-xs bg-rose-50 text-rose-600 px-2.5 py-1.5 rounded-lg font-semibold';
        del.textContent = 'Del';

        var lastSaved = p.price + '|' + p.name;
        function save() {
            var v = parseFloat(price.value);
            if (!(v > 0)) { mark.textContent = '⚠️'; return; }
            if (v + '|' + name.value.trim() === lastSaved) return;
            mark.innerHTML = '<i class="fas fa-circle-notch fa-spin text-slate-400"></i>';
            api({ act: 'save_price', id: p.id, price: v, name: name.value.trim() }).then(function(r) {
                if (!r.ok) { mark.textContent = '❌'; return toast(r.error, false); }
                p.price = r.price; p.name = name.value.trim();
                lastSaved = p.price + '|' + p.name;
                mark.innerHTML = '<i class="fas fa-circle-check text-emerald-500"></i>';
                setTimeout(function() { mark.innerHTML = ''; }, 1500);
            });
        }
        [price, name].forEach(function(el) {
            el.addEventListener('blur', save);
            el.addEventListener('keydown', function(e) { if (e.key === 'Enter') { e.preventDefault(); el.blur(); } });
        });
        tog.onclick = function() {
            api({ act: 'toggle_package', id: p.id }).then(function(r) {
                if (!r.ok) return toast(r.error, false);
                p.status = r.status; tog.textContent = p.status ? 'Off' : 'On';
                row.classList.toggle('opacity-60', !p.status);
            });
        };
        del.onclick = function() {
            Swal.fire({ title: 'Delete this package?', icon: 'warning', showCancelButton: true, confirmButtonColor: '#ef4444', confirmButtonText: 'Delete' }).then(function(res) {
                if (!res.isConfirmed) return;
                api({ act: 'delete_package', id: p.id }).then(function(r) {
                    if (!r.ok) return toast(r.error, false);
                    pkgs[current] = pkgs[current].filter(function(x) { return x.id !== p.id; });
                    row.remove(); renderGames();
                });
            });
        };
        row.appendChild(name); row.appendChild(document.createTextNode('৳')); row.appendChild(price);
        row.appendChild(mark); row.appendChild(tog); row.appendChild(del);
        if (p.group_label) {
            var tag = document.createElement('span');
            tag.className = 'text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-50 text-amber-700';
            tag.textContent = p.group_label; row.appendChild(tag);
        }
        return row;
    }

    $('pm-new-btn').onclick = function() {
        api({ act: 'add_package', service_id: current, name: $('pm-new-name').value, price: $('pm-new-price').value, group_label: $('pm-new-group').value }).then(function(r) {
            if (!r.ok) return toast(r.error, false);
            (pkgs[current] = pkgs[current] || []).push(r.package);
            $('pm-new-name').value = ''; $('pm-new-price').value = '';
            renderRows(); renderGames(); toast('Package added', true);
            $('pm-new-name').focus();
        });
    };
    $('pm-new-price').addEventListener('keydown', function(e) { if (e.key === 'Enter') { e.preventDefault(); $('pm-new-btn').click(); } });

    $('pm-adj-btn').onclick = function() {
        var val = parseFloat($('pm-adj-val').value);
        if (!val) return toast('একটা মান লেখো (যেমন 10 বা -20)', false);
        Swal.fire({ title: 'সব প্যাকেজের দাম বদলাবে?', text: (val > 0 ? '+' : '') + val + ($('pm-adj-mode').value === 'percent' ? '%' : ' ৳'), icon: 'question', showCancelButton: true, confirmButtonText: 'হ্যাঁ, বদলাও' }).then(function(res) {
            if (!res.isConfirmed) return;
            api({ act: 'adjust_all', service_id: current, mode: $('pm-adj-mode').value, value: val }).then(function(r) {
                if (!r.ok) return toast(r.error, false);
                (pkgs[current] || []).forEach(function(p) { if (r.prices[p.id] != null) p.price = r.prices[p.id]; });
                $('pm-adj-val').value = ''; renderRows(); toast('সব দাম আপডেট হয়েছে', true);
            });
        });
    };

    renderGames();
    var saved = 0;
    try { saved = parseInt(localStorage.getItem('sft_pm_game') || '0', 10) || 0; } catch (e) {}
    if (saved && games.some(function(g) { return g.id === saved; })) selectGame(saved);
})();
</script>

<?php require 'includes/admin_footer.php'; ?>
