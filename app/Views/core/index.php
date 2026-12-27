<?php
$canManageCore = has_permission('core.members_manage');
$canCreateTask = has_permission('core.tasks_create');
$canUpdateTask = has_permission('core.tasks_update');
$canTemplates  = has_permission('core.tasks_templates');
$canImport     = has_permission('offline.import');
$sum           = $analytics['summary'];
$phases        = $analytics['phases'];
$genCreds      = session()->getFlashdata('generated_core_credentials');
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form method="get" action="<?= base_url('core') ?>" class="d-flex flex-wrap gap-2 align-items-center">
        <input type="hidden" name="tab" value="<?= esc($activeTab) ?>">
        <select name="event_id" class="form-select form-select-sm" style="min-width:260px;" onchange="this.form.submit()">
            <?php foreach ($events as $ev): ?>
                <option value="<?= (int) $ev['id'] ?>" <?= $activeEventId == $ev['id'] ? 'selected' : '' ?>>
                    <?= esc($ev['title']) ?> (<?= esc(strtoupper((string) ($ev['delivery_mode'] ?? 'offline'))) ?>)
                </option>
            <?php endforeach; ?>
        </select>
        <?php if ($activeEvent): ?>
            <span class="badge bg-light text-dark border">
                Type: <?= esc($activeEvent['custom_event_label'] ?: ucwords(str_replace('_', ' ', (string) $activeEvent['event_type']))) ?>
            </span>
            <span class="badge bg-<?= ($activeEvent['delivery_mode'] ?? 'offline') === 'online' ? 'info text-dark' : (($activeEvent['delivery_mode'] ?? 'offline') === 'hybrid' ? 'primary' : 'secondary') ?>">
                <?= esc(strtoupper((string) ($activeEvent['delivery_mode'] ?? 'offline'))) ?>
            </span>
        <?php endif; ?>
    </form>

    <div class="d-flex flex-wrap gap-2">
        <?php if ($activeEventId > 0 && $canCreateTask): ?>
            <form action="<?= base_url('core/tasks/load-common/' . $activeEventId) ?>" method="post" class="d-inline">
                <?= csrf_field() ?>
                <button class="btn btn-sm btn-outline-primary fw-semibold">
                    <i class="bi bi-lightning-charge me-1"></i>Load Common Event Checklist
                </button>
            </form>
        <?php endif; ?>
        <a href="<?= base_url('meetings?event_id=' . $activeEventId) ?>" class="btn btn-sm btn-danger fw-semibold">
            <i class="bi bi-camera-video me-1"></i>Open Core Online Meet
        </a>
    </div>
</div>

<?php if (! empty($genCreds) && is_array($genCreds)): ?>
    <div class="alert alert-info border-0 shadow-sm mb-3">
        <div class="fw-bold mb-1"><i class="bi bi-key me-1"></i>Generated Core Committee Logins (Save & Share with Team)</div>
        <div class="table-responsive">
            <table class="table table-sm table-bordered bg-white text-dark mb-0 small">
                <thead><tr><th>Name</th><th>Post</th><th>Email</th><th>Username</th><th>Temporary Password</th></tr></thead>
                <tbody>
                    <?php foreach ($genCreds as $gc): ?>
                        <tr>
                            <td><?= esc($gc['name']) ?></td>
                            <td><?= esc($gc['post']) ?></td>
                            <td><?= esc($gc['email']) ?></td>
                            <td><code><?= esc($gc['username']) ?></code></td>
                            <td><code><?= esc($gc['temp_password']) ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<!-- LIVE TIMELINESS SUMMARY CARDS -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="ds-card p-3">
            <div class="text-muted small">Before Event (Planning)</div>
            <div class="h4 fw-bold mb-0"><?= (int) $phases['before']['done'] ?> / <?= (int) $phases['before']['total'] ?></div>
            <div class="small text-<?= $phases['before']['overdue'] > 0 ? 'danger' : 'success' ?>"><?= (int) $phases['before']['overdue'] ?> overdue</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="ds-card p-3">
            <div class="text-muted small">On-Day Execution</div>
            <div class="h4 fw-bold mb-0"><?= (int) $phases['on_day']['done'] ?> / <?= (int) $phases['on_day']['total'] ?></div>
            <div class="small text-<?= $phases['on_day']['overdue'] > 0 ? 'danger' : 'success' ?>"><?= (int) $phases['on_day']['overdue'] ?> overdue</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="ds-card p-3">
            <div class="text-muted small">After Event (Closure)</div>
            <div class="h4 fw-bold mb-0"><?= (int) $phases['after']['done'] ?> / <?= (int) $phases['after']['total'] ?></div>
            <div class="small text-<?= $phases['after']['overdue'] > 0 ? 'danger' : 'success' ?>"><?= (int) $phases['after']['overdue'] ?> overdue</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="ds-card p-3">
            <div class="text-muted small">On-Time SLA Status</div>
            <div class="h4 fw-bold mb-0 text-success"><?= (int) $sum['on_time'] ?> On Time</div>
            <div class="small text-muted"><?= (int) $sum['late'] ?> late · <span class="text-danger fw-semibold"><?= (int) $sum['overdue'] ?> overdue</span></div>
        </div>
    </div>
