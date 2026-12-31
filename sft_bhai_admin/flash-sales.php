<?php
require '../config.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['form_action'] ?? '';
    try {

    if ($action === 'add') {
        $product_id = (int)($_POST['product_id'] ?? 0);
        if ($product_id <= 0 && preg_match('/#(\d+)\s*$/', (string)($_POST['product_id_search'] ?? ''), $m)) $product_id = (int)$m[1];
        $title = trim((string)($_POST['title'] ?? ''));
        $discount = round((float)($_POST['discount_percent'] ?? 0), 2);
        $starts_raw = trim((string)($_POST['starts_at'] ?? ''));
        $ends_raw = trim((string)($_POST['ends_at'] ?? ''));
        $starts_ts = $starts_raw !== '' ? strtotime($starts_raw) : time();
        $ends_ts = $ends_raw !== '' ? strtotime($ends_raw) : false;
        $starts = date('Y-m-d H:i:s', $starts_ts ?: time());
        $ends = $ends_ts ? date('Y-m-d H:i:s', $ends_ts) : null;

        $stmt = db()->prepare('SELECT id FROM products WHERE id=? AND status=1');
        $stmt->execute([$product_id]);
        if (!$stmt->fetch()) {
            flash_set('error', 'Pick a valid, active product from the list.');
        } elseif ($discount <= 0 || $discount >= 100) {
            flash_set('error', 'Discount must be between 1% and 99%.');
        } elseif (!$ends || strtotime($ends) <= strtotime($starts)) {
            flash_set('error', 'End time must be after start time.');
        } else {
            db()->prepare('INSERT INTO flash_sales (product_id, title, discount_percent, starts_at, ends_at, status) VALUES (?,?,?,?,?,1)')
                ->execute([$product_id, $title, $discount, $starts, $ends]);
            flash_set('success', 'Flash sale scheduled!');
        }
    } elseif ($action === 'toggle') {
        db()->prepare('UPDATE flash_sales SET status = IF(status=1,0,1) WHERE id=?')->execute([(int)($_POST['sale_id'] ?? 0)]);
        flash_set('success', 'Status updated.');
    } elseif ($action === 'delete') {
        db()->prepare('DELETE FROM flash_sales WHERE id=?')->execute([(int)($_POST['sale_id'] ?? 0)]);
        flash_set('success', 'Flash sale deleted.');
    } elseif ($action === 'end_now') {
        db()->prepare('UPDATE flash_sales SET ends_at=NOW() WHERE id=?')->execute([(int)($_POST['sale_id'] ?? 0)]);
        flash_set('success', 'Sale ended — price is back to normal immediately.');
    }
    } catch (Throwable $ex) {
        error_log('flash-sales admin error: ' . $ex->getMessage());
        flash_set('error', 'Could not save: ' . $ex->getMessage());
    }
    redirect('flash-sales.php');
}

