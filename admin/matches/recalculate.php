<?php
/**
 * admin/matches/recalculate.php
 * Manual maintenance utility: fully recompute ratings for every
 * category from scratch, AND fix every player's rating rows to match
 * gender-based category rules + their grade's starting point — including
 * players who have never played a single match (recalculate_category_ratings
 * alone only touches players with match/bonus history; this step covers
 * everyone).
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? null)) {
    set_flash('error', 'Invalid request.');
    header('Location: index.php');
    exit;
}

foreach (array_keys(ELO_CATEGORIES) as $category) {
    recalculate_category_ratings($conn, $category);
}

// Fix every player's per-category rows: zero out categories their gender
// can never play, and reset any still-untouched (0 matches) category to
// their own grade's starting rating.
$players = $conn->query("SELECT id, gender FROM players")->fetch_all(MYSQLI_ASSOC);
foreach ($players as $p) {
    sync_player_category_ratings($conn, (int)$p['id'], $p['gender']);
}

set_flash('success', 'All player ratings have been recalculated from full match history.');
header('Location: index.php');
exit;
