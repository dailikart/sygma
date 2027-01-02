<?= $this->extend('admin/layout') ?>
<?= $this->section('title') ?>Leads<?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
    <form class="d-flex gap-2" method="get">
        <input name="q" value="<?= esc(service('request')->getGet('q')) ?>" class="form-control form-control-sm" placeholder="Name, phone, city">
        <select name="status" class="form-select form-select-sm"><?= select_options($statuses, service('request')->getGet('status'), 'Open leads') ?></select>
        <select name="source" class="form-select form-select-sm"><?php $srcs = config('Workflow')->leadSources; ?><?= select_options(array_combine($srcs, $srcs), service('request')->getGet('source'), 'All sources') ?></select>
        <select name="city" class="form-select form-select-sm" title="Location"><?php $co = ['-' => 'No location']; foreach ($cities as $c) { $co[$c['city']] = $c['city'] . ' (' . $c['n'] . ')'; } ?><?= select_options($co, service('request')->getGet('city'), 'All locations') ?></select>
        <select name="assigned" class="form-select form-select-sm" title="Assigned to"><?= select_options(['me' => 'Assigned to me', 'none' => 'Not assigned'] + $staff, service('request')->getGet('assigned'), 'Everyone') ?></select>
        <select name="pay" class="form-select form-select-sm" title="Payment method"><?= select_options(['cash' => 'Cash', 'loan' => 'Bank loan', 'none' => 'Not decided yet'], service('request')->getGet('pay'), 'Cash or bank') ?></select>
        <select name="added_by" class="form-select form-select-sm" title="Added by"><?= select_options(staff_options(), service('request')->getGet('added_by'), 'Added by anyone') ?></select>
        <button class="btn btn-sm btn-outline-secondary">Filter</button>
    </form>
    <a href="<?= site_url('admin/leads?assigned=me') ?>" class="btn btn-sm btn-outline-primary">My leads</a>
    <a href="<?= site_url('admin/leads?due=1') ?>" class="btn btn-sm btn-outline-danger">Follow-ups due</a>
    <a href="<?= site_url('admin/leads?due=1&assigned=me') ?>" class="btn btn-sm btn-outline-danger">My follow-ups due</a>
    <?php if (can('leads.manage')): ?><a href="<?= site_url('admin/leads/team') ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-bar-chart"></i> Follow-up report</a><?php endif ?>
    <?php if (can('leads.manage')): ?><a href="<?= site_url('admin/leads/new') ?>" class="btn btn-primary ms-auto"><i class="bi bi-plus-lg"></i> New Lead</a><?php endif ?>
</div>
<?php
$g = service('request')->getGet(); $cur = ! empty($g['today']) ? 'today' : (! empty($g['due']) && empty($g['assigned']) ? 'due' : (! empty($g['status']) ? (string) $g['status'] : (! empty($g['all']) ? 'all' : (count(array_filter($g)) ? '' : 'open'))));
$chips = ['open' => ['Open', 'dark', ''], 'today' => ['Today', 'success', 'today=1&all=1'], 'due' => ['Follow-up due', 'danger', 'due=1']];
$colors = ['new' => 'info', 'contacted' => 'primary', 'follow_up' => 'warning', 'interested' => 'primary', 'confirmed' => 'success', 'lost' => 'secondary'];
foreach ($statuses as $k => $label) { $chips[$k] = [$label, $colors[$k] ?? 'secondary', 'status=' . $k]; }
$chips['all'] = ['All', 'secondary', 'all=1'];
?>
<div class="d-flex flex-wrap gap-2 mb-3" id="leadStages">
    <?php foreach ($chips as $k => [$label, $col, $qs]): $on = $cur === (string) $k; ?>
    <a href="<?= site_url('admin/leads' . ($qs !== '' ? '?' . $qs : '')) ?>" class="btn btn-sm <?= $on ? 'btn-' . $col : 'btn-outline-' . $col ?>"><?= esc($label) ?> <span class="badge <?= $on ? 'text-bg-light' : 'text-bg-' . $col ?> ms-1"><?= (int) ($counts[$k] ?? 0) ?></span></a>
    <?php endforeach ?>
</div>
<?php $bulk = can('leads.manage') && $rows; ?>
<?php if ($bulk): ?>
<form method="post" action="<?= site_url('admin/leads/assign') ?>" id="bulk-assign" class="d-flex flex-wrap gap-2 align-items-center mb-2">
    <?= csrf_field() ?>
    <span class="small text-muted">Ticked leads:</span>
    <select name="assigned_to" class="form-select form-select-sm w-auto"><?= select_options($staff, '', '— Nobody —') ?></select>
    <button class="btn btn-sm btn-outline-primary"><i class="bi bi-person-check"></i> Assign</button>
</form>
<?php endif ?>
<div class="card"><div class="table-responsive">
<table class="table table-hover mb-0 align-middle">
    <thead><tr><?php if ($bulk): ?><th><input type="checkbox" class="form-check-input" onclick="document.querySelectorAll('.lead-tick').forEach(c => c.checked = this.checked)" title="Tick all"></th><?php endif ?><th class="text-muted">S.No</th><th>Added</th><th>Name</th><th>Phone</th><th>City</th><th>Type</th><th>kW</th><th>Source</th><th>Status</th><th>Next follow-up</th><th>Assigned</th><th>Added by</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $sn => $r): $overdue = $r['next_followup_date'] && $r['next_followup_date'] <= date('Y-m-d'); ?>
        <tr>
            <?php if ($bulk): ?><td><input type="checkbox" class="form-check-input lead-tick" name="ids[]" value="<?= $r['id'] ?>" form="bulk-assign"></td><?php endif ?>
            <td class="text-muted small"><?= $sn + 1 ?></td>
            <td class="small text-nowrap"><?php if (! empty($r['created_at'])): $ct = strtotime($r['created_at']); $cd = date('Y-m-d', $ct); ?><?= $cd === date('Y-m-d') ? '<span class="text-success fw-semibold">Today</span>' : ($cd === date('Y-m-d', strtotime('-1 day')) ? 'Yesterday' : date('d M Y', $ct)) ?><div class="text-muted"><?= date('h:i A', $ct) ?></div><?php endif ?></td>
            <td><a href="<?= site_url('admin/leads/' . $r['id']) ?>"><?= esc($r['name']) ?></a></td>
            <td><a href="tel:<?= esc($r['phone']) ?>"><?= esc($r['phone']) ?></a></td>
            <td><?= esc($r['city'] ?? '') ?></td>
            <td><?= status_badge($r['customer_type']) ?></td>
            <td><?= qty($r['required_kw']) ?></td>
            <td><?= esc($r['source'] ?? '') ?></td>
            <td><?= status_badge($r['status']) ?></td>
            <td class="<?= $overdue ? 'text-danger fw-semibold' : '' ?>"><?= fdate($r['next_followup_date']) ?></td>
            <td><?= user_name($r['assigned_to']) ?></td>
            <td class="small text-muted"><?= user_name($r['created_by']) ?></td>
        </tr>
    <?php endforeach ?>
    <?php if (! $rows): ?><tr><td colspan="13" class="text-center text-muted py-4">No leads found.</td></tr><?php endif ?>
    </tbody>
</table>
</div></div>
<?= $this->endSection() ?>
