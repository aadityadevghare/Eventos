<!-- ========================================================================= -->
<!-- PAGE 2: CORE MEMBERS & ORGANIZING TEAM LOGIN PORTAL                       -->
<!-- ========================================================================= -->
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-5">
            <div class="ds-card p-4 p-md-5 border-0 shadow-lg" style="border-top: 4px solid #2563eb !important;">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <div class="rounded-3 bg-dark text-white d-flex align-items-center justify-content-center fw-bold" style="width:40px;height:40px;">
                        <i class="bi bi-people-fill"></i>
                    </div>
                    <div>
                        <h2 class="h5 fw-bold mb-0">Organizing Team &amp; Core Portal</h2>
                        <div class="text-muted small">College Heads, Teachers, Judges &amp; Gate Core Members</div>
                    </div>
                </div>

                <div class="alert alert-light border small text-muted mb-3">
                    <i class="bi bi-shield-lock me-1"></i> Accounts are provisioned exclusively by the Super Admin. Sign in using your assigned credentials.
                </div>

                <form action="<?= base_url('staff-portal-login') ?>" method="post">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Staff Email or Assigned Username</label>
                        <input type="text" name="identifier" class="form-control" value="<?= old('identifier') ?>" placeholder="username or email" required autofocus>
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-semibold">Password</label>
                        <input type="password" name="password" class="form-control" placeholder="Enter assigned password" required>
                    </div>
                    <button type="submit" class="btn btn-dark w-100 py-2 fw-semibold">
                        <i class="bi bi-key-fill me-2"></i>Enter Organizing Workspace
                    </button>
                </form>

                <div class="text-center mt-3 small text-muted">
                    Need credential reset? Contact your Super Admin.
                </div>
            </div>
        </div>
    </div>
</div>
