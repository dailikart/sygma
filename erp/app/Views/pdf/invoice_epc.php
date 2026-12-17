<?php
/**
 * Tax invoice – EPC composite supply (one SAC line, advances deducted, equipment details).
 * Data: $inv, $customer, $lines, $payments (from Invoices::data()).
 */
$x      = \App\Libraries\InvoiceFormat::epc(get_defined_vars());
$inter  = $inv['gst_type'] === 'inter';
$r      = $x['rate'];
$rLabel = $x['mixed'] ? 'As per lines' : ($inter ? qty($r) . '% (IGST)' : qty($r) . '% (CGST ' . qty($r / 2) . '% + SGST ' . qty($r / 2) . '%)');
$taxH   = $inter ? 'IGST' : 'CGST+SGST';
$co     = (string) setting('Solar.companyName');
$addr1  = trim(preg_replace('/\s*[\r\n]+\s*/', ', ', (string) setting('Solar.companyAddress')), ', ');
$m      = static fn ($v) => money($v, false);
$neg    = static fn ($v) => '(' . money($v, false) . ')';
$cust   = $customer;
?>
<style>
body { font-family: dejavusans, sans-serif; font-size: 8pt; color: #111; }
table { width: 100%; border-collapse: collapse; }
.hd { text-align: center; }
.hd .co { font-size: 15pt; font-weight: bold; color: #1f4e79; letter-spacing: .5px; }
.hd .sub { font-size: 8.5pt; }
.hd .title { font-size: 13pt; font-weight: bold; color: #1f4e79; margin-top: 3px; }
.grid td { border: 1px solid #555; padding: 2px 4px; }
.grid .k { background: #d9e2f3; font-weight: bold; width: 22%; }
.box { border: 1px solid #555; padding: 4px 6px; vertical-align: top; background: #f2f5fb; }
.box .h { color: #1f4e79; font-weight: bold; }
.it th { background: #1f4e79; color: #fff; border: 1px solid #555; padding: 3px; font-size: 7.5pt; }
.it td { border: 1px solid #555; padding: 2px 4px; vertical-align: top; }
.r { text-align: right; } .c { text-align: center; }
.gt td { background: #d9e2f3; font-weight: bold; }
.adv td { color: #c00000; }
.net td { background: #1f4e79; color: #fff; font-weight: bold; }
.eq td { border: 1px solid #555; padding: 1px 4px; }
.eq .k { background: #d9e2f3; font-weight: bold; width: 22%; }
.eqh td { background: #1f4e79; color: #fff; font-weight: bold; text-align: center; }
.muted { color: #555; font-size: 7.5pt; }
.red { color: #c00000; }
.blue { color: #1f4e79; font-weight: bold; }
</style>

<div class="hd">
    <?php if ($logo = brand_img('logo', 'max-height:42px;max-width:160px')): ?><?= $logo ?><br><?php endif ?>
    <div class="co"><?= esc(strtoupper($co)) ?></div>
    <div class="sub"><?= esc($addr1) ?></div>
    <div class="sub"><?= setting('Solar.companyGstin') ? 'GSTIN: ' . esc(setting('Solar.companyGstin')) : '' ?><?= setting('Solar.companyPhone') ? ' | Ph: ' . esc(setting('Solar.companyPhone')) : '' ?></div>
    <div class="title">TAX INVOICE</div>
</div>

<?php if (! empty($inv['irn'])): ?>
<table style="margin:4px 0"><tr><td class="box" style="font-size:7.5pt">IRN: <?= esc($inv['irn']) ?><br>Ack No: <?= esc((string) $inv['irn_ack_no']) ?> &nbsp; Ack Date: <?= $inv['irn_ack_date'] ? date('d-m-Y H:i', strtotime($inv['irn_ack_date'])) : '' ?></td>
    <?php if (! empty($inv['irn_qr'])): ?><td style="width:30mm" class="r"><img src="<?= \App\Libraries\QrCode::dataUri((string) $inv['irn_qr']) ?>" style="width:28mm;height:28mm" alt=""></td><?php endif ?></tr></table>
<?php endif ?>
<?php if (! empty($inv['ewb_no'])): ?>
<table style="margin:4px 0"><tr><td class="box" style="font-size:7.5pt"><strong>E-way bill no.</strong> <?= esc($inv['ewb_no']) ?><?= ! empty($inv['ewb_date']) ? ' &nbsp; Date: ' . date('d-m-Y H:i', strtotime($inv['ewb_date'])) : '' ?><?= ! empty($inv['ewb_valid_upto']) ? ' &nbsp; Valid up to: ' . date('d-m-Y H:i', strtotime($inv['ewb_valid_upto'])) : '' ?><?= ! empty($inv['ewb_vehicle_no']) ? ' &nbsp; Vehicle: ' . esc($inv['ewb_vehicle_no']) : '' ?></td></tr></table>
<?php endif ?>

<table class="grid" style="margin-top:6px">
    <tr><td class="k">Invoice No:</td><td><?= esc($inv['invoice_no']) ?></td><td class="k">Invoice Date:</td><td><?= date('d/m/Y', strtotime($inv['invoice_date'])) ?></td></tr>
    <tr><td class="k">Place of Supply:</td><td><?= esc($x['pos']) ?></td><td class="k">SAC Code:</td><td><?= esc($x['sac']) ?></td></tr>
    <tr><td class="k">GST Rate:</td><td><?= esc($rLabel) ?></td><td class="k">Nature of Supply:</td><td><?= esc($x['nature']) ?></td></tr>
    <?php foreach (array_chunk($x['advances'], 2) as $ci => $pair): ?>
    <tr><?php foreach ($pair as $j => $a): ?><td class="k">Ref Receipt Voucher <?= $ci * 2 + $j + 1 ?>:</td><td><?= esc($a['no']) ?> dt.<?= date('d/m/Y', strtotime($a['date'])) ?></td><?php endforeach ?><?= count($pair) === 1 ? '<td class="k"></td><td></td>' : '' ?></tr>
    <?php endforeach ?>
</table>

<table style="margin-top:8px"><tr>
    <td class="box" style="width:50%"><span style="color:#1f4e79;font-weight:bold">Bill To:</span><br><strong><?= esc($cust['company'] ?: $cust['name']) ?></strong><br>
        <?= esc(trim(preg_replace('/\s*[\r\n]+\s*/', ', ', (string) $cust['address']), ', ')) ?><?= ($cust['city'] || $cust['pincode']) ? '<br>' . esc(trim($cust['city'] . ($cust['pincode'] ? ' - ' . $cust['pincode'] : ''))) : '' ?><?= $cust['state'] ? ', ' . esc($cust['state']) : '' ?>
        <br>GSTIN: <?= $cust['gstin'] ? esc($cust['gstin']) : 'Unregistered (B2C)' ?><?= $cust['eb_service_no'] ? '<br>EB Service No: ' . esc($cust['eb_service_no']) : '' ?></td>
    <td style="width:2%"></td>
    <td class="box" style="width:48%"><span style="color:#1f4e79;font-weight:bold">Supplier:</span><br><strong><?= esc($co) ?></strong><br><?= esc($addr1) ?>
        <?= setting('Solar.companyGstin') ? '<br>GSTIN: ' . esc(setting('Solar.companyGstin')) : '' ?><br>State: <?= esc($x['ourState']) ?></td>
</tr></table>

<table class="it" style="margin-top:8px">
    <thead><tr><th style="width:6%">S.No</th><th>Description</th><th style="width:9%">SAC</th><th style="width:13%">Taxable Value (₹)</th><th style="width:6%">GST%</th><th style="width:12%"><?= $taxH ?> (₹)</th><th style="width:13%">Total (₹)</th></tr></thead>
    <tbody>
    <?php foreach ($lines as $n => $l): ?>
        <tr><td class="c"><?= $n + 1 ?></td><td><?= nl2br(esc((string) $l['description'])) ?></td><td class="c"><?= esc((string) ($l['hsn'] ?: $x['sac'])) ?></td>
            <td class="r"><?= $m($l['amount']) ?></td><td class="c"><?= qty($l['tax_percent']) ?>%</td><td class="r"><?= $m($l['tax_amount']) ?></td><td class="r"><?= $m((float) $l['amount'] + (float) $l['tax_amount']) ?></td></tr>
    <?php endforeach ?>
    <tr class="gt"><td></td><td class="r">GROSS TOTAL</td><td></td><td class="r"><?= $m($inv['subtotal']) ?></td><td></td><td class="r"><?= $m($inv['tax_total']) ?></td><td class="r"><?= $m($inv['total']) ?></td></tr>
    <?php foreach ($x['advances'] as $a): ?>
        <tr class="adv"><td></td><td>Less: Advance — <?= esc($a['no']) ?> dt.<?= date('d/m/Y', strtotime($a['date'])) ?></td><td></td><td class="r"><?= $neg($a['taxable']) ?></td><td class="c"><?= qty($r) ?>%</td><td class="r"><?= $neg($a['gst']) ?></td><td class="r"><?= $neg($a['amount']) ?></td></tr>
    <?php endforeach ?>
    <tr class="net"><td></td><td class="r"><?= $x['advances'] ? 'NET BALANCE PAYABLE' : 'TOTAL PAYABLE' ?></td><td></td><td class="r"><?= $m($x['net']['taxable']) ?></td><td class="c"><?= qty($r) ?>%</td><td class="r"><?= $m($x['net']['gst']) ?></td><td class="r"><?= $m($x['net']['total']) ?></td></tr>
    </tbody>
</table>

<?php if ($x['equipment']): ?>
<table class="eq" style="margin-top:10px"><tr class="eqh"><td colspan="2">EQUIPMENT DETAILS (For Subsidy &amp; Net Metering Documentation)</td></tr></table>
<?php foreach ($x['equipment'] as $i => $e): ?>
<table class="eq" style="<?= $i ? 'margin-top:6px' : '' ?>">
    <tr><td class="k">Equipment</td><td><strong><?= esc($e['title']) ?></strong></td></tr>
    <tr><td class="k">Brand / Make</td><td><?= esc($e['brand'] ?: '—') ?></td></tr>
    <tr><td class="k">Model</td><td><?= esc($e['model']) ?></td></tr>
    <tr><td class="k">HSN Code</td><td><?= esc($e['hsn'] ?: '—') ?></td></tr>
    <tr><td class="k">Quantity</td><td><?= qty($e['qty']) . ' ' . esc($e['unit']) ?><?= $e['watt'] && $e['title'] === 'Solar PV Panels' ? ' × ' . $e['watt'] . ' Wp = ' . number_format($e['qty'] * $e['watt']) . ' Wp (' . qty($e['qty'] * $e['watt'] / 1000) . ' kW)' : '' ?></td></tr>
    <?php if ($e['serials']): ?><tr><td class="k"><?= count($e['serials']) > 1 ? 'Serial Numbers' : 'Serial Number' ?></td><td><?php if (count($e['serials']) === 1): ?><strong><?= esc($e['serials'][0]) ?></strong><?php else: foreach ($e['serials'] as $si => $s): ?><?= $si + 1 ?>. <?= esc($s) ?><?= $e['watt'] ? ' (' . $e['watt'] . ' Wp)' : '' ?><br><?php endforeach; endif ?></td></tr><?php endif ?>
</table>
<?php endforeach ?>
<?php endif ?>

<table style="margin-top:10px"><tr>
    <td class="box" style="width:50%;background:#fff">
        <strong>Amount in Words (<?= $x['advances'] ? 'Net Balance' : 'Total' ?>):</strong><br><?= esc(amount_in_words($x['net']['total'])) ?>
        <?php if ($x['legal']): ?><br><br><span class="muted"><em><?= esc($x['legal']) ?></em></span><?php endif ?>
    </td>
    <td class="box" style="width:50%">
        <span style="color:#1f4e79;font-weight:bold;font-size:10pt">GST Summary</span><br>
        Total Contract Value: ₹<?= $m($inv['total']) ?><br>
        Total Taxable Value: ₹<?= $m($inv['subtotal']) ?><br>
        <?php if ($inter): ?>Total IGST @ <?= qty($r) ?>%: ₹<?= $m($inv['tax_total']) ?><br>
        <?php else: $c = round((float) $inv['tax_total'] / 2, 2); ?>Total CGST @ <?= qty($r / 2) ?>%: ₹<?= $m($c) ?><br>Total SGST @ <?= qty($r / 2) ?>%: ₹<?= $m((float) $inv['tax_total'] - $c) ?><br><?php endif ?>
        <?php foreach ($x['advances'] as $i => $a): ?><span class="red">Advance <?= $i + 1 ?> (<?= esc($a['no']) ?>): ₹<?= $m($a['amount']) ?></span><br><?php endforeach ?>
        <span style="color:#1f4e79;font-weight:bold;font-size:10pt"><?= $x['advances'] ? 'NET BALANCE PAYABLE' : 'TOTAL PAYABLE' ?>: ₹<?= $m($x['net']['total']) ?></span>
    </td>
</tr></table>

<table style="margin-top:8px"><tr>
    <td class="box" style="width:50%;background:#fff"><?php if ($x['bank']): ?><span style="color:#1f4e79;font-weight:bold">Bank Details:</span><br><?= nl2br(esc($x['bank'])) ?><?php endif ?></td>
    <td class="box" style="width:50%;background:#fff">For <?= esc($co) ?><br><br>
        <table><tr><td style="width:45%">Authorised Signatory</td><td class="r"><?= brand_img('signature', 'max-height:38px;max-width:140px') ?> <?= brand_img('seal', 'max-height:44px;max-width:80px') ?></td></tr></table>
        <div style="text-align:right;color:#1f4e79;font-weight:bold">For <?= esc(strtoupper($co)) ?></div>
    </td>
</tr></table>
<?php if ($inv['notes']): ?><p class="muted"><?= nl2br(esc($inv['notes'])) ?></p><?php endif ?>
