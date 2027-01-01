<?php
// Shared browser-side helpers for the picture cards (Wrapped + Player card).
// Cards are drawn on a <canvas> in the visitor's own browser: no server image
// library, no external service, and the picture is exactly what they see on screen.
// Echo this once per page, before the page's own card script.
?>
<script>
window.SFTShare = (function () {
    var FONT = '"Hind Siliguri","Noto Sans Bengali","Sora","Plus Jakarta Sans",sans-serif';

    // Rounded rectangle path (ctx.roundRect is not in every browser yet).
    function rr(ctx, x, y, w, h, r) {
        r = Math.min(r, w / 2, h / 2);
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    }

    // Shrinks the font until the text fits maxW; returns the size used.
    function fit(ctx, text, maxW, size, min, weight) {
        var s = size;
        for (;;) {
            ctx.font = weight + ' ' + s + 'px ' + FONT;
            if (ctx.measureText(text).width <= maxW || s <= min) return s;
            s -= 2;
        }
    }

    // Draws text, cutting it with "…" if even the smallest size is too wide.
    function fitText(ctx, text, x, y, maxW, size, min, weight) {
        text = String(text == null ? '' : text);
        fit(ctx, text, maxW, size, min, weight);
        var t = text;
        if (ctx.measureText(t).width > maxW) {
            // cut until the text PLUS the "…" fits (the old code added the "…" after cutting and could overflow)
            while (t.length > 1 && ctx.measureText(t + '…').width > maxW) t = t.slice(0, -1);
            t = t.replace(/\s+$/, '') + '…';
        }
        ctx.fillText(t, x, y);
    }

    function loadFonts() {
        if (!document.fonts || !document.fonts.load) return Promise.resolve();
        var wanted = ['700 40px "Hind Siliguri"', '600 40px "Hind Siliguri"', '800 40px "Sora"', '900 40px "Font Awesome 6 Free"'];
        var done = Promise.all(wanted.map(function (f) { return document.fonts.load(f, 'অআকখ০১২ABC').catch(function () {}); }));
        // never hang forever on a slow font host
        return Promise.race([done, new Promise(function (res) { setTimeout(res, 2500); })]);
    }

    function loadImage(src) {
        return new Promise(function (resolve) {
            if (!src) return resolve(null);
            try {
                var u = new URL(src, location.href);
                if (u.origin !== location.origin) return resolve(null);   // a foreign image would taint the canvas
            } catch (e) { return resolve(null); }
            var img = new Image();
            img.onload = function () { resolve(img); };
            img.onerror = function () { resolve(null); };
            img.src = src;
        });
    }

    function money(n) { if (window.SFT_fmt) return window.SFT_fmt(n || 0); return '৳' + Number(n || 0).toLocaleString('en-US', { maximumFractionDigits: 0 }); }

    function toBlob(canvas) {
        return new Promise(function (resolve) { try { canvas.toBlob(resolve, 'image/png'); } catch (e) { resolve(null); } });
    }

    function download(blob, filename) {
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url; a.download = filename;
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(function () { URL.revokeObjectURL(url); }, 4000);
    }

    // Phone share sheet (Facebook / Instagram / WhatsApp stories ...) when the browser
    // can share files; otherwise the picture is downloaded so it can be posted by hand.
    function share(canvas, filename, title, text) {
        return toBlob(canvas).then(function (blob) {
            if (!blob) { Swal.fire('ছবি বানানো যায়নি', 'পেজ রিফ্রেশ করে আবার চেষ্টা করুন।', 'error'); return; }
            var file;
            try { file = new File([blob], filename, { type: 'image/png' }); } catch (e) { file = null; }
            if (file && navigator.canShare && navigator.canShare({ files: [file] })) {
                return navigator.share({ files: [file], title: title, text: text }).catch(function () {});
            }
            download(blob, filename);
            Swal.fire({ icon: 'success', title: 'ছবি সেভ হয়েছে', text: 'এবার Facebook বা Instagram-এ স্টোরি/পোস্ট হিসেবে আপলোড করুন।', timer: 3500, showConfirmButton: false });
        });
    }

    function save(canvas, filename) {
        return toBlob(canvas).then(function (blob) { if (blob) download(blob, filename); });
    }

    // Font Awesome glyphs for the badge icons the site uses.
    var FA = { 'fa-bolt': '\uf0e7', 'fa-star': '\uf005', 'fa-crown': '\uf521', 'fa-gem': '\uf3a5', 'fa-award': '\uf559',
               'fa-comment-dots': '\uf4ad', 'fa-user-plus': '\uf234', 'fa-medal': '\uf5a2', 'fa-trophy': '\uf091' };
    function faGlyph(cls) { return FA[cls] || '\uf005'; }

    return { FONT: FONT, rr: rr, fit: fit, fitText: fitText, loadFonts: loadFonts, loadImage: loadImage,
             money: money, share: share, save: save, faGlyph: faGlyph };
})();
</script>
