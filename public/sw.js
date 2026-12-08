/*
 * Vasavi Pipes SMS service worker — deliberately minimal.
 *
 * It exists so the browser offers "Install app" and so an offline user sees a clear message instead of a browser
 * error. It NEVER stores pages, Livewire responses, uploads, reports or any other signed-in data:
 *   - Page navigations always go to the network; only if the network is down is the static offline page shown.
 *   - Only the fingerprinted build files (/build/…) and the offline page/icons are cached; they hold no user data.
 *   - Every non-GET request (Livewire updates, login, posting stock) is left to the browser untouched.
 * Bump VERSION to drop the old caches when this file changes.
 */
const VERSION = 'sms-v1';
const STATIC_CACHE = VERSION + '-static';
const OFFLINE_URL = new URL('offline.html', self.registration.scope).href;
const BASE_PATH = new URL(self.registration.scope).pathname;

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(STATIC_CACHE).then((cache) => cache.add(OFFLINE_URL)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k.startsWith('sms-') && !k.startsWith(VERSION)).map((k) => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;

    // Page loads: network only. Offline → the static notice. Nothing signed-in is ever cached.
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)));
        return;
    }

    // Fingerprinted build assets and icons are public and immutable: cache-first.
    if (url.pathname.startsWith(BASE_PATH + 'build/') || url.pathname.startsWith(BASE_PATH + 'icons/')) {
        event.respondWith(
            caches.match(request).then((hit) => hit || fetch(request).then((response) => {
                if (response.ok) {
                    const copy = response.clone();
                    caches.open(STATIC_CACHE).then((cache) => cache.put(request, copy));
                }
                return response;
            }))
        );
    }
    // Everything else (Livewire, attachments, exports) falls through to the browser, uncached.
});
