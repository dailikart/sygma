<?= $this->extend('admin/layout') ?>
<?= $this->section('title') ?>Travel allowance<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php
$inr   = static fn ($v) => '₹' . number_format((float) $v, 0);
$q     = static fn (array $x) => site_url('admin/travel') . '?' . http_build_query($x);
$kinds = \App\Libraries\FieldMap::KINDS;
$badge = static fn (?array $c) => ! $c ? '<span class="badge text-bg-warning">Not approved</span>'
    : ($c['status'] === 'paid' ? '<span class="badge text-bg-success">Paid</span>' : '<span class="badge text-bg-primary">Approved</span>');
$off   = $cfg['office'];
?>
<p class="text-muted small mb-3">Petrol / travel allowance worked out from GPS check-ins: each day <?= $off ? 'office → ' : '' ?>each check-in in time order<?= $off && $cfg['return'] ? ' → back to the office' : '' ?>,
    straight-line distance × <?= rtrim(rtrim(number_format($cfg['factor'], 2), '0'), '.') ?> for roads, × the rate per km. <?php if (! $off): ?><span class="text-danger">Set the office location in Settings → Map &amp; routes so the day starts and ends there.</span><?php endif ?></p>

<form method="get" class="d-flex flex-wrap gap-2 align-items-end mb-3">
    <div class="btn-group btn-group-sm">
        <?php foreach (['' => 'This week', 'lastweek' => 'Last week', 'month' => 'This month', 'lastmonth' => 'Last month'] as $k => $t): ?>
        <a class="btn btn-outline-secondary" href="<?= $q(['p' => $k, 'user' => $all ? $user : null]) ?>"><?= $t ?></a><?php endforeach ?>
    </div>
    <div><label class="form-label small mb-0">From</label><input type="date" name="from" value="<?= esc($from) ?>" class="form-control form-control-sm"></div>
    <div><label class="form-label small mb-0">To</label><input type="date" name="to" value="<?= esc($to) ?>" class="form-control form-control-sm"></div>
    <?php if ($all): ?><div><label class="form-label small mb-0">Person</label><select name="user" class="form-select form-select-sm"><option value="">Whole team</option>
        <?php foreach ($staff as $s): ?><option value="<?= $s['id'] ?>" <?= (int) $user === (int) $s['id'] ? 'selected' : '' ?>><?= esc($s['username']) ?></option><?php endforeach ?></select></div><?php endif ?>
    <button class="btn btn-sm btn-primary">Show</button>
    <a class="btn btn-sm btn-outline-success" href="<?= $q(['from' => $from, 'to' => $to, 'user' => $all ? $user : null, 'export' => 1]) ?>"><i class="bi bi-file-earmark-excel"></i> Excel</a>
</form>

