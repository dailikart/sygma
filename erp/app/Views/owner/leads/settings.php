<?= $this->extend('owner/layout') ?>
<?= $this->section('content') ?>
<h1 class="h4 mb-3"><a href="<?= site_url('owner/leads') ?>" class="text-decoration-none">Leads</a> › Meta ads setup</h1>
<div class="row g-3">
<div class="col-lg-7">
<form method="post" class="card"><div class="card-body"><?= csrf_field() ?>
    <?php if (! empty($msg)): ?><div class="alert alert-success py-2"><?= esc($msg) ?></div><?php endif ?>
    <?php if (! empty($err)): ?><div class="alert alert-danger py-2"><?= esc($err) ?></div><?php endif ?>
    <h2 class="h6">Your Meta app (one app for you and all client companies)</h2>
    <div class="row g-2 mb-2">
        <div class="col-md-6"><label class="form-label small">App ID</label><input name="metaAppId" class="form-control form-control-sm" value="<?= esc($appId) ?>" placeholder="e.g. 4666456356965019"></div>
        <div class="col-md-6"><label class="form-label small">Login configuration ID <span class="text-muted">(optional)</span></label><input name="metaConfigId" class="form-control form-control-sm" value="<?= esc($configId) ?>" placeholder="Facebook Login for Business → Configurations"></div>
    </div>
    <div class="mb-2"><label class="form-label small">System user access token (WhatsApp) <?= $hasSystem ? '<span class="badge text-bg-success">saved</span>' : '' ?></label>
        <input name="metaSystemToken" class="form-control form-control-sm" autocomplete="off" placeholder="<?= $hasSystem ? 'leave blank to keep' : 'Business settings → System users → Generate token (whatsapp_business_messaging, whatsapp_business_management)' ?>">
        <div class="form-text">Used for client WhatsApp numbers shared with your business as partner, so clients never handle tokens.</div></div>
    <div class="mb-3"><label class="form-label small">Valid OAuth Redirect URI (add in Meta: Facebook Login for Business → Settings)</label><input class="form-control form-control-sm font-monospace" readonly value="<?= esc($redirect) ?>" onclick="this.select()"></div>
    <hr>
    <h2 class="h6">Facebook / Instagram Lead Ads → owner Leads</h2>
    <div class="mb-2"><label class="form-label small">Callback URL (copy into Meta)</label><input class="form-control form-control-sm font-monospace" readonly value="<?= esc($hook) ?>" onclick="this.select()"></div>
    <div class="mb-2"><label class="form-label small">Verify token (copy into Meta)</label><div class="input-group input-group-sm"><input class="form-control font-monospace" readonly value="<?= esc($verify) ?>" onclick="this.select()">
        <label class="input-group-text"><input type="checkbox" name="new_verify" value="1" class="form-check-input me-1"> new token</label></div></div>
    <div class="mb-2"><label class="form-label small">App secret <?= $hasSecret ? '<span class="badge text-bg-success">saved</span>' : '<span class="badge text-bg-warning">needed</span>' ?></label>
        <input name="metaAppSecret" class="form-control form-control-sm" autocomplete="off" placeholder="<?= $hasSecret ? 'leave blank to keep' : 'Meta app → Settings → Basic → App secret' ?>"></div>
    <div class="mb-2"><label class="form-label small">Page access token <?= $hasToken ? '<span class="badge text-bg-success">saved</span>' : '<span class="badge text-bg-warning">needed</span>' ?></label>
        <input name="metaPageToken" class="form-control form-control-sm" autocomplete="off" placeholder="<?= $hasToken ? 'leave blank to keep' : 'long-lived Page token with leads_retrieval' ?>"></div>
    <div class="mb-3"><label class="form-label small">Graph API address</label><input name="metaGraphUrl" class="form-control form-control-sm" value="<?= esc($graph) ?>"></div>
    <button class="btn btn-primary btn-sm">Save</button>
