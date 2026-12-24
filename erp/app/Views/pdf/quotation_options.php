<?php
/**
 * Template 3: modern proposal. Options table (the open quotations for the same lead
 * on the same day), then for each option: system, bill of materials, savings, price
 * with subsidy, payment milestones, bank, environmental benefits; terms, acceptance, QR.
 * Texts are edited in Settings → Quotation PDF template (Template 3).
 */
use App\Libraries\QuickQuote as QQ;

$options = $options ?? \App\Controllers\Admin\Quotations::optionsFor($q);
$co      = (string) setting('Solar.companyName');
$rs      = static fn ($n) => preg_replace('/\.00$/', '', money(round((float) $n)));
$num     = static fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
$lines0  = static fn (string $key): array => array_values(array_filter(array_map('trim', explode("\n", str_replace('{company}', $co, (string) setting('Solar.' . $key)))), 'strlen'));

// Sales person: the lead's assigned person, else whoever made the quotation.
$advisor = null;
if (empty($sample)) {
    $uid = $q['lead_id'] ? (int) db_connect()->table('leads')->select('assigned_to')->where('id', $q['lead_id'])->get()->getRow('assigned_to') : 0;
    $uid = $uid ?: (int) $q['created_by'];
    $advisor = $uid ? db_connect()->table('users')->select('username, phone')->where('id', $uid)->get()->getRowArray() : null;
} else {
    $advisor = ['username' => 'Sample Sales Person', 'phone' => (string) setting('Solar.companyPhone')];
}
$mode = '';
if (empty($sample) && ($q['lead_id'] || $q['customer_id'])) {
    $mode = (string) db_connect()->table($q['customer_id'] ? 'customers' : 'leads')->select('payment_mode')->where('id', $q['customer_id'] ?: $q['lead_id'])->get()->getRow('payment_mode');
}
$modeText = ['cash' => 'Cash / self-funded', 'loan' => 'Bank loan'][$mode] ?? '';

