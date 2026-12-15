<?= $this->extend('owner/layout') ?>
<?= $this->section('content') ?>
<?php $badge = ['draft' => 'secondary', 'sent' => 'primary', 'accepted' => 'success', 'declined' => 'dark']; ?>
<div class="d-flex align-items-center mb-3"><h1 class="h4 mb-0 me-auto">Quotations</h1><a class="btn btn-sm btn-primary" href="<?= site_url('owner/quotes/new') ?>"><i class="bi bi-plus-lg"></i> New quotation</a></div>
<div class="card"><div class="table-responsive"><table class="table table-hover small mb-0">
<thead class="table-light"><tr><th>S.No</th><th>No.</th><th>Date</th><th>To</th><th>Plan</th><th class="text-end">Total</th><th>Status</th></tr></thead>
<?php foreach ($quotes as $i => $q): ?>
<tr onclick="location.href='<?= site_url('owner/quotes/' . $q['id']) ?>'" style="cursor:pointer"><td class="text-muted"><?= $i + 1 ?></td><td><a href="<?= site_url('owner/quotes/' . $q['id']) ?>"><?= esc($q['quote_no']) ?></a></td>
    <td><?= date('d-m-Y', strtotime($q['created_at'])) ?></td><td><?= esc($q['to_name']) ?><div class="text-muted"><?= esc((string) $q['to_company']) ?></div></td>
    <td><?= esc((string) $q['plan']) ?><?= ($u = \App\Libraries\OwnerBilling::usersText($q)) !== '' ? ' · ' . esc($u) : '' ?></td><td class="text-end">₹<?= number_format((float) $q['total'], 2) ?></td>
    <td><span class="badge text-bg-<?= $badge[$q['status']] ?? 'secondary' ?>"><?= ucfirst($q['status']) ?></span><?= $q['viewed_at'] && $q['status'] === 'sent' ? ' <i class="bi bi-eye text-muted" title="Opened by the customer"></i>' : '' ?></td></tr>
<?php endforeach ?>
<?php if (! $quotes): ?><tr><td colspan="7" class="text-center text-muted py-4">No quotations yet. Open a lead and click <b>New quotation</b>.</td></tr><?php endif ?>
</table></div></div>
<?= $this->endSection() ?>
