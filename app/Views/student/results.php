<?php if (empty($registrations)): ?>
    <div class="ds-card p-5 text-center text-muted">You are not registered in any events yet.</div>
<?php else: ?>
    <?php foreach ($registrations as $reg): ?>
        <?php $evId = (int) $reg['event_id']; ?>
        <div class="ds-card p-4 mb-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0"><?= esc($reg['event_title']) ?></h5>
                <?= status_badge($reg['event_status']) ?>
            </div>

            <?php if (empty($publishedMap[$evId])): ?>
                <div class="alert alert-light border small mb-0">
                    <i class="bi bi-hourglass-split me-2"></i>Results and marks have not been revealed by the organizers yet. Check back after final evaluation!
                </div>
            <?php else: ?>
                <?php if (! empty($myMarksMap[$evId])): ?>
                    <h6 class="fw-bold small text-uppercase text-muted mb-2">Your Detailed Parameter Marks & Judge Feedback</h6>
                    <div class="row g-3 mb-4">
                        <?php foreach ($myMarksMap[$evId] as $mm): ?>
                            <div class="col-md-6">
                                <div class="border rounded-3 p-3 h-100">
                                    <div class="fw-bold"><?= esc($mm['round_name']) ?></div>
                                    <div class="small text-muted mb-2"><?= esc($mm['project_title']) ?></div>
                                    <ul class="list-group list-group-flush small mb-2">
                                        <?php foreach ($mm['criteria'] as $cr): ?>
                                            <li class="list-group-item px-0 d-flex justify-content-between">
                                                <span><?= esc($cr['criterion_name']) ?></span>
                                                <strong><?= number_format((float) $cr['avg_marks'], 2) ?> / <?= esc($cr['max_marks']) ?></strong>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                    <?php foreach ($mm['feedbacks'] as $fb): ?>
                                        <div class="bg-light p-2 rounded small mt-1">
                                            <strong>Suggestions:</strong> <?= esc($fb['suggestions'] ?: $fb['overall_feedback']) ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <h6 class="fw-bold small text-uppercase text-muted mb-2">Official Leaderboard</h6>
                <div class="table-responsive">
                    <table class="table table-ds table-sm mb-0">
                        <thead><tr><th>Rank</th><th>Project</th><th>Team / Participant</th><th>Score</th><th>%</th><th>Award</th></tr></thead>
                        <tbody>
                            <?php foreach ($publishedMap[$evId] as $pr): ?>
                                <tr>
                                    <td><span class="badge bg-<?= $pr['final_rank'] <= 3 ? 'warning text-dark' : 'light text-dark border' ?>">#<?= (int) $pr['final_rank'] ?></span></td>
                                    <td class="fw-semibold small"><?= esc($pr['project_title']) ?></td>
                                    <td class="small"><?= esc($pr['team_name'] ?? $pr['participant_name']) ?></td>
                                    <td class="fw-bold small"><?= esc($pr['final_score']) ?></td>
                                    <td class="small"><?= esc($pr['percentage']) ?>%</td>
                                    <td><span class="badge bg-primary-subtle text-primary"><?= esc(ucfirst($pr['award_category'])) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
