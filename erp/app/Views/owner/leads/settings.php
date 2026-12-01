<?= $this->extend('owner/layout') ?>
<?= $this->section('content') ?>
<h1 class="h4 mb-3"><a href="<?= site_url('owner/leads') ?>" class="text-decoration-none">Leads</a> › Meta ads setup</h1>
<div class="row g-3">
<div class="col-lg-7">
<form method="post" class="card"><div class="card-body"><?= csrf_field() ?>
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
<div class="col-lg-5"><div class="card"><div class="card-body small">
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
