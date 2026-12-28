<?= $this->extend('admin/layout') ?>
<?= $this->section('title') ?>Settings<?= $this->endSection() ?>
<?= $this->section('content') ?>
<form method="post" action="<?= site_url('admin/settings') ?>" style="max-width:900px" autocomplete="off" enctype="multipart/form-data">
<?= csrf_field() ?>
<?php $copy = static fn (string $id, string $val) => '<div class="input-group input-group-sm mt-1" style="max-width:700px"><input class="form-control" readonly value="' . esc($val) . '" id="' . $id . '" onclick="this.select()"><button type="button" class="btn btn-outline-secondary" onclick="navigator.clipboard.writeText(document.getElementById(\'' . $id . '\').value)">Copy</button></div>'; ?>
<?php
$tabs  = ['general' => ['General', 'bi-building'], 'documents' => ['Documents & numbering', 'bi-file-earmark-text'], 'messaging' => ['Email & WhatsApp', 'bi-envelope-at'],
    'leads' => ['Lead integrations', 'bi-megaphone'], 'more' => ['More', 'bi-sliders']];
$tabOf = static fn (string $g): string => match (true) {
    in_array($g, ['Company', 'Appearance'], true) => 'general',
    in_array($g, ['Numbering', 'Quotation', 'Quotation PDF template', 'Invoice', 'Payment reminders'], true) => 'documents',
    str_starts_with($g, 'Email') || str_starts_with($g, 'WhatsApp') => 'messaging',
    in_array($g, ['IndiaMART leads', 'Meta (Facebook / Instagram) leads', 'Google Ads leads', 'Website form leads'], true) => 'leads',
    default => 'more',
};
$used = array_unique(array_map($tabOf, array_keys($fields)));
?>
<ul class="nav nav-pills mb-3 gap-1 flex-wrap" id="setTabs" role="tablist" style="max-width:900px">
<?php foreach ($tabs as $tk => [$tl, $ti]): if (! in_array($tk, $used, true)) continue; ?>
    <li class="nav-item" role="presentation"><button class="nav-link" type="button" data-bs-toggle="pill" data-bs-target="#tab-<?= $tk ?>" role="tab"><i class="bi <?= $ti ?>"></i> <?= esc($tl) ?></button></li>
