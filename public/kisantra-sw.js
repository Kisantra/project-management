// The PWA settings plugin generates serviceworker.js. Register this app-owned worker instead.
self.addEventListener('install', event => event.waitUntil(self.skipWaiting()))
self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        const names = await caches.keys()
        await Promise.all(names.filter(name => name.startsWith('pwa-v')).map(name => caches.delete(name)))
        await self.clients.claim()
    })())
})

self.addEventListener('fetch', event => {
    if (event.request.mode !== 'navigate' || event.request.method !== 'GET') return
    event.respondWith(fetch(event.request).catch(() => new Response(
        '<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Project · Offline</title><main style="max-width:32rem;margin:18vh auto;padding:1.5rem;font:1rem/1.6 system-ui"><h1>Koneksi terputus</h1><p>Sambungkan perangkat ke internet untuk membuka Project.</p><a href="">Coba lagi</a></main></html>',
        { headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' } }
    )))
})

function isNotificationTarget(path) {
    return path === '/' || /^\/notifikasi\/kertas-kerja\/\d+$/.test(path)
}

self.addEventListener('push', event => {
    const message = event.data?.json()
    if (!message || !isNotificationTarget(message.url)) return
    event.waitUntil(self.registration.showNotification('Project', {
        body: message.body, tag: message.tag, data: { url: message.url },
        icon: '/images/pwa/project-blue/icon-192.png',
    }))
})

self.addEventListener('message', event => {
    if (event.data !== 'kis-device-logout') return
    event.waitUntil((async () => {
        const subscription = await self.registration.pushManager?.getSubscription()
        await subscription?.unsubscribe()
        for (const notification of await self.registration.getNotifications()) notification.close()
    })())
})

self.addEventListener('notificationclick', event => {
    event.notification.close()
    const path = event.notification.data?.url
    if (!isNotificationTarget(path)) return
    const url = new URL(path, self.location.origin).href
    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true })
        const existing = windows.find(client => client.url === url)
        return existing ? existing.focus() : self.clients.openWindow(url)
    })())
})
