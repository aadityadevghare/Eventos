<?php
$activeTab = (string) (service('request')->getGet('tab') ?: 'design');
if (! in_array($activeTab, ['design', 'roster', 'mail', 'dispatch'], true)) {
    $activeTab = 'design';
}
$activeTemplate = $activeTemplate ?? ($templates[0] ?? null);
$schemaFields   = $schemaFields ?? [];
$rosterColumns  = $rosterColumns ?? [];

$layoutConfig   = $layoutConfig ?? \App\Models\CertificateModel::resolveLayoutConfig($activeTemplate);
$samplePerson   = $roster[0] ?? [
    'full_name'         => 'Aarav Sharma',
    'email'             => 'aarav@example.com',
    'college_name'      => 'OUTPLAY Institute of Technology',
    'team_name'         => 'Team QuantumX',
    'category'          => 'first_place',
    'achievement_title' => 'First Place Winner (1st Rank)',
    'custom_fields_json'=> '{}',
];
$sampleCustom = ! empty($samplePerson['custom_fields_json'])
    ? (json_decode((string) $samplePerson['custom_fields_json'], true) ?: [])
    : [];

$getRosterCellVal = static function (array $row, string $key): string {
    $cf = ! empty($row['custom_fields_json']) ? (json_decode((string) $row['custom_fields_json'], true) ?: []) : [];
    if (isset($cf[$key]) && trim((string) $cf[$key]) !== '') {
        return (string) $cf[$key];
    }
    return match ($key) {
        'holder_name', 'full_name' => (string) ($row['full_name'] ?? ''),
        'email'                    => (string) ($row['email'] ?? ''),
        'college_name'             => (string) ($row['college_name'] ?? ''),
        'team_name'                => (string) ($row['team_name'] ?? ''),
        'category'                 => ucwords(str_replace('_', ' ', (string) ($row['category'] ?? 'participation'))),
        'achievement_title'        => (string) ($row['achievement_title'] ?? ''),
        default                    => '',
    };
};

$headingLabelsCsv = implode(', ', array_map(static fn ($f) => $f['label'], $schemaFields));
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form method="get" class="d-flex flex-wrap gap-2 align-items-center">
        <input type="hidden" name="tab" value="<?= esc($activeTab) ?>">
        <select name="event_id" class="form-select form-select-sm w-auto fw-semibold" onchange="this.form.submit()">
            <?php foreach ($events as $ev): ?>
                <option value="<?= (int) $ev['id'] ?>" <?= $activeEventId == $ev['id'] ? 'selected' : '' ?>><?= esc($ev['title']) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if (! empty($emailStatus['configured'])): ?>
            <span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-envelope-check me-1"></i>SMTP Mail Ready</span>
        <?php else: ?>
            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" title="<?= esc($emailStatus['reason'] ?? '') ?>"><i class="bi bi-envelope-exclamation me-1"></i>SMTP Off (<?= esc($emailStatus['reason'] ?? 'Not configured') ?>)</span>
        <?php endif; ?>
    </form>

    <div class="d-flex flex-wrap gap-2">
        <?php if ($activeEventId > 0): ?>
            <a href="<?= base_url('teacher/workflow?event_id=' . (int) $activeEventId) ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-diagram-3 me-1"></i>Workflow Pipeline</a>
        <?php endif; ?>
        <?php if (has_permission('certificates.design')): ?>
            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addTplModal"><i class="bi bi-plus-circle me-1"></i>New Design</button>
        <?php endif; ?>
    </div>
</div>

