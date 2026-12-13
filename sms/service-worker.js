/**
 * School Management System — unified service worker (admin, teacher and parent portals).
 *
 * Rules:
 *  - PHP pages and POST requests are NEVER served from cache; they always go to the network.
 *  - Offline navigations fall back to offline.html.
 *  - CSS/JS are network-first so UI updates land immediately, with cache fallback offline.
 *  - Images/fonts are cache-first with a background refresh.
 *
 * Bump CACHE_VERSION whenever shipped assets change.
 */

const CACHE_VERSION = 'sms-shell-v9';
const OFFLINE_URL = 'offline.html';

const PRECACHE = [
  OFFLINE_URL,
  'manifest.json',
  'assets/images/icon-192x192.png',
  'assets/images/icon-512x512.png',
  'assets/images/apple-touch-icon.png',
  'assets/css/mono-theme.css',
  'assets/css/row-actions.css',
  'assets/css/material-icons.css',
  'assets/fonts/MaterialIcons-Regular.woff2',
  'assets/js/theme.js',
  'assets/js/row-actions.js',
  'assets/js/pwa.js'
];

self.addEventListener('install', event => {
  event.waitUntil(
    caches.open(CACHE_VERSION)
      .then(cache => cache.addAll(PRECACHE))
      .catch(err => console.warn('[SW] Precache incomplete:', err))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys()
      .then(keys => Promise.all(
        keys.filter(key => key !== CACHE_VERSION).map(key => caches.delete(key))
      ))
      .then(() => self.clients.claim())
  );
});

function cachePut(request, response) {
  if (!response || (response.type !== 'opaque' && !response.ok)) return;
  const copy = response.clone();
  caches.open(CACHE_VERSION).then(cache => cache.put(request, copy)).catch(() => {});
}

function networkFirst(request) {
  return fetch(request)
    .then(response => {
      if (response.ok) cachePut(request, response);
      return response;
    })
    .catch(() => caches.match(request));
}

function cacheFirst(request) {
  return caches.match(request).then(cached => {
    const network = fetch(request)
      .then(response => { cachePut(request, response); return response; })
      .catch(() => cached);
    return cached || network;
  });
}

self.addEventListener('fetch', event => {
  const { request } = event;
  if (request.method !== 'GET') return;

  const url = new URL(request.url);

  if (request.mode === 'navigate' || url.pathname.endsWith('.php')) {
    event.respondWith(
      fetch(request).catch(() => {
        if (request.mode === 'navigate') {
          return caches.match(OFFLINE_URL, { ignoreSearch: true })
            .then(page => page || new Response('Offline', { status: 503, headers: { 'Content-Type': 'text/plain' } }));
        }
        return new Response('{"offline":true}', { status: 503, headers: { 'Content-Type': 'application/json' } });
      })
    );
    return;
  }

  if (url.hostname === 'fonts.googleapis.com' || url.hostname === 'fonts.gstatic.com') {
    event.respondWith(cacheFirst(request));
    return;
  }

  if (url.origin === location.origin) {
    const ext = url.pathname.split('.').pop().toLowerCase();
    if (['css', 'js'].includes(ext)) {
      event.respondWith(networkFirst(request).then(res => res || new Response('', { status: 504 })));
      return;
    }
    if (['png', 'jpg', 'jpeg', 'gif', 'svg', 'ico', 'webp', 'woff', 'woff2', 'ttf'].includes(ext)) {
      event.respondWith(cacheFirst(request));
      return;
    }
  }
});
