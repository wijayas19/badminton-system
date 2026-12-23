<?php
/**
 * clubs.php
 * Public club directory.
 */
require_once __DIR__ . '/config/config.php';

$search = clean_input($_GET['search'] ?? '');

$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 9;
$offset = ($page - 1) * $limit;

if ($search !== '') {
    $countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM clubs WHERE club_name LIKE ? OR city LIKE ?");
    $likeSearch = "%{$search}%";
    $countStmt->bind_param('ss', $likeSearch, $likeSearch);
} else {
    $countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM clubs");
}
$countStmt->execute();
$totalRows = $countStmt->get_result()->fetch_assoc()['total'];
$totalPages = (int)ceil($totalRows / $limit);
$countStmt->close();

if ($search !== '') {
    $sql = "SELECT c.*, (SELECT COUNT(*) FROM players p WHERE p.club_id = c.id) AS player_count
            FROM clubs c WHERE c.club_name LIKE ? OR c.city LIKE ?
            ORDER BY c.club_name ASC LIMIT ? OFFSET ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ssii', $likeSearch, $likeSearch, $limit, $offset);
} else {
    $sql = "SELECT c.*, (SELECT COUNT(*) FROM players p WHERE p.club_id = c.id) AS player_count
            FROM clubs c ORDER BY c.club_name ASC LIMIT ? OFFSET ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ii', $limit, $offset);
}
$stmt->execute();
$clubs = $stmt->get_result();
$stmt->close();

$metaTitle = t('meta_clubs_title');
$metaDescription = t('meta_clubs_desc');
$metaUrlPath = 'clubs.php';
$activePublicMenu = 'clubs';

require_once __DIR__ . '/includes/public/header.php';
?>

<section class="profile-header py-5">
    <div class="container">
        <h1 class="fw-bold mb-1"><?= e(t('clubs_page_title')) ?></h1>
        <p class="mb-0 opacity-75"><?= e(t('clubs_page_subtitle')) ?></p>
    </div>
</section>

<section class="section pt-4">
    <div class="container">
        <form method="GET" class="row g-2 mb-4 pub-card p-3 fade-up">
            <div class="col-md-10">
                <input type="text" name="search" class="form-control" placeholder="<?= e(t('club_search_placeholder')) ?>" value="<?= e($search) ?>">
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-pub-primary w-100"><i class="bi bi-search me-1"></i><?= e(t('search_generic_btn')) ?></button>
            </div>
        </form>

        <?php if ($clubs->num_rows === 0): ?>
            <div class="empty-state"><i class="bi bi-shield-shaded d-block mb-2"></i><?= e(t('no_clubs_found')) ?></div>
        <?php else: ?>
            <div class="row g-4">
                <?php while ($c = $clubs->fetch_assoc()): ?>
                    <div class="col-md-6 col-lg-4 fade-up">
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

            <div class="mt-5">
                <?php
                $baseUrl = 'clubs.php?' . ($search !== '' ? 'search=' . urlencode($search) . '&' : '');
                render_pagination($page, $totalPages, $baseUrl, t('pagination_prev'), t('pagination_next'));
                ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/public/footer.php'; ?>
