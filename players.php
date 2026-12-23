<?php
/**
 * players.php
 * Public player directory.
 */
require_once __DIR__ . '/config/config.php';

$search = clean_input($_GET['search'] ?? '');
$clubFilter = (int)($_GET['club'] ?? 0);
$genderFilter = in_array($_GET['gender'] ?? '', ['Male', 'Female'], true) ? $_GET['gender'] : '';

$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 12;
$offset = ($page - 1) * $limit;

$conditions = [];
$params = [];
$types = '';

if ($search !== '') {
    $conditions[] = 'p.full_name LIKE ?';
    $params[] = "%{$search}%";
    $types .= 's';
}
if ($clubFilter > 0) {
    $conditions[] = 'p.club_id = ?';
    $params[] = $clubFilter;
    $types .= 'i';
}
if ($genderFilter !== '') {
    $conditions[] = 'p.gender = ?';
    $params[] = $genderFilter;
    $types .= 's';
}
$whereSql = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

$countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM players p {$whereSql}");
if ($types) $countStmt->bind_param($types, ...$params);
$countStmt->execute();
$totalRows = $countStmt->get_result()->fetch_assoc()['total'];
$totalPages = (int)ceil($totalRows / $limit);
$countStmt->close();

$sql = "SELECT p.id, p.full_name, p.slug, p.photo, p.gender, c.club_name, c.primary_color, c.secondary_color
        FROM players p LEFT JOIN clubs c ON p.club_id = c.id
        {$whereSql} ORDER BY p.full_name ASC LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
$allParams = $params;
$allParams[] = $limit;
$allParams[] = $offset;
$stmt->bind_param($types . 'ii', ...$allParams);
$stmt->execute();
$players = $stmt->get_result();
$stmt->close();

$clubs = $conn->query("SELECT id, club_name FROM clubs ORDER BY club_name ASC");

$metaTitle = t('meta_players_title');
$metaDescription = t('meta_players_desc');
$metaUrlPath = 'players.php';
$activePublicMenu = 'players';

require_once __DIR__ . '/includes/public/header.php';
?>

<section class="profile-header py-5">
    <div class="container">
        <h1 class="fw-bold mb-1"><?= e(t('players_page_title')) ?></h1>
        <p class="mb-0 opacity-75"><?= e(t('players_page_subtitle')) ?></p>
    </div>
</section>

<section class="section pt-4">
    <div class="container">
        <!-- ===== Filters ===== -->
        <form method="GET" class="row g-2 mb-4 pub-card p-3 fade-up">
            <div class="col-md-5">
                <input type="text" name="search" class="form-control" placeholder="<?= e(t('players_search_placeholder')) ?>" value="<?= e($search) ?>">
            </div>
            <div class="col-md-3">
                <select name="club" class="form-select">
                    <option value="0"><?= e(t('all_clubs_option')) ?></option>
                    <?php while ($c = $clubs->fetch_assoc()): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= $clubFilter === (int)$c['id'] ? 'selected' : '' ?>>
                            <?= e($c['club_name']) ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="gender" class="form-select">
                    <option value=""><?= e(t('all_genders_option')) ?></option>
                    <option value="Male" <?= $genderFilter === 'Male' ? 'selected' : '' ?>><?= e(t('gender_male')) ?></option>
                    <option value="Female" <?= $genderFilter === 'Female' ? 'selected' : '' ?>><?= e(t('gender_female')) ?></option>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-pub-primary w-100"><i class="bi bi-search me-1"></i><?= e(t('filter_btn')) ?></button>
            </div>
        </form>

        <?php if ($players->num_rows === 0): ?>
            <div class="empty-state"><i class="bi bi-people d-block mb-2"></i><?= e(t('no_players_found')) ?></div>
        <?php else: ?>
            <div class="row g-4">
                <?php while ($p = $players->fetch_assoc()): ?>
                    <div class="col-6 col-md-4 col-lg-3 fade-up">
                        <a href="<?= BASE_URL ?>/player/<?= e($p['slug']) ?>" class="pub-card player-card d-block h-100">
                            <div class="player-photo-wrap" style="<?= player_photo_border_style($p['primary_color'] ?? null, $p['secondary_color'] ?? null) ?>">
                                <img src="<?= $p['photo'] ? e(UPLOAD_URL . $p['photo']) : BASE_URL . '/assets/img/default-avatar.svg' ?>" alt="<?= e($p['full_name']) ?>">
                            </div>
                            <div class="card-body">
                                <h6 class="fw-bold text-dark mb-1"><?= e($p['full_name']) ?></h6>
                                <p class="text-muted small mb-2"><?= e($p['club_name'] ?? t('label_no_club')) ?></p>
                                <span class="badge <?= $p['gender'] === 'Male' ? 'badge-soft-blue' : 'badge-soft-pink' ?>"><?= e(t_gender($p['gender'])) ?></span>
                            </div>
                        </a>
                    </div>
                <?php endwhile; ?>
            </div>

            <div class="mt-5">
                <?php
                $baseUrl = 'players.php?' . http_build_query(['search' => $search, 'club' => $clubFilter, 'gender' => $genderFilter]) . '&';
                render_pagination($page, $totalPages, $baseUrl, t('pagination_prev'), t('pagination_next'));
                ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/public/footer.php'; ?>
