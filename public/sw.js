/*
 * SiteSupply – service worker
 *
 * Strategie:
 *  - Navigare (pagini HTML): întâi rețeaua; fără conexiune → pagina /offline
 *  - Fișiere statice din /build și /icons: cache, actualizate în fundal
 *  - Cereri POST / Livewire / API: niciodată din cache
 *
 * La o schimbare de strategie, crește VERSION ca să se golească cache-ul vechi.
 */
const VERSION = 'v3';
const STATIC_CACHE = `sitesupply-static-${VERSION}`;
const OFFLINE_URL = '/offline';

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE)
            .then((cache) => cache.addAll([OFFLINE_URL, '/icons/favicon.svg', '/aplicatie.webmanifest']))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k !== STATIC_CACHE).map((k) => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin) return;
    if (url.pathname.startsWith('/livewire') || url.pathname.startsWith('/api')) return;

    // Pagini: rețea, cu fallback offline
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)));
        return;
    }

    // Fișiere statice versionate de Vite: cache-first
    if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/icons/')) {
        event.respondWith(
            caches.open(STATIC_CACHE).then(async (cache) => {
                const cached = await cache.match(request);
                if (cached) return cached;
                const response = await fetch(request);
                if (response.ok) cache.put(request, response.clone());
                return response;
            })
        );
    }
});

// Notificări push (atenționările de la clopoțel)
self.addEventListener('push', (event) => {
    let data = {};
    try { data = event.data ? event.data.json() : {}; } catch (e) { data = { title: 'SiteSupply', body: event.data ? event.data.text() : '' }; }
    event.waitUntil(self.registration.showNotification(data.title || 'SiteSupply', {
        body: data.body || '',
        icon: '/icons/icon-192.png',
        badge: '/icons/icon-192.png',
        tag: data.tag || undefined,
        data: { url: data.url || '/' },
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = event.notification.data?.url || '/';
    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
            for (const client of list) {
                if (new URL(client.url).origin === self.location.origin && 'navigate' in client) {
                    return client.focus().then(() => client.navigate(url));
                }
            }
            return self.clients.openWindow(url);
        })
    );
});
