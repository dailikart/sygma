<?= $this->extend('owner/layout') ?>
<?= $this->section('content') ?>
<h1 class="h4 mb-3">Business details <small class="text-muted fs-6">printed on your quotations and invoices</small></h1>
<form method="post" class="card" style="max-width:860px" autocomplete="off"><div class="card-body"><?= csrf_field() ?>
<div class="row g-2">
    <div class="col-md-6"><label class="form-label small">Business name</label><input name="bizName" class="form-control" value="<?= esc($b['bizName']) ?>"></div>
    <div class="col-md-6"><label class="form-label small">GSTIN</label><input name="bizGstin" class="form-control text-uppercase" maxlength="15" value="<?= esc($b['bizGstin']) ?>"></div>
    <div class="col-md-8"><label class="form-label small">Address</label><textarea name="bizAddress" rows="2" class="form-control"><?= esc($b['bizAddress']) ?></textarea></div>
    <div class="col-md-4"><label class="form-label small">State</label><input name="bizState" class="form-control" value="<?= esc($b['bizState']) ?>" placeholder="Tamil Nadu"><div class="form-text">Same state as the client → CGST + SGST, else IGST.</div></div>
    <div class="col-md-6"><label class="form-label small">Phone / WhatsApp</label><input name="bizPhone" class="form-control" value="<?= esc($b['bizPhone']) ?>"></div>
    <div class="col-md-6"><label class="form-label small">Email (replies and your daily renewals summary)</label><input type="email" name="bizEmail" class="form-control" value="<?= esc($b['bizEmail']) ?>"></div>
    <div class="col-md-6"><label class="form-label small">Bank details / UPI</label><textarea name="bizBank" rows="4" class="form-control" placeholder="Bank: …&#10;A/c no: …&#10;IFSC: …&#10;UPI: …"><?= esc($b['bizBank']) ?></textarea></div>
    <div class="col-md-6"><label class="form-label small">Default quotation terms</label><textarea name="quoteTerms" rows="4" class="form-control"><?= esc($b['quoteTerms']) ?></textarea></div>
    <div class="col-md-3"><label class="form-label small">GST %</label><input type="number" step="0.01" min="0" max="28" name="gstRate" class="form-control" value="<?= esc($b['gstRate']) ?>"></div>
    <div class="col-md-3"><label class="form-label small">Quotation valid (days)</label><input type="number" min="1" name="quoteValidDays" class="form-control" value="<?= esc($b['quoteValidDays']) ?>"></div>
</div>
<button class="btn btn-primary mt-3">Save</button>
</div></form>
<?= $this->endSection() ?>
