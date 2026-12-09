<?php
/** "Check in at another place" box: the store, a supplier, the EB office… (saved places or typed). */
if ((! can('map.view') && ! can('map.all')) || ! \App\Libraries\Features::on('map')) {
    return;
}
$places = db_connect()->table('field_places')->where('active', 1)->orderBy('name')->get()->getResultArray();
$T      = \App\Libraries\FieldMap::PLACE_TYPES;
?>
<div class="card mb-3 border-success"><div class="card-body p-3">
    <div class="fw-semibold mb-2"><i class="bi bi-shop text-success"></i> Check in at another place <span class="small text-muted fw-normal">store, supplier, EB office, bank…</span></div>
    <div class="d-flex flex-wrap gap-2">
        <select id="cpPlace" class="form-select" style="max-width:260px">
            <?php foreach ($places as $p): ?><option value="<?= $p['id'] ?>"><?= esc($p['name']) ?> (<?= esc($T[$p['type']] ?? $p['type']) ?>)</option><?php endforeach ?>
            <option value="0" <?= $places ? '' : 'selected' ?>>Somewhere else – type it</option>
        </select>
        <input id="cpNote" class="form-control" style="max-width:300px" maxlength="200" placeholder="<?= $places ? 'Note (optional), e.g. picked up 10 panels' : 'Where are you? e.g. Supplier name' ?>">
        <button type="button" id="cpGo" class="btn btn-success"><i class="bi bi-geo-alt-fill"></i> Check in here</button>
    </div>
    <?php if (can('map.all')): ?><div class="small mt-2"><a href="<?= site_url('admin/places') ?>"><i class="bi bi-pencil"></i> Add or change saved places</a></div><?php endif ?>
</div></div>
<script>
(() => {
    const sel = document.getElementById('cpPlace'), note = document.getElementById('cpNote'), b = document.getElementById('cpGo');
    const hint = () => { note.placeholder = sel.value === '0' ? 'Where are you? e.g. Supplier name' : 'Note (optional), e.g. picked up 10 panels'; };
    sel.addEventListener('change', hint); hint();
    b.addEventListener('click', () => {
        if (sel.value === '0' && !note.value.trim()) { note.focus(); alert('Type where you are, e.g. Store or the supplier name.'); return; }
        if (!navigator.geolocation) { alert('This browser cannot read the GPS location.'); return; }
        const html = b.innerHTML; b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Getting location…';
        const done = (t, ok) => { b.disabled = false; b.innerHTML = ok ? '<i class="bi bi-check2-circle"></i> Checked in' : html; if (ok) { note.value = ''; setTimeout(() => { b.innerHTML = html; }, 4000); } alert(t); };
        navigator.geolocation.getCurrentPosition(async (p) => {
            const f = new FormData();
            f.append('<?= csrf_token() ?>', '<?= csrf_hash() ?>'); f.append('kind', 'place'); f.append('ref', sel.value); f.append('note', note.value.trim());
            f.append('lat', p.coords.latitude); f.append('lng', p.coords.longitude); f.append('acc', Math.round(p.coords.accuracy || 0));
            try {
                const r = await fetch('<?= site_url('admin/checkins') ?>', { method: 'POST', body: f, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                const d = await r.json(); done(d.message || d.error || 'Done', d.ok);
            } catch (err) { done('Could not save the check-in. Check the internet connection.', false); }
        }, (err) => done(err.code === 1 ? 'Location permission was refused. Allow location for this site in the browser settings.' : 'Could not get the GPS location: ' + err.message, false),
        { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 });
    });
})();
</script>
