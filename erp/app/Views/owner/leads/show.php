<?= $this->extend('owner/layout') ?>
<?= $this->section('content') ?>
<?php use App\Libraries\OwnerLeads as L; $S = L::STAGES;
$v = static fn ($k) => esc((string) old($k, $l[$k] ?? ''));
$icons = ['created' => 'stars', 'enquiry' => 'arrow-repeat', 'stage' => 'flag', 'demo' => 'display', 'quote' => 'receipt', 'call' => 'telephone', 'whatsapp' => 'whatsapp', 'email' => 'envelope', 'meeting' => 'people', 'note' => 'chat-left-text', 'company' => 'building-check'];
$closed = in_array($l['stage'], ['won', 'lost'], true); ?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0 me-auto"><a href="<?= site_url('owner/leads') ?>" class="text-decoration-none">Leads</a> › <?= esc($l['name']) ?>
        <span class="badge text-bg-<?= $S[$l['stage']][1] ?> align-middle fs-6"><?= esc($S[$l['stage']][0]) ?></span></h1>
    <?php if ($l['phone']): ?><a class="btn btn-sm btn-outline-secondary" href="tel:<?= esc($l['phone']) ?>"><i class="bi bi-telephone"></i> <?= esc($l['phone']) ?></a>
    <a class="btn btn-sm btn-outline-success" target="_blank" href="https://wa.me/91<?= esc($l['phone']) ?>?text=<?= rawurlencode('Hi ' . $l['name'] . ', thank you for your interest in Sygma Solar Suite.') ?>"><i class="bi bi-whatsapp"></i> WhatsApp</a>
    <form method="post" action="<?= site_url('owner/leads/' . $l['id'] . '/demo-details') ?>" target="_blank" class="d-inline" onsubmit="setTimeout(function(){location.reload()},1500)"><?= csrf_field() ?>
        <button class="btn btn-sm btn-success" title="Opens WhatsApp with the demo login message (Free trial → Demo details message) and saves it in the history"><i class="bi bi-whatsapp"></i> Send demo details</button></form><?php endif ?>
    <?php if ($l['email']): ?><form method="post" action="<?= site_url('owner/leads/' . $l['id'] . '/demo-details') ?>" class="d-inline" onsubmit="return confirm('Email the demo details to <?= esc($l['email'], 'js') ?>?')"><?= csrf_field() ?><input type="hidden" name="via" value="email">
        <button class="btn btn-sm btn-outline-success" title="Emails the demo login message to the lead right now and saves it in the history"><i class="bi bi-envelope"></i> Email demo details</button></form><?php endif ?>
    <?php if ($company): ?><a class="btn btn-sm btn-success" href="<?= site_url('owner/companies/' . $company['id']) ?>"><i class="bi bi-building-check"></i> Company: <?= esc($company['name']) ?></a>
    <?php elseif ($l['stage'] !== 'lost'): ?><a class="btn btn-sm btn-success" href="<?= site_url('owner/companies/new?lead=' . $l['id']) ?>"><i class="bi bi-building-add"></i> Won – create company</a><?php endif ?>
</div>
<?php if (! $closed): ?>
<form method="post" action="<?= site_url('owner/leads/' . $l['id']) ?>" class="d-flex flex-wrap gap-2 mb-3"><?= csrf_field() ?>
    <span class="small text-body-secondary align-self-center">Move to:</span>
    <?php foreach (['contacted', 'demo_scheduled', 'demo_given', 'quotation_sent', 'negotiation'] as $k): if ($k === $l['stage']) continue; ?>
    <button name="stage" value="<?= $k ?>" class="btn btn-sm btn-outline-<?= $S[$k][1] ?>"><?= esc($S[$k][0]) ?></button>
    <?php endforeach ?>
