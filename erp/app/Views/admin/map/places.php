<?= $this->extend('admin/layout') ?>
<?= $this->section('title') ?>Places<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php use App\Libraries\FieldMap; $T = FieldMap::PLACE_TYPES; $edit = can('map.all'); ?>
<p class="text-muted small">Places your team goes to that are not a customer: your store, suppliers, the EB office, banks. Staff pick them in <b>Check in at another place</b> (Day Route). The first check-in at a place saves its location, so you need not type it.</p>
<div class="row g-3">
<div class="col-lg-<?= $edit ? 7 : 12 ?>"><div class="card"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Place</th><th>Type</th><th>Location</th><?php if ($edit): ?><th></th><?php endif ?></tr></thead><tbody>
    <?php foreach ($rows as $r): ?>
    <tr class="<?= $r['active'] ? '' : 'text-muted' ?>">
        <td class="fw-semibold"><?= esc($r['name']) ?><?= $r['active'] ? '' : ' <span class="badge text-bg-secondary">hidden</span>' ?><div class="small text-muted fw-normal"><?= esc((string) $r['address']) ?></div></td>
        <td><?= esc($T[$r['type']] ?? $r['type']) ?></td>
        <td><?= $r['latitude'] !== null ? '<a target="_blank" class="small" href="https://www.google.com/maps/search/?api=1&query=' . $r['latitude'] . ',' . $r['longitude'] . '"><i class="bi bi-geo-alt-fill text-success"></i> Saved</a>' : '<span class="small text-muted">Not yet: saved at the first check-in' . (can('map.all') ? ', or <a href="' . site_url('admin/map') . '">pin it on the Map</a>' : '') . '</span>' ?></td>
        <?php if ($edit): ?><td class="text-end text-nowrap">
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick='plEdit(<?= json_encode($r, JSON_HEX_APOS | JSON_HEX_TAG) ?>)'><i class="bi bi-pencil"></i></button>
            <form method="post" action="<?= site_url('admin/places/' . $r['id'] . '/delete') ?>" class="d-inline" onsubmit="return confirm('Delete this place?')"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
        </td><?php endif ?>
    </tr>
    <?php endforeach ?>
    <?php if (! $rows): ?><tr><td colspan="4" class="text-center text-muted py-4">No places yet.<?= $edit ? ' Add your store and main suppliers on the right.' : '' ?></td></tr><?php endif ?>
</tbody></table></div></div></div>
<?php if ($edit): ?>
<div class="col-lg-5"><form method="post" action="<?= site_url('admin/places') ?>" class="card" id="plForm"><?= csrf_field() ?><input type="hidden" name="id">
    <div class="card-header fw-semibold" id="plTitle">Add a place</div><div class="card-body">
    <label class="form-label small mb-0">Name</label><input name="name" class="form-control mb-2" placeholder="e.g. Main store, Kerala Solar Traders" required maxlength="120">
    <label class="form-label small mb-0">Type</label><select name="type" class="form-select mb-2"><?php foreach ($T as $k => $v): ?><option value="<?= $k ?>"><?= esc($v) ?></option><?php endforeach ?></select>
    <label class="form-label small mb-0">Address (optional)</label><input name="address" class="form-control mb-2" maxlength="255">
    <div class="row g-2 mb-2"><div class="col"><label class="form-label small mb-0">Latitude (optional)</label><input name="latitude" class="form-control"></div>
        <div class="col"><label class="form-label small mb-0">Longitude</label><input name="longitude" class="form-control"></div></div>
    <div class="form-text mb-2">Leave empty: it is saved at the first check-in there. Or right-click the place in Google Maps to copy them.</div>
    <div class="form-check mb-2 d-none" id="plActive"><input class="form-check-input" type="checkbox" name="active" value="1" id="plAct" checked><label class="form-check-label" for="plAct">Show in the list</label></div>
    <button class="btn btn-primary">Save place</button> <button type="button" class="btn btn-link d-none" id="plNew" onclick="location.reload()">Add a new one instead</button>
</div></form></div>
<script>
function plEdit(r) {
    const f = document.getElementById('plForm');
    ['id', 'name', 'type', 'address', 'latitude', 'longitude'].forEach((k) => { f.elements[k].value = r[k] ?? ''; });
    f.elements.active.checked = r.active == 1;
    document.getElementById('plActive').classList.remove('d-none'); document.getElementById('plNew').classList.remove('d-none');
    document.getElementById('plTitle').textContent = 'Edit ' + r.name; f.scrollIntoView({ behavior: 'smooth' });
}
</script>
<?php endif ?>
</div>
<?= $this->endSection() ?>
