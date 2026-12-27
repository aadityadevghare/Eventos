<div class="row g-3 mb-4">
    <div class="col-md-8">
        <div class="ds-card p-4 h-100">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                <div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <?= status_badge($event['status']) ?>
                        <?= status_badge($event['approval_status'] ?? 'approved') ?>
                        <span class="badge bg-light text-dark border"><?= esc($event['category_name'] ?? ucfirst($event['event_type'])) ?></span>
                    </div>
                    <h4 class="fw-bold mb-1"><?= esc($event['title']) ?></h4>
                    <div class="small text-muted"><?= esc($event['college_name'] ?? '') ?> &middot; <?= esc($event['venue']) ?></div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="<?= base_url('teacher/workflow?event_id=' . (int) $event['id']) ?>" class="btn btn-sm btn-primary"><i class="bi bi-diagram-3-fill me-1"></i>Workflow Pipeline</a>
                    <?php if (has_permission('events.edit')): ?>
                        <a href="<?= base_url('teacher/events/edit/' . $event['id']) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil me-1"></i>Edit Event</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php $evApproval = $event['approval_status'] ?? 'approved'; ?>
            <?php if ($evApproval === 'pending_approval'): ?>
                <div class="alert alert-warning py-2 px-3 small mb-2">
                    <strong><i class="bi bi-hourglass-split me-1"></i>Pending Super Admin Approval:</strong>
                    This event is not posted publicly yet. Desired live status: <code><?= esc($event['requested_status'] ?: 'registration_open') ?></code>.
                </div>
            <?php elseif ($evApproval === 'rejected'): ?>
                <div class="alert alert-danger py-2 px-3 small mb-2">
                    <strong><i class="bi bi-x-octagon me-1"></i>Rejected by Super Admin:</strong>
                    <?= esc($event['approval_remarks'] ?: 'Please review details and save edits to resubmit.') ?>
                </div>
            <?php endif; ?>

            <?php if (has_role('super_admin') && $evApproval !== 'approved'): ?>
                <div class="p-3 rounded-3 border bg-light mb-3">
                    <div class="fw-bold small mb-2"><i class="bi bi-shield-check text-success me-1"></i>Super Admin Approval Gate</div>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <form action="<?= base_url('admin/events/approve/' . $event['id']) ?>" method="post" class="d-inline-flex flex-wrap gap-2 align-items-center">
                            <?= csrf_field() ?>
                            <select name="target_status" class="form-select form-select-sm w-auto">
                                <?php $reqStatus = $event['requested_status'] ?: 'registration_open'; ?>
                                <?php foreach (['registration_open', 'upcoming', 'ongoing'] as $stOpt): ?>
                                    <option value="<?= $stOpt ?>" <?= $reqStatus === $stOpt ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $stOpt)) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="text" name="approval_remarks" class="form-control form-control-sm" style="width:180px;" placeholder="Optional note">
                            <button class="btn btn-sm btn-success"><i class="bi bi-check2-circle me-1"></i>Approve &amp; Post</button>
                        </form>
                        <form action="<?= base_url('admin/events/reject/' . $event['id']) ?>" method="post" class="d-inline-flex gap-2 align-items-center">
                            <?= csrf_field() ?>
                            <input type="text" name="approval_remarks" class="form-control form-control-sm" style="width:180px;" placeholder="Rejection reason..." required>
                            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-x-circle me-1"></i>Reject</button>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
            <p class="small text-secondary mt-2 mb-3"><?= esc($event['description']) ?></p>
            <?php if (has_permission('events.status')): ?>
                <form action="<?= base_url('teacher/events/status/' . $event['id']) ?>" method="post" class="d-flex flex-wrap gap-2 align-items-center">
                    <?= csrf_field() ?>
                    <span class="small fw-semibold">Update Status:</span>
                    <select name="status" class="form-select form-select-sm w-auto">
                        <?php foreach (['draft', 'upcoming', 'registration_open', 'registration_closed', 'ongoing', 'evaluation', 'results_published', 'completed', 'cancelled'] as $st): ?>
                            <option value="<?= $st ?>" <?= $event['status'] === $st ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $st)) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-sm btn-dark">Apply</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-md-4">
        <div class="ds-card p-4 h-100">
            <h6 class="fw-bold mb-3">Event Snapshot</h6>
            <div class="row g-2 text-center">
                <div class="col-6"><div class="p-2 rounded bg-light"><div class="h4 fw-bold mb-0"><?= (int) $stats['approved'] ?></div><div class="small text-muted">Approved</div></div></div>
                <div class="col-6"><div class="p-2 rounded bg-light"><div class="h4 fw-bold mb-0"><?= (int) $stats['teams'] ?></div><div class="small text-muted">Teams</div></div></div>
                <div class="col-6"><div class="p-2 rounded bg-light"><div class="h4 fw-bold mb-0"><?= (int) $stats['submissions'] ?></div><div class="small text-muted">Submissions</div></div></div>
                <div class="col-6"><div class="p-2 rounded bg-light"><div class="h4 fw-bold mb-0"><?= count($rounds) ?></div><div class="small text-muted">Rounds</div></div></div>
            </div>
        </div>
    </div>
