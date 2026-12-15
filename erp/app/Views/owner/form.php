<?= $this->extend('owner/layout') ?>
<?= $this->section('content') ?>
<?php
$new  = $c === null;
$pre  = $prefill ?? [];
$v    = static fn (string $k, $d = '') => esc((string) old($k, $c[$k] ?? $pre[$k] ?? $d));
$offK = $new ? (array) old('off_keys', []) : $off;
$isOn = static fn (string $k) => $new ? (old('on') === null || isset(old('on')[$k])) : ! in_array($k, $offK, true);
$states = ['Andhra Pradesh','Arunachal Pradesh','Assam','Bihar','Chhattisgarh','Goa','Gujarat','Haryana','Himachal Pradesh','Jharkhand','Karnataka','Kerala','Madhya Pradesh','Maharashtra','Manipur','Meghalaya','Mizoram','Nagaland','Odisha','Punjab','Rajasthan','Sikkim','Tamil Nadu','Telangana','Tripura','Uttar Pradesh','Uttarakhand','West Bengal','Andaman and Nicobar Islands','Chandigarh','Dadra and Nagar Haveli and Daman and Diu','Delhi','Jammu and Kashmir','Ladakh','Lakshadweep','Puducherry'];
$state = \App\Controllers\Owner::class;
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <a href="<?= site_url('owner') ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i></a>
    <h1 class="h4 mb-0 me-auto"><?= $new ? 'New company' : esc($c['name']) ?></h1>
    <?php if (! $new): $st = \App\Controllers\Owner::stateOf($c); ?>
        <span class="badge text-bg-<?= ['active' => 'success', 'trial' => 'info', 'suspended' => 'danger', 'expired' => 'secondary', 'setup' => 'warning'][$st] ?? 'light' ?> fs-6"><?= ucfirst($st) ?></span>
        <a href="<?= (service('request')->getUri()->getScheme()) . '://' . esc($c['domain']) . (($p = service('request')->getUri()->getPort()) && ! in_array($p, [80, 443], true) ? ':' . $p : '') . rtrim((string) parse_url(base_url(), PHP_URL_PATH), '/') . '/login' ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary"><i class="bi bi-box-arrow-up-right"></i> Open login page</a>
        <form method="post" action="<?= site_url('owner/companies/' . $c['id'] . '/support') ?>" target="_blank"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary" data-confirm="Open this company's ERP as its Super Admin? This is recorded in their user log."><i class="bi bi-person-badge"></i> Open as Super Admin</button></form>
    <?php endif ?>
</div>
<?php if (! $new && isset($reachable) && ! $reachable): $sub = $base && str_ends_with($c['domain'], '.' . $base) ? substr($c['domain'], 0, -strlen($base) - 1) : $c['domain']; ?>
<div class="alert alert-warning"><b><?= esc($c['domain']) ?> does not open yet:</b> it is not on the internet (no DNS record).
    In hPanel → <b>Domains → Subdomains</b> create <b><?= esc($sub) ?></b> with <b>Custom folder</b> = <b>erp</b>, then wait for its SSL (Security → SSL) to become Active.
    The company's data is ready; only the address is missing. Reload this page to check again.</div>
