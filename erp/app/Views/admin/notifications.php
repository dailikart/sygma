<?= $this->extend('admin/layout') ?>
<?= $this->section('title') ?>Notifications<?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="card mb-3" id="pushCard">
    <div class="card-body d-flex flex-wrap align-items-center gap-2">
        <i class="bi bi-phone-vibrate fs-3" style="color:var(--brand)"></i>
        <div class="flex-grow-1">
            <div class="fw-semibold">Phone notifications</div>
            <div class="small text-muted" id="pushState">Checking…</div>
            <div class="small text-muted">Turned on for <?= (int) ($devices ?? 0) ?> device(s). Free, no SMS charges.</div>
        </div>
        <button type="button" class="btn btn-sm btn-primary d-none" id="pushOn"><i class="bi bi-bell"></i> Turn on for this device</button>
        <button type="button" class="btn btn-sm btn-outline-secondary d-none" id="pushTest"><i class="bi bi-send"></i> Send a test</button>
        <button type="button" class="btn btn-sm btn-outline-danger d-none" id="pushOff">Turn off</button>
    </div>
</div>
<form method="post" action="<?= site_url('admin/notifications/read-all') ?>" class="mb-3 text-end"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary">Mark all as read</button></form>
<div class="list-group">
<?php foreach ($rows as $n): ?>
    <a href="<?= site_url('admin/notifications/' . $n['id']) ?>" class="list-group-item list-group-item-action <?= $n['read_at'] ? '' : 'fw-semibold' ?>">
        <div class="d-flex justify-content-between"><span><?= $n['read_at'] ? '' : '<i class="bi bi-circle-fill text-primary small"></i> ' ?><?= esc($n['title']) ?></span><small class="text-muted"><?= fdate($n['created_at'], true) ?></small></div>
        <?php if ($n['message']): ?><div class="small text-muted fw-normal"><?= esc($n['message']) ?></div><?php endif ?>
    </a>
<?php endforeach ?>
<?php if (! $rows): ?><div class="text-muted">No notifications yet.</div><?php endif ?>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
(() => {
  const P = window.SygmaPush, st = document.getElementById('pushState'), on = document.getElementById('pushOn'), off = document.getElementById('pushOff'), test = document.getElementById('pushTest');
  const show = async () => {
    if (!P || !P.supported) { st.textContent = P && P.needsInstall ? 'On iPhone: tap Share → Add to Home Screen, open the app from there, then turn this on.' : 'This browser cannot show phone notifications. Use Chrome on Android or the installed app.'; return; }
    if (Notification.permission === 'denied') { st.textContent = 'Blocked for this site. Allow notifications in the browser / phone settings for this app, then reload.'; return; }
    const isOn = await P.isOn();
    st.textContent = isOn ? 'On for this device. You get alerts even when the app is closed.' : 'Off for this device.';
    on.classList.toggle('d-none', isOn); off.classList.toggle('d-none', !isOn); test.classList.toggle('d-none', !isOn);
  };
  on.onclick = async () => { on.disabled = true; try { await P.enable(); } catch (e) { alert('Could not turn on: ' + e.message); } on.disabled = false; show(); };
  off.onclick = async () => { await P.disable(); show(); };
  test.onclick = async () => { test.disabled = true; const r = await P.test(); st.textContent = r ? 'Test sent to ' + r.devices + ' device(s). It should arrive in a few seconds.' : 'Could not send the test.'; setTimeout(() => { test.disabled = false; }, 3000); };
  show();
})();
</script>
<?= $this->endSection() ?>
