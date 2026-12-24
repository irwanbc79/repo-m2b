const CACHE_NAME = 'm2b-portal-v1';

self.addEventListener('install', (event) => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('push', (event) => {
    let payload = {
        title: 'M2B Portal',
        body: 'Ada pesan baru masuk di Portal M2B.',
        url: '/admin/mora-leads',
        tag: 'm2b-notification',
        badge_count: 1,
    };

    if (event.data) {
        try {
            const parsed = event.data.json();
            payload = Object.assign(payload, parsed);
        } catch (e) {
            payload.body = event.data.text() || payload.body;
        }
    }

    const options = {
        body: payload.body,
        icon: '/icons/icon-192.png',
        badge: '/icons/icon-192.png',
        tag: payload.tag || 'm2b-wa-chat',
        renotify: true,
        requireInteraction: false,
        data: {
            url: payload.url || '/admin/mora-leads',
        },
    };

    event.waitUntil(
        Promise.all([
            self.registration.showNotification(payload.title || 'M2B Portal', options),
            (async () => {
                try {
                    if (self.navigator && 'setAppBadge' in self.navigator && typeof payload.badge_count === 'number') {
                        await self.navigator.setAppBadge(payload.badge_count);
                    }
                } catch (e) {}
            })(),
        ])
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const targetUrl = (event.notification.data && event.notification.data.url) || '/admin/mora-leads';

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
            for (const client of clientList) {
                if (client.url && client.url.includes(self.location.origin) && 'focus' in client) {
                    if ('navigate' in client) {
                        client.navigate(targetUrl);
                    }
                    return client.focus();
                }
            }
            if (self.clients.openWindow) {
                return self.clients.openWindow(targetUrl);
            }
        })
    );
});
