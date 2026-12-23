<?php
/**
 * search.php
 * Global search across players, clubs, and articles.
 */
require_once __DIR__ . '/config/config.php';

$query = clean_input($_GET['q'] ?? '');

$players = null;
$clubs = null;
$articles = null;

if ($query !== '') {
    $like = "%{$query}%";

    $stmt = $conn->prepare("SELECT p.id, p.full_name, p.slug, p.photo, p.gender, c.club_name
                             FROM players p LEFT JOIN clubs c ON p.club_id = c.id
                             WHERE p.full_name LIKE ? ORDER BY p.full_name ASC LIMIT 8");
    $stmt->bind_param('s', $like);
    $stmt->execute();
    $players = $stmt->get_result();
    $stmt->close();

    $stmt = $conn->prepare("SELECT id, club_name, slug, city FROM clubs
                             WHERE club_name LIKE ? OR city LIKE ? ORDER BY club_name ASC LIMIT 8");
    $stmt->bind_param('ss', $like, $like);
    $stmt->execute();
    $clubs = $stmt->get_result();
    $stmt->close();

    $stmt = $conn->prepare("SELECT id, title, slug, thumbnail, created_at FROM articles
                             WHERE status='published' AND (title LIKE ? OR content LIKE ?)
                             ORDER BY created_at DESC LIMIT 8");
    $stmt->bind_param('ss', $like, $like);
    $stmt->execute();
    $articles = $stmt->get_result();
    $stmt->close();
}

$metaTitle = $query !== '' ? t('meta_search_results_for') . ' "' . $query . '"' : t('meta_search_title');
$metaDescription = t('meta_search_desc');
$metaUrlPath = 'search.php';
$activePublicMenu = '';

require_once __DIR__ . '/includes/public/header.php';
?>

<section class="profile-header py-5">
    <div class="container">
        <h1 class="fw-bold mb-3"><?= e(t('search_page_title')) ?></h1>
        <form method="GET" class="row g-2" style="max-width:600px;">
            <div class="col-9">
                <input type="text" name="q" class="form-control form-control-lg" placeholder="<?= e(t('search_global_placeholder')) ?>" value="<?= e($query) ?>" autofocus>
            </div>
            <div class="col-3">
                <button type="submit" class="btn btn-pub-primary btn-lg w-100"><i class="bi bi-search"></i></button>
            </div>
        </form>
    </div>
</section>

<section class="section pt-4">
    <div class="container">
        <?php if ($query === ''): ?>
            <div class="empty-state"><i class="bi bi-search d-block mb-2"></i><?= e(t('type_to_search_prompt')) ?></div>
        <?php else:
            $totalResults = $players->num_rows + $clubs->num_rows + $articles->num_rows;
        ?>
            <p class="text-muted mb-4">
                <?= $totalResults ?> <?= e(t('results_found_for')) ?> "<strong><?= e($query) ?></strong>"
            </p>

            <?php if ($totalResults === 0): ?>
                <div class="empty-state"><i class="bi bi-emoji-frown d-block mb-2"></i><?= e(t('no_results_found')) ?></div>
            <?php else: ?>

                <?php if ($players->num_rows > 0): ?>
                    <div class="mb-5 fade-up">
                        <h5 class="fw-bold mb-3"><i class="bi bi-people-fill me-2"></i><?= e(t('nav_players')) ?> (<?= $players->num_rows ?>)</h5>
                        <div class="row g-3">
                            <?php while ($p = $players->fetch_assoc()): ?>
                                <div class="col-6 col-md-3">
                                    <a href="<?= BASE_URL ?>/player/<?= e($p['slug']) ?>" class="pub-card player-card d-block h-100">
                                        <div class="player-photo-wrap" style="height:140px;">
                                            <img src="<?= $p['photo'] ? e(UPLOAD_URL . $p['photo']) : BASE_URL . '/assets/img/default-avatar.svg' ?>" alt="<?= e($p['full_name']) ?>">
                                        </div>
                                        <div class="card-body">
                                            <h6 class="fw-bold text-dark mb-0 small"><?= e($p['full_name']) ?></h6>
                                            <span class="text-muted small"><?= e($p['club_name'] ?? t('label_no_club')) ?></span>
                                        </div>
                                    </a>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($clubs->num_rows > 0): ?>
                    <div class="mb-5 fade-up">
                        <h5 class="fw-bold mb-3"><i class="bi bi-shield-shaded me-2"></i><?= e(t('nav_clubs')) ?> (<?= $clubs->num_rows ?>)</h5>
                        <div class="row g-3">
                            <?php while ($c = $clubs->fetch_assoc()): ?>
                                <div class="col-md-4">
                                    <a href="<?= BASE_URL ?>/club/<?= e($c['slug']) ?>" class="pub-card club-card d-block h-100 p-3 text-decoration-none">
                                        <h6 class="fw-bold text-dark mb-1"><?= e($c['club_name']) ?></h6>
                                        <span class="text-muted small"><i class="bi bi-geo-alt me-1"></i><?= e($c['city']) ?></span>
                                    </a>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($articles->num_rows > 0): ?>
                    <div class="mb-5 fade-up">
                        <h5 class="fw-bold mb-3"><i class="bi bi-newspaper me-2"></i><?= e(t('nav_articles')) ?> (<?= $articles->num_rows ?>)</h5>
                        <div class="row g-3">
                            <?php while ($a = $articles->fetch_assoc()): ?>
                                <div class="col-md-4">
                                    <a href="<?= BASE_URL ?>/article/<?= e($a['slug']) ?>" class="pub-card article-card d-block h-100 text-decoration-none">
                                        <div class="article-thumb" style="height:120px;">
                                            <img src="<?= $a['thumbnail'] ? e(ARTICLE_UPLOAD_URL . $a['thumbnail']) : BASE_URL . '/assets/img/article-placeholder.svg' ?>" alt="">
                                        </div>
                                        <div class="card-body py-2">
                                            <h6 class="fw-bold text-dark mb-0 small"><?= e($a['title']) ?></h6>
                                        </div>
                                    </a>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    </div>
                <?php endif; ?>

            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/public/footer.php'; ?>
