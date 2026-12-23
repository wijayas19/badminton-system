<?php
/**
 * about.php
 */
require_once __DIR__ . '/config/config.php';

$metaTitle = t('meta_about_title');
$metaDescription = t('meta_about_desc');
$metaUrlPath = 'about.php';
$activePublicMenu = 'about';

$totalClubs = $conn->query("SELECT COUNT(*) AS total FROM clubs")->fetch_assoc()['total'];
$totalPlayers = $conn->query("SELECT COUNT(*) AS total FROM players")->fetch_assoc()['total'];

require_once __DIR__ . '/includes/public/header.php';
?>

<section class="profile-header py-5">
    <div class="container">
        <h1 class="fw-bold mb-1"><?= e($siteSettings['about_title']) ?></h1>
        <p class="mb-0 opacity-75"><?= e($siteSettings['about_subtitle']) ?></p>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-8 fade-up">
                <div class="section-title-eyebrow mb-2"><?= e($siteSettings['about_mission_eyebrow']) ?></div>
                <h2 class="section-title mb-3"><?= e($siteSettings['about_mission_title']) ?></h2>
                <p class="text-muted" style="font-size:1.05rem; line-height:1.8;">
                    <?= nl2br(e($siteSettings['about_paragraph_1'])) ?>
                </p>
                <p class="text-muted" style="font-size:1.05rem; line-height:1.8;">
                    <?= nl2br(e($siteSettings['about_paragraph_2'])) ?>
                </p>
            </div>
        </div>

        <div class="row g-4 mt-4">
            <div class="col-md-4 fade-up">
                <div class="pub-card p-4 h-100 text-center">
                    <div class="club-icon mx-auto mb-3"><i class="bi bi-people-fill"></i></div>
                    <h5 class="fw-bold"><?= (int)$totalPlayers ?>+ <?= e(t('about_stat_players')) ?></h5>
                    <p class="text-muted small mb-0"><?= e(t('about_stat_players_d')) ?></p>
                </div>
            </div>
            <div class="col-md-4 fade-up">
                <div class="pub-card p-4 h-100 text-center">
                    <div class="club-icon mx-auto mb-3"><i class="bi bi-shield-shaded"></i></div>
                    <h5 class="fw-bold"><?= (int)$totalClubs ?>+ <?= e(t('about_stat_clubs')) ?></h5>
                    <p class="text-muted small mb-0"><?= e(t('about_stat_clubs_d')) ?></p>
                </div>
            </div>
            <div class="col-md-4 fade-up">
                <div class="pub-card p-4 h-100 text-center">
                    <div class="club-icon mx-auto mb-3"><i class="bi bi-newspaper"></i></div>
                    <h5 class="fw-bold"><?= e(t('about_stat_articles')) ?></h5>
                    <p class="text-muted small mb-0"><?= e(t('about_stat_articles_d')) ?></p>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/public/footer.php'; ?>
