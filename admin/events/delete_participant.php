<?php
/**
 * admin/events/delete_participant.php
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$eventId = (int)($_POST['event_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? null)) {
    set_flash('error', 'Invalid request.');
    header('Location: view.php?id=' . $eventId);
    exit;
}

$id = (int)($_POST['id'] ?? 0);

if ($id > 0) {
    $stmt = $conn->prepare("SELECT category FROM event_participants WHERE id = ? AND event_id = ?");
    $stmt->bind_param('ii', $id, $eventId);
    $stmt->execute();
    $participant = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $stmt = $conn->prepare("DELETE FROM event_participants WHERE id = ?");
    $stmt->bind_param('i', $id);
    $ok = $stmt->execute();
    $stmt->close();

    if ($ok) {
        set_flash('success', 'Participant removed successfully.');
        if ($participant) {
            // Any bracket match slot that referenced this participant is
            // cleared automatically (ON DELETE SET NULL). Re-derive the
            // Match Record / achievements / ratings for that category so
            // nothing keeps crediting points for a now-removed entry.
            sync_bracket_category_results($conn, $eventId, $participant['category']);
        }
    } else {
        set_flash('error', 'Failed to remove participant.');
    }
}

header('Location: view.php?id=' . $eventId);
exit;
