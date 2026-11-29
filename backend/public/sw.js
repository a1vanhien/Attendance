/*
 * Service Worker — Smart Attendance Platform (GĐ6 — hạng mục 6.7)
 *
 * Chiến lược:
 *  - Precache: shell tĩnh (app shell) để app mở được khi mất mạng.
 *  - Navigation requests: network-first, fallback về cache rồi tới
 *    trang "mất kết nối".
 *  - Static assets (build assets, icons): stale-while-revalidate.
 *  - API/điểm danh: network-only — không cache dữ liệu nhạy cảm.
 */

const VERSION = 'v1.0.0';
const SHELL_CACHE = `sap-shell-${VERSION}`;
const ASSET_CACHE = `sap-assets-${VERSION}`;
const OFFLINE_URL = '/offline';

const SHELL_ASSETS = [
    OFFLINE_URL,
    '/pwa/icon-192.svg',
    '/pwa/icon-512.svg',
    '/manifest.webmanifest',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(SHELL_CACHE)
            .then((cache) => cache.addAll(SHELL_ASSETS))
            .then(() => self.skipWaiting())
            .catch(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(
                keys
                    .filter((key) => key !== SHELL_CACHE && key !== ASSET_CACHE)
                    .map((key) => caches.delete(key)),
            ))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('message', (event) => {
    if (event.data === 'sap:skip-waiting') {
        self.skipWaiting();
    }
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

    // Dữ liệu nhạy cảm (điểm danh, thông báo, API) — luôn gọi mạng.
    if (url.pathname.startsWith('/api/')
        || url.pathname.includes('/attendance/check-in')
        || url.pathname.includes('/attendance/gps')
        || url.pathname.includes('/notifications')) {
        return;
    }

    // Điều hướng trang: network-first.
    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request)
                .then((response) => {
                    const copy = response.clone();

                    caches.open(SHELL_CACHE).then((cache) => cache.put(request, copy));

                    return response;
                })
                .catch(async () => {
                    const cached = await caches.match(request);

                    if (cached) {
                        return cached;
                    }

                    const offline = await caches.match(OFFLINE_URL);

                    if (offline) {
                        return offline;
                    }

                    return new Response(
                        '<!DOCTYPE html><html lang="vi"><meta charset="utf-8">'
                        + '<title>Mất kết nối</title>'
                        + '<body style="font-family:system-ui;padding:2rem;text-align:center">'
                        + '<h1>Mất kết nối</h1>'
                        + '<p>Bạn đang offline. Vui lòng kết nối lại mạng và thử lại.</p>'
                        + '</body></html>',
                        { headers: { 'Content-Type': 'text/html; charset=utf-8' }, status: 503 },
                    );
                }),
        );

        return;
    }

    // Tài nguyên tĩnh: stale-while-revalidate.
    event.respondWith(
        caches.match(request).then((cached) => {
            const network = fetch(request)
                .then((response) => {
                    if (response.ok && (url.pathname.startsWith('/build/') || url.pathname.startsWith('/pwa/'))) {
                        const copy = response.clone();

                        caches.open(ASSET_CACHE).then((cache) => cache.put(request, copy));
                    }

                    return response;
                })
                .catch(() => cached);

            return cached || network;
        }),
    );
});
