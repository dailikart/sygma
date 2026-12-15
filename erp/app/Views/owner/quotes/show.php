<?= $this->extend('owner/layout') ?>
<?= $this->section('content') ?>
<?php $badge = ['draft' => 'secondary', 'sent' => 'primary', 'accepted' => 'success', 'declined' => 'dark']; ?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0 me-auto"><a href="<?= site_url('owner/quotes') ?>" class="text-decoration-none">Quotations</a> › <?= esc($q['quote_no']) ?>
        <span class="badge text-bg-<?= $badge[$q['status']] ?? 'secondary' ?> fs-6 align-middle"><?= ucfirst($q['status']) ?></span></h1>
    <?php if ($q['lead_id']): ?><a class="btn btn-sm btn-outline-secondary" href="<?= site_url('owner/leads/' . $q['lead_id']) ?>"><i class="bi bi-person"></i> Lead</a><?php endif ?>
    <a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= site_url('owner/quotes/' . $q['id'] . '/pdf') ?>"><i class="bi bi-filetype-pdf"></i> PDF</a>
    <?php if ($q['status'] !== 'accepted'): ?><a class="btn btn-sm btn-outline-secondary" href="<?= site_url('owner/quotes/' . $q['id'] . '/edit') ?>"><i class="bi bi-pencil"></i> Change</a><?php endif ?>
</div>
<div class="row g-3">
<div class="col-lg-7">
<div class="card mb-3 d-none d-md-block"><div class="card-body p-2">
    <div class="d-flex align-items-center gap-2 mb-2 px-1"><span class="small fw-semibold me-auto"><i class="bi bi-printer"></i> Print preview</span>
        <a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= site_url('owner/quotes/' . $q['id'] . '/pdf') ?>"><i class="bi bi-box-arrow-up-right"></i> Open / print</a></div>
    <iframe src="<?= site_url('owner/quotes/' . $q['id'] . '/pdf') ?>#view=FitH&toolbar=1" title="Quotation preview" style="width:100%;height:1050px;border:1px solid #e7e5e4;border-radius:6px;background:#fff"></iframe>
</div></div>
<div class="card d-md-none"><div class="card-body">
    <div class="small text-muted">To</div>
    <div class="fw-semibold"><?= esc($q['to_name']) ?><?= $q['to_company'] ? ', ' . esc($q['to_company']) : '' ?></div>
    <div class="small text-muted mb-3"><?= esc(implode(' · ', array_filter([$q['to_phone'], $q['to_email'], $q['to_address']]))) ?></div>
    <table class="table table-sm small">
        <thead><tr><th>Description</th><th class="text-end">Qty</th><th class="text-end">Rate</th><th class="text-end">Amount</th></tr></thead>
        <?php foreach ($lines as $l): ?><tr><td><?= esc($l['d']) ?></td><td class="text-end"><?= rtrim(rtrim(number_format($l['qty'], 2), '0'), '.') ?></td><td class="text-end">₹<?= number_format($l['rate'], 2) ?></td><td class="text-end">₹<?= number_format($l['amt'], 2) ?></td></tr><?php endforeach ?>
        <tr><td colspan="3" class="text-end">Subtotal</td><td class="text-end">₹<?= number_format((float) $q['subtotal'], 2) ?></td></tr>
        <?php foreach ((float) $q['gst'] > 0 ? \App\Libraries\OwnerBilling::taxSplit((float) $q['gst'], $q['to_state']) : [] as $t => $a): ?><tr><td colspan="3" class="text-end"><?= $t ?> <?= rtrim(rtrim(number_format((float) $q['gst_rate'] / ($t === 'IGST' ? 1 : 2), 2), '0'), '.') ?>%</td><td class="text-end">₹<?= number_format($a, 2) ?></td></tr><?php endforeach ?>
        <tr class="fw-bold"><td colspan="3" class="text-end">Total</td><td class="text-end">₹<?= number_format((float) $q['total'], 2) ?></td></tr>
    </table>
    <?php if ((float) $q['yearly_fee'] > 0 && (float) $q['setup_fee'] > 0): ?><p class="small mb-1">From the second year: <b>₹<?= number_format((float) $q['yearly_fee'] * (1 + (float) $q['gst_rate'] / 100), 2) ?></b> per year incl. GST.</p><?php endif ?>
    <?php if ($q['valid_until']): ?><p class="small text-muted mb-0">Valid until <?= date('d M Y', strtotime($q['valid_until'])) ?></p><?php endif ?>
