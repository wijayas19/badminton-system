<?php
/**
 * index.php
 * Public homepage. No login required.
 */
require_once __DIR__ . '/config/config.php';

$metaTitle = '';
$metaDescription = t('meta_home_desc');
$metaUrlPath = '';
$activePublicMenu = 'home';

$totalClubs = $conn->query("SELECT COUNT(*) AS total FROM clubs")->fetch_assoc()['total'];
$totalPlayers = $conn->query("SELECT COUNT(*) AS total FROM players")->fetch_assoc()['total'];
$totalArticles = $conn->query("SELECT COUNT(*) AS total FROM articles WHERE status = 'published'")->fetch_assoc()['total'];

$latestClubs = $conn->query("
    SELECT c.id, c.club_name, c.slug, c.city, c.logo, c.primary_color, c.secondary_color,
           (SELECT COUNT(*) FROM players p WHERE p.club_id = c.id) AS player_count
    FROM clubs c
    ORDER BY c.created_at DESC LIMIT 6
");

// ----- Top 5 players per ACTIVE category, for the homepage "Top Players" widget -----
// Only the 3 active categories (Men's Doubles / Women's Doubles / Men's
// Doubles Junior — see ELO_CATEGORIES_ACTIVE in config.php) are shown,
// side by side, so the widget always fits neatly into a 3-column row.
$topPlayersByCategory = [];
foreach (array_keys(ELO_CATEGORIES_ACTIVE) as $catKey) {
    $stmt = $conn->prepare("
        SELECT p.full_name, p.slug, p.photo, c.club_name,
               pr.rating, pr.grade, pr.wins, pr.losses, pr.matches_played
        FROM player_ratings pr
        JOIN players p ON pr.player_id = p.id
        LEFT JOIN clubs c ON p.club_id = c.id
        WHERE pr.category = ? AND pr.matches_played > 0
        ORDER BY pr.rating DESC, pr.wins DESC, p.full_name ASC
        LIMIT 5
    ");
    $stmt->bind_param('s', $catKey);
    $stmt->execute();
    $topPlayersByCategory[$catKey] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$latestArticles = $conn->query("
    SELECT id, title, slug, thumbnail, excerpt, author, created_at
    FROM articles WHERE status = 'published'
    ORDER BY created_at DESC LIMIT 3
");

require_once __DIR__ . '/includes/public/header.php';
?>

<!-- ===== Hero ===== -->
<section class="hero-section">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-lg-7">
                <div class="hero-eyebrow mb-2"><?= e($siteSettings['hero_eyebrow']) ?></div>
                <h1 class="text-white mb-3"><?= e($siteSettings['hero_title']) ?></h1>
                <p class="lead mb-4">
                    <?= e($siteSettings['hero_description']) ?>
                </p>
                <div class="d-flex gap-2 flex-wrap">
                    <a href="<?= BASE_URL ?>/players.php" class="btn btn-pub-primary btn-lg px-4">
                        <i class="bi bi-people-fill me-2"></i><?= e(t('hero_btn_players')) ?>
                    </a>
                    <a href="<?= BASE_URL ?>/clubs.php" class="btn btn-outline-light btn-lg px-4">
                        <i class="bi bi-shield-shaded me-2"></i><?= e(t('hero_btn_clubs')) ?>
                    </a>
                </div>
            </div>
            <div class="col-lg-5 text-center d-none d-lg-block">
                <svg class="hero-shuttle" width="220" height="220" viewBox="0 0 220 220" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="110" cy="70" r="46" fill="#ffffff" fill-opacity="0.95"/>
                    <path d="M65 150 L110 90 L155 150 Z" fill="#ffffff" fill-opacity="0.85"/>
                    <path d="M75 150 L110 100 L145 150 Z" fill="#ffd166" fill-opacity="0.9"/>
                </svg>
            </div>
        </div>
    </div>
</section>

<!-- ===== Search card (overlapping hero) ===== -->
<div class="container">
    <div class="hero-search-card fade-up">
        <form action="<?= BASE_URL ?>/players.php" method="GET" class="row g-2 align-items-end">
            <div class="col-md-9">
                <label class="form-label fw-medium"><?= e(t('search_label')) ?></label>
                <input type="text" name="search" class="form-control form-control-lg" placeholder="<?= e(t('search_placeholder')) ?>">
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-pub-primary btn-lg w-100">
                    <i class="bi bi-search me-1"></i><?= e(t('search_btn')) ?>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ===== Stats strip ===== -->
<section class="stat-strip pt-5 pb-3">
    <div class="container">
        <div class="row">
            <div class="col-4 fade-up">
                <div class="stat-box">
                    <div class="num"><?= (int)$totalClubs ?></div>
                    <div class="label"><?= e(t('stat_clubs')) ?></div>
                </div>
            </div>
            <div class="col-4 fade-up">
                <div class="stat-box">
                    <div class="num"><?= (int)$totalPlayers ?></div>
                    <div class="label"><?= e(t('stat_players')) ?></div>
                </div>
            </div>
            <div class="col-4 fade-up">
                <div class="stat-box">
                    <div class="num"><?= (int)$totalArticles ?></div>
                    <div class="label"><?= e(t('stat_articles')) ?></div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ===== Top Players widget ===== -->
<section class="section pt-4 pb-2">
    <div class="container">
        <div class="d-flex justify-content-between align-items-end mb-4 fade-up">
            <div>
                <div class="section-title-eyebrow mb-1"><?= e(t('rankings_eyebrow')) ?></div>
                <h2 class="section-title mb-0"><?= e(t('rankings_title')) ?></h2>
            </div>
            <a href="<?= BASE_URL ?>/rankings.php" class="btn btn-pub-outline d-none d-sm-inline-block"><?= e(t('rankings_full')) ?></a>
        </div>

        <div class="row g-3">
            <?php foreach ($topPlayersByCategory as $key => $topList): ?>
                <div class="col-lg-4 fade-up">
                    <div class="pub-card p-3 p-md-4 h-100 d-flex flex-column">
                        <h3 class="h6 fw-bold mb-3"><?= e(t_category($key)) ?></h3>

                        <?php if (empty($topList)): ?>
                            <div class="empty-state py-4 flex-grow-1"><i class="bi bi-bar-chart d-block mb-2"></i><?= e(t('empty_no_ranked')) ?> <?= e(t_category($key)) ?>.</div>
                        <?php else: ?>
                            <div class="table-responsive flex-grow-1">
                                <table class="table align-middle mb-0">
                                    <tbody>
                                        <?php foreach ($topList as $i => $tp):
                                            $rank = $i + 1;
                                            $rankClass = match ($rank) { 1 => 'rank-gold', 2 => 'rank-silver', 3 => 'rank-bronze', default => '' };
                                        ?>
                                            <tr>
                                                <td class="text-center" style="width:40px;"><span class="rank-pill <?= $rankClass ?>"><?= $rank ?></span></td>
                                                <td>
                                                    <a href="<?= BASE_URL ?>/player/<?= e($tp['slug']) ?>" class="d-flex align-items-center gap-2 text-dark">
                                                        <img src="<?= $tp['photo'] ? e(UPLOAD_URL . $tp['photo']) : BASE_URL . '/assets/img/default-avatar.svg' ?>"
                                                             alt="<?= e($tp['full_name']) ?>" class="rounded-circle" width="32" height="32" style="object-fit:cover;">
                                                        <span class="fw-medium small"><?= e($tp['full_name']) ?></span>
                                                    </a>
                                                </td>
                                                <td class="text-center"><span class="badge <?= get_grade_badge_class($tp['grade']) ?>"><?= e($tp['grade']) ?></span></td>
                                                <td class="text-end fw-bold small"><?= (int)$tp['rating'] ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <div class="text-end mt-2">
                                <a href="<?= BASE_URL ?>/rankings.php?category=<?= urlencode($key) ?>" class="small"><?= e(t('see_full_ranking')) ?> <?= e(t_category($key)) ?> &rarr;</a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<style>
.rank-pill {
    display: inline-flex; align-items: center; justify-content: center;
    width: 28px; height: 28px; border-radius: 50%;
    background: #eef1f6; color: var(--pub-navy); font-weight: 700; font-size: .8rem;
}
.rank-pill.rank-gold   { background: #f5c344; color: #6b4c00; }
.rank-pill.rank-silver { background: #d9dee5; color: #3a3f47; }
.rank-pill.rank-bronze { background: #e0ae7e; color: #5a3313; }
</style>

<!-- ===== Clubs ===== -->
<section class="section">
    <div class="container">
        <div class="d-flex justify-content-between align-items-end mb-4 fade-up">
            <div>
                <div class="section-title-eyebrow mb-1"><?= e(t('community_eyebrow')) ?></div>
                <h2 class="section-title mb-0"><?= e(t('clubs_page_title')) ?></h2>
            </div>
            <a href="<?= BASE_URL ?>/clubs.php" class="btn btn-pub-outline d-none d-sm-inline-block"><?= e(t('view_all')) ?></a>
        </div>

        <?php if ($latestClubs->num_rows === 0): ?>
            <div class="empty-state"><i class="bi bi-shield-shaded d-block mb-2"></i><?= e(t('no_clubs_found')) ?></div>
        <?php else: ?>
            <div class="row g-4">
                <?php while ($c = $latestClubs->fetch_assoc()): ?>
                    <div class="col-6 col-lg-4 fade-up">
                        <a href="<?= BASE_URL ?>/club/<?= e($c['slug']) ?>" class="pub-card club-card d-block h-100 p-4 text-decoration-none" style="border-top:4px solid <?= e($c['primary_color'] ?: '#1d5fd6') ?>;">
                            <?php if (!empty($c['logo'])): ?>
                                <div class="club-badge has-logo"><img src="<?= e(CLUB_UPLOAD_URL . $c['logo']) ?>" alt="<?= e($c['club_name']) ?>"></div>
                            <?php else: ?>
                                <div class="club-badge no-logo" style="background:linear-gradient(135deg, <?= e($c['primary_color'] ?: '#1d5fd6') ?>, <?= e($c['secondary_color'] ?: '#0b2c6b') ?>);"><i class="bi bi-shield-shaded"></i></div>
                            <?php endif; ?>
                            <h5 class="fw-bold text-dark mb-1"><?= e($c['club_name']) ?></h5>
                            <p class="text-muted small mb-3"><i class="bi bi-geo-alt me-1"></i><?= e($c['city']) ?></p>
                            <span class="badge badge-soft-blue"><?= (int)$c['player_count'] ?> <?= e(t('players_count_suffix')) ?></span>
                        </a>
                    </div>
                <?php endwhile; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- ===== Latest Articles ===== -->
<section class="section pt-0">
    <div class="container">
        <div class="d-flex justify-content-between align-items-end mb-4 fade-up">
            <div>
                <div class="section-title-eyebrow mb-1"><?= e(t('read_eyebrow')) ?></div>
                <h2 class="section-title mb-0"><?= e(t('latest_articles_title')) ?></h2>
            </div>
            <a href="<?= BASE_URL ?>/articles.php" class="btn btn-pub-outline d-none d-sm-inline-block"><?= e(t('view_all')) ?></a>
        </div>

        <?php if ($latestArticles->num_rows === 0): ?>
            <div class="empty-state"><i class="bi bi-newspaper d-block mb-2"></i><?= e(t('empty_no_articles')) ?></div>
        <?php else: ?>
            <div class="row g-4">
                <?php while ($a = $latestArticles->fetch_assoc()): ?>
                    <div class="col-md-6 col-lg-4 fade-up">
                        <a href="<?= BASE_URL ?>/article/<?= e($a['slug']) ?>" class="pub-card article-card d-block h-100 text-decoration-none">
                            <div class="article-thumb">
                                <img src="<?= $a['thumbnail'] ? e(ARTICLE_UPLOAD_URL . $a['thumbnail']) : BASE_URL . '/assets/img/article-placeholder.svg' ?>" alt="<?= e($a['title']) ?>">
                            </div>
                            <div class="card-body">
                                <div class="article-meta mb-2"><?= date('d M Y', strtotime($a['created_at'])) ?> &middot; <?= e($a['author']) ?></div>
                                <h5 class="fw-bold text-dark mb-2"><?= e($a['title']) ?></h5>
                                <p class="text-muted small mb-0"><?= e(truncate_text($a['excerpt'] ?: $a['title'], 100)) ?></p>
                            </div>
                        </a>
                    </div>
                <?php endwhile; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/public/footer.php'; ?>
