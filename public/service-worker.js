/* =============================================================================
 * dsBilling Enterprise — Service Worker
 * -----------------------------------------------------------------------------
 * Prinsip keamanan:
 *  - HANYA cache aset statis (CSS, JS, font, ikon, gambar publik).
 *  - TIDAK PERNAH cache halaman HTML / navigasi (berisi data autentikasi).
 *  - TIDAK PERNAH cache API, Livewire, autentikasi, admin, billing, CRM, AAA.
 *  - TIDAK PERNAH cache respons berisi Set-Cookie / Cache-Control: no-store.
 *  - Tidak menyimpan token / password di Cache Storage.
 *
 * Naikkan SW_VERSION untuk merilis versi baru & memicu notifikasi update.
 * ========================================================================== */

const SW_VERSION = 'v1.0.0';
const STATIC_CACHE = `dsbilling-static-${SW_VERSION}`;
const RUNTIME_CACHE = `dsbilling-runtime-${SW_VERSION}`;
const OFFLINE_URL = '/offline.html';

/** Cache yang dipertahankan saat aktivasi (sisanya dihapus). */
const KEEP_CACHES = [STATIC_CACHE, RUNTIME_CACHE];

/** Aset inti yang di-precache saat instalasi. */
const PRECACHE_URLS = [
    OFFLINE_URL,
    '/manifest.json',
    '/icons/dsbilling-icon-192.png',
    '/icons/dsbilling-icon-512.png',
    '/icons/dsbilling-maskable-192.png',
    '/icons/dsbilling-maskable-512.png',
    '/icons/apple-touch-icon.png',
];

/**
 * Prefix path yang DILARANG di-cache (data sensitif / autentikasi / dinamis).
 * Semua request ke path ini selalu lewat jaringan (network-only).
 */
const NEVER_CACHE_PREFIXES = [
    '/api/',
    '/livewire/',
    '/sanctum/',
    '/broadcasting/',
    '/login',
    '/logout',
    '/register',
    '/password',
    '/session',
    '/admin',
    '/dashboard',
    '/billing',
    '/crm',
    '/isp',
    '/noc',
    '/acs',
    '/genieacs',
    '/pelanggan',
    '/inventory',
    '/reports',
    '/settings',
    '/customer-portal',
    '/reseller-portal',
    '/technician',
    '/technician-portal',
    '/payment',
    '/guest',
];

/** Ekstensi aset statis yang aman di-cache. */
const STATIC_EXT = /\.(?:css|js|mjs|woff2?|ttf|otf|eot|png|jpe?g|gif|svg|webp|avif|ico)$/i;

/** Direktori aset statis aplikasi. */
const STATIC_PATH_PREFIXES = ['/build/', '/icons/', '/images/', '/fonts/', '/vendor/'];

/** Host CDN font yang boleh di-cache (bukan data aplikasi). */
const FONT_HOSTS = ['fonts.googleapis.com', 'fonts.gstatic.com', 'fonts.bunny.net'];

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

function isSameOrigin(url) {
    return url.origin === self.location.origin;
}

function isNeverCachePath(pathname) {
    for (const prefix of NEVER_CACHE_PREFIXES) {
        if (pathname === prefix || pathname.startsWith(prefix)) {
            return true;
        }
    }
    return false;
}

function isStaticAsset(url) {
    if (isNeverCachePath(url.pathname)) {
        return false;
    }
    for (const prefix of STATIC_PATH_PREFIXES) {
        if (url.pathname.startsWith(prefix)) {
            // Kecuali artefak sumber (map) — tetap aman tapi tidak diperlukan.
            return true;
        }
    }
    return STATIC_EXT.test(url.pathname);
}

function isFontHost(url) {
    return FONT_HOSTS.indexOf(url.hostname) !== -1;
}

/**
 * Guard keamanan: hanya simpan respons yang benar-benar aman ke cache.
 * Menolak redirect, error, opaque, no-store/private, dan respons bervariasi cookie.
 */
function isCacheable(response) {
    if (!response) return false;
    if (response.status !== 200) return false;
    if (response.type === 'opaqueredirect' || response.type === 'error') return false;

    // Hanya cache respons same-origin (basic) atau CORS eksplisit.
    if (response.type !== 'basic' && response.type !== 'cors') return false;

    let headers;
    try {
        headers = response.headers;
    } catch (e) {
        return false;
    }

    // Defense in depth: jangan cache bila ada sinyal cookie / privat.
    if (headers.get('Set-Cookie')) return false;

    const cacheControl = (headers.get('Cache-Control') || '').toLowerCase();
    if (cacheControl.indexOf('no-store') !== -1 || cacheControl.indexOf('private') !== -1) {
        return false;
    }

    const vary = (headers.get('Vary') || '').toLowerCase();
    if (vary.indexOf('cookie') !== -1 || vary.indexOf('*') !== -1) return false;

    const contentType = (headers.get('Content-Type') || '').toLowerCase();
    // Jangan pernah cache dokumen HTML.
    if (contentType.indexOf('text/html') !== -1) return false;

    return true;
}

