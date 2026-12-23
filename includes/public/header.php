<?php
/**
 * includes/public/header.php
 * ---------------------------------------------------------
 * Shared layout header for the PUBLIC website (no login required).
 * Expects (all optional):
 *   $metaTitle, $metaDescription, $metaImage, $metaUrlPath, $activePublicMenu
 * config/config.php must already be loaded.
 * ---------------------------------------------------------
 */
$metaTitle = $metaTitle ?? '';
$metaDescription = $metaDescription ?? '';
$metaImage = $metaImage ?? '';
$metaUrlPath = $metaUrlPath ?? '';
$activePublicMenu = $activePublicMenu ?? '';
$siteSettings = get_site_settings($conn);
?>
<!DOCTYPE html>
<html lang="<?= e($SITE_LANG ?? 'id') ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php render_seo_meta($metaTitle, $metaDescription, $metaImage, $metaUrlPath); ?>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/public.css">
</head>
<body>

<!-- ===== Public Navbar ===== -->
<nav class="navbar navbar-expand-lg public-navbar sticky-top">
    <div class="container">
        <a class="navbar-brand fw-bold" href="<?= BASE_URL ?>/index.php">
            <i class="bi bi-trophy-fill me-2"></i><?= e($siteSettings['site_name']) ?>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#publicNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="publicNav">
            <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1">
                <li class="nav-item"><a class="nav-link <?= $activePublicMenu === 'home' ? 'active' : '' ?>" href="<?= BASE_URL ?>/index.php"><?= e(t('nav_home')) ?></a></li>
                <li class="nav-item"><a class="nav-link <?= $activePublicMenu === 'players' ? 'active' : '' ?>" href="<?= BASE_URL ?>/players.php"><?= e(t('nav_players')) ?></a></li>
                <li class="nav-item"><a class="nav-link <?= $activePublicMenu === 'rankings' ? 'active' : '' ?>" href="<?= BASE_URL ?>/rankings.php"><?= e(t('nav_rankings')) ?></a></li>
                <li class="nav-item"><a class="nav-link <?= $activePublicMenu === 'clubs' ? 'active' : '' ?>" href="<?= BASE_URL ?>/clubs.php"><?= e(t('nav_clubs')) ?></a></li>
                <li class="nav-item"><a class="nav-link <?= $activePublicMenu === 'events' ? 'active' : '' ?>" href="<?= BASE_URL ?>/events.php"><?= e(t('nav_events')) ?></a></li>
                <li class="nav-item"><a class="nav-link <?= $activePublicMenu === 'articles' ? 'active' : '' ?>" href="<?= BASE_URL ?>/articles.php"><?= e(t('nav_articles')) ?></a></li>
                <li class="nav-item"><a class="nav-link <?= $activePublicMenu === 'about' ? 'active' : '' ?>" href="<?= BASE_URL ?>/about.php"><?= e(t('nav_about')) ?></a></li>
                <li class="nav-item"><a class="nav-link <?= $activePublicMenu === 'contact' ? 'active' : '' ?>" href="<?= BASE_URL ?>/contact.php"><?= e(t('nav_contact')) ?></a></li>
                <li class="nav-item ms-lg-2">
                    <a class="nav-link" href="<?= BASE_URL ?>/search.php" title="<?= e(t('nav_search')) ?>"><i class="bi bi-search"></i></a>
                </li>
                <li class="nav-item ms-lg-2 dropdown">
                    <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" role="button" data-bs-toggle="dropdown" title="Language / Bahasa">
                        <i class="bi bi-translate me-1"></i><?= strtoupper($SITE_LANG) ?>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                        <li><a class="dropdown-item <?= $SITE_LANG === 'id' ? 'active' : '' ?>" href="<?= e(lang_switch_url('id')) ?>">🇮🇩 Bahasa Indonesia</a></li>
                        <li><a class="dropdown-item <?= $SITE_LANG === 'en' ? 'active' : '' ?>" href="<?= e(lang_switch_url('en')) ?>">🇬🇧 English</a></li>
                    </ul>
                </li>
                <li class="nav-item ms-lg-2">
                    <a class="btn btn-login-admin" href="<?= BASE_URL ?>/login.php"><i class="bi bi-box-arrow-in-right me-1"></i><?= e(t('nav_login_admin')) ?></a>
                </li>
            </ul>
        </div>
    </div>
</nav>
