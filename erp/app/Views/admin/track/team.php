<?= $this->extend('admin/layout') ?>
<?= $this->section('title') ?>My Team<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php $ago = static function (?string $t): string { if (! $t) { return ''; } $m = (int) floor((time() - strtotime($t)) / 60); return $m < 1 ? 'just now' : ($m < 60 ? $m . ' min ago' : date('h:i A', strtotime($t))); }; ?>
<form method="get" class="d-flex flex-wrap gap-2 align-items-end mb-3">
    <div><label class="form-label small mb-0">Date</label><input type="date" name="date" value="<?= esc($date) ?>" max="<?= date('Y-m-d') ?>" class="form-control form-control-sm" onchange="this.form.submit()"></div>
    <a href="<?= site_url('admin/map') ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-map"></i> Team map</a>
</form>
<?php $out = count(array_filter($rows, static fn ($x) => $x['day'])); $kmAll = array_sum(array_map(static fn ($x) => (float) ($x['day']['km'] ?? 0), $rows)); ?>
<p class="small text-muted"><?= $out ?> of <?= count($rows) ?> field staff tracked<?= $date === date('Y-m-d') ? ' today' : ' on ' . date('d-m-Y', strtotime($date)) ?> · <?= number_format($kmAll, 1) ?> km in all.</p>
<div class="row g-2">
<?php foreach ($rows as $x): $d = $x['day']; $on = $d && $d['status'] === 'on' && $date === date('Y-m-d'); ?>
    <div class="col-md-6 col-xl-4">
        <a class="card h-100 text-decoration-none text-body" href="<?= site_url('admin/track/day?' . http_build_query(['user' => $x['id'], 'date' => $date])) ?>">
        <div class="card-body d-flex align-items-center gap-3">
            <div class="rounded-circle d-flex align-items-center justify-content-center fw-bold text-white flex-shrink-0" style="width:44px;height:44px;background:<?= $on ? '#16a34a' : ($d ? 'var(--brand)' : '#9ca3af') ?>"><?= esc(strtoupper(mb_substr($x['name'], 0, 1))) ?></div>
            <div class="flex-grow-1 min-w-0">
                <div class="fw-semibold text-truncate"><?= esc($x['name']) ?></div>
                <div class="small <?= $on ? 'text-success' : 'text-muted' ?>">
                    <?php if ($on): ?><i class="bi bi-broadcast"></i> On route since <?= date('h:i A', strtotime((string) $d['started_at'])) ?> · seen <?= $ago($d['last_at']) ?>
                    <?php elseif ($d): ?>Day <?= $d['status'] === 'ended' ? 'ended ' . date('h:i A', strtotime((string) $d['ended_at'])) : 'not ended' ?>
                    <?php else: ?>Not started<?php endif ?>
                </div>
            </div>
            <?php if ($d): ?><div class="text-end"><div class="fs-5 fw-bold"><?= number_format((float) $d['km'], 1) ?></div><div class="small text-muted">km</div></div><?php endif ?>
        </div></a>
    </div>
<?php endforeach ?>
<?php if (! $rows): ?><div class="text-muted">No field staff yet. People with "Map & routes: own" access (sales, survey, delivery, installation, service) show here.</div><?php endif ?>
</div>
<form method="post" action="<?= site_url('admin/track/settings') ?>" class="d-flex flex-wrap gap-2 align-items-center mt-4 small no-print">
    <?= csrf_field() ?>
    <span class="text-muted">A stop is staying in one place for</span>
    <input type="number" name="stop_min" min="3" max="60" value="<?= $stopMin ?>" class="form-control form-control-sm" style="width:80px"> <span class="text-muted">minutes or more.</span>
    <button class="btn btn-sm btn-outline-secondary">Save</button>
</form>
<?= $this->endSection() ?>
