<?= $this->extend('owner/layout') ?>
<?= $this->section('content') ?>
<?php $new = empty($q['id']); $v = static fn ($k) => esc((string) old($k, $q[$k] ?? ''));
$items = (array) json_decode((string) ($q['items'] ?? ''), true); for ($i = count($items); $i < 3; $i++) { $items[] = ['d' => '', 'qty' => 1, 'rate' => '']; } ?>
<h1 class="h4 mb-3"><a href="<?= site_url('owner/quotes') ?>" class="text-decoration-none">Quotations</a> › <?= $new ? 'New quotation' : esc($q['quote_no']) ?></h1>
<form method="post" action="<?= site_url($new ? 'owner/quotes' : 'owner/quotes/' . $q['id']) ?>" autocomplete="off"><?= csrf_field() ?>
<input type="hidden" name="lead_id" value="<?= (int) $q['lead_id'] ?>">
<div class="row g-3">
<div class="col-lg-8">
<?php if ($new && ! empty($leads)): ?>
<div class="card mb-3 border border-warning-subtle"><div class="card-body py-2 d-flex flex-wrap align-items-center gap-2">
    <label class="small fw-semibold mb-0" for="pickLead"><i class="bi bi-person-lines-fill"></i> Fill from lead</label>
    <select id="pickLead" class="form-select form-select-sm" style="max-width:420px" onchange="if (this.value) location.href='<?= site_url('owner/quotes/new') ?>?lead=' + this.value">
        <option value="">— choose a lead —</option>
        <?php foreach ($leads as $ld): ?><option value="<?= $ld['id'] ?>" <?= (int) $q['lead_id'] === (int) $ld['id'] ? 'selected' : '' ?>><?= esc($ld['name']) ?><?= $ld['company_name'] ? ' – ' . esc($ld['company_name']) : '' ?><?= $ld['phone'] ? ' (' . esc($ld['phone']) . ')' : '' ?></option><?php endforeach ?>
    </select>
    <span class="small text-muted">or type the details below for someone who is not a lead.</span>
</div></div>
<?php endif ?>
<div class="card mb-3"><div class="card-body">
    <h2 class="h6">To</h2>
    <div class="row g-2">
        <div class="col-md-6"><label class="form-label small">Name *</label><input name="to_name" class="form-control form-control-sm" required value="<?= $v('to_name') ?>"></div>
        <div class="col-md-6"><label class="form-label small">Company</label><input name="to_company" class="form-control form-control-sm" value="<?= $v('to_company') ?>"></div>
        <div class="col-md-4"><label class="form-label small">Phone (WhatsApp)</label><input name="to_phone" class="form-control form-control-sm" value="<?= $v('to_phone') ?>"></div>
        <div class="col-md-8"><label class="form-label small">Email</label><input type="email" name="to_email" class="form-control form-control-sm" value="<?= $v('to_email') ?>"></div>
        <div class="col-md-8"><label class="form-label small">Address</label><input name="to_address" class="form-control form-control-sm" value="<?= $v('to_address') ?>"></div>
        <div class="col-md-4"><label class="form-label small">State (for GST)</label><input name="to_state" class="form-control form-control-sm" value="<?= $v('to_state') ?>"></div>
        <div class="col-md-4"><label class="form-label small">GSTIN</label><input name="to_gstin" class="form-control form-control-sm text-uppercase" maxlength="15" value="<?= $v('to_gstin') ?>"></div>
    </div>
