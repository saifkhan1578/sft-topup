<?php
require '../config.php';
require_admin();

$balance = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['form_action'] ?? '');

    if ($action === 'sync_live_catalog') {
        try {
            $r = freeunipin_sync_live_catalog();
            flash_set('success', 'Live sync complete: ' . $r['games'] . ' game page(s), ' . $r['packages_added'] . ' new package(s), ' . $r['packages_updated'] . ' updated; stock and logos refreshed.' . ($r['unknown'] ? ' ' . $r['unknown'] . ' package(s) need a provider tag_line before selling.' : ''));
        } catch (Throwable $e) { flash_set('error', 'Live sync failed: ' . $e->getMessage()); }
        redirect('freeunipin.php');
    }

    if ($action === 'import_catalog') {
        try {
            [$svc, $prod, $off] = freeunipin_import_catalog();
            $msg = "Imported $svc game(s) and $prod package(s).";
            if ($off > 0) $msg .= " $off package(s) were added DISABLED because their tag_line also exists in another group (duplicate tag_line, or hidden at Free Unipin - see the warnings below).";
            if ($svc === 0 && $prod === 0) $msg = 'Nothing new to import - everything from the list already exists.';
            flash_set('success', $msg);
        } catch (Throwable $e) {
            flash_set('error', 'Import failed: ' . $e->getMessage());
        }
        redirect('freeunipin.php');
    }

    if ($action === 'fix_logos') {
        try {
            $n = freeunipin_fix_logos();
            flash_set('success', $n > 0 ? "Logo added to $n game(s)." : 'Every Free Unipin game already has a logo.');
        } catch (Throwable $e) {
            flash_set('error', 'Logo fix failed: ' . $e->getMessage());
        }
        redirect('freeunipin.php');
    }

    if ($action === 'enable_game') {
        try {
            $sid = (int)($_POST['service_id'] ?? 0);
            $chk = db()->prepare("SELECT name FROM services WHERE id=? AND provider_name='freeunipin'");
            $chk->execute([$sid]);
            $gname = $chk->fetchColumn();
            if (!$gname) throw new RuntimeException('Choose a Free Unipin game.');
            db()->prepare('UPDATE services SET status=1 WHERE id=?')->execute([$sid]);
            $up = db()->prepare("UPDATE products SET status=1 WHERE service_id=? AND provider_name='freeunipin' AND COALESCE(group_label,'') <> 'Hidden - verify price'");
            $up->execute([$sid]);
            flash_set('success', $gname . ' is now visible in the shop with ' . $up->rowCount() . ' package(s) switched on. Packages marked "Hidden - verify price" stay off.');
        } catch (Throwable $e) {
            flash_set('error', 'Enable failed: ' . $e->getMessage());
        }
        redirect('freeunipin.php');
    }

    if ($action === 'bulk_add') {
        try {
            $r = freeunipin_bulk_add((int)($_POST['service_id'] ?? 0), (string)($_POST['new_game'] ?? ''), (string)($_POST['kind'] ?? 'topup'), (string)($_POST['lines'] ?? ''), !empty($_POST['enable']));
            $msg = 'Added ' . $r['added'] . ' package(s)' . ($r['games'] ? ' in ' . $r['games'] . ' new game' : '') . '; ' . $r['skipped'] . ' already existed.';
            if ($r['disabled']) $msg .= ' ' . $r['disabled'] . ' added disabled (duplicate tag_line or you left "enable" unticked).';
            if ($r['bad']) $msg .= ' Could not read ' . count($r['bad']) . ' line(s): ' . implode(' / ', array_map(fn($x) => mb_substr($x, 0, 40), array_slice($r['bad'], 0, 3)));
            flash_set($r['bad'] ? 'error' : 'success', $msg);
        } catch (Throwable $e) {
            flash_set('error', 'Bulk add failed: ' . $e->getMessage());
        }
        redirect('freeunipin.php');
    }

    if ($action === 'save_credentials') {
        try {
            $key = trim((string)($_POST['api_key'] ?? ''));
            $uid = trim((string)($_POST['user_id'] ?? ''));
            $stmt = db()->prepare("INSERT INTO settings (setting_key, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)");
            if ($key !== '') {
                if (strpos($key, 'rsk_') !== 0) throw new RuntimeException('API key must start with rsk_ — copy the full key from freeunipin.com.');
                $stmt->execute(['freeunipin_api_key', $key]);
            }
            $stmt->execute(['freeunipin_user_id', $uid]);
            flash_set('success', 'Free Unipin API key saved. Now press "Check Free Unipin wallet" to test it.');
        } catch (Throwable $e) { flash_set('error', 'Save failed: ' . $e->getMessage()); }
        redirect('freeunipin.php');
    }

    if ($action === 'balance') {
        $balance = freeunipin_balance();
    }

    if ($action === 'add_product') {
        $service_id = (int)($_POST['service_id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $tag = trim((string)($_POST['tag_line'] ?? ''));
        $usd = (float)($_POST['cost_usd'] ?? 0);
        $__r = provider_pricing_rule('freeunipin');
        $markup = max(0, (float)(($_POST['markup'] ?? '') !== '' ? $_POST['markup'] : $__r['value']));
        $chk = db()->prepare("SELECT * FROM services WHERE id=? AND provider_name='freeunipin'");
        $chk->execute([$service_id]);
        $svc = $chk->fetch();
        if (!$svc || $name === '' || $tag === '' || $usd <= 0) {
            flash_set('error', 'Choose a Free Unipin game and fill in name, tag_line and a cost above 0.');
        } else {
            $dupe = db()->prepare('SELECT COUNT(*) FROM products WHERE provider_pack=? AND service_id<>?');
            $dupe->execute([$tag, $service_id]);
            $rate = $__r['rate'];
            $gw = $__r['gateway'];
            $other = $__r['other'];
            $total = pricing_total_cost($usd, $rate, $gw, $other);
            $price = pricing_selling_price($total, 'markup_percent', $markup);
            $needs_user = (int)$svc['requires_user_id'];
            try {
                db()->prepare("INSERT INTO products (service_id, name, group_label, price, sort_order, status, provider_name, provider_product_id, provider_pack, provider_price, provider_currency, cost_usd, dollar_rate, gateway_fee, other_cost, pricing_mode, markup_value, price_locked, provider_stock_status, requires_user_id, requires_server_id, requires_char_name, provider_updated_at) VALUES (?, ?, ?, ?, 999, 1, 'freeunipin', ?, ?, ?, 'USD', ?, ?, ?, ?, 'markup_percent', ?, 0, 'available', ?, 0, 0, NOW())")
                    ->execute([$service_id, $name, $needs_user ? 'Top Up' : 'Vouchers', $price, $tag, $tag, $usd, $usd, $rate, $gw, $other, $markup, $needs_user]);
                $note = ((int)$dupe->fetchColumn() > 0) ? ' WARNING: this tag_line is also used by another group - confirm with Free Unipin that it is unique.' : '';
                flash_set($note ? 'error' : 'success', 'Package added at ' . number_format($price, 2) . ' BDT.' . $note);
            } catch (Throwable $e) {
                flash_set('error', 'Could not add package: ' . $e->getMessage());
            }
        }
        redirect('freeunipin.php');
    }
}

$services = db()->query("SELECT s.id, s.name, s.status, s.requires_user_id, (SELECT COUNT(*) FROM products p WHERE p.service_id=s.id) AS total, (SELECT COUNT(*) FROM products p WHERE p.service_id=s.id AND p.status=1) AS active FROM services s WHERE s.provider_name='freeunipin' ORDER BY s.sort_order, s.id")->fetchAll();
$disabled_dupes = db()->query("SELECT p.id, p.name, p.provider_pack, s.name AS service_name FROM products p JOIN services s ON s.id=p.service_id WHERE p.provider_name='freeunipin' AND p.status=0 AND p.provider_pack IN (SELECT provider_pack FROM products GROUP BY provider_pack HAVING COUNT(DISTINCT service_id) > 1) ORDER BY p.provider_pack, s.name")->fetchAll();
$processing = (int)db()->query("SELECT COUNT(*) FROM orders WHERE provider_name='freeunipin' AND fulfillment_status='processing'")->fetchColumn();

require 'includes/admin_header.php';
?>
<div class="card p-5 mb-5">
    <div class="flex items-start justify-between gap-4 flex-wrap">
        <div>
            <h3 class="font-display font-bold text-slate-800">Free Unipin (2nd provider)</h3>
            <p class="text-xs text-slate-500 mt-1">Its games and packages are kept separate from provider. Orders for these games are sent to Free Unipin and paid from your Free Unipin wallet.</p>
        </div>
        <span class="text-xs font-bold px-3 py-1.5 rounded-full <?= freeunipin_configured() ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' ?>"><?= freeunipin_configured() ? 'API key set' : 'API key missing' ?></span>
    </div>
    <?php $fu_key = freeunipin_api_key(); $fu_masked = $fu_key !== '' ? substr($fu_key, 0, 7) . '••••••••' . substr($fu_key, -4) : ''; ?>
    <form method="POST" class="mt-4 grid gap-2">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="form_action" value="save_credentials">
        <label class="text-xs font-bold text-slate-600">Free Unipin API key <?= $fu_masked ? '(saved: ' . e($fu_masked) . ' — paste a new one only to replace)' : '' ?></label>
        <input name="api_key" type="password" autocomplete="off" placeholder="Paste API key here (starts with rsk_)" class="border border-slate-200 rounded-xl px-3 py-3 text-sm w-full">
        <label class="text-xs font-bold text-slate-600">Free Unipin User ID</label>
        <input name="user_id" value="<?= e(freeunipin_user_id()) ?>" placeholder="User ID from freeunipin.com account" class="border border-slate-200 rounded-xl px-3 py-3 text-sm w-full">
        <button class="btn-glow text-[#ffffff] px-5 py-3 rounded-xl text-sm font-bold" type="submit"><i class="fas fa-key mr-1"></i> Save API key</button>
    </form>
    <?php if (freeunipin_configured()): ?>
    <form method="POST" class="mt-4 flex flex-wrap items-center gap-3">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="form_action" value="balance">
        <button class="border border-slate-300 text-slate-700 px-4 py-2 rounded-xl text-sm font-bold" type="submit"><i class="fas fa-wallet mr-1"></i> Check Free Unipin wallet</button>
        <?php if ($balance !== null): ?>
            <?php if ((int)($balance['http_code'] ?? 0) === 200 && isset($balance['wallet'])): ?>
                <span class="text-sm font-bold text-emerald-700">Wallet: $<?= e((string)$balance['wallet']) ?><?= !empty($balance['due_limit']) ? ' (credit limit $' . e((string)$balance['due_limit']) . ', owed $' . e((string)($balance['due_balance'] ?? 0)) . ')' : '' ?></span>
            <?php else: ?>
                <span class="text-sm font-bold text-rose-700">Could not read balance: <?= e((string)($balance['message'] ?? 'unknown error')) ?></span>
            <?php endif; ?>
        <?php endif; ?>
    </form>
    <?php endif; ?>
    <p class="text-[11px] text-slate-400 mt-3 break-all">Automatic delivery callback (sent with every order, nothing to configure): <?= e(freeunipin_configured() ? freeunipin_webhook_url() : '-') ?></p>
    <?php if ($processing > 0): ?><p class="text-xs font-semibold text-amber-700 mt-2"><?= $processing ?> Free Unipin order(s) are still processing. Use "Recheck" on the Orders page if one looks stuck.</p><?php endif; ?>
</div>

<div class="card p-5 mb-5">
    <h3 class="font-display font-bold text-slate-800 mb-1">Sync live provider catalog</h3>
    <p class="text-xs text-slate-500 mb-3">Reads Free Unipin’s current public catalog in one click: every linked game page, package name, live USDT price, image/logo and exact stock count. Existing custom prices are preserved when locked.</p>
    <form method="POST" class="mb-4">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="form_action" value="sync_live_catalog">
        <button class="btn-glow text-[#ffffff] px-5 py-2.5 rounded-xl text-sm font-bold" type="submit" onclick="return confirm('Sync the live Free Unipin catalog now?')"><i class="fas fa-cloud-arrow-down mr-1"></i> Sync all live games, packages &amp; stock</button>
    </form>
    <p class="text-[11px] text-amber-700 mb-4">If the provider page does not expose a reseller <code>tag_line</code>, that package remains visible with “API mapping needed” and checkout is blocked until you add the correct tag_line.</p>
    <h3 class="font-display font-bold text-slate-800 mb-1">Import documentation fallback</h3>
    <p class="text-xs text-slate-500 mb-3">Adds every Free Unipin game and package from their API documentation (hidden ones come in disabled) under a "Free Unipin" category, priced with your default markup (Catalog Sync → Cost &amp; Pricing Defaults). Existing packages are never overwritten. Cost is Free Unipin's base catalog price in USD; your real reseller cost may be lower, so check prices before going live.</p>
    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="form_action" value="import_catalog">
        <button class="btn-glow text-[#ffffff] px-5 py-2.5 rounded-xl text-sm font-bold" type="submit" onclick="return confirm('Import the Free Unipin games and packages now?')"><i class="fas fa-cloud-arrow-down mr-1"></i> Import Free Unipin products</button>
    </form>
    <form method="POST" class="mt-2">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="form_action" value="fix_logos">
        <button class="px-5 py-2.5 rounded-xl text-sm font-bold" style="background:#eff6ff;color:#1d4ed8;" type="submit"><i class="fas fa-image mr-1"></i> Add missing logos automatically</button>
        <span class="text-[11px] text-slate-400 ml-2">Uses Free Unipin's own game pictures. A logo you upload in Games is never replaced.</span>
    </form>
    <p class="text-[11px] text-slate-400 mt-3">Packages that Free Unipin marks <b>hidden</b> in its documentation are imported <b>disabled</b> under the label \"Hidden - verify price\". Some of their listed prices look like BDT amounts, not USD, so confirm the price and that you may sell them before enabling.</p>
</div>

<?php if ($disabled_dupes): ?>
<div class="card p-5 mb-5 border border-amber-200">
    <h3 class="font-display font-bold text-amber-800 mb-1">Check these tag_lines with Free Unipin</h3>
    <p class="text-xs text-slate-600 mb-3">Free Unipin picks a package by tag_line only, across its whole store. These packages share a tag_line with another group in their list, so they were imported <b>disabled</b>: an order could be delivered as the wrong package. Ask Free Unipin for the exact unique tag_line, then enable them in Products.</p>
    <div class="text-xs text-slate-700 space-y-1 max-h-56 overflow-auto">
        <?php foreach ($disabled_dupes as $d): ?><div><b><?= e($d['provider_pack']) ?></b> - <?= e($d['service_name']) ?> / <?= e($d['name']) ?></div><?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<div class="card p-5 mb-5">
    <h3 class="font-display font-bold text-slate-800 mb-3">Free Unipin games</h3>
    <?php if (!$services): ?><div class="p-5 text-center text-sm text-slate-400 border border-dashed border-slate-200 rounded-xl">No Free Unipin games yet. Click "Import Free Unipin products" above.</div><?php endif; ?>
    <div class="space-y-2">
        <?php foreach ($services as $s): ?>
        <div class="flex items-center gap-3 p-2.5 rounded-xl border border-slate-100 bg-white">
            <div class="min-w-0 flex-1">
                <p class="text-sm font-semibold text-slate-800 truncate"><?= e($s['name']) ?></p>
                <p class="text-[11px] text-slate-400"><?= $s['requires_user_id'] ? 'Needs Player ID' : 'Voucher / code (no Player ID)' ?> &middot; <?= (int)$s['active'] ?> active of <?= (int)$s['total'] ?> packages<?= $s['status'] ? '' : ' &middot; game hidden' ?></p>
            </div>
            <a href="services.php" class="text-xs font-bold px-3 py-2 rounded-lg" style="background:#eff6ff;color:#1d4ed8;">Edit game</a>
        </div>
        <?php endforeach; ?>
    </div>
    <p class="text-[11px] text-slate-400 mt-3">Upload a logo for each game in Games, and adjust package prices or switch packages on/off in Products.</p>
</div>

<?php if ($services): ?>
<div class="card p-5 mb-5">
    <h3 class="font-display font-bold text-slate-800 mb-1">Add one package by hand</h3>
    <p class="text-xs text-slate-500 mb-3">For a package that is not in the list above. The tag_line must match Free Unipin's package tag_line exactly.</p>
    <form method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="form_action" value="add_product">
        <select name="service_id" required class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm sm:col-span-2">
            <?php foreach ($services as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?>
        </select>
        <input name="name" required maxlength="150" placeholder="Package name (shown to customers)" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <input name="tag_line" required maxlength="100" placeholder="Free Unipin tag_line" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <input name="cost_usd" required type="number" step="0.0001" min="0.0001" placeholder="Your cost in USD" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <input name="markup" type="number" step="0.01" min="0" placeholder="Markup % (default <?= e((string)get_setting('default_markup_value', '10')) ?>)" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <button class="btn-glow text-[#ffffff] px-5 py-2.5 rounded-xl text-sm font-bold sm:col-span-2" type="submit"><i class="fas fa-plus mr-1"></i> Add package</button>
    </form>
</div>
<?php endif; ?>
<div class="card p-5 mb-5">
    <h3 class="font-display font-bold text-slate-800 mb-1">Show a game in the shop</h3>
    <p class="text-xs text-slate-500 mb-3">A game that is missing from your shop is usually switched off (all its packages were imported disabled). This turns the game and all its normal packages on. Packages labelled \"Hidden - verify price\" stay off. Do one small test order first.</p>
    <form method="POST" class="flex flex-wrap gap-2">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="form_action" value="enable_game">
        <select name="service_id" required class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <option value="">- Choose game -</option>
            <?php foreach ($services as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?><?= (int)($s['status'] ?? 1) ? '' : ' (OFF)' ?></option><?php endforeach; ?>
        </select>
        <button class="btn-glow text-[#ffffff] px-5 py-2.5 rounded-xl text-sm font-bold" type="submit" onclick="return confirm('Turn this game and its packages on?');"><i class="fas fa-eye mr-1"></i> Show in shop</button>
    </form>
</div>

<div class="card p-5 mb-5">
    <h3 class="font-display font-bold text-slate-800 mb-1">Bulk add packages (paste a list)</h3>
    <p class="text-xs text-slate-500 mb-3">For packages that are on freeunipin.com but not in the built-in list. One package per line: <code>Name | tag_line | USD price</code>. The tag_line is the small badge on each package card (log in on freeunipin.com to see it). Pick an existing game, or type a new game name.</p>
    <form method="POST" class="grid gap-2 sm:grid-cols-2">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="form_action" value="bulk_add">
        <select name="service_id" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <option value="0">- New game (type its name) -</option>
            <?php foreach ($services as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?>
        </select>
        <input name="new_game" maxlength="120" placeholder="New game name (only if 'New game' is selected)" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <select name="kind" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <option value="topup">New game needs a Player ID (top-up)</option>
            <option value="voucher">New game is a voucher / code (no Player ID)</option>
        </select>
        <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="enable" value="1"> Enable packages right away (leave off to review prices first)</label>
        <textarea name="lines" required rows="8" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm font-mono sm:col-span-2" placeholder="100 Diamonds | 12345 | 0.95&#10;310 Diamonds | 12346 | 2.85"></textarea>
        <button class="btn-glow text-[#ffffff] px-5 py-2.5 rounded-xl text-sm font-bold sm:col-span-2" type="submit"><i class="fas fa-layer-group mr-1"></i> Add all packages</button>
    </form>
</div>
<?php require 'includes/admin_footer.php'; ?>
