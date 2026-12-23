<?php $siteSettings = $siteSettings ?? get_site_settings($conn); ?>
<footer class="public-footer">
    <div class="container py-5">
        <div class="row g-4">
            <div class="col-lg-4">
                <h5 class="fw-bold text-white mb-3">
                    <i class="bi bi-trophy-fill me-2"></i><?= e($siteSettings['site_name']) ?>
                </h5>
                <p class="text-light opacity-75 small mb-0">
                    <?= e(t('footer_tagline')) ?>
                </p>
            </div>
            <div class="col-lg-2 col-6">
                <h6 class="fw-bold text-white mb-3"><?= e(t('footer_explore')) ?></h6>
                <ul class="list-unstyled footer-links">
                    <li><a href="<?= BASE_URL ?>/players.php"><?= e(t('nav_players')) ?></a></li>
                    <li><a href="<?= BASE_URL ?>/clubs.php"><?= e(t('nav_clubs')) ?></a></li>
                    <li><a href="<?= BASE_URL ?>/events.php"><?= e(t('nav_events')) ?></a></li>
                    <li><a href="<?= BASE_URL ?>/articles.php"><?= e(t('nav_articles')) ?></a></li>
                </ul>
            </div>
            <div class="col-lg-2 col-6">
                <h6 class="fw-bold text-white mb-3"><?= e(t('footer_company')) ?></h6>
                <ul class="list-unstyled footer-links">
                    <li><a href="<?= BASE_URL ?>/about.php"><?= e(t('nav_about')) ?></a></li>
                    <li><a href="<?= BASE_URL ?>/contact.php"><?= e(t('nav_contact')) ?></a></li>
                    <li><a href="<?= BASE_URL ?>/login.php"><?= e(t('nav_login_admin')) ?></a></li>
                </ul>
            </div>
            <div class="col-lg-4">
                <h6 class="fw-bold text-white mb-3"><?= e(t('footer_follow')) ?></h6>
                <div class="d-flex gap-2">
                    <a href="<?= e($siteSettings['social_facebook']) ?>" class="footer-social" title="Facebook"><i class="bi bi-facebook"></i></a>
                    <a href="<?= e($siteSettings['social_instagram']) ?>" class="footer-social" title="Instagram"><i class="bi bi-instagram"></i></a>
                    <a href="<?= e($siteSettings['social_youtube']) ?>" class="footer-social" title="YouTube"><i class="bi bi-youtube"></i></a>
                    <a href="<?= e($siteSettings['social_twitter']) ?>" class="footer-social" title="X / Twitter"><i class="bi bi-twitter-x"></i></a>
                </div>
                <p class="text-light opacity-50 small mt-3 mb-0"><?= e(t('footer_social_note')) ?></p>
            </div>
        </div>
        <hr class="border-secondary opacity-25 my-4">
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2">
            <p class="text-light opacity-75 small mb-0">&copy; <?= date('Y') ?> <?= e($siteSettings['site_name']) ?>. <?= e(t('footer_rights')) ?></p>
            <p class="text-light opacity-50 small mb-0"><?= e(t('footer_built_with')) ?></p>
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= BASE_URL ?>/assets/js/public.js"></script>
</body>
</html>
