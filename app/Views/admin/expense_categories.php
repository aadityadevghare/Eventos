<div class="row g-4">
    <?php if (has_permission('expense_types.create')): ?>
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
    <?php endif; ?>

    <div class="<?= has_permission('expense_types.create') ? 'col-lg-8' : 'col-12' ?>">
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
                                    <?php if (has_permission('expense_types.edit')): ?>
                                        <button type="button" class="btn btn-sm btn-outline-primary edit-expense-cat-btn"
                                                data-bs-toggle="modal" data-bs-target="#editExpenseCatModal"
                                                data-id="<?= (int) $cat['id'] ?>"
                                                data-name="<?= esc($cat['name']) ?>"
                                                data-description="<?= esc($cat['description'] ?? '') ?>"
                                                data-active="<?= (int) $cat['is_active'] ?>"
                                                title="Edit Expense Category">
                                            <i class="bi bi-pencil"></i> Edit
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Edit Expense Category Modal -->
<div class="modal fade" id="editExpenseCatModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="editExpenseCatForm" method="post" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Edit Expense Category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Category Name *</label>
                    <input type="text" name="name" id="editExpCatName" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Description</label>
                    <textarea name="description" id="editExpCatDesc" class="form-control" rows="3"></textarea>
                </div>
                <div class="mb-0">
                    <label class="form-label small fw-semibold">Status</label>
                    <select name="is_active" id="editExpCatActive" class="form-select">
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script>
document.querySelectorAll('.edit-expense-cat-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
        const id = btn.dataset.id;
        document.getElementById('editExpenseCatForm').action = '<?= base_url('admin/expense-categories/update/') ?>' + id;
        document.getElementById('editExpCatName').value = btn.dataset.name || '';
        document.getElementById('editExpCatDesc').value = btn.dataset.description || '';
        document.getElementById('editExpCatActive').value = btn.dataset.active === '1' ? '1' : '0';
    });
});
</script>
