/* global VERSION */
const prefix = 'usk-app-offline-';
const cacheName = prefix + VERSION;
const offlinePath = '/pwa/offline.html';

self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        const response = await fetch(offlinePath, { credentials: 'omit', cache: 'reload', redirect: 'error' });
        if (
            !response.ok ||
            !response.headers.get('content-type')?.includes('text/html') ||
            !(await response.clone().text()).includes('<body data-usk-offline>')
        ) {
            throw new Error('Offline page unavailable');
        }
        const cache = await caches.open(cacheName);
        await cache.put(offlinePath, response);
    })());
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const keys = await caches.keys();
        await Promise.all(keys.filter((key) => key.startsWith(prefix) && key !== cacheName).map((key) => caches.delete(key)));
        await self.clients.claim();
    })());
});

self.addEventListener('message', (event) => {
    if (event.data?.type === 'USK_ACTIVATE_UPDATE' && event.source?.url?.startsWith(self.location.origin + '/app/')) {
        event.waitUntil(self.skipWaiting());
    }
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);
    // Inertia requests, downloads, mutations, and public pages retain normal network semantics.
    if (url.origin !== self.location.origin || !url.pathname.startsWith('/app/') || request.mode !== 'navigate' || request.method !== 'GET') return;

    event.respondWith(fetch(request).catch(async () => {
        const cache = await caches.open(cacheName);
        return (await cache.match(offlinePath)) ?? Response.error();
    }));
});

// --- Notifications push (Whasend) ---------------------------------------------------------------
// Seules des pages de cette application peuvent être ouvertes au clic, jamais une adresse externe.
const pushTarget = (url) => {
    const target = new URL(url || '/app/dashboard', self.location.origin);
    return target.origin === self.location.origin && target.pathname.startsWith('/app/') ? target : new URL('/app/dashboard', self.location.origin);
};

self.addEventListener('push', (event) => {
    let notification = {};
    try {
        notification = event.data ? event.data.json() : {};
    } catch {
        notification = { title: 'USK', body: event.data ? event.data.text() : '' };
    }

    event.waitUntil(Promise.all([
        setBadge(notification.data?.badge),
        self.registration.showNotification(notification.title || 'USK', {
            body: notification.body || '',
            icon: notification.icon || '/pwa/icon-192.png',
            badge: '/pwa/icon-192.png',
            lang: 'fr',
            // Même tag : la nouvelle notification remplace l'ancienne au lieu de s'empiler.
            tag: notification.tag || notification.id,
            data: { id: notification.id, url: pushTarget(notification.url).href },
        }),
    ]));
});

// Pastille de l'icône de l'app installée : nombre de non-lus envoyé avec chaque push.
async function setBadge(count) {
    if (!Number.isInteger(count) || !('setAppBadge' in self.navigator)) return;
    try {
        if (count > 0) await self.navigator.setAppBadge(count);
        else await self.navigator.clearAppBadge();
    } catch {
        // Non pris en charge ici (onglet non installé, réglage du système) : la notification s'affiche quand même.
    }
}

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = pushTarget(event.notification.data?.url);

    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        // Réutiliser un onglet de l'application déjà ouvert plutôt que d'en empiler un nouveau.
        const open = windows.find((client) => new URL(client.url).pathname.startsWith('/app/') && 'navigate' in client);
        if (open) {
            await open.focus();
            return open.navigate(target.href);
        }
        return self.clients.openWindow(target.href);
    })());
});

// Le navigateur a renouvelé l'abonnement : on le renvoie au serveur, qui reconnaît l'utilisateur à sa session.
self.addEventListener('pushsubscriptionchange', (event) => {
    event.waitUntil((async () => {
        const options = event.oldSubscription?.options;
        const subscription = event.newSubscription || (options ? await self.registration.pushManager.subscribe(options) : null);
        if (!subscription) return;
        await fetch('/app/push/subscription', {
            method: 'POST',
            credentials: 'include',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify(subscription),
        });
    })());
});
