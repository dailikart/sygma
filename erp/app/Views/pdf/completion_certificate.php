<?php
/** Work completion certificate (bank-loan customers), laid out like the company's own certificate. */
$serials = \App\Libraries\InvoiceFormat::serialList($d['module_serials']);
$land    = ! empty($landscape);
$cols    = $land ? (count($serials) > 12 ? 6 : (count($serials) > 4 ? 4 : 2)) : (count($serials) > 24 ? 4 : (count($serials) > 8 ? 3 : 2));
$rows    = array_chunk($serials, $cols);
$c1      = '#0F5A7F';
$wp      = static fn (string $v) => $v === '' ? '' : (preg_match('/[a-z]/i', $v) ? $v : $v . 'Wp');
$addr    = array_filter([trim($d['address'], ', ') !== '' ? trim($d['address'], ', ') . ',' : '', $d['district'] !== '' ? 'District: ' . $d['district'] . ',' : '',
    $d['state'] !== '' ? 'State: ' . mb_strtoupper($d['state']) . ',' : '', $d['pincode'] !== '' ? 'PIN Code: ' . $d['pincode'] : '']);
?>
<style>
body { font-family: dejavusans, sans-serif; font-size: 9.5pt; color: #222; }
table { width: 100%; border-collapse: collapse; }
.lh td { vertical-align: middle; }
.co { font-size: 24pt; font-weight: bold; color: <?= $c1 ?>; }
.tag { font-size: 9pt; font-weight: bold; color: <?= $c1 ?>; text-transform: uppercase; }
.sm { font-size: 8pt; color: #333; }
.ct td { border: 1px solid #555; padding: <?= $land ? '3px 6px' : '5px 6px' ?>; vertical-align: middle; }
.ct .h { background: #e9ecef; font-weight: bold; text-align: center; }
.ct .n { width: 9%; text-align: center; font-weight: bold; }
.ct .k { width: 18%; font-size: 8.5pt; }
.ct .sec { background: #e9ecef; font-weight: bold; text-align: center; padding: 6px; }
.sr td { border: 1px solid #999; padding: 3px 6px; font-size: 9pt; }
</style>
<div class="sm" style="color:#444"><?= setting('Solar.companyGstin') ? 'TIN / GSTIN NO: ' . esc((string) setting('Solar.companyGstin')) : '' ?></div>
<table class="lh" style="margin-top:4px"><tr>
    <td style="width:22%"><?= brand_img('logo', 'max-height:70px;max-width:120px') ?></td>
    <td style="text-align:center">
        <div class="co"><?= esc(mb_strtoupper((string) setting('Solar.companyName'))) ?></div>
        <?php if ($tag = trim((string) setting('Solar.companyTagline'))): ?><div class="tag"><?= esc($tag) ?></div><?php endif ?>
        <div class="sm" style="font-weight:bold;margin-top:3px"><?= esc(str_replace("\n", ', ', trim((string) setting('Solar.companyAddress')))) ?></div>
        <div class="sm" style="font-weight:bold;color:<?= $c1 ?>"><?= esc(implode(' / ', array_filter([setting('Solar.companyEmail') ? 'Email: ' . setting('Solar.companyEmail') : '', setting('Solar.companyPhone') ? 'Ph.: ' . setting('Solar.companyPhone') : '']))) ?></div>
    </td>
    <td style="width:12%"></td>
</tr></table>
<hr style="color:<?= $c1 ?>;height:1px;margin:6px 0 10px">
<div style="text-align:center;font-size:13pt;font-weight:bold;text-decoration:underline">WORK COMPLETION CERTIFICATE</div>
<div style="text-align:center;font-size:8.5pt;font-weight:bold;margin:4px 0 10px"><?= esc($d['title']) ?></div>

<table class="ct">
    <tr><td class="h n">S. No</td><td class="h" style="width:18%">Particulars</td><td class="h" colspan="3">Observed Data</td></tr>
    <tr><td class="n">1</td><td class="k">Name of the Customer</td><td colspan="3"><?= esc($d['customer_name']) ?></td></tr>
    <tr><td class="n">2</td><td class="k">Address of the Customer</td><td colspan="3"><?= implode('<br>', array_map('esc', $addr)) ?></td></tr>
    <tr><td class="n">3</td><td class="k">Contact Number</td><td colspan="3"><?= esc($d['phone']) ?></td></tr>
    <tr><td class="n">4</td><td class="k">Capacity</td><td colspan="3"><?= esc($d['capacity']) ?><?= $d['capacity'] !== '' && ! preg_match('/[a-z]/i', $d['capacity']) ? ' kW' : '' ?></td></tr>
    <tr><td class="n">5</td><td class="k">EB Number</td><td colspan="3"><?= esc($d['eb_no']) ?></td></tr>
    <tr><td class="sec" colspan="5">SOLAR MODULE DETAILS</td></tr>
    <tr><td class="n">(i)</td><td class="k">Solar Module Serial. No</td><td colspan="3" style="padding:0">
        <?php if ($rows): ?><table class="sr"><?php foreach ($rows as $r): ?><tr><?php for ($i = 0; $i < $cols; $i++): ?><td style="width:<?= round(100 / $cols, 2) ?>%"><?= esc($r[$i] ?? '') ?></td><?php endfor ?></tr><?php endforeach ?></table><?php else: ?>&nbsp;<?php endif ?></td></tr>
    <tr><td class="n">(ii)</td><td class="k">Module Make</td><td style="width:37%"><?= esc($d['module_make']) ?></td><td class="k" style="width:14%">Type Of Module</td><td><?= esc($d['module_type']) ?></td></tr>
    <tr><td class="n">(iii)</td><td class="k">Capacity Of Each Module</td><td><?= esc($wp($d['module_watt'])) ?></td><td class="k">Number of Module</td><td><?= esc($d['module_count'] !== '' ? $d['module_count'] : (string) count($serials)) ?></td></tr>
    <tr><td class="n">(iv)</td><td class="k">Total Capacity Of Module</td><td colspan="3"><?= esc(\App\Libraries\CompletionCert::totalWp($d)) ?></td></tr>
    <tr><td class="sec" colspan="5">GRID TIE PCU DETAILS</td></tr>
    <tr><td class="n">(i)</td><td class="k">PCU Make/Model</td><td><?= esc($d['pcu_make']) ?></td><td class="k">PCU Capacity</td><td><?= esc($d['pcu_capacity']) ?></td></tr>
    <tr><td class="n">(ii)</td><td class="k">PCU Serial. No</td><td><?= esc($d['pcu_serial']) ?></td><td class="k">AC Connection</td><td style="font-weight:bold"><?= esc($d['ac_phase']) ?></td></tr>
</table>

<table style="margin-top:<?= $land ? 8 : 16 ?>px"><tr><td style="width:50%"></td><td style="text-align:right">
    <div style="font-weight:bold">For <?= esc(mb_strtoupper((string) setting('Solar.companyName'))) ?></div>
    <div style="font-weight:bold;font-size:8.5pt;margin-bottom:4px">Proprietor / Authorised Signatory</div>
    <?= brand_img('seal', 'max-height:60px;max-width:80px') ?> <?= brand_img('signature', 'max-height:45px;max-width:120px') ?>
    <div style="margin-top:4px">DATE: <?= esc(mb_strtoupper(date('d-M-Y', strtotime($d['date'])))) ?></div>
</td></tr></table>
