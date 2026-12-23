/* Shows notifications while the office is closed, and a short page when there is no internet.
   It never stores office pages, because they hold private data. */
const OFFLINE = '/offline.html';

self.addEventListener('install', (e) => {
    e.waitUntil(
        caches
            .open('offline-1')
            .then((cache) => cache.addAll([OFFLINE, '/images/icon-192.png']))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()));

self.addEventListener('fetch', (e) => {
    if (e.request.mode === 'navigate') {
        e.respondWith(
            fetch(e.request).catch(() => caches.match(OFFLINE)),
        );
    }
});

self.addEventListener('push', (e) => {
    const data = e.data ? e.data.json() : {};
    e.waitUntil(
        self.clients
            .matchAll({ type: 'window', includeUncontrolled: true })
            .then((windows) => {
                // An open office page shows the message by itself.
                if (
                    windows.some(
                        (w) =>
                            w.visibilityState === 'visible' &&
                            new URL(w.url).pathname.startsWith('/office'),
                    )
                ) {
                    return undefined;
                }

                return self.registration.showNotification(
                    data.title || 'Allos Office',
                    {
                        body: data.body || '',
                        icon: '/images/icon-192.png',
                        tag: data.url,
                        data: { url: data.url || '/office' },
                    },
                );
            }),
    );
});

self.addEventListener('notificationclick', (e) => {
    e.notification.close();
    const url = new URL(e.notification.data.url, self.location.origin).href;
    e.waitUntil(
        self.clients
            .matchAll({ type: 'window', includeUncontrolled: true })
            .then((windows) => {
                const open = windows.find((w) =>
                    new URL(w.url).pathname.startsWith('/office'),
                );

                return open
                    ? open
                          .focus()
                          .then((w) => w.navigate(url))
                          .catch(() => self.clients.openWindow(url))
                    : self.clients.openWindow(url);
            }),
    );
});
