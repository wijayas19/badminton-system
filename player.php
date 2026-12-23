<?php
/**
 * player.php
 * Public player profile page. Accessible via /player/{slug} (rewritten by .htaccess)
 * or directly as player.php?slug=...
 */
require_once __DIR__ . '/config/config.php';

$slug = clean_input($_GET['slug'] ?? '');

if ($slug === '') {
    header('Location: ' . BASE_URL . '/players.php');
    exit;
}

$stmt = $conn->prepare("SELECT p.*, c.club_name, c.slug AS club_slug, c.city, c.logo AS club_logo, c.primary_color, c.secondary_color
                         FROM players p LEFT JOIN clubs c ON p.club_id = c.id
                         WHERE p.slug = ? LIMIT 1");
$stmt->bind_param('s', $slug);
$stmt->execute();
$player = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$player) {
    http_response_code(404);
    $metaTitle = t('player_not_found_title');
    $activePublicMenu = 'players';
    require_once __DIR__ . '/includes/public/header.php';
    echo '<div class="section"><div class="container empty-state"><i class="bi bi-emoji-frown d-block mb-2"></i><h4>' . e(t('player_not_found_heading')) . '</h4><p>' . e(t('player_not_found_desc')) . '</p><a href="' . BASE_URL . '/players.php" class="btn btn-pub-primary mt-2">' . e(t('back_to_players')) . '</a></div></div>';
    require_once __DIR__ . '/includes/public/footer.php';
    exit;
}

