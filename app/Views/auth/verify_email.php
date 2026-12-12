<!-- ========================================================================= -->
<!-- SECTION 1: GMAIL 6-DIGIT OTP VERIFICATION FORM                            -->
<!-- ========================================================================= -->
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="ds-card p-4 p-md-5">
                <div class="text-center mb-3">
                    <div class="mx-auto mb-2 d-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary" style="width:54px;height:54px;">
                        <i class="bi bi-google fs-4"></i>
                    </div>
                    <h2 class="h4 fw-bold mb-1">Verify Your Gmail Account</h2>
                    <p class="text-muted small mb-0">Enter the 6-digit OTP sent to your Gmail address to activate your account.</p>
                </div>

                <?php if (session()->getFlashdata('dev_otp_notice')): ?>
                    <div class="alert alert-warning small">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                        <?= esc(session()->getFlashdata('dev_otp_notice')) ?>
                        <div class="mt-1 text-muted" style="font-size:0.75rem;">To send live emails to any Gmail inbox, set <code>email.SMTPUser</code> and <code>email.SMTPPass</code> (Gmail App Password) in <code>.env</code>.</div>
                    </div>
                <?php endif; ?>

                <form action="<?= base_url('verify-email') ?>" method="post">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Registered Gmail / Email *</label>
                        <input type="email" name="email" class="form-control" value="<?= esc(old('email', $email ?? '')) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">6-Digit OTP *</label>
                        <input type="text" name="otp" class="form-control form-control-lg text-center fw-bold" maxlength="6" pattern="[0-9]{6}" placeholder="000000" style="letter-spacing:0.35em;" required autofocus>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">Verify &amp; Activate Account</button>
                </form>

                <form action="<?= base_url('verify-email/resend') ?>" method="post" class="mt-3 text-center">
                    <?= csrf_field() ?>
                    <input type="hidden" name="email" value="<?= esc($email ?? '') ?>">
                    <button type="submit" class="btn btn-link btn-sm text-decoration-none">Resend 6-Digit OTP to Gmail</button>
                </form>
            </div>
        </div>
    </div>
</div>
