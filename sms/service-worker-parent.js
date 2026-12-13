/**
 * Parent Portal Service Worker
 * PHP pages are NEVER cached — always fetched from network.
 */

const STATIC_CACHE = 'parent-static-v3';

const PRECACHE_ASSETS = [
  '/schoolmanagementsystem/sms/manifest-parent.json',
  '/schoolmanagementsystem/sms/assets/images/icon-192x192.png',
  '/schoolmanagementsystem/sms/assets/images/icon-512x512.png'
];

self.addEventListener('install', event => {
  self.skipWaiting();
  event.waitUntil(
    caches.open(STATIC_CACHE).then(cache =>
      cache.addAll(PRECACHE_ASSETS).catch(err => console.log('[Parent SW] Precache:', err))
    )
  );
});

self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys().then(keys =>
      Promise.all(keys.filter(k => k !== STATIC_CACHE).map(k => caches.delete(k)))
    ).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', event => {
  const { request } = event;
  const url = new URL(request.url);

  if (request.method !== 'GET') return;

  // Never cache PHP — always network
  if (url.pathname.endsWith('.php')) {
    event.respondWith(
      fetch(request).catch(() => new Response(
        `<!DOCTYPE html><html><head><meta charset="UTF-8">
         <meta name="viewport" content="width=device-width,initial-scale=1">
         <title>Offline</title>
         <style>body{font-family:sans-serif;text-align:center;padding:60px 20px;color:#5f6368;}
         h2{color:#ff9800;} a{color:#ff9800;}</style></head>
         <body><h2>📶 You are offline</h2>
         <p>Please check your internet connection and try again.</p>
         <a href="/schoolmanagementsystem/sms/parent_login.php">Retry</a></body></html>`,
        { headers: { 'Content-Type': 'text/html; charset=utf-8' } }
      ))
    );
    return;
  }

  // Google Fonts — network first, cache fallback
  if (url.hostname === 'fonts.googleapis.com' || url.hostname === 'fonts.gstatic.com') {
    event.respondWith(
      caches.open(STATIC_CACHE).then(cache =>
        fetch(request)
          .then(res => { cache.put(request, res.clone()); return res; })
          .catch(() => cache.match(request))
      )
    );
    return;
  }

  // Same-origin static assets — cache first
  if (url.origin === location.origin) {
    const ext = url.pathname.split('.').pop().toLowerCase();
    const staticExts = ['css', 'js', 'png', 'jpg', 'jpeg', 'gif', 'svg', 'ico', 'woff', 'woff2', 'ttf', 'webp'];
    if (staticExts.includes(ext)) {
      event.respondWith(
        caches.match(request).then(cached => {
          if (cached) return cached;
          return fetch(request).then(res => {
            if (res.ok) caches.open(STATIC_CACHE).then(c => c.put(request, res.clone()));
            return res;
          });
        })
      );
      return;
    }
  }
});
