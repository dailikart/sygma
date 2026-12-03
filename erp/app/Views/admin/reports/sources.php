<?= $this->extend('admin/layout') ?>
<?= $this->section('title') ?>Lead Sources &amp; Ads<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?= view('admin/reports/_head', ['from' => $from, 'to' => $to, 'extra' => '<div class="btn-group btn-group-sm"><a class="btn ' . ($by === 'source' ? 'btn-primary' : 'btn-outline-primary') . '" href="?' . esc(http_build_query(['from' => $from, 'to' => $to, 'by' => 'source'])) . '">By source</a><a class="btn ' . ($by === 'campaign' ? 'btn-primary' : 'btn-outline-primary') . '" href="?' . esc(http_build_query(['from' => $from, 'to' => $to, 'by' => 'campaign'])) . '">By ad / campaign</a></div>']) ?>
<?php $tot = ['leads' => 0, 'quoted' => 0, 'won' => 0, 'lost' => 0, 'sales' => 0.0]; foreach ($rows as $r) { foreach ($tot as $k => $v) { $tot[$k] += $r[$k]; } } ?>
<div class="row g-3 mb-3">
    <?php foreach ([['Leads', $tot['leads']], ['Quoted', $tot['quoted']], ['Won', $tot['won']], ['Conversion', $tot['leads'] ? round($tot['won'] * 100 / $tot['leads'], 1) . '%' : '—'], ['Sales from these leads', money($tot['sales'])]] as [$t, $v]): ?>
    <div class="col-6 col-md"><div class="card card-body stat-card"><div class="small text-muted"><?= $t ?></div><div class="value"><?= $v ?></div></div></div>
    <?php endforeach ?>
</div>
<div class="card"><div class="table-responsive"><table class="table table-sm table-hover mb-0">
    <thead><tr><th><?= $by === 'campaign' ? 'Ad / campaign' : 'Source' ?></th><th class="text-end">Leads</th><th class="text-end">Quoted</th><th class="text-end">Won</th><th class="text-end">Lost</th><th style="min-width:160px">Conversion</th><th class="text-end">Sales</th></tr></thead><tbody>
    <?php foreach ($rows as $r): $pc = $r['leads'] ? round($r['won'] * 100 / $r['leads'], 1) : 0; ?>
    <tr><td><a href="<?= site_url('admin/leads?q=' . rawurlencode($by === 'source' ? $r['key'] : '')) ?>" class="text-decoration-none"><?= esc($r['key']) ?></a></td><td class="text-end"><?= $r['leads'] ?></td><td class="text-end"><?= $r['quoted'] ?></td><td class="text-end fw-semibold"><?= $r['won'] ?></td><td class="text-end text-muted"><?= $r['lost'] ?></td>
        <td><div class="d-flex align-items-center gap-2"><div class="progress flex-grow-1" style="height:8px"><div class="progress-bar" style="width:<?= min(100, $pc) ?>%;background:var(--brand)"></div></div><span class="small"><?= $pc ?>%</span></div></td>
        <td class="text-end"><?= money($r['sales']) ?></td></tr>
    <?php endforeach ?>
    <?php if (! $rows): ?><tr><td colspan="7" class="text-center text-muted py-4">No leads in this period.</td></tr><?php endif ?>
</tbody></table></div></div>
<p class="small text-muted mt-2">Won = converted to a customer (or marked confirmed). Sales = invoices of those customers. Ad / campaign names come from Facebook / Instagram lead ads, WhatsApp ads and Google Ads automatically.</p>
<?= $this->endSection() ?>
