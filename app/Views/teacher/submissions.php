<?php
$subReturnTo = 'teacher/submissions' . ($activeEventId > 0 ? '?event_id=' . (int) $activeEventId : '');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form method="get" class="d-flex gap-2">
        <select name="event_id" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="0">All Events</option>
            <?php foreach ($events as $ev): ?>
                <option value="<?= (int) $ev['id'] ?>" <?= $activeEventId == $ev['id'] ? 'selected' : '' ?>><?= esc($ev['title']) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <input type="search" class="form-control form-control-sm w-auto" placeholder="Search submissions..." data-table-search="subsTable">
        <?php if (has_permission('judges.create')): ?>
            <button type="button" class="btn btn-sm btn-dark" data-bs-toggle="modal" data-bs-target="#subAddJudgeModal"><i class="bi bi-person-plus me-1"></i>Create Judge</button>
        <?php endif; ?>
        <a href="<?= base_url('teacher/workflow' . ($activeEventId > 0 ? '?event_id=' . (int) $activeEventId : '')) ?>" class="btn btn-sm btn-primary"><i class="bi bi-diagram-3-fill me-1"></i>Workflow Pipeline</a>
    </div>
</div>

<?php if (! empty($duplicates)): ?>
<div class="ds-card p-4 mb-4 border-warning">
    <h5 class="fw-bold text-warning-emphasis mb-3"><i class="bi bi-exclamation-triangle-fill me-2"></i>Duplicate Detection Warnings (Manual Review Required)</h5>
    <div class="table-responsive">
        <table class="table table-ds table-sm">
            <thead><tr><th>Submission</th><th>Matched With</th><th>Signal</th><th>Score</th><th>Details</th><th>Status</th><th class="text-end">Resolution</th></tr></thead>
            <tbody>
                <?php foreach ($duplicates as $d): ?>
                    <tr>
                        <td class="small fw-semibold"><?= esc($d['sub_title']) ?> (<code><?= esc($d['sub_code']) ?></code>)</td>
                        <td class="small"><?= esc($d['matched_title']) ?> (<code><?= esc($d['matched_code']) ?></code>)</td>
                        <td><span class="badge bg-warning-subtle text-warning-emphasis"><?= esc($d['match_type']) ?></span></td>
                        <td class="fw-bold"><?= esc($d['similarity_score']) ?>%</td>
                        <td class="small text-muted"><?= esc($d['details']) ?></td>
                        <td><?= status_badge($d['review_status']) ?></td>
                            <td class="text-end text-nowrap">
                                <?php if (has_permission('submissions.duplicate_resolve')): ?>
                                    <form action="<?= base_url('teacher/duplicates/review/' . $d['id']) ?>" method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="review_status" value="cleared">
                                        <button class="btn btn-sm btn-outline-success">Clear</button>
                                    </form>
                                    <form action="<?= base_url('teacher/duplicates/review/' . $d['id']) ?>" method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="review_status" value="confirmed_duplicate">
                                        <button class="btn btn-sm btn-outline-danger">Confirm Dup</button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-muted small">View only</span>
                                <?php endif; ?>
                            </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="ds-card p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-0">Project Submissions, President Verification &amp; Judge Assignment</h5>
            <div class="small text-muted">Workflow: Participant submits project + demo video &rarr; College President verifies &rarr; Assign or forward to blind judge</div>
        </div>
        <?php if (has_permission('results.view')): ?>
            <a href="<?= base_url('teacher/results' . ($activeEventId > 0 ? '?event_id=' . (int) $activeEventId : '')) ?>" class="btn btn-sm btn-outline-success">Next: Calculate &amp; Publish Results &rarr;</a>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table id="subsTable" class="table table-ds align-middle">
            <thead>
                <tr>
                    <th>Code / Anon ID</th>
                    <th>Project &amp; Team</th>
                    <th>Repository &amp; Files</th>
                    <th>Demo Video</th>
                    <th>President Verification &rarr; Judge</th>
                    <th>Status</th>
                    <th style="min-width:250px;">Assigned Judge &amp; Quick Assign</th>
                    <th class="text-end">Actions &amp; Integrity</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($submissions)): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">No project submissions yet.</td></tr>
                <?php else: ?>
                    <?php
                    $canVerifyForward = has_role(['college_president', 'super_admin']) || has_permission('submissions.verify_forward');
                    ?>
                    <?php foreach ($submissions as $s): ?>
                        <?php
                        $sid        = (int) $s['id'];
                        $assigned   = $assignmentsBySubmission[$sid] ?? [];
                        $assignedId = array_map('intval', array_column($assigned, 'judge_user_id'));
                        $subCoi     = $coiMap[$sid] ?? [];
                        $files      = $filesMap[$sid] ?? [];
                        $videoFiles = array_values(array_filter($files, static fn ($f) => ($f['file_type'] ?? '') === 'demo_video'));
                        $docFiles   = array_values(array_filter($files, static fn ($f) => ($f['file_type'] ?? '') !== 'demo_video'));
                        $pvStatus   = $s['president_verification_status'] ?? 'pending';
                        ?>
                        <tr>
                            <td class="small">
                                <div><code><?= esc($s['submission_code']) ?></code></div>
                                <span class="badge bg-dark font-monospace"><?= esc($s['anonymous_eval_code']) ?></span>
                            </td>
                            <td>
                                <div class="fw-semibold"><?= esc($s['project_title']) ?></div>
                                <div class="small text-muted"><?= esc($s['team_name'] ?? $s['submitter_name']) ?> &middot; <?= esc($s['round_name']) ?> (v<?= (int) $s['current_version'] ?>)</div>
                            </td>
                            <td class="small">
                                <a href="<?= esc($s['github_repo_url']) ?>" target="_blank" rel="noopener" class="text-break"><?= esc($s['github_repo_url']) ?></a>
                                <?php if (! empty($s['latest_commit_hash'])): ?>
                                    <div class="text-muted">SHA: <code><?= esc(substr($s['latest_commit_hash'], 0, 12)) ?></code></div>
                                <?php endif; ?>
                                <?php foreach ($docFiles as $f): ?>
                                    <div><a href="<?= base_url('teacher/submissions/file/' . $f['id']) ?>"><i class="bi bi-download"></i> <?= esc($f['original_filename']) ?></a></div>
                                <?php endforeach; ?>
                            </td>
                            <td class="small">
                                <?php if ($videoFiles !== []): ?>
                                    <?php $latestVid = $videoFiles[0]; ?>
                                    <button type="button"
                                            class="btn btn-sm btn-outline-danger preview-demo-btn mb-1"
                                            data-bs-toggle="modal"
                                            data-bs-target="#demoVideoModal"
                                            data-title="<?= esc($s['project_title']) ?>"
                                            data-src="<?= base_url('teacher/submissions/video/' . (int) $latestVid['id']) ?>"
                                            data-mime="<?= esc($latestVid['mime_type'] ?: 'video/webm') ?>">
                                        <i class="bi bi-play-circle-fill me-1"></i>Watch Demo
                                    </button>
                                <?php endif; ?>
                                <?php if (! empty($s['demo_video_url'])): ?>
                                    <div><a href="<?= esc($s['demo_video_url']) ?>" target="_blank" rel="noopener"><i class="bi bi-link-45deg"></i>Demo Link</a></div>
                                <?php endif; ?>
                                <?php if ($videoFiles === [] && empty($s['demo_video_url'])): ?>
                                    <span class="text-muted">No video</span>
                                <?php endif; ?>
                            </td>
                            <td class="small" style="min-width:225px;">
                                <div class="mb-1">
                                    <?= status_badge($pvStatus) ?>
                                    <?php if (! empty($s['assigned_judges_count']) && (int) $s['assigned_judges_count'] > 0): ?>
                                        <span class="badge bg-info-subtle text-info border border-info-subtle ms-1"><?= (int) $s['assigned_judges_count'] ?> Judge(s)</span>
                                    <?php endif; ?>
                                </div>
                                <?php if (! empty($s['verifier_name'])): ?>
                                    <div class="text-muted">Verified: <?= esc($s['verifier_name']) ?></div>
                                <?php endif; ?>
                                <?php if (! empty($s['forwarder_name'])): ?>
                                    <div class="text-muted">Forwarded: <?= esc($s['forwarder_name']) ?></div>
                                <?php endif; ?>
                                <?php if ($canVerifyForward): ?>
                                    <div class="d-flex flex-wrap gap-1 mt-1">
                                        <?php if ($pvStatus === 'pending' || $pvStatus === 'rejected'): ?>
                                            <form action="<?= base_url('teacher/submissions/verify/' . (int) $s['id']) ?>" method="post" class="d-inline">
                                                <?= csrf_field() ?>
                                                <button class="btn btn-xs btn-sm btn-outline-success py-0 px-2"><i class="bi bi-check2 me-1"></i>Verify</button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if ($pvStatus !== 'rejected'): ?>
                                            <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 reject-sub-btn" data-bs-toggle="modal" data-bs-target="#rejectSubModal" data-id="<?= (int) $s['id'] ?>" data-title="<?= esc($s['project_title']) ?>">Return</button>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (! empty($judges)): ?>
                                        <form action="<?= base_url('teacher/submissions/forward-judge/' . (int) $s['id']) ?>" method="post" class="d-flex gap-1 mt-1">
                                            <?= csrf_field() ?>
                                            <select name="judge_user_id" class="form-select form-select-sm py-0" required>
                                                <option value="">Pick Judge...</option>
                                                <?php foreach ($judges as $jg): ?>
                                                    <option value="<?= (int) $jg['id'] ?>"><?= esc($jg['name']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button class="btn btn-sm btn-primary py-0 px-2 text-nowrap" title="Verify &amp; Forward to Judge">Forward</button>
                                        </form>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td><?= status_badge($s['status']) ?></td>
                            <td class="small">
                                <?php if (! empty($assigned)): ?>
                                    <div class="d-flex flex-column gap-1 mb-2">
                                        <?php foreach ($assigned as $as): ?>
                                            <div class="d-flex align-items-center justify-content-between gap-1 bg-light border rounded px-2 py-1">
                                                <span>
                                                    <strong><?= esc($as['judge_name']) ?></strong>
                                                    <?= status_badge($as['assignment_status']) ?>
                                                    <?php if ($as['total_score'] !== null): ?>
                                                        <span class="badge bg-primary-subtle text-primary ms-1"><?= esc($as['total_score']) ?></span>
                                                    <?php endif; ?>
                                                </span>
                                                <?php if ($as['assignment_status'] !== 'submitted' && has_permission('judges.assign')): ?>
                                                    <form action="<?= base_url('teacher/judges/unassign/' . $as['id']) ?>" method="post" class="d-inline">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="return_to" value="<?= esc($subReturnTo) ?>">
                                                        <button class="btn btn-link btn-sm text-danger p-0" title="Remove pending judge" data-confirm="Unassign this judge before evaluation?"><i class="bi bi-x-circle"></i></button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (has_permission('judges.assign')): ?>
                                    <?php if (empty($judges)): ?>
                                        <span class="text-muted">No active judges yet.</span>
                                    <?php else: ?>
                                        <form action="<?= base_url('teacher/judges/assign') ?>" method="post" class="d-flex flex-column gap-1">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="submission_id" value="<?= $sid ?>">
                                            <input type="hidden" name="return_to" value="<?= esc($subReturnTo) ?>">
                                            <div class="input-group input-group-sm">
                                                <select name="judge_user_id" class="form-select form-select-sm" required>
                                                    <option value="">Assign Judge...</option>
                                                    <?php foreach ($judges as $j): ?>
                                                        <?php
                                                        $jid       = (int) $j['id'];
                                                        $isAlready = in_array($jid, $assignedId, true);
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
                                                    <input type="checkbox" class="form-check-input" name="force_coi" value="1"> Override same-college COI
                                                </label>
                                            <?php endif; ?>
                                        </form>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <?php if (has_permission('submissions.repo_verify')): ?>
                                    <form action="<?= base_url('teacher/submissions/check-repo/' . $s['id']) ?>" method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <button class="btn btn-sm btn-outline-info" title="Check Repo Commit"><i class="bi bi-git"></i> Verify Repo</button>
                                    </form>
                                <?php endif; ?>
                                <?php if (has_permission('submissions.duplicate_scan')): ?>
                                    <form action="<?= base_url('teacher/submissions/rescan/' . $s['id']) ?>" method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <button class="btn btn-sm btn-outline-secondary" title="Scan Duplicates"><i class="bi bi-search"></i></button>
                                    </form>
                                <?php endif; ?>
                                <?php if ((int) $s['is_locked'] === 1 || $s['status'] === 'locked'): ?>
                                    <?php if (has_permission('submissions.reopen')): ?>
                                        <button class="btn btn-sm btn-warning reopen-sub-btn" data-bs-toggle="modal" data-bs-target="#reopenSubModal" data-id="<?= (int) $s['id'] ?>">Reopen</button>
                                    <?php endif; ?>
                                <?php elseif (has_permission('submissions.lock')): ?>
                                    <form action="<?= base_url('teacher/submissions/lock/' . $s['id']) ?>" method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <button class="btn btn-sm btn-outline-dark">Lock</button>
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

<?php if (! empty($flags)): ?>
<div class="ds-card p-4">
    <h5 class="fw-bold mb-3">Integrity & Post-Deadline Flags</h5>
    <div class="table-responsive">
        <table class="table table-ds table-sm mb-0">
            <thead><tr><th>Submission</th><th>Flag Type</th><th>Severity</th><th>Description</th><th>Time</th></tr></thead>
            <tbody>
                <?php foreach ($flags as $fl): ?>
                    <tr>
                        <td class="small fw-semibold"><code><?= esc($fl['submission_code']) ?></code> <?= esc($fl['project_title']) ?></td>
                        <td><span class="badge bg-danger-subtle text-danger"><?= esc($fl['flag_type']) ?></span></td>
                        <td><span class="badge bg-warning-subtle text-warning-emphasis"><?= esc($fl['severity']) ?></span></td>
                        <td class="small"><?= esc($fl['description']) ?></td>
                        <td class="small text-muted text-nowrap"><?= format_ist($fl['created_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="modal fade" id="reopenSubModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="reopenSubForm" method="post" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header"><h5 class="modal-title fw-bold">Reopen Locked Submission</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <label class="form-label small fw-semibold">Mandatory Reopen Reason *</label>
                <textarea name="reopen_reason" class="form-control" rows="3" required placeholder="State why this submission is being reopened after lock/deadline..."></textarea>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-warning">Confirm Reopen</button></div>
        </form>
    </div>
</div>
<?php if (has_permission('judges.create')): ?>
<div class="modal fade" id="subAddJudgeModal" tabindex="-1">
    <div class="modal-dialog">
        <form action="<?= base_url('teacher/judges/create') ?>" method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="event_id" value="<?= (int) $activeEventId ?>">
            <input type="hidden" name="return_to" value="<?= esc($subReturnTo) ?>">
            <div class="modal-header"><h5 class="modal-title fw-bold">Create Judge Panel Account</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-2">
                <div class="col-12"><label class="form-label small fw-semibold">Full Name *</label><input type="text" name="name" class="form-control" required></div>
                <div class="col-12"><label class="form-label small fw-semibold">Email *</label><input type="email" name="email" class="form-control" required></div>
                <div class="col-12"><label class="form-label small fw-semibold">Password (min 8 chars) *</label><input type="text" name="password" class="form-control" minlength="8" required></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Organization / College</label><input type="text" name="organization" class="form-control"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Expertise Domain</label><input type="text" name="expertise_area" class="form-control"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary btn-sm">Generate Judge Credentials</button></div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="modal fade" id="demoVideoModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Working Website Demo Video: <span id="demoVideoTitle"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <video id="demoVideoPlayer" controls class="w-100 rounded bg-dark" style="max-height:460px;"></video>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="rejectSubModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="rejectSubForm" method="post" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header"><h5 class="modal-title fw-bold">Return Submission for Revision</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <p class="small text-muted mb-2">Project: <strong id="rejectSubTitle"></strong></p>
                <label class="form-label small fw-semibold">Remarks for Participant *</label>
                <textarea name="president_remarks" class="form-control" rows="3" required placeholder="Explain what must be fixed before forwarding to a judge..."></textarea>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-danger">Return Submission</button></div>
        </form>
    </div>
</div>

<script>
document.querySelectorAll('.reopen-sub-btn').forEach((b) => {
    b.addEventListener('click', () => {
        document.getElementById('reopenSubForm').action = '<?= base_url('teacher/submissions/reopen/') ?>' + b.dataset.id;
    });
});
document.querySelectorAll('.reject-sub-btn').forEach((b) => {
    b.addEventListener('click', () => {
        document.getElementById('rejectSubForm').action = '<?= base_url('teacher/submissions/reject-verification/') ?>' + b.dataset.id;
        document.getElementById('rejectSubTitle').textContent = b.dataset.title || '';
    });
});
const demoModal = document.getElementById('demoVideoModal');
const demoPlayer = document.getElementById('demoVideoPlayer');
if (demoModal && demoPlayer) {
    document.querySelectorAll('.preview-demo-btn').forEach((b) => {
        b.addEventListener('click', () => {
            document.getElementById('demoVideoTitle').textContent = b.dataset.title || '';
            demoPlayer.src = b.dataset.src || '';
            demoPlayer.load();
        });
    });
    demoModal.addEventListener('hidden.bs.modal', () => {
        demoPlayer.pause();
        demoPlayer.removeAttribute('src');
        demoPlayer.load();
    });
}
</script>
