<?php
$isLoggedIn = (bool) session()->get('auth_logged_in');
$primaryAuthUrl = $isLoggedIn ? base_url('dashboard') : base_url('login');
$primaryAuthLabel = $isLoggedIn ? 'Go to Dashboard' : 'Participant Login / Register';

$arenas = [
    [
        'num'   => '01',
        'title' => 'Hackathons',
        'desc'  => '24-hour product sprints, rapid prototyping, and multi-round team builds.',
        'img'   => 'assets/img/outplay/hackathon-team.jpg',
        'alt'   => 'Students collaborating on laptops during a hackathon sprint',
        'query' => 'hackathon',
        'span'  => 'is-wide',
    ],
    [
        'num'   => '02',
        'title' => 'Coding Contests',
        'desc'  => 'Algorithmic problem-solving, speed debugging, and competitive programming.',
        'img'   => 'assets/img/outplay/coding-dark.jpg',
        'alt'   => 'Programming code displayed on a dark monitor',
        'query' => 'coding',
        'span'  => 'is-tall',
    ],
    [
        'num'   => '03',
        'title' => 'Robotics & Hardware',
        'desc'  => 'Autonomous bots, embedded circuitry, and hardware engineering challenges.',
        'img'   => 'assets/img/outplay/robotics-arm.jpg',
        'alt'   => 'Robotic arm positioned above a black circuit board',
        'query' => 'robot',
        'span'  => 'is-tall',
    ],
    [
        'num'   => '04',
        'title' => 'AI & Machine Learning',
        'desc'  => 'Applied ML models, neural architectures, and data-driven intelligence tracks.',
        'img'   => 'assets/img/outplay/ai-ml-neural.jpg',
        'alt'   => 'Artificial intelligence code projection visual',
        'query' => 'ai',
        'span'  => '',
    ],
    [
        'num'   => '05',
        'title' => 'Cybersecurity & CTF',
        'desc'  => 'Capture-the-flag arenas, network defense, and security auditing challenges.',
        'img'   => 'assets/img/outplay/cyber-server.jpg',
        'alt'   => 'Illuminated server rack infrastructure for cybersecurity challenges',
        'query' => 'cyber',
        'span'  => '',
    ],
    [
        'num'   => '06',
        'title' => 'Esports & Gaming',
        'desc'  => 'Competitive college brackets, LAN arenas, and tactical squad tournaments.',
        'img'   => 'assets/img/outplay/esports-rigs.jpg',
        'alt'   => 'Esports tournament arena with illuminated gaming setups',
        'query' => 'esport',
        'span'  => '',
    ],
    [
        'num'   => '07',
        'title' => 'Quiz Competitions',
        'desc'  => 'High-speed buzzer rounds, tech trivia, and inter-college quiz finals.',
        'img'   => 'assets/img/outplay/quiz-stage.jpg',
        'alt'   => 'Participants seated in a competition auditorium',
        'query' => 'quiz',
        'span'  => 'is-tall',
    ],
    [
        'num'   => '08',
        'title' => 'Design & UI/UX',
        'desc'  => 'Product design challenges, interactive wireframes, and rapid interface sprints.',
        'img'   => 'assets/img/outplay/design-ux.jpg',
        'alt'   => 'UI and UX wireframe sketches for a design competition',
        'query' => 'design',
        'span'  => 'is-tall',
    ],
    [
        'num'   => '09',
        'title' => 'Startup & Innovation',
        'desc'  => 'Founder pitches, business case battles, and live prototype exhibitions.',
        'img'   => 'assets/img/outplay/pitch-stage.jpg',
        'alt'   => 'Entrepreneur pitching an innovation prototype to an audience',
        'query' => 'project',
        'span'  => 'is-wide',
    ],
    [
        'num'   => '10',
        'title' => 'Technical Workshops',
        'desc'  => 'Hands-on engineering labs, hardware build sessions, and guided bootcamps.',
        'img'   => 'assets/img/outplay/workshop-1.jpg',
        'alt'   => 'Engineering participant assembling hardware in a technical workshop',
        'query' => 'workshop',
        'span'  => 'is-wide',
    ],
];

$resolveEventFallbackImage = static function (array $ev): string {
    $haystack = strtolower((string) (($ev['category_name'] ?? '') . ' ' . ($ev['event_type'] ?? '') . ' ' . ($ev['title'] ?? '')));
    if (str_contains($haystack, 'coding') || str_contains($haystack, 'program')) {
        return 'assets/img/outplay/coding-laptop.jpg';
    }
    if (str_contains($haystack, 'robot') || str_contains($haystack, 'hardware')) {
        return 'assets/img/outplay/robotics-arm.jpg';
    }
    if (str_contains($haystack, 'ai') || str_contains($haystack, 'machine') || str_contains($haystack, 'data')) {
        return 'assets/img/outplay/ai-ml-neural.jpg';
    }
    if (str_contains($haystack, 'cyber') || str_contains($haystack, 'security')) {
        return 'assets/img/outplay/cyber-server.jpg';
    }
    if (str_contains($haystack, 'esport') || str_contains($haystack, 'gaming')) {
        return 'assets/img/outplay/esports-rigs.jpg';
    }
    if (str_contains($haystack, 'workshop') || str_contains($haystack, 'symposium')) {
        return 'assets/img/outplay/workshop-1.jpg';
    }
    if (str_contains($haystack, 'project') || str_contains($haystack, 'startup') || str_contains($haystack, 'innovation')) {
        return 'assets/img/outplay/pitch-stage.jpg';
    }
    return 'assets/img/outplay/coding-laptop.jpg';
};
?>

