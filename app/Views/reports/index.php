<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form method="get" class="d-flex flex-wrap gap-2">
        <input type="hidden" name="tab" value="<?= esc($activeTab) ?>">
        <select name="event_id" class="form-select form-select-sm" onchange="this.form.submit()">
            <?php foreach ($events as $ev): ?>
                <option value="<?= (int) $ev['id'] ?>" <?= $activeEventId == $ev['id'] ? 'selected' : '' ?>><?= esc($ev['title']) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if (! empty($formats)): ?>
            <select name="format_id" class="form-select form-select-sm" onchange="this.form.submit()">
                <?php foreach ($formats as $fmt): ?>
                    <option value="<?= (int) $fmt['id'] ?>" <?= $activeFormatId == $fmt['id'] ? 'selected' : '' ?>>Format: <?= esc($fmt['name']) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
    </form>

    <?php if ($activeEventId > 0 && has_any_permission(['reports.export_csv', 'reports.export_pdf'])): ?>
        <div class="d-flex flex-wrap gap-2">
            <?php if (has_permission('reports.export_pdf') && $activeFormatId > 0): ?>
                <a href="<?= base_url("reports/export-custom-pdf/{$activeEventId}?format_id={$activeFormatId}") ?>" class="btn btn-sm btn-danger fw-semibold"><i class="bi bi-file-earmark-pdf me-1"></i>Download Formatted Report PDF</a>
                <a href="<?= base_url("reports/export-custom-doc/{$activeEventId}?format_id={$activeFormatId}") ?>" class="btn btn-sm btn-outline-primary fw-semibold"><i class="bi bi-file-earmark-word me-1"></i>Word (.doc)</a>
            <?php endif; ?>
            <?php if (has_permission('reports.export_csv')): ?>
                <a href="<?= base_url("reports/export-csv/{$activeEventId}/winners") ?>" class="btn btn-sm btn-outline-success"><i class="bi bi-filetype-csv me-1"></i>Winners CSV</a>
                <a href="<?= base_url("reports/export-csv/{$activeEventId}/participants") ?>" class="btn btn-sm btn-outline-info"><i class="bi bi-filetype-csv me-1"></i>Participants CSV</a>
                <a href="<?= base_url("reports/export-csv/{$activeEventId}/core_tasks") ?>" class="btn btn-sm btn-outline-light"><i class="bi bi-filetype-csv me-1"></i>Core Timeliness CSV</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<ul class="nav nav-pills mb-4 gap-2">
    <?php
    $tabs = [
        'custom_format' => '<i class="bi bi-file-earmark-richtext me-1"></i>College Report Format, Photos &amp; Docs',
        'evaluations'   => 'Round Marks & Winners',
        'participants'  => 'College & Multi-Event Trace',
        'operations'    => 'Labs, Core SLA, Meetings, Certs & Passes',
        'expenses'      => 'Expenses & Audit Logs',
    ];
    foreach ($tabs as $tKey => $tLabel):
    ?>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === $tKey ? 'active' : 'border border-secondary text-light' ?>"
               href="<?= base_url('reports?event_id=' . $activeEventId . '&tab=' . $tKey . '&format_id=' . $activeFormatId) ?>">
                <?= $tLabel ?>
            </a>
        </li>
    <?php endforeach; ?>
</ul>

