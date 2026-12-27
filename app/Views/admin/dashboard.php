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

<div class="ds-card p-4 mb-4 <?= ! empty($pendingEvents) ? 'border-warning' : '' ?>">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-0"><i class="bi bi-shield-check text-warning me-2"></i>Event Approval Queue (Super Admin Gate)</h5>
            <div class="small text-muted">Events created by College Presidents or organizers stay hidden until you approve or reject them.</div>
        </div>
        <span class="badge <?= ! empty($pendingEvents) ? 'bg-warning text-dark' : 'bg-success-subtle text-success' ?>">
            <?= (int) ($pendingEventsCount ?? count($pendingEvents ?? [])) ?> Pending Approval
        </span>
    </div>
    <div class="table-responsive">
        <table class="table table-ds table-sm align-middle mb-0">
            <thead>
                <tr><th>Event &amp; Venue</th><th>College</th><th>Created By</th><th>Dates</th><th>Target Status</th><th class="text-end">Super Admin Decision</th></tr>
            </thead>
            <tbody>
                <?php if (empty($pendingEvents)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-3">No events are currently waiting for Super Admin approval.</td></tr>
                <?php else: ?>
                    <?php foreach ($pendingEvents as $pe): ?>
                        <tr>
                            <td>
                                <div class="fw-bold"><?= esc($pe['title']) ?></div>
                                <div class="small text-muted"><?= esc($pe['category_name'] ?? ucfirst($pe['event_type'])) ?> &middot; <?= esc($pe['venue']) ?></div>
                            </td>
                            <td class="small"><?= esc($pe['college_name'] ?? '—') ?></td>
                            <td class="small">
                                <div class="fw-semibold"><?= esc($pe['creator_name'] ?? '—') ?></div>
                                <div class="text-muted"><?= esc($pe['creator_role'] ?? 'Organizer') ?></div>
                            </td>
                            <td class="small text-nowrap"><?= format_ist($pe['start_date'], 'd M Y', false) ?></td>
                            <td>
                                <form action="<?= base_url('admin/events/approve/' . $pe['id']) ?>" method="post" class="d-inline-flex gap-1 align-items-center" id="approveEvForm<?= (int) $pe['id'] ?>">
                                    <?= csrf_field() ?>
                                    <select name="target_status" class="form-select form-select-sm w-auto">
                                        <?php $reqSt = $pe['requested_status'] ?: 'registration_open'; ?>
                                        <?php foreach (['registration_open', 'upcoming', 'ongoing'] as $stOpt): ?>
                                            <option value="<?= $stOpt ?>" <?= $reqSt === $stOpt ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $stOpt)) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </form>
                            </td>
                            <td class="text-end text-nowrap">
                                <button type="submit" form="approveEvForm<?= (int) $pe['id'] ?>" class="btn btn-sm btn-success">
                                    <i class="bi bi-check2-circle me-1"></i>Approve &amp; Post
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger reject-ev-btn" data-bs-toggle="modal" data-bs-target="#rejectEventModal" data-id="<?= (int) $pe['id'] ?>" data-title="<?= esc($pe['title']) ?>">
                                    <i class="bi bi-x-circle me-1"></i>Reject
                                </button>
                                <a href="<?= base_url('teacher/events/manage/' . $pe['id']) ?>" class="btn btn-sm btn-outline-secondary">Inspect</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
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
                        <tr><th>Event</th><th>College</th><th>Rounds</th><th>Approval</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentEvents)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">No events found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recentEvents as $ev): ?>
                                <tr>
                                    <td class="fw-semibold"><?= esc($ev['title']) ?></td>
                                    <td class="small text-muted"><?= esc($ev['college_name'] ?? '—') ?></td>
                                    <td><span class="badge bg-light text-dark border"><?= (int) $ev['total_rounds'] ?></span></td>
                                    <td><?= status_badge($ev['approval_status'] ?? 'approved') ?></td>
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

<div class="modal fade" id="rejectEventModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="rejectEventForm" method="post" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Reject Event Posting</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">Event: <strong id="rejectEventTitle"></strong></p>
                <label class="form-label small fw-semibold">Reason / Feedback for College President *</label>
                <textarea name="approval_remarks" class="form-control" rows="3" required placeholder="Explain what must be revised before Super Admin approves..."></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger">Confirm Reject</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.reject-ev-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.getElementById('rejectEventForm').action = '<?= base_url('admin/events/reject/') ?>' + btn.dataset.id;
            document.getElementById('rejectEventTitle').textContent = btn.dataset.title || '';
        });
    });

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
