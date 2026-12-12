<!-- ========================================================================= -->
<!-- PAGE 1: PARTICIPANT-ONLY REGISTRATION WITH GMAIL OTP VERIFICATION         -->
<!-- ========================================================================= -->
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="ds-card p-4 p-md-5">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <div>
                        <h2 class="h4 fw-bold mb-1">Participant Account Registration</h2>
                        <p class="text-muted small mb-0">Register as a hackathon participant. All details are saved and verified via 6-digit Gmail OTP.</p>
                    </div>
                    <span class="badge bg-primary-subtle text-primary"><i class="bi bi-google me-1"></i>Gmail OTP Verified</span>
                </div>

                <form action="<?= base_url('register') ?>" method="post" class="mt-4">
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Full Name *</label>
                            <input type="text" name="name" class="form-control" value="<?= old('name') ?>" placeholder="Enter your full name" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Gmail Address *</label>
                            <input type="email" name="email" data-real-email="1" class="form-control" value="<?= old('email') ?>" placeholder="yourname@gmail.com" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Preferred Username</label>
                            <input type="text" name="username" class="form-control" value="<?= old('username') ?>" placeholder="letters, numbers, _ or - (no spaces)">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Phone Number *</label>
                            <input type="text" name="phone" class="form-control" value="<?= old('phone') ?>" placeholder="+91 98XXXXXXXX" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Select College</label>
                            <select name="college_id" class="form-select">
                                <option value="">— Add New College Next —</option>
                                <?php foreach ($colleges as $c): ?>
                                    <option value="<?= (int) $c['id'] ?>" <?= old('college_id') == $c['id'] ? 'selected' : '' ?>><?= esc($c['name']) ?> (<?= esc($c['code']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Or Enter College Name</label>
                            <input type="text" name="new_college_name" class="form-control" value="<?= old('new_college_name') ?>" placeholder="Your College Name">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold">City</label>
                            <input type="text" name="new_college_city" class="form-control" value="<?= old('new_college_city') ?>" placeholder="City">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">College Roll / ID Number *</label>
                            <input type="text" name="roll_number" class="form-control" value="<?= old('roll_number') ?>" placeholder="e.g. CS2026-01" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Department *</label>
                            <input type="text" name="department" class="form-control" value="<?= old('department') ?>" placeholder="Computer Engineering" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Academic Year *</label>
                            <select name="academic_year" class="form-select" required>
                                <option value="">Select Year...</option>
                                <?php foreach (['First Year', 'Second Year', 'Third Year', 'Final Year', 'Postgraduate'] as $yr): ?>
                                    <option value="<?= $yr ?>" <?= old('academic_year') === $yr ? 'selected' : '' ?>><?= $yr ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">GitHub Profile URL</label>
                            <input type="url" name="github_url" class="form-control" value="<?= old('github_url') ?>" placeholder="https://github.com/username">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Portfolio / LinkedIn URL</label>
                            <input type="url" name="portfolio_url" class="form-control" value="<?= old('portfolio_url') ?>" placeholder="https://linkedin.com/in/username">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Key Skills</label>
                            <input type="text" name="skills" class="form-control" value="<?= old('skills') ?>" placeholder="PHP, MySQL, React, AI...">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Short Bio</label>
                            <input type="text" name="bio" class="form-control" value="<?= old('bio') ?>" placeholder="Brief introduction">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Password (min 8 chars) *</label>
                            <input type="password" name="password" class="form-control" minlength="8" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Confirm Password *</label>
                            <input type="password" name="password_confirm" class="form-control" minlength="8" required>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 mt-4 py-2 fw-semibold">
                        <i class="bi bi-envelope-check me-2"></i>Register &amp; Send Gmail OTP
                    </button>
                </form>

                <div class="text-center mt-3 small text-muted">
                    Already verified? <a href="<?= base_url('login') ?>" class="text-decoration-none fw-semibold">Participant Sign In</a>
                </div>
            </div>
        </div>
    </div>
</div>