</form>
<?php endif ?>
<div class="row g-3">
<div class="col-lg-7">
<form method="post" action="<?= site_url('owner/leads/' . $l['id']) ?>" autocomplete="off"><?= csrf_field() ?>
<div class="card mb-3"><div class="card-body">
    <h2 class="h6">Contact</h2>
    <div class="row g-2">
        <div class="col-md-6"><label class="form-label small">Name</label><input name="name" class="form-control form-control-sm" value="<?= $v('name') ?>"></div>
        <div class="col-md-6"><label class="form-label small">Solar company</label><input name="company_name" class="form-control form-control-sm" value="<?= $v('company_name') ?>"></div>
        <div class="col-md-4"><label class="form-label small">Phone</label><input name="phone" class="form-control form-control-sm" value="<?= $v('phone') ?>"></div>
        <div class="col-md-8"><label class="form-label small">Email</label><input type="email" name="email" class="form-control form-control-sm" value="<?= $v('email') ?>"></div>
        <div class="col-md-4"><label class="form-label small">City</label><input name="city" class="form-control form-control-sm" value="<?= $v('city') ?>"></div>
        <div class="col-md-4"><label class="form-label small">State</label><input name="state" class="form-control form-control-sm" value="<?= $v('state') ?>"></div>
        <div class="col-md-4"><label class="form-label small">Source</label><div class="form-control-plaintext form-control-sm"><?= esc(L::SOURCES[$l['source']] ?? $l['source']) ?></div></div>
        <div class="col-12"><label class="form-label small">Campaign / ad</label><input name="campaign" class="form-control form-control-sm" value="<?= $v('campaign') ?>"></div>
        <div class="col-12"><label class="form-label small">Interested in</label><input name="interest" class="form-control form-control-sm" value="<?= $v('interest') ?>"></div>
    </div>
</div></div>
<div class="card mb-3"><div class="card-body">
    <h2 class="h6">Stage &amp; follow-up</h2>
    <div class="row g-2">
        <div class="col-md-6"><label class="form-label small">Stage</label><select name="stage" class="form-select form-select-sm" id="stageSel">
            <?php foreach ($S as $k => [$lbl]): if ($k === 'won' && ! $l['company_id']) continue; ?><option value="<?= $k ?>" <?= old('stage', $l['stage']) === $k ? 'selected' : '' ?>><?= esc($lbl) ?></option><?php endforeach ?></select></div>
        <div class="col-md-6"><label class="form-label small">Next follow-up</label><input type="date" name="next_followup" class="form-control form-control-sm" value="<?= $v('next_followup') ?>"></div>
        <div class="col-12" id="lostBox"><label class="form-label small">Reason lost (needed for "Lost")</label><input name="lost_reason" class="form-control form-control-sm" value="<?= $v('lost_reason') ?>" placeholder="e.g. price, using other software, not now"></div>
    </div>
</div></div>
<div class="card mb-3"><div class="card-body">
    <h2 class="h6">Demo</h2>
    <div class="row g-2">
        <div class="col-md-6"><label class="form-label small">Demo date &amp; time</label><input type="datetime-local" name="demo_at" class="form-control form-control-sm" value="<?= $l['demo_at'] ? date('Y-m-d\TH:i', strtotime($l['demo_at'])) : '' ?>"></div>
        <div class="col-md-6 small align-self-end pb-1"><?= $l['demo_given_at'] ? '<i class="bi bi-check-circle text-success"></i> Demo given on ' . date('d M Y', strtotime($l['demo_given_at'])) : 'Use "Demo given" above after the demo.' ?></div>
    </div>
</div></div>
<div class="card mb-3"><div class="card-body">
    <label class="form-label small">Notes</label><textarea name="notes" rows="3" class="form-control form-control-sm"><?= $v('notes') ?></textarea>
