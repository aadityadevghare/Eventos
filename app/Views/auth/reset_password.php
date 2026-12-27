<!-- ========================================================================= -->
<!-- SECTION 1: RESET PASSWORD USING GMAIL 6-DIGIT OTP                         -->
<!-- ========================================================================= -->
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="ds-card p-4 p-md-5">
                <h2 class="h4 fw-bold mb-1">Reset Password via Gmail OTP</h2>
                <p class="text-muted small mb-3">Enter the 6-digit OTP sent to your Gmail and choose a new password.</p>

                <?php if (session()->getFlashdata('dev_otp_notice')): ?>
                    <div class="alert alert-warning small">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                        <?= esc(session()->getFlashdata('dev_otp_notice')) ?>
                    </div>
                <?php endif; ?>

                <form action="<?= base_url('reset-password') ?>" method="post">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Registered Gmail / Email *</label>
                        <input type="email" name="email" class="form-control" value="<?= esc(old('email', $email ?? '')) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">6-Digit OTP *</label>
                        <input type="text" name="otp" class="form-control text-center fw-bold" maxlength="6" pattern="[0-9]{6}" value="<?= esc(old('otp', (string) session()->getFlashdata('dev_otp_code'))) ?>" placeholder="000000" style="letter-spacing:0.3em;" required autofocus>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">New Password (min 8 chars) *</label>
                        <input type="password" name="password" class="form-control" minlength="8" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Confirm New Password *</label>
                        <input type="password" name="password_confirm" class="form-control" minlength="8" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">Verify OTP &amp; Reset Password</button>
                </form>
            </div>
        </div>
    </div>
</div>