<!-- ========================================================================= -->
<!-- SECTION 1: CINEMATIC HERO STAGE                                           -->
<!-- ========================================================================= -->
<section id="opHero" class="op-hero">
    <div class="op-stage-motion" aria-hidden="true">
        <div class="op-stage-glow"></div>
        <div class="op-stage-floor"></div>
        <div class="op-stage-frame"></div>
        <div class="op-beam op-beam-left"></div>
        <div class="op-beam op-beam-right"></div>
        <div class="op-stage-dust"></div>
        <div class="op-stage-vignette"></div>
    </div>

    <div class="container position-relative">
        <div class="row align-items-center g-4 g-lg-5">
            <div class="col-lg-6 col-xl-7">
                <div class="op-hero-kicker">
                    <span class="op-pulse-dot" aria-hidden="true"></span>
                    <span>OUTPLAY &bull; COMPETE &bull; LEARN &bull; GROW</span>
                </div>

                <h1 class="op-hero-title">
                    <span class="op-title-line"><span class="op-title-inner">YOUR NEXT</span></span>
                    <span class="op-title-line"><span class="op-title-inner op-red-text">BIG WIN</span></span>
                    <span class="op-title-line"><span class="op-title-inner">STARTS HERE.</span></span>
                </h1>

                <p class="op-hero-desc">
                    Discover competitions, hackathons, challenges and opportunities. Participate, showcase your skills and stand out — with team KYC, blind anonymous judging, 3D lab seating, QR passes, and verifiable certificates.
                </p>

                <div class="op-hero-actions">
                    <a href="<?= $primaryAuthUrl ?>" class="op-btn-primary">
                        <i class="bi bi-box-arrow-in-right"></i> <?= esc($primaryAuthLabel) ?>
                    </a>
                    <a href="#featured-events" class="op-btn-outline">
                        <i class="bi bi-compass"></i> Explore Events
                    </a>
                </div>

                <div class="op-hero-pills">
                    <span><i class="bi bi-shield-lock-fill"></i> Blind Evaluation</span>
                    <span><i class="bi bi-qr-code-scan"></i> Instant QR Passes</span>
                    <span><i class="bi bi-patch-check-fill"></i> Verified Certificates</span>
                </div>
            </div>

            <div class="col-lg-6 col-xl-5">
                <div id="opHeroCollage" class="op-hero-collage" data-op-parallax="0.045">
                    <div class="op-collage-main op-corner-box op-hero-tilt">
                        <span class="op-corner-tr" aria-hidden="true"></span>
                        <span class="op-corner-bl" aria-hidden="true"></span>
                        <img
                            src="<?= base_url('assets/img/outplay/hackathon-solo.jpg') ?>"
                            alt="Developers competing in a dimly lit hackathon arena"
                            fetchpriority="high"
                            decoding="async"
                        >
                        <div class="op-collage-scrim"></div>
                        <div class="op-collage-caption">
                            <span class="op-collage-tag">LIVE ARENA // COMPETITIONS</span>
                            <div class="op-collage-title">Build. Pitch. Outplay.</div>
                        </div>
                    </div>

                    <button type="button" class="op-collage-float op-collage-float-top op-hero-tilt op-collage-swap" data-tag="TRACK 01 // CODE &amp; CYBER" aria-label="Swap Coding and Cyber card into hero spotlight">
                        <img
                            src="<?= base_url('assets/img/outplay/hero-code-sprint.jpg?v=2') ?>"
                            alt="Dual-monitor software engineering and cybersecurity sprint workstation"
                            decoding="async"
                        >
                        <div class="op-collage-scrim"></div>
                        <span class="op-float-label">CODING &amp; CYBER</span>
                    </button>

                    <button type="button" class="op-collage-float op-collage-float-bottom op-hero-tilt op-collage-swap" data-tag="TRACK 02 // HARDWARE &amp; AI" aria-label="Swap Hardware and AI card into hero spotlight">
                        <img
                            src="<?= base_url('assets/img/outplay/hero-robotics-ai.jpg?v=2') ?>"
                            alt="Precision carbon robotic arm testing an AI neural microchip"
                            decoding="async"
                        >
                        <div class="op-collage-scrim"></div>
                        <span class="op-float-label">HARDWARE &amp; AI</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ========================================================================= -->
<!-- SECTION 2: KINETIC COMPETITION DISCIPLINE TICKER                          -->
<!-- ========================================================================= -->
<div class="op-marquee" aria-hidden="true">
    <div class="op-marquee-track">
        <?php for ($loop = 0; $loop < 2; $loop++): ?>
            <div class="op-marquee-group">
                <span>HACKATHONS</span><span class="op-marquee-sep">//</span>
                <span>CODING CONTESTS</span><span class="op-marquee-sep">//</span>
                <span>ROBOTICS</span><span class="op-marquee-sep">//</span>
                <span>AI &amp; MACHINE LEARNING</span><span class="op-marquee-sep">//</span>
                <span>CYBERSECURITY CTF</span><span class="op-marquee-sep">//</span>
                <span>ESPORTS TOURNAMENTS</span><span class="op-marquee-sep">//</span>
                <span>QUIZ BATTLES</span><span class="op-marquee-sep">//</span>
                <span>STARTUP PITCHES</span><span class="op-marquee-sep">//</span>
                <span>DESIGN SPRINTS</span><span class="op-marquee-sep">//</span>
                <span>TECH WORKSHOPS</span><span class="op-marquee-sep">//</span>
            </div>
        <?php endfor; ?>
    </div>
</div>

<!-- ========================================================================= -->
<!-- SECTION 3: LIVE DATABASE PLATFORM TELEMETRY BAR                           -->
<!-- ========================================================================= -->
<section id="opSnapshot" class="op-snapshot-section">
    <div class="container">
        <div class="op-snapshot-kicker op-reveal">
            <span class="op-pulse-dot" aria-hidden="true"></span>
            <span>Live Platform Telemetry</span>
        </div>
        <div class="op-snapshot-bar op-reveal" style="--op-delay: 80ms;">
            <div class="row g-3">
                <div class="col-6 col-lg-3 op-stat-col">
                    <div class="op-stat-item">
                        <div class="op-stat-icon"><i class="bi bi-calendar2-event"></i></div>
                        <div class="op-stat-number" data-count-to="<?= (int) ($stats['events'] ?? 0) ?>"><?= (int) ($stats['events'] ?? 0) ?></div>
                        <div class="op-stat-label">Active &amp; Planned Events</div>
                    </div>
                </div>
                <div class="col-6 col-lg-3 op-stat-col">
                    <div class="op-stat-item">
                        <div class="op-stat-icon"><i class="bi bi-building"></i></div>
                        <div class="op-stat-number" data-count-to="<?= (int) ($stats['colleges'] ?? 0) ?>"><?= (int) ($stats['colleges'] ?? 0) ?></div>
                        <div class="op-stat-label">Participating Colleges</div>
                    </div>
                </div>
                <div class="col-6 col-lg-3 op-stat-col">
                    <div class="op-stat-item">
                        <div class="op-stat-icon"><i class="bi bi-people"></i></div>
                        <div class="op-stat-number" data-count-to="<?= (int) ($stats['participants'] ?? 0) ?>"><?= (int) ($stats['participants'] ?? 0) ?></div>
                        <div class="op-stat-label">Verified Participants</div>
                    </div>
                </div>
                <div class="col-6 col-lg-3 op-stat-col">
                    <div class="op-stat-item">
                        <div class="op-stat-icon"><i class="bi bi-patch-check"></i></div>
                        <div class="op-stat-number" data-count-to="<?= (int) ($stats['certificates'] ?? 0) ?>"><?= (int) ($stats['certificates'] ?? 0) ?></div>
                        <div class="op-stat-label">QR Certificates Issued</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ========================================================================= -->
