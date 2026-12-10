/* Phone / browser notifications (free Web Push) + the live pop-ups while the app is open.
   Settings come from <body data-push-key data-push-base data-csrf-name data-csrf>. */
(() => {
  const body = document.body, key = body.dataset.pushKey, base = body.dataset.pushBase;
  if (!base) return;
  const csrf = () => ({ 'X-CSRF-TOKEN': body.dataset.csrf || '', 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/json' });
  const store = { get: (k) => { try { return localStorage.getItem(k); } catch (e) { return null; } }, set: (k, v) => { try { localStorage.setItem(k, v); } catch (e) {} } };
  const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const isIos = /iphone|ipad|ipod/i.test(navigator.userAgent);
  const standalone = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  const canPush = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window && !!key;
  const keyBytes = () => { const s = (key + '='.repeat((4 - key.length % 4) % 4)).replace(/-/g, '+').replace(/_/g, '/'); return Uint8Array.from(atob(s), (c) => c.charCodeAt(0)); };
  const sameKey = (sub) => { const k = sub.options && sub.options.applicationServerKey; if (!k) return true; const a = new Uint8Array(k), b = keyBytes(); return a.length === b.length && a.every((v, i) => v === b[i]); };
  const device = () => (/android/i.test(navigator.userAgent) ? 'Android' : isIos ? 'iPhone / iPad' : /windows/i.test(navigator.userAgent) ? 'Windows' : /mac/i.test(navigator.userAgent) ? 'Mac' : 'Browser') + (standalone ? ' app' : ' browser');

  async function save(sub) {
    const r = await fetch(base + '/push-subscribe', { method: 'POST', headers: csrf(), body: JSON.stringify(Object.assign(sub.toJSON(), { device: device() })) });
    if (r.ok) store.set('pushSaved', sub.endpoint + '|' + new Date().toDateString());
    return r.ok;
  }
  async function subscribe() {
    const reg = await navigator.serviceWorker.ready;
    let sub = await reg.pushManager.getSubscription();
    if (sub && !sameKey(sub)) { await sub.unsubscribe(); sub = null; }
    if (!sub) sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes() });
    if (store.get('pushSaved') !== sub.endpoint + '|' + new Date().toDateString()) await save(sub);
    return sub;
  }

  // Public helpers used by the Notifications page buttons.
  window.SygmaPush = {
    supported: canPush, needsInstall: isIos && !standalone,
    async enable() {
      if (!canPush) return 'unsupported';
      const p = await Notification.requestPermission();
      if (p !== 'granted') return p;
      await subscribe(); document.getElementById('pushAsk')?.remove();
      return 'on';
    },
    async disable() {
      if (!canPush) return;
      const sub = await (await navigator.serviceWorker.ready).pushManager.getSubscription();
      if (sub) { await fetch(base + '/push-unsubscribe', { method: 'POST', headers: csrf(), body: JSON.stringify({ endpoint: sub.endpoint }) }); await sub.unsubscribe(); }
      store.set('pushSaved', '');
    },
    async isOn() {
      if (!canPush || Notification.permission !== 'granted') return false;
      return !!(await (await navigator.serviceWorker.ready).pushManager.getSubscription());
    },
    async test() { const r = await fetch(base + '/push-test', { method: 'POST', headers: csrf() }); return r.ok ? r.json() : null; },
  };

  // Already allowed → keep this phone registered (quietly, once a day).
  if (canPush && Notification.permission === 'granted') subscribe().catch(() => {});

  // Not asked yet → a small "Turn on" strip (browsers only allow asking after a tap).
  if (('Notification' in window || isIos) && (!('Notification' in window) || Notification.permission === 'default') && store.get('pushAskHidden') !== '1') {
    const bar = document.createElement('div');
    bar.id = 'pushAsk'; bar.className = 'push-ask shadow';
    bar.innerHTML = '<i class="bi bi-bell-fill"></i><span>' + (isIos && !canPush ? 'To get alerts on this iPhone, tap Share → <b>Add to Home Screen</b>, then open the app.' : 'Get new leads, messages and tasks as phone alerts.') + '</span>'
      + (canPush ? '<button type="button" class="btn btn-sm btn-light fw-semibold" data-on>Turn on</button>' : '') + '<button type="button" class="btn-close btn-close-white" aria-label="Close" data-x></button>';
    bar.querySelector('[data-on]')?.addEventListener('click', () => window.SygmaPush.enable().then((s) => { if (s !== 'on') bar.remove(); }));
    bar.querySelector('[data-x]').addEventListener('click', () => { store.set('pushAskHidden', '1'); bar.remove(); });
    setTimeout(() => document.body.appendChild(bar), 1500);
  }

  // System notification while the app is open. Android does not allow `new Notification()`,
  // so it goes through the service worker; the same tag means push + pop-up never show twice.
  async function osNotify(n) {
    if (!('Notification' in window) || Notification.permission !== 'granted') return;
    const opts = { body: n.message || '', tag: 'n' + n.id, icon: body.dataset.pushIcon, badge: body.dataset.pushBadge, data: { url: n.url } };
    try {
      if ('serviceWorker' in navigator) { const reg = await navigator.serviceWorker.getRegistration(); if (reg) { await reg.showNotification(n.title, opts); return; } }
      const x = new Notification(n.title, opts); x.onclick = () => { window.focus(); location.href = n.url; };
    } catch (e) {}
  }

  // Live pop-ups (hot leads, WhatsApp, tasks): checks every 30 s while the app is open.
  let last = 0;
  const tick = async () => { try {
    if (document.hidden && last) return;
    const r = await fetch(base + '/poll?after=' + last, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } });
    if (!r.ok || !(r.headers.get('content-type') || '').includes('json')) return;
    const d = await r.json();
    if (last) d.new.forEach((n) => {
      const el = document.createElement('div'); el.className = 'toast show border-0 shadow';
      el.innerHTML = '<div class="toast-header"><i class="bi bi-bell-fill me-2" style="color:var(--brand)"></i><strong class="me-auto">' + esc(n.title) + '</strong><button type="button" class="btn-close"></button></div><div class="toast-body"><a href="' + esc(n.url) + '">' + (n.message ? esc(n.message) : 'Open') + '</a></div>';
      el.querySelector('.btn-close').onclick = () => el.remove(); document.getElementById('liveToasts')?.appendChild(el);
      if (document.hidden || !document.hasFocus()) osNotify(n);
    });
    last = d.latest;
  } catch (e) {} };
  tick(); setInterval(tick, 30000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) tick(); });
})();