// Small line icons for the bill of materials.
$svg = static function (string $kind): string {
    $p = [
        'panel'     => '<rect x="3" y="5" width="18" height="12" fill="#1e3a8a"/><path d="M3 9h18M3 13h18M9 5v12M15 5v12" stroke="#93c5fd" stroke-width="0.8"/><path d="M12 17v3M8 20h8" stroke="#475569" stroke-width="1.2"/>',
        'inverter'  => '<rect x="5" y="3" width="14" height="18" rx="2" fill="#e2e8f0" stroke="#475569"/><rect x="8" y="6" width="8" height="4" fill="#16a34a"/><circle cx="9" cy="15" r="1" fill="#475569"/><circle cx="12" cy="15" r="1" fill="#475569"/><circle cx="15" cy="15" r="1" fill="#475569"/>',
        'box'       => '<rect x="4" y="5" width="16" height="14" rx="1.5" fill="#f1f5f9" stroke="#64748b"/><rect x="7" y="9" width="2.5" height="6" fill="#3b82f6"/><rect x="11" y="9" width="2.5" height="6" fill="#ef4444"/><rect x="15" y="9" width="2.5" height="6" fill="#3b82f6"/>',
        'cable'     => '<circle cx="11" cy="11" r="7" fill="none" stroke="#111827" stroke-width="2.5"/><circle cx="11" cy="11" r="3" fill="none" stroke="#111827" stroke-width="1.5"/><path d="M16 16l5 5" stroke="#dc2626" stroke-width="2"/>',
        'earth'     => '<path d="M12 3v11" stroke="#15803d" stroke-width="2"/><path d="M6 14h12M8 17h8M10 20h4" stroke="#b45309" stroke-width="2"/>',
        'la'        => '<path d="M10 3v18M7 21h6" stroke="#475569" stroke-width="1.6"/><path d="M16 4l-3 5h3l-3 5" stroke="#f59e0b" stroke-width="1.6" fill="none"/>',
        'connector' => '<path d="M3 15l6-3 3 3-6 3z" fill="#111827"/><path d="M12 12l6-3 3 3-6 3z" fill="#111827"/><circle cx="17" cy="6" r="2" fill="none" stroke="#f59e0b" stroke-width="1.5"/>',
        'conduit'   => '<path d="M5 18h7a3 3 0 0 0 3-3V5" fill="none" stroke="#94a3b8" stroke-width="3"/><rect x="13" y="3" width="4" height="2" fill="#64748b"/>',
        'structure' => '<path d="M3 9l18-5M5 9v11M12 7v13M19 5v15M5 14l7-2 7-2" stroke="#64748b" stroke-width="1.3" fill="none"/>',
        'civil'     => '<rect x="5" y="6" width="14" height="14" rx="2" fill="#f1f5f9" stroke="#64748b"/><rect x="9" y="11" width="6" height="3" fill="#1e3a8a"/>',
        'work'      => '<path d="M14.5 4.5a4 4 0 0 0-5 5L4 15l3 3 5.5-5.5a4 4 0 0 0 5-5l-2.5 2.5-2-.5-.5-2z" fill="#0f766e"/>',
        'misc'      => '<circle cx="9" cy="14" r="5" fill="none" stroke="#111827" stroke-width="2"/><path d="M13 10l6-6" stroke="#475569" stroke-width="1.5"/>',
    ][$kind] ?? '';

    return '<img src="data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24">' . $p . '</svg>') . '" style="width:6.5mm;height:6.5mm">';
};
$kindOf = static fn (string $n): string => match (true) {
    (bool) preg_match('/struct|mount|rafter|purlin|leg/i', $n)                 => 'structure',
    (bool) preg_match('/panel|module|\bpv\b(?!c)/i', $n)                        => 'panel',
    (bool) preg_match('/inverter/i', $n)                                       => 'inverter',
    (bool) preg_match('/acdb|dcdb|\bdb\b|distribution|protection|mcb/i', $n)   => 'box',
    (bool) preg_match('/arrest/i', $n)                                         => 'la',
    (bool) preg_match('/earth/i', $n)                                          => 'earth',
    (bool) preg_match('/cable|wire/i', $n)                                     => 'cable',
    (bool) preg_match('/mc4|connector|lug/i', $n)                              => 'connector',
    (bool) preg_match('/pipe|conduit|clamp|elbow|bend|hose/i', $n)             => 'conduit',
    (bool) preg_match('/civil|column|cement|chemical|bag/i', $n)               => 'civil',
    (bool) preg_match('/install|commission|transport|labour|service|document/i', $n) => 'work',
    default => 'misc',
};

