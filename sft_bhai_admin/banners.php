<?php
require '../config.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['form_action'] ?? '';

    if ($action === 'add') {
        $title = trim($_POST['title'] ?? '');
        $link_url = trim($_POST['link_url'] ?? '');
        $sort = (int)($_POST['sort_order'] ?? 0);

        $image = resolve_image_input('image', 'image_url', 'banners');
        if ($image === false) {
            flash_set('error', 'Banner image failed. Use a JPG/PNG/WEBP file under 5MB, or a valid image link (https://...).');
            redirect('banners.php');
        }
        if (!$image) {
            flash_set('error', 'Please upload a banner image or paste an image link.');
            redirect('banners.php');
        }
        $stmt = db()->prepare("INSERT INTO banners (title, image, link_url, sort_order, status) VALUES (?, ?, ?, ?, 1)");
        $stmt->execute([$title, $image, $link_url ?: null, $sort]);
        flash_set('success', 'Banner added!');
    } elseif ($action === 'edit') {
        $id = (int)($_POST['banner_id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $link_url = trim($_POST['link_url'] ?? '');
        $sort = (int)($_POST['sort_order'] ?? 0);

        $image = resolve_image_input('image', 'image_url', 'banners');
        if ($image === false) {
            flash_set('error', 'Banner image failed. Use a JPG/PNG/WEBP file under 5MB, or a valid image link (https://...).');
            redirect('banners.php');
        }
        if ($id) {
            if ($image) {
                $stmt = db()->prepare("SELECT image FROM banners WHERE id = ?");
                $stmt->execute([$id]);
                delete_uploaded_image($stmt->fetchColumn() ?: null);
                $stmt = db()->prepare("UPDATE banners SET title=?, image=?, link_url=?, sort_order=? WHERE id=?");
                $stmt->execute([$title, $image, $link_url ?: null, $sort, $id]);
            } else {
                $stmt = db()->prepare("UPDATE banners SET title=?, link_url=?, sort_order=? WHERE id=?");
                $stmt->execute([$title, $link_url ?: null, $sort, $id]);
            }
            flash_set('success', 'Banner updated!');
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['banner_id'] ?? 0);
        $stmt = db()->prepare("SELECT image FROM banners WHERE id = ?");
        $stmt->execute([$id]);
        $img = $stmt->fetchColumn();
        $stmt = db()->prepare("DELETE FROM banners WHERE id = ?");
        $stmt->execute([$id]);
        delete_uploaded_image($img ?: null);
        flash_set('success', 'Banner deleted!');
    } elseif ($action === 'toggle') {
        $id = (int)($_POST['banner_id'] ?? 0);
        $stmt = db()->prepare("UPDATE banners SET status = IF(status=1, 0, 1) WHERE id = ?");
        $stmt->execute([$id]);
        flash_set('success', 'Status updated!');
    }
    redirect('banners.php');
}

$banners = db()->query("SELECT * FROM banners ORDER BY sort_order ASC, id DESC")->fetchAll();

$page_title = 'Banners';
$page_icon = 'fa-images';
require 'includes/admin_header.php';
?>

<div class="card p-4 mb-5 bg-blue-50 border-blue-100 text-blue-700 text-sm flex items-center gap-2">
    <i class="fas fa-circle-info"></i> These banners appear as an auto-rotating slider at the top of the homepage. For best results use a 16:8 landscape image (e.g. 1200×600px).
</div>

<!-- Add Banner -->
<div class="card p-5 mb-5">
    <h3 class="font-display font-bold text-slate-800 mb-4 flex items-center gap-2"><i class="fas fa-circle-plus text-gold-600"></i> Add New Banner</h3>
    <form method="POST" enctype="multipart/form-data" class="space-y-3">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="form_action" value="add">
        <input type="text" name="title" placeholder="Banner Title (optional, shown over the image)" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <div>
            <label class="block text-xs font-bold text-slate-500 mb-1.5 uppercase tracking-wide">Banner Image</label>
            <div class="grid sm:grid-cols-2 gap-2">
                <input type="file" name="image" accept="image/png,image/jpeg,image/webp,image/gif" class="w-full text-sm border border-dashed border-slate-300 rounded-xl px-3 py-2.5 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-amber-50 file:text-amber-700 file:text-xs file:font-bold">
                <input type="url" name="image_url" placeholder="or paste image link (https://...jpg)" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            </div>
            <p class="text-[11px] text-slate-400 mt-1">Upload a file OR paste an image/JPG link — if both are filled, the uploaded file is used.</p>
        </div>
        <input type="url" name="link_url" placeholder="Link when tapped (optional, e.g. a promo game page)" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <div class="flex gap-3">
            <input type="number" name="sort_order" value="0" placeholder="Sort Order" class="w-32 border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <button type="submit" class="btn-glow text-[#ffffff] px-6 py-2.5 rounded-xl text-sm font-semibold">Add Banner</button>
        </div>
    </form>
</div>

<!-- Banners List -->
<div class="space-y-3">
    <?php if (empty($banners)): ?>
    <div class="card p-8 text-center text-slate-400">No banners yet — add up to as many as you like, three works great for the homepage slider.</div>
    <?php endif; ?>
    <?php foreach ($banners as $b): ?>
    <div class="card p-3 flex items-center gap-3">
        <img src="<?= e(admin_image_url($b['image']) ?? '') ?>" class="w-24 h-14 rounded-lg object-cover flex-shrink-0" onerror="this.style.opacity='.35'">
        <div class="min-w-0 flex-1">
            <p class="font-semibold text-slate-800 truncate"><?= e($b['title'] ?: 'Untitled banner') ?></p>
            <p class="text-xs text-slate-400 truncate"><?= $b['link_url'] ? e($b['link_url']) : 'No link' ?> &middot; Sort: <?= (int)$b['sort_order'] ?> &middot; <?= $b['status'] ? '<span class="badge-pill on"><span class="badge-dot"></span>Active</span>' : '<span class="badge-pill off"><span class="badge-dot"></span>Inactive</span>' ?></p>
        </div>
        <div class="flex gap-2 flex-shrink-0">
            <button type="button" onclick='editBanner(<?= json_encode([
                "id" => (int)$b["id"], "title" => $b["title"], "link_url" => $b["link_url"],
                "sort_order" => (int)$b["sort_order"], "image" => admin_image_url($b["image"])
            ]) ?>)' class="text-xs px-3 py-1.5 rounded-lg font-semibold transition" style="background:#ecfdf5;color:#047857;">Edit</button>
            <form method="POST" class="inline">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="form_action" value="toggle">
                <input type="hidden" name="banner_id" value="<?= $b['id'] ?>">
                <button type="submit" class="text-xs bg-amber-50 text-amber-600 px-3 py-1.5 rounded-lg font-semibold hover:bg-amber-100 transition"><?= $b['status'] ? 'Off' : 'On' ?></button>
            </form>
            <form method="POST" class="inline" onsubmit="return confirm('Delete this banner?')">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="form_action" value="delete">
                <input type="hidden" name="banner_id" value="<?= $b['id'] ?>">
                <button type="submit" class="text-xs bg-rose-50 text-rose-600 px-3 py-1.5 rounded-lg font-semibold hover:bg-rose-100 transition">Del</button>
            </form>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Edit Modal -->
