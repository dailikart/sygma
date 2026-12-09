<?= $this->extend('admin/layout') ?>
<?= $this->section('title') ?>Check-ins<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php $kinds = \App\Libraries\FieldMap::KINDS; ?>
<?= view('admin/partials/checkin_place') ?>
<form method="get" class="d-flex flex-wrap gap-2 align-items-end mb-3">
    <div><label class="form-label small mb-0">From</label><input type="date" name="from" value="<?= esc($from) ?>" class="form-control form-control-sm"></div>
    <div><label class="form-label small mb-0">To</label><input type="date" name="to" value="<?= esc($to) ?>" class="form-control form-control-sm"></div>
    <?php if ($staff): ?><div><label class="form-label small mb-0">Person</label><select name="user" class="form-select form-select-sm"><option value="">Whole team</option>
        <?php foreach ($staff as $s): ?><option value="<?= $s['id'] ?>" <?= (int) $user === (int) $s['id'] ? 'selected' : '' ?>><?= esc($s['username']) ?></option><?php endforeach ?></select></div><?php endif ?>
    <button class="btn btn-sm btn-primary">Show</button>
</form>
<div class="card"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Time</th><th>Who</th><th>Visit</th><th>Customer / lead</th><th>Distance from the site</th><th>GPS accuracy</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r):
        $url = match ($r['kind']) { 'lead' => 'admin/leads/' . $r['ref_id'], 'ticket' => 'admin/service/' . $r['ref_id'], 'project' => 'admin/projects/' . $r['ref_id'], 'stage' => $r['project_id'] ? 'admin/projects/' . $r['project_id'] : '', 'place' => '', default => $r['customer_id'] ? 'admin/customers/' . $r['customer_id'] : '' }; ?>
    <tr>
        <td class="text-nowrap"><?= date('d M h:i A', strtotime($r['created_at'])) ?></td>
        <td><?= esc((string) $r['username']) ?></td>
        <td><?= esc($kinds[$r['kind']] ?? $r['kind']) ?><?php if ($r['note']): ?><div class="small text-muted"><?= esc($r['note']) ?></div><?php endif ?></td>
        <?php $nm = (string) ($r['lead_name'] ?: ($r['customer_name'] ?: ($r['place_name'] ?? ''))); ?>
        <td><?php if ($url): ?><a href="<?= site_url($url) ?>"><?= esc($nm) ?></a><?php else: ?><?= esc($nm) ?><?php endif ?></td>
        <td><?php if ($r['distance_m'] === null): ?><?php if ($r['kind'] === 'place' && ! $r['ref_id']): ?><span class="small text-muted">—</span><?php else: ?><span class="badge text-bg-secondary">location saved now</span><?php endif ?>
            <?php elseif ((int) $r['distance_m'] <= $radius): ?><span class="badge text-bg-success">at the site · <?= \App\Controllers\Admin\FieldMaps::dist((int) $r['distance_m']) ?></span>
            <?php else: ?><span class="badge text-bg-danger">away · <?= \App\Controllers\Admin\FieldMaps::dist((int) $r['distance_m']) ?></span><?php endif ?></td>
        <td class="small text-muted"><?= $r['accuracy_m'] !== null ? '±' . (int) $r['accuracy_m'] . ' m' : '' ?></td>
        <td class="text-nowrap"><a target="_blank" href="https://www.google.com/maps/search/?api=1&query=<?= $r['latitude'] ?>,<?= $r['longitude'] ?>" class="small"><i class="bi bi-map"></i> Map</a>
            <?php if (! \App\Libraries\FieldMap::undoBlock($r, (int) auth()->id(), $manager)): ?><form method="post" action="<?= site_url('admin/checkins/' . $r['id'] . '/undo') ?>" class="d-inline ms-2" onsubmit="return confirm('Remove this check-in?')"><?= csrf_field() ?><button class="btn btn-link btn-sm p-0 text-danger small"><i class="bi bi-arrow-counterclockwise"></i> Undo</button></form><?php endif ?></td>
    </tr>
    <?php endforeach ?>
    <?php if (! $rows): ?><tr><td colspan="7" class="text-muted text-center py-4">No check-ins in this period. Field staff tap <b>Check in</b> on the lead, AMC visit or complaint page (or in Day Route) when they reach the site.</td></tr><?php endif ?>
</tbody></table></div></div>
<?= $this->endSection() ?>
