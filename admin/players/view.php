<?php
/**
 * admin/players/view.php
 * Read-only detail view of a player.
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Player Detail';
$activeMenu = 'players';

$id = (int)($_GET['id'] ?? 0);

$stmt = $conn->prepare("SELECT p.*, c.club_name, c.city FROM players p
                         LEFT JOIN clubs c ON p.club_id = c.id WHERE p.id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$player = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$player) {
    set_flash('error', 'Player not found.');
    header('Location: index.php');
    exit;
}

// Show only categories this player's gender can actually play
$ratings = [];
foreach (get_applicable_categories($player['gender']) as $key) {
    $r = get_player_rating_readonly($conn, (int)$player['id'], $key);
    $r['category_key'] = $key;
    $r['category_label'] = ELO_CATEGORIES[$key];
    $ratings[] = $r;
}
$totalMatches = count_player_matches($conn, (int)$player['id']);
$eventHistory = get_player_event_history($conn, (int)$player['id']);

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>
<main class="app-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="fw-bold mb-0"><i class="bi bi-person-lines-fill me-2"></i>Player Detail</h3>
        <div class="d-flex gap-2">
            <a href="merge.php?target_id=<?= (int)$player['id'] ?>" class="btn btn-outline-warning text-dark">
                <i class="bi bi-intersect me-1"></i>Merge Duplikat
            </a>
            <a href="edit.php?id=<?= (int)$player['id'] ?>" class="btn btn-primary">
                <i class="bi bi-pencil-square me-1"></i>Edit
            </a>
            <a href="index.php" class="btn btn-outline-secondary">Back</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="row">
                <div class="col-md-3 text-center mb-3">
                    <img src="<?= $player['photo'] ? e(UPLOAD_URL . $player['photo']) : BASE_URL . '/assets/img/default-avatar.svg' ?>"
                         class="photo-preview" style="width:160px;height:160px;" alt="<?= e($player['full_name']) ?>">
                </div>
                <div class="col-md-9">
                    <table class="table table-borderless mb-0">
                        <tr>
                            <th style="width:180px;">Full Name</th>
                            <td><?= e($player['full_name']) ?></td>
                        </tr>
                        <tr>
                            <th>Gender</th>
                            <td><span class="badge bg-<?= $player['gender'] === 'Male' ? 'primary' : 'danger' ?>"><?= e($player['gender']) ?></span></td>
                        </tr>
                        <tr>
                            <th>Birth Date</th>
                            <td><?= date('d M Y', strtotime($player['birth_date'])) ?> (<?= calculate_age($player['birth_date']) ?> years old)</td>
                        </tr>
                        <tr>
                            <th>Phone</th>
                            <td><?= e($player['phone'] ?: '-') ?></td>
                        </tr>
                        <tr>
                            <th>Club</th>
                            <td><?= e($player['club_name'] ?? '-') ?><?= $player['club_name'] ? ' (' . e($player['city']) . ')' : '' ?></td>
                        </tr>
                        <tr>
                            <th>Address</th>
                            <td><?= nl2br(e($player['address'] ?: '-')) ?></td>
                        </tr>
                        <tr>
                            <th>Registered</th>
                            <td><?= date('d M Y H:i', strtotime($player['created_at'])) ?></td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="card mt-4">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0"><i class="bi bi-trophy me-2"></i>ELO Ratings</h5>
                <a href="<?= BASE_URL ?>/admin/matches/index.php?player_id=<?= (int)$player['id'] ?>" class="btn btn-sm btn-outline-primary">
                    View Match History (<?= (int)$totalMatches ?>)
                </a>
            </div>
            <div class="row g-3">
                <?php foreach ($ratings as $r): ?>
                    <div class="col-md-6 col-lg-3">
                        <div class="border rounded-3 p-3 text-center h-100">
                            <div class="text-muted small mb-1"><?= e($r['category_label']) ?></div>
                            <div class="fs-4 fw-bold"><?= (int)$r['rating'] ?></div>
                            <span class="badge <?= get_grade_badge_class($r['grade']) ?>">Grade <?= e($r['grade']) ?></span>
                            <div class="text-muted small mt-2"><?= (int)$r['matches_played'] ?> matches &middot; <?= (int)$r['wins'] ?>W-<?= (int)$r['losses'] ?>L</div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <p class="text-muted small mt-3 mb-0">Grade is set manually (see Edit page) and doesn't change based on rating.</p>
        </div>
    </div>

    <div class="card mt-4">
        <div class="card-body">
            <h5 class="fw-bold mb-3"><i class="bi bi-calendar-event me-2"></i>Event History (<?= count($eventHistory) ?>)</h5>
            <?php if (empty($eventHistory)): ?>
                <p class="text-muted mb-0">This player hasn't been entered into any event yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-modern align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Event</th>
                                <th>Date</th>
                                <th>Category</th>
                                <th>Partner</th>
                                <th>Achievement</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($eventHistory as $eh): ?>
                                <tr>
                                    <td class="fw-medium"><?= e($eh['event_name']) ?></td>
                                    <td class="small text-muted">
                                        <?= date('d M Y', strtotime($eh['start_date'])) ?>
                                        <?php if (!empty($eh['end_date']) && $eh['end_date'] !== $eh['start_date']): ?>
                                            &ndash; <?= date('d M Y', strtotime($eh['end_date'])) ?>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="badge bg-light text-dark border"><?= e($eh['category']) ?></span></td>
                                    <td class="small"><?= $eh['partner_name'] ? e($eh['partner_name']) : '<span class="text-muted">-</span>' ?></td>
                                    <td>
                                        <?php if (!empty($eh['achievement'])): ?>
                                            <span class="badge <?= get_achievement_badge_class($eh['achievement']) ?>"><?= e($eh['achievement']) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <a href="<?= BASE_URL ?>/admin/events/view.php?id=<?= (int)$eh['event_id'] ?>" class="btn btn-sm btn-outline-secondary">
                                            <i class="bi bi-eye"></i> View Event
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
