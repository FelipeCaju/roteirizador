const CACHE = 'track7-static-v1';
const STATIC_ASSETS = ['./assets/app.css', './assets/components.css', './assets/sidebar.css', './assets/track7-brand.css', './assets/images/track7-icon.png'];

self.addEventListener('install', event => event.waitUntil(caches.open(CACHE).then(cache => cache.addAll(STATIC_ASSETS)).then(() => self.skipWaiting())));
self.addEventListener('activate', event => event.waitUntil(self.clients.claim()));
self.addEventListener('fetch', event => {
  if (event.request.method !== 'GET' || event.request.mode === 'navigate') return;
  event.respondWith(caches.match(event.request).then(cached => cached || fetch(event.request)));
});
