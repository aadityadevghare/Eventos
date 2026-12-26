<!-- ========================================================================= -->
<!-- PAGE 1: PARTICIPANT SIGN-IN PORTAL                                        -->
<!-- ========================================================================= -->
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-5">
            <div class="ds-card p-4 p-md-5">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <img src="<?= base_url('assets/img/outplay/outplay-mark.svg') ?>" alt="OUTPLAY" width="38" height="38" class="flex-shrink-0">
                    <div>
                        <h2 class="h5 fw-bold mb-0">Participant Sign In</h2>
                        <div class="text-muted small">Access your hackathon teams, submissions, passes &amp; certificates</div>
                    </div>
                </div>

                <form action="<?= base_url('login') ?>" method="post" class="mt-4">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Registered Gmail or Username</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light"><i class="bi bi-envelope"></i></span>
                            <input type="text" name="identifier" class="form-control" value="<?= old('identifier') ?>" placeholder="yourname@gmail.com or username" required autofocus>
                        </div>
                    </div>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between">
                            <label class="form-label small fw-semibold">Password</label>
                            <a href="<?= base_url('forgot-password') ?>" class="small text-decoration-none">Forgot password (Gmail OTP)?</a>
                        </div>
                        <div class="input-group">
                            <span class="input-group-text bg-light"><i class="bi bi-lock"></i></span>
                            <input type="password" name="password" class="form-control" placeholder="Enter your password" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                        <i class="bi bi-box-arrow-in-right me-2"></i>Sign In as Participant
                    </button>
                </form>

                <?php if (! empty($googleClientId)): ?>
                    <div class="text-center my-3 text-muted small">or continue with Google</div>
                    <script src="https://accounts.google.com/gsi/client" async defer></script>
                    <div id="g_id_onload"
                         data-client_id="<?= esc($googleClientId) ?>"
                         data-login_uri="<?= base_url('auth/google-verify') ?>"
                         data-auto_prompt="false">
                    </div>
                    <div class="g_id_signin d-flex justify-content-center" data-type="standard" data-size="large" data-theme="outline" data-text="signin_with" data-shape="rectangular"></div>
                <?php endif; ?>

                <div class="border-top pt-3 mt-4 text-center small text-muted">
                    New Participant? <a href="<?= base_url('register') ?>" class="fw-semibold text-decoration-none">Create Participant Account</a>
                </div>
            </div>
        </div>
    </div>
</div>
