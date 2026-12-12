<div class="row g-4">
    <div class="col-lg-4">
        <div class="ds-card p-4">
            <h5 class="fw-bold mb-3">Add College / Institution</h5>
            <form action="<?= base_url('admin/colleges/store') ?>" method="post">
                <?= csrf_field() ?>
                <div class="mb-2"><label class="form-label small fw-semibold">College Name *</label><input type="text" name="name" class="form-control" required></div>
                <div class="mb-2"><label class="form-label small fw-semibold">Short Code *</label><input type="text" name="code" class="form-control" placeholder="e.g. MIT-04" required></div>
                <div class="row g-2 mb-2">
                    <div class="col-6"><label class="form-label small fw-semibold">City</label><input type="text" name="city" class="form-control"></div>
                    <div class="col-6"><label class="form-label small fw-semibold">State</label><input type="text" name="state" class="form-control"></div>
                </div>
                <div class="mb-2"><label class="form-label small fw-semibold">Contact Email</label><input type="email" name="contact_email" class="form-control"></div>
                <div class="mb-2"><label class="form-label small fw-semibold">Contact Phone</label><input type="text" name="contact_phone" class="form-control"></div>
                <div class="mb-3"><label class="form-label small fw-semibold">Website</label><input type="url" name="website" class="form-control"></div>
                <button type="submit" class="btn btn-primary w-100">Register College</button>
            </form>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="ds-card p-4">
            <h5 class="fw-bold mb-3">Registered Colleges (<?= count($colleges) ?>)</h5>
            <div class="table-responsive">
                <table class="table table-ds">
                    <thead><tr><th>Code</th><th>College</th><th>Location</th><th>Events</th><th>Users</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                        <?php foreach ($colleges as $c): ?>
                            <tr>
                                <td><code><?= esc($c['code']) ?></code></td>
                                <td class="fw-semibold"><?= esc($c['name']) ?><div class="small text-muted fw-normal"><?= esc($c['contact_email'] ?? '') ?></div></td>
                                <td class="small"><?= esc(trim(($c['city'] ?? '') . ', ' . ($c['state'] ?? ''), ', ')) ?></td>
                                <td><span class="badge bg-light text-dark border"><?= (int) $c['event_count'] ?></span></td>
                                <td><span class="badge bg-light text-dark border"><?= (int) $c['user_count'] ?></span></td>
                                <td><?= (int) $c['is_active'] === 1 ? status_badge('active') : status_badge('cancelled') ?></td>
                                <td>
                                    <form action="<?= base_url('admin/colleges/toggle/' . $c['id']) ?>" method="post">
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
