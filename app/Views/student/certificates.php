<div class="row g-4">
    <?php if (empty($certificates)): ?>
        <div class="col-12">
            <div class="ds-card p-5 text-center text-muted">
                <i class="bi bi-award fs-1 d-block mb-2 opacity-50"></i>
                No approved certificates have been issued to your web login yet.
            </div>
        </div>
    <?php else: ?>
        <?php foreach ($certificates as $c): ?>
            <div class="col-md-6">
                <div class="ds-card p-4 h-100">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                        <span class="badge bg-primary-subtle text-primary"><?= esc(ucwords(str_replace('_', ' ', $c['category']))) ?></span>
                        <div class="d-flex gap-1">
                            <?php if (($c['email_status'] ?? '') === 'sent'): ?>
                                <span class="badge bg-info-subtle text-info"><i class="bi bi-envelope-check me-1"></i>Sent to Mail</span>
                            <?php endif; ?>
                            <?= status_badge($c['status']) ?>
                        </div>
                    </div>
                    <h5 class="fw-bold mb-1"><?= esc($c['event_name']) ?></h5>
                    <div class="small text-secondary mb-1"><?= esc($c['achievement_title']) ?></div>
                    <?php if (! empty($c['college_name']) || ! empty($c['team_name'])): ?>
                        <div class="small text-muted mb-2"><?= esc($c['college_name'] ?? '') ?><?= ! empty($c['team_name']) ? ' &middot; Team: ' . esc($c['team_name']) : '' ?></div>
                    <?php endif; ?>
                    <div class="small text-muted mb-3">
                        ID: <code><?= esc($c['certificate_uid']) ?></code> &middot; Issued <?= date('d M Y', strtotime($c['issued_at'])) ?>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="<?= base_url('certificates/download/' . $c['id'] . '?inline=1') ?>" target="_blank" class="btn btn-sm btn-outline-info"><i class="bi bi-eye me-1"></i>View Certificate</a>
                        <a href="<?= base_url('certificates/download/' . $c['id']) ?>" class="btn btn-sm btn-primary"><i class="bi bi-file-earmark-pdf me-1"></i>Download PDF</a>
                        <a href="<?= base_url('verify-certificate?uid=' . urlencode($c['certificate_uid'])) ?>" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="bi bi-patch-check me-1"></i>Verify QR</a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
