<?php
$returnPath = 'teacher/workflow' . ($activeEventId > 0 ? '?event_id=' . (int) $activeEventId : '');
?>

<!-- ========================================================================= -->
<!-- HEADER BAR: EVENT SELECTOR & QUICK LIFECYCLE SHORTCUTS                    -->
<!-- ========================================================================= -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <form method="get" action="<?= base_url('teacher/workflow') ?>" class="d-flex flex-wrap align-items-center gap-2">
        <label for="wfEventSelect" class="small fw-bold text-muted mb-0">Event Pipeline:</label>
        <select id="wfEventSelect" name="event_id" class="form-select form-select-sm w-auto fw-semibold" onchange="this.form.submit()">
            <?php if (empty($events)): ?>
                <option value="0">No active events found</option>
            <?php else: ?>
                <?php foreach ($events as $ev): ?>
                    <option value="<?= (int) $ev['id'] ?>" <?= (int) $activeEventId === (int) $ev['id'] ? 'selected' : '' ?>>
                        <?= esc($ev['title']) ?> (<?= esc(ucwords(str_replace('_', ' ', (string) $ev['status']))) ?>)
                    </option>
                <?php endforeach; ?>
            <?php endif; ?>
        </select>
        <?php if ($activeEvent): ?>
            <?= status_badge($activeEvent['status']) ?>
        <?php endif; ?>
    </form>

    <div class="d-flex flex-wrap gap-2">
        <?php if (has_permission('events.create')): ?>
            <a href="<?= base_url('teacher/events/create') ?>" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg me-1"></i>New Event</a>
        <?php endif; ?>
        <?php if ($activeEvent): ?>
            <a href="<?= base_url('teacher/events/manage/' . $activeEventId) ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-sliders me-1"></i>Event Settings</a>
        <?php endif; ?>
        <a href="<?= base_url('verify-certificate') ?>" target="_blank" class="btn btn-sm btn-outline-dark"><i class="bi bi-patch-check me-1"></i>Public Verify</a>
    </div>
</div>

<?php if (! $activeEvent): ?>
    <div class="ds-card p-5 text-center">
        <i class="bi bi-diagram-3 fs-1 text-primary d-block mb-2"></i>
        <h5 class="fw-bold">No Events Ready Yet</h5>
        <p class="small text-muted mb-3">Create your first event to start the guided registration-to-certificates pipeline.</p>
        <?php if (has_permission('events.create')): ?>
            <a href="<?= base_url('teacher/events/create') ?>" class="btn btn-primary btn-sm">Create Event</a>
        <?php endif; ?>
    </div>
<?php else: ?>

