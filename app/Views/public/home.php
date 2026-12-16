<!-- Split Editorial Hero + Live Platform Snapshot (Matches media_1797438820004_5c05d142.jpg) -->
<section class="ed-hero">
    <div class="container">
        <div class="row align-items-center g-4 g-lg-5">
            <div class="col-lg-7">
                <span class="ed-pill-badge">
                    <i class="bi bi-shield-lock-fill"></i> Drishya Solutions — Automated Hackathon &amp; Event Suite
                </span>
                <h1 class="ed-hero-title">
                    Transparent Hackathon Evaluation, Event Automation &amp;
                    <span class="ed-gradient-text">QR Verification</span>
                </h1>
                <p class="ed-hero-desc">
                    End-to-end orchestration for colleges: registration &amp; KYC, blind anonymous judging, tamper-proof result calculation, 3D lab seating, digital certificates, event passes, and expense auditing.
                </p>

                <div class="ed-hero-actions">
                    <a href="<?= base_url('login') ?>" class="ed-btn-primary">
                        <i class="bi bi-box-arrow-in-right"></i> Participant Login / Register
                    </a>
                    <a href="#featured-events" class="ed-btn-outline">
                        <i class="bi bi-compass"></i> Explore Events
                    </a>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="ed-hero-visual-wrap">
                    <div class="ed-hero-orb" aria-hidden="true"></div>
                    <div class="ed-hero-blend">
                        <img
                            src="<?= base_url('assets/img/hero-architecture.jpg?v=8') ?>"
                            alt="Monochrome architectural pavilion with violet lighting"
                            class="ed-hero-img"
                        >
                        <div class="ed-hero-overlay"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Horizontal Live Platform Snapshot Bar -->
        <div class="ed-snapshot-wrap">
            <div class="ed-snapshot-kicker">Live Platform Snapshot</div>
            <div class="ed-snapshot-bar">
                <div class="row g-3">
                    <div class="col-6 col-lg-3 ed-stat-col">
                        <div class="ed-stat-item">
                            <div class="ed-stat-icon"><i class="bi bi-calendar2-event"></i></div>
                            <div class="ed-stat-number"><?= (int) ($stats['events'] ?? 0) ?></div>
                            <div class="ed-stat-label">Active &amp; Planned Events</div>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3 ed-stat-col">
                        <div class="ed-stat-item">
                            <div class="ed-stat-icon"><i class="bi bi-building"></i></div>
                            <div class="ed-stat-number"><?= (int) ($stats['colleges'] ?? 0) ?></div>
                            <div class="ed-stat-label">Participating Colleges</div>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3 ed-stat-col">
                        <div class="ed-stat-item">
                            <div class="ed-stat-icon"><i class="bi bi-people"></i></div>
                            <div class="ed-stat-number"><?= (int) ($stats['participants'] ?? 0) ?></div>
                            <div class="ed-stat-label">Verified Participants</div>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3 ed-stat-col">
                        <div class="ed-stat-item">
                            <div class="ed-stat-icon"><i class="bi bi-patch-check"></i></div>
                            <div class="ed-stat-number"><?= (int) ($stats['certificates'] ?? 0) ?></div>
                            <div class="ed-stat-label">QR Certificates Issued</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Featured Events & Hackathons Section -->
<section id="featured-events" class="ed-section">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h2 class="ed-section-heading">Featured Events &amp; Hackathons</h2>
                <p class="ed-section-sub">Live database-backed event schedules and registration status</p>
            </div>
            <a href="<?= base_url('register') ?>" class="ed-join-btn">
                Join an Event <i class="bi bi-arrow-right"></i>
            </a>
        </div>

        <?php if (! empty($needsSetup)): ?>
            <div class="alert ed-setup-alert d-flex flex-wrap justify-content-between align-items-center gap-2 p-4 mb-4">
                <div>
                    <i class="bi bi-database-exclamation me-2 text-warning"></i>
                    <strong class="text-white">First-Time Database Setup Needed:</strong> Start MySQL in XAMPP and run the one-click setup wizard to create tables &amp; demo accounts.
                </div>
                <a href="<?= base_url('setup') ?>" class="btn btn-sm btn-warning fw-semibold">Open Setup Wizard</a>
            </div>
        <?php endif; ?>

        <?php if (empty($events)): ?>
            <div class="ed-empty-card p-5 text-center">
                <i class="bi bi-calendar-x fs-1 d-block mb-2" style="color: var(--ed-purple-light);"></i>
                No public events found yet. Sign in as Teacher or Super Admin to create events or seed the database.
            </div>
        <?php else: ?>
            <div class="row g-4">
                <?php foreach ($events as $ev): ?>
                    <div class="col-md-6 col-lg-4">
                        <article class="ed-event-card">
                            <?php if (! empty($ev['banner_path'])): ?>
                                <div class="ed-event-banner">
                                    <img src="<?= base_url($ev['banner_path']) ?>" alt="<?= esc($ev['title']) ?>">
                                </div>
                            <?php endif; ?>
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                                <span class="ed-category-pill"><?= esc($ev['category_name'] ?? ucfirst($ev['event_type'])) ?></span>
                                <?= status_badge($ev['status']) ?>
                            </div>
                            <h3 class="ed-event-title"><?= esc($ev['title']) ?></h3>
                            <p class="ed-event-desc"><?= esc(mb_strimwidth($ev['description'], 0, 125, '...')) ?></p>
                            <div class="ed-event-meta">
                                <div><i class="bi bi-building me-1"></i> <?= esc($ev['college_name'] ?? 'Institution') ?></div>
                                <div><i class="bi bi-geo-alt me-1"></i> <?= esc($ev['venue']) ?></div>
                                <div><i class="bi bi-calendar3 me-1"></i> <?= date('d M Y', strtotime($ev['start_date'])) ?> — <?= date('d M Y', strtotime($ev['end_date'])) ?></div>
                            </div>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
