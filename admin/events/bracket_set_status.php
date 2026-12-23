<?php
/**
 * admin/events/bracket_set_status.php
 * Quick one-click toggle between 'scheduled' and 'ongoing' from the
 * match list (the "on going" live indicator). Marking a match
 * 'completed' or 'walkover' requires the full edit form since a
 * winner must be recorded — this endpoint only handles the two
 * statuses that don't need a result yet.
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$eventId = (int)($_POST['event_id'] ?? 0);
$category = clean_input($_POST['category'] ?? '');
$redirectBack = 'bracket.php?event_id=' . $eventId . '&category=' . urlencode($category);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? null)) {
    set_flash('error', 'Invalid request.');
    header('Location: ' . $redirectBack);
    exit;
}

$matchId = (int)($_POST['match_id'] ?? 0);
$status = clean_input($_POST['status'] ?? '');

if ($matchId > 0 && in_array($status, ['scheduled', 'ongoing'], true)) {
    // Only allow toggling matches that are currently scheduled/ongoing
    // (never overwrite a completed/walkover result through this quick action).
    $stmt = $conn->prepare("UPDATE bracket_matches SET status = ?
                             WHERE id = ? AND event_id = ? AND category = ? AND status IN ('scheduled','ongoing')");
    $stmt->bind_param('siis', $status, $matchId, $eventId, $category);
    if ($stmt->execute()) {
        set_flash('success', $status === 'ongoing' ? 'Match ditandai sedang berlangsung.' : 'Status live dibatalkan.');
    } else {
        set_flash('error', 'Gagal mengubah status.');
    }
    $stmt->close();
}

header('Location: ' . $redirectBack);
exit;
