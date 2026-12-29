/* Donalde — service worker : pages en réseau d'abord, ressources compilées en cache. */
const VERSION = 'donalde-v2';
const HORS_LIGNE = '/hors-ligne';

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(VERSION).then((cache) => cache.addAll([HORS_LIGNE, '/images/icone.svg', '/images/logo-dc-knowing.png'])));
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys().then((cles) => Promise.all(cles.filter((cle) => cle !== VERSION).map((cle) => caches.delete(cle)))));
    self.clients.claim();
});

self.addEventListener('fetch', (event) => {
    const requete = event.request;
    if (requete.method !== 'GET' || new URL(requete.url).origin !== self.location.origin) {
        return;
    }

    if (requete.mode === 'navigate') {
        event.respondWith(fetch(requete).catch(() => caches.match(HORS_LIGNE)));
        return;
    }

    if (requete.url.includes('/build/') || requete.url.includes('/images/')) {
        event.respondWith(caches.match(requete).then((trouve) => trouve || fetch(requete).then((reponse) => {
            const copie = reponse.clone();
            caches.open(VERSION).then((cache) => cache.put(requete, copie));
            return reponse;
        })));
    }
});