// Everything one option needs.
$prep = static function (array $o) use ($num): array {
    $q = $o['q']; $qq = $o['qq'] ?? null; $sz = $qq['size'] ?? [];
    $bom = [];
    if (! empty($qq['bom'])) {
        foreach ($qq['bom'] as $b) {
            $bom[] = ['item' => (string) $b['item'], 'spec' => trim(implode(' ', array_filter([(string) $b['make'], (string) $b['desc']]))), 'qty' => trim(QQ::fmt((float) $b['qty']) . ' ' . $b['uom'])];
        }
    } else {
        $ids    = array_filter(array_column($o['lines'], 'item_id'));
        $brands = $ids ? array_column(db_connect()->table('items')->select('id, brand')->whereIn('id', $ids)->get()->getResultArray(), 'brand', 'id') : [];
        foreach ($o['lines'] as $l) {
            [$item, $spec] = array_pad(array_map('trim', preg_split('/\s+[–-]\s+/u', (string) $l['description'], 2)), 2, '');
            $bom[] = ['item' => $item, 'spec' => trim(($brands[$l['item_id'] ?? 0] ?? '') . ' ' . $spec), 'qty' => qty($l['qty'])];
        }
    }
    $panelLine = array_values(array_filter($bom, static fn ($b) => preg_match('/panel|module/i', $b['item']) && ! preg_match('/struct|mount/i', $b['item'])))[0] ?? null;
    $invLine   = array_values(array_filter($bom, static fn ($b) => preg_match('/inverter/i', $b['item'])))[0] ?? null;
    $watt      = (int) ($sz['watt'] ?? (preg_match('/(\d{3})\s*w/i', ($panelLine['item'] ?? '') . ' ' . ($panelLine['spec'] ?? ''), $m) ? $m[1] : 0));
    $panels    = (int) ($sz['panels'] ?? (int) ($panelLine['qty'] ?? 0));
    $dcr       = $sz['dcr'] ?? ((bool) preg_match('/\bdcr\b/i', implode(' ', array_column($bom, 'item')) . ' ' . implode(' ', array_column($bom, 'spec'))) && ! preg_match('/non[- ]?dcr/i', implode(' ', array_column($bom, 'spec'))));
    $sub       = $qq['subsidy'] ?? null;
    $central   = (float) ($sub['central'] ?? 0); $state = (float) ($sub['state'] ?? 0);
    if ($central + $state <= 0 && (float) $q['subsidy_amount'] > 0) {
        $central = (float) $q['subsidy_amount'];
    }

    return [
        'o' => $o, 'q' => $q, 'bom' => $bom, 'roi' => $o['roi'],
        'title' => trim(($dcr ? 'DCR' : 'Non-DCR') . ' · ' . $num($q['capacity_kw']) . ' kW ' . ($o['type'] !== '' ? $o['type'] : 'On-grid')),
        'system' => $num($q['capacity_kw']) . ' kW' . ($panels ? ' · ' . $panels . ' panels' : ''),
        'panels' => $panels && $watt ? $panels . ' × ' . $watt . ' Wp — ' . $num($panels * $watt / 1000) . ' kWp' : ($panelLine ? $panelLine['item'] . ' ' . $panelLine['spec'] : ''),
        'inverter' => ! empty($sz['inverter_kw']) ? $num($sz['inverter_kw']) . ' kW inverter' . (! empty($sz['phase']) ? ' · ' . ((int) $sz['phase'] === 3 ? 'Three phase' : 'Single phase') : '') : ($invLine ? trim($invLine['item'] . ' ' . $invLine['spec']) : '—'),
        'phase' => ! empty($sz['phase']) ? ((int) $sz['phase'] === 3 ? 'Three phase' : 'Single phase') : '',
        'roof' => (string) ($qq['structure_name'] ?? ''),
        'central' => $central, 'state' => $state, 'state_label' => (string) ($sub['state_label'] ?? 'State'),
        'net' => (float) $q['total'] - $central - $state,
    ];
};
$opts = array_map($prep, $options);
$many = count($opts) > 1;

