<?php
require '../config.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['form_action'] ?? '';

    if ($action === 'add') {
        $title = trim((string)($_POST['title'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $video_url = trim((string)($_POST['video_url'] ?? ''));
        $sort_order = (int)($_POST['sort_order'] ?? 0);
        if ($video_url !== '' && !preg_match('#^https?://#i', $video_url)) $video_url = '';
        if ($video_url !== '') $video_url = tutorial_resolve_short_url($video_url);
        if ($title !== '' && $video_url !== '') {
            db()->prepare("INSERT INTO tutorials (title, description, video_url, sort_order, status) VALUES (?,?,?,?,1)")
                ->execute([$title, $description, $video_url, $sort_order]);
            flash_set('success', 'Tutorial video added.');
        } else {
            flash_set('error', 'Title and a valid video link (starting with https://) are required.');
        }
    } elseif ($action === 'edit') {
        $id = (int)($_POST['tutorial_id'] ?? 0);
        $title = trim((string)($_POST['title'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $video_url = trim((string)($_POST['video_url'] ?? ''));
        $sort_order = (int)($_POST['sort_order'] ?? 0);
        if ($video_url !== '' && !preg_match('#^https?://#i', $video_url)) $video_url = '';
        if ($video_url !== '') $video_url = tutorial_resolve_short_url($video_url);
        if ($id > 0 && $title !== '' && $video_url !== '') {
            db()->prepare("UPDATE tutorials SET title=?, description=?, video_url=?, sort_order=? WHERE id=?")
                ->execute([$title, $description, $video_url, $sort_order, $id]);
            flash_set('success', 'Tutorial video updated.');
        }
    } elseif ($action === 'toggle') {
        db()->prepare("UPDATE tutorials SET status = IF(status=1,0,1) WHERE id=?")->execute([(int)($_POST['tutorial_id'] ?? 0)]);
        flash_set('success', 'Tutorial status updated.');
    } elseif ($action === 'delete') {
        db()->prepare("DELETE FROM tutorials WHERE id=?")->execute([(int)($_POST['tutorial_id'] ?? 0)]);
        flash_set('success', 'Tutorial deleted.');
    }
    redirect('tutorials.php');
}

$tutorials = db()->query("SELECT * FROM tutorials ORDER BY sort_order ASC, id DESC")->fetchAll();

$page_title = 'Tutorials';
$page_icon = 'fa-circle-play';
require 'includes/admin_header.php';
?>

<style>
    .tutorial-video-frame { position: relative; width: 100%; padding-top: 56.25%; border-radius: 14px; overflow: hidden; background: #0f172a; }
    .tutorial-video-frame iframe, .tutorial-video-frame video { position: absolute; inset: 0; width: 100%; height: 100%; border: 0; }
    .tutorial-video-tall { width: 100%; max-width: 325px; margin: 0 auto; height: 620px; border-radius: 14px; overflow: hidden; background: #0f172a; }
    .tutorial-video-tall iframe { width: 100%; height: 100%; border: 0; }
    .tutorial-video-fallback { display:flex; align-items:center; gap:8px; justify-content:center; padding:14px; border-radius:12px; background:var(--pc,#0f172a); color:#fff; font-weight:700; font-size:13px; text-decoration:none; }
    .plat-chip { display:inline-flex; align-items:center; gap:5px; font-size:10px; font-weight:800; padding:3px 9px; border-radius:999px; color:#fff; }
    .plat-pick { display:flex; gap:8px; flex-wrap:wrap; margin-bottom:12px; }
    .plat-pick span { display:inline-flex; align-items:center; gap:6px; padding:6px 12px; border-radius:999px; font-size:11px; font-weight:700; border:1px solid #e2e8f0; color:#475569; background:#fff; }
</style>

<div class="card p-5 mb-5">
    <h3 class="font-display font-bold text-slate-800 mb-1 flex items-center gap-2"><i class="fas fa-circle-play text-rose-500"></i> Add Video Tutorial</h3>
    <div class="plat-pick">
        <span><i class="fab fa-youtube" style="color:#ff0033"></i> YouTube</span>
        <span><i class="fab fa-facebook" style="color:#1877f2"></i> Facebook</span>
        <span><i class="fab fa-tiktok" style="color:#111827"></i> TikTok</span>
        <span><i class="fas fa-film" style="color:#059669"></i> .mp4 link</span>
    </div>
    <p class="text-xs text-slate-400 mb-4">Paste a YouTube, Facebook, or TikTok video link — it'll embed automatically on the Tutorials page. Any other link works too, shown as a "Watch Video" button.</p>
    <form method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-2">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="form_action" value="add">
        <input type="text" name="title" required placeholder="Title e.g. How to Add Money" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <input type="number" name="sort_order" placeholder="Sort order (lower shows first)" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <input type="url" name="video_url" required placeholder="https://youtube.com/watch?v=... or facebook.com/.../videos/... or tiktok.com/@.../video/..." class="sm:col-span-2 border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <textarea name="description" placeholder="Short description (optional)" rows="2" class="sm:col-span-2 border border-slate-200 rounded-xl px-3 py-2.5 text-sm"></textarea>
        <button type="submit" class="sm:col-span-2 btn-glow text-[#ffffff] px-6 py-2.5 rounded-xl text-sm font-semibold">Add Tutorial</button>
    </form>
</div>

<div class="space-y-2">
    <?php if (empty($tutorials)): ?>
    <div class="card p-8 text-center text-slate-400">No video tutorials yet — add your first one above.</div>
    <?php endif; ?>
    <?php foreach ($tutorials as $t): ?>
    <div class="card p-4">
        <div class="flex justify-between items-start gap-3 flex-wrap">
            <div class="min-w-0">
                <?php $pm = tutorial_platform_meta(tutorial_video_platform((string)$t['video_url'])); ?>
                <p class="font-semibold text-slate-800"><span class="plat-chip mr-1.5" style="background:<?= e($pm['color']) ?>"><i class="<?= e($pm['icon']) ?>"></i> <?= e($pm['label']) ?></span><?= e($t['title']) ?></p>
                <p class="text-xs text-slate-400 mt-0.5 truncate max-w-xs"><?= e($t['video_url']) ?></p>
                <p class="text-xs text-slate-400 mt-0.5">Sort: <?= (int)$t['sort_order'] ?> &middot; <?= $t['status'] ? '<span class="badge-pill on"><span class="badge-dot"></span>Active</span>' : '<span class="badge-pill off"><span class="badge-dot"></span>Disabled</span>' ?></p>
            </div>
            <div class="flex gap-2 flex-shrink-0">
                <button type="button" class="text-xs bg-emerald-50 text-emerald-600 px-3 py-1.5 rounded-lg font-semibold hover:bg-emerald-100 transition" onclick="document.getElementById('prev-tut-<?= (int)$t['id'] ?>').classList.toggle('hidden')"><i class="fas fa-eye mr-1"></i>Preview</button>
                <button type="button" class="text-xs bg-sky-50 text-sky-600 px-3 py-1.5 rounded-lg font-semibold hover:bg-sky-100 transition" onclick="document.getElementById('edit-tut-<?= (int)$t['id'] ?>').classList.toggle('hidden')">Edit</button>
                <form method="POST" class="inline">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="form_action" value="toggle">
                    <input type="hidden" name="tutorial_id" value="<?= (int)$t['id'] ?>">
                    <button type="submit" class="text-xs bg-amber-50 text-amber-600 px-3 py-1.5 rounded-lg font-semibold hover:bg-amber-100 transition"><?= $t['status'] ? 'Disable' : 'Enable' ?></button>
                </form>
                <form method="POST" class="inline" onsubmit="return confirm('Delete this tutorial?')">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="form_action" value="delete">
                    <input type="hidden" name="tutorial_id" value="<?= (int)$t['id'] ?>">
                    <button type="submit" class="text-xs bg-rose-50 text-rose-600 px-3 py-1.5 rounded-lg font-semibold hover:bg-rose-100 transition">Delete</button>
                </form>
            </div>
        </div>
        <div id="prev-tut-<?= (int)$t['id'] ?>" class="hidden mt-3 pt-3 border-t border-slate-100"><?= tutorial_embed_html((string)$t['video_url']) ?></div>
        <form method="POST" id="edit-tut-<?= (int)$t['id'] ?>" class="hidden mt-3 pt-3 border-t border-slate-100 grid grid-cols-1 sm:grid-cols-2 gap-2">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="form_action" value="edit">
            <input type="hidden" name="tutorial_id" value="<?= (int)$t['id'] ?>">
            <input type="text" name="title" required value="<?= e($t['title']) ?>" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <input type="number" name="sort_order" value="<?= (int)$t['sort_order'] ?>" class="border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <input type="url" name="video_url" required value="<?= e($t['video_url']) ?>" class="sm:col-span-2 border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
            <textarea name="description" rows="2" class="sm:col-span-2 border border-slate-200 rounded-xl px-3 py-2.5 text-sm"><?= e($t['description']) ?></textarea>
            <button type="submit" class="sm:col-span-2 btn-glow text-[#ffffff] px-6 py-2.5 rounded-xl text-sm font-semibold">Save Changes</button>
        </form>
    </div>
    <?php endforeach; ?>
</div>

<?php require 'includes/admin_footer.php'; ?>
