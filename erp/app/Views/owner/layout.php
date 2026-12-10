<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= esc($title ?? 'Owner panel') ?> | Sygma Solar Suite</title>
    <link rel="icon" href="<?= base_url('favicon.png') ?>">
    <link href="<?= base_url('assets/vendor/bootstrap/css/bootstrap.min.css') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') ?>" rel="stylesheet">
    <style>
        :root { --sy-dark: #1c1917; --sy-amber: #d97706; }
        body { background: #f7f5f2; }
        .navbar { background: var(--sy-dark); }
        .navbar .nav-link { color: #e7e5e4; } .navbar .nav-link.active, .navbar .nav-link:hover { color: #fbbf24; }
        .btn-primary { --bs-btn-bg: var(--sy-amber); --bs-btn-border-color: var(--sy-amber); --bs-btn-hover-bg: #b45309; --bs-btn-hover-border-color: #b45309; --bs-btn-active-bg: #92400e; }
        a { color: #b45309; } .card { border: 0; box-shadow: 0 1px 3px rgba(0,0,0,.06); }
        .stat .num { font-size: 1.5rem; font-weight: 600; }
        .table > :not(caption) > * > * { vertical-align: middle; }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-md navbar-dark mb-4">
    <div class="container-xl">
        <a class="navbar-brand d-flex align-items-center gap-2" href="<?= site_url('owner') ?>"><img src="<?= base_url('logo-sm.png') ?>" alt="" style="height:30px"><img src="<?= base_url('wordmark-light.png') ?>" alt="Sygma Solar Suite" style="height:22px"><span class="badge text-bg-warning ms-1">Owner</span></a>
        <?php if (! empty($me)): ?>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav"><span class="navbar-toggler-icon"></span></button>
        <div class="collapse navbar-collapse" id="nav">
            <?php $u = trim(service('uri')->getRoutePath(), '/'); ?>
            <ul class="navbar-nav me-auto">
                <li class="nav-item"><a class="nav-link <?= $u === 'owner' || str_starts_with($u, 'owner/companies') ? 'active' : '' ?>" href="<?= site_url('owner') ?>">Companies</a></li>
                <li class="nav-item"><a class="nav-link <?= str_starts_with($u, 'owner/leads') ? 'active' : '' ?>" href="<?= site_url('owner/leads') ?>">Leads<?php $due = \App\Libraries\OwnerLeads::counts()['due'] ?? 0; if ($due): ?> <span class="badge text-bg-danger"><?= $due ?></span><?php endif ?></a></li>
                <li class="nav-item"><a class="nav-link <?= str_starts_with($u, 'owner/quotes') ? 'active' : '' ?>" href="<?= site_url('owner/quotes') ?>">Quotations</a></li>
                <li class="nav-item"><a class="nav-link <?= $u === 'owner/renewals' ? 'active' : '' ?>" href="<?= site_url('owner/renewals') ?>">Renewals<?php $rd = count(\App\Libraries\OwnerBilling::due(15)); if ($rd): ?> <span class="badge text-bg-warning"><?= $rd ?></span><?php endif ?></a></li>
                <li class="nav-item"><a class="nav-link <?= str_starts_with($u, 'owner/trial') ? 'active' : '' ?>" href="<?= site_url('owner/trial/settings') ?>">Free trial</a></li>
                <li class="nav-item"><a class="nav-link <?= $u === 'owner/log' ? 'active' : '' ?>" href="<?= site_url('owner/log') ?>">Activity</a></li>
                <li class="nav-item"><a class="nav-link <?= $u === 'owner/account' ? 'active' : '' ?>" href="<?= site_url('owner/account') ?>">Owner logins</a></li>
                <li class="nav-item"><a class="nav-link <?= $u === 'owner/business' ? 'active' : '' ?>" href="<?= site_url('owner/business') ?>">Business details</a></li>
            </ul>
            <span class="navbar-text small me-3"><?= esc($me['email']) ?></span>
            <a class="btn btn-sm btn-outline-light" href="<?= site_url('owner/logout') ?>">Sign out</a>
        </div>
        <?php endif ?>
    </div>
</nav>
<main class="container-xl pb-5">
    <?php foreach (['message' => 'success', 'error' => 'danger'] as $k => $cls): if ($m = session()->getFlashdata($k)): ?>
        <div class="alert alert-<?= $cls ?> alert-dismissible fade show"><?= esc($m) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; endforeach ?>
    <?= $this->renderSection('content') ?>
</main>
<script src="<?= base_url('assets/vendor/bootstrap/js/bootstrap.bundle.min.js') ?>"></script>
<script>
document.addEventListener('submit', e => { const b = e.target.querySelector('[data-confirm]'); if (b && ! confirm(b.dataset.confirm)) e.preventDefault(); });
</script>
<?php if (! empty($me)): ?>
<div class="toast-container position-fixed bottom-0 end-0 p-3" id="leadToasts" style="z-index:1090"></div>
<script>
// Live lead alerts: checks every 20 s; a sound, a pop-up here and (if allowed) a desktop notification.
(() => {
  const url = '<?= site_url('owner/leads/poll') ?>';
  let last = 0;
  const beep = () => { try { const a = new (window.AudioContext || window.webkitAudioContext)(), o = a.createOscillator(), g = a.createGain();
    o.frequency.value = 880; g.gain.value = .08; o.connect(g); g.connect(a.destination); o.start(); o.stop(a.currentTime + .25); } catch (e) {} };
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
  const show = l => {
    const el = document.createElement('div');
    el.className = 'toast show border-0 shadow'; el.setAttribute('role', 'alert');
    el.innerHTML = '<div class="toast-header bg-warning-subtle"><i class="bi bi-bell-fill text-warning me-2"></i><strong class="me-auto">New lead</strong><small>' + esc(l.source) + '</small><button type="button" class="btn-close" data-bs-dismiss="toast"></button></div>'
      + '<div class="toast-body"><a href="' + esc(l.url) + '" class="fw-semibold">' + esc(l.name) + '</a>' + (l.company_name ? ' – ' + esc(l.company_name) : '') + (l.phone ? '<div class="small">' + esc(l.phone) + '</div>' : '') + '</div>';
    document.getElementById('leadToasts').appendChild(el);
    el.querySelector('.btn-close').onclick = () => el.remove();
    if ('Notification' in window && Notification.permission === 'granted') {
      // Android does not allow `new Notification()`: use the service worker when there is one.
      const opts = { body: (l.phone || '') + ' · ' + l.source, icon: '<?= base_url('logo-sm.png') ?>', tag: 'lead' + (l.id || l.url), data: { url: l.url } };
      (navigator.serviceWorker ? navigator.serviceWorker.getRegistration() : Promise.resolve(null)).then((reg) => {
        if (reg) return reg.showNotification('New lead: ' + l.name, opts);
        const n = new Notification('New lead: ' + l.name, opts); n.onclick = () => { window.focus(); location.href = l.url; };
      }).catch(() => {});
    }
  };
  const tick = async () => {
    try {
      const r = await fetch(url + '?after=' + last, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      if (! r.ok) return;
      const d = await r.json();
      if (last && d.new.length) { d.new.forEach(show); beep(); document.title = '(' + d.new.length + ') ' + document.title.replace(/^\(\d+\) /, ''); }
      last = d.latest;
    } catch (e) {}
  };
  tick(); setInterval(tick, 20000);
  if ('Notification' in window && Notification.permission === 'default') {
    const b = document.createElement('button');
    b.className = 'btn btn-sm btn-warning position-fixed shadow'; b.style.cssText = 'left:16px;bottom:16px;z-index:1080';
    b.innerHTML = '<i class="bi bi-bell"></i> Turn on new-lead alerts';
    b.onclick = () => Notification.requestPermission().then(() => b.remove());
    document.body.appendChild(b);
  }
})();
</script>
<?php endif ?>
</body>
</html>
