<?php
/**
 * rankings.php
 * Public leaderboard — every registered player's ELO rating, ranked
 * per active category (Men's Doubles / Women's Doubles / Men's Doubles
 * Junior — see ELO_CATEGORIES_ACTIVE in config.php), with an optional
 * Grade (A/B/C/D) sub-filter within each category, plus each player's
 * club and win-loss record.
 * Pulled straight from `player_ratings` — nothing here is entered by
 * hand, it just reflects whatever the ELO engine (includes/elo.php)
 * has already computed from Match Record history.
 */
require_once __DIR__ . '/config/config.php';

$category = $_GET['category'] ?? 'mens_doubles';
if (!array_key_exists($category, ELO_CATEGORIES_ACTIVE)) {
    $category = array_key_first(ELO_CATEGORIES_ACTIVE);
}

// Optional Grade sub-filter within the category (All / Grade A / B / C / D).
$grade = $_GET['grade'] ?? '';
if (!in_array($grade, PLAYER_GRADES, true)) {
    $grade = '';
}

$clubFilter = (int)($_GET['club'] ?? 0);
$search = clean_input($_GET['search'] ?? '');

$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 25;
$offset = ($page - 1) * $limit;

// Only players who can actually play this category (gender-gated for
// mens_doubles / womens_doubles and their Junior variants — see
// is_category_applicable() in includes/elo.php) AND who have at least
// one recorded match in it — an unplayed default rating isn't a
// meaningful "ranking" entry.
$conditions = ['pr.category = ?', 'pr.matches_played > 0'];
$params = [$category];
$types = 's';

if ($grade !== '') {
    $conditions[] = 'pr.grade = ?';
    $params[] = $grade;
    $types .= 's';
}
if ($clubFilter > 0) {
    $conditions[] = 'p.club_id = ?';
    $params[] = $clubFilter;
    $types .= 'i';
}
if ($search !== '') {
    $conditions[] = 'p.full_name LIKE ?';
    $params[] = "%{$search}%";
    $types .= 's';
}
$whereSql = 'WHERE ' . implode(' AND ', $conditions);

$countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM player_ratings pr JOIN players p ON pr.player_id = p.id {$whereSql}");
$countStmt->bind_param($types, ...$params);
$countStmt->execute();
$totalRows = $countStmt->get_result()->fetch_assoc()['total'];
$totalPages = max(1, (int)ceil($totalRows / $limit));
$countStmt->close();

$sql = "SELECT p.id, p.full_name, p.slug, p.photo, p.gender, c.club_name,
               pr.rating, pr.grade, pr.matches_played, pr.wins, pr.losses
        FROM player_ratings pr
        JOIN players p ON pr.player_id = p.id
        LEFT JOIN clubs c ON p.club_id = c.id
        {$whereSql}
        ORDER BY pr.rating DESC, pr.wins DESC, p.full_name ASC
        LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
$allParams = array_merge($params, [$limit, $offset]);
$stmt->bind_param($types . 'ii', ...$allParams);
$stmt->execute();
$rankings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$clubs = $conn->query("SELECT id, club_name FROM clubs ORDER BY club_name ASC");

$metaTitle = t('meta_rankings_title_prefix') . ' — ' . t_category_grade($category, $grade ?: null);
$metaDescription = t('meta_rankings_desc_prefix') . ' ' . t_category_grade($category, $grade ?: null) . ', ' . t('meta_rankings_desc_suffix');
$metaUrlPath = 'rankings.php';
$activePublicMenu = 'rankings';

// Helper to build a rankings URL that keeps the other current filters.
function rankings_url(string $category, string $grade, int $club, string $search): string
{
    $qs = ['category' => $category];
    if ($grade !== '') $qs['grade'] = $grade;
    if ($club > 0) $qs['club'] = $club;
    if ($search !== '') $qs['search'] = $search;
    return BASE_URL . '/rankings.php?' . http_build_query($qs);
}

require_once __DIR__ . '/includes/public/header.php';
?>

<section class="profile-header py-5">
    <div class="container">
        <h1 class="fw-bold mb-1"><i class="bi bi-bar-chart-fill me-2"></i><?= e(t('rankings_page_title')) ?></h1>
        <p class="mb-0 opacity-75"><?= e(t('rankings_page_subtitle')) ?></p>
    </div>
</section>

