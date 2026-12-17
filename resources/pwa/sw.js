/* ─────────────────────────────────────────────────────────────────────────
   Kommunity — service worker dell'app (PWA), servito da Laravel su /app-sw.js
   - notifiche push (stessa logica di public/sw.js, che sostituisce)
   - pagina "sei offline" quando manca la rete
   Le pagine dell'area riservata NON vengono mai salvate in cache.
   ───────────────────────────────────────────────────────────────────────── */

const KM_VERSION = 'km-app-__VERSION__';
const KM_OFFLINE_URL = '__OFFLINE_URL__';
const KM_PRECACHE = [KM_OFFLINE_URL, '/pwa/icon-192.png', '/pwa/badge-96.png'];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(KM_VERSION)
            .then((cache) => cache.addAll(KM_PRECACHE))
            .catch(() => null)
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k.startsWith('km-app-') && k !== KM_VERSION).map((k) => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

// Solo le navigazioni (apertura pagine): rete sempre, pagina offline se la rete manca.
self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET' || req.mode !== 'navigate') return;
    const url = new URL(req.url);
    if (url.origin !== self.location.origin || url.pathname.startsWith('/card/')) return;

    event.respondWith(
        fetch(req).catch(() => caches.match(KM_OFFLINE_URL).then((r) => r || new Response('Offline', { status: 503 })))
    );
});

self.addEventListener('push', (event) => {
    let data = {};
    if (event.data) {
        try {
            data = event.data.json();
        } catch (e) {
            data = { title: 'Kommunity', body: event.data.text() };
        }
    }

    const title = data.title || 'Kommunity';
    const options = {
        body: data.body || '',
        icon: data.icon || '/pwa/icon-192.png',
        badge: data.badge || '/pwa/badge-96.png',
        tag: data.tag || 'kommunity-' + Date.now(),
        data: { url: data.url || '/dashboard' },
        renotify: !!data.renotify,
        requireInteraction: !!data.requireInteraction,
    };

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const targetUrl = (event.notification.data && event.notification.data.url) || '/dashboard';

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
            for (const client of list) {
                if (client.url.includes(self.location.origin) && 'focus' in client) {
                    client.focus();
                    if ('navigate' in client) return client.navigate(targetUrl);
                    return;
                }
            }
            if (self.clients.openWindow) return self.clients.openWindow(targetUrl);
        })
    );
});

self.addEventListener('pushsubscriptionchange', () => {
    // Il client (km-push.js) ri-registra la subscription al prossimo accesso.
});
