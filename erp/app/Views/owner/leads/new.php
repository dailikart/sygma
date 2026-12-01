<?= $this->extend('owner/layout') ?>
<?= $this->section('content') ?>
<?php use App\Libraries\OwnerLeads as L; $v = static fn ($k) => esc((string) old($k)); ?>
<h1 class="h4 mb-3"><a href="<?= site_url('owner/leads') ?>" class="text-decoration-none">Leads</a> › New lead</h1>
<form method="post" action="<?= site_url('owner/leads') ?>" class="card" style="max-width:820px"><div class="card-body"><?= csrf_field() ?>
<div class="row g-2">
    <div class="col-md-6"><label class="form-label small">Contact name *</label><input name="name" class="form-control" value="<?= $v('name') ?>"></div>
    <div class="col-md-6"><label class="form-label small">Solar company</label><input name="company_name" class="form-control" value="<?= $v('company_name') ?>"></div>
    <div class="col-md-4"><label class="form-label small">Phone</label><input name="phone" class="form-control" value="<?= $v('phone') ?>"></div>
    <div class="col-md-4"><label class="form-label small">Email</label><input type="email" name="email" class="form-control" value="<?= $v('email') ?>"></div>
    <div class="col-md-4"><label class="form-label small">Source</label><select name="source" class="form-select"><?php foreach (L::SOURCES as $k => $s): ?><option value="<?= $k ?>" <?= old('source', 'phone') === $k ? 'selected' : '' ?>><?= esc($s) ?></option><?php endforeach ?></select></div>
    <div class="col-md-4"><label class="form-label small">City</label><input name="city" class="form-control" value="<?= $v('city') ?>"></div>
    <div class="col-md-4"><label class="form-label small">State</label><input name="state" class="form-control" value="<?= $v('state') ?>"></div>
    <div class="col-md-4"><label class="form-label small">Campaign / reference</label><input name="campaign" class="form-control" value="<?= $v('campaign') ?>"></div>
    <div class="col-12"><label class="form-label small">Interested in</label><input name="interest" class="form-control" value="<?= $v('interest') ?>" placeholder="e.g. full ERP, 5 users, quotations + subsidy"></div>
    <div class="col-12"><label class="form-label small">Notes</label><textarea name="note" rows="3" class="form-control"><?= $v('note') ?></textarea></div>
</div>
<button class="btn btn-primary mt-3">Add lead</button>
</div></form>
<?= $this->endSection() ?>
