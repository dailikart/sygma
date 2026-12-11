/* Sygma Field: log in once, then Start my day / End my day. While the day is on, the phone records the
   route with the screen locked too (Android foreground service: a "Sygma Field – on route" notification
   shows). Points are kept on the phone until they reach the server, so no signal on the road loses nothing. */
(() => {
  const $ = (id) => document.getElementById(id);
  const native = !!(window.Capacitor && window.Capacitor.isNativePlatform && window.Capacitor.isNativePlatform());
  const BG = native ? window.Capacitor.registerPlugin('BackgroundGeolocation') : null;
  const S = {
    get(k, d) { try { const v = localStorage.getItem(k); return v === null ? d : JSON.parse(v); } catch (e) { return d; } },
    set(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} },
  };
  let watcher = null, lastFlush = 0, sending = false;

  // ── server ──────────────────────────────────────────────────────────────
  const base = () => S.get('base', '');
  async function api(path, body) {
    const r = await fetch(base() + '/api/field/' + path, {
      method: body === undefined ? 'GET' : 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', Authorization: 'Bearer ' + S.get('token', '') },
      body: body === undefined ? undefined : JSON.stringify(body),
    });
    let d = {}; try { d = await r.json(); } catch (e) { d = {}; }
    if (r.status === 401 && d.login) { await stopWatch(); S.set('token', ''); show('login'); throw new Error('Please log in again.'); }
    if (!r.ok) throw new Error(d.error || 'Could not reach the server (' + r.status + ').');
    return d;
  }
  function normalise(a) {
    a = String(a || '').trim();
    if (!a) return '';
    if (!/^https?:\/\//i.test(a)) a = 'https://' + a;
    try { const u = new URL(a); let p = u.pathname.replace(/\/(admin|login)(\/.*)?$/i, '').replace(/\/+$/, ''); return u.origin + p; } catch (e) { return ''; }
  }

  // ── screens ─────────────────────────────────────────────────────────────
  function show(page) {
    ['login', 'day'].forEach((p) => $(p).classList.toggle('hidden', p !== page));
    $('menuBtn').classList.toggle('hidden', page !== 'day');
    $('menu').classList.add('hidden');
    if (page === 'login') { $('lAddr').value = base().replace(/^https:\/\//, ''); $('lEmail').value = S.get('email', ''); }
  }
  function render(d) {
    $('hCompany').textContent = d.company || '';
    $('dHello').textContent = 'Hello ' + (d.name || S.get('name', '')) + ' 👋';
    const on = !!d.on;
    $('dState').className = 'state' + (on ? ' on' : '');
    $('dState').textContent = on ? 'On route since ' + d.started : d.ended ? 'Day ended at ' + d.ended : 'Not started today';
    $('dKm').textContent = Number(d.km || 0).toFixed(1) + ' km';
    $('dStart').classList.toggle('hidden', on);
    $('dStart').textContent = d.ended ? '▶ Start again' : '▶ Start my day';
    $('dEnd').classList.toggle('hidden', !on);
    $('dHint').textContent = on ? 'Your travel is being recorded, also with the screen off. Tap End my day when you finish.' : 'Tap Start my day at the office.';
    if (d.tasks) renderTasks(d);
    $('dLegsH').classList.toggle('hidden', !(d.legs && d.legs.length));
    if (d.legs) {
      $('dLegs').innerHTML = d.legs.map((l) => '<div class="leg"><b>' + esc(l.from) + ' → ' + esc(l.to) + '</b><span>' + l.km.toFixed(1) + ' km · ' + esc(l.time) + (l.stayed ? ' · stayed ' + dur(l.stayed) : '') + '</span></div>').join('');
    }
  }
  function renderTasks(d) {
    const mine = d.tasks.filter((t) => t.picked), rest = d.tasks.filter((t) => !t.picked);
    let n = 0;
    $('dRoute').innerHTML = mine.length ? mine.map((t) => {
      const done = !!t.visited; if (!done) n++;
      return '<div class="task' + (done ? ' done' : '') + '"><div class="n">' + (done ? '✓' : n) + '</div><div class="t"><b>' + esc(t.name) + '</b><span>' + esc(t.what) + (t.address ? ' · ' + esc(t.address) : '') + '</span>'
        + (done ? '<div class="ok">Visited ' + esc(t.visited) + (t.auto ? ' (by GPS)' : '') + '</div>'
          : '<div class="acts">' + (t.nav ? '<a class="nav" href="' + esc(t.nav) + '">➤ Go</a>' : '') + (t.phone ? '<a href="tel:' + esc(t.phone) + '">📞 Call</a>' : '') + '<button class="x" data-pick="' + esc(t.key) + '" data-on="0">Not today</button></div>')
        + '</div></div>';
    }).join('') : '<p class="empty">' + (rest.length ? 'Open <b>My tasks</b> below and tap <b>Go today</b> on the visits you will do today.' : 'No field visits assigned to you.') + '</p>';
    $('dNavAll').classList.toggle('hidden', !d.navAll || n < 2);
    if (d.navAll) $('dNavAll').href = d.navAll;
    $('dTasksBox').classList.toggle('hidden', !rest.length);
    $('dTasksSum').textContent = 'My tasks (' + rest.length + ')';
    if (!mine.length && rest.length) $('dTasksBox').open = true;
    $('dTasks').innerHTML = rest.map((t) => '<div class="task"><div class="t"><b>' + esc(t.name) + '</b><span>' + esc(t.what) + (t.address ? ' · ' + esc(t.address) : '') + '</span>'
      + '<div class="acts"><button class="go" data-pick="' + esc(t.key) + '" data-on="1">＋ Go today</button>' + (t.phone ? '<a href="tel:' + esc(t.phone) + '">📞 Call</a>' : '') + '</div></div></div>').join('');
  }
  document.addEventListener('click', async (e) => {
    const b = e.target.closest('[data-pick]'); if (!b) return;
    b.disabled = true;
    try { render(await api('pick', { key: b.dataset.pick, on: b.dataset.on === '1' })); } catch (err) { $('dMsg').textContent = err.message; b.disabled = false; }
  });
  const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const dur = (m) => (m >= 60 ? Math.floor(m / 60) + ' h ' + (m % 60 ? (m % 60) + ' min' : '') : m + ' min');

  // ── tracking ────────────────────────────────────────────────────────────
  function dist(a, b) { const R = 6371000, r = Math.PI / 180, dp = (b.lat - a.lat) * r, dl = (b.lng - a.lng) * r;
    const x = Math.sin(dp / 2) ** 2 + Math.cos(a.lat * r) * Math.cos(b.lat * r) * Math.sin(dl / 2) ** 2; return 2 * R * Math.asin(Math.min(1, Math.sqrt(x))); }
  function keep(loc) {
    if (!loc || loc.accuracy > 150) return;
    const p = { lat: +loc.latitude.toFixed(6), lng: +loc.longitude.toFixed(6), acc: Math.round(loc.accuracy), t: Math.round((loc.time || Date.now()) / 1000) };
    const last = S.get('last', null);
    // moved 25 m+ or 2 minutes passed (standing still: the server needs that to find stops)
    if (last && dist(last, p) < Math.max(25, loc.accuracy * 0.8) && p.t - last.t < 120) return;
    S.set('last', p);
    const buf = S.get('buf', []); buf.push(p); S.set('buf', buf.slice(-20000));
    if (buf.length >= 10 || Date.now() - lastFlush > 60000) flush();
  }
  async function flush() {
    const buf = S.get('buf', []);
    if (sending || !buf.length || !S.get('token', '')) return;
    sending = true; lastFlush = Date.now();
    try {
      const part = buf.slice(0, 300);
      const d = await api('points', { points: part });
      S.set('buf', S.get('buf', []).slice(part.length));
      if (d.on === false) await stopWatch(); // ended from the browser / office
      if (!document.hidden) { $('dKm').textContent = Number(d.km || 0).toFixed(1) + ' km'; }
    } catch (e) { /* no signal: try again later, points stay on the phone */ } finally { sending = false; }
  }
  async function startWatch() {
    if (!BG || watcher) return;
    watcher = await BG.addWatcher({
      backgroundTitle: 'Sygma Field – on route',
      backgroundMessage: 'Recording your travel. Open the app and tap End my day to stop.',
      requestPermissions: true, stale: false, distanceFilter: 0,
    }, (loc, err) => {
      if (err) { if (err.code === 'NOT_AUTHORIZED') { $('dMsg').textContent = 'Location is not allowed. Allow location for Sygma Field ("Allow all the time" if asked).'; } return; }
      keep(loc);
    });
    S.set('watching', true);
  }
  async function stopWatch() {
    if (BG && watcher) { try { await BG.removeWatcher({ id: watcher }); } catch (e) {} }
    watcher = null; S.set('watching', false); S.set('last', null);
  }
  function onePosition() {
    // the first fix for Start / End (also works in the browser for testing)
    return new Promise((ok, no) => {
      if (BG) {
        let id = null, done = false;
        const t = setTimeout(() => { if (!done) { done = true; BG.removeWatcher({ id }); no(new Error('Could not get your location. Turn on Location (GPS) and try again.')); } }, 30000);
        BG.addWatcher({ requestPermissions: true, stale: false }, (loc, err) => {
          if (done) return;
          if (err) { done = true; clearTimeout(t); BG.removeWatcher({ id }); no(new Error(err.code === 'NOT_AUTHORIZED' ? 'Location is not allowed. Allow location for Sygma Field.' : 'Turn on Location (GPS) and try again.')); return; }
          if (loc && loc.accuracy <= 200) { done = true; clearTimeout(t); BG.removeWatcher({ id }); ok(loc); }
        }).then((w) => { id = w; });
      } else if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition((p) => ok({ latitude: p.coords.latitude, longitude: p.coords.longitude, accuracy: p.coords.accuracy }), () => no(new Error('Turn on Location and try again.')), { enableHighAccuracy: true, timeout: 30000 });
      } else no(new Error('No GPS on this device.'));
    });
  }

  // ── actions ─────────────────────────────────────────────────────────────
  $('lGo').onclick = async () => {
    $('lMsg').textContent = '';
    const b = normalise($('lAddr').value);
    if (!b) { $('lMsg').textContent = 'Type your company web address, e.g. yourcompany.sygmasolarsuite.com'; return; }
    S.set('base', b); S.set('email', $('lEmail').value.trim());
    $('lGo').disabled = true; $('lGo').textContent = 'Logging in…';
    try {
      const d = await fetch(b + '/api/field/login', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ email: $('lEmail').value.trim(), password: $('lPass').value, device: navigator.userAgent.replace(/.*\(([^)]*)\).*/, '$1').slice(0, 40) }) });
      let j = {}; try { j = await d.json(); } catch (e) { throw new Error('This address is not a Sygma CRM. Check the company web address.'); }
      if (!d.ok) throw new Error(j.error || 'Could not log in.');
      S.set('token', j.token); S.set('name', j.name); $('lPass').value = '';
      show('day'); render(j);
      if (j.on) startWatch();
    } catch (e) { $('lMsg').textContent = e.message.includes('Failed to fetch') || e.message.includes('Unable') ? 'Cannot reach ' + b + '. Check the address and the internet.' : e.message; }
    $('lGo').disabled = false; $('lGo').textContent = 'Log in';
  };
  $('dStart').onclick = async () => {
    const btn = $('dStart'); btn.disabled = true; $('dMsg').textContent = 'Getting your location…';
    try {
      const loc = await onePosition();
      const d = await api('start', { lat: loc.latitude, lng: loc.longitude, acc: Math.round(loc.accuracy) });
      S.set('last', { lat: loc.latitude, lng: loc.longitude, t: Math.round(Date.now() / 1000) });
      await startWatch();
      $('dMsg').textContent = ''; render(d);
      if (!S.get('tipShown', false)) { $('tip').classList.remove('hidden'); S.set('tipShown', true); }
    } catch (e) { $('dMsg').textContent = e.message; }
    btn.disabled = false;
  };
  $('dEnd').onclick = async () => {
    if (!confirm('End your day? Tracking stops now.')) return;
    const btn = $('dEnd'); btn.disabled = true; $('dMsg').textContent = '';
    try {
      let loc = null; try { loc = await onePosition(); } catch (e) {}
      if (loc) keep({ ...loc, time: Date.now() });
      await flush();
      await stopWatch();
      const d = await api('end', loc ? { lat: loc.latitude, lng: loc.longitude, acc: Math.round(loc.accuracy) } : {});
      render(d);
    } catch (e) { $('dMsg').textContent = e.message; }
    btn.disabled = false;
  };
  $('menuBtn').onclick = () => $('menu').classList.toggle('hidden');
  $('menu').onclick = async (e) => {
    const a = e.target.dataset.act; $('menu').classList.add('hidden');
    if (a === 'crm') window.open(base() + '/admin', '_system');
    if (a === 'battery') $('tip').classList.remove('hidden');
    if (a === 'logout' && confirm('Log out of Sygma Field on this phone?')) {
      if (watcher) { alert('End your day first.'); return; }
      try { await api('logout', {}); } catch (err) {}
      S.set('token', ''); show('login');
    }
  };
  $('tipOpen').onclick = () => { if (BG) BG.openSettings(); };
  $('tipOk').onclick = () => $('tip').classList.add('hidden');

  // ── on open: carry on where we were (also after the phone restarts) ─────
  async function refresh() {
    if (!S.get('token', '')) { show('login'); return; }
    show('day');
    try {
      await flush();
      const d = await api('status');
      render(d);
      if (d.on && !watcher) await startWatch();
      if (!d.on && watcher) await stopWatch();
    } catch (e) {
      if (/log in/.test(e.message)) return;
      $('dMsg').textContent = 'Offline – your travel is still being recorded and will be sent later.';
      if (S.get('watching', false) && !watcher) await startWatch(); // phone restarted while on route
    }
  }
  document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
  refresh();
})();
