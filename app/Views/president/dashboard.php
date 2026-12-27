<?php $_dashUser = $currentUser ?? current_user(); ?>
<div class="ds-welcome-banner">
    <div>
        <span class="ds-welcome-kicker"><i class="bi bi-building"></i> <?= esc($_dashUser['role_display'] ?? 'College President') ?> Overview</span>
        <h2 class="ds-welcome-title">Welcome back, <?= esc($_dashUser['name'] ?? 'President') ?></h2>
        <p class="ds-welcome-sub">Track institution-wide event portfolios, judge evaluation completion, budgets, and activity history.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= base_url('teacher/workflow') ?>" class="btn btn-primary btn-sm px-3"><i class="bi bi-diagram-3-fill me-1"></i> Event Workflow Pipeline</a>
        <a href="<?= base_url('teacher/submissions') ?>" class="btn btn-outline-primary btn-sm px-3"><i class="bi bi-folder-check me-1"></i> Submissions &amp; Judges</a>
        <a href="<?= base_url('teacher/results') ?>" class="btn btn-outline-primary btn-sm px-3"><i class="bi bi-trophy me-1"></i> Results</a>
        <a href="<?= base_url('certificates') ?>" class="btn btn-outline-primary btn-sm px-3"><i class="bi bi-award me-1"></i> Certificates</a>
        <a href="<?= base_url('reports') ?>" class="btn btn-outline-secondary btn-sm px-3"><i class="bi bi-graph-up-arrow me-1"></i> Reports</a>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="ds-stat-card">
            <div class="text-muted small fw-semibold">Total College Events</div>
            <div class="h3 fw-bold mt-1 mb-0 tabular-nums text-primary"><?= (int) $stats['total_events'] ?></div>
            <div class="small text-muted mt-1"><?= (int) $stats['ongoing_events'] ?> ongoing &middot; <?= (int) $stats['upcoming_events'] ?> open</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="ds-stat-card">
            <div class="text-muted small fw-semibold">Approved Participants</div>
            <div class="h3 fw-bold mt-1 mb-0 tabular-nums text-info"><?= (int) $stats['participants'] ?></div>
            <div class="small text-muted mt-1"><?= (int) ($stats['submissions'] ?? 0) ?> projects submitted</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="ds-stat-card">
            <div class="text-muted small fw-semibold">Judge Evaluations &amp; Certs</div>
            <div class="h3 fw-bold mt-1 mb-0 tabular-nums text-success"><?= (int) $evalStats['completed'] ?> / <?= (int) $evalStats['total'] ?></div>
            <div class="small text-muted mt-1"><?= (int) ($stats['certificates'] ?? 0) ?> certificates issued</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="ds-stat-card">
            <div class="text-muted small fw-semibold">Total Expenses</div>
            <div class="h3 fw-bold mt-1 mb-0 tabular-nums text-danger"><?= format_money($stats['total_expenses']) ?></div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <div class="ds-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0">College Event Lifecycle &amp; Portfolios</h5>
                <a href="<?= base_url('teacher/events') ?>" class="btn btn-sm btn-outline-primary">All Events</a>
            </div>
            <div class="table-responsive">
                <table class="table table-ds align-middle">
                    <thead><tr><th>Event</th><th>Reg / Subs</th><th>Judging / Certs</th><th>Status</th><th class="text-end">Workflow</th></tr></thead>
                    <tbody>
                        <?php if (empty($events)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">No events found for your college.</td></tr>
                        <?php else: ?>
                            <?php foreach ($events as $ev): ?>
                                <tr>
                                    <td class="fw-semibold">
                                        <?= esc($ev['title']) ?>
                                        <div class="small text-muted fw-normal"><?= esc($ev['venue']) ?> &middot; Coord: <?= esc($ev['coordinator_name'] ?? '—') ?></div>
                                    </td>
                                    <td class="small">
                                        <span class="badge bg-primary-subtle text-primary"><?= (int) $ev['participant_count'] ?> Reg</span>
                                        <span class="badge bg-info-subtle text-info-emphasis"><?= (int) ($ev['submission_count'] ?? 0) ?> Sub</span>
                                    </td>
                                    <td class="small">
                                        <span class="badge bg-light text-dark border"><?= (int) ($ev['completed_evals'] ?? 0) ?>/<?= (int) ($ev['assigned_evals'] ?? 0) ?> Scored</span>
                                        <span class="badge bg-success-subtle text-success"><?= (int) ($ev['certificate_count'] ?? 0) ?> Cert</span>
                                    </td>
                                    <td><?= status_badge($ev['status']) ?></td>
                                    <td class="text-end text-nowrap">
                                        <a href="<?= base_url('teacher/workflow?event_id=' . (int) $ev['id']) ?>" class="btn btn-sm btn-primary">Open Pipeline</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="ds-card p-4 h-100">
            <h5 class="fw-bold mb-3">Evaluation Progress</h5>
            <?php $pct = $evalStats['total'] > 0 ? round(($evalStats['completed'] / $evalStats['total']) * 100, 1) : 0; ?>
            <div class="display-6 fw-bold tabular-nums text-primary"><?= $pct ?>%</div>
            <p class="small text-muted"><?= (int) $evalStats['completed'] ?> of <?= (int) $evalStats['total'] ?> judge assignments completed.</p>
            <div class="progress mb-4" style="height: 10px;">
                <div class="progress-bar bg-primary" style="width: <?= $pct ?>%"></div>
            </div>

            <h6 class="fw-bold small text-uppercase text-muted mb-2">Recent Activities</h6>
            <div class="list-group list-group-flush small">
                <?php foreach (array_slice($recentActivities, 0, 5) as $act): ?>
                    <div class="list-group-item px-0">
                        <div class="fw-semibold"><?= esc($act['action']) ?></div>
                        <div class="text-muted"><?= esc($act['description']) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
