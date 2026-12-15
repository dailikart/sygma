<?= $this->extend('admin/layout') ?>
<?= $this->section('title') ?>Lead messages to send<?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
    <?php if ($manage): ?>
    <form method="get" class="d-flex gap-1 align-items-center"><label class="small text-muted text-nowrap">Leads of</label>
        <select name="who" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="all"<?= $who === 'all' ? ' selected' : '' ?>>Everyone</option>
            <option value="me"<?= $who === 'me' ? ' selected' : '' ?>>Me</option>
            <option value="none"<?= $who === 'none' ? ' selected' : '' ?>>Not assigned</option>
            <?php foreach ($staff as $id => $n): ?><option value="<?= $id ?>"<?= $who === (string) $id ? ' selected' : '' ?>><?= esc($n) ?></option><?php endforeach ?>
        </select></form>
    <a href="<?= site_url('admin/leads/messages/setup') ?>" class="btn btn-sm btn-outline-primary ms-auto"><i class="bi bi-gear"></i> Set up the messages</a>
    <?php endif ?>
</div>

<?php if (! $on): ?>
<div class="alert alert-info">The lead message series is <b>off</b>.
    <?= $manage ? 'Open <a href="' . site_url('admin/leads/messages/setup') . '">Set up the messages</a>, check the texts and switch it on.' : 'Ask your sales head to switch it on.' ?></div>
<?php elseif (! $rows): ?>
<div class="alert alert-success"><i class="bi bi-check2-circle"></i> No messages to send right now. New leads get their messages here on day <?= esc(implode(', ', array_unique(array_map(static fn ($s) => (int) $s['day_no'], $steps)))) ?>.</div>
<?php else: ?>
<p class="small text-muted">Tap <b>WhatsApp</b>: WhatsApp opens with the message typed in for that lead – press send. <b>With picture</b> (on the phone) sends the picture with the text: choose WhatsApp, then the customer. Each lead gets one message at a time.</p>
<div class="card"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr class="small text-muted"><th>Lead</th><th>Message</th><th>Due</th><?php if ($manage): ?><th>Assigned</th><?php endif ?><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $lead = $r['lead']; $step = $r['step']; ?>
    <tr>
        <td><a href="<?= site_url('admin/leads/' . $lead['id']) ?>" class="fw-semibold"><?= esc($lead['name']) ?></a><div class="small text-muted"><?= esc($lead['phone']) ?><?= $lead['city'] ? ' · ' . esc($lead['city']) : '' ?></div></td>
        <td><span class="badge text-bg-light border">Day <?= (int) $step['day_no'] ?></span> <?= esc($step['title']) ?><?= $step['image_path'] ? ' <i class="bi bi-image text-muted" title="With a picture"></i>' : '' ?>
            <details class="small text-muted"><summary>See text</summary><div style="white-space:pre-wrap"><?= esc($r['text']) ?></div></details></td>
        <td class="small text-nowrap<?= $r['due'] < date('Y-m-d') ? ' text-danger' : '' ?>"><?= $r['due'] === date('Y-m-d') ? 'Today' : fdate($r['due']) ?></td>
        <?php if ($manage): ?><td class="small"><?= $lead['assigned_to'] ? esc(user_name($lead['assigned_to'])) : '<span class="text-muted">—</span>' ?></td><?php endif ?>
        <td><?= view('admin/leads/_series_send', ['lead' => $lead, 'step' => $step, 'text' => $r['text']]) ?></td>
    </tr>
    <?php endforeach ?>
    </tbody></table></div></div>
<?php endif ?>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?><?= view('admin/leads/_series_js') ?><?= $this->endSection() ?>
