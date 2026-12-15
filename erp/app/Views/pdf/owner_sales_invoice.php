<?php use App\Libraries\OwnerBilling as B; use App\Libraries\OwnerInvoices as I;
$bal = I::balance($inv);
echo view('pdf/_owner_head', ['biz' => $biz, 'title' => $biz['bizGstin'] ? 'TAX INVOICE' : 'INVOICE', 'no' => $inv['invoice_no'], 'date' => $inv['invoice_date']]); ?>
<table width="100%" style="margin-top:12px"><tr>
    <td width="60%" class="box"><span class="muted small">Bill to</span><br><b><?= esc($inv['to_name']) ?></b><?= $inv['to_contact'] ? '<br>' . esc($inv['to_contact']) : '' ?>
        <?= $inv['to_address'] ? '<br>' . esc($inv['to_address']) : '' ?><?= $inv['to_state'] && stripos((string) $inv['to_address'], (string) $inv['to_state']) === false ? '<br>' . esc($inv['to_state']) : '' ?>
        <?= $inv['to_gstin'] ? '<br>GSTIN: ' . esc($inv['to_gstin']) : '' ?><?= $inv['to_phone'] ? '<br>' . esc($inv['to_phone']) : '' ?><?= $inv['to_email'] ? ' · ' . esc($inv['to_email']) : '' ?></td>
    <td width="40%" class="box small">Invoice date: <?= date('d M Y', strtotime($inv['invoice_date'])) ?>
        <?= $inv['due_date'] ? '<br>Due date: <b>' . date('d M Y', strtotime($inv['due_date'])) . '</b>' : '' ?>
        <?= $inv['period_to'] ? '<br>Subscription period: ' . date('d M Y', strtotime($inv['period_from'])) . ' – ' . date('d M Y', strtotime($inv['period_to'])) : '' ?>
        <br>Status: <b><?= I::STATUS[$inv['status']][0] ?? $inv['status'] ?></b></td>
</tr></table>
<table class="lines">
    <tr><th width="6%">#</th><th>Description</th><th width="10%">SAC</th><th class="r" width="8%">Qty</th><th class="r" width="15%">Rate</th><th class="r" width="17%">Amount</th></tr>
    <?php foreach ($lines as $i => $l): ?><tr><td><?= $i + 1 ?></td><td><?= esc((string) $l['d']) ?></td><td>998314</td><td class="r"><?= rtrim(rtrim(number_format((float) $l['qty'], 2), '0'), '.') ?></td><td class="r"><?= number_format((float) $l['rate'], 2) ?></td><td class="r"><?= number_format((float) $l['amt'], 2) ?></td></tr><?php endforeach ?>
    <tr><td colspan="5" class="r">Subtotal</td><td class="r"><?= number_format((float) $inv['subtotal'], 2) ?></td></tr>
    <?php foreach ((float) $inv['gst'] > 0 ? B::taxSplit((float) $inv['gst'], $inv['to_state']) : [] as $t => $a): ?><tr><td colspan="5" class="r"><?= $t ?> @ <?= rtrim(rtrim(number_format((float) $inv['gst_rate'] / ($t === 'IGST' ? 1 : 2), 2), '0'), '.') ?>%</td><td class="r"><?= number_format($a, 2) ?></td></tr><?php endforeach ?>
    <tr class="tot"><td colspan="5" class="r">Total (₹)</td><td class="r"><?= number_format((float) $inv['total'], 2) ?></td></tr>
    <?php if ((float) $inv['paid'] > 0): ?><tr><td colspan="5" class="r">Received</td><td class="r"><?= number_format((float) $inv['paid'], 2) ?></td></tr>
    <tr><td colspan="5" class="r"><b>Balance due</b></td><td class="r"><b><?= number_format($bal, 2) ?></b></td></tr><?php endif ?>
</table>
<?php if ($bal > 0 && $biz['bizBank']): ?><p class="small"><b>Payment details</b><br><?= nl2br(esc($biz['bizBank'])) ?></p><?php endif ?>
<?php if ($inv['status'] === 'paid'): ?><p class="small"><b>Paid in full – thank you.</b></p><?php endif ?>
<?php if ($inv['note']): ?><p class="small"><?= esc($inv['note']) ?></p><?php endif ?>
<p class="small muted">This is a computer-generated invoice.</p>
