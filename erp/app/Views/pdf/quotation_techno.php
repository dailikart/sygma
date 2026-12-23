<?php
/**
 * Techno-commercial proposal: cover page, price schedule, materials with make and
 * warranty, scope of work, responsibilities, warranty, bank details, terms.
 * All fixed texts are edited in Settings → Quotation PDF template.
 */
$co   = (string) setting('Solar.companyName');
$rep  = static fn (string $t): string => str_replace('{company}', $co, $t);
$rows = static fn (string $key): array => array_values(array_filter(array_map('trim', explode("\n", $rep((string) setting('Solar.' . $key)))), 'strlen'));
$rs   = static fn ($n) => preg_replace('/\.00$/', '', money(round((float) $n)));
$kw   = qty($q['capacity_kw']);
$gst  = (float) $q['subtotal'] > 0 ? round((float) $q['tax_total'] / (float) $q['subtotal'] * 100, 2) : 0;
$gst  = rtrim(rtrim(number_format($gst, 2), '0'), '.');
$addr = trim(str_replace("\n", ', ', (string) setting('Solar.companyAddress')));
$foot = trim((string) setting('Solar.techFooter'));
$w    = \App\Libraries\QuickQuote::config()['warranty'];

// Materials: the quick-quote bill of materials, else the quotation lines (make = item brand).
$mat = [];
if (! empty($qq['bom'])) {
    foreach ($qq['bom'] as $b) {
        $mat[] = ['name' => trim($b['item'] . ($b['desc'] !== '' ? ' – ' . $b['desc'] : '')), 'qty' => trim(\App\Libraries\QuickQuote::fmt((float) $b['qty']) . ' ' . $b['uom']), 'make' => (string) $b['make']];
    }
} else {
    $ids    = array_filter(array_column($lines, 'item_id'));
    $brands = $ids ? array_column(db_connect()->table('items')->select('id, brand')->whereIn('id', $ids)->get()->getResultArray(), 'brand', 'id') : [];
    foreach ($lines as $l) {
        $mat[] = ['name' => (string) $l['description'], 'qty' => qty($l['qty']), 'make' => (string) ($brands[$l['item_id'] ?? 0] ?? '')];
    }
}
$kind = static fn (string $n): string => match (true) {
    (bool) preg_match('/struct|mount|cable|wire|conduit|earth|arrest|db\b|acdb|dcdb|connector/i', $n) => 'bos',
    (bool) preg_match('/panel|module|\bpv\b/i', $n) => 'panel',
    (bool) preg_match('/inverter/i', $n)               => 'inverter',
    (bool) preg_match('/install|commission|transport|labour|document|service/i', $n) => 'work',
    default => 'bos',
};
// A quotation priced as one system line: list the kit's items instead.
if (! array_filter($mat, static fn ($m) => in_array($kind($m['name']), ['panel', 'inverter'], true)) && ! empty($q['kit_id'])) {
    $kitRows = db_connect()->table('kit_items ki')->select('i.name, i.brand, i.unit, ki.qty')->join('items i', 'i.id = ki.item_id')->where('ki.kit_id', $q['kit_id'])->orderBy('ki.id')->get()->getResultArray();
    if ($kitRows) {
        $work = array_values(array_filter($mat, static fn ($m) => $kind($m['name']) === 'work'));
        $mat  = array_merge(array_map(static fn ($r) => ['name' => (string) $r['name'], 'qty' => trim(qty($r['qty']) . ' ' . $r['unit']), 'make' => (string) $r['brand']], $kitRows), $work);
    }
}
$warrantyOf = static fn (string $n): string => match ($kind($n)) {
    'panel'    => $w['panel_perf'] . ' Years performance, ' . $w['panel_product'] . ' Years product',
    'inverter' => (string) $w['inverter'],
    'work'     => '—',
    default    => (string) $w['bos'],
};
// Price schedule: panel and inverter lines first, then what the price includes.
$main = array_values(array_filter(array_column($mat, 'name'), static fn ($n) => in_array($kind($n), ['panel', 'inverter'], true)));
$structure = $type !== '' ? $type : (string) (array_values(array_filter(array_column($mat, 'name'), static fn ($n) => preg_match('/struct|mount/i', $n)))[0] ?? '');
$head = static fn (string $t) => '<div class="h">' . esc($t) . '</div>';
$duty = static function (array $lines): string {
    $h = '<ul class="duty">';
    foreach ($lines as $l) {
        [$a, $b] = str_contains($l, ':') ? array_map('trim', explode(':', $l, 2)) : ['', $l];
        $h .= '<li>' . ($a !== '' ? '<b>' . esc($a) . ':</b> ' : '') . esc($b) . '</li>';
    }

    return $h . '</ul>';
};
?>
<style>
@page { margin: 36mm 14mm 24mm 14mm; header: html_hdr; footer: html_ftr; }
body { font-family: dejavusans, sans-serif; font-size: 9.8pt; color: #1f2937; line-height: 1.45; }
table { border-collapse: collapse; width: 100%; }
.h { color: #c0182b; font-size: 15pt; font-weight: bold; text-align: center; margin: 3mm 0 3mm 0; }
.title { color: #5b2a86; font-size: 16pt; font-weight: bold; text-align: center; text-transform: uppercase; letter-spacing: .5pt; line-height: 1.6; }
.grid th { background: #f1e4e4; color: #1d4ed8; font-size: 9pt; padding: 2.5mm 2mm; border: 0.3mm solid #555; }
.grid td { border: 0.3mm solid #555; padding: 2.5mm 2mm; vertical-align: middle; font-size: 9.5pt; }
.c { text-align: center; } .r { text-align: right; } .b { font-weight: bold; } .red { color: #c0182b; } .muted { color: #6b7280; }
.hl { background: #ffff00; color: #c0182b; font-weight: bold; text-align: center; font-size: 11pt; padding: 3mm; border: 0.3mm solid #555; }
.duty li { margin-bottom: 2mm; }
.terms td { padding: 0.8mm 0; vertical-align: top; }
</style>
<htmlpageheader name="hdr">
<table style="border-bottom:0.4mm solid #1f3a5f;padding-bottom:2mm"><tr>
    <td style="width:40%"><?= brand_img('logo', 'max-height:22mm;max-width:60mm') ?: '<b style="font-size:16pt;color:#1f3a5f">' . esc($co) . '</b>' ?></td>
    <td style="width:60%;color:#1f3a5f;font-size:10pt;font-weight:bold"><?= esc(strtoupper($addr)) ?>
        <?= setting('Solar.companyPhone') ? '<div style="font-size:15pt;color:#d4a017">&#9742; ' . esc((string) setting('Solar.companyPhone')) . '</div>' : '' ?>
        <?= setting('Solar.companyGstin') ? '<div style="font-size:8.5pt">GSTIN: ' . esc((string) setting('Solar.companyGstin')) . '</div>' : '' ?></td>
</tr></table>
</htmlpageheader>
<htmlpagefooter name="ftr">
<table><tr><td style="text-align:center;font-size:7.5pt;color:#1f3a5f;font-weight:bold;line-height:1.35;padding-bottom:1.5mm"><?= nl2br(esc($foot !== '' ? strtoupper($foot) : strtoupper($co))) ?></td></tr>
<tr><td style="height:3mm;background:#d4a017;font-size:1pt">&nbsp;</td></tr><tr><td style="height:2mm;background:#1f3a5f;font-size:1pt">&nbsp;</td></tr></table>
</htmlpagefooter>

<!-- Cover -->
<div class="title"><?= esc((string) setting('Solar.techTitle')) ?></div>
<div class="c b" style="font-size:12pt;margin:4mm 0 5mm 0">Date: <?= esc(date('d M Y', strtotime((string) $q['quote_date']))) ?> &nbsp;·&nbsp; Ref: <?= esc($q['quote_no']) ?></div>
<?php if ($cover = brand_img('quote_cover', 'max-width:150mm;max-height:105mm')): ?>
    <div class="c"><?= $cover ?></div>
<?php elseif ($q['design_path'] && preg_match('/\.(jpe?g|png)$/i', $q['design_path']) && is_file(upload_path() . $q['design_path'])): ?>
    <div class="c"><img src="<?= esc(upload_path() . $q['design_path']) ?>" style="max-width:150mm;max-height:105mm"></div>
<?php else: ?>
    <div class="c" style="margin:20mm 0;font-size:40pt;color:#d4a017">&#9728;</div>
<?php endif ?>
<div class="c b" style="font-size:22pt;line-height:1.35;margin-top:12mm">TO<br><?= esc(strtoupper((string) $q['party_name'])) ?>
    <?= $q['party_phone'] ? '<br>MOB - ' . esc($q['party_phone']) : '' ?></div>
<?php $place = trim(implode(', ', array_filter([(string) $q['party_address'], (string) ($q['party_city'] ?? '')])), ', '); ?>
<?php if ($place !== ''): ?><div class="c muted" style="font-size:11pt"><?= esc($place) ?></div><?php endif ?>

<!-- Price schedule -->
<pagebreak />
<div class="h" style="margin-bottom:0">PRICE SCHEDULE</div>
<div class="c b" style="font-size:11pt;margin-bottom:6mm">SYSTEM MATERIAL &amp; INSTALLATION</div>
<table class="grid">
    <thead><tr><th style="width:8%">S.No</th><th style="width:44%">Particulars</th><th style="width:24%">Structure</th><th style="width:24%">Price</th></tr></thead>
    <tr><td class="c b" style="vertical-align:top">1</td>
        <td class="c b" style="line-height:1.6">
            <span class="red"><?= esc($kw) ?> kW</span> <?= esc(trim($type . ' solar power plant')) ?><br>
            <?php foreach ($main as $m): ?><?= esc(strtoupper($m)) ?><br><?php endforeach ?>
            <?php foreach ($rows('techIncludes') as $inc): ?><?= esc(strtoupper($inc)) ?><br><?php endforeach ?>
            <?php if ((float) $q['subsidy_amount'] > 0): ?><br><span style="background:#ffff00">SUBSIDY <?= esc($rs($q['subsidy_amount'])) ?></span><?php endif ?>
        </td>
        <td class="c b" style="font-size:11pt"><?= esc($structure !== '' ? strtoupper($structure) : '—') ?></td>
        <td class="c b" style="font-size:14pt"><?= esc($rs($q['total'])) ?></td></tr>
    <tr><td colspan="4" class="hl"><?= esc($gst) ?>% GST – INCLUDED</td></tr>
    <?php if ((float) $q['subsidy_amount'] > 0): ?><tr><td colspan="4" class="c b" style="padding:2.5mm">Net cost after expected subsidy: <?= esc($rs((float) $q['total'] - (float) $q['subsidy_amount'])) ?></td></tr><?php endif ?>
    <?php if (trim((string) setting('Solar.techCustomerScope')) !== ''): ?><tr><td colspan="4" class="hl" style="color:#111"><?= esc(strtoupper($rep((string) setting('Solar.techCustomerScope')))) ?></td></tr><?php endif ?>
</table>
<p class="muted" style="margin-top:3mm"><?= amount_in_words((float) $q['total']) ?></p>

<!-- Materials -->
<pagebreak />
<?= $head('Bill of materials') ?>
<table class="grid">
    <thead><tr><th style="width:8%">S.No</th><th style="width:44%">Particulars</th><th style="width:12%">Qty</th><th style="width:16%">Make</th><th style="width:20%">Warranty</th></tr></thead>
    <?php foreach ($mat as $n => $m): ?>
        <tr><td class="c b"><?= $n + 1 ?></td><td class="b"><?= esc($m['name']) ?></td><td class="c b"><?= esc($m['qty']) ?></td><td class="c b" style="color:#1d4ed8"><?= esc($m['make'] !== '' ? $m['make'] : '—') ?></td><td class="c b"><?= esc($warrantyOf($m['name'])) ?></td></tr>
    <?php endforeach ?>
</table>

<!-- Scope of work -->
<?php $scope = $rows('techScope'); if ($scope): ?>
<pagebreak />
<?= $head('Scope of work') ?>
<table class="grid">
    <thead><tr><th style="width:8%">No</th><th style="width:62%">Activity description</th><th style="width:30%">Responsibility</th></tr></thead>
    <?php foreach ($scope as $n => $s): [$act, $who] = array_pad(array_map('trim', explode('|', $s, 2)), 2, $co); $cust = ! strcasecmp($who, 'customer'); ?>
        <tr><td class="c b"><?= $n + 1 ?></td><td class="b<?= $cust ? ' red' : '' ?>"><?= esc($act) ?></td><td class="c b<?= $cust ? ' red' : '' ?>" style="font-size:8.5pt"><?= esc(strtoupper($who)) ?></td></tr>
    <?php endforeach ?>
</table>
<?php endif ?>

<!-- Responsibilities -->
<?php if ($rows('techOurDuties') || $rows('techCustomerDuties')): ?>
<pagebreak />
<?php if ($rows('techOurDuties')): ?><?= $head('Responsibilities of ' . strtoupper($co)) ?><?= $duty($rows('techOurDuties')) ?><?php endif ?>
<?php if ($rows('techCustomerDuties')): ?><?= $head('Responsibilities of the customer') ?><?= $duty($rows('techCustomerDuties')) ?><?php endif ?>
<?php endif ?>

<!-- Warranty and bank -->
<pagebreak />
<?php if ($rows('techWarranty')): ?><?= $head('Guarantee and warranty') ?><?= $duty($rows('techWarranty')) ?><?php endif ?>
<?php if ($rows('techWarrantyTerms')): ?><?= $head('Warranty terms') ?><ul class="duty"><?php foreach ($rows('techWarrantyTerms') as $t): ?><li><?= esc($t) ?></li><?php endforeach ?></ul><?php endif ?>
<?php $bank = array_values(array_filter(array_map('trim', explode("\n", (string) setting('Solar.invoiceBank'))), 'strlen')); if ($bank): ?>
<?= $head('Bank details') ?>
<table class="grid">
    <?php foreach ($bank as $b): [$k, $v] = str_contains($b, ':') ? array_map('trim', explode(':', $b, 2)) : ['', $b]; ?>
        <tr><?php if ($k !== ''): ?><td class="b" style="width:35%"><?= esc($k) ?></td><td><?= esc($v) ?></td><?php else: ?><td colspan="2"><?= esc($v) ?></td><?php endif ?></tr>
    <?php endforeach ?>
</table>
<?php endif ?>

<!-- Terms -->
<?php $terms = $rows('techTerms'); $notes = trim((string) $q['notes']); if ($terms || $notes !== ''): ?>
<pagebreak />
<?= $head('Terms & Conditions') ?>
<table class="terms">
    <?php foreach ($terms as $t): ?>
        <?php if (preg_match('/^(\d+)[.)]\s*(.*)$/', $t, $m)): ?>
            <tr><td style="width:7mm;padding-top:2.5mm" class="b red"><?= $m[1] ?>.</td><td colspan="2" style="padding-top:2.5mm" class="b red"><i><?= esc($m[2]) ?></i></td></tr>
        <?php elseif (preg_match('/^([a-z])[.)]\s*(.*)$/i', $t, $m)): ?>
            <tr><td></td><td style="width:7mm"><?= esc($m[1]) ?>.</td><td><?= esc($m[2]) ?></td></tr>
        <?php else: ?>
            <tr><td></td><td colspan="2"><?= esc($t) ?></td></tr>
        <?php endif ?>
    <?php endforeach ?>
</table>
<?php if ($notes !== '' && $notes !== trim((string) setting('Solar.quoteTerms'))): ?>
    <div class="b red" style="margin-top:4mm"><i>Notes for this quotation</i></div><div><?= nl2br(esc($notes)) ?></div>
<?php endif ?>
<?php endif ?>

<!-- Closing -->
<?php if (trim((string) setting('Solar.techClosing')) !== ''): ?>
    <p style="color:#16a34a;font-weight:bold;font-style:italic;font-size:11pt;margin-top:8mm"><?= nl2br(esc($rep((string) setting('Solar.techClosing')))) ?></p>
<?php endif ?>
<table style="margin-top:4mm"><tr>
    <td style="width:55%;vertical-align:bottom"><div style="font-size:14pt;font-style:italic;font-weight:bold">Proposal submitted by</div>
        <div style="color:#16a34a;font-size:13pt;font-weight:bold"><?= esc($co) ?></div>
        <div style="color:#5b2a86;font-size:9pt;font-weight:bold"><?= esc($addr) ?><?= setting('Solar.companyPhone') ? '<br>Mobile: ' . esc((string) setting('Solar.companyPhone')) : '' ?></div></td>
    <td class="r" style="vertical-align:bottom"><i class="b">Thanking you for your consideration!</i><br>For, <b><?= esc($co) ?></b><br><?= brand_img('signature', 'max-height:16mm;max-width:45mm') ?: '<br><br>' ?><br>Authorised Signatory</td>
</tr></table>
<div class="c b" style="color:#a61b1b;font-size:20pt;margin-top:8mm">Thanks for Your Valuable Time</div>
