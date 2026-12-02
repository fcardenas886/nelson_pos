// Service Worker Autónomo para Minimarket POS
// Versión de caché alineada con el sistema
const CACHE_NAME = 'minimarket-pos-cache-v5.0.0';

const PRECACHE_ASSETS = [
  'pos.php',
  'manifest.json',
  'assets/css/style.css',
  'assets/js/pos.js',
  'assets/js/ui.js',
  'assets/js/pos-offline-db.js',
  'assets/js/printer-direct.js',
  'assets/vendor/fontawesome/css/all.min.css',
  'assets/icons/icon-192.png',
  'assets/icons/icon-512.png',
  'assets/icons/icon-maskable-192.png',
  'assets/icons/icon-maskable-512.png'
];

// Instalación: Precarga de recursos estáticos básicos
self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => {
      console.log('[SW] Precargando App Shell y recursos estáticos v4.14.0...');
      return Promise.allSettled(
        PRECACHE_ASSETS.map((url) =>
          fetch(url)
            .then((res) => {
              if (res.ok) return cache.put(url, res);
            })
            .catch((err) => console.warn('[SW] No se pudo precargar:', url, err))
        )
      );
    }).then(() => self.skipWaiting())
  );
});

// Activación: Limpieza de cachés antiguas al actualizar versión
self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) => {
      return Promise.all(
        keys.map((key) => {
          if (key !== CACHE_NAME) {
            console.log('[SW] Eliminando caché antigua:', key);
            return caches.delete(key);
          }
        })
      );
    }).then(() => self.clients.claim())
  );
});

// Intercepción de peticiones (Fetch)
self.addEventListener('fetch', (event) => {
  const req = event.request;
  const url = new URL(req.url);

  // Las peticiones no GET no se cachean en el Cache Storage
  if (req.method !== 'GET') {
    return;
  }

  // 1. Excluir app móvil (/movil/), cierre de sesión y login de la intercepción del SW raíz
  if (
    url.pathname.includes('/movil/') ||
    url.pathname.endsWith('logout.php') ||
    url.pathname.endsWith('login.php') ||
    url.pathname.includes('/api/auth')
  ) {
    return; // Petición directa a la red nativa o manejada por movil/sw.js
  }

  // 2. Navegación (Páginas HTML): Network First con timeout acelerado (2.5s) y fallback a Cache
  if (req.mode === 'navigate' || req.headers.get('accept')?.includes('text/html')) {
    const esPos = url.pathname.endsWith('pos.php') || url.pathname === '/' || url.pathname.endsWith('/');

    event.respondWith(
      (async () => {
        try {
          const fetchPromise = fetch(req).then((res) => {
            // Solo cachear pos.php si la respuesta es verdaderamente 200 OK
            if (res.status === 200 && esPos) {
              const resClone = res.clone();
              caches.open(CACHE_NAME).then((cache) => cache.put(req, resClone));
            }
            return res;
          });

          const timeoutPromise = new Promise((_, reject) =>
            setTimeout(() => reject(new Error('NetworkTimeout')), 4500)
          );

          const res = await Promise.race([fetchPromise, timeoutPromise]);
          if (res && res.ok && res.status === 200) {
            return res;
          }

          // Si el servidor web responde con error (500, 502, 503 por MySQL caído)
          if (esPos) {
            console.warn(`[SW] Servidor reportó estado HTTP ${res?.status || 503}. Sirviendo pos.php desde caché PWA.`);
            const cached = await caches.match(req);
            if (cached) return cached;
            const cachedPos = await caches.match('pos.php');
            if (cachedPos) return cachedPos;
          }

          return res;
        } catch (err) {
          // Sin conexión o servidor inalcanzable
          if (esPos) {
            console.log('[SW] Sin conexión: Sirviendo pos.php desde caché PWA');
            const cached = await caches.match(req);
            if (cached) return cached;
            const cachedPos = await caches.match('pos.php');
            if (cachedPos) return cachedPos;
          }

          return new Response(
            '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><title>Nelson POS - Sin Conexión</title><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="background:#0f172a;color:#f8fafc;font-family:system-ui,-apple-system,sans-serif;display:flex;align-items:center;justify-content:center;height:100vh;margin:0;padding:1rem;box-sizing:border-box;"><div style="background:#1e293b;border:1px solid #334155;border-radius:12px;padding:2rem;max-width:440px;text-align:center;"><h2 style="margin-top:0;color:#fbbf24;">🔌 Sin Conexión al Servidor</h2><p style="color:#94a3b8;font-size:0.95rem;line-height:1.5;">El servidor central no responde. Durante contingencias, solo el Punto de Venta (POS) está habilitado para operar.</p><div style="display:flex;gap:0.75rem;justify-content:center;margin-top:1.5rem;"><a href="pos.php" style="background:#3b82f6;color:#fff;padding:0.65rem 1.4rem;border-radius:8px;font-weight:600;text-decoration:none;">Ir a Punto de Venta</a><a href="logout.php" style="background:rgba(239,68,68,0.15);color:#ef4444;border:1px solid #ef4444;padding:0.65rem 1.4rem;border-radius:8px;font-weight:600;text-decoration:none;">Cerrar Sesión</a></div></div></body></html>',
            { headers: { 'Content-Type': 'text/html; charset=utf-8' } }
          );
        }
      })()
    );
    return;
  }

  // 2. Archivos estáticos (CSS, JS, Fuentes, Imágenes, Iconos): Cache First con actualización en segundo plano
  if (
    url.pathname.endsWith('.css') ||
    url.pathname.endsWith('.js') ||
    url.pathname.endsWith('.woff2') ||
    url.pathname.endsWith('.woff') ||
    url.pathname.endsWith('.ttf') ||
    url.pathname.endsWith('.png') ||
    url.pathname.endsWith('.svg') ||
    url.pathname.endsWith('.ico')
  ) {
    event.respondWith(
      caches.match(req).then((cached) => {
        const fetchPromise = fetch(req)
          .then((networkRes) => {
            if (networkRes.status === 200) {
              const clone = networkRes.clone();
              caches.open(CACHE_NAME).then((cache) => cache.put(req, clone));
            }
            return networkRes;
          })
          .catch(() => null);

        return cached || fetchPromise;
      })
    );
    return;
  }

  // Por defecto: ir a la red
  event.respondWith(fetch(req));
});
