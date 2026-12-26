<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="ds-card p-3 h-100">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="small text-muted fw-semibold">In-App Real-Time Feed</div>
                    <div class="fw-bold mt-1">Live Push Polling (5s)</div>
                    <div class="small text-muted">Instant bell badge &amp; toast popups</div>
                </div>
                <span class="badge bg-success-subtle text-success">Online</span>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="ds-card p-3 h-100">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="small text-muted fw-semibold">Email Notifications (SMTP)</div>
                    <div class="fw-bold mt-1"><?= ! empty($emailStatus['configured']) ? 'SMTP Ready' : 'Not Configured' ?></div>
                    <div class="small text-muted text-truncate" style="max-width:210px;"><?= esc($emailStatus['reason'] ?? '') ?></div>
                </div>
                <span class="badge <?= ! empty($emailStatus['configured']) ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning' ?>">
                    <?= ! empty($emailStatus['configured']) ? 'Active' : 'Setup Needed' ?>
                </span>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="ds-card p-3 h-100">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="small text-muted fw-semibold">Phone Alerts (SMS / WhatsApp)</div>
                    <div class="fw-bold mt-1"><?= ! empty($phoneStatus['configured']) ? strtoupper(esc($phoneStatus['provider'] ?? 'SMS')) . ' Ready' : 'Not Configured' ?></div>
                    <div class="small text-muted text-truncate" style="max-width:210px;"><?= esc($phoneStatus['reason'] ?? '') ?></div>
                </div>
                <span class="badge <?= ! empty($phoneStatus['configured']) ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning' ?>">
                    <?= ! empty($phoneStatus['configured']) ? 'Active' : 'Setup Needed' ?>
                </span>
            </div>
        </div>
    </div>
</div>