</div></div>
<button class="btn btn-primary">Save</button>
</form>
<?php if (! $l['company_id']): ?>
<form method="post" action="<?= site_url('owner/leads/' . $l['id'] . '/delete') ?>" class="mt-3"><?= csrf_field() ?><button class="btn btn-sm btn-link text-danger p-0" data-confirm="Delete this lead and its history?">Delete lead</button></form>
<?php endif ?>
</div>
<div class="col-lg-5">
<div class="card mb-3"><div class="card-body">
    <div class="d-flex align-items-center mb-2"><h2 class="h6 mb-0 me-auto">Quotations</h2><a class="btn btn-sm btn-primary" href="<?= site_url('owner/quotes/new?lead=' . $l['id']) ?>"><i class="bi bi-plus-lg"></i> New quotation</a></div>
    <?php $qb = ['draft' => 'secondary', 'sent' => 'primary', 'accepted' => 'success', 'declined' => 'dark']; foreach ($quotes as $qt): ?>
    <a class="d-flex justify-content-between small py-1 border-bottom text-decoration-none" href="<?= site_url('owner/quotes/' . $qt['id']) ?>"><span><?= esc($qt['quote_no']) ?> · <?= esc((string) $qt['plan']) ?></span>
        <span>₹<?= number_format((float) $qt['total']) ?> <span class="badge text-bg-<?= $qb[$qt['status']] ?? 'secondary' ?>"><?= ucfirst($qt['status']) ?></span><?= $qt['viewed_at'] ? ' <i class="bi bi-eye text-muted" title="Opened"></i>' : '' ?></span></a>
    <?php endforeach ?>
    <?php if (! $quotes): ?><p class="small text-muted mb-0">No quotation yet. <b>New quotation</b> makes a PDF and a link to send on WhatsApp or email; the customer can accept it online.</p><?php endif ?>
</div></div>
<div class="card mb-3"><div class="card-body">
    <h2 class="h6">Add follow-up <small class="text-body-secondary fw-normal">a call or chat you had</small></h2>
    <form method="post" action="<?= site_url('owner/leads/' . $l['id'] . '/note') ?>"><?= csrf_field() ?>
        <div class="row g-2 mb-2">
            <div class="col-6"><label class="form-label small mb-0">Contacted on</label><input type="date" name="contacted_on" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" class="form-control form-control-sm"></div>
            <div class="col-6"><label class="form-label small mb-0">How</label><select name="kind" class="form-select form-select-sm"><?php foreach (['call' => 'Call', 'whatsapp' => 'WhatsApp', 'email' => 'Email', 'meeting' => 'Meeting', 'note' => 'Note only'] as $k => $t): ?><option value="<?= $k ?>"><?= $t ?></option><?php endforeach ?></select></div>
        </div>
        <label class="form-label small mb-0">What they said</label>
        <textarea name="text" rows="3" class="form-control form-control-sm mb-2" placeholder="e.g. Interested, wants 10 users. Asked for a demo next week."></textarea>
        <label class="form-label small mb-0">Next follow-up <span class="text-body-secondary">(when to call back)</span></label>
        <div class="d-flex flex-wrap gap-1 mb-2"><input type="date" name="next_followup" id="nfu" min="<?= date('Y-m-d') ?>" class="form-control form-control-sm" style="max-width:170px">
            <?php foreach (['Tomorrow' => '+1 day', '3 days' => '+3 days', '1 week' => '+7 days', '1 month' => '+1 month'] as $t => $d): ?><button type="button" class="btn btn-sm btn-outline-secondary" onclick="document.getElementById('nfu').value='<?= date('Y-m-d', strtotime($d)) ?>'"><?= $t ?></button><?php endforeach ?></div>
        <button class="btn btn-sm btn-primary">Save follow-up</button>
    </form>
</div></div>
<div class="card"><div class="card-body">
    <h2 class="h6">History</h2>
    <?php foreach ($notes as $n): ?>
    <div class="d-flex gap-2 py-2 border-bottom small"><i class="bi bi-<?= $icons[$n['kind']] ?? 'dot' ?> text-body-secondary"></i>
        <div class="flex-grow-1"><div style="white-space:pre-line"><?= esc($n['text']) ?></div>
        <div class="text-body-secondary"><?= date('d M Y, h:i A', strtotime($n['created_at'])) ?><?= $n['owner_name'] ? ' · ' . esc($n['owner_name']) : '' ?></div></div></div>
    <?php endforeach ?>
    <?php if (! $notes): ?><p class="small text-body-secondary mb-0">Nothing yet.</p><?php endif ?>
</div></div>
</div>
</div>
<?= $this->endSection() ?>
