<?php /* $events from Timeline::build() */ $kinds = ['all' => 'All', 'chat' => 'Chats', 'followup' => 'Follow-ups', 'quote' => 'Quotes', 'opened' => 'Opened', 'message' => 'Sent', 'invoice' => 'Billing', 'project' => 'Project', 'service' => 'Service', 'visit' => 'Visits']; ?>
<div class="card mb-3" id="timeline"><div class="card-header bg-white d-flex flex-wrap align-items-center gap-2"><span class="fw-semibold"><i class="bi bi-clock-history"></i> Customer timeline</span>
    <span class="small text-muted">every touchpoint, newest first</span>
    <div class="ms-auto d-flex flex-wrap gap-1"><?php foreach ($kinds as $k => $t): ?><button type="button" class="btn btn-sm <?= $k === 'all' ? 'btn-primary' : 'btn-outline-primary' ?> py-0 tl-f" data-k="<?= $k ?>"><?= $t ?></button><?php endforeach ?></div></div>
<ul class="list-group list-group-flush small" style="max-height:520px;overflow-y:auto">
<?php foreach ($events as $e): $k = in_array($e['kind'], ['payment'], true) ? 'invoice' : ($e['kind'] === 'lead' ? 'followup' : $e['kind']); ?>
    <li class="list-group-item d-flex gap-2 tl-i" data-k="<?= $k ?>"><i class="bi <?= $e['icon'] ?> text-muted mt-1"></i><div class="flex-grow-1">
        <div class="d-flex flex-wrap gap-2"><?php if ($e['link']): ?><a href="<?= site_url($e['link']) ?>" class="fw-semibold text-decoration-none"><?= esc($e['title']) ?></a><?php else: ?><span class="fw-semibold"><?= esc($e['title']) ?></span><?php endif ?>
            <span class="text-muted ms-auto text-nowrap"><?= $e['who'] ? esc($e['who']) . ' · ' : '' ?><?= fdate($e['at'], true) ?></span></div>
        <?php if ($e['detail'] !== ''): ?><div class="text-body-secondary" style="white-space:pre-line"><?= esc(mb_strimwidth($e['detail'], 0, 400, '…')) ?></div><?php endif ?></div></li>
<?php endforeach ?>
<?php if (! $events): ?><li class="list-group-item text-muted">Nothing yet.</li><?php endif ?>
</ul></div>
<script>
document.querySelectorAll('.tl-f').forEach(b => b.addEventListener('click', () => {
  document.querySelectorAll('.tl-f').forEach(x => { x.classList.toggle('btn-primary', x === b); x.classList.toggle('btn-outline-primary', x !== b); });
  document.querySelectorAll('.tl-i').forEach(li => li.classList.toggle('d-none', b.dataset.k !== 'all' && li.dataset.k !== b.dataset.k));
}));
</script>
