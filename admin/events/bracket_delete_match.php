<?php
/**
 * admin/events/bracket_delete_match.php
 * Deletes a bracket match. Any later match that referenced this one as
 * "winner of" (slot*_source_match_id) is automatically cleared to NULL
 * by the FK (ON DELETE SET NULL) and will show as pending again.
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

if ($matchId > 0) {
    $stmt = $conn->prepare("DELETE FROM bracket_matches WHERE id = ? AND event_id = ? AND category = ?");
    $stmt->bind_param('iis', $matchId, $eventId, $category);
    $ok = $stmt->execute();
    $stmt->close();

    if ($ok) {
        set_flash('success', 'Match berhasil dihapus.');
        // The deleted match's own Match Record row (if any) is removed
        // automatically via ON DELETE CASCADE on matches.bracket_match_id.
        // Re-derive every OTHER match/achievement/bonus point in the
        // category too — removing an earlier match can invalidate later
        // "winner of" slots and championship placements, and this is what
        // actually returns everyone's ratings to where they should be.
        sync_bracket_category_results($conn, $eventId, $category);
    } else {
        set_flash('error', 'Gagal menghapus match.');
    }
}

header('Location: ' . $redirectBack);
exit;
