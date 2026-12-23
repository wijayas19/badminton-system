<?php
/**
 * admin/events/delete.php
 * Deletes an event. Participant entries cascade-delete with it
 * (fk_ep_event ON DELETE CASCADE). Matches that reference this event
 * simply have their event_id set to NULL (fk_matches_event ON DELETE
 * SET NULL) — match results and ratings are never touched.
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? null)) {
    set_flash('error', 'Invalid request.');
    header('Location: index.php');
    exit;
}

$id = (int)($_POST['id'] ?? 0);

if ($id > 0) {
    $bannerStmt = $conn->prepare("SELECT banner FROM events WHERE id = ?");
    $bannerStmt->bind_param('i', $id);
    $bannerStmt->execute();
    $eventBanner = $bannerStmt->get_result()->fetch_assoc()['banner'] ?? null;
    $bannerStmt->close();

    $stmt = $conn->prepare("DELETE FROM events WHERE id = ?");
    $stmt->bind_param('i', $id);
    if ($stmt->execute()) {
        delete_upload_file(EVENT_UPLOAD_DIR, $eventBanner);
        set_flash('success', 'Event deleted successfully.');
    } else {
        set_flash('error', 'Failed to delete event.');
    }
    $stmt->close();
}

header('Location: index.php');
exit;
