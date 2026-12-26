<?php $_dashUser = $currentUser ?? current_user(); ?>
<div class="ds-welcome-banner">
    <div>
        <span class="ds-welcome-kicker"><i class="bi bi-shield-lock"></i> <?= esc($_dashUser['role_display'] ?? 'Super Admin') ?> Workspace</span>
        <h2 class="ds-welcome-title">Welcome back, <?= esc($_dashUser['name'] ?? 'Administrator') ?></h2>
        <p class="ds-welcome-sub">Monitor institutions, platform governance, live events, certificates, and audit activity from one command center.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= base_url('admin/users') ?>" class="btn btn-primary btn-sm px-3"><i class="bi bi-people-fill me-1"></i> Accounts</a>
        <a href="<?= base_url('teacher/events') ?>" class="btn btn-outline-primary btn-sm px-3"><i class="bi bi-calendar-event me-1"></i> Events</a>
        <a href="<?= base_url('chatbot/manage') ?>" class="btn btn-outline-primary btn-sm px-3"><i class="bi bi-stars me-1"></i> AI Insights</a>
    </div>
</div>

<div class="row g-3 mb-4">
    <?php
    $cards = [
        ['Total Colleges',   $stats['colleges'],      'bi-building-fill',       'primary'],
        ['Total Users',      $stats['users'],         'bi-people-fill',         'info'],
        ['Teachers',         $stats['teachers'],      'bi-person-workspace',    'purple'],
        ['Total Events',     $stats['events'],        'bi-calendar-event-fill', 'success'],
        ['Active Events',    $stats['active_events'], 'bi-lightning-charge',    'warning'],
        ['Participants',     $stats['participants'],  'bi-person-check-fill',   'primary'],
        ['Certificates',     $stats['certificates'],  'bi-award-fill',          'success'],
        ['Event Passes',     $stats['passes'],        'bi-qr-code',             'dark'],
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
    <div class="col-lg-5">
        <div class="ds-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0">Accounts by Role</h5>
                <a href="<?= base_url('admin/users') ?>" class="btn btn-sm btn-outline-primary">Manage Users</a>
            </div>
            <canvas id="adminRoleChart" height="220"></canvas>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="ds-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0">Recent Platform Events</h5>
                <a href="<?= base_url('teacher/events') ?>" class="btn btn-sm btn-outline-primary">All Events</a>
            </div>
            <div class="table-responsive">
                <table class="table table-ds table-sm mb-0">
                    <thead>
                        <tr><th>Event</th><th>College</th><th>Rounds</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentEvents)): ?>
                            <tr><td colspan="4" class="text-center text-muted py-4">No events found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recentEvents as $ev): ?>
                                <tr>
                                    <td class="fw-semibold"><?= esc($ev['title']) ?></td>
                                    <td class="small text-muted"><?= esc($ev['college_name'] ?? '—') ?></td>
                                    <td><span class="badge bg-light text-dark border"><?= (int) $ev['total_rounds'] ?></span></td>
                                    <td><?= status_badge($ev['status']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="ds-card p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="fw-bold mb-0"><i class="bi bi-shield-check text-primary me-2"></i>Recent Security & Platform Audit Logs</h5>
        <a href="<?= base_url('admin/audit-logs') ?>" class="btn btn-sm btn-outline-secondary">Full Audit Trail</a>
    </div>
    <div class="table-responsive">
        <table class="table table-ds table-sm mb-0">
            <thead>
                <tr><th>Time</th><th>Actor</th><th>Role</th><th>Module</th><th>Action</th><th>Description</th></tr>
            </thead>
            <tbody>
                <?php if (empty($recentAudit)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No audit entries recorded yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($recentAudit as $log): ?>
                        <tr>
                            <td class="small text-muted text-nowrap"><?= format_ist($log['created_at'], 'd M Y, h:i A') ?></td>
                            <td class="small fw-semibold"><?= esc($log['actor_name'] ?? 'System') ?></td>
                            <td><span class="badge bg-light text-dark border"><?= esc($log['role_name'] ?? '—') ?></span></td>
                            <td class="small"><code><?= esc($log['module']) ?></code></td>
                            <td class="small fw-semibold"><?= esc($log['action']) ?></td>
                            <td class="small text-secondary"><?= esc($log['description']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const ctx = document.getElementById('adminRoleChart');
    if (!ctx) return;
    const rows = <?= json_encode($roleCounts) ?>;
    new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: rows.map(r => r.display_name),
            datasets: [{
                data: rows.map(r => parseInt(r.total, 10)),
                backgroundColor: ['#D9222A', '#F0353D', '#F2F2ED', '#34D399', '#FBBF24', '#6B6B73'],
                borderWidth: 0
            }]
        },
        options: { plugins: { legend: { position: 'bottom' } }, cutout: '62%' }
    });
});
</script>
