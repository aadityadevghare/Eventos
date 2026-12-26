<div class="ds-card p-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-0"><i class="bi bi-shield-lock text-primary me-2"></i>Anonymous Evaluation Queue</h5>
            <div class="small text-muted">Filter by status, star top picks, resume drafts, or inspect locked evaluations.</div>
        </div>
        <input type="search" id="queueSearchInput" class="form-control form-control-sm" style="max-width:260px;" placeholder="Search anonymous ID, project, or award...">
    </div>

    <div class="d-flex flex-wrap gap-2 mb-3" id="queueFilterPills">
        <button type="button" class="btn btn-sm btn-primary queue-filter-btn" data-filter="all">All (<?= count($assignments) ?>)</button>
        <button type="button" class="btn btn-sm btn-outline-secondary queue-filter-btn" data-filter="pending">Pending</button>
        <button type="button" class="btn btn-sm btn-outline-secondary queue-filter-btn" data-filter="in_progress">Drafts</button>
        <button type="button" class="btn btn-sm btn-outline-secondary queue-filter-btn" data-filter="submitted">Locked</button>
        <button type="button" class="btn btn-sm btn-outline-secondary queue-filter-btn" data-filter="starred"><i class="bi bi-star-fill text-warning me-1"></i>Starred Top Picks</button>
        <button type="button" class="btn btn-sm btn-outline-secondary queue-filter-btn" data-filter="recused">Recused</button>
    </div>

    <div class="table-responsive">
        <table id="judgeQueueTable" class="table table-ds align-middle">
            <thead>
                <tr>
                    <th style="width:42px;">Pick</th>
                    <th>Anonymous ID</th>
                    <th>Event &amp; Round</th>
                    <th>Project Title</th>
                    <th>Nomination</th>
                    <th>Status</th>
                    <th>Score</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($assignments)): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">No projects assigned to your evaluation panel yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($assignments as $a): ?>
                        <?php
                        $starred = (int) ($a['is_shortlisted'] ?? 0) === 1;
                        $st      = (string) $a['assignment_status'];
                        ?>
                        <tr class="queue-row"
                            data-status="<?= esc($st) ?>"
                            data-starred="<?= $starred ? '1' : '0' ?>">
                            <td>
                                <button type="button"
                                        class="btn btn-sm btn-link p-0 bookmark-toggle-btn"
                                        data-id="<?= (int) $a['id'] ?>"
                                        title="Toggle Top Pick">
                                    <i class="bi <?= $starred ? 'bi-star-fill text-warning' : 'bi-star text-muted' ?> fs-5"></i>
                                </button>
                            </td>
                            <td><span class="badge bg-dark font-monospace"><?= esc($a['anonymous_eval_code']) ?></span></td>
                            <td class="small"><strong><?= esc($a['event_title']) ?></strong><div class="text-muted"><?= esc($a['round_name']) ?></div></td>
                            <td class="fw-semibold">
                                <?= esc($a['project_title']) ?>
                                <?php if (! empty($a['draft_saved_at']) && $st === 'in_progress'): ?>
                                    <div class="text-muted" style="font-size:0.72rem;">Draft saved: <?= format_ist($a['draft_saved_at'], 'd M Y, h:i A') ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <?= ! empty($a['nomination_tag']) ? '<span class="badge bg-purple-soft text-purple">' . esc($a['nomination_tag']) . '</span>' : '<span class="text-muted">—</span>' ?>
                            </td>
                            <td><?= status_badge($st) ?></td>
                            <td class="fw-bold tabular-nums"><?= $a['total_score'] !== null ? esc($a['total_score']) . ' / ' . esc($a['max_marks']) : '—' ?></td>
                            <td class="text-end">
                                <a href="<?= base_url('judge/evaluate/' . $a['id']) ?>" class="btn btn-sm <?= $st === 'submitted' ? 'btn-outline-secondary' : 'btn-primary' ?>">
                                    <?php
                                    if ($st === 'submitted') {
                                        echo 'Inspect Locked';
                                    } elseif ($st === 'recused') {
                                        echo 'Recused';
                                    } elseif ($st === 'in_progress') {
                                        echo 'Resume Draft';
                                    } else {
                                        echo 'Score Project';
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

<script>
document.addEventListener('DOMContentLoaded', () => {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const baseUrl = document.querySelector('meta[name="base-url"]')?.content || '';
    let activeFilter = 'all';

    const applyFilters = () => {
        const q = (document.getElementById('queueSearchInput')?.value || '').toLowerCase().trim();
        document.querySelectorAll('.queue-row').forEach((row) => {
            const st = row.dataset.status;
            const starred = row.dataset.starred === '1';
            let ok = true;
            if (activeFilter === 'pending') ok = (st === 'assigned' || st === 'reopened');
            else if (activeFilter === 'in_progress') ok = (st === 'in_progress');
            else if (activeFilter === 'submitted') ok = (st === 'submitted');
            else if (activeFilter === 'starred') ok = starred;
            else if (activeFilter === 'recused') ok = (st === 'recused');

            if (ok && q) {
                ok = row.textContent.toLowerCase().includes(q);
            }
            row.style.display = ok ? '' : 'none';
        });
    };

    document.querySelectorAll('.queue-filter-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            activeFilter = btn.dataset.filter;
            document.querySelectorAll('.queue-filter-btn').forEach((b) => {
                b.classList.replace('btn-primary', 'btn-outline-secondary');
            });
            btn.classList.replace('btn-outline-secondary', 'btn-primary');
            applyFilters();
        });
    });

    document.getElementById('queueSearchInput')?.addEventListener('input', applyFilters);

    document.querySelectorAll('.bookmark-toggle-btn').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const id = btn.dataset.id;
            const res = await fetch(`${baseUrl}judge/evaluate/${id}/bookmark`, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken,
                },
            });
            const data = await res.json();
            if (data.ok) {
                const row = btn.closest('.queue-row');
                const icon = btn.querySelector('i');
                const isStar = Number(data.is_shortlisted) === 1;
                row.dataset.starred = isStar ? '1' : '0';
                icon.className = `bi ${isStar ? 'bi-star-fill text-warning' : 'bi-star text-muted'} fs-5`;
                applyFilters();
            }
        });
    });
});
</script>
