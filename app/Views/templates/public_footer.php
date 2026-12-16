</main>

<?= view('chatbot/widget', ['currentUser' => current_user()]) ?>

<?php $isEditorialHome = (($page ?? '') === 'public/home'); ?>
<?php if ($isEditorialHome): ?>
<footer class="ed-footer">
    <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2 small">
        <span>
            <span id="secretSuperTrigger" style="user-select:none;">&copy; <?= date('Y') ?></span>
            <strong id="secretStaffTrigger" style="user-select:none;">Drishya Solutions</strong> | Transforming Business Digitally
        </span>
        <span>Event Management, Hackathon Evaluation &amp; Automation Platform</span>
    </div>
</footer>
<?php else: ?>
<footer class="bg-white border-top py-4 mt-5">
    <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2 small text-muted">
        <span>
            <span id="secretSuperTrigger" style="user-select:none;">&copy; <?= date('Y') ?></span>
            <strong id="secretStaffTrigger" style="user-select:none;">Drishya Solutions</strong> | Transforming Business Digitally
        </span>
        <span>Event Management, Hackathon Evaluation &amp; Automation Platform</span>
    </div>
</footer>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= base_url('assets/js/app.js') ?>"></script>
<?php if ($isEditorialHome): ?>
<script>
// Subtle entrance reveals for editorial homepage sections
(() => {
    const items = document.querySelectorAll('.ed-reveal');
    if (!items.length) return;
    if (!('IntersectionObserver' in window)) {
        items.forEach((el) => el.classList.add('is-visible'));
        return;
    }
    const io = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
                io.unobserve(entry.target);
            }
        });
    }, { threshold: 0.08, rootMargin: '0px 0px -30px 0px' });
    items.forEach((el) => io.observe(el));
    // Fallback safety so content is never stuck hidden
    setTimeout(() => items.forEach((el) => el.classList.add('is-visible')), 1200);
})();
</script>
<?php endif; ?>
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
