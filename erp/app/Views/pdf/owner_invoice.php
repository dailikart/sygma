<?php use App\Libraries\OwnerBilling as B;
echo view('pdf/_owner_head', ['biz' => $biz, 'title' => $biz['bizGstin'] ? 'TAX INVOICE' : 'INVOICE / RECEIPT', 'no' => $p['invoice_no'], 'date' => $p['paid_on']]); ?>
<table width="100%" style="margin-top:12px"><tr>
    <td width="60%" class="box"><span class="muted small">Bill to</span><br><b><?= esc($c['name']) ?></b><?= $c['contact_name'] ? '<br>' . esc($c['contact_name']) : '' ?>
        <?= $c['state'] ? '<br>' . esc($c['state']) : '' ?><?= $c['gstin'] ? '<br>GSTIN: ' . esc($c['gstin']) : '' ?><?= $c['phone'] ? '<br>' . esc($c['phone']) : '' ?><?= $c['email'] ? ' · ' . esc($c['email']) : '' ?></td>
    <td width="40%" class="box small">Account: https://<?= esc($c['domain']) ?>/<br>Paid on: <?= date('d M Y', strtotime($p['paid_on'])) ?>
        <?= $p['mode'] ? '<br>Mode: ' . esc(B::MODES[$p['mode']] ?? $p['mode']) : '' ?><?= $p['reference'] ? '<br>Ref: ' . esc($p['reference']) : '' ?>
        <?= $p['period_to'] ? '<br>Period: ' . date('d M Y', strtotime($p['period_from'])) . ' – ' . date('d M Y', strtotime($p['period_to'])) : '' ?></td>
</tr></table>
<table class="lines">
    <tr><th width="6%">#</th><th>Description</th><th width="12%">SAC</th><th class="r" width="20%">Amount</th></tr>
    <tr><td>1</td><td><?= esc((string) $p['description']) ?></td><td>998314</td><td class="r"><?= number_format((float) $p['amount'], 2) ?></td></tr>
    <?php foreach ((float) $p['gst'] > 0 ? B::taxSplit((float) $p['gst'], $c['state']) : [] as $t => $a): ?><tr><td colspan="3" class="r"><?= $t ?> @ <?= rtrim(rtrim(number_format((float) $p['gst_rate'] / ($t === 'IGST' ? 1 : 2), 2), '0'), '.') ?>%</td><td class="r"><?= number_format($a, 2) ?></td></tr><?php endforeach ?>
    <tr class="tot"><td colspan="3" class="r">Total (₹)</td><td class="r"><?= number_format((float) $p['total'], 2) ?></td></tr>
</table>
<p class="small"><b>Received with thanks.</b><?= $p['note'] ? ' ' . esc($p['note']) : '' ?></p>
<p class="small muted">This is a computer-generated <?= $biz['bizGstin'] ? 'invoice' : 'invoice and payment receipt' ?>.</p>
