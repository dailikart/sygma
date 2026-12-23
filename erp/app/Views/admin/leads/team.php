<?= $this->extend('admin/layout') ?>
<?= $this->section('title') ?>Lead Follow-up Report<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php
$name = static fn ($id) => $staff[$id] ?? user_name((int) $id);
$pct  = static fn ($a, $b) => $b > 0 ? round($a / $b * 100) : 0;
$hrs  = static fn ($h) => $h === null ? '—' : ($h < 1 ? '< 1 h' : ($h < 48 ? round($h) . ' h' : round($h / 24, 1) . ' days'));
$lnk  = static fn (array $q) => site_url('admin/leads?' . http_build_query($q));
$statuses = config('Workflow')->leadStatuses;
$tile = static fn ($label, $value, $sub = '', $cls = '') => '<div class="col-6 col-md-3 col-xl"><div class="card h-100"><div class="card-body py-2"><div class="small text-muted">' . $label . '</div><div class="fs-3 fw-bold ' . $cls . '">' . $value . '</div><div class="small text-muted">' . $sub . '</div></div></div></div>';
?>
<div class="d-flex flex-wrap gap-2 mb-3 align-items-end">
    <?= view('admin/partials/range', ['from' => $from, 'to' => $to]) ?>
    <a href="<?= site_url('admin/leads') ?>" class="btn btn-sm btn-outline-secondary ms-auto">All leads</a>
</div>

<div class="row g-2 mb-3">
    <?= $tile('Open leads now', $total['open'], ($unassigned['open'] ?? 0) ? '<a href="' . $lnk(['assigned' => 'none']) . '">' . $unassigned['open'] . ' not assigned</a>' : 'all assigned') ?>
    <?= $tile('Never followed up', $total['never'], $pct($total['never'], $total['open']) . '% of open leads', $total['never'] ? 'text-danger' : '') ?>
    <?= $tile('Follow-up overdue', $total['overdue'], $total['today'] . ' due today', $total['overdue'] ? 'text-danger' : '') ?>
    <?= $tile('Follow-ups done', $total['fups'], $total['followed'] . ' leads, in the period') ?>
    <?= $tile('Cash / bank loan', '<a class="text-success" href="' . $lnk(['pay' => 'cash']) . '">' . $total['cash'] . '</a> / <a href="' . $lnk(['pay' => 'loan']) . '">' . $total['loan'] . '</a>',
        ($total['open'] - $total['cash'] - $total['loan']) ? '<a href="' . $lnk(['pay' => 'none']) . '">' . ($total['open'] - $total['cash'] - $total['loan']) . ' not decided yet</a>' : 'open leads, all decided') ?>
    <?= $tile('Won / lost', '<span class="text-success">' . $total['won'] . '</span> / ' . $total['lost'], $total['new'] . ' new leads in the period') ?>
</div>

