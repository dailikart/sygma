<?= $this->extend('owner/layout') ?>
<?= $this->section('content') ?>
<?php use App\Libraries\OwnerLeads as L; $S = L::STAGES; $today = date('Y-m-d'); ?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0 me-auto">Leads <small class="text-body-secondary fs-6">companies who want Sygma Solar Suite</small></h1>
    <a class="btn btn-sm btn-outline-secondary" href="<?= site_url('owner/leads/settings') ?>"><i class="bi bi-meta"></i> Meta ads setup</a>
    <a class="btn btn-sm btn-primary" href="<?= site_url('owner/leads/new') ?>"><i class="bi bi-plus-lg"></i> New lead</a>
</div>
<div class="d-flex flex-wrap gap-2 mb-3">
    <?php $open = array_sum(array_intersect_key(array_diff_key($counts, ['won' => 1, 'lost' => 1]), $S));
    $tabs = ['open' => ['Open', $open, 'dark'], 'today' => ['Today', $counts['today'], 'success'], 'due' => ['Follow-up due', $counts['due'], 'danger']];
    foreach ($S as $k => [$lbl, $cls]) { $tabs[$k] = [$lbl, $counts[$k], $cls]; }
    $tabs['all'] = ['All', array_sum(array_intersect_key($counts, $S)), 'secondary'];
    foreach ($tabs as $k => [$lbl, $n, $cls]): ?>
    <a class="btn btn-sm <?= $stage === $k ? 'btn-' . $cls : 'btn-outline-' . $cls ?>" href="<?= site_url('owner/leads?stage=' . $k) ?>"><?= esc($lbl) ?> <span class="badge text-bg-light"><?= (int) $n ?></span></a>
    <?php endforeach ?>
</div>
<form class="row g-2 mb-3" method="get"><input type="hidden" name="stage" value="<?= esc($stage) ?>">
    <div class="col-md-5"><input name="q" value="<?= esc($q) ?>" class="form-control form-control-sm" placeholder="Search name, company, phone, email, city"></div>
    <div class="col-md-3"><select name="source" class="form-select form-select-sm"><option value="">All sources</option><?php foreach (L::SOURCES as $k => $v): ?><option value="<?= $k ?>" <?= $source === $k ? 'selected' : '' ?>><?= esc($v) ?></option><?php endforeach ?></select></div>
    <div class="col-auto"><button class="btn btn-sm btn-outline-secondary">Search</button></div>
</form>
<div class="card"><div class="table-responsive"><table class="table table-hover mb-0 small">
<thead class="table-light"><tr><th>S.No</th><th>Added</th><th>Lead</th><th>Phone</th><th>Source</th><th>Stage</th><th>Demo</th><th>Quotation</th><th>Last contact</th><th>Next follow-up</th></tr></thead>
<tbody>
<?php foreach ($leads as $i => $l): $fu = $l['next_followup']; $at = $l['created_at'] ? strtotime($l['created_at']) : null; ?>
<tr onclick="location.href='<?= site_url('owner/leads/' . $l['id']) ?>'" style="cursor:pointer">
    <td class="text-body-secondary"><?= $i + 1 ?></td>
    <td class="text-nowrap"><?php if ($at): ?><span class="<?= date('Y-m-d', $at) === $today ? 'fw-semibold text-success' : '' ?>"><?= date('Y-m-d', $at) === $today ? 'Today' : (date('Y-m-d', $at) === date('Y-m-d', strtotime('-1 day')) ? 'Yesterday' : date('d M Y', $at)) ?></span><div class="small text-body-secondary"><?= date('h:i A', $at) ?></div><?php else: ?>—<?php endif ?></td>
    <td><a href="<?= site_url('owner/leads/' . $l['id']) ?>" class="fw-semibold"><?= esc($l['name']) ?></a><div class="text-body-secondary"><?= esc(trim(($l['company_name'] ?? '') . ($l['city'] ? ', ' . $l['city'] : ''), ', ')) ?></div></td>
    <td class="text-nowrap"><?php if ($l['phone']): ?><a href="tel:<?= esc($l['phone']) ?>" onclick="event.stopPropagation()"><?= esc($l['phone']) ?></a> <a href="https://wa.me/91<?= esc($l['phone']) ?>" target="_blank" onclick="event.stopPropagation()" class="text-success"><i class="bi bi-whatsapp"></i></a><?php endif ?></td>
    <td><?= esc(L::SOURCES[$l['source']] ?? $l['source']) ?><?php if ($l['campaign']): ?><div class="text-body-secondary text-truncate" style="max-width:180px"><?= esc($l['campaign']) ?></div><?php endif ?></td>
    <td><span class="badge text-bg-<?= $S[$l['stage']][1] ?? 'secondary' ?>"><?= esc($S[$l['stage']][0] ?? $l['stage']) ?></span></td>
    <td class="text-nowrap"><?= $l['demo_given_at'] ? 'Given ' . date('d M', strtotime($l['demo_given_at'])) : ($l['demo_at'] ? date('d M, h:i A', strtotime($l['demo_at'])) : '—') ?></td>
    <td class="text-nowrap"><?php if ($qt = $qs[$l['id']] ?? null): ?>₹<?= number_format((float) $qt['total']) ?> <span class="badge text-bg-<?= ['draft' => 'secondary', 'sent' => 'primary', 'accepted' => 'success', 'declined' => 'dark'][$qt['status']] ?? 'secondary' ?>"><?= $qt['status'] === 'draft' ? 'Draft – not sent' : ucfirst($qt['status']) ?></span><?php elseif ($l['quote_amount'] !== null): ?>₹<?= number_format((float) $l['quote_amount']) ?><?php else: ?>—<?php endif ?></td>
    <td style="min-width:200px;max-width:260px"><?php if ($lc = $last[$l['id']] ?? null): $lt = strtotime($lc['created_at']); ?><div class="text-nowrap"><i class="bi bi-<?= ['call' => 'telephone', 'whatsapp' => 'whatsapp', 'email' => 'envelope', 'meeting' => 'people', 'note' => 'chat-left-text'][$lc['kind']] ?? 'dot' ?>"></i> <?= date('Y-m-d', $lt) === $today ? 'Today' : date('d M', $lt) ?></div><div class="text-body-secondary text-truncate" title="<?= esc($lc['text']) ?>"><?= esc(strtok($lc['text'], "\n")) ?></div><?php else: ?><span class="text-body-secondary">Not yet</span><?php endif ?></td>
    <td class="text-nowrap <?= $fu && $fu < $today && ! in_array($l['stage'], ['won', 'lost'], true) ? 'text-danger fw-semibold' : ($fu === $today ? 'text-warning-emphasis fw-semibold' : '') ?>"><?= $fu ? ($fu === $today ? 'Today' : date('d M Y', strtotime($fu))) : '—' ?></td>
</tr>
<?php endforeach ?>
<?php if (! $leads): ?><tr><td colspan="10" class="text-center text-body-secondary py-4">No leads here. Leads from your Facebook / Instagram ads and the website demo form appear by themselves.</td></tr><?php endif ?>
</tbody></table></div></div>
<?= $this->endSection() ?>
