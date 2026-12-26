// Separate scope: changing a marketplace subscription never opts an administrator in or out.
self.addEventListener('install', event => event.waitUntil(self.skipWaiting()));
self.addEventListener('push', event => {
    let payload = {};
    try { payload = event.data?.json() || {}; } catch { /* Generic alert for invalid payloads. */ }
    event.waitUntil(self.registration.showNotification('Prokejem · Sécurité', {
        body: payload.body || 'Consultez les alertes de votre compte.',
        icon: '/pwa/icon-192.png', badge: '/pwa/icon-192.png', lang: 'fr',
        tag: payload.tag || 'security', renotify: true,
        data: {activity: payload.activity === true}
    }));
});
self.addEventListener('notificationclick', event => {
    event.notification.close();
    const path = event.notification.data?.activity ? '/admin/activite-securite' : '/securite/appareils#alertes';
    const target = new URL(path, self.location.origin).href;
    event.waitUntil(self.clients.matchAll({type: 'window', includeUncontrolled: true}).then(windows => {
        const match = windows.find(client => client.url === target);
        return match ? match.focus() : self.clients.openWindow(target);
    }));
});
