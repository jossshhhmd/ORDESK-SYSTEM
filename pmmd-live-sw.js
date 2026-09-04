/* PATCH 180: PMMD browser notification helper.
 * This service worker does not cache ORDESK pages and does not change app data.
 */
self.addEventListener("install", event => {
    event.waitUntil(self.skipWaiting());
});

self.addEventListener("activate", event => {
    event.waitUntil(self.clients.claim());
});

self.addEventListener("notificationclick", event => {
    event.notification.close();

    const targetUrl = new URL(
        (event.notification.data && event.notification.data.url) || "pouch_delivery.php",
        self.registration.scope
    ).href;

    event.waitUntil(
        self.clients.matchAll({ type: "window", includeUncontrolled: true }).then(clientList => {
            for (const client of clientList) {
                if (client.url.startsWith(self.registration.scope) && "focus" in client) {
                    if ("navigate" in client) {
                        client.navigate(targetUrl);
                    }
                    return client.focus();
                }
            }

            return self.clients.openWindow ? self.clients.openWindow(targetUrl) : undefined;
        })
    );
});
