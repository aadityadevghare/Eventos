<?php
$isEditorialHome = (($page ?? '') === 'public/home');
$uriPath         = trim((string) service('uri')->getPath(), '/');
$isNavActive     = static fn (string $prefix): string => str_starts_with($uriPath, trim($prefix, '/')) ? ' active' : '';
$seoTitle        = $isEditorialHome
    ? 'OUTPLAY — Competitions, Hackathons & Events Platform'
    : esc(str_replace('Drishya EventOS', 'OUTPLAY', (string) ($pageTitle ?? 'OUTPLAY'))) . ' — OUTPLAY';
$seoDesc         = trim((string) ($metaDescription ?? 'OUTPLAY — Competition, Hackathon Evaluation & Automation Platform with anonymous blind judging, 3D laboratory seat allocation, and verifiable QR credentials.'));
$seoKeywords     = trim((string) ($metaKeywords ?? 'OUTPLAY, hackathons, coding competitions, blind evaluation, 3D lab allocation, QR passes, digital certificates'));
$seoRobots       = trim((string) ($metaRobots ?? ($isEditorialHome ? 'index, follow, max-image-preview:large' : 'noindex, nofollow, noarchive')));
$seoCanonical    = trim((string) ($canonicalUrl ?? current_url()));
$seoOgImage      = trim((string) ($ogImage ?? base_url('assets/img/outplay/hero-code-sprint.jpg')));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= csrf_hash() ?>">
    <meta name="base-url" content="<?= base_url() ?>">
    <meta name="author" content="AADITYA SANTOSH DEVGHARE, SONAL KAMLESH TRIPATHI">
    <meta name="description" content="<?= esc($seoDesc) ?>">
    <meta name="keywords" content="<?= esc($seoKeywords) ?>">
    <meta name="robots" content="<?= esc($seoRobots) ?>">
    <link rel="canonical" href="<?= esc($seoCanonical) ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="OUTPLAY">
    <meta property="og:locale" content="en_IN">
    <meta property="og:title" content="<?= $seoTitle ?>">
    <meta property="og:description" content="<?= esc($seoDesc) ?>">
    <meta property="og:url" content="<?= esc($seoCanonical) ?>">
    <meta property="og:image" content="<?= esc($seoOgImage) ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= $seoTitle ?>">
    <meta name="twitter:description" content="<?= esc($seoDesc) ?>">
    <meta name="twitter:image" content="<?= esc($seoOgImage) ?>">
    <title><?= $seoTitle ?></title>
    <?php if (! empty($structuredData) && is_array($structuredData)): ?>
    <script type="application/ld+json"><?= json_encode($structuredData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
    <?php endif; ?>
    <link rel="icon" type="image/svg+xml" href="<?= base_url('favicon.svg') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:ital,wght@0,600;0,700;0,800;1,700;1,800&family=JetBrains+Mono:wght@500;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="<?= base_url('assets/css/app.css?v=7') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/css/home-editorial.css?v=12') ?>" rel="stylesheet">
</head>
<body class="ds-home-editorial<?= $isEditorialHome ? '' : ' op-inner-public' ?> d-flex flex-column min-vh-100">
<nav id="<?= $isEditorialHome ? 'opNavbar' : 'pubNavbar' ?>" class="navbar navbar-expand-lg navbar-dark ed-navbar op-navbar<?= $isEditorialHome ? '' : ' op-navbar-solid is-scrolled' ?>">
    <div class="container py-1">
        <a class="navbar-brand d-flex align-items-center gap-2 fw-bold" href="<?= base_url('/') ?>" aria-label="OUTPLAY Home">
            <img src="<?= base_url('assets/img/outplay/outplay-mark.svg') ?>" alt="OUTPLAY Mark" class="op-brand-svg" width="34" height="34">
            <span class="op-wordmark"><span class="op-word-out">OUT</span><span class="op-word-play">PLAY</span></span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#pubNav" aria-controls="pubNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="pubNav">
            <ul class="navbar-nav ms-auto align-items-lg-center gap-2">
                <li class="nav-item"><a class="nav-link<?= $isEditorialHome ? ' active' : '' ?>" href="<?= base_url('/') ?>">Home</a></li>
                <?php if ($isEditorialHome): ?>
                    <li class="nav-item"><a class="nav-link" href="#arenas">Competitions</a></li>
                    <li class="nav-item"><a class="nav-link" href="#featured-events">Schedule</a></li>
                <?php endif; ?>
                <li class="nav-item"><a class="nav-link<?= $isNavActive('verify-certificate') ?>" href="<?= base_url('verify-certificate') ?>">Verify Certificate</a></li>
                <li class="nav-item"><a class="nav-link<?= $isNavActive('register') ?>" href="<?= base_url('register') ?>">Participant Register</a></li>
                <?php if (session()->get('auth_logged_in')): ?>
                    <li class="nav-item"><a class="btn ed-nav-cta" href="<?= base_url('dashboard') ?>">Go to Dashboard</a></li>
                <?php else: ?>
                    <li class="nav-item"><a class="btn ed-nav-cta" href="<?= base_url('login') ?>">Participant Login</a></li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>

<main class="flex-grow-1">
    <?php if (session()->getFlashdata('success')): ?>
        <div class="container mt-3">
            <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm">
                <i class="bi bi-check-circle-fill me-2"></i><?= esc(session()->getFlashdata('success')) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        </div>
    <?php endif; ?>
    <?php if (session()->getFlashdata('warning')): ?>
        <div class="container mt-3">
            <div class="alert alert-warning alert-dismissible fade show border-0 shadow-sm">
                <i class="bi bi-exclamation-circle-fill me-2"></i><?= esc(session()->getFlashdata('warning')) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        </div>
    <?php endif; ?>
    <?php if (session()->getFlashdata('error')): ?>
        <div class="container mt-3">
            <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm">
                <i class="bi bi-exclamation-triangle-fill me-2"></i><?= esc(session()->getFlashdata('error')) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        </div>
    <?php endif; ?>
