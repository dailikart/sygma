<?= $this->extend('admin/layout') ?>
<?= $this->section('title') ?>Check-in<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?= view('admin/track/_style') ?>
<?php $on = $day && $day['status'] === 'on'; ?>
<div class="row g-3">
<div class="col-lg-5">
    <div class="card"><div class="card-body text-center py-4">
    <?php if (! $day): ?>
        <i class="bi bi-geo-alt-fill display-5" style="color:var(--brand)"></i>
        <h2 class="h5 mt-2">Start your day</h2>
        <p class="text-muted small mb-3">Tap at the office. Your travel is recorded by itself: every place you stay <?= $stopMin ?> minutes or more becomes a stop, with the km between stops.</p>
        <button type="button" class="btn btn-success w-100 trk-big" data-track-start><i class="bi bi-play-circle"></i> Start my day</button>
    <?php elseif ($on): ?>
        <div class="d-flex justify-content-center align-items-center gap-2 text-success fw-semibold"><span class="spinner-grow spinner-grow-sm"></span> Tracking on since <?= date('h:i A', $r['stops'] ? min($r['stops'][0]['arrive'], strtotime($day['started_at'])) : strtotime($day['started_at'])) ?></div>
        <div class="trk-km my-2" id="trkKm"><?= number_format((float) $r['km'], 1) ?> km</div>
        <div class="small text-muted mb-3"><?= max(0, count($r['stops']) - 1) ?> stop(s) so far · keep this app open while travelling</div>
        <div class="form-check form-switch d-inline-block text-start mb-3"><input class="form-check-input" type="checkbox" id="trkWake" checked><label class="form-check-label small" for="trkWake">Keep the screen on while tracking</label></div>
        <button type="button" class="btn btn-outline-danger w-100 trk-big" data-track-end><i class="bi bi-stop-circle"></i> End my day</button>
    <?php else: ?>
        <i class="bi bi-check-circle-fill display-5 text-success"></i>
        <h2 class="h5 mt-2">Day ended at <?= date('h:i A', strtotime((string) $day['ended_at'])) ?></h2>
        <div class="trk-km my-2"><?= number_format((float) $day['km'], 1) ?> km</div>
        <button type="button" class="btn btn-outline-success w-100 trk-big mt-2" data-track-start><i class="bi bi-arrow-repeat"></i> Carry on tracking</button>
    <?php endif ?>
        <div class="small text-danger mt-2" id="trkMsg"></div>
    </div></div>
    <?php if ($v['tasks']): ?>
    <div class="card mt-3"><div class="card-body py-3">
        <div class="d-flex align-items-center gap-2"><i class="bi bi-pin-map fs-4" style="color:var(--brand)"></i>
            <div class="flex-grow-1"><b>Today's visits</b><div class="small text-muted"><?= $v['chosen'] ? $v['visited'] . ' of ' . $v['chosen'] . ' visited' : $v['tasks'] . ' task(s) assigned · choose the ones you will do today' ?></div></div>
            <a href="<?= site_url('admin/map/route') ?>" class="btn btn-sm btn-outline-secondary"><?= $v['chosen'] ? 'Open' : 'Choose' ?></a></div>
        <?php if ($route['nav']): ?><a href="<?= esc($route['nav'][0]) ?>" target="_blank" class="btn btn-primary w-100 mt-2"><i class="bi bi-sign-turn-right"></i> Navigate (best route)</a><?php endif ?>
    </div></div>
    <?php endif ?>
    <a href="<?= site_url('field-app') ?>" class="alert alert-success d-flex align-items-center gap-2 mt-3 text-decoration-none" id="getApp" style="display:none!important"><i class="bi bi-android2 fs-3"></i><span><b>Get the Sygma Field app</b><br><span class="small">Records your travel with the screen off. One-time install.</span></span></a>
    <script>if (/android/i.test(navigator.userAgent)) document.getElementById('getApp').style.removeProperty('display');</script>
    <p class="small text-muted mt-2 px-1"><i class="bi bi-info-circle"></i> Recorded only between <b>Start my day</b> and <b>End my day</b>.</p>
</div>
<div class="col-lg-7">
    <?php if ($day && $r['stops']): ?>
        <?= view('admin/track/_map', ['r' => $r]) ?>
        <div class="card"><div class="card-body"><?= view('admin/track/_timeline', ['r' => $r]) ?></div></div>
        <a class="btn btn-sm btn-light mt-2" href="<?= site_url('admin/track/day') ?>"><i class="bi bi-file-text"></i> Full day report</a>
    <?php endif ?>
</div>
</div>
<?= $this->endSection() ?>
