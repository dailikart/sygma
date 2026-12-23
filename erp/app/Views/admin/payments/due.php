<?= $this->extend('admin/layout') ?>
<?= $this->section('title') ?>Payments due<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php $total = array_sum(array_map(static fn ($r) => (float) $r['balance'], $rows)); ?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <?php foreach (['week' => 'This week & overdue', 'overdue' => 'Overdue only', 'month' => 'Next 30 days & overdue'] as $k => $t): ?>
        <a class="btn btn-sm <?= $show === $k ? 'btn-dark' : 'btn-outline-dark' ?>" href="<?= site_url('admin/payments-due?show=' . $k) ?>"><?= $t ?></a>
    <?php endforeach ?>
    <span class="ms-auto fw-semibold">To collect: <?= money($total) ?></span>
</div>
<div class="alert alert-<?= $on ? 'info' : 'warning' ?> py-2 small">
    <?php if ($on): ?><i class="bi bi-bell"></i> Automatic reminders go to customers <?= esc(implode(', ', array_map(static fn ($d) => $d > 0 ? $d . ' day(s) before' : ($d === 0 ? 'on the due date' : abs($d) . ' day(s) after'), $days))) ?>
        (WhatsApp if the <b>payment_due</b> template is set in <a href="<?= site_url('admin/whatsapp-templates') ?>">WhatsApp Templates</a>, and email). Change in <a href="<?= site_url('admin/settings') ?>">Settings → Payment reminders</a>.
    <?php else: ?>Automatic reminders are off. Switch them on in <a href="<?= site_url('admin/settings') ?>">Settings → Payment reminders</a>; you can still send one with the button.<?php endif ?>
</div>
<div class="card"><div class="table-responsive"><table class="table table-hover mb-0 small align-middle">
<thead class="table-light"><tr><th class="text-muted">S.No</th><th>Invoice</th><th>Customer</th><th>Due date</th><th class="text-end">Total</th><th class="text-end">Balance</th><th>Last reminder</th><th></th></tr></thead>
<?php foreach ($rows as $sn => $r): $dl = \App\Libraries\PaymentReminders::daysLeft($r['due_date']); ?>
<tr>
    <td class="text-muted"><?= $sn + 1 ?></td>
    <td class="text-nowrap"><a href="<?= site_url('admin/invoices/' . $r['id']) ?>"><?= esc($r['invoice_no']) ?></a><div class="text-muted"><?= esc((string) $r['project_no']) ?></div></td>
    <td><?= esc($r['name']) ?><div class="text-muted"><?= esc((string) $r['phone']) ?></div></td>
    <td class="text-nowrap"><?= fdate($r['due_date']) ?> <span class="badge text-bg-<?= $dl < 0 ? 'danger' : ($dl === 0 ? 'warning' : 'secondary') ?>"><?= $dl < 0 ? abs($dl) . ' days overdue' : ($dl === 0 ? 'today' : 'in ' . $dl . ' days') ?></span></td>
    <td class="text-end text-nowrap"><?= money($r['total']) ?></td>
    <td class="text-end fw-semibold text-nowrap"><?= money($r['balance']) ?></td>
    <td><?= $r['reminded_on'] ? fdate($r['reminded_on']) . ' (' . (int) $r['reminders_sent'] . ')' : '—' ?></td>
    <td class="text-nowrap text-end">
        <form method="post" action="<?= site_url('admin/payments-due/' . $r['id'] . '/remind') ?>" class="d-inline"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary" title="Send a reminder now (WhatsApp + email)"><i class="bi bi-bell"></i> Remind</button></form>
        <?php if (can('payments.manage')): ?><a class="btn btn-sm btn-outline-success" href="<?= site_url('admin/invoices/' . $r['id']) ?>#payments">Record payment</a><?php endif ?>
    </td>
</tr>
<?php endforeach ?>
<?php if (! $rows): ?><tr><td colspan="8" class="text-center text-muted py-4">Nothing due. Invoices need a due date to appear here.</td></tr><?php endif ?>
</table></div></div>
<?= $this->endSection() ?>
