<?php $_dashUser = $currentUser ?? current_user(); ?>
<div class="ds-welcome-banner">
    <div>
        <span class="ds-welcome-kicker"><i class="bi bi-qr-code-scan"></i> <?= esc($_dashUser['role_display'] ?? 'Core Member') ?> Operations</span>
        <h2 class="ds-welcome-title">Event Pass &amp; Gate Verification</h2>
        <p class="ds-welcome-sub">Scan participant QR passes via camera or pass ID, track real-time attendance, and verify laboratory allocations.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= base_url('passes/checkins') ?>" class="btn btn-primary btn-sm px-3"><i class="bi bi-list-check me-1"></i> Check-In Log</a>
        <a href="<?= base_url('laboratories') ?>" class="btn btn-outline-primary btn-sm px-3"><i class="bi bi-pc-display me-1"></i> 3D Lab Allocation</a>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="ds-card p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0"><i class="bi bi-qr-code-scan text-primary me-2"></i>Event-Day QR & Manual Pass Verifier</h5>
                <a href="<?= base_url('passes/checkins') ?>" class="btn btn-sm btn-outline-secondary">All Check-Ins</a>
            </div>

            <div class="mb-3">
                <label class="form-label small fw-semibold">Active Event for Check-In</label>
                <select id="scanEventId" class="form-select form-select-sm">
                    <option value="0">Any Event (Auto-Detect)</option>
                    <?php foreach ($events as $ev): ?>
                        <option value="<?= (int) $ev['id'] ?>" <?= $activeEventId == $ev['id'] ? 'selected' : '' ?>><?= esc($ev['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="d-flex flex-wrap gap-2 mb-3">
                <button type="button" id="startCamBtn" class="btn btn-primary btn-sm d-none"><i class="bi bi-camera-video me-1"></i>Start Live Camera</button>
                <button type="button" id="stopCamBtn" class="btn btn-outline-secondary btn-sm d-none">Stop Camera</button>
                <label for="qrCameraFile" id="snapCamLabel" class="btn btn-primary btn-sm mb-0" role="button">
                    <i class="bi bi-camera me-1"></i>Open Phone Camera (Scan QR)
                </label>
                <label for="qrGalleryFile" class="btn btn-outline-secondary btn-sm mb-0" role="button">
                    <i class="bi bi-image me-1"></i>Upload QR Image
                </label>
                <input type="file" id="qrCameraFile" accept="image/*" capture="environment" class="d-none">
                <input type="file" id="qrGalleryFile" accept="image/*" class="d-none">
            </div>
            <div id="camModeHint" class="small text-muted mb-2"></div>
            <div id="qrReaderBox" class="mb-3 border rounded-3 overflow-hidden d-none" style="max-width:360px;"></div>

            <div class="border-top pt-3">
                <label class="form-label small fw-semibold">Manual Fallback — Enter Pass ID or QR Payload</label>
                <div class="d-flex flex-wrap gap-2">
                    <input type="text" id="manualPassCode" class="form-control flex-grow-1" style="min-width:180px;" placeholder="e.g. PASS-DNH26-0001">
                    <button type="button" id="btnVerifyOnly" class="btn btn-outline-primary">Verify</button>
                    <button type="button" id="btnVerifyAndCheckIn" class="btn btn-success">Verify &amp; Check In</button>
                </div>
            </div>

            <div id="scanResultBox" class="mt-4 d-none"></div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="ds-card p-4">
            <h5 class="fw-bold mb-3">Recent Gate Check-Ins</h5>
            <div class="table-responsive">
                <table class="table table-ds table-sm mb-0" id="recentCheckinsTable">
                    <thead><tr><th>Pass ID</th><th>Participant</th><th>Team / College</th><th>Method</th><th>Time</th></tr></thead>
                    <tbody>
                        <?php if (empty($recentCheckins)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">No check-ins recorded yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recentCheckins as $rc): ?>
                                <tr>
                                    <td><code><?= esc($rc['pass_uid']) ?></code></td>
                                    <td class="small fw-semibold"><?= esc($rc['holder_name']) ?></td>
                                    <td class="small text-muted"><?= esc($rc['team_name'] ?? $rc['college_name']) ?></td>
                                    <td><span class="badge bg-light text-dark border"><?= esc($rc['verification_method']) ?></span></td>
                                    <td class="small text-muted text-nowrap"><?= format_ist($rc['checked_in_at']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="<?= base_url('assets/js/html5-qrcode.min.js') ?>"></script>
<script src="<?= base_url('assets/js/qr-scanner-helper.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
    const baseUrl = document.querySelector('meta[name="base-url"]').content;
    const resultBox = document.getElementById('scanResultBox');
    let scanner = null;

    const showStatusAlert = (cls, title, msg) => {
        resultBox.innerHTML = `<div class="alert ${cls} border-0 shadow-sm small"><strong class="d-block mb-1">${title}</strong>${msg}</div>`;
        resultBox.classList.remove('d-none');
    };

    const verifyPass = async (code, method, confirmCheckin) => {
        if (!code.trim()) return;
        const body = new URLSearchParams();
        body.append('code', code.trim());
        body.append('event_id', document.getElementById('scanEventId').value);
        body.append('method', method);
        if (confirmCheckin) body.append('confirm_checkin', '1');

        const res = await fetch(`${baseUrl}passes/verify`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: body.toString(),
        });
        const data = await res.json();

        const clsMap = {
            checked_in_now: 'alert-success',
            valid: 'alert-info',
            already_checked_in: 'alert-warning',
            wrong_event: 'alert-danger',
            cancelled_registration: 'alert-danger',
            invalid: 'alert-danger',
        };
        const cls = clsMap[data.status_code] || 'alert-secondary';
        let html = `<div class="alert ${cls} border-0 shadow-sm"><h6 class="fw-bold mb-1">${data.label}</h6><p class="small mb-2">${data.message}</p>`;
        if (data.pass) {
            html += `<div class="small bg-white bg-opacity-75 p-2 rounded">
                <strong>Participant:</strong> ${data.pass.holder_name} &middot; <strong>Pass:</strong> <code>${data.pass.pass_uid}</code><br>
                <strong>College:</strong> ${data.pass.college_name || '—'} &middot; <strong>Team:</strong> ${data.pass.team_name || 'Individual'}
            </div>`;
            if (data.status_code === 'valid') {
                html += `<button type="button" class="btn btn-success btn-sm mt-2" onclick="window.__checkinNow('${data.pass.pass_uid}')">Confirm Gate Check-In</button>`;
            }
        }
        html += `</div>`;
        resultBox.innerHTML = html;
        resultBox.classList.remove('d-none');

        if (data.status_code === 'checked_in_now') {
            setTimeout(() => location.reload(), 1200);
        }
    };

    window.__checkinNow = (uid) => verifyPass(uid, 'manual', true);

    document.getElementById('btnVerifyOnly').addEventListener('click', () => {
        verifyPass(document.getElementById('manualPassCode').value, 'manual', false);
    });
    document.getElementById('btnVerifyAndCheckIn').addEventListener('click', () => {
        verifyPass(document.getElementById('manualPassCode').value, 'manual', true);
    });

    const startBtn = document.getElementById('startCamBtn');
    const stopBtn = document.getElementById('stopCamBtn');
    const snapCamLabel = document.getElementById('snapCamLabel');
    const camModeHint = document.getElementById('camModeHint');
    const box = document.getElementById('qrReaderBox');
    const qrCameraFile = document.getElementById('qrCameraFile');
    const qrGalleryFile = document.getElementById('qrGalleryFile');

    // Configure primary scanner UI based on whether live WebRTC video is permitted
    if (DrishyaQrScanner.canStreamLiveCamera()) {
        startBtn.classList.remove('d-none');
        snapCamLabel.classList.remove('btn-primary');
        snapCamLabel.classList.add('btn-outline-primary');
        snapCamLabel.innerHTML = '<i class="bi bi-camera me-1"></i>Camera Photo Scan';
    } else {
        camModeHint.textContent = 'Wi-Fi HTTP mode active: tap "Open Phone Camera" to snap the QR pass and verify instantly.';
    }

    startBtn.addEventListener('click', async () => {
        box.classList.remove('d-none');
        stopBtn.classList.remove('d-none');
        startBtn.classList.add('d-none');
        try {
            scanner = await DrishyaQrScanner.startLive('qrReaderBox', (txt) => {
                document.getElementById('manualPassCode').value = txt;
                verifyPass(txt, 'qr_scan', true);
            }, 230);
        } catch (err) {
            box.classList.add('d-none');
            stopBtn.classList.add('d-none');
            startBtn.classList.remove('d-none');
            showStatusAlert('alert-warning', 'Live Camera Unavailable', `${err.message || err}. Use "Camera Photo Scan" instead.`);
        }
    });

    stopBtn.addEventListener('click', () => {
        scanner?.stop().catch(() => {});
        box.classList.add('d-none');
        stopBtn.classList.add('d-none');
        startBtn.classList.remove('d-none');
    });

    const handleCapturedImage = async (fileInput) => {
        const file = fileInput.files?.[0];
        if (!file) return;
        showStatusAlert('alert-info', 'Scanning QR Code...', 'Reading pass QR data from your image...');
        try {
            const decodedText = await DrishyaQrScanner.decodeImageFile(file, 'qrReaderBox');
            document.getElementById('manualPassCode').value = decodedText;
            await verifyPass(decodedText, 'qr_scan', true);
        } catch (err) {
            showStatusAlert('alert-warning', 'QR Not Detected', err.message || 'Please retake a clear, well-lit photo of the QR code.');
        } finally {
            fileInput.value = '';
        }
    };

    qrCameraFile.addEventListener('change', () => handleCapturedImage(qrCameraFile));
    qrGalleryFile.addEventListener('change', () => handleCapturedImage(qrGalleryFile));
});
</script>
