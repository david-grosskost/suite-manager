/*
 * The Suite Manager's service worker: shows its push notifications, even when
 * no tab of it is open, and opens the page they point to on a click.
 * The payload is a WebPushMessage (App\Notifications\DemoFinished).
 */
self.addEventListener('push', (event) => {
    const message = event.data ? event.data.json() : {};

    event.waitUntil(
        self.registration.showNotification(message.title ?? 'Suite Manager', {
            body: message.body,
            icon: message.icon,
            tag: message.tag,
            lang: message.lang,
            data: message.data,
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = event.notification.data?.url ?? '/';

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
            const open = windows.find((window) => window.url === url);

            return open ? open.focus() : self.clients.openWindow(url);
        }),
    );
});