<!-- SECTION 4: 3D ORBITAL COMPETITIONS WHEEL (SAARANG-INSPIRED SHOWCASE)      -->
<!-- ========================================================================= -->
<section id="arenas" class="op-section op-wheel-section">
    <div class="op-wheel-bg" aria-hidden="true">
        <div class="op-wheel-glow"></div>
        <div class="op-wheel-gridlines"></div>
    </div>

    <div class="container position-relative">
        <div class="op-wheel-header op-reveal">
            <p class="op-wheel-kicker">OUTPLAY &bull; COMPETE &bull; LEARN &bull; GROW</p>
            <h2 class="op-wheel-heading">COMPETITIONS</h2>
            <span class="op-rule-red" aria-hidden="true"></span>
        </div>
    </div>

    <div
        id="opWheelStage"
        class="op-wheel-stage"
        role="region"
        aria-label="Competition categories — drag the wheel, click any card, or use arrow keys"
        tabindex="0"
    >
        <div class="op-wheel-vignette" aria-hidden="true"></div>
        <?php foreach ($arenas as $idx => $arena): ?>
            <div
                class="op-wheel-card"
                role="button"
                tabindex="0"
                data-wheel-index="<?= $idx ?>"
                data-arena-query="<?= esc($arena['query']) ?>"
                data-arena-title="<?= esc($arena['title']) ?>"
                data-arena-desc="<?= esc($arena['desc']) ?>"
                aria-label="<?= esc($arena['title']) ?>"
            >
                <div class="op-wheel-card-inner op-corner-box">
                    <span class="op-corner-tr" aria-hidden="true"></span>
                    <span class="op-corner-bl" aria-hidden="true"></span>
                    <img
                        src="<?= base_url($arena['img']) ?>"
                        alt="<?= esc($arena['alt']) ?>"
                        class="op-wheel-img"
                        draggable="false"
                        loading="eager"
                        decoding="async"
                    >
                    <div class="op-wheel-scrim"></div>
                    <div class="op-wheel-meta">
                        <p class="op-wheel-num"><?= esc($arena['num']) ?> / <?= str_pad((string) count($arenas), 2, '0', STR_PAD_LEFT) ?></p>
                        <h3 class="op-wheel-title"><?= esc($arena['title']) ?></h3>
                        <p class="op-wheel-sub"><?= esc($arena['desc']) ?></p>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<!-- ========================================================================= -->
<!-- SECTION 5: EDITORIAL SPLIT MANIFESTO (SAARANG IMAGE-1 INSPIRED)           -->
<!-- ========================================================================= -->
<section id="manifesto" class="op-manifesto-section">
    <div class="op-manifesto-geo" aria-hidden="true"></div>
    <div class="container position-relative">
        <div class="row align-items-center g-4 g-lg-5">
            <div class="col-lg-6 op-reveal">
                <div class="op-manifesto-kicker">OUTPLAY &bull; COMPETITIONS &amp; CHALLENGES</div>
                <h2 class="op-manifesto-title">
                    <span>YOUR</span>
                    <span class="op-red-text">SKILLS</span>
                    <span>MATTER</span>
                </h2>
                <span class="op-manifesto-rule" aria-hidden="true"></span>
            </div>

            <div class="col-lg-6 op-reveal" style="--op-delay: 90ms;">
                <div class="op-manifesto-box">
                    <p>
                        Ever wanted to compete in an arena where what you build actually counts?
                        <strong class="op-red-inline">OUTPLAY</strong> is your stage to build, pitch, debug, and lead.
                    </p>
                    <p>
                        Dive into multi-round hackathons, coding showdowns, robotics builds, and startup challenges evaluated through blind rubrics and verified rankings.
                    </p>
                    <p class="op-manifesto-accent">
                        Come curious. Compete fearless.<br>
                        Leave with verified credentials that speak for themselves.
                    </p>
                    <a href="<?= $isLoggedIn ? base_url('student/events') : base_url('register') ?>" class="op-manifesto-cta">
                        REGISTER NOW
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ========================================================================= -->
<!-- SECTION 5B: POPULAR EVENTS GAPLESS MOSAIC (SAARANG-INSPIRED TRACK GRID)   -->
<!-- ========================================================================= -->
<?php
$popularActionUrl = $isLoggedIn ? base_url('student/events') : base_url('register');
?>
<section id="popular-events" class="op-pop-section">
    <div class="op-pop-container">
        <div class="op-pop-header op-reveal">
            <h2 class="op-pop-heading">POPULAR EVENTS</h2>
            <a href="#featured-events" class="op-pop-explore-btn">
                Explore Events <i class="bi bi-arrow-up-right"></i>
            </a>
            <span class="op-pop-edition">OUTPLAY // TRACKS</span>
        </div>

        <div class="op-pop-grid op-reveal" style="--op-delay: 60ms;">
            <!-- ROW 1: 3 Equal Tiles (4 + 4 + 4) -->
            <a href="<?= $popularActionUrl ?>" class="op-pop-tile op-span-4">
                <img src="<?= base_url('assets/img/outplay/hackathon-team.jpg') ?>" alt="Hackathon team working on laptops" loading="lazy" decoding="async">
                <div class="op-pop-scrim"></div>
                <div class="op-pop-content">
                    <span class="op-pop-cat">HACKATHON ARENA</span>
                    <h3 class="op-pop-title">24H HACKSPRINT</h3>
                    <span class="op-pop-view">VIEW <i class="bi bi-arrow-right"></i></span>
                </div>
            </a>

            <a href="<?= $popularActionUrl ?>" class="op-pop-tile op-span-4">
                <img src="<?= base_url('assets/img/outplay/coding-dark.jpg') ?>" alt="Competitive programming code screen" loading="lazy" decoding="async">
                <div class="op-pop-scrim"></div>
                <div class="op-pop-content">
                    <span class="op-pop-cat">ALGORITHMIC CODING</span>
                    <h3 class="op-pop-title">CODE CLASH</h3>
                    <span class="op-pop-view">VIEW <i class="bi bi-arrow-right"></i></span>
                </div>
            </a>

            <a href="<?= $popularActionUrl ?>" class="op-pop-tile op-span-4">
                <img src="<?= base_url('assets/img/outplay/robotics-arm.jpg') ?>" alt="Robotics arm and hardware circuit board" loading="lazy" decoding="async">
                <div class="op-pop-scrim"></div>
                <span class="op-pop-top-pill">FEATURED TRACK</span>
                <div class="op-pop-content">
                    <span class="op-pop-cat">ROBOTICS &amp; HARDWARE</span>
                    <h3 class="op-pop-title">ROBO ARENA</h3>
                    <span class="op-pop-view">VIEW <i class="bi bi-arrow-right"></i></span>
                </div>
            </a>

            <!-- ROW 2: Asymmetric 4-Tile Split (2 + 4 + 2 Spotlight + 4) -->
            <a href="<?= $popularActionUrl ?>" class="op-pop-tile op-span-2">
                <img src="<?= base_url('assets/img/outplay/ai-ml-neural.jpg') ?>" alt="Artificial intelligence and machine learning showcase" loading="lazy" decoding="async">
                <div class="op-pop-scrim"></div>
                <div class="op-pop-content">
                    <span class="op-pop-cat">AI &amp; ML</span>
                    <h3 class="op-pop-title">NEURAL LAB</h3>
                    <span class="op-pop-view">VIEW <i class="bi bi-arrow-right"></i></span>
                </div>
            </a>

            <a href="<?= $popularActionUrl ?>" class="op-pop-tile op-span-4">
                <img src="<?= base_url('assets/img/outplay/cyber-server.jpg') ?>" alt="Cybersecurity server rack infrastructure" loading="lazy" decoding="async">
                <div class="op-pop-scrim"></div>
                <div class="op-pop-content">
                    <span class="op-pop-cat">CYBERSECURITY</span>
                    <h3 class="op-pop-title">CYBERSHIELD CTF</h3>
                    <span class="op-pop-view">VIEW <i class="bi bi-arrow-right"></i></span>
                </div>
            </a>

            <a href="#featured-events" class="op-pop-tile op-pop-spotlight op-span-2">
                <div class="op-pop-spotlight-inner">
                    <h3 class="op-pop-spotlight-title">SPOTLIGHT</h3>
                    <span class="op-pop-spotlight-sub">LIVE ARENAS</span>
                </div>
            </a>

            <a href="<?= $popularActionUrl ?>" class="op-pop-tile op-span-4">
                <img src="<?= base_url('assets/img/outplay/esports-rigs.jpg') ?>" alt="Esports tournament gaming arena" loading="lazy" decoding="async">
                <div class="op-pop-scrim"></div>
                <div class="op-pop-content">
                    <span class="op-pop-cat">ESPORTS &amp; GAMING</span>
                    <h3 class="op-pop-title">LAN SHOWDOWN</h3>
                    <span class="op-pop-view">VIEW <i class="bi bi-arrow-right"></i></span>
                </div>
            </a>

            <!-- ROW 3: 2 Wide Tiles (6 + 6) -->
            <a href="<?= $popularActionUrl ?>" class="op-pop-tile op-span-6 op-pop-tall">
                <img src="<?= base_url('assets/img/outplay/quiz-stage.jpg') ?>" alt="Participants in quiz competition auditorium" loading="lazy" decoding="async">
                <div class="op-pop-scrim"></div>
                <div class="op-pop-content">
                    <span class="op-pop-cat">QUIZ &amp; TRIVIA</span>
                    <h3 class="op-pop-title">TECH QUIZ</h3>
                    <span class="op-pop-view">VIEW <i class="bi bi-arrow-right"></i></span>
                </div>
            </a>

            <a href="<?= $popularActionUrl ?>" class="op-pop-tile op-span-6 op-pop-tall">
                <img src="<?= base_url('assets/img/outplay/pitch-stage.jpg') ?>" alt="Startup pitch and prototype exhibition presentation" loading="lazy" decoding="async">
                <div class="op-pop-scrim"></div>
                <div class="op-pop-content">
                    <span class="op-pop-cat">INNOVATION &amp; STARTUPS</span>
                    <h3 class="op-pop-title">FOUNDER PITCH</h3>
                    <span class="op-pop-view">VIEW <i class="bi bi-arrow-right"></i></span>
                </div>
            </a>
        </div>
    </div>
