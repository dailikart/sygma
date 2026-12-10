<?php $viewer = ! empty($viewer); /* true: the customer's link (view only, no login) */ ?>
<?= $this->extend($viewer ? 'public/design_layout' : 'admin/layout') ?>
<?= $this->section('title') ?><?= $viewer ? 'Your solar design ' . esc($design['design_no']) : ($design['id'] ? '3D Design ' . esc($design['design_no']) : 'New 3D roof design') ?><?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php
$init = [
    'id'        => $design['id'],
    'name'      => $design['name'] ?? '',
    'lead_id'   => $design['lead_id'] ?? null,
    'lead_kw'   => $lead && (float) ($lead['required_kw'] ?? 0) > 0 ? (float) $lead['required_kw'] : null,
    'latitude'  => $design['latitude'] !== null ? (float) $design['latitude'] : null,
    'longitude' => $design['longitude'] !== null ? (float) $design['longitude'] : null,
    'data'      => $design['data'] ? json_decode((string) $design['data'], true) : null,
    'panels'    => $panels,
    'canEdit'   => $canEdit,
    'viewer'    => $viewer,
    'photos'    => $photos,
    'mapsKey'   => $mapsKey,
    'urls'      => $viewer ? [
        'photoUpload' => '', 'save' => '', 'quotation' => null, 'designs' => '',
        'photoBase'   => site_url('design/' . $token . '/photo/'),
        'yield'       => site_url('design/' . $token . '/yield'),
    ] : [
        'photoUpload' => site_url('admin/designs/photos'),
        'photoBase'   => site_url('admin/designs/photos/'),
        'save'      => site_url('admin/designs/save' . ($design['id'] ? '/' . $design['id'] : '')),
        'yield'     => site_url('admin/designs/yield'),
        'quotation' => $design['id'] ? site_url('admin/designs/' . $design['id'] . '/quotation') : null,
        'designs'   => site_url('admin/designs'),
    ],
    'csrf'      => csrf_hash(),
];
?>
<link rel="stylesheet" href="<?= asset('assets/css/roof-designer.css') ?>">
<?php if ($viewer): ?>
<div class="card card-body py-2 mb-3">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <div><div class="fw-semibold fs-5"><i class="bi bi-sun text-warning"></i> Solar design for <?= esc($lead['name'] ?? $design['name']) ?></div>
            <div class="small text-muted"><?= esc($design['design_no']) ?><?= ! empty($lead['city']) ? ' · ' . esc($lead['city']) : '' ?><?= $design['share_expires_on'] ? ' · link valid until ' . date('d M Y', strtotime($design['share_expires_on'])) : '' ?></div></div>
        <div class="ms-auto small text-muted">Turn the house with your finger or mouse · press <b>Play day</b> to watch the sun and shadows</div>
    </div>
