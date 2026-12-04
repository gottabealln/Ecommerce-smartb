const CACHE_NAME = 'smartb-pwa-v2';
const STATIC_ASSETS = [
    './assets/css/storefront.css',
    './assets/css/auth.css',
    './assets/js/storefront.js',
    './assets/js/pwa-install.js',
    './assets/icons/icon-192.png',
    './assets/icons/icon-512.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then((cache) => cache.addAll(STATIC_ASSETS).catch(() => {}))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) =>
            Promise.all(keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k)))
        ).then(() => self.clients.claim())
    );
});

// Network-first strategy so dynamic PHP / MySQL pages are always up-to-date
self.addEventListener('fetch', (event) => {
    if (event.request.method !== 'GET') return;

    event.respondWith(
        fetch(event.request)
            .then((response) => {
                if (response && response.status === 200 && response.type === 'basic') {
                    const url = event.request.url;
                    if (url.includes('/assets/')) {
                        const clone = response.clone();
                        caches.open(CACHE_NAME).then((cache) => cache.put(event.request, clone));
                    }
                }
                return response;
            })
            .catch(() => caches.match(event.request))
    );
});

// TRUE BACKGROUND WEB PUSH HANDLER (works even when the browser & app are closed!)
self.addEventListener('push', (event) => {
    event.waitUntil((async () => {
        let title = 'New Store Update';
        let body  = 'New products, restocks, or categories are live! Tap to view.';
        let url   = './';

        try {
            const sub = await self.registration.pushManager.getSubscription();
            if (sub && sub.endpoint) {
                const resp = await fetch('./api/notifications.php?endpoint=' + encodeURIComponent(sub.endpoint), {
                    cache: 'no-store',
                });
                const data = await resp.json();
                if (data && data.ok && data.notification) {
                    title = data.notification.title || title;
                    body  = data.notification.body || body;
                    url   = data.notification.target_url || url;
                }
            }
        } catch (err) {
            // Fall back to generic store update text if offline
        }

        await self.registration.showNotification(title, {
            body,
            icon: './assets/icons/icon-192.png',
            badge: './assets/icons/icon-192.png',
            vibrate: [150, 80, 150],
            data: { url },
        });
    })());
});

// Open target product / category / storefront URL when buyer clicks a device notification
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const targetUrl = (event.notification.data && event.notification.data.url) ? event.notification.data.url : './';
    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
            for (const client of clientList) {
                if ('focus' in client) {
                    client.navigate(targetUrl).catch(() => {});
                    return client.focus();
                }
            }
            if (self.clients.openWindow) {
                return self.clients.openWindow(targetUrl);
            }
        })
    );
});
