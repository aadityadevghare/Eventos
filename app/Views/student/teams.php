<?php if (empty($registrations)): ?>
    <div class="ds-card p-5 text-center text-muted">
        You haven't registered for any events yet. <a href="<?= base_url('student/events') ?>">Browse Open Events</a>.
    </div>
<?php else: ?>
    <?php foreach ($registrations as $reg): ?>
        <div class="ds-card p-4 mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3 pb-3 border-bottom">
                <div>
                    <h5 class="fw-bold mb-1"><?= esc($reg['event_title']) ?></h5>
                    <div class="small text-muted">
                        Reg Code: <code><?= esc($reg['registration_code']) ?></code>
                        <?php if (! empty($reg['event_login_username'])): ?>
                            &middot; Event Login: <code><?= esc($reg['event_login_username']) ?></code>
                        <?php endif; ?>
                        <?php if (! empty($reg['group_login_code'])): ?>
                            &middot; Group Code: <code><?= esc($reg['group_login_code']) ?></code>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="d-flex gap-2">
                    <span>KYC: <?= status_badge($reg['kyc_status']) ?></span>
                    <span>Status: <?= status_badge($reg['approval_status']) ?></span>
                </div>
            </div>

            <div class="row g-4">
                <!-- Team Section -->
                <div class="col-lg-6">
                    <h6 class="fw-bold">Team Roster</h6>
                    <?php if (empty($reg['team_id'])): ?>
                        <p class="small text-muted">Registered as Individual participant.</p>
                    <?php else: ?>
                        <?php $members = $teamMembersMap[(int) $reg['team_id']] ?? []; ?>
                        <div class="p-3 rounded-3 bg-light border mb-3 small">
                            <div><strong>Team:</strong> <?= esc($reg['team_name']) ?> (Share Code: <code><?= esc($reg['team_code']) ?></code>)</div>
                            <div class="text-muted">Capacity: <?= count($members) ?> / <?= (int) $reg['max_team_size'] ?> members</div>
                        </div>
                        <ul class="list-group list-group-flush small mb-3">
                            <?php foreach ($members as $m): ?>
                                <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                    <div>
                                        <strong><?= esc($m['name']) ?></strong>
                                        <span class="badge bg-light text-dark border ms-1"><?= esc($m['role_in_team']) ?></span>
                                        <div class="text-muted"><?= esc($m['email']) ?></div>
                                    </div>
                                    <?php if ((int) $reg['leader_user_id'] === current_user()['id'] && (int) $m['user_id'] !== current_user()['id']): ?>
                                        <form action="<?= base_url('student/teams/' . $reg['team_id'] . '/remove/' . $m['user_id']) ?>" method="post">
                                            <?= csrf_field() ?>
                                            <button class="btn btn-sm btn-outline-danger" data-confirm="Remove member from team?">Remove</button>
                                        </form>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if ((int) $reg['leader_user_id'] === current_user()['id'] && count($members) < (int) $reg['max_team_size']): ?>
                            <form action="<?= base_url('student/teams/' . $reg['team_id'] . '/add-member') ?>" method="post" class="d-flex gap-2">
                                <?= csrf_field() ?>
                                <input type="email" name="member_email" class="form-control form-control-sm" placeholder="Registered student email..." required>
                                <button class="btn btn-sm btn-primary text-nowrap">Add Member</button>
                            </form>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <!-- KYC Section -->
                <div class="col-lg-6">
                    <h6 class="fw-bold">KYC & College ID Verification</h6>
                    <?php if (! empty($reg['original_filename'])): ?>
                        <div class="alert alert-light border small mb-3">
                            <strong>Submitted ID:</strong> <?= esc($reg['college_id_number']) ?> (<?= esc($reg['full_name_on_id'] ?? current_user()['name']) ?>)<br>
                            <strong>File:</strong> <?= esc($reg['original_filename']) ?> &middot; Status: <?= status_badge($reg['doc_status'] ?? $reg['kyc_status']) ?>
                        </div>
                    <?php endif; ?>
                    <form action="<?= base_url('student/kyc/' . $reg['id']) ?>" method="post" enctype="multipart/form-data" class="row g-2">
                        <?= csrf_field() ?>
                        <div class="col-md-6">
                            <label class="form-label small">Full Name on ID *</label>
                            <input type="text" name="full_name_on_id" class="form-control form-control-sm" value="<?= esc(current_user()['name']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">College ID / Roll Number *</label>
                            <input type="text" name="college_id_number" class="form-control form-control-sm" value="<?= esc($reg['college_id_number'] ?? '') ?>" required>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small">Upload College ID Card (PNG/JPG/PDF) *</label>
                            <input type="file" name="id_card" class="form-control form-control-sm" accept=".png,.jpg,.jpeg,.webp,.pdf" required>
                        </div>
                        <div class="col-md-4 d-flex align-items-end">
                            <button type="submit" class="btn btn-sm btn-success w-100">Submit KYC</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
