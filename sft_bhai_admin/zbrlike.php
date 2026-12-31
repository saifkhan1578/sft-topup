<?php
require '../config.php';
require_admin();

/**
 * ZBR X LIKE has no catalog API to sync from — every package here is typed in by hand (its real
 * pkgorder code, from the site's own package list / Get API page), never guessed. This page manages
 * the one "Free Fire Likes" service and however many packages (Instant / Extra Like / Auto Like...)
 * it should offer — they all call the exact same GET endpoint, only pkgorder differs.
 *
 * Cost note: ZBR X LIKE charges in BDT (taka) directly, not USD like the other providers. We reuse
 * the existing cost_usd/dollar_rate columns by storing dollar_rate = 1, so cost_usd already IS the
 * BDT cost — profit/margin reporting then works unchanged, with no new database columns needed.
 */

function zbrlike_service(): ?array {
    $st = db()->prepare('SELECT * FROM services WHERE provider_name = ? LIMIT 1');
    $st->execute(['zbrlike']);
    return $st->fetch() ?: null;
}
function zbrlike_packages(int $service_id): array {
    $st = db()->prepare('SELECT * FROM products WHERE service_id = ? AND provider_name = ? ORDER BY sort_order, id');
    $st->execute([$service_id, 'zbrlike']);
    return $st->fetchAll() ?: [];
}