<div class="card mb-3"><div class="card-header fw-semibold"><?= date('d M Y', strtotime($from)) ?> – <?= date('d M Y', strtotime($to)) ?></div>
<div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Person</th><th class="text-end">Days</th><th class="text-end">Visits</th><th class="text-end">km (GPS)</th><th class="text-end">Rate / km</th><th class="text-end">Amount</th><th>Status</th><th></th></tr></thead><tbody>
    <?php $tot = 0; foreach ($rows as $r): $c = $r['claim']; $amt = $c ? (float) $c['amount'] : (float) $r['amount']; $tot += $amt; ?>
    <tr>
        <td><a href="<?= $q(['from' => $from, 'to' => $to, 'user' => $r['user_id']]) ?>" class="fw-semibold"><?= esc($r['name']) ?></a></td>
        <td class="text-end"><?= (int) $r['days'] ?></td>
        <td class="text-end"><?= (int) $r['visits'] ?><?php if ($r['away']): ?><div><span class="badge text-bg-danger" title="Checked in far from the saved site location: check before approving"><?= (int) $r['away'] ?> away</span></div><?php endif ?></td>
        <td class="text-end"><?= number_format($r['km'], 1) ?><?php if ($c && (float) $c['km'] !== (float) $c['gps_km']): ?><div class="small text-muted">approved <?= number_format((float) $c['km'], 1) ?></div><?php endif ?></td>
        <td class="text-end">₹<?= rtrim(rtrim(number_format((float) ($c['rate'] ?? $r['rate']), 2), '0'), '.') ?></td>
        <td class="text-end fw-semibold"><?= $inr($amt) ?></td>
        <td><?= $badge($c) ?><?php if ($c && ($c['period_from'] !== $from || $c['period_to'] !== $to)): ?><div class="small text-muted">for <?= date('d M', strtotime($c['period_from'])) ?> – <?= date('d M', strtotime($c['period_to'])) ?></div><?php endif ?></td>
        <td class="text-nowrap text-end"><?php if ($all): ?>
            <?php if (! $c && $r['km'] > 0): ?>
            <form method="post" action="<?= site_url('admin/travel/approve') ?>" class="d-inline-flex gap-1"><?= csrf_field() ?>
                <input type="hidden" name="user" value="<?= $r['user_id'] ?>"><input type="hidden" name="from" value="<?= esc($from) ?>"><input type="hidden" name="to" value="<?= esc($to) ?>">
                <input type="number" step="0.1" min="0" name="km" value="<?= $r['km'] ?>" class="form-control form-control-sm" style="width:80px" title="km to pay (correct it if needed)">
                <button class="btn btn-sm btn-primary">Approve</button></form>
            <?php elseif ($c): ?>
            <form method="post" action="<?= site_url('admin/travel/' . $c['id'] . '/paid') ?>" class="d-inline"><?= csrf_field() ?>
                <?php if ($c['status'] !== 'paid'): ?><input type="hidden" name="how" value=""><button class="btn btn-sm btn-success" onclick="this.form.how.value=prompt('Paid how? (cash, bank, with salary…)','Cash')||'';">Mark paid</button>
                <?php else: ?><button class="btn btn-sm btn-outline-secondary">Not paid</button><?php endif ?></form>
            <?php if ($c['status'] !== 'paid'): ?><form method="post" action="<?= site_url('admin/travel/' . $c['id'] . '/delete') ?>" class="d-inline" onsubmit="return confirm('Undo this approval?')"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" title="Undo approval"><i class="bi bi-x-lg"></i></button></form><?php endif ?>
            <?php endif ?>
        <?php endif ?></td>
    </tr>
    <?php endforeach ?>
    <?php if ($rows): ?><tr class="table-light fw-semibold"><td colspan="5">Total</td><td class="text-end"><?= $inr($tot) ?></td><td colspan="2"></td></tr><?php endif ?>
    <?php if (! $rows): ?><tr><td colspan="8" class="text-muted text-center py-4">No check-ins in this period. Field staff tap <b>Check in</b> at each site (Day Route, lead, AMC visit or complaint page); their km are worked out from those.</td></tr><?php endif ?>
</tbody></table></div></div>

<?php if ($detail !== null): ?>
<div class="card mb-3"><div class="card-header fw-semibold">Day by day<?php foreach ($rows as $r) { if ((int) $r['user_id'] === (int) $user) { echo ' – ' . esc($r['name']); } } ?></div>
<div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Date</th><th class="text-end">Visits</th><th>First – last check-in</th><th>Route</th><th class="text-end">km</th><th></th></tr></thead><tbody>
    <?php foreach ($detail as $d => $x):
        $pts  = array_map(static fn ($s) => $s['lat'] . ',' . $s['lng'], $x['stops']);
        $orig = $off ? $off[0] . ',' . $off[1] : array_shift($pts);
        $dest = $off && $cfg['return'] ? $off[0] . ',' . $off[1] : array_pop($pts);
        $nav  = 'https://www.google.com/maps/dir/?api=1&travelmode=driving&origin=' . $orig . '&destination=' . ($dest ?? $orig) . ($pts ? '&waypoints=' . implode('|', array_slice($pts, 0, 9)) : ''); ?>
    <tr>
        <td class="text-nowrap"><?= date('D, d M', strtotime($d)) ?></td>
        <td class="text-end"><?= $x['visits'] ?></td>
        <td class="text-nowrap"><?= $x['first'] !== '' ? date('h:i A', strtotime($x['first'])) . ' – ' . date('h:i A', strtotime($x['last'])) : '' ?></td>
        <?php if (! empty($x['tracked'])): ?>
        <td class="small"><a href="<?= site_url('admin/track/day?' . http_build_query(['user' => $user, 'date' => $d])) ?>"><i class="bi bi-geo-alt"></i> GPS-tracked route (km actually driven)</a></td>
        <td class="text-end fw-semibold"><?= number_format($x['km'], 1) ?></td>
        <td></td>
        <?php else: ?>
        <td class="small"><?= $off ? 'Office' : '' ?><?php foreach ($x['stops'] as $i => $s): ?><?= $off || $i ? ' → ' : '' ?><span title="<?= esc($kinds[$s['kind']] ?? $s['kind']) ?> at <?= date('h:i A', strtotime($s['time'])) ?>"><?= esc($s['name'] ?: ($kinds[$s['kind']] ?? $s['kind'])) ?></span><?= $s['away'] !== null ? ' <span class="badge text-bg-danger">away ' . \App\Controllers\Admin\FieldMaps::dist($s['away']) . '</span>' : '' ?><?= $off || $i ? ' <span class="text-muted">(' . $s['leg_km'] . ' km)</span>' : '' ?><?php endforeach ?><?= $off && $cfg['return'] ? ' → Office <span class="text-muted">(' . $x['back_km'] . ' km)</span>' : '' ?></td>
        <td class="text-end fw-semibold"><?= number_format($x['km'], 1) ?></td>
        <td class="text-nowrap"><a href="<?= esc($nav) ?>" target="_blank" class="small"><i class="bi bi-map"></i> Map</a></td>
        <?php endif ?>
    </tr>
    <?php endforeach ?>
    <?php if (! $detail): ?><tr><td colspan="6" class="text-muted text-center py-3">No check-ins in this period.</td></tr><?php endif ?>