/** Klon respons lalu simpan ke cache (tanpa mengganggu alur utama). */
function safePut(cacheName, request, response) {
    if (!isCacheable(response)) return;
    let clone;
    try {
        clone = response.clone();
    } catch (e) {
        return;
    }
    caches.open(cacheName).then((cache) => cache.put(request, clone)).catch(() => {});
}

// ---------------------------------------------------------------------------
// Lifecycle
// ---------------------------------------------------------------------------

self.addEventListener('install', (event) => {
    event.waitUntil(
        (async () => {
            const cache = await caches.open(STATIC_CACHE);
            await Promise.all(
                PRECACHE_URLS.map((url) =>
                    cache.add(new Request(url, { cache: 'reload' })).catch(() => {})
                )
            );
        })()
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        (async () => {
            // Hapus semua cache lama (versioned).
            const keys = await caches.keys();
            await Promise.all(
                keys.map((key) => (KEEP_CACHES.indexOf(key) === -1 ? caches.delete(key) : null))
            );

            // Aktifkan SW baru segera setelah klien lama di-refresh terkontrol.
            if (self.registration.navigationPreload) {
                try {
                    await self.registration.navigationPreload.disable();
                } catch (e) {}
            }

            await self.clients.claim();
        })()
    );
});

// Izinkan halaman memicu aktivasi SW baru (dipicu tombol "Perbarui").
self.addEventListener('message', (event) => {
    const data = event.data || {};
    if (data.type === 'SKIP_WAITING') {
        self.skipWaiting();
    }
});

// ---------------------------------------------------------------------------
// Fetch
// ---------------------------------------------------------------------------

self.addEventListener('fetch', (event) => {
    const request = event.request;

    // Hanya tangani GET. POST/PUT/PATCH/DELETE (transaksi, pembayaran) lewat langsung.
    if (request.method !== 'GET') return;

    let url;
    try {
        url = new URL(request.url);
    } catch (e) {
        return;
    }

    // Abaikan skema non-http(s) (chrome-extension, dsb).
    if (url.protocol !== 'http:' && url.protocol !== 'https:') return;

    // Jangan pernah cache request terautentikasi.
    if (request.headers.get('Authorization')) return;

    // 1) Navigasi / dokumen HTML -> network-only + offline fallback. Tidak pernah di-cache.
    if (request.mode === 'navigate' || request.destination === 'document') {
        event.respondWith(
            fetch(request).catch(async () => {
                const cache = await caches.open(STATIC_CACHE);
                const offline = await cache.match(OFFLINE_URL);
                return (
                    offline ||
                    new Response('Offline', {
                        status: 503,
                        statusText: 'Offline',
                        headers: { 'Content-Type': 'text/plain; charset=utf-8' },
                    })
                );
            })
        );
        return;
    }

    // 2) Path terlarang (API / auth / data sensitif) -> network-only.
    if (isNeverCachePath(url.pathname)) return;

    // 3) Aset statis same-origin -> cache-first + revalidate di background.
    if (isSameOrigin(url) && isStaticAsset(url)) {
        event.respondWith(
            (async () => {
                const cache = await caches.open(RUNTIME_CACHE);
                const cached = await cache.match(request);

                const network = fetch(request)
                    .then((response) => {
                        safePut(RUNTIME_CACHE, request, response);
                        return response;
                    })
                    .catch(() => null);

                if (cached) {
                    // Stale-while-revalidate: sajikan cache, perbarui di background.
                    network.catch(() => {});
                    return cached;
                }

                const fresh = await network;
                if (fresh) return fresh;

                const staticCache = await caches.open(STATIC_CACHE);
                return (await staticCache.match(request)) || Response.error();
            })()
        );
        return;
    }

    // 4) Font CDN -> cache-first (hanya aset font/stylesheet, bukan data aplikasi).
    if (isFontHost(url)) {
        event.respondWith(
            (async () => {
                const cache = await caches.open(RUNTIME_CACHE);
                const cached = await cache.match(request);
                if (cached) return cached;
                try {
                    const response = await fetch(request);
                    safePut(RUNTIME_CACHE, request, response);
                    return response;
                } catch (e) {
                    return Response.error();
                }
            })()
        );
        return;
    }

    // 5) Sisanya -> network-only (tidak ada cache).
});
