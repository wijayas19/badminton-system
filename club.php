<?php
/**
 * club.php
 * Public club profile page. /club/{slug} or club.php?slug=...
 */
require_once __DIR__ . '/config/config.php';

$slug = clean_input($_GET['slug'] ?? '');

if ($slug === '') {
    header('Location: ' . BASE_URL . '/clubs.php');
    exit;
}

$stmt = $conn->prepare("SELECT * FROM clubs WHERE slug = ? LIMIT 1");
$stmt->bind_param('s', $slug);
$stmt->execute();
$club = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$club) {
    http_response_code(404);
    $metaTitle = t('club_not_found_title');
    $activePublicMenu = 'clubs';
    require_once __DIR__ . '/includes/public/header.php';
    echo '<div class="section"><div class="container empty-state"><i class="bi bi-emoji-frown d-block mb-2"></i><h4>' . e(t('club_not_found_heading')) . '</h4><p>' . e(t('club_not_found_desc')) . '</p><a href="' . BASE_URL . '/clubs.php" class="btn btn-pub-primary mt-2">' . e(t('back_to_clubs')) . '</a></div></div>';
    require_once __DIR__ . '/includes/public/footer.php';
    exit;
}

// Players belonging to this club, with pagination
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 8;
$offset = ($page - 1) * $limit;

$countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM players WHERE club_id = ?");
$countStmt->bind_param('i', $club['id']);
$countStmt->execute();
$totalRows = $countStmt->get_result()->fetch_assoc()['total'];
$totalPages = (int)ceil($totalRows / $limit);
$countStmt->close();

$stmt = $conn->prepare("SELECT id, full_name, slug, photo, gender FROM players
                         WHERE club_id = ? ORDER BY full_name ASC LIMIT ? OFFSET ?");
$stmt->bind_param('iii', $club['id'], $limit, $offset);
$stmt->execute();
$players = $stmt->get_result();
$stmt->close();

$metaTitle = $club['club_name'];
$metaDescription = truncate_text($club['description'] ?: ($club['club_name'] . ' ' . t('meta_club_fallback_desc') . ' ' . $club['city'] . ' ' . t('meta_club_fallback_desc2') . ' ' . $totalRows . ' ' . t('meta_club_fallback_desc3')), 160);
$metaUrlPath = 'club/' . $club['slug'];
$activePublicMenu = 'clubs';

require_once __DIR__ . '/includes/public/header.php';
?>

<section class="profile-header">
    <div class="container">
        <nav class="pub-breadcrumb mb-3">
            <a href="<?= BASE_URL ?>/index.php"><?= e(t('breadcrumb_home')) ?></a><span class="divider">/</span>
            <a href="<?= BASE_URL ?>/clubs.php"><?= e(t('breadcrumb_clubs')) ?></a><span class="divider">/</span>
            <span class="text-white"><?= e($club['club_name']) ?></span>
        </nav>
    </div>
</section>

<div class="container">
    <div class="profile-card p-4 p-md-5 fade-up">
        <div class="row align-items-center g-4">
            <div class="col-md-auto text-center">
                <?php if (!empty($club['logo'])): ?>
                    <div style="width:110px;height:110px;border-radius:1rem;background:#fff;border:3px solid <?= e($club['primary_color'] ?: '#1d5fd6') ?>;box-shadow:0 8px 20px rgba(16,24,40,.1);display:flex;align-items:center;justify-content:center;overflow:hidden;margin:0 auto;">
                        <img src="<?= e(CLUB_UPLOAD_URL . $club['logo']) ?>" alt="<?= e($club['club_name']) ?>"
                             style="max-width:78%;max-height:78%;object-fit:contain;">
                    </div>
                <?php else: ?>
                    <div class="club-icon" style="width:100px;height:100px;font-size:2.5rem;background:linear-gradient(135deg, <?= e($club['primary_color'] ?: '#1d5fd6') ?>, <?= e($club['secondary_color'] ?: '#0b2c6b') ?>);margin:0 auto;">
                        <i class="bi bi-shield-shaded"></i>
                    </div>
                <?php endif; ?>
            </div>
            <div class="col-md">
                <h1 class="fw-bold mb-2"><?= e($club['club_name']) ?></h1>
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <span class="badge bg-light text-dark px-3 py-2"><i class="bi bi-geo-alt me-1"></i><?= e($club['city']) ?></span>
                    <span class="badge badge-soft-blue px-3 py-2"><?= (int)$totalRows ?> <?= e(t('players_count_suffix')) ?></span>
                </div>
                <?php if (!empty($club['description'])): ?>
                    <p class="text-muted mb-0"><?= nl2br(e($club['description'])) ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<section class="section">
    <div class="container">
        <h5 class="fw-bold mb-4 fade-up"><i class="bi bi-people-fill me-2"></i><?= e(t('players_from_club_title')) ?></h5>

        <?php if ($players->num_rows === 0): ?>
            <div class="empty-state"><i class="bi bi-people d-block mb-2"></i><?= e(t('no_players_in_club')) ?></div>
        <?php else: ?>
            <div class="row g-4">
                <?php while ($p = $players->fetch_assoc()): ?>
                    <div class="col-6 col-md-4 col-lg-3 fade-up">
                        <a href="<?= BASE_URL ?>/player/<?= e($p['slug']) ?>" class="pub-card player-card d-block h-100">
                            <div class="player-photo-wrap" style="<?= player_photo_border_style($club['primary_color'], $club['secondary_color']) ?>">
                                <img src="<?= $p['photo'] ? e(UPLOAD_URL . $p['photo']) : BASE_URL . '/assets/img/default-avatar.svg' ?>" alt="<?= e($p['full_name']) ?>">
                            </div>
                            <div class="card-body">
                                <h6 class="fw-bold text-dark mb-1"><?= e($p['full_name']) ?></h6>
                                <span class="badge <?= $p['gender'] === 'Male' ? 'badge-soft-blue' : 'badge-soft-pink' ?>"><?= e(t_gender($p['gender'])) ?></span>
                            </div>
                        </a>
                    </div>
                <?php endwhile; ?>
            </div>

            <div class="mt-5">
                <?php
                $baseUrl = BASE_URL . '/club/' . $club['slug'] . '?';
                render_pagination($page, $totalPages, $baseUrl, t('pagination_prev'), t('pagination_next'));
                ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/public/footer.php'; ?>