</div>

<!-- 4 CORE HUB TABS -->
<ul class="nav nav-pills mb-4 gap-2">
    <?php
    $hubTabs = [
        'timeline'  => '<i class="bi bi-calendar2-check me-1"></i>Pre / On-Day / After Work & Deadlines (' . count($tasks) . ')',
        'members'   => '<i class="bi bi-people-fill me-1"></i>Core Team, Posts & Logins (' . count($members) . ')',
        'offline'   => '<i class="bi bi-file-earmark-spreadsheet me-1"></i>Offline CSV Data Import (Participants / Judges / Core)',
        'templates' => '<i class="bi bi-collection me-1"></i>Common Work Library (' . count($templates) . ')',
    ];
    foreach ($hubTabs as $tk => $tl):
    ?>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === $tk ? 'active' : 'border border-secondary text-light' ?>"
               href="<?= base_url('core?event_id=' . $activeEventId . '&tab=' . $tk) ?>">
                <?= $tl ?>
            </a>
        </li>
    <?php endforeach; ?>
</ul>

<?php if ($activeTab === 'timeline'): ?>
    <div class="row g-4">
        <?php if ($canCreateTask && $activeEventId > 0): ?>
            <div class="col-lg-4">
                <div class="ds-card p-4">
                    <h5 class="fw-bold mb-3"><i class="bi bi-plus-circle me-2 text-primary"></i>Assign Core Work</h5>
                    <form action="<?= base_url('core/tasks/create/' . $activeEventId) ?>" method="post" class="row g-2">
                        <?= csrf_field() ?>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Work / Task Title *</label>
                            <input type="text" name="title" class="form-control form-control-sm" placeholder="e.g. Confirm Auditorium Sound & Lighting" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Event Stage *</label>
                            <select name="phase" class="form-select form-select-sm">
                                <option value="before">Before Event (Planning)</option>
                                <option value="on_day">On-Day (Execution)</option>
                                <option value="after">After Event (Closure)</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Priority</label>
                            <select name="priority" class="form-select form-select-sm">
                                <option value="high">High</option>
                                <option value="medium" selected>Medium</option>
                                <option value="low">Low</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Assign To Core Member</label>
                            <select name="core_member_id" class="form-select form-select-sm">
                                <option value="">Assign by Post Only</option>
                                <?php foreach ($members as $m): ?>
                                    <option value="<?= (int) $m['id'] ?>"><?= esc($m['full_name']) ?> — <?= esc($m['post_title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Core Post / Duty Label</label>
                            <input type="text" name="assigned_post" class="form-control form-control-sm" placeholder="e.g. Logistics Head / Stage Lead">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Deadline (IST) *</label>
                            <input type="datetime-local" name="due_at" class="form-control form-control-sm" value="<?= date('Y-m-d\TH:i', strtotime('+2 days')) ?>" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Instructions</label>
                            <textarea name="description" rows="2" class="form-control form-control-sm" placeholder="Specific checklist notes or deliverables"></textarea>
                        </div>
                        <div class="col-12 mt-2">
                            <button class="btn btn-primary btn-sm w-100 fw-semibold">Assign Task & Track Deadline</button>
                        </div>
                    </form>
                </div>

                <!-- CORE MEMBER TIMELINESS SCOREBOARD -->
                <div class="ds-card p-4 mt-4">
                    <h6 class="fw-bold mb-3"><i class="bi bi-speedometer2 me-2 text-success"></i>Core Timeliness Scorecard</h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-ds mb-0 small">
                            <thead><tr><th>Member / Post</th><th>On Time</th><th>Late/Over</th><th>SLA</th></tr></thead>
                            <tbody>
                                <?php if (empty($analytics['scoreboard'])): ?>
                                    <tr><td colspan="4" class="text-muted text-center py-3">Assign tasks to view timeliness score.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($analytics['scoreboard'] as $sb): ?>
                                        <tr>
                                            <td><strong><?= esc($sb['name']) ?></strong><div class="text-muted" style="font-size:0.72rem;"><?= esc($sb['post']) ?></div></td>
                                            <td class="text-success fw-bold"><?= (int) $sb['on_time'] ?> / <?= (int) $sb['total'] ?></td>
                                            <td class="text-danger"><?= (int) ($sb['late'] + $sb['overdue']) ?></td>
                                            <td><span class="badge bg-<?= $sb['on_time_pct'] >= 80 ? 'success' : ($sb['on_time_pct'] >= 50 ? 'warning text-dark' : 'danger') ?>"><?= (int) $sb['on_time_pct'] ?>%</span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="<?= ($canCreateTask && $activeEventId > 0) ? 'col-lg-8' : 'col-12' ?>">
            <?php foreach (['before' => ['Before Event — Planning & Readiness', 'primary'], 'on_day' => ['On-Day — Live Execution & Coordination', 'warning'], 'after' => ['After Event — Closure, Certs & Report', 'success']] as $pKey => [$pLabel, $pColor]): ?>
                <?php $pTasks = array_values(array_filter($tasks, static fn ($t) => $t['phase'] === $pKey)); ?>
                <div class="ds-card p-4 mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="fw-bold mb-0"><span class="badge bg-<?= $pColor ?> me-2"><?= strtoupper(str_replace('_', ' ', $pKey)) ?></span><?= esc($pLabel) ?></h5>
                        <span class="small text-muted"><?= count($pTasks) ?> task(s)</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-ds table-sm align-middle mb-0">
                            <thead><tr><th>Work & Instructions</th><th>Assigned Core / Post</th><th>Deadline (IST)</th><th>Timeliness SLA</th><th>Action</th></tr></thead>
                            <tbody>
                                <?php if (empty($pTasks)): ?>
                                    <tr><td colspan="5" class="text-center text-muted py-3">No <?= esc(str_replace('_', ' ', $pKey)) ?> tasks yet. Use "Load Common Event Checklist" or assign a task.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($pTasks as $tk): ?>
                                        <?php
                                        $slaColor = match ($tk['timeliness_state']) {
                                            'on_time'  => 'success',
                                            'late'     => 'warning text-dark',
                                            'overdue'  => 'danger',
                                            'due_soon' => 'info text-dark',
                                            default    => 'secondary',
                                        };
                                        ?>
                                        <tr>
                                            <td class="small">
                                                <div class="fw-semibold"><?= esc($tk['title']) ?> <span class="badge bg-light text-dark border ms-1"><?= strtoupper(esc($tk['priority'])) ?></span></div>
                                                <?php if (! empty($tk['description'])): ?><div class="text-muted"><?= esc($tk['description']) ?></div><?php endif; ?>
                                                <?php if (! empty($tk['completion_note'])): ?><div class="text-success mt-1"><i class="bi bi-chat-left-text me-1"></i><?= esc($tk['completion_note']) ?></div><?php endif; ?>
                                            </td>
                                            <td class="small">
                                                <strong><?= esc($tk['member_name'] ?: ($tk['assigned_user_name'] ?: 'Post Assigned')) ?></strong>
                                                <div class="text-muted"><?= esc($tk['member_post'] ?: ($tk['assigned_post'] ?: 'Core')) ?></div>
                                            </td>
                                            <td class="small text-nowrap"><?= format_ist($tk['due_at'], 'd M Y, h:i A') ?></td>
                                            <td class="small text-nowrap">
                                                <span class="badge bg-<?= $slaColor ?>"><?= esc($tk['timeliness_label']) ?></span>
                                                <div class="text-muted mt-1"><?= esc(ucwords(str_replace('_', ' ', $tk['status']))) ?></div>
                                            </td>
                                            <td class="text-nowrap">
                                                <?php if ($canUpdateTask): ?>
                                                    <?php if ($tk['status'] !== 'completed'): ?>
                                                        <?php if ($tk['status'] === 'pending'): ?>
                                                            <form action="<?= base_url('core/tasks/status/' . $tk['id']) ?>" method="post" class="d-inline">
                                                                <?= csrf_field() ?>
                                                                <input type="hidden" name="status" value="in_progress">
                                                                <button class="btn btn-xs btn-outline-warning py-1 px-2 small" title="Start Work">Start</button>
                                                            </form>
                                                        <?php endif; ?>
                                                        <form action="<?= base_url('core/tasks/status/' . $tk['id']) ?>" method="post" class="d-inline">
                                                            <?= csrf_field() ?>
                                                            <input type="hidden" name="status" value="completed">
                                                            <button class="btn btn-xs btn-success py-1 px-2 small" title="Mark Completed"><i class="bi bi-check-lg"></i> Done</button>
                                                        </form>
                                                    <?php else: ?>
                                                        <form action="<?= base_url('core/tasks/status/' . $tk['id']) ?>" method="post" class="d-inline">
                                                            <?= csrf_field() ?>
                                                            <input type="hidden" name="status" value="in_progress">
                                                            <button class="btn btn-xs btn-outline-secondary py-1 px-2 small">Reopen</button>
                                                        </form>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                                <?php if ($canCreateTask): ?>
                                                    <form action="<?= base_url('core/tasks/delete/' . $tk['id']) ?>" method="post" class="d-inline">
                                                        <?= csrf_field() ?>
                                                        <button class="btn btn-xs btn-outline-danger py-1 px-2 small"><i class="bi bi-trash"></i></button>
                                                    </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

<?php elseif ($activeTab === 'members'): ?>
    <div class="row g-4">
        <?php if ($canManageCore && $activeEventId > 0): ?>
            <div class="col-lg-4">
                <div class="ds-card p-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="fw-bold mb-0">Add Core Member / Post</h5>
                        <form action="<?= base_url('core/members/sync/' . $activeEventId) ?>" method="post">
                            <?= csrf_field() ?>
                            <button class="btn btn-xs btn-outline-primary py-1 px-2 small"><i class="bi bi-arrow-repeat me-1"></i>Sync Logins</button>
                        </form>
                    </div>
                    <form action="<?= base_url('core/members/add/' . $activeEventId) ?>" method="post" class="row g-2">
                        <?= csrf_field() ?>
                        <div class="col-12"><label class="form-label small fw-semibold">Full Name *</label><input type="text" name="full_name" class="form-control form-control-sm" required></div>
                        <div class="col-12"><label class="form-label small fw-semibold">Core Post / Designation *</label><input type="text" name="post_title" class="form-control form-control-sm" placeholder="Event Head / Logistics Lead / Stage Head" required></div>
                        <div class="col-6"><label class="form-label small fw-semibold">Email</label><input type="email" name="email" class="form-control form-control-sm"></div>
                        <div class="col-6"><label class="form-label small fw-semibold">Phone</label><input type="text" name="phone" class="form-control form-control-sm"></div>
                        <div class="col-6"><label class="form-label small fw-semibold">Team / Zone</label><input type="text" name="team_zone" class="form-control form-control-sm" placeholder="Registration / Tech / Stage"></div>
                        <div class="col-6"><label class="form-label small fw-semibold">Duty Room / Lab</label><input type="text" name="assigned_room" class="form-control form-control-sm" placeholder="Auditorium / Lab 201"></div>
                        <div class="col-12"><label class="form-label small fw-semibold">Department</label><input type="text" name="department" class="form-control form-control-sm"></div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="create_login" value="1" id="chkCreateCoreLogin">
                                <label class="form-check-label small" for="chkCreateCoreLogin">Auto-create OUTPLAY login account according to Post</label>
                            </div>
                        </div>
                        <div class="col-12 mt-2"><button class="btn btn-primary btn-sm w-100 fw-semibold">Save Core Member</button></div>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <div class="<?= ($canManageCore && $activeEventId > 0) ? 'col-lg-8' : 'col-12' ?>">
            <div class="ds-card p-4">
                <h5 class="fw-bold mb-3">Core Committee Directory & Duty Allocations (<?= count($members) ?>)</h5>
                <div class="table-responsive">
                    <table class="table table-ds table-sm align-middle mb-0">
                        <thead><tr><th>Member</th><th>Post / Designation</th><th>Zone &amp; Duty Room</th><th>Login Status</th><th class="text-end">Action</th></tr></thead>
                        <tbody>
                            <?php if (empty($members)): ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">No core members listed yet. Click "Sync Logins", add a member, or import Core CSV in the Offline Data tab.</td></tr>
                            <?php else: ?>
                                <?php foreach ($members as $m): ?>
                                    <tr>
                                        <td class="small">
                                            <strong><?= esc($m['full_name']) ?></strong>
                                            <div class="text-muted"><?= esc($m['email'] ?: 'No email') ?><?= ! empty($m['phone']) ? ' · ' . esc($m['phone']) : '' ?></div>
                                        </td>
                                        <td class="small"><span class="badge bg-primary-subtle text-primary"><?= esc($m['post_title']) ?></span><?php if (! empty($m['department'])): ?><div class="text-muted mt-1"><?= esc($m['department']) ?></div><?php endif; ?></td>
                                        <td class="small"><?= esc($m['team_zone'] ?: 'General') ?><div class="text-muted"><?= esc($m['assigned_room'] ?: 'Campus') ?></div></td>
                                        <td class="small">
                                            <?php if (! empty($m['login_username'])): ?>
                                                <span class="badge bg-success-subtle text-success"><i class="bi bi-person-check me-1"></i><?= esc($m['login_username']) ?></span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary-subtle text-secondary">Offline Entry</span>
                                                <?php if ($canManageCore): ?>
                                                    <form action="<?= base_url('core/members/create-login/' . $m['id']) ?>" method="post" class="mt-1">
                                                        <?= csrf_field() ?>
                                                        <button class="btn btn-xs btn-outline-primary py-0 px-2 small">Create Login</button>
                                                    </form>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <?php if ($canManageCore): ?>
                                                <form action="<?= base_url('core/members/delete/' . $m['id']) ?>" method="post" class="d-inline">
                                                    <?= csrf_field() ?>
                                                    <button class="btn btn-xs btn-outline-danger py-1 px-2 small"><i class="bi bi-trash"></i></button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

<?php elseif ($activeTab === 'offline'): ?>
    <div class="row g-4">
        <?php foreach ([
            'participants' => ['Participants & Teams (Offline Mode)', 'Populates Users, Colleges, Teams, Approved Registrations & Round-1 Entries for Lab/Judge Allocations, Reports & Certs.', 'full_name, email, phone, college_name, department, team_name, project_title', 'primary'],
            'judges'       => ['Judges & Evaluators (Offline List)', 'Creates/links Judge accounts and Judge Profiles so they appear immediately in Jury Allocations & 3D Lab Judge seats.', 'full_name, email, organization, designation, expertise', 'warning'],
            'core'         => ['Core Committee List (With Optional Logins)', 'Imports Organizing Team with exact Posts, Zones & Duty Rooms, and can automatically issue login credentials by Post.', 'full_name, email, phone, post_title, department, team_zone, assigned_room, create_login', 'success'],
        ] as $impKey => [$impTitle, $impDesc, $impCols, $impColr]): ?>
            <div class="col-lg-4">
                <div class="ds-card p-4 h-100">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <h6 class="fw-bold mb-0 text-<?= $impColr === 'warning' ? 'dark' : $impColr ?>"><?= esc($impTitle) ?></h6>
                        <a href="<?= base_url('core/offline-sample/' . $impKey) ?>" class="btn btn-xs btn-outline-secondary py-0 px-2 small text-nowrap">Sample CSV</a>
                    </div>
                    <p class="small text-muted mb-2"><?= esc($impDesc) ?></p>
                    <div class="small bg-light border rounded p-2 mb-3"><code><?= esc($impCols) ?></code></div>
                    <?php if ($canImport && $activeEventId > 0): ?>
                        <form action="<?= base_url('core/offline-import/' . $activeEventId) ?>" method="post" enctype="multipart/form-data">
                            <?= csrf_field() ?>
                            <input type="hidden" name="import_type" value="<?= esc($impKey) ?>">
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Upload CSV / TSV File (Unlimited Rows)</label>
                                <input type="file" name="offline_csv" class="form-control form-control-sm" accept=".csv,.tsv,.txt">
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Or Paste CSV Lines</label>
                                <textarea name="bulk_text" rows="4" class="form-control form-control-sm" placeholder="<?= esc($impCols) ?>&#10;..."></textarea>
                            </div>
                            <?php if ($impKey === 'core'): ?>
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="checkbox" name="create_core_logins" value="1" id="chkImpCoreLogins">
                                    <label class="form-check-label small" for="chkImpCoreLogins">Auto-create active login accounts for all listed members by post</label>
                                </div>
                            <?php endif; ?>
                            <button class="btn btn-<?= $impColr === 'warning' ? 'warning' : $impColr ?> btn-sm w-100 fw-semibold">Import <?= esc(ucfirst($impKey)) ?></button>
                        </form>
                    <?php else: ?>
                        <div class="alert alert-light border small mb-0">Select an event and request `offline.import` permission to upload offline sheets.</div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

<?php else: ?>
    <div class="row g-4">
        <?php if ($canTemplates): ?>
            <div class="col-lg-4">
                <div class="ds-card p-4">
                    <h5 class="fw-bold mb-3">Add Common Reusable Work</h5>
                    <p class="small text-muted">Works added here can be loaded into ANY event (Tech, Cultural, Sports, Seminar, etc.) in one click.</p>
                    <form action="<?= base_url('core/templates/add') ?>" method="post" class="row g-2">
                        <?= csrf_field() ?>
                        <input type="hidden" name="event_id" value="<?= $activeEventId ?>">
                        <div class="col-12"><label class="form-label small fw-semibold">Work Title *</label><input type="text" name="title" class="form-control form-control-sm" required></div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Stage</label>
                            <select name="phase" class="form-select form-select-sm">
                                <option value="before">Before Event</option>
                                <option value="on_day">On-Day</option>
                                <option value="after">After Event</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Priority</label>
                            <select name="default_priority" class="form-select form-select-sm">
                                <option value="high">High</option>
                                <option value="medium" selected>Medium</option>
                                <option value="low">Low</option>
                            </select>
                        </div>
                        <div class="col-6"><label class="form-label small fw-semibold">Default Core Post</label><input type="text" name="default_post" class="form-control form-control-sm" value="Logistics Head"></div>
                        <div class="col-6"><label class="form-label small fw-semibold">Deadline Offset (hrs)</label><input type="number" name="offset_hours" class="form-control form-control-sm" value="-48"></div>
                        <div class="col-12"><label class="form-label small fw-semibold">Description</label><textarea name="description" rows="2" class="form-control form-control-sm"></textarea></div>
                        <div class="col-12 mt-2"><button class="btn btn-primary btn-sm w-100 fw-semibold">Save Common Work</button></div>
                    </form>
                </div>
            </div>
        <?php endif; ?>
        <div class="<?= $canTemplates ? 'col-lg-8' : 'col-12' ?>">
            <div class="ds-card p-4">
                <h5 class="fw-bold mb-3">Common Works Library (All Event Types)</h5>
                <div class="table-responsive">
                    <table class="table table-ds table-sm mb-0">
                        <thead><tr><th>Stage</th><th>Work Item</th><th>Default Post</th><th>Offset</th><th>Priority</th><th></th></tr></thead>
                        <tbody>
                            <?php foreach ($templates as $tpl): ?>
                                <tr>
                                    <td><span class="badge bg-light text-dark border"><?= strtoupper(esc($tpl['phase'])) ?></span></td>
                                    <td class="small"><strong><?= esc($tpl['title']) ?></strong><div class="text-muted"><?= esc($tpl['description']) ?></div></td>
                                    <td class="small"><?= esc($tpl['default_post']) ?></td>
                                    <td class="small"><?= (int) $tpl['offset_hours'] ?>h</td>
                                    <td class="small"><?= strtoupper(esc($tpl['default_priority'])) ?></td>
                                    <td class="text-end">
                                        <?php if ($canTemplates): ?>
                                            <form action="<?= base_url('core/templates/delete/' . $tpl['id']) ?>" method="post" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="event_id" value="<?= $activeEventId ?>">
                                                <button class="btn btn-xs btn-outline-danger py-0 px-2 small"><i class="bi bi-trash"></i></button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>
