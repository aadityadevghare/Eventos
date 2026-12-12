<?php
// =============================================================================
// LABORATORY 3D DIGITAL TWIN, AI STRUCTURE DETECTION & MULTI-LAB ALLOCATION
// =============================================================================
$activeLab = null;
foreach ($labs as $l) {
    if ((int) $l['id'] === $activeLabId) {
        $activeLab = $l;
        break;
    }
}

$layoutConfig = [];
if (! empty($activeLab['layout_config'])) {
    $decodedCfg = json_decode((string) $activeLab['layout_config'], true);
    if (is_array($decodedCfg)) {
        $layoutConfig = $decodedCfg;
    }
}

$teamPalette  = ['#2563eb', '#0891b2', '#d97706', '#db2777', '#4f46e5', '#0d9488', '#ea580c', '#0284c7'];
$teamColorMap = [];
$tIdx         = 0;

$seatData = [];
foreach ($seats as $s) {
    $alloc = $allocations[(int) $s['id']] ?? null;
    $tid   = ! empty($alloc['team_id']) ? (int) $alloc['team_id'] : null;
    if ($tid !== null && ! isset($teamColorMap[$tid])) {
        $teamColorMap[$tid] = $teamPalette[$tIdx % count($teamPalette)];
        $tIdx++;
    }

    $seatData[] = [
        'id'            => (int) $s['id'],
        'label'         => $s['seat_label'],
        'row'           => (int) $s['row_num'],
        'col'           => (int) $s['col_num'],
        'facing'        => $s['facing'] ?? 'north',
        'pos_x'         => $s['pos_x'] !== null ? (float) $s['pos_x'] : null,
        'pos_z'         => $s['pos_z'] !== null ? (float) $s['pos_z'] : null,
        'system_code'   => $s['system_code'],
        'seat_type'     => $s['seat_type'],
        'is_available'  => (int) $s['is_available'] === 1,
        'occupied'      => $alloc !== null,
        'assignee_type' => $alloc['assignee_type'] ?? null,
        'assignee_name' => $alloc['assignee_name'] ?? null,
        'role_display'  => $alloc['role_display'] ?? null,
        'team_id'       => $tid,
        'team_name'     => $alloc['team_name'] ?? null,
        'team_code'     => $alloc['team_code'] ?? null,
        'team_color'    => $tid !== null ? $teamColorMap[$tid] : null,
    ];
}

$totalSeats     = count($seatData);
$occupiedCount  = count(array_filter($seatData, static fn ($x) => $x['occupied']));
$teamSeatsCount = count(array_filter($seatData, static fn ($x) => $x['occupied'] && $x['assignee_type'] === 'team'));
$coreCount      = count(array_filter($seatData, static fn ($x) => $x['occupied'] && $x['assignee_type'] === 'core_committee'));
$judgeCount     = count(array_filter($seatData, static fn ($x) => $x['occupied'] && $x['assignee_type'] === 'judge'));
$disabledCount  = count(array_filter($seatData, static fn ($x) => ! $x['is_available']));
$availableCount = max(0, $totalSeats - $occupiedCount - $disabledCount);
$labImageUrl    = ! empty($activeLab['lab_image_path']) ? base_url($activeLab['lab_image_path']) : '';
$activeLayout   = $activeLab['layout_type'] ?? 'photo_extracted';
$layoutLabel    = $layoutConfig['layout_label'] ?? 'Photo-Extracted Lab Structure';
?>

<!-- ========================================================================= -->
<!-- SECTION 1: TOP EVENT / LAB SWITCHER & TOOLBAR                             -->
<!-- ========================================================================= -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form method="get" class="d-flex flex-wrap gap-2 align-items-center">
        <select name="event_id" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
            <?php if (empty($events)): ?>
                <option value="0">No events created yet</option>
            <?php else: ?>
                <?php foreach ($events as $ev): ?>
                    <option value="<?= (int) $ev['id'] ?>" <?= $activeEventId == $ev['id'] ? 'selected' : '' ?>><?= esc($ev['title']) ?></option>
                <?php endforeach; ?>
            <?php endif; ?>
        </select>
        <?php if (! empty($labs)): ?>
            <select name="lab_id" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
                <?php foreach ($labs as $l): ?>
                    <option value="<?= (int) $l['id'] ?>" <?= $activeLabId == $l['id'] ? 'selected' : '' ?>><?= esc($l['name']) ?> (<?= esc($l['room_code']) ?>)</option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
    </form>

    <?php if ($isManager): ?>
        <div class="d-flex flex-wrap gap-2">
            <?php if ($activeLab): ?>
                <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="collapse" data-bs-target="#multiLabPanel" aria-expanded="true">
                    <i class="bi bi-diagram-3 me-1"></i>Multi-Lab Allocation (<?= count($labs) ?>)
                </button>
                <?php if ($labImageUrl !== ''): ?>
                    <button type="button" class="btn btn-sm btn-outline-dark" data-bs-toggle="modal" data-bs-target="#comparePhotoModal">
                        <i class="bi bi-images me-1"></i>Compare Photo
                    </button>
                <?php endif; ?>
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()">
                    <i class="bi bi-printer me-1"></i>Print Plan
                </button>
            <?php endif; ?>
            <button class="btn btn-sm btn-dark" data-bs-toggle="modal" data-bs-target="#addLabModal"><i class="bi bi-plus-lg me-1"></i>Add Lab</button>
        </div>
    <?php endif; ?>
</div>

<?php if (! $activeLab): ?>
    <!-- ===================================================================== -->
    <!-- EMPTY STATE: CREATE FIRST LAB + AI PHOTO STRUCTURE ANALYZER           -->
    <!-- ===================================================================== -->
    <div class="ds-card p-4 p-md-5 mb-4">
        <div class="row g-4 align-items-center">
            <div class="col-lg-5">
                <span class="badge bg-primary-subtle text-primary mb-2"><i class="bi bi-cpu me-1"></i>AI Structural 3D Twin</span>
                <h4 class="fw-bold mb-2">Create Your First Computer Laboratory</h4>
                <p class="text-muted small mb-3">
                    Upload a real photo or floor plan of your laboratory. Our vision analyzer observes central divider islands, wall benches, aisles, PCs, and chair facings to construct an interactive 3D digital twin.
                </p>
            </div>
            <div class="col-lg-7">
                <?php if ($isManager): ?>
                    <form action="<?= base_url('laboratories/store') ?>" method="post" enctype="multipart/form-data" class="row g-2 border rounded-3 p-3 bg-light">
                        <?= csrf_field() ?>
                        <input type="hidden" name="event_id" value="<?= $activeEventId ?>">
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold">Lab Name *</label>
                            <input type="text" name="name" class="form-control form-control-sm" placeholder="e.g. Comps Lab 101" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold">Room Code *</label>
                            <input type="text" name="room_code" class="form-control form-control-sm" placeholder="LAB-101" required>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold">Upload Lab Photo / Floor Plan (AI Extracts Exact Structure) *</label>
                            <input type="file" name="lab_image" class="form-control form-control-sm" accept="image/*">
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold">Fallback Rows</label>
                            <input type="number" name="rows_count" class="form-control form-control-sm" value="4" min="2" max="12">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-semibold">Fallback Cols</label>
                            <input type="number" name="cols_count" class="form-control form-control-sm" value="4" min="2" max="12">
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="auto_generate_on_upload" value="1" id="initAutoGen" checked>
                                <label class="form-check-label small fw-semibold" for="initAutoGen">Auto-allocate event seats cleanly into extracted positions</label>
                            </div>
                        </div>
                        <div class="col-12 mt-2">
                            <button type="submit" class="btn btn-primary btn-sm px-4"><i class="bi bi-stars me-1"></i>Analyze Structure &amp; Launch 3D Twin</button>
                        </div>
                    </form>
                <?php else: ?>
                    <div class="alert alert-info mb-0 small">No laboratories have been configured for this event yet.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php else: ?>

