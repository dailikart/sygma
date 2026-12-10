/* Automatic travel tracking while "Start my day" is on (body data-track="on").
   Runs on every page of the app: records the GPS position when you move (or every 2 minutes while standing
   still, so stops are found), keeps it on the phone until it is sent, and sends it every 30 seconds.
   Nothing is recorded before Start my day or after End my day. */
(() => {
  const body = document.body, base = body.dataset.trackBase;
  if (!base || !('geolocation' in navigator)) return;
  const hdr = () => ({ 'X-CSRF-TOKEN': body.dataset.csrf || '', 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/json' });
  const store = { get(k, d) { try { return JSON.parse(localStorage.getItem(k)) ?? d; } catch (e) { return d; } }, set(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} } };
  const dist = (a, b) => { const R = 6371000, r = Math.PI / 180, dp = (b.lat - a.lat) * r, dl = (b.lng - a.lng) * r;
    const x = Math.sin(dp / 2) ** 2 + Math.cos(a.lat * r) * Math.cos(b.lat * r) * Math.sin(dl / 2) ** 2; return 2 * R * Math.asin(Math.min(1, Math.sqrt(x))); };
  const msg = (t) => { const el = document.getElementById('trkMsg'); if (el) el.textContent = t || ''; };
  const here = () => new Promise((ok, no) => navigator.geolocation.getCurrentPosition(ok, no, { enableHighAccuracy: true, timeout: 20000, maximumAge: 10000 }));
  const geoErr = (e) => e && e.code === 1 ? 'Location is blocked. Allow location for this app in the phone settings, then try again.' : 'Could not get your location. Turn on Location (GPS) and try again.';

  // Buttons on the Check-in page
  document.addEventListener('click', async (e) => {
    const s = e.target.closest('[data-track-start]'), x = e.target.closest('[data-track-end]');
    if (!s && !x) return;
    const btn = s || x; btn.disabled = true; msg(s ? 'Getting your location…' : '');
    if (x && !confirm('End your day? Tracking stops now.')) { btn.disabled = false; return; }
    try {
      await flush();
      let p = null; try { p = await here(); } catch (err) { if (s) throw err; }
      const c = p ? { lat: p.coords.latitude, lng: p.coords.longitude, acc: Math.round(p.coords.accuracy) } : {};
      const r = await fetch(base + (s ? '/start' : '/end'), { method: 'POST', headers: hdr(), body: JSON.stringify(c) });
      const d = await r.json().catch(() => ({}));
      if (!r.ok) throw new Error(d.error || 'Could not save. Check the internet and try again.');
      store.set('trkLast', s ? { lat: c.lat, lng: c.lng, t: Date.now() } : null);
      location.reload();
    } catch (err) { msg(err.message && !err.code ? err.message : geoErr(err)); btn.disabled = false; }
  });

  // Unsent points wait on the phone (no signal on the road) and go when there is internet.
  let sending = false;
  async function flush() {
    const buf = store.get('trkBuf', []);
    if (sending || !buf.length || !navigator.onLine) return;
    sending = true;
    try {
      const part = buf.slice(0, 300);
      const r = await fetch(base + '/points', { method: 'POST', headers: hdr(), body: JSON.stringify({ points: part }) });
      if (r.ok) {
        const d = await r.json();
        store.set('trkBuf', store.get('trkBuf', []).slice(part.length));
        const km = document.getElementById('trkKm'); if (km && d.km !== undefined) km.textContent = Number(d.km).toFixed(1) + ' km';
        if (d.on === false) stop();
      }
    } catch (e) {} finally { sending = false; }
  }

  if (body.dataset.track !== 'on') { store.set('trkBuf', []); return; }

  let watch = null, wake = null;
  function keep(pos) {
    const c = pos.coords; if (c.accuracy > 150) return;
    const p = { lat: +c.latitude.toFixed(6), lng: +c.longitude.toFixed(6), acc: Math.round(c.accuracy), t: Math.round(pos.timestamp / 1000) };
    const last = store.get('trkLast', null);
    // Moved 25 m+ (minus GPS error), or 2 minutes since the last point (still standing = a stop is forming).
    if (last && dist(last, p) < Math.max(25, c.accuracy * 0.8) && p.t - Math.round((last.t || 0) / 1000) < 120) return;
    store.set('trkLast', { lat: p.lat, lng: p.lng, t: p.t * 1000 });
    const buf = store.get('trkBuf', []); buf.push(p); store.set('trkBuf', buf.slice(-5000));
    if (buf.length >= 15) flush();
  }
  function startWatch() {
    if (watch !== null) return;
    watch = navigator.geolocation.watchPosition(keep, (e) => { if (e.code === 1) msg(geoErr(e)); }, { enableHighAccuracy: true, maximumAge: 15000, timeout: 60000 });
  }
  function stop() { if (watch !== null) navigator.geolocation.clearWatch(watch); watch = null; if (wake) wake.release().catch(() => {}); }
  // Heartbeat: standing still the phone may not report; ask for a fix every 2 minutes so stops are found.
  setInterval(() => { if (!document.hidden) navigator.geolocation.getCurrentPosition(keep, () => {}, { enableHighAccuracy: true, maximumAge: 30000, timeout: 30000 }); }, 120000);
  setInterval(flush, 30000);

  // Keep the screen on (optional switch on the Check-in page) so the browser keeps receiving GPS.
  const wantWake = () => store.get('trkWake', true);
  async function lock() { try { if ('wakeLock' in navigator && wantWake() && !document.hidden) wake = await navigator.wakeLock.request('screen'); } catch (e) {} }
  const sw = document.getElementById('trkWake');
  if (sw) { sw.checked = wantWake(); sw.addEventListener('change', () => { store.set('trkWake', sw.checked); if (sw.checked) lock(); else if (wake) wake.release().catch(() => {}); }); }

  document.addEventListener('visibilitychange', () => { if (!document.hidden) { startWatch(); lock(); flush(); } });
  addEventListener('online', flush);
  startWatch(); lock(); flush();
})();
