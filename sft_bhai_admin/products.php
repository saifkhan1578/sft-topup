<?php
require '../config.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['form_action'] ?? '';

    if ($action === 'bulk_update_price') {
        $product_ids = $_POST['product_ids'] ?? [];
        $mode = $_POST['pricing_mode'] ?? 'markup_percent';
        $markup = (float)($_POST['markup_value'] ?? 0);
        
        if (is_array($product_ids) && !empty($product_ids)) {
            $updated = 0;
            foreach ($product_ids as $pid) {
                $pid = (int)$pid;
                $stmt = db()->prepare("SELECT * FROM products WHERE id = ?");
                $stmt->execute([$pid]);
                $p = $stmt->fetch();
                if ($p && $p['cost_usd'] > 0) {
                    $total_cost = pricing_total_cost((float)$p['cost_usd'], (float)$p['dollar_rate'], (float)$p['gateway_fee'], (float)$p['other_cost']);
                    $selling = pricing_selling_price($total_cost, $mode, $markup);
                    
                    $stmt = db()->prepare("UPDATE products SET pricing_mode = ?, markup_value = ?, price = ?, price_locked = 0 WHERE id = ?");
                    $stmt->execute([$mode, $markup, $selling, $pid]);
                    $updated++;
                }
            }
            flash_set('success', "Updated prices for $updated products!");
        } else {
            flash_set('error', 'No products selected.');
        }
    } elseif ($action === 'bulk_delete') {
        $product_ids = $_POST['product_ids'] ?? [];
        if (is_array($product_ids) && !empty($product_ids)) {
            $deleted = 0;
            foreach ($product_ids as $pid) {
                $pid = (int)$pid;
                $stmt = db()->prepare("SELECT image FROM products WHERE id = ?");
                $stmt->execute([$pid]);
                $img = $stmt->fetchColumn();
                
                $stmt = db()->prepare("DELETE FROM products WHERE id = ?");
                if ($stmt->execute([$pid])) {
                    delete_uploaded_image($img ?: null);
                    $deleted++;
                }
            }
            flash_set('success', "Deleted $deleted products!");
        } else {
            flash_set('error', 'No products selected.');
        }
    } elseif ($action === 'add') {
        $service_id = (int)($_POST['service_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $price = (float)($_POST['price'] ?? 0);
        $sort = (int)($_POST['sort_order'] ?? 0);
        $group_label = trim($_POST['group_label'] ?? '') ?: null;
        $requires_user_id = !empty($_POST['requires_user_id']) ? 1 : 0;
        $requires_server_id = !empty($_POST['requires_server_id']) ? 1 : 0;
        $requires_char_name = !empty($_POST['requires_char_name']) ? 1 : 0;
        $user_id_label = trim($_POST['user_id_label'] ?? '') ?: 'Player ID / UID';
        $user_id_placeholder = trim($_POST['user_id_placeholder'] ?? '') ?: 'Enter Player ID / UID';
        $server_id_label = trim($_POST['server_id_label'] ?? '') ?: 'Server / Zone ID';
        $server_id_placeholder = trim($_POST['server_id_placeholder'] ?? '') ?: 'Select or enter Server / Zone ID';
        $char_name_label = trim($_POST['char_name_label'] ?? '') ?: 'Character Name';
        $char_name_placeholder = trim($_POST['char_name_placeholder'] ?? '') ?: 'Enter Character Name';

        if ($name && $service_id && $price > 0) {
            $image = resolve_image_input('image', 'image_url', 'products');
            if ($image === false) {
                flash_set('error', 'Image upload failed. Use a JPG/PNG/WEBP/GIF file under 5MB, or a valid image link (https://...).');
                redirect('products.php');
            }
            $stmt = db()->prepare("INSERT INTO products
                (service_id, name, group_label, price, image, sort_order, status,
                 requires_user_id, requires_server_id, requires_char_name,
                 user_id_label, user_id_placeholder, server_id_label, server_id_placeholder, char_name_label, char_name_placeholder)
                VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$service_id, $name, $group_label, $price, $image ?: null, $sort,
                $requires_user_id, $requires_server_id, $requires_char_name,
                $user_id_label, $user_id_placeholder, $server_id_label, $server_id_placeholder, $char_name_label, $char_name_placeholder]);
            flash_set('success', 'Product added!');
        }
    } elseif ($action === 'edit') {
        $id = (int)($_POST['product_id'] ?? 0);
        $service_id = (int)($_POST['service_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $price = (float)($_POST['price'] ?? 0);
        $sort = (int)($_POST['sort_order'] ?? 0);
        $group_label = trim($_POST['group_label'] ?? '') ?: null;
        $requires_user_id = !empty($_POST['requires_user_id']) ? 1 : 0;
        $requires_server_id = !empty($_POST['requires_server_id']) ? 1 : 0;
        $requires_char_name = !empty($_POST['requires_char_name']) ? 1 : 0;
        $user_id_label = trim($_POST['user_id_label'] ?? '') ?: 'Player ID / UID';
        $user_id_placeholder = trim($_POST['user_id_placeholder'] ?? '') ?: 'Enter Player ID / UID';
        $server_id_label = trim($_POST['server_id_label'] ?? '') ?: 'Server / Zone ID';
        $server_id_placeholder = trim($_POST['server_id_placeholder'] ?? '') ?: 'Select or enter Server / Zone ID';
        $char_name_label = trim($_POST['char_name_label'] ?? '') ?: 'Character Name';
        $char_name_placeholder = trim($_POST['char_name_placeholder'] ?? '') ?: 'Enter Character Name';

        if ($id && $name && $service_id && $price > 0) {
            $image = resolve_image_input('image', 'image_url', 'products');
            if ($image === false) {
                flash_set('error', 'Image upload failed. Use a JPG/PNG/WEBP/GIF file under 5MB, or a valid image link (https://...).');
                redirect('products.php');
            }
            $fields = "service_id=?, name=?, group_label=?, price=?, sort_order=?,
                 requires_user_id=?, requires_server_id=?, requires_char_name=?,
                 user_id_label=?, user_id_placeholder=?, server_id_label=?, server_id_placeholder=?, char_name_label=?, char_name_placeholder=?";
            $params = [$service_id, $name, $group_label, $price, $sort,
                $requires_user_id, $requires_server_id, $requires_char_name,
                $user_id_label, $user_id_placeholder, $server_id_label, $server_id_placeholder, $char_name_label, $char_name_placeholder];
            if ($image) {
                $stmt = db()->prepare("SELECT image FROM products WHERE id = ?");
                $stmt->execute([$id]);
                delete_uploaded_image($stmt->fetchColumn() ?: null);
                $fields .= ", image=?";
                $params[] = $image;
            }
            $params[] = $id;
            $stmt = db()->prepare("UPDATE products SET $fields WHERE id=?");
            $stmt->execute($params);
            flash_set('success', 'Product updated!');
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['product_id'] ?? 0);
        $stmt = db()->prepare("SELECT image FROM products WHERE id = ?");
        $stmt->execute([$id]);
        $img = $stmt->fetchColumn();
        $stmt = db()->prepare("DELETE FROM products WHERE id = ?");
        $stmt->execute([$id]);
        delete_uploaded_image($img ?: null);
        flash_set('success', 'Product deleted!');
    } elseif ($action === 'toggle') {
        $id = (int)($_POST['product_id'] ?? 0);
        $stmt = db()->prepare("UPDATE products SET status = IF(status=1, 0, 1) WHERE id = ?");
        $stmt->execute([$id]);
        flash_set('success', 'Status updated!');
    } elseif ($action === 'edit_price') {
        $id = (int)($_POST['product_id'] ?? 0);
        $price = (float)($_POST['price'] ?? 0);
        if ($price > 0) {
            $stmt = db()->prepare("UPDATE products SET price = ?, price_locked = 1 WHERE id = ?");
            $stmt->execute([$price, $id]);
            flash_set('success', 'Price updated!');
        }
    }
    $redirect_url = 'products.php';
    if (!empty($_POST['filter_service'])) $redirect_url .= '?service=' . (int)$_POST['filter_service'];
    $prod_id = (int)($_POST['product_id'] ?? 0);
    if (in_array($action, ['edit', 'toggle', 'delete', 'edit_price'], true) && $prod_id) {
        $redirect_url .= '#prod-' . $prod_id;
    }
    redirect($redirect_url);
}

$services = db()->query("SELECT * FROM services ORDER BY name")->fetchAll();

// Filter by service
$filter_service = (int)($_GET['service'] ?? 0);
if ($filter_service) {
    $stmt = db()->prepare("SELECT p.*, s.name as service_name FROM products p JOIN services s ON s.id = p.service_id WHERE p.service_id = ? ORDER BY p.sort_order ASC, p.price ASC");
    $stmt->execute([$filter_service]);
} else {
    $stmt = db()->query("SELECT p.*, s.name as service_name FROM products p JOIN services s ON s.id = p.service_id ORDER BY s.name, p.sort_order ASC, p.price ASC");
}
$products = $stmt->fetchAll();
require_once __DIR__ . '/includes/provider_tabs.php';
$pf = admin_provider_filter();
$pcounts = ['' => count($products), 'bay2game' => 0, 'freeunipin' => 0, 'zbrlike' => 0, 'manual' => 0];
foreach ($products as $__p) { $k = (string)($__p['provider_name'] ?? ''); $k = $k === '' ? 'manual' : $k; $pcounts[$k] = ($pcounts[$k] ?? 0) + 1; }
$products = array_values(array_filter($products, fn($__p) => admin_provider_match($__p['provider_name'] ?? '', $pf)));

$page_title = 'Products / Packages';
$page_icon = 'fa-box';
require 'includes/admin_header.php';
?>
<?php admin_provider_tabs($pf, $pcounts, 'products.php', $filter_service ? ['service' => $filter_service] : []); ?>

<?php if (empty($services)): ?>
<div class="card p-4 mb-5 bg-amber-50 border-amber-100 text-amber-700 text-sm flex items-center gap-2">
    <i class="fas fa-triangle-exclamation"></i> You need at least one game before adding a product. <a href="services.php" class="font-bold underline">Add one here.</a>
</div>
<?php endif; ?>

<div class="mb-4 flex flex-wrap gap-2"><a href="<?= e(admin_url('price-manager.php')) ?>" class="inline-flex items-center gap-2 bg-amber-50 text-amber-700 border border-amber-200 px-4 py-2 rounded-xl text-sm font-bold no-underline"><i class="fas fa-bolt"></i> Quick Price Editor</a></div>

<!-- Add Product -->
<div class="card p-5 mb-5">
    <h3 class="font-display font-bold text-slate-800 mb-4 flex items-center gap-2"><i class="fas fa-circle-plus text-gold-600"></i> Add New Package</h3>
    <form method="POST" action="<?= e(admin_url('products.php')) ?>" enctype="multipart/form-data" class="space-y-3">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="form_action" value="add">
        <div class="grid sm:grid-cols-2 gap-3">
            <select name="service_id" id="add-prod-service" required class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
                <option value="">Select Game</option>
                <?php foreach ($services as $s): ?>
                <option value="<?= $s['id'] ?>"
                    data-req-user="<?= (int)($s['requires_user_id'] ?? 1) ?>"
                    data-req-server="<?= (int)($s['requires_server_id'] ?? 0) ?>"
                    data-req-char="<?= (int)($s['requires_char_name'] ?? 0) ?>"
                ><?= e($s['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="name" required placeholder="Package Name (e.g. 100 Diamonds)" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide">Tab / Group Label (optional)</label>
            <input type="text" name="group_label" placeholder="e.g. UID Topup, Weekly, Monthly, Popular" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <p class="text-[11px] text-slate-400 mt-1">Packages that share the same label appear together under a tab on the storefront. Leave blank to show under "All".</p>
        </div>
        <div class="rounded-xl border border-slate-200 p-3">
            <p class="text-xs font-bold text-slate-500 mb-2 uppercase tracking-wide">Account Info Required at Checkout</p>
            <div class="grid sm:grid-cols-3 gap-2 mb-2">
                <label class="flex items-center gap-2 text-xs font-semibold text-slate-600 bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-2">
                    <input type="checkbox" name="requires_user_id" value="1" checked class="w-4 h-4">Player ID / UID
                </label>
                <label class="flex items-center gap-2 text-xs font-semibold text-slate-600 bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-2">
                    <input type="checkbox" name="requires_server_id" value="1" class="w-4 h-4">Server / Zone ID
                </label>
                <label class="flex items-center gap-2 text-xs font-semibold text-slate-600 bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-2">
                    <input type="checkbox" name="requires_char_name" value="1" class="w-4 h-4">Character Name
                </label>
            </div>
            <p class="text-[11px] text-slate-400 mb-2">Uncheck all three for items that need no account info (vouchers, gift cards, subscriptions).</p>
            <details class="text-xs">
                <summary class="cursor-pointer font-semibold text-amber-700">Customize field labels (optional)</summary>
                <div class="grid sm:grid-cols-2 gap-2 mt-2">
                    <input type="text" name="user_id_label" placeholder="Label, e.g. Telegram Username" class="border border-slate-200 rounded-lg px-2.5 py-2 text-xs">
                    <input type="text" name="user_id_placeholder" placeholder="Placeholder, e.g. @username" class="border border-slate-200 rounded-lg px-2.5 py-2 text-xs">
                    <input type="text" name="server_id_label" placeholder="Server field label" class="border border-slate-200 rounded-lg px-2.5 py-2 text-xs">
                    <input type="text" name="server_id_placeholder" placeholder="Server field placeholder" class="border border-slate-200 rounded-lg px-2.5 py-2 text-xs">
                    <input type="text" name="char_name_label" placeholder="Character field label" class="border border-slate-200 rounded-lg px-2.5 py-2 text-xs">
                    <input type="text" name="char_name_placeholder" placeholder="Character field placeholder" class="border border-slate-200 rounded-lg px-2.5 py-2 text-xs">
                </div>
            </details>
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide">Package Image (optional)</label>
            <div class="grid sm:grid-cols-2 gap-2">
                <input type="file" name="image" accept="image/png,image/jpeg,image/webp,image/gif" class="w-full text-sm border border-dashed border-slate-300 rounded-xl px-3 py-2.5 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-amber-50 file:text-amber-700 file:text-xs file:font-bold">
                <input type="url" name="image_url" placeholder="or paste image link (https://...jpg)" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            </div>
            <p class="text-[11px] text-slate-400 mt-1">Upload a file OR paste a JPG/PNG link — if both are filled, the uploaded file is used.</p>
        </div>
        <div class="flex flex-wrap gap-3">
            <input type="number" name="price" step="0.01" min="1" required placeholder="Price (৳)" class="flex-1 min-w-[120px] border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <input type="number" name="sort_order" value="0" placeholder="Sort" class="w-24 border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <button type="submit" class="btn-glow text-[#ffffff] px-6 py-2.5 rounded-xl text-sm font-semibold">Add Product</button>
        </div>
    </form>
</div>

<!-- Filter -->
<div class="flex gap-2 mb-4 flex-wrap">
    <a href="<?= e(admin_url('products.php')) ?>" class="px-3.5 py-1.5 rounded-full text-xs font-bold no-underline <?= !$filter_service ? 'btn-glow text-[#ffffff]' : 'bg-white border border-slate-200 text-slate-600' ?>">All</a>
    <?php foreach ($services as $s): ?>
    <a href="<?= e(admin_url('products.php?service=' . (int)$s['id'])) ?>" class="px-3.5 py-1.5 rounded-full text-xs font-bold no-underline <?= $filter_service === $s['id'] ? 'btn-glow text-[#ffffff]' : 'bg-white border border-slate-200 text-slate-600' ?>"><?= e($s['name']) ?></a>
    <?php endforeach; ?>
</div>

<!-- Bulk Actions -->
<div class="card p-4 mb-4 bg-slate-50 border-slate-200">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <input type="checkbox" id="select-all" class="rounded border-slate-300 text-gold-600 focus:ring-gold-500 w-4 h-4 cursor-pointer">
            <label for="select-all" class="text-sm font-bold text-slate-700 cursor-pointer">Select All</label>
            <span id="selected-count" class="text-xs text-slate-500 ml-2 hidden">(0 selected)</span>
        </div>
        <div class="flex items-center gap-2 flex-wrap" id="bulk-actions" style="display: none;">
            <button type="button" onclick="showBulkPricing()" class="btn-glow text-[#ffffff] px-3 py-1.5 rounded-lg text-xs font-bold shadow-glow"><i class="fas fa-tags mr-1"></i> Update Pricing</button>
            <button type="button" onclick="submitBulkAction('bulk_delete')" class="bg-rose-50 text-rose-600 border border-rose-200 px-3 py-1.5 rounded-lg text-xs font-bold hover:bg-rose-100"><i class="fas fa-trash-alt mr-1"></i> Delete Selected</button>
        </div>
    </div>
</div>

<!-- Bulk Pricing Modal (Hidden) -->
<div id="bulk-pricing-modal" class="hidden fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/40 backdrop-blur-sm p-4">
    <div class="glass-strong rounded-2xl p-5 w-full max-w-sm shadow-2xl relative animate-fade-in">
        <button type="button" onclick="hideBulkPricing()" class="absolute top-3 right-3 w-8 h-8 flex items-center justify-center rounded-full hover:bg-slate-100 text-slate-500 transition"><i class="fas fa-xmark"></i></button>
        <h3 class="font-display font-bold text-slate-800 text-lg mb-1"><i class="fas fa-tags text-gold-500 mr-2"></i>Bulk Update Pricing</h3>
        <p class="text-xs text-slate-500 mb-4">Update pricing rules for all selected products based on their provider cost.</p>
        
        <div class="space-y-3">
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Pricing Mode</label>
                <select id="bulk-mode" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm bg-slate-50">
                    <option value="markup_percent">Markup (%) on total cost</option>
                    <option value="profit_fixed">Fixed Profit (৳) added to cost</option>
                    <option value="price_fixed">Fixed Selling Price (৳) (Ignores cost)</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Value</label>
                <input type="number" id="bulk-value" step="0.01" value="10" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm bg-slate-50">
            </div>
            <div class="pt-2">
                <button type="button" onclick="submitBulkAction('bulk_update_price')" class="w-full btn-glow text-[#ffffff] py-2.5 rounded-xl font-bold text-sm shadow-glow">Apply to Selected Products</button>
            </div>
        </div>
    </div>
</div>

<!-- Search -->
<div class="card p-3 mb-3 flex items-center gap-2">
    <i class="fas fa-magnifying-glass text-gold-600"></i>
    <input type="text" id="prod-search" placeholder="Search packages / products... (name, game or tab)" class="w-full border-0 focus:ring-0 text-sm px-1 py-1.5" autocomplete="off">
    <span id="prod-search-count" class="text-xs text-slate-400 flex-shrink-0"></span>
</div>

<form id="bulk-form" method="POST" action="<?= e(admin_url('products.php')) ?>">
<input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
<input type="hidden" name="form_action" id="bulk-action-input" value="">
<input type="hidden" name="pricing_mode" id="bulk-mode-input" value="">
<input type="hidden" name="markup_value" id="bulk-value-input" value="">
<input type="hidden" name="filter_service" value="<?= (int)$filter_service ?>">
</form>

<!-- Products List -->
<div class="space-y-2" id="prod-list">
    <?php if (empty($products)): ?>
    <div class="card p-8 text-center text-slate-400">No products found — add as many packages as you like, there's no limit.</div>
    <?php endif; ?>
    <?php foreach ($products as $p): ?>
    <?php
        $cost_bdt_display = pricing_total_cost((float)($p['cost_usd'] ?? 0), (float)($p['dollar_rate'] ?? 0), (float)($p['gateway_fee'] ?? 0), (float)($p['other_cost'] ?? 0));
        $admin_package_label = sft_package_display_name((string)($p['service_name'] ?? ''), '', (string)($p['name'] ?? ''), (string)($p['provider_pack'] ?? ''));
    ?>
    <div class="card p-4 prod-row relative" id="prod-<?= (int)$p['id'] ?>" data-name="<?= e(mb_strtolower($admin_package_label . ' ' . $p['service_name'] . ' ' . ($p['group_label'] ?? ''))) ?>">
        <div class="absolute left-0 top-0 bottom-0 w-10 flex items-center justify-center">
            <input type="checkbox" name="product_ids[]" value="<?= (int)$p['id'] ?>" form="bulk-form" class="bulk-checkbox rounded border-slate-300 text-gold-600 focus:ring-gold-500 w-4 h-4 cursor-pointer">
        </div>
        <div class="flex justify-between items-center flex-wrap gap-3 pl-8">
            <div class="flex items-center gap-3 min-w-0">
                <?php if (!empty($p['image'])): ?>
                <img src="<?= e(img_src($p['image'], null, null, '../')) ?>" onerror="this.style.visibility='hidden'" class="w-11 h-11 rounded-lg object-cover flex-shrink-0">
                <?php else: ?>
                <div class="w-11 h-11 rounded-lg bg-slate-100 flex items-center justify-center flex-shrink-0"><i class="fas fa-box text-slate-400"></i></div>
                <?php endif; ?>
                <div class="min-w-0">
                    <p class="font-semibold text-slate-800 truncate"><?= e($admin_package_label) ?> <?php if (!empty($p['group_label'])): ?><span class="ml-1 inline-block text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-50 text-amber-700"><?= e($p['group_label']) ?></span><?php endif; ?></p>
                    <p class="text-xs text-slate-400"><?= e($p['service_name']) ?> &middot; <?= $p['status'] ? '<span class="badge-pill on"><span class="badge-dot"></span>Active</span>' : '<span class="badge-pill off"><span class="badge-dot"></span>Inactive</span>' ?></p>
                    <p class="text-[11px] text-slate-400 mt-1">Provider: <?= e($p['provider_name'] ?? 'manual') ?><?php if (isset($p['cost_usd'])): ?> &middot; Cost $<?= number_format((float)$p['cost_usd'], 4) ?> × <?= number_format((float)($p['dollar_rate'] ?? 0), 2) ?> = ৳<?= number_format($cost_bdt_display, 2) ?><?php endif; ?></p>
                    <p class="text-[11px] text-slate-400 mt-1">Needs: <?php
                        $needs = [];
                        if (!empty($p['requires_user_id'])) $needs[] = e($p['user_id_label'] ?: 'Player ID / UID');
                        if (!empty($p['requires_server_id'])) $needs[] = e($p['server_id_label'] ?: 'Server / Zone ID');
                        if (!empty($p['requires_char_name'])) $needs[] = e($p['char_name_label'] ?: 'Character Name');
                        echo $needs ? implode(', ', $needs) : 'Nothing (voucher / subscription style)';
                    ?></p>
                </div>
            </div>
            <div class="flex items-center gap-2 flex-wrap flex-shrink-0">
                <!-- Quick Edit Price -->
                <form method="POST" action="<?= e(admin_url('products.php')) ?>" class="flex items-center gap-1">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="form_action" value="edit_price">
                    <input type="hidden" name="product_id" value="<?= $p['id'] ?>">
                    <input type="hidden" name="filter_service" value="<?= $filter_service ?>">
                    <input type="number" name="price" value="<?= $p['price'] ?>" step="0.01" min="1" class="w-20 border border-slate-200 rounded-lg px-2 py-1.5 text-sm text-right">
                    <button type="submit" class="text-xs bg-sapphire-50 text-sapphire-600 px-2.5 py-1.5 rounded-lg font-semibold hover:bg-sapphire-100 transition" style="background:#ecfdf5;color:#f59e0b;">Save</button>
                </form>
                <button type="button" onclick='editProduct(<?= json_encode([
                    "id" => (int)$p["id"], "name" => $p["name"], "service_id" => (int)$p["service_id"],
                    "price" => $p["price"], "sort_order" => (int)$p["sort_order"],
                    "group_label" => $p["group_label"] ?? "",
                    "requires_user_id" => (int)($p["requires_user_id"] ?? 1),
                    "requires_server_id" => (int)($p["requires_server_id"] ?? 0),
                    "requires_char_name" => (int)($p["requires_char_name"] ?? 0),
                    "user_id_label" => $p["user_id_label"] ?? "", "user_id_placeholder" => $p["user_id_placeholder"] ?? "",
                    "server_id_label" => $p["server_id_label"] ?? "", "server_id_placeholder" => $p["server_id_placeholder"] ?? "",
                    "char_name_label" => $p["char_name_label"] ?? "", "char_name_placeholder" => $p["char_name_placeholder"] ?? "",
                    "image" => img_src($p["image"] ?? null, null, null, '../') ?: ""
                ]) ?>)' class="text-xs px-2.5 py-1.5 rounded-lg font-semibold transition" style="background:#ecfdf5;color:#047857;">Edit</button>
                <form method="POST" action="<?= e(admin_url('products.php')) ?>" class="inline">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="form_action" value="toggle">
                    <input type="hidden" name="product_id" value="<?= $p['id'] ?>">
                    <input type="hidden" name="filter_service" value="<?= $filter_service ?>">
                    <button type="submit" class="text-xs bg-amber-50 text-amber-600 px-2.5 py-1.5 rounded-lg font-semibold hover:bg-amber-100 transition"><?= $p['status'] ? 'Off' : 'On' ?></button>
                </form>
                <form method="POST" action="<?= e(admin_url('products.php')) ?>" class="inline" onsubmit="return confirm('Delete this product?')">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="form_action" value="delete">
                    <input type="hidden" name="product_id" value="<?= $p['id'] ?>">
                    <input type="hidden" name="filter_service" value="<?= $filter_service ?>">
                    <button type="submit" class="text-xs bg-rose-50 text-rose-600 px-2.5 py-1.5 rounded-lg font-semibold hover:bg-rose-100 transition">Del</button>
                </form>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Edit Modal -->
<div id="editModal" class="fixed inset-0 bg-black/50 z-50 hidden items-center justify-center p-4">
    <div class="card w-full max-w-md p-5 max-h-[90vh] overflow-y-auto">
        <h3 class="font-display font-bold text-slate-800 mb-4">Edit Product</h3>
        <form method="POST" action="<?= e(admin_url('products.php')) ?>" enctype="multipart/form-data" class="space-y-3">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="form_action" value="edit">
            <input type="hidden" name="product_id" id="edit-prod-id">
            <div class="flex items-center gap-3">
                <img id="edit-prod-preview" src="" class="w-14 h-14 rounded-xl object-cover bg-slate-100 flex-shrink-0">
                <div class="flex-1">
                    <label class="block text-xs font-bold text-slate-500 mb-1 uppercase tracking-wide">Replace Image (optional)</label>
                    <input type="file" name="image" accept="image/png,image/jpeg,image/webp,image/gif" class="w-full text-xs border border-dashed border-slate-300 rounded-lg px-2 py-1.5 mb-1.5">
                    <input type="url" name="image_url" placeholder="or paste image link (https://...jpg)" class="w-full border border-slate-200 rounded-lg px-2 py-1.5 text-xs">
                </div>
            </div>
            <select name="service_id" id="edit-prod-service" required class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
                <?php foreach ($services as $s): ?>
                <option value="<?= $s['id'] ?>"><?= e($s['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="name" id="edit-prod-name" required placeholder="Package Name" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <input type="text" name="group_label" id="edit-prod-group" placeholder="Tab / Group Label (e.g. Weekly)" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <input type="number" name="price" id="edit-prod-price" step="0.01" min="1" required placeholder="Price" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <input type="number" name="sort_order" id="edit-prod-sort" placeholder="Sort Order" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <div class="rounded-xl border border-slate-200 p-3">
                <p class="text-xs font-bold text-slate-500 mb-2 uppercase tracking-wide">Account Info Required at Checkout</p>
                <div class="grid sm:grid-cols-3 gap-2 mb-2">
                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-600 bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-2">
                        <input type="checkbox" name="requires_user_id" id="edit-prod-req-user" value="1" class="w-4 h-4">Player ID / UID
                    </label>
                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-600 bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-2">
                        <input type="checkbox" name="requires_server_id" id="edit-prod-req-server" value="1" class="w-4 h-4">Server / Zone ID
                    </label>
                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-600 bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-2">
                        <input type="checkbox" name="requires_char_name" id="edit-prod-req-char" value="1" class="w-4 h-4">Character Name
                    </label>
                </div>
                <details class="text-xs">
                    <summary class="cursor-pointer font-semibold text-amber-700">Customize field labels (optional)</summary>
                    <div class="grid sm:grid-cols-2 gap-2 mt-2">
                        <input type="text" name="user_id_label" id="edit-prod-user-label" placeholder="Label, e.g. Telegram Username" class="border border-slate-200 rounded-lg px-2.5 py-2 text-xs">
                        <input type="text" name="user_id_placeholder" id="edit-prod-user-ph" placeholder="Placeholder, e.g. @username" class="border border-slate-200 rounded-lg px-2.5 py-2 text-xs">
                        <input type="text" name="server_id_label" id="edit-prod-server-label" placeholder="Server field label" class="border border-slate-200 rounded-lg px-2.5 py-2 text-xs">
                        <input type="text" name="server_id_placeholder" id="edit-prod-server-ph" placeholder="Server field placeholder" class="border border-slate-200 rounded-lg px-2.5 py-2 text-xs">
                        <input type="text" name="char_name_label" id="edit-prod-char-label" placeholder="Character field label" class="border border-slate-200 rounded-lg px-2.5 py-2 text-xs">
                        <input type="text" name="char_name_placeholder" id="edit-prod-char-ph" placeholder="Character field placeholder" class="border border-slate-200 rounded-lg px-2.5 py-2 text-xs">
                    </div>
                </details>
            </div>
            <div class="flex gap-2 pt-1">
                <button type="button" onclick="closeProdModal()" class="flex-1 bg-slate-100 text-slate-600 py-2.5 rounded-xl text-sm font-semibold">Cancel</button>
                <button type="submit" class="flex-1 btn-glow text-[#ffffff] py-2.5 rounded-xl text-sm font-semibold">Save Changes</button>
            </div>
        </form>
    </div>
</div>
<script>
function editProduct(p) {
    document.getElementById('edit-prod-id').value = p.id;
    document.getElementById('edit-prod-service').value = p.service_id;
    document.getElementById('edit-prod-name').value = p.name;
    document.getElementById('edit-prod-group').value = p.group_label || '';
    document.getElementById('edit-prod-price').value = p.price;
    document.getElementById('edit-prod-sort').value = p.sort_order;
    document.getElementById('edit-prod-preview').src = p.image || '';
    document.getElementById('edit-prod-req-user').checked = !!p.requires_user_id;
    document.getElementById('edit-prod-req-server').checked = !!p.requires_server_id;
    document.getElementById('edit-prod-req-char').checked = !!p.requires_char_name;
    document.getElementById('edit-prod-user-label').value = p.user_id_label || '';
    document.getElementById('edit-prod-user-ph').value = p.user_id_placeholder || '';
    document.getElementById('edit-prod-server-label').value = p.server_id_label || '';
    document.getElementById('edit-prod-server-ph').value = p.server_id_placeholder || '';
    document.getElementById('edit-prod-char-label').value = p.char_name_label || '';
    document.getElementById('edit-prod-char-ph').value = p.char_name_placeholder || '';
    document.getElementById('editModal').classList.remove('hidden');
    document.getElementById('editModal').classList.add('flex');
}
function closeProdModal() {
    document.getElementById('editModal').classList.add('hidden');
    document.getElementById('editModal').classList.remove('flex');
}
// Auto-tick the account-info checkboxes on the Add form from the selected
// game's category defaults, so the operator rarely needs to touch them.
(function() {
    var addSelect = document.getElementById('add-prod-service');
    if (!addSelect) return;
    addSelect.addEventListener('change', function() {
        var opt = addSelect.options[addSelect.selectedIndex];
        if (!opt || !opt.value) return;
        var form = addSelect.closest('form');
        var u = form.querySelector('[name="requires_user_id"]');
        var s = form.querySelector('[name="requires_server_id"]');
        var c = form.querySelector('[name="requires_char_name"]');
        if (u) u.checked = opt.getAttribute('data-req-user') === '1';
        if (s) s.checked = opt.getAttribute('data-req-server') === '1';
        if (c) c.checked = opt.getAttribute('data-req-char') === '1';
    });
})();
// Bulk Actions Logic
function updateBulkActions() {
    const checked = document.querySelectorAll('.bulk-checkbox:checked');
    const count = checked.length;
    const actions = document.getElementById('bulk-actions');
    const countLabel = document.getElementById('selected-count');
    
    if (count > 0) {
        actions.style.display = 'flex';
        countLabel.textContent = `(${count} selected)`;
        countLabel.classList.remove('hidden');
    } else {
        actions.style.display = 'none';
        countLabel.classList.add('hidden');
    }
}

document.getElementById('select-all')?.addEventListener('change', function(e) {
    document.querySelectorAll('.bulk-checkbox').forEach(cb => {
        if(cb.closest('.prod-row').style.display !== 'none') {
            cb.checked = e.target.checked;
        }
    });
    updateBulkActions();
});

document.querySelectorAll('.bulk-checkbox').forEach(cb => {
    cb.addEventListener('change', updateBulkActions);
});

function showBulkPricing() {
    document.getElementById('bulk-pricing-modal').classList.remove('hidden');
}

function hideBulkPricing() {
    document.getElementById('bulk-pricing-modal').classList.add('hidden');
}

function submitBulkAction(action) {
    const checked = document.querySelectorAll('.bulk-checkbox:checked');
    if (checked.length === 0) {
        Swal.fire('Error', 'Please select at least one product', 'error');
        return;
    }
    
    document.getElementById('bulk-action-input').value = action;
    
    if (action === 'bulk_update_price') {
        document.getElementById('bulk-mode-input').value = document.getElementById('bulk-mode').value;
        document.getElementById('bulk-value-input').value = document.getElementById('bulk-value').value;
        document.getElementById('bulk-form').submit();
    } else if (action === 'bulk_delete') {
        Swal.fire({
            title: 'Are you sure?',
            text: `Delete ${checked.length} selected products?`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#ef4444',
            confirmButtonText: 'Yes, delete them'
        }).then((result) => {
            if (result.isConfirmed) {
                document.getElementById('bulk-form').submit();
            }
        });
    }
}

// Instant client-side search — no reload, filters the product cards as you type.
(function() {
    var input = document.getElementById('prod-search');
    var countEl = document.getElementById('prod-search-count');
    if (!input) return;
    var rows = Array.prototype.slice.call(document.querySelectorAll('#prod-list .prod-row'));
    function applyFilter() {
        var q = input.value.trim().toLowerCase();
        var shown = 0;
        rows.forEach(function(row) {
            var match = !q || (row.getAttribute('data-name') || '').indexOf(q) !== -1;
            row.style.display = match ? '' : 'none';
            if (match) shown++;
        });
        countEl.textContent = q ? (shown + ' / ' + rows.length + ' matched') : '';
    }
    input.addEventListener('input', applyFilter);
})();
</script>

<?php require 'includes/admin_footer.php'; ?>
