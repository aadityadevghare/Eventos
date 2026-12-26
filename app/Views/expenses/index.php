<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form method="get" class="d-flex gap-2">
        <select name="event_id" class="form-select form-select-sm" onchange="this.form.submit()">
            <?php foreach ($events as $ev): ?>
                <option value="<?= (int) $ev['id'] ?>" <?= $activeEventId == $ev['id'] ? 'selected' : '' ?>><?= esc($ev['title']) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
    <div class="d-flex gap-2">
        <?php if ($activeEventId > 0 && has_permission('expenses.export_pdf')): ?>
            <a href="<?= base_url('expenses/export-pdf/' . $activeEventId) ?>" class="btn btn-sm btn-outline-danger"><i class="bi bi-file-earmark-pdf me-1"></i>Download PDF Report</a>
        <?php endif; ?>
        <?php if (has_permission('expenses.create')): ?>
            <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addExpenseModal"><i class="bi bi-plus-lg me-1"></i>Add Expense</button>
        <?php endif; ?>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-4">
        <div class="ds-stat-card mb-3">
            <div class="small text-muted fw-semibold">Total Event Expenditure</div>
            <div class="h2 fw-bold text-danger mt-1 mb-0 tabular-nums"><?= format_money($totalExpenses) ?></div>
            <div class="small text-muted mt-1"><?= count($expenses) ?> recorded transactions</div>
        </div>
        <div class="ds-card p-4">
            <h6 class="fw-bold mb-3">Category Breakdown</h6>
            <?php if (empty($catSummary)): ?>
                <p class="small text-muted mb-0">No category totals yet.</p>
            <?php else: ?>
                <canvas id="expenseCatChart" height="200" class="mb-3"></canvas>
                <?php foreach ($catSummary as $cs): ?>
                    <div class="d-flex justify-content-between small border-bottom py-1">
                        <span><?= esc($cs['category_name']) ?> (<?= (int) $cs['entry_count'] ?>)</span>
                        <strong><?= format_money($cs['total_amount']) ?></strong>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="ds-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0">Expense Transaction History</h5>
                <input type="search" class="form-control form-control-sm w-auto" placeholder="Search expenses..." data-table-search="expenseTable">
            </div>
            <div class="table-responsive">
                <table id="expenseTable" class="table table-ds table-sm">
                    <thead><tr><th>Date</th><th>Title & Vendor</th><th>Category</th><th>Amount</th><th>Bill</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                        <?php if (empty($expenses)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No expenses logged for this event.</td></tr>
                        <?php else: ?>
                            <?php foreach ($expenses as $ex): ?>
                                <tr>
                                    <td class="small text-muted text-nowrap"><?= esc($ex['expense_date']) ?></td>
                                    <td class="small">
                                        <div class="fw-semibold"><?= esc($ex['title']) ?></div>
                                        <div class="text-muted"><?= esc($ex['vendor_name'] ?: $ex['description']) ?></div>
                                    </td>
                                    <td><span class="badge bg-light text-dark border"><?= esc($ex['category_name']) ?></span></td>
                                    <td class="fw-bold tabular-nums"><?= format_money($ex['amount']) ?></td>
                                    <td class="small">
                                        <?php if (! empty($ex['attachment_id'])): ?>
                                            <a href="<?= base_url('expenses/attachment/' . $ex['attachment_id']) ?>" target="_blank" class="btn btn-sm btn-outline-info"><i class="bi bi-paperclip"></i></a>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <?php if (has_permission('expenses.edit')): ?>
                                            <button type="button" class="btn btn-sm btn-outline-primary edit-exp-btn"
                                                    data-bs-toggle="modal" data-bs-target="#editExpenseModal"
                                                    data-id="<?= (int) $ex['id'] ?>"
                                                    data-cat="<?= (int) $ex['category_id'] ?>"
                                                    data-title="<?= esc($ex['title']) ?>"
                                                    data-desc="<?= esc($ex['description'] ?? '') ?>"
                                                    data-amount="<?= esc($ex['amount']) ?>"
                                                    data-date="<?= esc($ex['expense_date']) ?>"
                                                    data-vendor="<?= esc($ex['vendor_name'] ?? '') ?>"
                                                    data-mode="<?= esc($ex['payment_mode']) ?>">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                        <?php endif; ?>
                                        <?php if (has_permission('expenses.delete')): ?>
                                            <form action="<?= base_url('expenses/delete/' . $ex['id']) ?>" method="post" class="d-inline">
                                                <?= csrf_field() ?>
                                                <button class="btn btn-sm btn-outline-danger" data-confirm="Delete this expense entry?"><i class="bi bi-trash"></i></button>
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
    </div>
</div>

<!-- Add Expense Modal -->
<div class="modal fade" id="addExpenseModal" tabindex="-1">
    <div class="modal-dialog">
        <form action="<?= base_url('expenses/store') ?>" method="post" enctype="multipart/form-data" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="event_id" value="<?= $activeEventId ?>">
            <div class="modal-header"><h5 class="modal-title fw-bold">Add Event Expense</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-2">
                <div class="col-12">
                    <label class="form-label small fw-semibold">Category *</label>
                    <select name="category_id" class="form-select" required>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>"><?= esc($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12"><label class="form-label small fw-semibold">Title *</label><input type="text" name="title" class="form-control" required></div>
                <div class="col-6"><label class="form-label small fw-semibold">Amount (₹) *</label><input type="number" step="0.01" min="1" name="amount" class="form-control" required></div>
                <div class="col-6"><label class="form-label small fw-semibold">Expense Date *</label><input type="date" name="expense_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
                <div class="col-6"><label class="form-label small fw-semibold">Vendor</label><input type="text" name="vendor_name" class="form-control"></div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Payment Mode</label>
                    <select name="payment_mode" class="form-select">
                        <option value="upi">UPI</option><option value="bank_transfer">Bank Transfer</option><option value="cash">Cash</option><option value="card">Card</option>
                    </select>
                </div>
                <div class="col-12"><label class="form-label small fw-semibold">Description</label><textarea name="description" class="form-control" rows="2"></textarea></div>
                <div class="col-12"><label class="form-label small fw-semibold">Attach Bill / Receipt Photo (PNG/JPG/PDF)</label><input type="file" name="bill_file" class="form-control" accept="image/*,.pdf"></div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-primary">Save Expense</button></div>
        </form>
    </div>
</div>

<!-- Edit Expense Modal -->
<div class="modal fade" id="editExpenseModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="editExpForm" method="post" enctype="multipart/form-data" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header"><h5 class="modal-title fw-bold">Update Expense Entry</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-2">
                <div class="col-12">
                    <label class="form-label small fw-semibold">Category *</label>
                    <select name="category_id" id="editExCat" class="form-select" required>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>"><?= esc($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12"><label class="form-label small fw-semibold">Title *</label><input type="text" name="title" id="editExTitle" class="form-control" required></div>
                <div class="col-6"><label class="form-label small fw-semibold">Amount *</label><input type="number" step="0.01" min="1" name="amount" id="editExAmount" class="form-control" required></div>
                <div class="col-6"><label class="form-label small fw-semibold">Date *</label><input type="date" name="expense_date" id="editExDate" class="form-control" required></div>
                <div class="col-6"><label class="form-label small fw-semibold">Vendor</label><input type="text" name="vendor_name" id="editExVendor" class="form-control"></div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Payment Mode</label>
                    <select name="payment_mode" id="editExMode" class="form-select">
                        <option value="upi">UPI</option><option value="bank_transfer">Bank Transfer</option><option value="cash">Cash</option><option value="card">Card</option>
                    </select>
                </div>
                <div class="col-12"><label class="form-label small fw-semibold">Description</label><textarea name="description" id="editExDesc" class="form-control" rows="2"></textarea></div>
                <div class="col-12"><label class="form-label small fw-semibold">Replace / Add Bill Photo</label><input type="file" name="bill_file" class="form-control" accept="image/*,.pdf"></div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-primary">Update Expense</button></div>
        </form>
    </div>
</div>

<script>
document.querySelectorAll('.edit-exp-btn').forEach((b) => {
    b.addEventListener('click', () => {
        document.getElementById('editExpForm').action = '<?= base_url('expenses/update/') ?>' + b.dataset.id;
        document.getElementById('editExCat').value = b.dataset.cat;
        document.getElementById('editExTitle').value = b.dataset.title;
        document.getElementById('editExAmount').value = b.dataset.amount;
        document.getElementById('editExDate').value = b.dataset.date;
        document.getElementById('editExVendor').value = b.dataset.vendor;
        document.getElementById('editExMode').value = b.dataset.mode;
        document.getElementById('editExDesc').value = b.dataset.desc;
    });
});
<?php if (! empty($catSummary)): ?>
document.addEventListener('DOMContentLoaded', () => {
    const rows = <?= json_encode($catSummary) ?>;
    new Chart(document.getElementById('expenseCatChart'), {
        type: 'pie',
        data: {
            labels: rows.map(r => r.category_name),
            datasets: [{ data: rows.map(r => parseFloat(r.total_amount)), backgroundColor: ['#8B5CF6', '#A78BFA', '#D8B4FE', '#34D399', '#FBBF24', '#71717A'], borderWidth: 0 }]
        },
        options: { plugins: { legend: { position: 'bottom' } } }
    });
});
<?php endif; ?>
</script>
