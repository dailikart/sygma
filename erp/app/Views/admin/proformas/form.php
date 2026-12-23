<?= $this->extend('admin/layout') ?>
<?php $val = static fn ($k, $d = '') => old($k, $pf[$k] ?? $pre[$k] ?? $d); ?>
<?= $this->section('title') ?><?= $pf ? 'Edit Proforma ' . esc($pf['proforma_no']) : 'New Proforma Invoice' ?><?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php if (! empty($pre['quotation_id'])): ?><div class="alert alert-info small"><i class="bi bi-file-earmark-text"></i> Filled from quotation <strong><?= esc($pre['quote_no']) ?></strong>. Check and save.</div><?php endif ?>
<div class="alert alert-light border small"><i class="bi bi-info-circle"></i> A proforma is not a tax invoice: it is not in sales, GST or the accounts. Record the advance on it after saving; when the material is delivered, click <strong>Convert to invoice</strong> and the advance moves to the invoice.</div>
<form method="post" action="<?= site_url($pf ? 'admin/proformas/' . $pf['id'] . '/update' : 'admin/proformas') ?>">
<?= csrf_field() ?>
<?php if (! empty($pre['quotation_id'])): ?><input type="hidden" name="quotation_id" value="<?= (int) $pre['quotation_id'] ?>"><?php endif ?>
<div class="card card-body mb-3">
    <div class="mb-2"><span class="badge text-bg-light border fs-6">Proforma no: <?= esc($nextNo) ?></span> <?= $pf ? '' : '<small class="text-muted">(given automatically when you save)</small>' ?></div>
    <div class="row g-3">
        <div class="col-md-6"><label class="form-label">Customer *</label>
            <select name="customer_id" class="form-select" required>
                <option value="">— Select customer —</option>
                <?php foreach ($customers as $c): ?><option value="<?= $c['id'] ?>" <?= (int) old('customer_id', $customerId) === (int) $c['id'] ? 'selected' : '' ?>><?= esc($c['name']) ?> (<?= strtoupper($c['type']) ?><?= $c['city'] ? ', ' . esc($c['city']) : '' ?>)</option><?php endforeach ?>
            </select>
            <div class="form-text">Not in the list? <a href="<?= site_url('admin/customers/new') ?>">Add customer</a> (or convert the lead first).</div></div>
        <div class="col-md-3"><label class="form-label">Proforma date *</label><input type="date" name="proforma_date" class="form-control" required value="<?= esc($val('proforma_date', date('Y-m-d'))) ?>"></div>
        <div class="col-md-3"><label class="form-label">Valid until</label><input type="date" name="valid_until" class="form-control" value="<?= esc((string) $val('valid_until', $pf ? '' : date('Y-m-d', strtotime('+15 days')))) ?>"></div>
        <?php if (\App\Libraries\Features::on('projects.subsidy')): ?>
        <div class="col-md-3"><label class="form-label">Subsidy type *</label>
            <select name="subsidy_type" class="form-select" required><?= select_options(['subsidy' => 'Subsidy customer (PM Surya Ghar)', 'non_subsidy' => 'Non-subsidy customer'], $val('subsidy_type', 'subsidy')) ?></select></div>
        <?php else: ?><input type="hidden" name="subsidy_type" value="non_subsidy"><?php endif ?>
        <div class="col-md-3"><label class="form-label">Installation type</label>
            <select name="installation_type_id" class="form-select"><?= select_options($types, $val('installation_type_id'), '— Select —') ?></select></div>
        <div class="col-md-3"><label class="form-label">System capacity (kW) *</label><input type="number" step="0.01" min="0" name="capacity_kw" id="capacity_kw" class="form-control" required value="<?= esc(($pf || $pre) && $val('capacity_kw') !== '' ? qty($val('capacity_kw')) : old('capacity_kw')) ?>"></div>
        <div class="col-md-9"><label class="form-label">Kit / item group</label>
            <div class="input-group"><select id="kit" name="kit_id" class="form-select"><option value="">— Auto (by kW) —</option><?php foreach ($kits as $k): ?><option value="<?= $k['id'] ?>" <?= (string) $val('kit_id') === (string) $k['id'] ? 'selected' : '' ?>><?= esc($k['name']) ?> (<?= qty($k['capacity_kw']) ?> kW)</option><?php endforeach ?></select>
                <button type="button" class="btn btn-outline-secondary" id="load-kit">Load items (B2B)</button>
                <button type="button" class="btn btn-outline-primary" id="load-package">Fill as B2C package</button></div>
            <div class="form-text">Carried to the invoice when it is made from this proforma.</div></div>
    </div>
</div>
<div class="card card-body mb-3">
    <?= view('admin/partials/line_items', ['items' => $items, 'price' => 'sale_price', 'description' => true, 'rows' => $rows ?? []]) ?>
</div>
<div class="card card-body mb-3">
    <label class="form-label">Notes / terms (printed on the proforma)</label>
    <textarea name="notes" class="form-control" rows="2" placeholder="e.g. 50% advance with order, balance before delivery"><?= esc((string) $val('notes')) ?></textarea>
    <?php if (! $pf): ?>
    <div class="form-check mt-3"><input class="form-check-input" type="checkbox" name="email_proforma" value="1" id="ep" <?= old('email_proforma') ? 'checked' : '' ?>>
        <label class="form-check-label" for="ep"><i class="bi bi-envelope"></i> Email this proforma (PDF) to the customer</label></div>
    <?php endif ?>
</div>
<button class="btn btn-primary"><?= $pf ? 'Save changes' : 'Save proforma' ?></button> <a href="<?= site_url($pf ? 'admin/proformas/' . $pf['id'] : 'admin/proformas') ?>" class="btn btn-light">Cancel</a>
</form>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<?= view('admin/partials/kit_loader', ['kits' => $kits]) ?>
<?= $this->endSection() ?>
