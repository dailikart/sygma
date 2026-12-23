<?= view('pdf/_style', ['docTitle' => 'PROFORMA INVOICE']) ?>
<table><tr>
    <td style="width:55%" class="box"><span class="muted">To</span><br><strong><?= esc($customer['name']) ?></strong><br>
        <?= nl2br(esc((string) $customer['address'])) ?><br><?= esc(trim(($customer['city'] ?? '') . ' ' . ($customer['state'] ?? '') . ' ' . ($customer['pincode'] ?? ''))) ?>
        <?= $customer['phone'] ? '<br>Ph: ' . esc($customer['phone']) : '' ?><?= $customer['gstin'] ? '<br>GSTIN: ' . esc($customer['gstin']) : '' ?></td>
    <td style="width:45%" class="box">Proforma No: <strong><?= esc($pf['proforma_no']) ?></strong><br>Date: <?= fdate($pf['proforma_date']) ?>
        <?= $pf['valid_until'] ? '<br>Valid until: ' . fdate($pf['valid_until']) : '' ?><br>System capacity: <?= qty($pf['capacity_kw']) ?> kW<?= $type ? ' ' . esc($type) : '' ?>
        <?= $pf['subsidy_type'] === 'subsidy' ? '<br>Scheme: PM Surya Ghar (subsidy)' : '' ?><?= ! empty($quote) ? '<br>Ref. quotation: ' . esc($quote['quote_no']) : '' ?></td>
</tr></table>
<br>
<table class="items">
    <thead><tr><th>#</th><th>Item</th><th>HSN</th><th class="r">Qty</th><th class="r">Rate</th><th class="r">GST %</th><th class="r">Amount</th></tr></thead>
    <tbody>
    <?php foreach (\App\Libraries\InvoiceFormat::lines($pf, $lines, $type ?? '') as $n => $l): ?>
        <tr><td><?= $n + 1 ?></td><td><?= esc($l['description']) ?></td><td><?= esc($l['hsn'] ?? '') ?></td><td class="r"><?= qty($l['qty']) ?></td><td class="r"><?= money($l['rate'], false) ?></td><td class="r"><?= esc(str_replace('GST ', '', $l['tax_label'])) ?></td><td class="r"><?= money($l['amount'], false) ?></td></tr>
    <?php endforeach ?>
    </tbody>
</table>
<?php $gs = \App\Libraries\InvoiceFormat::gstSummary($lines, $pf['gst_type']); ?>
<table class="items" style="width:70%;margin-top:6px"><thead><tr><th>GST rate</th><th class="r">Taxable</th><?= $pf['gst_type'] === 'inter' ? '<th class="r">IGST</th>' : '<th class="r">CGST</th><th class="r">SGST</th>' ?></tr></thead><tbody>
<?php foreach ($gs as $rate => $s): ?><tr><td><?= esc($rate) ?>%</td><td class="r"><?= money($s['taxable'], false) ?></td><?= $pf['gst_type'] === 'inter' ? '<td class="r">' . money($s['igst'], false) . '</td>' : '<td class="r">' . money($s['cgst'], false) . '</td><td class="r">' . money($s['sgst'], false) . '</td>' ?></tr><?php endforeach ?>
</tbody></table>
<table class="tot" style="margin-top:8px"><tr><td style="width:55%" class="muted"><?= amount_in_words((float) $pf['total']) ?></td><td>
    <table>
        <tr><td class="r">Sub Total</td><td class="r"><?= money($pf['subtotal']) ?></td></tr>
        <?php if ($pf['gst_type'] === 'inter'): ?><tr><td class="r">IGST</td><td class="r"><?= money($pf['tax_total']) ?></td></tr>
        <?php else: ?><tr><td class="r">CGST</td><td class="r"><?= money(round($pf['tax_total'] / 2, 2)) ?></td></tr><tr><td class="r">SGST</td><td class="r"><?= money($pf['tax_total'] - round($pf['tax_total'] / 2, 2)) ?></td></tr><?php endif ?>
        <tr><td class="r"><strong>Total</strong></td><td class="r"><strong><?= money($pf['total']) ?></strong></td></tr>
        <?php if ($advance > 0): ?><tr><td class="r">Advance received</td><td class="r"><?= money($advance) ?></td></tr>
        <tr><td class="r"><strong>Balance</strong></td><td class="r"><strong><?= money($pf['total'] - $advance) ?></strong></td></tr><?php endif ?>
    </table></td></tr></table>
<?php if ($payments): ?><p class="muted">Advance: <?= implode('; ', array_map(static fn ($p) => esc($p['receipt_no']) . ' dated ' . fdate($p['payment_date']) . ' – ' . money($p['amount']), $payments)) ?></p><?php endif ?>
<?php if ($pf['notes']): ?><p class="muted"><?= nl2br(esc($pf['notes'])) ?></p><?php endif ?>
<?php $bank = \App\Libraries\InvoiceFormat::bankText(); if ($bank): ?><p class="muted"><strong>Bank details:</strong> <?= nl2br(esc($bank)) ?></p><?php endif ?>
<p class="muted">This is a proforma invoice, not a tax invoice. The tax invoice is issued on delivery; any advance paid is adjusted in it.</p>
<br><table><tr><td class="muted">This is a computer generated document.</td><td class="r">For <?= esc(setting('Solar.companyName')) ?><br><?= brand_img('signature', 'max-height:40px;max-width:150px') ?: '<br><br>' ?><br>Authorised Signatory</td></tr></table>
