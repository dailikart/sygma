<?= $this->extend('owner/layout') ?>
<?= $this->section('content') ?>
<?php use App\Libraries\OwnerInvoices as I; use App\Libraries\OwnerBilling as B; $bal = I::balance($inv); $st = I::STATUS[$inv['status']] ?? [$inv['status'], 'secondary']; ?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0 me-auto"><a href="<?= site_url('owner/invoices') ?>" class="text-decoration-none">Invoices</a> › <?= esc($inv['invoice_no']) ?>
        <span class="badge text-bg-<?= $st[1] ?> fs-6 align-middle"><?= $st[0] ?></span></h1>
    <?php if ($quote): ?><a class="btn btn-sm btn-outline-secondary" href="<?= site_url('owner/quotes/' . $quote['id']) ?>"><i class="bi bi-file-text"></i> <?= esc($quote['quote_no']) ?></a><?php endif ?>
    <?php if ($c): ?><a class="btn btn-sm btn-outline-secondary" href="<?= site_url('owner/companies/' . $c['id']) ?>#billing"><i class="bi bi-building"></i> <?= esc($c['name']) ?></a><?php endif ?>
    <a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= site_url('owner/invoices/' . $inv['id'] . '/pdf') ?>"><i class="bi bi-filetype-pdf"></i> PDF</a>
</div>
<div class="row g-3">
<div class="col-lg-7">
    <div class="card mb-3"><div class="card-body">
        <div class="row small">
            <div class="col-sm-7"><div class="text-muted">Bill to</div><div class="fw-semibold"><?= esc($inv['to_name']) ?></div>
                <?= esc(implode(' · ', array_filter([$inv['to_contact'], $inv['to_phone'], $inv['to_email']]))) ?><?= $inv['to_gstin'] ? '<br>GSTIN ' . esc($inv['to_gstin']) : '' ?></div>
            <div class="col-sm-5 text-sm-end">Date <?= date('d M Y', strtotime($inv['invoice_date'])) ?><br>Due <b><?= $inv['due_date'] ? date('d M Y', strtotime($inv['due_date'])) : '—' ?></b>
                <?= $inv['period_to'] ? '<br>Period ' . date('d M Y', strtotime($inv['period_from'])) . ' – ' . date('d M Y', strtotime($inv['period_to'])) : '' ?></div>
        </div>
        <table class="table table-sm small mt-3 mb-0">
            <thead><tr><th>Description</th><th class="text-end">Qty</th><th class="text-end">Rate</th><th class="text-end">Amount</th></tr></thead>
            <?php foreach ($lines as $l): ?><tr><td><?= esc((string) $l['d']) ?></td><td class="text-end"><?= rtrim(rtrim(number_format((float) $l['qty'], 2), '0'), '.') ?></td><td class="text-end"><?= B::inr((float) $l['rate']) ?></td><td class="text-end"><?= B::inr((float) $l['amt']) ?></td></tr><?php endforeach ?>
            <tr><td colspan="3" class="text-end">Subtotal</td><td class="text-end"><?= B::inr((float) $inv['subtotal']) ?></td></tr>
            <?php if ((float) $inv['gst'] > 0): ?><tr><td colspan="3" class="text-end">GST <?= rtrim(rtrim(number_format((float) $inv['gst_rate'], 2), '0'), '.') ?>%</td><td class="text-end"><?= B::inr((float) $inv['gst']) ?></td></tr><?php endif ?>
            <tr class="fw-bold"><td colspan="3" class="text-end">Total</td><td class="text-end"><?= B::inr((float) $inv['total']) ?></td></tr>
            <tr><td colspan="3" class="text-end">Received</td><td class="text-end text-success"><?= B::inr((float) $inv['paid']) ?></td></tr>
            <tr class="fw-bold"><td colspan="3" class="text-end">Balance</td><td class="text-end<?= $bal > 0 ? ' text-danger' : '' ?>" id="invBalance"><?= B::inr($bal) ?></td></tr>
        </table>
    </div></div>

    <div class="card"><div class="card-body">
        <h2 class="h6">Payments received</h2>
        <?php if (! $receipts): ?><p class="small text-muted mb-0">No payment yet.</p><?php else: ?>
        <div class="table-responsive"><table class="table table-sm small mb-0">
            <thead><tr><th>Receipt</th><th>Date</th><th>Mode / ref</th><th class="text-end">Amount</th><th></th></tr></thead>
            <?php foreach ($receipts as $i => $rc): ?>
            <tr><td class="text-nowrap"><?= esc($rc['invoice_no']) ?></td><td class="text-nowrap"><?= date('d-m-Y', strtotime($rc['paid_on'])) ?></td>
                <td><?= esc(B::MODES[$rc['mode']] ?? '') ?> <?= esc((string) $rc['reference']) ?></td><td class="text-end text-nowrap"><?= B::inr((float) $rc['total']) ?></td>
                <td class="text-nowrap"><a class="btn btn-sm btn-link p-0" target="_blank" href="<?= site_url('owner/payments/' . $rc['id'] . '/invoice') ?>">Receipt PDF</a>
                    <?php if ($inv['to_phone']): ?><a class="btn btn-sm btn-link p-0 ms-2 text-success" target="_blank" href="<?= esc(I::waUrl($inv['to_phone'], I::receiptText($rc, $inv))) ?>"><i class="bi bi-whatsapp"></i> WhatsApp</a><?php endif ?>
                    <form method="post" action="<?= site_url('owner/payments/' . $rc['id'] . '/email') ?>" class="d-inline"><?= csrf_field() ?><button class="btn btn-sm btn-link p-0 ms-2" <?= $inv['to_email'] ? '' : 'disabled title="No email on the invoice"' ?>>Email</button></form>
                    <?php if ($i === count($receipts) - 1): ?><form method="post" action="<?= site_url('owner/payments/' . $rc['id'] . '/delete') ?>" class="d-inline"><?= csrf_field() ?><button class="btn btn-sm btn-link p-0 ms-2 text-danger" data-confirm="Delete payment <?= esc($rc['invoice_no']) ?>?">Delete</button></form><?php endif ?></td></tr>
            <?php endforeach ?>
        </table></div>
        <?php endif ?>
    </div></div>