<?php endforeach ?>
</ul>
<div class="tab-content">
<?php foreach ($tabs as $tk => [$tl, $ti]): if (! in_array($tk, $used, true)) continue; ?>
<div class="tab-pane fade" id="tab-<?= $tk ?>" role="tabpanel">
<?php foreach ($fields as $group => $items): if ($tabOf($group) !== $tk) continue; ?>
    <div class="card mb-3"><div class="card-header bg-white fw-semibold"><?= esc($group) ?></div><div class="card-body row g-3">
        <?php if ($group === 'Quotation PDF template'): ?><?= view('admin/settings/_quote_templates') ?><?php endif ?>
        <?php foreach ($items as $key => $def): [$label, $type] = is_array($def) ? $def : [$def, 'text']; $val = setting('Solar.' . $key); ?>
            <?php if ($type === 'select'): ?>
                <div class="col-md-6"><label class="form-label small"><?= esc($label) ?></label>
                    <select name="<?= $key ?>" class="form-select"><?= select_options($def[2], (string) $val) ?></select></div>
                <?php if ($key === 'theme'): ?><div class="col-md-6 d-flex align-items-end gap-1 flex-wrap">
                    <?php foreach (['' => '#1f2937', 'ocean' => '#0c4a6e', 'forest' => '#14532d', 'sunset' => '#ea580c', 'purple' => '#7c3aed', 'crimson' => '#e11d48', 'teal' => '#0d9488', 'solar' => '#d97706'] as $t => $c): ?>
                        <span title="<?= esc($def[2][$t]) ?>" style="width:26px;height:26px;border-radius:50%;background:<?= $c ?>;display:inline-block;border:2px solid #fff;box-shadow:0 0 0 1px #ccc"></span>
                    <?php endforeach ?></div><?php endif ?>
            <?php elseif ($type === 'textarea'): ?>
                <div class="col-12"><label class="form-label small"><?= esc($label) ?></label>
                    <textarea name="<?= $key ?>" class="form-control" rows="4"><?= esc((string) $val) ?></textarea></div>
            <?php elseif ($type === 'bool'): ?>
                <div class="col-12"><div class="form-check form-switch"><input type="hidden" name="<?= $key ?>" value="0">
                    <input class="form-check-input" type="checkbox" name="<?= $key ?>" value="1" id="s_<?= $key ?>" <?= $val ? 'checked' : '' ?>>
                    <label class="form-check-label" for="s_<?= $key ?>"><?= esc($label) ?></label></div></div>
            <?php else: ?>
                <div class="col-md-6"><label class="form-label small"><?= esc($label) ?></label>
                    <input type="<?= $type ?>" name="<?= $key ?>" class="form-control" value="<?= $type === 'password' ? '' : esc((string) $val) ?>"
                        <?= $type === 'password' ? 'placeholder="' . ($val ? '•••••• saved – leave empty to keep' : 'Not set') . '"' : '' ?>></div>
            <?php endif ?>
        <?php endforeach ?>
        <?php if ($group === 'Appearance'): ?>
            <?php foreach (['logo' => ['logoPath', 'Company logo (PNG/JPG) – shown on the menu, login page, invoices and receipts'], 'signature' => ['signaturePath', 'Authorised signature (PNG with transparent background works best) – printed on receipts, vouchers and invoices'], 'seal' => ['sealPath', 'Company seal / stamp (PNG) – printed next to the signature on payment receipts']] as $f => [$k, $lbl]): ?>
                <div class="col-md-6"><label class="form-label small"><?= esc($lbl) ?></label>
                    <?php if (setting('Solar.' . $k)): ?><div class="mb-1"><img src="<?= site_url('branding/' . $f) ?>" style="max-height:60px;max-width:220px" class="border rounded p-1 bg-white">
                        <label class="small ms-2"><input type="checkbox" name="remove_<?= $f ?>" value="1" class="form-check-input"> remove</label></div><?php endif ?>
                    <input type="file" name="<?= $f ?>" accept="image/png,image/jpeg" class="form-control"></div>
            <?php endforeach ?>
        <?php elseif ($group === 'Quotation PDF template'): ?>
            <div class="col-md-6"><label class="form-label small">Cover picture (PNG/JPG, landscape works best) – printed on the cover page of the techno-commercial proposal</label>
                <?php if (setting('Solar.quoteCoverPath')): ?><div class="mb-1"><img src="<?= site_url('branding/quote_cover') ?>" style="max-height:80px;max-width:220px" class="border rounded p-1 bg-white">
                    <label class="small ms-2"><input type="checkbox" name="remove_quote_cover" value="1" class="form-check-input"> remove</label></div><?php endif ?>
                <input type="file" name="quote_cover" accept="image/png,image/jpeg" class="form-control"></div>
            <div class="col-12 small text-muted">Company name, address, phone, GSTIN, logo, signature and bank details come from the settings above. Price, materials and customer come from each quotation.</div>
        <?php elseif ($group === 'Tally ledger names'): ?>
            <div class="col-12 small text-muted">These names must match the ledgers in your Tally company exactly. Customer, supplier, bank/cash, income-head and expense-head ledgers use the names entered in those masters.</div>
        <?php elseif (str_starts_with($group, 'Email')): ?>
            <div class="col-12 small text-muted" id="email">Save the settings first, then send a test email. Invoice and receipt emails go only when you tick "Email to customer" on the invoice / payment.</div>
        <?php elseif ($group === 'IndiaMART leads'): ?>
            <div class="col-12 border-top pt-3" id="indiamart">
    <p class="small mb-2">Two ways to bring IndiaMART enquiries into <strong>Leads</strong> (use either or both; duplicates are skipped):</p>
    <ol class="small mb-2">
        <li><strong>Pull (CRM key):</strong> paste the key above and switch on import, then click <em>Fetch now</em>, or let the server do it automatically with this cron job (every 10 minutes):<br><code>/usr/bin/php <?= esc(ROOTPATH) ?>spark indiamart:pull</code></li>
        <li><strong>Push (instant):</strong> in IndiaMART Lead Manager → CRM integration → Push API, give this address:<br>
            <div class="input-group input-group-sm mt-1" style="max-width:700px"><input class="form-control" readonly value="<?= esc(\App\Libraries\IndiaMart::pushUrl()) ?>" id="imPush" onclick="this.select()"><button type="button" class="btn btn-outline-secondary" onclick="navigator.clipboard.writeText(document.getElementById('imPush').value)">Copy</button></div></li>
    </ol>
    <div class="small text-muted mb-2">Last result: <?= esc((string) setting('Solar.indiamartLastResult') ?: 'nothing imported yet') ?></div>
    <button type="submit" form="imPullForm" class="btn btn-sm btn-outline-primary"><i class="bi bi-arrow-repeat"></i> Fetch now</button>
            </div>
        <?php elseif ($group === 'Meta (Facebook / Instagram) leads'): ?>
            <div class="col-12<?= $items ? ' border-top pt-3' : '' ?>" id="meta-google">
    <?php if (($sc = \App\Libraries\Saas::current()) && \App\Libraries\MetaConnect::ready()): $fbPages = \App\Libraries\MetaConnect::forCompany((int) $sc['id']); $g = service('request')->getGet(); ?>
    <?php if (! empty($g['meta_connected'])): ?><div class="alert alert-success py-2 small">Connected: <?= esc($g['meta_connected']) ?>. New leads from your lead ads now come into Leads by themselves.</div><?php endif ?>
    <?php if (! empty($g['meta_error'])): ?><div class="alert alert-danger py-2 small"><?= esc($g['meta_error']) ?></div><?php endif ?>
    <?php foreach ($fbPages as $pg): ?>
        <div class="d-flex flex-wrap align-items-center gap-2 border rounded p-2 mb-2 small"><i class="bi bi-check-circle-fill text-success"></i><b><?= esc((string) $pg['page_name']) ?></b>
            <span class="text-muted">connected <?= date('d M Y', strtotime($pg['connected_at'])) ?> · <?= (int) $pg['leads'] ?> leads<?= $pg['last_lead_at'] ? ', last ' . date('d M H:i', strtotime($pg['last_lead_at'])) : '' ?> · <?= ! empty($pg['ig_id']) ? '<i class="bi bi-instagram"></i> ' . esc('@' . ($pg['ig_username'] ?: $pg['ig_id'])) : 'no Instagram linked to this Page' ?></span>
            <button type="submit" form="fbDisc<?= (int) $pg['id'] ?>" class="btn btn-sm btn-outline-danger ms-auto" onclick="return confirm('Disconnect this Page? New leads will stop coming into Sygma.')">Disconnect</button></div>
        <?php if ($pg['last_error']): ?><div class="small text-danger mb-2"><?= esc($pg['last_error']) ?></div><?php endif ?>
    <?php endforeach ?>
    <a class="btn btn-primary btn-sm mb-2" href="<?= site_url('admin/meta/connect') ?>"><i class="bi bi-facebook"></i> <?= $fbPages ? 'Connect another Page' : 'Connect Facebook' ?></a>
    <p class="small text-muted mb-3">Log in with the Facebook account that manages your Page, tick the Page your lead ads (Instant Forms) run from, and you are done: every new lead appears in Leads (source Facebook / Instagram) within seconds. No tokens or developer apps needed.</p>
    <?php else: ?>
    <ol class="small mb-2">
        <li>In <a href="https://developers.facebook.com/apps" target="_blank" rel="noopener">Meta for Developers</a> create an app (type Business), add <em>Webhooks</em> → <em>Page</em> → subscribe to <strong>leadgen</strong> with:
            <div class="mt-1">Callback URL</div><?= $copy('metaUrl', site_url('webhooks/meta')) ?>
            <div class="mt-1">Verify token</div><?= $copy('metaVerify', \App\Libraries\LeadInbox::secret('metaVerifyToken')) ?></li>
        <li>Connect your Facebook Page to the app and generate a <strong>long-lived Page access token</strong> with <code>leads_retrieval</code> and <code>pages_manage_metadata</code> permissions; paste it in the fields above with the app secret, tick <em>Import</em>, Save.</li>
        <li><strong>Publish the app</strong> (Meta for Developers → left menu → Publish, so it shows <em>Published</em>). In Development mode Meta sends only test leads, never leads from real people.</li>
        <li>Test with Meta's <a href="https://developers.facebook.com/tools/lead-ads-testing" target="_blank" rel="noopener">Lead Ads Testing Tool</a>: the test lead appears in Leads (source Facebook / Instagram).</li>
    </ol>
    <div class="small text-muted mb-3">Last result: <?= esc((string) setting('Solar.metaLastResult') ?: 'nothing received yet') ?></div>
    <?php endif ?>
            </div>
        <?php elseif ($group === 'WhatsApp Cloud API (Meta)'): $wn = \App\Libraries\WaCloud::current(); ?>
            <div class="col-12" id="whatsapp-cloud">
            <?php if ($wn): ?>
                <div class="d-flex flex-wrap align-items-center gap-2 border rounded p-2 small"><i class="bi bi-check-circle-fill text-success"></i><b><?= esc((string) $wn['display_phone']) ?></b> <?= esc((string) $wn['verified_name']) ?>
                    <span class="text-muted">connected <?= date('d M Y', strtotime($wn['connected_at'])) ?> · last message <?= $wn['last_in_at'] ? date('d M H:i', strtotime($wn['last_in_at'])) : 'none yet' ?></span>
                    <a class="btn btn-sm btn-outline-success ms-auto" href="<?= site_url('admin/whatsapp') ?>">Open inbox</a>
                    <button type="submit" form="waDisconnectForm" class="btn btn-sm btn-outline-danger" onclick="return confirm('Disconnect this WhatsApp number from Sygma?')">Disconnect</button></div>
                <p class="small text-muted mt-2 mb-0">All WhatsApp messages from Sygma (invoices, reminders, auto-replies) now go from this number. Meta bills your WhatsApp account directly for paid templates; replies within 24 hours are free.</p>
            <?php else: ?>
                <p class="small mb-2">Use your own WhatsApp number on Meta's Cloud API: chats appear in <b>Marketing → Chat Inbox</b>, new chats become leads, auto-replies answer instantly. In Meta WhatsApp Manager, add your number (and a payment method), then share the WhatsApp account with Sygma (partner) or create an access token, and enter:</p>
                <div class="row g-2">
                    <div class="col-md-4"><input name="wa_phone_id" form="waConnectForm" class="form-control form-control-sm" placeholder="Phone number ID"></div>
                    <div class="col-md-4"><input name="wa_waba_id" form="waConnectForm" class="form-control form-control-sm" placeholder="WhatsApp Business Account ID"></div>
                    <div class="col-md-4"><input name="wa_token" form="waConnectForm" class="form-control form-control-sm" autocomplete="off" placeholder="Access token (blank if shared with Sygma)"></div>
                </div>
                <button type="submit" form="waConnectForm" class="btn btn-sm btn-success mt-2"><i class="bi bi-whatsapp"></i> Connect WhatsApp</button>
            <?php endif ?>
            </div>
        <?php elseif ($group === 'Project stage staff'): $wfc = config('Workflow'); $ss = \App\Libraries\Workflow::stageStaff(); ?>
            <div class="col-12" id="stage-staff"><p class="small text-muted mb-0">The person who usually does each stage. A new project gives each stage to this person: it appears in their <strong>My Tasks</strong> when the stage starts, and they are notified. Change it on a project with <em>Assign</em> as usual. <em>Anyone in the role</em> = no fixed person.</p></div>
            <?php foreach (\App\Libraries\Workflow::activeStages(null, false) as $sk => $sd): ?>
                <div class="col-md-6 col-lg-4"><label class="form-label small"><i class="bi <?= esc($sd['icon']) ?>"></i> <?= esc($sd['title']) ?></label>
                    <select name="stagestaff[<?= esc($sk) ?>]" class="form-select"><?= select_options(staff_can($sd['permission']) ?: staff_options(), $ss[$sk] ?? '', 'Anyone in the role') ?></select></div>
            <?php endforeach ?>
        <?php elseif ($group === 'Travel allowance'): $tc = \App\Libraries\TravelAllowance::config(); ?>
            <div class="col-12" id="travel-rates"><p class="small text-muted mb-0">Petrol allowance = km driven (GPS-tracked days) × rate per km. Approve and pay it in <a href="<?= site_url('admin/travel') ?>">Map &amp; Routes → Travel allowance</a>.</p></div>
            <div class="col-md-4"><label class="form-label small">Rate per km (₹), everyone</label><input type="number" step="0.01" min="0" name="travel[rate]" value="<?= esc((string) $tc['rate']) ?>" class="form-control"></div>
            <div class="col-md-4"><label class="form-label small">Road factor (days without GPS tracking)</label><input type="number" step="0.05" min="1" max="3" name="travel[factor]" value="<?= esc((string) $tc['factor']) ?>" class="form-control"><div class="form-text">1.3 = roads are 30% longer than a straight line.</div></div>
            <div class="col-md-4 d-flex align-items-center"><div class="form-check"><input type="hidden" name="travel[return]" value="0"><input class="form-check-input" type="checkbox" name="travel[return]" value="1" id="tret" <?= $tc['return'] ? 'checked' : '' ?>><label class="form-check-label small" for="tret">Count the way back to the office</label></div></div>
            <div class="col-12"><label class="form-label small mb-1">Own rate for some people (e.g. car ₹8, bike ₹3.5; empty = the rate above)</label>
                <div class="row g-2"><?php foreach (db_connect()->table('users')->select('id, username')->where('active', 1)->where('deleted_at', null)->orderBy('username')->get()->getResultArray() as $su): ?>
                    <div class="col-6 col-md-4 d-flex align-items-center gap-2"><span class="small text-truncate" style="width:100px"><?= esc($su['username']) ?></span><input type="number" step="0.01" min="0" name="travel[rates][<?= (int) $su['id'] ?>]" value="<?= isset($tc['rates'][$su['id']]) ? esc((string) $tc['rates'][$su['id']]) : '' ?>" placeholder="<?= esc((string) $tc['rate']) ?>" class="form-control form-control-sm"></div>
                <?php endforeach ?></div></div>
        <?php elseif ($group === 'Website form leads'): ?>
            <div class="col-12 border-top pt-3">
    <p class="small mb-2">Your website (or the agency that made it) sends each form as it is filled. Give them these three things:</p>
    <div class="small">Webhook URL (POST, JSON or normal form)</div><?= $copy('wUrl', site_url('webhooks/website')) ?>
    <div class="small mt-1">Header name</div><?= $copy('wHdr', 'X-Api-Key') ?>
    <div class="small mt-1">API key (header value)</div><?= $copy('wKey', \App\Libraries\LeadInbox::secret('websiteKey')) ?>
    <details class="small mt-2"><summary>Fields and an example</summary>
        <p class="mb-1 mt-1">Every field is plain text and optional; any answer is accepted (no fixed choices). Known fields: <code>name</code>, <code>phone</code>, <code>email</code>, <code>city</code>, <code>eb_bill</code> (monthly EB bill), <code>install_timeline</code>, <code>required_kw</code>, <code>message</code>, <code>otp_verified</code> (true/false), <code>utm_source</code>, <code>utm_medium</code>, <code>utm_campaign</code>, <code>utm_content</code>, <code>utm_term</code>, <code>page_url</code>, <code>lead_id</code> (their own id, stops duplicates). Any other field is kept in the lead's notes.</p>
