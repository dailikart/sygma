<?= $this->extend('admin/layout') ?>
<?= $this->section('title') ?>Proforma <?= esc($pf['proforma_no']) ?><?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php $due = round($pf['total'] - $advance, 2); $open = $pf['status'] === 'open'; ?>
<div class="d-flex flex-wrap gap-2 mb-3 align-items-center no-print">
    <?= status_badge($pf['status']) ?> <?= status_badge($pf['subsidy_type']) ?>
    <?php if ($quote): ?><a href="<?= site_url('admin/quotations/' . $quote['id']) ?>" class="small">Quotation <?= esc($quote['quote_no']) ?></a><?php endif ?>
    <div class="ms-auto d-flex flex-wrap gap-2">
        <div class="btn-group">
            <a href="<?= site_url('admin/proformas/' . $pf['id'] . '/pdf') ?>" target="_blank" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-pdf"></i> View PDF</a>
            <a href="<?= site_url('admin/proformas/' . $pf['id'] . '/pdf?download=1') ?>" class="btn btn-outline-secondary"><i class="bi bi-download"></i></a>
        </div>
        <button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#emailModal"><i class="bi bi-envelope"></i> Email</button>
        <?php if ($invoice): ?><a href="<?= site_url('admin/invoices/' . $invoice['id']) ?>" class="btn btn-outline-primary"><i class="bi bi-receipt"></i> Invoice <?= esc($invoice['invoice_no']) ?></a><?php endif ?>
        <?php if ($open && can('invoices.manage')): ?>
            <a href="<?= site_url('admin/proformas/' . $pf['id'] . '/edit') ?>" class="btn btn-outline-primary"><i class="bi bi-pencil-square"></i> Edit</a>
            <?php if ($advance <= 0): ?><form method="post" action="<?= site_url('admin/proformas/' . $pf['id'] . '/cancel') ?>"><?= csrf_field() ?><button class="btn btn-outline-danger" data-confirm="Cancel proforma <?= esc($pf['proforma_no']) ?>?">Cancel proforma</button></form><?php endif ?>
        <?php endif ?>
        <?php if (can('entries.delete') && $pf['status'] !== 'converted'): ?>
            <form method="post" action="<?= site_url('admin/proformas/' . $pf['id'] . '/delete') ?>"><?= csrf_field() ?><button class="btn btn-outline-danger" data-confirm="Delete proforma <?= esc($pf['proforma_no']) ?> permanently?<?= $advance > 0 ? ' Its advance receipt(s) of ' . money($advance) . ' and their accounting entries are deleted too.' : '' ?> This cannot be undone."><i class="bi bi-trash"></i> Delete</button></form>
        <?php endif ?>
        <?php if ($open && can('payments.manage') && $due > 0): ?>
            <button class="btn btn-success" data-bs-toggle="collapse" data-bs-target="#payForm"><i class="bi bi-plus-square"></i> Advance received</button>
        <?php endif ?>
        <?php if ($open && can('invoices.manage')): ?>
            <a href="<?= site_url('admin/invoices/new?proforma=' . $pf['id']) ?>" class="btn btn-primary"><i class="bi bi-arrow-right-square"></i> Convert to invoice</a>
        <?php endif ?>
    </div>
</div>

