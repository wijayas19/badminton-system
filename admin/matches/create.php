<?php
/**
 * admin/matches/create.php
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Record Match';
$activeMenu = 'matches';

$players = $conn->query("SELECT id, full_name, gender FROM players ORDER BY full_name ASC");
$playerList = $players->fetch_all(MYSQLI_ASSOC);

$events = $conn->query("SELECT id, event_name FROM events ORDER BY start_date DESC, id DESC");
$eventList = $events->fetch_all(MYSQLI_ASSOC);

$errors = [];
$category = $_POST['category'] ?? array_key_first(ELO_CATEGORIES_ACTIVE);
$matchDate = $_POST['match_date'] ?? date('Y-m-d');
$scoreTeam1 = clean_input($_POST['score_team1'] ?? '');
$scoreTeam2 = clean_input($_POST['score_team2'] ?? '');
$winnerTeam = in_array($_POST['winner_team'] ?? '', ['1', '2'], true) ? (int)$_POST['winner_team'] : 1;
$notes = clean_input($_POST['notes'] ?? '');
$eventId = ($_POST['event_id'] ?? '') !== '' ? (int)$_POST['event_id'] : null;

$team1Ids = array_values(array_filter([(int)($_POST['team1_player1'] ?? 0), (int)($_POST['team1_player2'] ?? 0)]));
$team2Ids = array_values(array_filter([(int)($_POST['team2_player1'] ?? 0), (int)($_POST['team2_player2'] ?? 0)]));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid session token. Please try again.';
    } else {
        if (!array_key_exists($category, ELO_CATEGORIES_ACTIVE)) {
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
                $stmt = $conn->prepare("INSERT INTO matches (event_id, category, match_date, score_team1, score_team2, winner_team, notes)
                                         VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param('issssis', $eventId, $category, $matchDate, $scoreTeam1, $scoreTeam2, $winnerTeam, $notes);
                $stmt->execute();
                $matchId = $conn->insert_id;
                $stmt->close();

                $stmt = $conn->prepare("INSERT INTO match_players (match_id, player_id, team) VALUES (?, ?, ?)");
                foreach ($team1Ids as $pid) {
                    $team = 1;
                    $stmt->bind_param('iii', $matchId, $pid, $team);
                    $stmt->execute();
                }
                foreach ($team2Ids as $pid) {
                    $team = 2;
                    $stmt->bind_param('iii', $matchId, $pid, $team);
                    $stmt->execute();
                }
                $stmt->close();

                $conn->commit();

                // Recompute this category's ratings from full history
                recalculate_category_ratings($conn, $category);

                set_flash('success', 'Match recorded and ratings updated successfully.');
                header('Location: index.php');
                exit;
            } catch (Exception $e) {
                $conn->rollback();
                $errors[] = 'Failed to save match. Please try again.';
            }
        }
    }
}

$csrfToken = generate_csrf_token();

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>
<main class="app-content">
    <h3 class="fw-bold mb-4"><i class="bi bi-trophy me-2"></i>Record Match</h3>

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
                                        <option value="<?= (int)$p['id'] ?>" <?= in_array((int)$p['id'], $team1Ids, true) && $team1Ids[0] === (int)$p['id'] ? 'selected' : '' ?>>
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
                    <input type="text" name="notes" class="form-control" maxlength="255" value="<?= e($notes) ?>" placeholder="e.g. Friendly match, Tarkam Series 1 semifinal, etc.">
                </div>

                <div class="alert alert-light border small">
                    <i class="bi bi-info-circle me-1"></i>
                    Ratings are calculated automatically using each player's current ELO rating in the selected
                    category. Both teammates receive the same rating change.
                </div>

                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Save Match</button>
                <a href="index.php" class="btn btn-outline-secondary">Cancel</a>
            </form>
        </div>
    </div>
</main>

<script>
    // Show/hide the second player slot per team depending on category (singles = 1 player only)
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
