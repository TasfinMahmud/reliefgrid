/*
 * ReliefGrid – Feature 3 service worker (scope: /distribution/).
 *
 * Lets an already-visited distribution counter page open without a connection:
 *  - pages and JSON under /distribution/ : network first, cached copy when offline
 *  - built assets (/build/, /js/)         : cache first
 * Writes (POST) are never cached here: the counter page queues them in IndexedDB.
 */
const CACHE = 'rg-distribution-v1';

self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const keys = await caches.keys();
        await Promise.all(keys.filter((k) => k.startsWith('rg-distribution-') && k !== CACHE).map((k) => caches.delete(k)));
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') {
        return;
    }
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/js/')) {
        event.respondWith((async () => {
            const cached = await caches.match(request, { ignoreVary: true });
            if (cached) {
                return cached;
            }
            const response = await fetch(request);
            if (response.ok) {
                (await caches.open(CACHE)).put(request, response.clone());
            }
            return response;
        })());
        return;
    }

    if (url.pathname.includes('/distribution/')) {
        event.respondWith((async () => {
            try {
                const response = await fetch(request);
                if (response.ok && !response.redirected) {
                    (await caches.open(CACHE)).put(request, response.clone());
                }
                return response;
            } catch (e) {
                const cached = await caches.match(request, { ignoreVary: true });
                if (cached) {
                    return cached;
                }
                return new Response('<h1>Offline</h1><p>This page was not opened on this device while online.</p>', {
                    status: 503,
                    headers: { 'Content-Type': 'text/html; charset=utf-8' },
                });
            }
        })());
    }
});
