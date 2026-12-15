/**
 * pwabuilder-sw.js — PWA Service Worker for SMARTCAMP-K12 (offline-install copy)
 * Source of truth: /pwabuilder-sw.js at the project root.
 *
 * Pages: network first, so enrollment dates and the open/closed notice are
 * always current; the saved homepage is shown only when offline.
 * Icons and the token stylesheet: cache first.
 *
 * docker-entrypoint.sh stamps CACHE_NAME with the commit on every deploy,
 * and activate deletes the older caches.
 *
 * ⚠ KEEP IN SYNC with /pwabuilder-sw.js. This file is shipped inside the
 * offline-install package; if you edit the root copy, copy it here too.
 */

const CACHE_NAME = 'smartcamp-k12-network-first';
const HOME = '/';
const STATIC_ASSETS = [
  HOME,
  '/css/tokens.css',
  '/public/icons/icon-192.png',
  '/public/icons/icon-512.png',
  '/favicon.ico',
];

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(CACHE_NAME).then((cache) => cache.addAll(STATIC_ASSETS)));
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((key) => key !== CACHE_NAME).map((key) => caches.delete(key)))
    )
  );
  self.clients.claim();
});

function isHome(url) {
  return url.pathname === HOME && url.search === '';
}

self.addEventListener('fetch', (event) => {
  const { request } = event;
  if (request.method !== 'GET') return;

  const url = new URL(request.url);
  if (url.origin !== self.location.origin) return;

  if (request.mode === 'navigate') {
    event.respondWith(
      fetch(request)
        .then((response) => {
          if (response.ok && isHome(url)) {
            const copy = response.clone();
            caches.open(CACHE_NAME).then((cache) => cache.put(HOME, copy));
          }
          return response;
        })
        .catch(() =>
          caches.match(request).then((cached) => cached || caches.match(HOME))
        )
    );
    return;
  }

  if (STATIC_ASSETS.includes(url.pathname)) {
    event.respondWith(caches.match(request).then((cached) => cached || fetch(request)));
  }
});
