<div class="row g-4">
    <div class="col-lg-4">
        <div class="ds-card p-4">
            <h5 class="fw-bold mb-3">Add Chatbot FAQ</h5>
            <form action="<?= base_url('chatbot/faqs/store') ?>" method="post">
                <?= csrf_field() ?>
                <div class="mb-2"><label class="form-label small fw-semibold">Category</label><input type="text" name="category" class="form-control form-control-sm" placeholder="Registration, Evaluation, Pass..."></div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Target Role</label>
                    <select name="role_scope" class="form-select form-select-sm">
                        <option value="all">All Users</option>
                        <option value="student">Students</option>
                        <option value="judge">Judges</option>
                        <option value="teacher">Teachers</option>
                        <option value="college_president">College President</option>
                        <option value="super_admin">Super Admin</option>
                    </select>
                </div>
                <div class="mb-2"><label class="form-label small fw-semibold">Question *</label><input type="text" name="question" class="form-control form-control-sm" required></div>
                <div class="mb-2"><label class="form-label small fw-semibold">Matching Keywords (comma-separated)</label><input type="text" name="keywords" class="form-control form-control-sm" placeholder="pass,qr,download,entry"></div>
                <div class="mb-3"><label class="form-label small fw-semibold">Bot Answer *</label><textarea name="answer" class="form-control form-control-sm" rows="4" required></textarea></div>
                <button type="submit" class="btn btn-primary w-100">Add FAQ Entry</button>
            </form>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="ds-card p-4">
            <h5 class="fw-bold mb-3">Configured Chatbot FAQs (<?= count($faqs) ?>)</h5>
            <div class="table-responsive">
                <table class="table table-ds table-sm">
                    <thead><tr><th>Role / Cat</th><th>Question & Keywords</th><th>Answer</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($faqs as $f): ?>
                            <tr>
                                <td class="small">
                                    <span class="badge bg-primary-subtle text-primary"><?= esc($f['role_scope']) ?></span>
                                    <div class="text-muted mt-1"><?= esc($f['category']) ?></div>
                                </td>
                                <td class="small">
                                    <div class="fw-semibold"><?= esc($f['question']) ?></div>
                                    <div class="text-muted">Keys: <code><?= esc($f['keywords']) ?></code></div>
                                </td>
                                <td class="small text-secondary"><?= esc($f['answer']) ?></td>
                                <td class="text-end">
                                    <form action="<?= base_url('chatbot/faqs/delete/' . $f['id']) ?>" method="post">
                                        <?= csrf_field() ?>
                                        <button class="btn btn-sm btn-outline-danger" data-confirm="Delete this FAQ?"><i class="bi bi-trash"></i></button>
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