<section class="section pt-4">
    <div class="container">

        <!-- ===== Category tabs ===== -->
        <div class="d-flex flex-wrap gap-2 mb-3 fade-up">
            <?php foreach (ELO_CATEGORIES_ACTIVE as $key => $label): ?>
                <a href="<?= rankings_url($key, $grade, $clubFilter, $search) ?>"
                   class="btn btn-sm <?= $category === $key ? 'btn-pub-primary' : 'btn-outline-secondary' ?> rounded-pill px-3">
                    <?= e(t_category($key)) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <!-- ===== Grade tabs (within the selected category) ===== -->
        <div class="d-flex flex-wrap align-items-center gap-2 mb-4 fade-up">
            <span class="text-muted small text-uppercase me-1"><?= e(t('grade_label_colon')) ?></span>
            <a href="<?= rankings_url($category, '', $clubFilter, $search) ?>"
               class="btn btn-sm <?= $grade === '' ? 'btn-pub-primary' : 'btn-outline-secondary' ?> rounded-pill px-3">
                <?= e(t('all_grades_option')) ?>
            </a>
            <?php foreach (PLAYER_GRADES as $g): ?>
                <a href="<?= rankings_url($category, $g, $clubFilter, $search) ?>"
                   class="btn btn-sm <?= $grade === $g ? 'btn-pub-primary' : 'btn-outline-secondary' ?> rounded-pill px-3">
                    <?= e(t('grade_prefix')) ?> <?= e($g) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <!-- ===== Filters ===== -->
        <form method="GET" class="row g-2 mb-4 pub-card p-3 fade-up">
            <input type="hidden" name="category" value="<?= e($category) ?>">
            <input type="hidden" name="grade" value="<?= e($grade) ?>">
            <div class="col-md-6">
                <input type="text" name="search" class="form-control" placeholder="<?= e(t('players_search_placeholder')) ?>" value="<?= e($search) ?>">
            </div>
            <div class="col-md-4">
                <select name="club" class="form-select">
                    <option value="0"><?= e(t('all_clubs_pb_option')) ?></option>
                    <?php while ($c = $clubs->fetch_assoc()): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= $clubFilter === (int)$c['id'] ? 'selected' : '' ?>>
                            <?= e($c['club_name']) ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-pub-primary w-100"><i class="bi bi-search me-1"></i><?= e(t('filter_btn')) ?></button>
            </div>
        </form>

        <?php if (empty($rankings)): ?>
            <div class="empty-state fade-up">
                <i class="bi bi-bar-chart d-block mb-2"></i>
                <?= e(t('empty_no_ranked')) ?> <?= e(t_category_grade($category, $grade ?: null)) ?>
                <?= $clubFilter || $search !== '' ? ' ' . e(t('no_ranked_players_filtered_suffix')) : '' ?>.
                <p class="text-muted small mt-2 mb-0"><?= e(t('ranking_hint')) ?></p>
            </div>
        <?php else: ?>

            <div class="pub-card p-0 fade-up overflow-hidden">
                <div class="table-responsive">
                    <table class="table align-middle mb-0 ranking-table">
                        <thead class="table-light">
                            <tr class="text-muted small text-uppercase">
                                <th class="text-center" style="width:64px;">#</th>
                                <th><?= e(t('th_player')) ?></th>
                                <th><?= e(t('th_club_pb')) ?></th>
                                <th class="text-center"><?= e(t('th_grade')) ?></th>
                                <th class="text-end"><?= e(t('th_rating')) ?></th>
                                <th class="text-center"><?= t('th_win_loss') ?></th>
                                <th class="text-center"><?= e(t('th_win_pct')) ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rankings as $i => $r):
                                $rank = $offset + $i + 1;
                                $winRate = $r['matches_played'] > 0 ? round(($r['wins'] / $r['matches_played']) * 100) : 0;
                                $rankBadge = match (true) {
                                    $rank === 1 => 'rank-gold',
                                    $rank === 2 => 'rank-silver',
                                    $rank === 3 => 'rank-bronze',
                                    default => '',
                                };
                            ?>
                                <tr>
                                    <td class="text-center">
                                        <span class="rank-pill <?= $rankBadge ?>"><?= $rank ?></span>
                                    </td>
                                    <td>
                                        <a href="<?= BASE_URL ?>/player/<?= e($r['slug']) ?>" class="d-flex align-items-center gap-2 text-dark">
                                            <img src="<?= $r['photo'] ? e(UPLOAD_URL . $r['photo']) : BASE_URL . '/assets/img/default-avatar.svg' ?>"
                                                 alt="<?= e($r['full_name']) ?>" class="rounded-circle" width="36" height="36" style="object-fit:cover;">
                                            <span class="fw-medium"><?= e($r['full_name']) ?></span>
                                        </a>
                                    </td>
                                    <td class="small text-muted"><?= e($r['club_name'] ?? '—') ?></td>
                                    <td class="text-center">
                                        <span class="badge <?= get_grade_badge_class($r['grade']) ?>"><?= e($r['grade']) ?></span>
                                    </td>
                                    <td class="text-end fw-bold"><?= (int)$r['rating'] ?></td>
                                    <td class="text-center small">
                                        <span class="text-success fw-medium"><?= (int)$r['wins'] ?></span>&ndash;<span class="text-danger fw-medium"><?= (int)$r['losses'] ?></span>
                                        <span class="text-muted">(<?= (int)$r['matches_played'] ?>)</span>
                                    </td>
                                    <td class="text-center small"><?= $winRate ?>%</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-4">
                <?php
                $baseUrl = 'rankings.php?' . http_build_query(['category' => $category, 'grade' => $grade, 'club' => $clubFilter, 'search' => $search]) . '&';
                render_pagination($page, $totalPages, $baseUrl, t('pagination_prev'), t('pagination_next'));
                ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<style>
.rank-pill {
    display: inline-flex; align-items: center; justify-content: center;
    width: 30px; height: 30px; border-radius: 50%;
    background: #eef1f6; color: var(--pub-navy); font-weight: 700; font-size: .85rem;
}
.rank-pill.rank-gold   { background: #f5c344; color: #6b4c00; }
.rank-pill.rank-silver { background: #d9dee5; color: #3a3f47; }
.rank-pill.rank-bronze { background: #e0ae7e; color: #5a3313; }
.ranking-table tbody tr:hover { background: #f9fafc; }
</style>

<?php require_once __DIR__ . '/includes/public/footer.php'; ?>