<?php if ($isManager): ?>
<!-- ========================================================================= -->
<!-- SECTION 2: MULTI-LAB ALLOCATION CONTROL CENTER                            -->
<!-- ========================================================================= -->
<div class="collapse show mb-4" id="multiLabPanel">
    <div class="ds-card p-3 border-primary-subtle">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <div>
                <h6 class="fw-bold mb-0"><i class="bi bi-diagram-3-fill text-primary me-2"></i>Multiple Laboratory Allocation Engine</h6>
                <div class="text-muted" style="font-size:0.76rem;">
                    Select one or multiple labs below to distribute Teams, Participants, Judges, and Core Staff while preserving each lab's physical PC &amp; chair structure.
                </div>
            </div>
            <div class="d-flex flex-wrap gap-1 small">
                <span class="badge bg-primary-subtle text-primary">Approved: <?= (int) $demandStats['approved_participants'] ?></span>
                <span class="badge bg-warning-subtle text-dark">Pending: <?= (int) $demandStats['pending_participants'] ?></span>
                <span class="badge bg-info-subtle text-dark">Teams: <?= (int) $demandStats['teams_count'] ?></span>
                <span class="badge bg-purple-subtle text-dark">Judges: <?= (int) $demandStats['judges_count'] ?></span>
                <span class="badge bg-danger-subtle text-danger">Core: <?= (int) $demandStats['core_count'] ?></span>
            </div>
        </div>

        <form action="<?= base_url('laboratories/multi-allocate') ?>" method="post" class="row g-3 align-items-end">
            <?= csrf_field() ?>
            <input type="hidden" name="event_id" value="<?= $activeEventId ?>">

            <div class="col-lg-6">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <label class="form-label small fw-semibold mb-0">Select Target Labs (Multi-Select)</label>
                    <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="btnToggleAllLabs">Select All</button>
                </div>
                <div class="row g-2">
                    <?php foreach ($labSummaries as $ls): ?>
                        <div class="col-sm-6">
                            <label class="d-flex align-items-center justify-content-between p-2 rounded border bg-light-subtle small w-100" style="cursor:pointer;">
                                <span class="d-flex align-items-center gap-2">
                                    <input class="form-check-input mt-0 multi-lab-chk" type="checkbox" name="lab_ids[]" value="<?= $ls['id'] ?>" checked>
                                    <span>
                                        <strong class="d-block"><?= esc($ls['name']) ?></strong>
                                        <span class="text-muted" style="font-size:0.7rem;"><?= esc($ls['room_code']) ?> &middot; <?= $ls['occupied'] ?>/<?= $ls['usable'] ?> used</span>
                                    </span>
                                </span>
                                <a href="<?= base_url("laboratories?event_id={$activeEventId}&lab_id={$ls['id']}") ?>" class="badge bg-white text-primary border text-decoration-none">Open 3D</a>
                            </label>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="col-md-6 col-lg-3">
                <label class="form-label small fw-semibold mb-1">Multi-Lab Distribution</label>
                <select name="distribution_mode" class="form-select form-select-sm mb-2">
                    <option value="balanced">Balanced Split Across Selected Labs</option>
                    <option value="sequential">Fill Lab-by-Lab (Overflow to Next Lab)</option>
                </select>
                <div class="form-check form-check-inline small">
                    <input class="form-check-input" type="checkbox" name="regenerate" value="1" id="chkMultiRegen" checked>
                    <label class="form-check-label" for="chkMultiRegen">Clear &amp; re-allocate</label>
                </div>
            </div>

            <div class="col-md-6 col-lg-3">
                <div class="form-check small mb-1">
                    <input class="form-check-input" type="checkbox" name="include_pending" value="1" id="chkIncPending" <?= $demandStats['pending_participants'] > 0 ? 'checked' : '' ?>>
                    <label class="form-check-label" for="chkIncPending">Include Pending (<?= (int) $demandStats['pending_participants'] ?>)</label>
                </div>
                <div class="form-check small mb-2">
                    <input class="form-check-input" type="checkbox" name="include_all_staff" value="1" id="chkIncStaff">
                    <label class="form-check-label" for="chkIncStaff">Include All Staff at Core Desks</label>
                </div>
                <button type="submit" class="btn btn-sm btn-primary w-100 fw-semibold">
                    <i class="bi bi-lightning-charge-fill me-1"></i>Allocate Selected Labs
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- ========================================================================= -->
<!-- SECTION 3: MULTI-LAB OCCUPANCY STRIP + ACTIVE LAB STAT CARDS              -->
<!-- ========================================================================= -->
<?php if (count($labSummaries) > 1): ?>
<div class="row g-2 mb-3">
    <?php foreach ($labSummaries as $ls): ?>
        <div class="col-sm-6 col-xl-4">
            <a href="<?= base_url("laboratories?event_id={$activeEventId}&lab_id={$ls['id']}") ?>"
               class="text-decoration-none d-block p-2 px-3 rounded border <?= $ls['id'] === $activeLabId ? 'border-primary bg-primary-subtle' : 'bg-white' ?>">
                <div class="d-flex justify-content-between align-items-center">
                    <strong class="text-dark small"><?= esc($ls['name']) ?> (<?= esc($ls['room_code']) ?>)</strong>
                    <span class="badge <?= $ls['occupied'] > 0 ? 'bg-primary' : 'bg-secondary' ?>"><?= $ls['occupied'] ?> / <?= $ls['usable'] ?></span>
                </div>
                <div class="text-muted" style="font-size:0.72rem;">
                    Structure: <?= esc($ls['layout_label']) ?><br>
                    Teams: <?= $ls['counts']['team'] ?> &middot; Solo: <?= $ls['counts']['participant'] ?> &middot; Judges: <?= $ls['counts']['judge'] ?> &middot; Core: <?= $ls['counts']['core_committee'] ?>
                </div>
            </a>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-2"><div class="ds-stat-card"><div class="small text-muted fw-semibold">Capacity</div><div class="h4 fw-bold mb-0"><?= $totalSeats ?></div></div></div>
    <div class="col-6 col-md-2"><div class="ds-stat-card"><div class="small text-muted fw-semibold">Team Seats</div><div class="h4 fw-bold mb-0 text-primary"><?= $teamSeatsCount ?></div></div></div>
    <div class="col-6 col-md-2"><div class="ds-stat-card"><div class="small text-muted fw-semibold">Core Staff</div><div class="h4 fw-bold mb-0 text-danger"><?= $coreCount ?></div></div></div>
    <div class="col-6 col-md-2"><div class="ds-stat-card"><div class="small text-muted fw-semibold">Judges</div><div class="h4 fw-bold mb-0 text-purple"><?= $judgeCount ?></div></div></div>
    <div class="col-6 col-md-2"><div class="ds-stat-card"><div class="small text-muted fw-semibold">Available</div><div class="h4 fw-bold mb-0 text-success"><?= $availableCount ?></div></div></div>
    <div class="col-6 col-md-2"><div class="ds-stat-card"><div class="small text-muted fw-semibold">Unavailable</div><div class="h4 fw-bold mb-0 text-secondary"><?= $disabledCount ?></div></div></div>
</div>

<?php if ($isManager): ?>
<!-- ========================================================================= -->
<!-- SECTION 4: AI PHOTO ANALYZER, STRUCTURE TUNER & RESUBMISSION              -->
<!-- ========================================================================= -->
<?php if (($activeLab['ai_status'] ?? 'none') === 'rejected'): ?>
<div class="alert alert-danger border-0 shadow-sm mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
        <i class="bi bi-exclamation-octagon-fill me-2"></i>
        <strong>Lab Image Rejected by AI Visibility Check:</strong> <?= esc($activeLab['ai_feedback'] ?? 'Workstations or layout could not be detected.') ?>
    </div>
    <button type="button" class="btn btn-sm btn-danger" onclick="document.getElementById('labImgInput').focus()">Resubmit Clear Lab Image</button>
</div>
<?php elseif (($activeLab['ai_status'] ?? 'none') === 'verified' && ! empty($activeLab['ai_feedback'])): ?>
<div class="alert alert-success border-0 shadow-sm mb-3 small d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
        <i class="bi bi-cpu-fill me-2"></i>
        <strong>Photo-Extracted Structure:</strong> <?= esc($activeLab['ai_feedback']) ?>
    </div>
    <form action="<?= base_url('laboratories/apply-structure/' . $activeLab['id']) ?>" method="post" class="d-inline">
        <?= csrf_field() ?>
        <input type="hidden" name="event_id" value="<?= $activeEventId ?>">
        <button type="submit" class="btn btn-sm btn-outline-success"><i class="bi bi-arrow-clockwise me-1"></i>Re-Analyze Uploaded Photo</button>
    </form>
</div>
<?php endif; ?>

