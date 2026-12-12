<div class="row g-4">
    <div class="col-lg-5">
        <div class="ds-card p-4 mb-4">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="badge bg-dark font-monospace fs-6"><?= esc($assignment['anonymous_eval_code']) ?></span>
                <?= status_badge($isLocked ? 'locked' : $assignment['assignment_status']) ?>
            </div>
            <h4 class="fw-bold mt-2"><?= esc($assignment['project_title']) ?></h4>
            <p class="small text-muted mb-3">Participant, team, and college identities are hidden for unbiased blind judging.</p>

            <div class="mb-3">
                <h6 class="fw-bold small text-uppercase text-muted">Project Description</h6>
                <p class="small"><?= nl2br(esc($assignment['project_description'])) ?></p>
            </div>
            <?php if (! empty($assignment['problem_statement'])): ?>
                <div class="mb-3">
                    <h6 class="fw-bold small text-uppercase text-muted">Problem Statement</h6>
                    <p class="small"><?= nl2br(esc($assignment['problem_statement'])) ?></p>
                </div>
            <?php endif; ?>
            <?php if (! empty($assignment['proposed_solution'])): ?>
                <div class="mb-3">
                    <h6 class="fw-bold small text-uppercase text-muted">Proposed Solution</h6>
                    <p class="small"><?= nl2br(esc($assignment['proposed_solution'])) ?></p>
                </div>
            <?php endif; ?>

            <div class="p-3 rounded-3 bg-light border small mb-3">
                <div class="fw-semibold mb-1"><i class="bi bi-git me-1"></i> Repository Links</div>
                <a href="<?= esc($assignment['github_repo_url']) ?>" target="_blank" rel="noopener" class="text-break"><?= esc($assignment['github_repo_url']) ?></a>
                <?php if (! empty($assignment['extra_repo_urls'])): ?>
                    <div class="mt-1 text-muted text-break"><?= esc($assignment['extra_repo_urls']) ?></div>
                <?php endif; ?>
            </div>

            <?php if (! empty($files)): ?>
                <div>
                    <h6 class="fw-bold small text-uppercase text-muted">Permitted Project Documents (Anonymized)</h6>
                    <?php foreach ($files as $f): ?>
                        <a href="<?= base_url('judge/evaluate/' . $assignment['id'] . '/file/' . $f['id']) ?>" class="btn btn-sm btn-outline-primary me-1 mb-1">
                            <i class="bi bi-file-earmark-arrow-down me-1"></i><?= esc(ucfirst($f['file_type'])) ?> v<?= (int) $f['version_number'] ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="ds-card p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0">Standardized Rubric Evaluation</h5>
                <?php if ($isLocked): ?>
                    <span class="badge bg-dark"><i class="bi bi-lock-fill me-1"></i>Evaluation Locked</span>
                <?php endif; ?>
            </div>

            <form action="<?= base_url('judge/evaluate/' . $assignment['id']) ?>" method="post">
                <?= csrf_field() ?>
                <?php foreach ($criteria as $c): ?>
                    <?php
                    $cid = (int) $c['id'];
                    $old = $existingScores[$cid] ?? null;
                    ?>
                    <div class="border rounded-3 p-3 mb-3">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                            <div>
                                <div class="fw-bold"><?= esc($c['criterion_name']) ?></div>
                                <div class="small text-muted"><?= esc($c['description'] ?? '') ?></div>
                                <?php if (! empty($c['scoring_guideline'])): ?>
                                    <div class="small text-primary mt-1"><i class="bi bi-info-circle me-1"></i><?= esc($c['scoring_guideline']) ?></div>
                                <?php endif; ?>
                            </div>
                            <span class="badge bg-light text-dark border text-nowrap">Max: <?= esc($c['max_marks']) ?></span>
                        </div>
                        <div class="row g-2 mt-2">
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Marks Awarded *</label>
                                <input type="number" step="0.5" min="0" max="<?= esc($c['max_marks']) ?>" name="marks[<?= $cid ?>]"
                                       class="form-control form-control-sm" value="<?= esc($old['marks_awarded'] ?? '') ?>"
                                       <?= $isLocked ? 'disabled' : 'required' ?>>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label small fw-semibold">Criterion Remarks</label>
                                <input type="text" name="remarks[<?= $cid ?>]" class="form-control form-control-sm"
                                       value="<?= esc($old['remarks'] ?? '') ?>" <?= $isLocked ? 'disabled' : '' ?>>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Strengths</label>
                        <textarea name="strengths" class="form-control form-control-sm" rows="2" <?= $isLocked ? 'disabled' : '' ?>><?= esc($feedback['strengths'] ?? '') ?></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Areas for Improvement</label>
                        <textarea name="improvements" class="form-control form-control-sm" rows="2" <?= $isLocked ? 'disabled' : '' ?>><?= esc($feedback['improvements'] ?? '') ?></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Suggestions for Next Round / Learning</label>
                        <textarea name="suggestions" class="form-control form-control-sm" rows="2" <?= $isLocked ? 'disabled' : '' ?>><?= esc($feedback['suggestions'] ?? '') ?></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Overall Jury Feedback</label>
                        <textarea name="overall_feedback" class="form-control form-control-sm" rows="2" <?= $isLocked ? 'disabled' : '' ?>><?= esc($feedback['overall_feedback'] ?? '') ?></textarea>
                    </div>
                </div>

                <?php if (! $isLocked): ?>
                    <div class="alert alert-warning small">
                        <i class="bi bi-exclamation-circle me-1"></i>Submitting locks your evaluation immediately to prevent unauthorized result tampering.
                    </div>
                    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold" data-confirm="Submit and lock this evaluation? You will not be able to edit scores afterward.">
                        <i class="bi bi-lock-fill me-2"></i>Submit & Lock Evaluation
                    </button>
                <?php else: ?>
                    <div class="alert alert-dark small mb-0">
                        Submitted Total Score: <strong><?= esc($feedback['total_score'] ?? '0') ?></strong> &middot; Locked on <?= esc($feedback['submitted_at'] ?? '') ?>.
                    </div>
                <?php endif; ?>
            </form>
        </div>
    </div>
</div>
