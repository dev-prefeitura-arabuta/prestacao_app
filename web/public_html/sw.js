/*
 * Service worker do PWA do portal.
 *
 * Só guarda em cache a página offline e os ícones. As páginas do sistema e os
 * anexos NÃO são guardados: têm dados pessoais e de sessão e precisam vir
 * sempre do servidor. Sem conexão, a navegação mostra a página offline.
 */
const CACHE = 'prestacao-pwa-v1';
const OFFLINE_URL = 'offline.html';
const PRECACHE = [
  OFFLINE_URL,
  'assets/pwa/icon-192.png',
  'assets/pwa/icon-512.png',
  'assets/pwa/apple-touch-icon.png',
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE).then((cache) => cache.addAll(PRECACHE)).then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches
      .keys()
      .then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;

  if (req.mode === 'navigate') {
    event.respondWith(fetch(req).catch(() => caches.match(OFFLINE_URL)));
    return;
  }

  const url = new URL(req.url);
  if (url.origin === self.location.origin && url.pathname.includes('/assets/pwa/')) {
    event.respondWith(caches.match(req).then((hit) => hit || fetch(req)));
  }
});
