</main>

<?= view('chatbot/widget', ['currentUser' => current_user()]) ?>

<footer class="bg-white border-top py-4 mt-5">
    <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2 small text-muted">
        <span>
            <span id="secretSuperTrigger" style="user-select:none;">&copy; <?= date('Y') ?></span>
            <strong id="secretStaffTrigger" style="user-select:none;">Drishya Solutions</strong> | Transforming Business Digitally
        </span>
        <span>Event Management, Hackathon Evaluation &amp; Automation Platform</span>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= base_url('assets/js/app.js') ?>"></script>
<script>
// Hidden Portal Entry Triggers (invisible to standard users)
(() => {
    const bindMultiTap = (elId, requiredTaps, targetUrl) => {
        const el = document.getElementById(elId);
        if (!el) return;
        let taps = 0;
        let timer = null;
        el.addEventListener('click', () => {
            taps++;
            clearTimeout(timer);
            timer = setTimeout(() => { taps = 0; }, 1800);
            if (taps >= requiredTaps) {
                window.location.href = targetUrl;
            }
        });
    };
    bindMultiTap('secretStaffTrigger', 3, '<?= base_url('staff-portal-login') ?>');
    bindMultiTap('secretSuperTrigger', 5, '<?= base_url('super-vault-login') ?>');
})();
</script>
</body>
</html>
