<section class="py-5 text-white" style="background: linear-gradient(135deg, #0b1224 0%, #1e3a8a 60%, #831843 100%);">
    <div class="container py-4">
        <div class="row align-items-center g-4">
            <div class="col-lg-7">
                <span class="badge rounded-pill bg-white bg-opacity-10 border border-white border-opacity-25 px-3 py-2 mb-3">
                    <i class="bi bi-shield-lock-fill me-1"></i> Drishya Solutions — Automated Hackathon & Event Suite
                </span>
                <h1 class="display-5 fw-bold mb-3">Transparent Hackathon Evaluation, Event Automation & QR Verification</h1>
                <p class="lead text-white-50 mb-4">
                    End-to-end orchestration for colleges: registration & KYC, blind anonymous judging, tamper-proof result calculation, 3D lab seating, digital certificates, event passes, and expense auditing.
                </p>
                <div class="d-flex flex-wrap gap-2">
                    <a href="<?= base_url('login') ?>" class="btn btn-light btn-lg fw-semibold px-4 text-primary">
                        <i class="bi bi-box-arrow-in-right me-2"></i>Participant Login
                    </a>
                    <a href="<?= base_url('register') ?>" class="btn btn-outline-light btn-lg px-4">
                        <i class="bi bi-person-plus me-2"></i>Participant Register
                    </a>
                    <a href="<?= base_url('verify-certificate') ?>" class="btn btn-outline-info btn-lg px-4">
                        <i class="bi bi-qr-code me-2"></i>Verify Certificate
                    </a>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="card border-0 shadow-lg rounded-4 bg-white text-dark p-4">
                    <h5 class="fw-bold mb-3">Live Platform Snapshot</h5>
                    <div class="row g-3">
                        <div class="col-6">
                            <div class="p-3 rounded-3 bg-primary-subtle">
                                <div class="h3 fw-bold mb-0 tabular-nums text-primary"><?= (int) ($stats['events'] ?? 0) ?></div>
                                <div class="small text-secondary">Active & Planned Events</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-3 rounded-3 bg-success-subtle">
                                <div class="h3 fw-bold mb-0 tabular-nums text-success"><?= (int) ($stats['colleges'] ?? 0) ?></div>
                                <div class="small text-secondary">Participating Colleges</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-3 rounded-3 bg-info-subtle">
                                <div class="h3 fw-bold mb-0 tabular-nums text-info-emphasis"><?= (int) ($stats['participants'] ?? 0) ?></div>
                                <div class="small text-secondary">Verified Participants</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-3 rounded-3 bg-warning-subtle">
                                <div class="h3 fw-bold mb-0 tabular-nums text-warning-emphasis"><?= (int) ($stats['certificates'] ?? 0) ?></div>
                                <div class="small text-secondary">QR Certificates Issued</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="h4 fw-bold mb-1">Featured Events & Hackathons</h2>
            <p class="text-muted small mb-0">Live database-backed event schedules and registration status</p>
        </div>
        <a href="<?= base_url('register') ?>" class="btn btn-outline-primary btn-sm">Join an Event <i class="bi bi-arrow-right ms-1"></i></a>
    </div>

    <?php if (! empty($needsSetup)): ?>
        <div class="alert alert-warning border-0 shadow-sm d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <i class="bi bi-database-exclamation me-2"></i>
                <strong>First-Time Database Setup Needed:</strong> Start MySQL in XAMPP and run the one-click setup wizard to create tables &amp; demo accounts.
            </div>
            <a href="<?= base_url('setup') ?>" class="btn btn-sm btn-warning fw-semibold">Open Setup Wizard</a>
        </div>
    <?php endif; ?>

    <?php if (empty($events)): ?>
        <div class="ds-card p-5 text-center text-muted">
            <i class="bi bi-calendar-x fs-1 d-block mb-2"></i>
            No public events found yet. Sign in as Teacher or Super Admin to create events or seed the database.
        </div>
    <?php else: ?>
        <div class="row g-4">
            <?php foreach ($events as $ev): ?>
                <div class="col-md-6 col-lg-4">
                    <div class="ds-card h-100 p-4 d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <span class="badge bg-primary-subtle text-primary"><?= esc($ev['category_name'] ?? ucfirst($ev['event_type'])) ?></span>
                            <?= status_badge($ev['status']) ?>
                        </div>
                        <h3 class="h5 fw-bold mb-2"><?= esc($ev['title']) ?></h3>
                        <p class="text-secondary small flex-grow-1"><?= esc(mb_strimwidth($ev['description'], 0, 125, '...')) ?></p>
                        <div class="border-top pt-3 mt-2 small text-muted">
                            <div><i class="bi bi-building me-1"></i> <?= esc($ev['college_name'] ?? 'Institution') ?></div>
                            <div><i class="bi bi-geo-alt me-1"></i> <?= esc($ev['venue']) ?></div>
                            <div><i class="bi bi-calendar3 me-1"></i> <?= date('d M Y', strtotime($ev['start_date'])) ?> — <?= date('d M Y', strtotime($ev['end_date'])) ?></div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
