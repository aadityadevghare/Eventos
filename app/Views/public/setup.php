<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="ds-card p-4 p-md-5">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h2 class="h4 fw-bold mb-1">Drishya EventOS — XAMPP & PHP Setup</h2>
                        <p class="text-muted small mb-0">Live environment diagnostics and one-click database migration & seeding</p>
                    </div>
                    <span class="badge bg-primary-subtle text-primary">PHP <?= esc($status['php_version']) ?></span>
                </div>

                <div class="list-group mb-4">
                    <div class="list-group-item d-flex justify-content-between align-items-center">
                        <span>PHP Extensions (<code>mysqli</code>, <code>gd</code>) & Writable Directories</span>
                        <?php if ($status['mysqli_ok'] && $status['gd_ok'] && $status['writable_ok']): ?>
                            <span class="badge bg-success">Ready</span>
                        <?php else: ?>
                            <span class="badge bg-danger">Check Permissions / Extensions</span>
                        <?php endif; ?>
                    </div>
                    <div class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <span>XAMPP MySQL Server (<code><?= esc($status['host'] . ':' . $status['port']) ?></code>)</span>
                            <?php if (! $status['mysql_up']): ?>
                                <div class="small text-danger mt-1">
                                    <?= esc($status['mysql_error']) ?> — Open <strong>XAMPP Manager</strong> and click <strong>Start</strong> on <strong>MySQL Database</strong>, then refresh this page.
                                </div>
                            <?php endif; ?>
                        </div>
                        <span class="badge bg-<?= $status['mysql_up'] ? 'success' : 'danger' ?>">
                            <?= $status['mysql_up'] ? 'Running' : 'Stopped' ?>
                        </span>
                    </div>
                    <div class="list-group-item d-flex justify-content-between align-items-center">
                        <span>Database <code><?= esc($status['db_name']) ?></code> & Tables</span>
                        <span class="badge bg-<?= $status['tables_count'] >= 50 ? 'success' : 'warning text-dark' ?>">
                            <?= (int) $status['tables_count'] ?> tables
                        </span>
                    </div>
                    <div class="list-group-item d-flex justify-content-between align-items-center">
                        <span>Demo Seed Accounts</span>
                        <span class="badge bg-<?= $status['users_count'] > 0 ? 'success' : 'secondary' ?>">
                            <?= (int) $status['users_count'] ?> users
                        </span>
                    </div>
                </div>

                <?php if ($status['mysql_up']): ?>
                    <form action="<?= base_url('setup/run') ?>" method="post" class="d-grid gap-2">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-primary btn-lg fw-semibold">
                            <i class="bi bi-database-fill-gear me-2"></i>Initialize Database, Run Migrations & Seed Demo Data
                        </button>
                    </form>
                <?php else: ?>
                    <div class="alert alert-warning small mb-3">
                        <strong>Action Required:</strong> Open <code>/Applications/XAMPP/manager-osx.app</code> &rarr; <strong>Manage Servers</strong> &rarr; start <strong>MySQL Database</strong>, then click Refresh below.
                    </div>
                    <a href="<?= base_url('setup') ?>" class="btn btn-outline-primary w-100">Refresh Status</a>
                <?php endif; ?>

                <?php if ($status['users_count'] > 0): ?>
                    <div class="mt-4 pt-3 border-top text-center">
                        <a href="<?= base_url('login') ?>" class="btn btn-success px-4">Go to Sign In Portal</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
