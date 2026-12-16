<?php
// =============================================================================
// ADMIN PLATFORM SETTINGS & INTERACTIVE ROLE-PERMISSION MATRIX
// =============================================================================
$permsByModule = [];
foreach ($permissions as $p) {
    $mod = strtoupper((string) ($p['module'] ?? 'GENERAL'));
    $permsByModule[$mod][] = $p;
}
?>
<div class="row g-4">
    <!-- ===================================================================== -->
    <!-- SECTION 1: PLATFORM CONFIGURATION SETTINGS                            -->
    <!-- ===================================================================== -->
    <div class="col-xl-4">
        <div class="ds-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="fw-bold mb-0"><i class="bi bi-sliders text-primary me-2"></i>Platform Settings</h5>
                    <div class="small text-muted">Security, SMTP email &amp; registration rules</div>
                </div>
            </div>
            <form action="<?= base_url('admin/settings/save') ?>" method="post">
                <?= csrf_field() ?>
                <?php foreach ($settings as $s): ?>
                    <?php
                    $key      = (string) $s['setting_key'];
                    $isSecret = str_contains($key, 'pass') || str_contains($key, 'secret') || str_contains($key, 'api_key') || str_contains($key, 'token') || str_contains($key, 'sid');
                    $hasValue = trim((string) ($s['setting_value'] ?? '')) !== '';
                    ?>
                    <div class="mb-3 pb-2 border-bottom border-light">
                        <label class="form-label small fw-semibold mb-0"><?= esc(ucwords(str_replace('_', ' ', $key))) ?></label>
                        <div class="text-muted mb-1" style="font-size:0.74rem;"><?= esc($s['description'] ?? '') ?></div>
                        <?php if ($s['setting_type'] === 'bool'): ?>
                            <select name="settings[<?= esc($key) ?>]" class="form-select form-select-sm">
                                <option value="1" <?= $s['setting_value'] === '1' ? 'selected' : '' ?>>Enabled (1)</option>
                                <option value="0" <?= $s['setting_value'] === '0' ? 'selected' : '' ?>>Disabled (0)</option>
                            </select>
                        <?php elseif ($isSecret): ?>
                            <input type="password"
                                   name="settings[<?= esc($key) ?>]"
                                   class="form-control form-control-sm"
                                   value=""
                                   placeholder="<?= $hasValue ? 'Configured (leave blank to keep existing)' : 'Enter secret value...' ?>"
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
                <button type="submit" class="btn btn-primary w-100 fw-semibold">
                    <i class="bi bi-check2-circle me-1"></i>Save Configuration
                </button>
            </form>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- SECTION 2: INTERACTIVE ROLE x PERMISSION MATRIX GRID                  -->
    <!-- ===================================================================== -->
    <div class="col-xl-8">
        <div class="ds-card p-4">
            <form action="<?= base_url('admin/settings/permissions-matrix') ?>" method="post" id="roleMatrixForm">
                <?= csrf_field() ?>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h5 class="fw-bold mb-0"><i class="bi bi-shield-lock-fill text-primary me-2"></i>Role Permission Matrix</h5>
                        <div class="small text-muted">Configure all 6 platform roles in one matrix. Changes apply immediately on Save.</div>
                    </div>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <span id="matrixDirtyBadge" class="badge bg-warning text-dark d-none">Unsaved Changes</span>
                        <input type="text" id="permFilterInput" class="form-control form-control-sm" style="width:190px;" placeholder="Filter module / permission...">
                        <button type="submit" class="btn btn-sm btn-primary fw-semibold px-3">
                            <i class="bi bi-save2 me-1"></i>Save All Role Permissions
                        </button>
                    </div>
                </div>

                <div class="table-responsive border rounded-3" style="max-height:660px;">
                    <table class="table table-sm table-hover align-middle mb-0" id="roleMatrixTable">
                        <thead class="table-light sticky-top" style="z-index:2;">
                            <tr>
                                <th style="min-width:230px;" class="ps-3 py-2">Module &amp; Permission</th>
                                <th class="text-center small text-muted" style="width:52px;">Row</th>
                                <?php foreach ($roles as $r): ?>
                                    <?php
                                    $rid      = (int) $r['id'];
                                    $assigned = $rolePerms[$rid] ?? [];
                                    $isSuper  = ($r['name'] ?? '') === 'super_admin';
                                    ?>
                                    <th class="text-center px-2 py-2" style="min-width:105px;">
                                        <div class="fw-bold small lh-sm"><?= esc($r['display_name']) ?></div>
                                        <div class="mt-1 d-flex justify-content-center align-items-center gap-1">
                                            <span class="badge <?= $isSuper ? 'bg-dark' : 'bg-primary-subtle text-primary' ?> role-count-badge" data-role-id="<?= $rid ?>">
                                                <?= $isSuper ? count($permissions) : count($assigned) ?>/<?= count($permissions) ?>
                                            </span>
                                            <?php if (! $isSuper): ?>
                                                <button type="button"
                                                        class="btn btn-link btn-xs p-0 text-decoration-none toggle-role-col"
                                                        data-role-id="<?= $rid ?>"
                                                        style="font-size:0.7rem;"
                                                        title="Select or clear all permissions for <?= esc($r['display_name']) ?>">
                                                    All
                                                </button>
                                            <?php else: ?>
                                                <span class="text-muted" style="font-size:0.68rem;">Full</span>
                                            <?php endif; ?>
                                        </div>
                                    </th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($permsByModule as $modName => $modPerms): ?>
                                <tr class="table-secondary perm-module-header" data-module="<?= esc(strtolower($modName)) ?>">
                                    <td colspan="<?= count($roles) + 2 ?>" class="ps-3 py-1 fw-bold text-uppercase" style="font-size:0.72rem;letter-spacing:0.04em;">
                                        <?= esc($modName) ?>
                                    </td>
                                </tr>
                                <?php foreach ($modPerms as $p): ?>
                                    <?php $pid = (int) $p['id']; ?>
                                    <tr class="perm-row" data-search="<?= esc(strtolower($modName . ' ' . $p['name'] . ' ' . ($p['description'] ?? ''))) ?>">
                                        <td class="ps-3 py-2">
                                            <div class="fw-semibold small"><?= esc($p['description'] ?: ucwords(str_replace('.', ' ', $p['name']))) ?></div>
                                            <code class="text-muted" style="font-size:0.7rem;"><?= esc($p['name']) ?></code>
                                        </td>
                                        <td class="text-center">
                                            <input type="checkbox" class="form-check-input toggle-perm-row" data-perm-id="<?= $pid ?>" title="Toggle across all editable roles">
                                        </td>
                                        <?php foreach ($roles as $r): ?>
                                            <?php
                                            $rid      = (int) $r['id'];
                                            $assigned = $rolePerms[$rid] ?? [];
                                            $isSuper  = ($r['name'] ?? '') === 'super_admin';
                                            $checked  = $isSuper || in_array($pid, $assigned, true);
                                            ?>
                                            <td class="text-center">
                                                <?php if ($isSuper): ?>
                                                    <input type="hidden" name="matrix[<?= $rid ?>][<?= $pid ?>]" value="1">
                                                    <input class="form-check-input" type="checkbox" checked disabled title="Super Admin always retains full access">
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

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 pt-2 border-top">
                    <div class="small text-muted">
                        Tip: Click <strong>All</strong> under any role header or the <strong>Row</strong> checkbox to toggle permissions quickly.
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold">
                        <i class="bi bi-save2 me-1"></i>Save All Role Permissions
                    </button>
                </div>
            </form>

            <!-- Quick Reset Role Defaults Strip -->
            <div class="mt-3 pt-2 border-top d-flex flex-wrap align-items-center gap-2 small">
                <span class="text-muted fw-semibold">Restore Default Role Matrix:</span>
                <?php foreach ($roles as $r): ?>
                    <?php if (($r['name'] ?? '') !== 'super_admin'): ?>
                        <form action="<?= base_url('admin/settings/permissions-reset/' . (int) $r['id']) ?>" method="post" class="d-inline">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-xs btn-outline-secondary py-0 px-2" style="font-size:0.74rem;" data-confirm="Restore default permissions for <?= esc($r['display_name']) ?>?">
                                <?= esc($r['display_name']) ?>
                            </button>
                        </form>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const totalPerms = <?= count($permissions) ?>;
    const dirtyBadge = document.getElementById('matrixDirtyBadge');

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

    document.querySelectorAll('.matrix-chk').forEach((chk) => {
        chk.addEventListener('change', markDirty);
    });

    document.querySelectorAll('.toggle-role-col').forEach((btn) => {
        btn.addEventListener('click', () => {
            const rid = btn.dataset.roleId;
            const boxes = [...document.querySelectorAll(`.matrix-chk[data-role-id="${rid}"]`)];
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

    document.getElementById('permFilterInput')?.addEventListener('input', (e) => {
        const q = e.target.value.toLowerCase().trim();
        document.querySelectorAll('.perm-row').forEach((tr) => {
            tr.style.display = !q || tr.dataset.search.includes(q) ? '' : 'none';
        });
        document.querySelectorAll('.perm-module-header').forEach((hdr) => {
            if (!q) {
                hdr.style.display = '';
                return;
            }
            const mod = hdr.dataset.module;
            const anyVisible = [...document.querySelectorAll(`.perm-row[data-search*="${mod}"]`)].some((r) => r.style.display !== 'none');
            hdr.style.display = anyVisible ? '' : 'none';
        });
    });

    refreshCounters();
});
</script>
