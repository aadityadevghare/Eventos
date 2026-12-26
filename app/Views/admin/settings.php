<?php
// =============================================================================
// ADMIN PLATFORM GOVERNANCE: TOP-TABBED CONFIG + ATOMIC RBAC + PERSON ACCESS
// =============================================================================
$permsByModule = [];
foreach ($permissions as $p) {
    $mod = strtoupper((string) ($p['module'] ?? 'GENERAL'));
    $permsByModule[$mod][] = $p;
}

$activeTab         = in_array(($activeTab ?? 'matrix'), ['matrix', 'users', 'config'], true) ? $activeTab : 'matrix';
$selectedUser      = $selectedUser ?? null;
$selectedUserId    = (int) ($selectedUserId ?? ($selectedUser['id'] ?? 0));
$userOverrides     = $userOverrides ?? [];
$overrideSummaries = $overrideSummaries ?? [];
$users             = $users ?? [];

$selectedRoleId    = $selectedUser ? (int) $selectedUser['role_id'] : 0;
$selectedRolePerms = $selectedRoleId > 0 ? ($rolePerms[$selectedRoleId] ?? []) : [];
$selectedIsSuper   = $selectedUser && (($selectedUser['role_name'] ?? '') === 'super_admin');

// Group system_settings cleanly into top multi-column categories for Tab 3
$configGroups = [
    'AI & Assistant Engine' => [],
    'Email, SMTP & Alerts'  => [],
    'Security & Registration' => [],
];
foreach ($settings as $s) {
    $k = (string) $s['setting_key'];
    if (str_contains($k, 'ai') || str_contains($k, 'gemini') || str_contains($k, 'openai') || str_contains($k, 'ollama')) {
        $configGroups['AI & Assistant Engine'][] = $s;
    } elseif (str_contains($k, 'smtp') || str_contains($k, 'twilio') || str_contains($k, 'sms') || str_contains($k, 'mail')) {
        $configGroups['Email, SMTP & Alerts'][] = $s;
    } else {
        $configGroups['Security & Registration'][] = $s;
    }
}
?>