<?php endif ?>
<?php if (! empty($error)): ?><div class="alert alert-danger">Could not read this company's data: <?= esc($error) ?></div><?php endif ?>
<div class="row g-3">
<div class="col-lg-8">
<form method="post" action="<?= site_url($new ? 'owner/companies' : 'owner/companies/' . $c['id']) ?>" id="companyForm"><?= csrf_field() ?><?php if (! empty($pre['lead_id'])): ?><input type="hidden" name="lead_id" value="<?= (int) $pre['lead_id'] ?>"><div class="alert alert-success py-2 small">From lead <a href="<?= site_url('owner/leads/' . (int) $pre['lead_id']) ?>"><?= esc($pre['contact_name'] ?? '') ?></a>: on saving, the lead is marked <b>Won</b> and linked to this company.</div><?php endif ?>
<div class="card mb-3"><div class="card-body">
    <h2 class="h6 mb-3">Company</h2>
    <div class="row g-2">
        <div class="col-md-8"><label class="form-label small">Company name *</label><input name="name" class="form-control" required value="<?= $v('name') ?>"></div>
        <div class="col-md-4"><label class="form-label small">Company code *</label>
            <?php if ($new): ?><input name="code" id="code" class="form-control" required pattern="[a-z][a-z0-9]{1,11}" maxlength="12" value="<?= $v('code') ?>" placeholder="e.g. sunpower"><div class="form-text">2–12 small letters / digits. Cannot change later.</div>
            <?php else: ?><input class="form-control" value="<?= esc($c['code']) ?>" disabled><?php endif ?></div>
        <div class="col-md-4"><label class="form-label small">Contact person</label><input name="contact_name" class="form-control" value="<?= $v('contact_name') ?>"></div>
        <div class="col-md-4"><label class="form-label small">Phone</label><input name="phone" class="form-control" value="<?= $v('phone') ?>"></div>
        <div class="col-md-4"><label class="form-label small">Email</label><input type="email" name="email" class="form-control" value="<?= $v('email') ?>"></div>
        <div class="col-md-4"><label class="form-label small">GSTIN</label><input name="gstin" class="form-control text-uppercase" maxlength="15" value="<?= $v('gstin') ?>"></div>
        <div class="col-md-4"><label class="form-label small">State</label><select name="state" class="form-select"><option value="">—</option><?php foreach ($states as $s): ?><option <?= old('state', $c['state'] ?? $pre['state'] ?? 'Tamil Nadu') === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach ?></select></div>
    </div>
</div></div>
<div class="card mb-3"><div class="card-body">
    <h2 class="h6 mb-3">Web address</h2>
    <div class="row g-2">
        <div class="col-md-6"><label class="form-label small">Address *</label><input name="domain" id="domain" class="form-control" required value="<?= $v('domain') ?>" placeholder="<?= esc($base ? 'code.' . $base : 'erp.client.com') ?>">
            <div class="form-text">Without https://. In Hostinger create this sub-domain with the custom folder <b>erp</b> (not needed if you have the wildcard <?= esc($base ? '*.' . $base : '') ?>).</div></div>
        <div class="col-md-6"><label class="form-label small">Second address (optional)</label><input name="alt_domain" class="form-control" value="<?= $v('alt_domain') ?>" placeholder="erp.theirowndomain.com"><div class="form-text">e.g. the client's own domain.</div></div>
    </div>
</div></div>
<div class="card mb-3"><div class="card-body">
    <h2 class="h6 mb-3">Plan</h2>
    <div class="row g-2">
        <div class="col-md-4"><label class="form-label small">Status</label><select name="status" class="form-select">
            <?php foreach (['active' => 'Active', 'trial' => 'Trial'] + ($new ? [] : ['suspended' => 'Suspended (on hold)']) as $k => $l): ?><option value="<?= $k ?>" <?= old('status', $c['status'] ?? $pre['status'] ?? 'active') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach ?></select></div>
        <?php $plans = \App\Libraries\Features::plans(); $curPlan = (string) old('plan', $c['plan'] ?? $pre['plan'] ?? ''); $planOpts = ['' => 'Custom (set modules below)'];
            foreach ($plans as $pk => $pp) { $planOpts[$pp['title']] = $pp['title'] . ' – ' . ($pp['users'] ? $pp['users'] . ' users' : 'unlimited users'); }
            if ($curPlan !== '' && ! isset($planOpts[$curPlan])) { $planOpts[$curPlan] = $curPlan . ' (old name)'; }
            $planJs = []; foreach ($plans as $pp) { $planJs[$pp['title']] = ['off' => \App\Libraries\Features::withDependants($pp['off']), 'users' => $pp['users']]; } ?>
        <div class="col-md-4"><label class="form-label small">Plan</label><select name="plan" id="planSel" class="form-select"><?php foreach ($planOpts as $pv => $pl): ?><option value="<?= esc($pv) ?>" <?= $curPlan === (string) $pv ? 'selected' : '' ?>><?= esc($pl) ?></option><?php endforeach ?></select>
            <div class="form-text">Choosing a plan sets the modules and the user limit below; you can still change single modules.</div></div>
        <div class="col-md-4"><label class="form-label small">Paid until</label><input type="date" name="expires_on" class="form-control" value="<?= $v('expires_on') ?>"><div class="form-text">Blank = no end date. After it, the company sees "Subscription ended".</div></div>
        <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_demo" value="1" id="isDemo" <?= old('is_demo', $c['is_demo'] ?? 0) ? 'checked' : '' ?>
            data-confirm-on="<?= empty($c['is_demo']) ? '1' : '' ?>"><label class="form-check-label" for="isDemo"><b>Demo company</b> — loads the sample data (leads, quotations, projects, stock, payroll…) and resets it <b>every night</b>, with today's dates. Users, roles and settings are view-only inside it.
            <span class="text-danger d-block small">Only for your demo: ticking it replaces this company's data with the sample data. Other companies are never touched.</span></label></div></div>
        <div class="col-md-4"><label class="form-label small">Renewal amount ₹ (before GST)</label><input type="number" step="0.01" min="0" name="yearly_fee" class="form-control" value="<?= $v('yearly_fee') ?>" placeholder="e.g. 4000"></div>
        <div class="col-md-4"><label class="form-label small">Billing period</label><select name="billing_months" class="form-select"><?php foreach ([12 => 'Yearly', 6 => 'Half-yearly', 3 => 'Quarterly', 1 => 'Monthly', 24 => '2 years', 36 => '3 years'] as $m => $t): ?><option value="<?= $m ?>" <?= (int) old('billing_months', $c['billing_months'] ?? $pre['billing_months'] ?? 12) === $m ? 'selected' : '' ?>><?= $t ?></option><?php endforeach ?></select></div>
        <div class="col-md-4"><label class="form-label small">Max active users</label><input type="number" min="1" name="max_users" class="form-control" value="<?= $v('max_users') ?>" placeholder="no limit"></div>
        <?php if (! $new): ?><div class="col-md-8"><label class="form-label small">Message shown when suspended</label><input name="suspend_note" class="form-control" value="<?= $v('suspend_note') ?>" placeholder="This account is on hold. Please contact Sygma Solar Suite."></div><?php endif ?>
        <div class="col-12"><label class="form-label small">Notes (only you see these)</label><textarea name="notes" rows="2" class="form-control"><?= $v('notes') ?></textarea></div>
    </div>
