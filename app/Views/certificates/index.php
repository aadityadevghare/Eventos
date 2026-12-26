<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form method="get" class="d-flex gap-2">
        <select name="event_id" class="form-select form-select-sm" onchange="this.form.submit()">
            <?php foreach ($events as $ev): ?>
                <option value="<?= (int) $ev['id'] ?>" <?= $activeEventId == $ev['id'] ? 'selected' : '' ?>><?= esc($ev['title']) ?></option>
            <?php endforeach; ?>
        </select>
    </form>

    <div class="d-flex gap-2">
        <?php if ($activeEventId > 0 && has_permission('certificates.issue')): ?>
            <form action="<?= base_url('certificates/generate/' . $activeEventId) ?>" method="post">
                <?= csrf_field() ?>
                <button class="btn btn-sm btn-success" data-confirm="Auto-generate Participation and Winner certificates for approved participants?">
                    <i class="bi bi-magic me-1"></i>Auto-Generate Event Certificates
                </button>
            </form>
        <?php endif; ?>
        <?php if (has_permission('certificates.design')): ?>
            <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addTplModal"><i class="bi bi-palette me-1"></i>Design Template</button>
        <?php endif; ?>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-4">
        <div class="ds-card p-4 h-100">
            <h5 class="fw-bold mb-3">Certificate Templates</h5>
            <?php foreach ($templates as $t): ?>
                <div class="border rounded-3 p-3 mb-2">
                    <div class="fw-bold small"><?= esc($t['title']) ?></div>
                    <div class="text-muted mb-2" style="font-size:0.75rem;">Category: <?= esc($t['category']) ?> &middot; Signatory: <?= esc($t['signatory_name']) ?></div>
                    <?php if (has_permission('certificates.preview')): ?>
                        <a href="<?= base_url('certificates/template/preview/' . $t['id']) ?>" target="_blank" class="btn btn-sm btn-outline-primary">Preview HTML</a>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="ds-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0">Issued Certificates (<?= count($certificates) ?>)</h5>
                <input type="search" class="form-control form-control-sm w-auto" placeholder="Search ID or holder..." data-table-search="certTable">
            </div>
            <div class="table-responsive">
                <table id="certTable" class="table table-ds table-sm">
                    <thead><tr><th>Cert ID</th><th>Holder</th><th>Category / Achievement</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                        <?php if (empty($certificates)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">No certificates issued for this event yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($certificates as $c): ?>
                                <tr>
                                    <td class="small"><code><?= esc($c['certificate_uid']) ?></code></td>
                                    <td class="small">
                                        <div class="fw-semibold"><?= esc($c['holder_name']) ?></div>
                                        <div class="text-muted"><?= esc($c['college_name'] ?? '') ?></div>
                                    </td>
                                    <td class="small">
                                        <span class="badge bg-primary-subtle text-primary"><?= esc(ucwords(str_replace('_', ' ', $c['category']))) ?></span>
                                        <div class="text-muted"><?= esc($c['achievement_title']) ?></div>
                                    </td>
                                    <td><?= status_badge($c['status']) ?></td>
                                    <td class="text-end text-nowrap">
                                        <?php if (has_permission('certificates.download')): ?>
                                            <a href="<?= base_url('certificates/download/' . $c['id']) ?>" class="btn btn-sm btn-outline-primary" title="Download PDF"><i class="bi bi-file-earmark-pdf"></i></a>
                                        <?php endif; ?>
                                        <a href="<?= base_url('verify-certificate?uid=' . urlencode($c['certificate_uid'])) ?>" target="_blank" class="btn btn-sm btn-outline-secondary" title="Public Verify"><i class="bi bi-patch-check"></i></a>
                                        <?php if ($c['status'] === 'valid' && has_permission('certificates.revoke')): ?>
                                            <form action="<?= base_url('certificates/revoke/' . $c['id']) ?>" method="post" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="reason" value="Revoked by coordinator">
                                                <button class="btn btn-sm btn-outline-danger" title="Revoke Certificate" data-confirm="Revoke this certificate permanently?"><i class="bi bi-slash-circle"></i></button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="addTplModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form action="<?= base_url('certificates/template/store') ?>" method="post" enctype="multipart/form-data" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header"><h5 class="modal-title fw-bold">Design Certificate Template</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-2">
                <div class="col-md-8"><label class="form-label small fw-semibold">Template Title *</label><input type="text" name="title" class="form-control" required></div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Category</label>
                    <select name="category" class="form-select">
                        <option value="participation">Participation</option>
                        <option value="first_place">First Place</option>
                        <option value="second_place">Second Place</option>
                        <option value="third_place">Third Place</option>
                        <option value="special">Special Achievement</option>
                    </select>
                </div>
                <div class="col-12"><label class="form-label small fw-semibold">Header Title</label><input type="text" name="header_text" class="form-control" value="CERTIFICATE OF ACHIEVEMENT"></div>
                <div class="col-12"><label class="form-label small fw-semibold">Body Template</label><textarea name="body_template" class="form-control" rows="2">This is to proudly certify that {{holder_name}} representing {{college_name}} (Team: {{team_name}}) participated in {{event_name}} and achieved {{achievement_title}}.</textarea></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Authorized Signatory Name</label><input type="text" name="signatory_name" class="form-control" value="Dr. Rajeshwari Kulkarni"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Signatory Designation</label><input type="text" name="signatory_title" class="form-control" value="College President"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Background Image</label><input type="file" name="background" class="form-control form-control-sm" accept="image/*"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Organization Logo</label><input type="file" name="logo" class="form-control form-control-sm" accept="image/*"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Signature Image</label><input type="file" name="signature" class="form-control form-control-sm" accept="image/*"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Primary Color</label><input type="color" name="primary_color" class="form-control form-control-color" value="#0f172a"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Accent Color</label><input type="color" name="accent_color" class="form-control form-control-color" value="#2563eb"></div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-primary">Save Template</button></div>
        </form>
    </div>
</div>
