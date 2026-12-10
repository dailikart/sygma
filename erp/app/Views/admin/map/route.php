<?= $this->extend('admin/layout') ?>
<?= $this->section('title') ?>Day Route<?= $this->endSection() ?>
<?= $this->section('content') ?>
<link rel="stylesheet" href="<?= base_url('assets/vendor/leaflet/leaflet.css') ?>">
<style>
#rmap { height: 64vh; border-radius: 10px; border: 1px solid #dee2e6; }
.rt-num { width: 26px; height: 26px; border-radius: 50%; background: var(--brand, #f59e0b); color: #fff; font-weight: 700; display: flex; align-items: center; justify-content: center; border: 2px solid #fff; box-shadow: 0 0 0 1px rgba(0,0,0,.3); font-size: 13px; }
.rt-num.done { background: #16a34a; }
</style>
<?php $dist = static fn (?int $m) => $m === null ? '' : \App\Controllers\Admin\FieldMaps::dist($m); ?>
<?php $pickBtn = static fn (array $v, bool $on) => '<form method="post" action="' . site_url('admin/map/pick') . '" class="d-inline">' . csrf_field() . '<input type="hidden" name="key" value="' . esc($v['key']) . '"><input type="hidden" name="on" value="' . ($on ? 1 : 0) . '">'
    . ($on ? '<button class="btn btn-sm btn-success"><i class="bi bi-plus-lg"></i> Go today</button>' : '<button class="btn btn-sm btn-link text-muted px-1">Not today</button>') . '</form>'; ?>
<form method="get" class="d-flex flex-wrap gap-2 align-items-end mb-3" id="rtForm">
    <div><label class="form-label small mb-0">Date</label><input type="date" name="date" value="<?= esc($date) ?>" class="form-control form-control-sm" onchange="this.form.submit()"></div>
    <?php if ($staff): ?><div><label class="form-label small mb-0">Person</label><select name="user" class="form-select form-select-sm" onchange="this.form.submit()">
        <?php foreach ($staff as $s): ?><option value="<?= $s['id'] ?>" <?= (int) $uid === (int) $s['id'] ? 'selected' : '' ?>><?= esc($s['username']) ?></option><?php endforeach ?></select></div><?php endif ?>
    <input type="hidden" name="lat" id="rtLat"><input type="hidden" name="lng" id="rtLng">
    <?php if ($stops): ?><button type="button" class="btn btn-sm btn-outline-secondary" id="rtHere"><i class="bi bi-crosshair"></i> From where I am</button><?php endif ?>
    <?php foreach ($nav as $i => $u): ?><a target="_blank" href="<?= esc($u) ?>" class="btn btn-sm btn-primary <?= $i ? '' : 'ms-auto' ?>"><i class="bi bi-sign-turn-right"></i> Navigate<?= count($nav) > 1 ? ' part ' . ($i + 1) : ' (best route)' ?></a><?php endforeach ?>
</form>
<div class="row g-3">
<div class="col-lg-5">
    <h6 class="text-uppercase text-muted small fw-bold mb-2">Today's visits</h6>
    <?php if (! $stops && ! $done): ?>
    <div class="alert alert-light border small"><?= $rest ? ($mine ? 'Tap <b>Go today</b> on the tasks below that you will do today. Only those go into your route and navigation.' : 'No visits chosen for this day.') : 'No field visits assigned. Site surveys, deliveries and installations assigned in projects, AMC visits, complaints and lead follow-ups show here.' ?></div>
    <?php else: ?>
    <?php if ($stops): ?><div class="small text-muted mb-2"><?= count($stops) ?> to go · about <?= round($km, 1) ?> km, <?= $start ? ($startIsOffice ? 'from the office' : 'from where you are') : '' ?>, in this order.</div><?php endif ?>
    <div class="list-group mb-3">
    <?php foreach ($stops as $i => $s): ?>
        <div class="list-group-item">
            <div class="d-flex gap-2">
                <div class="rt-num"><?= $s['lat'] !== null ? $i + 1 : '?' ?></div>
                <div class="flex-grow-1">
                    <?php if ($s['url']): ?><a href="<?= esc($s['url']) ?>" class="fw-semibold"><?= esc($s['name']) ?></a><?php else: ?><b><?= esc($s['name']) ?></b><?php endif ?> <span class="small text-muted"><?= esc($s['what']) ?></span>
                    <div class="small text-muted"><?= esc($s['address'] ?: '') ?><?= $s['leg_m'] !== null ? ' · ' . ($s['leg_m'] < 50 ? 'same place as the previous stop' : $dist($s['leg_m']) . ' from the previous stop') : '' ?><?= $s['lat'] === null ? ' · <span class="text-danger">no location yet</span>' : '' ?></div>
                    <div class="d-flex flex-wrap gap-1 mt-1 align-items-center">
                        <?php if ($s['nav']): ?><a class="btn btn-sm btn-outline-primary" target="_blank" href="<?= esc($s['nav']) ?>"><i class="bi bi-sign-turn-right"></i> Go</a><?php endif ?>
                        <?php if ($s['phone']): ?><a class="btn btn-sm btn-outline-secondary" href="tel:<?= esc($s['phone']) ?>"><i class="bi bi-telephone"></i></a><?php endif ?>
                        <?php if ($mine): ?><?= view('admin/partials/checkin', ['kind' => $s['kind'], 'ref' => $s['ref']]) ?><?= $pickBtn($s, false) ?><?php endif ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach ?>
    <?php foreach ($done as $s): ?>
        <div class="list-group-item bg-light">
            <div class="d-flex gap-2 align-items-center">
                <div class="rt-num done"><i class="bi bi-check"></i></div>
                <div class="flex-grow-1"><b><?= esc($s['name']) ?></b> <span class="small text-muted"><?= esc($s['what']) ?></span>
                    <div class="small text-success">Visited <?= esc($s['visited']) ?><?= $s['auto'] ? ' (by GPS)' : '' ?></div></div>
                <?php if ($s['checkin']): ?><form method="post" action="<?= site_url('admin/checkins/' . $s['checkin'] . '/undo') ?>" onsubmit="return confirm('Undo this visit?')"><?= csrf_field() ?><button class="btn btn-sm btn-link text-danger" title="Undo"><i class="bi bi-arrow-counterclockwise"></i></button></form><?php endif ?>
            </div>
        </div>
    <?php endforeach ?>
    </div>
    <?php endif ?>
    <?php if ($rest): ?>
    <details class="card card-body p-2 mb-3" <?= ! $stops && ! $done ? 'open' : '' ?>>
        <summary class="fw-semibold px-1">My tasks (<?= count($rest) ?>)</summary>
        <div class="list-group list-group-flush mt-2">
        <?php foreach ($rest as $s): ?>
            <div class="list-group-item px-1 d-flex gap-2 align-items-center">
                <div class="flex-grow-1"><?php if ($s['url']): ?><a href="<?= esc($s['url']) ?>" class="fw-semibold"><?= esc($s['name']) ?></a><?php else: ?><b><?= esc($s['name']) ?></b><?php endif ?>
                    <div class="small text-muted"><?= esc($s['what']) ?><?= $s['address'] ? ' · ' . esc($s['address']) : '' ?></div></div>
                <?php if ($mine): ?><?= $pickBtn($s, true) ?><?php endif ?>
            </div>
        <?php endforeach ?>
        </div>
    </details>
    <?php endif ?>
    <?php if ($mine): ?><?= view('admin/partials/checkin_place') ?><?php endif ?>
</div>
<div class="col-lg-7"><div id="rmap"></div></div>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/vendor/leaflet/leaflet.js') ?>"></script>
<script>
document.getElementById('rtHere')?.addEventListener('click', () => {
    if (!navigator.geolocation) return alert('This browser cannot read the GPS location.');
    navigator.geolocation.getCurrentPosition((p) => { document.getElementById('rtLat').value = p.coords.latitude.toFixed(6); document.getElementById('rtLng').value = p.coords.longitude.toFixed(6); document.getElementById('rtForm').submit(); },
        (e) => alert('Could not get your location: ' + e.message), { enableHighAccuracy: true, timeout: 20000 });
});
(() => {
    const el = document.getElementById('rmap'); if (!el) return;
    const stops = <?= json_encode(array_values(array_map(static fn ($s) => ['lat' => $s['lat'], 'lng' => $s['lng'], 'name' => $s['name'], 'what' => $s['what'], 'done' => false], $stops))) ?>;
    const start = <?= json_encode($start) ?>;
    const map = L.map(el);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
    const pts = [];
    if (start) { L.marker(start, { title: 'Start' }).addTo(map).bindPopup('Start'); pts.push(start); }
    stops.forEach((s, i) => {
        if (s.lat === null) return;
        const icon = L.divIcon({ className: '', html: `<div class="rt-num ${s.done ? 'done' : ''}">${i + 1}</div>`, iconSize: [26, 26], iconAnchor: [13, 13] });
        L.marker([s.lat, s.lng], { icon }).addTo(map).bindPopup(`<b>${i + 1}. ${s.name.replace(/</g, '&lt;')}</b><br>${s.what.replace(/</g, '&lt;')}`);
        pts.push([s.lat, s.lng]);
    });
    if (pts.length > 1) { L.polyline(pts, { color: '#2563eb', weight: 3, dashArray: '6 6' }).addTo(map); map.fitBounds(L.latLngBounds(pts).pad(0.15)); }
    else if (pts.length) map.setView(pts[0], 14); else map.setView([11, 78], 7);
})();
</script>
<?= $this->endSection() ?>
