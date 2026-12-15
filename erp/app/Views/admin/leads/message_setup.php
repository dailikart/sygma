<?= $this->extend('admin/layout') ?>
<?= $this->section('title') ?>Lead message series<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php
$fill = static fn (string $m) => \App\Libraries\LeadSeries::text(['message' => $m], $sample);
$e = $edit ?? ['id' => null, 'day_no' => '', 'title' => '', 'message' => '', 'image_path' => null, 'is_active' => 1];
?>
<div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
    <form method="post" action="<?= site_url('admin/leads/messages/toggle') ?>" class="d-flex gap-2 align-items-center"><?= csrf_field() ?>
        <?php if ($since): ?>
            <span class="badge text-bg-success fs-6"><i class="bi bi-check2-circle"></i> On</span><span class="small text-muted">since <?= date('d-m-Y H:i', strtotime($since)) ?> · leads added from then on get these messages</span>
            <button class="btn btn-sm btn-outline-danger" name="on" value="0" data-confirm="Switch the lead message series off?">Switch off</button>
        <?php else: ?>
            <span class="badge text-bg-secondary fs-6">Off</span>
            <button class="btn btn-sm btn-success" name="on" value="1"><i class="bi bi-play-fill"></i> Switch on</button>
            <span class="small text-muted">Leads added from now on get the messages below. Older leads are not messaged.</span>
        <?php endif ?>
    </form>
    <a href="<?= site_url('admin/leads/messages') ?>" class="btn btn-sm btn-primary ms-auto"><i class="bi bi-whatsapp"></i> Messages to send</a>
</div>

<div class="alert alert-light border small mb-3"><i class="bi bi-info-circle"></i> Free: each message is sent from your staff's own WhatsApp in one tap (WhatsApp opens with the text typed in for that lead).
    Fully automatic sending needs the paid WhatsApp Business API with Meta-approved marketing templates (Meta charges per message), so it is not switched on.
    In the text, <code>{name}</code> = the lead's first name, <code>{company}</code> = your company name, <code>{phone}</code> = your company phone, <code>{kw}</code> and <code>{bill}</code> = the lead's kW and monthly bill.</div>

<div class="row g-3">
<div class="col-lg-7">
    <?php foreach ($steps as $s): ?>
    <div class="card mb-2<?= $s['is_active'] ? '' : ' opacity-50' ?>"><div class="card-body py-2">
        <div class="d-flex align-items-center gap-2">
            <span class="badge text-bg-primary">Day <?= (int) $s['day_no'] ?></span><b><?= esc($s['title']) ?></b><?= $s['is_active'] ? '' : ' <span class="badge text-bg-secondary">Not used</span>' ?>
            <a href="?edit=<?= $s['id'] ?>" class="btn btn-sm btn-outline-primary ms-auto">Edit</a>
            <form method="post" action="<?= site_url('admin/leads/messages/' . $s['id'] . '/delete') ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" data-confirm="Delete the message <?= esc($s['title']) ?>?"><i class="bi bi-trash"></i></button></form>
        </div>
        <div class="d-flex gap-2 mt-2">
            <?php if ($s['image_path']): ?><img src="<?= site_url('admin/leads/messages/' . $s['id'] . '/image') ?>" alt="" style="width:90px;height:90px;object-fit:cover" class="rounded border"><?php endif ?>
            <div class="small p-2 rounded flex-fill" style="white-space:pre-wrap;background:#dcf8c6;color:#111"><?= esc($fill($s['message'])) ?></div>
        </div>
    </div></div>
    <?php endforeach ?>
    <?php if (! $steps): ?><p class="text-muted">No messages yet. Add the first one.</p><?php endif ?>
    <p class="small text-muted">Preview with a sample lead "Karthik Raja".</p>
</div>
<div class="col-lg-5">
    <form method="post" enctype="multipart/form-data" action="<?= site_url('admin/leads/messages/save' . ($e['id'] ? '/' . $e['id'] : '')) ?>" class="card card-body" id="lmForm"><?= csrf_field() ?>
        <h3 class="h6"><?= $e['id'] ? 'Edit: ' . esc($e['title']) : 'Add a message' ?></h3>
        <div class="row g-2">
            <div class="col-4"><label class="form-label small">Day *</label><input type="number" min="0" max="365" name="day_no" class="form-control" value="<?= esc(old('day_no', (string) $e['day_no'])) ?>" required><div class="form-text">0 = the day the lead comes</div></div>
            <div class="col-8"><label class="form-label small">Title *</label><input name="title" maxlength="100" class="form-control" value="<?= esc(old('title', $e['title'])) ?>" required></div>
        </div>
        <label class="form-label small mt-2">Message *</label>
        <textarea name="message" rows="9" class="form-control" required><?= esc(old('message', $e['message'])) ?></textarea>
        <label class="form-label small mt-2">Picture (JPG / PNG / WEBP, up to 5 MB)</label>
        <input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="form-control">
        <?php if ($e['image_path']): ?><div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="remove_image" value="1" id="rmImg"><label class="form-check-label small" for="rmImg">Remove the picture</label></div><?php endif ?>
        <div class="form-check mt-2"><input type="hidden" name="is_active" value="0"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="lmAct"<?= old('is_active', (string) $e['is_active']) ? ' checked' : '' ?>><label class="form-check-label" for="lmAct">Use this message</label></div>
        <div class="d-flex gap-2 mt-3"><button class="btn btn-primary">Save message</button><?php if ($e['id']): ?><a href="<?= site_url('admin/leads/messages/setup') ?>" class="btn btn-outline-secondary">Cancel</a><?php endif ?></div>
    </form>
</div>
</div>
<?= $this->endSection() ?>