<!-- PIPELINE KPI SUMMARY -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-2">
        <div class="ds-card p-3 h-100">
            <div class="text-muted small">Roster Data</div>
            <div class="h4 fw-bold mb-0"><?= (int) ($summary['roster'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-2">
        <div class="ds-card p-3 h-100">
            <div class="text-muted small">Generated</div>
            <div class="h4 fw-bold mb-0"><?= (int) ($summary['generated'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-2">
        <div class="ds-card p-3 h-100 border-warning">
            <div class="text-muted small">Pending Approval</div>
            <div class="h4 fw-bold text-warning mb-0"><?= (int) ($summary['pending_approval'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-2">
        <div class="ds-card p-3 h-100">
            <div class="text-muted small">Approved</div>
            <div class="h4 fw-bold text-success mb-0"><?= (int) ($summary['approved'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-2">
        <div class="ds-card p-3 h-100">
            <div class="text-muted small">In Web Logins</div>
            <div class="h4 fw-bold text-info mb-0"><?= (int) ($summary['portal_sent'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-2">
        <div class="ds-card p-3 h-100">
            <div class="text-muted small">Personal Mails Sent</div>
            <div class="h4 fw-bold text-primary mb-0"><?= (int) ($summary['email_sent'] ?? 0) ?></div>
        </div>
    </div>
</div>

<!-- 4-STEP STUDIO NAVIGATION TABS (DESIGN FIRST -> DYNAMIC DATA/CSV -> MAIL DRAFT -> GENERATE & SEND) -->
<ul class="nav nav-pills gap-2 mb-4" id="certStudioTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link <?= $activeTab === 'design' ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#pane-design" type="button" role="tab">
            <span class="badge bg-dark me-1">1</span>Final Certificate Design
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link <?= $activeTab === 'roster' ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#pane-roster" type="button" role="tab">
            <span class="badge bg-dark me-1">2</span>Participant Data &amp; CSV
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link <?= $activeTab === 'mail' ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#pane-mail" type="button" role="tab">
            <span class="badge bg-dark me-1">3</span>Mail Info Draft (.txt)
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link <?= $activeTab === 'dispatch' ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#pane-dispatch" type="button" role="tab">
            <span class="badge bg-dark me-1">4</span>Generate, Approve &amp; Send
        </button>
    </li>
</ul>

<div class="tab-content">
    <!-- ===================================================================== -->
    <!-- STEP 1: FINAL CERTIFICATE DESIGN (UPLOAD BG ONLY + DRAG TEXT CANVAS)  -->
    <!-- ===================================================================== -->
    <div class="tab-pane fade <?= $activeTab === 'design' ? 'show active' : '' ?>" id="pane-design" role="tabpanel">
        <div class="row g-4">
            <div class="col-lg-5">
                <?php if ($activeTemplate && has_permission('certificates.design')): ?>
                    <div class="ds-card p-4 mb-3">
                        <h5 class="fw-bold mb-1"><i class="bi bi-palette-fill me-2 text-primary"></i>Final Certificate Design &amp; Text</h5>
                        <div class="small text-muted mb-3">Upload your background image and body text (or `.txt`), then <strong>drag the text &amp; QR boxes directly on the preview</strong> to match your artwork.</div>

                        <form action="<?= base_url('certificates/template/update/' . (int) $activeTemplate['id']) ?>" method="post" enctype="multipart/form-data" class="row g-2" id="activeDesignForm">
                            <?= csrf_field() ?>
                            <input type="hidden" name="event_id" value="<?= $activeEventId ?>">
                            <input type="hidden" name="set_default" value="1">
                            <input type="hidden" id="layoutConfigJsonInput" name="layout_config_json" value="<?= esc(json_encode($layoutConfig, JSON_UNESCAPED_SLASHES)) ?>">

                            <div class="col-12">
                                <label class="form-label small fw-semibold">Design Name *</label>
                                <input type="text" name="title" class="form-control form-control-sm" value="<?= esc($activeTemplate['title']) ?>" required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">1. Background Image (PNG/JPG)</label>
                                <input type="file" id="tplBgFileInput" name="background" class="form-control form-control-sm" accept="image/png,image/jpeg,image/webp">
                                <?php if (! empty($activeTemplate['background_path'])): ?>
                                    <div class="d-flex align-items-center justify-content-between mt-1">
                                        <span class="badge bg-success-subtle text-success" style="font-size:0.68rem;"><i class="bi bi-check-circle me-1"></i>Saved on Server</span>
                                        <div class="form-check mb-0">
                                            <input class="form-check-input" type="checkbox" name="remove_background" value="1" id="chkRemoveBg">
                                            <label class="form-check-label small text-muted" for="chkRemoveBg">Remove BG</label>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div class="text-warning mt-1" style="font-size:0.70rem;"><i class="bi bi-exclamation-circle me-1"></i>No BG saved on server yet — click Save after selecting image.</div>
                                <?php endif; ?>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">2. Load Text from `.txt` (optional)</label>
                                <input type="file" id="tplTxtFileInput" name="body_txt_file" class="form-control form-control-sm" accept=".txt,text/plain">
                            </div>

                            <div class="col-12">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label class="form-label small fw-semibold mb-0">Certificate Body Text</label>
                                    <button type="button" id="btnCleanUnderscores" class="btn btn-xs btn-outline-info py-0 px-2 small" title="Remove ____ blank underscore runs around placeholders">
                                        <i class="bi bi-stars me-1"></i>Clean Underscores (___)
                                    </button>
                                </div>
                                <textarea id="tplBodyInput" name="body_template" rows="4" class="form-control form-control-sm"><?= esc($activeTemplate['body_template']) ?></textarea>
                                <div class="d-flex flex-wrap gap-1 mt-1" id="designPlaceholderChips">
                                    <?php foreach (['{{holder_name}}', '{{year}}', '{{branch}}', '{{college_name}}', '{{team_name}}', '{{event_name}}', '{{achievement_title}}', '{{certificate_uid}}', '{{issued_date}}'] as $dph): ?>
                                        <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small op-insert-design-ph" data-ph="<?= esc($dph) ?>"><?= esc($dph) ?></button>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- SHOW / HIDE OVERLAY ELEMENTS -->
                            <div class="col-12 border-top pt-2 mt-1">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="small fw-semibold">Visible Elements on Certificate</span>
                                    <button type="button" id="btnResetLayout" class="btn btn-xs btn-outline-secondary py-0 px-2 small">Reset Positions</button>
                                </div>
                                <div class="d-flex flex-wrap gap-3 small">
                                    <div class="form-check">
                                        <input class="form-check-input op-layout-toggle" type="checkbox" id="chkShowBody" data-key="show_body" <?= ! empty($layoutConfig['show_body']) ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="chkShowBody">Body Text</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input op-layout-toggle" type="checkbox" id="chkShowQr" data-key="show_qr" <?= ! empty($layoutConfig['show_qr']) ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="chkShowQr">QR Badge</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input op-layout-toggle" type="checkbox" id="chkShowHolder" data-key="show_holder_heading" <?= ! empty($layoutConfig['show_holder_heading']) ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="chkShowHolder">Separate Name</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input op-layout-toggle" type="checkbox" id="chkShowHeader" data-key="show_header" <?= ! empty($layoutConfig['show_header']) ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="chkShowHeader">Header</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input op-layout-toggle" type="checkbox" id="chkShowSub" data-key="show_subtitle" <?= ! empty($layoutConfig['show_subtitle']) ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="chkShowSub">Rank/Event</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input op-layout-toggle" type="checkbox" id="chkShowSig" data-key="show_signatory" <?= ! empty($layoutConfig['show_signatory']) ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="chkShowSig">Signatory</label>
                                    </div>
                                </div>
                            </div>

                            <!-- FINE-TUNE TYPOGRAPHY, JUSTIFY, SPACING, FONT & COLOURS -->
                            <div class="col-6">
                                <label class="form-label small fw-semibold">Font Style</label>
                                <select id="selFontFamily" class="form-select form-select-sm">
                                    <?php
                                    $fontOpts = [
                                        'DejaVu Sans'  => 'Modern Sans (DejaVu Sans)',
                                        'DejaVu Serif' => 'Classic Serif (DejaVu Serif)',
                                        'Helvetica'    => 'Geometric Sans (Helvetica)',
                                        'Times-Roman'  => 'Diploma Serif (Times)',
                                        'Courier'      => 'Monospace (Courier)',
                                    ];
                                    $curFont = $layoutConfig['body_box']['font_family'] ?? 'DejaVu Sans';
                                    ?>
                                    <?php foreach ($fontOpts as $fk => $fl): ?>
                                        <option value="<?= esc($fk) ?>" <?= $curFont === $fk ? 'selected' : '' ?>><?= esc($fl) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold">Text Align</label>
                                <select id="selBodyAlign" class="form-select form-select-sm">
                                    <?php foreach (['center' => 'Center', 'left' => 'Left', 'right' => 'Right', 'justify' => 'Justify'] as $ak => $al): ?>
                                        <option value="<?= $ak ?>" <?= ($layoutConfig['body_box']['align'] ?? 'center') === $ak ? 'selected' : '' ?>><?= $al ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-6">
                                <label class="form-label small fw-semibold">Font Size (<span id="lblBodyFs"><?= (int) ($layoutConfig['body_box']['font_size'] ?? 14) ?></span>px)</label>
                                <input type="range" id="rngBodyFs" class="form-range" min="9" max="28" value="<?= (int) ($layoutConfig['body_box']['font_size'] ?? 14) ?>">
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold">Line Spacing (<span id="lblLineHeight"><?= number_format((float) ($layoutConfig['body_box']['line_height'] ?? 1.55), 2) ?></span>x)</label>
                                <input type="range" id="rngLineHeight" class="form-range" min="1.0" max="2.5" step="0.05" value="<?= number_format((float) ($layoutConfig['body_box']['line_height'] ?? 1.55), 2) ?>">
                            </div>

                            <div class="col-6">
                                <label class="form-label small fw-semibold">Text Width (<span id="lblBodyW"><?= (int) ($layoutConfig['body_box']['w'] ?? 82) ?></span>%)</label>
                                <input type="range" id="rngBodyW" class="form-range" min="35" max="96" value="<?= (int) ($layoutConfig['body_box']['w'] ?? 82) ?>">
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold">QR Size (<span id="lblQrSize"><?= (int) ($layoutConfig['qr_box']['size'] ?? 66) ?></span>px)</label>
                                <input type="range" id="rngQrSize" class="form-range" min="44" max="115" value="<?= (int) ($layoutConfig['qr_box']['size'] ?? 66) ?>">
                            </div>

                            <div class="col-4">
                                <label class="form-label small fw-semibold">Font Color</label>
                                <input type="color" id="tplPrimaryInput" name="primary_color" class="form-control form-control-color w-100" value="<?= esc($activeTemplate['primary_color'] ?? '#0f172a') ?>">
                            </div>
                            <div class="col-4">
                                <label class="form-label small fw-semibold">Data / Highlight</label>
                                <input type="color" id="tplAccentInput" name="accent_color" class="form-control form-control-color w-100" value="<?= esc($activeTemplate['accent_color'] ?? '#2563eb') ?>">
                            </div>
                            <div class="col-4 d-flex flex-column justify-content-end small">
                                <div class="form-check mb-1">
                                    <input class="form-check-input" type="checkbox" id="chkBodyBold" <?= ($layoutConfig['body_box']['font_weight'] ?? 'normal') === 'bold' ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="chkBodyBold"><strong>Bold</strong></label>
                                </div>
                                <div class="form-check mb-1">
                                    <input class="form-check-input" type="checkbox" id="chkBodyItalic" <?= ($layoutConfig['body_box']['font_style'] ?? 'normal') === 'italic' ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="chkBodyItalic"><em>Italic</em></label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="chkHighlightVars" <?= (! array_key_exists('highlight_vars', $layoutConfig['body_box']) || ! empty($layoutConfig['body_box']['highlight_vars'])) ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="chkHighlightVars" title="Highlight participant CSV values in Accent Color">Color Data</label>
                                </div>
                            </div>

                            <div id="optionalHeaderSigWrap" class="row g-2 m-0 p-0 <?= (empty($layoutConfig['show_header']) && empty($layoutConfig['show_signatory'])) ? 'd-none' : '' ?>">
                                <div class="col-12">
                                    <label class="form-label small fw-semibold">Header Title</label>
                                    <input type="text" id="tplHeaderInput" name="header_text" class="form-control form-control-sm" value="<?= esc($activeTemplate['header_text']) ?>">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold">Signatory Name</label>
                                    <input type="text" id="tplSigNameInput" name="signatory_name" class="form-control form-control-sm" value="<?= esc($activeTemplate['signatory_name']) ?>">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold">Signatory Title</label>
                                    <input type="text" id="tplSigTitleInput" name="signatory_title" class="form-control form-control-sm" value="<?= esc($activeTemplate['signatory_title']) ?>">
                                </div>
                            </div>

                            <div class="col-12">
                                <label class="form-label small fw-semibold">Derived / Modifiable CSV Headings</label>
                                <input type="text" id="tplCustomHeadingsInput" name="custom_headings" class="form-control form-control-sm" value="<?= esc($headingLabelsCsv) ?>">
                                <div class="text-muted mt-1" style="font-size:0.72rem;">Automatically derived from placeholders above + Personal Email.</div>
                            </div>

                            <div class="col-12 mt-2 d-flex gap-2">
                                <button type="submit" name="next_tab" value="design" class="btn btn-primary btn-sm flex-grow-1 fw-semibold"><i class="bi bi-save me-1"></i>Save Final Design</button>
                                <button type="submit" name="next_tab" value="roster" class="btn btn-outline-success btn-sm fw-semibold">Save &amp; Next: CSV &rarr;</button>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>

                <div class="ds-card p-3">
                    <div class="small fw-bold mb-2">Saved Designs</div>
                    <?php foreach ($templates as $t): ?>
                        <div class="border rounded-3 p-2 mb-1 <?= ! empty($t['is_default']) ? 'border-primary' : '' ?>">
                            <div class="d-flex justify-content-between align-items-center gap-2">
                                <div class="small fw-semibold"><?= esc($t['title']) ?></div>
                                <?php if (! empty($t['is_default'])): ?>
                                    <span class="badge bg-primary">Active</span>
                                <?php elseif (has_permission('certificates.design')): ?>
                                    <form action="<?= base_url('certificates/template/default/' . $t['id']) ?>" method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="event_id" value="<?= $activeEventId ?>">
                                        <button class="btn btn-xs btn-outline-success py-0 px-2 small">Activate</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="ds-card p-4 h-100">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div>
                            <h5 class="fw-bold mb-0"><i class="bi bi-arrows-move me-2 text-warning"></i>Interactive Certificate Canvas (Drag Text &amp; QR)</h5>
                            <div class="small text-muted">Drag any highlighted box directly into place — matches the generated A4 landscape PDF 1:1.</div>
                        </div>
                        <?php if ($activeTemplate && has_permission('certificates.preview')): ?>
                            <a href="<?= base_url('certificates/template/preview/' . (int) $activeTemplate['id'] . '?event_id=' . $activeEventId) ?>" target="_blank" class="btn btn-sm btn-outline-primary">Open Exact PDF View</a>
                        <?php endif; ?>
                    </div>
                    <?php
                    $pvPrimary = $activeTemplate['primary_color'] ?? '#0f172a';
                    $pvAccent  = $activeTemplate['accent_color'] ?? '#2563eb';
                    $pvBgUrl   = ! empty($activeTemplate['background_path']) ? base_url($activeTemplate['background_path']) : '';
                    $hasBgUi   = $pvBgUrl !== '';
                    ?>
                    <div id="certLivePreviewFrame"
                         class="rounded-3 position-relative overflow-hidden select-none"
                         style="width:100%;aspect-ratio:297/210;background:#ffffff;color:<?= esc($pvPrimary) ?>;border:1px solid #cbd5e1;<?= $hasBgUi ? 'background-image:url(\'' . esc($pvBgUrl) . '\');background-size:100% 100%;background-position:center;' : '' ?>">
                        <div id="certClassicBorder" class="<?= $hasBgUi ? 'd-none' : '' ?>" style="position:absolute;inset:12px;border:6px solid <?= esc($pvPrimary) ?>;padding:6px;pointer-events:none;">
                            <div id="certClassicInner" style="width:100%;height:100%;border:2px solid <?= esc($pvAccent) ?>;"></div>
                        </div>

                        <div id="elBrandPreview" class="<?= empty($layoutConfig['show_brand']) ? 'd-none' : '' ?>" style="position:absolute;top:8%;left:10%;width:80%;text-align:center;font-size:11px;letter-spacing:3px;font-weight:700;color:<?= esc($pvAccent) ?>;pointer-events:none;">
                            OUTPLAY &middot; OFFICIAL CREDENTIAL
                        </div>
                        <div id="certPreviewHeader" class="<?= empty($layoutConfig['show_header']) ? 'd-none' : '' ?>" style="position:absolute;top:13%;left:10%;width:80%;text-align:center;font-size:24px;font-weight:700;color:<?= esc($pvPrimary) ?>;pointer-events:none;">
                            <?= esc($activeTemplate['header_text'] ?? 'CERTIFICATE OF ACHIEVEMENT') ?>
                        </div>
                        <div id="elSubtitlePreview" class="<?= empty($layoutConfig['show_subtitle']) ? 'd-none' : '' ?>" style="position:absolute;top:21%;left:10%;width:80%;text-align:center;font-size:12px;color:#475569;pointer-events:none;">
                            <?= esc(ucwords(str_replace('_', ' ', $samplePerson['category'] ?? 'first_place'))) ?> &mdash; <?= esc($activeEvent['title'] ?? 'Competition') ?>
                        </div>

                        <!-- DRAGGABLE SEPARATE NAME BOX -->
                        <div id="dragHolderBox"
                             data-drag-target="holder_box"
                             class="<?= empty($layoutConfig['show_holder_heading']) ? 'd-none' : '' ?>"
                             style="position:absolute;left:<?= (float) ($layoutConfig['holder_box']['x'] ?? 15) ?>%;top:<?= (float) ($layoutConfig['holder_box']['y'] ?? 36) ?>%;width:<?= (float) ($layoutConfig['holder_box']['w'] ?? 70) ?>%;text-align:<?= esc($layoutConfig['holder_box']['align'] ?? 'center') ?>;font-size:<?= (int) ($layoutConfig['holder_box']['font_size'] ?? 26) ?>px;font-weight:700;color:<?= esc($pvAccent) ?>;cursor:move;border:1px dashed rgba(37,99,235,0.45);border-radius:4px;padding:2px 6px;user-select:none;">
                            <?= esc($samplePerson['full_name']) ?>
                        </div>

                        <!-- DRAGGABLE BODY TEXT BOX -->
                        <div id="dragBodyBox"
                             data-drag-target="body_box"
                             class="<?= empty($layoutConfig['show_body']) ? 'd-none' : '' ?>"
                             style="position:absolute;left:<?= (float) ($layoutConfig['body_box']['x'] ?? 9) ?>%;top:<?= (float) ($layoutConfig['body_box']['y'] ?? 47) ?>%;width:<?= (float) ($layoutConfig['body_box']['w'] ?? 82) ?>%;text-align:<?= esc($layoutConfig['body_box']['align'] ?? 'center') ?>;font-size:<?= (int) ($layoutConfig['body_box']['font_size'] ?? 14) ?>px;line-height:<?= (float) ($layoutConfig['body_box']['line_height'] ?? 1.55) ?>;color:<?= esc($pvPrimary) ?>;cursor:move;border:1px dashed rgba(37,99,235,0.55);background:rgba(255,255,255,0.18);border-radius:4px;padding:4px 8px;user-select:none;">
                            <span id="certPreviewBody"></span>
                        </div>

                        <!-- OPTIONAL SIGNATORY -->
                        <div id="elSigPreview" class="<?= empty($layoutConfig['show_signatory']) ? 'd-none' : '' ?>" style="position:absolute;left:8%;bottom:9%;width:200px;border-top:1px solid #64748b;padding-top:4px;font-size:11px;color:<?= esc($pvPrimary) ?>;pointer-events:none;">
                            <strong id="certPreviewSigName"><?= esc($activeTemplate['signatory_name'] ?? '') ?></strong><br>
                            <span id="certPreviewSigTitle" style="color:#475569;"><?= esc($activeTemplate['signatory_title'] ?? '') ?></span>
                        </div>

                        <!-- DRAGGABLE QR BADGE -->
                        <div id="dragQrBox"
                             data-drag-target="qr_box"
                             class="<?= empty($layoutConfig['show_qr']) ? 'd-none' : '' ?>"
                             style="position:absolute;left:<?= (float) ($layoutConfig['qr_box']['x'] ?? 87) ?>%;top:<?= (float) ($layoutConfig['qr_box']['y'] ?? 74) ?>%;width:<?= (int) ($layoutConfig['qr_box']['size'] ?? 66) + 12 ?>px;background:rgba(255,255,255,0.95);border:1px solid #cbd5e1;border-radius:6px;padding:4px;text-align:center;cursor:move;user-select:none;color:#0f172a;">
                            <i id="qrPreviewIcon" class="bi bi-qr-code d-block" style="font-size:<?= max(26, (int) (($layoutConfig['qr_box']['size'] ?? 66) * 0.65)) ?>px;line-height:1;"></i>
                            <div style="font-size:7px;line-height:1.2;color:#334155;margin-top:2px;">
                                <strong>CERT-E<?= (int) $activeEventId ?></strong><br><?= date('d M Y') ?>
                            </div>
                        </div>
                    </div>

                    <div class="mt-3 p-3 rounded-3 border">
                        <div class="small fw-semibold mb-2"><i class="bi bi-table me-1 text-primary"></i>Auto-Derived CSV Columns from Design:</div>
                        <div id="derivedCsvHeadingBadges" class="d-flex flex-wrap gap-2">
                            <?php foreach ($schemaFields as $sf): ?>
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle"><?= esc($sf['label']) ?> <code class="ms-1"><?= esc($sf['key']) ?></code></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- STEP 2: PARTICIPANT DATA & DYNAMIC CSV (UNLIMITED SIZE)               -->
    <!-- ===================================================================== -->
    <div class="tab-pane fade <?= $activeTab === 'roster' ? 'show active' : '' ?>" id="pane-roster" role="tabpanel">
        <div class="row g-4">
            <div class="col-lg-5">
                <div class="ds-card p-4 mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h5 class="fw-bold mb-0"><i class="bi bi-people-fill me-2 text-primary"></i>Participant Data &amp; CSV Upload</h5>
                        <a href="<?= base_url('certificates/roster/sample-csv') ?>" class="btn btn-xs btn-outline-secondary py-1 px-2 small"><i class="bi bi-download me-1"></i>Dynamic Sample CSV</a>
                    </div>
                    <p class="small text-muted mb-3">Upload any CSV file (no size limit). Column headings are read directly from your uploaded CSV—or automatically matched to your Step 1 Design fields.</p>

                    <?php if ($activeEventId > 0 && has_permission('certificates.issue')): ?>
                        <form action="<?= base_url('certificates/roster/sync/' . $activeEventId) ?>" method="post" class="mb-3">
                            <?= csrf_field() ?>
                            <button class="btn btn-outline-primary btn-sm w-100 fw-semibold">
                                <i class="bi bi-arrow-repeat me-1"></i>Sync Registered &amp; Login Participants (with Emails &amp; Ranks)
                            </button>
                        </form>

                        <form action="<?= base_url('certificates/roster/headings/' . $activeEventId) ?>" method="post" class="border-top pt-3 mb-3">
                            <?= csrf_field() ?>
                            <label class="form-label small fw-semibold">Modify Active CSV Headings <span class="text-muted fw-normal">(auto-updated when CSV uploads)</span></label>
                            <div class="input-group input-group-sm">
                                <input type="text" name="headings_list" class="form-control" value="<?= esc($headingLabelsCsv) ?>" placeholder="Full Name, Personal Email, College Name, Achievement">
                                <button class="btn btn-outline-secondary">Update Headings</button>
                            </div>
                        </form>

                        <form action="<?= base_url('certificates/roster/import/' . $activeEventId) ?>" method="post" enctype="multipart/form-data" class="border-top pt-3 mb-3">
                            <?= csrf_field() ?>
                            <label class="form-label small fw-semibold">Upload CSV File (Any Headings &bull; Unlimited Size)</label>
                            <input type="file" name="roster_csv" accept=".csv,.txt,.tsv" class="form-control form-control-sm mb-2">
                            <label class="form-label small fw-semibold">Or Paste CSV / Tab Rows</label>
                            <textarea name="bulk_text" rows="3" class="form-control form-control-sm mb-2" placeholder="Paste rows with or without your custom header row..."></textarea>
                            <button class="btn btn-primary btn-sm w-100"><i class="bi bi-upload me-1"></i>Import CSV &amp; Auto-Adopt Headings</button>
                        </form>

                        <form action="<?= base_url('certificates/roster/add/' . $activeEventId) ?>" method="post" class="border-top pt-3 row g-2">
                            <?= csrf_field() ?>
                            <div class="col-12"><h6 class="fw-bold small mb-1">Add Single Participant</h6></div>
                            <?php foreach ($rosterColumns as $col): ?>
                                <?php $ck = $col['key']; ?>
                                <?php if ($ck === 'category'): ?>
                                    <div class="col-md-6">
                                        <select name="category" class="form-select form-select-sm">
                                            <option value="participation">Participation</option>
                                            <option value="first_place">First Place</option>
                                            <option value="second_place">Second Place</option>
                                            <option value="third_place">Third Place</option>
                                            <option value="special">Special Achievement</option>
                                        </select>
                                    </div>
                                <?php elseif ($ck === 'email'): ?>
                                    <div class="col-md-6"><input type="email" name="email" class="form-control form-control-sm" placeholder="<?= esc($col['label']) ?> *" required></div>
                                <?php elseif ($ck === 'holder_name'): ?>
                                    <div class="col-md-6"><input type="text" name="full_name" class="form-control form-control-sm" placeholder="<?= esc($col['label']) ?> *" required></div>
                                <?php else: ?>
                                    <div class="col-md-6"><input type="text" name="custom_fields[<?= esc($ck) ?>]" class="form-control form-control-sm" placeholder="<?= esc($col['label']) ?>"></div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                            <div class="col-12"><button class="btn btn-outline-success btn-sm w-100"><i class="bi bi-person-plus me-1"></i>Add Participant Row</button></div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="ds-card p-4 h-100">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <h5 class="fw-bold mb-0">Event Certificate Roster (<?= count($roster) ?>)</h5>
                        <div class="d-flex gap-2">
                            <input type="search" class="form-control form-control-sm w-auto" placeholder="Search roster..." data-table-search="rosterTable">
                            <a href="<?= base_url('certificates?event_id=' . (int) $activeEventId . '&tab=mail') ?>" class="btn btn-sm btn-outline-success fw-semibold">Next: Mail Draft &rarr;</a>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table id="rosterTable" class="table table-ds table-sm">
                            <thead>
                                <tr>
                                    <?php foreach ($rosterColumns as $col): ?>
                                        <th><?= esc($col['label']) ?></th>
                                    <?php endforeach; ?>
                                    <th>Web Login</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($roster)): ?>
                                    <tr><td colspan="<?= count($rosterColumns) + 2 ?>" class="text-center text-muted py-4">No roster rows yet. Sync approved logins or upload any CSV file on the left.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($roster as $rp): ?>
                                        <tr>
                                            <?php foreach ($rosterColumns as $col): ?>
                                                <td class="small"><?= esc($getRosterCellVal($rp, $col['key'])) ?></td>
                                            <?php endforeach; ?>
                                            <td class="small">
                                                <?php if (! empty($rp['user_id'])): ?>
                                                    <span class="badge bg-success-subtle text-success" style="font-size:0.68rem;">Linked</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary-subtle text-secondary" style="font-size:0.68rem;">Email Match</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end text-nowrap">
                                                <?php if (has_permission('certificates.issue')): ?>
                                                    <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" data-bs-toggle="modal" data-bs-target="#editRosterModal<?= (int) $rp['id'] ?>" title="Edit"><i class="bi bi-pencil"></i></button>
                                                    <form action="<?= base_url('certificates/roster/delete/' . $activeEventId . '/' . (int) $rp['id']) ?>" method="post" class="d-inline">
                                                        <?= csrf_field() ?>
                                                        <button class="btn btn-sm btn-outline-danger py-0 px-2" title="Remove" data-confirm="Remove this participant from the certificate roster?"><i class="bi bi-trash"></i></button>
                                                    </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>

                                        <div class="modal fade" id="editRosterModal<?= (int) $rp['id'] ?>" tabindex="-1">
                                            <div class="modal-dialog">
                                                <form action="<?= base_url('certificates/roster/update/' . $activeEventId . '/' . (int) $rp['id']) ?>" method="post" class="modal-content">
                                                    <?= csrf_field() ?>
                                                    <div class="modal-header"><h6 class="modal-title fw-bold">Edit Participant Data</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                                                    <div class="modal-body row g-2">
                                                        <?php foreach ($rosterColumns as $col): ?>
                                                            <?php $ck = $col['key']; $cv = $getRosterCellVal($rp, $ck); ?>
                                                            <?php if ($ck === 'category'): ?>
                                                                <div class="col-md-6">
                                                                    <label class="form-label small fw-semibold"><?= esc($col['label']) ?></label>
                                                                    <select name="category" class="form-select form-select-sm">
                                                                        <?php foreach (['participation' => 'Participation', 'first_place' => 'First Place', 'second_place' => 'Second Place', 'third_place' => 'Third Place', 'special' => 'Special'] as $optK => $optL): ?>
                                                                            <option value="<?= $optK ?>" <?= $rp['category'] === $optK ? 'selected' : '' ?>><?= $optL ?></option>
                                                                        <?php endforeach; ?>
                                                                    </select>
                                                                </div>
                                                            <?php elseif ($ck === 'email'): ?>
                                                                <div class="col-md-6"><label class="form-label small fw-semibold"><?= esc($col['label']) ?> *</label><input type="email" name="email" class="form-control form-control-sm" value="<?= esc($rp['email']) ?>" required></div>
                                                            <?php elseif ($ck === 'holder_name'): ?>
                                                                <div class="col-md-6"><label class="form-label small fw-semibold"><?= esc($col['label']) ?> *</label><input type="text" name="full_name" class="form-control form-control-sm" value="<?= esc($rp['full_name']) ?>" required></div>
                                                            <?php else: ?>
                                                                <div class="col-md-6"><label class="form-label small fw-semibold"><?= esc($col['label']) ?></label><input type="text" name="custom_fields[<?= esc($ck) ?>]" class="form-control form-control-sm" value="<?= esc($cv) ?>"></div>
                                                            <?php endif; ?>
                                                        <?php endforeach; ?>
                                                    </div>
                                                    <div class="modal-footer"><button class="btn btn-primary btn-sm">Save Changes</button></div>
                                                </form>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- STEP 3: MAIL INFO (.TXT) DRAFT STUDIO                                 -->
    <!-- ===================================================================== -->
    <div class="tab-pane fade <?= $activeTab === 'mail' ? 'show active' : '' ?>" id="pane-mail" role="tabpanel">
        <?php if (empty($emailStatus['configured'])): ?>
            <div class="alert alert-warning border-0 shadow-sm small d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <i class="bi bi-envelope-exclamation-fill me-1"></i>
                    <strong>Why Mails Aren't Sending Yet:</strong> SMTP email delivery is currently disabled (<code><?= esc($emailStatus['reason'] ?? 'smtp_enabled = 0') ?></code>). Add your Gmail SMTP email &amp; 16-character Google App Password in <strong>Platform Settings</strong> or <code>.env</code> so approved certificates automatically email every participant.
                </div>
                <?php if (has_permission('settings.manage') || (session()->get('auth_role') === 'super_admin')): ?>
                    <a href="<?= base_url('admin/settings') ?>" class="btn btn-sm btn-warning fw-semibold">Configure Gmail SMTP</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-lg-7">
                <div class="ds-card p-4 h-100">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <div>
                            <h5 class="fw-bold mb-0"><i class="bi bi-envelope-paper-fill me-2 text-primary"></i>Draft Mail Info (.txt)</h5>
                            <div class="text-muted small">Customize the email subject and plain-text message sent to each participant's personal email after approval.</div>
                        </div>
                        <?php if ($activeEventId > 0): ?>
                            <a href="<?= base_url('certificates/mail-draft/export/' . $activeEventId) ?>" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-file-earmark-text me-1"></i>Download Draft .txt
                            </a>
                        <?php endif; ?>
                    </div>

                    <?php if ($activeEventId > 0): ?>
                        <form action="<?= base_url('certificates/mail-draft/save/' . $activeEventId) ?>" method="post">
                            <?= csrf_field() ?>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Email Subject *</label>
                                <input type="text" id="mailDraftSubject" name="subject" class="form-control" value="<?= esc($mailDraft['subject'] ?? '') ?>" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Mail Info Text Body *</label>
                                <textarea id="mailDraftBody" name="body_text" rows="12" class="form-control font-monospace small" required><?= esc($mailDraft['body_text'] ?? '') ?></textarea>
                            </div>
                            <div class="d-flex flex-wrap gap-1 mb-3">
                                <?php
                                $mailPhs = ['{{participant_name}}', '{{event_name}}', '{{certificate_uid}}', '{{verify_url}}'];
                                foreach ($rosterColumns as $rc) {
                                    $tok = '{{' . $rc['key'] . '}}';
                                    if (! in_array($tok, $mailPhs, true)) {
                                        $mailPhs[] = $tok;
                                    }
                                }
                                ?>
                                <?php foreach ($mailPhs as $ph): ?>
                                    <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small op-insert-placeholder" data-ph="<?= esc($ph) ?>"><?= esc($ph) ?></button>
                                <?php endforeach; ?>
                            </div>
                            <div class="d-flex flex-wrap gap-4 mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="attach_pdf" id="chkAttachPdf" value="1" <?= ! empty($mailDraft['attach_pdf']) ? 'checked' : '' ?>>
                                    <label class="form-check-label small" for="chkAttachPdf">Attach generated PDF certificate to personal email</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="deliver_portal" id="chkDeliverPortal" value="1" <?= ! empty($mailDraft['deliver_portal']) ? 'checked' : '' ?>>
                                    <label class="form-check-label small" for="chkDeliverPortal">Deliver to participant's individual web login (<code>/student/certificates</code>)</label>
                                </div>
                            </div>
                            <div class="d-flex gap-2">
                                <button class="btn btn-primary fw-semibold"><i class="bi bi-save me-1"></i>Save Mail Info Draft</button>
                                <a href="<?= base_url('certificates?event_id=' . (int) $activeEventId . '&tab=dispatch') ?>" class="btn btn-outline-success fw-semibold">Next: Generate &amp; Send &rarr;</a>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="ds-card p-4 h-100">
                    <h5 class="fw-bold mb-3"><i class="bi bi-eye me-2 text-info"></i>Rendered Personal Email Preview</h5>
                    <div class="border rounded-3 p-3 bg-white small" style="color:#0f172a;">
                        <div class="mb-1" style="color:#475569;"><strong>To:</strong> <?= esc($samplePerson['full_name']) ?> &lt;<?= esc($samplePerson['email']) ?>&gt;</div>
                        <div class="mb-2" style="color:#0f172a;"><strong>Subject:</strong> <span id="mailPreviewSubject"></span></div>
                        <hr class="my-2">
                        <pre id="mailPreviewBody" class="mb-0" style="white-space:pre-wrap;font-family:inherit;color:#1e293b;"></pre>
                        <hr class="my-2">
                        <div class="text-primary small"><i class="bi bi-paperclip me-1"></i>Attachment: <code>CERT-E<?= (int) $activeEventId ?>-SAMPLE.pdf</code></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- STEP 4: GENERATE -> APPROVE & SEND TO WEB LOGINS + PERSONAL EMAILS    -->
    <!-- ===================================================================== -->
    <div class="tab-pane fade <?= $activeTab === 'dispatch' ? 'show active' : '' ?>" id="pane-dispatch" role="tabpanel">
        <div class="ds-card p-4 mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <h5 class="fw-bold mb-1">Two-Stage Issuance: Generate Drafts &rarr; Approve &amp; Send</h5>
                    <div class="text-muted small">Step A merges your Step 1 Final Design with all Step 2 Participant CSV rows. Step B approves them and delivers to both individual web logins and personal emails.</div>
                </div>
                <?php if ($activeEventId > 0 && has_permission('certificates.issue')): ?>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <form action="<?= base_url('certificates/generate/' . $activeEventId) ?>" method="post" class="d-flex gap-2 align-items-center">
                            <?= csrf_field() ?>
                            <input type="hidden" name="generation_mode" value="pending_approval">
                            <?php if (! empty($templates)): ?>
                                <select name="template_id" class="form-select form-select-sm w-auto">
                                    <?php foreach ($templates as $tpl): ?>
                                        <option value="<?= (int) $tpl['id'] ?>" <?= ! empty($tpl['is_default']) ? 'selected' : '' ?>><?= esc($tpl['title']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php endif; ?>
                            <button class="btn btn-sm btn-primary fw-semibold" data-confirm="Generate certificates (pending approval) for all participants using this design?">
                                <i class="bi bi-magic me-1"></i>A. Generate All Certificates
                            </button>
                        </form>

                        <form action="<?= base_url('certificates/regenerate/' . $activeEventId) ?>" method="post">
                            <?= csrf_field() ?>
                            <button class="btn btn-sm btn-outline-info fw-semibold" data-confirm="Re-render all valid certificates using your current saved background & typography?">
                                <i class="bi bi-arrow-clockwise me-1"></i>Refresh PDFs
                            </button>
                        </form>

                        <form action="<?= base_url('certificates/approve-send/' . $activeEventId) ?>" method="post" id="approveAllForm">
                            <?= csrf_field() ?>
                            <button class="btn btn-sm btn-success fw-semibold" data-confirm="Approve all pending/unsent certificates and send to participant web logins and personal emails?">
                                <i class="bi bi-send-check-fill me-1"></i>B. Approve All &amp; Send (Web + Mail)
                            </button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="ds-card p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h5 class="fw-bold mb-0">Generated Certificates &amp; Delivery Status (<?= count($certificates) ?>)</h5>
                <input type="search" class="form-control form-control-sm w-auto" placeholder="Search ID, holder, or email..." data-table-search="certTable">
            </div>

            <div class="table-responsive">
                <table id="certTable" class="table table-ds table-sm align-middle">
                    <thead>
                        <tr>
                            <th>Cert ID</th>
                            <th>Participant &amp; Personal Mail</th>
                            <th>Award / Achievement</th>
                            <th>Approval</th>
                            <th>Web Login &amp; Mail Delivery</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($certificates)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No certificates generated yet. Configure Step 1 Design, import CSV in Step 2, then click <strong>A. Generate All Certificates</strong> above.</td></tr>
                        <?php else: ?>
                            <?php foreach ($certificates as $c): ?>
                                <?php
                                $isPending  = (($c['approval_status'] ?? 'approved') === 'pending_approval');
                                $mailState  = (string) ($c['email_status'] ?? 'pending');
                                $mailBadge  = match ($mailState) {
                                    'sent'           => '<span class="badge bg-success-subtle text-success"><i class="bi bi-envelope-check me-1"></i>Mail Sent</span>',
                                    'not_configured' => '<span class="badge bg-warning-subtle text-warning-emphasis" title="' . esc($c['email_error'] ?? 'SMTP disabled') . '"><i class="bi bi-envelope-exclamation me-1"></i>SMTP Not Set</span>',
                                    'failed'         => '<span class="badge bg-danger-subtle text-danger" title="' . esc($c['email_error'] ?? '') . '"><i class="bi bi-envelope-x me-1"></i>Mail Failed</span>',
                                    default          => '<span class="badge bg-secondary-subtle text-secondary"><i class="bi bi-clock me-1"></i>Mail Pending</span>',
                                };
                                ?>
                                <tr>
                                    <td class="small"><code><?= esc($c['certificate_uid']) ?></code></td>
                                    <td class="small">
                                        <div class="fw-semibold"><?= esc($c['holder_name']) ?></div>
                                        <div class="text-muted"><?= esc($c['recipient_email'] ?? 'No email') ?></div>
                                        <div class="text-muted" style="font-size:0.74rem;"><?= esc($c['college_name'] ?? '') ?><?= ! empty($c['team_name']) ? ' &middot; ' . esc($c['team_name']) : '' ?></div>
                                    </td>
                                    <td class="small">
                                        <span class="badge bg-primary-subtle text-primary"><?= esc(ucwords(str_replace('_', ' ', $c['category']))) ?></span>
                                        <div class="text-muted"><?= esc($c['achievement_title']) ?></div>
                                    </td>
                                    <td class="small">
                                        <?php if ($c['status'] === 'revoked'): ?>
                                            <?= status_badge('revoked') ?>
                                        <?php elseif ($isPending): ?>
                                            <span class="badge bg-warning text-dark">Pending Approval</span>
                                        <?php else: ?>
                                            <span class="badge bg-success">Approved</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small">
                                        <div class="d-flex flex-wrap gap-1">
                                            <?php if (! $isPending && (int) ($c['dispatched_to_portal'] ?? 1) === 1): ?>
                                                <span class="badge bg-info-subtle text-info"><i class="bi bi-laptop me-1"></i>In Web Login</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary-subtle text-secondary">Waiting Approval</span>
                                            <?php endif; ?>
                                            <?= $mailBadge ?>
                                        </div>
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <?php if (has_permission('certificates.download')): ?>
                                            <a href="<?= base_url('certificates/download/' . $c['id'] . '?inline=1') ?>" target="_blank" class="btn btn-sm btn-outline-info" title="Preview PDF"><i class="bi bi-eye"></i></a>
                                            <a href="<?= base_url('certificates/download/' . $c['id']) ?>" class="btn btn-sm btn-outline-primary" title="Download PDF"><i class="bi bi-file-earmark-pdf"></i></a>
                                        <?php endif; ?>
                                        <?php if ($c['status'] === 'valid' && has_permission('certificates.issue')): ?>
                                            <form action="<?= base_url('certificates/approve-one/' . $c['id']) ?>" method="post" class="d-inline">
                                                <?= csrf_field() ?>
                                                <button class="btn btn-sm <?= $isPending ? 'btn-success' : 'btn-outline-success' ?>" title="<?= $isPending ? 'Approve & Send' : 'Resend Email' ?>">
                                                    <i class="bi bi-send-check"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if (! $isPending): ?>
                                            <a href="<?= base_url('verify-certificate?uid=' . urlencode($c['certificate_uid'])) ?>" target="_blank" class="btn btn-sm btn-outline-secondary" title="Public Verify"><i class="bi bi-patch-check"></i></a>
                                        <?php endif; ?>
                                        <?php if ($c['status'] === 'valid' && has_permission('certificates.revoke')): ?>
                                            <form action="<?= base_url('certificates/revoke/' . $c['id']) ?>" method="post" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="reason" value="Revoked by coordinator">
                                                <button class="btn btn-sm btn-outline-danger" title="Revoke Certificate" data-confirm="Revoke this certificate permanently?"><i class="bi bi-slash-circle"></i></button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- CREATE NEW DESIGN MODAL (BACKGROUND ONLY + SEPARATE TEXT) -->
<div class="modal fade" id="addTplModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form action="<?= base_url('certificates/template/store') ?>" method="post" enctype="multipart/form-data" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="event_id" value="<?= $activeEventId ?>">
            <div class="modal-header"><h5 class="modal-title fw-bold">Create New Final Certificate Design</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-2">
                <div class="col-md-8"><label class="form-label small fw-semibold">Design Name *</label><input type="text" name="title" class="form-control" required></div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Default Category</label>
                    <select name="category" class="form-select">
                        <option value="participation">Participation</option>
                        <option value="first_place">First Place</option>
                        <option value="second_place">Second Place</option>
                        <option value="third_place">Third Place</option>
                        <option value="special">Special Achievement</option>
                    </select>
                </div>
                <div class="col-12"><label class="form-label small fw-semibold">Upload Final Certificate Background (PNG / JPG / WEBP)</label><input type="file" name="background" class="form-control form-control-sm" accept="image/png,image/jpeg,image/webp"></div>
                <div class="col-12"><label class="form-label small fw-semibold">Header Title <span class="text-muted fw-normal">(optional)</span></label><input type="text" name="header_text" class="form-control" value="CERTIFICATE OF ACHIEVEMENT"></div>
                <div class="col-12"><label class="form-label small fw-semibold">Certificate Body Text</label><textarea name="body_template" class="form-control" rows="2">This is to proudly certify that {{holder_name}} representing {{college_name}} (Team: {{team_name}}) participated in {{event_name}} and achieved {{achievement_title}}.</textarea></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Signatory Name (optional)</label><input type="text" name="signatory_name" class="form-control"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Signatory Designation (optional)</label><input type="text" name="signatory_title" class="form-control"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Text / Border Color</label><input type="color" name="primary_color" class="form-control form-control-color w-100" value="#0f172a"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Name / Accent Color</label><input type="color" name="accent_color" class="form-control form-control-color w-100" value="#2563eb"></div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-primary">Save &amp; Activate Design</button></div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const sampleRaw = <?= json_encode(array_merge($sampleCustom, [
        'participant_name'  => (string) ($samplePerson['full_name'] ?? 'Aarav Sharma'),
        'holder_name'       => (string) ($samplePerson['full_name'] ?? 'Aarav Sharma'),
        'full_name'         => (string) ($samplePerson['full_name'] ?? 'Aarav Sharma'),
        'email'             => (string) ($samplePerson['email'] ?? 'aarav@example.com'),
        'college_name'      => (string) ($samplePerson['college_name'] ?? 'Thakur Shyamnarayan Engineering College'),
        'college'           => (string) ($samplePerson['college_name'] ?? 'Thakur Shyamnarayan Engineering College'),
        'team_name'         => (string) ($samplePerson['team_name'] ?: 'Team QuantumX'),
        'event_name'        => (string) ($activeEvent['title'] ?? 'TechForge'),
        'achievement_title' => (string) ($samplePerson['achievement_title'] ?? 'Winner'),
        'category'          => ucwords(str_replace('_', ' ', (string) ($samplePerson['category'] ?? 'first_place'))),
        'certificate_uid'   => 'CERT-E' . (int) $activeEventId . '-SAMPLE',
        'verify_url'        => base_url('verify-certificate?uid=CERT-E' . (int) $activeEventId . '-SAMPLE'),
        'issued_date'       => date('d M Y'),
        'year'              => (string) ($sampleCustom['year'] ?? 'TE'),
        'branch'            => (string) ($sampleCustom['branch'] ?? 'Computer'),
        'department'        => (string) ($sampleCustom['department'] ?? 'Computer Engineering'),
        'roll_no'           => (string) ($sampleCustom['roll_no'] ?? 'CE-101'),
    ]), JSON_HEX_TAG | JSON_HEX_AMP) ?>;

    const sampleMap = {};
    Object.entries(sampleRaw).forEach(([k, v]) => {
        const nk = k.toLowerCase().trim().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
        if (nk) sampleMap[nk] = String(v ?? '');
    });

    const escapeHtmlCert = (str) => String(str || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');

    const applyRepl = (txt, withHtml = false) => String(txt || '').replace(/\{\{\s*([a-zA-Z0-9_ -]+)\s*\}\}/g, (_, raw) => {
        const nk = raw.toLowerCase().trim().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
        const val = (Object.prototype.hasOwnProperty.call(sampleMap, nk) && sampleMap[nk] !== '') ? sampleMap[nk] : ('[' + raw.trim() + ']');
        if (!withHtml) return val;
        const hl = !layoutCfg.body_box || layoutCfg.body_box.highlight_vars !== false;
        const col = aCol ? aCol.value : '#2563eb';
        return hl
            ? `<strong style="color:${col};font-weight:700;">${escapeHtmlCert(val)}</strong>`
            : `<strong style="font-weight:700;">${escapeHtmlCert(val)}</strong>`;
    });

    let layoutCfg = <?= json_encode($layoutConfig, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const layoutHidden = document.getElementById('layoutConfigJsonInput');
    const syncLayoutInput = () => {
        if (layoutHidden) layoutHidden.value = JSON.stringify(layoutCfg);
    };

    const hIn = document.getElementById('tplHeaderInput');
    const bIn = document.getElementById('tplBodyInput');
    const sNIn = document.getElementById('tplSigNameInput');
    const sTIn = document.getElementById('tplSigTitleInput');
    const pCol = document.getElementById('tplPrimaryInput');
    const aCol = document.getElementById('tplAccentInput');
    const bgFileIn = document.getElementById('tplBgFileInput');
    const txtFileIn = document.getElementById('tplTxtFileInput');
    const chkRemoveBg = document.getElementById('chkRemoveBg');
    const headingsIn = document.getElementById('tplCustomHeadingsInput');
    const badgesWrap = document.getElementById('derivedCsvHeadingBadges');
    const frame = document.getElementById('certLivePreviewFrame');
    const dragHolder = document.getElementById('dragHolderBox');
    const dragBody = document.getElementById('dragBodyBox');
    const dragQr = document.getElementById('dragQrBox');
    const autoTokens = new Set(['certificate_uid', 'issued_date', 'verify_url', 'event_name']);

    const syncDerivedHeadings = () => {
        if (!bIn || !badgesWrap) return;
        const blob = (hIn?.value || '') + '\n' + (bIn.value || '');
        const found = [];
        const seen = new Set();
        const addKey = (raw) => {
            let k = raw.toLowerCase().trim().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
            if (k === 'participant_name' || k === 'full_name') k = 'holder_name';
            if (!k || autoTokens.has(k) || seen.has(k)) return;
            seen.add(k);
            found.push(k);
        };
        for (const m of blob.matchAll(/\{\{\s*([a-zA-Z0-9_ -]+)\s*\}\}/g)) addKey(m[1]);
        addKey('holder_name');
        addKey('email');

        badgesWrap.innerHTML = '';
        found.forEach((k) => {
            const label = k === 'holder_name' ? 'Full Name' : (k === 'email' ? 'Personal Email' : k.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()));
            const span = document.createElement('span');
            span.className = 'badge bg-primary-subtle text-primary border border-primary-subtle';
            span.innerHTML = `${label} <code class="ms-1">${k}</code>`;
            badgesWrap.appendChild(span);
        });
        if (headingsIn && document.activeElement !== headingsIn) {
            headingsIn.value = found.map((k) => k === 'holder_name' ? 'Full Name' : (k === 'email' ? 'Personal Email' : k.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()))).join(', ');
        }
    };

    const applyLayoutToCanvas = () => {
        const toggleMap = [
            ['show_brand', 'elBrandPreview'],
            ['show_header', 'certPreviewHeader'],
            ['show_subtitle', 'elSubtitlePreview'],
            ['show_holder_heading', 'dragHolderBox'],
            ['show_body', 'dragBodyBox'],
            ['show_signatory', 'elSigPreview'],
            ['show_qr', 'dragQrBox'],
        ];
        toggleMap.forEach(([k, elId]) => {
            const el = document.getElementById(elId);
            if (el) el.classList.toggle('d-none', !layoutCfg[k]);
        });
        const optWrap = document.getElementById('optionalHeaderSigWrap');
        if (optWrap) optWrap.classList.toggle('d-none', !layoutCfg.show_header && !layoutCfg.show_signatory);

        const frameW = frame ? frame.clientWidth : 680;
        const scale = frameW > 0 ? (frameW / 1122) : 0.62;

        const fontCssMap = {
            'DejaVu Sans': '"Plus Jakarta Sans", "DejaVu Sans", Arial, sans-serif',
            'DejaVu Serif': 'Georgia, "Times New Roman", serif',
            'Helvetica': 'Helvetica, Arial, sans-serif',
            'Times-Roman': '"Times New Roman", Times, serif',
            'Courier': '"Courier New", Courier, monospace',
        };

        if (dragBody && layoutCfg.body_box) {
            dragBody.style.left = layoutCfg.body_box.x + '%';
            dragBody.style.top = layoutCfg.body_box.y + '%';
            dragBody.style.width = layoutCfg.body_box.w + '%';
            dragBody.style.textAlign = layoutCfg.body_box.align || 'center';
            dragBody.style.fontFamily = fontCssMap[layoutCfg.body_box.font_family || 'DejaVu Sans'] || 'sans-serif';
            dragBody.style.fontSize = Math.max(8, Math.round((layoutCfg.body_box.font_size || 14) * scale)) + 'px';
            dragBody.style.lineHeight = layoutCfg.body_box.line_height || 1.55;
            dragBody.style.fontWeight = layoutCfg.body_box.font_weight || 'normal';
            dragBody.style.fontStyle = layoutCfg.body_box.font_style || 'normal';
        }
        if (dragHolder && layoutCfg.holder_box) {
            dragHolder.style.left = layoutCfg.holder_box.x + '%';
            dragHolder.style.top = layoutCfg.holder_box.y + '%';
            dragHolder.style.width = layoutCfg.holder_box.w + '%';
            dragHolder.style.textAlign = layoutCfg.holder_box.align || 'center';
            dragHolder.style.fontSize = Math.max(12, Math.round((layoutCfg.holder_box.font_size || 26) * scale)) + 'px';
        }
        if (dragQr && layoutCfg.qr_box) {
            const qrPx = Math.max(36, Math.round((layoutCfg.qr_box.size || 66) * scale));
            dragQr.style.left = layoutCfg.qr_box.x + '%';
            dragQr.style.top = layoutCfg.qr_box.y + '%';
            dragQr.style.width = (qrPx + 10) + 'px';
            const icon = document.getElementById('qrPreviewIcon');
            if (icon) icon.style.fontSize = Math.max(20, Math.round(qrPx * 0.68)) + 'px';
        }
        syncLayoutInput();
    };

    const updateCertPreview = () => {
        const pvH = document.getElementById('certPreviewHeader');
        const pvB = document.getElementById('certPreviewBody');
        const pvSN = document.getElementById('certPreviewSigName');
        const pvST = document.getElementById('certPreviewSigTitle');
        const classicBorder = document.getElementById('certClassicBorder');
        const classicInner = document.getElementById('certClassicInner');
        if (pvH && hIn) pvH.textContent = applyRepl(hIn.value, false);
        if (pvB && bIn) pvB.innerHTML = escapeHtmlCert(bIn.value).replace(/\{\{\s*([a-zA-Z0-9_ -]+)\s*\}\}/g, (m) => applyRepl(m, true)).replace(/\n/g, '<br>');
        if (pvSN && sNIn) pvSN.textContent = sNIn.value;
        if (pvST && sTIn) pvST.textContent = sTIn.value;
        if (pCol) {
            if (pvH) pvH.style.color = pCol.value;
            if (dragBody) dragBody.style.color = pCol.value;
            if (pvSN) pvSN.style.color = pCol.value;
            if (classicBorder) classicBorder.style.borderColor = pCol.value;
        }
        if (aCol) {
            if (dragHolder) dragHolder.style.color = aCol.value;
            if (classicInner) classicInner.style.borderColor = aCol.value;
        }
        applyLayoutToCanvas();
    };

    // Drag & Drop pointer handler for any element with [data-drag-target]
    const bindDraggable = (el) => {
        if (!el || !frame) return;
        const key = el.getAttribute('data-drag-target');
        el.addEventListener('pointerdown', (e) => {
            e.preventDefault();
            el.setPointerCapture?.(e.pointerId);
            const fRect = frame.getBoundingClientRect();
            const startX = e.clientX;
            const startY = e.clientY;
            const origX = Number(layoutCfg[key]?.x ?? 10);
            const origY = Number(layoutCfg[key]?.y ?? 40);

            const onMove = (mv) => {
                const dxPct = ((mv.clientX - startX) / fRect.width) * 100;
                const dyPct = ((mv.clientY - startY) / fRect.height) * 100;
                const maxX = key === 'qr_box' ? 93 : Math.max(5, 100 - (layoutCfg[key]?.w ?? 70));
                layoutCfg[key].x = Math.round(Math.max(0, Math.min(maxX, origX + dxPct)) * 10) / 10;
                layoutCfg[key].y = Math.round(Math.max(0, Math.min(90, origY + dyPct)) * 10) / 10;
                applyLayoutToCanvas();
            };
            const onUp = () => {
                window.removeEventListener('pointermove', onMove);
                window.removeEventListener('pointerup', onUp);
            };
            window.addEventListener('pointermove', onMove);
            window.addEventListener('pointerup', onUp);
        });
    };
    [dragBody, dragHolder, dragQr].forEach(bindDraggable);

    document.querySelectorAll('.op-layout-toggle').forEach((chk) => {
        chk.addEventListener('change', () => {
            const k = chk.getAttribute('data-key');
            if (k) {
                layoutCfg[k] = chk.checked;
                applyLayoutToCanvas();
            }
        });
    });

    const rngBodyFs = document.getElementById('rngBodyFs');
    const rngLineHeight = document.getElementById('rngLineHeight');
    const rngBodyW = document.getElementById('rngBodyW');
    const rngQrSize = document.getElementById('rngQrSize');
    const selBodyAlign = document.getElementById('selBodyAlign');
    const selFontFamily = document.getElementById('selFontFamily');
    const chkBodyBold = document.getElementById('chkBodyBold');
    const chkBodyItalic = document.getElementById('chkBodyItalic');
    const chkHighlightVars = document.getElementById('chkHighlightVars');

    rngBodyFs?.addEventListener('input', () => {
        layoutCfg.body_box.font_size = Number(rngBodyFs.value);
        document.getElementById('lblBodyFs').textContent = rngBodyFs.value;
        applyLayoutToCanvas();
    });
    rngLineHeight?.addEventListener('input', () => {
        layoutCfg.body_box.line_height = Number(rngLineHeight.value);
        document.getElementById('lblLineHeight').textContent = Number(rngLineHeight.value).toFixed(2);
        applyLayoutToCanvas();
    });
    rngBodyW?.addEventListener('input', () => {
        layoutCfg.body_box.w = Number(rngBodyW.value);
        document.getElementById('lblBodyW').textContent = rngBodyW.value;
        applyLayoutToCanvas();
    });
    rngQrSize?.addEventListener('input', () => {
        layoutCfg.qr_box.size = Number(rngQrSize.value);
        document.getElementById('lblQrSize').textContent = rngQrSize.value;
        applyLayoutToCanvas();
    });
    selBodyAlign?.addEventListener('change', () => {
        layoutCfg.body_box.align = selBodyAlign.value;
        applyLayoutToCanvas();
    });
    selFontFamily?.addEventListener('change', () => {
        layoutCfg.body_box.font_family = selFontFamily.value;
        applyLayoutToCanvas();
    });
    chkBodyBold?.addEventListener('change', () => {
        layoutCfg.body_box.font_weight = chkBodyBold.checked ? 'bold' : 'normal';
        applyLayoutToCanvas();
    });
    chkBodyItalic?.addEventListener('change', () => {
        layoutCfg.body_box.font_style = chkBodyItalic.checked ? 'italic' : 'normal';
        applyLayoutToCanvas();
    });
    chkHighlightVars?.addEventListener('change', () => {
        layoutCfg.body_box.highlight_vars = chkHighlightVars.checked;
        updateCertPreview();
    });

    document.getElementById('btnResetLayout')?.addEventListener('click', () => {
        const hasBg = Boolean(frame && frame.style.backgroundImage);
        layoutCfg.show_brand = !hasBg;
        layoutCfg.show_header = !hasBg;
        layoutCfg.show_subtitle = !hasBg;
        layoutCfg.show_holder_heading = !hasBg;
        layoutCfg.show_signatory = !hasBg;
        layoutCfg.show_body = true;
        layoutCfg.show_qr = true;
        layoutCfg.body_box = { x: hasBg ? 9 : 10, y: hasBg ? 47 : 48, w: hasBg ? 82 : 80, font_size: hasBg ? 14 : 15, line_height: 1.55, align: 'center' };
        layoutCfg.holder_box = { x: 15, y: hasBg ? 36 : 33, w: 70, font_size: hasBg ? 26 : 30, align: 'center' };
        layoutCfg.qr_box = { x: hasBg ? 87 : 83, y: hasBg ? 74 : 71, size: hasBg ? 66 : 84 };
        document.querySelectorAll('.op-layout-toggle').forEach((c) => {
            const k = c.getAttribute('data-key');
            if (k) c.checked = Boolean(layoutCfg[k]);
        });
        updateCertPreview();
    });

    bgFileIn?.addEventListener('change', () => {
        const file = bgFileIn.files && bgFileIn.files[0];
        if (!file || !frame) return;
        const reader = new FileReader();
        reader.onload = (ev) => {
            frame.style.backgroundImage = `url('${ev.target.result}')`;
            frame.style.backgroundSize = '100% 100%';
            frame.style.backgroundPosition = 'center';
            document.getElementById('certClassicBorder')?.classList.add('d-none');
            // Auto-hide duplicate headers/signatures when user uploads finished BG
            layoutCfg.show_brand = false;
            layoutCfg.show_header = false;
            layoutCfg.show_subtitle = false;
            layoutCfg.show_holder_heading = false;
            layoutCfg.show_signatory = false;
            layoutCfg.qr_box = { x: 87, y: 74, size: 66 };
            document.querySelectorAll('.op-layout-toggle').forEach((c) => {
                const k = c.getAttribute('data-key');
                if (k) c.checked = Boolean(layoutCfg[k]);
            });
            updateCertPreview();
        };
        reader.readAsDataURL(file);
    });

    chkRemoveBg?.addEventListener('change', () => {
        if (chkRemoveBg.checked && frame) {
            frame.style.backgroundImage = '';
            document.getElementById('certClassicBorder')?.classList.remove('d-none');
        }
    });

    txtFileIn?.addEventListener('change', () => {
        const f = txtFileIn.files && txtFileIn.files[0];
        if (!f || !bIn) return;
        const reader = new FileReader();
        reader.onload = (ev) => {
            bIn.value = String(ev.target.result || '').trim();
            updateCertPreview();
            syncDerivedHeadings();
        };
        reader.readAsText(f);
    });

    document.getElementById('btnCleanUnderscores')?.addEventListener('click', () => {
        if (!bIn) return;
        bIn.value = bIn.value
            .replace(/_{2,}\s*(\{\{[^}]+\}\})\s*_{2,}/g, ' $1 ')
            .replace(/_{2,}/g, ' ')
            .replace(/\s*_\s*/g, ' ')
            .replace(/[ \t]{2,}/g, ' ')
            .trim();
        updateCertPreview();
        syncDerivedHeadings();
    });

    [hIn, bIn, sNIn, sTIn, pCol, aCol].forEach((el) => el?.addEventListener('input', () => {
        updateCertPreview();
        syncDerivedHeadings();
    }));
    window.addEventListener('resize', applyLayoutToCanvas);
    updateCertPreview();

    document.querySelectorAll('.op-insert-design-ph').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!bIn) return;
            const ph = btn.getAttribute('data-ph') || '';
            const s = bIn.selectionStart || bIn.value.length;
            const e = bIn.selectionEnd || bIn.value.length;
            bIn.value = bIn.value.slice(0, s) + ph + bIn.value.slice(e);
            bIn.focus();
            updateCertPreview();
            syncDerivedHeadings();
        });
    });

    const mSubIn = document.getElementById('mailDraftSubject');
    const mBodIn = document.getElementById('mailDraftBody');
    const mSubOut = document.getElementById('mailPreviewSubject');
    const mBodOut = document.getElementById('mailPreviewBody');

    const updateMailPreview = () => {
        if (mSubOut && mSubIn) mSubOut.textContent = applyRepl(mSubIn.value);
        if (mBodOut && mBodIn) mBodOut.textContent = applyRepl(mBodIn.value);
    };
    mSubIn?.addEventListener('input', updateMailPreview);
    mBodIn?.addEventListener('input', updateMailPreview);
    updateMailPreview();

    document.querySelectorAll('.op-insert-placeholder').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!mBodIn) return;
            const ph = btn.getAttribute('data-ph') || '';
            const start = mBodIn.selectionStart || mBodIn.value.length;
            const end = mBodIn.selectionEnd || mBodIn.value.length;
            mBodIn.value = mBodIn.value.slice(0, start) + ph + mBodIn.value.slice(end);
            mBodIn.focus();
            updateMailPreview();
        });
    });
});
</script>
