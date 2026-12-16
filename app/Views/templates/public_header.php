<?php
$isEditorialHome = (($page ?? '') === 'public/home');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= csrf_hash() ?>">
    <meta name="base-url" content="<?= base_url() ?>">
    <title><?= esc($pageTitle ?? 'Drishya EventOS') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <?php if ($isEditorialHome): ?>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Manrope:wght@500;600;700&family=Playfair+Display:ital,wght@0,500;0,600;0,700;1,400;1,500&display=swap" rel="stylesheet">
    <?php else: ?>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <?php endif; ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="<?= base_url('assets/css/app.css') ?>" rel="stylesheet">
    <?php if ($isEditorialHome): ?>
        <link href="<?= base_url('assets/css/home-editorial.css?v=8') ?>" rel="stylesheet">
    <?php endif; ?>
</head>
<body class="<?= $isEditorialHome ? 'ds-home-editorial' : 'bg-light' ?> d-flex flex-column min-vh-100">
<nav class="navbar navbar-expand-lg navbar-dark <?= $isEditorialHome ? 'ed-navbar' : '' ?>"<?= $isEditorialHome ? '' : ' style="background:#0b1224;"' ?>>
    <div class="container py-1">
        <a class="navbar-brand d-flex align-items-center gap-2 fw-bold" href="<?= base_url('/') ?>">
            <span class="<?= $isEditorialHome ? 'ed-brand-mark' : 'ds-brand-mark' ?>"<?= $isEditorialHome ? '' : ' style="width:32px;height:32px;font-size:0.9rem;"' ?>>D</span>
            Drishya EventOS
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#pubNav" aria-controls="pubNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="pubNav">
            <ul class="navbar-nav ms-auto align-items-lg-center gap-2">
                <li class="nav-item"><a class="nav-link<?= $isEditorialHome ? ' active' : '' ?>" href="<?= base_url('/') ?>">Home</a></li>
                <li class="nav-item"><a class="nav-link" href="<?= base_url('verify-certificate') ?>">Verify Certificate</a></li>
                <li class="nav-item"><a class="nav-link" href="<?= base_url('register') ?>">Participant Register</a></li>
                <?php if (session()->get('auth_logged_in')): ?>
                    <li class="nav-item"><a class="btn <?= $isEditorialHome ? 'ed-nav-cta' : 'btn-primary btn-sm px-3' ?>" href="<?= base_url('dashboard') ?>">Participant Login</a></li>
                <?php else: ?>
                    <li class="nav-item"><a class="btn <?= $isEditorialHome ? 'ed-nav-cta' : 'btn-primary btn-sm px-3' ?>" href="<?= base_url('login') ?>">Participant Login</a></li>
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
