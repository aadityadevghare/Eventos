<?php $_dashUser = $currentUser ?? current_user(); ?>
<div class="ds-welcome-banner">
    <div>
        <span class="ds-welcome-kicker"><i class="bi bi-stars"></i> <?= esc($_dashUser['role_display'] ?? 'Participant') ?> Portal</span>
        <h2 class="ds-welcome-title">Welcome back, <?= esc($_dashUser['name'] ?? 'Participant') ?></h2>
        <p class="ds-welcome-sub">Manage your event registrations, team credentials, project submissions, 3D lab seats, QR passes, and certificates.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= base_url('student/events') ?>" class="btn btn-primary btn-sm px-3"><i class="bi bi-compass me-1"></i> Browse Events</a>
        <a href="<?= base_url('student/teams') ?>" class="btn btn-outline-primary btn-sm px-3"><i class="bi bi-people me-1"></i> Teams &amp; KYC</a>
        <a href="<?= base_url('student/submissions') ?>" class="btn btn-outline-primary btn-sm px-3"><i class="bi bi-cloud-arrow-up me-1"></i> Submit Project</a>
        <a href="<?= base_url('student/passes') ?>" class="btn btn-outline-primary btn-sm px-3"><i class="bi bi-qr-code me-1"></i> Event Passes</a>
        <a href="<?= base_url('student/certificates') ?>" class="btn btn-outline-primary btn-sm px-3"><i class="bi bi-award me-1"></i> Certificates</a>
    </div>
</div>

<!-- Competition Journey Stepper -->
<?php
$hasReg  = count($registrations) > 0;
$hasApp  = count(array_filter($registrations, static fn ($r) => $r['approval_status'] === 'approved')) > 0;
$hasSub  = count($submissions) > 0;
$hasPass = count($passes) > 0;
$hasCert = count($certificates) > 0;
?>
<div class="ds-card p-3 mb-4">
    <div class="row g-2 small text-center">
        <?php foreach ([
            ['1. Register Event', $hasReg, 'student/events'],
            ['2. KYC & Gate Pass', $hasApp || $hasPass, 'student/teams'],
            ['3. Submit Project', $hasSub, 'student/submissions'],
            ['4. Marks & Results', $hasSub, 'student/results'],
            ['5. Certificates', $hasCert, 'student/certificates'],
        ] as [$lbl, $done, $href]): ?>
            <div class="col-6 col-md">
                <a href="<?= base_url($href) ?>" class="d-block text-decoration-none p-2 rounded-3 border h-100 <?= $done ? 'bg-success-subtle border-success text-success-emphasis' : 'bg-light text-muted' ?>">
                    <i class="bi <?= $done ? 'bi-check-circle-fill text-success' : 'bi-circle text-secondary' ?> me-1"></i>
                    <strong class="text-dark"><?= esc($lbl) ?></strong>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="ds-stat-card">
            <div class="text-muted small fw-semibold">Registered Events</div>
            <div class="h3 fw-bold mt-1 mb-0 tabular-nums text-primary"><?= count($registrations) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="ds-stat-card">
            <div class="text-muted small fw-semibold">Project Submissions</div>
            <div class="h3 fw-bold mt-1 mb-0 tabular-nums text-info"><?= count($submissions) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="ds-stat-card">
            <div class="text-muted small fw-semibold">Event Passes</div>
            <div class="h3 fw-bold mt-1 mb-0 tabular-nums text-success"><?= count($passes) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="ds-stat-card">
            <div class="text-muted small fw-semibold">Certificates</div>
            <div class="h3 fw-bold mt-1 mb-0 tabular-nums text-warning-emphasis"><?= count($certificates) ?></div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-7">
        <div class="ds-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0">My Event Registrations & Team Credentials</h5>
                <a href="<?= base_url('student/events') ?>" class="btn btn-sm btn-primary">Browse Events</a>
            </div>
            <div class="table-responsive">
                <table class="table table-ds table-sm">
                    <thead><tr><th>Event</th><th>Team / Login Code</th><th>KYC</th><th>Approval</th></tr></thead>
                    <tbody>
                        <?php if (empty($registrations)): ?>
                            <tr><td colspan="4" class="text-center text-muted py-4">Not registered in any event yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($registrations as $r): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= esc($r['event_title']) ?></div>
                                        <div class="small text-muted"><?= esc($r['venue']) ?> &middot; <?= date('d M', strtotime($r['start_date'])) ?></div>
                                    </td>
                                    <td class="small">
                                        <div><?= esc($r['team_name'] ?? 'Individual') ?></div>
                                        <?php if (! empty($r['event_login_username'])): ?>
                                            <code><?= esc($r['event_login_username']) ?></code>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= status_badge($r['kyc_status']) ?></td>
                                    <td><?= status_badge($r['approval_status']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="ds-card p-4 mb-4">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h5 class="fw-bold mb-0"><i class="bi bi-pc-display me-2 text-primary"></i>Lab & Seat Allocation</h5>
                <a href="<?= base_url('laboratories/viewer') ?>" class="btn btn-sm btn-outline-primary">3D View</a>
            </div>
            <?php if (empty($labAllocations)): ?>
                <p class="small text-muted mb-0">No laboratory seat assigned yet.</p>
            <?php else: ?>
                <?php foreach ($labAllocations as $la): ?>
                    <div class="p-3 rounded-3 bg-light border mb-2">
                        <div class="fw-bold"><?= esc($la['lab_name']) ?> (<?= esc($la['room_code']) ?>)</div>
                        <div class="small text-primary fw-semibold">Seat: <?= esc($la['seat_label']) ?> &middot; System: <?= esc($la['system_code']) ?></div>
                        <div class="small text-muted"><?= esc($la['event_title']) ?></div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="ds-card p-4">
            <h5 class="fw-bold mb-2"><i class="bi bi-alarm text-danger me-2"></i>Upcoming Submission Deadlines</h5>
            <?php if (empty($deadlines)): ?>
                <p class="small text-muted mb-0">No active deadlines.</p>
            <?php else: ?>
                <?php foreach ($deadlines as $dl): ?>
                    <div class="border-bottom py-2 small">
                        <div class="fw-semibold"><?= esc($dl['round_name']) ?></div>
                        <div class="text-muted"><?= esc($dl['event_title']) ?> &middot; Due <?= date('d M Y H:i', strtotime($dl['submission_deadline'])) ?></div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>
