<div class="row g-4">
    <div class="col-lg-4">
        <div class="ds-card p-4">
            <h5 class="fw-bold mb-3">Add Expense Category</h5>
            <form action="<?= base_url('admin/expense-categories/store') ?>" method="post">
                <?= csrf_field() ?>
                <div class="mb-3"><label class="form-label small fw-semibold">Category Name *</label><input type="text" name="name" class="form-control" placeholder="e.g. Cloud Hosting & Domains" required></div>
                <div class="mb-3"><label class="form-label small fw-semibold">Description</label><textarea name="description" class="form-control" rows="3"></textarea></div>
                <button type="submit" class="btn btn-primary w-100">Add Expense Type</button>
            </form>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="ds-card p-4">
            <h5 class="fw-bold mb-3">Platform Expense Categories (<?= count($categories) ?>)</h5>
            <div class="table-responsive">
                <table class="table table-ds">
                    <thead><tr><th>Category</th><th>Description</th><th>Entries</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                        <?php foreach ($categories as $cat): ?>
                            <tr>
                                <td class="fw-semibold"><?= esc($cat['name']) ?></td>
                                <td class="small text-muted"><?= esc($cat['description'] ?? '—') ?></td>
                                <td><span class="badge bg-light text-dark border"><?= (int) $cat['usage_count'] ?></span></td>
                                <td><?= (int) $cat['is_active'] === 1 ? status_badge('active') : status_badge('cancelled') ?></td>
                                <td>
                                    <form action="<?= base_url('admin/expense-categories/toggle/' . $cat['id']) ?>" method="post">
                                        <?= csrf_field() ?>
                                        <button class="btn btn-sm btn-outline-secondary">Toggle</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
