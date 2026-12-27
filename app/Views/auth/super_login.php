<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-5">
            <div class="ds-card p-4 p-md-5 border-0 shadow-lg text-white" style="background: linear-gradient(180deg, #0b1224 0%, #17203a 100%);">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <div class="rounded-3 bg-danger text-white d-flex align-items-center justify-content-center" style="width:42px;height:42px;">
                        <i class="bi bi-shield-shaded fs-5"></i>
                    </div>
                    <div>
                        <h2 class="h5 fw-bold mb-0">Super Admin Vault</h2>
                        <div class="text-white-50 small">Platform governance, core account creation &amp; audit control</div>
                    </div>
                </div>

                <?php if (! empty($isEphemeralDb)): ?>
                    <div class="alert alert-danger small text-dark mt-3 mb-2">
                        <strong>Temporary Vercel Storage Active:</strong> No persistent MySQL database is connected to this Vercel deployment yet. Accounts saved here will reset when the serverless container restarts or redeploys. Connect <strong>TiDB Cloud</strong> (Vercel Marketplace) or add <code>MYSQL_HOST</code>, <code>MYSQL_PORT</code>, <code>MYSQL_DATABASE</code>, <code>MYSQL_USER</code>, and <code>MYSQL_PASSWORD</code> in Vercel Environment Variables to save logins permanently.
                    </div>
                <?php endif; ?>

                <?php if (! $hasSuperAdmin): ?>
                    <div class="alert alert-warning small text-dark mt-3">
                        <strong>Initial Super Admin Setup:</strong> No Super Admin exists yet. Create your master Super Admin login below.
                    </div>
                    <form action="<?= base_url('super-vault-login/setup') ?>" method="post" class="mt-3">
                        <?= csrf_field() ?>
                        <div class="mb-2"><label class="form-label small">Full Name *</label><input type="text" name="name" class="form-control" required></div>
                        <div class="mb-2"><label class="form-label small">Admin Email *</label><input type="email" name="email" class="form-control" required></div>
                        <div class="mb-2"><label class="form-label small">Username *</label><input type="text" name="username" class="form-control" required></div>
                        <div class="mb-2"><label class="form-label small">Phone</label><input type="text" name="phone" class="form-control"></div>
                        <div class="mb-2"><label class="form-label small">Password (min 8 chars) *</label><input type="password" name="password" class="form-control" minlength="8" required></div>
                        <div class="mb-3"><label class="form-label small">Confirm Password *</label><input type="password" name="password_confirm" class="form-control" minlength="8" required></div>
                        <button type="submit" class="btn btn-danger w-100 py-2 fw-semibold">Create Super Admin &amp; Enter</button>
                    </form>
                <?php else: ?>
                    <form action="<?= base_url('super-vault-login') ?>" method="post" class="mt-4">
                        <?= csrf_field() ?>
                        <div class="mb-3">
                            <label class="form-label small">Super Admin Email or Username</label>
                            <input type="text" name="identifier" class="form-control" value="<?= old('identifier') ?>" required autofocus>
                        </div>
                        <div class="mb-4">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label small mb-0">Master Password</label>
                                <a href="<?= base_url('forgot-password') ?>" class="small text-decoration-none">Forgot password (Gmail OTP)?</a>
                            </div>
                            <input type="password" name="password" class="form-control" required>
                        </div>
                        <button type="submit" class="btn btn-danger w-100 py-2 fw-semibold">
                            <i class="bi bi-unlock-fill me-2"></i>Unlock Super Admin Dashboard
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
