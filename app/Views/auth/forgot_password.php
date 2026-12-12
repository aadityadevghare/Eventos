<!-- ========================================================================= -->
<!-- SECTION 1: FORGOT PASSWORD — SEND OTP TO GMAIL                            -->
<!-- ========================================================================= -->
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="ds-card p-4 p-md-5">
                <h2 class="h4 fw-bold mb-1">Forgot Password</h2>
                <p class="text-muted small mb-4">Enter your registered Gmail address and we will send a 6-digit OTP to reset your password.</p>

                <form action="<?= base_url('forgot-password') ?>" method="post">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Registered Gmail / Email *</label>
                        <input type="email" name="email" class="form-control" value="<?= old('email') ?>" placeholder="yourname@gmail.com" required autofocus>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                        <i class="bi bi-send-check me-1"></i>Send 6-Digit OTP to Gmail
                    </button>
                </form>
                <div class="text-center mt-3 small">
                    <a href="<?= base_url('login') ?>" class="text-decoration-none">Back to Sign In</a>
                </div>
            </div>
        </div>
    </div>
</div>
