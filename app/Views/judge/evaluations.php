<div class="ds-card p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="fw-bold mb-0"><i class="bi bi-shield-lock text-primary me-2"></i>Anonymous Evaluation Queue</h5>
        <input type="search" class="form-control form-control-sm w-auto" placeholder="Search anonymous ID or title..." data-table-search="judgeQueueTable">
    </div>
    <div class="table-responsive">
        <table id="judgeQueueTable" class="table table-ds">
            <thead><tr><th>Anonymous ID</th><th>Event & Round</th><th>Project Title</th><th>Status</th><th>Submitted Score</th><th class="text-end">Action</th></tr></thead>
            <tbody>
                <?php if (empty($assignments)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No projects assigned to your evaluation panel yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($assignments as $a): ?>
                        <tr>
                            <td><span class="badge bg-dark font-monospace"><?= esc($a['anonymous_eval_code']) ?></span></td>
                            <td class="small"><strong><?= esc($a['event_title']) ?></strong><div class="text-muted"><?= esc($a['round_name']) ?></div></td>
                            <td class="fw-semibold"><?= esc($a['project_title']) ?></td>
                            <td><?= status_badge($a['assignment_status']) ?></td>
                            <td class="fw-bold tabular-nums"><?= $a['total_score'] !== null ? esc($a['total_score']) . ' / ' . esc($a['max_marks']) : '—' ?></td>
                            <td class="text-end">
                                <a href="<?= base_url('judge/evaluate/' . $a['id']) ?>" class="btn btn-sm <?= $a['assignment_status'] === 'submitted' ? 'btn-outline-secondary' : 'btn-primary' ?>">
                                    <?= $a['assignment_status'] === 'submitted' ? 'Inspect Locked' : 'Score Project' ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