<div class="ds-card p-3 mb-4 border-primary-subtle">
    <form action="<?= base_url('laboratories/upload-image/' . $activeLab['id']) ?>" method="post" enctype="multipart/form-data" class="row g-2 align-items-center">
        <?= csrf_field() ?>
        <input type="hidden" name="event_id" value="<?= $activeEventId ?>">
        <div class="col-lg-4">
            <div class="fw-bold small"><i class="bi bi-cpu text-primary me-1"></i> <?= ($activeLab['ai_status'] ?? '') === 'rejected' ? 'Resubmit Lab Photo' : 'AI Photo Structure Extractor' ?></div>
            <div class="text-muted" style="font-size:0.73rem;">Generates 3D desks, dividers, screen &amp; chair orientations strictly matching your photo.</div>
        </div>
        <div class="col-md-5 col-lg-4">
            <input type="file" id="labImgInput" name="lab_image" class="form-control form-control-sm" accept="image/*" required>
        </div>
        <div class="col-md-4 col-lg-2">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="auto_generate_on_upload" value="1" id="autoGenChk" checked>
                <label class="form-check-label small fw-semibold" for="autoGenChk">Auto-Allocate</label>
            </div>
        </div>
        <div class="col-md-3 col-lg-2 text-end">
            <button type="submit" class="btn btn-sm btn-primary w-100"><i class="bi bi-stars me-1"></i>Extract &amp; Place</button>
        </div>
    </form>
</div>
<?php endif; ?>

<!-- ========================================================================= -->
<!-- SECTION 5: PHOTOREALISTIC 3D DIGITAL TWIN + MATCHED 2D BLUEPRINT          -->
<!-- ========================================================================= -->
<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <div class="ds-card p-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <div>
                    <h5 class="fw-bold mb-0"><?= esc($activeLab['name']) ?> — <?= esc($layoutLabel) ?></h5>
                    <div class="small text-muted">Drag/Swipe to rotate &middot; Pinch/Scroll to zoom &middot; Tap any PC, chair, or badge</div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <div class="btn-group btn-group-sm" id="camPresetGroup">
                        <button type="button" class="btn btn-outline-secondary cam-btn" data-cam="walk">Photo Angle</button>
                        <button type="button" class="btn btn-outline-secondary cam-btn" data-cam="iso">3D Overview</button>
                        <button type="button" class="btn btn-outline-secondary cam-btn" data-cam="top">Top Plan</button>
                        <button type="button" class="btn btn-outline-secondary cam-btn" data-cam="core">Core &amp; Jury</button>
                    </div>
                    <div class="btn-group btn-group-sm">
                        <button type="button" id="btnView3D" class="btn btn-primary">3D View</button>
                        <button type="button" id="btnView2D" class="btn btn-outline-primary">2D Blueprint</button>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2 small">
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <span><span class="badge" style="background:#10b981;">&nbsp;</span> Available</span>
                    <span><span class="badge" style="background:#2563eb;">&nbsp;</span> Team</span>
                    <span><span class="badge" style="background:#0ea5e9;">&nbsp;</span> Participant</span>
                    <span><span class="badge" style="background:#e11d48;">&nbsp;</span> Core</span>
                    <span><span class="badge" style="background:#7c3aed;">&nbsp;</span> Judge</span>
                    <span><span class="badge" style="background:#64748b;">&nbsp;</span> Disabled</span>
                </div>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <button type="button" id="btnLabelMode" class="btn btn-xs btn-outline-secondary py-0 px-2" style="font-size:0.75rem;">Labels: Occupied</button>
                    <?php if ($labImageUrl !== ''): ?>
                        <button type="button" id="btnToggleFloorTex" class="btn btn-xs btn-outline-secondary py-0 px-2" style="font-size:0.75rem;">Floor Photo: Off</button>
                    <?php endif; ?>
                    <select id="zoneFilterSel" class="form-select form-select-sm w-auto">
                        <option value="all">Show All Zones</option>
                        <option value="team">Teams Only</option>
                        <option value="participant">Participants Only</option>
                        <option value="core_committee">Core Committee Only</option>
                        <option value="judge">Judges Only</option>
                    </select>
                </div>
            </div>

            <!-- 3D Canvas Container -->
            <div id="lab3dContainer" class="rounded-3 border overflow-hidden position-relative w-100" style="height:clamp(360px, 60vh, 540px);background:#e2e8f0;">
                <div id="lab3dOverlay" class="position-absolute top-0 start-0 m-2 badge bg-dark bg-opacity-75 text-white" style="z-index:5;">Initializing 3D Lab Structure...</div>
                <?php if ($labImageUrl !== ''): ?>
                    <div class="position-absolute bottom-0 end-0 m-2 p-1 bg-dark bg-opacity-75 rounded border border-light border-opacity-25 text-center" style="width:116px;z-index:5;">
                        <img src="<?= esc($labImageUrl) ?>" alt="Lab Ref" class="img-fluid rounded" style="max-height:64px;object-fit:cover;">
                        <div class="text-white-50" style="font-size:0.62rem;">Analyzed Photo</div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- 2D Spatial Map Matching Exact Extracted Coordinates -->
            <div id="lab2dContainer" class="d-none pt-2">
                <div id="webglFallbackNotice" class="alert alert-warning small d-none mb-2">
                    3D WebGL is unavailable on this browser; interactive 2D Spatial Map is active.
                </div>
                <?php
                $mapW        = max(12.0, (float) ($layoutConfig['room_width'] ?? 16.5));
                $mapD        = max(12.0, (float) ($layoutConfig['room_depth'] ?? 16.0));
                $facingArrow = ['north' => '↑', 'south' => '↓', 'east' => '→', 'west' => '←'];
                ?>
                <div class="p-3 rounded-3 border overflow-auto position-relative"
                     style="min-height:460px;background: <?= $labImageUrl !== '' ? "linear-gradient(rgba(248,250,252,0.88), rgba(248,250,252,0.93)), url('" . esc($labImageUrl) . "') center/cover no-repeat" : '#f8fafc' ?>;">
                    <?php if (! empty($layoutConfig['has_front_screen'])): ?>
                        <?php $scrX = 50 + (((float) ($layoutConfig['front_screen']['x'] ?? 0)) / $mapW) * 100; ?>
                        <div class="position-absolute top-0 translate-middle-x mt-2 px-3 py-1 rounded text-white fw-bold"
                             style="left:<?= max(15, min(85, $scrX)) ?>%;background:#0f172a;font-size:0.7rem;z-index:2;">
                            PROJECTOR SCREEN / FRONT
                        </div>
                    <?php endif; ?>

                    <?php foreach (($layoutConfig['dividers'] ?? []) as $dv): ?>
                        <?php
                        $dvLeft = 50 + (((float) $dv['x']) / $mapW) * 100;
                        $dvTop  = 50 + (((float) $dv['z'] - ((float) $dv['length'] / 2)) / $mapD) * 100;
                        $dvH    = max(18, (((float) $dv['length']) / $mapD) * 100);
                        ?>
                        <div class="position-absolute rounded"
                             title="Extracted Partition Divider"
                             style="left:<?= max(6, min(94, $dvLeft)) ?>%;top:<?= max(8, min(85, $dvTop)) ?>%;height:<?= min(78, $dvH) ?>%;width:6px;transform:translateX(-50%);background:#0284c7;z-index:2;"></div>
                    <?php endforeach; ?>

                    <?php foreach ($seatData as $sd): ?>
                        <?php
                        $bg = '#10b981';
                        if (! $sd['is_available']) {
                            $bg = '#64748b';
                        } elseif ($sd['occupied'] && $sd['assignee_type'] === 'core_committee') {
                            $bg = '#e11d48';
                        } elseif ($sd['occupied'] && $sd['assignee_type'] === 'judge') {
                            $bg = '#7c3aed';
                        } elseif ($sd['occupied'] && $sd['team_color']) {
                            $bg = $sd['team_color'];
                        } elseif ($sd['occupied']) {
                            $bg = '#0ea5e9';
                        }
                        $px = $sd['pos_x'] !== null ? (float) $sd['pos_x'] : (($sd['col'] - ($activeLab['cols_count'] + 1) / 2) * 2.5);
                        $pz = $sd['pos_z'] !== null ? (float) $sd['pos_z'] : (($sd['row'] - ($activeLab['rows_count'] + 1) / 2) * 2.6);
                        $leftPct = max(8, min(92, 50 + ($px / $mapW) * 90));
                        $topPct  = max(12, min(90, 50 + ($pz / $mapD) * 86));
                        ?>
                        <button type="button"
                                class="btn btn-sm text-white seat-2d-btn text-start shadow-sm position-absolute translate-middle p-1 px-2"
                                style="left:<?= round($leftPct, 2) ?>%;top:<?= round($topPct, 2) ?>%;background:<?= $bg ?>;width:96px;border:2px solid rgba(255,255,255,0.6);z-index:3;"
                                data-seat='<?= esc(json_encode($sd), 'attr') ?>'>
                            <div class="d-flex justify-content-between align-items-center" style="font-size:0.65rem;">
                                <strong><?= esc($sd['label']) ?> <?= $facingArrow[$sd['facing']] ?? '' ?></strong>
                                <span><?= $sd['occupied'] ? esc(substr(strtoupper($sd['assignee_type']), 0, 4)) : 'FREE' ?></span>
                            </div>
                            <div class="text-truncate fw-semibold" style="font-size:0.7rem;">
                                <?= $sd['occupied'] ? esc($sd['assignee_name']) : ($sd['is_available'] ? $sd['system_code'] : 'Disabled') ?>
                            </div>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- SECTION 6: WORKSTATION INSPECTOR & TEAM CLUSTERS                      -->
    <!-- ===================================================================== -->
    <div class="col-lg-4">
        <div class="ds-card p-4 mb-3">
            <h5 class="fw-bold mb-3">Selected Workstation</h5>
            <div id="seatDetailsBox" class="small text-muted">
                Tap or click any desk, PC monitor, seated avatar, or floating badge in the 3D scene (or 2D blueprint) to inspect, assign, free, or change zone types.
            </div>
        </div>

        <div class="ds-card p-4 mb-3">
            <h6 class="fw-bold mb-2">Allocated Teams in This Lab</h6>
            <?php if (empty($teamGroups)): ?>
                <p class="small text-muted mb-0">No team clusters placed in this lab yet. Use <strong>Allocate Selected Labs</strong> above once teams register.</p>
            <?php else: ?>
                <div class="list-group list-group-flush small">
                    <?php foreach ($teamGroups as $tid => $tg): ?>
                        <div class="list-group-item px-0 py-2 d-flex align-items-start gap-2">
                            <span class="rounded-circle flex-shrink-0 mt-1" style="width:12px;height:12px;background:<?= esc($teamColorMap[$tid] ?? '#2563eb') ?>;"></span>
                            <div>
                                <div class="fw-bold"><?= esc($tg['team_name']) ?> <code class="ms-1"><?= esc($tg['team_code']) ?></code></div>
                                <div class="text-muted"><?= esc(implode(', ', $tg['members'])) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($isManager): ?>
        <?php
        $groupedPeople = [];
        foreach (($assignablePeople ?? []) as $ap) {
            $groupedPeople[$ap['group']][] = $ap;
        }
        ?>
        <div class="ds-card p-4 mb-3">
            <h6 class="fw-bold mb-1"><i class="bi bi-person-plus-fill text-primary me-1"></i>Manual Seat Assignment</h6>
            <div class="text-muted mb-3" style="font-size:0.74rem;">Core &amp; Organizing Team can assign or move Participants, Teams, Judges, or Core Staff onto any seat.</div>
            <form action="<?= base_url('laboratories/manual-assign') ?>" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="event_id" value="<?= $activeEventId ?>">
                <input type="hidden" name="laboratory_id" value="<?= $activeLabId ?>">
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Target Workstation</label>
                    <select name="seat_id" class="form-select form-select-sm" required>
                        <?php foreach ($seatData as $sd): ?>
                            <option value="<?= $sd['id'] ?>">
                                <?= esc($sd['label']) ?> (<?= esc($sd['facing']) ?>)
                                <?= $sd['occupied'] ? '— ' . esc($sd['assignee_name']) : ($sd['is_available'] ? '(Free)' : '[Disabled]') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Person (Participant / Team / Judge / Core)</label>
                    <select name="user_id" class="form-select form-select-sm" required>
                        <?php if (empty($groupedPeople)): ?>
                            <option value="">No active users found</option>
                        <?php else: ?>
                            <?php foreach ($groupedPeople as $grpLabel => $grpRows): ?>
                                <optgroup label="<?= esc($grpLabel) ?>">
                                    <?php foreach ($grpRows as $u): ?>
                                        <option value="<?= (int) $u['user_id'] ?>">
                                            <?= esc($u['name']) ?>
                                            <?= ! empty($u['team_name']) ? ' [' . esc($u['team_name']) . ']' : '' ?>
                                            <?= ! empty($u['current_seat']) ? ' — @ ' . esc($u['current_seat']) : ' (Unassigned)' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Assign As Role</label>
                    <select name="assignee_type" class="form-select form-select-sm">
                        <option value="auto">Auto-Detect from Account Role</option>
                        <option value="participant">Solo Participant</option>
                        <option value="team">Team Member</option>
                        <option value="judge">Judge</option>
                        <option value="core_committee">Core Committee / Organizer</option>
                    </select>
                </div>
                <div class="form-check small mb-3">
                    <input class="form-check-input" type="checkbox" name="replace_occupied" value="1" id="chkManualReplace" checked>
                    <label class="form-check-label" for="chkManualReplace">Replace existing occupant if seat is occupied</label>
                </div>
                <button class="btn btn-sm btn-primary w-100 fw-semibold" <?= empty($groupedPeople) ? 'disabled' : '' ?>>Assign / Update Seat</button>
            </form>
        </div>

        <div class="ds-card p-3">
            <details>
                <summary class="small fw-bold" style="cursor:pointer;"><i class="bi bi-plus-square text-primary me-1"></i>Add Missing Workstation to 3D</summary>
                <form action="<?= base_url('laboratories/seat/add/' . $activeLabId) ?>" method="post" class="row g-2 mt-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="event_id" value="<?= $activeEventId ?>">
                    <div class="col-4">
                        <label class="form-label mb-0" style="font-size:0.72rem;">X (-7 to +7)</label>
                        <input type="number" step="0.5" name="pos_x" class="form-control form-control-sm" value="0" required>
                    </div>
                    <div class="col-4">
                        <label class="form-label mb-0" style="font-size:0.72rem;">Z (-6 to +7)</label>
                        <input type="number" step="0.5" name="pos_z" class="form-control form-control-sm" value="0" required>
                    </div>
                    <div class="col-4">
                        <label class="form-label mb-0" style="font-size:0.72rem;">Facing</label>
                        <select name="facing" class="form-select form-select-sm">
                            <option value="north">North ↑</option>
                            <option value="west">West ←</option>
                            <option value="east">East →</option>
                            <option value="south">South ↓</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-xs btn-outline-primary w-100 py-1" style="font-size:0.75rem;">Place Workstation in 3D</button>
                    </div>
                </form>
            </details>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- ========================================================================= -->
