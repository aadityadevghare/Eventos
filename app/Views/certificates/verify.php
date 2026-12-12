<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-7">
            <div class="ds-card p-4 p-md-5">
                <div class="text-center mb-4">
                    <div class="mx-auto mb-2 d-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary" style="width:58px;height:58px;">
                        <i class="bi bi-patch-check-fill fs-2"></i>
                    </div>
                    <h2 class="h4 fw-bold mb-1">Public Certificate Verification</h2>
                    <p class="text-muted small mb-0">Enter a Certificate ID or scan the QR code printed on the certificate</p>
                </div>

                <form method="get" action="<?= base_url('verify-certificate') ?>" class="input-group mb-3">
                    <input type="text" name="uid" id="certUidInput" class="form-control" value="<?= esc($queriedUid) ?>" placeholder="e.g. CERT-DRISHYA-2026-0001" required>
                    <button class="btn btn-primary px-4">Verify</button>
                </form>

                <div class="text-center mb-4">
                    <div class="d-flex flex-wrap justify-content-center gap-2">
                        <button type="button" id="toggleCertScanner" class="btn btn-sm btn-outline-primary d-none">
                            <i class="bi bi-camera-video me-1"></i>Live Camera QR Scan
                        </button>
                        <label for="certCameraFile" class="btn btn-sm btn-outline-secondary mb-0" role="button">
                            <i class="bi bi-camera me-1"></i>Open Phone Camera (Scan QR)
                        </label>
                        <input type="file" id="certCameraFile" accept="image/*" capture="environment" class="d-none">
                    </div>
                    <div id="certQrStatus" class="small text-muted mt-2"></div>
                    <div id="certQrReader" class="mt-3 mx-auto d-none" style="max-width:340px;"></div>
                </div>

                <?php if ($status !== null): ?>
                    <?php if ($status === 'valid'): ?>
                        <div class="alert alert-success border-0 shadow-sm">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <i class="bi bi-check-circle-fill fs-4"></i>
                                <strong class="fs-5">VALID CERTIFICATE</strong>
                            </div>
                            <table class="table table-sm table-borderless mb-0 small">
                                <tr><th style="width:150px;">Certificate ID:</th><td><code><?= esc($cert['certificate_uid']) ?></code></td></tr>
                                <tr><th>Holder Name:</th><td class="fw-bold"><?= esc($cert['holder_name']) ?></td></tr>
                                <tr><th>College:</th><td><?= esc($cert['college_name'] ?? '—') ?></td></tr>
                                <?php if (! empty($cert['team_name'])): ?>
                                    <tr><th>Team:</th><td><?= esc($cert['team_name']) ?></td></tr>
                                <?php endif; ?>
                                <tr><th>Event:</th><td><?= esc($cert['event_name']) ?></td></tr>
                                <tr><th>Category:</th><td><?= esc(ucwords(str_replace('_', ' ', $cert['category']))) ?> (<?= esc($cert['achievement_title']) ?>)</td></tr>
                                <tr><th>Issued Date:</th><td><?= date('d M Y', strtotime($cert['issued_at'])) ?></td></tr>
                            </table>
                        </div>
                    <?php elseif ($status === 'revoked'): ?>
                        <div class="alert alert-danger border-0 shadow-sm">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <i class="bi bi-slash-circle-fill fs-4"></i>
                                <strong class="fs-5">REVOKED CERTIFICATE</strong>
                            </div>
                            <p class="small mb-1">Certificate <code><?= esc($cert['certificate_uid']) ?></code> (<?= esc($cert['holder_name']) ?>) has been revoked.</p>
                            <p class="small mb-0"><strong>Reason:</strong> <?= esc($revocation['reason'] ?? 'Revoked by administrator') ?></p>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-warning border-0 shadow-sm">
                            <i class="bi bi-exclamation-triangle-fill me-2"></i>
                            <strong>INVALID CERTIFICATE:</strong> No certificate record matched <code><?= esc($queriedUid) ?></code>.
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script src="<?= base_url('assets/js/html5-qrcode.min.js') ?>"></script>
<script src="<?= base_url('assets/js/qr-scanner-helper.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const toggleBtn = document.getElementById('toggleCertScanner');
    const el = document.getElementById('certQrReader');
    const statusEl = document.getElementById('certQrStatus');
    const camFile = document.getElementById('certCameraFile');
    let scanner = null;

    const redirectDecoded = (decodedText) => {
        if (decodedText.includes('uid=')) {
            window.location.href = decodedText + '&method=qr';
        } else {
            window.location.href = '<?= base_url('verify-certificate') ?>?method=qr&uid=' + encodeURIComponent(decodedText);
        }
    };

    if (DrishyaQrScanner.canStreamLiveCamera() && toggleBtn) {
        toggleBtn.classList.remove('d-none');
    }

    toggleBtn?.addEventListener('click', async () => {
        el.classList.toggle('d-none');
        if (!el.classList.contains('d-none')) {
            try {
                scanner = await DrishyaQrScanner.startLive('certQrReader', (txt) => {
                    scanner?.stop().catch(() => {});
                    redirectDecoded(txt);
                }, 220);
            } catch (err) {
                el.classList.add('d-none');
                statusEl.textContent = err.message || 'Live camera unavailable. Use "Open Phone Camera" instead.';
            }
        } else {
            scanner?.stop().catch(() => {});
        }
    });

    camFile?.addEventListener('change', async () => {
        const file = camFile.files?.[0];
        if (!file) return;
        statusEl.textContent = 'Decoding certificate QR code...';
        try {
            const txt = await DrishyaQrScanner.decodeImageFile(file, 'certQrReader');
            redirectDecoded(txt);
        } catch (err) {
            statusEl.textContent = err.message || 'Could not detect QR code in the photo.';
        } finally {
            camFile.value = '';
        }
    });
});
</script>
