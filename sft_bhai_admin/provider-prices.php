<?php
require '../config.php';
require_admin();

// One page for ALL prices, split by API provider. Tabs: Bay2Game | provider | Free Unipin | Manual (no provider).
$providers = ['bay2game' => 'Bay2Game', 'freeunipin' => 'Free Unipin', 'manual' => 'Manual'];
$prov = (string)($_POST['provider'] ?? $_GET['provider'] ?? 'bay2game');
if (!isset($providers[$prov])) $prov = 'bay2game';

// SQL fragment + params that select only this provider's packages.
function pp_where(string $prov): array {
    if ($prov === 'manual') return ["(p.provider_name IS NULL OR p.provider_name = '')", []];
    return ['p.provider_name = ?', [$prov]];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['form_action'] ?? '');
    try {
        if ($action === 'save_all') {
            // Only the rows you changed are sent (one JSON field), saved together.
            $rows = json_decode((string)($_POST['rows'] ?? '[]'), true);
            if (!is_array($rows) || !$rows) throw new RuntimeException('Nothing changed.');
            if (count($rows) > 5000) throw new RuntimeException('Too many rows in one save.');
            [$w, $wp] = pp_where($prov);
            $up = db()->prepare("UPDATE products p SET p.price = ?, p.status = ?, p.price_locked = ?, p.name = CASE WHEN ? <> '' THEN ? ELSE p.name END WHERE p.id = ? AND $w");
            // Free Unipin only: tag_line edit (also clears the "tag_line নেই" mark so the package can be ordered)
            $up_tag = db()->prepare("UPDATE products p SET p.provider_pack = ?, p.provider_product_id = ?, p.provider_stock_status = CASE WHEN p.provider_stock_status = 'unavailable_tag_line' THEN 'available' ELSE p.provider_stock_status END WHERE p.id = ? AND p.provider_name = 'freeunipin'");
            $pdo = db();
            $pdo->beginTransaction();
            $n = 0;
            foreach ($rows as $r) {
                $id = (int)($r['id'] ?? 0);
                $price = round((float)($r['price'] ?? 0), 2);
                if ($id <= 0 || $price <= 0) continue;
                $status = !empty($r['status']) ? 1 : 0;
                $lock = !empty($r['lock']) ? 1 : 0;
                $nm = mb_substr(trim((string)($r['name'] ?? '')), 0, 150);
                $up->execute(array_merge([$price, $status, $lock, $nm, $nm, $id], $wp));
                $n += $up->rowCount() > 0 ? 1 : 0;
                $tag = trim((string)($r['tag'] ?? ''));
                if ($prov === 'freeunipin' && $tag !== '' && isset($r['tag_changed']) && $r['tag_changed']) {
                    $up_tag->execute([mb_substr($tag, 0, 80), mb_substr($tag, 0, 80), $id]);
                }
            }
            $pdo->commit();
            flash_set('success', "Saved {$n} package(s) for " . $providers[$prov] . '.');
        } elseif ($action === 'delete_package') {
            [$w, $wp] = pp_where($prov);
            $d = db()->prepare("DELETE p FROM products p WHERE p.id = ? AND $w");
            $d->execute(array_merge([(int)($_POST['id'] ?? 0)], $wp));
            flash_set('success', $d->rowCount() ? 'Package deleted.' : 'Package not found.');
        } elseif ($action === 'save_game') {
            $sid = (int)($_POST['service_id'] ?? 0);
            $gname = mb_substr(trim((string)($_POST['game_name'] ?? '')), 0, 150);
            if ($sid <= 0 || $gname === '') throw new RuntimeException('Game name is required.');
            $on = !empty($_POST['game_on']) ? 1 : 0;
            db()->prepare("UPDATE services SET name = ?, status = ? WHERE id = ?")->execute([$gname, $on, $sid]);
            flash_set('success', 'Game updated.');
        } elseif ($action === 'save_rule' || $action === 'apply_rule') {
            if ($prov === 'manual') throw new RuntimeException('Manual packages have no provider cost rule.');
            $mode = (string)($_POST['pricing_mode'] ?? 'markup_percent');
            if (!in_array($mode, ['markup_percent', 'profit_fixed', 'fixed'], true)) $mode = 'markup_percent';
            $vals = [
                'rate'    => max(0.0001, (float)($_POST['usd_rate'] ?? 120)),
                'mode'    => $mode,
                'value'   => max(0, (float)($_POST['markup_value'] ?? 10)),
                'gateway' => max(0, (float)($_POST['gateway_fee'] ?? 0)),
                'other'   => max(0, (float)($_POST['other_cost'] ?? 0)),
            ];
            $st = db()->prepare('INSERT INTO settings (setting_key,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)');
            foreach ($vals as $k => $v) $st->execute(['pp_' . $prov . '_' . $k, (string)$v]);
            if ($action === 'save_rule') {
                flash_set('success', $providers[$prov] . ' rule saved. New synced packages will use it. Press "Save & apply" to re-price existing ones.');
            } else {
                $include_locked = !empty($_POST['include_locked']);
                $lock_sql = $include_locked ? '' : 'AND p.price_locked = 0';
                $q = db()->prepare("SELECT p.id, p.cost_usd, p.provider_price FROM products p WHERE p.provider_name = ? $lock_sql AND (p.cost_usd > 0 OR p.provider_price > 0)");
                $q->execute([$prov]);
                $up = db()->prepare('UPDATE products SET dollar_rate=?, gateway_fee=?, other_cost=?, pricing_mode=?, markup_value=?, price=?, price_locked=0 WHERE id=? AND provider_name=?');
                $n = 0;
                foreach ($q->fetchAll() as $r) {
                    $cost = (float)$r['cost_usd'];
                    if ($cost <= 0) $cost = (float)$r['provider_price'];
                    if ($cost <= 0) continue;
                    $total = pricing_total_cost($cost, $vals['rate'], $vals['gateway'], $vals['other']);
                    $sell = max(1, pricing_selling_price($total, $vals['mode'], $vals['value']));
                    $up->execute([$vals['rate'], $vals['gateway'], $vals['other'], $vals['mode'], $vals['value'], $sell, (int)$r['id'], $prov]);
                    $n++;
                }
                flash_set('success', "Re-priced {$n} " . $providers[$prov] . ' package(s)' . ($include_locked ? ' (manual prices included).' : ' (manual prices kept).'));
            }
        } else {
            throw new RuntimeException('Unknown action.');
        }
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
        error_log('provider-prices: ' . $e->getMessage());
        flash_set('error', 'Failed: ' . $e->getMessage());
    }
    redirect('provider-prices.php?provider=' . urlencode($prov));
}