</div>

<!-- Configurable Evaluation Rounds -->
<div class="ds-card p-4 mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h5 class="fw-bold mb-0">Configurable Evaluation Rounds</h5>
            <div class="small text-muted">Add, edit, or remove any number of rounds; assign scoring rubrics and qualification criteria</div>
        </div>
        <?php if (has_permission('events.rounds_add')): ?>
            <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addRoundModal"><i class="bi bi-plus-lg me-1"></i>Add Round</button>
        <?php endif; ?>
    </div>

    <div class="table-responsive">
        <table class="table table-ds">
            <thead><tr><th>#</th><th>Round Name</th><th>Submission Deadline (IST)</th><th>Max Marks &amp; Weight</th><th>Rubric</th><th>Qualification</th><th>Status</th><th class="text-end">Action</th></tr></thead>
            <tbody>
                <?php foreach ($rounds as $r): ?>
                    <?php
                    $deadlineTs   = ! empty($r['submission_deadline']) ? strtotime((string) $r['submission_deadline']) : false;
                    $deadlinePast = $deadlineTs && $deadlineTs < time();
                    $deadlineIso  = $deadlineTs ? date('Y-m-d\TH:i', $deadlineTs) : '';
                    ?>
                    <tr>
                        <td><span class="badge bg-dark">R<?= (int) $r['round_number'] ?></span><?= $r['is_final_round'] ? ' <span class="badge bg-warning text-dark">Final</span>' : '' ?></td>
                        <td class="fw-semibold"><?= esc($r['round_name']) ?></td>
                        <td class="small">
                            <div><?= $r['submission_deadline'] ? format_ist($r['submission_deadline'], 'd M Y, h:i A') : '—' ?></div>
                            <?php if ($deadlinePast): ?>
                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle mt-1">Deadline Passed</span>
                            <?php endif; ?>
                        </td>
                        <td class="small"><?= esc($r['max_marks']) ?> pts (<?= esc($r['weightage']) ?>%)</td>
                        <td class="small"><?= esc($r['rubric_title'] ?? 'Not assigned') ?></td>
                        <td class="small"><?= esc($r['qualification_type']) ?> <?= $r['qualification_value'] ? '(' . esc($r['qualification_value']) . ')' : '' ?></td>
                        <td><?= status_badge($r['status']) ?></td>
                        <td class="text-end text-nowrap">
                            <?php if (has_permission('events.rounds_edit')): ?>
                                <form action="<?= base_url('teacher/rounds/update/' . $r['id']) ?>" method="post" class="d-inline-flex gap-1 align-items-center">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="round_name" value="<?= esc($r['round_name']) ?>">
                                    <input type="hidden" name="description" value="<?= esc($r['description']) ?>">
                                    <input type="hidden" name="max_marks" value="<?= esc($r['max_marks']) ?>">
                                    <input type="hidden" name="weightage" value="<?= esc($r['weightage']) ?>">
                                    <input type="hidden" name="judges_required" value="<?= (int) $r['judges_required'] ?>">
                                    <input type="hidden" name="qualification_type" value="<?= esc($r['qualification_type']) ?>">
                                    <input type="hidden" name="qualification_value" value="<?= esc($r['qualification_value']) ?>">
                                    <input type="hidden" name="is_final_round" value="<?= (int) $r['is_final_round'] ?>">
                                    <select name="rubric_id" class="form-select form-select-sm w-auto">
                                        <option value="">Rubric...</option>
                                        <?php foreach ($rubrics as $rb): ?>
                                            <option value="<?= (int) $rb['id'] ?>" <?= $r['rubric_id'] == $rb['id'] ? 'selected' : '' ?>><?= esc(mb_strimwidth($rb['title'], 0, 22, '...')) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <select name="status" class="form-select form-select-sm w-auto">
                                        <?php foreach (['upcoming', 'active', 'submission_closed', 'evaluating', 'completed'] as $rst): ?>
                                            <option value="<?= $rst ?>" <?= $r['status'] === $rst ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $rst)) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button class="btn btn-sm btn-outline-primary">Save</button>
                                </form>
                                <button type="button"
                                        class="btn btn-sm btn-outline-info edit-round-btn"
                                        data-bs-toggle="modal"
                                        data-bs-target="#editRoundModal"
                                        data-id="<?= (int) $r['id'] ?>"
                                        data-name="<?= esc($r['round_name']) ?>"
                                        data-desc="<?= esc($r['description'] ?? '') ?>"
                                        data-deadline="<?= esc($deadlineIso) ?>"
                                        data-max="<?= esc($r['max_marks']) ?>"
                                        data-weight="<?= esc($r['weightage']) ?>"
                                        data-judges="<?= (int) $r['judges_required'] ?>"
                                        data-qtype="<?= esc($r['qualification_type']) ?>"
                                        data-qval="<?= esc($r['qualification_value'] ?? '') ?>"
                                        data-rubric="<?= (int) ($r['rubric_id'] ?? 0) ?>"
                                        data-status="<?= esc($r['status']) ?>"
                                        data-final="<?= (int) $r['is_final_round'] ?>"
                                        title="Edit Round & Extend Submission Deadline">
                                    <i class="bi bi-calendar-event me-1"></i>Deadline
                                </button>
                            <?php endif; ?>
                            <?php if (has_permission('events.rounds_delete')): ?>
                                <form action="<?= base_url('teacher/rounds/delete/' . $r['id']) ?>" method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-sm btn-outline-danger" data-confirm="Delete this round?"><i class="bi bi-trash"></i></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Rules & Project Topics -->
