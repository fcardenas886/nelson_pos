const CACHE_NAME = 'nelson-pos-movil-v5.0.1';
const ASSETS = [
  'manifest.json',
  'css/movil.css',
  'js/movil.js',
  'vendor/html5-qrcode.min.js',
  '../assets/vendor/fontawesome/css/all.min.css',
  '../assets/icons/icon-192.png',
  '../assets/icons/icon-512.png'
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => {
      return Promise.allSettled(
        ASSETS.map((u) => fetch(u).then((r) => (r.ok ? cache.put(u, r) : null)).catch(() => null))
      );
    }).then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.map((k) => (k !== CACHE_NAME ? caches.delete(k) : null)))
    ).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);

  // Nunca cachear APIs ni páginas PHP dinámicas de sesión/login
  if (url.pathname.includes('/api/') || url.pathname.endsWith('.php')) {
    return;
  }

  event.respondWith(
    caches.match(req).then((cached) => {
      const network = fetch(req).then((res) => {
        if (res && res.status === 200) {
          const clone = res.clone();
          caches.open(CACHE_NAME).then((c) => c.put(req, clone));
        }
        return res;
      }).catch(() => cached);
      return cached || network;
    })
  );
});
