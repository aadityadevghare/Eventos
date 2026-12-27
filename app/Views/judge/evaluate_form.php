<?php
$totalMaxMarks = 0.0;
foreach ($criteria as $cr) {
    $totalMaxMarks += (float) $cr['max_marks'];
}
$isStarred = (int) ($assignment['is_shortlisted'] ?? 0) === 1;
?>
<div class="row g-4">
    <!-- ===================================================================== -->
    <!-- LEFT COLUMN: BLIND PROJECT BRIEF, LAB DESK, PITCH TIMER & AI COPILOT  -->
    <!-- ===================================================================== -->
    <div class="col-lg-5">
        <div class="ds-card p-4 mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-dark font-monospace fs-6"><?= esc($assignment['anonymous_eval_code']) ?></span>
                    <?= status_badge($isLocked && ! $isRecused ? 'locked' : $assignment['assignment_status']) ?>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" id="btnTopStarToggle" class="btn btn-sm <?= $isStarred ? 'btn-warning text-dark' : 'btn-outline-secondary' ?>">
                        <i class="bi <?= $isStarred ? 'bi-star-fill' : 'bi-star' ?> me-1"></i><span><?= $isStarred ? 'Starred' : 'Shortlist' ?></span>
                    </button>
                    <?php if (! $isLocked): ?>
                        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#recuseModal" title="Flag conflict of interest and recuse blindly">
                            <i class="bi bi-flag me-1"></i>Recuse
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <h4 class="fw-bold mt-2"><?= esc($assignment['project_title']) ?></h4>
            <p class="small text-muted mb-3">Participant, team, and college identities are strictly hidden for unbiased blind judging.</p>

            <?php if (! empty($labLocations)): ?>
                <div class="p-2 px-3 rounded-3 bg-primary-subtle border border-primary-subtle small mb-3">
                    <div class="fw-bold text-primary mb-1"><i class="bi bi-geo-alt-fill me-1"></i>Anonymized Demo Lab Booth</div>
                    <?php foreach ($labLocations as $loc): ?>
                        <div>
                            <strong><?= esc($loc['lab_name']) ?></strong> (<?= esc($loc['room_code']) ?><?= ! empty($loc['floor']) ? ', ' . esc($loc['floor']) : '' ?>)
                            &middot; Seat <code><?= esc($loc['seat_label']) ?></code> (<code><?= esc($loc['system_code']) ?></code>)
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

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

            <?php
            $demoVideos = array_values(array_filter($files ?? [], static fn ($f) => ($f['file_type'] ?? '') === 'demo_video'));
            $docFiles   = array_values(array_filter($files ?? [], static fn ($f) => ($f['file_type'] ?? '') !== 'demo_video'));
            ?>
            <?php if ($demoVideos !== [] || ! empty($assignment['demo_video_url'])): ?>
                <div class="p-3 rounded-3 bg-light border small mb-3">
                    <div class="fw-bold mb-2"><i class="bi bi-camera-video-fill text-danger me-1"></i>Working Website Demo Video (Blind Review)</div>
                    <?php foreach ($demoVideos as $vf): ?>
                        <video controls preload="metadata" class="w-100 rounded border bg-dark mb-1" style="max-height:240px;">
                            <source src="<?= base_url('judge/evaluate/' . (int) $assignment['id'] . '/video/' . (int) $vf['id']) ?>" type="<?= esc($vf['mime_type'] ?? 'video/webm') ?>">
                        </video>
                        <div class="text-muted mb-1">Recorded Demo v<?= (int) $vf['version_number'] ?> (<?= number_format(((int) ($vf['file_size'] ?? 0)) / 1048576, 2) ?> MB)</div>
                    <?php endforeach; ?>
                    <?php if (! empty($assignment['demo_video_url'])): ?>
                        <div class="mt-1"><a href="<?= esc($assignment['demo_video_url']) ?>" target="_blank" rel="noopener"><i class="bi bi-play-btn me-1"></i>Watch Hosted Website Demo</a></div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if ($docFiles !== []): ?>
                <div>
                    <h6 class="fw-bold small text-uppercase text-muted">Permitted Project Documents (Anonymized)</h6>
                    <?php foreach ($docFiles as $f): ?>
                        <a href="<?= base_url('judge/evaluate/' . $assignment['id'] . '/file/' . $f['id']) ?>" class="btn btn-sm btn-outline-primary me-1 mb-1">
                            <i class="bi bi-file-earmark-arrow-down me-1"></i><?= esc(ucfirst($f['file_type'])) ?> v<?= (int) $f['version_number'] ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- LIVE PITCH & Q&A TIMER -->
        <div class="ds-card p-4 mb-4">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-bold mb-0"><i class="bi bi-stopwatch-fill text-primary me-2"></i>Live Pitch &amp; Q&amp;A Timer</h6>
                <span id="timerPhaseBadge" class="badge bg-primary-subtle text-primary">Ready</span>
            </div>
            <div class="text-center py-2">
                <div id="pitchTimerDisplay" class="display-6 fw-bold font-monospace tabular-nums mb-2">05:00</div>
                <div class="btn-group btn-group-sm mb-2">
                    <button type="button" class="btn btn-outline-secondary timer-preset-btn" data-sec="180" data-label="3m Pitch">3m Pitch</button>
                    <button type="button" class="btn btn-outline-secondary timer-preset-btn active" data-sec="300" data-label="5m Pitch">5m Pitch</button>
                    <button type="button" class="btn btn-outline-secondary timer-preset-btn" data-sec="120" data-label="2m Q&amp;A">2m Q&amp;A</button>
                </div>
                <div class="d-flex justify-content-center gap-2 mt-1">
                    <button type="button" id="btnTimerStart" class="btn btn-sm btn-primary px-3"><i class="bi bi-play-fill"></i> Start</button>
                    <button type="button" id="btnTimerPause" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pause-fill"></i> Pause</button>
                    <button type="button" id="btnTimerReset" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-counterclockwise"></i> Reset</button>
                </div>
            </div>
        </div>

        <!-- BLIND AI JURY COPILOT -->
        <div class="ds-card p-4 border-primary-subtle">
            <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                <div>
                    <h6 class="fw-bold mb-0"><i class="bi bi-stars text-primary me-1"></i>AI Jury Copilot (Blind)</h6>
                    <div class="text-muted" style="font-size:0.74rem;">Gemini technical review &amp; rubric hints without identities</div>
                </div>
                <button type="button" id="btnRunCopilot" class="btn btn-sm btn-primary">
                    <i class="bi bi-magic me-1"></i><?= $copilotData ? 'Refresh AI' : 'Analyze Project' ?>
                </button>
            </div>
            <div id="copilotStatusMsg" class="small text-muted mb-2">
                <?php if ($copilotData && ! empty($assignment['ai_generated_at'])): ?>
                    Last analyzed: <?= format_ist($assignment['ai_generated_at'], 'd M Y, h:i A') ?> (<?= esc($copilotData['generated_with'] ?? 'Gemini') ?>)
                <?php else: ?>
                    Click <strong>Analyze Project</strong> to generate an anonymized summary, technical risk audit, Q&amp;A questions, and rubric score ranges.
                <?php endif; ?>
            </div>
            <div id="copilotOutputBox" class="<?= $copilotData ? '' : 'd-none' ?> small"></div>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- RIGHT COLUMN: LIVE SCOREBOARD, INTERACTIVE SLIDERS & EVALUATION FORM  -->
    <!-- ===================================================================== -->
    <div class="col-lg-7">
        <div class="ds-card p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h5 class="fw-bold mb-0">Interactive Rubric Evaluation</h5>
                    <?php if (! empty($assignment['draft_saved_at']) && ! $isLocked): ?>
                        <div class="small text-muted">Last draft saved: <?= format_ist($assignment['draft_saved_at'], 'd M Y, h:i A') ?></div>
                    <?php endif; ?>
                </div>
                <?php if ($isRecused): ?>
                    <span class="badge bg-danger"><i class="bi bi-flag-fill me-1"></i>Recused: <?= esc($assignment['recusal_reason'] ?? 'COI') ?></span>
                <?php elseif ($isLocked): ?>
                    <span class="badge bg-dark"><i class="bi bi-lock-fill me-1"></i>Evaluation Locked</span>
                <?php endif; ?>
            </div>

            <!-- Live Score Summary Banner -->
            <div class="p-3 rounded-3 border bg-light mb-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <div>
                        <span class="small text-muted d-block">Live Calculated Score</span>
                        <span class="h4 fw-bold tabular-nums mb-0" id="liveTotalScoreText">0.0</span>
                        <span class="text-muted small">/ <?= number_format($totalMaxMarks, 1) ?> pts (<strong id="livePctText">0%</strong>)</span>
                    </div>
                    <div class="text-end">
                        <span class="badge bg-primary-subtle text-primary" id="liveCriteriaCountText">0 / <?= count($criteria) ?> scored</span>
                    </div>
                </div>
                <div class="progress" style="height:8px;">
                    <div id="liveScoreProgress" class="progress-bar bg-primary" style="width:0%;"></div>
                </div>
            </div>

            <form action="<?= base_url('judge/evaluate/' . $assignment['id']) ?>" method="post" id="judgeEvalForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action_mode" id="evalActionMode" value="lock">

                <?php foreach ($criteria as $c): ?>
                    <?php
                    $cid = (int) $c['id'];
                    $max = (float) $c['max_marks'];
                    $old = $existingScores[$cid] ?? null;
                    $val = $old['marks_awarded'] ?? '';
                    ?>
                    <div class="border rounded-3 p-3 mb-3 rubric-card" data-criterion-id="<?= $cid ?>" data-max="<?= $max ?>">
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

                        <div class="ai-criterion-hint small text-purple mt-1 mb-2 d-none" data-hint-cid="<?= $cid ?>"></div>

                        <?php if (! $isLocked): ?>
                            <div class="d-flex flex-wrap align-items-center gap-2 mt-2 mb-2">
                                <input type="range"
                                       class="form-range flex-grow-1 crit-slider"
                                       min="0"
                                       max="<?= esc($max) ?>"
                                       step="0.5"
                                       value="<?= $val !== '' ? esc($val) : 0 ?>"
                                       data-cid="<?= $cid ?>">
                                <div class="btn-group btn-group-sm">
                                    <?php foreach ([['25%', 0.25], ['50%', 0.5], ['75%', 0.75], ['100%', 1.0]] as [$lbl, $ratio]): ?>
                                        <button type="button"
                                                class="btn btn-outline-secondary crit-tier-btn"
                                                data-cid="<?= $cid ?>"
                                                data-val="<?= round($max * $ratio * 2) / 2 ?>"><?= $lbl ?></button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="row g-2">
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Marks Awarded *</label>
                                <input type="number" step="0.5" min="0" max="<?= esc($c['max_marks']) ?>"
                                       name="marks[<?= $cid ?>]"
                                       id="markInput_<?= $cid ?>"
                                       class="form-control form-control-sm crit-number-input"
                                       data-cid="<?= $cid ?>"
                                       value="<?= esc($val) ?>"
                                       <?= $isLocked ? 'disabled' : '' ?>>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label small fw-semibold">Criterion Remarks</label>
                                <input type="text" name="remarks[<?= $cid ?>]" class="form-control form-control-sm"
                                       value="<?= esc($old['remarks'] ?? '') ?>" <?= $isLocked ? 'disabled' : '' ?>>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>

                <!-- Bookmarking & Special Category Nominations -->
                <div class="border rounded-3 p-3 mb-3 bg-light">
                    <div class="row g-3 align-items-center">
                        <div class="col-md-5">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_shortlisted" value="1" id="chkFormShortlist"
                                       <?= $isStarred ? 'checked' : '' ?> <?= $isLocked ? 'disabled' : '' ?>>
                                <label class="form-check-label small fw-bold" for="chkFormShortlist">
                                    <i class="bi bi-star-fill text-warning me-1"></i>Star as Top Pick / Shortlist
                                </label>
                            </div>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold mb-1">Special Category Nomination (Optional)</label>
                            <select name="nomination_tag" id="nominationSelect" class="form-select form-select-sm" <?= $isLocked ? 'disabled' : '' ?>>
                                <option value="">None</option>
                                <?php foreach ($nominationOptions as $opt): ?>
                                    <option value="<?= esc($opt) ?>" <?= ($assignment['nomination_tag'] ?? '') === $opt ? 'selected' : '' ?>><?= esc($opt) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Strengths</label>
                        <textarea name="strengths" class="form-control form-control-sm" rows="2" <?= $isLocked ? 'disabled' : '' ?>><?= esc($feedback['strengths'] ?? '') ?></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Areas for Improvement</label>
                        <textarea name="improvements" class="form-control form-control-sm" rows="2" <?= $isLocked ? 'disabled' : '' ?>><?= esc($feedback['improvements'] ?? '') ?></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Suggestions for Next Round</label>
                        <textarea name="suggestions" class="form-control form-control-sm" rows="2" <?= $isLocked ? 'disabled' : '' ?>><?= esc($feedback['suggestions'] ?? '') ?></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Live Demo / Pitch Notes</label>
                        <textarea name="pitch_notes" class="form-control form-control-sm" rows="2" placeholder="Observations during team pitch &amp; Q&amp;A..." <?= $isLocked ? 'disabled' : '' ?>><?= esc($assignment['pitch_notes'] ?? '') ?></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Overall Jury Feedback</label>
                        <textarea name="overall_feedback" class="form-control form-control-sm" rows="2" <?= $isLocked ? 'disabled' : '' ?>><?= esc($feedback['overall_feedback'] ?? '') ?></textarea>
                    </div>
                </div>

                <?php if (! $isLocked): ?>
                    <div class="alert alert-warning small">
                        <i class="bi bi-exclamation-circle me-1"></i>You can <strong>Save Draft</strong> anytime while reviewing, then click <strong>Submit &amp; Lock</strong> when your scores are final.
                    </div>
                    <div class="row g-2">
                        <div class="col-sm-5">
                            <button type="submit" id="btnSaveDraft" class="btn btn-outline-primary w-100 py-2 fw-semibold">
                                <i class="bi bi-save2 me-1"></i>Save Draft
                            </button>
                        </div>
                        <div class="col-sm-7">
                            <button type="submit" id="btnSubmitLock" class="btn btn-primary w-100 py-2 fw-semibold">
                                <i class="bi bi-lock-fill me-1"></i>Submit &amp; Lock Evaluation
                            </button>
                        </div>
                    </div>
                <?php elseif ($isRecused): ?>
                    <div class="alert alert-danger small mb-0">
                        This evaluation is closed due to blind recusal (<?= esc($assignment['recusal_reason'] ?? '') ?>).
                    </div>
                <?php else: ?>
                    <div class="alert alert-dark small mb-0">
                        Submitted Total Score: <strong><?= esc($feedback['total_score'] ?? '0') ?></strong> &middot; Locked on <?= esc($feedback['submitted_at'] ?? '') ?>.
                    </div>
                <?php endif; ?>
            </form>
        </div>
    </div>