</div></div>
<div class="card mb-3"><div class="card-body">
    <h2 class="h6 mb-1">Modules &amp; options</h2>
    <p class="small text-muted">Switched-off modules disappear from the company's menu, dashboard and Roles &amp; Access. Their data is kept.</p>
    <?php foreach ($catalogue as $key => $m): ?>
        <div class="border-bottom py-2">
            <div class="form-check form-switch">
                <?php if (! empty($m['core'])): ?><input class="form-check-input" type="checkbox" checked disabled><?php else: ?><input class="form-check-input" type="checkbox" name="on[<?= esc($key) ?>]" value="1" id="m-<?= esc($key) ?>" <?= $isOn($key) ? 'checked' : '' ?>><?php endif ?>
                <label class="form-check-label" for="m-<?= esc($key) ?>"><b><?= esc($m['title']) ?></b><?= ! empty($m['core']) ? ' <span class="badge text-bg-secondary">Core</span>' : '' ?><?= ! empty($m['requires']) ? ' <span class="small text-muted">needs ' . esc(implode(', ', array_map(\App\Libraries\Features::title(...), $m['requires']))) . '</span>' : '' ?>
                    <span class="d-block small text-muted"><?= esc($m['description']) ?></span></label>
            </div>
            <?php foreach ($m['options'] ?? [] as $ok => $o): $full = $key . '.' . $ok; ?>
                <div class="form-check form-switch ms-4"><input class="form-check-input" type="checkbox" name="on[<?= esc($full) ?>]" value="1" id="m-<?= esc($full) ?>" <?= $isOn($full) ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="m-<?= esc($full) ?>"><?= esc($o['title']) ?> <span class="text-muted">· <?= esc($o['description']) ?></span></label></div>
            <?php endforeach ?>
        </div>
    <?php endforeach ?>
</div></div>
<?php if ($new): ?>
<div class="card mb-3"><div class="card-body">
    <h2 class="h6 mb-3">First Super Admin login (for the client)</h2>
    <div class="row g-2">
        <div class="col-md-6"><label class="form-label small">Email *</label><input type="email" name="admin_email" class="form-control" required value="<?= esc((string) old('admin_email')) ?>"></div>
        <div class="col-md-6"><label class="form-label small">Password * (min 8)</label><div class="input-group"><input name="admin_password" id="pw" class="form-control font-monospace" required minlength="8" value="<?= esc((string) old('admin_password')) ?>"><button type="button" class="btn btn-outline-secondary" onclick="genPw()">Generate</button></div><div class="form-text">Give it to the client; they can change it in their profile.</div></div>
        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="send_welcome" value="1" id="sendWelcome" <?= old('send_welcome', '1') ? 'checked' : '' ?>>
            <label class="form-check-label small" for="sendWelcome">Email the login details to the client (this email and the company email): web address, company code, Super Admin email and password.</label></div></div>
    </div>
