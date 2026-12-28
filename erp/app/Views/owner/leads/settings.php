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
        <?php if ($ready): ?><a class="btn btn-sm btn-primary" href="<?= site_url('owner/meta/connect') ?>" title="Only for YOUR own Page (your leads). Gives a token that does not expire. Clients connect theirs in their own ERP."><i class="bi bi-facebook"></i> <?= $hasToken || $ownPages ? 'Reconnect' : 'Connect' ?> your own Page</a><?php endif ?></div>
    <?php if ($tokenBad): ?><div class="alert alert-warning py-2 small"><i class="bi bi-exclamation-triangle"></i> Leads are coming in without name and phone: the Page access token is missing or has stopped working (a token copied from Graph API Explorer lasts only an hour). Click <b>Reconnect your own Page</b>, log in with Facebook and tick your Page: Sygma then keeps a token that does not expire. Afterwards click <b>Fetch leads from Meta now</b>: leads that came in with only a Lead ID get their name and phone filled in.</div><?php endif ?>
    <?php if ($hasToken): ?><p class="text-muted mb-2">Your own Page is connected with the Page access token on the left; its leads come to your Leads.</p><?php endif ?>
    <?php foreach ($pages as $pg): ?>
    <div class="d-flex align-items-center gap-2 border-bottom py-1"><div class="flex-grow-1"><b><?= esc((string) $pg['page_name']) ?></b> <span class="text-muted"><?= esc($pg['page_id']) ?></span>
        <div class="text-muted">→ <?= $pg['company_id'] ? esc((string) $pg['company']) : 'Your Leads' ?> · <?= (int) $pg['leads'] ?> leads<?= $pg['last_lead_at'] ? ', last ' . date('d M H:i', strtotime($pg['last_lead_at'])) : '' ?> · <?= ! empty($pg['ig_id']) ? '<i class="bi bi-instagram"></i> ' . esc('@' . ($pg['ig_username'] ?: $pg['ig_id'])) : 'no Instagram linked' ?></div>
        <?php if ($pg['last_error']): ?><div class="text-danger"><?= esc($pg['last_error']) ?></div><?php endif ?>
        <?php if (! empty($pg['is_demo'])): ?><div class="text-danger"><i class="bi bi-exclamation-triangle"></i> <?= esc((string) $pg['company']) ?> is a demo company: its data is reset every night, so these leads would be lost. Disconnect, then subscribe the Page again for your own Leads (step 6 below) or connect it from the right company.</div><?php endif ?></div>
        <form method="post" action="<?= site_url('owner/meta/' . $pg['id'] . '/disconnect') ?>"><?= csrf_field() ?><button class="btn btn-sm btn-link text-danger p-0" data-confirm="Disconnect <?= esc((string) $pg['page_name']) ?>?">Disconnect</button></form></div>
    <?php endforeach ?>
    <?php if (! $pages): ?><p class="text-muted mb-0">None yet. <?= $ready ? 'Client companies connect theirs in their ERP: Settings → Facebook / Instagram Lead Ads → Connect Facebook.' : 'Enter the App ID and App secret to switch on "Connect Facebook" for you and your clients.' ?></p><?php endif ?>
</div></div>
<div class="card mb-3"><div class="card-body small">
    <form method="post" action="<?= site_url('owner/leads/meta-pull') ?>" class="mb-2"><?= csrf_field() ?><button class="btn btn-sm btn-success"><i class="bi bi-cloud-download"></i> Fetch leads from Meta now</button></form>
    <p class="text-muted mb-2">Reads every lead form of your Page (last 30 days), adds the leads that are missing, and re-connects the Page to the app. Runs by itself every 15 minutes too.<?php if ($pullLast = \App\Libraries\OwnerLeads::get('metaPullLast')): ?><br><b>Last check:</b> <?= esc($pullLast) ?><?php endif ?></p>
    <h2 class="h6">Last calls from Meta</h2>
    <?php foreach ($hookLog as $h): ?><div class="border-bottom py-1"><span class="text-muted"><?= date('d M H:i', strtotime((string) $h['at'])) ?></span> <?= esc((string) $h['what']) ?></div><?php endforeach ?>
    <?php if (! $hookLog): ?><p class="text-muted mb-0"><i class="bi bi-exclamation-circle"></i> Meta has not called Sygma yet. If you have leads in Meta but none here: check the app is <b>Published</b> (Live), the Page is subscribed (step 6 below) and the webhook field <b>leadgen</b> is on. Then send a test lead (step 7).</p><?php endif ?>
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
        <li>App → Settings → Basic: copy the <b>App secret</b> here. Fill in the Privacy policy URL, User data deletion URL, app icon and category there too.</li>
        <li><b>Publish the app</b> (left menu → Publish, so it shows <b>Published</b>). While it is in Development mode Meta sends only test leads, never leads from real people.</li>
        <li>Graph API Explorer: get a <b>Page access token</b> for your Sygma page with <i>leads_retrieval, pages_manage_metadata, pages_show_list</i>, make it long-lived and paste it here.</li>
        <li>Subscribe the page to the app (Explorer: <code>POST /{page-id}/subscribed_apps?subscribed_fields=leadgen</code>). The Page must not be listed above under a client or demo company, or its leads go there.</li>
        <li>Test with Meta's <b>Lead Ads Testing Tool</b>: the lead appears in Leads within seconds and under "Last calls from Meta".</li>
    </ol>
    <p class="text-muted">If someone customised <b>Leads access</b> (Business settings → Integrations → Leads access), assign this app as a CRM for the Page there, or Meta will not give it the leads.</p>
    </ol>
    <h2 class="h6">Website demo form</h2>
    <p class="mb-0">"Book a demo" and "Call me back" on the website are added here by themselves (and still emailed to you).</p>
</div></div></div>
</div>
<?= $this->endSection() ?>
