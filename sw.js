const CACHE_NAME = 'sft-topup-v11';
const PRECACHE = [
    './manifest.json',
    './assets/icon-192.png',
    './assets/icon-512.png',
    './assets/icon-maskable-512.png'
];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE_NAME).then((cache) => Promise.allSettled(PRECACHE.map((url) => cache.add(url)))));
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const keys = await caches.keys();
        await Promise.all(keys.filter((key) => key !== CACHE_NAME).map((key) => caches.delete(key)));
        await self.clients.claim();
    })());
});

// ---------------------------------------------------------------------------
// Push: the server sends an empty "wake-up". We then ask the site what is new.
// If the site is open and visible, the page already shows the alert itself,
// so we stay quiet to avoid a double notification.
// ---------------------------------------------------------------------------
const SITE_TITLE = 'SFT TOPUP';
const PUSH_ICON = './assets/icon-192.png';

async function loadFeed() {
    try {
        const res = await fetch('./notifications.php?ajax=push_feed', { credentials: 'include', cache: 'no-store', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        if (!res.ok) return [];
        const data = await res.json();
        return (data && data.success && Array.isArray(data.items)) ? data.items : [];
    } catch (e) { return []; }
}

self.addEventListener('push', (event) => {
    event.waitUntil((async () => {
        const wins = await clients.matchAll({ type: 'window', includeUncontrolled: true });
        if (wins.some((c) => c.visibilityState === 'visible')) return;

        const items = await loadFeed();
        if (!items.length) {
            await self.registration.showNotification(SITE_TITLE, {
                body: 'You have a new update. Tap to open.',
                icon: PUSH_ICON, badge: PUSH_ICON, tag: 'sft-generic', data: { link: './notifications.php' }
            });
            return;
        }
        for (const n of items) {
            await self.registration.showNotification(n.title || SITE_TITLE, {
                body: n.message || '',
                icon: PUSH_ICON, badge: PUSH_ICON,
                tag: 'sft-n-' + n.id,
                data: { link: n.link && n.link !== '#' ? n.link : './notifications.php' },
                vibrate: [120, 60, 120]
            });
        }
    })());
});

self.addEventListener('pushsubscriptionchange', (event) => {
    // The browser rotated the subscription: ask any open page to register the new one.
    event.waitUntil((async () => {
        const wins = await clients.matchAll({ type: 'window', includeUncontrolled: true });
        wins.forEach((c) => c.postMessage({ type: 'sft-resubscribe' }));
    })());
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const raw = (event.notification.data && event.notification.data.link) || './';
    let target;
    try { target = new URL(raw, self.registration.scope).href; } catch (e) { target = self.registration.scope; }
    event.waitUntil((async () => {
        const allClients = await clients.matchAll({ type: 'window', includeUncontrolled: true });
        for (const client of allClients) {
            try {
                if (new URL(client.url).origin === self.location.origin && 'focus' in client) {
                    await client.focus();
                    if ('navigate' in client) { try { await client.navigate(target); } catch (e) {} }
                    return;
                }
            } catch (e) {}
        }
        if (clients.openWindow) await clients.openWindow(target);
    })());
});

self.addEventListener('fetch', (event) => {
    if (event.request.method !== 'GET') return;
    const url = new URL(event.request.url);
    if (url.origin !== self.location.origin || url.pathname.includes('/sft_bhai_admin/')) return;

    // Audio / range requests (background music) go straight to the network so seeking works.
    if (event.request.destination === 'audio' || event.request.headers.has('range') || /music-file\.php$/i.test(url.pathname)) return;

    // HTML contains auth, wallet, review and order state; never cache it.
    if (event.request.mode === 'navigate' || event.request.destination === 'document' || /\.php$/i.test(url.pathname)) {
        event.respondWith(fetch(event.request).catch(() => new Response('<!doctype html><title>Offline</title><meta name="viewport" content="width=device-width"><body style="font-family:system-ui;padding:2rem;text-align:center">You are offline. Reconnect and try again.</body>', {headers:{'Content-Type':'text/html; charset=utf-8'}})));
        return;
    }

    // Static assets are cache-first for speed, with a network fallback.
    event.respondWith(caches.match(event.request).then((cached) => cached || fetch(event.request).then((response) => {
        if (response && response.ok) { const copy=response.clone(); caches.open(CACHE_NAME).then((cache)=>cache.put(event.request,copy)); }
        return response;
    })));
});
