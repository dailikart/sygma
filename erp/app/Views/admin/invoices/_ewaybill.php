<?php
/** E-way bill box on the invoice page. @var array $inv @var array $customer */
use App\Libraries\EWayBill;

if (! \App\Libraries\Features::on('invoices.einvoice') || ! EWayBill::ready($inv) || $inv['status'] === 'cancelled') {
    return;
}
$need = EWayBill::needed($inv);
if (! $need['lines']) {
    return;     // services only (or no lines): nothing is moved
}
$b2b       = trim((string) $customer['gstin']) !== '';
$withIrn   = $b2b && empty($inv['irn']);
[$bill, $errors] = EWayBill::build((int) $inv['id']);
$terr      = EWayBill::transportErrors($inv);
$vehicle   = $inv['ewb_vehicle_no'] ?: EWayBill::suggestVehicle($inv);
$hasSite   = ! empty($inv['project_id']) && EWayBill::shipTo(['ewb_ship_site' => 1] + $inv, $customer) !== null;
$sheet     = EWayBill::sheet((int) $inv['id']);
$open      = ! $inv['ewb_no'] && $need['need'] && ! EWayBill::hasTransport($inv);
?>
<div class="card mb-3 no-print <?= $inv['ewb_no'] ? 'border-success' : '' ?>" id="ewaybill"><div class="card-body py-2">
    <div class="d-flex flex-wrap gap-2 align-items-center">
        <strong><i class="bi bi-truck"></i> E-way bill</strong>
        <?php if ($inv['ewb_no']): ?>
            <span class="badge text-bg-success">EWB <?= esc($inv['ewb_no']) ?></span>
            <span class="small text-muted"><?= $inv['ewb_date'] ? fdate($inv['ewb_date'], true) : '' ?><?= $inv['ewb_valid_upto'] ? ' · valid up to ' . fdate($inv['ewb_valid_upto'], true) : '' ?></span>
        <?php elseif ($need['need']): ?>
            <span class="badge text-bg-warning">Needed</span><span class="small text-muted">goods worth <?= money($need['goods']) ?> (over ₹50,000)</span>
        <?php else: ?>
            <span class="badge text-bg-light border">Not needed</span><span class="small text-muted">goods worth <?= money($need['goods']) ?>, under ₹50,000</span>
        <?php endif ?>
        <?php if (! $inv['ewb_no'] && $bill): ?>
            <a href="<?= site_url('admin/ewaybill/' . $inv['id'] . '/json') ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-filetype-json"></i> E-way bill JSON</a>
            <a href="https://ewaybillgst.gov.in/" target="_blank" rel="noopener" class="small">Open portal</a>
        <?php endif ?>
        <button type="button" class="btn btn-sm btn-outline-secondary ms-auto" data-bs-toggle="collapse" data-bs-target="#ewbBody"><?= $inv['ewb_no'] ? 'Details' : 'Transport &amp; e-way bill no.' ?></button>
    </div>
    <?php if (! $inv['ewb_no'] && $need['need']): ?>
    <div class="small text-muted mt-1">
        <?php if ($withIrn): ?>Easiest: enter the transport below, then download the <a href="#einvoice-box">e-invoice JSON</a>: the e-invoice portal gives the IRN <b>and</b> the e-way bill together.
        <?php else: ?>Enter the transport below, then upload the <b>E-way bill JSON</b> on ewaybillgst.gov.in (e-Waybill → Generate Bulk), or type the details from the list below.<?php endif ?>
        Vehicle not known yet? Leave it empty: Part A is made now and the vehicle is added on the portal before the goods move.
    </div>
    <?php endif ?>
    <?php if ($terr): ?><ul class="small text-danger mb-1 mt-1"><?php foreach ($terr as $e): ?><li><?= esc($e) ?></li><?php endforeach ?></ul><?php endif ?>

    <div class="collapse<?= $open || $terr ? ' show' : '' ?> mt-2" id="ewbBody">
        <?php if (can('invoices.manage')): ?>
        <form method="post" action="<?= site_url('admin/ewaybill/' . $inv['id'] . '/transport') ?>"><?= csrf_field() ?>
            <div class="row g-2 small">
                <div class="col-md-2"><label class="form-label small mb-0">Mode</label><select name="ewb_mode" class="form-select form-select-sm"><option value="">Not yet (Part A only)</option><?php foreach (EWayBill::MODES as $k => $m): ?><option value="<?= $k ?>" <?= (string) $inv['ewb_mode'] === (string) $k || (! $inv['ewb_mode'] && $vehicle && (string) $k === '1') ? 'selected' : '' ?>><?= $m ?></option><?php endforeach ?></select></div>
                <div class="col-md-2"><label class="form-label small mb-0">Vehicle no.</label><input name="ewb_vehicle_no" class="form-control form-control-sm text-uppercase" maxlength="20" placeholder="TN45AB1234" value="<?= esc($vehicle) ?>"><?php if (! $inv['ewb_vehicle_no'] && $vehicle): ?><div class="form-text">from the dispatch</div><?php endif ?></div>
                <div class="col-md-2"><label class="form-label small mb-0">Vehicle type</label><select name="ewb_vehicle_type" class="form-select form-select-sm"><option value="R">Regular</option><option value="O" <?= $inv['ewb_vehicle_type'] === 'O' ? 'selected' : '' ?>>Over-dimensional cargo</option></select></div>
                <div class="col-md-2"><label class="form-label small mb-0">Distance km</label><input name="ewb_distance" type="number" min="0" max="4000" class="form-control form-control-sm" value="<?= (int) $inv['ewb_distance'] ?>"><div class="form-text">0 = portal works it out</div></div>
                <div class="col-md-2"><label class="form-label small mb-0">Transporter ID</label><input name="ewb_transporter_id" class="form-control form-control-sm text-uppercase" maxlength="15" placeholder="GSTIN / TRANSIN" value="<?= esc((string) $inv['ewb_transporter_id']) ?>"></div>
                <div class="col-md-2"><label class="form-label small mb-0">Transporter name</label><input name="ewb_transporter_name" class="form-control form-control-sm" maxlength="100" value="<?= esc((string) $inv['ewb_transporter_name']) ?>"></div>
                <div class="col-md-3"><label class="form-label small mb-0">Transport doc no. (LR / RR / airway bill)</label><input name="ewb_doc_no" class="form-control form-control-sm" maxlength="15" value="<?= esc((string) $inv['ewb_doc_no']) ?>"></div>
                <div class="col-md-2"><label class="form-label small mb-0">Doc date</label><input name="ewb_doc_date" type="date" class="form-control form-control-sm" value="<?= esc((string) $inv['ewb_doc_date']) ?>"></div>
                <?php if ($hasSite): ?>
                <div class="col-md-7 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="ewb_ship_site" value="1" id="ewbSite" <?= $inv['ewb_ship_site'] ? 'checked' : '' ?>><label class="form-check-label" for="ewbSite">Deliver to the project site (Bill to – Ship to), not the billing address</label></div></div>
                <?php else: ?><input type="hidden" name="ewb_ship_site" value="<?= (int) $inv['ewb_ship_site'] ?>"><?php endif ?>
            </div>
            <button class="btn btn-sm btn-primary mt-2">Save transport details</button>
            <?php if ($withIrn): ?><span class="small text-muted ms-2">They also go into this invoice's e-invoice JSON.</span><?php endif ?>
        </form>
        <?php endif ?>

        <?php if (! $inv['ewb_no'] && $errors): ?>
        <div class="small text-danger mt-2">E-way bill JSON not ready yet:</div><ul class="small text-danger mb-1"><?php foreach ($errors as $e): ?><li><?= esc($e) ?></li><?php endforeach ?></ul>
        <?php endif ?>

        <details class="small mt-2"><summary>Details to type in on the portal (Part A and Part B)</summary>
            <table class="table table-sm mb-1 mt-1"><?php foreach ($sheet as $part => $rows): ?><tr><th colspan="2" class="table-light"><?= $part ?></th></tr><?php foreach ($rows as $k => $v): ?><tr><td class="text-muted" style="width:30%"><?= esc($k) ?></td><td><?= nl2br(esc((string) $v)) ?></td></tr><?php endforeach ?><?php endforeach ?></table>
            <div class="text-muted">Installation and other services are left out: an e-way bill is only for goods.</div>
        </details>

        <?php if (can('invoices.manage')): ?>
        <form method="post" action="<?= site_url('admin/ewaybill/' . $inv['id'] . '/no') ?>" class="row g-2 small mt-1 align-items-end"><?= csrf_field() ?>
            <div class="col-md-3"><label class="form-label small mb-0">E-way bill no. (12 digits, from the portal)</label><input name="ewb_no" class="form-control form-control-sm" maxlength="14" value="<?= esc((string) $inv['ewb_no']) ?>"></div>
            <div class="col-md-3"><label class="form-label small mb-0">Generated on</label><input name="ewb_date" type="datetime-local" class="form-control form-control-sm" value="<?= $inv['ewb_date'] ? date('Y-m-d\TH:i', strtotime($inv['ewb_date'])) : '' ?>"></div>
            <div class="col-md-3"><label class="form-label small mb-0">Valid up to</label><input name="ewb_valid_upto" type="datetime-local" class="form-control form-control-sm" value="<?= $inv['ewb_valid_upto'] ? date('Y-m-d\TH:i', strtotime($inv['ewb_valid_upto'])) : '' ?>"></div>
            <div class="col-md-3 d-flex gap-2"><button class="btn btn-sm btn-success">Save e-way bill no.</button>
                <?php if ($inv['ewb_no']): ?><button name="clear" value="1" class="btn btn-sm btn-outline-danger" formnovalidate data-confirm="Remove the e-way bill no. (e.g. it was cancelled on the portal)?">Remove</button><?php endif ?></div>
        </form>
        <?php endif ?>
    </div>
</div></div>
