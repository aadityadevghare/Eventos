<div class="ds-card p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <form method="get" class="d-flex gap-2">
            <select name="event_id" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="0">All Events</option>
                <?php foreach ($events as $ev): ?>
                    <option value="<?= (int) $ev['id'] ?>" <?= $activeEventId == $ev['id'] ? 'selected' : '' ?>><?= esc($ev['title']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
        <a href="<?= base_url('passes/scanner') ?>" class="btn btn-sm btn-primary"><i class="bi bi-qr-code-scan me-1"></i>Open Scanner</a>
    </div>
    <div class="table-responsive">
        <table class="table table-ds">
            <thead><tr><th>Pass ID</th><th>Participant</th><th>Event</th><th>Team / College</th><th>Verified By</th><th>Method</th><th>Checked In At</th></tr></thead>
            <tbody>
                <?php if (empty($checkins)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No attendance check-ins recorded yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($checkins as $c): ?>
                        <tr>
                            <td><code><?= esc($c['pass_uid']) ?></code></td>
                            <td class="fw-semibold small"><?= esc($c['holder_name']) ?></td>
                            <td class="small"><?= esc($c['event_title']) ?></td>
                            <td class="small text-muted"><?= esc($c['team_name'] ?? $c['college_name']) ?></td>
                            <td class="small"><?= esc($c['verifier_name']) ?></td>
                            <td><span class="badge bg-light text-dark border"><?= esc($c['verification_method']) ?></span></td>
                            <td class="small text-muted text-nowrap"><?= format_ist($c['checked_in_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
