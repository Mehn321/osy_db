const CACHE_NAME = 'panaon-static-v3';
const STATIC_ASSET_REGEX = /\.(?:css|js|woff2?|ttf|eot|svg|png|jpg|jpeg|webp|gif|ico)(?:\?.*)?$/i;

self.addEventListener('install', event => {
    self.skipWaiting();
});

self.addEventListener('activate', event => {
    event.waitUntil(
        caches.keys().then(keys => Promise.all(
            keys.filter(k => k !== CACHE_NAME).map(k => caches.delete(k))
        )).then(() => self.clients.claim())
    );
});

// Cache static assets with Stale-While-Revalidate strategy
self.addEventListener('fetch', event => {
    const { request } = event;
    if (request.method !== 'GET') return;
    if (!request.url.startsWith('http://') && !request.url.startsWith('https://')) return;

    const url = new URL(request.url);

    // Bypass API calls, authentication, and dynamic PHP pages
    if (url.pathname.includes('/api/') || url.pathname.endsWith('.php')) {
        return;
    }

    // Only cache static assets (CSS, JS, fonts, images)
    if (STATIC_ASSET_REGEX.test(url.pathname)) {
        event.respondWith(
            caches.open(CACHE_NAME).then(cache => {
                return cache.match(request).then(cachedResponse => {
                    const fetchPromise = fetch(request).then(networkResponse => {
                        if (networkResponse && networkResponse.status === 200) {
                            cache.put(request, networkResponse.clone());
                        }
                        return networkResponse;
                    }).catch(() => cachedResponse);

                    return cachedResponse || fetchPromise;
                });
            })
        );
    }
});

self.addEventListener('push', event => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch (error) {
        data = { message: event.data ? event.data.text() : '' };
    }

    const iconUrl = new URL('assets/images/logo.svg', self.registration.scope).href;
    const notificationUrl = new URL(data.url || 'pages/my-notifications.php', self.registration.scope).href;
    const showNotification = self.registration.showNotification(data.title || 'Panaon Youth Portal', {
        body: data.message || 'You have a new notification.',
        icon: iconUrl,
        badge: iconUrl,
        silent: false,
        vibrate: [200, 100, 200],
        requireInteraction: true,
        data: { url: notificationUrl }
    });
    const updateOpenPages = self.clients.matchAll({ type: 'window', includeUncontrolled: true })
        .then(windowClients => {
            windowClients.forEach(client => client.postMessage({ type: 'PANAON_NOTIFICATION_PUSH' }));
        })
        .catch(error => console.error('Unable to refresh open notification views:', error));

    event.waitUntil(Promise.all([showNotification, updateOpenPages]));
});

self.addEventListener('notificationclick', event => {
    event.notification.close();
    event.waitUntil(clients.matchAll({ type: 'window', includeUncontrolled: true }).then(windowClients => {
        const target = new URL(event.notification.data.url || './pages/my-notifications.php', self.registration.scope).href;
        for (const client of windowClients) {
            if ('focus' in client) {
                client.navigate(target);
                return client.focus();
            }
        }
        return clients.openWindow(target);
    }));
});