<?php if ($open && can('payments.manage') && $due > 0): ?>
<form method="post" action="<?= site_url('admin/proformas/' . $pf['id'] . '/payments') ?>" class="card card-body mb-3 collapse <?= session('errors') ? 'show' : '' ?>" id="payForm">
    <?= csrf_field() ?>
    <h3 class="h6">Advance against <?= esc($pf['proforma_no']) ?> <span class="badge text-bg-light border ms-2">Receipt no: <?= esc(\App\Libraries\Numbering::next('payments', 'receipt_no', setting('Solar.receiptPrefix'))) ?></span></h3>
    <div class="row g-3">
        <div class="col-md-3"><label class="form-label">Amount received *</label><input type="number" step="0.01" min="0.01" max="<?= $due ?>" name="amount" class="form-control" required value="<?= esc(old('amount')) ?>"></div>
        <div class="col-md-3"><label class="form-label">Payment date *</label><input type="date" name="payment_date" class="form-control" required value="<?= esc(old('payment_date', date('Y-m-d'))) ?>"></div>
        <div class="col-md-3"><label class="form-label">Payment mode *</label><select name="mode" class="form-select" required><?= select_options(['bank' => 'Bank transfer (NEFT/RTGS/IMPS)', 'upi' => 'UPI', 'cheque' => 'Cheque', 'cash' => 'Cash', 'loan' => 'Loan disbursement from bank'], old('mode', 'bank')) ?></select></div>
        <div class="col-md-3"><label class="form-label">Received in account *</label><select name="account_id" class="form-select" required><?= select_options($accounts, old('account_id'), '— Bank / cash —') ?></select>
            <?php if (! $accounts): ?><div class="form-text text-danger">Add a bank account first (Accounts → Bank / Cash Accounts).</div><?php endif ?></div>
        <div class="col-md-4"><label class="form-label">Transaction ID / UTR / cheque no.</label><input name="reference" class="form-control" value="<?= esc(old('reference')) ?>"></div>
        <div class="col-md-8"><label class="form-label">Note</label><input name="notes" class="form-control" value="<?= esc(old('notes')) ?>"></div>
        <div class="col-12 form-check ms-2"><input class="form-check-input" type="checkbox" name="send_receipt" value="1" id="sr"><label class="form-check-label" for="sr"><i class="bi bi-envelope"></i> Email the payment receipt (PDF) to the customer<?= $customer['email'] ? ' (' . esc($customer['email']) . ')' : ' – <span class="text-danger">no email on file</span>' ?></label></div>
    </div>
    <div class="form-text">Saved as a customer receipt (bank / cash ← customer). It moves to the invoice when this proforma is converted.</div>
    <div class="mt-3"><button class="btn btn-success">Save advance</button></div>
</form>
<?php endif ?>

<?php if (! $open && $pf['status'] === 'converted' && $advance > 0): ?>
<div class="alert alert-success small"><i class="bi bi-check2-circle"></i> Converted. The advance of <strong><?= money($advance) ?></strong> was carried to invoice <a class="alert-link" href="<?= site_url('admin/invoices/' . $invoice['id']) ?>"><?= esc($invoice['invoice_no']) ?></a>.</div>
<?php endif ?>

<div class="card"><div class="card-body p-4">
    <div class="row">
        <div class="col-sm-6">
            <div class="text-muted small text-uppercase">Proforma invoice</div>
            <h2 class="h4 text-primary"><?= esc($pf['proforma_no']) ?></h2>
            <strong><?= esc(setting('Solar.companyName')) ?></strong>
        </div>
        <div class="col-sm-6 text-sm-end mt-3 mt-sm-0">
            <span class="text-muted small">To</span><br>
            <a href="<?= site_url('admin/customers/' . $customer['id']) ?>" class="fw-semibold"><?= esc($customer['name']) ?></a> <?= status_badge($customer['type']) ?><br>
            <span class="small"><?= nl2br(esc((string) $customer['address'])) ?><br><?= esc(trim(($customer['city'] ?? '') . ' ' . ($customer['state'] ?? ''))) ?></span>
            <div class="mt-3 small">Date: <strong><?= fdate($pf['proforma_date']) ?></strong><?= $pf['valid_until'] ? '<br>Valid until: <strong>' . fdate($pf['valid_until']) . '</strong>' : '' ?><br>System: <strong><?= qty($pf['capacity_kw']) ?> kW</strong><?= $type ? ' ' . esc($type) : '' ?></div>
        </div>
    </div>
    <div class="table-responsive mt-4">
    <table class="table">
        <thead><tr><th>#</th><th>Item</th><th>HSN</th><th class="text-end">Qty</th><th class="text-end">Rate</th><th class="text-end">Tax</th><th class="text-end">Amount</th></tr></thead>
        <tbody>
        <?php foreach (\App\Libraries\InvoiceFormat::lines($pf, $lines, $type) as $n => $l): ?>
            <tr><td><?= $n + 1 ?></td><td><?= esc($l['description']) ?></td><td><?= esc($l['hsn'] ?? '') ?></td><td class="text-end"><?= qty($l['qty']) ?></td>
                <td class="text-end"><?= money($l['rate'], false) ?></td><td class="text-end"><?= esc($l['tax_label']) ?></td><td class="text-end"><?= money($l['amount'], false) ?></td></tr>
        <?php endforeach ?>
        </tbody>
    </table>
    </div>
    <div class="row justify-content-end"><div class="col-md-5">
        <table class="table table-sm">
            <tr><td class="text-end">Sub Total</td><td class="text-end"><?= money($pf['subtotal']) ?></td></tr>
            <tr><td class="text-end">GST</td><td class="text-end"><?= money($pf['tax_total']) ?></td></tr>
            <tr class="fw-bold"><td class="text-end">Total</td><td class="text-end"><?= money($pf['total']) ?></td></tr>
            <tr><td class="text-end">Advance received</td><td class="text-end"><?= money($advance) ?></td></tr>
            <tr class="<?= $due > 0 ? 'text-danger' : 'text-success' ?> fw-semibold"><td class="text-end">Balance</td><td class="text-end"><?= money($due) ?></td></tr>
        </table>
    </div></div>
    <?php if ($pf['notes']): ?><p class="small text-muted mb-0"><?= nl2br(esc($pf['notes'])) ?></p><?php endif ?>
