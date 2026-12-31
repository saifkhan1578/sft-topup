        </div>
    </div>
</div>
<script>
function toggleSidebar() {
    var sb = document.getElementById('mobileSidebar');
    sb.classList.toggle('-translate-x-full');
    document.getElementById('mobileOverlay').classList.toggle('hidden');
    var open = !sb.classList.contains('-translate-x-full');
    document.body.classList.toggle('sb-lock', open);
    if (open) {
        // always start at top, and jump the active link into view so Settings etc. are reachable
        sb.scrollTop = 0;
        var act = sb.querySelector('.side-link.active');
        if (act && act.scrollIntoView) { try { act.scrollIntoView({ block: 'center' }); } catch (e) {} }
    }
}

// ==================== ADMIN SCROLL RESTORE (fixed) ====================
// Old version restored a saved scroll position on EVERY page load and kept
// fighting the user's finger for up to 3s -> sidebar/settings felt stuck.
// Now: restore ONLY after a form save, reload or back/forward. Sidebar links
// always open at the top. Restore stops instantly when the user scrolls.
(function() {
    try { history.scrollRestoration = 'manual'; } catch (e) {}
    var key = 'sft_admin_scroll_v3::' + location.pathname + location.search;
    var flagKey = 'sft_admin_restore_flag';
    var userTouched = false;
    ['wheel','touchstart','mousedown','keydown'].forEach(function(ev){
        window.addEventListener(ev, function(){ userTouched = true; }, { passive: true, once: true });
    });
    function navType() {
        try { var n = performance.getEntriesByType('navigation')[0]; return n ? n.type : ''; } catch (e) { return ''; }
    }
    function shouldRestore() {
        var t = navType(), flagged = false;
        try { flagged = sessionStorage.getItem(flagKey) === location.pathname; sessionStorage.removeItem(flagKey); } catch (e) {}
        return flagged || t === 'reload' || t === 'back_forward';
    }
    if (shouldRestore()) {
        var y = 0;
        try { y = parseInt(sessionStorage.getItem(key) || '0', 10) || 0; } catch (e) {}
        if (y > 0) {
            var tries = 0;
            (function apply() {
                if (userTouched) return;
                var max = Math.max(0, document.documentElement.scrollHeight - window.innerHeight);
                window.scrollTo(0, Math.min(y, max));
                if (y > max && tries++ < 10) setTimeout(apply, 100);
            })();
        }
    } else {
        window.scrollTo(0, 0);
    }
    var timer = 0;
    function save() { try { sessionStorage.setItem(key, String(Math.max(0, Math.round(window.scrollY || 0)))); } catch (e) {} }
    window.addEventListener('scroll', function() { clearTimeout(timer); timer = setTimeout(save, 150); }, { passive: true });
    window.addEventListener('pagehide', save, { passive: true });
    document.addEventListener('submit', function(e) {
        var form = e.target;
        if (form && form.tagName === 'FORM') {
            setTimeout(function() {
                if (!e.defaultPrevented) {
                    save();
                    try { sessionStorage.setItem(flagKey, location.pathname); } catch (err) {}
                    showAdminSaveOverlay(form);
                }
            }, 0);
        }
    }, true);
    // bfcache: never leave the save overlay stuck when coming back
    window.addEventListener('pageshow', function(ev) {
        if (ev.persisted) { var o = document.getElementById('admin-save-overlay'); if (o) o.classList.remove('show'); }
    });
})();

// ==================== "Feels slow" fix: instant Saving… feedback ====================
// Uploading/saving used to give zero feedback until the whole page reloaded, which made
// even a quick save (or a pasted image link) feel like it was hanging. Now the moment any
// admin form is submitted we show a small overlay immediately and lock the button so a
// slow connection can't be mistaken for a stuck page or trigger an accidental double-submit.
function showAdminSaveOverlay(form) {
    var overlay = document.getElementById('admin-save-overlay');
    if (overlay) overlay.classList.add('show');
    var btn = form.querySelector('button[type="submit"]');
    if (btn && !btn.disabled) {
        btn.disabled = true;
        btn.dataset.origHtml = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-circle-notch fa-spin mr-1"></i> Saving…';
    }
    // Safety net: if something goes wrong and the page never navigates away
    // (e.g. client-side validation blocks it), don't leave the UI stuck forever.
    setTimeout(function() {
        if (overlay) overlay.classList.remove('show');
        if (btn && btn.disabled) { btn.disabled = false; if (btn.dataset.origHtml) btn.innerHTML = btn.dataset.origHtml; }
    }, 15000);
}

// ==================== AUTO IMAGE COMPRESSION (all admin image uploads) ====================
// Phone-camera photos are often 3-8MB, which is what makes uploads on mobile feel slow
// or seem to hang. This shrinks any selected image to a reasonable web size (max 1280px,
// ~80% JPEG quality) right in the browser before the form is submitted, so the actual
// upload to the server is small and fast. GIFs are left untouched so animation survives.
(function() {
    var MAX_DIM = 1280, QUALITY = 0.82, SKIP_UNDER = 300 * 1024;

    function compressFile(file) {
        return new Promise(function(resolve) {
            if (!file || !file.type || file.type.indexOf('image/') !== 0 || file.type === 'image/gif' || file.size <= SKIP_UNDER) {
                resolve(file); return;
            }
            var url = URL.createObjectURL(file);
            var img = new Image();
            img.onload = function() {
                URL.revokeObjectURL(url);
                var w = img.width, h = img.height;
                if (w > MAX_DIM || h > MAX_DIM) {
                    if (w > h) { h = Math.round(h * MAX_DIM / w); w = MAX_DIM; }
                    else { w = Math.round(w * MAX_DIM / h); h = MAX_DIM; }
                }
                var canvas = document.createElement('canvas');
                canvas.width = w; canvas.height = h;
                var ctx = canvas.getContext('2d');
                ctx.drawImage(img, 0, 0, w, h);
                canvas.toBlob(function(blob) {
                    if (!blob || blob.size >= file.size) { resolve(file); return; }
                    var newName = file.name.replace(/\.(png|jpeg|jpg|webp)$/i, '') + '.jpg';
                    resolve(new File([blob], newName, { type: 'image/jpeg' }));
                }, 'image/jpeg', QUALITY);
            };
            img.onerror = function() { URL.revokeObjectURL(url); resolve(file); };
            img.src = url;
        });
    }

    document.addEventListener('change', function(e) {
        var input = e.target;
        if (!input || input.tagName !== 'INPUT' || input.type !== 'file') return;
        if (!input.accept || input.accept.indexOf('image') === -1) return;
        if (!input.files || !input.files.length) return;
        var file = input.files[0];
        var wrap = input.closest('div') || input.parentElement;
        var badge = document.createElement('span');
        badge.textContent = 'Optimizing image…';
        badge.className = 'text-[11px] text-gold-600 font-semibold';
        badge.style.marginTop = '4px';
        badge.style.display = 'block';
        if (wrap) wrap.appendChild(badge);
        compressFile(file).then(function(finalFile) {
            if (finalFile !== file) {
                try {
                    var dt = new DataTransfer();
                    dt.items.add(finalFile);
                    input.files = dt.files;
                } catch (err) { /* older browser: upload proceeds with original file */ }
            }
            if (badge) badge.remove();
        });
    });
})();
</script>
</body>
</html>
