<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= base_url('admin/users') ?>" class="btn btn-sm <?= $roleFilter === '' ? 'btn-primary' : 'btn-outline-secondary' ?>">All Roles</a>
        <?php foreach ($roles as $r): ?>
            <a href="<?= base_url('admin/users?role=' . urlencode($r['name'])) ?>" class="btn btn-sm <?= $roleFilter === $r['name'] ? 'btn-primary' : 'btn-outline-secondary' ?>">
                <?= esc($r['display_name']) ?>
            </a>
        <?php endforeach; ?>
    </div>
    <?php if (has_permission('users.create')): ?>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addUserModal">
            <i class="bi bi-person-plus-fill me-1"></i> Add Account
        </button>
    <?php endif; ?>
</div>

<div class="ds-card p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="fw-bold mb-0">Platform Accounts (<?= count($users) ?>)</h5>
        <input type="search" class="form-control form-control-sm w-auto" placeholder="Search users..." data-table-search="usersTable">
    </div>
    <div class="table-responsive">
        <table id="usersTable" class="table table-ds table-hover">
            <thead>
                <tr><th>Name</th><th>Email / Username</th><th>Role</th><th>College</th><th>Status</th><th>Last Login</th><th class="text-end">Actions</th></tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td>
                            <div class="fw-semibold"><?= esc($u['name']) ?></div>
                            <div class="small text-muted"><?= esc($u['department'] ?? '') ?></div>
                        </td>
                        <td class="small">
                            <div><?= esc($u['email']) ?></div>
                            <code class="text-muted"><?= esc($u['username'] ?? '—') ?></code>
                        </td>
                        <td><span class="badge bg-primary-subtle text-primary"><?= esc($u['role_display']) ?></span></td>
                        <td class="small"><?= esc($u['college_name'] ?? 'Platform Global') ?></td>
                        <td><?= (int) $u['is_active'] === 1 ? status_badge('active') : status_badge('cancelled') ?></td>
                        <td class="small text-muted"><?= time_ago($u['last_login_at']) ?></td>
                        <td class="text-end text-nowrap">
                            <?php $rowIsSuper = ($u['role_name'] ?? '') === 'super_admin'; ?>
                            <?php if (has_role('super_admin')): ?>
                                <?php if ($rowIsSuper): ?>
                                    <span class="badge bg-dark text-warning me-1" title="Super Admin access is permanently locked"><i class="bi bi-lock-fill"></i> Locked</span>
                                <?php else: ?>
                                    <a href="<?= base_url('admin/settings?tab=users&user_id=' . (int) $u['id']) ?>"
                                       class="btn btn-sm btn-outline-info"
                                       title="Assign Individual Permissions">
                                        <i class="bi bi-shield-plus"></i>
                                    </a>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if (has_permission('users.edit') && (! $rowIsSuper || has_role('super_admin'))): ?>
                                <button type="button" class="btn btn-sm btn-outline-primary edit-user-btn"
                                        data-bs-toggle="modal" data-bs-target="#editUserModal"
                                        data-id="<?= (int) $u['id'] ?>"
                                        data-name="<?= esc($u['name']) ?>"
                                        data-role="<?= (int) $u['role_id'] ?>"
                                        data-college="<?= (int) ($u['college_id'] ?? 0) ?>"
                                        data-phone="<?= esc($u['phone'] ?? '') ?>"
                                        data-dept="<?= esc($u['department'] ?? '') ?>">
                                    <i class="bi bi-pencil"></i>
                                </button>
                            <?php endif; ?>
                            <?php if (has_permission('users.toggle') && ! $rowIsSuper): ?>
                                <form action="<?= base_url('admin/users/toggle/' . $u['id']) ?>" method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-sm btn-outline-warning" title="Activate / Deactivate">
                                        <i class="bi bi-power"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add User Modal -->
<div class="modal fade" id="addUserModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form action="<?= base_url('admin/users/store') ?>" method="post" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header"><h5 class="modal-title fw-bold">Create Platform User Account</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-3">
                <div class="col-md-6"><label class="form-label small fw-semibold">Full Name *</label><input type="text" name="name" class="form-control" required></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Email *</label><input type="email" name="email" data-real-email="1" class="form-control" required></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Username (Optional)</label><input type="text" name="username" class="form-control"></div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Role *</label>
                    <select name="role_id" class="form-select" required>
                        <?php foreach ($roles as $r): ?>
                            <option value="<?= (int) $r['id'] ?>"><?= esc($r['display_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">College</label>
                    <select name="college_id" class="form-select">
                        <option value="">Platform Global / None</option>
                        <?php foreach ($colleges as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"><?= esc($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Department</label><input type="text" name="department" class="form-control"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Phone</label><input type="text" name="phone" class="form-control"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Password (min 8 chars) *</label><input type="password" name="password" class="form-control" minlength="8" required></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Create Account</button></div>
        </form>
    </div>
</div>

<!-- Edit User Modal -->
<div class="modal fade" id="editUserModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form id="editUserForm" method="post" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header"><h5 class="modal-title fw-bold">Edit User Account</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-3">
                <div class="col-md-6"><label class="form-label small fw-semibold">Full Name *</label><input type="text" name="name" id="editUName" class="form-control" required></div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Role *</label>
                    <select name="role_id" id="editURole" class="form-select" required>
                        <?php foreach ($roles as $r): ?>
                            <option value="<?= (int) $r['id'] ?>"><?= esc($r['display_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">College</label>
                    <select name="college_id" id="editUCollege" class="form-select">
                        <option value="">Platform Global / None</option>
                        <?php foreach ($colleges as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"><?= esc($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Department</label><input type="text" name="department" id="editUDept" class="form-control"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Phone</label><input type="text" name="phone" id="editUPhone" class="form-control"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Reset Password (leave blank to keep)</label><input type="password" name="password" class="form-control" minlength="8"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Update Account</button></div>
        </form>
    </div>
</div>

<script>
document.querySelectorAll('.edit-user-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
        const id = btn.dataset.id;
        document.getElementById('editUserForm').action = '<?= base_url('admin/users/update/') ?>' + id;
        document.getElementById('editUName').value = btn.dataset.name;
        document.getElementById('editURole').value = btn.dataset.role;
        document.getElementById('editUCollege').value = btn.dataset.college !== '0' ? btn.dataset.college : '';
        document.getElementById('editUPhone').value = btn.dataset.phone;
        document.getElementById('editUDept').value = btn.dataset.dept;
    });
});
</script>