<!-- SECTION 7: MULTI-LAB ALLOCATION ROSTER (ALL LABS FOR THIS EVENT)          -->
<!-- ========================================================================= -->
<div class="ds-card p-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-0"><i class="bi bi-table text-primary me-2"></i>Event Multi-Lab Seating Roster</h5>
            <div class="small text-muted">Complete live assignment list across all laboratories for this event.</div>
        </div>
        <input type="text" id="rosterSearchInput" class="form-control form-control-sm" style="max-width:250px;" placeholder="Filter by lab, name, team, seat...">
    </div>
    <div class="table-responsive">
        <table class="table table-ds table-sm align-middle mb-0" id="multiLabRosterTable">
            <thead>
                <tr>
                    <th>Laboratory</th>
                    <th>Seat &amp; Facing</th>
                    <th>PC Code</th>
                    <th>Assigned To</th>
                    <th>Team</th>
                    <th>Zone Type</th>
                    <?php if ($isManager): ?><th class="text-end">Action</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($allEventAllocations)): ?>
                    <tr><td colspan="<?= $isManager ? 7 : 6 ?>" class="text-center text-muted py-4">No seats allocated yet. Use <strong>Allocate Selected Labs</strong> above to assign stations.</td></tr>
                <?php else: ?>
                    <?php foreach ($allEventAllocations as $al): ?>
                        <tr>
                            <td class="small fw-semibold">
                                <a href="<?= base_url("laboratories?event_id={$activeEventId}&lab_id={$al['laboratory_id']}") ?>" class="text-decoration-none">
                                    <?= esc($al['lab_name']) ?> (<?= esc($al['room_code']) ?>)
                                </a>
                            </td>
                            <td class="small"><code><?= esc($al['seat_label']) ?></code> <span class="text-muted">(<?= esc($al['facing'] ?? 'north') ?>)</span></td>
                            <td class="small"><code><?= esc($al['system_code']) ?></code></td>
                            <td class="small fw-semibold"><?= esc($al['assignee_name'] ?? 'Assigned') ?> <span class="text-muted fw-normal">(<?= esc($al['role_display'] ?? '') ?>)</span></td>
                            <td class="small"><?= ! empty($al['team_name']) ? esc($al['team_name']) . ' <code>' . esc($al['team_code']) . '</code>' : '<span class="text-muted">—</span>' ?></td>
                            <td><span class="badge bg-light text-dark border"><?= esc(strtoupper(str_replace('_', ' ', $al['assignee_type']))) ?></span></td>
                            <?php if ($isManager): ?>
                                <td class="text-end">
                                    <form action="<?= base_url('laboratories/seat/unassign/' . (int) $al['seat_id']) ?>" method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="event_id" value="<?= $activeEventId ?>">
                                        <input type="hidden" name="laboratory_id" value="<?= (int) $al['laboratory_id'] ?>">
                                        <button class="btn btn-xs btn-outline-danger py-0 px-2" style="font-size:0.74rem;" data-confirm="Free this workstation?">Free Seat</button>
                                    </form>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php if ($isManager): ?>
