<?php
require '../config.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['form_action'] ?? '';

    if ($action === 'upload') {
        $file = $_FILES['pwa_icon'] ?? null;
        if (!$file || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            flash_set('error', 'Please choose an image first.');
        } elseif ((int)$file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            flash_set('error', 'Upload failed. The file may be larger than your hosting upload limit.');
        } elseif ((int)$file['size'] > 8 * 1024 * 1024) {
            flash_set('error', 'Image must be under 8 MB.');
        } else {
            $mime = detect_image_mime($file['tmp_name']);
            if (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp', 'image/gif'], true)) {
                flash_set('error', 'Use a PNG, JPG or WEBP image.');
            } else {
                [$ok, $err] = pwa_generate_icons($file['tmp_name'], $mime);
                if ($ok) flash_set('success', 'App icon updated! New installs use it right away.');
                else flash_set('error', $err ?: 'Could not update the icon.');
            }
        }
    } elseif ($action === 'reset') {
        pwa_reset_icons();
        flash_set('success', 'App icon reset to the default SFT TOPUP logo.');
    }
    redirect('pwa.php');
}

$custom = pwa_icon_is_custom();
$ver = pwa_icon_version();
$prev = function (string $size) use ($ver) { return '../pwa-icon.php?s=' . $size . '&v=' . $ver; };