<style>
.ds-gov-hero {
    border-radius: 16px;
    padding: 1.15rem 1.35rem;
    background: linear-gradient(135deg, rgba(124, 58, 237, 0.14) 0%, rgba(15, 23, 42, 0.55) 100%);
    border: 1px solid rgba(148, 163, 184, 0.18);
}
.ds-gov-tabs .nav-link {
    border-radius: 10px;
    padding: 0.55rem 1rem;
    font-weight: 600;
    color: var(--bs-secondary-color);
    border: 1px solid transparent;
    transition: all 0.16s ease;
}
.ds-gov-tabs .nav-link.active {
    background: linear-gradient(135deg, #7c3aed 0%, #5b21b6 100%);
    color: #fff;
    box-shadow: 0 6px 18px rgba(124, 58, 237, 0.35);
}
.ds-mod-pill {
    border-radius: 999px;
    font-size: 0.74rem;
    padding: 0.25rem 0.75rem;
    border: 1px solid rgba(148, 163, 184, 0.25);
    background: transparent;
    color: var(--bs-body-color);
    cursor: pointer;
    transition: all 0.15s ease;
}
.ds-mod-pill.active, .ds-mod-pill:hover {
    background: rgba(124, 58, 237, 0.22);
    border-color: #8b5cf6;
    color: #e9d5ff;
}
.ds-lock-col {
    background: rgba(245, 158, 11, 0.06) !important;
    border-left: 1px solid rgba(245, 158, 11, 0.18);
    border-right: 1px solid rgba(245, 158, 11, 0.18);
}
</style>

<!-- ========================================================================= -->
<!-- TOP GOVERNANCE BAR: METRICS + HORIZONTAL TAB NAVIGATION (FULL-WIDTH UI)  -->
<!-- ========================================================================= -->
<div class="ds-gov-hero mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
        <div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle">RBAC v2 &middot; Atomic</span>
                <span class="badge bg-dark text-warning border border-warning-subtle">
                    <i class="bi bi-lock-fill me-1"></i>Super Admin Fixed &amp; Locked
                </span>
            </div>
            <h4 class="fw-bold mb-0 mt-1">Platform Governance &amp; Access Control</h4>
            <div class="small text-secondary">
                <?= count($permissions) ?> individual single-action permissions across <?= count($permsByModule) ?> modules &middot; Per-person overrides enabled
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <div class="px-3 py-2 rounded-3 bg-body-tertiary border text-center" style="min-width:105px;">
                <div class="h5 fw-bold mb-0 text-primary"><?= count($permissions) ?></div>
                <div class="text-secondary" style="font-size:0.7rem;">Atomic Perms</div>
            </div>
            <div class="px-3 py-2 rounded-3 bg-body-tertiary border text-center" style="min-width:105px;">
                <div class="h5 fw-bold mb-0"><?= count($roles) ?></div>
                <div class="text-secondary" style="font-size:0.7rem;">Platform Roles</div>
            </div>
            <div class="px-3 py-2 rounded-3 bg-body-tertiary border text-center" style="min-width:105px;">
                <div class="h5 fw-bold mb-0 text-info"><?= count($overrideSummaries) ?></div>
                <div class="text-secondary" style="font-size:0.7rem;">Custom Users</div>
            </div>
        </div>
    </div>

    <ul class="nav nav-pills ds-gov-tabs gap-2" id="settingsTopTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $activeTab === 'matrix' ? 'active' : '' ?>"
                    id="tab-matrix-btn"
                    data-bs-toggle="pill"
                    data-bs-target="#pane-matrix"
                    type="button"
                    role="tab">
                <i class="bi bi-grid-3x3-gap-fill me-1"></i> Role Permission Matrix
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $activeTab === 'users' ? 'active' : '' ?>"
                    id="tab-users-btn"
                    data-bs-toggle="pill"
                    data-bs-target="#pane-users"
                    type="button"
                    role="tab">
                <i class="bi bi-person-fill-gear me-1"></i> Individual Person Access
                <?php if (! empty($overrideSummaries)): ?>
                    <span class="badge bg-info text-dark ms-1"><?= count($overrideSummaries) ?></span>
                <?php endif; ?>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $activeTab === 'config' ? 'active' : '' ?>"
                    id="tab-config-btn"
                    data-bs-toggle="pill"
                    data-bs-target="#pane-config"
                    type="button"
                    role="tab">
                <i class="bi bi-sliders2 me-1"></i> Security, SMTP &amp; AI Config
            </button>
        </li>
    </ul>
</div>

<div class="tab-content">
    <!-- ===================================================================== -->
    <!-- TAB 1: FULL-WIDTH GRANULAR ROLE PERMISSION MATRIX                     -->
    <!-- ===================================================================== -->
    <div class="tab-pane fade <?= $activeTab === 'matrix' ? 'show active' : '' ?>" id="pane-matrix" role="tabpanel">
        <div class="ds-card p-4">
            <form action="<?= base_url('admin/settings/permissions-matrix') ?>" method="post" id="roleMatrixForm">
                <?= csrf_field() ?>

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h5 class="fw-bold mb-0"><i class="bi bi-shield-lock-fill text-primary me-2"></i>Atomic Role Permission Matrix</h5>
                        <div class="small text-secondary">Every single feature action has its own independent permission. Super Admin access is fixed &amp; locked.</div>
                    </div>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <span id="matrixDirtyBadge" class="badge bg-warning text-dark d-none">Unsaved Changes</span>
                        <div class="input-group input-group-sm" style="width:240px;">
                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                            <input type="text" id="permFilterInput" class="form-control" placeholder="Search permission or key...">
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary fw-semibold px-3">
                            <i class="bi bi-save2 me-1"></i>Save All Role Permissions
                        </button>
                    </div>
                </div>

                <!-- Module Quick-Jump Pills -->
                <div class="d-flex flex-wrap gap-1 mb-3 pb-2 border-bottom">
                    <button type="button" class="ds-mod-pill matrix-mod-pill active" data-mod="">All Modules (<?= count($permissions) ?>)</button>
                    <?php foreach ($permsByModule as $modName => $modPerms): ?>
                        <button type="button" class="ds-mod-pill matrix-mod-pill" data-mod="<?= esc(strtolower($modName)) ?>">
                            <?= esc(ucwords(strtolower(str_replace('_', ' ', $modName)))) ?> (<?= count($modPerms) ?>)
                        </button>
                    <?php endforeach; ?>
                </div>

                <div class="table-responsive border rounded-3" style="max-height:680px;">
                    <table class="table table-sm table-hover align-middle mb-0" id="roleMatrixTable">
                        <thead class="sticky-top bg-body-tertiary border-bottom" style="z-index:2;">
                            <tr>
                                <th style="min-width:270px;" class="ps-3 py-2">Module &amp; Individual Action</th>
                                <th class="text-center small text-secondary" style="width:54px;">Row</th>
                                <?php foreach ($roles as $r): ?>
                                    <?php
                                    $rid      = (int) $r['id'];
                                    $assigned = $rolePerms[$rid] ?? [];
                                    $isSuper  = ($r['name'] ?? '') === 'super_admin';
                                    ?>
                                    <th class="text-center px-2 py-2 <?= $isSuper ? 'ds-lock-col' : '' ?>" style="min-width:118px;">
                                        <div class="fw-bold small lh-sm">
                                            <?= esc($r['display_name']) ?>
                                            <?php if ($isSuper): ?><i class="bi bi-lock-fill text-warning ms-1" title="Locked & Fixed"></i><?php endif; ?>
                                        </div>
                                        <div class="mt-1 d-flex justify-content-center align-items-center gap-1">
                                            <span class="badge <?= $isSuper ? 'bg-warning text-dark' : 'bg-primary-subtle text-primary' ?> role-count-badge" data-role-id="<?= $rid ?>">
                                                <?= $isSuper ? count($permissions) : count($assigned) ?>/<?= count($permissions) ?>
                                            </span>
                                            <?php if (! $isSuper): ?>
                                                <button type="button"
                                                        class="btn btn-link btn-xs p-0 text-decoration-none toggle-role-col"
                                                        data-role-id="<?= $rid ?>"
                                                        style="font-size:0.72rem;"
                                                        title="Toggle all permissions for <?= esc($r['display_name']) ?>">
                                                    All
                                                </button>
                                            <?php else: ?>
                                                <span class="text-warning fw-semibold" style="font-size:0.7rem;">Fixed</span>
                                            <?php endif; ?>
                                        </div>
                                    </th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($permsByModule as $modName => $modPerms): ?>
                                <tr class="bg-body-secondary perm-module-header" data-module="<?= esc(strtolower($modName)) ?>">
                                    <td colspan="<?= count($roles) + 2 ?>" class="ps-3 py-2 fw-bold text-uppercase" style="font-size:0.73rem;letter-spacing:0.06em;">
                                        <i class="bi bi-folder2-open text-primary me-1"></i>
                                        <?= esc(str_replace('_', ' ', $modName)) ?>
                                        <span class="badge bg-secondary-subtle text-secondary ms-1"><?= count($modPerms) ?> actions</span>
                                    </td>
                                </tr>
                                <?php foreach ($modPerms as $p): ?>
                                    <?php $pid = (int) $p['id']; ?>
                                    <tr class="perm-row"
                                        data-module="<?= esc(strtolower($modName)) ?>"
                                        data-search="<?= esc(strtolower($modName . ' ' . $p['name'] . ' ' . ($p['description'] ?? ''))) ?>">
                                        <td class="ps-3 py-2">
                                            <div class="fw-semibold small"><?= esc($p['description'] ?: ucwords(str_replace('.', ' ', $p['name']))) ?></div>
                                            <code class="text-info-emphasis" style="font-size:0.71rem;"><?= esc($p['name']) ?></code>
                                        </td>
                                        <td class="text-center">
                                            <input type="checkbox" class="form-check-input toggle-perm-row" data-perm-id="<?= $pid ?>" title="Toggle across editable roles">
                                        </td>
                                        <?php foreach ($roles as $r): ?>
                                            <?php
                                            $rid      = (int) $r['id'];
                                            $assigned = $rolePerms[$rid] ?? [];
                                            $isSuper  = ($r['name'] ?? '') === 'super_admin';
                                            $checked  = $isSuper || in_array($pid, $assigned, true);
                                            ?>
                                            <td class="text-center <?= $isSuper ? 'ds-lock-col' : '' ?>">
                                                <?php if ($isSuper): ?>
                                                    <span title="Super Admin access is permanently fixed & locked">
                                                        <input class="form-check-input" type="checkbox" checked disabled>
                                                    </span>
                                                <?php else: ?>
                                                    <input class="form-check-input matrix-chk"
                                                           type="checkbox"
                                                           name="matrix[<?= $rid ?>][<?= $pid ?>]"
                                                           value="1"
                                                           data-role-id="<?= $rid ?>"
                                                           data-perm-id="<?= $pid ?>"
                                                           <?= $checked ? 'checked' : '' ?>>
                                                <?php endif; ?>
                                            </td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 pt-3 border-top">
                    <div class="small text-secondary">
                        Tip: Use module pills above to filter fast, click <strong>All</strong> under a role column, or click <strong>Row</strong> to toggle across editable roles.
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold">
                        <i class="bi bi-save2 me-1"></i>Save All Role Permissions
                    </button>
                </div>
            </form>

            <!-- Restore Defaults Strip (Editable Roles Only) -->
            <div class="mt-3 pt-3 border-top d-flex flex-wrap align-items-center gap-2 small">
                <span class="text-secondary fw-semibold">Restore Default Role Matrix:</span>
                <?php foreach ($roles as $r): ?>
                    <?php if (($r['name'] ?? '') !== 'super_admin'): ?>
                        <form action="<?= base_url('admin/settings/permissions-reset/' . (int) $r['id']) ?>" method="post" class="d-inline">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-xs btn-outline-secondary py-1 px-2" style="font-size:0.74rem;" data-confirm="Restore default permissions for <?= esc($r['display_name']) ?>?">
                                <?= esc($r['display_name']) ?>
                            </button>
                        </form>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- TAB 2: INDIVIDUAL PERSON ACCESS (PER-USER OVERRIDES)                  -->
    <!-- ===================================================================== -->
    <div class="tab-pane fade <?= $activeTab === 'users' ? 'show active' : '' ?>" id="pane-users" role="tabpanel">
        <div class="ds-card p-4">
            <div class="alert bg-body-tertiary border small mb-3 d-flex align-items-center gap-2">
                <i class="bi bi-person-badge-fill text-primary fs-5"></i>
                <div>
                    <strong>Individual Person Permissions:</strong> Grant or block any single action for <strong>one specific person</strong> under any role (e.g., grant <em>Revoke Issued Certificates</em> only to one Teacher, or <em>Approve Registration</em> only to one Core Member) without changing other users in that role.
                </div>
            </div>

            <!-- Role + Person Picker -->
            <div class="rounded-3 p-3 bg-body-tertiary border mb-3">
                <div class="row g-2 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold mb-1">1. Filter by Role</label>
                        <select id="userRoleFilter" class="form-select form-select-sm">
                            <option value="">All Roles</option>
                            <?php foreach ($roles as $r): ?>
                                <option value="<?= esc($r['name']) ?>" <?= ($selectedUser && $selectedUser['role_name'] === $r['name']) ? 'selected' : '' ?>>
                                    <?= esc($r['display_name']) ?><?= $r['name'] === 'super_admin' ? ' (Locked)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold mb-1">2. Select Specific Person</label>
                        <div class="d-flex gap-2">
                            <select id="userPickerSelect" class="form-select form-select-sm">
                                <?php foreach ($users as $u): ?>
                                    <?php
                                    $uid     = (int) $u['id'];
                                    $sum     = $overrideSummaries[$uid] ?? ['allow' => 0, 'deny' => 0, 'total' => 0];
                                    $ovLabel = $sum['total'] > 0 ? " [Custom: +{$sum['allow']} / -{$sum['deny']}]" : '';
                                    $lockLbl = ($u['role_name'] ?? '') === 'super_admin' ? ' [LOCKED]' : '';
                                    ?>
                                    <option value="<?= $uid ?>"
                                            data-role="<?= esc($u['role_name']) ?>"
                                            <?= $uid === $selectedUserId ? 'selected' : '' ?>>
                                        <?= esc($u['name']) ?> — <?= esc($u['role_display']) ?> (<?= esc($u['email']) ?>)<?= esc($ovLabel . $lockLbl) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" id="loadUserPermsBtn" class="btn btn-sm btn-primary text-nowrap">Load Person</button>
                        </div>
                    </div>
                </div>

                <?php if (! empty($overrideSummaries)): ?>
                    <div class="mt-2 pt-2 border-top d-flex flex-wrap align-items-center gap-1 small">
                        <span class="text-secondary me-1">Users with Custom Overrides:</span>
                        <?php foreach ($users as $u): ?>
                            <?php if (! empty($overrideSummaries[(int) $u['id']])): ?>
                                <?php $s = $overrideSummaries[(int) $u['id']]; ?>
                                <a href="<?= base_url('admin/settings?tab=users&user_id=' . (int) $u['id']) ?>"
                                   class="badge text-decoration-none <?= (int) $u['id'] === $selectedUserId ? 'bg-primary text-white' : 'bg-body-secondary text-body border' ?>">
                                    <?= esc($u['name']) ?> (+<?= (int) $s['allow'] ?>/-<?= (int) $s['deny'] ?>)
                                </a>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <?php if (! $selectedUser): ?>
                <div class="text-center text-secondary py-5">No user accounts found.</div>
            <?php elseif ($selectedIsSuper): ?>
                <div class="rounded-3 p-4 border border-warning-subtle ds-lock-col">
                    <div class="d-flex align-items-center gap-3">
                        <div class="rounded-circle bg-warning text-dark d-flex align-items-center justify-content-center flex-shrink-0" style="width:48px;height:48px;">
                            <i class="bi bi-shield-lock-fill fs-4"></i>
                        </div>
                        <div>
                            <h6 class="fw-bold mb-1"><?= esc($selectedUser['name']) ?> — Super Admin Access Permanently Locked</h6>
                            <div class="small text-secondary">
                                Super Admin accounts automatically retain all <?= count($permissions) ?>/<?= count($permissions) ?> permissions permanently. Nobody can revoke, edit, or override Super Admin access.
                            </div>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <!-- Selected Person Summary -->
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border rounded-3 p-3 mb-3 bg-body-tertiary">
                    <div class="d-flex align-items-center gap-2">
                        <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold" style="width:42px;height:42px;">
                            <?= esc(strtoupper(substr((string) $selectedUser['name'], 0, 1))) ?>
                        </div>
                        <div>
                            <div class="fw-bold"><?= esc($selectedUser['name']) ?>
                                <span class="badge bg-primary-subtle text-primary ms-1"><?= esc($selectedUser['role_display']) ?></span>
                            </div>
                            <div class="small text-secondary"><?= esc($selectedUser['email']) ?> &middot; <?= esc($selectedUser['college_name'] ?? 'Platform Global') ?></div>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2">
                            Effective Access: <span id="userEffectiveCount">0</span> / <?= count($permissions) ?>
                        </span>
                        <?php if (! empty($userOverrides)): ?>
                            <form action="<?= base_url('admin/settings/user-permissions/reset/' . $selectedUserId) ?>" method="post" class="d-inline">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Remove all custom overrides for <?= esc($selectedUser['name']) ?>?">
                                    <i class="bi bi-arrow-counterclockwise me-1"></i>Clear Overrides
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>

                <form action="<?= base_url('admin/settings/user-permissions') ?>" method="post" id="userPermsForm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="user_id" value="<?= $selectedUserId ?>">

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div class="btn-group btn-group-sm" role="group">
                            <button type="button" class="btn btn-outline-secondary user-perm-filter active" data-filter="all">All (<?= count($permissions) ?>)</button>
                            <button type="button" class="btn btn-outline-secondary user-perm-filter" data-filter="custom">Custom Only</button>
                            <button type="button" class="btn btn-outline-secondary user-perm-filter" data-filter="extra">Extra Allowed</button>
                        </div>
                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            <div class="input-group input-group-sm" style="width:220px;">
                                <span class="input-group-text"><i class="bi bi-search"></i></span>
                                <input type="text" id="userPermSearchInput" class="form-control" placeholder="Search permission...">
                            </div>
                            <button type="button" id="setAllInheritBtn" class="btn btn-sm btn-outline-secondary">Set All Inherit</button>
                            <button type="submit" class="btn btn-sm btn-primary fw-semibold px-3">
                                <i class="bi bi-person-check-fill me-1"></i>Save Person Access
                            </button>
                        </div>
                    </div>

                    <!-- Module Quick-Jump Pills for Tab 2 -->
                    <div class="d-flex flex-wrap gap-1 mb-3 pb-2 border-bottom">
                        <button type="button" class="ds-mod-pill user-mod-pill active" data-mod="">All Modules</button>
                        <?php foreach ($permsByModule as $modName => $modPerms): ?>
                            <button type="button" class="ds-mod-pill user-mod-pill" data-mod="<?= esc(strtolower($modName)) ?>">
                                <?= esc(ucwords(strtolower(str_replace('_', ' ', $modName)))) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <div class="table-responsive border rounded-3" style="max-height:620px;">
                        <table class="table table-sm table-hover align-middle mb-0" id="userPermTable">
                            <thead class="sticky-top bg-body-tertiary border-bottom" style="z-index:2;">
                                <tr>
                                    <th class="ps-3 py-2">Module &amp; Individual Permission</th>
                                    <th class="text-center" style="width:130px;">Role Default</th>
                                    <th class="text-center" style="width:240px;">Individual Rule</th>
                                    <th class="text-center" style="width:120px;">Final Access</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($permsByModule as $modName => $modPerms): ?>
                                    <tr class="bg-body-secondary uperm-module-header" data-module="<?= esc(strtolower($modName)) ?>">
                                        <td colspan="4" class="ps-3 py-2 fw-bold text-uppercase" style="font-size:0.73rem;letter-spacing:0.06em;">
                                            <i class="bi bi-folder2-open text-primary me-1"></i>
                                            <?= esc(str_replace('_', ' ', $modName)) ?>
                                        </td>
                                    </tr>
                                    <?php foreach ($modPerms as $p): ?>
                                        <?php
                                        $pid         = (int) $p['id'];
                                        $roleDefault = in_array($pid, $selectedRolePerms, true);
                                        $ovEffect    = $userOverrides[$pid] ?? 'inherit';
                                        $effective   = $ovEffect === 'allow' ? true : ($ovEffect === 'deny' ? false : $roleDefault);
                                        ?>
                                        <tr class="uperm-row"
                                            data-pid="<?= $pid ?>"
                                            data-module="<?= esc(strtolower($modName)) ?>"
                                            data-role-default="<?= $roleDefault ? '1' : '0' ?>"
                                            data-search="<?= esc(strtolower($modName . ' ' . $p['name'] . ' ' . ($p['description'] ?? ''))) ?>">
                                            <td class="ps-3 py-2">
                                                <div class="fw-semibold small"><?= esc($p['description'] ?: ucwords(str_replace('.', ' ', $p['name']))) ?></div>
                                                <code class="text-info-emphasis" style="font-size:0.71rem;"><?= esc($p['name']) ?></code>
                                            </td>
                                            <td class="text-center">
                                                <?php if ($roleDefault): ?>
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle">Role Allows</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary-subtle text-secondary border">Role Denies</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <div class="btn-group btn-group-sm" role="group">
                                                    <input type="radio" class="btn-check uperm-radio" name="user_perms[<?= $pid ?>]" id="up_inh_<?= $pid ?>" value="inherit" data-pid="<?= $pid ?>" <?= $ovEffect === 'inherit' ? 'checked' : '' ?>>
                                                    <label class="btn btn-outline-secondary py-0 px-2" for="up_inh_<?= $pid ?>">Inherit</label>

                                                    <input type="radio" class="btn-check uperm-radio" name="user_perms[<?= $pid ?>]" id="up_alw_<?= $pid ?>" value="allow" data-pid="<?= $pid ?>" <?= $ovEffect === 'allow' ? 'checked' : '' ?>>
                                                    <label class="btn btn-outline-success py-0 px-2" for="up_alw_<?= $pid ?>">Allow</label>

                                                    <input type="radio" class="btn-check uperm-radio" name="user_perms[<?= $pid ?>]" id="up_dny_<?= $pid ?>" value="deny" data-pid="<?= $pid ?>" <?= $ovEffect === 'deny' ? 'checked' : '' ?>>
                                                    <label class="btn btn-outline-danger py-0 px-2" for="up_dny_<?= $pid ?>">Deny</label>
                                                </div>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge uperm-effective-badge <?= $effective ? 'bg-success' : 'bg-secondary' ?>">
                                                    <?= $effective ? 'ALLOWED' : 'BLOCKED' ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mt-3 pt-3 border-top">
                        <span class="small text-secondary">Applies immediately to <strong><?= esc($selectedUser['name']) ?></strong> without affecting other users in their role.</span>
                        <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold">
                            <i class="bi bi-person-check-fill me-1"></i>Save Person Access
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- TAB 3: PLATFORM CONFIGURATION (MOVED FROM SIDEBAR TO FULL-WIDTH TOP)  -->
    <!-- ===================================================================== -->
    <div class="tab-pane fade <?= $activeTab === 'config' ? 'show active' : '' ?>" id="pane-config" role="tabpanel">
        <form action="<?= base_url('admin/settings/save') ?>" method="post">
            <?= csrf_field() ?>
            <div class="row g-4">
                <?php foreach ($configGroups as $grpTitle => $grpItems): ?>
                    <?php if (empty($grpItems)) continue; ?>
                    <div class="col-lg-4">
                        <div class="ds-card p-4 h-100">
                            <h5 class="fw-bold mb-1">
                                <i class="bi <?= str_contains($grpTitle, 'AI') ? 'bi-stars text-primary' : (str_contains($grpTitle, 'Email') ? 'bi-envelope-check text-info' : 'bi-shield-check text-success') ?> me-2"></i>
                                <?= esc($grpTitle) ?>
                            </h5>
                            <div class="small text-secondary mb-3 pb-2 border-bottom">
                                <?= count($grpItems) ?> configuration keys
                            </div>

                            <?php foreach ($grpItems as $s): ?>
                                <?php
                                $key      = (string) $s['setting_key'];
                                $isSecret = str_contains($key, 'pass') || str_contains($key, 'secret') || str_contains($key, 'api_key') || str_contains($key, 'token') || str_contains($key, 'sid');
                                $hasValue = trim((string) ($s['setting_value'] ?? '')) !== '';
                                ?>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold mb-0"><?= esc(ucwords(str_replace('_', ' ', $key))) ?></label>
                                    <div class="text-secondary mb-1" style="font-size:0.73rem;"><?= esc($s['description'] ?? '') ?></div>
                                    <?php if ($key === 'ai_provider'): ?>
                                        <select name="settings[<?= esc($key) ?>]" class="form-select form-select-sm">
                                            <?php $providerOpts = ['auto' => 'Auto (Gemini / OpenAI / Local Ollama)', 'ollama' => 'Local Ollama (Offline / Local LLM)', 'gemini' => 'Google Gemini', 'openai' => 'OpenAI']; ?>
                                            <?php foreach ($providerOpts as $pVal => $pLabel): ?>
                                                <option value="<?= esc($pVal) ?>" <?= $s['setting_value'] === $pVal ? 'selected' : '' ?>><?= esc($pLabel) ?></option>
                                            <?php endforeach; ?>
                                            <?php if (! array_key_exists((string) $s['setting_value'], $providerOpts) && trim((string) $s['setting_value']) !== ''): ?>
                                                <option value="<?= esc($s['setting_value']) ?>" selected><?= esc($s['setting_value']) ?></option>
                                            <?php endif; ?>
                                        </select>
                                    <?php elseif ($s['setting_type'] === 'bool'): ?>
                                        <select name="settings[<?= esc($key) ?>]" class="form-select form-select-sm">
                                            <option value="1" <?= $s['setting_value'] === '1' ? 'selected' : '' ?>>Enabled (1)</option>
                                            <option value="0" <?= $s['setting_value'] === '0' ? 'selected' : '' ?>>Disabled (0)</option>
                                        </select>
                                    <?php elseif ($isSecret): ?>
                                        <input type="password"
                                               name="settings[<?= esc($key) ?>]"
                                               class="form-control form-control-sm"
                                               value=""
                                               placeholder="<?= $hasValue ? 'Configured (leave blank to keep)' : 'Enter secret...' ?>"
                                               autocomplete="new-password">
                                    <?php else: ?>
                                        <input type="text"
                                               name="settings[<?= esc($key) ?>]"
                                               class="form-control form-control-sm"
                                               value="<?= esc($s['setting_value']) ?>"
                                               autocomplete="off">
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="ds-card p-3 mt-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="small text-secondary"><i class="bi bi-info-circle me-1"></i>Secret credentials left blank remain unchanged in encrypted storage.</span>
                <button type="submit" class="btn btn-primary fw-semibold px-4">
                    <i class="bi bi-check2-circle me-1"></i>Save Platform Configuration
                </button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const totalPerms = <?= count($permissions) ?>;
    const dirtyBadge = document.getElementById('matrixDirtyBadge');

    // =========================================================================
    // TAB 1: ATOMIC ROLE PERMISSION MATRIX HANDLERS
    // =========================================================================
    let activeMatrixMod = '';
    const applyMatrixFilters = () => {
        const q = (document.getElementById('permFilterInput')?.value || '').toLowerCase().trim();
        document.querySelectorAll('.perm-row').forEach((tr) => {
            const matchMod = !activeMatrixMod || tr.dataset.module === activeMatrixMod;
            const matchQ   = !q || tr.dataset.search.includes(q);
            tr.style.display = (matchMod && matchQ) ? '' : 'none';
        });
        document.querySelectorAll('.perm-module-header').forEach((hdr) => {
            const mod = hdr.dataset.module;
            const anyVisible = [...document.querySelectorAll(`.perm-row[data-module="${mod}"]`)].some((r) => r.style.display !== 'none');
            hdr.style.display = anyVisible ? '' : 'none';
        });
    };

    const refreshCounters = () => {
        document.querySelectorAll('.role-count-badge').forEach((badge) => {
            const rid = badge.dataset.roleId;
            const boxes = [...document.querySelectorAll(`.matrix-chk[data-role-id="${rid}"]`)];
            if (boxes.length === 0) return;
            const checkedCount = boxes.filter((c) => c.checked).length;
            badge.textContent = `${checkedCount}/${totalPerms}`;
        });
        document.querySelectorAll('.toggle-perm-row').forEach((rowToggle) => {
            const pid = rowToggle.dataset.permId;
            const boxes = [...document.querySelectorAll(`.matrix-chk[data-perm-id="${pid}"]`)];
            rowToggle.checked = boxes.length > 0 && boxes.every((c) => c.checked);
        });
    };

    const markDirty = () => {
        dirtyBadge?.classList.remove('d-none');
        refreshCounters();
    };

    document.querySelectorAll('.matrix-chk').forEach((chk) => chk.addEventListener('change', markDirty));

    document.querySelectorAll('.toggle-role-col').forEach((btn) => {
        btn.addEventListener('click', () => {
            const rid = btn.dataset.roleId;
            const visibleBoxes = [...document.querySelectorAll(`.matrix-chk[data-role-id="${rid}"]`)]
                .filter((c) => c.closest('tr')?.style.display !== 'none');
            const boxes = visibleBoxes.length > 0 ? visibleBoxes : [...document.querySelectorAll(`.matrix-chk[data-role-id="${rid}"]`)];
            const allChecked = boxes.every((c) => c.checked);
            boxes.forEach((c) => { c.checked = !allChecked; });
            markDirty();
        });
    });

    document.querySelectorAll('.toggle-perm-row').forEach((rowToggle) => {
        rowToggle.addEventListener('change', () => {
            const pid = rowToggle.dataset.permId;
            document.querySelectorAll(`.matrix-chk[data-perm-id="${pid}"]`).forEach((c) => {
                c.checked = rowToggle.checked;
            });
            markDirty();
        });
    });

    document.querySelectorAll('.matrix-mod-pill').forEach((pill) => {
        pill.addEventListener('click', () => {
            document.querySelectorAll('.matrix-mod-pill').forEach((b) => b.classList.remove('active'));
            pill.classList.add('active');
            activeMatrixMod = pill.dataset.mod || '';
            applyMatrixFilters();
        });
    });

    document.getElementById('permFilterInput')?.addEventListener('input', applyMatrixFilters);
    refreshCounters();

    // =========================================================================
    // TAB 2: INDIVIDUAL PERSON OVERRIDE HANDLERS
    // =========================================================================
    const roleFilterSel   = document.getElementById('userRoleFilter');
    const userPickerSel   = document.getElementById('userPickerSelect');
    const loadUserBtn     = document.getElementById('loadUserPermsBtn');
    const baseSettingsUrl = '<?= base_url('admin/settings') ?>';

    const navigateToSelectedUser = () => {
        const uid = userPickerSel?.value;
        if (uid) {
            window.location.href = `${baseSettingsUrl}?tab=users&user_id=${encodeURIComponent(uid)}`;
        }
    };

    roleFilterSel?.addEventListener('change', () => {
        const r = roleFilterSel.value;
        let firstVisible = null;
        [...userPickerSel.options].forEach((opt) => {
            const match = !r || opt.dataset.role === r;
            opt.hidden = !match;
            if (match && firstVisible === null) firstVisible = opt;
        });
        if (userPickerSel.selectedOptions[0]?.hidden && firstVisible) {
            firstVisible.selected = true;
        }
    });

    userPickerSel?.addEventListener('change', navigateToSelectedUser);
    loadUserBtn?.addEventListener('click', navigateToSelectedUser);

    let activeUserFilter = 'all';
    let activeUserMod    = '';
    const refreshUserOverridesUi = () => {
        let allowedTotal = 0;
        const q = (document.getElementById('userPermSearchInput')?.value || '').toLowerCase().trim();

        document.querySelectorAll('.uperm-row').forEach((tr) => {
            const pid         = tr.dataset.pid;
            const roleDefault = tr.dataset.roleDefault === '1';
            const checked     = tr.querySelector(`input[name="user_perms[${pid}]"]:checked`)?.value || 'inherit';
            const effective   = checked === 'allow' ? true : (checked === 'deny' ? false : roleDefault);

            if (effective) allowedTotal++;

            const badge = tr.querySelector('.uperm-effective-badge');
            if (badge) {
                badge.textContent = effective ? 'ALLOWED' : 'BLOCKED';
                badge.className = 'badge uperm-effective-badge ' + (effective ? 'bg-success' : 'bg-secondary');
            }
            tr.classList.toggle('table-warning', checked !== 'inherit');

            let matchFilter = true;
            if (activeUserFilter === 'custom') matchFilter = checked !== 'inherit';
            if (activeUserFilter === 'extra') matchFilter = checked === 'allow';
            const matchMod    = !activeUserMod || tr.dataset.module === activeUserMod;
            const matchSearch = !q || tr.dataset.search.includes(q);
            tr.style.display = (matchFilter && matchMod && matchSearch) ? '' : 'none';
        });

        document.querySelectorAll('.uperm-module-header').forEach((hdr) => {
            const mod = hdr.dataset.module;
            const anyVisible = [...document.querySelectorAll(`.uperm-row[data-module="${mod}"]`)].some((r) => r.style.display !== 'none');
            hdr.style.display = anyVisible ? '' : 'none';
        });

        const cntEl = document.getElementById('userEffectiveCount');
        if (cntEl) cntEl.textContent = String(allowedTotal);
    };

    document.querySelectorAll('.uperm-radio').forEach((rad) => rad.addEventListener('change', refreshUserOverridesUi));

    document.querySelectorAll('.user-perm-filter').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.user-perm-filter').forEach((b) => b.classList.remove('active'));
            btn.classList.add('active');
            activeUserFilter = btn.dataset.filter || 'all';
            refreshUserOverridesUi();
        });
    });

    document.querySelectorAll('.user-mod-pill').forEach((pill) => {
        pill.addEventListener('click', () => {
            document.querySelectorAll('.user-mod-pill').forEach((b) => b.classList.remove('active'));
            pill.classList.add('active');
            activeUserMod = pill.dataset.mod || '';
            refreshUserOverridesUi();
        });
    });

    document.getElementById('userPermSearchInput')?.addEventListener('input', refreshUserOverridesUi);

    document.getElementById('setAllInheritBtn')?.addEventListener('click', () => {
        document.querySelectorAll('.uperm-radio[value="inherit"]').forEach((r) => { r.checked = true; });
        refreshUserOverridesUi();
    });

    if (document.getElementById('userPermTable')) {
        refreshUserOverridesUi();
    }
});
</script>
