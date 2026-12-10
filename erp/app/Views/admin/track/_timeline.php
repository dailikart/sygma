<?php
/** A day's route as a timeline: A (start) → leg km → B (stop, how long) → … Expects $r from FieldTrack::analyse(). */
$tm  = static fn (int $t) => date('h:i A', $t);
$dur = static fn (int $m) => $m >= 60 ? intdiv($m, 60) . ' h ' . ($m % 60 ? $m % 60 . ' min' : '') : $m . ' min';
$legTo = [];
foreach ($r['legs'] as $l) {
    $legTo[$l['to']] = $l;
}
?>
<div class="trk-line">
<?php foreach ($r['stops'] as $i => $s): ?>
    <?php if (isset($legTo[$i])): $l = $legTo[$i]; ?>
    <div class="trk-leg">
        <i class="bi bi-car-front"></i>
        <b><?= number_format($l['km'], 1) ?> km</b>
        <span class="text-muted">· <?= $dur($l['minutes']) ?> · <?= esc($r['stops'][$l['from']]['letter']) ?> → <?= esc($s['letter']) ?></span>
        <?php if ($l['estimated']): ?><span class="badge text-bg-light border" title="The phone sent no position for a while on this leg (screen locked or no signal); <?= $l['estimated_km'] ?> km of it is the straight line × road factor.">partly estimated</span><?php endif ?>
    </div>
    <?php endif ?>
    <div class="trk-stop trk-<?= $s['kind'] ?>">
        <span class="trk-pin"><?= esc($s['letter']) ?></span>
        <div class="flex-grow-1 min-w-0">
            <div class="fw-semibold"><?php if ($s['link']): ?><a href="<?= site_url($s['link']) ?>"><?= esc($s['name']) ?></a><?php else: ?><?= esc($s['name']) ?><?php endif ?></div>
            <?php if ($s['area'] !== '' && $s['area'] !== $s['name']): ?><div class="small text-muted"><?= esc($s['area']) ?></div><?php endif ?>
            <div class="small">
                <?php if ($s['kind'] === 'start'): ?>Started <?= $tm($s['arrive']) ?><?= $s['minutes'] >= 1 && count($r['stops']) > 1 ? ', left ' . $tm($s['leave']) : '' ?>
                <?php elseif ($s['kind'] === 'now'): ?><span class="text-success"><i class="bi bi-broadcast"></i> Last position <?= $tm($s['arrive']) ?></span>
                <?php elseif ($s['kind'] === 'here'): ?><span class="text-success"><i class="bi bi-broadcast"></i> Here since <?= $tm($s['arrive']) ?> (<?= $dur($s['minutes']) ?>)</span>
                <?php elseif ($s['kind'] === 'end'): ?>Reached <?= $tm($s['arrive']) ?> (end of day)
                <?php else: ?><?= $tm($s['arrive']) ?> – <?= $tm($s['leave']) ?> · <b>stayed <?= $dur($s['minutes']) ?></b><?php endif ?>
                <a class="ms-1" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query=<?= $s['lat'] ?>,<?= $s['lng'] ?>"><i class="bi bi-map"></i></a>
            </div>
        </div>
    </div>
<?php endforeach ?>
</div>
