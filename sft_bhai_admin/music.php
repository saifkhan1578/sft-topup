<?php
require '../config.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['form_action'] ?? '';

    if ($action === 'add') {
        $title = trim((string)($_POST['title'] ?? ''));
        $link  = trim((string)($_POST['audio_url'] ?? ''));
        [$path, $err] = music_upload('song_file');

        if ($err !== '') {
            flash_set('error', $err);
        } elseif ($path === null && $link === '') {
            flash_set('error', 'Choose a song file, or paste a direct song link.');
        } elseif ($path === null && !preg_match('#^https?://#i', $link)) {
            flash_set('error', 'The song link must start with http:// or https://');
        } else {
            $stored = $path ?? $link;
            if ($title === '') {
                $orig = isset($_FILES['song_file']['name']) ? (string)$_FILES['song_file']['name'] : basename((string)parse_url($link, PHP_URL_PATH));
                $title = trim(preg_replace('/[_\-]+/', ' ', pathinfo($orig, PATHINFO_FILENAME)));
                if ($title === '') $title = 'New song';
            }
            $title = function_exists('mb_substr') ? mb_substr($title, 0, 150) : substr($title, 0, 150);
            $next = (int)db()->query("SELECT COALESCE(MAX(sort_order),0)+1 FROM music_tracks")->fetchColumn();
            db()->prepare("INSERT INTO music_tracks (title, file_path, sort_order, status) VALUES (?,?,?,1)")->execute([$title, $stored, $next]);
            flash_set('success', 'Song added. Users will hear it in the music player.');
        }
    } elseif ($action === 'rename') {
        $id = (int)($_POST['track_id'] ?? 0);
        $title = trim((string)($_POST['title'] ?? ''));
        if ($id > 0 && $title !== '') {
            db()->prepare("UPDATE music_tracks SET title=? WHERE id=?")->execute([$title, $id]);
            flash_set('success', 'Song title updated.');
        }
    } elseif ($action === 'toggle') {
        db()->prepare("UPDATE music_tracks SET status = IF(status=1,0,1) WHERE id=?")->execute([(int)($_POST['track_id'] ?? 0)]);
        flash_set('success', 'Song status updated.');
    } elseif ($action === 'move') {
        $id = (int)($_POST['track_id'] ?? 0);
        $dir = ($_POST['dir'] ?? '') === 'up' ? 'up' : 'down';
        $rows = db()->query("SELECT id FROM music_tracks ORDER BY sort_order ASC, id ASC")->fetchAll(PDO::FETCH_COLUMN);
        $rows = array_map('intval', $rows);
        $i = array_search($id, $rows, true);
        if ($i !== false) {
            $j = $dir === 'up' ? $i - 1 : $i + 1;
            if (isset($rows[$j])) {
                [$rows[$i], $rows[$j]] = [$rows[$j], $rows[$i]];
                $st = db()->prepare("UPDATE music_tracks SET sort_order=? WHERE id=?");
                foreach ($rows as $pos => $rid) $st->execute([$pos + 1, $rid]);
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['track_id'] ?? 0);
        $st = db()->prepare("SELECT file_path FROM music_tracks WHERE id=?");
        $st->execute([$id]);
        $file = $st->fetchColumn();
        if ($file !== false) {
            db()->prepare("DELETE FROM music_tracks WHERE id=?")->execute([$id]);
            music_delete_file((string)$file);
            flash_set('success', 'Song deleted.');
        }
    }
    redirect('music.php');
}

$tracks = db()->query("SELECT * FROM music_tracks ORDER BY sort_order ASC, id ASC")->fetchAll();
$max_upload = ini_get('upload_max_filesize') ?: '?';