<pre class="bg-light border rounded p-2 mb-1" style="white-space:pre-wrap">curl -X POST <?= esc(site_url('webhooks/website')) ?> \
  -H "Content-Type: application/json" -H "X-Api-Key: <?= esc(\App\Libraries\LeadInbox::secret('websiteKey')) ?>" \
  -d '{"name":"Ravi Kumar","phone":"+919876543210","eb_bill":"3000-5000","install_timeline":"Within 1 month","city":"Erode","email":"","otp_verified":true,"utm_source":"google","utm_campaign":"rooftop"}'</pre>
        <p class="mb-0">Answer: <code>{"ok":true,"result":"added","lead_id":123}</code> (<code>merged</code> = the phone is already a lead: added as a follow-up note; <code>skipped</code> = same form sent again). Wrong key: 401. Switched off: 403.</p>
    </details>
    <div class="small text-muted mt-1">Last result: <?= esc((string) setting('Solar.websiteLastResult') ?: 'nothing received yet') ?></div>
            </div>
        <?php elseif ($group === 'Google Ads leads'): ?>
            <div class="col-12 border-top pt-3">
    <ol class="small mb-2">
        <li>Switch on <em>Import Google Ads lead-form leads</em> above and Save.</li>
        <li>In Google Ads → your lead form asset → <em>Lead delivery</em> → <em>Webhook integration</em>, paste:
            <div class="mt-1">Webhook URL</div><?= $copy('gUrl', site_url('webhooks/google')) ?>
            <div class="mt-1">Key</div><?= $copy('gKey', \App\Libraries\LeadInbox::secret('googleKey')) ?></li>
        <li>Click <em>Send test data</em> in Google Ads: a "(Google test lead)" appears in Leads (source Google Ads).</li>
    </ol>
    <div class="small text-muted">Last result: <?= esc((string) setting('Solar.googleLastResult') ?: 'nothing received yet') ?></div>
            </div>
        <?php elseif (str_starts_with($group, 'WhatsApp')): ?>
            <div class="col-12 small text-muted">Same provider as the school ERP. Map approved templates to events in <a href="<?= site_url('admin/whatsapp-templates') ?>">WhatsApp Templates</a>. Messages are sent by the queue worker: <code>php spark queue:work whatsapp</code>.</div>
        <?php endif ?>
    </div></div>
