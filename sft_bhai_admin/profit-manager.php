<?php
require '../config.php';
require_admin();

$allowed_modes = ['markup_percent', 'profit_fixed', 'fixed'];
$notice = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['form_action'] ?? '');
    try {
        if ($action === 'save_rules') {
            $mode = in_array($_POST['pricing_mode'] ?? '', $allowed_modes, true) ? (string)$_POST['pricing_mode'] : 'markup_percent';
            $values = [
                'usd_rate' => max(0.0001, (float)($_POST['usd_rate'] ?? 120)),
                'default_pricing_mode' => $mode,
                'default_markup_value' => max(0, (float)($_POST['markup_value'] ?? 10)),
                'default_gateway_fee' => max(0, (float)($_POST['gateway_fee'] ?? 0)),
                'default_other_cost' => max(0, (float)($_POST['other_cost'] ?? 0)),
            ];
            $stmt = db()->prepare('INSERT INTO settings (setting_key,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)');
            foreach ($values as $key => $value) $stmt->execute([$key, (string)$value]);
            flash_set('success', 'Pricing rules saved. Use Recalculate prices to apply them to products.');
        } elseif ($action === 'recalculate') {
            $mode = in_array($_POST['pricing_mode'] ?? '', $allowed_modes, true) ? (string)$_POST['pricing_mode'] : get_setting('default_pricing_mode', 'markup_percent');
            $value = max(0, (float)($_POST['markup_value'] ?? get_setting('default_markup_value', '10')));
            $rate = max(0.0001, (float)($_POST['usd_rate'] ?? get_setting('usd_rate', '120')));
            $gateway = max(0, (float)($_POST['gateway_fee'] ?? get_setting('default_gateway_fee', '0')));
            $other = max(0, (float)($_POST['other_cost'] ?? get_setting('default_other_cost', '0')));
            $include_locked = !empty($_POST['include_locked']);
            $where = $include_locked ? 'WHERE cost_usd > 0 OR provider_price > 0' : 'WHERE price_locked = 0 AND (cost_usd > 0 OR provider_price > 0)';
            $rows = db()->query("SELECT id, cost_usd, provider_price, price_locked FROM products $where")->fetchAll();
            $up = db()->prepare('UPDATE products SET dollar_rate=?, gateway_fee=?, other_cost=?, pricing_mode=?, markup_value=?, price=?, price_locked=? WHERE id=?');
            $updated = 0;
            foreach ($rows as $row) {
                $cost = (float)($row['cost_usd'] ?? 0);
                if ($cost <= 0) $cost = (float)($row['provider_price'] ?? 0);
                if ($cost <= 0) continue;
                $total = pricing_total_cost($cost, $rate, $gateway, $other);
                $selling = max(1, pricing_selling_price($total, $mode, $value));
                $up->execute([$rate, $gateway, $other, $mode, $value, $selling, (int)($row['price_locked'] ?? 0), (int)$row['id']]);
                $updated++;
            }
            flash_set('success', "Recalculated {$updated} product prices. " . ($include_locked ? 'Locked prices were included.' : 'Manual locked prices were preserved.'));
        } else {
            throw new RuntimeException('Unknown pricing action.');
        }
    } catch (Throwable $e) {
        error_log('profit-manager: ' . $e->getMessage());
        flash_set('error', 'Pricing change failed. Check that the products/settings pricing columns exist.');
    }
    redirect('profit-manager.php');
}

$mode = get_setting('default_pricing_mode', 'markup_percent');
if (!in_array($mode, $allowed_modes, true)) $mode = 'markup_percent';
$rate = (float)get_setting('usd_rate', '120');
$value = (float)get_setting('default_markup_value', '10');
$gateway = (float)get_setting('default_gateway_fee', '0');
$other = (float)get_setting('default_other_cost', '0');
$summary = db()->query("SELECT COUNT(*) total, SUM(CASE WHEN cost_usd > 0 OR provider_price > 0 THEN 1 ELSE 0 END) costed, SUM(CASE WHEN price_locked=1 THEN 1 ELSE 0 END) locked FROM products")->fetch() ?: ['total'=>0,'costed'=>0,'locked'=>0];
$preview_cost = 1.00;
$preview_total = pricing_total_cost($preview_cost, $rate, $gateway, $other);
$preview_price = pricing_selling_price($preview_total, $mode, $value);

$page_title = 'Profit Manager';
$page_icon = 'fa-chart-line';
require 'includes/admin_header.php';
?>
<div class="card p-4 mb-5 bg-amber-50 border-amber-200 text-sm text-amber-800"><b>সতর্কতা:</b> এই পেজের Recalculate একসাথে Bay2Game, provider <b>এবং</b> Free Unipin সবারই দাম বদলায়। আলাদা আলাদা করতে <a href="provider-prices.php" class="underline font-bold">Provider Prices</a> পেজ ব্যবহার করো।</div>
<div class="card p-5 mb-5 bg-emerald-50 border-emerald-100">
    <h3 class="font-display font-bold text-emerald-800 mb-1"><i class="fas fa-wand-magic-sparkles mr-1"></i> সহজ লাভ/দাম সিস্টেম</h3>
    <p class="text-sm text-emerald-700">provider cost → dollar rate → fees → markup/profit = customer selling price. আগে rules save করো, তারপর Recalculate prices চাপো।</p>