</div></div>
<?php endif ?>
<button class="btn btn-primary"><?= $new ? '<i class="bi bi-rocket-takeoff"></i> Create company' : 'Save changes' ?></button>
<?php if ($new): ?><span class="small text-muted ms-2">Creates all the company's tables; takes a few seconds.</span><?php endif ?>
</form>
<?php if (! $new): $dl = \App\Libraries\OwnerBilling::daysLeft($c); ?>
<div class="card mt-3" id="billing"><div class="card-body">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <h2 class="h6 mb-0 me-auto">Subscription &amp; payments</h2>
        <?php if ($c['expires_on']): ?><span class="badge text-bg-<?= $dl < 0 ? 'danger' : ($dl <= 30 ? 'warning' : 'success') ?>">Paid until <?= date('d M Y', strtotime($c['expires_on'])) ?> · <?= $dl < 0 ? abs($dl) . ' days over' : $dl . ' days left' ?></span><?php endif ?>
    </div>
    <?php if ($c['expires_on']): [$rs, $rb] = \App\Libraries\OwnerBilling::reminderText($c); $ph = $c['phone'] ? (strlen(preg_replace('/\D/', '', $c['phone'])) === 10 ? '91' : '') . preg_replace('/\D/', '', $c['phone']) : ''; ?>
    <div class="d-flex flex-wrap gap-2 mb-3 small">
        <a class="btn btn-sm btn-outline-success" target="_blank" href="https://wa.me/<?= $ph ?>?text=<?= rawurlencode($rb) ?>"><i class="bi bi-whatsapp"></i> WhatsApp reminder</a>
        <form method="post" action="<?= site_url('owner/companies/' . $c['id'] . '/remind') ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary" <?= $c['email'] ? '' : 'disabled title="Add the company email first"' ?>><i class="bi bi-envelope"></i> Email reminder</button></form>
        <span class="text-muted align-self-center"><?= $c['reminded_on'] ? 'Last reminder ' . date('d M Y', strtotime($c['reminded_on'])) : 'Automatic reminders 30, 15, 7, 3, 1 days before and after the date.' ?></span>
    </div>
    <?php endif ?>
    <?php if (! empty($invoices)): ?>
    <div class="table-responsive mb-3"><table class="table table-sm small mb-0">
        <thead><tr><th>Invoice</th><th>Date</th><th>For</th><th class="text-end">Total</th><th class="text-end">Balance</th><th>Status</th></tr></thead>
        <?php foreach ($invoices as $iv): $st = \App\Libraries\OwnerInvoices::STATUS[$iv['status']] ?? [$iv['status'], 'secondary']; $ivl = \App\Libraries\OwnerInvoices::lines($iv); ?>
        <tr><td class="text-nowrap"><a href="<?= site_url('owner/invoices/' . $iv['id']) ?>" class="fw-semibold"><?= esc($iv['invoice_no']) ?></a></td><td class="text-nowrap"><?= date('d-m-Y', strtotime($iv['invoice_date'])) ?></td>
            <td><?= esc((string) ($ivl[0]['d'] ?? '')) ?><?= count($ivl) > 1 ? ' +' . (count($ivl) - 1) : '' ?></td><td class="text-end text-nowrap"><?= \App\Libraries\OwnerBilling::inr((float) $iv['total']) ?></td>
            <td class="text-end text-nowrap<?= \App\Libraries\OwnerInvoices::balance($iv) > 0 ? ' text-danger' : '' ?>"><?= \App\Libraries\OwnerBilling::inr(\App\Libraries\OwnerInvoices::balance($iv)) ?></td><td><span class="badge text-bg-<?= $st[1] ?>"><?= $st[0] ?></span></td></tr>
        <?php endforeach ?>
    </table></div>
    <?php endif ?>
    <form method="post" action="<?= site_url('owner/companies/' . $c['id'] . '/payments') ?>" class="border rounded p-2 mb-3 bg-light"><?= csrf_field() ?>
        <div class="small fw-semibold mb-2">New invoice (renewal, setup fee …)</div>
        <div class="row g-2">
            <div class="col-md-3"><select name="kind" class="form-select form-select-sm" id="payKind"><option value="renewal">Renewal</option><option value="setup">Setup fee</option><option value="other">Other</option></select></div>
            <div class="col-md-3"><input type="number" step="0.01" min="0" name="amount" class="form-control form-control-sm" placeholder="Amount before GST" value="<?= esc((string) ($c['yearly_fee'] ?? '')) ?>" required></div>
            <div class="col-md-2"><div class="input-group input-group-sm"><input type="number" step="0.01" min="0" max="28" name="gst_rate" class="form-control" value="<?= esc($biz['gstRate']) ?>"><span class="input-group-text">% GST</span></div></div>
            <div class="col-md-4"><div class="input-group input-group-sm"><span class="input-group-text">Date</span><input type="date" name="invoice_date" class="form-control" value="<?= date('Y-m-d') ?>"></div></div>
            <div class="col-md-4"><div class="input-group input-group-sm"><span class="input-group-text">Due</span><input type="date" name="due_date" class="form-control" value="<?= date('Y-m-d') ?>"></div></div>
            <div class="col-md-8"><input name="description" class="form-control form-control-sm" placeholder="Invoice text (optional)"></div>
            <div class="col-12 small"><label class="me-3"><input type="checkbox" name="extend" value="1" checked class="form-check-input"> Renewal: paid-until moves forward by <?= [12 => 'a year', 6 => '6 months', 3 => '3 months', 1 => 'a month', 24 => '2 years', 36 => '3 years'][(int) ($c['billing_months'] ?? 12)] ?? 'the billing period' ?> once the invoice is paid</label>
                <label><input type="checkbox" name="email_invoice" value="1" class="form-check-input" <?= $c['email'] ? '' : 'disabled' ?>> Email the invoice to <?= esc($c['email'] ?: '(no email)') ?></label></div>
            <div class="col-12 small"><label><input type="checkbox" name="paid_now" value="1" class="form-check-input" onchange="document.getElementById('paidNow').classList.toggle('d-none', !this.checked)"> Payment already received</label></div>
            <div class="col-12 d-none" id="paidNow"><div class="row g-2">
                <div class="col-md-4"><input type="date" name="paid_on" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
                <div class="col-md-4"><select name="mode" class="form-select form-select-sm"><?php foreach (\App\Libraries\OwnerBilling::MODES as $k => $t): ?><option value="<?= $k ?>"><?= $t ?></option><?php endforeach ?></select></div>
                <div class="col-md-4"><input name="reference" class="form-control form-control-sm" placeholder="UTR / cheque no."></div>
            </div></div>
        </div>
        <button class="btn btn-sm btn-primary mt-2">Make invoice</button>
        <span class="small text-muted ms-2">Payments are then recorded on the invoice (part payments are fine).</span>
    </form>
    <?php if (! empty($payments)): ?>
    <div class="small fw-semibold">Earlier payments (invoice made with the payment)</div>
    <div class="table-responsive"><table class="table table-sm small mb-0">
        <thead><tr><th>Invoice</th><th>Paid on</th><th>For</th><th class="text-end">Total</th><th></th></tr></thead>
        <?php foreach ($payments as $i => $pm): ?>
        <tr><td class="text-nowrap"><?= esc($pm['invoice_no']) ?></td><td class="text-nowrap"><?= date('d-m-Y', strtotime($pm['paid_on'])) ?><div class="text-muted"><?= esc(\App\Libraries\OwnerBilling::MODES[$pm['mode']] ?? '') ?> <?= esc((string) $pm['reference']) ?></div></td>
            <td><?= esc((string) $pm['description']) ?></td><td class="text-end text-nowrap"><?= \App\Libraries\OwnerBilling::inr((float) $pm['total']) ?></td>
            <td class="text-nowrap"><a class="btn btn-sm btn-link p-0" target="_blank" href="<?= site_url('owner/payments/' . $pm['id'] . '/invoice') ?>">PDF</a>
                <form method="post" action="<?= site_url('owner/payments/' . $pm['id'] . '/email') ?>" class="d-inline"><?= csrf_field() ?><button class="btn btn-sm btn-link p-0 ms-2" <?= $c['email'] ? '' : 'disabled' ?>>Email</button></form>
                <?php $wp = preg_replace('/\D/', '', (string) $c['phone']); if ($wp !== ''): ?><a class="btn btn-sm btn-link p-0 ms-2 text-success" target="_blank" href="https://wa.me/<?= strlen($wp) === 10 ? '91' . $wp : $wp ?>?text=<?= rawurlencode(\App\Libraries\OwnerBilling::paymentWaText($pm, $c)) ?>"><i class="bi bi-whatsapp"></i> WhatsApp</a><?php endif ?>
                <?php if ($i === 0): ?><form method="post" action="<?= site_url('owner/payments/' . $pm['id'] . '/delete') ?>" class="d-inline"><?= csrf_field() ?><button class="btn btn-sm btn-link p-0 ms-2 text-danger" data-confirm="Delete payment <?= esc($pm['invoice_no']) ?>? The paid-until date moves back.">Delete</button></form><?php endif ?></td></tr>
        <?php endforeach ?>
    </table></div>
    <?php endif ?>