</section>

<!-- ========================================================================= -->
<!-- SECTION 6: FEATURED EVENTS & HACKATHONS (LIVE DATABASE BACKED)            -->
<!-- ========================================================================= -->
<section id="featured-events" class="op-section op-section-alt">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4 op-reveal">
            <div>
                <div class="op-eyebrow">Live Schedules</div>
                <h2 class="op-section-heading">Featured Events &amp; Hackathons</h2>
                <p class="op-section-sub">Live database-backed event schedules, venues, and real-time registration status.</p>
            </div>
            <a href="<?= base_url('register') ?>" class="op-join-btn">
                Join an Event <i class="bi bi-arrow-right"></i>
            </a>
        </div>

        <?php if (! empty($needsSetup)): ?>
            <div class="alert op-setup-alert d-flex flex-wrap justify-content-between align-items-center gap-2 p-4 mb-4 op-reveal">
                <div>
                    <i class="bi bi-database-exclamation me-2 text-warning"></i>
                    <strong class="text-white">First-Time Database Setup Needed:</strong> Start MySQL in XAMPP and run the one-click setup wizard to create tables &amp; demo accounts.
                </div>
                <a href="<?= base_url('setup') ?>" class="btn btn-sm btn-warning fw-semibold">Open Setup Wizard</a>
            </div>
        <?php endif; ?>

        <?php if (empty($events)): ?>
            <div class="op-empty-stage op-reveal">
                <div class="op-empty-stage-grid" aria-hidden="true"></div>
                <div class="row align-items-center g-4 position-relative">
                    <div class="col-lg-7">
                        <div class="op-empty-badge">
                            <span class="op-radar-ring" aria-hidden="true"></span>
                            <span>ARENA STANDBY // LIVE SCHEDULE</span>
                        </div>
                        <h3 class="op-empty-title">
                            NEXT WAVE <span class="op-red-text">DROPPING SOON</span>
                        </h3>
                        <p class="op-empty-copy">
                            No public events found yet. Sign in as Teacher or Super Admin to create events or seed the database.
                        </p>
                        <div class="d-flex flex-wrap gap-2 mt-3">
                            <a href="<?= base_url('register') ?>" class="op-btn-primary">
                                <i class="bi bi-person-plus"></i> Register Early
                            </a>
                            <a href="<?= base_url('login') ?>" class="op-btn-outline">
                                <i class="bi bi-box-arrow-in-right"></i> Participant Login
                            </a>
                        </div>
                    </div>

                    <div class="col-lg-5">
                        <div class="op-empty-steps">
                            <div class="op-empty-step">
                                <span class="op-empty-step-num">01</span>
                                <div>
                                    <div class="op-empty-step-title">Squad Up &amp; Verify</div>
                                    <div class="op-empty-step-sub">Register with Gmail OTP &amp; complete college KYC</div>
                                </div>
                            </div>
                            <div class="op-empty-step">
                                <span class="op-empty-step-num">02</span>
                                <div>
                                    <div class="op-empty-step-title">Lock Your Build</div>
                                    <div class="op-empty-step-sub">Submit repos &amp; prototypes before round deadlines</div>
                                </div>
                            </div>
                            <div class="op-empty-step">
                                <span class="op-empty-step-num">03</span>
                                <div>
                                    <div class="op-empty-step-title">Climb &amp; Get Certified</div>
                                    <div class="op-empty-step-sub">Blind evaluation &amp; QR-verified certificates</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="op-filter-bar op-reveal" style="--op-delay: 60ms;">
                <div class="op-search-wrap">
                    <i class="bi bi-search"></i>
                    <input
                        type="search"
                        id="opEventSearch"
                        class="op-search-input"
                        placeholder="Search event title, category, college, venue..."
                        aria-label="Filter featured events"
                    >
                </div>
                <div class="op-filter-pills" role="group" aria-label="Filter events by status">
                    <button type="button" class="op-filter-pill is-active" data-status-filter="all">All</button>
                    <button type="button" class="op-filter-pill" data-status-filter="registration_open">Open</button>
                    <button type="button" class="op-filter-pill" data-status-filter="upcoming">Upcoming</button>
                    <button type="button" class="op-filter-pill" data-status-filter="ongoing">Ongoing</button>
                    <button type="button" class="op-filter-pill" data-status-filter="results_published">Results</button>
                </div>
            </div>

            <div class="row g-4" id="opEventsGrid">
                <?php foreach ($events as $idx => $ev): ?>
                    <?php
                    $fallbackSrc = base_url($resolveEventFallbackImage($ev));
                    $bannerRel   = ltrim((string) ($ev['banner_path'] ?? ''), '/');
                    if ($bannerRel !== '' && ! is_file(FCPATH . $bannerRel) && defined('ROOTPATH') && is_file(ROOTPATH . $bannerRel)) {
                        @mkdir(dirname(FCPATH . $bannerRel), 0775, true);
                        @copy(ROOTPATH . $bannerRel, FCPATH . $bannerRel);
                    }
                    $thumbSrc = ($bannerRel !== '' && is_file(FCPATH . $bannerRel))
                        ? base_url($bannerRel)
                        : $fallbackSrc;
                    $searchBlob = strtolower(
                        ($ev['title'] ?? '') . ' ' .
                        ($ev['category_name'] ?? '') . ' ' .
                        ($ev['event_type'] ?? '') . ' ' .
                        ($ev['college_name'] ?? '') . ' ' .
                        ($ev['venue'] ?? '') . ' ' .
                        ($ev['description'] ?? '')
                    );
                    $cardActionUrl = $isLoggedIn ? base_url('student/events') : base_url('register');
                    $cardActionText = $isLoggedIn ? 'Browse &amp; Register' : 'Register to Participate';
                    ?>
                    <div
                        class="col-md-6 col-lg-4 op-event-col op-reveal"
                        style="--op-delay: <?= ($idx % 3) * 80 ?>ms;"
                        data-status="<?= esc(strtolower((string) ($ev['status'] ?? ''))) ?>"
                        data-search="<?= esc($searchBlob) ?>"
                    >
                        <article class="op-event-card">
                            <div class="op-event-thumb">
                                <img
                                    src="<?= $thumbSrc ?>"
                                    alt="<?= esc($ev['title']) ?>"
                                    loading="lazy"
                                    decoding="async"
                                    onerror="this.onerror=null;this.src='<?= esc($fallbackSrc, 'js') ?>';"
                                >
                                <div class="op-event-thumb-overlay"></div>
                                <div class="op-event-thumb-badges">
                                    <span class="op-category-pill"><?= esc($ev['category_name'] ?? ucfirst(str_replace('_', ' ', (string) $ev['event_type']))) ?></span>
                                    <?= status_badge((string) $ev['status']) ?>
                                </div>
                            </div>
                            <div class="op-event-body">
                                <h3 class="op-event-title"><?= esc($ev['title']) ?></h3>
                                <p class="op-event-desc"><?= esc(mb_strimwidth((string) $ev['description'], 0, 125, '...')) ?></p>
                                <div class="op-event-meta">
                                    <div><i class="bi bi-building me-1"></i> <?= esc($ev['college_name'] ?? 'Institution') ?></div>
                                    <div><i class="bi bi-geo-alt me-1"></i> <?= esc($ev['venue']) ?></div>
                                    <div><i class="bi bi-calendar3 me-1"></i> <?= date('d M Y', strtotime((string) $ev['start_date'])) ?> &mdash; <?= date('d M Y', strtotime((string) $ev['end_date'])) ?></div>
                                </div>
                                <a href="<?= $cardActionUrl ?>" class="op-event-card-cta">
                                    <span><?= $cardActionText ?></span>
                                    <i class="bi bi-arrow-right"></i>
                                </a>
                            </div>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>

            <div id="opEventFilterEmpty" class="op-empty-card p-5 text-center mt-4 d-none">
                <i class="bi bi-funnel fs-2 d-block mb-2" style="color: var(--op-red);"></i>
                No featured events matched your current filter.
                <div class="mt-3">
                    <button type="button" id="opEventFilterReset" class="op-join-btn">Reset Filters</button>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- ========================================================================= -->