</div>
<div class="grid sm:grid-cols-3 gap-3 mb-5">
    <?php foreach ([['Products',(int)$summary['total'],'fa-box','text-slate-800'],['With provider cost',(int)$summary['costed'],'fa-coins','text-amber-600'],['Manually locked',(int)$summary['locked'],'fa-lock','text-violet-600']] as $card): ?>
    <div class="card p-4"><p class="text-xs font-semibold text-slate-400 uppercase"><?= $card[0] ?></p><p class="font-display font-bold text-2xl <?= $card[3] ?> mt-1"><?= $card[1] ?></p><i class="fas <?= $card[2] ?> absolute"></i></div>
    <?php endforeach; ?>
</div>
<div class="card p-5 mb-5">
    <h3 class="font-display font-bold text-slate-800 mb-1">1. Default pricing rules</h3>
    <p class="text-xs text-slate-500 mb-4">এই rules নতুন provider sync এবং recalculation-এ ব্যবহার হবে।</p>
    <form method="POST" class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="form_action" value="save_rules">
        <label class="text-xs font-semibold text-slate-500">1 USD = ৳<input name="usd_rate" type="number" min="0.0001" step="0.0001" value="<?= e((string)$rate) ?>" class="mt-1 w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm"></label>
        <label class="text-xs font-semibold text-slate-500">Pricing method<select name="pricing_mode" class="mt-1 w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm"><option value="markup_percent" <?= $mode==='markup_percent'?'selected':'' ?>>Cost + percentage (%)</option><option value="profit_fixed" <?= $mode==='profit_fixed'?'selected':'' ?>>Cost + fixed profit (৳)</option><option value="fixed" <?= $mode==='fixed'?'selected':'' ?>>Fixed selling price (৳)</option></select></label>
        <label class="text-xs font-semibold text-slate-500">Markup / profit / fixed value<input name="markup_value" type="number" min="0" step="0.01" value="<?= e((string)$value) ?>" class="mt-1 w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm"></label>
        <label class="text-xs font-semibold text-slate-500">Gateway fee per order (৳)<input name="gateway_fee" type="number" min="0" step="0.01" value="<?= e((string)$gateway) ?>" class="mt-1 w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm"></label>
        <label class="text-xs font-semibold text-slate-500">Other cost per order (৳)<input name="other_cost" type="number" min="0" step="0.01" value="<?= e((string)$other) ?>" class="mt-1 w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm"></label>
        <div class="flex items-end"><button class="btn-glow text-white px-5 py-2.5 rounded-xl text-sm font-bold w-full" type="submit"><i class="fas fa-save mr-1"></i> Save Rules</button></div>
    </form>
</div>
<div class="card p-5 mb-5">
    <h3 class="font-display font-bold text-slate-800 mb-1">2. Apply rules to products</h3>
    <p class="text-xs text-slate-500 mb-4">Only products with provider/provider cost are recalculated. Locked prices remain unchanged unless you explicitly include them.</p>
    <form method="POST" class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3 items-end" onsubmit="return confirm('Recalculate product selling prices now?')">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="form_action" value="recalculate">
        <label class="text-xs font-semibold text-slate-500">USD rate<input name="usd_rate" type="number" min="0.0001" step="0.0001" value="<?= e((string)$rate) ?>" class="mt-1 w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm"></label>
        <label class="text-xs font-semibold text-slate-500">Method<select name="pricing_mode" class="mt-1 w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm"><option value="markup_percent" <?= $mode==='markup_percent'?'selected':'' ?>>Cost + percentage</option><option value="profit_fixed" <?= $mode==='profit_fixed'?'selected':'' ?>>Cost + fixed profit</option><option value="fixed" <?= $mode==='fixed'?'selected':'' ?>>Fixed selling price</option></select></label>
        <label class="text-xs font-semibold text-slate-500">Value<input name="markup_value" type="number" min="0" step="0.01" value="<?= e((string)$value) ?>" class="mt-1 w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm"></label>
        <label class="text-xs font-semibold text-slate-500">Gateway fee<input name="gateway_fee" type="number" min="0" step="0.01" value="<?= e((string)$gateway) ?>" class="mt-1 w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm"></label>
        <label class="text-xs font-semibold text-slate-500">Other cost<input name="other_cost" type="number" min="0" step="0.01" value="<?= e((string)$other) ?>" class="mt-1 w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm"></label>
        <label class="flex items-center gap-2 text-xs font-semibold text-rose-700 rounded-xl bg-rose-50 border border-rose-100 px-3 py-3"><input type="checkbox" name="include_locked" value="1" class="w-4 h-4"> Include manually locked prices</label>
        <div class="lg:col-span-3"><button class="btn-glow text-white px-5 py-3 rounded-xl text-sm font-bold" type="submit"><i class="fas fa-calculator mr-1"></i> Recalculate all provider products</button></div>
    </form>
</div>
<div class="card p-5">
    <h3 class="font-display font-bold text-slate-800 mb-2">Live example</h3>
    <p class="text-sm text-slate-600">If provider cost is <b>$1.00</b>, total cost becomes <b>৳<?= number_format($preview_total, 2) ?></b>, and selling price becomes <b class="text-emerald-700">৳<?= number_format($preview_price, 2) ?></b> using the current rules.</p>
    <p class="text-xs text-slate-400 mt-2">Actual order profit is saved as a snapshot, so old reports do not change when the dollar rate changes later.</p>
</div>
<?php require 'includes/admin_footer.php'; ?>
