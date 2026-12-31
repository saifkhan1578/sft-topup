    </main>

    <?php if (empty($hide_site_credit)): ?>
    <!-- SITE CREDIT -->
    <footer class="site-credit" style="text-align:center; padding:14px 12px 96px; font-size:11px; color:#94a3b8; line-height:1.7;">
        <?php if (empty($hide_footer_copyright)): ?><div style="font-weight:600; color:#64748b;">&copy; <?= date('Y') ?> <?= e($site_name ?? 'SFT TOPUP') ?>. All rights reserved.</div><?php endif; ?>
        <a href="developer.php" class="dev-badge" aria-label="Developer SAIF KHAN">
            <style>
            .dev-badge{position:relative;display:flex;align-items:center;gap:12px;max-width:340px;margin:10px auto 6px;padding:11px 14px;border-radius:20px;text-decoration:none;color:#fff;text-align:left;background:#064e3b;animation:dbFloat 3s ease-in-out infinite,dbWig 5s ease-in-out infinite;box-shadow:0 14px 28px -12px rgba(79,70,229,.8);overflow:hidden}
            .dev-badge::after{content:'';position:absolute;top:0;left:-100%;width:40%;height:100%;background:linear-gradient(100deg,transparent,rgba(255,255,255,.45),transparent);transform:skewX(-20deg);animation:dbShine 3s ease-in-out infinite}
            .dev-badge .db-i{flex:0 0 42px;height:42px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:18px;background:rgba(255,255,255,.18);animation:dbPulse 2s infinite}
            .dev-badge small{display:block;font-size:10px;opacity:.85;font-weight:600;letter-spacing:.08em;text-transform:uppercase}
            .dev-badge b{display:block;font-size:15px;font-weight:800;letter-spacing:.08em;line-height:1.3}
            .dev-badge em{display:block;font-style:normal;font-size:10.5px;opacity:.92;font-weight:600}
            .dev-badge .db-a{margin-left:auto;font-size:14px;animation:dbNudge 1.3s ease-in-out infinite}
            .dev-badge .db-i i{animation:dbSpin 4s linear infinite}
            @keyframes dbWig{0%,86%,100%{rotate:0deg}89%{rotate:-2deg}92%{rotate:2deg}95%{rotate:-1.5deg}98%{rotate:1deg}}
            @keyframes dbSpin{50%{transform:rotateY(180deg)}100%{transform:rotateY(360deg)}}
            @keyframes dbGrad{to{transform:translateX(-50%)}}
            .dev-badge::before{content:'';position:absolute;top:0;left:0;width:200%;height:100%;background:linear-gradient(90deg,#064e3b,#0e7490,#4338ca,#be185d,#064e3b,#0e7490,#4338ca,#be185d,#064e3b);animation:dbGrad 8s linear infinite;will-change:transform}
            .dev-badge>span,.dev-badge>i{position:relative;z-index:1}
            @keyframes dbFloat{50%{transform:translateY(-4px)}}
            @keyframes dbShine{55%,100%{left:170%}}
            @keyframes dbPulse{0%{box-shadow:0 0 0 0 rgba(255,255,255,.5)}70%,100%{box-shadow:0 0 0 11px transparent}}
            @keyframes dbNudge{50%{transform:translateX(5px)}}
            @media (prefers-reduced-motion:reduce){.dev-badge,.dev-badge *,.dev-badge::after{animation:none!important}}
            </style>
            <span class="db-i"><i class="fas fa-code"></i></span>
            <span><small>Developed by</small><b>SAIF KHAN</b></span>
            <i class="fas fa-arrow-right db-a"></i>
        </a>
        <div><a href="privacy-policy.php" style="color:#64748b; text-decoration:underline; font-weight:600;">Privacy Policy</a></div>
    </footer>
    <?php endif; ?>

    <!-- BOTTOM NAVIGATION -->
    <nav class="bottom-nav glass-strong rounded-2xl shadow-2xl">
        <div class="flex justify-around items-center py-2.5 px-1">
            <a href="index.php" class="nav-item flex flex-col items-center text-[10px] gap-1 no-underline <?= $current_page === 'index.php' ? 'active' : '' ?>">
                <span class="nav-ic"><i class="fas fa-house text-sm"></i></span>
                <span class="font-semibold">Home</span>
            </a>
            <a href="support.php" class="nav-item flex flex-col items-center text-[10px] gap-1 no-underline <?= $current_page === 'support.php' ? 'active' : '' ?>">
                <span class="nav-ic"><i class="fas fa-headset text-sm"></i></span>
                <span class="font-semibold">Support</span>
            </a>
            <a href="add-money.php" class="nav-item flex flex-col items-center text-[10px] gap-1 no-underline <?= $current_page === 'add-money.php' ? 'active' : '' ?>">
                <span class="nav-ic"><i class="fas fa-circle-plus text-sm"></i></span>
                <span class="font-semibold">Add Money</span>
            </a>
            <a href="history.php" class="nav-item flex flex-col items-center text-[10px] gap-1 no-underline <?= $current_page === 'history.php' ? 'active' : '' ?>"><span class="nav-ic"><i class="fas fa-clock-rotate-left text-sm"></i></span><span class="font-semibold">History</span></a>
            <a href="leaderboard.php" class="nav-item flex flex-col items-center text-[10px] gap-1 no-underline <?= $current_page === 'leaderboard.php' ? 'active' : '' ?>"><span class="nav-ic"><i class="fas fa-trophy text-sm"></i></span><span class="font-semibold">Leaders</span></a>
            <a href="account.php" class="nav-item flex flex-col items-center text-[10px] gap-1 no-underline <?= $current_page === 'account.php' ? 'active' : '' ?>">
                <span class="nav-ic"><i class="fas fa-user text-sm"></i></span>
                <span class="font-semibold">Account</span>
            </a>
        </div>
    </nav>
</div>

<script>
// ---------------------------------------------------------------------------
// Shared scroll/history restoration for the user-facing site.
// The page key includes path + query, and history state is used when available,
// so Back returns to the exact list position instead of the top of the page.
// ---------------------------------------------------------------------------
(function() {
    // footer.php is re-executed after every in-app PJAX swap. Keep one shared
    // navigation controller; duplicate document click handlers were the main
    // cause of taps needing a second press or feeling delayed.
    if (window.__sftNavigationBound) return;
    window.__sftNavigationBound = true;
    const shellId = 'app-shell';
    const excludedSuffixes = ['/login.php', '/register.php', '/logout.php'];
    try { history.scrollRestoration = 'manual'; } catch (e) {}

    function scrollKey(url) {
        const u = new URL(url || location.href, location.href);
        let path = u.pathname.replace(/\/index\.php$/i, '/');
        return 'sft_scroll_v2:' + path + u.search;
    }
    function currentScrollState() {
        return { y: Math.max(0, Math.round(window.scrollY || window.pageYOffset || 0)), t: Date.now() };
    }
    function saveScroll(url) {
        const state = currentScrollState();
        try { sessionStorage.setItem(scrollKey(url), JSON.stringify(state)); } catch (e) {}
        if (url === location.href) {
            try { history.replaceState(Object.assign({}, history.state || {}, { sftScrollY: state.y }), '', location.href); } catch (e) {}
        }
        return state;
    }
    function readScroll(url, state) {
        if (state && Number.isFinite(Number(state.sftScrollY))) return Number(state.sftScrollY);
        try {
            const saved = JSON.parse(sessionStorage.getItem(scrollKey(url)) || 'null');
            return saved && Number.isFinite(Number(saved.y)) ? Number(saved.y) : 0;
        } catch (e) { return 0; }
    }
    function restoreScroll(url, state) {
        const target = Math.max(0, readScroll(url, state));
        let tries = 0, touched = false;
        // Stop fighting the user the moment they scroll/touch.
        ['wheel','touchstart','mousedown','keydown'].forEach((ev) => window.addEventListener(ev, () => { touched = true; }, { passive: true, once: true }));
        function apply() {
            if (touched) return;
            const max = Math.max(0, document.documentElement.scrollHeight - window.innerHeight);
            window.scrollTo(0, Math.min(target, max));
            if (target > max && tries++ < 10) setTimeout(apply, 100);
        }
        requestAnimationFrame(() => requestAnimationFrame(apply));
    }

    // Keep an in-memory snapshot of the previous shell. Back to Games can then
    // restore the old DOM immediately, without a fetch or a document reload.
    const pageSnapshots = new Map();
    function savePageSnapshot(url) {
        const shell = document.getElementById(shellId);
        if (!shell) return;
        pageSnapshots.set(url, {
            html: shell.innerHTML,
            page: shell.getAttribute('data-page') || '',
            auth: shell.getAttribute('data-authenticated') || '0',
            title: document.title,
            scrollY: Math.max(0, Math.round(window.scrollY || window.pageYOffset || 0))
        });
        if (pageSnapshots.size > 12) pageSnapshots.delete(pageSnapshots.keys().next().value);
    }
    function restorePageSnapshot(url, state) {
        const snapshot = pageSnapshots.get(url);
        const shell = document.getElementById(shellId);
        if (!snapshot || !shell) return false;
        shell.innerHTML = snapshot.html;
        shell.setAttribute('data-page', snapshot.page);
        shell.setAttribute('data-authenticated', snapshot.auth);
        document.title = snapshot.title;
        runScripts(shell);
        document.dispatchEvent(new CustomEvent('sft:page-ready'));
        const target = Number.isFinite(Number(state && state.sftScrollY)) ? Number(state.sftScrollY) : snapshot.scrollY;
        let tries = 0, touched = false;
        ['wheel','touchstart','mousedown','keydown'].forEach((ev) => window.addEventListener(ev, () => { touched = true; }, { passive: true, once: true }));
        const apply = () => {
            if (touched) return;
            const max = Math.max(0, document.documentElement.scrollHeight - window.innerHeight);
            window.scrollTo(0, Math.min(Math.max(0, target), max));
            if (target > max && tries++ < 15) setTimeout(apply, 80);
        };
        requestAnimationFrame(() => requestAnimationFrame(apply));
        return true;
    }
    window.sftNavigateBack = function(fallback) {
        const ref = document.referrer ? new URL(document.referrer, location.href) : null;
        if (history.length > 1 && ((history.state && history.state.pjax) || (ref && ref.origin === location.origin))) {
            history.back();
            return true;
        }
        if (fallback) window.location.href = fallback;
        return false;
    };

    // Back-to-list helper: if the previous history entry already is `fallback`, use the
    // real Back (instant snapshot + exact scroll). Otherwise open it via PJAX and restore
    // the position we last had on that list (never jump to the top).
    window.sftBackTo = function(fallback) {
        const target = new URL(fallback, location.href);
        const norm = (p) => p.replace(/\/index\.php$/i, '/');
        const st = history.state || {};
        if (st.pjax && st.from && norm(st.from) === norm(target.pathname)) { history.back(); return; }
        if (typeof navigate === 'function') { navigate(target.href, true, null, true); return; }
        location.href = target.href;
    };

    let saveTimer = 0;
    function scheduleSave() {
        clearTimeout(saveTimer);
        saveTimer = setTimeout(() => saveScroll(location.href), 80);
    }
    window.addEventListener('scroll', scheduleSave, { passive: true });
    window.addEventListener('pagehide', () => saveScroll(location.href), { passive: true });
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') saveScroll(location.href); });

    function canIntercept(a) {
        if (!a || !a.getAttribute('href')) return false;
        let url;
        try { url = new URL(a.href, location.href); } catch (e) { return false; }
        if (url.origin !== location.origin) return false;
        if (a.target && a.target !== '' && a.target !== '_self') return false;
        if (a.hasAttribute('download') || a.hasAttribute('data-no-pjax')) return false;
        const path = url.pathname.toLowerCase();
        if (path.includes('/sft_bhai_admin/')) return false;
        if (excludedSuffixes.some((s) => path.endsWith(s))) return false;
        if (/\.(pdf|zip|jpg|jpeg|png|gif|webp|svg|mp3|mp4|apk)$/i.test(path)) return false;
        return true;
    }

    function runScripts(container) {
        container.querySelectorAll('script').forEach((old) => {
            const s = document.createElement('script');
            for (const attr of old.attributes) s.setAttribute(attr.name, attr.value);
            if (old.src) s.src = old.src;
            else {
                const code = old.textContent || '';
                const fnNames = Array.from(code.matchAll(/function\s+([A-Za-z_$][\w$]*)\s*\(/g)).map((m) => m[1]);
                const exposure = fnNames.map((n) => 'window.' + n + '=' + n + ';').join('');
                s.textContent = '(function(){' + code + '\n' + exposure + '})();';
            }
            old.replaceWith(s);
        });
    }
    function freshUrl(url) {
        const requestUrl = new URL(url, location.href);
        requestUrl.searchParams.set('_auth_state', String(Date.now()));
        return requestUrl.href;
    }

    // ---- White-screen safety net (PWA / PJAX) -------------------------------
    // A swap can leave an empty shell when the server answers with a partial page,
    // an error page or a login redirect, or when a page script throws half-way.
    // In every such case we fall back to a normal full page load instead of
    // leaving the user staring at a blank screen.
    function shellLooksBroken() {
        const shell = document.getElementById(shellId);
        if (!shell) return true;
        if (!shell.children.length) return true;
        return (shell.textContent || '').replace(/\s+/g, '').length < 20 && !shell.querySelector('img,svg,canvas,iframe,input,button');
    }
    function hardReloadOnce(reason) {
        try {
            const key = 'sft_white_reload';
            const last = parseInt(sessionStorage.getItem(key) || '0', 10);
            if (Date.now() - last < 15000) return; // never loop
            sessionStorage.setItem(key, String(Date.now()));
        } catch (e) {}
        location.reload();
    }
    function watchdog(reason) { setTimeout(() => { if (shellLooksBroken()) hardReloadOnce(reason); }, 600); }
    window.addEventListener('error', () => watchdog('error'));
    window.addEventListener('unhandledrejection', () => watchdog('rejection'));

    async function navigate(url, push, popState, restore) {
        const prevPath = location.pathname.replace(/\/index\.php$/i, '/');
        if (push) { savePageSnapshot(location.href); saveScroll(location.href); }
        let res;
        try {
            const ctl = ('AbortController' in window) ? new AbortController() : null;
            const timer = ctl ? setTimeout(() => ctl.abort(), 20000) : 0;
            try {
                res = await fetch(freshUrl(url), { cache: 'no-store', credentials: 'same-origin', signal: ctl ? ctl.signal : undefined, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Cache-Control': 'no-cache' } });
            } finally { if (timer) clearTimeout(timer); }
        } catch (e) { location.href = url; return; }
        if (!res.ok) { location.href = url; return; }
        // Session expired / redirected to another page (e.g. login): do a real navigation.
        try {
            const finalPath = new URL(res.url, location.href).pathname.replace(/\/index\.php$/i, '/');
            const wantedPath = new URL(url, location.href).pathname.replace(/\/index\.php$/i, '/');
            if (res.redirected && finalPath !== wantedPath) { location.href = res.url; return; }
        } catch (e) {}
        try {
            const html = await res.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const newShell = doc.getElementById(shellId), oldShell = document.getElementById(shellId);
            if (!newShell || !oldShell || !newShell.children.length || (newShell.textContent || '').replace(/\s+/g, '').length < 20) { location.href = url; return; }
            document.title = doc.title;
            oldShell.innerHTML = newShell.innerHTML;
            if (newShell.hasAttribute('data-page')) oldShell.setAttribute('data-page', newShell.getAttribute('data-page'));
            if (newShell.hasAttribute('data-authenticated')) oldShell.setAttribute('data-authenticated', newShell.getAttribute('data-authenticated'));
            if (push) history.pushState({ pjax: true, sftScrollY: 0, from: prevPath }, '', url);
            runScripts(oldShell);
            document.dispatchEvent(new CustomEvent('sft:page-ready'));
            if (push && restore) restoreScroll(url, null); else if (push) window.scrollTo(0, 0); else restoreScroll(url, popState || history.state);
            watchdog('swap');
        } catch (e) { location.href = url; }
    }

    document.addEventListener('click', (e) => {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        const a = e.target.closest('a[href]');
        if (!a || !canIntercept(a)) return;
        e.preventDefault();
        navigate(a.href, true);
    });
    window.addEventListener('popstate', (e) => {
        let restored = false;
        try { restored = restorePageSnapshot(location.href, e.state); } catch (err) { restored = false; }
        if (!restored) navigate(location.href, false, e.state);
        else watchdog('popstate');
    });

    let lastAuthCheck = 0;
    async function syncAuthState() {
        if (Date.now() - lastAuthCheck < 3000) return;
        lastAuthCheck = Date.now();
        const shell = document.getElementById(shellId);
        if (!shell) return;
        try {
            const res = await fetch(freshUrl(location.href), { cache: 'no-store', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Cache-Control': 'no-cache' } });
            if (!res.ok) return;
            const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
            const freshShell = doc.getElementById(shellId);
            if (freshShell && freshShell.getAttribute('data-authenticated') !== shell.getAttribute('data-authenticated')) location.reload();
        } catch (e) {}
    }

    // Restore scroll only for reload / Back-Forward. A normal fresh visit starts at the top,
    // and we no longer re-download the whole page just to "sync auth" on every load (was doubling load time).
    window.addEventListener('pageshow', (event) => {
        let navType = '';
        try { const n = performance.getEntriesByType('navigation')[0]; navType = n ? n.type : ''; } catch (e) {}
        if (event.persisted || navType === 'reload' || navType === 'back_forward') restoreScroll(location.href, history.state);
        if (event.persisted) syncAuthState();
        if (shellLooksBroken()) hardReloadOnce('pageshow');
    });
    let hiddenAt = 0;
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') { hiddenAt = Date.now(); return; }
        if (shellLooksBroken()) { hardReloadOnce('resume'); return; }
        if (hiddenAt && Date.now() - hiddenAt > 30000) syncAuthState();
    });
})();
</script>
</body>
</html>
