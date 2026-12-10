/* Sygma Solar Suite service worker: lets the CRM install as an app and shows a friendly page when offline.
   Only the app's own scripts, styles and icons are cached – never customer data or pages. */
const CACHE = 'sygma-v3'; // bump whenever app.js / app.css change so phones get the new copy
const OFFLINE = 'offline.html';
const PRECACHE = [OFFLINE, 'assets/vendor/bootstrap/css/bootstrap.min.css', 'assets/vendor/bootstrap-icons/bootstrap-icons.min.css', 'favicon.png', 'logo-sm.png'];

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(PRECACHE.map((p) => new URL(p, self.registration.scope).href))).then(() => self.skipWaiting()));
});
self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});
self.addEventListener('fetch', (e) => {
  const req = e.request;
  if (req.method !== 'GET' || new URL(req.url).origin !== self.location.origin) return;
  if (req.mode === 'navigate') {
    // Pages always come from the server (fresh data); offline → friendly page.
    e.respondWith(fetch(req).catch(() => caches.match(new URL(OFFLINE, self.registration.scope).href)));
    return;
  }
  if (/\/assets\/|\/favicon\.(svg|png|ico)|\/(logo(-sm)?|wordmark-light)\.png|\/apple-touch-icon\.png|\/app-icon\//.test(req.url)) {
    e.respondWith(caches.match(req).then((hit) => hit || fetch(req).then((res) => {
      if (res.ok) { const copy = res.clone(); caches.open(CACHE).then((c) => c.put(req, copy)); }
      return res;
    })));
  }
});

// Phone notifications (Web Push): the server sends an encrypted {title, body, url, tag}.
self.addEventListener('push', (e) => {
  let d = {};
  try { d = e.data ? e.data.json() : {}; } catch (err) { d = { body: e.data ? e.data.text() : '' }; }
  const scope = self.registration.scope;
  e.waitUntil(self.registration.showNotification(d.title || 'New notification', {
    body: d.body || '', tag: d.tag || undefined, renotify: !!d.tag,
    icon: new URL('app-icon/192.png', scope).href, badge: new URL('favicon.png', scope).href,
    data: { url: d.url || new URL('admin/notifications', scope).href },
  }));
});
// Tap → open that page in the app (reuse an open window when there is one).
self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  const url = (e.notification.data && e.notification.data.url) || self.registration.scope;
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
    const win = list.find((c) => c.url.startsWith(self.registration.scope));
    if (win) return win.focus().then(() => win.navigate ? win.navigate(url) : null).catch(() => self.clients.openWindow(url));
    return self.clients.openWindow(url);
  }));
});
