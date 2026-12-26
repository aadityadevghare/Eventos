<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form method="get" class="d-flex gap-2">
        <select name="event_id" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="0">All Events</option>
            <?php foreach ($events as $ev): ?>
                <option value="<?= (int) $ev['id'] ?>" <?= $activeEventId == $ev['id'] ? 'selected' : '' ?>><?= esc($ev['title']) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
    <input type="search" class="form-control form-control-sm w-auto" placeholder="Search submissions..." data-table-search="subsTable">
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
    <h5 class="fw-bold mb-3">Project Submissions & Integrity Controls</h5>
    <div class="table-responsive">
        <table id="subsTable" class="table table-ds">
            <thead><tr><th>Code / Anon ID</th><th>Project & Team</th><th>Repository & Commit</th><th>Files</th><th>Status</th><th class="text-end">Integrity Actions</th></tr></thead>
            <tbody>
                <?php if (empty($submissions)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No project submissions yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($submissions as $s): ?>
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
                            </td>
                            <td class="small">
                                <?php foreach (($filesMap[(int) $s['id']] ?? []) as $f): ?>
                                    <div><a href="<?= base_url('teacher/submissions/file/' . $f['id']) ?>"><i class="bi bi-download"></i> <?= esc($f['original_filename']) ?></a></div>
                                <?php endforeach; ?>
                            </td>
                            <td><?= status_badge($s['status']) ?></td>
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
<script>
document.querySelectorAll('.reopen-sub-btn').forEach((b) => {
    b.addEventListener('click', () => {
        document.getElementById('reopenSubForm').action = '<?= base_url('teacher/submissions/reopen/') ?>' + b.dataset.id;
    });
});
</script>