</div>
<div class="col-lg-5">
    <?php if ($bal > 0): ?>
    <form method="post" action="<?= site_url('owner/invoices/' . $inv['id'] . '/receive') ?>" class="card mb-3"><div class="card-body"><?= csrf_field() ?>
        <h2 class="h6">Record a payment</h2>
        <div class="row g-2">
            <div class="col-6"><label class="form-label small mb-0">Amount received</label><input type="number" step="0.01" min="0.01" max="<?= $bal ?>" name="amount" class="form-control" value="<?= esc(old('amount', number_format($bal, 2, '.', ''))) ?>" required></div>
            <div class="col-6"><label class="form-label small mb-0">Date</label><input type="date" name="paid_on" class="form-control" value="<?= esc(old('paid_on', date('Y-m-d'))) ?>"></div>
            <div class="col-6"><label class="form-label small mb-0">Mode</label><select name="mode" class="form-select"><?php foreach (B::MODES as $k => $t): ?><option value="<?= $k ?>"<?= old('mode') === $k ? ' selected' : '' ?>><?= $t ?></option><?php endforeach ?></select></div>
            <div class="col-6"><label class="form-label small mb-0">UTR / cheque no.</label><input name="reference" class="form-control" value="<?= esc(old('reference', '')) ?>"></div>
            <div class="col-12"><input name="note" class="form-control form-control-sm" placeholder="Note on the receipt (optional)"></div>
            <div class="col-12 small"><label><input type="checkbox" name="email_receipt" value="1" class="form-check-input" <?= $inv['to_email'] ? 'checked' : 'disabled' ?>> Email the receipt<?= $inv['to_email'] ? ' to ' . esc($inv['to_email']) : ' (no email on the invoice)' ?></label></div>
        </div>
        <button class="btn btn-primary mt-2">Save payment</button>
        <p class="small text-muted mt-2 mb-0">Part payments are fine: the balance stays due.<?= $inv['period_to'] ? ' When fully paid, ' . ($c ? esc($c['name']) . "'s paid-until date becomes at least " . date('d M Y', strtotime($inv['period_to'])) : 'the company (once created from the lead) is paid until ' . date('d M Y', strtotime($inv['period_to']))) . '.' : '' ?></p>
    </div></form>
    <?php endif ?>
    <?php if ($inv['status'] !== 'cancelled'): ?>
    <div class="card mb-3"><div class="card-body">
        <h2 class="h6">Send the invoice</h2>
        <?php if ($inv['to_phone']): ?><a class="btn btn-success w-100 mb-2" target="_blank" href="<?= esc(I::waUrl($inv['to_phone'], I::sendText($inv))) ?>"><i class="bi bi-whatsapp"></i> WhatsApp to <?= esc($inv['to_phone']) ?></a><?php endif ?>
        <form method="post" action="<?= site_url('owner/invoices/' . $inv['id'] . '/email') ?>" class="input-group input-group-sm"><?= csrf_field() ?>
            <input type="email" name="to" class="form-control" value="<?= esc((string) $inv['to_email']) ?>" placeholder="customer@email.com"><button class="btn btn-outline-primary"><i class="bi bi-envelope"></i> Email with PDF</button></form>
        <label class="form-label small mt-2 mb-0">Customer link (PDF, no login)</label>
        <input class="form-control form-control-sm font-monospace" readonly value="<?= esc(I::link($inv)) ?>" onclick="this.select()">
    </div></div>
    <?php if ((float) $inv['paid'] <= 0): ?><form method="post" action="<?= site_url('owner/invoices/' . $inv['id'] . '/cancel') ?>"><?= csrf_field() ?><button class="btn btn-sm btn-link text-danger p-0" data-confirm="Cancel invoice <?= esc($inv['invoice_no']) ?>?">Cancel this invoice</button></form><?php endif ?>
    <?php endif ?>
</div>
</div>
<?= $this->endSection() ?>