<!-- ========================================================================= -->
<!-- 7-STAGE REAL-TIME PIPELINE PROGRESS STEPPER                               -->
<!-- ========================================================================= -->
<?php
$stages = [
    [
        'num'   => '01',
        'href'  => '#stage-setup',
        'title' => 'Event & Rubrics',
        'stat'  => $metrics['rounds_total'] . ' Rounds · ' . $metrics['rounds_with_rubric'] . ' Rubric',
        'state' => $metrics['rounds_total'] > 0 && $metrics['rounds_with_rubric'] === $metrics['rounds_total'] ? 'done' : 'active',
    ],
    [
        'num'   => '02',
        'href'  => '#stage-registrations',
        'title' => 'Registrations & KYC',
        'stat'  => $metrics['reg_approved'] . '/' . $metrics['reg_total'] . ' Approved',
        'state' => $metrics['reg_approved'] > 0 && $metrics['reg_pending_kyc'] === 0 ? 'done' : ($metrics['reg_total'] > 0 ? 'active' : 'pending'),
    ],
    [
        'num'   => '03',
        'href'  => '#stage-labs',
        'title' => 'Passes & 3D Labs',
        'stat'  => $metrics['passes_issued'] . ' Passes · ' . $metrics['lab_seats'] . ' Seats',
        'state' => $metrics['passes_issued'] > 0 ? 'done' : 'pending',
    ],
    [
        'num'   => '04',
        'href'  => '#stage-submissions',
        'title' => 'Project Submissions',
        'stat'  => $metrics['submissions_total'] . ' Submitted',
        'state' => $metrics['submissions_total'] > 0 && $metrics['dup_pending'] === 0 ? 'done' : ($metrics['submissions_total'] > 0 ? 'active' : 'pending'),
    ],
    [
        'num'   => '05',
        'href'  => '#stage-assign',
        'title' => 'Assign to Judges',
        'stat'  => $metrics['subs_assigned'] . '/' . $metrics['submissions_total'] . ' Assigned',
        'state' => $metrics['submissions_total'] > 0 && $metrics['subs_assigned'] >= $metrics['submissions_total'] ? 'done' : ($metrics['submissions_total'] > 0 ? 'active' : 'pending'),
    ],
    [
        'num'   => '06',
        'href'  => '#stage-results',
        'title' => 'Review & Publish Results',
        'stat'  => $metrics['eval_done'] . '/' . $metrics['eval_total'] . ' Scored',
        'state' => $metrics['results_published'] ? 'done' : ($metrics['eval_total'] > 0 ? 'active' : 'pending'),
    ],
    [
        'num'   => '07',
        'href'  => '#stage-certificates',
        'title' => 'Issue Certificates',
        'stat'  => $metrics['certs_total'] . ' Issued (' . $metrics['certs_winners'] . ' Win)',
        'state' => $metrics['certs_total'] > 0 && $metrics['results_published'] ? 'done' : ($metrics['results_published'] ? 'active' : 'pending'),
    ],
];
?>
<div class="ds-card p-3 mb-4">
    <div class="row g-2">
        <?php foreach ($stages as $st): ?>
            <?php
            $cls = match ($st['state']) {
                'done'   => 'border-success bg-success-subtle text-success-emphasis',
                'active' => 'border-primary bg-primary-subtle text-primary-emphasis',
                default  => 'border bg-light text-muted',
            };
            ?>
            <div class="col-6 col-md-4 col-xl">
                <a href="<?= $st['href'] ?>" class="d-block text-decoration-none rounded-3 p-2 border h-100 <?= $cls ?>">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="font-monospace fw-bold" style="font-size:0.72rem;">STEP <?= $st['num'] ?></span>
                        <?php if ($st['state'] === 'done'): ?>
                            <i class="bi bi-check-circle-fill text-success"></i>
                        <?php elseif ($st['state'] === 'active'): ?>
                            <i class="bi bi-arrow-right-circle-fill text-primary"></i>
                        <?php else: ?>
                            <i class="bi bi-circle text-secondary"></i>
                        <?php endif; ?>
                    </div>
                    <div class="fw-bold small lh-sm text-dark"><?= esc($st['title']) ?></div>
                    <div style="font-size:0.72rem;" class="mt-1 opacity-75"><?= esc($st['stat']) ?></div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- ========================================================================= -->
