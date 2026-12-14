<?php
/**
 * GPS "Check in" button. Include with ['kind' => 'lead'|'amc_visit'|'ticket'|'project', 'ref' => id, 'cls' => extra classes].
 * The script is printed once per page.
 */
if ((! can('map.view') && ! can('map.all')) || ! \App\Libraries\Features::on('map')) {
    return;
}
// While "Start my day" tracking is on, visits are marked by GPS by themselves: no button needed.
if (\App\Libraries\FieldTrack::isOn((int) auth()->id())) {
    return;
}
?>
<button type="button" class="btn btn-sm btn-outline-success js-checkin <?= esc($cls ?? '') ?>" data-kind="<?= esc($kind) ?>" data-ref="<?= (int) $ref ?>" title="Mark this visit done now (uses your phone's GPS). Not needed when your day is tracked: visits are marked by themselves."><i class="bi bi-geo-alt-fill"></i> Mark visited</button>
<?php if (empty($GLOBALS['__checkinJs'])): $GLOBALS['__checkinJs'] = true; ?>
<script>
document.addEventListener('click', (e) => {
    const b = e.target.closest('.js-checkin');
    if (!b) return;
    if (!navigator.geolocation) { alert('This browser cannot read the GPS location.'); return; }
    const html = b.innerHTML; b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Getting location…';
    const done = (t, ok) => { b.innerHTML = html; b.disabled = false; if (ok) { b.classList.replace('btn-outline-success', 'btn-success'); b.innerHTML = '<i class="bi bi-check2-circle"></i> Visited'; } alert(t); };
    navigator.geolocation.getCurrentPosition(async (p) => {
        const f = new FormData();
        f.append('<?= csrf_token() ?>', '<?= csrf_hash() ?>'); f.append('kind', b.dataset.kind); f.append('ref', b.dataset.ref);
        f.append('lat', p.coords.latitude); f.append('lng', p.coords.longitude); f.append('acc', Math.round(p.coords.accuracy || 0));
        try {
            const r = await fetch('<?= site_url('admin/checkins') ?>', { method: 'POST', body: f, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const d = await r.json(); done(d.message || d.error || 'Done', d.ok);
        } catch (err) { done('Could not save the check-in. Check the internet connection.', false); }
    }, (err) => done(err.code === 1 ? 'Location permission was refused. Allow location for this site in the browser settings.' : 'Could not get the GPS location: ' + err.message, false),
    { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 });
});
</script>
<?php endif ?>
