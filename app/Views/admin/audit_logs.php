<div class="ds-card p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h5 class="fw-bold mb-0">Application Audit Trail</h5>
        <div class="d-flex gap-2 align-items-center">
            <form method="get" class="d-flex gap-2">
                <select name="module" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">All Modules</option>
                    <?php foreach ($modules as $m): ?>
                        <option value="<?= esc($m) ?>" <?= $activeModule === $m ? 'selected' : '' ?>><?= esc($m) ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
            <input type="search" class="form-control form-control-sm" placeholder="Filter..." data-table-search="auditTable">
        </div>
    </div>
    <div class="table-responsive">
        <table id="auditTable" class="table table-ds table-sm">
            <thead><tr><th>Timestamp</th><th>Actor</th><th>Role</th><th>Module</th><th>Action</th><th>Description</th><th>IP</th></tr></thead>
            <tbody>
                <?php foreach ($logs as $l): ?>
                    <tr>
                        <td class="small text-muted text-nowrap"><?= format_ist($l['created_at']) ?></td>
                        <td class="small fw-semibold"><?= esc($l['actor_name'] ?? 'System') ?></td>
                        <td><span class="badge bg-light text-dark border"><?= esc($l['role_name'] ?? '—') ?></span></td>
                        <td class="small"><code><?= esc($l['module']) ?></code></td>
                        <td class="small fw-semibold"><?= esc($l['action']) ?></td>
                        <td class="small"><?= esc($l['description']) ?></td>
                        <td class="small text-muted"><?= esc($l['ip_address'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="ds-card p-4">
    <h5 class="fw-bold mb-3">Authentication & Login Attempt Logs</h5>
    <div class="table-responsive">
        <table class="table table-ds table-sm">
            <thead><tr><th>Timestamp</th><th>Identifier</th><th>Status</th><th>Reason</th><th>IP Address</th></tr></thead>
            <tbody>
                <?php foreach ($loginLogs as $ll): ?>
                    <tr>
                        <td class="small text-muted text-nowrap"><?= format_ist($ll['created_at']) ?></td>
                        <td class="small fw-semibold"><?= esc($ll['email_or_username']) ?></td>
                        <td><?= status_badge($ll['status']) ?></td>
                        <td class="small text-muted"><?= esc($ll['failure_reason'] ?? '—') ?></td>
                        <td class="small text-muted"><?= esc($ll['ip_address'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
