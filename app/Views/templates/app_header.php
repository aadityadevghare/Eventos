<?php
$user     = $currentUser ?? current_user();
$role     = $user['role'] ?? '';
$uriPath  = trim(service('uri')->getPath(), '/');
$isActive = static fn (string $prefix): string => str_starts_with($uriPath, trim($prefix, '/')) ? 'active' : '';
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= csrf_hash() ?>">
    <meta name="base-url" content="<?= base_url() ?>">
    <meta name="author" content="AADITYA SANTOSH DEVGHARE, SONAL KAMLESH TRIPATHI">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <title><?= esc($pageTitle ?? 'Dashboard') ?> — OUTPLAY</title>
    <link rel="icon" type="image/svg+xml" href="<?= base_url('favicon.svg') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:ital,wght@0,600;0,700;0,800;1,700;1,800&family=JetBrains+Mono:wght@500;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="<?= base_url('assets/css/app.css?v=7') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/css/dashboard-editorial.css?v=6') ?>" rel="stylesheet">
    <?= $extraHead ?? '' ?>
</head>
<body class="ds-app-editorial">
<div id="dsSidebarBackdrop" class="ds-sidebar-backdrop"></div>

<div class="ds-wrapper">