</tbody></table></div></div>
<?php endif ?>

<div class="row g-3">
<div class="col-lg-<?= $all ? 7 : 12 ?>"><div class="card"><div class="card-header fw-semibold">Approved claims (last 6 months)</div>
<div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Period</th><?php if ($all): ?><th>Person</th><?php endif ?><th class="text-end">km</th><th class="text-end">Amount</th><th>Status</th><th>Approved by</th></tr></thead><tbody>
    <?php foreach ($claims as $c): ?>
    <tr><td class="text-nowrap"><?= date('d M', strtotime($c['period_from'])) ?> – <?= date('d M Y', strtotime($c['period_to'])) ?></td>
        <?php if ($all): ?><td><?= esc((string) $c['username']) ?></td><?php endif ?>
        <td class="text-end"><?= number_format((float) $c['km'], 1) ?> <span class="text-muted small">× ₹<?= rtrim(rtrim((string) $c['rate'], '0'), '.') ?></span></td>
        <td class="text-end"><?= $inr($c['amount']) ?></td>
        <td><?= $badge($c) ?><?php if ($c['status'] === 'paid'): ?> <span class="small text-muted"><?= date('d M', strtotime($c['paid_at'])) ?><?= $c['paid_how'] ? ' · ' . esc($c['paid_how']) : '' ?></span><?php endif ?></td>
        <td class="small text-muted"><?= esc((string) $c['approved_name']) ?></td></tr>
    <?php endforeach ?>
    <?php if (! $claims): ?><tr><td colspan="6" class="text-muted text-center py-3">Nothing approved yet.</td></tr><?php endif ?>
</tbody></table></div></div></div>

<?php if ($all): ?>
<div class="col-lg-5"><form method="post" action="<?= site_url('admin/travel/rates') ?>" class="card"><?= csrf_field() ?>
    <div class="card-header fw-semibold">Rates</div><div class="card-body">
    <div class="row g-2 mb-2">
        <div class="col-6"><label class="form-label small mb-0">Rate per km (₹), everyone</label><input type="number" step="0.01" min="0" name="rate" value="<?= esc((string) $cfg['rate']) ?>" class="form-control form-control-sm"></div>
        <div class="col-6"><label class="form-label small mb-0">Road factor</label><input type="number" step="0.05" min="1" max="3" name="factor" value="<?= esc((string) $cfg['factor']) ?>" class="form-control form-control-sm"><div class="form-text">1.3 = roads are 30% longer than a straight line.</div></div>
    </div>
    <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="return" value="1" id="tret" <?= $cfg['return'] ? 'checked' : '' ?>><label class="form-check-label small" for="tret">Count the way back to the office at the end of the day</label></div>
    <label class="form-label small mb-0">Own rate for some people (e.g. car ₹8, bike ₹3.5; empty = the rate above)</label>
    <div class="row g-1 mb-2"><?php foreach ($staff as $s): ?>
        <div class="col-6 d-flex align-items-center gap-1"><span class="small text-truncate" style="width:90px"><?= esc($s['username']) ?></span><input type="number" step="0.01" min="0" name="rates[<?= $s['id'] ?>]" value="<?= isset($cfg['rates'][$s['id']]) ? esc((string) $cfg['rates'][$s['id']]) : '' ?>" class="form-control form-control-sm" placeholder="<?= esc((string) $cfg['rate']) ?>"></div>
    <?php endforeach ?></div>
    <button class="btn btn-sm btn-primary">Save rates</button>
</div></form></div>
<?php endif ?>
</div>
<?= $this->endSection() ?>