</div>
<?php endif ?>
<div class="rd-top card card-body py-2 mb-3<?= $viewer ? ' d-none' : '' ?>">
    <div class="row g-2 align-items-end">
        <div class="col-md-3"><label class="form-label small mb-0">Design name</label>
            <input id="dName" class="form-control form-control-sm" maxlength="150" placeholder="Customer · site" value="<?= esc((string) $design['name']) ?>"></div>
        <div class="col-md-3"><label class="form-label small mb-0">Lead</label>
            <select id="dLead" class="form-select form-select-sm" data-search><option value="">— None —</option>
                <?php foreach ($leads as $l): ?><option value="<?= $l['id'] ?>" <?= (int) $design['lead_id'] === (int) $l['id'] ? 'selected' : '' ?>><?= esc($l['name'] . ($l['city'] ? ' · ' . $l['city'] : '')) ?></option><?php endforeach ?>
            </select></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-0">Latitude</label><input id="dLat" type="number" step="0.000001" class="form-control form-control-sm" placeholder="e.g. 11.341"></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-0">Longitude</label><input id="dLng" type="number" step="0.000001" class="form-control form-control-sm" placeholder="e.g. 77.717"></div>
        <div class="col-md-2 d-flex gap-1">
            <button type="button" id="btnLocate" class="btn btn-sm btn-outline-secondary" title="Use this phone's location (stand on the roof)"><i class="bi bi-geo-alt"></i></button>
            <button type="button" id="btnMap" class="btn btn-sm btn-outline-secondary" title="Find the house on the satellite map"><i class="bi bi-map"></i></button>
            <button type="button" id="btnStreet" class="btn btn-sm btn-outline-secondary" title="Street View of the site in Google Maps (opens a new tab, free)"><i class="bi bi-person-walking"></i></button>
            <?php if ($canEdit): ?><button type="button" id="btnSave" class="btn btn-sm btn-primary flex-grow-1"><i class="bi bi-save"></i> Save</button><?php endif ?>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center mt-2 small">
        <span id="saveMsg" class="text-muted"><?= $design['id'] ? 'Design ' . esc($design['design_no']) : 'Not saved yet' ?></span>
        <?php if ($lead): ?><a href="<?= site_url('admin/leads/' . $lead['id']) ?>" class="ms-2"><i class="bi bi-person"></i> <?= esc($lead['name']) ?></a><?php endif ?>
        <?php if (! empty($design['address'])): ?><span class="text-muted ms-2"><i class="bi bi-geo"></i> <?= esc($design['address']) ?></span><?php endif ?>
        <span class="ms-auto"></span>
        <?php if ($quotation): ?><a class="btn btn-sm btn-outline-success" href="<?= site_url('admin/quotations/' . $quotation['id']) ?>"><i class="bi bi-file-earmark-text"></i> <?= esc($quotation['quote_no']) ?></a><?php endif ?>
        <?php if (can('quotations.manage') && \App\Libraries\Features::on('quotations')): ?><button type="button" id="btnQuote" class="btn btn-sm btn-success" <?= $design['id'] ? '' : 'disabled title="Save the design first"' ?>><i class="bi bi-file-earmark-plus"></i> Create quotation from design</button><?php endif ?>
        <?php if (! $viewer && $design['id'] && $canEdit): ?><button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#shareModal"><i class="bi bi-share"></i> Share link<?= ! empty($design['share_token']) && (! $design['share_expires_on'] || $design['share_expires_on'] >= date('Y-m-d')) ? ' <span class="badge text-bg-success">on</span>' : '' ?></button><?php endif ?>
        <?php if ($design['id'] && $canEdit): ?><form method="post" action="<?= site_url('admin/designs/' . $design['id'] . '/delete') ?>" class="d-inline"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" data-confirm="Delete this design?"><i class="bi bi-trash"></i></button></form><?php endif ?>
    </div>
</div>

