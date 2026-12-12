<div class="row g-4">
    <?php if (empty($passes)): ?>
        <div class="col-12"><div class="ds-card p-5 text-center text-muted">No Event Passes generated yet. Passes are issued automatically once your registration & KYC are approved.</div></div>
    <?php else: ?>
        <?php foreach ($passes as $p): ?>
            <div class="col-md-6 col-lg-5">
                <div class="ds-card overflow-hidden">
                    <div class="p-3 text-white d-flex justify-content-between align-items-center" style="background: linear-gradient(135deg, #0b1224, #2563eb);">
                        <div>
                            <div class="small text-white-50">OFFICIAL EVENT ENTRY PASS</div>
                            <div class="fw-bold"><?= esc($p['event_title']) ?></div>
                        </div>
                        <?= status_badge($p['status']) ?>
                    </div>
                    <div class="p-4 text-center">
                        <img src="<?= $qrMap[(int) $p['id']] ?? '' ?>" alt="Event Pass QR" class="border rounded-3 p-2 mb-3" style="width:160px;height:160px;">
                        <h5 class="fw-bold mb-1"><?= esc($p['holder_name']) ?></h5>
                        <div class="small text-muted mb-2"><?= esc($p['college_name']) ?> <?= $p['team_name'] ? ' &middot; Team: ' . esc($p['team_name']) : '' ?></div>
                        <div class="p-2 rounded bg-light border small mb-3 text-start">
                            <div><strong>Pass ID:</strong> <code><?= esc($p['pass_uid']) ?></code></div>
                            <div><strong>Date:</strong> <?= esc($p['event_date_label']) ?></div>
                            <div><strong>Venue:</strong> <?= esc($p['venue']) ?></div>
                        </div>
                        <a href="<?= base_url('passes/download/' . $p['id']) ?>" class="btn btn-primary w-100">
                            <i class="bi bi-file-earmark-pdf me-1"></i>Download PDF Event Pass
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
