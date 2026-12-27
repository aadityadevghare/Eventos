<?php
$isEdit = ! empty($event);
$action = $isEdit ? base_url('teacher/events/update/' . $event['id']) : base_url('teacher/events/store');
$dtVal  = static fn (?string $d): string => $d ? date('Y-m-d\TH:i', strtotime($d)) : date('Y-m-d\TH:i');
?>
<div class="ds-card p-4">
    <?php if (! has_role('super_admin')): ?>
        <div class="alert alert-info small py-2 mb-3">
            <i class="bi bi-shield-lock me-1"></i>
            <strong>Super Admin Approval Required:</strong> Events created by College Presidents or coordinators remain hidden from participants and the public homepage until Super Admin approves them.
        </div>
    <?php endif; ?>
    <form action="<?= $action ?>" method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="row g-3">
            <div class="col-md-8">
                <label class="form-label small fw-semibold">Event Title *</label>
                <input type="text" name="title" class="form-control" value="<?= esc(old('title', $event['title'] ?? '')) ?>" required>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Event Category</label>
                <select name="category_id" class="form-select">
                    <option value="">Select Category</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= (int) $c['id'] ?>" <?= ($event['category_id'] ?? '') == $c['id'] ? 'selected' : '' ?>><?= esc($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12">
                <label class="form-label small fw-semibold">Description *</label>
                <textarea name="description" class="form-control" rows="3" required><?= esc(old('description', $event['description'] ?? '')) ?></textarea>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Event Type (Any Event / Activity) *</label>
                <select name="event_type" class="form-select">
                    <?php
                    $eventTypes = [
                        'hackathon'           => 'Hackathon / Tech Build',
                        'cultural_fest'       => 'Cultural Fest / Dance / Music',
                        'sports_tournament'   => 'Sports & Athletics / Esports',
                        'seminar_webinar'     => 'Seminar / Guest Lecture / Webinar',
                        'workshop'            => 'Workshop / Bootcamp',
                        'debate_quiz'         => 'Debate / MUN / Quiz',
                        'project_competition' => 'Project Expo / Competition',
                        'coding_contest'      => 'Coding Contest',
                        'symposium'           => 'Symposium / Conference',
                        'social_drive'        => 'Social / NSS / Community Drive',
                        'custom'              => 'Other / Custom Activity',
                    ];
                    $curType = $event['event_type'] ?? 'hackathon';
                    ?>
                    <?php foreach ($eventTypes as $tk => $tl): ?>
                        <option value="<?= $tk ?>" <?= $curType === $tk ? 'selected' : '' ?>><?= esc($tl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Custom Event Label (Optional)</label>
                <input type="text" name="custom_event_label" class="form-control" value="<?= esc($event['custom_event_label'] ?? '') ?>" placeholder="e.g. Annual Tech & Cultural Summit">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Event Mode (Offline / Online / Hybrid) *</label>
                <select name="delivery_mode" class="form-select">
                    <?php $curMode = $event['delivery_mode'] ?? 'offline'; ?>
                    <option value="offline" <?= $curMode === 'offline' ? 'selected' : '' ?>>Offline (On-Campus / Venue)</option>
                    <option value="online" <?= $curMode === 'online' ? 'selected' : '' ?>>Online (Virtual / Built-in Meet)</option>
                    <option value="hybrid" <?= $curMode === 'hybrid' ? 'selected' : '' ?>>Hybrid (Campus + Online Meet)</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Organizing College *</label>
                <select name="college_id" class="form-select" required>
                    <?php foreach ($colleges as $col): ?>
                        <option value="<?= (int) $col['id'] ?>" <?= ($event['college_id'] ?? current_user()['college_id'] ?? '') == $col['id'] ? 'selected' : '' ?>><?= esc($col['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Organizing Department / Club</label>
                <input type="text" name="organizing_department" class="form-control" value="<?= esc($event['organizing_department'] ?? '') ?>" placeholder="Computer Engg / Cultural / Sports Council">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Online Meet Link / Backup URL (Optional)</label>
                <input type="text" name="online_meeting_url" class="form-control" value="<?= esc($event['online_meeting_url'] ?? '') ?>" placeholder="Built-in OUTPLAY Meet created in Meetings tab">
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold">Venue / Platform Room *</label>
                <input type="text" name="venue" class="form-control" value="<?= esc($event['venue'] ?? '') ?>" placeholder="Main Auditorium / Lab 201 / OUTPLAY Online Room" required>
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold">Event Banner Image (Optional)</label>
                <input type="file" name="banner" class="form-control" accept="image/*">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Registration Start *</label>
                <input type="datetime-local" name="registration_start" class="form-control" value="<?= $dtVal($event['registration_start'] ?? null) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Registration Deadline *</label>
                <input type="datetime-local" name="registration_deadline" class="form-control" value="<?= $dtVal($event['registration_deadline'] ?? date('Y-m-d H:i:s', strtotime('+7 days'))) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Event Start Date *</label>
                <input type="datetime-local" name="start_date" class="form-control" value="<?= $dtVal($event['start_date'] ?? date('Y-m-d H:i:s', strtotime('+10 days'))) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Event End Date *</label>
                <input type="datetime-local" name="end_date" class="form-control" value="<?= $dtVal($event['end_date'] ?? date('Y-m-d H:i:s', strtotime('+12 days'))) ?>" required>
            </div>

            <div class="col-md-2">
                <label class="form-label small fw-semibold">Max Participants *</label>
                <input type="number" name="max_participants" class="form-control" value="<?= (int) ($event['max_participants'] ?? 150) ?>" min="1" required>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Min Team Size</label>
                <input type="number" name="min_team_size" class="form-control" value="<?= (int) ($event['min_team_size'] ?? 1) ?>" min="1">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Max Team Size *</label>
                <input type="number" name="max_team_size" class="form-control" value="<?= (int) ($event['max_team_size'] ?? 4) ?>" min="1" required>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Reg. Fee (₹)</label>
                <input type="number" step="0.01" name="registration_fee" class="form-control" value="<?= esc($event['registration_fee'] ?? '0.00') ?>">
            </div>
            <?php if (! $isEdit): ?>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Initial Rounds *</label>
                <input type="number" name="total_rounds" class="form-control" value="3" min="1" max="10" required>
            </div>
            <?php endif; ?>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Event Status</label>
                <select name="status" class="form-select">
                    <?php foreach (['draft', 'upcoming', 'registration_open', 'registration_closed', 'ongoing', 'evaluation', 'results_published', 'completed', 'cancelled'] as $st): ?>
                        <option value="<?= $st ?>" <?= ($event['status'] ?? 'registration_open') === $st ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $st)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-4">
                <label class="form-label small fw-semibold">Score Aggregation Method</label>
                <select name="score_aggregation_method" class="form-select">
                    <?php $agg = $settings['score_aggregation_method'] ?? 'weighted_average'; ?>
                    <option value="weighted_average" <?= $agg === 'weighted_average' ? 'selected' : '' ?>>Weighted Round Average</option>
                    <option value="average" <?= $agg === 'average' ? 'selected' : '' ?>>Simple Average Across Judges</option>
                    <option value="sum" <?= $agg === 'sum' ? 'selected' : '' ?>>Cumulative Total Marks</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Tie-Breaker Rule</label>
                <select name="tie_breaker_rule" class="form-select">
                    <?php $tie = $settings['tie_breaker_rule'] ?? 'final_round_score'; ?>
                    <option value="final_round_score" <?= $tie === 'final_round_score' ? 'selected' : '' ?>>Higher Final Round Score</option>
                    <option value="earliest_submission" <?= $tie === 'earliest_submission' ? 'selected' : '' ?>>Earliest Submission Timestamp</option>
                    <option value="manual" <?= $tie === 'manual' ? 'selected' : '' ?>>Shared Tie Rank</option>
                </select>
            </div>
            <div class="col-md-4 d-flex flex-column justify-content-end">
                <div class="form-check"><input class="form-check-input" type="checkbox" name="is_team_event" value="1" <?= ($event['is_team_event'] ?? 1) ? 'checked' : '' ?>><label class="form-check-label small">Team-Based Event</label></div>
                <div class="form-check"><input class="form-check-input" type="checkbox" name="require_kyc" value="1" <?= ($settings['require_kyc'] ?? 1) ? 'checked' : '' ?>><label class="form-check-label small">Require Student KYC Verification</label></div>
                <div class="form-check"><input class="form-check-input" type="checkbox" name="auto_approve_registration" value="1" <?= ($settings['auto_approve_registration'] ?? 0) ? 'checked' : '' ?>><label class="form-check-label small">Auto-Approve Registrations</label></div>
                <div class="form-check"><input class="form-check-input" type="checkbox" name="auto_generate_pass" value="1" <?= ($settings['auto_generate_pass'] ?? 1) ? 'checked' : '' ?>><label class="form-check-label small">Auto-Generate QR Event Pass</label></div>
                <div class="form-check"><input class="form-check-input" type="checkbox" name="generate_group_credentials" value="1" <?= ($settings['generate_group_credentials'] ?? 1) ? 'checked' : '' ?>><label class="form-check-label small">Generate Event & Group Login Codes</label></div>
            </div>
        </div>

        <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary px-4"><?= $isEdit ? 'Save Event Changes' : 'Create Event & Generate Rounds' ?></button>
            <a href="<?= base_url('teacher/events') ?>" class="btn btn-light">Cancel</a>
        </div>
    </form>
</div>
