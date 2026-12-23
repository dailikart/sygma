<?= $this->extend('admin/layout') ?>
<?= $this->section('title') ?>Proforma Invoices<?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="d-flex flex-wrap gap-2 mb-3 align-items-end">
    <?= view('admin/partials/range', ['from' => $from, 'to' => $to]) ?>
    <form method="get" class="d-flex gap-2">
        <input type="hidden" name="from" value="<?= esc($from) ?>"><input type="hidden" name="to" value="<?= esc($to) ?>">
        <input name="q" value="<?= esc(service('request')->getGet('q')) ?>" class="form-control form-control-sm" placeholder="Proforma no / customer">
        <select name="status" class="form-select form-select-sm"><?= select_options(\App\Controllers\Admin\Proformas::STATUSES, service('request')->getGet('status'), 'All statuses') ?></select>
        <button class="btn btn-sm btn-outline-secondary">Filter</button>
    </form>
    <?php if (can('invoices.manage')): ?><a href="<?= site_url('admin/proformas/new') ?>" class="btn btn-primary ms-auto"><i class="bi bi-plus-lg"></i> New Proforma Invoice</a><?php endif ?>
</div>
<p class="small text-muted">Proforma → advance received → tax invoice on delivery. The advance receipts move to the invoice when it is made. Proformas are not sales: they are not in GST or sales reports.</p>
<div class="card"><div class="table-responsive">
<table class="table table-hover table-sm table-bordered table-grid mb-0 align-middle small">
    <thead><tr><th class="text-muted">S.No</th><th>Proforma #</th><th>Date</th><th>Customer</th><th>kW</th><th class="text-end">Amount</th><th class="text-end">Advance</th><th class="text-end">Balance</th><th>Status</th><th>Invoice</th></tr></thead>
    <tbody>
    <?php $tot = 0; $adv = 0; foreach ($rows as $sn => $r): if ($r['status'] !== 'cancelled') { $tot += $r['total']; $adv += $r['advance']; } ?>
        <tr>
            <td class="text-muted"><?= $sn + 1 ?></td>
            <td class="text-nowrap"><a href="<?= site_url('admin/proformas/' . $r['id']) ?>"><?= esc($r['proforma_no']) ?></a><div class="small text-muted">by <?= esc(user_name($r['created_by'])) ?></div></td>
            <td class="text-nowrap"><?= fdate($r['proforma_date']) ?></td>
            <td><?= esc($r['customer']) ?></td>
            <td class="text-nowrap"><?= qty($r['capacity_kw']) ?> kW</td>
            <td class="text-end text-nowrap"><?= money($r['total']) ?></td>
            <td class="text-end text-nowrap"><?= money($r['advance']) ?></td>
            <td class="text-end text-nowrap"><?= $r['status'] === 'cancelled' ? '—' : money($r['total'] - $r['advance']) ?></td>
            <td><?= status_badge($r['status']) ?></td>
            <td class="text-nowrap"><?= $r['invoice_id'] ? '<a href="' . site_url('admin/invoices/' . $r['invoice_id']) . '">' . esc($r['invoice_no']) . '</a>' : '—' ?></td>
        </tr>
    <?php endforeach ?>
    <?php if (! $rows): ?><tr><td colspan="10" class="text-center text-muted py-4">No proforma invoices in this period.</td></tr><?php endif ?>
    </tbody>
    <tfoot><tr class="fw-semibold"><td colspan="5" class="text-end">Total (excluding cancelled)</td><td class="text-end"><?= money($tot) ?></td><td class="text-end"><?= money($adv) ?></td><td class="text-end"><?= money($tot - $adv) ?></td><td colspan="2"></td></tr></tfoot>
</table>
</div></div>
<?= $this->endSection() ?>
