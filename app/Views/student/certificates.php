<div class="row g-4">
    <?php if (empty($certificates)): ?>
        <div class="col-12"><div class="ds-card p-5 text-center text-muted">No certificates issued to your account yet.</div></div>
    <?php else: ?>
        <?php foreach ($certificates as $c): ?>
            <div class="col-md-6">
                <div class="ds-card p-4 h-100">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="badge bg-primary-subtle text-primary"><?= esc(ucwords(str_replace('_', ' ', $c['category']))) ?></span>
                        <?= status_badge($c['status']) ?>
                    </div>
                    <h5 class="fw-bold mb-1"><?= esc($c['event_name']) ?></h5>
                    <div class="small text-secondary mb-2"><?= esc($c['achievement_title']) ?></div>
                    <div class="small text-muted mb-3">ID: <code><?= esc($c['certificate_uid']) ?></code> &middot; Issued <?= date('d M Y', strtotime($c['issued_at'])) ?></div>
                    <div class="d-flex gap-2">
                        <a href="<?= base_url('certificates/download/' . $c['id']) ?>" class="btn btn-sm btn-primary"><i class="bi bi-file-earmark-pdf me-1"></i>Download PDF</a>
                        <a href="<?= base_url('verify-certificate?uid=' . urlencode($c['certificate_uid'])) ?>" target="_blank" class="btn btn-sm btn-outline-secondary">Verify Link</a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
