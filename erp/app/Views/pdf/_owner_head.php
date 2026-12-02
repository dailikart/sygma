<?php /* Shared header for the owner's quotation / invoice PDFs. $biz, $title, $no, $date */ ?>
<style>
    body { font-family: dejavusans; font-size: 9.5pt; color: #1c1917; }
    .hd td { vertical-align: top; }
    .biz { font-size: 8.5pt; color: #57534e; line-height: 1.45; }
    h1 { font-size: 15pt; margin: 0; color: #b45309; }
    .meta { font-size: 9pt; text-align: right; line-height: 1.6; }
    .box { border: 1px solid #e7e5e4; padding: 8px 10px; }
    table.lines { width: 100%; border-collapse: collapse; margin-top: 10px; }
    table.lines th { background: #1c1917; color: #fff; font-size: 8.5pt; padding: 6px; text-align: left; }
    table.lines td { border-bottom: 1px solid #e7e5e4; padding: 6px; font-size: 9pt; }
    .r, table.lines th.r { text-align: right; } .muted { color: #78716c; } .tot td { font-weight: bold; font-size: 10.5pt; border-top: 2px solid #1c1917; }
    .small { font-size: 8.5pt; line-height: 1.5; }
</style>
<table width="100%" cellpadding="0" cellspacing="0" style="background:#1c1917"><tr>
    <td style="padding:10px 12px;vertical-align:middle"><img src="<?= FCPATH ?>logo-sm.png" style="height:46px;vertical-align:middle"> <img src="<?= FCPATH ?>wordmark-light.png" style="height:34px;vertical-align:middle"></td>
    <td style="padding:10px 12px;text-align:right;vertical-align:middle;color:#fff;font-size:9pt"><span style="font-size:15pt;font-weight:bold;color:#fbbf24"><?= esc($title) ?></span><br><b><?= esc($no) ?></b><br>Date: <?= date('d M Y', strtotime($date)) ?></td>
</tr></table>
<table class="hd" width="100%" style="margin-top:8px"><tr>
    <td><span style="font-size:12pt;font-weight:bold"><?= esc($biz['bizName']) ?></span>
        <div class="biz"><?= nl2br(esc($biz['bizAddress'])) ?><?= $biz['bizState'] && stripos((string) $biz['bizAddress'], (string) $biz['bizState']) === false ? '<br>' . esc($biz['bizState']) : '' ?>
            <?= $biz['bizGstin'] ? '<br>GSTIN: ' . esc($biz['bizGstin']) : '' ?><?= $biz['bizPhone'] ? '<br>Phone: ' . esc($biz['bizPhone']) : '' ?><?= $biz['bizEmail'] ? ' · ' . esc($biz['bizEmail']) : '' ?></div></td>
</tr></table>
