<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form method="get" class="d-flex gap-2">
        <select name="event_id" class="form-select form-select-sm" onchange="this.form.submit()">
            <?php foreach ($events as $ev): ?>
                <option value="<?= (int) $ev['id'] ?>" <?= $activeEventId == $ev['id'] ? 'selected' : '' ?>><?= esc($ev['title']) ?></option>
            <?php endforeach; ?>
        </select>
    </form>

    <?php if ($activeEvent): ?>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= base_url('teacher/workflow?event_id=' . (int) $activeEvent['id']) ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-diagram-3 me-1"></i>Workflow Pipeline</a>
            <?php if (has_permission('results.calculate')): ?>
                <form action="<?= base_url('teacher/results/calculate/' . $activeEvent['id']) ?>" method="post">
                    <?= csrf_field() ?>
                    <button class="btn btn-sm btn-primary"><i class="bi bi-calculator me-1"></i>Run Automated Calculation</button>
                </form>
            <?php endif; ?>
            <?php if (has_permission('results.publish')): ?>
                <form action="<?= base_url('teacher/results/publish/' . $activeEvent['id']) ?>" method="post">
                    <?= csrf_field() ?>
                    <button class="btn btn-sm btn-success" data-confirm="Approve rankings and publish official results to all participants?">
                        <i class="bi bi-megaphone-fill me-1"></i>Approve &amp; Publish Results
                    </button>
                </form>
            <?php endif; ?>
            <?php if (($approval && $approval['approval_status'] === 'published') && has_permission('certificates.issue')): ?>
                <a href="<?= base_url('certificates?event_id=' . (int) $activeEvent['id']) ?>" class="btn btn-sm btn-warning text-dark fw-semibold"><i class="bi bi-award-fill me-1"></i>Issue Certificates &rarr;</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<div class="ds-card p-4 mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="fw-bold mb-0">Automated Rankings & Score Aggregation</h5>
        <?php if ($approval): ?>
            <div>Approval Status: <?= status_badge($approval['approval_status']) ?></div>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-ds">
            <thead><tr><th>Rank</th><th>Project / Team</th><th>College</th><th>Judges</th><th>Weighted Score</th><th>Percentage</th><th>Award</th></tr></thead>
            <tbody>
                <?php if (empty($calculations)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">Click "Run Automated Calculation" to compute rankings from submitted judge evaluations.</td></tr>
                <?php else: ?>
                    <?php foreach ($calculations as $c): ?>
                        <tr>
                            <td><span class="badge bg-<?= $c['rank_position'] <= 3 ? 'warning text-dark' : 'light text-dark border' ?> fs-6">#<?= (int) $c['rank_position'] ?></span></td>
                            <td>
                                <div class="fw-bold"><?= esc($c['project_title']) ?></div>
                                <div class="small text-muted"><?= esc($c['team_name'] ?? $c['participant_name']) ?> &middot; <code><?= esc($c['anonymous_eval_code']) ?></code></div>
                            </td>
                            <td class="small"><?= esc($c['college_name'] ?? '—') ?></td>
                            <td><?= (int) $c['judges_count'] ?></td>
                            <td class="fw-bold tabular-nums"><?= esc($c['weighted_score']) ?> / <?= esc($c['max_possible_score']) ?></td>
                            <td class="fw-semibold tabular-nums"><?= esc($c['percentage']) ?>%</td>
                            <td><span class="badge bg-primary-subtle text-primary"><?= esc($c['award_title']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="ds-card p-4 mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h5 class="fw-bold mb-0"><i class="bi bi-sliders2 text-primary me-2"></i>Multi-Judge Calibration &amp; Nominations</h5>
            <div class="small text-muted">Spot judge score spreads &ge;20%, blind recusals, and award nominations before publishing results.</div>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-ds table-sm align-middle mb-0">
            <thead><tr><th>Project (Anon ID)</th><th>Round</th><th>Judge Scores</th><th>Spread</th><th>Nominations</th></tr></thead>
            <tbody>
                <?php if (empty($calibrationRows)): ?>
                    <tr><td colspan="5" class="text-center text-muted py-3">No judge assignments for this event yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($calibrationRows as $cr): ?>
                        <tr>
                            <td class="small"><code><?= esc($cr['anonymous_eval_code']) ?></code> <strong><?= esc($cr['project_title']) ?></strong></td>
                            <td class="small"><?= esc($cr['round_name']) ?></td>
                            <td class="small">
                                <?php foreach ($cr['judges'] as $jg): ?>
                                    <span class="badge bg-light text-dark border me-1">
                                        <?= esc($jg['judge_name']) ?>:
                                        <?= $jg['status'] === 'recused' ? 'RECUSED' : ($jg['total_score'] !== null ? esc($jg['total_score']) : esc($jg['status'])) ?>
                                    </span>
                                <?php endforeach; ?>
                            </td>
                            <td class="small">
                                <?php if ($cr['judges_done'] >= 2): ?>
                                    <span class="fw-bold <?= $cr['spread_pct'] >= 20 ? 'text-danger' : 'text-success' ?>"><?= esc($cr['spread_pct']) ?>%</span>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <?php if ($cr['shortlist_count'] > 0): ?><span class="badge bg-warning text-dark">★ <?= (int) $cr['shortlist_count'] ?></span><?php endif; ?>
                                <?php foreach ($cr['nominations'] as $nom): ?><span class="badge bg-purple-soft text-purple"><?= esc($nom) ?></span><?php endforeach; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="ds-card p-4 h-100">
            <h5 class="fw-bold mb-3">Evaluation Lock Control</h5>
            <div class="table-responsive">
                <table class="table table-ds table-sm mb-0">
                    <thead><tr><th>Anon ID</th><th>Judge</th><th>Round</th><th>Score</th><th>Lock</th><th class="text-end">Action</th></tr></thead>
                    <tbody>
                        <?php foreach ($evalLocks as $el): ?>
                            <tr>
                                <td><code><?= esc($el['anonymous_eval_code']) ?></code></td>
                                <td class="small"><?= esc($el['judge_name']) ?></td>
                                <td class="small"><?= esc($el['round_name']) ?></td>
                                <td class="fw-bold small"><?= $el['total_score'] !== null ? esc($el['total_score']) : '—' ?></td>
                                <td><?= ($el['is_locked'] || $el['assignment_status'] === 'submitted') ? status_badge('locked') : status_badge($el['assignment_status']) ?></td>
                                <td class="text-end">
                                    <?php if ($el['assignment_status'] === 'submitted' && has_permission('results.reopen_eval')): ?>
                                        <button class="btn btn-sm btn-outline-warning reopen-eval-btn" data-bs-toggle="modal" data-bs-target="#reopenEvalModal" data-id="<?= (int) $el['id'] ?>">Reopen</button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="ds-card p-4 h-100">
            <h5 class="fw-bold mb-3"><i class="bi bi-shield-exclamation text-danger me-2"></i>Result Modification Audit Trail</h5>
            <div class="table-responsive">
                <table class="table table-ds table-sm mb-0">
                    <thead><tr><th>Time</th><th>User</th><th>Type</th><th>Reason</th></tr></thead>
                    <tbody>
                        <?php if (empty($changeLogs)): ?>
                            <tr><td colspan="4" class="text-center text-muted py-3">No result changes logged yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($changeLogs as $cl): ?>
                                <tr>
                                    <td class="small text-muted text-nowrap"><?= format_ist($cl['created_at']) ?></td>
                                    <td class="small fw-semibold"><?= esc($cl['actor_name']) ?></td>
                                    <td><span class="badge bg-light text-dark border"><?= esc($cl['change_type']) ?></span></td>
                                    <td class="small"><?= esc($cl['reason']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="reopenEvalModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="reopenEvalForm" method="post" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header"><h5 class="modal-title fw-bold">Authorized Evaluation Reopening</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <label class="form-label small fw-semibold">Mandatory Audit Reason *</label>
                <textarea name="reason" class="form-control" rows="3" required placeholder="Explain why this locked judge evaluation is being reopened..."></textarea>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-warning">Unlock & Log</button></div>
        </form>
    </div>
</div>
<script>
document.querySelectorAll('.reopen-eval-btn').forEach((b) => {
    b.addEventListener('click', () => {
        document.getElementById('reopenEvalForm').action = '<?= base_url('teacher/results/reopen-eval/') ?>' + b.dataset.id;
    });
});
</script>
