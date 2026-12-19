<?= $this->extend('admin/layout') ?>
<?= $this->section('title') ?>Edit ledger<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php $manual = in_array($l['ref_type'], ['manual', null, ''], true); $ob = (float) $l['opening_balance']; ?>
<form method="post" action="<?= site_url('admin/ledgers/' . $l['id'] . '/edit') ?>" class="card card-body" style="max-width:700px"><?= csrf_field() ?>
    <?php if (! $manual): ?><p class="text-muted small">This ledger is made by the software (<?= esc((string) $l['ref_type']) ?>), so its name and group stay as they are. You can change the opening balance.</p><?php endif ?>
    <div class="row g-3">
        <div class="col-md-7"><label class="form-label">Ledger name (as in Tally)</label><input name="name" class="form-control" value="<?= esc($l['name']) ?>" <?= $manual ? 'required' : 'disabled' ?>></div>
        <div class="col-md-5"><label class="form-label">Group</label><select name="group_name" class="form-select" <?= $manual ? '' : 'disabled' ?>><?= select_options(array_combine(\App\Libraries\Ledger::GROUPS, \App\Libraries\Ledger::GROUPS), $l['group_name']) ?></select></div>
        <div class="col-md-4"><label class="form-label">Opening balance</label><input type="number" step="0.01" min="0" name="opening_balance" class="form-control" value="<?= esc((string) abs($ob)) ?>"></div>
        <div class="col-md-2"><label class="form-label">&nbsp;</label><select name="opening_type" class="form-select"><option<?= $ob >= 0 ? ' selected' : '' ?>>Dr</option><option<?= $ob < 0 ? ' selected' : '' ?>>Cr</option></select></div>
        <div class="col-md-6 d-flex align-items-end"><div class="form-check"><input type="checkbox" class="form-check-input" name="is_active" value="1" id="la"<?= $l['is_active'] ? ' checked' : '' ?>><label class="form-check-label" for="la">Active (shown in journal vouchers)</label></div></div>
    </div>
    <div class="mt-3"><button class="btn btn-primary">Save changes</button> <a href="<?= site_url('admin/ledgers') ?>" class="btn btn-light">Cancel</a></div>
</form>
<?= $this->endSection() ?>
