/* PATCH 180: PMMD browser notification helper.
 * This service worker does not cache ORDESK pages and does not change app data.
 */
self.addEventListener("install", event => {
    event.waitUntil(self.skipWaiting());
});

self.addEventListener("activate", event => {
    event.waitUntil(self.clients.claim());
});

/* V2.1028: background push (payload-less). Pull pending items from push_inbox.php; always show something. */
self.addEventListener("push", event => {
    const fallback = () => self.registration.showNotification("You have new ORDESK items", {
        body: "Open ORDESK to see what needs your action.",
        tag: "ordesk-push-fallback",
        data: { url: "dashboard.php" }
    });

    event.waitUntil((async () => {
        try {
            const sub = await self.registration.pushManager.getSubscription();
            if (!sub) return fallback();
            const key = sub.toJSON().keys || {};
            const res = await fetch(new URL("push_inbox.php", self.registration.scope).href, {
                method: "POST",
                cache: "no-store",
                credentials: "omit",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({ endpoint: sub.endpoint, auth: key.auth || "" })
            });
            if (!res.ok) return fallback();
            const items = ((await res.json()).items || []);
            if (!items.length) return fallback();
            await Promise.all(items.map(it => self.registration.showNotification(it.title || "ORDESK", {
                body: it.body || "",
                tag: it.event_key,
                data: { url: it.url || "dashboard.php" }
            })));
        } catch (e) {
            return fallback();
        }
    })());
});

self.addEventListener("notificationclick", event => {
    event.notification.close();

    let target = new URL(
        (event.notification.data && event.notification.data.url) || "pouch_delivery.php",
        self.registration.scope
    );
    if (target.origin !== self.location.origin) target = new URL("dashboard.php", self.registration.scope); // never open off-site
    const targetUrl = target.href;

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
