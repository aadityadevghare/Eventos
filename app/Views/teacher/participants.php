<div class="ds-card p-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <form method="get" class="d-flex gap-2 align-items-center">
            <select name="event_id" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="0">All Events</option>
                <?php foreach ($events as $ev): ?>
                    <option value="<?= (int) $ev['id'] ?>" <?= $activeEventId == $ev['id'] ? 'selected' : '' ?>><?= esc($ev['title']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <input type="search" class="form-control form-control-sm w-auto" placeholder="Search participant, team..." data-table-search="participantsTable">
            <a href="<?= base_url('teacher/workflow' . ($activeEventId > 0 ? '?event_id=' . (int) $activeEventId : '')) ?>" class="btn btn-sm btn-primary"><i class="bi bi-diagram-3-fill me-1"></i>Workflow Pipeline</a>
        </div>
    </div>

    <div class="table-responsive">
        <table id="participantsTable" class="table table-ds">
            <thead><tr><th>Participant</th><th>Event & Team</th><th>College</th><th>KYC Document</th><th>Status</th><th class="text-end">Review</th></tr></thead>
            <tbody>
                <?php if (empty($registrations)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No registrations found.</td></tr>
                <?php else: ?>
                    <?php foreach ($registrations as $r): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= esc($r['student_name']) ?></div>
                                <div class="small text-muted"><?= esc($r['student_email']) ?> &middot; <code><?= esc($r['registration_code']) ?></code></div>
                            </td>
                            <td class="small">
                                <div class="fw-semibold"><?= esc($r['event_title']) ?></div>
                                <div class="text-muted"><?= esc($r['team_name'] ?? 'Individual') ?> <?= $r['team_code'] ? '(' . esc($r['team_code']) . ')' : '' ?></div>
                            </td>
                            <td class="small"><?= esc($r['college_name'] ?? '—') ?></td>
                            <td class="small">
                                <?php if (! empty($r['kyc_id'])): ?>
                                    <div>ID: <code><?= esc($r['college_id_number']) ?></code></div>
                                    <a href="<?= base_url('teacher/kyc/file/' . $r['kyc_id']) ?>" target="_blank" class="text-decoration-none"><i class="bi bi-file-earmark-text"></i> View ID</a>
                                <?php else: ?>
                                    <span class="text-muted">Not uploaded</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div>KYC: <?= status_badge($r['kyc_status']) ?></div>
                                <div class="mt-1">Reg: <?= status_badge($r['approval_status']) ?></div>
                            </td>
                            <td class="text-end text-nowrap">
                                <?php if ($r['approval_status'] === 'approved'): ?>
                                    <span class="badge bg-success-subtle text-success me-1"><i class="bi bi-check-circle-fill me-1"></i>Pass Active</span>
                                <?php elseif (has_permission('participants.approve')): ?>
                                    <form action="<?= base_url('teacher/participants/approve/' . $r['id']) ?>" method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <button class="btn btn-sm btn-success">Approve</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($r['approval_status'] !== 'rejected' && has_permission('participants.reject')): ?>
                                    <form action="<?= base_url('teacher/participants/reject/' . $r['id']) ?>" method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="reason" value="Invalid or unclear College ID card">
                                        <button class="btn btn-sm btn-outline-danger" data-confirm="Reject this participant registration?">Reject</button>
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
