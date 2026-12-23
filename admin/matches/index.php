<?php
/**
 * admin/matches/index.php
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Matches & Ratings';
$activeMenu = 'matches';

$category = array_key_exists($_GET['category'] ?? '', ELO_CATEGORIES) ? $_GET['category'] : '';
$playerId = (int)($_GET['player_id'] ?? 0);
$eventId = (int)($_GET['event_id'] ?? 0);

$eventList = $conn->query("SELECT id, event_name FROM events ORDER BY start_date DESC, id DESC")->fetch_all(MYSQLI_ASSOC);

$page = max(1, (int)($_GET['page'] ?? 1));
$limit = ITEMS_PER_PAGE;
$offset = ($page - 1) * $limit;

$conditions = [];
$params = [];
$types = '';

if ($category !== '') {
    $conditions[] = 'm.category = ?';
    $params[] = $category;
    $types .= 's';
}
if ($playerId > 0) {
    $conditions[] = 'EXISTS (SELECT 1 FROM match_players mp2 WHERE mp2.match_id = m.id AND mp2.player_id = ?)';
    $params[] = $playerId;
    $types .= 'i';
}
if ($eventId > 0) {
    $conditions[] = 'm.event_id = ?';
    $params[] = $eventId;
    $types .= 'i';
}
$whereSql = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

$countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM matches m {$whereSql}");
if ($types) $countStmt->bind_param($types, ...$params);
$countStmt->execute();
$totalRows = $countStmt->get_result()->fetch_assoc()['total'];
$totalPages = (int)ceil($totalRows / $limit);
$countStmt->close();

$sql = "SELECT m.*, ev.event_name, MIN(bm.category) AS bracket_category,
        GROUP_CONCAT(CASE WHEN mp.team = 1 THEN p.full_name END SEPARATOR ' & ') AS team1_names,
        GROUP_CONCAT(CASE WHEN mp.team = 2 THEN p.full_name END SEPARATOR ' & ') AS team2_names
        FROM matches m
        JOIN match_players mp ON mp.match_id = m.id
        JOIN players p ON mp.player_id = p.id
        LEFT JOIN events ev ON m.event_id = ev.id
        LEFT JOIN bracket_matches bm ON bm.id = m.bracket_match_id
        {$whereSql}
        GROUP BY m.id
        ORDER BY m.match_date DESC, m.id DESC
        LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
$allParams = $params;
$allParams[] = $limit;
$allParams[] = $offset;
$stmt->bind_param($types . 'ii', ...$allParams);
$stmt->execute();
$matches = $stmt->get_result();
$stmt->close();

$playerFilterName = null;
if ($playerId > 0) {
    $stmt = $conn->prepare("SELECT full_name FROM players WHERE id = ?");
    $stmt->bind_param('i', $playerId);
    $stmt->execute();
    $r = $stmt->get_result()->fetch_assoc();
    $playerFilterName = $r['full_name'] ?? null;
    $stmt->close();
}

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>
<main class="app-content">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <h3 class="fw-bold mb-0"><i class="bi bi-trophy me-2"></i>Matches &amp; Ratings</h3>
        <div class="d-flex gap-2">
            <form action="recalculate.php" method="POST" onsubmit="return confirm('Recalculate ALL player ratings from full match history? This may take a moment.');">
                <input type="hidden" name="csrf_token" value="<?= e(generate_csrf_token()) ?>">
                <button type="submit" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-repeat me-1"></i>Recalculate Ratings
                </button>
            </form>
            <a href="create.php" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Record Match</a>
        </div>
    </div>

    <?php display_flash(); ?>

    <div class="card">
        <div class="card-body">
            <?php if ($playerFilterName): ?>
                <div class="alert alert-info d-flex justify-content-between align-items-center">
                    <span>Showing matches for <strong><?= e($playerFilterName) ?></strong></span>
                    <a href="index.php" class="btn btn-sm btn-outline-secondary">Clear filter</a>
                </div>
            <?php endif; ?>

            <form method="GET" class="row g-2 mb-3">
                <div class="col-sm-6 col-md-4">
                    <select name="category" class="form-select">
                        <option value="">All Categories</option>
                        <?php foreach (ELO_CATEGORIES as $key => $label): ?>
                            <option value="<?= e($key) ?>" <?= $category === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-sm-6 col-md-4">
                    <select name="event_id" class="form-select">
                        <option value="">All Events</option>
                        <?php foreach ($eventList as $ev): ?>
                            <option value="<?= (int)$ev['id'] ?>" <?= $eventId === (int)$ev['id'] ? 'selected' : '' ?>><?= e($ev['event_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <input type="hidden" name="player_id" value="<?= (int)$playerId ?>">
                <div class="col-auto">
                    <button type="submit" class="btn btn-outline-primary"><i class="bi bi-funnel"></i> Filter</button>
                    <?php if ($category !== '' || $playerId > 0 || $eventId > 0): ?>
                        <a href="index.php" class="btn btn-outline-secondary">Reset</a>
                    <?php endif; ?>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-modern align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Category</th>
                            <th>Event</th>
                            <th>Team 1</th>
                            <th>Team 2</th>
                            <th>Score</th>
                            <th>Winner</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($matches->num_rows === 0): ?>
                            <tr><td colspan="8" class="text-center text-muted py-4">No matches recorded yet.</td></tr>
                        <?php else: ?>
                            <?php while ($m = $matches->fetch_assoc()): ?>
                                <tr>
                                    <td><?= date('d M Y', strtotime($m['match_date'])) ?></td>
                                    <td><span class="badge bg-secondary"><?= e(get_category_label($m['category'])) ?></span></td>
                                    <td class="small">
                                        <?php if (!empty($m['event_name'])): ?>
                                            <a href="<?= BASE_URL ?>/admin/events/view.php?id=<?= (int)$m['event_id'] ?>" class="text-decoration-none">
                                                <?= e($m['event_name']) ?>
                                            </a>
                                            <?php if (!empty($m['bracket_match_id'])): ?>
                                                <br><span class="badge bg-info-subtle text-info-emphasis"><i class="bi bi-diagram-3 me-1"></i>Auto dari bracket</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="<?= (int)$m['winner_team'] === 1 ? 'fw-bold text-success' : '' ?>"><?= e($m['team1_names']) ?></td>
                                    <td class="<?= (int)$m['winner_team'] === 2 ? 'fw-bold text-success' : '' ?>"><?= e($m['team2_names']) ?></td>
                                    <td class="small text-muted"><?= e($m['score_team1'] ?: '-') ?> / <?= e($m['score_team2'] ?: '-') ?></td>
                                    <td><span class="badge bg-success">Team <?= (int)$m['winner_team'] ?></span></td>
                                    <td class="text-end">
                                        <?php if (!empty($m['bracket_match_id'])): ?>
                                            <a href="<?= BASE_URL ?>/admin/events/bracket.php?event_id=<?= (int)$m['event_id'] ?>&category=<?= urlencode($m['bracket_category'] ?? '') ?>"
                                               class="btn btn-sm btn-outline-secondary" title="Match ini otomatis mengikuti bracket — edit/hapus hasilnya di sana">
                                                <i class="bi bi-diagram-3 me-1"></i>Kelola di Bracket
                                            </a>
                                        <?php else: ?>
                                            <a href="edit.php?id=<?= (int)$m['id'] ?>" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-pencil-square"></i>
                                            </a>
                                            <a href="#" class="btn btn-sm btn-outline-danger btn-delete"
                                               data-form-id="deleteForm<?= (int)$m['id'] ?>"
                                               data-name="this match (<?= e($m['team1_names']) ?> vs <?= e($m['team2_names']) ?>)">
                                                <i class="bi bi-trash"></i>
                                            </a>
                                            <form id="deleteForm<?= (int)$m['id'] ?>" action="delete.php" method="POST" class="d-none">
                                                <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                                                <input type="hidden" name="csrf_token" value="<?= e(generate_csrf_token()) ?>">
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php
            $baseUrl = 'index.php?' . http_build_query(['category' => $category, 'player_id' => $playerId, 'event_id' => $eventId]) . '&';
            render_pagination($page, $totalPages, $baseUrl);
            ?>
        </div>
    </div>
</main>

<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-exclamation-triangle-fill text-danger me-2"></i>Confirm Deletion</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                Are you sure you want to delete <strong id="deleteItemName"></strong>?
                Ratings for this category will be automatically recalculated.
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmDeleteBtn">Delete</button>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
