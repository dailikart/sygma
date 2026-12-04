<?= $this->extend('admin/layout') ?>
<?= $this->section('title') ?>Your Plan<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php if ($want): ?>
<div class="alert alert-info d-flex gap-3 align-items-start">
    <i class="bi bi-lock fs-4"></i>
    <div><strong><?= esc($all[$want]['title']) ?></strong> is not in your plan<?= $wantPlan ? ' – it comes with the <strong>' . esc($wantPlan) . '</strong> plan' : '' ?>.
        <div class="small"><?= esc($all[$want]['description'] ?? '') ?></div></div>
</div>
<?php endif ?>
<div class="card mb-3"><div class="card-body d-flex flex-wrap gap-4 align-items-center">
    <div><div class="small text-muted">Your plan</div><div class="h5 mb-0"><?= esc($company['plan'] ?: 'Custom') ?></div></div>
    <div><div class="small text-muted">Active users</div><div class="h5 mb-0"><?= $users !== null ? (int) $users : '—' ?><?= $company['max_users'] ? ' / ' . (int) $company['max_users'] : '' ?></div></div>
    <?php if ($company['expires_on']): ?><div><div class="small text-muted">Paid until</div><div class="h5 mb-0"><?= fdate($company['expires_on']) ?></div></div><?php endif ?>
    <div class="ms-auto small">
        <div class="fw-semibold">To upgrade or add users, contact <?= esc($biz['bizName'] ?? 'Sygma Solar Suite') ?></div>
        <?php if (! empty($biz['bizPhone'])): ?><a href="tel:<?= esc($biz['bizPhone']) ?>"><i class="bi bi-telephone"></i> <?= esc($biz['bizPhone']) ?></a>
            <a class="ms-2" target="_blank" href="https://wa.me/<?= esc(preg_replace('/\D/', '', (strlen(preg_replace('/\D/', '', $biz['bizPhone'])) === 10 ? '91' : '') . $biz['bizPhone'])) ?>?text=<?= rawurlencode('Hello, I would like to upgrade the plan for ' . $company['name'] . ($want ? ' (' . $all[$want]['title'] . ')' : '') . '.') ?>"><i class="bi bi-whatsapp text-success"></i> WhatsApp</a><?php endif ?>
        <?php if (! empty($biz['bizEmail'])): ?><a class="ms-2" href="mailto:<?= esc($biz['bizEmail']) ?>"><i class="bi bi-envelope"></i> <?= esc($biz['bizEmail']) ?></a><?php endif ?>
    </div>
</div></div>
<div class="row g-3">
<?php foreach ($plans as $k => $p): $mine = $k === $current; ?>
    <div class="col-lg-4"><div class="card h-100 <?= $mine ? 'border-primary border-2' : '' ?>"><div class="card-body">
        <div class="d-flex align-items-center mb-1"><h2 class="h5 mb-0"><?= esc($p['title']) ?></h2><?php if ($mine): ?><span class="badge text-bg-primary ms-2">Your plan</span><?php endif ?>
            <span class="ms-auto small text-muted"><?= $p['users'] ? (int) $p['users'] . ' users' : 'Unlimited users' ?></span></div>
        <p class="small text-muted"><?= esc($p['description']) ?></p>
        <ul class="list-unstyled small mb-0">
            <?php foreach ($all as $f => $d): if (str_contains($f, '.b2b')) continue; $in = in_array($f, $p['has'], true); ?>
                <li class="<?= str_contains($f, '.') ? 'ms-3' : 'fw-semibold mt-1' ?> <?= $in ? '' : 'text-muted' ?> <?= $f === $want ? 'bg-warning-subtle' : '' ?>"><i class="bi <?= $in ? 'bi-check-lg text-success' : 'bi-x-lg' ?>"></i> <?= esc($d['title']) ?></li>
            <?php endforeach ?>
        </ul>
    </div></div></div>
<?php endforeach ?>
</div>
<?= $this->endSection() ?>
