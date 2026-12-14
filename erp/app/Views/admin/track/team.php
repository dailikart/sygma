<?= $this->extend('admin/layout') ?>
<?= $this->section('title') ?>My Team – travel<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?= view('admin/track/_style') ?>
<?php
$ago = static function (?string $t): string { if (! $t) { return ''; } $m = (int) floor((time() - strtotime($t)) / 60); return $m < 1 ? 'just now' : ($m < 60 ? $m . ' min ago' : date('h:i A', strtotime($t))); };
$dur = static fn (int $m) => $m >= 60 ? intdiv($m, 60) . ' h' . ($m % 60 ? ' ' . $m % 60 . ' min' : '') : $m . ' min';
$tm  = static fn (int $t) => date('h:i A', $t);
$today = $date === date('Y-m-d');
$COL = ['#2563eb', '#dc2626', '#16a34a', '#9333ea', '#ea580c', '#0891b2', '#be185d', '#65a30d', '#4f46e5', '#b45309'];
$routes = [];
foreach ($rows as $i => $x) {
    if ($x['r'] && $x['r']['points']) {
        $last = end($x['r']['stops']);
        $routes[] = ['name' => $x['name'], 'color' => $COL[$i % count($COL)], 'pts' => $x['r']['points'], 'last' => [$last['lat'], $last['lng']], 'on' => $x['day']['status'] === 'on' && $today];
    }
}
$out = count(array_filter($rows, static fn ($x) => $x['day'])); $onNow = count(array_filter($rows, static fn ($x) => $x['day'] && $x['day']['status'] === 'on' && $today));
$kmAll = array_sum(array_map(static fn ($x) => (float) ($x['day']['km'] ?? 0), $rows));
?>
<form method="get" class="d-flex flex-wrap gap-2 align-items-end mb-3">
    <div><label class="form-label small mb-0">Date</label><input type="date" name="date" value="<?= esc($date) ?>" max="<?= date('Y-m-d') ?>" class="form-control form-control-sm" onchange="this.form.submit()"></div>
    <a class="btn btn-sm btn-outline-secondary" href="?date=<?= date('Y-m-d', strtotime($date . ' -1 day')) ?>"><i class="bi bi-chevron-left"></i></a>
    <?php if (! $today): ?><a class="btn btn-sm btn-outline-secondary" href="?date=<?= date('Y-m-d', strtotime($date . ' +1 day')) ?>"><i class="bi bi-chevron-right"></i></a><?php endif ?>
    <?php if ($today): ?><span class="small text-muted ms-1"><i class="bi bi-arrow-repeat"></i> updates every minute</span><?php endif ?>
    <a href="<?= site_url('admin/checkins?' . http_build_query(['from' => $date, 'to' => $date])) ?>" class="btn btn-sm btn-outline-secondary ms-auto"><i class="bi bi-list-check"></i> Visit log</a>
    <a href="<?= site_url('field-app') ?>" target="_blank" class="btn btn-sm btn-outline-success"><i class="bi bi-android2"></i> Field app for staff</a>
</form>
<div class="row g-2 mb-3">
    <div class="col-6 col-md-3"><div class="card"><div class="card-body py-2"><div class="small text-muted">On route now</div><div class="fs-4 fw-bold text-success"><?= $today ? $onNow : '–' ?></div></div></div></div>
    <div class="col-6 col-md-3"><div class="card"><div class="card-body py-2"><div class="small text-muted">Tracked <?= $today ? 'today' : 'that day' ?></div><div class="fs-4 fw-bold"><?= $out ?> / <?= count($rows) ?></div></div></div></div>
    <div class="col-6 col-md-3"><div class="card"><div class="card-body py-2"><div class="small text-muted">Total travel</div><div class="fs-4 fw-bold"><?= number_format($kmAll, 1) ?> km</div></div></div></div>
    <div class="col-6 col-md-3"><div class="card"><div class="card-body py-2"><div class="small text-muted">Stops (site / vendor visits)</div><div class="fs-4 fw-bold"><?= array_sum(array_map(static fn ($x) => $x['r'] ? max(0, count(array_filter($x['r']['stops'], static fn ($s) => in_array($s['kind'], ['stop', 'here', 'end'], true)))) : 0, $rows)) ?></div></div></div></div>