</div></div>
<?php endif ?>
</div>
<?php if (! $new): ?>
<div class="col-lg-4">
    <div class="card mb-3"><div class="card-body">
        <h2 class="h6">Usage</h2>
        <table class="table table-sm mb-0 small">
            <?php foreach (['users' => 'Active users', 'leads' => 'Leads', 'customers' => 'Customers', 'quotations' => 'Quotations', 'invoices' => 'Invoices', 'projects' => 'Projects'] as $k => $l): ?>
                <tr><td><?= $l ?></td><td class="text-end"><?= isset($usage[$k]) ? number_format((int) $usage[$k]) : '—' ?><?= $k === 'users' && $c['max_users'] ? ' / ' . (int) $c['max_users'] : '' ?></td></tr>
            <?php endforeach ?>
            <tr><td>Sales (invoiced)</td><td class="text-end">₹<?= isset($usage['sales']) ? number_format((float) $usage['sales']) : '—' ?></td></tr>
            <tr><td>Last used</td><td class="text-end"><?= $c['last_seen_at'] ? date('d-m-Y H:i', strtotime($c['last_seen_at'])) : 'never' ?></td></tr>
            <tr><td>Created</td><td class="text-end"><?= date('d-m-Y', strtotime($c['created_at'])) ?></td></tr>
            <tr><td>Tables</td><td class="text-end"><code><?= esc($c['db_prefix']) ?>*</code></td></tr>
        </table>
    </div></div>
    <div class="card mb-3"><div class="card-body">
        <h2 class="h6">Database</h2>
        <?php if ($pending): ?><p class="small text-warning-emphasis mb-2"><?= (int) $pending ?> update(s) waiting.</p><?php elseif ($pending === 0): ?><p class="small text-success mb-2"><i class="bi bi-check-circle"></i> Up to date.</p><?php endif ?>
        <form method="post" action="<?= site_url('owner/companies/' . $c['id'] . '/migrate') ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary">Run database updates</button></form>
    </div></div>
    <?php if (! empty($c['is_demo'])): ?>
    <div class="card mb-3 border border-warning-subtle"><div class="card-body">
        <h2 class="h6"><i class="bi bi-stars"></i> Demo company</h2>
        <p class="small text-muted mb-2">Sample data, reset every night (first visit after midnight). Last reset: <b><?= $c['demo_reset_at'] ? date('d-m-Y H:i', strtotime($c['demo_reset_at'])) : 'never' ?></b>.</p>
        <form method="post" action="<?= site_url('owner/companies/' . $c['id'] . '/demo-reset') ?>" class="mb-2"><?= csrf_field() ?><button class="btn btn-sm btn-outline-warning" data-confirm="Load the sample data again now? Everything typed in the demo is removed.">Reset demo data now</button></form>
        <?php if (! empty($logins)): ?><div class="small"><b>Demo logins</b> (all use the Super Admin's password):<ul class="mb-0 ps-3"><?php foreach ($logins as $l): ?><li><?= esc($l['email']) ?> <span class="text-muted"><?= esc((string) $l['roles']) ?></span></li><?php endforeach ?></ul></div><?php endif ?>
    </div></div>
    <?php endif ?>
    <div class="card mb-3"><div class="card-body">
        <h2 class="h6">Super Admin login</h2>
        <p class="small text-muted mb-2">Now: <b><?= esc((string) ($admin ?? '—')) ?></b>. Set a new email / password if the client is locked out.</p>
        <form method="post" action="<?= site_url('owner/companies/' . $c['id'] . '/admin') ?>"><?= csrf_field() ?>
            <input type="email" name="admin_email" class="form-control form-control-sm mb-2" required value="<?= esc((string) ($admin ?? '')) ?>">
            <div class="input-group input-group-sm mb-2"><input name="admin_password" id="pw" class="form-control font-monospace" required minlength="8" placeholder="New password"><button type="button" class="btn btn-outline-secondary" onclick="genPw()">Generate</button></div>
            <div class="form-check small mb-2"><input class="form-check-input" type="checkbox" name="send_login" value="1" id="sendLogin" checked><label class="form-check-label" for="sendLogin">Email the new login to this address</label></div>
            <button class="btn btn-sm btn-outline-primary" data-confirm="Change this company's Super Admin login?">Set login</button>
        </form>
    </div></div>
    <div class="card mb-3 border border-danger-subtle"><div class="card-body">
        <h2 class="h6 text-danger">Delete company</h2>
        <p class="small text-muted mb-2">Deletes all its data and files for ever. Suspend it first; type the code <b><?= esc($c['code']) ?></b> to confirm.</p>
        <form method="post" action="<?= site_url('owner/companies/' . $c['id'] . '/delete') ?>" class="d-flex gap-2"><?= csrf_field() ?>
            <input name="confirm" class="form-control form-control-sm" placeholder="Type the code" autocomplete="off"><button class="btn btn-sm btn-outline-danger" data-confirm="Delete <?= esc($c['name']) ?> and ALL its data? This cannot be undone.">Delete</button></form>
    </div></div>
    <div class="card"><div class="card-body">
        <h2 class="h6">History</h2>
        <ul class="list-unstyled small mb-0">
            <?php foreach ($log as $l): ?><li class="mb-1"><span class="text-muted"><?= date('d-m-Y H:i', strtotime($l['created_at'])) ?></span> <?= esc(str_replace('_', ' ', $l['action'])) ?><?= $l['action'] === 'support_login' ? '' : ($l['detail'] ? ': ' . esc($l['detail']) : '') ?><?= $l['owner'] ? ' <span class="text-muted">· ' . esc($l['owner']) . '</span>' : '' ?></li><?php endforeach ?>
            <?php if (! $log): ?><li class="text-muted">Nothing yet.</li><?php endif ?>
        </ul>
    </div></div>
</div>
<?php endif ?>
</div>
<script>
function genPw() { const c = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789#@%'; let p = ''; const r = crypto.getRandomValues(new Uint32Array(12)); r.forEach(x => p += c[x % c.length]); document.getElementById('pw').value = p; }
<?php if ($new && $base): ?>
const code = document.getElementById('code'), dom = document.getElementById('domain'); let touched = dom.value !== '';
dom.addEventListener('input', () => touched = true);
code.addEventListener('input', () => { code.value = code.value.toLowerCase().replace(/[^a-z0-9]/g, ''); if (! touched) dom.value = code.value ? code.value + '.<?= esc($base, 'js') ?>' : ''; });
<?php endif ?>
</script>
<script>
(() => {
    const plans = <?= json_encode($planJs) ?>, sel = document.getElementById('planSel');
    if (!sel) return;
    const modules = p => document.querySelectorAll('input[name^="on["]').forEach(cb => {
        const key = cb.name.slice(3, -1);
        if (key.endsWith('.b2b')) return; // B2B / B2C only is a company choice, not a plan
        cb.checked = !p.off.includes(key);
    });
    sel.addEventListener('change', () => {
        const p = plans[sel.value];
        if (!p) return;
        modules(p);
        const mu = document.querySelector('input[name="max_users"]');
        if (mu) mu.value = p.users ?? '';
    });
    // New company from a lead with a plan (quotation / free trial): set its modules, keep the users filled in.
    if (<?= $new && $pre && old('on') === null ? 'true' : 'false' ?> && plans[sel.value]) modules(plans[sel.value]);
    if (<?= $new ? 'true' : 'false' ?>) sel.dispatchEvent(new Event('change')); // new company from a quotation: start from its plan
})();
</script>
<?= $this->endSection() ?>
