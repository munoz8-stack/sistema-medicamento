/* Service Worker — Inventario Farmacéutico
 * - Recursos estáticos: caché primero (funcionan sin conexión).
 * - Páginas: red primero; si no hay conexión se usa la última copia (p. ej. la pantalla de escaneo).
 * - Datos de conteo: NO se cachean aquí; la cola de operaciones vive en IndexedDB y se sincroniza desde la página.
 */
const VERSION = 'v1.2.0';
const ESTATICOS = 'estaticos-' + VERSION;
const PAGINAS = 'paginas-v1';
const BASE = new URL('./', self.registration.scope).href;
const PRECARGA = [
    'css/app.css', 'js/app.js', 'js/barcode.js', 'js/scan-filter.js', 'js/conteo.js', 'js/lote-ocr.js', 'js/lote-camara.js',
    'vendor/zxing.min.js', 'vendor/chart.umd.min.js', 'manifest.json',
    'icons/icon-192.png', 'icons/icon-512.png', 'offline',
].map(r => BASE + r);

self.addEventListener('install', e => {
    e.waitUntil(caches.open(ESTATICOS).then(c => c.addAll(PRECARGA)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', e => {
    e.waitUntil(caches.keys().then(ks => Promise.all(ks.filter(k => k.startsWith('estaticos-') && k !== ESTATICOS).map(k => caches.delete(k))))
        .then(() => self.clients.claim()));
});

const esEstatico = url => /\.(css|js|png|svg|ico|json|woff2?|gz)$/.test(url.pathname) && !url.pathname.endsWith('sw.js');
// Páginas que conviene tener disponibles sin conexión
const paginaCacheable = url => /\/inventarios\/\d+\/escanear$/.test(url.pathname) || url.href === BASE || /\/escanear$/.test(url.pathname);

self.addEventListener('fetch', e => {
    const req = e.request, url = new URL(req.url);
    if (req.method !== 'GET' || url.origin !== location.origin) return;
    if (url.pathname.includes('/api/') || url.pathname.endsWith('/estado') || url.pathname.includes('/reportes/generar') || url.pathname.includes('/backup/')) return;

    if (esEstatico(url)) {
        // caché primero, actualizando en segundo plano
        e.respondWith(caches.open(ESTATICOS).then(async c => {
            const enCache = await c.match(req, { ignoreSearch: true });
            const red = fetch(req).then(r => { if (r.ok) c.put(req, r.clone()); return r; }).catch(() => enCache);
            return enCache || red;
        }));
        return;
    }

    if (req.mode === 'navigate') {
        e.respondWith(fetch(req).then(r => {
            if (r.ok && !r.redirected && paginaCacheable(url)) { const copia = r.clone(); caches.open(PAGINAS).then(c => c.put(req, copia)); }
            return r;
        }).catch(async () => (await caches.match(req, { ignoreSearch: true })) || caches.match(BASE + 'offline')));
    }
});
