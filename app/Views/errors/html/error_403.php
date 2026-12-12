<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>403 Forbidden — Drishya EventOS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center justify-content-center min-vh-100 p-4">
<div class="card border-0 shadow-sm rounded-4 p-4 p-md-5 text-center" style="max-width: 520px;">
    <div class="mx-auto mb-3 d-flex align-items-center justify-content-center rounded-circle bg-danger-subtle text-danger" style="width:72px;height:72px;">
        <i class="bi bi-shield-lock-fill fs-1"></i>
    </div>
    <h2 class="fw-bold mb-2">403 — Access Restricted</h2>
    <p class="text-secondary mb-4"><?= esc($message ?? 'You do not have permission to view this page.') ?></p>
    <div class="d-flex gap-2 justify-content-center">
        <a href="javascript:history.back()" class="btn btn-outline-secondary">Go Back</a>
        <a href="<?= base_url('/') ?>" class="btn btn-primary">Return to Workspace</a>
    </div>
</div>
</body>
</html>
