<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sygma Field app | <?= esc($company) ?></title>
<?= view('partials_favicon') ?>
<link href="<?= base_url('assets/vendor/bootstrap/css/bootstrap.min.css') ?>" rel="stylesheet">
<link href="<?= base_url('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') ?>" rel="stylesheet">
<style>body{background:#f5f6f8} .step{display:flex;gap:.8rem;margin-bottom:.9rem} .step b.n{flex:0 0 28px;height:28px;border-radius:50%;background:#16a34a;color:#fff;display:flex;align-items:center;justify-content:center} .addr{font-size:1.1rem;word-break:break-all}</style>
</head>
<body>
<div class="container py-4" style="max-width:560px">
    <div class="text-center mb-3"><img src="<?= base_url('logo.png') ?>" alt="Sygma Solar Suite" style="width:84px;height:84px"><h1 class="h4 mt-2 mb-0">Sygma Field</h1><div class="text-muted small">Travel tracking for field staff of <?= esc($company) ?></div></div>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
        <?php if ($size): ?>
        <a href="<?= site_url('field-app/download') ?>" class="btn btn-success btn-lg w-100 fw-semibold py-3"><i class="bi bi-android2"></i> Download the app (<?= $size ?> MB)</a>
        <?php else: ?><div class="alert alert-warning mb-0">The app file is not on this server yet.</div><?php endif ?>
        <div class="small text-muted mt-2 text-center">Android phones. Open this page in Chrome on the phone.</div>
    </div></div>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
        <h2 class="h6">Install (once)</h2>
        <div class="step"><b class="n">1</b><div>Tap <b>Download the app</b>. If Chrome asks, tap <b>Download anyway</b>.</div></div>
        <div class="step"><b class="n">2</b><div>Open the downloaded file. If asked, allow <b>Install unknown apps</b> for Chrome, go back and tap <b>Install</b>. (If Play Protect asks, tap <b>Install anyway</b>.)</div></div>
        <div class="step"><b class="n">3</b><div>Open <b>Sygma Field</b> and log in with your CRM email and password. Company web address:<div class="addr fw-bold mt-1" id="addr"><?= esc($address) ?></div><button type="button" class="btn btn-sm btn-outline-secondary mt-1" onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('addr').textContent.trim()).then(() => this.textContent = 'Copied')"><i class="bi bi-clipboard"></i> Copy address</button></div></div>
        <div class="step"><b class="n">4</b><div>Allow <b>Location</b> (and <b>Notifications</b>) when asked.</div></div>
    </div></div>
    <div class="card border-0 shadow-sm"><div class="card-body">
        <h2 class="h6">Every day</h2>
        <p class="mb-1"><i class="bi bi-play-circle-fill text-success"></i> At the office: <b>Start my day</b>.</p>
        <p class="mb-1"><i class="bi bi-phone"></i> Put the phone in your pocket. Your travel is recorded by itself, also with the screen off.</p>
        <p class="mb-0"><i class="bi bi-stop-circle-fill text-danger"></i> When you finish: <b>End my day</b>. Tracking stops.</p>
    </div></div>
</div>
</body>
</html>
