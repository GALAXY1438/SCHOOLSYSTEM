/**
 * Teacher Portal Service Worker
 *
 * Key rule: PHP pages are NEVER cached — they always go to the network.
 * PHP pages are session-gated; caching them causes 404s / stale redirects
 * when the PWA launches without an active session.
 *
 * Only truly static assets (fonts, CSS, images, JS) are cached.
 */

const SW_VERSION   = 'teacher-v3';
const STATIC_CACHE = 'teacher-static-v3';

// Only cache genuinely static, non-session assets
const PRECACHE_ASSETS = [
  '/schoolmanagementsystem/sms/manifest-teacher.json',
  '/schoolmanagementsystem/sms/assets/images/icon-192x192.png',
  '/schoolmanagementsystem/sms/assets/images/icon-512x512.png'
];

// ── Install ────────────────────────────────────────────────────────────────
self.addEventListener('install', event => {
  self.skipWaiting();
  event.waitUntil(
    caches.open(STATIC_CACHE).then(cache => {
      return cache.addAll(PRECACHE_ASSETS).catch(err => {
        // Non-fatal — assets may not exist yet
        console.log('[Teacher SW] Precache partial failure:', err);
      });
    })
  );
});

// ── Activate — wipe all old caches ────────────────────────────────────────
self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys().then(keys =>
      Promise.all(keys.filter(k => k !== STATIC_CACHE).map(k => caches.delete(k)))
    ).then(() => self.clients.claim())
  );
});

// ── Fetch ──────────────────────────────────────────────────────────────────
self.addEventListener('fetch', event => {
  const { request } = event;
  const url = new URL(request.url);

  // Only handle GET
  if (request.method !== 'GET') return;

  // ── RULE 1: Never intercept PHP pages ────────────────────────────────────
  // PHP pages are session-gated. Always fetch from network — never serve
  // from cache — otherwise a stale cached redirect causes 404 on PWA launch.
  if (url.pathname.endsWith('.php')) {
    event.respondWith(
      fetch(request).catch(() => {
        // Offline fallback for PHP: return a simple offline message
        return new Response(
          `<!DOCTYPE html><html><head><meta charset="UTF-8">
           <meta name="viewport" content="width=device-width,initial-scale=1">
           <title>Offline</title>
           <style>body{font-family:sans-serif;text-align:center;padding:60px 20px;color:#5f6368;}
           h2{color:#673ab7;} a{color:#673ab7;}</style></head>
           <body><h2>📶 You are offline</h2>
           <p>Please check your internet connection and try again.</p>
           <a href="/schoolmanagementsystem/sms/teacher_login.php">Retry</a></body></html>`,
          { headers: { 'Content-Type': 'text/html; charset=utf-8' } }
        );
      })
    );
    return;
  }

  // ── RULE 2: Google Fonts — network first, cache fallback ─────────────────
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

  // ── RULE 3: Same-origin static assets — cache first, network fallback ────
  if (url.origin === location.origin) {
    const ext = url.pathname.split('.').pop().toLowerCase();
    const staticExts = ['css', 'js', 'png', 'jpg', 'jpeg', 'gif', 'svg', 'ico', 'woff', 'woff2', 'ttf', 'webp'];
    if (staticExts.includes(ext)) {
      event.respondWith(
        caches.match(request).then(cached => {
          if (cached) return cached;
          return fetch(request).then(res => {
            if (res.ok) {
              caches.open(STATIC_CACHE).then(c => c.put(request, res.clone()));
            }
            return res;
          });
        })
      );
      return;
    }
  }

  // ── RULE 4: Everything else — straight network, no caching ───────────────
  // (covers cross-origin scripts, API calls, etc.)
});