</div></form>
</div>
<div class="col-lg-5">
<div class="card mb-3"><div class="card-body small">
    <div class="d-flex align-items-center mb-2"><h2 class="h6 mb-0 me-auto">Connected Facebook Pages</h2>
        <?php if ($ready && ! $hasToken): ?><a class="btn btn-sm btn-primary" href="<?= site_url('owner/meta/connect') ?>" title="Only for YOUR own Page (your leads). Clients connect theirs in their own ERP."><i class="bi bi-facebook"></i> Connect your own Page</a><?php endif ?></div>
    <?php if ($hasToken): ?><p class="text-muted mb-2">Your own Page is connected with the Page access token on the left; its leads come to your Leads.</p><?php endif ?>
    <?php foreach ($pages as $pg): ?>
    <div class="d-flex align-items-center gap-2 border-bottom py-1"><div class="flex-grow-1"><b><?= esc((string) $pg['page_name']) ?></b> <span class="text-muted"><?= esc($pg['page_id']) ?></span>
        <div class="text-muted">→ <?= $pg['company_id'] ? esc((string) $pg['company']) : 'Your Leads' ?> · <?= (int) $pg['leads'] ?> leads<?= $pg['last_lead_at'] ? ', last ' . date('d M H:i', strtotime($pg['last_lead_at'])) : '' ?></div>
        <?php if ($pg['last_error']): ?><div class="text-danger"><?= esc($pg['last_error']) ?></div><?php endif ?></div>
        <form method="post" action="<?= site_url('owner/meta/' . $pg['id'] . '/disconnect') ?>"><?= csrf_field() ?><button class="btn btn-sm btn-link text-danger p-0" data-confirm="Disconnect <?= esc((string) $pg['page_name']) ?>?">Disconnect</button></form></div>
    <?php endforeach ?>
    <?php if (! $pages): ?><p class="text-muted mb-0">None yet. <?= $ready ? 'Client companies connect theirs in their ERP: Settings → Facebook / Instagram Lead Ads → Connect Facebook.' : 'Enter the App ID and App secret to switch on "Connect Facebook" for you and your clients.' ?></p><?php endif ?>
</div></div>
<div class="card mb-3"><div class="card-body small">
    <h2 class="h6">Connected WhatsApp numbers</h2>
    <?php foreach ($numbers as $n): ?><div class="border-bottom py-1"><b><?= esc((string) $n['display_phone']) ?></b> <?= esc((string) $n['verified_name']) ?> → <?= esc((string) ($n['company'] ?? '—')) ?><div class="text-muted">last message <?= $n['last_in_at'] ? date('d M H:i', strtotime($n['last_in_at'])) : 'none yet' ?></div></div><?php endforeach ?>
    <?php if (! $numbers): ?><p class="text-muted mb-0">None yet. Companies connect theirs in Settings → WhatsApp Cloud API (Meta). The webhook is the same Callback URL and Verify token (Meta app → WhatsApp → Configuration, field <b>messages</b>).</p><?php endif ?>
</div></div>
<div class="card"><div class="card-body small">
    <h2 class="h6">How to connect (once)</h2>
    <ol class="ps-3 mb-3">
        <li>developers.facebook.com → your app (Business type) → add <b>Webhooks</b>.</li>
        <li>Choose <b>Page</b> → <b>Subscribe to this object</b>: paste the Callback URL and Verify token above → <b>Verify and save</b>. Then subscribe to the field <b>leadgen</b>.</li>
        <li>App → Settings → Basic: copy the <b>App secret</b> here.</li>
        <li>Graph API Explorer: get a <b>Page access token</b> for your Sygma page with <i>leads_retrieval, pages_manage_metadata, pages_show_list</i>, make it long-lived and paste it here.</li>
        <li>Subscribe the page to the app (Explorer: <code>POST /{page-id}/subscribed_apps?subscribed_fields=leadgen</code>).</li>
        <li>Test with Meta's <b>Lead Ads Testing Tool</b>: the lead appears in Leads within seconds.</li>
    </ol>
    <h2 class="h6">Website demo form</h2>
    <p class="mb-0">"Book a demo" and "Call me back" on the website are added here by themselves (and still emailed to you).</p>
</div></div></div>
</div>
<?= $this->endSection() ?>