$page_title = 'App Icon (PWA)';
$page_icon = 'fa-mobile-screen';
require 'includes/admin_header.php';
?>
<style>
    .pwa-phone { position: relative; width: 210px; margin: 0 auto; border-radius: 34px; padding: 14px 12px 18px; background: linear-gradient(160deg,#111827,#1f2937); box-shadow: 0 24px 40px -22px rgba(15,23,42,.6); }
    .pwa-phone::before { content:''; position:absolute; top:8px; left:50%; width:56px; height:5px; margin-left:-28px; border-radius:6px; background:#374151; }
    .pwa-screen { margin-top: 10px; border-radius: 22px; padding: 22px 12px 14px; min-height: 220px; background: radial-gradient(120% 80% at 20% 0%, #4c1d95 0%, #1e1b4b 45%, #0b1020 100%); }
    .pwa-grid { display:grid; grid-template-columns: repeat(3,1fr); gap: 14px 8px; }
    .pwa-app { text-align:center; }
    .pwa-app .ico { width: 46px; height: 46px; margin: 0 auto; border-radius: 12px; background: rgba(255,255,255,.14); }
    .pwa-app.me .ico { background: none; border-radius: 12px; overflow: hidden; box-shadow: 0 8px 16px -6px rgba(168,85,247,.7); animation: pwaPop .6s cubic-bezier(.2,1.4,.4,1) both; }
    .pwa-app.me .ico img { width:100%; height:100%; object-fit:cover; display:block; }
    .pwa-app span { display:block; margin-top:4px; font-size:9px; color:rgba(255,255,255,.8); font-weight:600; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    @keyframes pwaPop { from { transform: scale(.4); opacity: 0; } to { transform: scale(1); opacity: 1; } }
    .pwa-drop { border: 2px dashed #cbd5e1; border-radius: 18px; padding: 22px 16px; text-align:center; transition: border-color .2s, background .2s; cursor: pointer; display:block; }
    .pwa-drop:hover, .pwa-drop.drag { border-color:#7c3aed; background:#f5f3ff; }
    .pwa-sizes img { border-radius: 10px; background:#0b1020; }
    @media (prefers-reduced-motion: reduce) { .pwa-app.me .ico { animation: none; } }
</style>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
    <div class="card p-5">
        <h3 class="font-display font-bold text-slate-800 mb-1 flex items-center gap-2"><i class="fas fa-mobile-screen text-violet-500"></i> Change App Logo</h3>
        <p class="text-xs text-slate-400 mb-4">This is the icon users see when they tap <b>Install App</b> and on their phone home screen. Upload one square logo — all sizes are made automatically.</p>

        <form method="POST" enctype="multipart/form-data" id="pwa-form">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="form_action" value="upload">
            <label class="pwa-drop" id="pwa-drop">
                <i class="fas fa-cloud-arrow-up text-3xl text-violet-400 mb-2"></i>
                <p class="text-sm font-semibold text-slate-700" id="pwa-file-name">Tap to choose your logo</p>
                <p class="text-[11px] text-slate-400 mt-1">PNG / JPG / WEBP · best size 512×512 or bigger · square</p>
                <input type="file" name="pwa_icon" id="pwa-file" accept="image/png,image/jpeg,image/webp" class="hidden">
            </label>
            <div id="pwa-preview-wrap" class="hidden mt-3 flex items-center gap-3 rounded-xl bg-violet-50 border border-violet-100 p-3">
                <img id="pwa-preview" class="w-14 h-14 rounded-xl object-cover" alt="">
                <p class="text-xs text-violet-700 font-semibold">Preview of your new icon. Press <b>Save App Icon</b> to apply.</p>
            </div>
            <button type="submit" class="mt-4 w-full btn-glow text-[#ffffff] px-6 py-3 rounded-xl text-sm font-semibold"><i class="fas fa-floppy-disk mr-1"></i> Save App Icon</button>
        </form>

        <?php if ($custom): ?>
        <form method="POST" class="mt-2" onsubmit="return confirm('Go back to the default SFT TOPUP logo?')">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="form_action" value="reset">
            <button type="submit" class="w-full text-xs bg-rose-50 text-rose-600 px-4 py-2.5 rounded-xl font-semibold hover:bg-rose-100 transition"><i class="fas fa-rotate-left mr-1"></i> Reset to default logo</button>
        </form>
        <?php endif; ?>

        <div class="mt-4 rounded-xl bg-amber-50 border border-amber-100 p-3 text-[11px] text-amber-700 leading-relaxed">
            <b>Note:</b> Phones that already installed the app keep the old icon until the user re-installs it (Android may refresh it automatically after a day or two). New installs get the new icon immediately.
        </div>
    </div>

    <div class="card p-5">
        <h3 class="font-display font-bold text-slate-800 mb-1 flex items-center gap-2"><i class="fas fa-eye text-emerald-500"></i> Live Preview</h3>
        <p class="text-xs text-slate-400 mb-4"><?= $custom ? 'Using your uploaded icon.' : 'Using the default SFT TOPUP logo.' ?></p>
        <div class="pwa-phone">
            <div class="pwa-screen">
                <div class="pwa-grid">
                    <div class="pwa-app"><div class="ico"></div><span>Phone</span></div>
                    <div class="pwa-app"><div class="ico"></div><span>Camera</span></div>
                    <div class="pwa-app"><div class="ico"></div><span>Chrome</span></div>
                    <div class="pwa-app me"><div class="ico"><img src="<?= e($prev('192')) ?>" alt="app icon" id="pwa-phone-icon"></div><span><?= e(get_setting('site_name', 'SFT TOPUP')) ?></span></div>
                    <div class="pwa-app"><div class="ico"></div><span>Music</span></div>
                    <div class="pwa-app"><div class="ico"></div><span>Photos</span></div>
                </div>
            </div>
        </div>

        <div class="pwa-sizes flex items-end justify-center gap-4 mt-6">
            <div class="text-center"><img src="<?= e($prev('512')) ?>" width="72" height="72" alt=""><p class="text-[10px] text-slate-400 mt-1">512 · any</p></div>
            <div class="text-center"><img src="<?= e($prev('maskable')) ?>" width="72" height="72" style="border-radius:50%" alt=""><p class="text-[10px] text-slate-400 mt-1">Round (Android)</p></div>
            <div class="text-center"><img src="<?= e($prev('180')) ?>" width="54" height="54" alt=""><p class="text-[10px] text-slate-400 mt-1">iPhone</p></div>
            <div class="text-center"><img src="<?= e($prev('48')) ?>" width="32" height="32" alt=""><p class="text-[10px] text-slate-400 mt-1">Tab icon</p></div>
        </div>
    </div>
</div>

<script>
(function(){
    var input = document.getElementById('pwa-file');
    var drop = document.getElementById('pwa-drop');
    if (!input) return;
    input.addEventListener('change', function(){
        var f = input.files && input.files[0];
        if (!f) return;
        document.getElementById('pwa-file-name').textContent = f.name;
        var url = URL.createObjectURL(f);
        document.getElementById('pwa-preview').src = url;
        document.getElementById('pwa-preview-wrap').classList.remove('hidden');
        var phone = document.getElementById('pwa-phone-icon');
        if (phone) phone.src = url;
    });
    ['dragenter','dragover'].forEach(function(ev){ drop.addEventListener(ev, function(e){ e.preventDefault(); drop.classList.add('drag'); }); });
    ['dragleave','drop'].forEach(function(ev){ drop.addEventListener(ev, function(e){ e.preventDefault(); drop.classList.remove('drag'); }); });
    drop.addEventListener('drop', function(e){
        if (e.dataTransfer && e.dataTransfer.files.length) { input.files = e.dataTransfer.files; input.dispatchEvent(new Event('change')); }
    });
})();
</script>

<?php require 'includes/admin_footer.php'; ?>