<div class="row g-3<?= $viewer ? ' rd-viewer' : '' ?>">
    <!-- ===================== settings ===================== -->
    <div class="col-lg-3 rd-side<?= $viewer ? ' d-none' : '' ?>">
        <div class="card mb-3"><div class="card-header bg-white fw-semibold py-2"><i class="bi bi-house"></i> Roof</div><div class="card-body py-2">
            <div class="row g-2">
                <div class="col-4"><label class="form-label small mb-0">Floors</label><select id="rFloors" class="form-select form-select-sm" title="Sets the building height (3.2 m a floor)">
                    <?php foreach ([1 => 'Ground', 2 => 'G+1', 3 => 'G+2', 4 => 'G+3', 5 => 'G+4'] as $n => $t): ?><option value="<?= $n ?>"><?= $n ?> · <?= $t ?></option><?php endforeach ?></select></div>
                <div class="col-4"><label class="form-label small mb-0">Height (m)</label><input id="rH" type="number" step="0.1" min="2" max="60" class="form-control form-control-sm"></div>
                <div class="col-4"><label class="form-label small mb-0">Parapet (m)</label><input id="rPar" type="number" step="0.05" min="0" max="3" class="form-control form-control-sm"></div>
            </div>
            <div class="small text-muted mt-2 mb-1">Quick shape (metres)</div>
            <div class="input-group input-group-sm mb-2">
                <input id="rW" type="number" step="0.1" min="2" class="form-control" placeholder="Width" value="12">
                <span class="input-group-text">×</span>
                <input id="rD" type="number" step="0.1" min="2" class="form-control" placeholder="Depth" value="10">
                <button id="shapeRect" class="btn btn-outline-secondary" type="button" title="Rectangle"><i class="bi bi-square"></i></button>
                <button id="shapeL" class="btn btn-outline-secondary" type="button" title="L-shape"><i class="bi bi-bounding-box-circles"></i></button>
            </div>
            <div class="d-flex gap-1 flex-wrap">
                <button id="btnDraw" class="btn btn-sm btn-outline-primary" type="button"><i class="bi bi-pencil"></i> Draw outline</button>
                <button id="btnRotL" class="btn btn-sm btn-outline-secondary" type="button" title="Rotate roof 1° left"><i class="bi bi-arrow-counterclockwise"></i></button>
                <button id="btnRotR" class="btn btn-sm btn-outline-secondary" type="button" title="Rotate roof 1° right"><i class="bi bi-arrow-clockwise"></i></button>
            </div>
            <div class="form-text">Drag the corners; click an edge length to type the exact metres. North is up.</div>
        </div></div>

        <div class="card mb-3"><div class="card-header bg-white fw-semibold py-2"><i class="bi bi-image"></i> Photos</div><div class="card-body py-2">
            <div class="small fw-semibold mb-1">Top-view photo <span class="text-muted fw-normal">(trace the roof over it)</span></div>
            <div class="d-flex gap-1 flex-wrap mb-2" id="bgButtons">
                <label class="btn btn-sm btn-outline-primary mb-0 <?= $canEdit ? '' : 'disabled' ?>"><i class="bi bi-upload"></i> Upload photo<input type="file" id="bgFile" accept="image/jpeg,image/png,image/webp" hidden></label>
                <button type="button" id="bgGoogle" class="btn btn-sm btn-outline-secondary"><i class="bi bi-globe-asia-australia"></i> Satellite</button>
                <button type="button" id="btnDetect" class="btn btn-sm btn-outline-success"><i class="bi bi-magic"></i> Detect roof</button>
            </div>
            <div id="bgCtl" hidden>
                <div class="small text-muted mb-1" id="bgInfo"></div>
                <label class="form-label small mb-0">See-through</label>
                <input type="range" id="bgOpacity" min="0.15" max="1" step="0.05" class="form-range">
                <div id="bgUploadCtl">
                    <label class="form-label small mb-0">Turn photo <span id="bgRotVal">0°</span></label>
                    <input type="range" id="bgRot" min="-180" max="180" step="0.5" class="form-range">
                    <div class="d-flex gap-1 flex-wrap">
                        <button type="button" id="bgScale" class="btn btn-sm btn-outline-primary"><i class="bi bi-rulers"></i> Set scale</button>
                        <button type="button" id="bgMove" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrows-move"></i> Move photo</button>
                    </div>
                </div>
                <div class="d-flex gap-1 flex-wrap mt-1">
                    <button type="button" id="bgHide" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye-slash"></i> Hide</button>
                    <button type="button" id="bgRemove" class="btn btn-sm btn-outline-danger"><i class="bi bi-x-lg"></i> Remove</button>
                </div>
            </div>
            <div id="googleInfo" class="small mt-2" hidden></div>
            <hr class="my-2">
            <div class="small fw-semibold mb-1">Site photos</div>
            <label class="btn btn-sm btn-outline-secondary mb-2 <?= $canEdit ? '' : 'disabled' ?>"><i class="bi bi-camera"></i> Add photos<input type="file" id="siteFiles" accept="image/jpeg,image/png,image/webp" multiple hidden></label>
            <div id="siteGrid" class="rd-photos"></div>
            <div class="progress mt-1" style="height:4px" hidden id="upProgWrap"><div class="progress-bar" id="upProg" style="width:0%"></div></div>
        </div></div>

        <div class="card mb-3"><div class="card-header bg-white fw-semibold py-2"><i class="bi bi-boxes"></i> On the roof</div><div class="card-body py-2">
            <div class="d-flex gap-1 flex-wrap mb-2">
                <button class="btn btn-sm btn-outline-secondary" type="button" data-add="tank"><i class="bi bi-cylinder"></i> Water tank</button>
                <button class="btn btn-sm btn-outline-secondary" type="button" data-add="room"><i class="bi bi-box"></i> Staircase room</button>
                <button class="btn btn-sm btn-outline-secondary" type="button" data-add="tree"><i class="bi bi-tree"></i> Tree / pole</button>
            </div>
            <div id="obsList" class="small"></div>
        </div></div>

        <div class="card mb-3"><div class="card-header bg-white fw-semibold py-2"><i class="bi bi-grid-3x3"></i> Panels</div><div class="card-body py-2">
            <div class="row g-2 mb-2">
                <div class="col-12"><label class="form-label small mb-0 fw-semibold" for="pTarget" title="Total system size the customer is taking, e.g. 3 or 5.5. Leave empty to fill the whole roof.">System size kW</label><input id="pTarget" type="number" step="0.1" min="0.3" max="500" placeholder="Empty = fill the roof" class="form-control form-control-sm"></div>
                <div class="col-12"><div class="small text-muted" id="pTargetNote">Empty = fill the roof</div></div>
            </div>
            <label class="form-label small mb-0">Panel</label>
            <select id="pSel" class="form-select form-select-sm mb-2"></select>
            <div class="row g-2">
                <div class="col-4"><label class="form-label small mb-0" title="Rating of ONE panel in watts, e.g. 545 or 630 – not the system size">Watt / panel</label><input id="pWatt" type="number" min="50" max="1000" placeholder="e.g. 630" class="form-control form-control-sm"></div>
                <div class="col-4"><label class="form-label small mb-0">Length m</label><input id="pLen" type="number" step="0.001" class="form-control form-control-sm"></div>
                <div class="col-4"><label class="form-label small mb-0">Width m</label><input id="pWid" type="number" step="0.001" class="form-control form-control-sm"></div>
                <div class="col-6"><label class="form-label small mb-0">Orientation</label><select id="pOrient" class="form-select form-select-sm"><option value="portrait">Portrait</option><option value="landscape">Landscape</option></select></div>
                <div class="col-6"><label class="form-label small mb-0">Tilt °</label><input id="pTilt" type="number" min="0" max="60" class="form-control form-control-sm"></div>
                <div class="col-6"><label class="form-label small mb-0">Facing</label><select id="pAz" class="form-select form-select-sm">
                    <option value="180">South</option><option value="150">South-east</option><option value="210">South-west</option><option value="90">East</option><option value="270">West</option><option value="0">North</option></select></div>
                <div class="col-12"><button id="btnBest" type="button" class="btn btn-sm btn-outline-success w-100" title="Best facing and tilt for this location, from the sun's path over the year"><i class="bi bi-brightness-high"></i> Best angle</button><div id="bestAngleBox" class="small"></div></div>
                <div class="col-6"><label class="form-label small mb-0">Structure height m</label><input id="pFront" type="number" step="0.1" min="0" max="6" class="form-control form-control-sm" title="Height of the panel's low edge above the roof"></div>
                <div class="col-6"><label class="form-label small mb-0">Edge setback m</label><input id="pSetback" type="number" step="0.05" min="0" class="form-control form-control-sm"></div>
                <div class="col-6"><label class="form-label small mb-0">Obstacle gap m</label><input id="pClear" type="number" step="0.05" min="0" class="form-control form-control-sm"></div>
                <div class="col-12"><div class="form-check form-switch small"><input class="form-check-input" type="checkbox" id="pGapAuto"><label class="form-check-label" for="pGapAuto">Auto row gap (no row shading 9 AM–3 PM in winter)</label></div></div>
                <div class="col-6"><label class="form-label small mb-0">Row gap m</label><input id="pGap" type="number" step="0.05" min="0" class="form-control form-control-sm"></div>
                <div class="col-6 d-flex align-items-end"><button id="btnRefill" class="btn btn-sm btn-outline-primary w-100" type="button"><i class="bi bi-magic"></i> Re-fill roof</button></div>
            </div>
            <div class="form-text">Click a panel on the plan to take it away; click a free (dashed) spot to put a panel there – that is how you move panels. With a system size, only that many panels are placed, on the sunniest spots: panels = size × 1000 ÷ watt, rounded to the nearest (e.g. 3 kW ÷ 620 W = 4.8 → 5 panels).</div>
        </div></div>
    </div>

    <!-- ===================== plan / 3D ===================== -->
    <div class="col-lg-6 rd-view-col">
        <div class="card">
            <div class="card-header bg-white py-2 d-flex align-items-center gap-2">
                <ul class="nav nav-pills nav-sm">
                    <li class="nav-item"><button class="nav-link py-1 active" type="button" data-view="plan"><i class="bi bi-grid"></i> Plan</button></li>
                    <li class="nav-item"><button class="nav-link py-1" type="button" data-view="3d"><i class="bi bi-badge-3d"></i> 3D view</button></li>
                    <li class="nav-item"><button class="nav-link py-1" type="button" data-view="photo" title="The panels drawn into your own photo of the house"><i class="bi bi-image"></i> On photo</button></li>
                    <li class="nav-item"><button class="nav-link py-1" type="button" data-view="street" title="Google Street View of the site, inside the app"><i class="bi bi-person-walking"></i> Street</button></li>
                </ul>
                <div class="form-check form-switch small ms-2 mb-0" id="heatWrap"><input class="form-check-input" type="checkbox" id="heatOn"><label class="form-check-label" for="heatOn">Shading colours</label></div>
                <div id="houseBar" class="d-none d-flex flex-wrap align-items-center gap-2 small">
                    <div class="form-check form-switch mb-0" title="The whole house: inverter, DCDB, ACDB, net meter, cables, earthing, lightning arrester"><input class="form-check-input" type="checkbox" id="houseOn"><label class="form-check-label" for="houseOn">House &amp; equipment</label></div>
                    <div class="form-check form-switch mb-0" title="Plain walls with your own photos on them, the real satellite photo on the roof and ground"><input class="form-check-input" type="checkbox" id="realOn"><label class="form-check-label" for="realOn">Real look</label></div>
                    <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" id="flowOn"><label class="form-check-label" for="flowOn">Power flow</label></div>
                    <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" id="labelsOn"><label class="form-check-label" for="labelsOn">Labels</label></div>
                    <div class="form-check form-switch mb-0" title="Area protected by the lightning arrester"><input class="form-check-input" type="checkbox" id="zoneOn"><label class="form-check-label" for="zoneOn">LA zone</label></div>
                    <label class="d-flex align-items-center gap-1 mb-0" title="Which way the main door and front of the house face (the road side)">Front <select id="houseFace" class="form-select form-select-sm py-0" style="width:auto"><option value="">Auto (sun side)</option><option value="0">North</option><option value="90">East</option><option value="180">South</option><option value="270">West</option><option value="45">North-east</option><option value="135">South-east</option><option value="225">South-west</option><option value="315">North-west</option></select></label>
                    <button type="button" class="btn btn-sm btn-outline-secondary py-0" id="btnWall" title="Put the inverter and boxes on the next wall"><i class="bi bi-arrow-repeat"></i> Wall</button>
                    <button type="button" class="btn btn-sm btn-outline-primary py-0" id="btnPresent" title="Full screen, slowly turning, for showing the customer"><i class="bi bi-easel"></i> Present</button>
                </div>
                <span id="modeHint" class="small text-primary ms-auto"></span>
            </div>
            <div class="rd-stage">
                <div id="plan" class="rd-plan"></div>
                <div class="rd-zoom btn-group-vertical shadow-sm" id="zoomBar">
                    <button type="button" class="btn btn-sm btn-light" id="zoomIn" title="Zoom in (or mouse wheel)"><i class="bi bi-plus-lg"></i></button>
                    <button type="button" class="btn btn-sm btn-light" id="zoomOut" title="Zoom out"><i class="bi bi-dash-lg"></i></button>
                    <button type="button" class="btn btn-sm btn-light" id="zoomRoof" title="Zoom to the roof"><i class="bi bi-house"></i></button>
                    <button type="button" class="btn btn-sm btn-light" id="zoomAll" title="Whole photo"><i class="bi bi-arrows-fullscreen"></i></button>
                </div>
                <div class="rd-drawbar shadow-sm" id="drawBar" hidden>
                    <button type="button" class="btn btn-sm btn-light" id="drawUndo"><i class="bi bi-arrow-counterclockwise"></i> Undo corner</button>
                    <button type="button" class="btn btn-sm btn-light" id="drawReset"><i class="bi bi-eraser"></i> Start again</button>
                    <button type="button" class="btn btn-sm btn-primary" id="drawDone"><i class="bi bi-check-lg"></i> Finish</button>
                    <button type="button" class="btn btn-sm btn-light" id="drawCancel"><i class="bi bi-x-lg"></i> Cancel</button>
                </div>
                <div id="view3d" class="rd-3d" hidden></div>
                <div id="viewPhoto" class="rd-3d d-flex flex-column bg-dark" hidden>
                    <div class="pv-bar d-flex flex-wrap align-items-center gap-2 p-2 bg-white border-bottom small">
                        <?php if ($canEdit): ?><label class="btn btn-sm btn-outline-primary mb-0"><i class="bi bi-camera"></i> Take / upload photo<input type="file" id="pvFile" accept="image/*" capture="environment" hidden></label><?php else: ?><input type="file" id="pvFile" hidden><?php endif ?>
                        <div id="pvThumbs" class="pv-thumbs"></div>
                        <select id="pvWallSel" class="form-select form-select-sm" style="width:auto" title="The wall you will mark in the photo"></select>
                        <button type="button" id="pvMark" class="btn btn-sm btn-primary"><i class="bi bi-bounding-box"></i> Mark the wall</button>
                        <button type="button" id="pvEdit" class="btn btn-sm btn-outline-secondary" title="Show / hide the corner dots"><i class="bi bi-pin-angle"></i></button>
                        <span id="pvLens" hidden class="d-flex align-items-center gap-1" title="Phone lens: move if the panels look too big or too small">Lens <input type="range" id="pvLensVal" min="40" max="200" step="1" style="width:90px"></span>
                        <button type="button" id="pvDownload" class="btn btn-sm btn-outline-success ms-auto"><i class="bi bi-download"></i> Download picture</button>
                    </div>
                    <div id="pvStage" class="position-relative flex-grow-1 overflow-hidden">
                        <div id="pvEmpty" class="position-absolute top-50 start-50 translate-middle text-center text-white small" style="max-width:380px">Take a photo of the house from the road (whole wall in view, a little from the side is best), then click <b>Mark the wall</b> and click its 4 corners. The panels are drawn on your photo.</div>
                        <div id="pvWrap" class="position-absolute" hidden><img id="pvImg" alt="" class="w-100 h-100 d-block" style="user-select:none" draggable="false"><canvas id="pvCanvas" class="position-absolute top-0 start-0 w-100 h-100" style="pointer-events:none"></canvas><svg id="pvSvg" class="position-absolute top-0 start-0 w-100 h-100" preserveAspectRatio="none"></svg></div>
                    </div>
                </div>
                <div id="viewStreet" class="rd-3d" hidden><div id="streetPano" class="w-100 h-100"></div><div id="streetMsg" class="position-absolute top-50 start-50 translate-middle text-center small bg-white rounded p-3 shadow-sm" style="max-width:340px" hidden></div></div>
            </div>
            <div class="card-footer bg-light py-2 small" id="wallPhotos" hidden></div>
            <div class="card-footer bg-white py-2" id="sunBar">
                <div class="d-flex flex-wrap align-items-center gap-2 small">
                    <i class="bi bi-sun text-warning"></i>
                    <select id="sunMonth" class="form-select form-select-sm" style="width:auto">
                        <?php foreach (['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'] as $i => $m): ?><option value="<?= $i ?>" <?= $i === 11 ? 'selected' : '' ?>><?= $m ?> 21</option><?php endforeach ?>
                    </select>
                    <input id="sunHour" type="range" min="5.5" max="18.5" step="0.05" value="10" class="form-range" style="max-width:260px">
                    <span id="sunLabel" class="text-muted" style="min-width:150px"></span>
                    <button id="btnPlay" type="button" class="btn btn-sm btn-outline-secondary"><i class="bi bi-play-fill"></i> Play day</button>
                    <label class="form-check-label d-flex align-items-center gap-1 ms-2" title="Sun's path across the sky on 21 June, 21 March / September and 21 December"><input id="sunPathChk" type="checkbox" class="form-check-input mt-0" checked> Sun path</label>
                    <span class="small text-muted"><span style="color:#f97316">━</span> 21 Jun <span style="color:#eab308">━</span> 21 Mar/Sep <span style="color:#3b82f6">━</span> 21 Dec</span>
                </div>
                <div class="small text-muted mt-1" id="facingCompare"></div>
            </div>
        </div>
    </div>

    <!-- ===================== results ===================== -->
    <div class="col-lg-3 rd-res-col">
        <div class="card mb-3"><div class="card-header bg-white fw-semibold py-2"><i class="bi bi-lightning-charge"></i> <?= $viewer ? 'Your system' : 'Results' ?></div><div class="card-body py-2">
            <div class="rd-kpis">
                <div><small>Panels</small><b id="resPanels">0</b></div>
                <div><small>System size</small><b id="resKw">0 kW</b></div>
                <div><small>Shading loss</small><b id="resLoss">—</b></div>
                <div><small>Generation / year</small><b id="resKwh">—</b></div>
            </div>
            <div class="small mt-1" id="resPerDay"></div>
            <div class="small text-muted mt-2" id="resYield"></div>
            <div id="resMonthly" class="mt-2"></div>
            <button id="btnSimulate" type="button" class="btn btn-sm btn-outline-warning w-100 mt-2<?= $viewer ? ' d-none' : '' ?>"><i class="bi bi-brightness-high"></i> Run shading analysis</button>
            <div class="progress mt-2" style="height:6px" hidden id="simProgWrap"><div class="progress-bar bg-warning" id="simProg" style="width:0%"></div></div>
            <div class="form-text" id="simNote">Year-round sun path: shadows from tanks, rooms, trees, the parapet and other rows.</div>
        </div></div>
        <?php if ($viewer): ?>
        <div class="card"><div class="card-body py-2 small text-muted">
            <b class="text-body">What you see</b>
            <ul class="ps-3 mb-0">
                <li>Your roof with the solar panels, the inverter and the meter on the wall, the earthing and the lightning arrester.</li>
                <li>Click any part to read what it does.</li>
                <li>Change the month and the time, or press <b>Play day</b>: the sun moves and the shadows follow.</li>
                <li>Generation is an estimate from solar data for your location.</li>
            </ul>
        </div></div>
        <?php endif ?>
        <div class="card<?= $viewer ? ' d-none' : '' ?>"><div class="card-body py-2 small text-muted">
            <b class="text-body">How to use</b>
            <ol class="ps-3 mb-0">
                <li>Set the site location (or tap <i class="bi bi-geo-alt"></i> on the roof).</li>
                <li>Shape the roof: quick size, or <b>Draw outline</b>.</li>
                <li>Add the water tank, staircase room, trees.</li>
                <li>Pick the panel; the roof fills itself.</li>
                <li>Check the 3D view and shading, then <b>Save</b>.</li>
                <li><b>Create quotation</b>: kW, kit, generation and the 3D picture go in.</li>
            </ol>
        </div></div>
    </div>
