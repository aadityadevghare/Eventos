<div class="row g-4">
    <div class="col-lg-5">
        <div class="ds-card p-4">
            <h5 class="fw-bold mb-3">Submit / Update Project</h5>
            <?php if (empty($registrations)): ?>
                <p class="small text-muted">Register for an event first before submitting a project.</p>
            <?php else: ?>
                <form action="<?= base_url('student/submissions/store') ?>" method="post" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Event *</label>
                        <select name="event_id" id="subEventSel" class="form-select form-select-sm" required>
                            <?php foreach ($registrations as $r): ?>
                                <option value="<?= (int) $r['event_id'] ?>"><?= esc($r['event_title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Evaluation Round *</label>
                        <select name="round_id" id="subRoundSel" class="form-select form-select-sm" required>
                            <?php foreach ($rounds as $rd): ?>
                                <?php
                                $dueStr = $rd['submission_deadline'] ? format_ist($rd['submission_deadline'], 'd M Y, h:i A') : 'Open';
                                $isPast = ! empty($rd['submission_deadline']) && strtotime((string) $rd['submission_deadline']) < time();
                                ?>
                                <option value="<?= (int) $rd['id'] ?>" data-event="<?= (int) $rd['event_id'] ?>">
                                    <?= esc($rd['event_title']) ?> — <?= esc($rd['round_name']) ?> (Due: <?= esc($dueStr) ?><?= $isPast ? ' - Closed' : '' ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2"><label class="form-label small fw-semibold">Project Title *</label><input type="text" name="project_title" class="form-control form-control-sm" required></div>
                    <div class="mb-2"><label class="form-label small fw-semibold">Problem Statement</label><textarea name="problem_statement" class="form-control form-control-sm" rows="2"></textarea></div>
                    <div class="mb-2"><label class="form-label small fw-semibold">Proposed Solution</label><textarea name="proposed_solution" class="form-control form-control-sm" rows="2"></textarea></div>
                    <div class="mb-2"><label class="form-label small fw-semibold">Project Description *</label><textarea name="project_description" class="form-control form-control-sm" rows="3" required></textarea></div>
                    <div class="mb-2"><label class="form-label small fw-semibold">GitHub Repository URL *</label><input type="url" name="github_repo_url" class="form-control form-control-sm" placeholder="https://github.com/org/repo" required></div>
                    <div class="row g-2 mb-2">
                        <div class="col-md-6"><label class="form-label small fw-semibold">Commit Hash (SHA)</label><input type="text" name="latest_commit_hash" class="form-control form-control-sm" placeholder="Optional 40-char SHA"></div>
                        <div class="col-md-6"><label class="form-label small fw-semibold">Extra Repo / Demo Links</label><input type="text" name="extra_repo_urls" class="form-control form-control-sm" placeholder="https://..."></div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Upload Project Documentation / Deck (PDF/DOCX/PPTX/ZIP)</label>
                        <input type="file" name="documentation_file" class="form-control form-control-sm">
                    </div>
                    <div class="mb-3"><label class="form-label small fw-semibold">Version Change Notes</label><input type="text" name="change_notes" class="form-control form-control-sm" placeholder="What changed in this version?"></div>
                    <button type="submit" class="btn btn-primary w-100">Submit Project</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="ds-card p-4">
            <h5 class="fw-bold mb-3">Submission History & Versions</h5>
            <?php if (empty($submissions)): ?>
                <p class="small text-muted">No project submissions recorded yet.</p>
            <?php else: ?>
                <?php foreach ($submissions as $s): ?>
                    <div class="border rounded-3 p-3 mb-3">
                        <div class="d-flex justify-content-between align-items-start mb-1">
                            <div>
                                <h6 class="fw-bold mb-0"><?= esc($s['project_title']) ?></h6>
                                <div class="small text-muted">
                                    <code><?= esc($s['submission_code']) ?></code> &middot; <?= esc($s['event_title']) ?> &middot; <?= esc($s['round_name']) ?>
                                </div>
                            </div>
                            <div class="text-end">
                                <?= status_badge($s['status']) ?>
                                <div class="small text-muted mt-1">Version <?= (int) $s['current_version'] ?></div>
                            </div>
                        </div>
                        <div class="small mt-2">
                            <strong>Repo:</strong> <a href="<?= esc($s['github_repo_url']) ?>" target="_blank" rel="noopener"><?= esc($s['github_repo_url']) ?></a>
                            <?php if (! empty($s['latest_commit_hash'])): ?>
                                &middot; <code><?= esc(substr($s['latest_commit_hash'], 0, 10)) ?></code>
                            <?php endif; ?>
                        </div>

                        <?php $files = $filesMap[(int) $s['id']] ?? []; ?>
                        <?php if ($files !== []): ?>
                            <div class="small mt-2">
                                <strong>Files:</strong>
                                <?php foreach ($files as $f): ?>
                                    <span class="badge bg-light text-dark border me-1"><?= esc($f['original_filename']) ?> (v<?= (int) $f['version_number'] ?>)</span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <?php $vers = $versionsMap[(int) $s['id']] ?? []; ?>
                        <?php if ($vers !== []): ?>
                            <div class="mt-2 pt-2 border-top small">
                                <strong class="text-muted">Version Log:</strong>
                                <?php foreach ($vers as $v): ?>
                                    <div class="text-muted">v<?= (int) $v['version_number'] ?> &middot; <?= format_ist($v['created_at'], 'd M Y, h:i A') ?> — <?= esc($v['change_notes']) ?></div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const evSel = document.getElementById('subEventSel');
    const rdSel = document.getElementById('subRoundSel');
    if (!evSel || !rdSel) return;

    const filterRounds = () => {
        const eid = evSel.value;
        let firstVisible = null;
        [...rdSel.options].forEach((opt) => {
            const match = opt.getAttribute('data-event') === eid;
            opt.hidden = !match;
            opt.disabled = !match;
            if (match && !firstVisible) firstVisible = opt;
        });
        if (rdSel.selectedOptions[0]?.hidden && firstVisible) {
            firstVisible.selected = true;
        }
    };

    evSel.addEventListener('change', filterRounds);
    filterRounds();
});
</script>
