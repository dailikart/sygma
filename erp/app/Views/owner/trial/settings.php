<?= $this->extend('owner/layout') ?>
<?= $this->section('content') ?>
<h1 class="h4 mb-3">Free trial <small class="text-muted fs-6">sign-up page for new solar companies</small></h1>
<div class="card mb-3" style="max-width:860px"><div class="card-body">
    <div class="small text-muted mb-1">Sign-up page: put this link on your website, ads and WhatsApp</div>
    <div class="input-group"><input class="form-control" readonly value="<?= esc($link) ?>" id="trialLink"><a class="btn btn-outline-primary" href="<?= esc($link) ?>" target="_blank" rel="noopener">Open</a>
        <button type="button" class="btn btn-outline-secondary" onclick="navigator.clipboard.writeText(document.getElementById('trialLink').value);this.textContent='Copied'">Copy</button></div>
</div></div>
<form method="post" class="card mb-3" style="max-width:860px"><div class="card-body"><?= csrf_field() ?>
    <label class="form-label small fw-semibold">How a sign-up is handled</label>
    <?php foreach ([
        'approve' => ['You approve each one (recommended to start)', 'The sign-up comes into Leads as “Free trial signup”. Open it and click <b>Won – create company</b>: status Trial, plan, users and end date are filled in. Tick “email the login” to send it.'],
        'instant' => ['Instant – the company is created at once', 'The person chooses an address and a password and starts using it in about a minute. <b>Needs a wildcard subdomain</b>: in hPanel → Domains → Subdomains create <code>*</code>' . ($base ? ' (<code>*.' . esc($base) . '</code>)' : '') . ' with Custom folder <b>erp</b>, and check that its SSL shows Active. Without it, new addresses will not open.' . ($base === '' ? ' <span class="text-danger">saas.baseDomain is not set in .env, so the approve way is used.</span>' : '')],
        'off'     => ['Off', 'The page only shows your WhatsApp number.'],
    ] as $k => [$t, $d]): ?>
        <div class="form-check mb-2"><input class="form-check-input" type="radio" name="trialMode" value="<?= $k ?>" id="tm-<?= $k ?>" <?= $mode === $k ? 'checked' : '' ?>>
            <label class="form-check-label" for="tm-<?= $k ?>"><b><?= $t ?></b><div class="small text-muted"><?= $d ?></div></label></div>
    <?php endforeach ?>
    <div class="row g-2 mt-2">
        <div class="col-md-4"><label class="form-label small">Trial length (days)</label><input type="number" min="1" max="60" name="trialDays" class="form-control" value="<?= (int) $days ?>"></div>
        <div class="col-md-4"><label class="form-label small">Features during the trial</label><select name="trialPlan" class="form-select">
            <?php foreach ($plans as $k => $p): ?><option value="<?= $k ?>" <?= $planKey === $k ? 'selected' : '' ?>><?= esc($p['title']) ?></option><?php endforeach ?></select>
            <div class="form-text">Pro shows everything, so they see the full value.</div></div>
        <div class="col-md-4"><label class="form-label small">Max users during the trial</label><input type="number" min="0" name="trialUsers" class="form-control" value="<?= (int) $users ?>"><div class="form-text">0 = no limit.</div></div>
    </div>
    <label class="form-label small fw-semibold mt-3" for="trialThanks">Demo details message</label>
    <textarea id="trialThanks" name="trialThanks" rows="8" class="form-control" maxlength="3000"><?= esc($thanks) ?></textarea>
    <div class="form-text">Sent to a lead with the <b>Send demo details</b> buttons on the lead page (WhatsApp or email). <code>{company}</code> and <code>{name}</code> are filled in. It is not shown on the sign-up page.</div>
    <button class="btn btn-primary mt-3">Save</button>
</div></form>
<div class="card" style="max-width:860px"><div class="card-body">
    <h2 class="h6">Companies on trial now (<?= count($trials) ?>)</h2>
    <?php if (! $trials): ?><p class="small text-muted mb-0">None yet.</p><?php else: ?>
    <div class="table-responsive"><table class="table table-sm small mb-0">
        <thead><tr><th>Company</th><th>Contact</th><th>Ends</th><th>Last used</th><th></th></tr></thead>
        <?php foreach ($trials as $t): $left = $t['expires_on'] ? (int) floor((strtotime($t['expires_on']) - strtotime(date('Y-m-d'))) / 86400) : null; ?>
        <tr><td><?= esc($t['name']) ?><div class="text-muted"><?= esc($t['domain']) ?></div></td>
            <td><?= esc((string) $t['contact_name']) ?><div class="text-muted"><?= esc((string) $t['phone']) ?></div></td>
            <td><?= $t['expires_on'] ? date('d M Y', strtotime($t['expires_on'])) : '—' ?><?= $left !== null ? '<div class="' . ($left < 0 ? 'text-danger' : ($left <= 3 ? 'text-warning' : 'text-muted')) . '">' . ($left < 0 ? 'ended' : $left . ' day' . ($left === 1 ? '' : 's') . ' left') . '</div>' : '' ?></td>
            <td><?= $t['last_seen_at'] ? date('d M, h:i A', strtotime($t['last_seen_at'])) : '<span class="text-muted">not yet</span>' ?></td>
            <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= site_url('owner/companies/' . $t['id']) ?>">Open</a></td></tr>
        <?php endforeach ?>
    </table></div>
    <p class="small text-muted mt-2 mb-0">To convert one: open it, set Status = Active, the plan and the paid-until date, then record the payment in Renewals.</p>
    <?php endif ?>
</div></div>
<?= $this->endSection() ?>