$products = db()->query("SELECT p.id, p.price, p.provider_pack, p.name AS product_name, s.name AS service_name
    FROM products p JOIN services s ON s.id=p.service_id
    WHERE p.status=1 AND s.status=1 ORDER BY s.name, p.sort_order ASC, p.price ASC")->fetchAll();

$sales = db()->query("SELECT f.*, p.price AS list_price, p.provider_pack, p.name AS product_name, s.name AS service_name
    FROM flash_sales f JOIN products p ON p.id=f.product_id JOIN services s ON s.id=p.service_id
    ORDER BY f.ends_at DESC LIMIT 100")->fetchAll();

$page_title = 'Flash Sales';
$page_icon = 'fa-bolt';
require 'includes/admin_header.php';
?>
<style>
    .fs-row { position: relative; overflow: hidden; }
    .fs-row.is-live::before { content:'LIVE'; position:absolute; top:10px; right:-30px; transform:rotate(45deg); background:#dc2626; color:#fff; font-size:9px; font-weight:800; padding:2px 32px; }
</style>

<div class="card p-5 mb-5">
    <h3 class="font-display font-bold text-slate-800 mb-1 flex items-center gap-2"><i class="fas fa-bolt text-amber-500"></i> Schedule a Flash Sale</h3>
    <p class="text-xs text-slate-400 mb-4">The real price in Products is never changed — the discount is only calculated while the sale is running, so nothing gets stuck if you delete it early.</p>
    <form method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-2">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="form_action" value="add">
        <div class="sm:col-span-2">
            <label class="block text-xs font-bold text-slate-500 mb-1">Product</label>
            <input list="fs-products" name="product_id_search" id="fs-product-search" placeholder="Type to search a package…" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm" autocomplete="off">
            <input type="hidden" name="product_id" id="fs-product-id">
            <datalist id="fs-products">
                <?php foreach ($products as $p): $label = $p['service_name'] . ' — ' . ($p['provider_pack'] ?: $p['product_name']) . ' (৳' . number_format((float)$p['price'], 2) . ') #' . $p['id']; ?>
                <option data-id="<?= (int)$p['id'] ?>" value="<?= e($label) ?>"></option>
                <?php endforeach; ?>
            </datalist>
        </div>
        <input type="text" name="title" maxlength="120" placeholder="Sale name (optional, e.g. Eid Flash Sale)" class="sm:col-span-2 border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <div>
            <label class="block text-xs font-bold text-slate-500 mb-1">Discount %</label>
            <input type="number" name="discount_percent" min="1" max="99" step="0.1" required placeholder="e.g. 15" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        </div>
        <div></div>
        <div>
            <label class="block text-xs font-bold text-slate-500 mb-1">Starts</label>
            <input type="datetime-local" name="starts_at" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-500 mb-1">Ends</label>
            <input type="datetime-local" name="ends_at" required class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        </div>
        <button type="submit" class="sm:col-span-2 btn-glow text-[#ffffff] px-6 py-2.5 rounded-xl text-sm font-semibold"><i class="fas fa-bolt mr-1"></i> Schedule Sale</button>
    </form>
</div>

<div class="space-y-2">
    <?php if (empty($sales)): ?>
    <div class="card p-8 text-center text-slate-400">No flash sales yet.</div>
    <?php endif; ?>
    <?php foreach ($sales as $s):
        $is_live = (int)$s['status'] === 1 && strtotime($s['starts_at']) <= time() && strtotime($s['ends_at']) >= time();
        $sale_price = round((float)$s['list_price'] * (1 - ((float)$s['discount_percent'] / 100)), 2);
    ?>
    <div class="card p-4 fs-row <?= $is_live ? 'is-live' : '' ?>">
        <div class="flex justify-between items-start gap-3 mb-2">
            <div class="min-w-0">
                <p class="font-semibold text-slate-800 truncate"><?= e($s['service_name']) ?> — <?= e($s['provider_pack'] ?: $s['product_name']) ?></p>
                <p class="text-xs text-slate-400"><?= e($s['title'] ?: 'Flash Sale') ?> &middot; <?= date('d M, h:i A', strtotime($s['starts_at'])) ?> → <?= date('d M, h:i A', strtotime($s['ends_at'])) ?></p>
            </div>
            <span class="text-[10px] font-bold px-2.5 py-1 rounded-full <?= !$s['status'] ? 'bg-slate-100 text-slate-500' : ($is_live ? 'bg-rose-50 text-rose-600' : (strtotime($s['starts_at']) > time() ? 'bg-sky-50 text-sky-600' : 'bg-slate-100 text-slate-400')) ?>">
                <?= !$s['status'] ? 'Disabled' : ($is_live ? 'Live now' : (strtotime($s['starts_at']) > time() ? 'Upcoming' : 'Ended')) ?>
            </span>
        </div>
        <p class="text-sm mb-3"><span class="line-through text-slate-400">৳<?= number_format((float)$s['list_price'], 2) ?></span> <span class="font-bold text-emerald-600 ml-1">৳<?= number_format($sale_price, 2) ?></span> <span class="text-xs text-amber-600 font-bold ml-1">(-<?= rtrim(rtrim(number_format((float)$s['discount_percent'], 1), '0'), '.') ?>%)</span></p>
        <div class="flex gap-2 flex-wrap">
            <?php if ($is_live): ?>
            <form method="POST"><input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="form_action" value="end_now"><input type="hidden" name="sale_id" value="<?= (int)$s['id'] ?>">
                <button type="submit" class="text-xs bg-amber-50 text-amber-600 px-3 py-1.5 rounded-lg font-semibold hover:bg-amber-100 transition" onclick="return confirm('End this sale now?')">End Now</button></form>
            <?php endif; ?>
            <form method="POST"><input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="form_action" value="toggle"><input type="hidden" name="sale_id" value="<?= (int)$s['id'] ?>">
                <button type="submit" class="text-xs bg-sky-50 text-sky-600 px-3 py-1.5 rounded-lg font-semibold hover:bg-sky-100 transition"><?= $s['status'] ? 'Disable' : 'Enable' ?></button></form>
            <form method="POST" onsubmit="return confirm('Delete this flash sale?')"><input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="form_action" value="delete"><input type="hidden" name="sale_id" value="<?= (int)$s['id'] ?>">
                <button type="submit" class="text-xs bg-rose-50 text-rose-600 px-3 py-1.5 rounded-lg font-semibold hover:bg-rose-100 transition"><i class="fas fa-trash mr-1"></i>Delete</button></form>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<script>
(function(){
    var search = document.getElementById('fs-product-search');
    var hidden = document.getElementById('fs-product-id');
    var list = document.getElementById('fs-products');
    if (!search) return;
    var syncId = function(){
        var opts = list.querySelectorAll('option');
        for (var i = 0; i < opts.length; i++) {
            if (opts[i].value === search.value) { hidden.value = opts[i].getAttribute('data-id'); return; }
        }
        var m = search.value.match(/#(\d+)\s*$/);
        hidden.value = m ? m[1] : '';
    };
    search.addEventListener('input', syncId);
    search.addEventListener('change', syncId);
})();
</script>

<?php require 'includes/admin_footer.php'; ?>
