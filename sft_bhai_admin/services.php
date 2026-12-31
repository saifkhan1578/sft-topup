<?php
require '../config.php';
require_admin();

// Fast admin image path: local uploads still go through the normal image
// validator, but a pasted HTTPS image is stored as an external source instead
// of blocking the Add Game request while the server downloads it.
function admin_service_image_input() {
    $uploaded = upload_image('image', 'services');
    if ($uploaded === false) return false;
    if ($uploaded !== null) return $uploaded;
    $url = trim((string)($_POST['image_url'] ?? ''));
    if ($url === '') return null;
    if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https://#i', $url)) return false;
    return $url;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['form_action'] ?? '';

    if ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        $category_id = (int)($_POST['category_id'] ?? 0);
        $description = trim($_POST['description'] ?? '');
        $sort = (int)($_POST['sort_order'] ?? 0);
        $requires_user_id = !empty($_POST['requires_user_id']) ? 1 : 0;
        $requires_server_id = !empty($_POST['requires_server_id']) ? 1 : 0;
        $requires_char_name = !empty($_POST['requires_char_name']) ? 1 : 0;

        if ($name && $category_id) {
            $image = admin_service_image_input();
            if ($image === false) {
                flash_set('error', 'Image upload failed. Use a JPG/PNG/WEBP/GIF file under 5MB, or a valid image link (https://...).');
                redirect('services.php');
            }
            $stmt = db()->prepare("INSERT INTO services (category_id, name, description, image, sort_order, status, requires_user_id, requires_server_id, requires_char_name) VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?)");
            $stmt->execute([$category_id, $name, $description, $image ?: '', $sort, $requires_user_id, $requires_server_id, $requires_char_name]);
            flash_set('success', 'Game added!');
        }
    } elseif ($action === 'edit') {
        $id = (int)($_POST['service_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $category_id = (int)($_POST['category_id'] ?? 0);
        $description = trim($_POST['description'] ?? '');
        $sort = (int)($_POST['sort_order'] ?? 0);
        $requires_user_id = !empty($_POST['requires_user_id']) ? 1 : 0;
        $requires_server_id = !empty($_POST['requires_server_id']) ? 1 : 0;
        $requires_char_name = !empty($_POST['requires_char_name']) ? 1 : 0;

        if ($id && $name && $category_id) {
            $image = admin_service_image_input();
            if ($image === false) {
                flash_set('error', 'Image upload failed. Use a JPG/PNG/WEBP/GIF file under 5MB, or a valid image link (https://...).');
                redirect('services.php');
            }
            $fields = "category_id=?, name=?, description=?, sort_order=?, requires_user_id=?, requires_server_id=?, requires_char_name=?";
            $params = [$category_id, $name, $description, $sort, $requires_user_id, $requires_server_id, $requires_char_name];
            if ($image) {
                $stmt = db()->prepare("SELECT image FROM services WHERE id = ?");
                $stmt->execute([$id]);
                delete_uploaded_image($stmt->fetchColumn() ?: null);
                $fields .= ", image=?";
                $params[] = $image;
            }
            $params[] = $id;
            $stmt = db()->prepare("UPDATE services SET $fields WHERE id=?");
            $stmt->execute($params);
            $applied_note = '';
            if (!empty($_POST['apply_to_products'])) {
                $final_image = $image ?: null;
                if (!$final_image) {
                    $stmt = db()->prepare("SELECT image FROM services WHERE id = ?");
                    $stmt->execute([$id]);
                    $final_image = $stmt->fetchColumn();
                }
                if ($final_image) {
                    $stmt = db()->prepare("UPDATE products SET image = ? WHERE service_id = ?");
                    $stmt->execute([$final_image, $id]);
                    $applied_note .= ' Image applied to ' . $stmt->rowCount() . ' package(s) too.';
                }
            }
            if (!empty($_POST['apply_fields_to_products'])) {
                $stmt = db()->prepare("UPDATE products SET requires_user_id=?, requires_server_id=?, requires_char_name=? WHERE service_id = ?");
                $stmt->execute([$requires_user_id, $requires_server_id, $requires_char_name, $id]);
                $applied_note .= ' Account-info settings applied to ' . $stmt->rowCount() . ' package(s) too.';
            }
            flash_set('success', 'Game updated!' . $applied_note);
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['service_id'] ?? 0);
        $stmt = db()->prepare("SELECT image FROM services WHERE id = ?");
        $stmt->execute([$id]);
        $img = $stmt->fetchColumn();
        $stmt = db()->prepare("DELETE FROM services WHERE id = ?");
        $stmt->execute([$id]);
        delete_uploaded_image($img ?: null);
        flash_set('success', 'Game deleted!');
    } elseif ($action === 'toggle') {
        $id = (int)($_POST['service_id'] ?? 0);
        $stmt = db()->prepare("UPDATE services SET status = IF(status=1, 0, 1) WHERE id = ?");
        $stmt->execute([$id]);
        flash_set('success', 'Status updated!');
    } elseif ($action === 'apply_image') {
        // Instantly copies this game's current icon/cover image onto every one of its
        // packages in a single query, so the operator doesn't have to upload the same
        // logo one-by-one for every package (e.g. Blood Strike's 10+ empty packages).
        $id = (int)($_POST['service_id'] ?? 0);
        $stmt = db()->prepare("SELECT image FROM services WHERE id = ?");
        $stmt->execute([$id]);
        $svc_image = $stmt->fetchColumn();
        if ($svc_image) {
            $stmt = db()->prepare("UPDATE products SET image = ? WHERE service_id = ?");
            $stmt->execute([$svc_image, $id]);
            flash_set('success', 'Applied this game\'s image to ' . $stmt->rowCount() . ' package(s).');
        } else {
            flash_set('error', 'This game has no image yet. Upload one first, then apply it.');
        }
    }
    $anchor = (in_array($action, ['edit', 'toggle', 'delete', 'apply_image'], true) && !empty($id)) ? ('#svc-' . (int)$id) : '';
    redirect('services.php' . $anchor);
}

$categories = db()->query("SELECT * FROM categories ORDER BY name")->fetchAll();
$services = db()->query("SELECT s.*, c.name as category_name FROM services s JOIN categories c ON c.id = s.category_id ORDER BY s.sort_order ASC, s.id DESC")->fetchAll();
require_once __DIR__ . '/includes/provider_tabs.php';
$pf = admin_provider_filter();
$pcounts = ['' => count($services), 'bay2game' => 0, 'freeunipin' => 0, 'zbrlike' => 0, 'manual' => 0];
foreach ($services as $__s) { $k = (string)($__s['provider_name'] ?? ''); $pcounts[$k === '' ? 'manual' : $k] = ($pcounts[$k === '' ? 'manual' : $k] ?? 0) + 1; }
$services = array_values(array_filter($services, fn($__s) => admin_provider_match($__s['provider_name'] ?? '', $pf)));

$page_title = 'Games / Services';
$page_icon = 'fa-gamepad';
require 'includes/admin_header.php';
?>
<?php admin_provider_tabs($pf, $pcounts, 'services.php'); ?>

<?php if (empty($categories)): ?>
<div class="card p-4 mb-5 bg-amber-50 border-amber-100 text-amber-700 text-sm flex items-center gap-2">
    <i class="fas fa-triangle-exclamation"></i> You need at least one category before adding a game. <a href="categories.php" class="font-bold underline">Add one here.</a>
</div>
<?php endif; ?>

<!-- Add Service -->
<div class="card p-5 mb-5">
    <h3 class="font-display font-bold text-slate-800 mb-4 flex items-center gap-2"><i class="fas fa-circle-plus text-gold-600"></i> Add New Game / Service</h3>
    <form method="POST" enctype="multipart/form-data" class="space-y-3" data-game-save>
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="form_action" value="add">
        <div class="grid sm:grid-cols-2 gap-3">
            <input type="text" name="name" required placeholder="Game Name (e.g. Free Fire)" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <select name="category_id" required class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
                <option value="">Select Category</option>
                <?php foreach ($categories as $cat): ?>
                <option value="<?= $cat['id'] ?>"><?= e($cat['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <input type="text" name="description" placeholder="Description (e.g. Diamond Top-up)" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <div class="rounded-xl border border-slate-200 p-3">
            <p class="text-xs font-bold text-slate-500 mb-2 uppercase tracking-wide">Default Account Info for New Packages</p>
            <div class="grid sm:grid-cols-3 gap-2">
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
            <p class="text-[11px] text-slate-400 mt-1.5">New packages under this game start with these fields. You can still override per-package in Products.</p>
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide">Game Icon / Cover Image</label>
            <div class="grid sm:grid-cols-2 gap-2">
                <input type="file" name="image" accept="image/png,image/jpeg,image/webp,image/gif" class="w-full text-sm border border-dashed border-slate-300 rounded-xl px-3 py-2.5 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-amber-50 file:text-amber-700 file:text-xs file:font-bold">
                <input type="url" name="image_url" placeholder="or paste image link (https://...jpg)" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            </div>
            <p class="text-[11px] text-slate-400 mt-1">Upload a file OR paste an HTTPS image link. Pasted links save instantly; if both are filled, the uploaded file is used.</p>
        </div>
        <div class="flex gap-3">
            <input type="number" name="sort_order" value="0" placeholder="Sort Order" class="w-32 border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <button type="submit" class="btn-glow text-[#ffffff] px-6 py-2.5 rounded-xl text-sm font-semibold">Add Game</button>
        </div>
    </form>
</div>

<!-- Search -->
<div class="card p-3 mb-3 flex items-center gap-2">
    <i class="fas fa-magnifying-glass text-gold-600"></i>
    <input type="text" id="svc-search" placeholder="Search games... (type name or category)" class="w-full border-0 focus:ring-0 text-sm px-1 py-1.5" autocomplete="off">
    <span id="svc-search-count" class="text-xs text-slate-400 flex-shrink-0"></span>
</div>

<!-- Services List -->
<div class="space-y-2" id="svc-list">
    <?php if (empty($services)): ?>
    <div class="card p-8 text-center text-slate-400">No games added yet — every game you add here shows up instantly on the site, no limit.</div>
    <?php endif; ?>
    <?php foreach ($services as $s): ?>
    <div class="card p-4 flex justify-between items-center flex-wrap gap-3 svc-row" id="svc-<?= (int)$s['id'] ?>" data-name="<?= e(mb_strtolower($s['name'] . ' ' . $s['category_name'])) ?>">
        <div class="flex items-center gap-3 min-w-0">
            <?php if ($s['image'] || !empty($s['provider_image']) || !empty($s['provider_game_code'])): ?>
            <img src="<?= e(img_src($s['image'], $s['provider_image'] ?? null, $s['provider_game_code'] ?? null, '../')) ?>" onerror="this.onerror=null;this.src='../assets/icon-192.png'" class="w-12 h-12 rounded-xl object-cover flex-shrink-0">
            <?php else: ?>
            <div class="w-12 h-12 rounded-xl grad-brand flex items-center justify-center flex-shrink-0"><i class="fas fa-gamepad text-[#ffffff]"></i></div>
            <?php endif; ?>
            <div class="min-w-0">
                <p class="font-semibold text-slate-800 truncate"><?= e($s['name']) ?></p>
                <p class="text-xs text-slate-400"><?= e($s['category_name']) ?> &middot; <?= $s['status'] ? '<span class="badge-pill on"><span class="badge-dot"></span>Active</span>' : '<span class="badge-pill off"><span class="badge-dot"></span>Inactive</span>' ?></p>
            </div>
        </div>
        <div class="flex gap-2 flex-shrink-0">
            <?php if ($s['image']): ?>
            <form method="POST" class="inline" onsubmit="return confirm('Copy this game\'s image onto every package under it? This will overwrite any package images already set.')">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="form_action" value="apply_image">
                <input type="hidden" name="service_id" value="<?= $s['id'] ?>">
                <button type="submit" class="text-xs px-3 py-1.5 rounded-lg font-semibold transition" style="background:#ecfdf5;color:#047857;"><i class="fas fa-clone mr-1"></i>Apply to All Packages</button>
            </form>
            <?php endif; ?>
            <button type="button" onclick='editService(<?= json_encode([
                "id" => (int)$s["id"], "name" => $s["name"], "category_id" => (int)$s["category_id"],
                "description" => $s["description"], "sort_order" => (int)$s["sort_order"],
                "requires_user_id" => (int)($s["requires_user_id"] ?? 1),
                "requires_server_id" => (int)($s["requires_server_id"] ?? 0),
                "requires_char_name" => (int)($s["requires_char_name"] ?? 0),
                "image" => img_src($s["image"], $s["provider_image"] ?? null, $s["provider_game_code"] ?? null, '../') ?: ""
            ]) ?>)' class="text-xs px-3 py-1.5 rounded-lg font-semibold transition" style="background:#ecfdf5;color:#f59e0b;">Edit</button>
            <form method="POST" class="inline">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="form_action" value="toggle">
                <input type="hidden" name="service_id" value="<?= $s['id'] ?>">
                <button type="submit" class="text-xs bg-amber-50 text-amber-600 px-3 py-1.5 rounded-lg font-semibold hover:bg-amber-100 transition"><?= $s['status'] ? 'Disable' : 'Enable' ?></button>
            </form>
            <form method="POST" class="inline" onsubmit="return confirm('Delete this game? Its products will also be removed.')">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="form_action" value="delete">
                <input type="hidden" name="service_id" value="<?= $s['id'] ?>">
                <button type="submit" class="text-xs bg-rose-50 text-rose-600 px-3 py-1.5 rounded-lg font-semibold hover:bg-rose-100 transition">Delete</button>
            </form>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Edit Modal -->
<div id="editModal" class="fixed inset-0 bg-black/50 z-50 hidden items-center justify-center p-4">
    <div class="card w-full max-w-md p-5 max-h-[90vh] overflow-y-auto">
        <h3 class="font-display font-bold text-slate-800 mb-4">Edit Game</h3>
        <form method="POST" enctype="multipart/form-data" class="space-y-3" data-game-save>
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="form_action" value="edit">
            <input type="hidden" name="service_id" id="edit-svc-id">
            <div class="flex items-center gap-3">
                <img id="edit-svc-preview" src="" class="w-14 h-14 rounded-xl object-cover bg-slate-100 flex-shrink-0">
                <div class="flex-1">
                    <label class="block text-xs font-bold text-slate-500 mb-1 uppercase tracking-wide">Replace Image (optional)</label>
                    <input type="file" name="image" accept="image/png,image/jpeg,image/webp,image/gif" class="w-full text-xs border border-dashed border-slate-300 rounded-lg px-2 py-1.5 mb-1.5">
                    <input type="url" name="image_url" placeholder="or paste image link" class="w-full border border-slate-200 rounded-lg px-2 py-1.5 text-xs">
                </div>
            </div>
            <input type="text" name="name" id="edit-svc-name" required placeholder="Game Name" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <select name="category_id" id="edit-svc-cat" required class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
                <?php foreach ($categories as $cat): ?>
                <option value="<?= $cat['id'] ?>"><?= e($cat['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="description" id="edit-svc-desc" placeholder="Description" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <input type="number" name="sort_order" id="edit-svc-sort" placeholder="Sort Order" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <div class="rounded-xl border border-slate-200 p-3">
                <p class="text-xs font-bold text-slate-500 mb-2 uppercase tracking-wide">Default Account Info for New Packages</p>
                <div class="grid sm:grid-cols-3 gap-2">
                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-600 bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-2">
                        <input type="checkbox" name="requires_user_id" id="edit-svc-req-user" value="1" class="w-4 h-4">Player ID / UID
                    </label>
                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-600 bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-2">
                        <input type="checkbox" name="requires_server_id" id="edit-svc-req-server" value="1" class="w-4 h-4">Server / Zone ID
                    </label>
                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-600 bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-2">
                        <input type="checkbox" name="requires_char_name" id="edit-svc-req-char" value="1" class="w-4 h-4">Character Name
                    </label>
                </div>
                <label class="flex items-center gap-2 text-xs font-semibold text-slate-600 mt-2">
                    <input type="checkbox" name="apply_fields_to_products" value="1" class="w-4 h-4">
                    Also apply these to every existing package under this game
                </label>
            </div>
            <label class="flex items-center gap-2 text-xs font-semibold text-slate-600 bg-amber-50 border border-amber-100 rounded-xl px-3 py-2.5">
                <input type="checkbox" name="apply_to_products" value="1" class="w-4 h-4">
                Also apply this image to all of this game's packages
            </label>
            <div class="flex gap-2 pt-1">
                <button type="button" onclick="closeSvcModal()" class="flex-1 bg-slate-100 text-slate-600 py-2.5 rounded-xl text-sm font-semibold">Cancel</button>
                <button type="submit" class="flex-1 btn-glow text-[#ffffff] py-2.5 rounded-xl text-sm font-semibold">Save Changes</button>
            </div>
        </form>
    </div>
</div>
<script>
document.querySelectorAll('form[data-game-save]').forEach(function(form) {
    form.addEventListener('submit', function() {
        var btn = form.querySelector('button[type="submit"]');
        if (!btn || btn.disabled) return;
        btn.disabled = true;
        btn.dataset.originalText = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i>Saving…';
    });
});
function editService(s) {
    document.getElementById('edit-svc-id').value = s.id;
    document.getElementById('edit-svc-name').value = s.name;
    document.getElementById('edit-svc-cat').value = s.category_id;
    document.getElementById('edit-svc-desc').value = s.description || '';
    document.getElementById('edit-svc-sort').value = s.sort_order;
    document.getElementById('edit-svc-preview').src = s.image || '';
    document.getElementById('edit-svc-req-user').checked = !!s.requires_user_id;
    document.getElementById('edit-svc-req-server').checked = !!s.requires_server_id;
    document.getElementById('edit-svc-req-char').checked = !!s.requires_char_name;
    var applyBox = document.querySelector('#editModal input[name="apply_to_products"]');
    if (applyBox) applyBox.checked = false;
    var applyFieldsBox = document.querySelector('#editModal input[name="apply_fields_to_products"]');
    if (applyFieldsBox) applyFieldsBox.checked = false;
    document.getElementById('editModal').classList.remove('hidden');
    document.getElementById('editModal').classList.add('flex');
}
function closeSvcModal() {
    document.getElementById('editModal').classList.add('hidden');
    document.getElementById('editModal').classList.remove('flex');
}
// Instant client-side search — no reload, filters the game cards as you type.
(function() {
    var input = document.getElementById('svc-search');
    var countEl = document.getElementById('svc-search-count');
    if (!input) return;
    var rows = Array.prototype.slice.call(document.querySelectorAll('#svc-list .svc-row'));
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
    // Preserve the search box's own scroll position; if we arrived via a
    // #svc-<id> anchor after saving, let the browser jump there natively.
})();
</script>

<?php require 'includes/admin_footer.php'; ?>