// ---------- page data ----------
$counts = ['bay2game' => 0, 'freeunipin' => 0, 'manual' => 0];
foreach (db()->query("SELECT COALESCE(NULLIF(provider_name,''),'manual') k, COUNT(*) c FROM products GROUP BY k")->fetchAll() as $c) {
    if (isset($counts[$c['k']])) $counts[$c['k']] = (int)$c['c'];
}
$rule = $prov === 'manual' ? null : provider_pricing_rule($prov);
[$w, $wp] = pp_where($prov);
$st = db()->prepare("SELECT p.id, p.service_id, p.name, p.group_label, p.price, p.status, p.price_locked, p.cost_usd, p.provider_price, p.dollar_rate, p.gateway_fee, p.other_cost, p.provider_pack, p.provider_stock_status, s.name AS game, s.status AS game_status
    FROM products p JOIN services s ON s.id = p.service_id WHERE $w ORDER BY s.name, p.sort_order ASC, p.price ASC");
$st->execute($wp);
$games = [];
$tot = ['all' => 0, 'on' => 0, 'locked' => 0, 'nocost' => 0];
foreach ($st->fetchAll() as $r) {
    $cost = (float)$r['cost_usd'];
    if ($cost <= 0) $cost = (float)$r['provider_price'];
    $rate = (float)$r['dollar_rate'];
    if ($rate <= 0) $rate = $rule ? $rule['rate'] : 1;
    $gw = $r['gateway_fee'] !== null ? (float)$r['gateway_fee'] : ($rule ? $rule['gateway'] : 0);
    $ot = $r['other_cost'] !== null ? (float)$r['other_cost'] : ($rule ? $rule['other'] : 0);
    $cost_bdt = $cost > 0 ? pricing_total_cost($cost, $rate, $gw, $ot) : 0;
    $r['cost_usd_eff'] = $cost;
    $r['cost_bdt'] = $cost_bdt;
    $games[(int)$r['service_id']]['name'] = $r['game'];
    $games[(int)$r['service_id']]['on'] = (int)$r['game_status'];
    $games[(int)$r['service_id']]['rows'][] = $r;
    $tot['all']++;
    if ((int)$r['status'] === 1) $tot['on']++;
    if ((int)$r['price_locked'] === 1) $tot['locked']++;
    if ($cost <= 0) $tot['nocost']++;
}
$example_total = $rule ? pricing_total_cost(1.0, $rule['rate'], $rule['gateway'], $rule['other']) : 0;
$example_price = $rule ? pricing_selling_price($example_total, $rule['mode'], $rule['value']) : 0;

$page_title = 'Provider Prices';
$page_icon = 'fa-tags';
require 'includes/admin_header.php';
?>
<div class="flex flex-wrap gap-2 mb-4">
    <?php foreach ($providers as $key => $label): ?>
    <a href="provider-prices.php?provider=<?= e($key) ?>"
       class="px-4 py-2.5 rounded-xl text-sm font-bold border <?= $key === $prov ? 'btn-glow text-white border-transparent' : 'bg-white text-slate-600 border-slate-200' ?>">
        <?= e($label) ?> <span class="opacity-70 text-xs">(<?= (int)$counts[$key] ?>)</span>
    </a>
    <?php endforeach; ?>
</div>

<div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-4">
    <?php foreach ([['Packages', $tot['all'], 'text-slate-800'], ['Enabled', $tot['on'], 'text-emerald-600'], ['Manual price (locked)', $tot['locked'], 'text-violet-600'], ['No provider cost', $tot['nocost'], 'text-amber-600']] as $c): ?>
    <div class="card p-3"><p class="text-[11px] font-semibold text-slate-400 uppercase"><?= e($c[0]) ?></p><p class="font-display font-bold text-xl <?= $c[2] ?>"><?= (int)$c[1] ?></p></div>
    <?php endforeach; ?>
</div>

<?php if ($rule): ?>
<div class="card p-4 mb-4">
    <h3 class="font-display font-bold text-slate-800 mb-1"><?= e($providers[$prov]) ?> — profit rule</h3>
    <p class="text-xs text-slate-500 mb-3">এই নিয়ম শুধু <b><?= e($providers[$prov]) ?></b>-এর প্যাকেজে চলবে, অন্য provider-এর দামে হাত পড়বে না।</p>
    <form method="POST" class="grid sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="provider" value="<?= e($prov) ?>">
        <label class="text-xs font-semibold text-slate-500">1 USD = ৳<input name="usd_rate" type="number" min="0.0001" step="0.0001" value="<?= e((string)$rule['rate']) ?>" class="mt-1 w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm"></label>
        <label class="text-xs font-semibold text-slate-500">Method
            <select name="pricing_mode" class="mt-1 w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
                <option value="markup_percent" <?= $rule['mode'] === 'markup_percent' ? 'selected' : '' ?>>Markup %</option>
                <option value="profit_fixed" <?= $rule['mode'] === 'profit_fixed' ? 'selected' : '' ?>>Fixed profit ৳</option>
                <option value="fixed" <?= $rule['mode'] === 'fixed' ? 'selected' : '' ?>>Fixed price ৳</option>
            </select></label>
        <label class="text-xs font-semibold text-slate-500">Value<input name="markup_value" type="number" min="0" step="0.01" value="<?= e((string)$rule['value']) ?>" class="mt-1 w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm"></label>
        <label class="text-xs font-semibold text-slate-500">Gateway fee ৳<input name="gateway_fee" type="number" min="0" step="0.01" value="<?= e((string)$rule['gateway']) ?>" class="mt-1 w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm"></label>
        <label class="text-xs font-semibold text-slate-500">Other cost ৳<input name="other_cost" type="number" min="0" step="0.01" value="<?= e((string)$rule['other']) ?>" class="mt-1 w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm"></label>
        <label class="lg:col-span-2 flex items-center gap-2 text-xs font-semibold text-rose-700 rounded-xl bg-rose-50 border border-rose-100 px-3 py-2.5"><input type="checkbox" name="include_locked" value="1" class="w-4 h-4"> Manual (locked) দামও বদলাও</label>
        <div class="lg:col-span-3 flex flex-wrap gap-2">
            <button type="submit" name="form_action" value="save_rule" class="bg-slate-100 text-slate-700 px-4 py-2.5 rounded-xl text-sm font-bold"><i class="fas fa-save mr-1"></i>Save rule</button>
            <button type="submit" name="form_action" value="apply_rule" class="btn-glow text-white px-4 py-2.5 rounded-xl text-sm font-bold" onclick="return confirm('Re-price all <?= e($providers[$prov]) ?> packages with this rule?')"><i class="fas fa-calculator mr-1"></i>Save &amp; apply to all <?= e($providers[$prov]) ?></button>
        </div>
    </form>
    <p class="text-xs text-slate-400 mt-3">উদাহরণ: cost <b>$1.00</b> → মোট খরচ ৳<?= number_format($example_total, 2) ?> → বিক্রির দাম <b class="text-emerald-700">৳<?= number_format($example_price, 2) ?></b></p>
</div>
<?php endif; ?>

<form method="POST" id="pp-form">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <input type="hidden" name="provider" value="<?= e($prov) ?>">
    <input type="hidden" name="form_action" value="save_all">
    <input type="hidden" name="rows" id="pp-rows" value="[]">

    <div class="card p-3 mb-3 sticky top-0 z-20 flex flex-wrap items-center gap-2 shadow">
        <input type="search" id="pp-search" placeholder="সার্চ: গেম / প্যাকেজ / tag_line" class="flex-1 min-w-[160px] border border-slate-200 rounded-xl px-3 py-2 text-sm">
        <select id="pp-filter" class="border border-slate-200 rounded-xl px-3 py-2 text-sm">
            <option value="">সব</option><option value="off">বন্ধ</option><option value="nocost">cost নেই</option><option value="locked">Manual দাম</option><option value="changed">বদলানো</option>
        </select>
        <input type="number" id="pp-bulk" step="0.01" placeholder="%" class="w-20 border border-slate-200 rounded-xl px-2 py-2 text-sm">
        <button type="button" data-bulk="price" class="bg-slate-100 text-slate-700 px-3 py-2 rounded-xl text-xs font-bold" title="সব দৃশ্যমান দামে +/- %">দামে ±%</button>
        <button type="button" data-bulk="cost" class="bg-slate-100 text-slate-700 px-3 py-2 rounded-xl text-xs font-bold" title="cost-এর ওপর markup %">Cost + %</button>
        <button type="button" id="pp-toggle-all" class="bg-slate-100 text-slate-700 px-3 py-2 rounded-xl text-xs font-bold">Open/Close all</button>
        <button type="submit" id="pp-save" class="btn-glow text-white px-5 py-2 rounded-xl text-sm font-bold opacity-50" disabled><i class="fas fa-floppy-disk mr-1"></i>Save all (<span id="pp-count">0</span>)</button>
    </div>

    <?php if (!$games): ?>
    <div class="card p-6 text-center text-sm text-slate-500">এই provider-এর কোনো প্যাকেজ নেই।</div>
    <?php endif; ?>

    <?php $open_all = count($games) <= 6; foreach ($games as $sid => $g): ?>
    <details class="card mb-3 pp-game" <?= $open_all ? 'open' : '' ?>>
        <summary class="cursor-pointer select-none px-4 py-3 flex flex-wrap items-center gap-2 font-display font-bold text-slate-800">
            <?= e((string)$g['name']) ?> <span class="text-xs font-normal text-slate-400">(<?= count($g['rows']) ?>)</span>
            <?php if (empty($g['on'])): ?><span class="text-[10px] bg-slate-200 text-slate-600 rounded px-1.5 py-0.5 font-bold">OFF</span><?php endif; ?>
            <button type="button" class="pp-game-edit text-slate-400 text-xs" data-sid="<?= (int)$sid ?>" data-name="<?= e((string)$g['name']) ?>" data-on="<?= (int)($g['on'] ?? 1) ?>" onclick="event.stopPropagation()" title="Rename / on-off"><i class="fas fa-pen"></i></button>
            <span class="ml-auto flex items-center gap-1" onclick="event.stopPropagation()">
                <input type="number" step="0.01" placeholder="%" class="pp-game-pct w-16 border border-slate-200 rounded-lg px-2 py-1 text-xs font-normal">
                <button type="button" class="pp-game-btn bg-slate-100 text-slate-700 px-2 py-1 rounded-lg text-[11px] font-bold" data-mode="price">দামে ±%</button>
                <button type="button" class="pp-game-btn bg-slate-100 text-slate-700 px-2 py-1 rounded-lg text-[11px] font-bold" data-mode="cost">Cost + %</button>
            </span>
        </summary>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="text-[11px] uppercase text-slate-400 text-left">
                    <th class="px-3 py-2">Package / tag_line</th><th class="px-2 py-2">Cost $</th><th class="px-2 py-2">Cost ৳</th>
                    <th class="px-2 py-2">Selling ৳</th><th class="px-2 py-2">Profit</th><th class="px-2 py-2" title="টিক থাকলে sync দাম বদলাবে না">Lock</th><th class="px-2 py-2">On</th><th class="px-2 py-2"></th>
                </tr></thead>
                <tbody>
                <?php foreach ($g['rows'] as $r):
                    $nocost = $r['cost_usd_eff'] <= 0;
                    $nopack = ($r['provider_stock_status'] ?? '') === 'unavailable_tag_line';
                ?>
                <tr class="pp-row border-t border-slate-100"
                    data-id="<?= (int)$r['id'] ?>" data-cost="<?= e((string)$r['cost_bdt']) ?>"
                    data-on-name="<?= e((string)$r['name']) ?>" data-op="<?= e(number_format((float)$r['price'], 2, '.', '')) ?>" data-os="<?= (int)$r['status'] ?>" data-ol="<?= (int)$r['price_locked'] ?>"
                    data-search="<?= e(strtolower($g['name'] . ' ' . $r['name'] . ' ' . ($r['provider_pack'] ?? ''))) ?>">
                    <td class="px-3 py-2">
                        <input type="text" value="<?= e((string)$r['name']) ?>" maxlength="150" class="pp-name w-full min-w-[150px] border border-transparent hover:border-slate-200 focus:border-slate-300 rounded-lg px-2 py-1 text-sm font-semibold text-slate-700">
                        <?php if ($prov === 'freeunipin'): $tagv = (string)($r['provider_pack'] ?? ''); if (strpos($tagv, 'live:') === 0) $tagv = ''; ?>
                        <input type="text" value="<?= e($tagv) ?>" placeholder="tag_line" maxlength="80" class="pp-tag w-full border border-transparent hover:border-slate-200 focus:border-slate-300 rounded-lg px-2 py-0.5 text-[11px] font-mono text-slate-500" data-orig="<?= e($tagv) ?>">
                        <?php elseif (!empty($r['provider_pack'])): ?>
                        <div class="text-[11px] text-slate-400 font-mono px-2">pack: <?= e((string)$r['provider_pack']) ?></div>
                        <?php endif; ?>
                        <div class="text-[11px] px-2">
                            <?php if ($nopack): ?><span class="text-rose-500 font-bold">tag_line নেই</span><?php endif; ?>
                            <?php if (($r['provider_stock_status'] ?? '') === 'out_of_stock'): ?><span class="text-amber-600 font-bold">stock out</span><?php endif; ?>
                        </div>
                    </td>
                    <td class="px-2 py-2 text-slate-500"><?= $nocost ? '—' : e(rtrim(rtrim(number_format($r['cost_usd_eff'], 4, '.', ''), '0'), '.')) ?></td>
                    <td class="px-2 py-2 text-slate-500"><?= $nocost ? '—' : e(number_format($r['cost_bdt'], 2)) ?></td>
                    <td class="px-2 py-2"><input type="number" step="0.01" min="0.01" value="<?= e(number_format((float)$r['price'], 2, '.', '')) ?>" class="pp-price w-24 border border-slate-200 rounded-lg px-2 py-1.5 text-sm font-semibold"></td>
                    <td class="px-2 py-2 pp-profit text-xs font-semibold"></td>
                    <td class="px-2 py-2"><input type="checkbox" class="pp-lock w-4 h-4" <?= (int)$r['price_locked'] === 1 ? 'checked' : '' ?>></td>
                    <td class="px-2 py-2"><input type="checkbox" class="pp-on w-4 h-4" <?= (int)$r['status'] === 1 ? 'checked' : '' ?>></td>
                    <td class="px-2 py-2"><button type="button" class="pp-del text-rose-500 text-xs" title="Delete package"><i class="fas fa-trash"></i></button></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </details>
    <?php endforeach; ?>
</form>

<form method="POST" id="pp-aux" class="hidden">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <input type="hidden" name="provider" value="<?= e($prov) ?>">
    <input type="hidden" name="form_action" id="aux-action" value="">
    <input type="hidden" name="id" id="aux-id" value="">
    <input type="hidden" name="service_id" id="aux-sid" value="">
    <input type="hidden" name="game_name" id="aux-gname" value="">
    <input type="hidden" name="game_on" id="aux-gon" value="">
</form>

<script>
(function () {
    var submitting = false;
    var rows = Array.prototype.slice.call(document.querySelectorAll('.pp-row'));
    var saveBtn = document.getElementById('pp-save'), countEl = document.getElementById('pp-count');
    function num(v) { var n = parseFloat(v); return isNaN(n) ? 0 : n; }
    function state(tr) {
        var tg = tr.querySelector('.pp-tag');
        return { price: num(tr.querySelector('.pp-price').value), on: tr.querySelector('.pp-on').checked ? 1 : 0, lock: tr.querySelector('.pp-lock').checked ? 1 : 0,
                 name: tr.querySelector('.pp-name').value.trim(), tag: tg ? tg.value.trim() : '', tagOrig: tg ? tg.dataset.orig : '' };
    }
    function changed(tr) {
        var s = state(tr);
        return Math.abs(s.price - num(tr.dataset.op)) > 0.004 || s.on !== +tr.dataset.os || s.lock !== +tr.dataset.ol
            || s.name !== tr.dataset.onName || s.tag !== s.tagOrig;
    }
    function refresh(tr) {
        var s = state(tr), cost = num(tr.dataset.cost), cell = tr.querySelector('.pp-profit');
        if (cost > 0) {
            var p = s.price - cost;
            cell.textContent = (p >= 0 ? '+' : '') + p.toFixed(2) + ' (' + (s.price > 0 ? (p / s.price * 100).toFixed(1) : '0') + '%)';
            cell.className = 'px-2 py-2 pp-profit text-xs font-semibold ' + (p < 0 ? 'text-rose-600' : 'text-emerald-600');
        } else { cell.textContent = '—'; cell.className = 'px-2 py-2 pp-profit text-xs text-slate-400'; }
        tr.style.background = changed(tr) ? '#fffbeb' : '';
    }
    function total() {
        var n = rows.filter(changed).length;
        countEl.textContent = n; saveBtn.disabled = n === 0; saveBtn.style.opacity = n ? '1' : '.5';
    }
    function priceEdited(tr) { tr.querySelector('.pp-lock').checked = true; refresh(tr); total(); }
    rows.forEach(function (tr) {
        refresh(tr);
        tr.querySelector('.pp-price').addEventListener('input', function () { priceEdited(tr); });
        tr.querySelector('.pp-lock').addEventListener('change', function () { refresh(tr); total(); });
        tr.querySelector('.pp-on').addEventListener('change', function () { refresh(tr); total(); });
        tr.querySelector('.pp-name').addEventListener('input', function () { refresh(tr); total(); });
        var tg = tr.querySelector('.pp-tag'); if (tg) tg.addEventListener('input', function () { refresh(tr); total(); });
        tr.querySelector('.pp-del').addEventListener('click', function () {
            if (!confirm('Delete "' + tr.dataset.onName + '" permanently?')) return;
            submitting = true;
            document.getElementById('aux-action').value = 'delete_package'; document.getElementById('aux-id').value = tr.dataset.id;
            document.getElementById('pp-aux').submit();
        });
    });
    Array.prototype.forEach.call(document.querySelectorAll('.pp-game-edit'), function (b) {
        b.addEventListener('click', function () {
            var nm = prompt('Game name:', b.dataset.name); if (nm === null || !nm.trim()) return;
            var on = confirm('Game ON (customers can see it)?\nOK = ON, Cancel = OFF');
            submitting = true;
            document.getElementById('aux-action').value = 'save_game'; document.getElementById('aux-sid').value = b.dataset.sid;
            document.getElementById('aux-gname').value = nm.trim(); document.getElementById('aux-gon').value = on ? '1' : '';
            document.getElementById('pp-aux').submit();
        });
    });
    total();

    function applyBulk(list, mode, pct) {
        if (!pct) return;
        list.forEach(function (tr) {
            var inp = tr.querySelector('.pp-price'), cost = num(tr.dataset.cost), cur = num(inp.value), n;
            if (mode === 'cost') { if (cost <= 0) return; n = cost * (1 + pct / 100); }
            else { n = cur * (1 + pct / 100); }
            inp.value = Math.max(0.01, Math.round(n * 100) / 100).toFixed(2);
            priceEdited(tr);
        });
    }
    function visible(tr) { return tr.style.display !== 'none'; }
    Array.prototype.forEach.call(document.querySelectorAll('[data-bulk]'), function (b) {
        b.addEventListener('click', function () { applyBulk(rows.filter(visible), b.dataset.bulk, num(document.getElementById('pp-bulk').value)); });
    });
    Array.prototype.forEach.call(document.querySelectorAll('.pp-game-btn'), function (b) {
        b.addEventListener('click', function () {
            var det = b.closest('.pp-game'), pct = num(det.querySelector('.pp-game-pct').value);
            applyBulk(Array.prototype.slice.call(det.querySelectorAll('.pp-row')).filter(visible), b.dataset.mode, pct);
        });
    });

    var q = document.getElementById('pp-search'), f = document.getElementById('pp-filter');
    function filter() {
        var t = q.value.trim().toLowerCase(), m = f.value;
        rows.forEach(function (tr) {
            var ok = !t || tr.dataset.search.indexOf(t) !== -1;
            if (ok && m === 'off') ok = !tr.querySelector('.pp-on').checked;
            if (ok && m === 'nocost') ok = num(tr.dataset.cost) <= 0;
            if (ok && m === 'locked') ok = tr.querySelector('.pp-lock').checked;
            if (ok && m === 'changed') ok = changed(tr);
            tr.style.display = ok ? '' : 'none';
        });
        Array.prototype.forEach.call(document.querySelectorAll('.pp-game'), function (d) {
            var any = Array.prototype.some.call(d.querySelectorAll('.pp-row'), visible);
            d.style.display = any ? '' : 'none';
            if (any && (t || m)) d.open = true;
        });
    }
    q.addEventListener('input', filter); f.addEventListener('change', filter);

    var allOpen = false;
    document.getElementById('pp-toggle-all').addEventListener('click', function () {
        allOpen = !allOpen;
        Array.prototype.forEach.call(document.querySelectorAll('.pp-game'), function (d) { d.open = allOpen; });
    });

    document.getElementById('pp-form').addEventListener('submit', function (ev) {
        var out = rows.filter(changed).map(function (tr) {
            var s = state(tr); return { id: +tr.dataset.id, price: s.price, status: s.on, lock: s.lock, name: s.name, tag: s.tag, tag_changed: s.tag !== s.tagOrig ? 1 : 0 };
        });
        if (!out.length) { ev.preventDefault(); return; }
        document.getElementById('pp-rows').value = JSON.stringify(out);
    });
    document.getElementById('pp-form').addEventListener('submit', function () { submitting = true; });
    window.addEventListener('beforeunload', function (e) { if (!submitting && rows.some(changed)) { e.preventDefault(); e.returnValue = ''; } });
})();
</script>
<?php require 'includes/admin_footer.php'; ?>
