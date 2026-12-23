<?php
/**
 * contact.php
 */
require_once __DIR__ . '/config/config.php';

$metaTitle = t('meta_contact_title');
$metaDescription = t('meta_contact_desc');
$metaUrlPath = 'contact.php';
$activePublicMenu = 'contact';

require_once __DIR__ . '/includes/public/header.php';
?>

<section class="profile-header py-5">
    <div class="container">
        <h1 class="fw-bold mb-1"><?= e(t('contact_title')) ?></h1>
        <p class="mb-0 opacity-75"><?= e(t('contact_subtitle')) ?></p>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-5 fade-up">
                <div class="pub-card p-4 h-100">
                    <h5 class="fw-bold mb-4"><?= e(t('contact_info_title')) ?></h5>

                    <div class="d-flex mb-3">
                        <div class="club-icon me-3 flex-shrink-0" style="width:48px;height:48px;font-size:1.2rem;"><i class="bi bi-geo-alt"></i></div>
                        <div>
                            <div class="fw-medium"><?= e(t('contact_address_label')) ?></div>
                            <div class="text-muted small"><?= e($siteSettings['contact_address']) ?></div>
                        </div>
                    </div>

                    <div class="d-flex mb-3">
                        <div class="club-icon me-3 flex-shrink-0" style="width:48px;height:48px;font-size:1.2rem;"><i class="bi bi-envelope"></i></div>
                        <div>
                            <div class="fw-medium"><?= e(t('contact_email_label')) ?></div>
                            <div class="text-muted small"><?= e($siteSettings['contact_email']) ?></div>
                        </div>
                    </div>

                    <div class="d-flex mb-4">
                        <div class="club-icon me-3 flex-shrink-0" style="width:48px;height:48px;font-size:1.2rem;"><i class="bi bi-telephone"></i></div>
                        <div>
                            <div class="fw-medium"><?= e(t('contact_phone_label')) ?></div>
                            <div class="text-muted small"><?= e($siteSettings['contact_phone']) ?></div>
                        </div>
                    </div>

                    <h6 class="fw-bold mb-3"><?= e(t('contact_follow_us')) ?></h6>
                    <div class="d-flex gap-2">
                        <a href="<?= e($siteSettings['social_facebook']) ?>" class="footer-social" style="background:#eef1f6;color:#344054;" title="Facebook"><i class="bi bi-facebook"></i></a>
                        <a href="<?= e($siteSettings['social_instagram']) ?>" class="footer-social" style="background:#eef1f6;color:#344054;" title="Instagram"><i class="bi bi-instagram"></i></a>
                        <a href="<?= e($siteSettings['social_youtube']) ?>" class="footer-social" style="background:#eef1f6;color:#344054;" title="YouTube"><i class="bi bi-youtube"></i></a>
                        <a href="<?= e($siteSettings['social_twitter']) ?>" class="footer-social" style="background:#eef1f6;color:#344054;" title="X / Twitter"><i class="bi bi-twitter-x"></i></a>
                    </div>
                    <p class="text-muted small mt-3 mb-0">
                        <em><?= e(t('footer_social_note')) ?></em>
                    </p>
                </div>
            </div>

            <div class="col-lg-7 fade-up">
                <div class="pub-card p-2 h-100">
                    <div class="map-placeholder">
                        <div class="text-center">
                            <i class="bi bi-map d-block mb-2 fs-1"></i>
                            <?= e(t('contact_map_placeholder')) ?><br>
                            <span class="small"><?= t('contact_placeholder_note') ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/public/footer.php'; ?>