<!-- ========================================================================= -->
<!-- SECTION 8: ADD LAB & PHOTO COMPARISON MODALS                              -->
<!-- ========================================================================= -->
<div class="modal fade" id="addLabModal" tabindex="-1">
    <div class="modal-dialog">
        <form action="<?= base_url('laboratories/store') ?>" method="post" enctype="multipart/form-data" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="event_id" value="<?= $activeEventId ?>">
            <div class="modal-header"><h5 class="modal-title fw-bold">Add Computer Laboratory</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-2">
                <div class="col-md-8"><label class="form-label small fw-semibold">Lab Name *</label><input type="text" name="name" class="form-control" placeholder="e.g. Lab 3" required></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Room Code *</label><input type="text" name="room_code" class="form-control" placeholder="LAB-103" required></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Building</label><input type="text" name="building" class="form-control" value="Innovation Block"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Floor</label><input type="text" name="floor" class="form-control" value="2nd Floor"></div>
                <div class="col-6"><label class="form-label small fw-semibold">Fallback Rows</label><input type="number" name="rows_count" class="form-control" value="4" min="2" max="12" required></div>
                <div class="col-6"><label class="form-label small fw-semibold">Fallback Cols</label><input type="number" name="cols_count" class="form-control" value="4" min="2" max="12" required></div>
                <div class="col-12"><label class="form-label small fw-semibold">Upload Lab Photo / Floor Plan (Generates Exact 3D Structure)</label><input type="file" name="lab_image" class="form-control form-control-sm" accept="image/*"></div>
                <div class="col-12 mt-2">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="auto_generate_on_upload" value="1" id="modalAutoGen" checked>
                        <label class="form-check-label small fw-semibold" for="modalAutoGen">Allocate unassigned participants immediately</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-primary">Create Lab &amp; Seats</button></div>
        </form>
    </div>
</div>

<?php if ($labImageUrl !== ''): ?>
<div class="modal fade" id="comparePhotoModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Uploaded Photo vs Detected Lab Structure</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <img src="<?= esc($labImageUrl) ?>" alt="Lab Photo" class="img-fluid rounded border mb-3 w-100" style="max-height:420px;object-fit:contain;background:#0f172a;">
                <div class="p-3 bg-light rounded border small">
                    <strong>Detected Layout:</strong> <?= esc($layoutLabel) ?><br>
                    <strong>Dimensions:</strong> <?= (int) $activeLab['rows_count'] ?> rows &times; <?= (int) $activeLab['cols_count'] ?> columns (<?= $totalSeats ?> stations)<br>
                    <strong>AI Summary:</strong> <?= esc($activeLab['ai_feedback'] ?? 'Verified') ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>

<script>
document.getElementById('btnToggleAllLabs')?.addEventListener('click', () => {
    const chks = [...document.querySelectorAll('.multi-lab-chk')];
    const allChecked = chks.every((c) => c.checked);
    chks.forEach((c) => { c.checked = !allChecked; });
});

document.getElementById('rosterSearchInput')?.addEventListener('input', (e) => {
    const q = e.target.value.toLowerCase().trim();
    document.querySelectorAll('#multiLabRosterTable tbody tr').forEach((tr) => {
        tr.style.display = !q || tr.textContent.toLowerCase().includes(q) ? '' : 'none';
    });
});
</script>