$page_title = 'Music';
$page_icon = 'fa-music';
require 'includes/admin_header.php';
?>
<style>
    .mus-row { transition: transform .2s ease, box-shadow .2s ease; animation: musIn .35s ease both; }
    .mus-row:hover { transform: translateY(-1px); box-shadow: 0 10px 24px -14px rgba(15,23,42,.35); }
    @keyframes musIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
    .mus-disc { width: 44px; height: 44px; border-radius: 50%; flex-shrink: 0; display:flex; align-items:center; justify-content:center; color:#fff;
        background: conic-gradient(from 0deg, #7c3aed, #ec4899, #0ea5e9, #7c3aed); }
    .mus-disc i { font-size: 15px; }
    .mus-row.off { opacity: .55; }
    .mus-row audio { width: 100%; height: 34px; margin-top: 10px; }
    @media (prefers-reduced-motion: reduce) { .mus-row { animation: none; } }
</style>

<div class="card p-5 mb-5">
    <h3 class="font-display font-bold text-slate-800 mb-1 flex items-center gap-2"><i class="fas fa-circle-plus text-violet-500"></i> Add New Song</h3>
    <p class="text-xs text-slate-400 mb-4">Upload an MP3 / M4A / AAC / OGG / WAV file, or paste a direct song link. Logged-in users hear the songs in the floating music player. Your host's upload limit: <b><?= e((string)$max_upload) ?></b>.</p>
    <form method="POST" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-2 gap-2">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="form_action" value="add">
        <input type="text" name="title" maxlength="150" placeholder="Song name (optional — file name is used if empty)" class="sm:col-span-2 border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <input type="file" name="song_file" accept=".mp3,.m4a,.aac,.ogg,.wav,audio/*" class="sm:col-span-2 text-sm border border-dashed border-slate-300 rounded-xl px-3 py-2.5 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-violet-50 file:text-violet-600 file:text-xs file:font-bold">
        <input type="url" name="audio_url" placeholder="…or paste a direct audio link (https://…/song.mp3)" class="sm:col-span-2 border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
        <button type="submit" class="sm:col-span-2 btn-glow text-[#ffffff] px-6 py-2.5 rounded-xl text-sm font-semibold"><i class="fas fa-upload mr-1"></i> Add Song</button>
    </form>
</div>

<div class="flex items-center justify-between mb-2 px-1">
    <p class="text-sm font-bold text-slate-700"><i class="fas fa-list-music mr-1 text-violet-500"></i> Playlist (<?= count($tracks) ?>)</p>
    <p class="text-[11px] text-slate-400">Plays top to bottom, then repeats</p>
</div>

<div class="space-y-2">
    <?php if (empty($tracks)): ?>
    <div class="card p-8 text-center text-slate-400">No songs yet — the music player is hidden for users until you add one.</div>
    <?php endif; ?>
    <?php foreach ($tracks as $i => $t): $url = music_track_url((string)$t['file_path']); ?>
    <div class="card p-4 mus-row <?= $t['status'] ? '' : 'off' ?>" style="animation-delay: <?= min($i, 12) * 40 ?>ms">
        <div class="flex items-center gap-3 flex-wrap">
            <div class="mus-disc"><i class="fas fa-music"></i></div>
            <div class="min-w-0 flex-1">
                <p class="font-semibold text-slate-800 truncate"><?= e($t['title']) ?></p>
                <p class="text-[11px] text-slate-400 mt-0.5">#<?= $i + 1 ?> &middot; <?= $t['status'] ? '<span class="badge-pill on"><span class="badge-dot"></span>Active</span>' : '<span class="badge-pill off"><span class="badge-dot"></span>Hidden</span>' ?> &middot; <?= preg_match('#^https?://#i', (string)$t['file_path']) ? 'External link' : (strpos((string)$t['file_path'], 'assets/') === 0 ? 'Built-in' : 'Uploaded') ?></p>
            </div>
            <div class="flex gap-1.5 flex-shrink-0 flex-wrap">
                <form method="POST" class="inline"><input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="form_action" value="move"><input type="hidden" name="track_id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="dir" value="up">
                    <button type="submit" class="w-8 h-8 rounded-lg bg-slate-100 text-slate-500 hover:bg-slate-200 transition" <?= $i === 0 ? 'disabled style="opacity:.35"' : '' ?> title="Move up"><i class="fas fa-arrow-up text-xs"></i></button></form>
                <form method="POST" class="inline"><input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="form_action" value="move"><input type="hidden" name="track_id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="dir" value="down">
                    <button type="submit" class="w-8 h-8 rounded-lg bg-slate-100 text-slate-500 hover:bg-slate-200 transition" <?= $i === count($tracks) - 1 ? 'disabled style="opacity:.35"' : '' ?> title="Move down"><i class="fas fa-arrow-down text-xs"></i></button></form>
                <button type="button" class="text-xs bg-sky-50 text-sky-600 px-3 py-1.5 rounded-lg font-semibold hover:bg-sky-100 transition" onclick="document.getElementById('ren-<?= (int)$t['id'] ?>').classList.toggle('hidden')">Rename</button>
                <form method="POST" class="inline"><input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="form_action" value="toggle"><input type="hidden" name="track_id" value="<?= (int)$t['id'] ?>">
                    <button type="submit" class="text-xs bg-amber-50 text-amber-600 px-3 py-1.5 rounded-lg font-semibold hover:bg-amber-100 transition"><?= $t['status'] ? 'Hide' : 'Show' ?></button></form>
                <form method="POST" class="inline" onsubmit="return confirm('Delete this song permanently?')"><input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="form_action" value="delete"><input type="hidden" name="track_id" value="<?= (int)$t['id'] ?>">
                    <button type="submit" class="text-xs bg-rose-50 text-rose-600 px-3 py-1.5 rounded-lg font-semibold hover:bg-rose-100 transition"><i class="fas fa-trash mr-1"></i>Delete</button></form>
            </div>
        </div>
        <form method="POST" id="ren-<?= (int)$t['id'] ?>" class="hidden mt-3 pt-3 border-t border-slate-100 flex gap-2">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="form_action" value="rename">
            <input type="hidden" name="track_id" value="<?= (int)$t['id'] ?>">
            <input type="text" name="title" required maxlength="150" value="<?= e($t['title']) ?>" class="flex-1 border border-slate-200 rounded-xl px-3 py-2 text-sm">
            <button type="submit" class="btn-glow text-[#ffffff] px-4 rounded-xl text-sm font-semibold">Save</button>
        </form>
        <audio controls preload="none" src="<?= e(preg_match('#^https?://#i', $url) ? $url : '../' . ltrim($url, '/')) ?>"></audio>
    </div>
    <?php endforeach; ?>
</div>

<?php require 'includes/admin_footer.php'; ?>
