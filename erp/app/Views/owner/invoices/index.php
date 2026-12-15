<?= $this->extend('owner/layout') ?>
<?= $this->section('content') ?>
<?php use App\Libraries\OwnerInvoices as I; use App\Libraries\OwnerBilling as B; ?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0 me-auto"><?= $show === 'due' ? 'Invoice dues' : 'Invoices' ?></h1>
    <form method="get" class="d-flex gap-1"><input type="hidden" name="show" value="<?= esc($show) ?>"><input name="q" value="<?= esc($q) ?>" class="form-control form-control-sm" placeholder="Invoice no, name, phone"><button class="btn btn-sm btn-outline-secondary"><i class="bi bi-search"></i></button></form>
</div>
<div class="row g-2 mb-3">
    <div class="col-6 col-md-3"><a href="?show=due" class="card card-body py-2 text-decoration-none stat"><span class="small text-muted">Due to collect</span><span class="num text-danger"><?= B::inr($dueTotal) ?></span><span class="small text-muted"><?= $dueCount ?> invoice(s)</span></a></div>
    <div class="col-6 col-md-3"><div class="card card-body py-2 stat"><span class="small text-muted">Overdue</span><span class="num<?= $overdue ? ' text-danger' : '' ?>"><?= $overdue ?></span><span class="small text-muted">past the due date</span></div></div>
    <div class="col-6 col-md-3"><div class="card card-body py-2 stat"><span class="small text-muted">Received this month</span><span class="num text-success"><?= B::inr($month) ?></span><span class="small text-muted">all payments</span></div></div>
</div>
<ul class="nav nav-pills small mb-2">
    <?php foreach (['all' => 'All', 'due' => 'Due', 'unpaid' => 'Unpaid', 'partial' => 'Part paid', 'paid' => 'Paid', 'cancelled' => 'Cancelled'] as $k => $t): ?>
    <li class="nav-item"><a class="nav-link py-1<?= $show === $k ? ' active' : '' ?>" href="?show=<?= $k ?>"><?= $t ?></a></li>
    <?php endforeach ?>
</ul>
<div class="card"><div class="table-responsive"><table class="table table-sm mb-0">
    <thead><tr class="small text-muted"><th>S.No</th><th>Invoice</th><th>Date</th><th>Customer</th><th class="text-end">Total</th><th class="text-end">Received</th><th class="text-end">Balance</th><th>Due</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $i => $r): $bal = I::balance($r); $late = $bal > 0 && $r['due_date'] && $r['due_date'] < date('Y-m-d'); ?>
    <tr>
        <td class="small text-muted"><?= $i + 1 ?></td>
        <td class="text-nowrap"><a href="<?= site_url('owner/invoices/' . $r['id']) ?>" class="fw-semibold"><?= esc($r['invoice_no']) ?></a></td>
        <td class="text-nowrap small"><?= date('d-m-Y', strtotime($r['invoice_date'])) ?></td>
        <td><?= esc($r['to_name']) ?><?php if ($r['company'] && $r['company'] !== $r['to_name']): ?><div class="small text-muted"><i class="bi bi-building"></i> <?= esc($r['company']) ?></div><?php endif ?></td>
        <td class="text-end text-nowrap"><?= B::inr((float) $r['total']) ?></td>
        <td class="text-end text-nowrap"><?= B::inr((float) $r['paid']) ?></td>
        <td class="text-end text-nowrap fw-semibold<?= $bal > 0 ? ' text-danger' : '' ?>"><?= B::inr($bal) ?></td>
        <td class="text-nowrap small<?= $late ? ' text-danger fw-semibold' : '' ?>"><?= $r['due_date'] ? date('d-m-Y', strtotime($r['due_date'])) : '—' ?><?= $late ? '<div>' . (int) ((strtotime(date('Y-m-d')) - strtotime($r['due_date'])) / 86400) . ' days late</div>' : '' ?></td>
        <td><span class="badge text-bg-<?= I::STATUS[$r['status']][1] ?? 'secondary' ?>"><?= I::STATUS[$r['status']][0] ?? esc($r['status']) ?></span></td>
        <td class="text-nowrap"><?php if ($bal > 0 && $r['to_phone']): ?><a class="btn btn-sm btn-outline-success" target="_blank" title="Payment reminder on WhatsApp" href="<?= esc(I::waUrl($r['to_phone'], I::sendText($r))) ?>"><i class="bi bi-whatsapp"></i></a><?php endif ?></td>
    </tr>
    <?php endforeach ?>
    <?php if (! $rows): ?><tr><td colspan="10" class="text-muted small p-3"><?= $show === 'due' ? 'Nothing due. ' : 'No invoices yet. ' ?>An invoice is made from an accepted quotation (<i>Convert to invoice</i>) or from a company's page (<i>New invoice</i>).</td></tr><?php endif ?>
    </tbody>
    <?php if ($rows): ?><tfoot><tr class="small"><td colspan="4" class="text-end text-muted"><?= count($rows) ?> invoice(s)</td><td class="text-end fw-semibold"><?= B::inr($listTotal) ?></td><td colspan="5"></td></tr></tfoot><?php endif ?>
</table></div></div>
<?= $this->endSection() ?>