$service = zbrlike_service();
$edit_product = null;
if ($service && isset($_GET['edit'])) {
    $st = db()->prepare('SELECT * FROM products WHERE id=? AND service_id=? AND provider_name=? LIMIT 1');
    $st->execute([(int)$_GET['edit'], (int)$service['id'], 'zbrlike']);
    $edit_product = $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['form_action'] ?? '';
    $pdo = db();

    if ($action === 'save_service') {
        $service_name = trim((string)($_POST['service_name'] ?? '')) ?: 'Free Fire Likes';
        $default_region = strtoupper(trim((string)($_POST['default_region'] ?? ''))) ?: ZBRLIKE_DEFAULT_REGION;
        if (!in_array($default_region, ZBRLIKE_REGIONS, true)) $default_region = ZBRLIKE_DEFAULT_REGION;
        $enabled = !empty($_POST['enabled']) ? 1 : 0;

        $cat = $pdo->query("SELECT id FROM categories WHERE name='Provider Games' LIMIT 1")->fetchColumn();
        if (!$cat) {
            $pdo->prepare("INSERT INTO categories (name, sort_order, status) VALUES ('Provider Games', 99, 1)")->execute();
            $cat = (int)$pdo->lastInsertId();
        }
        $placeholder = 'e.g. ' . $default_region . ' (' . implode(', ', ZBRLIKE_REGIONS) . ')';

        if ($service) {
            $pdo->prepare('UPDATE services SET category_id=?, name=?, status=?, requires_user_id=1, requires_server_id=1, server_id_label="Region", server_id_placeholder=?, provider_game_code="zbrlike_likes", provider_synced_at=NOW() WHERE id=?')
                ->execute([(int)$cat, $service_name, $enabled, $placeholder, (int)$service['id']]);
        } else {
            $pdo->prepare('INSERT INTO services (category_id, name, description, sort_order, status, requires_user_id, requires_server_id, server_id_label, server_id_placeholder, provider_name, provider_game_code, provider_synced_at) VALUES (?, ?, ?, 0, ?, 1, 1, "Region", ?, "zbrlike", "zbrlike_likes", NOW())')
                ->execute([(int)$cat, $service_name, 'Instant Free Fire profile likes via ZBR X LIKE.', $enabled, $placeholder]);
        }
        flash_set('success', 'Service settings saved!');
        redirect('zbrlike.php');
    }

    if ($action === 'save_package') {
        if (!$service) { flash_set('error', 'Save the Service settings first.'); redirect('zbrlike.php'); }
        $product_id = (int)($_POST['product_id'] ?? 0);
        $product_name = trim((string)($_POST['product_name'] ?? ''));
        $pkgorder = trim((string)($_POST['pkgorder'] ?? ''));
        $cost_bdt = (float)($_POST['cost_bdt'] ?? 0);
        $price = (float)($_POST['price'] ?? 0);
        $enabled = !empty($_POST['enabled']) ? 1 : 0;

        if ($product_name === '' || $pkgorder === '' || $cost_bdt <= 0 || $price <= 0) {
            flash_set('error', 'Package name, pkgorder code, cost and selling price are all required (cost/price must be above 0).');
            redirect('zbrlike.php');
        }

        $input_schema = json_encode([
            'requires_user_id' => 1, 'requires_server_id' => 1, 'requires_char_name' => 0,
            'user_id_label' => 'Free Fire UID', 'user_id_placeholder' => 'Enter your Free Fire UID',
            'server_id_label' => 'Region', 'server_id_placeholder' => 'e.g. ' . ZBRLIKE_DEFAULT_REGION . ' (' . implode(', ', ZBRLIKE_REGIONS) . ')',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($product_id) {
            $own = $pdo->prepare('SELECT id FROM products WHERE id=? AND service_id=? AND provider_name=?');
            $own->execute([$product_id, (int)$service['id'], 'zbrlike']);
            if (!$own->fetchColumn()) { flash_set('error', 'Package not found.'); redirect('zbrlike.php'); }
            $pdo->prepare('UPDATE products SET name=?, price=?, status=?, provider_product_id=?, provider_pack=?, provider_price=?, provider_currency="BDT", cost_usd=?, dollar_rate=1, provider_stock_status="available", requires_user_id=1, requires_server_id=1, user_id_label="Free Fire UID", user_id_placeholder="Enter your Free Fire UID", server_id_label="Region", input_schema=?, provider_updated_at=NOW() WHERE id=?')
                ->execute([$product_name, $price, $enabled, $pkgorder, $pkgorder, $cost_bdt, $cost_bdt, $input_schema, $product_id]);
            flash_set('success', 'Package updated!');
        } else {
            $sort = (int)$pdo->query('SELECT COALESCE(MAX(sort_order),0)+1 FROM products WHERE service_id=' . (int)$service['id'])->fetchColumn();
            $pdo->prepare('INSERT INTO products (service_id, name, price, sort_order, status, provider_name, provider_product_id, provider_pack, provider_price, provider_currency, cost_usd, dollar_rate, pricing_mode, markup_value, provider_stock_status, requires_user_id, requires_server_id, user_id_label, user_id_placeholder, server_id_label, server_id_placeholder, input_schema, provider_updated_at) VALUES (?, ?, ?, ?, ?, "zbrlike", ?, ?, ?, "BDT", ?, 1, "price_fixed", ?, "available", 1, 1, "Free Fire UID", "Enter your Free Fire UID", "Region", ?, ?, NOW())')
                ->execute([(int)$service['id'], $product_name, $price, $sort, $enabled, $pkgorder, $pkgorder, $cost_bdt, $cost_bdt, $price, 'e.g. ' . ZBRLIKE_DEFAULT_REGION, $input_schema]);
            flash_set('success', 'Package added!');
        }
        redirect('zbrlike.php');
    }

    if ($action === 'delete_package') {
        $product_id = (int)($_POST['product_id'] ?? 0);
        if ($service && $product_id) {
            $pdo->prepare('DELETE FROM products WHERE id=? AND service_id=? AND provider_name=?')->execute([$product_id, (int)$service['id'], 'zbrlike']);
            flash_set('success', 'Package deleted.');
        }
        redirect('zbrlike.php');
    }

    if ($action === 'toggle_package') {
        $product_id = (int)($_POST['product_id'] ?? 0);
        if ($service && $product_id) {
            $pdo->prepare('UPDATE products SET status = 1 - status WHERE id=? AND service_id=? AND provider_name=?')->execute([$product_id, (int)$service['id'], 'zbrlike']);
        }
        redirect('zbrlike.php');
    }
}

$service = zbrlike_service();
$packages = $service ? zbrlike_packages((int)$service['id']) : [];

$page_title = 'ZBR X LIKE';
$page_icon = 'fa-thumbs-up';
require 'includes/admin_header.php';
?>
<div class="card p-5 mb-5">
    <div class="flex items-start justify-between gap-4 flex-wrap">
        <div><h3 class="font-display font-bold text-slate-800">ZBR X LIKE — Free Fire Likes</h3><p class="text-xs text-slate-500 mt-1">There is no catalog API to sync. Every package is the <b>same GET endpoint</b> — only the <span class="font-mono">pkgorder</span> code differs. Type in each package's real code exactly as shown on zbrlike.com (Developer settings → Get API, or the <span class="font-mono">/docs/</span> package table) — a wrong code is rejected by them (<span class="font-mono">invalid_pkgorder</span>), it never silently charges the wrong thing.</p></div>
        <span class="text-xs font-bold px-3 py-1.5 rounded-full <?= zbrlike_configured() ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' ?>"><?= zbrlike_configured() ? 'API key configured' : 'API key not set' ?></span>
    </div>

    <h4 class="font-bold text-slate-700 text-sm mt-5 mb-2">1. Service settings</h4>
    <form method="POST" action="<?= e(admin_url('zbrlike.php')) ?>" class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-end">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="form_action" value="save_service">
        <div>
            <label class="block text-xs font-bold text-slate-500 mb-1">Service name (shown to customers)</label>
            <input type="text" name="service_name" value="<?= e((string)($service['name'] ?? 'Free Fire Likes')) ?>" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm" required>
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-500 mb-1">Default region</label>
            <select name="default_region" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
                <?php foreach (ZBRLIKE_REGIONS as $r): ?>
                <option value="<?= e($r) ?>" <?= $r === ZBRLIKE_DEFAULT_REGION ? 'selected' : '' ?>><?= e($r) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="flex items-center gap-4">
            <label class="flex items-center gap-2 text-sm font-semibold text-slate-700"><input type="checkbox" name="enabled" value="1" class="w-4 h-4" <?= ((int)($service['status'] ?? 1) === 1) ? 'checked' : '' ?>> Service enabled</label>
            <button type="submit" class="btn-glow text-[#ffffff] px-5 py-2.5 rounded-xl text-sm font-bold"><i class="fas fa-floppy-disk mr-1"></i> Save</button>
        </div>
    </form>
</div>

<?php if ($service): ?>
<div class="card p-5 mb-5">
    <h4 class="font-bold text-slate-700 text-sm mb-2"><?= $edit_product ? '2. Edit package' : '2. Add a package' ?></h4>
    <form method="POST" action="<?= e(admin_url('zbrlike.php')) ?>" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="form_action" value="save_package">
        <input type="hidden" name="product_id" value="<?= (int)($edit_product['id'] ?? 0) ?>">
        <div>
            <label class="block text-xs font-bold text-slate-500 mb-1">Package name</label>
            <input type="text" name="product_name" value="<?= e((string)($edit_product['name'] ?? '')) ?>" placeholder="e.g. 220 LIKE INSTANT" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm" required>
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-500 mb-1">pkgorder code (exact, from their site)</label>
            <input type="text" name="pkgorder" value="<?= e((string)($edit_product['provider_pack'] ?? '')) ?>" placeholder="e.g. 200lk" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm font-mono" required>
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-500 mb-1">ZBR X LIKE cost (৳)</label>
            <input type="number" step="0.01" min="0.01" name="cost_bdt" value="<?= e((string)($edit_product['cost_usd'] ?? '')) ?>" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm" required>
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-500 mb-1">Your selling price (৳)</label>
            <input type="number" step="0.01" min="0.01" name="price" value="<?= e((string)($edit_product['price'] ?? '')) ?>" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm" required>
        </div>
        <div class="sm:col-span-2 flex items-center gap-3">
            <label class="flex items-center gap-2 text-sm font-semibold text-slate-700"><input type="checkbox" name="enabled" value="1" class="w-4 h-4" <?= ((int)($edit_product['status'] ?? 1) === 1) ? 'checked' : '' ?>> Visible / orderable</label>
            <button type="submit" class="btn-glow text-[#ffffff] px-5 py-2.5 rounded-xl text-sm font-bold"><i class="fas fa-floppy-disk mr-1"></i> <?= $edit_product ? 'Update package' : 'Add package' ?></button>
            <?php if ($edit_product): ?><a href="<?= e(admin_url('zbrlike.php')) ?>" class="text-xs font-bold text-slate-500 underline">Cancel edit</a><?php endif; ?>
        </div>
    </form>
</div>

<div class="card p-5 mb-5">
    <h4 class="font-bold text-slate-700 text-sm mb-3">3. Packages (<?= count($packages) ?>)</h4>
    <?php if (!$packages): ?>
    <div class="p-6 text-center text-sm text-slate-400 border border-dashed border-slate-200 rounded-xl">No packages yet — add one above.</div>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="text-left text-[11px] font-bold text-slate-400 uppercase border-b border-slate-100">
                <th class="py-2 pr-3">Name</th><th class="py-2 pr-3">pkgorder</th><th class="py-2 pr-3">Cost</th><th class="py-2 pr-3">Price</th><th class="py-2 pr-3">Status</th><th class="py-2">Actions</th>
            </tr></thead>
            <tbody>
                <?php foreach ($packages as $pk): ?>
                <tr class="border-b border-slate-50">
                    <td class="py-2 pr-3 font-semibold text-slate-700"><?= e((string)$pk['name']) ?></td>
                    <td class="py-2 pr-3 font-mono text-xs"><?= e((string)$pk['provider_pack']) ?></td>
                    <td class="py-2 pr-3">৳<?= number_format((float)$pk['cost_usd'], 2) ?></td>
                    <td class="py-2 pr-3">৳<?= number_format((float)$pk['price'], 2) ?></td>
                    <td class="py-2 pr-3"><?= ((int)$pk['status'] === 1) ? '<span class="text-emerald-700 font-bold">Enabled</span>' : '<span class="text-rose-700 font-bold">Disabled</span>' ?></td>
                    <td class="py-2">
                        <a href="<?= e(admin_url('zbrlike.php')) ?>?edit=<?= (int)$pk['id'] ?>" class="text-xs font-bold underline mr-3">Edit</a>
                        <form method="POST" action="<?= e(admin_url('zbrlike.php')) ?>" class="inline">
                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="form_action" value="toggle_package"><input type="hidden" name="product_id" value="<?= (int)$pk['id'] ?>">
                            <button type="submit" class="text-xs font-bold underline mr-3"><?= ((int)$pk['status'] === 1) ? 'Disable' : 'Enable' ?></button>
                        </form>
                        <form method="POST" action="<?= e(admin_url('zbrlike.php')) ?>" class="inline" onsubmit="return confirm('Delete this package?')">
                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="form_action" value="delete_package"><input type="hidden" name="product_id" value="<?= (int)$pk['id'] ?>">
                            <button type="submit" class="text-xs font-bold text-rose-600 underline">Delete</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="card p-5 mb-5">
    <h3 class="font-display font-bold text-slate-800 mb-1">How order fulfillment works</h3>
    <ul class="text-xs text-slate-500 list-disc pl-4 space-y-1">
        <li>Every package (Instant, Extra Like, or an Auto Like plan) sends <b>one</b> API call with that package's <span class="font-mono">pkgorder</span> — the customer's UID and Region go in the same way for all of them.</li>
        <li>For multi-day "Auto Like" packages, placing the order is assumed to be enough — ZBR X LIKE's own system is expected to keep delivering likes daily for the plan's length on their side, since their docs describe a single GET call either way. <b>Please confirm this with their support once</b> before relying on it: if an Auto Like order instead needs a repeat call from us every day, tell me and I'll add a scheduled resubmission for those packages specifically.</li>
        <li>Delivered (status 1) → order completes instantly. Already received today (status 2), insufficient ZBR X LIKE balance, or a rejected request → the customer's wallet is refunded automatically and you get a Telegram alert if balance/key is the problem.</li>
        <li>A timed-out request is kept "processing" and retried safely by the cron job — repeating the same request can never double-charge or double-deliver, since ZBR X LIKE itself treats a same-day repeat as "already received".</li>
    </ul>
</div>
<?php require 'includes/admin_footer.php'; ?>