</div>

<?php if (! $isLocked): ?>
<!-- Blind Conflict-of-Interest Recusal Modal -->
<div class="modal fade" id="recuseModal" tabindex="-1">
    <div class="modal-dialog">
        <form action="<?= base_url('judge/evaluate/' . $assignment['id'] . '/recuse') ?>" method="post" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-danger"><i class="bi bi-flag-fill me-2"></i>Blind Conflict-of-Interest Recusal</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">
                    If you recognize this project, previously mentored it, or have any conflict of interest, recuse yourself below. Event coordinators will be alerted to reassign another judge.
                </p>
                <label class="form-label small fw-semibold">Reason for Recusal *</label>
                <textarea name="recusal_reason" class="form-control" rows="3" required placeholder="e.g. Mentored this solution earlier / recognized team repository"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger btn-sm">Confirm Recusal</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const baseUrl = document.querySelector('meta[name="base-url"]')?.content || '';
    const assignmentId = <?= (int) $assignment['id'] ?>;
    const totalMax = <?= json_encode($totalMaxMarks) ?>;
    const cachedCopilot = <?= json_encode($copilotData) ?>;

    // =========================================================================
    // 1. LIVE SCOREBOARD, SLIDERS & TIER QUICK-SCORING
    // =========================================================================
    const recalcLiveScore = () => {
        const inputs = [...document.querySelectorAll('.crit-number-input')];
        let sum = 0;
        let scoredCount = 0;
        inputs.forEach((inp) => {
            const raw = inp.value.trim();
            if (raw !== '') {
                const v = parseFloat(raw);
                if (!Number.isNaN(v)) {
                    sum += v;
                    scoredCount++;
                }
            }
        });
        const pct = totalMax > 0 ? Math.min(100, Math.round((sum / totalMax) * 1000) / 10) : 0;
        document.getElementById('liveTotalScoreText').textContent = sum.toFixed(1);
        document.getElementById('livePctText').textContent = pct + '%';
        document.getElementById('liveCriteriaCountText').textContent = `${scoredCount} / ${inputs.length} scored`;
        document.getElementById('liveScoreProgress').style.width = pct + '%';
    };

    document.querySelectorAll('.crit-slider').forEach((slider) => {
        slider.addEventListener('input', () => {
            const num = document.getElementById('markInput_' + slider.dataset.cid);
            if (num) num.value = slider.value;
            recalcLiveScore();
        });
    });
    document.querySelectorAll('.crit-number-input').forEach((inp) => {
        inp.addEventListener('input', () => {
            const slider = document.querySelector(`.crit-slider[data-cid="${inp.dataset.cid}"]`);
            if (slider && inp.value !== '') slider.value = inp.value;
            recalcLiveScore();
        });
    });
    document.querySelectorAll('.crit-tier-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            const cid = btn.dataset.cid;
            const num = document.getElementById('markInput_' + cid);
            const slider = document.querySelector(`.crit-slider[data-cid="${cid}"]`);
            if (num) num.value = btn.dataset.val;
            if (slider) slider.value = btn.dataset.val;
            recalcLiveScore();
        });
    });
    recalcLiveScore();

    // Draft vs Lock form submission handling
    const evalForm = document.getElementById('judgeEvalForm');
    const actionModeInput = document.getElementById('evalActionMode');
    document.getElementById('btnSaveDraft')?.addEventListener('click', () => {
        actionModeInput.value = 'draft';
        document.querySelectorAll('.crit-number-input').forEach((i) => i.removeAttribute('required'));
    });
    document.getElementById('btnSubmitLock')?.addEventListener('click', (e) => {
        actionModeInput.value = 'lock';
        const missing = [...document.querySelectorAll('.crit-number-input')].some((i) => i.value.trim() === '');
        if (missing) {
            e.preventDefault();
            alert('Please enter marks for every rubric criterion before locking (or click Save Draft instead).');
            return;
        }
        if (!confirm('Submit and permanently lock this evaluation? You will not be able to edit scores afterward.')) {
            e.preventDefault();
        }
    });

    // =========================================================================
    // 2. TOP-PICK STAR BOOKMARK AJAX TOGGLE
    // =========================================================================
    const topStarBtn = document.getElementById('btnTopStarToggle');
    topStarBtn?.addEventListener('click', async () => {
        const res = await fetch(`${baseUrl}judge/evaluate/${assignmentId}/bookmark`, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken },
        });
        const data = await res.json();
        if (data.ok) {
            const isStar = Number(data.is_shortlisted) === 1;
            topStarBtn.className = `btn btn-sm ${isStar ? 'btn-warning text-dark' : 'btn-outline-secondary'}`;
            topStarBtn.innerHTML = `<i class="bi ${isStar ? 'bi-star-fill' : 'bi-star'} me-1"></i><span>${isStar ? 'Starred' : 'Shortlist'}</span>`;
            const chk = document.getElementById('chkFormShortlist');
            if (chk) chk.checked = isStar;
        }
    });

    // =========================================================================
    // 3. LIVE PITCH & Q&A COUNTDOWN TIMER
    // =========================================================================
    let timerSeconds = 300;
    let remainingSeconds = 300;
    let timerHandle = null;
    const displayEl = document.getElementById('pitchTimerDisplay');
    const phaseEl = document.getElementById('timerPhaseBadge');

    const renderClock = () => {
        const mins = String(Math.floor(remainingSeconds / 60)).padStart(2, '0');
        const secs = String(remainingSeconds % 60).padStart(2, '0');
        displayEl.textContent = `${mins}:${secs}`;
        displayEl.classList.toggle('text-danger', remainingSeconds > 0 && remainingSeconds <= 30);
    };
    const playDoneBeep = () => {
        try {
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            const osc = ctx.createOscillator();
            osc.type = 'sine';
            osc.frequency.value = 660;
            osc.connect(ctx.destination);
            osc.start();
            osc.stop(ctx.currentTime + 0.35);
        } catch (_e) {}
    };

    document.querySelectorAll('.timer-preset-btn').forEach((b) => {
        b.addEventListener('click', () => {
            clearInterval(timerHandle);
            timerHandle = null;
            document.querySelectorAll('.timer-preset-btn').forEach((x) => x.classList.remove('active'));
            b.classList.add('active');
            timerSeconds = Number(b.dataset.sec) || 300;
            remainingSeconds = timerSeconds;
            phaseEl.textContent = b.dataset.label;
            renderClock();
        });
    });

    document.getElementById('btnTimerStart')?.addEventListener('click', () => {
        if (timerHandle) return;
        if (remainingSeconds <= 0) remainingSeconds = timerSeconds;
        phaseEl.textContent = 'Running';
        timerHandle = setInterval(() => {
            if (remainingSeconds > 0) {
                remainingSeconds--;
                renderClock();
            } else {
                clearInterval(timerHandle);
                timerHandle = null;
                phaseEl.textContent = 'Time Up!';
                playDoneBeep();
            }
        }, 1000);
    });
    document.getElementById('btnTimerPause')?.addEventListener('click', () => {
        clearInterval(timerHandle);
        timerHandle = null;
        phaseEl.textContent = 'Paused';
    });
    document.getElementById('btnTimerReset')?.addEventListener('click', () => {
        clearInterval(timerHandle);
        timerHandle = null;
        remainingSeconds = timerSeconds;
        phaseEl.textContent = 'Ready';
        renderClock();
    });

    // =========================================================================
    // 4. BLIND AI JURY COPILOT RENDERER
    // =========================================================================
    const copilotBox = document.getElementById('copilotOutputBox');
    const copilotStatus = document.getElementById('copilotStatusMsg');
    const esc = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

    const renderCopilot = (cp) => {
        if (!cp) return;
        let html = `<div class="p-3 rounded-3 bg-light border mb-2">
            <div class="fw-bold mb-1">Executive Summary</div>
            <p class="mb-2">${esc(cp.executive_summary)}</p>
            ${cp.recommended_nomination && cp.recommended_nomination !== 'None'
                ? `<div><span class="badge bg-purple-soft text-purple">AI Suggested Nomination: ${esc(cp.recommended_nomination)}</span></div>` : ''}
        </div>`;
        if (cp.key_strengths?.length) {
            html += `<div class="mb-2"><strong class="text-success">Strengths:</strong><ul class="mb-1 ps-3">${cp.key_strengths.map((x) => `<li>${esc(x)}</li>`).join('')}</ul></div>`;
        }
        if (cp.technical_risks_or_gaps?.length) {
            html += `<div class="mb-2"><strong class="text-warning">Risks / Missing Proofs:</strong><ul class="mb-1 ps-3">${cp.technical_risks_or_gaps.map((x) => `<li>${esc(x)}</li>`).join('')}</ul></div>`;
        }
        if (cp.suggested_qa_questions?.length) {
            html += `<div class="mb-1"><strong class="text-primary">Suggested Demo Q&amp;A Questions:</strong><ol class="mb-0 ps-3">${cp.suggested_qa_questions.map((x) => `<li>${esc(x)}</li>`).join('')}</ol></div>`;
        }
        copilotBox.innerHTML = html;
        copilotBox.classList.remove('d-none');

        // Show per-criterion advisory range badge inside rubric cards
        (cp.rubric_guidance || []).forEach((g) => {
            const hintEl = document.querySelector(`[data-hint-cid="${g.criterion_id}"]`);
            if (hintEl) {
                hintEl.innerHTML = `<i class="bi bi-stars me-1"></i><strong>AI Guide:</strong> ${g.suggested_min}–${g.suggested_max} pts &middot; ${esc(g.rationale)}`;
                hintEl.classList.remove('d-none');
            }
        });
    };

    if (cachedCopilot) renderCopilot(cachedCopilot);

    document.getElementById('btnRunCopilot')?.addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        btn.disabled = true;
        copilotStatus.textContent = 'Analyzing anonymous submission with AI Jury Copilot...';
        try {
            const res = await fetch(`${baseUrl}judge/evaluate/${assignmentId}/copilot`, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken },
            });
            const data = await res.json();
            if (!data.ok) {
                copilotStatus.innerHTML = `<span class="text-danger">${esc(data.error || 'AI Copilot failed.')}</span>`;
            } else {
                copilotStatus.textContent = `Updated at ${data.generated_at} (${data.copilot.generated_with})`;
                renderCopilot(data.copilot);
            }
        } catch (err) {
            copilotStatus.innerHTML = `<span class="text-danger">Network error reaching AI Copilot.</span>`;
        } finally {
            btn.disabled = false;
        }
    });
});
</script>