<!-- SECTION 7: PLATFORM ARCHITECTURE & WORKFLOW SUITE                         -->
<!-- ========================================================================= -->
<section id="capabilities" class="op-section">
    <div class="container">
        <div class="mb-4 pb-2 op-reveal">
            <div class="op-eyebrow">End-to-End Platform Suite</div>
            <h2 class="op-section-heading">Built For Organizers &amp; Competitors</h2>
            <p class="op-section-sub">Every workflow from participant onboarding to final rankings runs inside one integrated platform.</p>
        </div>

        <div class="row g-4">
            <div class="col-md-6 col-lg-3 op-reveal" style="--op-delay: 0ms;">
                <article class="op-cap-card">
                    <div class="op-cap-media">
                        <img src="<?= base_url('assets/img/outplay/hackathon-group.jpg') ?>" alt="Students onboarding at computer workstations" loading="lazy" decoding="async">
                        <span class="op-cap-step">01 // ONBOARDING</span>
                    </div>
                    <div class="op-cap-body">
                        <h3 class="op-cap-title">Team &amp; KYC Flow</h3>
                        <p class="op-cap-desc">Gmail OTP verification, college ID KYC checks, and instant squad formation before round deadlines.</p>
                    </div>
                </article>
            </div>

            <div class="col-md-6 col-lg-3 op-reveal" style="--op-delay: 70ms;">
                <article class="op-cap-card">
                    <div class="op-cap-media">
                        <img src="<?= base_url('assets/img/outplay/coding-dual.jpg') ?>" alt="Dual monitor engineering evaluation setup" loading="lazy" decoding="async">
                        <span class="op-cap-step">02 // EVALUATION</span>
                    </div>
                    <div class="op-cap-body">
                        <h3 class="op-cap-title">Blind Judging</h3>
                        <p class="op-cap-desc">Anonymous project IDs, rubric-based round scoring, duplicate detection, and locked audit trails.</p>
                    </div>
                </article>
            </div>

            <div class="col-md-6 col-lg-3 op-reveal" style="--op-delay: 140ms;">
                <article class="op-cap-card">
                    <div class="op-cap-media">
                        <img src="<?= base_url('assets/img/outplay/cyber-shield.jpg') ?>" alt="Hardware architecture and lab grid schematic" loading="lazy" decoding="async">
                        <span class="op-cap-step">03 // LABS</span>
                    </div>
                    <div class="op-cap-body">
                        <h3 class="op-cap-title">3D Lab Seating</h3>
                        <p class="op-cap-desc">AI-assisted workstation layout verification and interactive 3D seat allocation for teams and judges.</p>
                    </div>
                </article>
            </div>

            <div class="col-md-6 col-lg-3 op-reveal" style="--op-delay: 210ms;">
                <article class="op-cap-card">
                    <div class="op-cap-media">
                        <img src="<?= base_url('assets/img/outplay/startup-team.jpg') ?>" alt="Team reviewing verified event outcomes" loading="lazy" decoding="async">
                        <span class="op-cap-step">04 // CREDENTIALS</span>
                    </div>
                    <div class="op-cap-body">
                        <h3 class="op-cap-title">QR Passes &amp; Certs</h3>
                        <p class="op-cap-desc">Scannable event-day gate passes and instant PDF certificates with public QR verification.</p>
                    </div>
                </article>
            </div>
        </div>
    </div>