<!-- STEP 1: EVENT LIFECYCLE STATUS & ROUNDS / RUBRIC ATTACHMENT               -->
<!-- ========================================================================= -->
<div id="stage-setup" class="ds-card p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <span class="badge bg-dark font-monospace me-1">STEP 01</span>
            <h5 class="fw-bold d-inline align-middle mb-0">Event Lifecycle Status, Rounds &amp; Evaluation Rubrics</h5>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if (has_permission('events.status')): ?>
                <form action="<?= base_url('teacher/events/status/' . $activeEventId) ?>" method="post" class="d-flex gap-1 align-items-center">
                    <?= csrf_field() ?>
                    <input type="hidden" name="return_to" value="<?= esc($returnPath) ?>">
                    <select name="status" class="form-select form-select-sm w-auto">
                        <?php foreach (['draft', 'upcoming', 'registration_open', 'registration_closed', 'ongoing', 'evaluation', 'results_published', 'completed', 'cancelled'] as $est): ?>
                            <option value="<?= $est ?>" <?= $activeEvent['status'] === $est ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $est)) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-sm btn-dark">Set Status</button>
                </form>
            <?php endif; ?>
            <a href="<?= base_url('teacher/events/manage/' . $activeEventId) ?>" class="btn btn-sm btn-outline-primary">Configure Rounds</a>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-ds table-sm align-middle mb-0">
            <thead><tr><th>Round</th><th>Submission Deadline (IST)</th><th>Required Judges</th><th>Scoring Rubric</th><th>Round Status</th></tr></thead>
            <tbody>
                <?php if (empty($rounds)): ?>
                    <tr><td colspan="5" class="text-center text-muted py-3">No evaluation rounds configured yet. Add rounds in Event Settings.</td></tr>
                <?php else: ?>
                    <?php foreach ($rounds as $rd): ?>
                        <tr>
                            <td class="small fw-semibold">
                                <span class="badge bg-dark me-1">R<?= (int) $rd['round_number'] ?></span><?= esc($rd['round_name']) ?>
                                <?= $rd['is_final_round'] ? ' <span class="badge bg-warning text-dark">Final</span>' : '' ?>
                            </td>
                            <td class="small"><?= $rd['submission_deadline'] ? format_ist($rd['submission_deadline'], 'd M Y, h:i A') : 'Open' ?></td>
                            <td class="small"><?= (int) $rd['judges_required'] ?> Judge(s) &middot; Max <?= esc($rd['max_marks']) ?> pts</td>
                            <td class="small">
                                <?php if (! empty($rd['rubric_title'])): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-check2 me-1"></i><?= esc($rd['rubric_title']) ?></span>
                                <?php else: ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis">Fallback Template Active</span>
                                <?php endif; ?>
                            </td>
                            <td><?= status_badge($rd['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ========================================================================= -->
<!-- STEP 2 & STEP 3: REGISTRATIONS / KYC APPROVAL + GATE PASSES & 3D LABS     -->
<!-- ========================================================================= -->
<div class="row g-4 mb-4">
    <div id="stage-registrations" class="col-lg-8">
        <div class="ds-card p-4 h-100">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <span class="badge bg-dark font-monospace me-1">STEP 02</span>
                    <h5 class="fw-bold d-inline align-middle mb-0">Participant Registrations &amp; KYC Approval</h5>
                    <div class="small text-muted">Approving KYC automatically activates team participation and generates a QR Event Pass.</div>
                </div>
                <a href="<?= base_url('teacher/participants?event_id=' . $activeEventId) ?>" class="btn btn-sm btn-outline-primary">Full List</a>
            </div>

            <div class="table-responsive">
                <table class="table table-ds table-sm align-middle mb-0">
                    <thead><tr><th>Participant</th><th>Team &amp; Code</th><th>College ID</th><th>KYC / Reg Status</th><th class="text-end">Action</th></tr></thead>
                    <tbody>
                        <?php if (empty($registrations)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">No participant registrations for this event yet.</td></tr>
                        <?php else: ?>
                            <?php foreach (array_slice($registrations, 0, 10) as $rg): ?>
                                <tr>
                                    <td class="small">
                                        <div class="fw-semibold"><?= esc($rg['student_name']) ?></div>
                                        <div class="text-muted"><?= esc($rg['college_name'] ?? '—') ?> &middot; <code><?= esc($rg['registration_code']) ?></code></div>
                                    </td>
                                    <td class="small">
                                        <?= esc($rg['team_name'] ?? 'Individual') ?>
                                        <?= $rg['team_code'] ? '<div class="text-muted"><code>' . esc($rg['team_code']) . '</code></div>' : '' ?>
                                    </td>
                                    <td class="small">
                                        <?php if (! empty($rg['kyc_id'])): ?>
                                            <code><?= esc($rg['college_id_number']) ?></code>
                                            <a href="<?= base_url('teacher/kyc/file/' . $rg['kyc_id']) ?>" target="_blank" class="ms-1 text-decoration-none"><i class="bi bi-eye"></i></a>
                                        <?php else: ?>
                                            <span class="text-muted">Not uploaded</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small">
                                        KYC: <?= status_badge($rg['kyc_status']) ?>
                                        Reg: <?= status_badge($rg['approval_status']) ?>
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <?php if ($rg['approval_status'] !== 'approved' && has_permission('participants.approve')): ?>
                                            <form action="<?= base_url('teacher/participants/approve/' . $rg['id']) ?>" method="post" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="return_to" value="<?= esc($returnPath) ?>">
                                                <button class="btn btn-sm btn-success">Approve &amp; Issue Pass</button>
                                            </form>
                                        <?php elseif ($rg['approval_status'] === 'approved'): ?>
                                            <span class="badge bg-success-subtle text-success"><i class="bi bi-qr-code me-1"></i>Pass Active</span>
                                        <?php endif; ?>
                                        <?php if ($rg['approval_status'] === 'pending' && has_permission('participants.reject')): ?>
                                            <form action="<?= base_url('teacher/participants/reject/' . $rg['id']) ?>" method="post" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="return_to" value="<?= esc($returnPath) ?>">
                                                <input type="hidden" name="reason" value="Invalid or unclear College ID card">
                                                <button class="btn btn-sm btn-outline-danger" data-confirm="Reject this registration?">Reject</button>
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

    <div id="stage-labs" class="col-lg-4">
        <div class="ds-card p-4 h-100 d-flex flex-column justify-content-between">
            <div>
                <span class="badge bg-dark font-monospace me-1">STEP 03</span>
                <h5 class="fw-bold d-inline align-middle">Event Passes &amp; 3D Labs</h5>
                <p class="small text-muted mt-1">Manage event-day QR gate verification and workstation seating allocations.</p>

                <div class="row g-2 text-center my-3">
                    <div class="col-4"><div class="p-2 rounded bg-light"><div class="h4 fw-bold mb-0"><?= (int) $metrics['passes_issued'] ?></div><div class="small text-muted">Passes</div></div></div>
                    <div class="col-4"><div class="p-2 rounded bg-light"><div class="h4 fw-bold mb-0"><?= (int) $metrics['checkins_done'] ?></div><div class="small text-muted">Check-Ins</div></div></div>
                    <div class="col-4"><div class="p-2 rounded bg-light"><div class="h4 fw-bold mb-0"><?= (int) $metrics['lab_seats'] ?></div><div class="small text-muted">Lab Seats</div></div></div>
                </div>
            </div>

            <div class="d-grid gap-2">
                <?php if (has_permission('labs.view')): ?>
                    <a href="<?= base_url('laboratories') ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pc-display me-1"></i>Allocate 3D Lab Seats</a>
                <?php endif; ?>
                <?php if (has_permission('passes.scanner_view')): ?>
                    <a href="<?= base_url('passes/scanner') ?>" class="btn btn-sm btn-outline-dark"><i class="bi bi-qr-code-scan me-1"></i>Open Event-Day QR Scanner</a>
                <?php endif; ?>
                <?php if (has_permission('passes.checkins_view')): ?>
                    <a href="<?= base_url('passes/checkins') ?>" class="btn btn-sm btn-light border"><i class="bi bi-list-check me-1"></i>Gate Check-In Log</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- STEP 4 & STEP 5: SUBMISSIONS REVIEW -> PRESIDENT/COORDINATOR JUDGE ASSIGN -->
<!-- ========================================================================= -->
<div id="stage-submissions" class="ds-card p-4 mb-4">
    <div id="stage-assign" class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <span class="badge bg-primary font-monospace me-1">STEP 04 &rarr; STEP 05</span>
            <h5 class="fw-bold d-inline align-middle mb-0">Submitted Projects &amp; President Judge Assignment</h5>
            <div class="small text-muted">
                Inspect submitted repositories &amp; documents, resolve duplicates, and assign each project to blind Judges (participant identities stay strictly masked on Judge screens).
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if (has_permission('judges.create')): ?>
                <button type="button" class="btn btn-sm btn-dark" data-bs-toggle="modal" data-bs-target="#wfAddJudgeModal">
                    <i class="bi bi-person-plus me-1"></i>Create Judge
                </button>
            <?php endif; ?>
            <a href="<?= base_url('teacher/submissions?event_id=' . $activeEventId) ?>" class="btn btn-sm btn-outline-secondary">Full Integrity Console</a>
        </div>
    </div>

    <?php if (has_permission('judges.auto_assign') && ! empty($rounds)): ?>
        <form action="<?= base_url('teacher/judges/auto-assign') ?>" method="post" class="row g-2 align-items-center bg-light border rounded-3 p-2 px-3 mb-3">
            <?= csrf_field() ?>
            <input type="hidden" name="return_to" value="<?= esc($returnPath) ?>">
            <div class="col-md-5 small fw-semibold"><i class="bi bi-magic text-primary me-1"></i>Batch Auto-Assign Unassigned Submissions by Round (with COI Guard):</div>
            <div class="col-md-4">
                <select name="round_id" class="form-select form-select-sm" required>
                    <?php foreach ($rounds as $rd): ?>
                        <option value="<?= (int) $rd['id'] ?>">R<?= (int) $rd['round_number'] ?>: <?= esc($rd['round_name']) ?> (<?= (int) $rd['judges_required'] ?> judges)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <button class="btn btn-sm btn-outline-primary w-100"><i class="bi bi-people-fill me-1"></i>Auto-Assign Round Judges</button>
            </div>
        </form>
    <?php endif; ?>

    <?php if ($metrics['dup_pending'] > 0): ?>
        <div class="alert alert-warning py-2 small d-flex justify-content-between align-items-center">
            <span><i class="bi bi-exclamation-triangle-fill me-2"></i><strong><?= (int) $metrics['dup_pending'] ?></strong> duplicate detection warning(s) require manual review before result publication.</span>
            <a href="<?= base_url('teacher/submissions?event_id=' . $activeEventId) ?>" class="btn btn-sm btn-warning">Review Duplicates</a>
        </div>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="table table-ds align-middle mb-0">
            <thead>
                <tr>
                    <th>Submission / Blind ID</th>
                    <th>Project &amp; Submitter</th>
                    <th>Repo &amp; Docs</th>
                    <th>Assigned Judges &amp; Review Progress</th>
                    <th style="min-width:250px;">Assign Submission to Judge</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($submissions)): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">No participant projects submitted for this event yet. Once students submit under Submissions, they appear here ready for Judge assignment.</td></tr>
                <?php else: ?>
                    <?php foreach ($submissions as $s): ?>
                        <?php
                        $sid      = (int) $s['id'];
                        $assigned = $assignmentsBySubmission[$sid] ?? [];
                        $assignedJudgeIds = array_column($assigned, 'judge_user_id');
                        $subCoi   = $coiMap[$sid] ?? [];
                        ?>
                        <tr>
                            <td class="small">
                                <div><code><?= esc($s['submission_code']) ?></code></div>
                                <span class="badge bg-dark font-monospace"><?= esc($s['anonymous_eval_code']) ?></span>
                                <div class="mt-1"><?= status_badge($s['status']) ?></div>
                            </td>
                            <td class="small">
                                <div class="fw-bold"><?= esc($s['project_title']) ?></div>
                                <div class="text-muted">
                                    <?= esc($s['team_name'] ?? $s['submitter_name']) ?>
                                    <?= ! empty($s['college_name']) ? ' &middot; ' . esc($s['college_name']) : '' ?>
                                </div>
                                <div class="text-muted"><?= esc($s['round_name']) ?> (v<?= (int) $s['current_version'] ?>)</div>
                            </td>
                            <td class="small">
                                <a href="<?= esc($s['github_repo_url']) ?>" target="_blank" rel="noopener" class="text-decoration-none"><i class="bi bi-git me-1"></i>GitHub Repo</a>
                                <?php foreach (($filesMap[$sid] ?? []) as $f): ?>
                                    <div><a href="<?= base_url('teacher/submissions/file/' . $f['id']) ?>" class="text-decoration-none"><i class="bi bi-download me-1"></i><?= esc(mb_strimwidth($f['original_filename'], 0, 24, '...')) ?></a></div>
                                <?php endforeach; ?>
                            </td>
                            <td class="small">
                                <?php if (empty($assigned)): ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis">Awaiting Judge Assignment</span>
                                <?php else: ?>
                                    <div class="d-flex flex-column gap-1">
                                        <?php foreach ($assigned as $as): ?>
                                            <div class="d-flex align-items-center justify-content-between gap-2 bg-light border rounded px-2 py-1">
                                                <div>
                                                    <strong><?= esc($as['judge_name']) ?></strong>
                                                    <?= status_badge($as['assignment_status']) ?>
                                                    <?php if ($as['total_score'] !== null): ?>
                                                        <span class="badge bg-primary-subtle text-primary ms-1"><?= esc($as['total_score']) ?>/<?= esc($as['max_marks']) ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if ($as['assignment_status'] !== 'submitted' && has_permission('judges.assign')): ?>
                                                    <form action="<?= base_url('teacher/judges/unassign/' . $as['id']) ?>" method="post" class="d-inline">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="return_to" value="<?= esc($returnPath) ?>">
                                                        <button class="btn btn-link btn-sm text-danger p-0" title="Remove pending assignment" data-confirm="Unassign this judge before evaluation?"><i class="bi bi-x-circle"></i></button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (has_permission('judges.assign')): ?>
                                    <?php if (empty($judges)): ?>
                                        <span class="small text-muted">Create a judge account first.</span>
                                    <?php else: ?>
                                        <form action="<?= base_url('teacher/judges/assign') ?>" method="post" class="d-flex flex-column gap-1">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="submission_id" value="<?= $sid ?>">
                                            <input type="hidden" name="return_to" value="<?= esc($returnPath) ?>">
                                            <div class="input-group input-group-sm">
                                                <select name="judge_user_id" class="form-select form-select-sm" required>
                                                    <option value="">Assign Judge...</option>
                                                    <?php foreach ($judges as $j): ?>
                                                        <?php
                                                        $jid       = (int) $j['id'];
                                                        $isAlready = in_array($jid, array_map('intval', $assignedJudgeIds), true);
                                                        $hasCoi    = isset($subCoi[$jid]);
                                                        ?>
                                                        <option value="<?= $jid ?>" <?= $isAlready ? 'disabled' : '' ?>>
                                                            <?= esc($j['name']) ?><?= $isAlready ? ' (Assigned)' : ($hasCoi ? ' [Same College COI]' : '') ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <button class="btn btn-primary">Assign</button>
                                            </div>
                                            <?php if ($subCoi !== []): ?>
                                                <label class="form-check small text-muted mb-0" style="font-size:0.72rem;">
                                                    <input type="checkbox" class="form-check-input" name="force_coi" value="1"> Override same-college COI if verified
                                                </label>
                                            <?php endif; ?>
                                        </form>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ========================================================================= -->
<!-- STEP 6 & STEP 7: RESULT CALCULATION / PUBLISH -> DIGITAL CERTIFICATES     -->
<!-- ========================================================================= -->
<div class="row g-4">
    <div id="stage-results" class="col-lg-6">
        <div class="ds-card p-4 h-100">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <span class="badge bg-dark font-monospace me-1">STEP 06</span>
                    <h5 class="fw-bold d-inline align-middle mb-0">Evaluation Progress &amp; Official Results</h5>
                </div>
                <a href="<?= base_url('teacher/results?event_id=' . $activeEventId) ?>" class="btn btn-sm btn-outline-secondary">Audit Console</a>
            </div>

            <?php $evalPct = $metrics['eval_total'] > 0 ? round(($metrics['eval_done'] / $metrics['eval_total']) * 100, 1) : 0; ?>
            <div class="d-flex justify-content-between small fw-semibold mb-1">
                <span>Locked Judge Reviews</span>
                <span><?= (int) $metrics['eval_done'] ?> / <?= (int) $metrics['eval_total'] ?> (<?= $evalPct ?>%)</span>
            </div>
            <div class="progress mb-3" style="height:8px;"><div class="progress-bar bg-primary" style="width:<?= $evalPct ?>%"></div></div>

            <?php if ($metrics['eval_pending'] > 0): ?>
                <div class="alert alert-info py-2 small">
                    <i class="bi bi-hourglass-split me-1"></i><strong><?= (int) $metrics['eval_pending'] ?></strong> assigned judge evaluation(s) are still pending or in draft. Wait for judges to lock reviews before publishing official results.
                </div>
            <?php endif; ?>

            <div class="d-flex flex-wrap gap-2 mb-3">
                <?php if (has_permission('results.calculate')): ?>
                    <form action="<?= base_url('teacher/results/calculate/' . $activeEventId) ?>" method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="return_to" value="<?= esc($returnPath) ?>">
                        <button class="btn btn-sm btn-primary"><i class="bi bi-calculator me-1"></i>Calculate Marks</button>
                    </form>
                <?php endif; ?>
                <?php if (has_permission('results.publish') && ! empty($calculations)): ?>
                    <form action="<?= base_url('teacher/results/publish/' . $activeEventId) ?>" method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="return_to" value="<?= esc($returnPath) ?>">
                        <button class="btn btn-sm btn-success" data-confirm="Approve rankings and reveal results to participants?">
                            <i class="bi bi-megaphone-fill me-1"></i><?= $metrics['results_published'] ? 'Re-Publish Results' : 'Approve & Publish Results' ?>
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <div class="table-responsive">
                <table class="table table-ds table-sm mb-0">
                    <thead><tr><th>Rank</th><th>Project / Team</th><th>Score</th><th>Award</th></tr></thead>
                    <tbody>
                        <?php if (empty($calculations)): ?>
                            <tr><td colspan="4" class="text-center text-muted py-3">Run automated calculation once judges lock reviews.</td></tr>
                        <?php else: ?>
                            <?php foreach (array_slice($calculations, 0, 8) as $calc): ?>
                                <tr>
                                    <td><span class="badge bg-<?= $calc['rank_position'] <= 3 ? 'warning text-dark' : 'light text-dark border' ?>">#<?= (int) $calc['rank_position'] ?></span></td>
                                    <td class="small">
                                        <strong><?= esc($calc['project_title']) ?></strong>
                                        <div class="text-muted"><?= esc($calc['team_name'] ?? $calc['participant_name']) ?></div>
                                    </td>
                                    <td class="small fw-bold"><?= esc($calc['weighted_score']) ?> (<?= esc($calc['percentage']) ?>%)</td>
                                    <td><span class="badge bg-primary-subtle text-primary"><?= esc($calc['award_title']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div id="stage-certificates" class="col-lg-6">
        <div class="ds-card p-4 h-100">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <span class="badge bg-dark font-monospace me-1">STEP 07</span>
                    <h5 class="fw-bold d-inline align-middle mb-0">Digital Certificates &amp; QR Verification</h5>
                </div>
                <a href="<?= base_url('certificates?event_id=' . $activeEventId) ?>" class="btn btn-sm btn-outline-secondary">Certificate Studio</a>
            </div>

            <?php if (! $metrics['results_published']): ?>
                <div class="alert alert-warning py-2 small">
                    <i class="bi bi-info-circle me-1"></i>Publish official results in <strong>Step 06</strong> first so 1st, 2nd &amp; 3rd Place winner certificates are generated automatically alongside participation certificates.
                </div>
            <?php else: ?>
                <div class="alert alert-success py-2 small">
                    <i class="bi bi-check-circle-fill me-1"></i>Official results published! Click below to generate Winner &amp; Participation PDF certificates with QR codes.
                </div>
            <?php endif; ?>

            <?php if (has_permission('certificates.issue')): ?>
                <form action="<?= base_url('certificates/generate/' . $activeEventId) ?>" method="post" class="row g-2 align-items-center mb-3">
                    <?= csrf_field() ?>
                    <input type="hidden" name="return_to" value="<?= esc($returnPath) ?>">
                    <div class="col-sm-6">
                        <select name="template_id" class="form-select form-select-sm">
                            <?php foreach ($templates as $tpl): ?>
                                <option value="<?= (int) $tpl['id'] ?>"><?= esc($tpl['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-6">
                        <button class="btn btn-sm btn-success w-100" data-confirm="Generate winner and participation certificates for all approved participants?">
                            <i class="bi bi-award-fill me-1"></i>Generate Event Certificates
                        </button>
                    </div>
                </form>
            <?php endif; ?>

            <div class="table-responsive">
                <table class="table table-ds table-sm mb-0">
                    <thead><tr><th>Holder</th><th>Category</th><th>Cert UID</th><th class="text-end">PDF / Verify</th></tr></thead>
                    <tbody>
                        <?php if (empty($certificates)): ?>
                            <tr><td colspan="4" class="text-center text-muted py-3">No certificates issued for this event yet.</td></tr>
                        <?php else: ?>
                            <?php foreach (array_slice($certificates, 0, 8) as $ct): ?>
                                <tr>
                                    <td class="small fw-semibold"><?= esc($ct['holder_name']) ?></td>
                                    <td class="small"><span class="badge bg-primary-subtle text-primary"><?= esc(ucwords(str_replace('_', ' ', $ct['category']))) ?></span></td>
                                    <td class="small"><code><?= esc($ct['certificate_uid']) ?></code></td>
                                    <td class="text-end text-nowrap">
                                        <a href="<?= base_url('certificates/download/' . $ct['id']) ?>" class="btn btn-sm btn-outline-primary py-0 px-2" title="PDF"><i class="bi bi-file-earmark-pdf"></i></a>
                                        <a href="<?= base_url('verify-certificate?uid=' . urlencode($ct['certificate_uid'])) ?>" target="_blank" class="btn btn-sm btn-outline-secondary py-0 px-2" title="Verify"><i class="bi bi-patch-check"></i></a>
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

<?php endif; ?>

<!-- ========================================================================= -->
<!-- QUICK CREATE JUDGE MODAL (DIRECTLY FROM PIPELINE)                         -->
<!-- ========================================================================= -->
<?php if (has_permission('judges.create')): ?>
<div class="modal fade" id="wfAddJudgeModal" tabindex="-1">
    <div class="modal-dialog">
        <form action="<?= base_url('teacher/judges/create') ?>" method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="event_id" value="<?= (int) $activeEventId ?>">
            <input type="hidden" name="return_to" value="<?= esc($returnPath) ?>">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Create Judge Panel Account</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body row g-2">
                <div class="col-12"><label class="form-label small fw-semibold">Full Name *</label><input type="text" name="name" class="form-control" required></div>
                <div class="col-12"><label class="form-label small fw-semibold">Email *</label><input type="email" name="email" class="form-control" required></div>
                <div class="col-12"><label class="form-label small fw-semibold">Initial Password (min 8 chars) *</label><input type="text" name="password" class="form-control" minlength="8" required></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Organization / College</label><input type="text" name="organization" class="form-control"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Expertise Domain</label><input type="text" name="expertise_area" class="form-control" placeholder="e.g. AI, Cloud, Security"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Generate Judge Credentials</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