<div class="row g-4">
    <div class="col-lg-5">
        <div class="ds-card p-4 h-100">
            <h5 class="fw-bold mb-3">Event Rules</h5>
            <form action="<?= base_url('teacher/events/' . $event['id'] . '/rules') ?>" method="post" class="mb-3">
                <?= csrf_field() ?>
                <input type="text" name="rule_title" class="form-control form-control-sm mb-2" placeholder="Rule title" required>
                <textarea name="rule_description" class="form-control form-control-sm mb-2" rows="2" placeholder="Rule description" required></textarea>
                <button class="btn btn-sm btn-primary">Add Rule</button>
            </form>
            <div class="list-group list-group-flush small">
                <?php foreach ($rules as $rl): ?>
                    <div class="list-group-item px-0 d-flex justify-content-between align-items-start gap-2">
                        <div>
                            <div class="fw-semibold"><?= esc($rl['rule_title']) ?></div>
                            <div class="text-muted"><?= esc($rl['rule_description']) ?></div>
                        </div>
                        <form action="<?= base_url('teacher/events/rules/delete/' . $rl['id']) ?>" method="post">
                            <?= csrf_field() ?>
                            <button class="btn btn-sm btn-link text-danger p-0"><i class="bi bi-x-lg"></i></button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="ds-card p-4 h-100">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h5 class="fw-bold mb-0">Project Topics Generator & Catalog</h5>
                <form action="<?= base_url('teacher/events/' . $event['id'] . '/topics/generate') ?>" method="post" class="d-flex gap-1">
                    <?= csrf_field() ?>
                    <input type="text" name="domain" class="form-control form-control-sm" placeholder="Domain e.g. FinTech" required style="width:140px;">
                    <input type="number" name="count" class="form-control form-control-sm" value="3" min="1" max="10" style="width:65px;">
                    <button class="btn btn-sm btn-outline-primary">Auto-Generate</button>
                </form>
            </div>
            <form action="<?= base_url('teacher/events/' . $event['id'] . '/topics') ?>" method="post" class="row g-2 mb-3">
                <?= csrf_field() ?>
                <div class="col-md-5"><input type="text" name="title" class="form-control form-control-sm" placeholder="Custom topic title" required></div>
                <div class="col-md-3"><input type="text" name="domain" class="form-control form-control-sm" placeholder="Domain" required></div>
                <div class="col-md-4"><input type="text" name="suggested_tech_stack" class="form-control form-control-sm" placeholder="Tech stack"></div>
                <div class="col-md-9"><input type="text" name="description" class="form-control form-control-sm" placeholder="Topic brief"></div>
                <div class="col-md-3"><button class="btn btn-sm btn-primary w-100">Add Topic</button></div>
            </form>
            <div class="table-responsive" style="max-height:260px;overflow-y:auto;">
                <table class="table table-ds table-sm mb-0">
                    <thead><tr><th>Topic</th><th>Domain</th><th>Difficulty</th><th>Stack</th></tr></thead>
                    <tbody>
                        <?php foreach ($topics as $t): ?>
                            <tr>
                                <td class="small fw-semibold"><?= esc($t['title']) ?></td>
                                <td class="small"><?= esc($t['domain']) ?></td>
                                <td><span class="badge bg-light text-dark border"><?= esc($t['difficulty']) ?></span></td>
                                <td class="small text-muted"><?= esc($t['suggested_tech_stack'] ?? '') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Add Round Modal -->
