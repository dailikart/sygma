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
<h2 class="h6 mt-4" id="email">Email sending (SMTP)</h2>
<p class="small text-muted mb-2">Used for quotations, invoices, renewal reminders and clients' login details. Create a mailbox in hPanel → Emails (e.g. <code>noreply@<?= esc((string) env('saas.baseDomain', 'yourdomain.com')) ?></code>) and enter it here.
    <?= $smtp ? '<span class="badge text-bg-success">set here</span>' : ($env->SMTPHost ? '<span class="badge text-bg-info">using .env: ' . esc($env->SMTPUser) . '</span>' : '<span class="badge text-bg-warning">not set</span>') ?></p>
<div class="row g-2">
    <div class="col-md-5"><label class="form-label small">SMTP server</label><input name="smtpHost" class="form-control" value="<?= esc(\App\Libraries\OwnerLeads::get('smtpHost')) ?>" placeholder="smtp.hostinger.com"></div>
    <div class="col-md-2"><label class="form-label small">Port</label><select name="smtpPort" class="form-select"><?php foreach (['465' => '465 (SSL)', '587' => '587 (TLS)'] as $k => $t): ?><option value="<?= $k ?>" <?= (\App\Libraries\OwnerLeads::get('smtpPort') ?: '465') === $k ? 'selected' : '' ?>><?= $t ?></option><?php endforeach ?></select></div>
    <div class="col-md-5"><label class="form-label small">Sender name</label><input name="smtpName" class="form-control" value="<?= esc(\App\Libraries\OwnerLeads::get('smtpName')) ?>" placeholder="Sygma Solar Suite"></div>
    <div class="col-md-6"><label class="form-label small">Mailbox (email address)</label><input type="email" name="smtpUser" class="form-control" value="<?= esc(\App\Libraries\OwnerLeads::get('smtpUser')) ?>" placeholder="noreply@<?= esc((string) env('saas.baseDomain', 'yourdomain.com')) ?>"></div>
    <div class="col-md-6"><label class="form-label small">Password</label><input type="password" name="smtpPass" class="form-control" autocomplete="new-password" placeholder="<?= \App\Libraries\OwnerLeads::get('smtpPass') !== '' ? 'saved – leave blank to keep' : 'mailbox password' ?>"></div>
</div>
<button class="btn btn-primary mt-3">Save</button>
</div></form>
<form method="post" class="card mt-3" style="max-width:860px"><div class="card-body d-flex flex-wrap gap-2 align-items-center"><?= csrf_field() ?>
    <span class="small fw-semibold">Send a test email to</span>
    <input type="email" name="test_to" class="form-control form-control-sm" style="max-width:280px" required value="<?= esc($b['bizEmail']) ?>">
    <button name="test_email" value="1" class="btn btn-sm btn-outline-primary">Send test</button>
    <span class="small text-muted">Save the settings first.</span>
</div></form>
<?= $this->endSection() ?>
