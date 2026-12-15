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
        .topbar { background: var(--sy-dark); height: 56px; position: sticky; top: 0; z-index: 1030; }
        .side { --bs-offcanvas-width: 230px; --bs-offcanvas-bg: var(--sy-dark); background-color: var(--sy-dark) !important; }
        @media (min-width: 768px) { .side { width: 220px; flex-shrink: 0; min-height: calc(100vh - 56px); position: sticky; top: 56px; align-self: flex-start; } }
        .side-group { color: #a8a29e; font-size: .7rem; text-transform: uppercase; letter-spacing: .06em; padding: .9rem .75rem .3rem; }
        .side-link { display: flex; align-items: center; gap: .55rem; color: #e7e5e4; text-decoration: none; padding: .45rem .75rem; border-radius: .4rem; font-size: .93rem; }
        .side-link:hover { background: #292524; color: #fff; } .side-link.active { background: #44403c; color: #fbbf24; }
        .btn-primary { --bs-btn-bg: var(--sy-amber); --bs-btn-border-color: var(--sy-amber); --bs-btn-hover-bg: #b45309; --bs-btn-hover-border-color: #b45309; --bs-btn-active-bg: #92400e; }
        a { color: #b45309; } .card { border: 0; box-shadow: 0 1px 3px rgba(0,0,0,.06); }
        .stat .num { font-size: 1.5rem; font-weight: 600; }
        .table > :not(caption) > * > * { vertical-align: middle; }
    </style>
</head>
<body>
<?php if (! empty($me)):
    $u = trim(service('uri')->getRoutePath(), '/');
    $on = static fn (bool $b) => $b ? ' active' : '';
    $leadDue = \App\Libraries\OwnerLeads::counts()['due'] ?? 0;
    $renew   = count(\App\Libraries\OwnerBilling::due(15));
    $invDue  = count(\App\Libraries\OwnerInvoices::due());
    $menu = [
        ['', [['Companies', 'owner', 'bi-buildings', $u === 'owner' || str_starts_with($u, 'owner/companies'), 0]]],
        ['Sales', [
            ['Leads', 'owner/leads', 'bi-people', str_starts_with($u, 'owner/leads'), $leadDue],
            ['Quotations', 'owner/quotes', 'bi-file-text', str_starts_with($u, 'owner/quotes'), 0],
            ['Invoices', 'owner/invoices', 'bi-receipt', str_starts_with($u, 'owner/invoices') && service('request')->getGet('show') !== 'due', 0],
            ['Invoice dues', 'owner/invoices?show=due', 'bi-hourglass-split', $u === 'owner/invoices' && service('request')->getGet('show') === 'due', $invDue],
        ]],
        ['Subscriptions', [
            ['Renewals', 'owner/renewals', 'bi-arrow-repeat', $u === 'owner/renewals', $renew],
            ['Free trial', 'owner/trial/settings', 'bi-gift', str_starts_with($u, 'owner/trial'), 0],
        ]],
        ['Settings', [
            ['Business details', 'owner/business', 'bi-briefcase', $u === 'owner/business', 0],
            ['Owner logins', 'owner/account', 'bi-person-lock', $u === 'owner/account', 0],
            ['Activity', 'owner/log', 'bi-clock-history', $u === 'owner/log', 0],
        ]],
    ];
?>
<header class="topbar d-flex align-items-center gap-2 px-3">
    <button class="btn btn-sm btn-outline-light d-md-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#side" aria-label="Menu"><i class="bi bi-list"></i></button>
    <a class="d-flex align-items-center gap-2 text-decoration-none" href="<?= site_url('owner') ?>"><img src="<?= base_url('logo-sm.png') ?>" alt="" style="height:28px"><img src="<?= base_url('wordmark-light.png') ?>" alt="Sygma Solar Suite" style="height:20px"><span class="badge text-bg-warning">Owner</span></a>
    <span class="ms-auto small text-light opacity-75 d-none d-sm-inline"><?= esc($me['email']) ?></span>
    <a class="btn btn-sm btn-outline-light" href="<?= site_url('owner/logout') ?>">Sign out</a>
</header>
<div class="d-flex">
<aside class="offcanvas-md offcanvas-start side" tabindex="-1" id="side">
    <div class="offcanvas-header d-md-none"><span class="fw-semibold text-light">Menu</span><button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" data-bs-target="#side"></button></div>
    <nav class="offcanvas-body d-block p-2">
        <?php foreach ($menu as [$group, $items]): ?>
        <?php if ($group !== ''): ?><div class="side-group"><?= $group ?></div><?php endif ?>
        <?php foreach ($items as [$label, $url, $icon, $active, $badge]): ?>
        <a class="side-link<?= $on($active) ?>" href="<?= site_url($url) ?>"><i class="bi <?= $icon ?>"></i> <?= $label ?><?php if ($badge): ?><span class="badge rounded-pill text-bg-<?= $label === 'Leads' ? 'danger' : 'warning' ?> ms-auto"><?= $badge ?></span><?php endif ?></a>
        <?php endforeach ?>
        <?php endforeach ?>
    </nav>
</aside>
<main class="flex-grow-1 px-3 px-lg-4 py-4" style="min-width:0">
<?php else: ?>
<header class="topbar d-flex align-items-center px-3 mb-4"><a class="d-flex align-items-center gap-2 text-decoration-none" href="<?= site_url('owner') ?>"><img src="<?= base_url('logo-sm.png') ?>" alt="" style="height:28px"><img src="<?= base_url('wordmark-light.png') ?>" alt="Sygma Solar Suite" style="height:20px"><span class="badge text-bg-warning">Owner</span></a></header>
<main class="container-xl pb-5">
<?php endif ?>
    <?php foreach (['message' => 'success', 'error' => 'danger'] as $k => $cls): if ($m = session()->getFlashdata($k)): ?>
        <div class="alert alert-<?= $cls ?> alert-dismissible fade show"><?= esc($m) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; endforeach ?>
    <?= $this->renderSection('content') ?>
</main>
<?php if (! empty($me)): ?></div><?php endif ?>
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