<div class="card mb-3"><div class="card-header fw-semibold">By person <span class="fw-normal text-muted small">· open leads and due dates are as of today; the rest is for <?= date('d-m-Y', strtotime($from)) ?> to <?= date('d-m-Y', strtotime($to)) ?></span></div>
<div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr class="small text-muted"><th>Person</th><th class="text-end">Open leads</th><th class="text-end" title="Open leads with no follow-up written yet">Never followed</th><th class="text-end" title="Next follow-up date has passed">Overdue</th><th class="text-end">Due today</th>
        <th class="text-end" title="New leads assigned to this person in the period">New</th><th class="text-end" title="Follow-ups written in the period (leads)">Follow-ups</th><th class="text-end" title="Average time from a new lead to its first follow-up">First call in</th>
        <th class="text-end" title="Open leads paying by cash">Cash</th><th class="text-end" title="Open leads taking a bank loan">Bank</th>
        <th class="text-end">Won</th><th class="text-end">Lost</th><th class="text-end" title="Won out of new leads in the period">Win %</th><th>Last follow-up</th></tr></thead>
    <tbody>
    <?php foreach ($rows + ($unassigned ? ['none' => $unassigned] : []) as $id => $r): $none = $id === 'none'; $who = $none ? 'none' : $id; ?>
        <tr<?= $none ? ' class="table-light"' : '' ?>>
            <td class="fw-semibold"><?= $none ? '<span class="text-muted">Not assigned</span>' : esc($name($id)) ?></td>
            <td class="text-end"><a href="<?= $lnk(['assigned' => $who]) ?>"><?= $r['open'] ?></a></td>
            <td class="text-end"><?= $r['never'] ? '<a class="fw-semibold text-danger" href="' . site_url('admin/leads/team?' . http_build_query(['from' => $from, 'to' => $to, 'person' => $who])) . '#attention">' . $r['never'] . '</a>' : '0' ?></td>
            <td class="text-end"><?= $r['overdue'] ? '<a class="fw-semibold text-danger" href="' . $lnk(['assigned' => $who, 'due' => 1]) . '">' . $r['overdue'] . '</a>' : '0' ?></td>
            <td class="text-end"><?= $r['today'] ?: '0' ?></td>
            <td class="text-end"><?= $r['new'] ?></td>
            <td class="text-end"><?= $none ? '—' : $r['fups'] . ($r['followed'] ? ' <span class="text-muted small">(' . $r['followed'] . ')</span>' : '') ?></td>
            <td class="text-end"><?= $hrs($r['first_h']) ?><?= $r['new'] > $r['answered'] ? '<div class="small text-danger">' . ($r['new'] - $r['answered']) . ' not called</div>' : '' ?></td>
            <td class="text-end"><?= $r['cash'] ? '<a href="' . $lnk(['assigned' => $who, 'pay' => 'cash']) . '">' . $r['cash'] . '</a>' : '0' ?></td>
            <td class="text-end"><?= $r['loan'] ? '<a href="' . $lnk(['assigned' => $who, 'pay' => 'loan']) . '">' . $r['loan'] . '</a>' : '0' ?></td>
            <td class="text-end text-success fw-semibold"><?= $r['won'] ?></td>
            <td class="text-end"><?= $r['lost'] ?></td>
            <td class="text-end"><?= $r['new'] ? $pct($r['won'], $r['new']) . '%' : '—' ?></td>
            <td class="small text-muted"><?= $none ? '' : ($r['last'] ? date('d-m-Y H:i', strtotime($r['last'])) : '<span class="text-danger">none in the period</span>') ?></td>
        </tr>
    <?php endforeach ?>
    <?php if (! $rows && ! $unassigned): ?><tr><td colspan="14" class="text-muted text-center py-3">No leads yet.</td></tr><?php endif ?>
    </tbody>
</table></div></div>

<div class="card" id="attention"><div class="card-header d-flex flex-wrap gap-2 align-items-center">
    <span class="fw-semibold">Needs attention</span><span class="small text-muted">never followed up, or the follow-up date has passed</span>
    <form method="get" class="ms-auto d-flex gap-2"><input type="hidden" name="from" value="<?= esc($from) ?>"><input type="hidden" name="to" value="<?= esc($to) ?>">
        <select name="person" class="form-select form-select-sm" onchange="this.form.submit()"><?= select_options(['none' => 'Not assigned'] + $staff, $person, 'Everyone') ?></select></form>
</div>
<div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr class="small text-muted"><th>Lead</th><th>Phone</th><th>Source</th><th>Status</th><th>Assigned</th><th>Why</th><th>Last follow-up</th></tr></thead>
    <tbody>
    <?php foreach ($attention as $l): $days = (int) floor((time() - strtotime($l['created_at'])) / 86400); ?>
        <tr>
            <td><a href="<?= site_url('admin/leads/' . $l['id']) ?>"><?= esc($l['name']) ?></a><div class="small text-muted"><?= esc((string) $l['city']) ?></div></td>
            <td><?= esc((string) $l['phone']) ?></td>
            <td class="small"><?= esc((string) $l['source']) ?></td>
            <td><?= status_badge($l['status']) ?></td>
            <td><?= $l['assigned_to'] ? esc($name($l['assigned_to'])) : '<span class="text-muted">—</span>' ?></td>
            <td class="small"><?= $l['last_at'] ? '<span class="text-danger">Follow-up was due ' . date('d-m-Y', strtotime($l['next_followup_date'])) . '</span>' : '<span class="text-danger">Never followed up</span> · added ' . ($days ? $days . ' day(s) ago' : 'today') ?></td>
            <td class="small text-muted"><?= $l['last_at'] ? date('d-m-Y', strtotime($l['last_at'])) : '—' ?></td>
        </tr>
    <?php endforeach ?>
    <?php if (! $attention): ?><tr><td colspan="7" class="text-success text-center py-3"><i class="bi bi-check-circle"></i> Every open lead is followed up and on time.</td></tr><?php endif ?>
    </tbody>
</table></div></div>
<?= $this->endSection() ?>