<?php if ($activeTab === 'custom_format'): ?>
    <div class="row g-4 mb-4">
        <div class="col-lg-5">
            <?php if (has_permission('reports.formats_manage')): ?>
                <div class="ds-card p-4 mb-3">
                    <h6 class="fw-bold mb-2"><i class="bi bi-upload me-2 text-primary"></i>Upload College Example Format (or Paste Outline)</h6>
                    <p class="small text-muted mb-2">Upload any college sample report (<code>.docx</code>, <code>.txt</code>, <code>.md</code>, <code>.html</code>, <code>.pdf</code>) or paste headings below — OUTPLAY matches your format &amp; generates future reports in this exact style.</p>
                    <form action="<?= base_url('reports/format/upload') ?>" method="post" enctype="multipart/form-data" class="row g-2">
                        <?= csrf_field() ?>
                        <input type="hidden" name="event_id" value="<?= $activeEventId ?>">
                        <div class="col-8">
                            <input type="text" name="format_name" class="form-control form-control-sm" placeholder="Format Name (e.g. TSEC IQAC 2026 Format)">
                        </div>
                        <div class="col-4">
                            <select name="orientation" class="form-select form-select-sm">
                                <option value="portrait" selected>Portrait</option>
                                <option value="landscape">Landscape</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <input type="file" name="example_file" class="form-control form-control-sm" accept=".txt,.md,.html,.htm,.docx,.pdf,.csv">
                        </div>
                        <div class="col-12">
                            <textarea name="example_text" rows="3" class="form-control form-control-sm" placeholder="Or paste your college report headings here:&#10;1. Event Overview&#10;2. Objective&#10;3. Core Committee Members&#10;4. Participation &amp; Winners&#10;5. Financial Summary&#10;6. Conclusion &amp; Outcomes"></textarea>
                        </div>
                        <div class="col-12">
                            <button class="btn btn-primary btn-sm w-100 fw-semibold">Analyze Example &amp; Build Format</button>
                        </div>
                    </form>
                </div>

                <?php if ($activeFormat): ?>
                    <div class="ds-card p-4">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h6 class="fw-bold mb-0"><i class="bi bi-sliders me-1"></i>Customize Format Layout</h6>
                            <?php if (($activeFormat['format_style'] ?? '') === 'custom_uploaded'): ?>
                                <form action="<?= base_url('reports/format/delete/' . $activeFormat['id']) ?>" method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="event_id" value="<?= $activeEventId ?>">
                                    <button class="btn btn-xs btn-outline-danger py-0 px-2 small" data-confirm="Delete this custom format?">Delete</button>
                                </form>
                            <?php endif; ?>
                        </div>
                        <form action="<?= base_url('reports/format/update/' . $activeFormat['id']) ?>" method="post" class="row g-2">
                            <?= csrf_field() ?>
                            <input type="hidden" name="event_id" value="<?= $activeEventId ?>">
                            <div class="col-8"><label class="form-label small fw-semibold">Format Name</label><input type="text" name="name" class="form-control form-control-sm" value="<?= esc($activeFormat['name']) ?>"></div>
                            <div class="col-4">
                                <label class="form-label small fw-semibold">Page</label>
                                <select name="orientation" class="form-select form-select-sm">
                                    <option value="portrait" <?= ($activeFormat['orientation'] ?? 'portrait') === 'portrait' ? 'selected' : '' ?>>Portrait</option>
                                    <option value="landscape" <?= ($activeFormat['orientation'] ?? 'portrait') === 'landscape' ? 'selected' : '' ?>>Landscape</option>
                                </select>
                            </div>
                            <div class="col-12"><label class="form-label small fw-semibold">Header HTML / Letterhead</label><textarea name="header_html" rows="3" class="form-control form-control-sm font-monospace"><?= esc($activeFormat['header_html'] ?? '') ?></textarea></div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold">Report Sections &amp; Data Blocks</label>
                                <textarea id="rptBodyTpl" name="body_template" rows="7" class="form-control form-control-sm font-monospace"><?= esc($activeFormat['body_template'] ?? '') ?></textarea>
                                <div class="d-flex flex-wrap gap-1 mt-1">
                                    <?php foreach (['{{event_overview}}', '{{event_objective}}', '{{core_committee_table}}', '{{core_tasks_summary}}', '{{participants_summary}}', '{{college_breakdown_table}}', '{{lab_allocations_table}}', '{{judge_panel_table}}', '{{winners_table}}', '{{event_photos_gallery}}', '{{supporting_documents}}', '{{attendance_summary}}', '{{certificates_summary}}', '{{expense_summary}}', '{{meetings_minutes}}', '{{event_outcomes}}'] as $dtok): ?>
                                        <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1 small op-insert-rpt-tok" data-tok="<?= esc($dtok) ?>"><?= esc($dtok) ?></button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="col-12"><label class="form-label small fw-semibold">Footer &amp; Signatures HTML</label><textarea name="footer_html" rows="2" class="form-control form-control-sm font-monospace"><?= esc($activeFormat['footer_html'] ?? '') ?></textarea></div>
                            <div class="col-12">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="set_default" value="1" id="chkRptDefault" <?= ! empty($activeFormat['is_default']) ? 'checked' : '' ?>>
                                    <label class="form-check-label small" for="chkRptDefault">Set as default college format</label>
                                </div>
                            </div>
                            <div class="col-12"><button class="btn btn-outline-primary btn-sm w-100 fw-semibold">Save Format Changes</button></div>
                        </form>
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <!-- PHOTO UPLOAD SECTION FOR REPORT -->
            <?php if ($activeEventId > 0): ?>
                <div class="ds-card p-4 mt-3">
                    <h6 class="fw-bold mb-2"><i class="bi bi-images me-2 text-success"></i>Event Photos Upload (For Report)</h6>
                    <p class="small text-muted mb-2">Upload inauguration, team, lab, prize distribution, or stage photographs — automatically embedded in both live preview &amp; multi-page PDF.</p>
                    <form action="<?= base_url('reports/media/upload-photos/' . $activeEventId) ?>" method="post" enctype="multipart/form-data" class="row g-2 mb-3">
                        <?= csrf_field() ?>
                        <input type="hidden" name="format_id" value="<?= $activeFormatId ?>">
                        <div class="col-6"><input type="text" name="photo_title" class="form-control form-control-sm" placeholder="Photo Title (e.g. Inauguration)"></div>
                        <div class="col-6"><input type="text" name="photo_caption" class="form-control form-control-sm" placeholder="Caption / Credit (optional)"></div>
                        <div class="col-8"><input type="file" name="photos[]" multiple class="form-control form-control-sm" accept="image/*" required></div>
                        <div class="col-4"><button class="btn btn-success btn-sm w-100 fw-semibold">Upload Photos</button></div>
                    </form>
                    <?php if (! empty($reportPhotos)): ?>
                        <div class="row g-2">
                            <?php foreach ($reportPhotos as $rp): ?>
                                <div class="col-6">
                                    <div class="rounded p-2 h-100" style="background:rgba(255,255,255,0.03);border:1px solid rgba(255,255,255,0.1);">
                                        <img src="<?= base_url(ltrim((string) $rp['file_path'], '/')) ?>" alt="<?= esc($rp['title']) ?>" class="w-100 rounded mb-1" style="height:82px;object-fit:cover;">
                                        <div class="d-flex justify-content-between align-items-center gap-1 small">
                                            <span class="text-truncate"><?= esc($rp['title']) ?></span>
                                            <form action="<?= base_url('reports/media/delete/' . $rp['id']) ?>" method="post" class="d-inline">
                                                <?= csrf_field() ?>
                                                <button class="btn btn-xs btn-outline-danger py-0 px-1 small"><i class="bi bi-trash"></i></button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- SUPPORTING DOCUMENTS UPLOAD SECTION FOR REPORT -->
                <div class="ds-card p-4 mt-3">
                    <h6 class="fw-bold mb-2"><i class="bi bi-file-earmark-arrow-up me-2 text-warning"></i>Documents &amp; Annexures Upload (For Report)</h6>
                    <p class="small text-muted mb-2">Attach brochures, permission letters, guest schedules, attendance sheets, or winner sheets (<code>.pdf</code>, <code>.docx</code>, <code>.xlsx</code>, <code>.csv</code>, <code>.txt</code>).</p>
                    <form action="<?= base_url('reports/media/upload-docs/' . $activeEventId) ?>" method="post" enctype="multipart/form-data" class="row g-2 mb-3">
                        <?= csrf_field() ?>
                        <input type="hidden" name="format_id" value="<?= $activeFormatId ?>">
                        <div class="col-6"><input type="text" name="doc_title" class="form-control form-control-sm" placeholder="Document Title (e.g. Principal Approval)"></div>
                        <div class="col-6"><input type="text" name="doc_note" class="form-control form-control-sm" placeholder="Ref No / Note (optional)"></div>
                        <div class="col-8"><input type="file" name="documents[]" multiple class="form-control form-control-sm" accept=".pdf,.doc,.docx,.txt,.csv,.xlsx,.xls,.png,.jpg,.jpeg" required></div>
                        <div class="col-4"><button class="btn btn-warning btn-sm w-100 fw-semibold text-dark">Upload Docs</button></div>
                    </form>
                    <?php if (! empty($reportDocuments)): ?>
                        <div class="table-responsive">
                            <table class="table table-ds table-sm mb-0 small">
                                <tbody>
                                    <?php foreach ($reportDocuments as $rd): ?>
                                        <tr>
                                            <td><strong><?= esc($rd['title']) ?></strong><div class="text-muted" style="font-size:0.72rem;"><?= esc($rd['original_name']) ?> (<?= (int) $rd['file_size_kb'] ?> KB)</div></td>
                                            <td class="text-end text-nowrap">
                                                <a href="<?= base_url('reports/media/download/' . $rd['id']) ?>" class="btn btn-xs btn-outline-info py-0 px-2 small"><i class="bi bi-download"></i></a>
                                                <form action="<?= base_url('reports/media/delete/' . $rd['id']) ?>" method="post" class="d-inline">
                                                    <?= csrf_field() ?>
                                                    <button class="btn btn-xs btn-outline-danger py-0 px-2 small"><i class="bi bi-trash"></i></button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="col-lg-7">
            <div class="ds-card p-4 mb-3">
                <h6 class="fw-bold mb-2"><i class="bi bi-pencil-square me-1 text-info"></i>Narrative Inputs for This Event Report</h6>
                <form method="get" action="<?= base_url('reports') ?>" class="row g-2">
                    <input type="hidden" name="event_id" value="<?= $activeEventId ?>">
                    <input type="hidden" name="format_id" value="<?= $activeFormatId ?>">
                    <input type="hidden" name="tab" value="custom_format">
                    <div class="col-md-4"><input type="text" name="objective" class="form-control form-control-sm" value="<?= esc($overrides['objective']) ?>" placeholder="Custom Objective (optional)"></div>
                    <div class="col-md-4"><input type="text" name="highlights" class="form-control form-control-sm" value="<?= esc($overrides['highlights']) ?>" placeholder="Chief Guest / Highlights (optional)"></div>
                    <div class="col-md-4"><input type="text" name="outcomes" class="form-control form-control-sm" value="<?= esc($overrides['outcomes']) ?>" placeholder="Outcomes / Remarks (optional)"></div>
                    <div class="col-12 d-flex flex-wrap gap-2 mt-2">
                        <button class="btn btn-sm btn-outline-primary">Refresh Report Preview</button>
                        <?php if ($activeEventId > 0 && $activeFormatId > 0 && has_permission('reports.export_pdf')): ?>
                            <a href="<?= base_url("reports/export-custom-pdf/{$activeEventId}?format_id={$activeFormatId}&objective=" . urlencode($overrides['objective']) . "&highlights=" . urlencode($overrides['highlights']) . "&outcomes=" . urlencode($overrides['outcomes'])) ?>" class="btn btn-sm btn-danger fw-semibold"><i class="bi bi-file-earmark-pdf me-1"></i>Download Full Multi-Page PDF</a>
                            <a href="<?= base_url("reports/export-custom-doc/{$activeEventId}?format_id={$activeFormatId}&objective=" . urlencode($overrides['objective']) . "&highlights=" . urlencode($overrides['highlights']) . "&outcomes=" . urlencode($overrides['outcomes'])) ?>" class="btn btn-sm btn-outline-light"><i class="bi bi-file-earmark-word me-1"></i>Download Editable .doc</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <div class="ds-card p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <h5 class="fw-bold mb-0"><i class="bi bi-file-text me-2 text-danger"></i>Full Multi-Section Report Preview</h5>
                    <?php if ($activeFormat): ?><span class="badge bg-secondary bg-opacity-25 text-light border border-secondary"><?= esc($activeFormat['name']) ?> (<?= strtoupper(esc($activeFormat['orientation'] ?? 'portrait')) ?> · All Sections)</span><?php endif; ?>
                </div>
                <style>
                    .rpt-preview-paper { background:#ffffff !important; color:#0f172a !important; padding:28px; border:1px solid #cbd5e1; border-radius:8px; font-size:0.86rem; line-height:1.55; overflow:visible !important; max-height:none !important; height:auto !important; }
                    .rpt-preview-paper h2, .rpt-preview-paper h3, .rpt-preview-paper h4 { color:#0f172a !important; font-family: Georgia, "DejaVu Sans", Arial, sans-serif !important; font-style:normal !important; text-transform:none !important; letter-spacing:0 !important; }
                    .rpt-preview-paper h2 { font-size:1.12rem; border-bottom:1.5px solid #0f172a; padding-bottom:4px; margin:16px 0 8px; }
                    .rpt-preview-paper h3 { font-size:0.98rem; border-left:3.5px solid #D9222A; padding:4px 9px; background:#f8fafc; margin:16px 0 8px; font-weight:700; }
                    .rpt-preview-paper p, .rpt-preview-paper td, .rpt-preview-paper th, .rpt-preview-paper div { color:#0f172a; }
                    .rpt-preview-paper .muted { color:#64748b !important; font-style:italic; }
                    .rpt-preview-paper .rpt-table { width:100%; border-collapse:collapse; margin:6px 0 14px; font-size:0.8rem; }
                    .rpt-preview-paper .rpt-table th, .rpt-preview-paper .rpt-table td { border:1px solid #cbd5e1; padding:5px 7px; text-align:left; }
                    .rpt-preview-paper .rpt-table th { background:#f1f5f9; font-weight:700; }
                    .rpt-preview-paper .rpt-photo-grid { width:100%; border-collapse:separate; border-spacing:8px; }
                    .rpt-preview-paper .rpt-photo-grid td { width:50%; vertical-align:top; }
                    .rpt-preview-paper .rpt-photo-card { border:1px solid #cbd5e1; border-radius:6px; padding:6px; background:#ffffff; text-align:center; }
                    .rpt-preview-paper .rpt-photo-card img { width:100%; max-height:190px; object-fit:cover; border-radius:4px; }
                    .rpt-preview-paper .rpt-photo-cap { font-size:0.75rem; color:#334155 !important; margin-top:4px; }
                    .rpt-preview-paper .rpt-doc-wrap { margin:10px 0 16px; }
                    .rpt-preview-paper .rpt-doc-box { border:1px solid #cbd5e1; border-radius:6px; padding:10px 12px; background:#f8fafc; font-size:0.8rem; line-height:1.5; color:#0f172a !important; }
                    .rpt-preview-paper .rpt-doc-page { border:1px solid #cbd5e1; border-radius:6px; padding:8px; background:#ffffff; margin:8px 0 14px; text-align:center; }
                    .rpt-preview-paper .rpt-doc-page img { width:100%; max-width:680px; height:auto; display:block; margin:0 auto; border:1px solid #e2e8f0; border-radius:4px; }
                    .rpt-preview-paper .rpt-doc-page-lbl { font-size:0.74rem; color:#475569 !important; margin-top:5px; font-weight:600; }
                </style>
                <?php if (! empty($compiledPreview['ok'])): ?>
                    <div class="rpt-preview-paper">
                        <?= $compiledPreview['header_html'] ?>
                        <?= $compiledPreview['body_html'] ?>
                        <?= $compiledPreview['footer_html'] ?>
                    </div>
                <?php else: ?>
                    <div class="text-center text-muted py-5">Select an event above to preview the formatted institutional report.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>

<?php elseif ($activeTab === 'evaluations'): ?>
    <div class="row g-4 mb-4">
        <div class="col-lg-7">
            <div class="ds-card p-4 h-100">
                <h5 class="fw-bold mb-3">Winners & Final Rankings (1st, 2nd, 3rd & All)</h5>
                <div class="table-responsive">
                    <table class="table table-ds table-sm mb-0">
                        <thead><tr><th>Rank</th><th>Project</th><th>Team / Lead</th><th>College</th><th>Score</th><th>Award</th></tr></thead>
                        <tbody>
                            <?php if (empty($winners)): ?>
                                <tr><td colspan="6" class="text-center text-muted py-4">Run automated calculation in Results to populate rankings.</td></tr>
                            <?php else: ?>
                                <?php foreach ($winners as $w): ?>
                                    <tr>
                                        <td><span class="badge bg-<?= $w['rank_position'] <= 3 ? 'warning text-dark' : 'light text-dark border' ?>">#<?= (int) $w['rank_position'] ?></span></td>
                                        <td class="small fw-semibold"><?= esc($w['project_title']) ?></td>
                                        <td class="small"><?= esc($w['team_name'] ?? $w['participant_name']) ?></td>
                                        <td class="small text-muted"><?= esc($w['college_name'] ?? '—') ?></td>
                                        <td class="fw-bold small"><?= esc($w['weighted_score']) ?> (<?= esc($w['percentage']) ?>%)</td>
                                        <td><span class="badge bg-primary-subtle text-primary"><?= esc($w['award_title']) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="ds-card p-4 h-100">
                <h5 class="fw-bold mb-3">Judge-Wise Evaluation Workload</h5>
                <div class="table-responsive">
                    <table class="table table-ds table-sm mb-0">
                        <thead><tr><th>Judge</th><th>Assigned</th><th>Completed</th><th>Avg Score</th></tr></thead>
                        <tbody>
                            <?php foreach ($judgeStats as $js): ?>
                                <tr>
                                    <td class="small fw-semibold"><?= esc($js['judge_name']) ?></td>
                                    <td><?= (int) $js['assigned_count'] ?></td>
                                    <td><?= (int) $js['completed_count'] ?></td>
                                    <td class="fw-bold small"><?= $js['avg_given'] !== null ? number_format((float) $js['avg_given'], 1) : '—' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <?php foreach ($rounds as $rd): ?>
        <div class="ds-card p-4 mb-3">
            <h6 class="fw-bold mb-3">Round <?= (int) $rd['round_number'] ?> Marks — <?= esc($rd['round_name']) ?></h6>
            <?php $rows = $roundMarks[(int) $rd['id']] ?? []; ?>
            <div class="table-responsive">
                <table class="table table-ds table-sm mb-0">
                    <thead><tr><th>Sub Code</th><th>Anon ID</th><th>Project</th><th>Team</th><th>Judge</th><th>Score</th></tr></thead>
                    <tbody>
                        <?php if (empty($rows)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-3">No scores submitted for this round yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($rows as $rm): ?>
                                <tr>
                                    <td><code><?= esc($rm['submission_code']) ?></code></td>
                                    <td><span class="badge bg-dark"><?= esc($rm['anonymous_eval_code']) ?></span></td>
                                    <td class="small fw-semibold"><?= esc($rm['project_title']) ?></td>
                                    <td class="small"><?= esc($rm['team_name'] ?? 'Individual') ?></td>
                                    <td class="small"><?= esc($rm['judge_name']) ?></td>
                                    <td class="fw-bold"><?= esc($rm['total_score']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endforeach; ?>

<?php elseif ($activeTab === 'participants'): ?>
    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="ds-card p-4 h-100">
                <h5 class="fw-bold mb-3">Participation by College</h5>
                <canvas id="collegeChart" height="200" class="mb-3"></canvas>
                <table class="table table-ds table-sm mb-0">
                    <thead><tr><th>College</th><th>Total Registered</th><th>Approved</th></tr></thead>
                    <tbody>
                        <?php foreach ($collegeStats as $cs): ?>
                            <tr>
                                <td class="small fw-semibold"><?= esc($cs['college_name']) ?></td>
                                <td><?= (int) $cs['total_participants'] ?></td>
                                <td><span class="badge bg-success-subtle text-success"><?= (int) $cs['approved_count'] ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="ds-card p-4 h-100">
                <h5 class="fw-bold mb-3">Multi-Event Participation Trace</h5>
                <div class="table-responsive">
                    <table class="table table-ds table-sm mb-0">
                        <thead><tr><th>Student</th><th>College</th><th>Events</th><th>History</th></tr></thead>
                        <tbody>
                            <?php foreach ($multiEventTrace as $mt): ?>
                                <tr>
                                    <td class="small fw-semibold"><?= esc($mt['student_name']) ?><div class="text-muted fw-normal"><?= esc($mt['email']) ?></div></td>
                                    <td class="small"><?= esc($mt['college_name'] ?? '—') ?></td>
                                    <td><span class="badge bg-primary"><?= (int) $mt['events_count'] ?></span></td>
                                    <td class="small text-muted"><?= esc($mt['event_list']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

<?php elseif ($activeTab === 'operations'): ?>
    <div class="row g-4 mb-4">
        <div class="col-lg-4">
            <div class="ds-card p-4 h-100">
                <h5 class="fw-bold mb-3">Laboratory Utilization</h5>
                <?php foreach ($labSummary as $ls): ?>
                    <div class="border rounded p-2 mb-2 small">
                        <div class="fw-bold"><?= esc($ls['lab_name']) ?> (<?= esc($ls['room_code']) ?>)</div>
                        <div class="text-muted"><?= (int) $ls['allocated_count'] ?> / <?= (int) $ls['total_capacity'] ?> seats allocated</div>
                    </div>
                <?php endforeach; ?>
                <?php if (empty($labSummary)): ?><p class="small text-muted">No lab allocations yet.</p><?php endif; ?>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="ds-card p-4 h-100">
                <h5 class="fw-bold mb-3">Certificates Summary</h5>
                <?php foreach ($certStats as $cs): ?>
                    <div class="d-flex justify-content-between small border-bottom py-1">
                        <span><?= esc(ucwords(str_replace('_', ' ', $cs['category']))) ?> (<?= esc($cs['status']) ?>)</span>
                        <strong><?= (int) $cs['total'] ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="ds-card p-4 h-100">
                <h5 class="fw-bold mb-3">Event Pass Check-In Stats</h5>
                <?php foreach ($passStats as $ps): ?>
                    <div class="d-flex justify-content-between small border-bottom py-1">
                        <span><?= esc(ucwords(str_replace('_', ' ', $ps['status']))) ?></span>
                        <strong><?= (int) $ps['total'] ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="ds-card p-4 h-100">
                <h5 class="fw-bold mb-3">Core Planning Timeliness &amp; Deadline SLA</h5>
                <?php $cs = $coreStats['summary'] ?? ['total' => 0, 'completed' => 0, 'on_time' => 0, 'late' => 0, 'overdue' => 0]; ?>
                <div class="small mb-2">Total Tasks: <strong><?= (int) $cs['total'] ?></strong> · Completed: <strong class="text-success"><?= (int) $cs['completed'] ?></strong> · On Time: <strong><?= (int) $cs['on_time'] ?></strong> · Overdue: <strong class="text-danger"><?= (int) $cs['overdue'] ?></strong></div>
                <?php foreach (($coreStats['scoreboard'] ?? []) as $sb): ?>
                    <div class="d-flex justify-content-between small border-bottom py-1">
                        <span><strong><?= esc($sb['name']) ?></strong> (<?= esc($sb['post']) ?>)</span>
                        <span class="badge bg-<?= $sb['on_time_pct'] >= 80 ? 'success' : 'warning text-dark' ?>"><?= (int) $sb['on_time_pct'] ?>% on time</span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="ds-card p-4 h-100">
                <h5 class="fw-bold mb-3">Online Meet Sessions &amp; Attendance (<?= count($meetings ?? []) ?>)</h5>
                <?php foreach (($meetings ?? []) as $mt): ?>
                    <div class="d-flex justify-content-between small border-bottom py-1">
                        <span><strong><?= esc($mt['title']) ?></strong> (<?= esc(ucfirst((string) $mt['audience'])) ?>)</span>
                        <span><?= (int) $mt['attendee_count'] ?> attendees</span>
                    </div>
                <?php endforeach; ?>
                <?php if (empty($meetings)): ?><p class="small text-muted mb-0">No online meetings logged for this event.</p><?php endif; ?>
            </div>
        </div>
    </div>

    <div class="ds-card p-4">
        <h5 class="fw-bold mb-3">Verified Event Attendance Check-Ins (<?= count($attendanceRows) ?>)</h5>
        <table class="table table-ds table-sm mb-0">
            <thead><tr><th>Pass ID</th><th>Participant</th><th>College</th><th>Team</th><th>Method</th><th>Timestamp</th></tr></thead>
            <tbody>
                <?php foreach ($attendanceRows as $ar): ?>
                    <tr>
                        <td><code><?= esc($ar['pass_uid']) ?></code></td>
                        <td class="small fw-semibold"><?= esc($ar['holder_name']) ?></td>
                        <td class="small"><?= esc($ar['college_name']) ?></td>
                        <td class="small"><?= esc($ar['team_name'] ?? 'Individual') ?></td>
                        <td><span class="badge bg-light text-dark border"><?= esc($ar['verification_method']) ?></span></td>
                        <td class="small text-muted text-nowrap"><?= format_ist($ar['checked_in_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php else: ?>
    <div class="row g-4">
        <div class="col-lg-6">
            <div class="ds-card p-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold mb-0">Event Expense Summary</h5>
                    <a href="<?= base_url('expenses/export-pdf/' . $activeEventId) ?>" class="btn btn-sm btn-outline-danger">Export PDF</a>
                </div>
                <table class="table table-ds table-sm mb-0">
                    <thead><tr><th>Category</th><th>Entries</th><th>Total (INR)</th></tr></thead>
                    <tbody>
                        <?php foreach ($expenseSummary as $es): ?>
                            <tr>
                                <td class="small fw-semibold"><?= esc($es['category_name']) ?></td>
                                <td><?= (int) $es['entries'] ?></td>
                                <td class="fw-bold"><?= format_money($es['total_amount']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="ds-card p-4 h-100">
                <h5 class="fw-bold mb-3">Result Modification Audit Report</h5>
                <table class="table table-ds table-sm mb-0">
                    <thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Reason</th></tr></thead>
                    <tbody>
                        <?php foreach ($auditSummary as $au): ?>
                            <tr>
                                <td class="small text-muted text-nowrap"><?= format_ist($au['created_at']) ?></td>
                                <td class="small fw-semibold"><?= esc($au['actor_name']) ?></td>
                                <td><span class="badge bg-light text-dark border"><?= esc($au['change_type']) ?></span></td>
                                <td class="small"><?= esc($au['reason']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ($activeTab === 'participants' && ! empty($collegeStats)): ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const rows = <?= json_encode($collegeStats) ?>;
    new Chart(document.getElementById('collegeChart'), {
        type: 'bar',
        data: {
            labels: rows.map(r => r.college_name),
            datasets: [{ label: 'Participants', data: rows.map(r => parseInt(r.total_participants, 10)), backgroundColor: '#8B5CF6', borderRadius: 6 }]
        },
        options: { plugins: { legend: { display: false } } }
    });
});
</script>
<?php endif; ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const rptBody = document.getElementById('rptBodyTpl');
    document.querySelectorAll('.op-insert-rpt-tok').forEach(btn => {
        btn.addEventListener('click', () => {
            if (!rptBody) return;
            const tok = btn.dataset.tok || '';
            const s = rptBody.selectionStart ?? rptBody.value.length;
            const e = rptBody.selectionEnd ?? rptBody.value.length;
            rptBody.value = rptBody.value.slice(0, s) + tok + rptBody.value.slice(e);
            rptBody.focus();
        });
    });
});
</script>
