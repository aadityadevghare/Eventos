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
                    <div class="op-collage-orbit" aria-hidden="true"></div>
                    <canvas id="opHeroMotionCanvas" class="op-hero-canvas" aria-hidden="true"></canvas>

                    <div class="op-collage-main op-corner-box op-hero-tilt">
                        <span class="op-corner-tr" aria-hidden="true"></span>
                        <span class="op-corner-bl" aria-hidden="true"></span>
                        <img
                            id="opHeroMainImg"
                            src="<?= base_url('assets/img/outplay/hackathon-solo.jpg') ?>"
                            alt="Developers competing in a dimly lit hackathon arena"
                            fetchpriority="high"
                            decoding="async"
                        >
                        <div class="op-collage-scrim"></div>
                        <span class="op-collage-sheen" aria-hidden="true"></span>
                        <div class="op-collage-caption">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                                <span id="opHeroMainTag" class="op-collage-tag mb-0">LIVE ARENA // COMPETITIONS</span>
                                <div id="opHeroDots" class="op-collage-dots" role="tablist" aria-label="Hero showcase scenes">
                                    <button type="button" class="op-collage-dot is-active" data-slide="0" data-src="<?= base_url('assets/img/outplay/hackathon-solo.jpg') ?>" data-tag="LIVE ARENA // COMPETITIONS" data-title="Build. Pitch. Outplay." data-mode="HACKATHON MODE" aria-label="Live Arena"></button>
                                    <button type="button" class="op-collage-dot" data-slide="1" data-src="<?= base_url('assets/img/outplay/ai-ml-neural.jpg') ?>" data-tag="TRACK 01 // AI &amp; CODING" data-title="Code. Train. Ship." data-mode="NEURAL SPRINT" aria-label="AI and Coding"></button>
                                    <button type="button" class="op-collage-dot" data-slide="2" data-src="<?= base_url('assets/img/outplay/esports-rigs.jpg') ?>" data-tag="TRACK 02 // ESPORTS ARENA" data-title="Queue. Clash. Win." data-mode="ESPORTS FINALS" aria-label="Esports Arena"></button>
                                    <button type="button" class="op-collage-dot" data-slide="3" data-src="<?= base_url('assets/img/outplay/pitch-stage.jpg') ?>" data-tag="TRACK 03 // PITCH STAGE" data-title="Present. Impress. Lead." data-mode="STAGE SHOWCASE" aria-label="Pitch Stage"></button>
                                </div>
                            </div>
                            <div id="opHeroMainTitle" class="op-collage-title">Build. Pitch. Outplay.</div>
                        </div>
                        <div class="op-collage-progress" aria-hidden="true"><span id="opHeroProgressBar"></span></div>
                    </div>

                    <!-- Top-Right Cyber Trophy Floating Badge -->
                    <div class="op-collage-float op-collage-float-top op-motion-trophy-card op-hero-tilt">
                        <span class="op-collage-sheen" aria-hidden="true"></span>
                        <div class="op-trophy-halo" aria-hidden="true"></div>
                        <div class="op-trophy-icon-wrap" aria-hidden="true">
                            <svg class="op-cyber-trophy" viewBox="0 0 64 64" width="44" height="44" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <defs>
                                    <linearGradient id="opTrophyGrad" x1="12" y1="8" x2="52" y2="56" gradientUnits="userSpaceOnUse">
                                        <stop offset="0%" stop-color="#FF5A60"/>
                                        <stop offset="55%" stop-color="#D9222A"/>
                                        <stop offset="100%" stop-color="#8B1117"/>
                                    </linearGradient>
                                    <linearGradient id="opTrophyRim" x1="18" y1="10" x2="46" y2="42" gradientUnits="userSpaceOnUse">
                                        <stop offset="0%" stop-color="#FFE29A"/>
                                        <stop offset="100%" stop-color="#FF4750"/>
                                    </linearGradient>
                                </defs>
                                <path d="M20 12H44V26C44 33.7 38.6 39 32 39C25.4 39 20 33.7 20 26V12Z" fill="url(#opTrophyGrad)" stroke="url(#opTrophyRim)" stroke-width="2"/>
                                <path d="M20 16H12C12 24 14.5 29 20.5 30" stroke="#FF6B72" stroke-width="2" stroke-linecap="round"/>
                                <path d="M44 16H52C52 24 49.5 29 43.5 30" stroke="#FF6B72" stroke-width="2" stroke-linecap="round"/>
                                <path d="M32 39V47M23 52H41M26 47H38L40 52H24L26 47Z" stroke="#F2F2ED" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                <polygon points="32,17 34.4,22 39.8,22.7 35.8,26.5 36.8,31.8 32,29.2 27.2,31.8 28.2,26.5 24.2,22.7 29.6,22" fill="#FFE8A3"/>
                            </svg>
                        </div>
                        <div class="op-trophy-meta">
                            <span class="op-motion-kicker"><span class="op-float-dot" aria-hidden="true"></span>CHAMPIONSHIP</span>
                            <div class="op-motion-title">FAIR &bull; VERIFIED</div>
                        </div>
                    </div>

                    <!-- Bottom-Left Animated Motion Arena Card -->
                    <div class="op-collage-float op-collage-float-bottom op-motion-eq-card op-hero-tilt">
                        <span class="op-collage-sheen" aria-hidden="true"></span>
                        <div class="op-eq-bars" aria-hidden="true">
                            <span></span><span></span><span></span><span></span><span></span><span></span><span></span>
                        </div>
                        <div class="op-eq-meta">
                            <span class="op-motion-kicker"><span class="op-float-dot" aria-hidden="true"></span>LIVE ENGINE</span>
                            <div id="opHeroMotionMode" class="op-motion-title">HACKATHON MODE</div>
                        </div>
                    </div>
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
