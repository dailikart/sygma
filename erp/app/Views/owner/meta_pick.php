<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
    <title>Connect Facebook | Sygma Solar Suite</title>
    <link rel="icon" href="<?= base_url('favicon.png') ?>">
    <link href="<?= base_url('assets/vendor/bootstrap/css/bootstrap.min.css') ?>" rel="stylesheet">
    <style>body { background: #f7f5f2; } .top { background: #1c1917; } .card { border: 0; box-shadow: 0 1px 3px rgba(0,0,0,.08); } .btn-amber { background: #d97706; color: #fff; } .btn-amber:hover { background: #b45309; color: #fff; }</style>
</head>
<body>
<div class="top py-3 mb-4"><div class="container" style="max-width:640px"><img src="<?= base_url('logo-sm.png') ?>" alt="" style="height:34px"> <img src="<?= base_url('wordmark-light.png') ?>" alt="Sygma Solar Suite" style="height:24px"></div></div>
<main class="container pb-5" style="max-width:640px">
<?php if (! empty($error)): ?>
    <div class="alert alert-warning"><?= esc($error) ?></div>
    <?php if (! empty($return)): ?><a class="btn btn-outline-dark" href="<?= esc($return) ?>">Back to Sygma</a><?php endif ?>
<?php else: ?>
    <form method="post" action="<?= site_url('owner/meta/choose') ?>" class="card"><div class="card-body"><?= csrf_field() ?>
        <input type="hidden" name="state" value="<?= esc($state) ?>">
        <h1 class="h5">Connect Facebook lead ads<?= $company ? ' to ' . esc($company['name']) : '' ?></h1>
        <p class="small text-muted">Choose the Page(s) your lead ads run from. Every new lead from these Pages will appear in Sygma → Leads (source Facebook / Instagram) within seconds.</p>
        <?php foreach ($pages as $i => $p): ?>
        <div class="form-check border rounded p-2 ps-5 mb-2"><input class="form-check-input" type="checkbox" name="pages[]" value="<?= esc($p['id']) ?>" id="p<?= $i ?>" <?= count($pages) === 1 ? 'checked' : '' ?>>
            <label class="form-check-label w-100" for="p<?= $i ?>"><b><?= esc($p['name']) ?></b> <span class="text-muted small">Page ID <?= esc($p['id']) ?></span></label></div>
        <?php endforeach ?>
        <button class="btn btn-amber mt-2">Connect</button>
        <a class="btn btn-link" href="<?= esc($return) ?>">Cancel</a>
    </div></form>
<?php endif ?>
</main>
</body>
</html>
