<?= $this->extend('admin/layout') ?>
<?= $this->section('title') ?>Completion certificate – <?= esc($p['project_no']) ?><?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php $canEdit = can('projects.manage') || can('eb.update') || can('installation.update'); $f = static fn (string $k) => esc((string) ($d[$k] ?? '')); ?>
<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
    <a href="<?= site_url('admin/projects/' . $p['id']) ?>" class="btn btn-sm btn-light"><i class="bi bi-arrow-left"></i> <?= esc($p['project_no']) ?></a>
    <?php if ($inv && ($inv['finance_mode'] ?? '') === 'loan'): ?><span class="badge text-bg-warning"><i class="bi bi-bank"></i> Bank loan<?= $inv['loan_bank'] ? ': ' . esc($inv['loan_bank']) : '' ?></span><?php endif ?>
    <div class="ms-auto d-flex gap-2">
        <a href="<?= site_url('admin/projects/' . $p['id'] . '/completion/pdf') ?>" target="_blank" class="btn btn-sm btn-primary" id="certPdf"><i class="bi bi-printer"></i> Print / PDF (<?= $d['orientation'] === 'landscape' ? 'landscape' : 'portrait' ?>)</a>
        <a href="<?= site_url('admin/projects/' . $p['id'] . '/completion/pdf?orientation=' . ($d['orientation'] === 'landscape' ? 'portrait' : 'landscape')) ?>" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-repeat"></i> <?= $d['orientation'] === 'landscape' ? 'Portrait' : 'Landscape' ?></a>
        <a href="<?= site_url('admin/projects/' . $p['id'] . '/completion/pdf?download=1') ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-download"></i> Download</a>
    </div>
</div>
<?php if (! $installed): ?><div class="alert alert-warning py-2 small"><i class="bi bi-exclamation-triangle"></i> The installation stage is not completed yet. Check the details carefully before giving this certificate to the bank.</div><?php endif ?>
<div class="alert alert-light border py-2 small"><i class="bi bi-info-circle"></i> Filled from the customer, the dispatched items and their serial numbers, and the installation stage<?= $saved ? '. You saved changes earlier; those are shown' : '' ?>. Correct anything here and save; the certificate prints with your company logo, signature and seal.</div>
<form method="post" action="<?= site_url('admin/projects/' . $p['id'] . '/completion') ?>" class="card card-body"><?= csrf_field() ?>
<fieldset <?= $canEdit ? '' : 'disabled' ?>>
    <div class="row g-2">
        <div class="col-md-3"><label class="form-label small">Certificate date</label><input type="date" name="date" class="form-control form-control-sm" value="<?= $f('date') ?>"></div>
        <div class="col-md-2"><label class="form-label small">Page</label><select name="orientation" class="form-select form-select-sm"><?= select_options(['portrait' => 'Portrait', 'landscape' => 'Landscape'], $d['orientation']) ?></select></div>
        <div class="col-md-7"><label class="form-label small">Work description</label><input name="title" class="form-control form-control-sm" value="<?= $f('title') ?>"></div>
        <div class="col-12"><h6 class="mt-2 mb-0 small text-uppercase text-muted">Customer</h6></div>
        <div class="col-md-4"><label class="form-label small">Name of the customer</label><input name="customer_name" class="form-control form-control-sm" value="<?= $f('customer_name') ?>"></div>
        <div class="col-md-8"><label class="form-label small">Address</label><input name="address" class="form-control form-control-sm" value="<?= $f('address') ?>"></div>
        <div class="col-md-3"><label class="form-label small">District</label><input name="district" class="form-control form-control-sm" value="<?= $f('district') ?>"></div>
        <div class="col-md-3"><label class="form-label small">State</label><input name="state" class="form-control form-control-sm" value="<?= $f('state') ?>"></div>
        <div class="col-md-2"><label class="form-label small">PIN code</label><input name="pincode" class="form-control form-control-sm" value="<?= $f('pincode') ?>"></div>
        <div class="col-md-4"><label class="form-label small">Contact number</label><input name="phone" class="form-control form-control-sm" value="<?= $f('phone') ?>"></div>
        <div class="col-md-3"><label class="form-label small">Capacity (kW)</label><input name="capacity" class="form-control form-control-sm" value="<?= $f('capacity') ?>"></div>
        <div class="col-md-3"><label class="form-label small">EB number</label><input name="eb_no" class="form-control form-control-sm" value="<?= $f('eb_no') ?>"></div>
        <div class="col-12"><h6 class="mt-2 mb-0 small text-uppercase text-muted">Solar module details</h6></div>
        <div class="col-md-4"><label class="form-label small">Module serial numbers (one per line)</label><textarea name="module_serials" rows="6" class="form-control form-control-sm"><?= $f('module_serials') ?></textarea></div>
        <div class="col-md-8"><div class="row g-2">
            <div class="col-md-6"><label class="form-label small">Module make</label><input name="module_make" class="form-control form-control-sm" value="<?= $f('module_make') ?>"></div>
            <div class="col-md-6"><label class="form-label small">Type of module</label><input name="module_type" class="form-control form-control-sm" value="<?= $f('module_type') ?>" placeholder="e.g. TOPCon bi-facial"></div>
            <div class="col-md-4"><label class="form-label small">Capacity of each module (Wp)</label><input name="module_watt" class="form-control form-control-sm" value="<?= $f('module_watt') ?>"></div>
            <div class="col-md-4"><label class="form-label small">Number of modules</label><input name="module_count" class="form-control form-control-sm" value="<?= $f('module_count') ?>"></div>
            <div class="col-md-4"><label class="form-label small">Total capacity</label><input class="form-control form-control-sm" value="<?= esc(\App\Libraries\CompletionCert::totalWp($d)) ?>" readonly disabled></div>
        </div></div>
        <div class="col-12"><h6 class="mt-2 mb-0 small text-uppercase text-muted">Grid tie PCU (inverter) details</h6></div>
        <div class="col-md-4"><label class="form-label small">PCU make / model</label><input name="pcu_make" class="form-control form-control-sm" value="<?= $f('pcu_make') ?>"></div>
        <div class="col-md-2"><label class="form-label small">PCU capacity</label><input name="pcu_capacity" class="form-control form-control-sm" value="<?= $f('pcu_capacity') ?>"></div>
        <div class="col-md-4"><label class="form-label small">PCU serial number</label><input name="pcu_serial" class="form-control form-control-sm" value="<?= $f('pcu_serial') ?>"></div>
        <div class="col-md-2"><label class="form-label small">AC connection</label><select name="ac_phase" class="form-select form-select-sm"><?= select_options(['1 Phase' => '1 Phase', '3 Phase' => '3 Phase'], $d['ac_phase']) ?></select></div>
    </div>
    <?php if ($canEdit): ?><div class="d-flex gap-2 mt-3"><button class="btn btn-sm btn-outline-primary">Save</button><button name="print" value="1" class="btn btn-sm btn-success"><i class="bi bi-printer"></i> Save &amp; print</button></div><?php endif ?>
</fieldset>
</form>
<?php if (service('request')->getGet('print')): ?><script>window.open(<?= json_encode(site_url('admin/projects/' . $p['id'] . '/completion/pdf')) ?>, '_blank');</script><?php endif ?>
<?= $this->endSection() ?>
