<?php use App\Libraries\OwnerBilling as B; use App\Libraries\OwnerInvoices as I;
$after = round((float) $inv['total'] - (float) (\App\Libraries\Saas::db()->table(B::T_PAYMENTS)->selectSum('total', 's')->where('invoice_id', $inv['id'])->where('id <=', $p['id'])->get()->getRow()->s ?? 0), 2);
echo view('pdf/_owner_head', ['biz' => $biz, 'title' => 'PAYMENT RECEIPT', 'no' => $p['invoice_no'], 'date' => $p['paid_on']]); ?>
<table width="100%" style="margin-top:12px"><tr>
    <td width="60%" class="box"><span class="muted small">Received from</span><br><b><?= esc($inv['to_name']) ?></b><?= $inv['to_contact'] ? '<br>' . esc($inv['to_contact']) : '' ?>
        <?= $inv['to_gstin'] ? '<br>GSTIN: ' . esc($inv['to_gstin']) : '' ?><?= $inv['to_phone'] ? '<br>' . esc($inv['to_phone']) : '' ?></td>
    <td width="40%" class="box small">Receipt date: <?= date('d M Y', strtotime($p['paid_on'])) ?>
        <?= $p['mode'] ? '<br>Mode: ' . esc(B::MODES[$p['mode']] ?? $p['mode']) : '' ?><?= $p['reference'] ? '<br>Ref: ' . esc($p['reference']) : '' ?></td>
</tr></table>
<table class="lines">
    <tr><th>Towards</th><th class="r" width="22%">Invoice total</th><th class="r" width="22%">Amount received</th></tr>
    <tr><td>Invoice <?= esc($inv['invoice_no']) ?> dated <?= date('d M Y', strtotime($inv['invoice_date'])) ?><?php foreach (I::lines($inv) as $l): ?><br><span class="muted"><?= esc((string) $l['d']) ?></span><?php endforeach ?></td>
        <td class="r"><?= number_format((float) $inv['total'], 2) ?></td><td class="r"><?= number_format((float) $p['total'], 2) ?></td></tr>
    <tr class="tot"><td colspan="2" class="r">Received (₹)</td><td class="r"><?= number_format((float) $p['total'], 2) ?></td></tr>
    <tr><td colspan="2" class="r">Balance on the invoice after this payment</td><td class="r"><?= number_format(max(0, $after), 2) ?></td></tr>
</table>
<p class="small"><b>Received with thanks.</b><?= $p['note'] ? ' ' . esc($p['note']) : '' ?><?= $after <= 0 && $inv['period_to'] ? ' Subscription period ' . date('d M Y', strtotime($inv['period_from'])) . ' – ' . date('d M Y', strtotime($inv['period_to'])) . '.' : '' ?></p>
<p class="small muted">This is a computer-generated receipt.</p>