// Payment milestones: fixed amounts or %, the last line takes the balance.
$milestones = static function (float $total) use ($lines0): array {
    $rows = []; $used = 0.0; $list = $lines0('optMilestones');
    foreach ($list as $i => $l) {
        [$name, $when, $amt] = array_pad(array_map('trim', explode('|', $l)), 3, '');
        $v = str_ends_with($amt, '%') ? round($total * (float) $amt / 100) : (float) str_replace(',', '', $amt);
        if ($i === count($list) - 1) {
            $v = $total - $used;
        }
        $used += $v;
        $rows[] = [$name, $when, $v];
    }

    return $rows;
};
$bank = array_values(array_filter(array_map('trim', explode("\n", (string) setting('Solar.invoiceBank'))), 'strlen'));
$sec  = static fn (string $t) => '<div class="sec">' . esc($t) . '</div>';
$parties = static function (array $q) use ($advisor, $co): string {
    $place = trim(implode(', ', array_filter([(string) $q['party_address'], (string) ($q['party_city'] ?? '')])), ', ');
    $h = '<table style="margin-bottom:5mm"><tr><td class="pbox" style="width:49%"><div class="lbl">PREPARED FOR</div><div class="pn">' . esc($q['party_name']) . '</div>'
        . ($place !== '' ? esc($place) . '<br>' : '') . esc(trim(($q['party_state'] ?? '') !== '' ? $q['party_state'] : '')) . ($q['party_phone'] ? '<br>' . esc($q['party_phone']) : '') . '</td><td style="width:2%"></td>';
    $h .= '<td class="pbox" style="width:49%"><div class="lbl">' . esc(strtoupper('Your ' . setting('Solar.optAdvisorTitle'))) . '</div>';
    if ($advisor) {
        $h .= '<div class="pn">' . esc(ucwords((string) $advisor['username'])) . '</div>' . esc((string) setting('Solar.optAdvisorTitle')) . ($advisor['phone'] ? '<br>' . esc($advisor['phone']) : '') . (setting('Solar.companyEmail') ? '<br>' . esc((string) setting('Solar.companyEmail')) : '');
    } else {
        $h .= '<div class="pn">' . esc($co) . '</div>' . esc((string) setting('Solar.companyPhone')) . '<br>' . esc((string) setting('Solar.companyEmail'));
    }

    return $h . '</td></tr></table>';
};
?>
<style>
@page { margin: 34mm 13mm 30mm 13mm; header: html_hdr; footer: html_ftr; }
body { font-family: dejavusans, sans-serif; font-size: 9pt; color: #1f2937; line-height: 1.4; }
table { border-collapse: collapse; width: 100%; }
.navy { color: #0f2744; } .muted { color: #6b7280; } .r { text-align: right; } .c { text-align: center; } .green { color: #15803d; }
.pbox { border: 0.3mm solid #e5e7eb; padding: 3mm; vertical-align: top; font-size: 8.6pt; }
.lbl { color: #c2410c; font-size: 7pt; font-weight: bold; letter-spacing: .4pt; margin-bottom: 1mm; }
.pn { font-weight: bold; color: #0f2744; font-size: 10.5pt; }
.sec { font-weight: bold; color: #0f2744; font-size: 10pt; border-bottom: 0.5mm solid #0f2744; padding-bottom: 1mm; margin: 5mm 0 1.5mm 0; }
.band { background: #0f2744; color: #fff; font-weight: bold; font-size: 10pt; padding: 3mm 3mm; }
.tbl th { background: #0f2744; color: #fff; font-size: 7.5pt; text-align: left; padding: 2mm; }
.tbl td { border-bottom: 0.2mm solid #e5e7eb; padding: 2mm; vertical-align: middle; }
.kv td { border-bottom: 0.2mm solid #eef0f3; padding: 1.8mm 2mm; }
.kv td.k { color: #6b7280; width: 32%; }
.kv td.v { font-weight: bold; color: #0f2744; }
.tile { border: 0.3mm solid #e5e7eb; text-align: center; padding: 2.5mm; }
.tv { font-size: 12pt; font-weight: bold; color: #0f2744; }
.tk { font-size: 6.8pt; color: #6b7280; text-transform: uppercase; letter-spacing: .3pt; }
.hl td { background: #fef7e6; font-weight: bold; }
.alert { background: #fdecec; border-left: 1mm solid #dc2626; color: #b91c1c; font-weight: bold; padding: 2mm 3mm; margin-top: 2mm; font-size: 8.4pt; }
.note { background: #ecfdf3; border-left: 1mm solid #16a34a; color: #166534; padding: 2mm 3mm; margin-top: 2mm; font-size: 8.4pt; }
.small { font-size: 7.2pt; color: #6b7280; }
</style>
<htmlpageheader name="hdr">
<table style="border-bottom:0.9mm solid #f59e0b;padding-bottom:2mm"><tr>
    <td style="width:14mm;vertical-align:middle"><?= brand_img('logo', 'max-height:14mm;max-width:14mm') ?></td>
    <td style="vertical-align:middle;padding-left:2mm"><div style="font-size:14pt;font-weight:bold;color:#0f2744"><?= esc($co) ?></div>
        <?php if (setting('Solar.optTagline')): ?><div class="muted" style="font-size:7.5pt"><?= esc(strtoupper((string) setting('Solar.optTagline'))) ?></div><?php endif ?></td>
    <td class="r" style="vertical-align:middle"><div style="font-size:15pt;font-weight:bold;color:#0f2744">Solar Quotation</div>
        <div class="muted" style="font-size:8pt">No. <b><?= esc($q['quote_no']) ?></b><br>Date <?= esc(date('d M Y', strtotime((string) $q['quote_date']))) ?><?= $q['valid_until'] ? ' · Valid until ' . esc(date('d M Y', strtotime((string) $q['valid_until']))) : '' ?></div></td>
</tr></table>
</htmlpageheader>
<htmlpagefooter name="ftr">
<table><tr><td class="r" style="font-size:7.5pt;color:#6b7280">
    <?= brand_img('signature', 'max-height:13mm;max-width:40mm') ?><?= brand_img('seal', 'max-height:13mm;max-width:20mm') ?><br>
    Authorized Signatory, <?= esc($co) ?></td></tr></table>
</htmlpagefooter>

<?php if ($many): ?>
<?= $parties($q) ?>
<?= $sec('Your options') ?>
<div class="small" style="margin-bottom:1.5mm">This proposal has <?= count($opts) ?> options. Tell us which one you choose.</div>
<table class="tbl">
    <thead><tr><th>OPTION</th><th>SYSTEM</th><th>INVERTER</th><th class="r">SYSTEM PRICE</th><th class="r">NET COST AFTER SUBSIDY</th></tr></thead>
    <?php foreach ($opts as $i => $p): ?>
        <tr><td><b><?= $i + 1 ?>. <?= esc($p['title']) ?></b><br><span class="small"><?= esc($p['q']['quote_no']) ?></span></td><td><?= esc($p['system']) ?></td><td><?= esc($p['inverter']) ?></td><td class="r"><?= esc($rs($p['q']['total'])) ?></td><td class="r"><b><?= esc($rs($p['net'])) ?></b></td></tr>
    <?php endforeach ?>
</table>
<?php endif ?>

<?php foreach ($opts as $i => $p): $oq = $p['q']; $roi = $p['roi']; ?>
<?php if ($many || $i > 0): ?><pagebreak /><?php endif ?>
<?= $parties($oq) ?>
<div class="band"><?= $many ? 'Option ' . ($i + 1) . ' of ' . count($opts) . ' — ' : '' ?><?= esc($p['title']) ?><?= $oq['quote_no'] !== $q['quote_no'] ? ' <span style="font-weight:normal;font-size:8pt">(' . esc($oq['quote_no']) . ')</span>' : '' ?></div>

<?= $sec('Your solar system') ?>
<table class="kv">
    <tr><td class="k">System size</td><td class="v"><?= esc($num($oq['capacity_kw'])) ?> kW <?= esc($p['o']['type'] !== '' ? $p['o']['type'] : 'On-grid') ?> rooftop solar</td></tr>
    <?php if ($p['panels'] !== ''): ?><tr><td class="k">Solar panels</td><td class="v"><?= esc($p['panels']) ?></td></tr><?php endif ?>
    <tr><td class="k">Inverter</td><td class="v"><?= esc($p['inverter']) ?></td></tr>
    <?php if ($p['phase'] !== ''): ?><tr><td class="k">House connection</td><td class="v"><?= esc($p['phase']) ?></td></tr><?php endif ?>
    <?php if ($p['roof'] !== ''): ?><tr><td class="k">Building &amp; roof</td><td class="v"><?= esc($p['roof']) ?></td></tr><?php endif ?>
    <tr><td class="k">Expected generation</td><td class="v"><?= number_format((float) $roi['units_year']) ?> kWh a year</td></tr>
</table>

<?= $sec('Bill of materials') ?>
<table class="tbl">
    <thead><tr><th style="width:9mm"></th><th style="width:36%">ITEM</th><th>SPECIFICATION</th><th class="r" style="width:16mm">QTY.</th></tr></thead>
    <?php foreach ($p['bom'] as $b): ?>
        <tr><td><?= $svg($kindOf($b['item'] . ' ' . $b['spec'])) ?></td><td><b><?= esc($b['item']) ?></b></td><td class="muted"><?= esc($b['spec']) ?></td><td class="r"><?= esc($b['qty']) ?></td></tr>
    <?php endforeach ?>
</table>
<?php if (setting('Solar.optMaintenance')): ?><div class="note"><?= esc(str_replace('{company}', $co, (string) setting('Solar.optMaintenance'))) ?></div><?php endif ?>

<?= $sec('Your savings') ?>
<table><tr>
    <td class="tile" style="width:25%"><div class="tv"><?= number_format((float) $roi['units_year']) ?> kWh</div><div class="tk">Generation a year</div></td>
    <td class="tile" style="width:25%"><div class="tv green" style="color:#15803d"><?= esc($rs($roi['savings_year'])) ?></div><div class="tk">Saved a year</div></td>
    <td class="tile" style="width:25%"><div class="tv"><?= $roi['payback_years'] !== null ? esc($num($roi['payback_years'])) . ' years' : '—' ?></div><div class="tk">Payback on the net cost</div></td>
    <td class="tile" style="width:25%"><div class="tv green" style="color:#15803d"><?= esc($rs($roi['savings_25'])) ?></div><div class="tk">Saved over 25 years</div></td>
</tr></table>
<div class="small" style="margin-top:1mm">Approximate, at <?= esc($num($oq['units_per_kw_day'])) ?> units per kW a day and ₹<?= esc($num($oq['tariff'])) ?> a unit.</div>

<?= $sec('Price') ?>
<table class="kv">
    <tr><td>System price (<?= esc($num($oq['capacity_kw'])) ?> kW, inclusive of GST)</td><td class="r"><?= esc($rs($oq['total'])) ?></td></tr>
    <?php if ($p['central'] > 0): ?><tr><td>Central Government subsidy (PM Surya Ghar Muft Bijli Yojana)</td><td class="r green">− <?= esc($rs($p['central'])) ?></td></tr><?php endif ?>
    <?php if ($p['state'] > 0): ?><tr><td>State Government subsidy (<?= esc($p['state_label']) ?>)</td><td class="r green">− <?= esc($rs($p['state'])) ?></td></tr><?php endif ?>
    <tr class="hl"><td>Net cost to you after subsidy</td><td class="r"><?= esc($rs($p['net'])) ?></td></tr>
</table>
<?php if ($p['central'] + $p['state'] > 0): ?><div class="small" style="margin-top:1mm">Subsidies are paid by the Government directly to the customer's bank account after commissioning, subject to eligibility. They are not deducted from the amount payable to <?= esc($co) ?>.</div><?php endif ?>

<?php $ms = $milestones((float) $oq['total']); if ($ms): ?>
<?= $sec('Payment milestones') ?>
<table class="tbl">
    <thead><tr><th>MILESTONE</th><th>DUE</th><th class="r">AMOUNT</th></tr></thead>
    <?php foreach ($ms as [$mn, $mw, $mv]): ?><tr><td><?= esc($mn) ?></td><td><?= esc($mw) ?></td><td class="r"><?= esc($rs($mv)) ?></td></tr><?php endforeach ?>
    <tr class="hl"><td colspan="2">Total — gross system price</td><td class="r"><?= esc($rs($oq['total'])) ?></td></tr>
</table>
<?php endif ?>
<?php if (setting('Solar.optPaymentNote')): ?><div class="alert"><?= esc((string) setting('Solar.optPaymentNote')) ?></div><?php endif ?>
<?php if ($modeText !== ''): ?><div class="small" style="margin-top:1mm">Mode of payment: <?= esc($modeText) ?></div><?php endif ?>

<?php if ($bank): ?>
<?= $sec('Bank details for payment') ?>
<table class="kv">
    <?php foreach ($bank as $b): [$k, $v] = str_contains($b, ':') ? array_map('trim', explode(':', $b, 2)) : ['', $b]; ?>
        <tr><td class="k"><?= esc($k) ?></td><td class="v"><?= esc($v) ?></td></tr>
    <?php endforeach ?>
</table>
<?php endif ?>

<?= $sec('Environmental benefits') ?>
<?php $co2 = (float) $roi['units_year'] * 0.82 / 1000; ?>
<table><tr>
    <td class="tile" style="width:33%"><div class="tv green" style="color:#15803d"><?= esc($num(round($co2, 1))) ?> t</div><div class="tk">CO₂ avoided a year</div></td>
    <td class="tile" style="width:33%"><div class="tv green" style="color:#15803d"><?= esc($num(round($co2 * 25))) ?> t</div><div class="tk">CO₂ avoided in 25 years</div></td>
    <td class="tile" style="width:34%"><div class="tv green" style="color:#15803d"><?= number_format(round($co2 * 1000 / 22)) ?></div><div class="tk">Trees' worth of CO₂ a year</div></td>
</tr></table>
<?php if (setting('Solar.optGreenNote')): ?><div class="note"><b><?= esc(str_replace('{company}', $co, (string) setting('Solar.optGreenNote'))) ?></b></div><?php endif ?>
<?php endforeach ?>

<pagebreak />
<?php $notes = trim((string) $q['notes']) !== '' ? (string) $q['notes'] : (string) setting('Solar.quoteTerms'); ?>
<?php if (trim($notes) !== ''): ?>
<?= $sec('Terms') ?>
<div style="line-height:1.6"><?= nl2br(esc($notes)) ?></div>
<?php endif ?>
<?= $sec('Acceptance') ?>
<table style="margin-top:14mm"><tr>
    <td style="width:50%;font-size:8pt" class="muted">______________________________<br>Customer's signature<br><?= esc($q['party_name']) ?></td>
    <td class="r muted" style="font-size:8pt">______________________________<br>For <?= esc($co) ?></td>
</tr></table>
<?php $qr = class_exists('Mpdf\\QrCode\\QrCode'); ?>
<?php if (! empty($q['share_token']) && empty($sample)): $url = \App\Controllers\Admin\Quotations::shareUrl($q); ?>
<table style="margin-top:8mm"><tr>
    <?php if ($qr): ?><td style="width:28mm"><barcode code="<?= esc($url) ?>" type="QR" size="0.9" error="M" disableborder="1" /></td><?php endif ?>
    <td style="vertical-align:middle"><div class="lbl">YOUR PROPOSAL ONLINE</div>Scan to open this quotation on your phone and share it with your family.<br><span class="small"><?= esc($url) ?></span></td>
</tr></table>
<?php elseif (! empty($sample)): ?>
<table style="margin-top:8mm"><tr>
    <?php if ($qr): ?><td style="width:28mm"><barcode code="<?= esc(site_url()) ?>" type="QR" size="0.9" error="M" disableborder="1" /></td><?php endif ?>
    <td style="vertical-align:middle"><div class="lbl">YOUR PROPOSAL ONLINE</div>Scan to open this quotation on your phone (the real PDF links to the customer's own quotation).</td>
</tr></table>
<?php endif ?>
