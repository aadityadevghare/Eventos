<?php $_dashUser = $currentUser ?? current_user(); ?>
<div class="ds-welcome-banner">
    <div>
        <span class="ds-welcome-kicker"><i class="bi bi-shield-lock"></i> <?= esc($_dashUser['role_display'] ?? 'Super Admin') ?> Workspace — Unrestricted Access</span>
        <h2 class="ds-welcome-title">Welcome back, <?= esc($_dashUser['name'] ?? 'Administrator') ?></h2>
        <p class="ds-welcome-sub">Full access to Core Committee planning, Live Online Meet rooms, Custom College Reports, Events, Judging, Labs, Certificates & Governance.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= base_url('core') ?>" class="btn btn-primary btn-sm px-3 fw-semibold"><i class="bi bi-kanban-fill me-1"></i> Core &amp; Offline Hub</a>
        <a href="<?= base_url('meetings') ?>" class="btn btn-danger btn-sm px-3 fw-semibold"><i class="bi bi-camera-video-fill me-1"></i> Live Online Meet</a>
        <a href="<?= base_url('reports') ?>" class="btn btn-outline-primary btn-sm px-3"><i class="bi bi-file-earmark-richtext me-1"></i> College Reports</a>
        <a href="<?= base_url('admin/users') ?>" class="btn btn-outline-primary btn-sm px-3"><i class="bi bi-people-fill me-1"></i> Accounts</a>
        <a href="<?= base_url('teacher/events') ?>" class="btn btn-outline-primary btn-sm px-3"><i class="bi bi-calendar-event me-1"></i> Events</a>
    </div>
</div>

<!-- FULL SUPER ADMIN COMMAND CENTER (EVERY SECTION VISIBLE) -->
<div class="ds-card p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h5 class="fw-bold mb-0"><i class="bi bi-grid-fill text-primary me-2"></i>All Platform Modules (Full Super Admin Visibility)</h5>
        <span class="badge bg-success-subtle text-success border border-success-subtle">Nothing Restricted</span>
    </div>
    <div class="row g-2">
        <?php
        $modules = [
            ['Core Planning & Offline Hub', 'Pre/On-Day/After tasks, Deadlines, Common works, Offline CSV', 'core', 'bi-kanban-fill', 'primary', (int) ($stats['core_tasks'] ?? 0) . ' tasks · ' . (int) ($stats['core_members'] ?? 0) . ' core'],
            ['Online Meet Studio', 'Built-in live video/audio rooms for Core & All Participants', 'meetings', 'bi-camera-video-fill', 'danger', (int) ($stats['meetings_live'] ?? 0) . ' active rooms'],
            ['Custom College Reports', 'Upload college example format, preview & export PDF/DOC/CSV', 'reports', 'bi-file-earmark-richtext-fill', 'info', (int) ($stats['report_fmts'] ?? 0) . ' formats'],
            ['3D AI Lab Allocation', 'Photo structure extraction, seats, teams, judges & core zones', 'laboratories', 'bi-pc-display-horizontal', 'warning', 'Open 3D Studio'],
            ['Events & Rounds', 'Offline, Online & Hybrid events across any event category', 'teacher/events', 'bi-calendar-event-fill', 'success', (int) $stats['events'] . ' total events'],
            ['End-to-End Workflow', 'Manage registrations, submissions, judges & results pipeline', 'teacher/workflow', 'bi-diagram-3-fill', 'primary', 'Full Workflow'],
            ['Rubrics & Judge Assignment', 'Anonymous judging setup, COI guard & round scoring', 'teacher/rubrics', 'bi-clipboard2-check-fill', 'secondary', 'Open Jury Panel'],
            ['Certificates Studio', 'Custom BG upload, Justify/Font/Line-spacing, Mail & Portal send', 'certificates', 'bi-award-fill', 'success', (int) $stats['certificates'] . ' issued'],
            ['Pass Scanner & Check-Ins', 'QR scanner & gate attendance log verification', 'passes/scanner', 'bi-qr-code-scan', 'dark', (int) $stats['passes'] . ' active passes'],
            ['Expenses & Audit', 'Event budget bills, PDF receipts & transaction history', 'expenses', 'bi-cash-stack', 'secondary', 'Open Ledger'],
            ['Accounts & Core Logins', 'Create users for Core, President, Judges, Staff & Students', 'admin/users', 'bi-people-fill', 'primary', (int) $stats['users'] . ' users'],
            ['Permissions & Settings', 'Role permission matrix, individual overrides & SMTP/AI keys', 'admin/settings', 'bi-sliders', 'dark', 'Locked Super Admin'],
        ];
        foreach ($modules as [$mTitle, $mDesc, $mUrl, $mIcon, $mColor, $mMeta]):
        ?>
            <div class="col-12 col-sm-6 col-lg-3">
                <a href="<?= base_url($mUrl) ?>" class="text-decoration-none d-block rounded-3 p-3 h-100" style="background:rgba(255,255,255,0.03);border:1px solid rgba(255,255,255,0.10);">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="badge bg-<?= $mColor === 'warning' ? 'warning text-dark' : ($mColor === 'info' ? 'info text-dark' : $mColor) ?>"><i class="bi <?= $mIcon ?> me-1"></i>Open</span>
                        <span class="text-muted" style="font-size:0.72rem;"><?= esc($mMeta) ?></span>
                    </div>
                    <div class="fw-bold text-light small mb-1"><?= esc($mTitle) ?></div>
                    <div class="text-muted" style="font-size:0.74rem;"><?= esc($mDesc) ?></div>
                </a>
            </div>
        <?php endforeach; ?>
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
