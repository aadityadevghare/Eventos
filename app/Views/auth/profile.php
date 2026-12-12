<div class="row g-4">
    <div class="col-lg-6">
        <div class="ds-card p-4">
            <h5 class="fw-bold mb-3"><i class="bi bi-person-badge me-2 text-primary"></i>Account Profile</h5>
            <form action="<?= base_url('profile') ?>" method="post">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Full Name</label>
                    <input type="text" name="name" class="form-control" value="<?= esc($user['name'] ?? '') ?>" required>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Email</label>
                        <input type="text" class="form-control bg-light" value="<?= esc($user['email'] ?? '') ?>" disabled>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Username / Login ID</label>
                        <input type="text" class="form-control bg-light" value="<?= esc($user['username'] ?? '') ?>" disabled>
                    </div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Phone</label>
                        <input type="text" name="phone" class="form-control" value="<?= esc($user['phone'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Role</label>
                        <input type="text" class="form-control bg-light" value="<?= esc($user['role_display_name'] ?? '') ?>" disabled>
                    </div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Department</label>
                        <input type="text" name="department" class="form-control" value="<?= esc($user['department'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Academic Year</label>
                        <input type="text" name="academic_year" class="form-control" value="<?= esc($user['academic_year'] ?? '') ?>">
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">Save Profile Changes</button>
            </form>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="ds-card p-4">
            <h5 class="fw-bold mb-3"><i class="bi bi-shield-lock me-2 text-danger"></i>Change Password</h5>
            <form action="<?= base_url('profile/password') ?>" method="post">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Current Password</label>
                    <input type="password" name="current_password" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">New Password (min 8 chars)</label>
                    <input type="password" name="new_password" class="form-control" minlength="8" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Confirm New Password</label>
                    <input type="password" name="confirm_password" class="form-control" minlength="8" required>
                </div>
                <button type="submit" class="btn btn-danger">Update Password</button>
            </form>
        </div>
    </div>
</div>
