/* Donalde — service worker : pages en réseau d'abord, ressources compilées en cache, alertes application fermée. */
const VERSION = 'donalde-v3-b2d9622';
const HORS_LIGNE = '/hors-ligne';

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(VERSION).then((cache) => cache.addAll([HORS_LIGNE, '/images/icone-192.png', '/images/logo-dc-knowing.png'])));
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

/* Alerte poussée par Donalde : contenu déjà chiffré pour cet appareil, affiché tel quel. */
self.addEventListener('push', (event) => {
    let alerte = {};
    try {
        alerte = event.data ? event.data.json() : {};
    } catch {
        alerte = {};
    }
    event.waitUntil(self.registration.showNotification(alerte.titre || 'Donalde', {
        body: alerte.texte || 'Touchez pour ouvrir Donalde.',
        icon: '/images/icone-192.png',
        badge: '/images/icone-192.png',
        tag: alerte.cle || undefined,
        // Un second rappel du même point remplace le premier, mais prévient de nouveau.
        renotify: Boolean(alerte.cle) && alerte.silencieux !== true,
        silent: alerte.silencieux === true,
        requireInteraction: alerte.alerte === true && alerte.silencieux !== true,
        lang: 'fr',
        data: { lien: alerte.lien || '/' },
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = new URL(event.notification.data?.lien || '/', self.location.origin);
    const cible = url.origin === self.location.origin ? url.href : self.location.origin;
    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(async (fenetres) => {
        const ouverte = fenetres.find((f) => new URL(f.url).origin === self.location.origin);
        if (!ouverte) return self.clients.openWindow(cible);
        await ouverte.focus();
        return ouverte.navigate(cible).catch(() => self.clients.openWindow(cible));
    }));
});
