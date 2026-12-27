<?php $_dashUser = $currentUser ?? current_user(); ?>
<div class="ds-welcome-banner">
    <div>
        <span class="ds-welcome-kicker"><i class="bi bi-building"></i> <?= esc($_dashUser['role_display'] ?? 'College President') ?> Overview</span>
        <h2 class="ds-welcome-title">Welcome back, <?= esc($_dashUser['name'] ?? 'President') ?></h2>
        <p class="ds-welcome-sub">Track institution-wide event portfolios, judge evaluation completion, budgets, and activity history.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if (has_permission('events.create')): ?>
            <a href="<?= base_url('teacher/events/create') ?>" class="btn btn-primary btn-sm px-3"><i class="bi bi-plus-circle me-1"></i> Create Event</a>
        <?php endif; ?>
        <a href="<?= base_url('teacher/submissions') ?>" class="btn btn-outline-primary btn-sm px-3"><i class="bi bi-folder-check me-1"></i> Verify Submissions</a>
        <a href="<?= base_url('expenses') ?>" class="btn btn-outline-primary btn-sm px-3"><i class="bi bi-receipt me-1"></i> Expenses</a>
        <a href="<?= base_url('reports') ?>" class="btn btn-outline-primary btn-sm px-3"><i class="bi bi-graph-up-arrow me-1"></i> Reports</a>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="ds-stat-card">
            <div class="text-muted small fw-semibold">Total College Events</div>
            <div class="h3 fw-bold mt-1 mb-0 tabular-nums text-primary"><?= (int) $stats['total_events'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="ds-stat-card">
            <div class="text-muted small fw-semibold">Upcoming / Registration</div>
            <div class="h3 fw-bold mt-1 mb-0 tabular-nums text-info"><?= (int) $stats['upcoming_events'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="ds-stat-card">
            <div class="text-muted small fw-semibold">Ongoing / Evaluation</div>
            <div class="h3 fw-bold mt-1 mb-0 tabular-nums text-success"><?= (int) $stats['ongoing_events'] ?></div>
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
                <h5 class="fw-bold mb-0">College Event Portfolio & Budgets</h5>
                <a href="<?= base_url('teacher/events') ?>" class="btn btn-sm btn-primary">Manage Events</a>
            </div>
            <div class="table-responsive">
                <table class="table table-ds">
                    <thead><tr><th>Event</th><th>Coordinator</th><th>Participants</th><th>Expenses</th><th>Admin Approval</th><th>Status</th></tr></thead>
                    <tbody>
                        <?php if (empty($events)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No events found for your college.</td></tr>
                        <?php else: ?>
                            <?php foreach ($events as $ev): ?>
                                <?php $apSt = $ev['approval_status'] ?? 'approved'; ?>
                                <tr>
                                    <td class="fw-semibold">
                                        <a href="<?= base_url('teacher/events/manage/' . $ev['id']) ?>" class="text-decoration-none"><?= esc($ev['title']) ?></a>
                                        <div class="small text-muted fw-normal"><?= esc($ev['venue']) ?></div>
                                    </td>
                                    <td class="small"><?= esc($ev['coordinator_name'] ?? '—') ?></td>
                                    <td><span class="badge bg-primary-subtle text-primary"><?= (int) $ev['participant_count'] ?></span></td>
                                    <td class="small fw-semibold"><?= format_money($ev['total_expense']) ?></td>
                                    <td>
                                        <?= status_badge($apSt) ?>
                                        <?php if ($apSt === 'rejected' && ! empty($ev['approval_remarks'])): ?>
                                            <div class="small text-danger"><?= esc(mb_strimwidth($ev['approval_remarks'], 0, 40, '...')) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= status_badge($ev['status']) ?></td>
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

<!-- President Submission Verification & Forwarding to Judge -->
<div class="ds-card p-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-0"><i class="bi bi-check2-square text-primary me-2"></i>Participant Submissions: Verify &amp; Forward to Judge</h5>
            <div class="small text-muted">Review submitted projects &amp; working website videos, verify them, and forward directly to judges.</div>
        </div>
        <a href="<?= base_url('teacher/submissions') ?>" class="btn btn-sm btn-outline-primary">Full Submissions Monitor</a>
    </div>
    <div class="table-responsive">
        <table class="table table-ds table-sm align-middle mb-0">
            <thead>
                <tr><th>Project &amp; Participant</th><th>Event &amp; Round</th><th>Verification</th><th class="text-end">Verify / Forward to Judge</th></tr>
            </thead>
            <tbody>
                <?php if (empty($submissionQueue)): ?>
                    <tr><td colspan="4" class="text-center text-muted py-3">No participant submissions received for your college yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($submissionQueue as $sq): ?>
                        <?php
                        $sqFiles  = $filesMap[(int) $sq['id']] ?? [];
                        $sqVideos = array_values(array_filter($sqFiles, static fn ($f) => ($f['file_type'] ?? '') === 'demo_video'));
                        $pv       = $sq['president_verification_status'] ?? 'pending';
                        ?>
                        <tr>
                            <td class="small">
                                <div class="fw-bold"><?= esc($sq['project_title']) ?> <span class="badge bg-dark font-monospace ms-1"><?= esc($sq['anonymous_eval_code']) ?></span></div>
                                <div class="text-muted"><?= esc($sq['team_name'] ?? $sq['submitter_name']) ?> &middot; <a href="<?= esc($sq['github_repo_url']) ?>" target="_blank" rel="noopener">Repo</a>
                                    <?php if ($sqVideos !== []): ?>
                                        &middot; <a href="<?= base_url('teacher/submissions/video/' . (int) $sqVideos[0]['id']) ?>" target="_blank" rel="noopener" class="text-danger fw-semibold"><i class="bi bi-play-circle me-1"></i>Demo Video</a>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="small">
                                <div><?= esc($sq['event_title']) ?></div>
                                <div class="text-muted"><?= esc($sq['round_name']) ?></div>
                            </td>
                            <td><?= status_badge($pv) ?></td>
                            <td class="text-end">
                                <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                    <?php if ($pv === 'pending' || $pv === 'rejected'): ?>
                                        <form action="<?= base_url('teacher/submissions/verify/' . (int) $sq['id']) ?>" method="post" class="d-inline">
                                            <?= csrf_field() ?>
                                            <button class="btn btn-sm btn-outline-success">Verify</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if (! empty($judges)): ?>
                                        <form action="<?= base_url('teacher/submissions/forward-judge/' . (int) $sq['id']) ?>" method="post" class="d-inline-flex gap-1">
                                            <?= csrf_field() ?>
                                            <select name="judge_user_id" class="form-select form-select-sm" style="max-width:165px;" required>
                                                <option value="">Select Judge...</option>
                                                <?php foreach ($judges as $jg): ?>
                                                    <option value="<?= (int) $jg['id'] ?>"><?= esc($jg['name']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button class="btn btn-sm btn-primary text-nowrap">Forward</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
