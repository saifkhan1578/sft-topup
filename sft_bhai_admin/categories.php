<?php
require '../config.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['form_action'] ?? '';

    if ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        $sort = (int)($_POST['sort_order'] ?? 0);
        if ($name) {
            $stmt = db()->prepare("INSERT INTO categories (name, sort_order, status) VALUES (?, ?, 1)");
            $stmt->execute([$name, $sort]);
            flash_set('success', 'Category added!');
        }
    } elseif ($action === 'edit') {
        $id = (int)($_POST['cat_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $sort = (int)($_POST['sort_order'] ?? 0);
        if ($id && $name) {
            $stmt = db()->prepare("UPDATE categories SET name = ?, sort_order = ? WHERE id = ?");
            $stmt->execute([$name, $sort, $id]);
            flash_set('success', 'Category updated!');
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['cat_id'] ?? 0);
        $stmt = db()->prepare("DELETE FROM categories WHERE id = ?");
        $stmt->execute([$id]);
        flash_set('success', 'Category deleted!');
    } elseif ($action === 'toggle') {
        $id = (int)($_POST['cat_id'] ?? 0);
        $stmt = db()->prepare("UPDATE categories SET status = IF(status=1, 0, 1) WHERE id = ?");
        $stmt->execute([$id]);
        flash_set('success', 'Status updated!');
    }
    redirect('categories.php');
}

$categories = db()->query("SELECT * FROM categories ORDER BY sort_order ASC, id ASC")->fetchAll();

$page_title = 'Categories';
$page_icon = 'fa-layer-group';
require 'includes/admin_header.php';
?>

<!-- Add Category -->
<div class="card p-5 mb-5">
    <h3 class="font-display font-bold text-slate-800 mb-4 flex items-center gap-2"><i class="fas fa-circle-plus text-gold-600"></i> Add New Category</h3>
    <form method="POST" class="flex flex-col sm:flex-row gap-2">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="form_action" value="add">
        <input type="text" name="name" required placeholder="Category Name" class="flex-1 border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <input type="number" name="sort_order" value="0" placeholder="Sort" class="w-full sm:w-24 border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <button type="submit" class="btn-glow text-[#ffffff] px-6 py-2.5 rounded-xl text-sm font-semibold whitespace-nowrap">Add Category</button>
    </form>
</div>

<!-- Categories List -->
<div class="space-y-2">
    <?php if (empty($categories)): ?>
    <div class="card p-8 text-center text-slate-400">No categories yet — add your first one above.</div>
    <?php endif; ?>
    <?php foreach ($categories as $cat): ?>
    <div class="card p-4 flex justify-between items-center flex-wrap gap-3">
        <div>
            <p class="font-semibold text-slate-800"><?= e($cat['name']) ?></p>
            <p class="text-xs text-slate-400 mt-0.5">Sort: <?= $cat['sort_order'] ?> &middot; <?= $cat['status'] ? '<span class="badge-pill on"><span class="badge-dot"></span>Active</span>' : '<span class="badge-pill off"><span class="badge-dot"></span>Inactive</span>' ?></p>
        </div>
        <div class="flex gap-2">
            <button type="button" onclick="editCat(<?= (int)$cat['id'] ?>, '<?= e(addslashes($cat['name'])) ?>', <?= (int)$cat['sort_order'] ?>)" class="text-xs bg-sky-50 text-sky-600 px-3 py-1.5 rounded-lg font-semibold hover:bg-sky-100 transition">Edit</button>
            <form method="POST" class="inline">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="form_action" value="toggle">
                <input type="hidden" name="cat_id" value="<?= $cat['id'] ?>">
                <button type="submit" class="text-xs bg-amber-50 text-amber-600 px-3 py-1.5 rounded-lg font-semibold hover:bg-amber-100 transition"><?= $cat['status'] ? 'Disable' : 'Enable' ?></button>
            </form>
            <form method="POST" class="inline" onsubmit="return confirm('Delete this category? Its games will also be removed.')">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="form_action" value="delete">
                <input type="hidden" name="cat_id" value="<?= $cat['id'] ?>">
                <button type="submit" class="text-xs bg-rose-50 text-rose-600 px-3 py-1.5 rounded-lg font-semibold hover:bg-rose-100 transition">Delete</button>
            </form>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Edit Modal -->
<div id="editModal" class="fixed inset-0 bg-black/50 z-50 hidden items-center justify-center p-4">
    <div class="card w-full max-w-sm p-5">
        <h3 class="font-display font-bold text-slate-800 mb-4">Edit Category</h3>
        <form method="POST" class="space-y-3">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="form_action" value="edit">
            <input type="hidden" name="cat_id" id="edit-cat-id">
            <input type="text" name="name" id="edit-cat-name" required class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <input type="number" name="sort_order" id="edit-cat-sort" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm" placeholder="Sort Order">
            <div class="flex gap-2 pt-1">
                <button type="button" onclick="closeCatModal()" class="flex-1 bg-slate-100 text-slate-600 py-2.5 rounded-xl text-sm font-semibold">Cancel</button>
                <button type="submit" class="flex-1 btn-glow text-[#ffffff] py-2.5 rounded-xl text-sm font-semibold">Save</button>
            </div>
        </form>
    </div>
</div>
<script>
function editCat(id, name, sort) {
    document.getElementById('edit-cat-id').value = id;
    document.getElementById('edit-cat-name').value = name;
    document.getElementById('edit-cat-sort').value = sort;
    document.getElementById('editModal').classList.remove('hidden');
    document.getElementById('editModal').classList.add('flex');
}
function closeCatModal() {
    document.getElementById('editModal').classList.add('hidden');
    document.getElementById('editModal').classList.remove('flex');
}
</script>

<?php require 'includes/admin_footer.php'; ?>
