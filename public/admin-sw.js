'use strict';

const DEFAULT_ICON = '/images/pwa-icon-192.png';
const DEFAULT_URL = '/admin/dashboard';

self.addEventListener('install', (event) => {
    event.waitUntil(self.skipWaiting());
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('push', (event) => {
    let payload = {};

    if (event.data) {
        try {
            payload = event.data.json();
        } catch (error) {
            payload = {
                title: 'Bonbon Admin',
                body: event.data.text(),
            };
        }
    }

    const title = payload.title || 'Bonbon Admin';
    const data = payload.data && typeof payload.data === 'object' ? payload.data : {};

    const options = {
        body: payload.body || '',
        icon: payload.icon || DEFAULT_ICON,
        badge: payload.badge || DEFAULT_ICON,
        tag: payload.tag || 'bonbon-admin-notification',
        renotify: true,
        requireInteraction: true,
        vibrate: [200, 100, 200],
        data: {
            url: data.url || DEFAULT_URL,
            order_id: data.order_id || null,
            increment_id: data.increment_id || null,
            type: data.type || 'general',
        },
    };

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const rawUrl = (event.notification.data && event.notification.data.url) || DEFAULT_URL;
    let targetUrl;

    try {
        const parsed = new URL(rawUrl, self.location.origin);
        targetUrl = parsed.origin === self.location.origin
            ? parsed.href
            : new URL(DEFAULT_URL, self.location.origin).href;
    } catch (error) {
        targetUrl = new URL(DEFAULT_URL, self.location.origin).href;
    }

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
            for (const client of clientList) {
                if (client.url === targetUrl && 'focus' in client) {
                    return client.focus();
                }
            }

            const adminBaseUrl = new URL('/admin', self.location.origin).href;

            for (const client of clientList) {
                if (client.url.startsWith(adminBaseUrl) && 'focus' in client) {
                    if ('navigate' in client) {
                        return client.navigate(targetUrl).then((navigatedClient) => {
                            return navigatedClient ? navigatedClient.focus() : client.focus();
                        });
                    }

                    return client.focus();
                }
            }

            if (self.clients.openWindow) {
                return self.clients.openWindow(targetUrl);
            }

            return undefined;
        })
    );
});