</div>
<?php if ($routes): ?>
<link rel="stylesheet" href="<?= base_url('assets/vendor/leaflet/leaflet.css') ?>">
<div id="teamMap" class="border mb-3" style="height:380px;border-radius:12px"></div>
<?php endif ?>

<?php foreach ($rows as $i => $x): $d = $x['day']; $r = $x['r']; $on = $d && $d['status'] === 'on' && $today; ?>
<div class="card mb-3">
    <div class="card-header d-flex flex-wrap align-items-center gap-2 bg-white">
        <span class="rounded-circle d-inline-block" style="width:14px;height:14px;background:<?= $r && $r['points'] ? $COL[$i % count($COL)] : '#9ca3af' ?>"></span>
        <b><?= esc($x['name']) ?></b>
        <?php if ($on): ?><span class="badge text-bg-success"><i class="bi bi-broadcast"></i> On route</span> <span class="small text-muted">last seen <?= $ago($d['last_at']) ?></span>
        <?php elseif ($d): ?><span class="badge text-bg-secondary">Day <?= $d['status'] === 'ended' ? 'ended ' . date('h:i A', strtotime((string) $d['ended_at'])) : 'not ended' ?></span>
        <?php else: ?><span class="badge text-bg-light border">Not started</span><?php endif ?>
        <?php if ($d): ?><span class="ms-auto fw-bold"><?= number_format((float) $d['km'], 1) ?> km</span>
        <span class="small text-muted" title="Petrol allowance: km × ₹<?= $x['rate'] ?> per km">≈ ₹<?= number_format(round((float) $d['km'] * $x['rate'])) ?></span>
        <a class="btn btn-sm btn-outline-primary" href="<?= site_url('admin/track/day?' . http_build_query(['user' => $x['id'], 'date' => $date])) ?>"><i class="bi bi-map"></i> Route</a><?php endif ?>
    </div>
    <?php $v = $x['v']; if ($v['chosen']): ?>
    <div class="px-3 py-2 small border-bottom">
        <b>Visits:</b> <?= $v['chosen'] ?> chosen · <span class="text-success fw-semibold"><?= $v['visited'] ?> visited</span><?= $v['left'] ? ' · <span class="text-danger fw-semibold">' . count($v['left']) . ' not yet</span>' : '' ?>
        <?php foreach ($v['done'] as $t): ?><span class="badge text-bg-success-subtle text-success-emphasis border border-success-subtle ms-1"><i class="bi bi-check2"></i> <?= esc($t['name']) ?> <?= esc($t['visited']) ?></span><?php endforeach ?>
        <?php foreach ($v['left'] as $t): ?><span class="badge text-bg-light border text-danger ms-1"><?= esc($t['name']) ?> · <?= esc($t['what']) ?></span><?php endforeach ?>
    </div>
    <?php elseif ($v['tasks']): ?><div class="px-3 py-2 small border-bottom text-muted"><?= $v['tasks'] ?> task(s) assigned, none chosen for this day.</div><?php endif ?>
    <?php if ($r && count($r['stops']) > 0): ?>
    <div class="table-responsive no-cards"><table class="table table-sm mb-0 align-middle small">
        <thead><tr><th>Travel</th><th class="text-end">km</th><th>Time</th><th>Stayed there</th></tr></thead>
        <tbody>
        <?php $st0 = $r['stops'][0]; ?>
        <tr class="table-light"><td colspan="4"><b><?= $st0['letter'] ?></b> <?= esc($st0['name']) ?> · started <?= $tm($st0['arrive']) ?></td></tr>
        <?php foreach ($r['legs'] as $l): $a = $r['stops'][$l['from']]; $b = $r['stops'][$l['to']]; ?>
        <tr>
            <td><b><?= $a['letter'] ?> → <?= $b['letter'] ?></b> <?= esc($a['name']) ?> <i class="bi bi-arrow-right"></i> <b><?= esc($b['name']) ?></b><?= $b['area'] !== '' && $b['area'] !== $b['name'] ? '<div class="text-muted">' . esc($b['area']) . '</div>' : '' ?></td>
            <td class="text-end fw-semibold text-nowrap"><?= number_format($l['km'], 1) ?><?= $l['estimated'] ? '*' : '' ?></td>
            <td class="text-nowrap"><?= $tm($l['start']) ?> – <?= $tm($l['end']) ?><div class="text-muted"><?= $dur($l['minutes']) ?> driving</div></td>
            <td class="text-nowrap"><?php if ($b['kind'] === 'stop'): ?><?= $dur($b['minutes']) ?> <span class="text-muted">(till <?= $tm($b['leave']) ?>)</span>
                <?php elseif ($b['kind'] === 'here'): ?><span class="text-success">here now, <?= $dur($b['minutes']) ?></span>
                <?php elseif ($b['kind'] === 'now'): ?><span class="text-success">on the way</span><?php else: ?>end of day<?php endif ?></td>
        </tr>
        <?php endforeach ?>
        </tbody>
        <tfoot><tr><th>Total</th><th class="text-end"><?= number_format((float) $r['km'], 1) ?> km</th><th colspan="2" class="fw-normal text-muted"><?= $dur($r['moving_min']) ?> driving · <?= max(0, count($r['stops']) - 1) ?> stop(s)</th></tr></tfoot>
    </table></div>
    <?php endif ?>
