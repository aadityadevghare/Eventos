        </main>

        <footer class="px-4 py-3 border-top bg-white text-muted small d-flex flex-wrap justify-content-between gap-2">
            <span><strong>Drishya Solutions</strong> — Event Management, Hackathon Evaluation & Automation Platform</span>
            <span>CodeIgniter 4 + MySQL | Role: <?= esc($user['role_display'] ?? 'User') ?></span>
        </footer>
    </div>
</div>

<div id="dsToastContainer" class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 1090;"></div>

<?= view('chatbot/widget', ['currentUser' => $user]) ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
if (typeof Chart !== 'undefined') {
    Chart.defaults.color = '#A1A1AA';
    Chart.defaults.borderColor = '#2A2A2E';
    Chart.defaults.plugins.legend.labels.color = '#E4E4E7';
    Chart.defaults.plugins.tooltip.backgroundColor = '#171719';
    Chart.defaults.plugins.tooltip.titleColor = '#FFFFFF';
    Chart.defaults.plugins.tooltip.bodyColor = '#D8B4FE';
    Chart.defaults.plugins.tooltip.borderColor = '#8B5CF6';
    Chart.defaults.plugins.tooltip.borderWidth = 1;
}
</script>
<script src="<?= base_url('assets/js/app.js') ?>"></script>
<?= $extraScripts ?? '' ?>
</body>
</html>
