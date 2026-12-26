<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form method="get" class="d-flex flex-wrap gap-2">
        <input type="search" name="q" class="form-control form-control-sm" value="<?= esc($filters['q'] ?? '') ?>" placeholder="Search title, venue, dept...">
        <select name="status" class="form-select form-select-sm w-auto">
            <option value="">All Statuses</option>
            <?php foreach (['draft', 'upcoming', 'registration_open', 'registration_closed', 'ongoing', 'evaluation', 'results_published', 'completed', 'cancelled'] as $st): ?>
                <option value="<?= $st ?>" <?= ($filters['status'] ?? '') === $st ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $st)) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="category" class="form-select form-select-sm w-auto">
            <option value="">All Categories</option>
            <?php foreach ($categories as $cat): ?>
                <option value="<?= (int) $cat['id'] ?>" <?= ($filters['category'] ?? '') == $cat['id'] ? 'selected' : '' ?>><?= esc($cat['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-sm btn-outline-primary">Filter</button>
    </form>
    <?php if (has_permission('events.create')): ?>
        <a href="<?= base_url('teacher/events/create') ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i> Create Event</a>
    <?php endif; ?>
</div>

<div class="ds-card p-4">
    <div class="table-responsive">
        <table class="table table-ds table-hover">
            <thead><tr><th>Event</th><th>College / Dept</th><th>Dates</th><th>Rounds</th><th>Participants</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                <?php if (empty($events)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No events match your filters.</td></tr>
                <?php else: ?>
                    <?php foreach ($events as $ev): ?>
                        <tr>
                            <td>
                                <div class="fw-bold"><?= esc($ev['title']) ?></div>
                                <div class="small text-muted"><?= esc($ev['category_name'] ?? ucfirst($ev['event_type'])) ?> &middot; <?= esc($ev['venue']) ?></div>
                            </td>
                            <td class="small">
                                <div><?= esc($ev['college_name'] ?? '—') ?></div>
                                <div class="text-muted"><?= esc($ev['organizing_department'] ?? '') ?></div>
                            </td>
                            <td class="small text-nowrap">
                                <div><?= date('d M Y', strtotime($ev['start_date'])) ?></div>
                                <div class="text-muted">Reg till <?= date('d M', strtotime($ev['registration_deadline'])) ?></div>
                            </td>
                            <td><span class="badge bg-light text-dark border"><?= (int) $ev['total_rounds'] ?> Rounds</span></td>
                            <td><span class="badge bg-primary-subtle text-primary"><?= (int) $ev['participant_count'] ?> / <?= (int) $ev['max_participants'] ?></span></td>
                            <td><?= status_badge($ev['status']) ?></td>
                            <td class="text-end text-nowrap">
                                <a href="<?= base_url('teacher/events/manage/' . $ev['id']) ?>" class="btn btn-sm btn-primary">Manage</a>
                                <?php if (has_permission('events.edit')): ?>
                                    <a href="<?= base_url('teacher/events/edit/' . $ev['id']) ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a>
                                <?php endif; ?>
                                <?php if (has_permission('events.delete')): ?>
                                    <form action="<?= base_url('teacher/events/delete/' . $ev['id']) ?>" method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <button class="btn btn-sm btn-outline-danger" data-confirm="Delete this event?"><i class="bi bi-trash"></i></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
