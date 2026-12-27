<?php
$user      = $currentUser ?? current_user();
$role      = $user['role'] ?? '';
$uriPath   = trim(service('uri')->getPath(), '/');
$isActive  = static fn (string $prefix): string => str_starts_with($uriPath, trim($prefix, '/')) ? 'active' : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= csrf_hash() ?>">
    <meta name="base-url" content="<?= base_url() ?>">
    <title><?= esc($pageTitle ?? 'Dashboard') ?> — OUTPLAY</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="<?= base_url('assets/css/app.css?v=7') ?>" rel="stylesheet">
    <?= $extraHead ?? '' ?>
</head>
<body>
<div id="dsSidebarBackdrop" class="ds-sidebar-backdrop"></div>

<div class="ds-wrapper">
    <aside id="dsSidebar" class="ds-sidebar">
        <a href="<?= base_url('/') ?>" class="ds-brand">
            <div class="ds-brand-mark">O</div>
            <div class="overflow-hidden">
                <div class="fw-bold lh-sm text-truncate">OUTPLAY</div>
                <div class="text-white-50 text-truncate" style="font-size:0.7rem;">Hackathon & Event Suite</div>
            </div>
        </a>

        <div class="ds-nav-scroll">
            <?php if ($role === 'super_admin'): ?>
                <div class="ds-nav-section">Live Planning &amp; Core</div>
                <a href="<?= base_url('admin/dashboard') ?>" class="ds-nav-link <?= $isActive('admin/dashboard') ?>"><i class="bi bi-grid-1x2-fill"></i> Dashboard</a>
                <a href="<?= base_url('core') ?>" class="ds-nav-link <?= $isActive('core') ?>"><i class="bi bi-kanban-fill"></i> Core Planning &amp; Offline</a>
                <a href="<?= base_url('meetings') ?>" class="ds-nav-link <?= $isActive('meetings') ?>"><i class="bi bi-camera-video-fill text-danger"></i> Online Meet Studio <span class="badge bg-danger ms-auto">LIVE</span></a>
                <a href="<?= base_url('reports') ?>" class="ds-nav-link <?= $isActive('reports') ?>"><i class="bi bi-file-earmark-richtext"></i> Reports &amp; Custom Formats</a>
                <div class="ds-nav-section">Operations</div>
                <a href="<?= base_url('teacher/workflow') ?>" class="ds-nav-link <?= $isActive('teacher/workflow') ?>"><i class="bi bi-diagram-3"></i> Operations Workflow</a>
                <a href="<?= base_url('teacher/events') ?>" class="ds-nav-link <?= $isActive('teacher/events') ?>"><i class="bi bi-calendar-event"></i> All Events</a>
                <a href="<?= base_url('teacher/participants') ?>" class="ds-nav-link <?= $isActive('teacher/participants') ?>"><i class="bi bi-person-badge"></i> Registrations &amp; KYC</a>
                <a href="<?= base_url('teacher/submissions') ?>" class="ds-nav-link <?= $isActive('teacher/submissions') ?>"><i class="bi bi-folder-check"></i> Submissions &amp; Integrity</a>
                <a href="<?= base_url('teacher/rubrics') ?>" class="ds-nav-link <?= $isActive('teacher/rubrics') ?>"><i class="bi bi-list-check"></i> Rubrics &amp; Judges</a>
                <a href="<?= base_url('teacher/results') ?>" class="ds-nav-link <?= $isActive('teacher/results') ?>"><i class="bi bi-trophy"></i> Results &amp; Audit</a>
                <a href="<?= base_url('laboratories') ?>" class="ds-nav-link <?= $isActive('laboratories') ?>"><i class="bi bi-pc-display"></i> 3D Lab Allocation</a>
                <a href="<?= base_url('certificates') ?>" class="ds-nav-link <?= $isActive('certificates') ?>"><i class="bi bi-award"></i> Certificates</a>
                <a href="<?= base_url('passes/scanner') ?>" class="ds-nav-link <?= $isActive('passes') ?>"><i class="bi bi-qr-code-scan"></i> Event Pass Scanner</a>
                <a href="<?= base_url('expenses') ?>" class="ds-nav-link <?= $isActive('expenses') ?>"><i class="bi bi-cash-stack"></i> Expense Management</a>
                <a href="<?= base_url('chatbot/manage') ?>" class="ds-nav-link <?= $isActive('chatbot/manage') ?>"><i class="bi bi-stars"></i> AI Insights Studio</a>
                <div class="ds-nav-section">Platform Control</div>
                <a href="<?= base_url('admin/users') ?>" class="ds-nav-link <?= $isActive('admin/users') ?>"><i class="bi bi-people-fill"></i> User &amp; Role Accounts</a>
                <a href="<?= base_url('admin/colleges') ?>" class="ds-nav-link <?= $isActive('admin/colleges') ?>"><i class="bi bi-building-fill"></i> Colleges</a>
                <a href="<?= base_url('admin/expense-categories') ?>" class="ds-nav-link <?= $isActive('admin/expense-categories') ?>"><i class="bi bi-tags-fill"></i> Expense Types</a>
                <a href="<?= base_url('admin/settings') ?>" class="ds-nav-link <?= $isActive('admin/settings') ?>"><i class="bi bi-sliders"></i> Platform Settings</a>
                <a href="<?= base_url('admin/audit-logs') ?>" class="ds-nav-link <?= $isActive('admin/audit-logs') ?>"><i class="bi bi-shield-check"></i> Audit &amp; Security Logs</a>
            <?php elseif ($role === 'college_president'): ?>
                <div class="ds-nav-section">Executive Overview</div>
                <a href="<?= base_url('president/dashboard') ?>" class="ds-nav-link <?= $isActive('president/dashboard') ?>"><i class="bi bi-grid-1x2-fill"></i> College Dashboard</a>
                <a href="<?= base_url('teacher/events') ?>" class="ds-nav-link <?= $isActive('teacher/events') ?>"><i class="bi bi-calendar-event"></i> College Events</a>
                <a href="<?= base_url('teacher/participants') ?>" class="ds-nav-link <?= $isActive('teacher/participants') ?>"><i class="bi bi-people"></i> Participants & KYC</a>
                <a href="<?= base_url('teacher/results') ?>" class="ds-nav-link <?= $isActive('teacher/results') ?>"><i class="bi bi-trophy"></i> Evaluation & Results</a>
                <a href="<?= base_url('core') ?>" class="ds-nav-link <?= $isActive('core') ?>"><i class="bi bi-kanban"></i> Core Planning &amp; Offline</a>
                <a href="<?= base_url('meetings') ?>" class="ds-nav-link <?= $isActive('meetings') ?>"><i class="bi bi-camera-video"></i> Online Meet Studio</a>
                <a href="<?= base_url('laboratories') ?>" class="ds-nav-link <?= $isActive('laboratories') ?>"><i class="bi bi-pc-display"></i> 3D Lab Allocation</a>
                <a href="<?= base_url('expenses') ?>" class="ds-nav-link <?= $isActive('expenses') ?>"><i class="bi bi-receipt"></i> Expense Review</a>
                <a href="<?= base_url('certificates') ?>" class="ds-nav-link <?= $isActive('certificates') ?>"><i class="bi bi-award"></i> Certificates</a>
                <a href="<?= base_url('passes/scanner') ?>" class="ds-nav-link <?= $isActive('passes') ?>"><i class="bi bi-qr-code-scan"></i> Pass Check-In</a>
                <a href="<?= base_url('reports') ?>" class="ds-nav-link <?= $isActive('reports') ?>"><i class="bi bi-graph-up-arrow"></i> Analytics & Reports</a>

            <?php elseif ($role === 'teacher'): ?>
                <div class="ds-nav-section">Coordinator Workspace</div>
                <a href="<?= base_url('teacher/dashboard') ?>" class="ds-nav-link <?= $isActive('teacher/dashboard') ?>"><i class="bi bi-grid-1x2-fill"></i> Dashboard</a>
                <a href="<?= base_url('teacher/events') ?>" class="ds-nav-link <?= $isActive('teacher/events') ?>"><i class="bi bi-calendar-plus"></i> Events & Rounds</a>
                <a href="<?= base_url('teacher/participants') ?>" class="ds-nav-link <?= $isActive('teacher/participants') ?>"><i class="bi bi-person-check"></i> Registrations & KYC</a>
                <a href="<?= base_url('teacher/submissions') ?>" class="ds-nav-link <?= $isActive('teacher/submissions') ?>"><i class="bi bi-git"></i> Submissions & Integrity</a>
                <a href="<?= base_url('teacher/rubrics') ?>" class="ds-nav-link <?= $isActive('teacher/rubrics') ?>"><i class="bi bi-clipboard2-check"></i> Rubrics & Judges</a>
                <a href="<?= base_url('teacher/results') ?>" class="ds-nav-link <?= $isActive('teacher/results') ?>"><i class="bi bi-trophy-fill"></i> Results & Audit</a>
                <div class="ds-nav-section">Automation & Operations</div>
                <a href="<?= base_url('core') ?>" class="ds-nav-link <?= $isActive('core') ?>"><i class="bi bi-kanban-fill"></i> Core Planning &amp; Offline</a>
                <a href="<?= base_url('meetings') ?>" class="ds-nav-link <?= $isActive('meetings') ?>"><i class="bi bi-camera-video-fill"></i> Online Meet Studio</a>
                <a href="<?= base_url('laboratories') ?>" class="ds-nav-link <?= $isActive('laboratories') ?>"><i class="bi bi-pc-display-horizontal"></i> 3D Lab Allocation</a>
                <a href="<?= base_url('certificates') ?>" class="ds-nav-link <?= $isActive('certificates') ?>"><i class="bi bi-award-fill"></i> Certificates</a>
                <a href="<?= base_url('passes/scanner') ?>" class="ds-nav-link <?= $isActive('passes') ?>"><i class="bi bi-qr-code-scan"></i> Event Pass Scanner</a>
                <a href="<?= base_url('expenses') ?>" class="ds-nav-link <?= $isActive('expenses') ?>"><i class="bi bi-wallet2"></i> Expense Management</a>
                <a href="<?= base_url('reports') ?>" class="ds-nav-link <?= $isActive('reports') ?>"><i class="bi bi-bar-chart-fill"></i> Reports & Exports</a>
                <a href="<?= base_url('chatbot/manage') ?>" class="ds-nav-link <?= $isActive('chatbot/manage') ?>"><i class="bi bi-stars"></i> AI Insights Studio</a>

            <?php elseif ($role === 'judge'): ?>
                <div class="ds-nav-section">Anonymous Judging</div>
                <a href="<?= base_url('judge/dashboard') ?>" class="ds-nav-link <?= $isActive('judge/dashboard') ?>"><i class="bi bi-grid-1x2-fill"></i> Judge Dashboard</a>
                <a href="<?= base_url('judge/evaluations') ?>" class="ds-nav-link <?= $isActive('judge/evaluations') ?>"><i class="bi bi-shield-lock-fill"></i> Blind Evaluations</a>
                <a href="<?= base_url('meetings') ?>" class="ds-nav-link <?= $isActive('meetings') ?>"><i class="bi bi-camera-video"></i> Online Meet Studio</a>

            <?php elseif ($role === 'student'): ?>
                <div class="ds-nav-section">Participant Portal</div>
                <a href="<?= base_url('student/dashboard') ?>" class="ds-nav-link <?= $isActive('student/dashboard') ?>"><i class="bi bi-grid-1x2-fill"></i> My Dashboard</a>
                <a href="<?= base_url('student/events') ?>" class="ds-nav-link <?= $isActive('student/events') ?>"><i class="bi bi-compass"></i> Browse & Register</a>
                <a href="<?= base_url('meetings') ?>" class="ds-nav-link <?= $isActive('meetings') ?>"><i class="bi bi-camera-video"></i> Online Event Meets</a>
                <a href="<?= base_url('student/teams') ?>" class="ds-nav-link <?= $isActive('student/teams') ?>"><i class="bi bi-people-fill"></i> Teams & KYC</a>
                <a href="<?= base_url('student/submissions') ?>" class="ds-nav-link <?= $isActive('student/submissions') ?>"><i class="bi bi-cloud-arrow-up-fill"></i> Project Submissions</a>
                <a href="<?= base_url('student/passes') ?>" class="ds-nav-link <?= $isActive('student/passes') ?>"><i class="bi bi-qr-code"></i> Event Passes</a>
                <a href="<?= base_url('student/results') ?>" class="ds-nav-link <?= $isActive('student/results') ?>"><i class="bi bi-bar-chart-steps"></i> Marks & Results</a>
                <a href="<?= base_url('student/certificates') ?>" class="ds-nav-link <?= $isActive('student/certificates') ?>"><i class="bi bi-award-fill"></i> My Certificates</a>
                <a href="<?= base_url('laboratories/viewer') ?>" class="ds-nav-link <?= $isActive('laboratories/viewer') ?>"><i class="bi bi-box"></i> 3D Lab Seating</a>

            <?php elseif ($role === 'verifier'): ?>
                <div class="ds-nav-section">Core Committee &amp; Gate</div>
                <a href="<?= base_url('core') ?>" class="ds-nav-link <?= $isActive('core') ?>"><i class="bi bi-kanban-fill"></i> Core Work &amp; Planning</a>
                <a href="<?= base_url('meetings') ?>" class="ds-nav-link <?= $isActive('meetings') ?>"><i class="bi bi-camera-video-fill"></i> Online Meet Studio</a>
                <a href="<?= base_url('passes/scanner') ?>" class="ds-nav-link <?= $isActive('passes/scanner') ?>"><i class="bi bi-qr-code-scan"></i> QR Pass Scanner</a>
                <a href="<?= base_url('passes/checkins') ?>" class="ds-nav-link <?= $isActive('passes/checkins') ?>"><i class="bi bi-list-check"></i> Check-In Log</a>
                <a href="<?= base_url('laboratories') ?>" class="ds-nav-link <?= $isActive('laboratories') ?>"><i class="bi bi-pc-display"></i> 3D Lab Allocation</a>
            <?php endif; ?>

            <div class="ds-nav-section">General</div>
            <a href="<?= base_url('notifications') ?>" class="ds-nav-link <?= $isActive('notifications') ?>">
                <i class="bi bi-bell"></i> Notifications
                <?php if (($unreadNotifications ?? 0) > 0): ?>
                    <span class="badge rounded-pill bg-danger ms-auto"><?= (int) $unreadNotifications ?></span>
                <?php endif; ?>
            </a>
            <a href="<?= base_url('verify-certificate') ?>" class="ds-nav-link <?= $isActive('verify-certificate') ?>"><i class="bi bi-patch-check"></i> Verify Certificate</a>
        </div>

        <div class="p-3 border-top border-white border-opacity-10">
            <div class="d-flex align-items-center gap-2">
                <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold flex-shrink-0" style="width:36px;height:36px;">
                    <?= esc(strtoupper(substr($user['name'] ?? 'U', 0, 1))) ?>
                </div>
                <div class="overflow-hidden flex-grow-1">
                    <div class="text-white small fw-semibold text-truncate"><?= esc($user['name'] ?? '') ?></div>
                    <div class="text-white-50 text-truncate" style="font-size:0.72rem;"><?= esc($user['role_display'] ?? '') ?></div>
                </div>
                <a href="<?= base_url('logout') ?>" class="btn btn-sm btn-outline-light border-0" title="Sign Out"><i class="bi bi-box-arrow-right"></i></a>
            </div>
        </div>
    </aside>

    <div class="ds-main">
        <header class="ds-topbar">
            <div class="d-flex align-items-center gap-3">
                <button type="button" id="dsSidebarToggle" class="btn btn-light btn-sm border"><i class="bi bi-list fs-5"></i></button>
                <div>
                    <h1 class="h6 fw-bold mb-0"><?= esc($pageTitle ?? 'Dashboard') ?></h1>
                    <?php if (! empty($pageSubtitle)): ?>
                        <div class="text-muted" style="font-size:0.75rem;"><?= esc($pageSubtitle) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-light text-dark border d-none d-md-inline-flex align-items-center gap-1 py-2 px-2">
                    <i class="bi bi-building text-primary"></i> <?= esc($user['college_name'] ?? 'Platform') ?>
                </span>

                <!-- Notifications Dropdown -->
                <div class="dropdown">
                    <button class="btn btn-light btn-sm border position-relative" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-bell"></i>
                        <span id="dsNotifBadge" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger <?= ($unreadNotifications ?? 0) > 0 ? '' : 'd-none' ?>" style="font-size:0.65rem;">
                            <?= (int) ($unreadNotifications ?? 0) ?>
                        </span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end shadow-lg border-0 p-0" style="width:330px;">
                        <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
                            <span class="fw-bold small">Notifications <span class="badge bg-success-subtle text-success ms-1" style="font-size:0.65rem;">Live</span></span>
                            <button type="button" id="dsMarkAllReadBtn" class="btn btn-link btn-sm p-0 text-decoration-none">Mark all read</button>
                        </div>
                        <div id="dsNotifList" style="max-height:300px;overflow-y:auto;">
                            <?php if (empty($recentNotifications)): ?>
                                <div class="p-4 text-center text-muted small">No notifications yet.</div>
                            <?php else: ?>
                                <?php foreach ($recentNotifications as $n): ?>
                                    <a href="<?= ! empty($n['action_url']) ? base_url(ltrim($n['action_url'], '/')) : base_url('notifications') ?>"
                                       class="dropdown-item py-2 px-3 border-bottom text-wrap ds-notif-unread <?= (int) $n['is_read'] === 0 ? 'bg-light fw-semibold' : '' ?>">
                                        <div class="small"><?= esc($n['title']) ?></div>
                                        <div class="text-muted" style="font-size:0.75rem;"><?= esc(mb_strimwidth($n['message'], 0, 80, '...')) ?></div>
                                        <div class="text-muted mt-1" style="font-size:0.68rem;"><?= time_ago($n['created_at']) ?></div>
                                    </a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        <a href="<?= base_url('notifications') ?>" class="dropdown-item text-center small text-primary py-2 fw-semibold">View all notifications</a>
                    </div>
                </div>

                <!-- Profile Dropdown -->
                <div class="dropdown">
                    <button class="btn btn-light btn-sm border d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown">
                        <span class="rounded-circle bg-primary-subtle text-primary fw-bold d-inline-flex align-items-center justify-content-center" style="width:24px;height:24px;font-size:0.75rem;">
                            <?= esc(strtoupper(substr($user['name'] ?? 'U', 0, 1))) ?>
                        </span>
                        <span class="d-none d-sm-inline small fw-semibold"><?= esc($user['name'] ?? '') ?></span>
                        <i class="bi bi-chevron-down small"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow border-0">
                        <li class="px-3 py-2 border-bottom">
                            <div class="small fw-bold"><?= esc($user['name'] ?? '') ?></div>
                            <div class="text-muted" style="font-size:0.75rem;"><?= esc($user['email'] ?? '') ?></div>
                            <span class="badge bg-primary-subtle text-primary mt-1"><?= esc($user['role_display'] ?? '') ?></span>
                        </li>
                        <li><a class="dropdown-item small py-2" href="<?= base_url('profile') ?>"><i class="bi bi-person-gear me-2"></i> Profile & Password</a></li>
                        <li><a class="dropdown-item small py-2" href="<?= base_url('notifications') ?>"><i class="bi bi-bell me-2"></i> Notifications</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item small py-2 text-danger" href="<?= base_url('logout') ?>"><i class="bi bi-box-arrow-right me-2"></i> Sign Out</a></li>
                    </ul>
                </div>
            </div>
        </header>

        <main class="ds-content">
            <?php if (session()->getFlashdata('success')): ?>
                <div class="alert alert-success alert-dismissible fade show alert-auto-dismiss border-0 shadow-sm" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i><?= esc(session()->getFlashdata('success')) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            <?php if (session()->getFlashdata('error')): ?>
                <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i><?= esc(session()->getFlashdata('error')) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            <?php if (session()->getFlashdata('warning')): ?>
                <div class="alert alert-warning alert-dismissible fade show border-0 shadow-sm" role="alert">
                    <i class="bi bi-exclamation-circle-fill me-2"></i><?= esc(session()->getFlashdata('warning')) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?= $pageContent ?? '' ?>
        </main>

        <footer class="px-4 py-3 border-top bg-white text-muted small d-flex flex-wrap justify-content-between gap-2">
            <span><strong>OUTPLAY</strong> — Event Management, Hackathon Evaluation & Automation Platform</span>
            <span>CodeIgniter 4 + MySQL | Role: <?= esc($user['role_display'] ?? 'User') ?></span>
        </footer>
    </div>
</div>

<div id="dsToastContainer" class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 1090;"></div>

<?= view('chatbot/widget', ['currentUser' => $user]) ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script src="<?= base_url('assets/js/app.js?v=11') ?>"></script>
<?= $extraScripts ?? '' ?>
</body>
</html>
