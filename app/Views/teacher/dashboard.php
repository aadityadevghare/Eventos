<?php $_dashUser = $currentUser ?? current_user(); ?>
<div class="ds-welcome-banner">
    <div>
        <span class="ds-welcome-kicker"><i class="bi bi-person-workspace"></i> <?= esc($_dashUser['role_display'] ?? 'Coordinator') ?> Studio</span>
        <h2 class="ds-welcome-title">Welcome back, <?= esc($_dashUser['name'] ?? 'Coordinator') ?></h2>
        <p class="ds-welcome-sub">Orchestrate events, verify KYC registrations, assign blind rubrics &amp; 3D labs, and publish results.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= base_url('teacher/workflow') ?>" class="btn btn-primary btn-sm px-3"><i class="bi bi-diagram-3-fill me-1"></i> Workflow Pipeline</a>
        <a href="<?= base_url('teacher/events/create') ?>" class="btn btn-outline-primary btn-sm px-3"><i class="bi bi-plus-lg me-1"></i> Create Event</a>
        <a href="<?= base_url('teacher/participants') ?>" class="btn btn-outline-primary btn-sm px-3"><i class="bi bi-person-check me-1"></i> Registrations &amp; KYC</a>
        <a href="<?= base_url('laboratories') ?>" class="btn btn-outline-primary btn-sm px-3"><i class="bi bi-pc-display me-1"></i> 3D Labs</a>
    </div>
</div>

<div class="row g-3 mb-4">
    <?php
    $cards = [
        ['Created Events',      $stats['events'],       'bi-calendar-event',       'primary'],
        ['Participants',        $stats['participants'], 'bi-people-fill',          'success'],
        ['Teams',               $stats['teams'],        'bi-diagram-3-fill',       'info'],
        ['Submissions',         $stats['submissions'],  'bi-git',                  'purple'],
        ['Pending KYC',         $stats['pending_kyc'],  'bi-person-vcard',         'warning'],
        ['Duplicate Alerts',    $stats['dup_alerts'],   'bi-exclamation-diamond',  'danger'],
        ['Lab Seats Allocated', $stats['lab_allocated'],'bi-pc-display',           'dark'],
        ['Certificates Issued', $stats['certificates'], 'bi-award-fill',           'success'],
    ];
    foreach ($cards as [$label, $val, $icon, $color]):
    ?>
        <div class="col-6 col-md-3">
            <div class="ds-stat-card d-flex align-items-center justify-content-between">
                <div>
                    <div class="text-muted small fw-semibold"><?= esc($label) ?></div>
                    <div class="h3 fw-bold mb-0 mt-1 tabular-nums"><?= (int) $val ?></div>
                </div>
                <div class="ds-stat-icon bg-<?= $color === 'purple' ? 'purple-soft text-purple' : $color . '-subtle text-' . $color ?>">
                    <i class="bi <?= $icon ?>"></i>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <div class="ds-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0">My Managed Events</h5>
                <a href="<?= base_url('teacher/events/create') ?>" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg me-1"></i> Create Event</a>
            </div>
            <div class="table-responsive">
                <table class="table table-ds">
                    <thead><tr><th>Event</th><th>Participants</th><th>Teams</th><th>Submissions</th><th>Status</th><th class="text-end">Manage</th></tr></thead>
                    <tbody>
                        <?php if (empty($events)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No events created yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($events as $ev): ?>
                                <tr>
                                    <td class="fw-semibold"><?= esc($ev['title']) ?><div class="small text-muted fw-normal"><?= (int) $ev['total_rounds'] ?> Rounds</div></td>
                                    <td><?= (int) $ev['participant_count'] ?></td>
                                    <td><?= (int) $ev['team_count'] ?></td>
                                    <td><?= (int) $ev['submission_count'] ?></td>
                                    <td><?= status_badge($ev['status']) ?></td>
                                    <td class="text-end"><a href="<?= base_url('teacher/events/manage/' . $ev['id']) ?>" class="btn btn-sm btn-outline-primary">Manage</a></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="ds-card p-4 mb-4">
            <h5 class="fw-bold mb-3">Evaluation Progress</h5>
            <?php $pct = $stats['eval_total'] > 0 ? round(($stats['eval_done'] / $stats['eval_total']) * 100, 1) : 0; ?>
            <div class="d-flex justify-content-between small fw-semibold mb-1">
                <span>Completed Evaluations</span><span><?= (int) $stats['eval_done'] ?> / <?= (int) $stats['eval_total'] ?> (<?= $pct ?>%)</span>
            </div>
            <div class="progress mb-3" style="height:10px;"><div class="progress-bar bg-primary" style="width:<?= $pct ?>%"></div></div>
            <div class="d-grid gap-2">
                <a href="<?= base_url('teacher/rubrics') ?>" class="btn btn-sm btn-outline-primary">Assign Judges & Rubrics</a>
                <a href="<?= base_url('teacher/results') ?>" class="btn btn-sm btn-outline-success">Calculate & Publish Results</a>
            </div>
        </div>

        <div class="ds-card p-4">
            <h6 class="fw-bold mb-2"><i class="bi bi-alarm text-warning me-2"></i>Upcoming Round Deadlines</h6>
            <?php if (empty($upcomingDeadlines)): ?>
                <p class="small text-muted mb-0">No upcoming deadlines.</p>
            <?php else: ?>
                <div class="list-group list-group-flush small">
                    <?php foreach ($upcomingDeadlines as $dl): ?>
                        <div class="list-group-item px-0">
                            <div class="fw-semibold"><?= esc($dl['round_name']) ?></div>
                            <div class="text-muted"><?= esc($dl['event_title']) ?> &middot; <?= date('d M Y H:i', strtotime($dl['submission_deadline'])) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if (! empty($dupWarnings)): ?>
<div class="ds-card p-4 border-warning">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="fw-bold text-warning-emphasis mb-0"><i class="bi bi-exclamation-triangle-fill me-2"></i>Pending Duplicate Submission Alerts</h5>
        <a href="<?= base_url('teacher/submissions') ?>" class="btn btn-sm btn-warning">Review Submissions</a>
    </div>
    <div class="table-responsive">
        <table class="table table-ds table-sm mb-0">
            <thead><tr><th>Event</th><th>Submission</th><th>Matched With</th><th>Type</th><th>Similarity</th></tr></thead>
            <tbody>
                <?php foreach ($dupWarnings as $dw): ?>
                    <tr>
                        <td class="small"><?= esc($dw['event_title']) ?></td>
                        <td class="small fw-semibold"><?= esc($dw['sub_title']) ?></td>
                        <td class="small"><?= esc($dw['matched_title']) ?></td>
                        <td><span class="badge bg-warning-subtle text-warning-emphasis"><?= esc($dw['match_type']) ?></span></td>
                        <td class="fw-bold"><?= esc($dw['similarity_score']) ?>%</td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