<?php if (! empty($canBroadcast)): ?>
    <div class="ds-card p-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h5 class="fw-bold mb-0"><i class="bi bi-broadcast text-primary me-2"></i>Send Real-Time Alert (In-App + Email + Phone)</h5>
                <div class="small text-muted">Broadcast instant notifications to participants, judges, teachers, or all active users</div>
            </div>
            <?php if (has_role('super_admin')): ?>
                <a href="<?= base_url('admin/settings') ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-sliders me-1"></i> Configure SMTP &amp; SMS Gateway
                </a>
            <?php endif; ?>
        </div>
        <form action="<?= base_url('notifications/broadcast') ?>" method="post" class="row g-3">
            <?= csrf_field() ?>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Target Audience</label>
                <select name="audience" id="broadcastAudience" class="form-select">
                    <option value="all">All Active Platform Users</option>
                    <option value="event_participants">Approved Event Participants</option>
                    <?php foreach ($roles as $r): ?>
                        <option value="<?= esc($r['name']) ?>">Role: <?= esc($r['display_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Event (if Event Participants selected)</label>
                <select name="event_id" class="form-select">
                    <option value="">All / Not Event-Specific</option>
                    <?php foreach ($events as $ev): ?>
                        <option value="<?= (int) $ev['id'] ?>"><?= esc($ev['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Delivery Channels</label>
                <div class="d-flex flex-wrap gap-3 pt-2">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" checked disabled id="chInApp">
                        <label class="form-check-label small" for="chInApp">In-App Live</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="send_email" value="1" id="chEmail" <?= ! empty($emailStatus['configured']) ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="chEmail">Email</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="send_phone" value="1" id="chPhone" <?= ! empty($phoneStatus['configured']) ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="chPhone">Phone (SMS/WhatsApp)</label>
                    </div>
                </div>
            </div>
            <div class="col-md-5">
                <label class="form-label small fw-semibold">Alert Title *</label>
                <input type="text" name="title" class="form-control" placeholder="e.g. Round 2 Submission Deadline Extended" required>
            </div>
            <div class="col-md-7">
                <label class="form-label small fw-semibold">Message *</label>
                <div class="input-group">
                    <input type="text" name="message" class="form-control" placeholder="Enter real-time notification message for email, SMS & dashboard..." required>
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="bi bi-send-fill me-1"></i> Send Alert
                    </button>
                </div>
            </div>
        </form>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="ds-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0">Notification History</h5>
                <form action="<?= base_url('notifications/mark-all-read') ?>" method="post">
                    <?= csrf_field() ?>
                    <button class="btn btn-sm btn-outline-primary">Mark All as Read</button>
                </form>
            </div>

            <?php if (empty($notifications)): ?>
                <p class="text-center text-muted py-4 mb-0">No notifications yet.</p>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($notifications as $n): ?>
                        <div class="list-group-item px-2 py-3 d-flex justify-content-between align-items-start gap-3 <?= (int) $n['is_read'] === 0 ? 'bg-light rounded-2' : '' ?>">
                            <div>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge bg-primary-subtle text-primary"><?= esc(ucfirst($n['type'])) ?></span>
                                    <strong><?= esc($n['title']) ?></strong>
                                    <?php if ((int) $n['is_read'] === 0): ?>
                                        <span class="badge bg-danger">New</span>
                                    <?php endif; ?>
                                </div>
                                <div class="small text-secondary mt-1"><?= esc($n['message']) ?></div>
                                <div class="small text-muted mt-1"><?= format_ist($n['created_at'], 'd M Y, h:i A') ?></div>
                            </div>
                            <div class="d-flex gap-2">
                                <?php if (! empty($n['action_url'])): ?>
                                    <a href="<?= base_url(ltrim($n['action_url'], '/')) ?>" class="btn btn-sm btn-outline-primary">Open</a>
                                <?php endif; ?>
                                <?php if ((int) $n['is_read'] === 0): ?>
                                    <form action="<?= base_url('notifications/read/' . $n['id']) ?>" method="post">
                                        <?= csrf_field() ?>
                                        <button class="btn btn-sm btn-light border">Read</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="ds-card p-4 h-100">
            <h5 class="fw-bold mb-3"><i class="bi bi-envelope-paper text-primary me-1"></i> Email &amp; Phone Delivery Log</h5>
            <?php if (empty($deliveryLogs)): ?>
                <div class="text-muted small py-3">No Email or SMS/WhatsApp dispatches logged yet.</div>
            <?php else: ?>
                <div class="table-responsive" style="max-height:480px;overflow-y:auto;">
                    <table class="table table-ds table-sm">
                        <thead><tr><th>Channel</th><th>Recipient</th><th>Status</th><th>Time</th></tr></thead>
                        <tbody>
                            <?php foreach ($deliveryLogs as $dl): ?>
                                <tr>
                                    <td class="small">
                                        <span class="badge bg-light text-dark border text-uppercase"><?= esc($dl['channel']) ?></span>
                                        <div class="text-muted" style="font-size:0.7rem;"><?= esc($dl['provider'] ?? '') ?></div>
                                    </td>
                                    <td class="small">
                                        <div class="fw-semibold text-truncate" style="max-width:145px;" title="<?= esc($dl['recipient']) ?>"><?= esc($dl['recipient']) ?></div>
                                        <?php if (! empty($dl['error_message'])): ?>
                                            <div class="text-danger text-truncate" style="max-width:145px;font-size:0.7rem;" title="<?= esc($dl['error_message']) ?>"><?= esc($dl['error_message']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small">
                                        <?php
                                        $badgeCls = match ($dl['status']) {
                                            'sent'           => 'bg-success-subtle text-success',
                                            'not_configured' => 'bg-warning-subtle text-warning',
                                            default          => 'bg-danger-subtle text-danger',
                                        };
                                        ?>
                                        <span class="badge <?= $badgeCls ?>"><?= esc($dl['status']) ?></span>
                                    </td>
                                    <td class="small text-muted text-nowrap"><?= format_ist((string) $dl['created_at'], 'h:i A') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