</div>

<div class="modal fade" id="mapModal" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-centered"><div class="modal-content">
    <div class="modal-header py-2"><h5 class="modal-title h6"><i class="bi bi-map"></i> Find the house</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body p-2">
        <div id="mapSearchBox" class="mb-2"></div>
        <div class="position-relative"><div id="mapCanvas" style="height:62vh;border-radius:8px;background:#e2e8f0"></div><div class="rd-crosshair"></div></div>
        <div class="small text-muted mt-1" id="mapMsg">Search the address or drag the map so the cross is on the roof.</div>
    </div>
    <div class="modal-footer py-2"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button><button type="button" id="mapUse" class="btn btn-primary btn-sm"><i class="bi bi-check2"></i> Use this spot</button></div>
</div></div></div>

<?php if (! $viewer && $design['id'] && $canEdit):
    $shareUrl = ! empty($design['share_token']) ? site_url('design/' . $design['share_token']) : '';
    $shareOn  = $shareUrl && (! $design['share_expires_on'] || $design['share_expires_on'] >= date('Y-m-d'));
    $waPhone  = preg_replace('/\D/', '', (string) ($lead['phone'] ?? '')); $waPhone = strlen($waPhone) === 10 ? '91' . $waPhone : $waPhone;
    $waText   = 'Dear ' . ($lead['name'] ?? 'Sir/Madam') . ', here is the 3D design of your solar system from ' . setting('Solar.companyName') . ': ' . $shareUrl
        . ($design['share_expires_on'] ? ' (valid until ' . date('d M Y', strtotime($design['share_expires_on'])) . ')' : '');