</div>
<?php endforeach ?>
<?php if (! $rows): ?><div class="text-muted">No field staff yet. People with "Map & routes: own" access (sales, survey, delivery, installation, service) show here.</div><?php endif ?>
<p class="small text-muted">* partly estimated: the phone sent no position for a while (no signal or switched off). A stop is staying <?= $stopMin ?> minutes or more in one place.</p>
<form method="post" action="<?= site_url('admin/track/settings') ?>" class="d-flex flex-wrap gap-2 align-items-center mt-2 small no-print">
    <?= csrf_field() ?>
    <span class="text-muted">A stop is staying in one place for</span>
    <input type="number" name="stop_min" min="3" max="60" value="<?= $stopMin ?>" class="form-control form-control-sm" style="width:80px"> <span class="text-muted">minutes or more.</span>
    <button class="btn btn-sm btn-outline-secondary">Save</button>
</form>
<?php if ($routes): ?>
<script src="<?= base_url('assets/vendor/leaflet/leaflet.js') ?>"></script>
<script>
(() => {
  const routes = <?= json_encode($routes) ?>;
  const map = L.map('teamMap');
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
  const all = [];
  routes.forEach((r) => {
    const line = L.polyline(r.pts, { color: r.color, weight: 4, opacity: .85 }).addTo(map).bindTooltip(r.name);
    all.push(...r.pts);
    L.marker(r.last, { icon: L.divIcon({ className: '', html: `<div class="trk-pinicon" style="background:${r.color};width:auto;padding:0 8px;border-radius:12px;white-space:nowrap">${r.on ? '● ' : ''}${r.name.replace(/[<>&]/g, '')}</div>`, iconSize: null, iconAnchor: [20, 13] }) }).addTo(map);
  });
  map.fitBounds(L.latLngBounds(all), { padding: [30, 30] });
})();
</script>
<?php endif ?>
<?php if ($today): ?><script>setTimeout(() => { if (!document.hidden) location.reload(); else document.addEventListener('visibilitychange', () => location.reload(), { once: true }); }, 60000);</script><?php endif ?>
<?= $this->endSection() ?>