<div class="modal fade" id="addRoundModal" tabindex="-1">
    <div class="modal-dialog">
        <form action="<?= base_url('teacher/events/' . $event['id'] . '/rounds') ?>" method="post" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header"><h5 class="modal-title fw-bold">Add Evaluation Round</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-2">
                <div class="col-12"><label class="form-label small fw-semibold">Round Name *</label><input type="text" name="round_name" class="form-control" required></div>
                <div class="col-12"><label class="form-label small fw-semibold">Description</label><textarea name="description" class="form-control" rows="2"></textarea></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Submission Deadline</label><input type="datetime-local" name="submission_deadline" class="form-control"></div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Rubric</label>
                    <select name="rubric_id" class="form-select">
                        <option value="">Select Rubric</option>
                        <?php foreach ($rubrics as $rb): ?>
                            <option value="<?= (int) $rb['id'] ?>"><?= esc($rb['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Max Marks</label><input type="number" step="0.01" name="max_marks" class="form-control" value="100"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Weightage (%)</label><input type="number" step="0.01" name="weightage" class="form-control" value="30"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Judges Req.</label><input type="number" name="judges_required" class="form-control" value="2"></div>
                <div class="col-12 form-check ms-2 mt-2"><input class="form-check-input" type="checkbox" name="is_final_round" value="1"><label class="form-check-label small">Mark as Final Evaluation Round</label></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Add Round</button></div>
        </form>
    </div>
</div>

<!-- Edit Round & Extend Deadline Modal -->
<div class="modal fade" id="editRoundModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form id="editRoundForm" method="post" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-calendar-check text-primary me-2"></i>Edit Evaluation Round &amp; Deadline (IST)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body row g-3">
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Round Name *</label>
                    <input type="text" name="round_name" id="editRName" class="form-control" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Submission Deadline (IST) *</label>
                    <input type="datetime-local" name="submission_deadline" id="editRDeadline" class="form-control" required>
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Description</label>
                    <textarea name="description" id="editRDesc" class="form-control" rows="2"></textarea>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Scoring Rubric</label>
                    <select name="rubric_id" id="editRRubric" class="form-select">
                        <option value="">Select Rubric</option>
                        <?php foreach ($rubrics as $rb): ?>
                            <option value="<?= (int) $rb['id'] ?>"><?= esc($rb['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Round Status</label>
                    <select name="status" id="editRStatus" class="form-select">
                        <?php foreach (['upcoming', 'active', 'submission_closed', 'evaluating', 'completed'] as $rst): ?>
                            <option value="<?= $rst ?>"><?= ucwords(str_replace('_', ' ', $rst)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3"><label class="form-label small fw-semibold">Max Marks</label><input type="number" step="0.01" name="max_marks" id="editRMax" class="form-control"></div>
                <div class="col-md-3"><label class="form-label small fw-semibold">Weight (%)</label><input type="number" step="0.01" name="weightage" id="editRWeight" class="form-control"></div>
                <div class="col-md-3"><label class="form-label small fw-semibold">Judges Req.</label><input type="number" name="judges_required" id="editRJudges" class="form-control"></div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Qualification</label>
                    <select name="qualification_type" id="editRQType" class="form-select">
                        <option value="all">All</option>
                        <option value="top_n">Top N</option>
                        <option value="min_score">Min Score</option>
                    </select>
                </div>
                <input type="hidden" name="qualification_value" id="editRQVal" value="">
                <div class="col-12 form-check ms-2">
                    <input class="form-check-input" type="checkbox" name="is_final_round" id="editRFinal" value="1">
                    <label class="form-check-label small" for="editRFinal">Mark as Final Evaluation Round</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary fw-semibold"><i class="bi bi-check2-circle me-1"></i>Update Round &amp; Deadline</button>
            </div>
        </form>
    </div>
</div>

<script>
document.querySelectorAll('.edit-round-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
        const id = btn.dataset.id;
        document.getElementById('editRoundForm').action = '<?= base_url('teacher/rounds/update/') ?>' + id;
        document.getElementById('editRName').value      = btn.dataset.name || '';
        document.getElementById('editRDesc').value      = btn.dataset.desc || '';
        document.getElementById('editRDeadline').value  = btn.dataset.deadline || '';
        document.getElementById('editRRubric').value    = btn.dataset.rubric && btn.dataset.rubric !== '0' ? btn.dataset.rubric : '';
        document.getElementById('editRStatus').value    = btn.dataset.status || 'upcoming';
        document.getElementById('editRMax').value       = btn.dataset.max || '100';
        document.getElementById('editRWeight').value    = btn.dataset.weight || '100';
        document.getElementById('editRJudges').value    = btn.dataset.judges || '2';
        document.getElementById('editRQType').value     = btn.dataset.qtype || 'all';
        document.getElementById('editRQVal').value      = btn.dataset.qval || '';
        document.getElementById('editRFinal').checked   = btn.dataset.final === '1';
    });
});
</script>
