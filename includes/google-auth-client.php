<?php
// Shared Firebase Google sign-in client (login + register pages).
// Firebase web config is public by design; the server verifies the ID token
// in firebase-login.php before any session is created.
?>
<script src="https://www.gstatic.com/firebasejs/10.14.1/firebase-app-compat.js"></script>
<script src="https://www.gstatic.com/firebasejs/10.14.1/firebase-auth-compat.js"></script>
<script>
(() => {
    const firebaseConfig = {
        apiKey: "AIzaSyAt7wuWTZtgjV2zYi5jO44Lws9Yas4-pjg",
        authDomain: "topup-9e72b.firebaseapp.com",
        databaseURL: "https://topup-9e72b-default-rtdb.firebaseio.com",
        projectId: "topup-9e72b",
        storageBucket: "topup-9e72b.firebasestorage.app",
        messagingSenderId: "140158584789",
        appId: "1:140158584789:web:dc8001337371ad09d0df5c",
        measurementId: "G-RMS5S7EL26"
    };
    const BUTTON_IDS = ['google-login-btn', 'google-register-btn', 'google-admin-btn'];
    const redirectParam = new URLSearchParams(location.search).get('redirect') || '';

    // Inline message box under the Google button (no more ugly alert()).
    const showMsg = (text, ok) => {
        let box = document.getElementById('google-auth-msg');
        if (!box) {
            const anchor = BUTTON_IDS.map((id) => document.getElementById(id)).find(Boolean);
            if (!anchor) { if (text) alert(text); return; }
            box = document.createElement('div');
            box.id = 'google-auth-msg';
            box.setAttribute('role', 'alert');
            box.style.cssText = 'margin:10px 0 0;padding:10px 12px;border-radius:12px;font-size:13px;line-height:1.5;display:none';
            anchor.insertAdjacentElement('afterend', box);
        }
        if (!text) { box.style.display = 'none'; return; }
        box.textContent = text;
        box.style.display = 'block';
        box.style.background = ok ? 'rgba(78,224,138,.12)' : 'rgba(255,92,138,.12)';
        box.style.border = '1px solid ' + (ok ? 'rgba(78,224,138,.5)' : 'rgba(255,92,138,.5)');
        box.style.color = ok ? '#4EE08A' : '#FF8FAE';
    };

    const errorText = (error) => {
        const code = error && error.code ? error.code : '';
        const map = {
            'auth/unauthorized-domain': 'This domain is not listed in Firebase Authorized domains.',
            'auth/operation-not-allowed': 'Google sign-in is not enabled in Firebase.',
            'auth/popup-blocked': 'The sign-in popup was blocked. Allow popups and try again.',
            'auth/network-request-failed': 'A network error occurred. Check your internet and try again.',
            'auth/popup-closed-by-user': 'The Google sign-in window was closed. Try again.',
            'auth/cancelled-popup-request': 'The previous Google request was cancelled. Try again.',
            'auth/invalid-api-key': 'The Firebase API key is invalid.',
            'auth/api-key-not-valid.-please-pass-a-valid-api-key.': 'The Firebase API key is invalid or restricted for this domain.',
            'auth/too-many-requests': 'Too many attempts. Please wait and try again.',
            'auth/internal-error': 'A Firebase internal error occurred. Please try again later.',
            'auth/web-storage-unsupported': 'This browser blocks storage needed for Google sign-in. Turn off private mode / allow cookies and try again.',
            'sft/timeout': 'Google sign-in took too long. Please tap the button and try again.'
        };
        if (map[code]) return map[code];
        const msg = (error && error.message) ? error.message : '';
        return msg || 'Google sign-in failed. Please try again.';
    };

    // Google refuses sign-in inside Facebook / Messenger / Instagram / TikTok in-app browsers.
    const inAppBrowser = /FBAN|FBAV|FB_IAB|Instagram|Messenger|Line\/|TikTok|Snapchat|; wv\)/i.test(navigator.userAgent);

    const init = () => {
        const buttons = BUTTON_IDS.map((id) => document.getElementById(id)).filter(Boolean);
        if (!buttons.length) return;
        const reset = (btn, original) => { btn.disabled = false; btn.innerHTML = original; delete btn.dataset.busy; };

        if (!window.firebase || !firebase.auth) {
            buttons.forEach((btn) => btn.addEventListener('click', () => showMsg('Google sign-in could not load. Check your internet and refresh the page.')));
            return;
        }
        if (!firebase.apps.length) firebase.initializeApp(firebaseConfig);
        const auth = firebase.auth();
        // sessionStorage persistence avoids IndexedDB problems inside installed PWAs / private tabs.
        try { auth.setPersistence(firebase.auth.Auth.Persistence.SESSION).catch(() => {}); } catch (e) {}

        // Exchange the Firebase ID token for a PHP session. Retries once on a flaky
        // network / temporary 5xx, because mobile data drops requests often.
        const postToken = async (user) => {
            let lastErr = null;
            for (let attempt = 0; attempt < 2; attempt++) {
                try {
                    const idToken = await user.getIdToken(attempt > 0);
                    const endpoint = (buttons[0] && buttons[0].dataset.endpoint) || 'firebase-login.php';
                    const isAdmin = !!(buttons[0] && buttons[0].dataset.admin);
                    const res = await fetch(endpoint, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                        credentials: 'same-origin',
                        cache: 'no-store',
                        body: JSON.stringify({ idToken, redirect: redirectParam, admin: isAdmin })
                    });
                    const raw = await res.text();
                    let data = null;
                    try { data = JSON.parse(raw); } catch (e) {
                        // Server answered with HTML (host firewall / PHP error) instead of JSON.
                        if (res.status >= 500 && attempt === 0) { await new Promise((r) => setTimeout(r, 900)); continue; }
                        throw new Error('The server returned an invalid response (HTTP ' + res.status + '). Please try again.');
                    }
                    if (!data.success) throw new Error(data.message || 'Server verification failed.');
                    showMsg('Success! Redirecting you…', true);
                    window.location.assign(data.redirect || 'account.php');
                    return;
                } catch (err) {
                    lastErr = err;
                    const transient = err && (err.name === 'TypeError' || /network|failed to fetch|load failed/i.test(String(err.message || '')));
                    if (attempt === 0 && transient) { await new Promise((r) => setTimeout(r, 900)); continue; }
                    throw err;
                }
            }
            throw lastErr || new Error('Google sign-in failed. Please try again.');
        };

        const withTimeout = (promise, ms) => new Promise((resolve, reject) => {
            const t = setTimeout(() => reject({ code: 'sft/timeout' }), ms);
            promise.then((v) => { clearTimeout(t); resolve(v); }, (e) => { clearTimeout(t); reject(e); });
        });
        const isStandalone = (window.matchMedia && matchMedia('(display-mode: standalone)').matches) || navigator.standalone === true;

        // Coming back from a redirect-based sign-in (only used as a popup fallback).
        auth.getRedirectResult().then((result) => {
            if (!result || !result.user) return;
            const btn = buttons[0];
            btn.disabled = true; btn.dataset.busy = '1'; btn.textContent = 'Verifying…';
            return postToken(result.user).catch((err) => { reset(btn, btn.dataset.orig || 'Continue with Google'); showMsg(errorText(err)); });
        }).catch((error) => {
            if (error && error.code !== 'auth/no-current-user') showMsg(errorText(error));
        });

        buttons.forEach((btn) => {
            btn.dataset.orig = btn.innerHTML;
            btn.addEventListener('click', async () => {
                if (btn.dataset.busy) return;
                showMsg('');
                if (inAppBrowser) {
                    showMsg('Google sign-in does not work in this in-app browser. Open this page in Chrome or Safari.');
                    return;
                }
                const original = btn.innerHTML;
                btn.dataset.busy = '1'; btn.disabled = true; btn.textContent = 'Connecting…';
                const provider = new firebase.auth.GoogleAuthProvider();
                provider.setCustomParameters({ prompt: 'select_account' });
                const redirectCodes = ['auth/popup-blocked', 'auth/operation-not-supported-in-this-environment', 'auth/web-storage-unsupported', 'sft/timeout'];
                try {
                    // Popup works on desktop AND mobile. Redirect sign-in is unreliable when the
                    // Firebase authDomain differs from the site domain, so it is only a fallback.
                    // A 90s guard makes sure the button can never stay stuck on "Connecting…".
                    const result = await withTimeout(auth.signInWithPopup(provider), 90000);
                    btn.textContent = 'Verifying…';
                    await postToken(result.user);
                } catch (error) {
                    const code = error && error.code;
                    // Installed app (PWA): a popup is often blocked/invisible, so use redirect there.
                    if (redirectCodes.includes(code) && (isStandalone || code !== 'sft/timeout')) {
                        try { btn.textContent = 'Redirecting…'; await auth.signInWithRedirect(provider); return; } catch (e2) { error = e2; }
                    }
                    reset(btn, original);
                    showMsg(errorText(error));
                }
            });
        });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
</script>
