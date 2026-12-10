// Push only. Page navigation and assets continue to use the network normally.
self.addEventListener('push', event => {
    const message = event.data?.json();
    if (!message?.title) return;
    event.waitUntil(self.registration.showNotification(message.title, {
        body: message.body,
        icon: '/icons/fullparty-192.png',
        tag: message.tag,
        data: { url: message.url },
    }));
});

self.addEventListener('notificationclick', event => {
    event.notification.close();
    const target = new URL(event.notification.data?.url || '/account/notifications', self.location.origin);
    if (target.origin !== self.location.origin) return;
    event.waitUntil(clients.openWindow(target.href));
});