<?php if ($activeLab): ?>
<!-- ========================================================================= -->
<!-- SECTION 9: OPTIMIZED SHARED-MATERIAL THREE.JS ARCHITECTURAL LAB ENGINE    -->
<!-- ========================================================================= -->
<script src="<?= base_url('assets/js/three.min.js') ?>"></script>
<script src="<?= base_url('assets/js/OrbitControls.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const seats = <?= json_encode($seatData) ?>;
    const assignablePeople = <?= json_encode(array_values($assignablePeople ?? [])) ?>;
    const rowsCount = Math.max(1, <?= (int) ($activeLab['rows_count'] ?? 6) ?>);
    const colsCount = Math.max(1, <?= (int) ($activeLab['cols_count'] ?? 4) ?>);
    const layoutCfg = <?= json_encode($layoutConfig) ?>;
    const labImageUrl = <?= json_encode($labImageUrl) ?>;
    const activeEventId = <?= (int) $activeEventId ?>;
    const activeLabId = <?= (int) $activeLabId ?>;
    const isManager = <?= $isManager ? 'true' : 'false' ?>;
    const csrfField = <?= json_encode(csrf_field()) ?>;
    const baseUrl = <?= json_encode(base_url()) ?>;

    const c3d = document.getElementById('lab3dContainer');
    const c2d = document.getElementById('lab2dContainer');
    const btn3D = document.getElementById('btnView3D');
    const btn2D = document.getElementById('btnView2D');
    const detailsBox = document.getElementById('seatDetailsBox');
    const zoneFilterSel = document.getElementById('zoneFilterSel');
    const btnLabelMode = document.getElementById('btnLabelMode');
    const btnToggleFloorTex = document.getElementById('btnToggleFloorTex');
    const overlayBadge = document.getElementById('lab3dOverlay');

    let renderer = null;
    let camera = null;
    let controls = null;
    let highlightRing = null;
    const spriteEntries = [];
    let labelMode = 'occupied'; // 'occupied' | 'all' | 'none'
    let floorPhotoOverlayOn = false;

    const escHtml = (str) => String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');

    const showDetails = (sd) => {
        if (highlightRing) {
            const sx = sd.pos_x !== null ? Number(sd.pos_x) : 0;
            const sz = sd.pos_z !== null ? Number(sd.pos_z) : 0;
            highlightRing.position.set(sx, 0.045, sz);
            highlightRing.visible = true;
        }

        const badge = !sd.is_available
            ? '<span class="badge bg-secondary">Unavailable</span>'
            : (sd.occupied ? `<span class="badge bg-primary">${escHtml(sd.assignee_type.replace('_', ' ').toUpperCase())}</span>` : '<span class="badge bg-success">Available</span>');
        let html = `<div class="mb-2 d-flex justify-content-between align-items-center"><strong class="fs-6">${escHtml(sd.label)}</strong>${badge}</div>`;
        html += `<div class="mb-1"><strong>System ID:</strong> <code>${escHtml(sd.system_code)}</code></div>`;
        html += `<div class="mb-2"><strong>Zone:</strong> ${escHtml(sd.seat_type.replace('_', ' '))} &middot; <strong>Facing:</strong> ${escHtml(sd.facing)} &middot; R${sd.row}-C${sd.col}</div>`;
        if (sd.occupied) {
            html += `<div class="p-2 rounded bg-light border mb-2">
                <strong>Assigned To:</strong> ${escHtml(sd.assignee_name || 'Assigned')}<br>
                ${sd.role_display ? '<span class="text-muted">Role: ' + escHtml(sd.role_display) + '</span><br>' : ''}
                ${sd.team_name ? '<strong>Team Cluster:</strong> ' + escHtml(sd.team_name) + ' (<code>' + escHtml(sd.team_code) + '</code>)' : ''}
            </div>`;
        }
        if (isManager) {
            if (sd.occupied) {
                const moveOpts = seats.filter((s) => s.id !== sd.id && s.is_available).map((s) =>
                    `<option value="${s.id}">${escHtml(s.label)} ${s.occupied ? '⇄ Swap w/ ' + escHtml(s.assignee_name) : '→ Free'}</option>`
                ).join('');
                if (moveOpts) {
                    html += `<form action="${baseUrl}laboratories/seat/move" method="post" class="d-flex gap-1 mb-2">
                        ${csrfField}
                        <input type="hidden" name="event_id" value="${activeEventId}">
                        <input type="hidden" name="laboratory_id" value="${activeLabId}">
                        <input type="hidden" name="source_seat_id" value="${sd.id}">
                        <select name="target_seat_id" class="form-select form-select-sm">${moveOpts}</select>
                        <button class="btn btn-sm btn-outline-primary flex-shrink-0">Move/Swap</button>
                    </form>`;
                }
                html += `<form action="${baseUrl}laboratories/seat/unassign/${sd.id}" method="post" class="mb-2">
                    ${csrfField}
                    <input type="hidden" name="event_id" value="${activeEventId}">
                    <input type="hidden" name="laboratory_id" value="${activeLabId}">
                    <button class="btn btn-sm btn-outline-danger w-100"><i class="bi bi-person-dash me-1"></i>Unassign / Free This Workstation</button>
                </form>`;
            }

            if (assignablePeople.length > 0) {
                const pOpts = assignablePeople.map((u) =>
                    `<option value="${u.user_id}">${escHtml(u.name)} (${escHtml(u.role_label)})${u.current_seat ? ' @ ' + escHtml(u.current_seat) : ''}</option>`
                ).join('');
                html += `<form action="${baseUrl}laboratories/manual-assign" method="post" class="border rounded p-2 bg-light mb-2">
                    ${csrfField}
                    <input type="hidden" name="event_id" value="${activeEventId}">
                    <input type="hidden" name="laboratory_id" value="${activeLabId}">
                    <input type="hidden" name="seat_id" value="${sd.id}">
                    <input type="hidden" name="replace_occupied" value="1">
                    <div class="small fw-semibold mb-1">${sd.occupied ? 'Reassign Seat To:' : 'Assign Person To This Seat:'}</div>
                    <div class="d-flex gap-1 mb-1">
                        <select name="user_id" class="form-select form-select-sm">${pOpts}</select>
                    </div>
                    <div class="d-flex gap-1">
                        <select name="assignee_type" class="form-select form-select-sm">
                            <option value="auto">Auto Role</option>
                            <option value="participant">Participant</option>
                            <option value="team">Team Member</option>
                            <option value="judge">Judge</option>
                            <option value="core_committee">Core Member</option>
                        </select>
                        <button class="btn btn-sm btn-primary flex-shrink-0">${sd.occupied ? 'Replace' : 'Place'}</button>
                    </div>
                </form>`;
            }

            html += `<div class="d-flex gap-2 mt-2 align-items-center">
                <form action="${baseUrl}laboratories/seat/type/${sd.id}" method="post" class="d-flex gap-1 flex-grow-1">
                    ${csrfField}
                    <select name="seat_type" class="form-select form-select-sm">
                        <option value="participant" ${sd.seat_type === 'participant' ? 'selected' : ''}>Participant Zone</option>
                        <option value="core_committee" ${sd.seat_type === 'core_committee' ? 'selected' : ''}>Core Committee Desk</option>
                        <option value="judge" ${sd.seat_type === 'judge' ? 'selected' : ''}>Judge Station</option>
                        <option value="disabled" ${sd.seat_type === 'disabled' ? 'selected' : ''}>Disabled / No PC</option>
                    </select>
                    <button class="btn btn-sm btn-outline-secondary">Set</button>
                </form>
                <form action="${baseUrl}laboratories/seat/rotate/${sd.id}" method="post">
                    ${csrfField}
                    <button class="btn btn-sm btn-outline-dark" title="Rotate PC & Chair 90 degrees"><i class="bi bi-arrow-clockwise"></i></button>
                </form>
            </div>`;
        }
        detailsBox.innerHTML = html;
    };

    document.querySelectorAll('.seat-2d-btn').forEach((b) => {
        b.addEventListener('click', () => showDetails(JSON.parse(b.dataset.seat)));
    });

    const resizeRenderer = () => {
        if (!renderer || !camera || c3d.classList.contains('d-none')) return;
        const w = c3d.clientWidth || c3d.parentElement?.clientWidth || 320;
        const h = c3d.clientHeight || 400;
        camera.aspect = w / h;
        camera.updateProjectionMatrix();
        renderer.setSize(w, h);
    };

    const switch2D = (isFallback = false) => {
        c3d.classList.add('d-none');
        c2d.classList.remove('d-none');
        btn2D.classList.replace('btn-outline-primary', 'btn-primary');
        btn3D.classList.replace('btn-primary', 'btn-outline-primary');
        if (isFallback) {
            document.getElementById('webglFallbackNotice')?.classList.remove('d-none');
        }
    };
    const switch3D = () => {
        c2d.classList.add('d-none');
        c3d.classList.remove('d-none');
        btn3D.classList.replace('btn-outline-primary', 'btn-primary');
        btn2D.classList.replace('btn-primary', 'btn-outline-primary');
        requestAnimationFrame(resizeRenderer);
    };
    btn2D?.addEventListener('click', () => switch2D(false));
    btn3D?.addEventListener('click', switch3D);

    const pathRoundedRect = (ctx, x, y, w, h, r) => {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.lineTo(x + w - r, y);
        ctx.quadraticCurveTo(x + w, y, x + w, y + r);
        ctx.lineTo(x + w, y + h - r);
        ctx.quadraticCurveTo(x + w, y + h, x + w - r, y + h);
        ctx.lineTo(x + r, y + h);
        ctx.quadraticCurveTo(x, y + h, x, y + h - r);
        ctx.lineTo(x, y + r);
        ctx.quadraticCurveTo(x, y, x + r, y);
        ctx.closePath();
    };

    const makeLabelSprite = (title, subtitle, bgColor, scaleW = 1.65, scaleH = 0.44) => {
        const canvas = document.createElement('canvas');
        canvas.width = 360;
        canvas.height = 96;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = bgColor;
        pathRoundedRect(ctx, 4, 4, 352, 88, 16);
        ctx.fill();
        ctx.strokeStyle = 'rgba(255,255,255,0.92)';
        ctx.lineWidth = 4;
        ctx.stroke();

        ctx.fillStyle = '#ffffff';
        ctx.font = 'bold 24px system-ui, -apple-system, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText(String(title).slice(0, 22), 180, 40);

        ctx.fillStyle = 'rgba(255,255,255,0.95)';
        ctx.font = '18px system-ui, -apple-system, sans-serif';
        ctx.fillText(String(subtitle).slice(0, 26), 180, 72);

        const tex = new THREE.CanvasTexture(canvas);
        const mat = new THREE.SpriteMaterial({ map: tex, transparent: true, depthTest: false });
        const sprite = new THREE.Sprite(mat);
        sprite.scale.set(scaleW, scaleH, 1);
        sprite.renderOrder = 10;
        return sprite;
    };

    try {
        if (typeof THREE === 'undefined' || typeof THREE.OrbitControls === 'undefined') {
            throw new Error('Three.js engine unavailable');
        }

        const scene = new THREE.Scene();
        scene.background = new THREE.Color(0xdbe4f0);

        const initW = c3d.clientWidth || 720;
        const initH = c3d.clientHeight || 460;
        camera = new THREE.PerspectiveCamera(44, initW / initH, 0.1, 200);

        const floorW = Number(layoutCfg.room_width) || (colsCount * 2.8 + 5.0);
        const floorD = Number(layoutCfg.room_depth) || (rowsCount * 2.8 + 6.0);

        const walkCamPos = [0, 6.8, floorD / 2 + 2.8];
        const isoCamPos = [floorW * 0.42, Math.max(9.5, floorD * 0.62), Math.max(12.5, floorD * 0.68)];
        camera.position.set(walkCamPos[0], walkCamPos[1], walkCamPos[2]);

        renderer = new THREE.WebGLRenderer({ antialias: true, powerPreference: 'high-performance' });
        renderer.setSize(initW, initH);
        renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 1.5));
        renderer.domElement.style.display = 'block';
        renderer.domElement.style.touchAction = 'none';
        c3d.appendChild(renderer.domElement);

        controls = new THREE.OrbitControls(camera, renderer.domElement);
        controls.enableDamping = true;
        controls.dampingFactor = 0.08;
        controls.minDistance = 4;
        controls.maxDistance = 55;
        controls.maxPolarAngle = Math.PI / 2.04;
        controls.target.set(0, 1.0, -1.0);
        controls.update();

        // Bright Natural Daylight + Classroom Ceiling LED Illumination
        scene.add(new THREE.HemisphereLight(0xffffff, 0x94a3b8, 0.92));
        const sunLight = new THREE.DirectionalLight(0xffffff, 0.72);
        sunLight.position.set(10, 18, 12);
        scene.add(sunLight);

        // Warm Clean Tiled Lab Floor matching natural computer lab photography
        const defaultFloorColor = 0xe8dfd1;
        const floorMat = new THREE.MeshStandardMaterial({ color: defaultFloorColor, roughness: 0.78 });
        let loadedLabTex = null;
        const fsCfg = layoutCfg.front_screen || { enabled: layoutCfg.has_front_screen !== false, x: 0, has_podium: false };
        const screenX = Number(fsCfg.x) || 0;
        if (labImageUrl) {
            new THREE.TextureLoader().load(labImageUrl, (tex) => {
                loadedLabTex = tex;
                if (fsCfg.enabled) {
                    const board = new THREE.Mesh(
                        new THREE.PlaneGeometry(Math.min(floorW * 0.28, 4.4), 1.8),
                        new THREE.MeshBasicMaterial({ map: tex })
                    );
                    board.position.set(screenX, 2.35, -floorD / 2 + 0.16);
                    scene.add(board);
                }
            });
        }
        const floor = new THREE.Mesh(new THREE.BoxGeometry(floorW, 0.24, floorD), floorMat);
        floor.position.y = -0.12;
        scene.add(floor);
        scene.add(new THREE.GridHelper(Math.max(floorW, floorD), 22, 0xd6cab8, 0xd6cab8));

        const aisleMat = new THREE.MeshBasicMaterial({ color: 0xcbd5e1, transparent: true, opacity: 0.65 });
        (layoutCfg.aisles || []).forEach((aisle) => {
            const runner = new THREE.Mesh(
                new THREE.PlaneGeometry(Number(aisle.width) || 1.6, Number(aisle.length) || (floorD - 4)),
                aisleMat
            );
            runner.rotation.x = -Math.PI / 2;
            runner.position.set(Number(aisle.x) || 0, 0.012, Number(aisle.z) || 0.8);
            scene.add(runner);
        });

        // Continuous Blue Center Divider Partitions (matching real lab photo)
        const dividerMat = new THREE.MeshStandardMaterial({ color: 0x0284c7, roughness: 0.48 });
        const trimMat = new THREE.MeshStandardMaterial({ color: 0xf8fafc, metalness: 0.2, roughness: 0.3 });
        (layoutCfg.dividers || []).forEach((div) => {
            const h = Number(div.height) || 1.24;
            const len = Number(div.length) || (floorD - 5);
            const wall = new THREE.Mesh(new THREE.BoxGeometry(0.14, h, len), dividerMat);
            wall.position.set(Number(div.x) || 0, h / 2, Number(div.z) || 1.0);
            scene.add(wall);

            const cap = new THREE.Mesh(new THREE.BoxGeometry(0.20, 0.05, len + 0.04), trimMat);
            cap.position.set(Number(div.x) || 0, h + 0.025, Number(div.z) || 1.0);
            scene.add(cap);
        });

        btnToggleFloorTex?.addEventListener('click', () => {
            if (!loadedLabTex) return;
            floorPhotoOverlayOn = !floorPhotoOverlayOn;
            floorMat.map = floorPhotoOverlayOn ? loadedLabTex : null;
            floorMat.color = new THREE.Color(floorPhotoOverlayOn ? 0xffffff : defaultFloorColor);
            floorMat.needsUpdate = true;
            btnToggleFloorTex.textContent = floorPhotoOverlayOn ? 'Floor Photo: On' : 'Floor Photo: Off';
        });

        // Back Wall + Optional Wall-Mounted Screen/Projector (placed strictly where detected in photo)
        const backWallMat = new THREE.MeshStandardMaterial({ color: 0xf8fafc, roughness: 0.85 });
        const backWall = new THREE.Mesh(new THREE.BoxGeometry(floorW, 3.8, 0.22), backWallMat);
        backWall.position.set(0, 1.9, -floorD / 2);
        scene.add(backWall);

        if (fsCfg.enabled) {
            const boardFrame = new THREE.Mesh(
                new THREE.BoxGeometry(Math.min(floorW * 0.31, 4.7), 2.0, 0.08),
                new THREE.MeshStandardMaterial({ color: 0x1e293b, roughness: 0.4 })
            );
            boardFrame.position.set(screenX, 2.35, -floorD / 2 + 0.11);
            scene.add(boardFrame);
        }

        // Clean Architectural Side Walls (wood laminate wainscot only if interior dividers present, else clean light wall)
        const hasDividers = (layoutCfg.dividers || []).length > 0;
        const sideWallMat = new THREE.MeshStandardMaterial({ color: 0xf1f5f9, roughness: 0.85 });
        const dadoMat = new THREE.MeshStandardMaterial({ color: 0x0284c7, roughness: 0.6 });
        [-floorW / 2, floorW / 2].forEach((wx) => {
            const wUpper = new THREE.Mesh(new THREE.BoxGeometry(0.16, 2.6, floorD), sideWallMat);
            wUpper.position.set(wx, 1.3, 0);
            scene.add(wUpper);

            if (hasDividers) {
                const wDado = new THREE.Mesh(new THREE.BoxGeometry(0.18, 0.95, floorD - 1.5), dadoMat);
                wDado.position.set(wx, 0.475, 0.3);
                scene.add(wDado);
            }
        });

        // Front Coordinator Podium ONLY when back wall isn't lined with perimeter PCs
        if (fsCfg.has_podium) {
            const podium = new THREE.Mesh(
                new THREE.BoxGeometry(Math.min(floorW * 0.28, 3.8), 0.78, 0.9),
                new THREE.MeshStandardMaterial({ color: 0x9f1239, roughness: 0.5 })
            );
            podium.position.set(0, 0.39, -floorD / 2 + 1.35);
            scene.add(podium);
            const podiumSprite = makeLabelSprite('FRONT PODIUM', 'Coordinators & Check-In', '#be123c', 1.75, 0.44);
            podiumSprite.position.set(0, 1.45, -floorD / 2 + 1.35);
            scene.add(podiumSprite);
            spriteEntries.push({ sprite: podiumSprite, occupied: true });
        }

        // Highlight selection ring on floor
        highlightRing = new THREE.Mesh(
            new THREE.RingGeometry(0.95, 1.14, 28),
            new THREE.MeshBasicMaterial({ color: 0xf59e0b, side: THREE.DoubleSide })
        );
        highlightRing.rotation.x = -Math.PI / 2;
        highlightRing.visible = false;
        scene.add(highlightRing);

        // Shared geometries & cached materials (prevents mobile/browser lag)
        const geoPad = new THREE.BoxGeometry(1.72, 0.04, 1.88);
        const geoDesk = new THREE.BoxGeometry(1.58, 0.07, 0.88);
        const geoLeg = new THREE.BoxGeometry(0.055, 0.74, 0.055);
        const geoCpu = new THREE.BoxGeometry(0.19, 0.42, 0.40);
        const geoStand = new THREE.BoxGeometry(0.11, 0.20, 0.08);
        const geoMonFrame = new THREE.BoxGeometry(0.96, 0.56, 0.05);
        const geoMonScreen = new THREE.PlaneGeometry(0.88, 0.48);
        const geoKb = new THREE.BoxGeometry(0.54, 0.025, 0.18);
        const geoSeat = new THREE.BoxGeometry(0.54, 0.08, 0.50);
        const geoBack = new THREE.BoxGeometry(0.52, 0.58, 0.08);
        const geoTorso = new THREE.CylinderGeometry(0.15, 0.20, 0.46, 10);
        const geoHead = new THREE.SphereGeometry(0.145, 12, 12);

        const deskTopMat = new THREE.MeshStandardMaterial({ color: 0xf8fafc, roughness: 0.45 });
        const metalMat = new THREE.MeshStandardMaterial({ color: 0x64748b, metalness: 0.4, roughness: 0.4 });
        const darkMat = new THREE.MeshStandardMaterial({ color: 0x0f172a, roughness: 0.45 });
        const skinMat = new THREE.MeshStandardMaterial({ color: 0xfcd39d, roughness: 0.55 });
        const matCache = {};
        const getColorMat = (hex, kind = 'std') => {
            const key = `${hex}_${kind}`;
            if (matCache[key]) return matCache[key];
            const c = new THREE.Color(hex);
            if (kind === 'pad') {
                matCache[key] = new THREE.MeshStandardMaterial({ color: c, transparent: true, opacity: 0.34 });
            } else if (kind === 'pad_free') {
                matCache[key] = new THREE.MeshStandardMaterial({ color: c, transparent: true, opacity: 0.14 });
            } else if (kind === 'screen') {
                matCache[key] = new THREE.MeshBasicMaterial({ color: c });
            } else {
                matCache[key] = new THREE.MeshStandardMaterial({ color: c, roughness: 0.55 });
            }
            return matCache[key];
        };

        const interactiveMeshes = [];
        const stationGroups = [];
        const fallbackSpacingX = 2.65;
        const fallbackSpacingZ = 3.05;
        const fallbackStartX = -((colsCount - 1) * fallbackSpacingX) / 2;
        const fallbackStartZ = -((rowsCount - 1) * fallbackSpacingZ) / 2 + 1.2;

        const facingRotation = { north: 0, south: Math.PI, west: Math.PI / 2, east: -Math.PI / 2 };

        seats.forEach((sd, idx) => {
            const x = sd.pos_x !== null ? Number(sd.pos_x) : (fallbackStartX + (sd.col - 1) * fallbackSpacingX);
            const z = sd.pos_z !== null ? Number(sd.pos_z) : (fallbackStartZ + (sd.row - 1) * fallbackSpacingZ);

            const outerGrp = new THREE.Group();
            outerGrp.position.set(x, 0, z);
            outerGrp.userData = sd;

            const station = new THREE.Group();
            station.rotation.y = facingRotation[sd.facing] ?? 0;

            let colorHex = '#10b981';
            if (!sd.is_available) colorHex = '#64748b';
            else if (sd.occupied && sd.assignee_type === 'core_committee') colorHex = '#e11d48';
            else if (sd.occupied && sd.assignee_type === 'judge') colorHex = '#7c3aed';
            else if (sd.occupied && sd.team_color) colorHex = sd.team_color;
            else if (sd.occupied) colorHex = '#0ea5e9';
            else if (sd.seat_type === 'core_committee') colorHex = '#fb7185';
            else if (sd.seat_type === 'judge') colorHex = '#a78bfa';

            const pad = new THREE.Mesh(geoPad, getColorMat(colorHex, sd.occupied ? 'pad' : 'pad_free'));
            pad.position.set(0, 0.02, 0.24);
            pad.userData = sd;
            station.add(pad);
            interactiveMeshes.push(pad);

            const deskTop = new THREE.Mesh(geoDesk, deskTopMat);
            deskTop.position.set(0, 0.76, 0);
            deskTop.userData = sd;
            station.add(deskTop);
            interactiveMeshes.push(deskTop);

            [-0.70, 0.70].forEach((lx) => {
                [-0.36, 0.36].forEach((lz) => {
                    const leg = new THREE.Mesh(geoLeg, metalMat);
                    leg.position.set(lx, 0.37, lz);
                    station.add(leg);
                });
            });

            const cpu = new THREE.Mesh(geoCpu, darkMat);
            cpu.position.set(0.55, 0.23, -0.04);
            station.add(cpu);

            const stand = new THREE.Mesh(geoStand, metalMat);
            stand.position.set(0, 0.89, -0.24);
            station.add(stand);

            const monFrame = new THREE.Mesh(geoMonFrame, darkMat);
            monFrame.position.set(0, 1.16, -0.22);
            monFrame.userData = sd;
            station.add(monFrame);
            interactiveMeshes.push(monFrame);

            const monScreen = new THREE.Mesh(geoMonScreen, getColorMat(colorHex, 'screen'));
            monScreen.position.set(0, 1.16, -0.192);
            monScreen.userData = sd;
            station.add(monScreen);
            interactiveMeshes.push(monScreen);

            const kb = new THREE.Mesh(geoKb, darkMat);
            kb.position.set(-0.06, 0.805, 0.14);
            station.add(kb);

            const chairMat = getColorMat(colorHex, 'std');
            const chairSeat = new THREE.Mesh(geoSeat, chairMat);
            chairSeat.position.set(0, 0.45, 0.66);
            chairSeat.userData = sd;
            station.add(chairSeat);
            interactiveMeshes.push(chairSeat);

            const chairBack = new THREE.Mesh(geoBack, chairMat);
            chairBack.position.set(0, 0.76, 0.90);
            chairBack.userData = sd;
            station.add(chairBack);
            interactiveMeshes.push(chairBack);

            if (sd.occupied) {
                const torso = new THREE.Mesh(geoTorso, chairMat);
                torso.position.set(0, 0.73, 0.64);
                torso.userData = sd;
                station.add(torso);
                interactiveMeshes.push(torso);

                const head = new THREE.Mesh(geoHead, skinMat);
                head.position.set(0, 1.11, 0.62);
                head.userData = sd;
                station.add(head);
                interactiveMeshes.push(head);
            }

            outerGrp.add(station);

            // Stagger label height slightly by row/col so adjacent badges don't collide
            const topTxt = sd.occupied
                ? (sd.team_name ? `TEAM: ${sd.team_name}` : sd.assignee_type.replace('_', ' ').toUpperCase())
                : `${sd.label} (${sd.seat_type.replace('_', ' ')})`;
            const subTxt = sd.occupied
                ? `${sd.assignee_name} • ${sd.label}`
                : (sd.is_available ? sd.system_code : 'DISABLED');
            const sprite = makeLabelSprite(topTxt, subTxt, colorHex, sd.occupied ? 1.72 : 1.35, sd.occupied ? 0.45 : 0.36);
            sprite.position.set(0, (sd.occupied ? 1.92 : 1.66) + ((idx % 2) * 0.18), 0);
            sprite.userData = sd;
            sprite.visible = Boolean(sd.occupied); // Occupied Only by default -> crisp uncluttered lab!
            outerGrp.add(sprite);
            interactiveMeshes.push(sprite);
            spriteEntries.push({ sprite, occupied: Boolean(sd.occupied) });

            scene.add(outerGrp);
            stationGroups.push(outerGrp);
        });

        const applyLabelMode = () => {
            spriteEntries.forEach((entry) => {
                if (labelMode === 'all') entry.sprite.visible = true;
                else if (labelMode === 'occupied') entry.sprite.visible = entry.occupied;
                else entry.sprite.visible = false;
            });
            btnLabelMode.textContent = labelMode === 'occupied' ? 'Labels: Occupied' : (labelMode === 'all' ? 'Labels: All' : 'Labels: Off');
        };
        btnLabelMode?.addEventListener('click', () => {
            labelMode = labelMode === 'occupied' ? 'all' : (labelMode === 'all' ? 'none' : 'occupied');
            applyLabelMode();
        });

        zoneFilterSel?.addEventListener('change', () => {
            const val = zoneFilterSel.value;
            stationGroups.forEach((g) => {
                const sd = g.userData;
                if (val === 'all') g.visible = true;
                else if (val === 'team') g.visible = sd.occupied && sd.assignee_type === 'team';
                else if (val === 'participant') g.visible = sd.occupied && (sd.assignee_type === 'participant' || sd.assignee_type === 'team');
                else if (val === 'core_committee') g.visible = (sd.occupied && sd.assignee_type === 'core_committee') || sd.seat_type === 'core_committee';
                else if (val === 'judge') g.visible = (sd.occupied && sd.assignee_type === 'judge') || sd.seat_type === 'judge';
            });
        });

        document.querySelectorAll('.cam-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                switch3D();
                const mode = btn.dataset.cam;
                if (mode === 'top') {
                    camera.position.set(0, Math.max(floorW, floorD) * 0.96, 0.25);
                    controls.target.set(0, 0.3, 0.3);
                } else if (mode === 'core') {
                    camera.position.set(0, 4.4, -floorD / 2 + 7.2);
                    controls.target.set(0, 1.0, -floorD / 2 + 1.5);
                } else if (mode === 'walk') {
                    camera.position.set(walkCamPos[0], walkCamPos[1], walkCamPos[2]);
                    controls.target.set(0, 1.0, -1.0);
                } else {
                    camera.position.set(isoCamPos[0], isoCamPos[1], isoCamPos[2]);
                    controls.target.set(0, 0.6, 0.4);
                }
                controls.update();
            });
        });

        const raycaster = new THREE.Raycaster();
        const pointerPos = new THREE.Vector2();
        let downX = 0;
        let downY = 0;

        renderer.domElement.addEventListener('pointerdown', (ev) => {
            downX = ev.clientX;
            downY = ev.clientY;
        });
        renderer.domElement.addEventListener('pointerup', (ev) => {
            if (Math.hypot(ev.clientX - downX, ev.clientY - downY) > 8) return;
            const rect = renderer.domElement.getBoundingClientRect();
            pointerPos.x = ((ev.clientX - rect.left) / rect.width) * 2 - 1;
            pointerPos.y = -((ev.clientY - rect.top) / rect.height) * 2 + 1;
            raycaster.setFromCamera(pointerPos, camera);
            const hits = raycaster.intersectObjects(interactiveMeshes, false);
            if (hits.length > 0 && hits[0].object.userData?.id) {
                showDetails(hits[0].object.userData);
            }
        });

        if (typeof ResizeObserver !== 'undefined') {
            new ResizeObserver(resizeRenderer).observe(c3d);
        }
        window.addEventListener('resize', resizeRenderer);

        overlayBadge.textContent = `3D Twin Ready (${seats.length} PCs) — <?= esc($layoutLabel) ?>`;
        const animate = () => {
            requestAnimationFrame(animate);
            controls.update();
            renderer.render(scene, camera);
        };
        animate();
    } catch (e) {
        switch2D(true);
    }
});
</script>
<?php endif; ?>
