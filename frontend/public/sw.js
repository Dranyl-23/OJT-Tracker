const CACHE_PREFIX = 'ojt-shell-';
const CACHE_NAME = `${CACHE_PREFIX}__OJT_BUILD_ID__`;
const PRECACHE_URLS = __OJT_PRECACHE_URLS__;

const CORE_SHELL_PATHS = new Set([
    '/',
    '/index.html',
    '/manifest.webmanifest',
    '/theme-init.js',
    '/icons/icon.svg',
    '/icons/icon-192.png',
    '/icons/icon-512.png',
    '/icons/apple-touch-icon.png',
]);

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(CACHE_NAME)
            .then((cache) =>
                Promise.all(
                    PRECACHE_URLS.map((url) =>
                        cache.add(new Request(url, { cache: 'reload' })).catch(() => null),
                    ),
                ),
            )
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) =>
                Promise.all(
                    keys
                        .filter((key) => key.startsWith(CACHE_PREFIX) && key !== CACHE_NAME)
                        .map((key) => caches.delete(key)),
                ),
            )
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('message', (event) => {
    if (event.data?.type === 'SKIP_WAITING') {
        self.skipWaiting();
    }
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.method !== 'GET') return;

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;

    // Never intercept /api/* calls (authoritative timestamps, auth, OAuth redirects, exports, health checks).
    if (url.pathname.startsWith('/api/')) return;

    // Never intercept HTTP Range requests or audio/video files so browser streaming and seeking stay native.
    if (request.headers.has('range') || /\.(?:mp4|webm|ogg|mp3|wav|m4a)$/i.test(url.pathname)) return;

    if (request.mode === 'navigate') {
        event.respondWith(networkFirstNavigation(request));
        return;
    }

    if (url.pathname.startsWith('/assets/')) {
        event.respondWith(cacheFirstAsset(request));
        return;
    }

    if (CORE_SHELL_PATHS.has(url.pathname)) {
        event.respondWith(staleWhileRevalidate(request));
    }
});

async function networkFirstNavigation(request) {
    try {
        const response = await fetch(request);
        if (response.ok && response.type === 'basic') {
            const cache = await caches.open(CACHE_NAME);
            cache.put('/index.html', response.clone());
        }
        return response;
    } catch {
        const cached = await caches.match('/index.html');
        if (cached) return cached;
        return new Response('Offline — please reconnect to reach OJT Duty Hours Tracker.', {
            status: 503,
            statusText: 'Service Unavailable',
            headers: { 'Content-Type': 'text/plain; charset=utf-8' },
        });
    }
}

async function cacheFirstAsset(request) {
    const cached = await caches.match(request);
    if (cached) return cached;

    const response = await fetch(request);
    if (response.status === 200 && response.type === 'basic') {
        const cache = await caches.open(CACHE_NAME);
        cache.put(request, response.clone());
    }
    return response;
}

async function staleWhileRevalidate(request) {
    const cache = await caches.open(CACHE_NAME);
    const cached = await cache.match(request);

    const networkPromise = fetch(request)
        .then((response) => {
            if (response.ok && response.type === 'basic') {
                cache.put(request, response.clone());
            }
            return response;
        })
        .catch(() => null);

    return cached || (await networkPromise) || Response.error();
}
