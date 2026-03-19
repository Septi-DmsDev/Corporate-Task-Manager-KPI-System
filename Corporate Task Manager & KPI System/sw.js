const CACHE_NAME = 'teknos-pwa-v1.0';

// Event Install: Langsung aktif tanpa menunggu
self.addEventListener('install', event => {
    self.skipWaiting();
});

// Event Activate: Bersihkan cache versi lama jika ada update
self.addEventListener('activate', event => {
    event.waitUntil(
        caches.keys().then(cacheNames => {
            return Promise.all(
                cacheNames.filter(name => name !== CACHE_NAME).map(name => caches.delete(name))
            );
        })
    );
});

// Event Fetch: Strategi Network-First (Cocok untuk PHP Dinamis)
self.addEventListener('fetch', event => {
    // Hanya tangkap request GET (jangan cache POST form submit)
    if (event.request.method !== 'GET') return;

    event.respondWith(
        fetch(event.request)
            .then(response => {
                // Jika jaringan sukses, simpan salinannya ke Cache
                const responseClone = response.clone();
                caches.open(CACHE_NAME).then(cache => {
                    cache.put(event.request, responseClone);
                });
                return response;
            })
            .catch(() => {
                // Jika jaringan mati/offline, panggil dari Cache
                return caches.match(event.request);
            })
    );
});