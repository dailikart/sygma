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
    <title><?= strip_tags($this->renderSection('title', true)) ?> | <?= esc($company) ?></title>
    <?= view('partials_favicon') ?>
    <link href="<?= base_url('assets/vendor/bootstrap/css/bootstrap.min.css') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') ?>" rel="stylesheet">
    <style>
        body { background: #f6f3ec; }
        .pub-head { background: #fff; border-bottom: 1px solid #e5e7eb; }
        .pub-head img { height: 42px; width: auto; }
        .rd-viewer .rd-view-col { flex: 0 0 auto; width: 100%; }
        @media (min-width: 992px) { .rd-viewer .rd-view-col { width: 66.6667%; } .rd-viewer .rd-res-col { width: 33.3333%; } }
        .rd-viewer #view3d, .rd-viewer #plan { min-height: 62vh; }
    </style>
</head>
<body>
<header class="pub-head py-2 mb-3"><div class="container-xl d-flex align-items-center gap-2 flex-wrap">
    <?php if (setting('Solar.logoPath')): ?><img src="<?= site_url('branding/logo') ?>" alt=""><?php endif ?>
    <b class="fs-5"><?= esc($company) ?></b>
    <span class="ms-auto"></span>
    <?php if ($phone): ?>
        <a class="btn btn-sm btn-outline-primary" href="tel:<?= esc($phone) ?>"><i class="bi bi-telephone"></i> <span class="d-none d-sm-inline"><?= esc($phone) ?></span></a>
        <a class="btn btn-sm btn-success" href="https://wa.me/<?= esc($wa) ?>"><i class="bi bi-whatsapp"></i> WhatsApp</a>
    <?php endif ?>
</div></header>
<main class="container-xl pb-4"><?= $this->renderSection('content') ?></main>
<script src="<?= base_url('assets/vendor/bootstrap/js/bootstrap.bundle.min.js') ?>"></script>
</body>
</html>
