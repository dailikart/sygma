<?= $this->extend('admin/layout') ?>
<?= $this->section('title') ?>Travel route<?= $name !== '' ? ': ' . esc($name) : '' ?><?= $this->endSection() ?>
<?= $this->section('content') ?>
<?= view('admin/track/_style') ?>
<?php $dur = static fn (int $m) => $m >= 60 ? intdiv($m, 60) . ' h ' . ($m % 60 ? $m % 60 . ' min' : '') : $m . ' min'; ?>
<form method="get" class="d-flex flex-wrap gap-2 align-items-end mb-3 no-print">
    <div><label class="form-label small mb-0">Date</label><input type="date" name="date" value="<?= esc($date) ?>" max="<?= date('Y-m-d') ?>" class="form-control form-control-sm" onchange="this.form.submit()"></div>
    <?php if ($staff): ?><div><label class="form-label small mb-0">Person</label><select name="user" class="form-select form-select-sm" onchange="this.form.submit()">
        <?php foreach ($staff as $s): ?><option value="<?= $s['id'] ?>" <?= (int) $uid === (int) $s['id'] ? 'selected' : '' ?>><?= esc($s['username']) ?></option><?php endforeach ?></select></div><?php endif ?>
    <a class="btn btn-sm btn-outline-secondary" href="?<?= http_build_query(['user' => $uid, 'date' => date('Y-m-d', strtotime($date . ' -1 day'))]) ?>"><i class="bi bi-chevron-left"></i></a>
    <?php if ($date < date('Y-m-d')): ?><a class="btn btn-sm btn-outline-secondary" href="?<?= http_build_query(['user' => $uid, 'date' => date('Y-m-d', strtotime($date . ' +1 day'))]) ?>"><i class="bi bi-chevron-right"></i></a><?php endif ?>
    <button type="button" class="btn btn-sm btn-light ms-auto" onclick="print()"><i class="bi bi-printer"></i> Print</button>
</form>
<?php if (! $day || ! $r['stops']): ?>
    <div class="alert alert-info">No tracked travel on <?= date('d-m-Y', strtotime($date)) ?>. Travel is recorded when the person taps <b>Start my day</b> on the Check-in tab.</div>
<?php else: ?>
<div class="row g-2 mb-3">
    <div class="col-6 col-md-3"><div class="card"><div class="card-body py-2"><div class="small text-muted">Total travel</div><div class="fs-4 fw-bold"><?= number_format((float) $r['km'], 1) ?> km</div></div></div></div>
    <div class="col-6 col-md-3"><div class="card"><div class="card-body py-2"><div class="small text-muted">Stops</div><div class="fs-4 fw-bold"><?= max(0, count($r['stops']) - 1) ?></div></div></div></div>
    <div class="col-6 col-md-3"><div class="card"><div class="card-body py-2"><div class="small text-muted">Driving time</div><div class="fs-4 fw-bold"><?= $dur($r['moving_min']) ?></div></div></div></div>
    <div class="col-6 col-md-3"><div class="card"><div class="card-body py-2"><div class="small text-muted">Day</div><div class="fw-bold"><?= date('h:i A', min($r['stops'][0]['arrive'], strtotime((string) $day['started_at']))) ?> – <?= $day['status'] === 'on' && $date === date('Y-m-d') ? '<span class="text-success">on now</span>' : date('h:i A', strtotime((string) ($day['ended_at'] ?: $day['last_at']))) ?></div></div></div></div>
</div>
<div class="row g-3">
    <div class="col-lg-6"><?= view('admin/track/_map', ['r' => $r]) ?></div>
    <div class="col-lg-6">
        <div class="card mb-3"><div class="card-header fw-semibold">Travel breakup</div>
        <div class="table-responsive"><table class="table table-sm mb-0 align-middle">
            <thead><tr><th>Leg</th><th>From</th><th>To</th><th>Time</th><th class="text-end">km</th></tr></thead>
            <tbody>
            <?php foreach ($r['legs'] as $l): $a = $r['stops'][$l['from']]; $b = $r['stops'][$l['to']]; ?>
                <tr><td class="fw-semibold text-nowrap"><?= $a['letter'] ?> → <?= $b['letter'] ?></td><td><?= esc($a['name']) ?></td><td><?= esc($b['name']) ?></td>
                    <td class="small"><?= date('h:i A', $l['start']) ?> – <?= date('h:i A', $l['end']) ?></td>
                    <td class="text-end fw-semibold"><?= number_format($l['km'], 1) ?><?= $l['estimated'] ? ' <span title="partly estimated">*</span>' : '' ?></td></tr>
            <?php endforeach ?>
            </tbody>
            <tfoot><tr><th colspan="4">Total</th><th class="text-end"><?= number_format((float) $r['km'], 1) ?> km</th></tr></tfoot>
        </table></div></div>
        <?php if ($r['estimated_km'] > 0): ?><p class="small text-muted">* The phone sent no position for a while on these legs (screen locked or no signal); <?= $r['estimated_km'] ?> km is the straight line × road factor.</p><?php endif ?>
        <div class="card"><div class="card-header fw-semibold">Route</div><div class="card-body"><?= view('admin/track/_timeline', ['r' => $r]) ?></div></div>
    </div>
</div>
<?php endif ?>
<?= $this->endSection() ?>