?>
<div class="modal fade" id="shareModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header py-2"><h5 class="modal-title h6"><i class="bi bi-share"></i> Share the 3D design with the customer</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
        <?php if ($shareUrl): ?>
            <div class="alert <?= $shareOn ? 'alert-success' : 'alert-warning' ?> py-2 small">
                <?= $shareOn ? 'Link is on' : 'Link expired' ?><?= $design['share_expires_on'] ? ($shareOn ? ' – works until ' : ' on ') . '<b>' . date('d M Y', strtotime($design['share_expires_on'])) . '</b>' : ' – no end date' ?>.
                Opened <?= (int) $design['share_views'] ?> time(s)<?= $design['share_viewed_at'] ? ', last ' . date('d M Y H:i', strtotime($design['share_viewed_at'])) : '' ?>.
            </div>
            <?php if ($shareOn): ?>
            <div class="input-group input-group-sm mb-2">
                <input class="form-control font-monospace" id="shareUrl" readonly value="<?= esc($shareUrl) ?>" onclick="this.select()">
                <button class="btn btn-outline-secondary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('shareUrl').value);this.textContent='Copied'">Copy</button>
                <a class="btn btn-outline-secondary" href="<?= esc($shareUrl) ?>" target="_blank" rel="noopener" title="Open as the customer sees it"><i class="bi bi-box-arrow-up-right"></i></a>
            </div>
            <a class="btn btn-success btn-sm mb-3" target="_blank" rel="noopener" href="https://wa.me/<?= esc($waPhone) ?>?text=<?= rawurlencode($waText) ?>"><i class="bi bi-whatsapp"></i> Send on WhatsApp<?= $waPhone ? ' to ' . esc($lead['name'] ?? '') : '' ?></a>
            <?php endif ?>
        <?php else: ?>
            <p class="small text-muted">Make a link the customer can open on the phone without logging in: the 3D house with the panels, the sun moving over the day and the expected generation. They can look but not change anything. The link stops working after the date you choose.</p>
        <?php endif ?>
        <form method="post" action="<?= site_url('admin/designs/' . $design['id'] . '/share') ?>" class="d-flex flex-wrap gap-2 align-items-end">
            <?= csrf_field() ?>
            <div><label class="form-label small mb-0">Link works for</label>
                <select name="days" class="form-select form-select-sm">
                    <?php foreach ([3 => '3 days', 7 => '7 days', 15 => '15 days', 30 => '30 days', 60 => '60 days', 90 => '90 days', 0 => 'No end date'] as $v => $t): ?><option value="<?= $v ?>" <?= $v === 15 ? 'selected' : '' ?>><?= $t ?></option><?php endforeach ?>
                </select></div>
            <button class="btn btn-primary btn-sm"><i class="bi bi-link-45deg"></i> <?= $shareUrl ? 'Set new end date' : 'Create link' ?></button>
        </form>
        <?php if ($shareOn): ?>
        <form method="post" action="<?= site_url('admin/designs/' . $design['id'] . '/unshare') ?>" class="mt-2"><?= csrf_field() ?>
            <button class="btn btn-link btn-sm text-danger p-0" data-confirm="Stop the link? The customer will see 'link expired'."><i class="bi bi-x-circle"></i> Stop sharing now</button></form>
        <?php endif ?>
        <div class="form-text">Save the design first: the customer sees the last saved version.</div>
    </div>
</div></div></div>
<?php endif ?>
<script type="application/json" id="rd-init"><?= json_encode($init, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<script type="importmap">{"imports": {"three": "<?= base_url('assets/vendor/three/three.module.min.js') ?>", "three/addons/OrbitControls.js": "<?= base_url('assets/vendor/three/OrbitControls.js') ?>", "sygma/house-kit": "<?= asset('assets/js/house-kit.js') ?>"}}</script>
<script type="module" src="<?= asset('assets/js/roof-designer.js') ?>"></script>
<?= $this->endSection() ?>