<?php endforeach ?>
<?php if ($tk === 'messaging'): ?>
    <div class="card card-body mb-3"><label class="form-label fw-semibold">Send a test email</label>
        <div class="d-flex gap-2"><input type="email" name="test_to" form="testEmailForm" class="form-control" placeholder="you@example.com" value="<?= esc((string) auth()->user()->email) ?>">
            <button type="submit" form="testEmailForm" class="btn btn-outline-primary text-nowrap"><i class="bi bi-send"></i> Send test</button></div>
        <div class="form-text">Save the settings first.</div></div>
<?php endif ?>
</div>
<?php endforeach ?>
</div>
<div class="position-sticky bottom-0 py-2 px-3 border-top shadow-sm bg-white rounded-top" style="z-index:5;max-width:900px"><button class="btn btn-primary"><i class="bi bi-check2"></i> Save settings</button> <span class="small text-muted ms-2">Saves all tabs.</span></div>
</form>
<form method="post" action="<?= site_url('admin/indiamart/pull') ?>" id="imPullForm"><?= csrf_field() ?></form>
<form method="post" action="<?= site_url('admin/whatsapp/connect') ?>" id="waConnectForm"><?= csrf_field() ?></form>
<form method="post" action="<?= site_url('admin/whatsapp/disconnect') ?>" id="waDisconnectForm"><?= csrf_field() ?></form>
<?php if (($sc2 = \App\Libraries\Saas::current()) && \App\Libraries\MetaConnect::ready()): foreach (\App\Libraries\MetaConnect::forCompany((int) $sc2['id']) as $pg): ?>
<form method="post" action="<?= site_url('admin/meta/' . $pg['id'] . '/disconnect') ?>" id="fbDisc<?= (int) $pg['id'] ?>"><?= csrf_field() ?></form>
<?php endforeach; endif ?>
<form method="post" action="<?= site_url('admin/settings/test-email') ?>" id="testEmailForm"><?= csrf_field() ?></form>
<script>
// Tabs: General (company) first; or the tab named in the address (#tab-x, or the one holding #email, #indiamart, #meta-google …).
window.addEventListener('DOMContentLoaded', () => {
  const show = id => { const b = document.querySelector('#setTabs [data-bs-target="#' + id + '"]'); if (b) { bootstrap.Tab.getOrCreateInstance(b).show(); return true; } return false; };
  const target = location.hash.slice(1); let done = false;
  if (target) { const el = document.getElementById(target); const pane = el && (el.classList.contains('tab-pane') ? el : el.closest('.tab-pane')); if (pane) { done = show(pane.id); if (el !== pane) setTimeout(() => el.scrollIntoView(), 250); } }
  if (! done) { const f = document.querySelector('#setTabs [data-bs-toggle]'); if (f) bootstrap.Tab.getOrCreateInstance(f).show(); }
  document.querySelectorAll('#setTabs [data-bs-toggle]').forEach(b => b.addEventListener('shown.bs.tab', () => history.replaceState(null, '', '#' + b.dataset.bsTarget.slice(1))));
});
</script>
<script>
// Pick the matching encryption when a standard SMTP port is typed.
(function () {
    const port = document.querySelector('[name="smtpPort"]'), crypto = document.querySelector('[name="smtpCrypto"]');
    if (!port || !crypto) return;
    port.addEventListener('input', function () { if (this.value === '465') crypto.value = 'ssl'; if (this.value === '587') crypto.value = 'tls'; });
})();
</script>
<?= $this->endSection() ?>
