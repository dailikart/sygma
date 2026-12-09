<?= $this->extend('admin/layout') ?>
<?= $this->section('title') ?>Map<?= $this->endSection() ?>
<?= $this->section('content') ?>
<link rel="stylesheet" href="<?= base_url('assets/vendor/leaflet/leaflet.css') ?>">
<style>
#fmap { height: 72vh; border-radius: 10px; border: 1px solid #dee2e6; }
.fm-dot { width: 16px; height: 16px; border-radius: 50%; border: 2px solid #fff; box-shadow: 0 0 0 1px rgba(0,0,0,.35); }
.fm-key span { display: inline-block; width: 11px; height: 11px; border-radius: 50%; margin-right: 4px; vertical-align: -1px; }
.fm-miss { max-height: 60vh; overflow-y: auto; }
.fm-picking #fmap { cursor: crosshair; }
</style>
<div class="d-flex flex-wrap align-items-center gap-2 mb-2">
    <div class="btn-group btn-group-sm fm-key" role="group">
        <?php foreach (['leads' => ['Leads', '#f59e0b'], 'projects' => ['Projects', '#16a34a'], 'amc' => ['AMC / complaints', '#dc2626'], 'places' => ['Places', '#0891b2'], 'checkins' => ["Today's check-ins", '#7c3aed']] as $k => [$t, $c]): ?>
            <?php if (($k === 'leads' && ! can('leads.view')) || ($k === 'projects' && ! can('projects.view')) || ($k === 'amc' && ! can('amc.view') && ! can('amc.manage'))) continue; ?>
            <input type="checkbox" class="btn-check fm-layer" id="ly_<?= $k ?>" value="<?= $k ?>" <?= $k !== 'checkins' ? 'checked' : '' ?>>
            <label class="btn btn-outline-secondary" for="ly_<?= $k ?>"><span style="background:<?= $c ?>"></span><?= $t ?> <b class="fm-n" data-k="<?= $k ?>"></b></label>
        <?php endforeach ?>
    </div>
    <?php if ($staff): ?>
    <form method="get" class="ms-auto"><select name="user" class="form-select form-select-sm" onchange="this.form.submit()">
        <option value="">Whole team</option>
        <?php foreach ($staff as $s): ?><option value="<?= $s['id'] ?>" <?= (int) $user === (int) $s['id'] ? 'selected' : '' ?>><?= esc($s['username']) ?></option><?php endforeach ?>
    </select></form>
    <?php else: ?><span class="ms-auto small text-muted">Showing your own leads and jobs.</span><?php endif ?>
    <a class="btn btn-sm btn-outline-primary" href="<?= site_url('admin/map/route') ?>"><i class="bi bi-signpost-split"></i> Day route</a>
</div>
<div class="row g-3">
    <div class="col-lg-9"><div id="fmap"></div></div>
    <div class="col-lg-3">
        <div class="card">
            <div class="card-header bg-white"><b>Without a location</b> <span class="badge text-bg-secondary"><?= (int) $missing ?></span></div>
            <div class="card-body small">
                <?php if ($missing && $canLocate): ?>
                <p class="mb-2 text-muted">Pick one and click its place on the map, or find all from their addresses<?= $mapsKey ? ' (Google)' : ' (OpenStreetMap)' ?>. A site is also saved at the first GPS check-in there.</p>
                <button class="btn btn-sm btn-outline-success w-100 mb-2" id="fmGeo"><i class="bi bi-search"></i> Find from addresses</button>
                <div class="small mb-2" id="fmGeoMsg"></div>
                <div class="list-group list-group-flush fm-miss" id="fmMiss"></div>
                <?php elseif ($missing): ?>
                <p class="mb-0 text-muted">They get a location at the first GPS check-in at the site.</p>
                <?php else: ?>
                <p class="mb-0 text-muted">Every lead, customer and place has a location.</p>
                <?php endif ?>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/vendor/leaflet/leaflet.js') ?>"></script>
<script>
(() => {
    const COLORS = { leads: '#f59e0b', projects: '#16a34a', amc: '#dc2626', service: '#dc2626', checkins: '#7c3aed', places: '#0891b2' };
    const office = <?= json_encode($office) ?>;
    const map = L.map('fmap').setView(office || [11.0, 78.0], office ? 11 : 7);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
    if (office) L.marker(office, { title: 'Office' }).addTo(map).bindPopup('<b>Office</b>');
    const group = L.featureGroup().addTo(map);
    const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
    const user = <?= json_encode($user) ?>;
    let first = true;
    async function load() {
        const layers = [...document.querySelectorAll('.fm-layer:checked')].map((c) => c.value);
        if (layers.includes('amc')) layers.push('service');
        const u = new URL('<?= site_url('admin/map/data') ?>', location.href);
        u.searchParams.set('layers', layers.join(','));
        if (user) u.searchParams.set('user', user);
        const d = await (await fetch(u)).json();
        group.clearLayers();
        const n = {};
        d.points.forEach((p) => {
            const k = p.layer === 'service' ? 'amc' : p.layer;
            n[k] = (n[k] || 0) + 1;
            const icon = L.divIcon({ className: '', html: `<div class="fm-dot" style="background:${COLORS[p.layer]};${p.done ? 'opacity:.55' : ''}"></div>`, iconSize: [16, 16], iconAnchor: [8, 8] });
            L.marker([p.lat, p.lng], { icon, title: p.title, zIndexOffset: { amc: 900, service: 900, checkins: 1000, leads: 500 }[p.layer] || 0 }).addTo(group).bindPopup(`<b>${esc(p.title)}</b><br><span class="text-muted">${esc(p.sub)}</span><br>
                <a href="${p.url}">Open</a>${p.phone ? ` · <a href="tel:${esc(p.phone)}">Call</a>` : ''} · <a target="_blank" href="https://www.google.com/maps/dir/?api=1&destination=${p.lat},${p.lng}">Navigate</a>`);
        });
        document.querySelectorAll('.fm-n').forEach((b) => { b.textContent = n[b.dataset.k] ? n[b.dataset.k] : ''; });
        if (first && d.points.length) map.fitBounds(group.getBounds().pad(0.15), { maxZoom: 14 });
        first = false;
    }
    document.querySelectorAll('.fm-layer').forEach((c) => c.addEventListener('change', load));
    load();

    // ---- set locations
    const list = document.getElementById('fmMiss');
    if (!list) return;
    const CSRF = { name: '<?= csrf_token() ?>', hash: '<?= csrf_hash() ?>' };
    let items = [], picking = null;
    async function save(it, lat, lng) {
        const f = new FormData(); f.append(CSRF.name, CSRF.hash); f.append('kind', it.kind); f.append('id', it.id); f.append('lat', lat); f.append('lng', lng);
        const r = await fetch('<?= site_url('admin/map/locate') ?>', { method: 'POST', body: f, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        return r.ok;
    }
    function draw() {
        list.innerHTML = items.map((it, i) => `<button type="button" class="list-group-item list-group-item-action px-1 ${picking === i ? 'active' : ''}" data-i="${i}">
            <i class="bi ${{ lead: 'bi-person', place: 'bi-shop' }[it.kind] || 'bi-house'}"></i> ${esc(it.name)}<br><small class="${picking === i ? '' : 'text-muted'}">${esc(it.address || 'no address')}</small></button>`).join('');
        list.querySelectorAll('button').forEach((b) => b.addEventListener('click', () => {
            picking = +b.dataset.i; document.body.classList.add('fm-picking'); draw();
            document.getElementById('fmGeoMsg').textContent = 'Now click the place of "' + items[picking].name + '" on the map.';
        }));
    }
    map.on('click', async (e) => {
        if (picking === null) return;
        const it = items[picking];
        if (await save(it, e.latlng.lat.toFixed(6), e.latlng.lng.toFixed(6))) {
            items.splice(picking, 1); picking = null; document.body.classList.remove('fm-picking');
            document.getElementById('fmGeoMsg').textContent = 'Saved: ' + it.name; draw(); load();
        }
    });
    fetch('<?= site_url('admin/map/missing') ?>').then((r) => r.json()).then((d) => { items = d.items; draw(); });

    const KEY = <?= json_encode($mapsKey) ?>;
    async function geocode(addr) {
        if (KEY) {
            if (!window.google?.maps?.Geocoder) {
                await new Promise((ok) => { window.__fmG = ok; const s = document.createElement('script'); s.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(KEY)}&callback=__fmG&loading=async`; document.head.appendChild(s); });
            }
            const g = new google.maps.Geocoder();
            try { const r = await g.geocode({ address: addr, region: 'in' }); const l = r.results[0]?.geometry.location; return l ? [l.lat(), l.lng()] : null; } catch (e) { return null; }
        }
        await new Promise((r) => setTimeout(r, 1100)); // OpenStreetMap: one request a second
        const r = await fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&countrycodes=in&q=' + encodeURIComponent(addr));
        const j = await r.json(); return j[0] ? [+j[0].lat, +j[0].lon] : null;
    }
    document.getElementById('fmGeo').addEventListener('click', async (ev) => {
        ev.target.disabled = true;
        const msg = document.getElementById('fmGeoMsg');
        let found = 0, tried = 0;
        for (const it of [...items]) {
            if (!it.address || it.address.length < 4) continue;
            tried++; msg.textContent = `Looking up ${tried}: ${it.name}…`;
            const ll = await geocode(it.address);
            if (ll && await save(it, ll[0].toFixed(6), ll[1].toFixed(6))) { found++; items.splice(items.indexOf(it), 1); draw(); }
        }
        msg.textContent = `Found ${found} of ${tried} from their addresses.` + (items.length ? ' Place the rest by hand.' : '');
        ev.target.disabled = false; load();
    });
})();
</script>
<?= $this->endSection() ?>
