<div class="row g-4 mb-4">
    <!-- Rubrics Panel -->
    <div class="col-lg-6">
        <div class="ds-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0">Standardized Scoring Rubrics</h5>
                <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addRubricModal"><i class="bi bi-plus-lg me-1"></i>New Rubric</button>
            </div>
            <?php foreach ($rubrics as $rb): ?>
                <div class="border rounded-3 p-3 mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div>
                            <div class="fw-bold"><?= esc($rb['title']) ?></div>
                            <div class="small text-muted">
                                Total: <strong><?= esc($rb['total_max_marks']) ?> pts</strong>
                                <?= $rb['is_template'] ? ' &middot; <span class="badge bg-info-subtle text-info">Reusable Template</span>' : '' ?>
                            </div>
                        </div>
                        <button class="btn btn-sm btn-outline-primary add-crit-btn" data-bs-toggle="modal" data-bs-target="#addCriterionModal" data-rubric="<?= (int) $rb['id'] ?>">+ Criterion</button>
                    </div>
                    <?php $crits = $criteriaMap[(int) $rb['id']] ?? []; ?>
                    <?php if ($crits === []): ?>
                        <div class="small text-muted">No criteria added yet.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm mb-0 small">
                                <thead><tr><th>Criterion</th><th>Max</th><th>Guideline</th><th></th></tr></thead>
                                <tbody>
                                    <?php foreach ($crits as $c): ?>
                                        <tr>
                                            <td class="fw-semibold"><?= esc($c['criterion_name']) ?></td>
                                            <td><?= esc($c['max_marks']) ?></td>
                                            <td class="text-muted"><?= esc($c['scoring_guideline'] ?? $c['description']) ?></td>
                                            <td class="text-end">
                                                <form action="<?= base_url('teacher/rubrics/criterion/delete/' . $c['id']) ?>" method="post">
                                                    <?= csrf_field() ?>
                                                    <button class="btn btn-sm btn-link text-danger p-0"><i class="bi bi-trash"></i></button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Judges & Assignment Panel -->
    <div class="col-lg-6">
        <div class="ds-card p-4 mb-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0">Judge Panel & Credentials</h5>
                <button class="btn btn-sm btn-dark" data-bs-toggle="modal" data-bs-target="#addJudgeModal"><i class="bi bi-person-plus me-1"></i>Generate Judge</button>
            </div>
            <div class="table-responsive">
                <table class="table table-ds table-sm mb-0">
                    <thead><tr><th>Judge</th><th>Username</th><th>Expertise</th><th>Progress</th></tr></thead>
                    <tbody>
                        <?php foreach ($judges as $j): ?>
                            <tr>
                                <td class="small fw-semibold"><?= esc($j['name']) ?><div class="text-muted fw-normal"><?= esc($j['organization'] ?? '') ?></div></td>
                                <td class="small"><code><?= esc($j['username']) ?></code></td>
                                <td class="small text-muted"><?= esc($j['expertise_area'] ?? '—') ?></td>
                                <td class="small"><span class="badge bg-primary-subtle text-primary"><?= (int) $j['total_done'] ?> / <?= (int) $j['total_assigned'] ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="ds-card p-4">
            <h5 class="fw-bold mb-3">Assign Judges to Anonymous Projects</h5>
            <form action="<?= base_url('teacher/judges/auto-assign') ?>" method="post" class="row g-2 pb-3 mb-3 border-bottom">
                <?= csrf_field() ?>
                <div class="col-8">
                    <select name="round_id" class="form-select form-select-sm" required>
                        <option value="">Select Round to Auto-Assign...</option>
                        <?php foreach ($rounds as $rd): ?>
                            <option value="<?= (int) $rd['id'] ?>"><?= esc($rd['event_title']) ?> — <?= esc($rd['round_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-4">
                    <button class="btn btn-sm btn-outline-primary w-100">Auto-Assign Round</button>
                </div>
            </form>

            <form action="<?= base_url('teacher/judges/assign') ?>" method="post" class="row g-2">
                <?= csrf_field() ?>
                <div class="col-md-5">
                    <select name="judge_user_id" class="form-select form-select-sm" required>
                        <option value="">Select Judge...</option>
                        <?php foreach ($judges as $j): ?>
                            <option value="<?= (int) $j['id'] ?>"><?= esc($j['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-5">
                    <select name="submission_id" class="form-select form-select-sm" required>
                        <option value="">Select Project...</option>
                        <?php foreach ($submissions as $s): ?>
                            <option value="<?= (int) $s['id'] ?>"><?= esc($s['anonymous_eval_code']) ?> — <?= esc(mb_strimwidth($s['project_title'], 0, 28, '...')) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <button class="btn btn-sm btn-primary w-100">Assign</button>
                </div>
                <div class="col-12 mt-1">
                    <div class="form-check small">
                        <input class="form-check-input" type="checkbox" name="force_coi" value="1" id="chkForceCoi">
                        <label class="form-check-label text-muted" for="chkForceCoi">Override same-college Conflict-of-Interest (COI) guard if verified impartial</label>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- MULTI-JUDGE SCORE VARIANCE, NOMINATIONS & RECUSAL CALIBRATION MONITOR     -->
<!-- ========================================================================= -->
<div class="ds-card p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-0"><i class="bi bi-sliders2 text-primary me-2"></i>Multi-Judge Calibration, Shortlists &amp; Recusal Monitor</h5>
            <div class="small text-muted">Flags submissions with score divergence (&ge;20% spread), blind judge recusals, and category nominations.</div>
        </div>
        <span class="badge bg-light text-dark border"><?= count(array_filter($calibrationRows ?? [], static fn ($r) => ! empty($r['needs_review']))) ?> Attention Needed</span>
    </div>
    <div class="table-responsive">
        <table class="table table-ds table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th>Project (Anon ID)</th>
                    <th>Round</th>
                    <th>Judge Scores Breakdown</th>
                    <th>Spread / Variance</th>
                    <th>Shortlist &amp; Nominations</th>
                    <th class="text-end">Calibration</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($calibrationRows)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No multi-judge evaluation records yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($calibrationRows as $cr): ?>
                        <tr>
                            <td class="small">
                                <span class="badge bg-dark font-monospace me-1"><?= esc($cr['anonymous_eval_code']) ?></span>
                                <strong><?= esc($cr['project_title']) ?></strong>
                                <div class="text-muted"><?= esc($cr['event_title']) ?></div>
                            </td>
                            <td class="small"><?= esc($cr['round_name']) ?></td>
                            <td class="small">
                                <?php foreach ($cr['judges'] as $jg): ?>
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <span><?= esc($jg['judge_name']) ?>:</span>
                                        <?php if ($jg['status'] === 'recused'): ?>
                                            <span class="badge bg-danger-subtle text-danger">Recused (<?= esc($jg['recusal_reason']) ?>)</span>
                                        <?php elseif ($jg['total_score'] !== null): ?>
                                            <span class="badge bg-light text-dark border fw-bold"><?= esc($jg['total_score']) ?>/<?= esc($cr['max_marks']) ?></span>
                                        <?php else: ?>
                                            <?= status_badge($jg['status']) ?>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </td>
                            <td class="small">
                                <?php if ($cr['judges_done'] >= 2): ?>
                                    <div class="fw-bold <?= $cr['spread_pct'] >= 20 ? 'text-danger' : 'text-success' ?>">
                                        <?= esc($cr['spread']) ?> pts (<?= esc($cr['spread_pct']) ?>%)
                                    </div>
                                    <div class="text-muted">Avg: <?= esc($cr['avg_score']) ?></div>
                                <?php elseif ($cr['judges_done'] === 1): ?>
                                    <span class="text-muted">Avg: <?= esc($cr['avg_score']) ?> (1 judge)</span>
                                <?php else: ?>
                                    <span class="text-muted">Awaiting scores</span>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <?php if ($cr['shortlist_count'] > 0): ?>
                                    <span class="badge bg-warning text-dark"><i class="bi bi-star-fill me-1"></i><?= (int) $cr['shortlist_count'] ?></span>
                                <?php endif; ?>
                                <?php foreach ($cr['nominations'] as $nom): ?>
                                    <span class="badge bg-purple-soft text-purple"><?= esc($nom) ?></span>
                                <?php endforeach; ?>
                                <?php if ($cr['shortlist_count'] === 0 && empty($cr['nominations'])): ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($cr['needs_review']): ?>
                                    <span class="badge bg-danger-subtle text-danger mb-1 d-inline-block">Needs Review</span>
                                    <a href="<?= base_url('teacher/results?event_id=' . $cr['event_id']) ?>" class="btn btn-xs btn-outline-warning py-0 px-2" style="font-size:0.74rem;">Calibrate / Unlock</a>
                                <?php else: ?>
                                    <span class="badge bg-success-subtle text-success">Aligned</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="ds-card p-4">
    <h5 class="fw-bold mb-3">Current Judge Assignments</h5>
    <div class="table-responsive">
        <table class="table table-ds table-sm mb-0">
            <thead><tr><th>Judge</th><th>Anonymous ID</th><th>Project</th><th>Event & Round</th><th>Status</th></tr></thead>
            <tbody>
                <?php foreach ($assignments as $a): ?>
                    <tr>
                        <td class="small fw-semibold"><?= esc($a['judge_name']) ?></td>
                        <td><span class="badge bg-dark font-monospace"><?= esc($a['anonymous_eval_code']) ?></span></td>
                        <td class="small"><?= esc($a['project_title']) ?></td>
                        <td class="small text-muted"><?= esc($a['event_title']) ?> &middot; <?= esc($a['round_name']) ?></td>
                        <td><?= status_badge($a['assignment_status']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modals -->
<div class="modal fade" id="addRubricModal" tabindex="-1">
    <div class="modal-dialog">
        <form action="<?= base_url('teacher/rubrics/store') ?>" method="post" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header"><h5 class="modal-title fw-bold">Create Scoring Rubric</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-2"><label class="form-label small fw-semibold">Rubric Title *</label><input type="text" name="title" class="form-control" required></div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Event (Optional for template)</label>
                    <select name="event_id" class="form-select">
                        <option value="">Reusable Global Template</option>
                        <?php foreach ($events as $ev): ?>
                            <option value="<?= (int) $ev['id'] ?>"><?= esc($ev['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2"><label class="form-label small fw-semibold">Description</label><textarea name="description" class="form-control" rows="2"></textarea></div>
                <div class="form-check"><input class="form-check-input" type="checkbox" name="is_template" value="1" checked><label class="form-check-label small">Save as reusable template</label></div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-primary">Create Rubric</button></div>
        </form>
    </div>
</div>

<div class="modal fade" id="addCriterionModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="addCritForm" method="post" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header"><h5 class="modal-title fw-bold">Add Evaluation Criterion</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-2"><label class="form-label small fw-semibold">Criterion Name *</label><input type="text" name="criterion_name" class="form-control" placeholder="e.g. Technical Implementation" required></div>
                <div class="mb-2"><label class="form-label small fw-semibold">Maximum Marks *</label><input type="number" step="0.5" name="max_marks" class="form-control" value="20" required></div>
                <div class="mb-2"><label class="form-label small fw-semibold">Description</label><input type="text" name="description" class="form-control"></div>
                <div class="mb-2"><label class="form-label small fw-semibold">Scoring Guideline</label><textarea name="scoring_guideline" class="form-control" rows="2" placeholder="e.g. 16-20 Excellent | 10-15 Good | 0-9 Basic"></textarea></div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-primary">Add Criterion</button></div>
        </form>
    </div>
</div>

<div class="modal fade" id="addJudgeModal" tabindex="-1">
    <div class="modal-dialog">
        <form action="<?= base_url('teacher/judges/create') ?>" method="post" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header"><h5 class="modal-title fw-bold">Generate Judge Login Account</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-2">
                <div class="col-12"><label class="form-label small fw-semibold">Judge Name *</label><input type="text" name="name" class="form-control" required></div>
                <div class="col-12"><label class="form-label small fw-semibold">Email *</label><input type="email" name="email" class="form-control" required></div>
                <div class="col-6"><label class="form-label small fw-semibold">Organization</label><input type="text" name="organization" class="form-control"></div>
                <div class="col-6"><label class="form-label small fw-semibold">Expertise</label><input type="text" name="expertise_area" class="form-control"></div>
                <div class="col-12"><label class="form-label small fw-semibold">Initial Password (min 8 chars) *</label><input type="password" name="password" class="form-control" minlength="8" required></div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-dark">Create Judge Account</button></div>
        </form>
    </div>
</div>

<script>
document.querySelectorAll('.add-crit-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
        document.getElementById('addCritForm').action = '<?= base_url('teacher/rubrics/') ?>' + btn.dataset.rubric + '/criteria';
    });
});
</script>
