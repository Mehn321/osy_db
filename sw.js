self.addEventListener('install', event => {
    self.skipWaiting();
});

self.addEventListener('activate', event => {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('push', event => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch (error) {
        data = { message: event.data ? event.data.text() : '' };
    }

    const showNotification = self.registration.showNotification(data.title || 'Panaon Youth Portal', {
        body: data.message || 'You have a new notification.',
        icon: './assets/images/logo.svg',
        badge: './assets/images/logo.svg',
        data: { url: data.url || './pages/my-notifications.php' }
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
