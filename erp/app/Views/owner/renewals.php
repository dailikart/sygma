<?= $this->extend('owner/layout') ?>
<?= $this->section('content') ?>
<?php use App\Libraries\OwnerBilling as B; ?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3"><h1 class="h4 mb-0 me-auto">Renewals <small class="text-muted fs-6">client subscriptions</small></h1>
    <a class="btn btn-sm btn-outline-secondary" href="<?= site_url('owner/business') ?>">Business details &amp; bank</a></div>
<div class="row g-2 mb-3">
    <?php foreach ([['Due in 30 days', $counts['due'], 'warning'], ['Expired', $counts['expired'], 'danger'], ['Due value (30 days)', '₹' . number_format($counts['due_value']), 'dark'], ['Received this month', '₹' . number_format($received), 'success'], ['This financial year', '₹' . number_format($year), 'success']] as [$t, $n, $cls]): ?>
    <div class="col-6 col-md"><div class="card stat"><div class="card-body py-2"><div class="small text-muted"><?= $t ?></div><div class="num text-<?= $cls ?>"><?= $n ?></div></div></div></div>
    <?php endforeach ?>
</div>
<div class="d-flex gap-2 mb-2">
    <?php foreach (['due' => 'Due in 30 days', 'expired' => 'Expired', 'all' => 'All companies'] as $k => $t): ?><a class="btn btn-sm <?= $show === $k ? 'btn-dark' : 'btn-outline-dark' ?>" href="<?= site_url('owner/renewals?show=' . $k) ?>"><?= $t ?></a><?php endforeach ?>
</div>
<div class="card mb-4"><div class="table-responsive"><table class="table table-hover small mb-0">
<thead class="table-light"><tr><th>Company</th><th>Plan</th><th>Paid until</th><th class="text-end">Renewal ₹</th><th>Last reminder</th><th></th></tr></thead>
<?php foreach ($list as $c): $dl = B::daysLeft($c); [, $rb] = $c['expires_on'] ? B::reminderText($c) : [null, '']; $ph = preg_replace('/\D/', '', (string) $c['phone']); ?>
<tr><td><a href="<?= site_url('owner/companies/' . $c['id']) ?>#billing" class="fw-semibold"><?= esc($c['name']) ?></a><div class="text-muted"><?= esc(trim(($c['contact_name'] ?? '') . ' ' . ($c['phone'] ?? ''))) ?></div></td>
    <td><?= esc((string) $c['plan']) ?><?= $c['status'] === 'trial' ? ' <span class="badge text-bg-info">trial</span>' : '' ?></td>
    <td class="text-nowrap"><?php if ($c['expires_on']): ?><?= date('d M Y', strtotime($c['expires_on'])) ?> <span class="badge text-bg-<?= $dl < 0 ? 'danger' : ($dl <= 30 ? 'warning' : 'success') ?>"><?= $dl < 0 ? abs($dl) . 'd over' : $dl . 'd' ?></span><?php else: ?>—<?php endif ?></td>
    <td class="text-end"><?= $c['yearly_fee'] !== null ? number_format((float) $c['yearly_fee']) : '<span class="text-muted">set</span>' ?></td>
    <td><?= $c['reminded_on'] ? date('d M', strtotime($c['reminded_on'])) : '—' ?></td>
    <td class="text-nowrap text-end"><?php if ($c['expires_on']): ?><a class="btn btn-sm btn-outline-success" target="_blank" title="WhatsApp reminder" href="https://wa.me/<?= strlen($ph) === 10 ? '91' . $ph : $ph ?>?text=<?= rawurlencode($rb) ?>"><i class="bi bi-whatsapp"></i></a>
        <form method="post" action="<?= site_url('owner/companies/' . $c['id'] . '/remind') ?>" class="d-inline"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary" title="Email reminder" <?= $c['email'] ? '' : 'disabled' ?>><i class="bi bi-envelope"></i></button></form><?php endif ?>
        <a class="btn btn-sm btn-primary" href="<?= site_url('owner/companies/' . $c['id']) ?>#billing">Record payment</a></td></tr>
<?php endforeach ?>
<?php if (! $list): ?><tr><td colspan="6" class="text-center text-muted py-4">Nothing due. 🎉</td></tr><?php endif ?>
</table></div></div>
<h2 class="h6">Latest payments</h2>
<div class="card"><div class="table-responsive"><table class="table table-sm small mb-0">
<?php foreach ($recent as $p): ?><tr><td><?= esc($p['invoice_no']) ?></td><td><?= date('d-m-Y', strtotime($p['paid_on'])) ?></td><td><a href="<?= site_url('owner/companies/' . $p['company_id']) ?>#billing"><?= esc((string) $p['company']) ?></a></td><td><?= esc((string) $p['description']) ?></td><td class="text-end"><?= B::inr((float) $p['total']) ?></td><td><a target="_blank" href="<?= site_url('owner/payments/' . $p['id'] . '/invoice') ?>">PDF</a></td></tr><?php endforeach ?>
<?php if (! $recent): ?><tr><td class="text-muted text-center py-3">No payments recorded yet.</td></tr><?php endif ?>
</table></div></div>
<p class="small text-muted mt-3">Reminders are emailed by themselves 30, 15, 7, 3 and 1 day(s) before the paid-until date, on the day and 3 and 7 days after (to the company email), and you get one summary email a day while anything is due. Clients' administrators also see a reminder inside their ERP from 30 days before.</p>
<?= $this->endSection() ?>
