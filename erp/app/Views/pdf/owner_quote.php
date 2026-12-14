<?php use App\Libraries\OwnerBilling as B;
echo view('pdf/_owner_head', ['biz' => $biz, 'title' => 'QUOTATION', 'no' => $q['quote_no'], 'date' => $q['created_at']]); ?>
<table width="100%" style="margin-top:12px"><tr>
    <td width="60%" class="box"><span class="muted small">To</span><br><b><?= esc($q['to_name']) ?></b><?= $q['to_company'] ? '<br>' . esc($q['to_company']) : '' ?>
        <?= $q['to_address'] ? '<br>' . esc($q['to_address']) : '' ?><?= $q['to_gstin'] ? '<br>GSTIN: ' . esc($q['to_gstin']) : '' ?>
        <?= $q['to_phone'] ? '<br>' . esc($q['to_phone']) : '' ?><?= $q['to_email'] ? ' · ' . esc($q['to_email']) : '' ?></td>
    <td width="40%" class="box small"><b>Sygma Solar Suite</b> – solar business software<br>Plan: <?= esc((string) $q['plan']) ?><?= ($u = \App\Libraries\OwnerBilling::usersText($q)) !== '' ? '<br>Users: ' . esc($u) : '' ?>
        <?= $q['valid_until'] ? '<br>Valid until: <b>' . date('d M Y', strtotime($q['valid_until'])) . '</b>' : '' ?></td>
</tr></table>
<table class="lines">
    <tr><th width="6%">#</th><th>Description</th><th class="r" width="8%">Qty</th><th class="r" width="16%">Rate</th><th class="r" width="18%">Amount</th></tr>
    <?php foreach ($lines as $i => $l): ?><tr><td><?= $i + 1 ?></td><td><?= esc($l['d']) ?></td><td class="r"><?= rtrim(rtrim(number_format($l['qty'], 2), '0'), '.') ?></td><td class="r"><?= number_format($l['rate'], 2) ?></td><td class="r"><?= number_format($l['amt'], 2) ?></td></tr><?php endforeach ?>
    <tr><td colspan="4" class="r">Subtotal</td><td class="r"><?= number_format((float) $q['subtotal'], 2) ?></td></tr>
    <?php foreach ((float) $q['gst'] > 0 ? B::taxSplit((float) $q['gst'], $q['to_state']) : [] as $t => $a): ?><tr><td colspan="4" class="r"><?= $t ?> @ <?= rtrim(rtrim(number_format((float) $q['gst_rate'] / ($t === 'IGST' ? 1 : 2), 2), '0'), '.') ?>%</td><td class="r"><?= number_format($a, 2) ?></td></tr><?php endforeach ?>
    <tr class="tot"><td colspan="4" class="r">Total (₹)</td><td class="r"><?= number_format((float) $q['total'], 2) ?></td></tr>
</table>
<?php if ((float) $q['yearly_fee'] > 0 && (float) $q['setup_fee'] > 0): ?><p class="small">From the second year, only the yearly subscription: <b>₹<?= number_format((float) $q['yearly_fee'] * (1 + (float) $q['gst_rate'] / 100), 2) ?></b> per year including GST.</p><?php endif ?>
<?php if ($q['modules']): ?><p class="small"><b>Included modules:</b> <?= esc($q['modules']) ?></p><?php endif ?>
<?php if ($q['terms']): ?><p class="small"><b>Terms</b><br><?= nl2br(esc($q['terms'])) ?></p><?php endif ?>
<?php if ($biz['bizBank']): ?><p class="small"><b>Payment details</b><br><?= nl2br(esc($biz['bizBank'])) ?></p><?php endif ?>
<p class="small muted">View and accept online: <?= esc($link) ?></p>