<div id="editModal" class="fixed inset-0 bg-black/50 z-50 hidden items-center justify-center p-4">
    <div class="card w-full max-w-md p-5 max-h-[90vh] overflow-y-auto">
        <h3 class="font-display font-bold text-slate-800 mb-4">Edit Banner</h3>
        <form method="POST" enctype="multipart/form-data" class="space-y-3">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="form_action" value="edit">
            <input type="hidden" name="banner_id" id="edit-ban-id">
            <img id="edit-ban-preview" src="" class="w-full h-28 rounded-xl object-cover bg-slate-100">
            <input type="text" name="title" id="edit-ban-title" placeholder="Banner Title" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1 uppercase tracking-wide">Replace Image (optional)</label>
                <input type="file" name="image" accept="image/png,image/jpeg,image/webp,image/gif" class="w-full text-xs border border-dashed border-slate-300 rounded-lg px-2 py-1.5 mb-1.5">
                <input type="url" name="image_url" placeholder="or paste image link" class="w-full border border-slate-200 rounded-lg px-2 py-1.5 text-xs">
            </div>
            <input type="url" name="link_url" id="edit-ban-link" placeholder="Link when tapped (optional)" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <input type="number" name="sort_order" id="edit-ban-sort" placeholder="Sort Order" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <div class="flex gap-2 pt-1">
                <button type="button" onclick="closeBanModal()" class="flex-1 bg-slate-100 text-slate-600 py-2.5 rounded-xl text-sm font-semibold">Cancel</button>
                <button type="submit" class="flex-1 btn-glow text-[#ffffff] py-2.5 rounded-xl text-sm font-semibold">Save Changes</button>
            </div>
        </form>
    </div>
</div>
<script>
function editBanner(b) {
    document.getElementById('edit-ban-id').value = b.id;
    document.getElementById('edit-ban-title').value = b.title || '';
    document.getElementById('edit-ban-link').value = b.link_url || '';
    document.getElementById('edit-ban-sort').value = b.sort_order;
    document.getElementById('edit-ban-preview').src = b.image || '';
    document.getElementById('editModal').classList.remove('hidden');
    document.getElementById('editModal').classList.add('flex');
}
function closeBanModal() {
    document.getElementById('editModal').classList.add('hidden');
    document.getElementById('editModal').classList.remove('flex');
}
</script>

<?php require 'includes/admin_footer.php'; ?>
