<div class="ds-card p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="fw-bold mb-0">Notification History</h5>
        <form action="<?= base_url('notifications/mark-all-read') ?>" method="post">
            <?= csrf_field() ?>
            <button class="btn btn-sm btn-outline-primary">Mark All as Read</button>
        </form>
    </div>

    <?php if (empty($notifications)): ?>
        <p class="text-center text-muted py-4 mb-0">No notifications yet.</p>
    <?php else: ?>
        <div class="list-group list-group-flush">
            <?php foreach ($notifications as $n): ?>
                <div class="list-group-item px-2 py-3 d-flex justify-content-between align-items-start gap-3 <?= (int) $n['is_read'] === 0 ? 'bg-light rounded-2' : '' ?>">
                    <div>
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-primary-subtle text-primary"><?= esc(ucfirst($n['type'])) ?></span>
                            <strong><?= esc($n['title']) ?></strong>
                            <?php if ((int) $n['is_read'] === 0): ?>
                                <span class="badge bg-danger">New</span>
                            <?php endif; ?>
                        </div>
                        <div class="small text-secondary mt-1"><?= esc($n['message']) ?></div>
                        <div class="small text-muted mt-1"><?= esc($n['created_at']) ?></div>
                    </div>
                    <div class="d-flex gap-2">
                        <?php if (! empty($n['action_url'])): ?>
                            <a href="<?= base_url(ltrim($n['action_url'], '/')) ?>" class="btn btn-sm btn-outline-primary">Open</a>
                        <?php endif; ?>
                        <?php if ((int) $n['is_read'] === 0): ?>
                            <form action="<?= base_url('notifications/read/' . $n['id']) ?>" method="post">
                                <?= csrf_field() ?>
                                <button class="btn btn-sm btn-light border">Read</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