// Other players from the same club (related)
$related = null;
if ($player['club_id']) {
    $stmt = $conn->prepare("SELECT id, full_name, slug, photo, gender, birth_date FROM players
                             WHERE club_id = ? AND id != ? ORDER BY RAND() LIMIT 4");
    $stmt->bind_param('ii', $player['club_id'], $player['id']);
    $stmt->execute();
    $related = $stmt->get_result();
    $stmt->close();
}

// ----- ELO ratings + manual grade for every APPLICABLE category -----
// Only active categories are shown (Singles / Mixed Doubles / Women's
// Doubles Junior are deactivated — see ELO_CATEGORIES_ACTIVE in
// config.php), unless the player already has real recorded matches in a
// deactivated category — then it still shows, so no history is hidden.
//
// On top of that, Men's/Women's Doubles vs their "_junior" counterpart
// is filtered by the player's current age (20+ = adult category only,
// 19 and under = Junior category only — see is_category_age_applicable()
// and JUNIOR_MAX_AGE in includes/elo.php), again unless the player
// already has real matches recorded there.
$playerAge = calculate_age($player['birth_date']);
$ratings = [];
foreach (get_applicable_categories($player['gender']) as $key) {
    $r = get_player_rating_readonly($conn, (int)$player['id'], $key);
    $hasHistory = (int)$r['matches_played'] > 0;

    if (!array_key_exists($key, ELO_CATEGORIES_ACTIVE) && !$hasHistory) {
        continue;
    }
    if (!is_category_age_applicable($playerAge, $key) && !$hasHistory) {
        continue;
    }

    $r['category_key'] = $key;
    $r['category_label'] = t_category($key);
    $ratings[] = $r;
}

$totalMatches = count_player_matches($conn, (int)$player['id']);
$matchHistory = $totalMatches > 0 ? get_player_match_history($conn, (int)$player['id'], 8, 0) : [];
$partnerHistory = $totalMatches > 0 ? get_partner_history($conn, (int)$player['id'], 5) : [];
$headToHead = $totalMatches > 0 ? get_head_to_head($conn, (int)$player['id'], 5) : [];
$eventHistory = get_player_event_history($conn, (int)$player['id']);

$photoUrl = $player['photo'] ? UPLOAD_URL . $player['photo'] : '';
$metaTitle = $player['full_name'];
$metaDescription = $player['full_name'] . ' - ' . ($player['club_name'] ?? t('meta_independent_player')) . '. ' . t_gender($player['gender']) . '.';
$metaImage = $photoUrl ? site_base_url() . '/uploads/players/' . $player['photo'] : '';
$metaUrlPath = 'player/' . $player['slug'];
$activePublicMenu = 'players';

require_once __DIR__ . '/includes/public/header.php';
?>

<section class="profile-header">
    <div class="container">
        <nav class="pub-breadcrumb mb-3">
            <a href="<?= BASE_URL ?>/index.php"><?= e(t('breadcrumb_home')) ?></a><span class="divider">/</span>
            <a href="<?= BASE_URL ?>/players.php"><?= e(t('breadcrumb_players')) ?></a><span class="divider">/</span>
            <span class="text-white"><?= e($player['full_name']) ?></span>
        </nav>
    </div>
</section>

<div class="container">
    <div class="profile-card p-4 p-md-5 fade-up">
        <div class="row align-items-center g-4">
            <div class="col-md-auto text-center">
                <img src="<?= $photoUrl ? e($photoUrl) : BASE_URL . '/assets/img/default-avatar.svg' ?>"
                     class="profile-photo" style="<?= player_photo_border_style($player['primary_color'] ?? null, $player['secondary_color'] ?? null) ?>" alt="<?= e($player['full_name']) ?>">
            </div>
            <div class="col-md">
                <h1 class="fw-bold mb-2"><?= e($player['full_name']) ?></h1>
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <span class="badge <?= $player['gender'] === 'Male' ? 'badge-soft-blue' : 'badge-soft-pink' ?> px-3 py-2"><?= e(t_gender($player['gender'])) ?></span>
                    <?php if ($player['club_name']): ?>
                        <a href="<?= BASE_URL ?>/club/<?= e($player['club_slug']) ?>" class="badge bg-light text-dark px-3 py-2 text-decoration-none">
                            <i class="bi bi-shield-shaded me-1"></i><?= e($player['club_name']) ?>
                        </a>
                    <?php endif; ?>
                </div>
                <p class="text-muted mb-0">
                    <?= e(t('joined_community_on')) ?> <?= date('d M Y', strtotime($player['created_at'])) ?>.
                </p>
            </div>
        </div>
    </div>
</div>

<section class="section">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-7 fade-up">
                <div class="pub-card p-4 h-100">
                    <h5 class="fw-bold mb-3"><i class="bi bi-person-lines-fill me-2"></i><?= e(t('player_information_title')) ?></h5>
                    <table class="table table-borderless mb-0">
                        <tr><th style="width:160px;"><?= e(t('label_full_name')) ?></th><td><?= e($player['full_name']) ?></td></tr>
                        <tr><th><?= e(t('label_gender')) ?></th><td><?= e(t_gender($player['gender'])) ?></td></tr>
                        <tr><th><?= e(t('label_club')) ?></th><td><?= $player['club_name'] ? e($player['club_name']) . ' — ' . e($player['city']) : e(t('label_no_club')) ?></td></tr>
                        <?php if (!empty($player['address'])): ?>
                            <tr><th><?= e(t('label_address')) ?></th><td><?= nl2br(e($player['address'])) ?></td></tr>
                        <?php endif; ?>
                        <tr><th><?= e(t('label_joined')) ?></th><td><?= date('d M Y', strtotime($player['created_at'])) ?></td></tr>
                    </table>
                </div>
            </div>
            <div class="col-lg-5 fade-up">
                <div class="pub-card p-4 h-100">
                    <h5 class="fw-bold mb-3"><i class="bi bi-bar-chart-line me-2"></i><?= e(t('elo_ratings_title')) ?></h5>
                    <?php if (empty($ratings)): ?>
                        <div class="stat-placeholder">
                            <i class="bi bi-hourglass-split d-block mb-2 fs-3"></i>
                            <?= e(t('no_matches_recorded')) ?>
                        </div>
                    <?php else: ?>
                        <?php foreach ($ratings as $r): ?>
                            <div class="d-flex justify-content-between align-items-center py-2 <?= $r !== end($ratings) ? 'border-bottom' : '' ?>">
                                <div>
                                    <div class="fw-medium"><?= e($r['category_label']) ?></div>
                                    <div class="text-muted small"><?= (int)$r['matches_played'] ?> <?= e(t('matches_suffix')) ?> &middot; <?= (int)$r['wins'] ?>W-<?= (int)$r['losses'] ?>L</div>
                                </div>
                                <div class="text-end">
                                    <span class="badge <?= get_grade_badge_class($r['grade']) ?> mb-1"><?= e(t('grade_prefix')) ?> <?= e($r['grade']) ?></span>
                                    <div class="fw-bold text-dark"><?= (int)$r['rating'] ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if (!empty($matchHistory)): ?>
        <div class="mt-4 fade-up">
            <div class="pub-card p-4">
                <h5 class="fw-bold mb-3"><i class="bi bi-clock-history me-2"></i><?= e(t('recent_match_history_title')) ?></h5>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr class="text-muted small text-uppercase">
                                <th><?= e(t('th_date')) ?></th>
                                <th><?= e(t('th_category')) ?></th>
                                <th><?= e(t('th_partner')) ?></th>
                                <th><?= e(t('th_opponents')) ?></th>
                                <th><?= e(t('th_score')) ?></th>
                                <th><?= e(t('th_result')) ?></th>
                                <th class="text-end"><?= e(t('th_rating')) ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($matchHistory as $m): ?>
                                <tr>
                                    <td class="small"><?= date('d M Y', strtotime($m['match_date'])) ?></td>
                                    <td><span class="badge bg-light text-dark border"><?= e(t_category($m['category'])) ?></span></td>
                                    <td class="small">
                                        <?php if ($m['partner']): ?>
                                            <a href="<?= BASE_URL ?>/player/<?= e($m['partner']['slug']) ?>" class="text-dark"><?= e($m['partner']['full_name']) ?></a>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small">
                                        <?php foreach ($m['opponents'] as $i => $opp): ?>
                                            <?= $i > 0 ? ' &amp; ' : '' ?><a href="<?= BASE_URL ?>/player/<?= e($opp['slug']) ?>" class="text-dark"><?= e($opp['full_name']) ?></a>
                                        <?php endforeach; ?>
                                    </td>
                                    <td class="small text-muted"><?= e($m['score_team1'] ?: '-') ?> / <?= e($m['score_team2'] ?: '-') ?></td>
                                    <td>
                                        <span class="badge <?= $m['won'] ? 'bg-success' : 'bg-danger' ?>"><?= $m['won'] ? e(t('result_win')) : e(t('result_loss')) ?></span>
                                    </td>
                                    <td class="text-end small fw-medium <?= (int)$m['rating_change'] >= 0 ? 'text-success' : 'text-danger' ?>">
                                        <?= (int)$m['rating_change'] >= 0 ? '+' : '' ?><?= (int)$m['rating_change'] ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($totalMatches > count($matchHistory)): ?>
                    <p class="text-muted small mt-2 mb-0"><?= e(t('showing_x_of_y_matches')) ?> <?= count($matchHistory) ?> <?= e(t('of_total_matches')) ?> <?= $totalMatches ?> <?= e(t('total_matches_suffix')) ?></p>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($eventHistory)): ?>
        <div class="mt-4 fade-up">
            <div class="pub-card p-4">
                <h5 class="fw-bold mb-3"><i class="bi bi-calendar-event me-2"></i><?= e(t('event_history_title')) ?></h5>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr class="text-muted small text-uppercase">
                                <th><?= e(t('th_event')) ?></th>
                                <th><?= e(t('th_date')) ?></th>
                                <th><?= e(t('th_category')) ?></th>
                                <th><?= e(t('th_partner')) ?></th>
                                <th><?= e(t('th_achievement')) ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($eventHistory as $eh): ?>
                                <tr>
                                    <td class="fw-medium">
                                        <a href="<?= BASE_URL ?>/event/<?= e($eh['event_slug']) ?>" class="text-dark text-decoration-none"><?= e($eh['event_name']) ?></a>
                                        <?php if (!empty($eh['location'])): ?>
                                            <div class="text-muted small"><i class="bi bi-geo-alt"></i> <?= e($eh['location']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small text-muted">
                                        <?= date('d M Y', strtotime($eh['start_date'])) ?>
                                        <?php if (!empty($eh['end_date']) && $eh['end_date'] !== $eh['start_date']): ?>
                                            &ndash; <?= date('d M Y', strtotime($eh['end_date'])) ?>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="badge bg-light text-dark border"><?= e($eh['category']) ?></span></td>
                                    <td class="small">
                                        <?php if (!empty($eh['partner_name'])): ?>
                                            <a href="<?= BASE_URL ?>/player/<?= e($eh['partner_slug']) ?>" class="text-dark"><?= e($eh['partner_name']) ?></a>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($eh['achievement'])): ?>
                                            <span class="badge <?= get_achievement_badge_class($eh['achievement']) ?>"><?= e($eh['achievement']) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($partnerHistory) || !empty($headToHead)): ?>
        <div class="row g-4 mt-1">
            <?php if (!empty($partnerHistory)): ?>
            <div class="col-md-6 fade-up">
                <div class="pub-card p-4 h-100">
                    <h6 class="fw-bold mb-3"><i class="bi bi-people me-2"></i><?= e(t('frequent_partners_title')) ?></h6>
                    <?php foreach ($partnerHistory as $p): ?>
                        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                            <a href="<?= BASE_URL ?>/player/<?= e($p['slug']) ?>" class="text-dark text-decoration-none d-flex align-items-center">
                                <img src="<?= $p['photo'] ? e(UPLOAD_URL . $p['photo']) : BASE_URL . '/assets/img/default-avatar.svg' ?>" class="rounded-circle me-2" style="width:32px;height:32px;object-fit:cover;" alt="">
                                <?= e($p['full_name']) ?>
                            </a>
                            <span class="text-muted small"><?= (int)$p['times_played'] ?>x &middot; <?= (int)$p['wins_together'] ?>W</span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($headToHead)): ?>
            <div class="col-md-6 fade-up">
                <div class="pub-card p-4 h-100">
                    <h6 class="fw-bold mb-3"><i class="bi bi-people-fill me-2"></i><?= e(t('most_faced_opponents_title')) ?></h6>
                    <?php foreach ($headToHead as $p): ?>
                        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                            <a href="<?= BASE_URL ?>/player/<?= e($p['slug']) ?>" class="text-dark text-decoration-none d-flex align-items-center">
                                <img src="<?= $p['photo'] ? e(UPLOAD_URL . $p['photo']) : BASE_URL . '/assets/img/default-avatar.svg' ?>" class="rounded-circle me-2" style="width:32px;height:32px;object-fit:cover;" alt="">
                                <?= e($p['full_name']) ?>
                            </a>
                            <span class="text-muted small"><?= (int)$p['times_played'] ?>x &middot; <?= (int)$p['wins_against'] ?>W</span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($related && $related->num_rows > 0): ?>
            <div class="mt-5 fade-up">
                <h5 class="fw-bold mb-3"><?= e(t('other_players_from')) ?> <?= e($player['club_name']) ?></h5>
                <div class="row g-4">
                    <?php while ($r = $related->fetch_assoc()): ?>
                        <div class="col-6 col-lg-3">
                            <a href="<?= BASE_URL ?>/player/<?= e($r['slug']) ?>" class="pub-card player-card d-block h-100">
                                <div class="player-photo-wrap">
                                    <img src="<?= $r['photo'] ? e(UPLOAD_URL . $r['photo']) : BASE_URL . '/assets/img/default-avatar.svg' ?>" alt="<?= e($r['full_name']) ?>">
                                </div>
                                <div class="card-body">
                                    <h6 class="fw-bold text-dark mb-1"><?= e($r['full_name']) ?></h6>
                                    <span class="badge <?= $r['gender'] === 'Male' ? 'badge-soft-blue' : 'badge-soft-pink' ?>"><?= e(t_gender($r['gender'])) ?></span>
                                </div>
                            </a>
                        </div>
                    <?php endwhile; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/public/footer.php'; ?>