</div></div>
</div>
<div class="col-lg-5">
<div class="card mb-3"><div class="card-body">
    <h2 class="h6">Send to the customer</h2>
    <label class="form-label small">Customer link (view, download PDF, accept)</label>
    <div class="input-group input-group-sm mb-3"><input class="form-control font-monospace" readonly value="<?= esc($link) ?>" id="qlink" onclick="this.select()"><button type="button" class="btn btn-outline-secondary" onclick="navigator.clipboard.writeText(document.getElementById('qlink').value);this.textContent='Copied'">Copy</button></div>
    <form method="post" action="<?= site_url('owner/quotes/' . $q['id'] . '/whatsapp') ?>" target="_blank" class="mb-2"><?= csrf_field() ?><button class="btn btn-success w-100"><i class="bi bi-whatsapp"></i> Send on WhatsApp<?= $q['to_phone'] ? ' to ' . esc($q['to_phone']) : '' ?></button></form>
    <form method="post" action="<?= site_url('owner/quotes/' . $q['id'] . '/email') ?>" class="input-group input-group-sm"><?= csrf_field() ?>
        <input type="email" name="to" class="form-control" value="<?= esc((string) $q['to_email']) ?>" placeholder="customer@email.com"><button class="btn btn-outline-primary"><i class="bi bi-envelope"></i> Email with PDF</button></form>
    <?php if (! $q['sent_at']): ?><form method="post" action="<?= site_url('owner/quotes/' . $q['id'] . '/status') ?>" class="mt-2"><?= csrf_field() ?><button name="status" value="sent" class="btn btn-sm btn-outline-secondary w-100"><i class="bi bi-check2"></i> I sent the PDF / link myself – mark as sent</button></form><?php endif ?>
    <p class="small text-muted mt-2 mb-0"><?= $q['sent_at'] ? 'Sent ' . date('d M Y, h:i A', strtotime($q['sent_at'])) . '.' : 'Not sent yet.' ?> <?= $q['viewed_at'] ? 'Opened by the customer ' . date('d M Y, h:i A', strtotime($q['viewed_at'])) . '.' : '' ?></p>
</div></div>
<div class="card mb-3"><div class="card-body">
    <h2 class="h6">Customer's answer</h2>
    <?php if ($q['status'] === 'accepted'): ?>
        <p class="small mb-2"><i class="bi bi-check-circle text-success"></i> Accepted <?= date('d M Y, h:i A', strtotime($q['accepted_at'])) ?> (<?= esc((string) $q['accepted_by']) ?>).</p>
        <div class="d-flex flex-wrap gap-2">
        <?php if ($inv = \App\Libraries\OwnerInvoices::forQuote((int) $q['id'])): ?><a class="btn btn-sm btn-primary" href="<?= site_url('owner/invoices/' . $inv['id']) ?>"><i class="bi bi-receipt"></i> Invoice <?= esc($inv['invoice_no']) ?> (<?= \App\Libraries\OwnerInvoices::STATUS[$inv['status']][0] ?>)</a>
        <?php else: ?><form method="post" action="<?= site_url('owner/quotes/' . $q['id'] . '/invoice') ?>"><?= csrf_field() ?><button class="btn btn-sm btn-primary"><i class="bi bi-receipt"></i> Convert to invoice</button></form><?php endif ?>
        <?php if ($q['lead_id'] && ! ($lc = \App\Libraries\Saas::db()->table(\App\Libraries\OwnerLeads::T_LEADS)->select('company_id')->where('id', $q['lead_id'])->get()->getRow()->company_id ?? null)): ?><a class="btn btn-sm btn-success" href="<?= site_url('owner/companies/new?lead=' . $q['lead_id']) ?>"><i class="bi bi-building-add"></i> Create the company</a>
        <?php elseif (! empty($lc)): ?><a class="btn btn-sm btn-outline-success" href="<?= site_url('owner/companies/' . $lc) ?>"><i class="bi bi-building"></i> Open the company</a><?php endif ?>
        </div>
    <?php else: ?>
    <form method="post" action="<?= site_url('owner/quotes/' . $q['id'] . '/status') ?>" class="d-flex gap-2"><?= csrf_field() ?>
        <button name="status" value="accepted" class="btn btn-sm btn-outline-success">Accepted (by phone)</button>
        <button name="status" value="declined" class="btn btn-sm btn-outline-dark">Declined</button></form>
    <p class="small text-muted mt-2 mb-0">The customer can also accept on the link; you see it here and in the lead.</p>
    <?php endif ?>
</div></div>
<?php if ($q['status'] === 'draft'): ?><form method="post" action="<?= site_url('owner/quotes/' . $q['id'] . '/delete') ?>"><?= csrf_field() ?><button class="btn btn-sm btn-link text-danger p-0" data-confirm="Delete this draft?">Delete draft</button></form><?php endif ?>
</div>
</div>
<?= $this->endSection() ?>
