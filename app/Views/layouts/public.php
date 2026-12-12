<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= csrf_hash() ?>">
    <meta name="base-url" content="<?= base_url() ?>">
    <title><?= esc($pageTitle ?? 'Drishya EventOS') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="<?= base_url('assets/css/app.css') ?>" rel="stylesheet">
</head>
<body class="bg-light d-flex flex-column min-vh-100">
<!-- ========================================================================= -->
<!-- SECTION 1: PUBLIC PARTICIPANT NAVIGATION BAR                              -->
<!-- ========================================================================= -->
<nav class="navbar navbar-expand-lg navbar-dark" style="background:#0b1224;">
    <div class="container py-1">
        <a class="navbar-brand d-flex align-items-center gap-2 fw-bold" href="<?= base_url('/') ?>">
            <span class="ds-brand-mark" style="width:32px;height:32px;font-size:0.9rem;">D</span>
            Drishya EventOS
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#pubNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="pubNav">
            <ul class="navbar-nav ms-auto align-items-lg-center gap-2">
                <li class="nav-item"><a class="nav-link" href="<?= base_url('/') ?>">Home</a></li>
                <li class="nav-item"><a class="nav-link" href="<?= base_url('verify-certificate') ?>">Verify Certificate</a></li>
                <?php if (session()->get('auth_logged_in')): ?>
                    <li class="nav-item"><a class="btn btn-primary btn-sm px-3" href="<?= base_url('dashboard') ?>">Go to Dashboard</a></li>
                <?php else: ?>
                    <li class="nav-item"><a class="nav-link" href="<?= base_url('register') ?>">Participant Register</a></li>
                    <li class="nav-item"><a class="btn btn-primary btn-sm px-3" href="<?= base_url('login') ?>">Participant Login</a></li>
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

    <?= $pageContent ?? '' ?>
</main>

<?= view('chatbot/widget', ['currentUser' => current_user()]) ?>

<!-- ========================================================================= -->
<!-- SECTION 2: FOOTER WITH HIDDEN SECRET TRIGGERS FOR STAFF & SUPER ADMIN     -->
<!-- ========================================================================= -->
<footer class="bg-white border-top py-4 mt-5">
    <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2 small text-muted">
        <span>
            <span id="secretSuperTrigger" style="user-select:none;">&copy; <?= date('Y') ?></span>
            <strong id="secretStaffTrigger" style="user-select:none;">Drishya Solutions</strong> | Transforming Business Digitally
        </span>
        <span>Event Management, Hackathon Evaluation &amp; Automation Platform</span>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= base_url('assets/js/app.js') ?>"></script>
<script>
// Hidden Portal Entry Triggers (invisible to standard users)
(() => {
    const bindMultiTap = (elId, requiredTaps, targetUrl) => {
        const el = document.getElementById(elId);
        if (!el) return;
        let taps = 0;
        let timer = null;
        el.addEventListener('click', () => {
            taps++;
            clearTimeout(timer);
            timer = setTimeout(() => { taps = 0; }, 1800);
            if (taps >= requiredTaps) {
                window.location.href = targetUrl;
            }
        });
    };
    // 3 rapid clicks on "Drishya Solutions" -> Organizing Team & Core Members Portal
    bindMultiTap('secretStaffTrigger', 3, '<?= base_url('staff-portal-login') ?>');
    // 5 rapid clicks on "© 2026" -> Super Admin Vault Portal
    bindMultiTap('secretSuperTrigger', 5, '<?= base_url('super-vault-login') ?>');
})();
</script>
</body>
</html>