</section>

<!-- ========================================================================= -->
<!-- SECTION 8: INTERACTIVE LIVE PLATFORM SANDBOX                              -->
<!-- ========================================================================= -->
<section id="interactive-playground" class="op-sim-section">
    <div class="container">
        <div class="d-flex flex-column flex-lg-row align-items-lg-end justify-content-between gap-3 mb-4 op-reveal">
            <div>
                <div class="op-eyebrow">Interactive Platform Sandbox</div>
                <h2 class="op-section-heading mb-1">Try OUTPLAY Live</h2>
                <p class="op-section-sub mb-0">Test real core workflows right here — tap workstations, score an anonymous project rubric, or preview an instant QR gate pass.</p>
            </div>
            <div class="op-sim-tabs" role="tablist" aria-label="Interactive OUTPLAY feature demos">
                <button type="button" class="op-sim-tab is-active" data-sim-tab="lab" role="tab" aria-selected="true">
                    <i class="bi bi-pc-display-horizontal me-1"></i> 3D Lab Seats
                </button>
                <button type="button" class="op-sim-tab" data-sim-tab="rubric" role="tab" aria-selected="false">
                    <i class="bi bi-shield-check me-1"></i> Blind Judging
                </button>
                <button type="button" class="op-sim-tab" data-sim-tab="pass" role="tab" aria-selected="false">
                    <i class="bi bi-qr-code-scan me-1"></i> QR Pass Studio
                </button>
            </div>
        </div>

        <div class="op-sim-shell op-corner-box op-reveal">
            <span class="op-corner-tr" aria-hidden="true"></span>
            <span class="op-corner-bl" aria-hidden="true"></span>

            <!-- PANEL 1: INTERACTIVE LAB SEAT ALLOCATOR -->
            <div data-sim-panel="lab">
                <div class="row g-4 align-items-center">
                    <div class="col-lg-8">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <span class="op-mono-badge">LAB CS-204 // 15-SEAT INTERACTIVE FLOOR</span>
                            <div class="d-flex flex-wrap gap-3 small">
                                <span class="op-sim-legend"><span class="dot is-free"></span> Free</span>
                                <span class="op-sim-legend"><span class="dot is-team"></span> Team</span>
                                <span class="op-sim-legend"><span class="dot is-judge"></span> Judge</span>
                                <span class="op-sim-legend"><span class="dot is-off"></span> Offline</span>
                            </div>
                        </div>
                        <div class="op-lab-stage">
                            <div class="op-lab-screen">PROJECTOR // COORDINATOR PODIUM</div>
                            <div id="opSimLabGrid" class="op-lab-grid" aria-label="Interactive laboratory seating layout"></div>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="op-sim-sidebar">
                            <div class="op-sim-kicker">Seat Telemetry</div>
                            <div class="op-sim-metrics mb-3">
                                <div><strong id="opLabFreeCount">0</strong><span>Free</span></div>
                                <div><strong id="opLabTeamCount">0</strong><span>Teams</span></div>
                                <div><strong id="opLabJudgeCount">0</strong><span>Judges</span></div>
                                <div><strong id="opLabOffCount">0</strong><span>Offline</span></div>
                            </div>
                            <div id="opLabInspector" class="op-sim-inspector mb-3">
                                Tap any workstation in the grid to cycle allocation state: <strong>Free &rarr; Team &rarr; Judge &rarr; Offline</strong>.
                            </div>
                            <div class="d-grid gap-2">
                                <button type="button" id="opLabAutoBtn" class="op-btn-primary w-100 py-2">
                                    <i class="bi bi-cpu"></i> Auto-Allocate Squads
                                </button>
                                <button type="button" id="opLabResetBtn" class="op-btn-outline w-100 py-2">
                                    <i class="bi bi-arrow-counterclockwise"></i> Clear Lab Seats
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- PANEL 2: ANONYMOUS BLIND JUDGING & LOCK AUDIT -->
            <div class="d-none" data-sim-panel="rubric">
                <div class="row g-4 align-items-center">
                    <div class="col-lg-7">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <span class="op-mono-badge">BLIND PROJECT #ANON-74F9B2</span>
                            <span class="small" style="color: #B6B6AD;"><i class="bi bi-incognito me-1"></i> Team Name &amp; College Masked</span>
                        </div>
                        <div class="op-rubric-sliders">
                            <div class="op-slider-row">
                                <div class="d-flex justify-content-between small mb-1">
                                    <label for="opRngInnov" class="fw-semibold">Innovation &amp; Originality</label>
                                    <span><strong id="opValInnov">26</strong> / 30</span>
                                </div>
                                <input type="range" id="opRngInnov" class="form-range op-rubric-range" min="0" max="30" value="26">
                            </div>
                            <div class="op-slider-row">
                                <div class="d-flex justify-content-between small mb-1">
                                    <label for="opRngTech" class="fw-semibold">Technical Architecture &amp; Code</label>
                                    <span><strong id="opValTech">27</strong> / 30</span>
                                </div>
                                <input type="range" id="opRngTech" class="form-range op-rubric-range" min="0" max="30" value="27">
                            </div>
                            <div class="op-slider-row">
                                <div class="d-flex justify-content-between small mb-1">
                                    <label for="opRngUx" class="fw-semibold">UI / UX Polish &amp; Demo Flow</label>
                                    <span><strong id="opValUx">18</strong> / 20</span>
                                </div>
                                <input type="range" id="opRngUx" class="form-range op-rubric-range" min="0" max="20" value="18">
                            </div>
                            <div class="op-slider-row">
                                <div class="d-flex justify-content-between small mb-1">
                                    <label for="opRngFeas" class="fw-semibold">Practical Feasibility &amp; Pitch</label>
                                    <span><strong id="opValFeas">17</strong> / 20</span>
                                </div>
                                <input type="range" id="opRngFeas" class="form-range op-rubric-range" min="0" max="20" value="17">
                            </div>
                        </div>
                        <div class="form-check form-switch mt-3">
                            <input class="form-check-input" type="checkbox" id="opJudge2Toggle" checked>
                            <label class="form-check-label small" for="opJudge2Toggle" style="color: #D4D4CB;">
                                Simulate Dual-Judge Mean Aggregation (Judge #2 baseline: 91 / 100)
                            </label>
                        </div>
                    </div>
                    <div class="col-lg-5">
                        <div class="op-sim-sidebar text-center">
                            <div class="op-sim-kicker">Automated Score Engine</div>
                            <div class="op-score-ring-wrap my-2">
                                <svg width="120" height="120" viewBox="0 0 120 120" aria-hidden="true">
                                    <circle class="op-score-track" cx="60" cy="60" r="50" />
                                    <circle id="opScoreArc" class="op-score-arc" cx="60" cy="60" r="50" stroke-dasharray="314.16" stroke-dashoffset="314.16" />
                                </svg>
                                <div class="op-score-center">
                                    <div id="opScoreTotal" class="op-score-num">89.5</div>
                                    <div class="op-score-sub">/ 100 PTS</div>
                                </div>
                            </div>
                            <div id="opScoreTier" class="small fw-semibold text-white mb-3">1st Place Pace &middot; Top Qualified</div>
                            <div id="opAuditLogBox" class="op-sim-inspector text-start mb-3">
                                Status: <strong>Draft Open</strong> &mdash; Adjust rubric sliders or lock evaluation to hash timestamped audit trail.
                            </div>
                            <button type="button" id="opLockScoreBtn" class="op-btn-primary w-100 py-2">
                                <i class="bi bi-lock-fill"></i> Lock Evaluation &amp; Record Audit
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- PANEL 3: LIVE QR PASS & CERTIFICATE STUDIO -->
            <div class="d-none" data-sim-panel="pass">
                <div class="row g-4 align-items-center">
                    <div class="col-lg-5">
                        <div class="op-sim-sidebar">
                            <div class="op-sim-kicker">Credential Preview Generator</div>
                            <div class="mb-3">
                                <label for="opPassNameInput" class="form-label small fw-semibold text-light">Participant Name</label>
                                <input type="text" id="opPassNameInput" class="form-control form-control-sm op-sim-input" value="Aarav Sharma" maxlength="40">
                            </div>
                            <div class="mb-3">
                                <label for="opPassTeamInput" class="form-label small fw-semibold text-light">Squad / College</label>
                                <input type="text" id="opPassTeamInput" class="form-control form-control-sm op-sim-input" value="Team QuantumX &middot; TSEC Mumbai" maxlength="45">
                            </div>
                            <div class="mb-3">
                                <label for="opPassTierSelect" class="form-label small fw-semibold text-light">Credential Type</label>
                                <select id="opPassTierSelect" class="form-select form-select-sm op-sim-input">
                                    <option value="EVENT ENTRY PASS">Event Gate Pass</option>
                                    <option value="WINNER · 1ST PLACE">Winner Certificate (1st)</option>
                                    <option value="CORE COMMITTEE STAFF">Core Staff Pass</option>
                                </select>
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <a href="<?= base_url('register') ?>" class="op-btn-primary py-2 px-3 flex-grow-1">
                                    <i class="bi bi-person-plus"></i> Get Real Pass
                                </a>
                                <a href="<?= base_url('verify-certificate') ?>" class="op-btn-outline py-2 px-3 flex-grow-1">
                                    <i class="bi bi-patch-check"></i> Verify ID
                                </a>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-7">
                        <div id="opPassCard3d" class="op-qr-preview-card op-hero-tilt">
                            <div class="d-flex align-items-start justify-content-between gap-3">
                                <div class="min-w-0">
                                    <span id="opPassBadge" class="op-mono-badge d-inline-block mb-3">EVENT ENTRY PASS</span>
                                    <h3 id="opPassNameOut" class="op-qr-name text-truncate">Aarav Sharma</h3>
                                    <div id="opPassTeamOut" class="op-qr-sub text-truncate">Team QuantumX &middot; TSEC Mumbai</div>
                                </div>
                                <div id="opPassQrSvg" class="op-qr-matrix" aria-label="Live generated sample QR matrix"></div>
                            </div>
                            <div class="op-qr-footer">
                                <div>
                                    <span class="op-qr-lbl">VERIFICATION UID</span>
                                    <strong id="opPassUidOut">OP-2026-000000</strong>
                                </div>
                                <div>
                                    <span class="op-qr-lbl">ARENA / EVENT</span>
                                    <strong>WebFusion 3.0</strong>
                                </div>
                                <div>
                                    <span class="op-qr-lbl">SECURITY STATUS</span>
                                    <strong style="color: #10B981;">QR READY</strong>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ========================================================================= -->
<!-- SECTION 9: 2-COLUMN INTERACTIVE ACCORDION DIRECTORY                       -->
<!-- ========================================================================= -->
<?php
$directoryItems = [
    [
        'title'   => 'Registration & Gmail OTP',
        'open'    => true,
        'entries' => [
            ['label' => 'Participant Sign-Up', 'value' => 'Instant Gmail 6-Digit OTP', 'url' => base_url('register')],
            ['label' => 'Team & College KYC', 'value' => 'Verified Student ID Flow', 'url' => base_url('login')],
        ],
    ],
    [
        'title'   => 'Competition Help & Support',
        'open'    => true,
        'entries' => [
            ['label' => 'AI Event Assistant', 'value' => '24/7 Live Chat Bottom-Right', 'action' => 'chatbot'],
            ['label' => 'Certificate Lookup', 'value' => 'QR & UID Public Verification', 'url' => base_url('verify-certificate')],
            ['label' => 'Schedule & Rules', 'value' => 'Browse Live Competitions', 'url' => '#featured-events'],
        ],
    ],
    [
        'title'   => 'Hackathons',
        'open'    => false,
        'entries' => [
            ['label' => 'Format', 'value' => 'Multi-round team product builds & repo checks'],
            ['label' => 'Submissions', 'value' => 'GitHub URL + documentation lock at deadline'],
        ],
    ],
    [
        'title'   => 'Coding Contests',
        'open'    => false,
        'entries' => [
            ['label' => 'Format', 'value' => 'Algorithmic & timed problem-solving rounds'],
            ['label' => 'Scoring', 'value' => 'Standardized rubric & tie-breaker calculation'],
        ],
    ],
    [
        'title'   => 'Robotics & Hardware',
        'open'    => false,
        'entries' => [
            ['label' => 'Format', 'value' => 'Autonomous bots, circuits & live hardware demos'],
            ['label' => 'Bench Setup', 'value' => '3D Lab & workstation seat assignment'],
        ],
    ],
    [
        'title'   => 'AI & Machine Learning',
        'open'    => false,
        'entries' => [
            ['label' => 'Format', 'value' => 'Model evaluation, datasets & prototype defense'],
            ['label' => 'Integrity', 'value' => 'SHA-256 & duplicate submission scanning'],
        ],
    ],
    [
        'title'   => 'Cybersecurity & CTF',
        'open'    => false,
        'entries' => [
            ['label' => 'Format', 'value' => 'Capture-the-flag & network defense tracks'],
            ['label' => 'Access', 'value' => 'QR Event Pass gate verification'],
        ],
    ],
    [
        'title'   => 'Esports & Gaming',
        'open'    => false,
        'entries' => [
            ['label' => 'Format', 'value' => 'Squad brackets, LAN rounds & leaderboard finals'],
            ['label' => 'Check-In', 'value' => 'Instant QR gate pass scanning'],
        ],
    ],
    [
        'title'   => 'Quiz Competitions',
        'open'    => false,
        'entries' => [
            ['label' => 'Format', 'value' => 'Prelims, buzzer rounds & stage finals'],
            ['label' => 'Results', 'value' => 'Audited score calculation & instant publish'],
        ],
    ],
    [
        'title'   => 'Startup & Innovation',
        'open'    => false,
        'entries' => [
            ['label' => 'Format', 'value' => 'Pitch decks, prototype showcases & Q&A'],
            ['label' => 'Judging', 'value' => 'Anonymous blind panel evaluation'],
        ],
    ],
    [
        'title'   => 'Blind Judging & Results',
        'open'    => false,
        'entries' => [
            ['label' => 'Anonymity', 'value' => 'Judges score ANON-XXXXXX IDs only'],
            ['label' => 'Audit Trail', 'value' => 'Locked scores with immutable change logs'],
        ],
    ],
    [
        'title'   => '3D Lab & QR Certificates',
        'open'    => false,
        'entries' => [
            ['label' => 'Lab Allocation', 'value' => 'Interactive 3D workstation seating grid'],
            ['label' => 'Credentials', 'value' => 'Tamper-proof PDF certificates with QR code'],
        ],
    ],
];
?>
<section id="support-directory" class="op-dir-section">
    <div class="container position-relative">
        <div class="op-dir-header op-reveal">
            <h2 class="op-dir-heading">EVENT DESK &amp; TRACKS</h2>
            <div class="op-dir-subline">
                <a href="<?= base_url('verify-certificate') ?>">Verify Credentials</a>
                <span>&bull;</span>
                <span>OUTPLAY Competition &amp; Hackathon Suite</span>
            </div>
        </div>

        <div class="op-dir-grid op-reveal" style="--op-delay: 60ms;">
            <?php foreach ($directoryItems as $idx => $item): ?>
                <?php $isOpen = ! empty($item['open']); ?>
                <div class="op-dir-item<?= $isOpen ? ' is-open' : '' ?>">
                    <button
                        type="button"
                        class="op-dir-trigger"
                        aria-expanded="<?= $isOpen ? 'true' : 'false' ?>"
                        aria-controls="opDirBody<?= $idx ?>"
                    >
                        <span class="op-dir-title"><?= esc($item['title']) ?></span>
                        <span class="op-dir-icon" aria-hidden="true"><?= $isOpen ? '&times;' : '+' ?></span>
                    </button>
                    <div id="opDirBody<?= $idx ?>" class="op-dir-panel"<?= $isOpen ? '' : ' hidden' ?>>
                        <div class="op-dir-rows">
                            <?php foreach ($item['entries'] as $entry): ?>
                                <div class="op-dir-row">
                                    <span class="op-dir-label"><?= esc($entry['label']) ?></span>
                                    <?php if (! empty($entry['url'])): ?>
                                        <a href="<?= esc($entry['url']) ?>" class="op-dir-val op-dir-link">
                                            <?= esc($entry['value']) ?> <i class="bi bi-arrow-up-right"></i>
                                        </a>
                                    <?php elseif (($entry['action'] ?? '') === 'chatbot'): ?>
                                        <button type="button" class="op-dir-val op-dir-link op-open-chatbot">
                                            <?= esc($entry['value']) ?> <i class="bi bi-chat-dots"></i>
                                        </button>
                                    <?php else: ?>
                                        <span class="op-dir-val"><?= esc($entry['value']) ?></span>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ========================================================================= -->
<!-- SECTION 9: FULL-BLEED 3D FLIPPING TILE-MOSAIC FINALE (IMAGE-4 STYLE)      -->
<!-- ========================================================================= -->
<section id="outplay-finale" class="op-finale-band">
    <div class="op-finale-mosaic" aria-hidden="true">
        <?php for ($t = 0; $t < 40; $t++): ?>
            <?php $delay = (($t * 13) % 23) * 0.22; ?>
            <div class="op-finale-tile" style="--delay: <?= number_format($delay, 2) ?>s;">
                <div class="op-finale-front"></div>
                <div class="op-finale-back"></div>
            </div>
        <?php endfor; ?>
    </div>
    <div class="op-finale-vignette" aria-hidden="true"></div>

    <div class="op-finale-center op-reveal">
        <div class="op-finale-top">OUTPLAY &bull; COMPETITION PLATFORM</div>
        <h2 class="op-finale-title"><span class="op-word-out">OUT</span><span class="op-word-play">PLAY</span></h2>
        <div class="op-finale-bottom">COMPETE &bull; LEARN &bull; GROW</div>
    </div>
</section>
