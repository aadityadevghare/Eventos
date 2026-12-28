</main>

<?= view('chatbot/widget', ['currentUser' => current_user(), 'brandAssistantName' => 'OUTPLAY AI Assistant']) ?>

<?php $isEditorialHome = (($page ?? '') === 'public/home'); ?>
<footer class="ed-footer op-footer">
    <div class="container">
        <div class="op-footer-top">
            <div class="op-footer-brand">
                <a href="<?= base_url('/') ?>" class="d-inline-flex align-items-center gap-2 text-decoration-none">
                    <img src="<?= base_url('assets/img/outplay/outplay-mark.svg') ?>" alt="OUTPLAY" width="32" height="32">
                    <span class="op-wordmark"><span class="op-word-out">OUT</span><span class="op-word-play">PLAY</span></span>
                </a>
                <div class="op-footer-tagline">COMPETE <span class="op-dot">&bull;</span> LEARN <span class="op-dot">&bull;</span> GROW</div>
                <p class="op-footer-copy">
                    Discover competitions, hackathons, coding battles, robotics challenges, and campus opportunities — backed by blind evaluation, 3D lab allocation, and verifiable QR credentials.
                </p>
            </div>

            <div class="op-footer-links-group">
                <div class="op-footer-col">
                    <div class="op-footer-col-title">Platform</div>
                    <a href="<?= base_url('/') ?>">Home</a>
                    <a href="<?= base_url('/') ?>#arenas">Competitions</a>
                    <a href="<?= base_url('/') ?>#featured-events">Featured Events</a>
                    <a href="<?= base_url('/') ?>#capabilities">Platform Suite</a>
                </div>
                <div class="op-footer-col">
                    <div class="op-footer-col-title">Participation</div>
                    <a href="<?= base_url('register') ?>">Participant Register</a>
                    <?php if (session()->get('auth_logged_in')): ?>
                        <a href="<?= base_url('dashboard') ?>">Go to Dashboard</a>
                    <?php else: ?>
                        <a href="<?= base_url('login') ?>">Participant Login</a>
                    <?php endif; ?>
                    <a href="<?= base_url('verify-certificate') ?>">Verify Certificate</a>
                </div>
            </div>
        </div>

        <div class="op-footer-bottom">
            <span class="d-inline-flex flex-wrap align-items-center gap-2">
                <span id="opBrandPrefix" style="user-select:none;">POWERED BY</span>
                <strong id="opBrandMark" class="op-wordmark op-wordmark-sm" style="user-select:none;"><span class="op-word-out">OUT</span><span class="op-word-play">PLAY</span></strong>
                <span>| Authors: AADITYA SANTOSH DEVGHARE &amp; SONAL KAMLESH TRIPATHI</span>
            </span>
            <span class="op-mono-meta">OUTPLAY // HACKATHONS &bull; CODING &bull; ROBOTICS &bull; ESPORTS</span>
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= base_url('assets/js/app.js?v=18') ?>"></script>
<?php if ($isEditorialHome): ?>
<script src="<?= base_url('assets/js/home-editorial.js?v=12') ?>"></script>
<?php endif; ?>
</body>
</html>
