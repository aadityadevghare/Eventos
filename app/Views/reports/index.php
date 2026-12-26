<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form method="get" class="d-flex gap-2">
        <input type="hidden" name="tab" value="<?= esc($activeTab) ?>">
        <select name="event_id" class="form-select form-select-sm" onchange="this.form.submit()">
            <?php foreach ($events as $ev): ?>
                <option value="<?= (int) $ev['id'] ?>" <?= $activeEventId == $ev['id'] ? 'selected' : '' ?>><?= esc($ev['title']) ?></option>
            <?php endforeach; ?>
        </select>
    </form>

    <?php if ($activeEventId > 0 && has_any_permission(['reports.export_csv', 'reports.export_pdf'])): ?>
        <div class="d-flex flex-wrap gap-2">
            <?php if (has_permission('reports.export_csv')): ?>
                <a href="<?= base_url("reports/export-csv/{$activeEventId}/winners") ?>" class="btn btn-sm btn-outline-success"><i class="bi bi-filetype-csv me-1"></i>Winners CSV</a>
                <a href="<?= base_url("reports/export-csv/{$activeEventId}/participants") ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-filetype-csv me-1"></i>Participants CSV</a>
                <a href="<?= base_url("reports/export-csv/{$activeEventId}/certificates") ?>" class="btn btn-sm btn-outline-dark"><i class="bi bi-filetype-csv me-1"></i>Certificates CSV</a>
            <?php endif; ?>
            <?php if (has_permission('reports.export_pdf')): ?>
                <a href="<?= base_url("reports/export-pdf/{$activeEventId}/winners") ?>" class="btn btn-sm btn-outline-danger"><i class="bi bi-file-earmark-pdf me-1"></i>Winners PDF</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<ul class="nav nav-pills mb-4 gap-2">
    <?php
    $tabs = [
        'evaluations'  => 'Round Marks & Winners',
        'participants' => 'College & Multi-Event Trace',
        'operations'   => 'Labs, Attendance, Certs & Passes',
        'expenses'     => 'Expenses & Audit Logs',
    ];
    foreach ($tabs as $tKey => $tLabel):
    ?>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === $tKey ? 'active' : 'bg-white border text-dark' ?>"
               href="<?= base_url('reports?event_id=' . $activeEventId . '&tab=' . $tKey) ?>">
                <?= esc($tLabel) ?>
            </a>
        </li>
    <?php endforeach; ?>
</ul>

<?php if ($activeTab === 'evaluations'): ?>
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
