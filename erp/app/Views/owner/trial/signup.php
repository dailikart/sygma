<?php
/** @var string $mode off|approve|instant @var array $plan @var ?array $done @var ?string $error */
$phone = (string) ($biz['bizPhone'] ?? '');
$wa    = preg_replace('/\D/', '', $phone);
$wa    = strlen($wa) === 10 ? '91' . $wa : $wa;
$val   = static fn (string $k) => esc((string) (service('request')->getPost($k) ?? ''));
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Start your free trial | Sygma Solar Suite</title>
    <meta name="description" content="Try Sygma Solar Suite free for <?= (int) $days ?> days: leads, quotations, projects, subsidy, inventory, accounts and 3D roof design for solar companies.">
    <link rel="icon" href="<?= base_url('favicon.png') ?>">
    <link href="<?= base_url('assets/vendor/bootstrap/css/bootstrap.min.css') ?>" rel="stylesheet">
    <style>
        body { background: #f4f6fa; color: #0b1f3a; }
        .top { background: #0b1f3a; }
        .pitch { background: linear-gradient(160deg, #0b1f3a 0%, #13325e 100%); color: #e6edf7; border-radius: 16px; }
        .pitch h1 { color: #fff; font-weight: 800; }
        .pitch .tick { color: #10b981; font-weight: 700; margin-right: .4rem; }
        .pitch .amber { color: #f59e0b; }
        .card { border: 0; border-radius: 16px; box-shadow: 0 6px 24px rgba(11,31,58,.08); }
        .btn-amber { background: #f59e0b; color: #0b1f3a; font-weight: 700; border: 0; }
        .btn-amber:hover { background: #d97706; color: #0b1f3a; }
        .hp { position: absolute; left: -9999px; }
        .form-label { font-weight: 600; font-size: .85rem; }
    </style>
</head>
<body>
<div class="top py-3 mb-4"><div class="container" style="max-width:1040px"><a href="https://<?= esc($base ?: 'sygmasolarsuite.com') ?>/"><img src="<?= base_url('logo-sm.png') ?>" alt="" style="height:34px"> <img src="<?= base_url('wordmark-light.png') ?>" alt="Sygma Solar Suite" style="height:24px"></a></div></div>
<main class="container pb-5" style="max-width:1040px">
<div class="row g-4">
    <div class="col-lg-5">
        <div class="pitch p-4 h-100">
            <div class="small text-uppercase fw-bold amber mb-2">Free for <?= (int) $days ?> days · no card needed</div>
            <h1 class="h3 mb-3">Run your whole solar business from one place</h1>
            <p class="mb-3">You get every <b><?= esc($plan['title']) ?></b> feature during the trial<?= $users ? ', for up to ' . (int) $users . ' users' : '' ?>:</p>
            <ul class="list-unstyled mb-4 small">
                <li class="mb-2"><span class="tick">✓</span>Leads from Facebook, Instagram, Google, IndiaMART and your website, with follow-ups</li>
                <li class="mb-2"><span class="tick">✓</span>Quotations with PM Surya Ghar subsidy, savings and payback, shared on WhatsApp</li>
                <li class="mb-2"><span class="tick">✓</span>Project workflow: survey → installation → net meter → subsidy</li>
                <li class="mb-2"><span class="tick">✓</span>Invoices, receipts, bank loans, inventory and purchases</li>
                <li class="mb-2"><span class="tick">✓</span>AMC &amp; service tickets, customer status link</li>
                <li class="mb-2"><span class="tick">✓</span>Full accounts with Tally export, payroll, GST e-invoice</li>
                <li class="mb-2"><span class="tick">✓</span>3D roof design with sun &amp; shadow</li>
            </ul>
            <p class="small mb-0 opacity-75">After the trial, choose Basic, Business or Pro. Your data stays as it is.</p>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card"><div class="card-body p-4">
        <?php if ($mode === 'off'): ?>
            <h2 class="h4">Free trial</h2>
            <p>Online sign-up is closed right now. We will set up a trial for you.</p>
            <?php if ($wa): ?><a class="btn btn-amber" href="https://wa.me/<?= $wa ?>?text=<?= rawurlencode('Hi, I would like a free trial of Sygma Solar Suite.') ?>">Ask on WhatsApp</a><?php endif ?>
        <?php elseif ($done && $done['kind'] === 'instant'): ?>
            <h2 class="h4 text-success">Your free trial is ready 🎉</h2>
            <p>It runs until <b><?= date('d M Y', strtotime($done['until'])) ?></b>.</p>
            <p class="mb-1">Your address:</p>
            <p><a class="fw-bold fs-5" href="<?= esc($done['url']) ?>"><?= esc(preg_replace('#^https://|/login$#', '', $done['url'])) ?></a></p>
            <p>Sign in with <b><?= esc($done['email']) ?></b> and the password you chose. We have emailed these details to you as well.</p>
            <a class="btn btn-amber btn-lg" href="<?= esc($done['url']) ?>">Open Sygma Solar Suite</a>
            <p class="small text-muted mt-3 mb-0">Tip: on your phone, open the address and choose “Add to Home screen” to use it like an app.</p>
        <?php elseif ($done): ?>
            <h2 class="h4 text-success">Thank you! We have your request.</h2>
            <div class="thanks mb-3"><?= preg_replace('~(https?://[^\s<]+)~', '<a href="$1" target="_blank" rel="noopener">$1</a>', nl2br(esc($done['thanks'] ?? ''))) ?></div>
            <p class="small text-muted">We have emailed this to you as well. We will set up your own free trial and send the login to your email and WhatsApp shortly.</p>
            <?php if ($wa): ?><a class="btn btn-outline-success" href="https://wa.me/<?= $wa ?>?text=<?= rawurlencode('Hi, I just signed up for the Sygma Solar Suite free trial.') ?>">Message us on WhatsApp</a><?php endif ?>
        <?php else: ?>
            <h2 class="h4 mb-1">Start your free trial</h2>
            <p class="text-muted small mb-3"><?= (int) $days ?> days free · no card · cancel anytime</p>
            <?php if ($error): ?><div class="alert alert-danger py-2 small"><?= esc($error) ?></div><?php endif ?>
            <form method="post" action="<?= site_url('owner/trial') ?>" id="trialForm" novalidate><?= csrf_field() ?>
                <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label" for="t-name">Your name</label><input id="t-name" name="name" class="form-control" required maxlength="100" value="<?= $val('name') ?>" autocomplete="name"></div>
                    <div class="col-md-6"><label class="form-label" for="t-company">Company name</label><input id="t-company" name="company" class="form-control" required maxlength="120" value="<?= $val('company') ?>" autocomplete="organization"></div>
                    <div class="col-md-6"><label class="form-label" for="t-phone">Mobile (WhatsApp)</label><input id="t-phone" name="phone" type="tel" inputmode="numeric" class="form-control" required maxlength="14" value="<?= $val('phone') ?>" placeholder="10-digit mobile" autocomplete="tel"></div>
                    <div class="col-md-6"><label class="form-label" for="t-email">Email</label><input id="t-email" name="email" type="email" class="form-control" required maxlength="120" value="<?= $val('email') ?>" autocomplete="email"></div>
                    <div class="col-md-6"><label class="form-label" for="t-city">City</label><input id="t-city" name="city" class="form-control" maxlength="80" value="<?= $val('city') ?>"></div>
                    <div class="col-md-6"><label class="form-label" for="t-state">State</label><input id="t-state" name="state" class="form-control" maxlength="60" value="<?= $val('state') ?>" placeholder="e.g. Tamil Nadu"></div>
                    <?php if ($mode === 'instant'): ?>
                    <div class="col-12"><label class="form-label" for="t-code">Your Sygma address</label>
                        <div class="input-group"><input id="t-code" name="code" class="form-control" required maxlength="12" pattern="[a-z][a-z0-9]{1,11}" value="<?= $val('code') ?>" placeholder="yourcompany"><span class="input-group-text">.<?= esc($base) ?></span></div>
                        <div class="form-text">2–12 small letters or digits. You and your team open the software here.</div></div>
                    <div class="col-12"><label class="form-label" for="t-pass">Choose a password</label><input id="t-pass" name="password" type="password" class="form-control" required minlength="8" autocomplete="new-password"><div class="form-text">At least 8 characters. You sign in with your email and this password.</div></div>
                    <?php endif ?>
                    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="agree" value="1" id="t-agree" required <?= service('request')->getPost('agree') ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="t-agree">I agree to the <a href="https://<?= esc($base ?: 'sygmasolarsuite.com') ?>/privacy.html" target="_blank" rel="noopener">privacy policy</a> and to be contacted about my trial.</label></div></div>
                    <div class="col-12"><button class="btn btn-amber btn-lg w-100" id="t-go">Start my free trial</button>
                        <?php if ($mode === 'instant'): ?><div class="small text-muted text-center mt-2" id="t-wait" hidden>Setting up your company… this takes about a minute. Please keep this page open.</div><?php endif ?></div>
                </div>
            </form>
        <?php endif ?>
        </div></div>
        <?php if ($phone): ?><p class="small text-muted mt-3 text-center">Questions? Call / WhatsApp <a href="tel:<?= esc($phone) ?>"><?= esc($phone) ?></a></p><?php endif ?>
    </div>
</div>
</main>
<script>
(() => {
    const f = document.getElementById('trialForm');
    if (!f) return;
    const company = document.getElementById('t-company'), code = document.getElementById('t-code');
    if (code) {
        let touched = code.value !== '';
        code.addEventListener('input', () => { touched = true; code.value = code.value.toLowerCase().replace(/[^a-z0-9]/g, '').slice(0, 12); });
        company.addEventListener('input', () => {
            if (touched) return;
            let c = company.value.toLowerCase().replace(/[^a-z0-9]/g, '').replace(/(solar|power|energy|pvt|ltd|private|limited)+$/g, '');
            c = c.replace(/^[0-9]+/, '').slice(0, 12);
            code.value = c;
        });
    }
    f.addEventListener('submit', e => {
        if (!f.checkValidity()) { e.preventDefault(); f.reportValidity(); return; }
        const b = document.getElementById('t-go'); b.disabled = true; b.textContent = 'Please wait…';
        const w = document.getElementById('t-wait'); if (w) w.hidden = false;
    });
})();
</script>
</body>
</html>
