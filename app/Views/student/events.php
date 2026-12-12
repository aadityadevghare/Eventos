<div class="row g-4">
    <?php if (empty($events)): ?>
        <div class="col-12">
            <div class="ds-card p-5 text-center text-muted">No open events found right now.</div>
        </div>
    <?php else: ?>
        <?php foreach ($events as $ev): ?>
            <?php
            $evId   = (int) $ev['id'];
            $reg    = $myRegs[$evId] ?? null;
            $rules  = $rulesMap[$evId] ?? [];
            $rounds = $roundsMap[$evId] ?? [];
            ?>
            <div class="col-lg-6">
                <div class="ds-card p-4 h-100 d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="badge bg-primary-subtle text-primary"><?= esc($ev['category_name'] ?? ucfirst($ev['event_type'])) ?></span>
                        <?= status_badge($ev['status']) ?>
                    </div>
                    <h4 class="fw-bold mb-1"><?= esc($ev['title']) ?></h4>
                    <div class="small text-muted mb-2"><?= esc($ev['college_name'] ?? '') ?> &middot; <?= esc($ev['venue']) ?></div>
                    <p class="small text-secondary"><?= esc($ev['description']) ?></p>

                    <div class="row g-2 small mb-3 bg-light p-2 rounded-3">
                        <div class="col-6"><strong>Start:</strong> <?= date('d M Y', strtotime($ev['start_date'])) ?></div>
                        <div class="col-6"><strong>Reg. Deadline:</strong> <?= date('d M Y', strtotime($ev['registration_deadline'])) ?></div>
                        <div class="col-6"><strong>Team Size:</strong> <?= (int) $ev['min_team_size'] ?>–<?= (int) $ev['max_team_size'] ?> members</div>
                        <div class="col-6"><strong>Slots:</strong> <?= (int) $ev['registered_count'] ?> / <?= (int) $ev['max_participants'] ?></div>
                    </div>

                    <?php if ($rounds !== []): ?>
                        <div class="mb-3">
                            <div class="small fw-bold mb-1">Schedule & Rounds</div>
                            <?php foreach ($rounds as $rd): ?>
                                <div class="small text-muted"><i class="bi bi-dot"></i> <?= esc($rd['round_name']) ?> (Due: <?= $rd['submission_deadline'] ? date('d M', strtotime($rd['submission_deadline'])) : 'TBA' ?>)</div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($rules !== []): ?>
                        <div class="mb-3">
                            <div class="small fw-bold mb-1">Event Rules</div>
                            <?php foreach ($rules as $rl): ?>
                                <div class="small text-muted">• <strong><?= esc($rl['rule_title']) ?>:</strong> <?= esc($rl['rule_description']) ?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="mt-auto pt-3 border-top">
                        <?php if ($reg): ?>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="small">Registered: <code><?= esc($reg['registration_code']) ?></code> <?= status_badge($reg['approval_status']) ?></span>
                                <a href="<?= base_url('student/teams') ?>" class="btn btn-sm btn-outline-primary">Manage Team / KYC</a>
                            </div>
                        <?php elseif (in_array($ev['status'], ['registration_open', 'upcoming'], true)): ?>
                            <form action="<?= base_url('student/events/register/' . $evId) ?>" method="post" class="row g-2">
                                <?= csrf_field() ?>
                                <?php if ((int) $ev['is_team_event'] === 1): ?>
                                    <div class="col-md-4">
                                        <select name="registration_type" class="form-select form-select-sm reg-type-sel" data-ev="<?= $evId ?>">
                                            <option value="team">Team Entry</option>
                                            <option value="individual">Individual</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4 team-box-<?= $evId ?>">
                                        <select name="team_mode" class="form-select form-select-sm team-mode-sel" data-ev="<?= $evId ?>">
                                            <option value="create">Create New Team</option>
                                            <option value="join">Join Existing Team</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4 team-box-<?= $evId ?>">
                                        <input type="text" name="team_name" class="form-control form-control-sm create-inp-<?= $evId ?>" placeholder="New Team Name">
                                        <input type="text" name="join_team_code" class="form-control form-control-sm join-inp-<?= $evId ?> d-none" placeholder="TEAM-E1-XXXX">
                                    </div>
                                <?php else: ?>
                                    <input type="hidden" name="registration_type" value="individual">
                                <?php endif; ?>
                                <div class="col-12">
                                    <button type="submit" class="btn btn-primary btn-sm w-100">Confirm Registration</button>
                                </div>
                            </form>
                        <?php else: ?>
                            <span class="badge bg-secondary">Registration Closed</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script>
document.querySelectorAll('.reg-type-sel').forEach((sel) => {
    sel.addEventListener('change', () => {
        const id = sel.dataset.ev;
        document.querySelectorAll('.team-box-' + id).forEach((b) => b.classList.toggle('d-none', sel.value !== 'team'));
    });
});
document.querySelectorAll('.team-mode-sel').forEach((sel) => {
    sel.addEventListener('change', () => {
        const id = sel.dataset.ev;
        const isJoin = sel.value === 'join';
        document.querySelector('.create-inp-' + id)?.classList.toggle('d-none', isJoin);
        document.querySelector('.join-inp-' + id)?.classList.toggle('d-none', !isJoin);
    });
});
</script>
