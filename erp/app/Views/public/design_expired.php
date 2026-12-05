<?php
$company = (string) setting('Solar.companyName');
$phone   = (string) setting('Solar.companyPhone');
$wa      = preg_replace('/\D/', '', $phone);
$wa      = strlen($wa) === 10 ? '91' . $wa : $wa;
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Link expired | <?= esc($company) ?></title>
    <?= view('partials_favicon') ?>
    <link href="<?= base_url('assets/vendor/bootstrap/css/bootstrap.min.css') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') ?>" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width:520px">
    <div class="card shadow-sm"><div class="card-body text-center p-4">
        <?php if (setting('Solar.logoPath')): ?><img src="<?= site_url('branding/logo') ?>" alt="" style="height:56px" class="mb-3"><?php endif ?>
        <h1 class="h5"><?= esc($company) ?></h1>
        <p class="text-muted mb-1">The link to the 3D solar design <b><?= esc($d['design_no']) ?></b> was valid until <?= date('d M Y', strtotime($d['share_expires_on'])) ?>.</p>
        <p class="text-muted">Please contact us for a new link.</p>
        <?php if ($phone): ?>
            <a class="btn btn-outline-primary me-1" href="tel:<?= esc($phone) ?>"><i class="bi bi-telephone"></i> <?= esc($phone) ?></a>
            <a class="btn btn-success" href="https://wa.me/<?= esc($wa) ?>?text=<?= rawurlencode('Please send a new link for the 3D solar design ' . $d['design_no']) ?>"><i class="bi bi-whatsapp"></i> WhatsApp</a>
        <?php endif ?>
    </div></div>
</div>
</body>
</html>
