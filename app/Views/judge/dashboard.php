<?php $_dashUser = $currentUser ?? current_user(); ?>
<div class="ds-welcome-banner">
    <div>
        <span class="ds-welcome-kicker"><i class="bi bi-shield-lock-fill"></i> <?= esc($_dashUser['role_display'] ?? 'Judge') ?> Workspace</span>
        <h2 class="ds-welcome-title">Welcome back, <?= esc($_dashUser['name'] ?? 'Judge') ?></h2>
        <p class="ds-welcome-sub">Evaluate assigned anonymous projects with AI Jury Copilot, draft autosave, pitch timer, and top-pick shortlisting.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= base_url('judge/evaluations') ?>" class="btn btn-primary btn-sm px-3"><i class="bi bi-clipboard2-check me-1"></i> Open Evaluation Queue</a>
    </div>
</div>

<div class="alert alert-info border-0 shadow-sm mb-4">
    <i class="bi bi-shield-lock-fill me-2"></i>
    <strong>Anonymous Evaluation Mode Active:</strong> Participant names, team names, colleges, and contact details are strictly hidden from judge dashboards and API responses to ensure zero evaluation bias.
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="ds-stat-card">
            <div class="text-muted small fw-semibold">Assigned Events</div>
            <div class="h2 fw-bold mt-1 mb-0 tabular-nums text-primary"><?= (int) $eventCount ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="ds-stat-card">
            <div class="text-muted small fw-semibold">Pending / Drafts</div>
            <div class="h2 fw-bold mt-1 mb-0 tabular-nums text-warning"><?= (int) $pendingCount ?></div>
            <div class="small text-muted mt-1"><?= (int) ($draftCount ?? 0) ?> saved in progress</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="ds-stat-card">
            <div class="text-muted small fw-semibold">Completed &amp; Locked</div>
            <div class="h2 fw-bold mt-1 mb-0 tabular-nums text-success"><?= (int) $completedCount ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="ds-stat-card">
            <div class="text-muted small fw-semibold">Starred Top Picks</div>
            <div class="h2 fw-bold mt-1 mb-0 tabular-nums text-purple"><?= (int) ($shortlistedCount ?? 0) ?></div>
        </div>
    </div>
</div>

<div class="ds-card p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="fw-bold mb-0">Assigned Anonymous Projects</h5>
        <a href="<?= base_url('judge/evaluations') ?>" class="btn btn-sm btn-primary">Filter &amp; Manage Queue</a>
    </div>
    <div class="table-responsive">
        <table class="table table-ds align-middle">
            <thead>
                <tr>
                    <th>Anonymous ID</th>
                    <th>Event &amp; Round</th>
                    <th>Project Title</th>
                    <th>Shortlist / Award</th>
                    <th>Deadline</th>
                    <th>Status</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($assignments)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No projects assigned to you yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($assignments as $a): ?>
                        <tr>
                            <td><span class="badge bg-dark font-monospace"><?= esc($a['anonymous_eval_code']) ?></span></td>
                            <td class="small"><strong><?= esc($a['event_title']) ?></strong><div class="text-muted"><?= esc($a['round_name']) ?></div></td>
                            <td class="fw-semibold">
                                <?= esc($a['project_title']) ?>
                                <?php if ($a['total_score'] !== null): ?>
                                    <div class="small text-muted">Score: <strong><?= esc($a['total_score']) ?></strong> / <?= esc($a['max_marks']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <?php if ((int) ($a['is_shortlisted'] ?? 0) === 1): ?>
                                    <span class="badge bg-warning text-dark"><i class="bi bi-star-fill me-1"></i>Top Pick</span>
                                <?php endif; ?>
                                <?php if (! empty($a['nomination_tag'])): ?>
                                    <span class="badge bg-purple-soft text-purple"><?= esc($a['nomination_tag']) ?></span>
                                <?php endif; ?>
                                <?php if ((int) ($a['is_shortlisted'] ?? 0) === 0 && empty($a['nomination_tag'])): ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="small text-muted"><?= $a['round_deadline'] ? date('d M Y H:i', strtotime($a['round_deadline'])) : '—' ?></td>
                            <td><?= status_badge($a['assignment_status']) ?></td>
                            <td class="text-end">
                                <a href="<?= base_url('judge/evaluate/' . $a['id']) ?>" class="btn btn-sm <?= $a['assignment_status'] === 'submitted' ? 'btn-outline-secondary' : 'btn-primary' ?>">
                                    <?php
                                    if ($a['assignment_status'] === 'submitted') {
                                        echo 'View Locked';
                                    } elseif ($a['assignment_status'] === 'recused') {
                                        echo 'Recused';
                                    } elseif ($a['assignment_status'] === 'in_progress') {
                                        echo 'Resume Draft';
                                    } else {
                                        echo 'Evaluate';
                                    }
                                    ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
