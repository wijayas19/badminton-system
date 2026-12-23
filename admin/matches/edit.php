<?php
/**
 * admin/matches/edit.php
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Edit Match';
$activeMenu = 'matches';

$id = (int)($_GET['id'] ?? 0);
$stmt = $conn->prepare("SELECT * FROM matches WHERE id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$match = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$match) {
    set_flash('error', 'Match not found.');
    header('Location: index.php');
    exit;
}

if (!empty($match['bracket_match_id'])) {
    set_flash('error', 'Match ini disinkronkan otomatis dari event bracket — ubah hasilnya di halaman Bracket, bukan di sini.');
    header('Location: index.php');
    exit;
}

$originalCategory = $match['category'];

$stmt = $conn->prepare("SELECT player_id, team FROM match_players WHERE match_id = ? ORDER BY team ASC, id ASC");
$stmt->bind_param('i', $id);
$stmt->execute();
$existingPlayers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$existingTeam1 = array_values(array_map('intval', array_column(array_filter($existingPlayers, fn($p) => (int)$p['team'] === 1), 'player_id')));
$existingTeam2 = array_values(array_map('intval', array_column(array_filter($existingPlayers, fn($p) => (int)$p['team'] === 2), 'player_id')));

$players = $conn->query("SELECT id, full_name, gender FROM players ORDER BY full_name ASC");
$playerList = $players->fetch_all(MYSQLI_ASSOC);

$events = $conn->query("SELECT id, event_name FROM events ORDER BY start_date DESC, id DESC");
$eventList = $events->fetch_all(MYSQLI_ASSOC);

$errors = [];
$category = $_POST['category'] ?? $match['category'];
$matchDate = $_POST['match_date'] ?? $match['match_date'];
$scoreTeam1 = $_POST['score_team1'] ?? $match['score_team1'];
$scoreTeam2 = $_POST['score_team2'] ?? $match['score_team2'];
$winnerTeam = isset($_POST['winner_team']) ? (int)$_POST['winner_team'] : (int)$match['winner_team'];
$notes = $_POST['notes'] ?? $match['notes'];
$eventId = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? (($_POST['event_id'] ?? '') !== '' ? (int)$_POST['event_id'] : null)
    : $match['event_id'];

$team1Ids = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? array_values(array_filter([(int)($_POST['team1_player1'] ?? 0), (int)($_POST['team1_player2'] ?? 0)]))
    : $existingTeam1;
$team2Ids = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? array_values(array_filter([(int)($_POST['team2_player1'] ?? 0), (int)($_POST['team2_player2'] ?? 0)]))
    : $existingTeam2;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid session token. Please try again.';
    } else {
        $category = $_POST['category'] ?? '';
        $matchDate = clean_input($_POST['match_date'] ?? '');
        $scoreTeam1 = clean_input($_POST['score_team1'] ?? '');
        $scoreTeam2 = clean_input($_POST['score_team2'] ?? '');
        $winnerTeam = in_array($_POST['winner_team'] ?? '', ['1', '2'], true) ? (int)$_POST['winner_team'] : 1;
        $notes = clean_input($_POST['notes'] ?? '');
        $eventId = ($_POST['event_id'] ?? '') !== '' ? (int)$_POST['event_id'] : null;

        if (!array_key_exists($category, ELO_CATEGORIES_ACTIVE) && $category !== $originalCategory) {
            $errors[] = 'Invalid category.';
        }
        if ($matchDate === '' || !DateTime::createFromFormat('Y-m-d', $matchDate)) {
            $errors[] = 'A valid match date is required.';
        } elseif (strtotime($matchDate) > time()) {
            $errors[] = 'Match date cannot be in the future.';
        }

        if (empty($errors)) {
            $errors = array_merge($errors, validate_match_players($conn, $category, $team1Ids, $team2Ids));
        }

        if (empty($errors)) {
            $conn->begin_transaction();
            try {
                $stmt = $conn->prepare("UPDATE matches SET event_id=?, category=?, match_date=?, score_team1=?, score_team2=?, winner_team=?, notes=? WHERE id=?");
                $stmt->bind_param('issssisi', $eventId, $category, $matchDate, $scoreTeam1, $scoreTeam2, $winnerTeam, $notes, $id);
                $stmt->execute();
                $stmt->close();

                // Replace match_players rows entirely (simplest way to handle player changes)
                $stmt = $conn->prepare("DELETE FROM match_players WHERE match_id = ?");
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $stmt->close();

                $stmt = $conn->prepare("INSERT INTO match_players (match_id, player_id, team) VALUES (?, ?, ?)");
                foreach ($team1Ids as $pid) {
                    $team = 1;
                    $stmt->bind_param('iii', $id, $pid, $team);
                    $stmt->execute();
                }
                foreach ($team2Ids as $pid) {
                    $team = 2;
                    $stmt->bind_param('iii', $id, $pid, $team);
                    $stmt->execute();
                }
                $stmt->close();

                $conn->commit();

                // Recalculate both the old and new category (in case the category changed)
                recalculate_category_ratings($conn, $originalCategory);
                if ($category !== $originalCategory) {
                    recalculate_category_ratings($conn, $category);
                }

                set_flash('success', 'Match updated and ratings recalculated successfully.');
                header('Location: index.php');
                exit;
            } catch (Exception $e) {
                $conn->rollback();
                $errors[] = 'Failed to update match. Please try again.';
            }
        }
    }
}

$csrfToken = generate_csrf_token();

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>
<main class="app-content">
    <h3 class="fw-bold mb-4"><i class="bi bi-pencil-square me-2"></i>Edit Match</h3>

    <?php foreach ($errors as $error): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endforeach; ?>

    <div class="card">
        <div class="card-body">
            <form method="POST" id="matchForm" class="needs-validation" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                <div class="row mb-3">
                    <div class="col-md-4">
                        <label class="form-label">Category <span class="text-danger">*</span></label>
                        <select name="category" id="categorySelect" class="form-select" required>
                            <?php foreach (ELO_CATEGORIES_ACTIVE as $key => $label): ?>
                                <option value="<?= e($key) ?>" <?= $category === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                            <?php if (!array_key_exists($originalCategory, ELO_CATEGORIES_ACTIVE)): ?>
                                <option value="<?= e($originalCategory) ?>" <?= $category === $originalCategory ? 'selected' : '' ?>>
                                    <?= e(get_category_label($originalCategory)) ?> (nonaktif)
                                </option>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Match Date <span class="text-danger">*</span></label>
                        <input type="date" name="match_date" class="form-control" required max="<?= date('Y-m-d') ?>" value="<?= e($matchDate) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Event <span class="text-muted small">(optional)</span></label>
                        <select name="event_id" class="form-select">
                            <option value="">-- No Event --</option>
                            <?php foreach ($eventList as $ev): ?>
                                <option value="<?= (int)$ev['id'] ?>" <?= (string)$eventId === (string)$ev['id'] ? 'selected' : '' ?>>
                                    <?= e($ev['event_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <div class="border rounded-3 p-3 h-100">
                            <h6 class="fw-bold mb-3">Team 1</h6>
                            <div class="mb-2">
                                <select name="team1_player1" class="form-select" required>
                                    <option value="">Select player...</option>
                                    <?php foreach ($playerList as $p): ?>
                                        <option value="<?= (int)$p['id'] ?>" <?= isset($team1Ids[0]) && $team1Ids[0] === (int)$p['id'] ? 'selected' : '' ?>>
                                            <?= e($p['full_name']) ?> (<?= e($p['gender']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-2 team-partner-slot">
                                <select name="team1_player2" class="form-select">
                                    <option value="">Select partner...</option>
                                    <?php foreach ($playerList as $p): ?>
                                        <option value="<?= (int)$p['id'] ?>" <?= isset($team1Ids[1]) && $team1Ids[1] === (int)$p['id'] ? 'selected' : '' ?>>
                                            <?= e($p['full_name']) ?> (<?= e($p['gender']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <input type="text" name="score_team1" class="form-control" placeholder="Score (e.g. 21-18, 21-15)" value="<?= e($scoreTeam1) ?>">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="border rounded-3 p-3 h-100">
                            <h6 class="fw-bold mb-3">Team 2</h6>
                            <div class="mb-2">
                                <select name="team2_player1" class="form-select" required>
                                    <option value="">Select player...</option>
                                    <?php foreach ($playerList as $p): ?>
                                        <option value="<?= (int)$p['id'] ?>" <?= isset($team2Ids[0]) && $team2Ids[0] === (int)$p['id'] ? 'selected' : '' ?>>
                                            <?= e($p['full_name']) ?> (<?= e($p['gender']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-2 team-partner-slot">
                                <select name="team2_player2" class="form-select">
                                    <option value="">Select partner...</option>
                                    <?php foreach ($playerList as $p): ?>
                                        <option value="<?= (int)$p['id'] ?>" <?= isset($team2Ids[1]) && $team2Ids[1] === (int)$p['id'] ? 'selected' : '' ?>>
                                            <?= e($p['full_name']) ?> (<?= e($p['gender']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <input type="text" name="score_team2" class="form-control" placeholder="Score (e.g. 18-21, 15-21)" value="<?= e($scoreTeam2) ?>">
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label d-block">Winning Team <span class="text-danger">*</span></label>
                    <div class="btn-group" role="group">
                        <input type="radio" class="btn-check" name="winner_team" id="winnerTeam1" value="1" autocomplete="off" <?= $winnerTeam === 1 ? 'checked' : '' ?>>
                        <label class="btn btn-outline-success" for="winnerTeam1"><i class="bi bi-trophy me-1"></i>Team 1 Wins</label>

                        <input type="radio" class="btn-check" name="winner_team" id="winnerTeam2" value="2" autocomplete="off" <?= $winnerTeam === 2 ? 'checked' : '' ?>>
                        <label class="btn btn-outline-success" for="winnerTeam2"><i class="bi bi-trophy me-1"></i>Team 2 Wins</label>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Notes <span class="text-muted small">(optional)</span></label>
                    <input type="text" name="notes" class="form-control" maxlength="255" value="<?= e($notes) ?>">
                </div>

                <div class="alert alert-warning small">
                    <i class="bi bi-exclamation-triangle me-1"></i>
                    Editing this match will recalculate ratings for the entire category from full match history.
                </div>

                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Update Match</button>
                <a href="index.php" class="btn btn-outline-secondary">Cancel</a>
            </form>
        </div>
    </div>
</main>

<script>
    (function () {
        const categorySelect = document.getElementById('categorySelect');
        const partnerSlots = document.querySelectorAll('.team-partner-slot');

        function toggleSlots() {
            const isSingles = categorySelect.value === 'singles';
            partnerSlots.forEach(slot => {
                slot.style.display = isSingles ? 'none' : 'block';
                const select = slot.querySelector('select');
                if (isSingles) {
                    select.value = '';
                    select.removeAttribute('required');
                } else {
                    select.setAttribute('required', 'required');
                }
            });
        }

        categorySelect.addEventListener('change', toggleSlots);
        toggleSlots();
    })();
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
