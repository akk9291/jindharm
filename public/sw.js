/* जिनधर्म service worker — keeps the site usable on slow or no network. */
const VERSION = 'v1';
const PAGES = 'jd-pages-' + VERSION;
const ASSETS = 'jd-assets-' + VERSION;
const OFFLINE_URL = '/offline.html';
const PRECACHE = [
  OFFLINE_URL,
  '/css/site-v1.css',
  '/css/theme-v1.css',
  '/images/logo.png',
  '/images/icons/icon-192.png',
];
const MAX_PAGES = 40;
const MAX_ASSETS = 200;

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(ASSETS).then((c) => c.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) => Promise.all(
      keys.filter((k) => k.startsWith('jd-') && ![PAGES, ASSETS].includes(k)).map((k) => caches.delete(k))
    )).then(() => self.clients.claim())
  );
});

async function trim(cacheName, max) {
  const cache = await caches.open(cacheName);
  const keys = await cache.keys();
  for (let i = 0; i < keys.length - max; i++) await cache.delete(keys[i]);
}

function skip(url, request) {
  if (request.method !== 'GET') return true;
  if (url.origin !== self.location.origin) return true;
  const p = url.pathname;
  if (p.startsWith('/admin') || p.startsWith('/lang/') || p.startsWith('/_dev')) return true;
  if (/\.(mp3|mp4|m4a|pdf|zip)$/i.test(p)) return true; // big/range-requested media: straight to network
  if (request.headers.has('range')) return true;
  return false;
}

self.addEventListener('fetch', (event) => {
  const { request } = event;
  const url = new URL(request.url);
  if (skip(url, request)) return;

  // Pages: network first, fall back to the last copy, then to the offline page.
  if (request.mode === 'navigate') {
    event.respondWith((async () => {
      try {
        const res = await fetch(request);
        if (res.ok) {
          const copy = res.clone();
          caches.open(PAGES).then((c) => c.put(request, copy)).then(() => trim(PAGES, MAX_PAGES));
        }
        return res;
      } catch (e) {
        const cached = await caches.match(request, { ignoreSearch: true });
        return cached || caches.match(OFFLINE_URL);
      }
    })());
    return;
  }

  // CSS, JS, images, fonts: serve from cache at once, refresh in the background.
  if (/\.(css|js|png|jpe?g|webp|gif|svg|ico|woff2?)$/i.test(url.pathname)) {
    event.respondWith((async () => {
      const cache = await caches.open(ASSETS);
      const cached = await cache.match(request);
      const network = fetch(request).then((res) => {
        if (res.ok) cache.put(request, res.clone()).then(() => trim(ASSETS, MAX_ASSETS));
        return res;
      }).catch(() => cached);
      return cached || network;
    })());
  }
});