</div></div>
<div class="card mb-3"><div class="card-body">
    <h2 class="h6">Offer</h2>
    <div class="row g-2">
        <?php $qPlans = \App\Libraries\Features::plans(); $qCur = (string) old('plan', $q['plan'] ?? ''); $qOpts = []; $qUsers = [];
            foreach ($qPlans as $pp) { $qOpts[$pp['title']] = $pp['title'] . ' – ' . ($pp['users'] ? $pp['users'] . ' users' : 'unlimited users'); $qUsers[$pp['title']] = $pp['users']; }
            if ($qCur !== '' && ! isset($qOpts[$qCur])) { $qOpts[$qCur] = $qCur; } $qOpts[''] = 'Custom'; ?>
        <div class="col-md-5"><label class="form-label small">Plan</label><select name="plan" id="qPlan" class="form-select form-select-sm"><?php foreach ($qOpts as $pv => $pl): ?><option value="<?= esc($pv) ?>" <?= $qCur === (string) $pv ? 'selected' : '' ?>><?= esc($pl) ?></option><?php endforeach ?></select></div>
        <div class="col-md-3"><label class="form-label small">Users</label><input type="number" min="1" name="users" id="qUsers" class="form-control form-control-sm" value="<?= $v('users') ?>" placeholder="Unlimited"><div class="form-text">Empty = unlimited</div></div>
        <div class="col-md-4"><label class="form-label small">GST %</label><input type="number" step="0.01" min="0" max="28" name="gst_rate" class="form-control form-control-sm" value="<?= $v('gst_rate') ?>"></div>
        <div class="col-md-6"><label class="form-label small">One-time setup fee ₹ (before GST)</label><input type="number" step="0.01" min="0" name="setup_fee" class="form-control form-control-sm calc" value="<?= $v('setup_fee') ?>" placeholder="e.g. 25000"></div>
        <div class="col-md-6"><label class="form-label small">Yearly subscription / AMC ₹ (before GST)</label><input type="number" step="0.01" min="0" name="yearly_fee" class="form-control form-control-sm calc" value="<?= $v('yearly_fee') ?>" placeholder="e.g. 4000"></div>
    </div>
    <div class="small fw-semibold mt-3 mb-1">Other lines (optional)</div>
    <?php foreach ($items as $it): ?>
    <div class="row g-2 mb-1"><div class="col-7"><input name="item_d[]" class="form-control form-control-sm" placeholder="e.g. Extra 5 users / data migration / on-site training" value="<?= esc((string) $it['d']) ?>"></div>
        <div class="col-2"><input type="number" step="0.01" min="0" name="item_qty[]" class="form-control form-control-sm calc" value="<?= esc((string) $it['qty']) ?>" title="Qty"></div>
        <div class="col-3"><input type="number" step="0.01" name="item_rate[]" class="form-control form-control-sm calc" placeholder="Rate ₹" value="<?= esc((string) $it['rate']) ?>"></div></div>
    <?php endforeach ?>
    <div class="text-end small mt-2" id="calc"></div>
</div></div>
</div>
<div class="col-lg-4">
<div class="card mb-3"><div class="card-body">
    <label class="form-label small">Valid until</label><input type="date" name="valid_until" class="form-control form-control-sm mb-2" value="<?= $v('valid_until') ?>">
    <label class="form-label small">Modules included</label><textarea name="modules" rows="5" class="form-control form-control-sm mb-2"><?= $v('modules') ?></textarea>
    <label class="form-label small">Terms</label><textarea name="terms" rows="6" class="form-control form-control-sm"><?= $v('terms') ?></textarea>
    <div class="form-text">Default terms, bank details and your GSTIN: <a href="<?= site_url('owner/business') ?>">Business details</a>.</div>
</div></div>
<button class="btn btn-primary w-100"><?= $new ? 'Save quotation' : 'Save changes' ?></button>
</div>
</div>
</form>
<script>
(() => { const f = document.querySelector('form'), out = document.getElementById('calc'), n = x => parseFloat(x) || 0;
  const run = () => { let s = n(f.setup_fee.value) + n(f.yearly_fee.value);
    const d = f.querySelectorAll('[name="item_qty[]"]'), r = f.querySelectorAll('[name="item_rate[]"]'); d.forEach((q, i) => s += n(q.value || 1) * n(r[i].value));
    const g = s * n(f.gst_rate.value) / 100, fmt = x => '₹' + x.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    out.innerHTML = 'Subtotal ' + fmt(s) + ' · GST ' + fmt(g) + ' · <b>Total ' + fmt(s + g) + '</b>'; };
  f.addEventListener('input', run); run();
  const pu = <?= json_encode($qUsers) ?>, ps = document.getElementById('qPlan');
  ps.addEventListener('change', () => { if (ps.value in pu) document.getElementById('qUsers').value = pu[ps.value] ?? ''; }); })();
</script>
<?= $this->endSection() ?>
