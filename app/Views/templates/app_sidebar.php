    <aside id="dsSidebar" class="ds-sidebar">
        <a href="<?= base_url('/') ?>" class="ds-brand">
            <img src="<?= base_url('assets/img/outplay/outplay-mark.svg') ?>" alt="OUTPLAY" width="34" height="34" class="flex-shrink-0">
            <div class="overflow-hidden">
                <div class="op-wordmark lh-1"><span class="op-word-out">OUT</span><span class="op-word-play">PLAY</span></div>
                <div class="text-white-50 text-truncate" style="font-size:0.62rem;letter-spacing:0.14em;">COMPETE &bull; LEARN &bull; GROW</div>
            </div>
        </a>

        <div class="ds-nav-scroll">
            <?php
            $hasAdminTools = $role === 'super_admin'
                || has_any_permission([
                    'users.view', 'users.create', 'users.edit', 'users.toggle',
                    'colleges.view', 'colleges.create', 'colleges.edit', 'colleges.toggle', 'colleges.delete', 'colleges.restore',
                    'expense_types.view', 'expense_types.create', 'expense_types.edit',
                    'audit.logs_view', 'audit.login_view',
                ]);
            $hasOpsTools = has_any_permission([
                'events.view', 'events.manage_view', 'events.create', 'events.edit', 'events.status', 'events.delete',
                'events.rounds_add', 'events.rounds_edit', 'events.rounds_delete', 'events.rules_add', 'events.rules_delete', 'events.topics_add', 'events.topics_generate',
                'participants.view', 'participants.kyc_view', 'participants.approve', 'participants.reject',
                'submissions.view', 'submissions.download', 'submissions.lock', 'submissions.reopen', 'submissions.duplicate_scan', 'submissions.duplicate_resolve', 'submissions.repo_verify',
                'rubrics.view', 'rubrics.create', 'rubrics.criteria_add', 'rubrics.criteria_delete', 'judges.create', 'judges.assign', 'judges.auto_assign',
                'results.view', 'results.calculate', 'results.reopen_eval', 'results.publish',
                'labs.view', 'labs.create', 'labs.image_analyze', 'labs.structure_edit', 'labs.seat_toggle', 'labs.seat_type', 'labs.seat_rotate', 'labs.seat_move', 'labs.seat_add', 'labs.auto_allocate', 'labs.multi_allocate', 'labs.manual_assign', 'labs.unassign',
                'certificates.view', 'certificates.template_view', 'certificates.design', 'certificates.preview', 'certificates.issue', 'certificates.download', 'certificates.revoke',
                'passes.scanner_view', 'passes.scan_checkin', 'passes.checkins_view',
                'expenses.view', 'expenses.attachment_view', 'expenses.export_pdf', 'expenses.create', 'expenses.edit', 'expenses.delete',
                'reports.view', 'reports.export_csv', 'reports.export_pdf', 'reports.formats_manage',
                'core.view', 'core.members_manage', 'core.tasks_create', 'core.tasks_update', 'core.tasks_templates', 'offline.import',
                'meetings.view', 'meetings.create', 'meetings.join', 'meetings.moderate',
                'chatbot.studio',
            ]);
            ?>

            <?php if ($role === 'super_admin'): ?>
                <div class="ds-nav-section">Live Core &amp; Meetings</div>
                <a href="<?= base_url('admin/dashboard') ?>" class="ds-nav-link <?= $isActive('admin/dashboard') ?>"><i class="bi bi-grid-1x2-fill"></i> Dashboard</a>
                <a href="<?= base_url('core') ?>" class="ds-nav-link <?= $isActive('core') ?>"><i class="bi bi-kanban-fill"></i> Core Planning &amp; Offline</a>
                <a href="<?= base_url('meetings') ?>" class="ds-nav-link <?= $isActive('meetings') ?>"><i class="bi bi-camera-video-fill text-danger"></i> Online Meet Studio <span class="badge bg-danger ms-auto">LIVE</span></a>
                <a href="<?= base_url('reports') ?>" class="ds-nav-link <?= $isActive('reports') ?>"><i class="bi bi-file-earmark-richtext"></i> Reports &amp; Formats</a>
                <div class="ds-nav-section">Platform Control</div>
                <a href="<?= base_url('admin/users') ?>" class="ds-nav-link <?= $isActive('admin/users') ?>"><i class="bi bi-people-fill"></i> User & Role Accounts</a>
                <a href="<?= base_url('admin/colleges') ?>" class="ds-nav-link <?= $isActive('admin/colleges') ?>"><i class="bi bi-building-fill"></i> Colleges</a>
                <a href="<?= base_url('admin/expense-categories') ?>" class="ds-nav-link <?= $isActive('admin/expense-categories') ?>"><i class="bi bi-tags-fill"></i> Expense Types</a>
                <a href="<?= base_url('admin/settings') ?>" class="ds-nav-link <?= $isActive('admin/settings') ?>"><i class="bi bi-sliders"></i> Platform Settings</a>
                <a href="<?= base_url('admin/audit-logs') ?>" class="ds-nav-link <?= $isActive('admin/audit-logs') ?>"><i class="bi bi-shield-check"></i> Audit & Security Logs</a>
            <?php else: ?>
                <?php if ($role === 'college_president'): ?>
                    <div class="ds-nav-section">Executive Overview</div>
                    <a href="<?= base_url('president/dashboard') ?>" class="ds-nav-link <?= $isActive('president/dashboard') ?>"><i class="bi bi-grid-1x2-fill"></i> College Dashboard</a>
                <?php elseif ($role === 'teacher'): ?>
                    <div class="ds-nav-section">Coordinator Workspace</div>
                    <a href="<?= base_url('teacher/dashboard') ?>" class="ds-nav-link <?= $isActive('teacher/dashboard') ?>"><i class="bi bi-grid-1x2-fill"></i> Dashboard</a>
                <?php elseif ($role === 'judge'): ?>
                    <div class="ds-nav-section">Anonymous Judging</div>
                    <a href="<?= base_url('judge/dashboard') ?>" class="ds-nav-link <?= $isActive('judge/dashboard') ?>"><i class="bi bi-grid-1x2-fill"></i> Judge Dashboard</a>
                    <?php if (has_permission('evaluations.score')): ?>
                        <a href="<?= base_url('judge/evaluations') ?>" class="ds-nav-link <?= $isActive('judge/evaluations') ?>"><i class="bi bi-shield-lock-fill"></i> Blind Evaluations</a>
                    <?php endif; ?>
                    <?php if (has_any_permission(['meetings.view', 'meetings.join'])): ?>
                        <a href="<?= base_url('meetings') ?>" class="ds-nav-link <?= $isActive('meetings') ?>"><i class="bi bi-camera-video-fill"></i> Online Meet Studio</a>
                    <?php endif; ?>
                <?php elseif ($role === 'student'): ?>
                    <div class="ds-nav-section">Participant Portal</div>
                    <a href="<?= base_url('student/dashboard') ?>" class="ds-nav-link <?= $isActive('student/dashboard') ?>"><i class="bi bi-grid-1x2-fill"></i> My Dashboard</a>
                    <?php if (has_any_permission(['student.events_browse', 'student.event_register'])): ?>
                        <a href="<?= base_url('student/events') ?>" class="ds-nav-link <?= $isActive('student/events') ?>"><i class="bi bi-compass"></i> Browse & Register</a>
                    <?php endif; ?>
                    <?php if (has_any_permission(['meetings.view', 'meetings.join'])): ?>
                        <a href="<?= base_url('meetings') ?>" class="ds-nav-link <?= $isActive('meetings') ?>"><i class="bi bi-camera-video-fill"></i> Online Event Meets</a>
                    <?php endif; ?>
                    <?php if (has_any_permission(['student.teams_view', 'student.teams_add_member', 'student.teams_remove_member', 'student.kyc_submit'])): ?>
                        <a href="<?= base_url('student/teams') ?>" class="ds-nav-link <?= $isActive('student/teams') ?>"><i class="bi bi-people-fill"></i> Teams & KYC</a>
                    <?php endif; ?>
                    <?php if (has_any_permission(['student.submission_view', 'student.submission_submit'])): ?>
                        <a href="<?= base_url('student/submissions') ?>" class="ds-nav-link <?= $isActive('student/submissions') ?>"><i class="bi bi-cloud-arrow-up-fill"></i> Project Submissions</a>
                    <?php endif; ?>
                    <?php if (has_permission('student.passes_view')): ?>
                        <a href="<?= base_url('student/passes') ?>" class="ds-nav-link <?= $isActive('student/passes') ?>"><i class="bi bi-qr-code"></i> Event Passes</a>
                    <?php endif; ?>
                    <?php if (has_permission('student.results_view')): ?>
                        <a href="<?= base_url('student/results') ?>" class="ds-nav-link <?= $isActive('student/results') ?>"><i class="bi bi-bar-chart-steps"></i> Marks & Results</a>
                    <?php endif; ?>
                    <?php if (has_permission('student.certificates_view')): ?>
                        <a href="<?= base_url('student/certificates') ?>" class="ds-nav-link <?= $isActive('student/certificates') ?>"><i class="bi bi-award-fill"></i> My Certificates</a>
                    <?php endif; ?>
                    <?php if (has_any_permission(['student.passes_view', 'student.results_view', 'labs.view'])): ?>
                        <a href="<?= base_url('laboratories/viewer') ?>" class="ds-nav-link <?= $isActive('laboratories/viewer') ?>"><i class="bi bi-box"></i> 3D Lab Seating</a>
                    <?php endif; ?>
                <?php elseif ($role === 'verifier'): ?>
                    <div class="ds-nav-section">Core Committee &amp; Gate</div>
                <?php endif; ?>

                <?php if ($hasAdminTools && $role !== 'super_admin'): ?>
                    <div class="ds-nav-section">Granted Administration</div>
                    <?php if (has_any_permission(['users.view', 'users.create', 'users.edit', 'users.toggle'])): ?>
                        <a href="<?= base_url('admin/users') ?>" class="ds-nav-link <?= $isActive('admin/users') ?>"><i class="bi bi-people-fill"></i> User &amp; Role Accounts</a>
                    <?php endif; ?>
                    <?php if (has_any_permission(['colleges.view', 'colleges.create', 'colleges.edit', 'colleges.toggle', 'colleges.delete', 'colleges.restore'])): ?>
                        <a href="<?= base_url('admin/colleges') ?>" class="ds-nav-link <?= $isActive('admin/colleges') ?>"><i class="bi bi-building-fill"></i> Colleges</a>
                    <?php endif; ?>
                    <?php if (has_any_permission(['expense_types.view', 'expense_types.create', 'expense_types.edit'])): ?>
                        <a href="<?= base_url('admin/expense-categories') ?>" class="ds-nav-link <?= $isActive('admin/expense-categories') ?>"><i class="bi bi-tags-fill"></i> Expense Types</a>
                    <?php endif; ?>
                    <?php if (has_any_permission(['audit.logs_view', 'audit.login_view'])): ?>
                        <a href="<?= base_url('admin/audit-logs') ?>" class="ds-nav-link <?= $isActive('admin/audit-logs') ?>"><i class="bi bi-shield-check"></i> Audit &amp; Security Logs</a>
                    <?php endif; ?>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($hasOpsTools): ?>
                <div class="ds-nav-section">Operations</div>
                <?php if ($role !== 'super_admin' && has_any_permission(['core.view', 'core.members_manage', 'core.tasks_create', 'core.tasks_update', 'offline.import'])): ?>
                    <a href="<?= base_url('core') ?>" class="ds-nav-link <?= $isActive('core') ?>"><i class="bi bi-kanban-fill"></i> Core Planning &amp; Offline</a>
                <?php endif; ?>
                <?php if ($role !== 'super_admin' && has_any_permission(['meetings.view', 'meetings.create', 'meetings.join'])): ?>
                    <a href="<?= base_url('meetings') ?>" class="ds-nav-link <?= $isActive('meetings') ?>"><i class="bi bi-camera-video-fill text-danger"></i> Online Meet Studio</a>
                <?php endif; ?>
                <?php if (has_any_permission(['events.view', 'events.manage_view', 'participants.view', 'submissions.view', 'rubrics.view', 'judges.assign', 'results.view', 'certificates.view'])): ?>
                    <a href="<?= base_url('teacher/workflow') ?>" class="ds-nav-link <?= $isActive('teacher/workflow') ?>"><i class="bi bi-diagram-3-fill"></i> Event Workflow Pipeline</a>
                <?php endif; ?>
                <?php if (has_any_permission(['events.view', 'events.create', 'events.edit', 'events.delete'])): ?>
                    <a href="<?= base_url('teacher/events') ?>" class="ds-nav-link <?= $isActive('teacher/events') ?>"><i class="bi bi-calendar-event"></i> Events &amp; Rounds</a>
                <?php endif; ?>
                <?php if (has_any_permission(['participants.view', 'participants.approve', 'participants.reject'])): ?>
                    <a href="<?= base_url('teacher/participants') ?>" class="ds-nav-link <?= $isActive('teacher/participants') ?>"><i class="bi bi-person-badge"></i> Registrations &amp; KYC</a>
                <?php endif; ?>
                <?php if (has_any_permission(['submissions.view', 'submissions.lock', 'submissions.reopen', 'submissions.duplicate_scan', 'submissions.duplicate_resolve', 'submissions.repo_verify'])): ?>
                    <a href="<?= base_url('teacher/submissions') ?>" class="ds-nav-link <?= $isActive('teacher/submissions') ?>"><i class="bi bi-folder-check"></i> Submissions &amp; Integrity</a>
                <?php endif; ?>
                <?php if (has_any_permission(['rubrics.view', 'rubrics.create', 'rubrics.criteria_add', 'rubrics.criteria_delete', 'judges.create', 'judges.assign', 'judges.auto_assign'])): ?>
                    <a href="<?= base_url('teacher/rubrics') ?>" class="ds-nav-link <?= $isActive('teacher/rubrics') ?>"><i class="bi bi-list-check"></i> Rubrics &amp; Judges</a>
                <?php endif; ?>
                <?php if (has_any_permission(['results.view', 'results.calculate', 'results.reopen_eval', 'results.publish'])): ?>
                    <a href="<?= base_url('teacher/results') ?>" class="ds-nav-link <?= $isActive('teacher/results') ?>"><i class="bi bi-trophy"></i> Results &amp; Audit</a>
                <?php endif; ?>
                <?php if (has_any_permission(['labs.view', 'labs.create', 'labs.image_analyze', 'labs.structure_edit', 'labs.auto_allocate', 'labs.multi_allocate', 'labs.manual_assign'])): ?>
                    <a href="<?= base_url('laboratories') ?>" class="ds-nav-link <?= $isActive('laboratories') ?>"><i class="bi bi-pc-display"></i> 3D Lab Allocation</a>
                <?php endif; ?>
                <?php if (has_any_permission(['certificates.view', 'certificates.template_view', 'certificates.design', 'certificates.issue', 'certificates.revoke'])): ?>
                    <a href="<?= base_url('certificates') ?>" class="ds-nav-link <?= $isActive('certificates') ?>"><i class="bi bi-award"></i> Certificates</a>
                <?php endif; ?>
                <?php if (has_permission('passes.scanner_view')): ?>
                    <a href="<?= base_url('passes/scanner') ?>" class="ds-nav-link <?= $isActive('passes/scanner') ?>"><i class="bi bi-qr-code-scan"></i> Event Pass Scanner</a>
                <?php endif; ?>
                <?php if (has_permission('passes.checkins_view')): ?>
                    <a href="<?= base_url('passes/checkins') ?>" class="ds-nav-link <?= $isActive('passes/checkins') ?>"><i class="bi bi-list-check"></i> Check-In Log</a>
                <?php endif; ?>
                <?php if (has_any_permission(['expenses.view', 'expenses.create', 'expenses.edit', 'expenses.delete'])): ?>
                    <a href="<?= base_url('expenses') ?>" class="ds-nav-link <?= $isActive('expenses') ?>"><i class="bi bi-cash-stack"></i> Expense Management</a>
                <?php endif; ?>
                <?php if (has_any_permission(['reports.view', 'reports.export_csv', 'reports.export_pdf'])): ?>
                    <a href="<?= base_url('reports') ?>" class="ds-nav-link <?= $isActive('reports') ?>"><i class="bi bi-bar-chart-line"></i> Reports &amp; Analytics</a>
                <?php endif; ?>
                <?php if (has_permission('chatbot.studio')): ?>
                    <a href="<?= base_url('chatbot/manage') ?>" class="ds-nav-link <?= $isActive('chatbot/manage') ?>"><i class="bi bi-stars"></i> AI Insights Studio</a>
                <?php endif; ?>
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
            <div class="d-flex align-items-center gap-3 min-w-0">
                <button type="button" id="dsSidebarToggle" class="btn btn-light btn-sm border" aria-label="Toggle Sidebar"><i class="bi bi-list fs-5"></i></button>
                <div class="min-w-0">
                    <nav class="ds-breadcrumb" aria-label="Breadcrumb">
                        <span>OUTPLAY</span>
                        <span aria-hidden="true">/</span>
                        <span><?= esc($user['role_display'] ?? 'Workspace') ?></span>
                        <span aria-hidden="true">/</span>
                        <span class="crumb-active text-truncate"><?= esc($pageTitle ?? 'Dashboard') ?></span>
                    </nav>
                    <h1 class="h5 fw-bold mb-0 text-truncate"><?= esc($pageTitle ?? 'Dashboard') ?></h1>
                    <?php if (! empty($pageSubtitle)): ?>
                        <div class="text-muted text-truncate" style="font-size:0.74rem;"><?= esc($pageSubtitle) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-light text-dark border d-none d-md-inline-flex align-items-center gap-1 py-2 px-2">
                    <i class="bi bi-building text-primary"></i> <?= esc($user['college_name'] ?? 'Platform') ?>
                </span>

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
