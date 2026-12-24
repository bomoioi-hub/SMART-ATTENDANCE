/* Service worker: hanya menyimpan aset statis dan halaman luring. Halaman berisi data pribadi tidak pernah disimpan. */
const CACHE = 'sa-v2';
const SHELL = ['/offline', '/css/app.css', '/vendor/bootstrap/bootstrap.min.css', '/vendor/fonts/plus-jakarta-sans.woff2', '/icons/icon.svg'];
self.addEventListener('install', (e) => e.waitUntil(caches.open(CACHE).then((c) => c.addAll(SHELL)).then(() => self.skipWaiting())));
self.addEventListener('activate', (e) => e.waitUntil(caches.keys().then((k) => Promise.all(k.filter((x) => x !== CACHE).map((x) => caches.delete(x)))).then(() => self.clients.claim())));
self.addEventListener('fetch', (e) => {
    const u = new URL(e.request.url);
    if (e.request.method !== 'GET' || u.origin !== location.origin) return;
    if (e.request.mode === 'navigate') return e.respondWith(fetch(e.request).catch(() => caches.match('/offline')));
    if (/^\/(css|js|vendor|icons)\//.test(u.pathname)) {
        e.respondWith(caches.open(CACHE).then(async (c) => {
            const hit = await c.match(e.request);
            const net = fetch(e.request).then((r) => { if (r.ok) c.put(e.request, r.clone()); return r; });
            return hit || net;
        }));
    }
});
self.addEventListener('push', (e) => {
    const d = e.data ? e.data.json() : {};
    e.waitUntil(self.registration.showNotification(d.title || 'Notifikasi', { body: d.body, icon: '/icons/icon-192.png', data: { url: d.url } }));
});
self.addEventListener('notificationclick', (e) => { e.notification.close(); e.waitUntil(self.clients.openWindow(e.notification.data.url || '/')); });