</div></div>

<div class="row g-3 mt-1">
<div class="col-lg-7"><div class="card"><div class="card-header bg-white fw-semibold">Advance received</div>
    <table class="table table-sm mb-0"><thead><tr><th>Receipt</th><th>Date</th><th>Mode</th><th>Account</th><th>Reference</th><th class="text-end">Amount</th><?= $open && (can('entries.edit') || can('entries.delete')) ? '<th></th>' : '' ?></tr></thead><tbody>
    <?php foreach ($payments as $p): ?><tr><td><a href="<?= site_url('admin/vouchers/print/payment/' . $p['id']) ?>" target="_blank"><?= esc($p['receipt_no']) ?></a></td><td><?= fdate($p['payment_date']) ?></td><td><?= esc(strtoupper($p['mode'])) ?></td><td><?= esc($p['account'] ?? '') ?></td><td><?= esc($p['reference'] ?? '') ?></td><td class="text-end"><?= money($p['amount']) ?></td>
        <?php if ($open && (can('entries.edit') || can('entries.delete'))): ?><td class="text-end text-nowrap">
            <?php if (can('entries.edit')): ?><a href="<?= site_url('admin/payments/' . $p['id'] . '/edit') ?>" class="btn btn-sm btn-outline-primary py-0" title="Edit"><i class="bi bi-pencil"></i></a><?php endif ?>
            <?php if (can('entries.delete')): ?><form method="post" action="<?= site_url('admin/payments/' . $p['id'] . '/delete') ?>" class="d-inline"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger py-0" title="Delete" data-confirm="Delete receipt <?= esc($p['receipt_no']) ?> of <?= money($p['amount']) ?>?"><i class="bi bi-trash"></i></button></form><?php endif ?>
        </td><?php endif ?></tr><?php endforeach ?>
    <?php if (! $payments): ?><tr><td colspan="6" class="text-muted">No advance yet.</td></tr><?php endif ?>
    </tbody></table>
    <?php if (! $open && $payments): ?><div class="card-footer small text-muted">These receipts are now on the invoice; change them there.</div><?php endif ?></div></div>
<div class="col-lg-5"><div class="card"><div class="card-header bg-white fw-semibold">Activity log</div>
    <ul class="list-group list-group-flush small">
    <?php foreach ($log as $a): ?><li class="list-group-item"><?= esc($a['description']) ?><br><span class="text-muted"><?= user_name($a['user_id']) ?> · <?= fdate($a['created_at'], true) ?></span></li><?php endforeach ?>
    <?php if (! $log): ?><li class="list-group-item text-muted">Nothing yet.</li><?php endif ?>
    </ul></div></div>
</div>

<div class="modal fade" id="emailModal" tabindex="-1"><div class="modal-dialog"><form method="post" action="<?= site_url('admin/proformas/' . $pf['id'] . '/email') ?>" class="modal-content">
    <?= csrf_field() ?>
    <div class="modal-header"><h5 class="modal-title">Send proforma to customer</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body"><label class="form-label">Email to</label><input type="email" name="to" class="form-control" value="<?= esc($customer['email'] ?? '') ?>" required>
        <div class="form-text">The proforma PDF is attached.</div></div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button><button class="btn btn-primary">Send</button></div>
</form></div></div>
<?= $this->endSection() ?>
