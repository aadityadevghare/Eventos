        </main>

        <footer class="px-4 py-3 border-top bg-white text-muted small d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="d-inline-flex flex-wrap align-items-center gap-2"><strong class="op-wordmark op-wordmark-sm"><span class="op-word-out">OUT</span><span class="op-word-play">PLAY</span></strong> <span>&mdash; Authors: AADITYA SANTOSH DEVGHARE &amp; SONAL KAMLESH TRIPATHI</span></span>
            <span>Role: <?= esc($user['role_display'] ?? 'User') ?></span>
        </footer>
    </div>
</div>

<div id="dsToastContainer" class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 1090;"></div>

<?= view('chatbot/widget', ['currentUser' => $user, 'brandAssistantName' => 'OUTPLAY AI Assistant']) ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
if (typeof Chart !== 'undefined') {
    Chart.defaults.color = '#A2A2AC';
    Chart.defaults.borderColor = 'rgba(242, 242, 237, 0.1)';
    Chart.defaults.plugins.legend.labels.color = '#F2F2ED';
    Chart.defaults.plugins.tooltip.backgroundColor = '#121219';
    Chart.defaults.plugins.tooltip.titleColor = '#F2F2ED';
    Chart.defaults.plugins.tooltip.bodyColor = '#F2F2ED';
    Chart.defaults.plugins.tooltip.borderColor = '#D9222A';
    Chart.defaults.plugins.tooltip.borderWidth = 1;
}
</script>
<script src="<?= base_url('assets/js/app.js?v=11') ?>"></script>
<?= $extraScripts ?? '' ?>
</body>
</html>
